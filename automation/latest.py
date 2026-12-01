#!/usr/bin/env python3
"""Daily feed for the hub's Updates + hero. No AI, stdlib only.
Env: HUB_TOKEN (Joomla API token), DRY_RUN (default 1; set 0 to write)."""
import html, json, os, re, sys, urllib.request, urllib.error
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo

HUB = os.environ.get("HUB_URL", "https://www.raymondsbrowniii.com")
TOKEN = os.environ.get("HUB_TOKEN", "")
DRY = os.environ.get("DRY_RUN", "1") != "0"
HERO_ID = 139
SKIP_HANDLES = {"beat-beginner"}  # template product, never announce
CAT_UPDATES, CAT_WALK = 8, 9
TAGS = {"raydraws": 2, "artbyraybrown": 3, "raysbeats": 4, "designbyraybrown": 6, "hub": 7, "site work": 8}
ET = ZoneInfo("America/New_York")
NOW = datetime.now(ET)
HERE = os.path.dirname(os.path.abspath(__file__))
log = lambda *a: print(*a, flush=True)

def http(url, method="GET", data=None, headers=None, timeout=30):
    h = {"User-Agent": "rsb-automation/1.0", **(headers or {})}
    body = json.dumps(data).encode() if data is not None else None
    if body: h["Content-Type"] = "application/json"
    req = urllib.request.Request(url, data=body, method=method, headers=h)
    try:
        with urllib.request.urlopen(req, timeout=timeout) as r:
            return r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        print("HTTP", e.code, url.split("?")[0], "->", e.read().decode("utf-8", "replace")[:600], flush=True)
        raise

def ok200(url):
    try:
        req = urllib.request.Request(url, method="HEAD", headers={"User-Agent": "rsb-automation/1.0"})
        return urllib.request.urlopen(req, timeout=20).status == 200
    except Exception:
        return False

def jget(path):
    return json.loads(http(HUB + "/api/index.php/v1/" + path, headers={"X-Joomla-Token": TOKEN, "Accept": "application/vnd.api+json"}))

def jsend(path, method, data):
    return json.loads(http(HUB + "/api/index.php/v1/" + path, method, data, {"X-Joomla-Token": TOKEN, "Accept": "application/vnd.api+json"}))

def articles(cat):
    r = jget(f"content/articles?filter[category]={cat}&list[limit]=60&list[fullordering]=a.created%20DESC")
    return [dict(a["attributes"], id=a.get("id")) for a in r["data"]]

def slug(s):
    return re.sub(r"[^a-z0-9]+", "-", s.lower()).strip("-")[:80]

def genre_of(p):
    for t in p["tags"]:
        if t.startswith("genre:"): return t[6:]
    return ""

def preview_of(p):
    for t in p["tags"]:
        if t.startswith("preview:"): return t[8:]
    return ""

def beats():
    d = json.loads(http("https://shop.raydraws.com/collections/beats/products.json?limit=250"))["products"]
    d = [p for p in d if p["handle"] not in SKIP_HANDLES]
    return sorted(d, key=lambda p: p["published_at"], reverse=True)

def episodes():
    return json.loads(http("https://www.raydraws.com/images/rd2026/tl/episodes.json"))["episodes"]

def ep_drop(e):
    return datetime.fromisoformat(e["date"]).replace(hour=12, tzinfo=ET)

def weekday_word(e):
    return ep_drop(e).strftime("%A")

# ---------- Updates articles (template text, facts only) ----------
def candidates(existing_titles, products, eps):
    out = []
    for p in products[:5]:
        pub = datetime.fromisoformat(p["published_at"])
        if NOW - pub > timedelta(hours=60): continue
        title = f"New beat: {p['title']}"
        g = genre_of(p)
        kind = f"a new {g} beat" if g else "a new beat"
        out.append(dict(title=title, tags=["raysbeats"],
            body=f"<p>{html.escape(p['title'])} is up in the beat store: {kind} from Raysbeats. Press play on the preview and pick your license.</p><p><a href=\"https://www.raysbeats.com/the-beat-store\">Hear it on raysbeats.com →</a></p>"))
    for e in eps:
        d = ep_drop(e); days = (d.date() - NOW.date()).days
        if days not in (0, 1): continue
        when = "today at noon" if days == 0 else "tomorrow at noon"
        title = f"Time Lapse Tuesdays #{e['n']:03d} drops {when}" if days == 0 else f"Time Lapse Tuesdays #{e['n']:03d} drops {weekday_word(e)} at noon"
        out.append(dict(title=title, tags=["raydraws", "raysbeats"],
            body=f"<p>Episode {e['n']} of Time Lapse Tuesdays goes up {when.replace('tomorrow','this '+weekday_word(e))} ET: another drawing from blank page to finished, set to a Raysbeats track.</p><p><a href=\"https://www.raydraws.com/\">Watch on raydraws.com →</a></p>"))
    return [c for c in out if c["title"] not in existing_titles]

def fallback(existing):
    fb = json.load(open(os.path.join(HERE, "fallbacks.json")))
    recent = {a["title"] for a in existing if (NOW.replace(tzinfo=None) - datetime.fromisoformat(a["created"][:19])).days < 21}
    for f in fb:
        if f.get("until") and f["until"] < NOW.date().isoformat(): continue
        if f["title"] in recent: continue
        return dict(title=f["title"], tags=f["tags"], body=f"<p>{f['text']}</p><p><a href=\"{f['url']}\">{f['cta']} →</a></p>")
    return None

def publish(item):
    data = {"title": item["title"], "alias": slug(item["title"]), "articletext": item["body"], "catid": CAT_UPDATES,
            "state": 1, "language": "*", "access": 1, "tags": [TAGS[t] for t in item["tags"]]}
    if DRY: log("DRY would publish:", item["title"]); return
    jsend("content/articles", "POST", data); log("published:", item["title"])

# ---------- Hero (module 139) ----------
def clip(s, n):
    s = s.replace("'", "’")
    if len(s) <= n: return s
    return s[:n].rsplit(" ", 1)[0].rstrip(",.:;")

def month_date(text):
    m = re.search(r"(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.? (\d{1,2})", text)
    if not m: return None
    try: return datetime.strptime(f"{m.group(1)} {m.group(2)} {NOW.year}", "%b %d %Y").date()
    except ValueError: return None

def build_hero(data, products, eps, walk):
    data = json.loads(json.dumps(data))
    il = next(p for p in data["pieces"] if p["word"] == "Illustrator")
    pr = next(p for p in data["pieces"] if p["word"] == "Producer")
    # Illustrator
    upcoming = [e for e in eps if ep_drop(e) > NOW and (ep_drop(e).date() - NOW.date()).days <= 6]
    ep = upcoming[0] if upcoming else [e for e in eps if ep_drop(e) <= NOW][-1]
    n = f"{ep['n']:03d}"; img = "https://www.raydraws.com/images/rd2026/tl/" + ep["poster"]
    drawing = None
    if ok200(img):
        il.update(kicker=f"Time Lapse Tuesdays · Episode {n}", title="New drawing, start to finish", img=img,
                  alt=f"Finished character drawing from Time Lapse Tuesdays episode {ep['n']}", fit="contain", pos="center", bg="#FFFFFF", href="https://www.raydraws.com/")
        d = ep_drop(ep).date(); dd = (d - NOW.date()).days
        if upcoming:
            il["meta"] = "Drops today at noon" if dd == 0 else f"Drops {ep_drop(ep).strftime('%a, %b %-d')} at noon"
            drawing = (f"Time Lapse Tuesdays #{n} drops " + ("today at noon" if dd == 0 else weekday_word(ep) + " at noon"), f"TLT #{n} drops " + ("today" if dd == 0 else weekday_word(ep)[:3]))
        else:
            il["meta"] = "Out now on raydraws.com"; drawing = (f"Time Lapse Tuesdays #{n} is out now", f"TLT #{n} out now")
    # Producer
    p = products[0]; aud = preview_of(p)
    if p.get("images") and aud and ok200(aud) and ok200(p["images"][0]["src"]):
        g = genre_of(p).capitalize() or "Beat"
        pr.update(kicker="New on raysbeats.com", title=p["title"], img=p["images"][0]["src"], audio=aud, meta=f"{g} · press play for a preview",
                  href="https://www.raysbeats.com/the-beat-store", alt=f"Cover art for {p['title']}", fit="cover", pos="center")
    old = {l["tag"]: l for l in data.get("now", [])}
    lines = []
    if drawing: lines.append(dict(tag="Drawing:", text=clip(drawing[0], 50), color="#C2412D", short=clip(drawing[1], 24)))
    lines.append(dict(tag="New beat:", text=clip(f"{p['title']} is up on raysbeats.com", 50), color="#6B3FA0", short=clip(p["title"], 24)))
    ns = old.get("Next show:")
    if ns and (month_date(ns["text"]) is None or month_date(ns["text"]) >= NOW.date()): lines.append(ns)
    if walk: lines.append(dict(tag="From the Walk:", text=clip(f"No. {walk[0]}, {walk[1]}", 50), color="#2F5BB7", short=clip(walk[1], 24)))
    data["now"] = lines[:4]
    return data

def walk_latest(w):
    for a in w:
        m = re.search(r"from-the-walk-(\d+)-", a.get("alias", ""))
        if m: return int(m.group(1)), a["title"]
    return None

def render(content, data):
    s = json.dumps(data, ensure_ascii=False, separators=(",", ":")).replace("'", "’")
    attr = s.replace("&", "&amp;").replace('"', "&quot;")
    content = re.sub(r'(data-rsb-hx-data=")[^"]*(")', lambda m: m.group(1) + attr + m.group(2), content, count=1)
    l = data["now"][0]
    inner = f'<span style="color:{l["color"]}">{l["tag"]}</span> {l["text"]}'
    return re.sub(r'(<span class="rsb-hx__item">)(.*?)(</span></p>)', lambda m: m.group(1) + inner + m.group(3), content, count=1, flags=re.S)

def parse_attr(content):
    m = re.search(r'data-rsb-hx-data="([^"]*)"', content)
    return json.loads(html.unescape(m.group(1)))

SKIP = {"id", "checked_out", "checked_out_time", "asset_id", "modified", "created", "typeAlias", "content"}
def save_mod(mod, content):
    body = {k: v for k, v in mod.items() if k not in SKIP and v is not None}
    body["content"] = content
    jsend(f"modules/site/{HERO_ID}", "PATCH", body)

def refresh_hero(products, eps, walk):
    mod = jget(f"modules/site/{HERO_ID}")["data"]["attributes"]
    log("hero module fields:", sorted(mod))
    content = mod["content"]; data = parse_attr(content)
    new = build_hero(data, products, eps, walk)
    strip = lambda d: {k: v for k, v in d.items() if k != "updated"}
    if strip(new) == strip(data): log("hero: no change"); return
    new["updated"] = NOW.astimezone(ZoneInfo("UTC")).isoformat(timespec="seconds")
    out = render(content, new)
    if DRY: log("DRY would update hero; now lines:", [l["text"] for l in new["now"]]); return
    save_mod(mod, out)
    chk = jget(f"modules/site/{HERO_ID}")["data"]["attributes"]["content"]
    if 'data-rsb-hx="1"' not in chk or len(parse_attr(chk)["pieces"]) != 4:
        save_mod(mod, content)
        raise SystemExit("hero write failed verification; restored previous version")
    log("hero updated")

def main():
    if not TOKEN: raise SystemExit("HUB_TOKEN missing")
    log("run", NOW.isoformat(timespec="minutes"), "DRY" if DRY else "LIVE")
    upd = articles(CAT_UPDATES); titles = {a["title"] for a in upd}
    products, eps = beats(), episodes()
    items = candidates(titles, products, eps)[:3]
    fresh = any((NOW.replace(tzinfo=None) - datetime.fromisoformat(a["created"][:19])).total_seconds() < 30 * 3600 for a in upd)
    if not items and not fresh:
        fb = fallback(upd)
        if fb: items = [fb]
    for it in items: publish(it)
    if not items: log("updates: nothing to post")
    refresh_hero(products, eps, walk_latest(articles(CAT_WALK)))

if __name__ == "__main__":
    main()
