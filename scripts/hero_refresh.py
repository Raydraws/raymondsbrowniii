#!/usr/bin/env python3
"""Refresh the raymondsbrowniii.com homepage hero (module 139) - no Claude needed.
Env: HUB_JOOMLA_TOKEN (secret), DRY_RUN (1/true = print only, never write)."""
import os, sys, re, json, html, datetime as dt, urllib.request, urllib.error
from zoneinfo import ZoneInfo

BASE = "https://www.raymondsbrowniii.com"
API = BASE + "/api/index.php/v1/modules/site/139"
TOKEN = os.environ.get("HUB_JOOMLA_TOKEN", "")
DRY = os.environ.get("DRY_RUN", "0").lower() in ("1", "true")
ET = ZoneInfo("America/New_York")
UA = "Mozilla/5.0 (compatible; CollectiveHeroRefresh)"

def note(msg):
    print("::notice::" + str(msg).replace("\n", "%0A")[:900])

def req(url, data=None, method="GET", headers=None):
    h = {"User-Agent": UA, "Accept": "application/json"}
    h.update(headers or {})
    r = urllib.request.Request(url, data=data, method=method, headers=h)
    with urllib.request.urlopen(r, timeout=30) as resp:
        return resp.status, resp.read().decode("utf-8", "replace")

def ok(url):
    try:
        s, _ = req(url, headers={"Range": "bytes=0-0"})
        return s in (200, 206)
    except Exception:
        return False

def joomla(method="GET", body=None):
    h = {"Authorization": "Bearer " + TOKEN, "Accept": "application/vnd.api+json"}
    data = None
    if body is not None:
        data = json.dumps(body).encode()
        h["Content-Type"] = "application/json"
    return req(API, data=data, method=method, headers=h)

def fit(words, limit):
    out = ""
    for w in words.split():
        t = (out + " " + w).strip()
        if len(t) > limit: break
        out = t
    return out

ATTRS = {}
KEEP = ("title", "module", "position", "client_id", "access", "language", "published", "showtitle", "params")

def patch(content):
    body = {k: ATTRS[k] for k in KEEP if k in ATTRS}
    body["content"] = content
    note("PATCH fields: " + ", ".join(sorted(body)) + " | params=" + json.dumps(ATTRS.get("params"))[:300])
    try:
        return joomla("PATCH", body)
    except urllib.error.HTTPError as e:
        note(f"PATCH failed {e.code}: " + e.read().decode("utf-8", "replace")[:600])
        raise

def get_content():
    _, txt = joomla()
    attrs = json.loads(txt)["data"]["attributes"]
    global ATTRS
    ATTRS = attrs
    for k in ("content", "content_html"):
        if attrs.get(k):
            return attrs[k]
    note("No content field. Attribute keys: " + ", ".join(sorted(attrs)))
    sys.exit(2)

def main():
    if not TOKEN:
        sys.exit("HUB_JOOMLA_TOKEN missing")
    original = get_content()
    m = re.search(r'data-rsb-hx-data="([^"]*)"', original)
    if not m: sys.exit("hero data attribute not found")
    data = json.loads(html.unescape(m.group(1)))
    before = json.dumps({k: v for k, v in data.items() if k != "updated"}, sort_keys=True)
    pieces = {p["word"]: p for p in data["pieces"]}
    lines = {l["tag"]: l for l in data.get("now", [])}
    now = dt.datetime.now(ET); today = now.date()
    new_lines = {}

    # Illustrator: Time Lapse Tuesdays
    try:
        _, t = req("https://www.raydraws.com/images/rd2026/tl/episodes.json")
        j = json.loads(t); eps = j if isinstance(j, list) else j.get("episodes", [])
        def drop(e): return dt.datetime.combine(dt.date.fromisoformat(e["date"]), dt.time(12), ET)
        up = sorted([e for e in eps if drop(e) > now and drop(e).date() <= today + dt.timedelta(days=6)], key=drop)
        done = sorted([e for e in eps if drop(e) <= now], key=drop)
        e = up[0] if up else (done[-1] if done else None)
        if e:
            n = int(e["n"]); d = drop(e).date()
            if up:
                meta = "Drops today at noon" if d == today else f"Drops {d.strftime('%a, %b')} {d.day} at noon"
                text = f"Time Lapse Tuesdays #{n:03d} drops " + ("today" if d == today else d.strftime("%A")) + " at noon"
                short = f"TLT #{n:03d} drops " + ("today" if d == today else d.strftime("%a"))
            else:
                meta = "Out now on raydraws.com"; text = f"Time Lapse Tuesdays #{n:03d} is out now"; short = f"TLT #{n:03d} out now"
            img = "https://www.raydraws.com/images/rd2026/tl/" + e["poster"]
            if ok(img):
                pieces["Illustrator"].update(kicker=f"Time Lapse Tuesdays · Episode {n:03d}", title="New drawing, start to finish",
                    meta=meta, href="https://www.raydraws.com/", img=img, fit="contain", pos="center", bg="#FFFFFF",
                    alt=f"Finished character drawing from Time Lapse Tuesdays episode {n}")
                new_lines["Drawing:"] = dict(tag="Drawing:", text=text, color="#C2412D", short=short)
    except Exception as ex:
        note(f"Illustrator step skipped: {ex}")

    # Producer: newest active beat
    try:
        _, t = req("https://shop.raydraws.com/collections/beats/products.json?limit=250")
        prods = [p for p in json.loads(t)["products"] if p.get("published_at")]
        p = max(prods, key=lambda x: x["published_at"])
        tags = p["tags"] if isinstance(p["tags"], list) else [x.strip() for x in p["tags"].split(",")]
        audio = next((x[len("preview:"):] for x in tags if x.startswith("preview:")), None)
        genre = next((x[len("genre:"):] for x in tags if x.startswith("genre:")), "")
        img = p["images"][0]["src"] if p.get("images") else None
        title = p["title"]
        if audio and img and ok(audio) and ok(img):
            pieces["Producer"].update(kicker="New on raysbeats.com", title=title,
                meta=(genre.capitalize() + " · press play for a preview") if genre else "Press play for a preview",
                href="https://www.raysbeats.com/the-beat-store", img=img, audio=audio, fit="cover", pos="center",
                alt=f"Cover art for {title}")
            new_lines["New beat:"] = dict(tag="New beat:", text=fit(title, 50 - len(" is up on raysbeats.com")) + " is up on raysbeats.com",
                color="#6B3FA0", short=fit(title, 24))
    except Exception as ex:
        note(f"Producer step skipped: {ex}")

    # Next show: keep only while its date is still ahead
    if "Next show:" in lines:
        ln = lines["Next show:"]
        mm = re.search(r"(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\w*\.? (\d{1,2})", ln.get("text", ""))
        keep = True
        if mm:
            mon = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"].index(mm.group(1)) + 1
            d = dt.date(today.year, mon, int(mm.group(2)))
            if d < today and (today - d).days < 300: keep = False
        if keep: new_lines["Next show:"] = ln
    # From the Walk line: kept as-is for now
    if "From the Walk:" in lines: new_lines["From the Walk:"] = lines["From the Walk:"]
    for k, v in lines.items():
        if k not in new_lines and k in ("Drawing:", "New beat:"): new_lines[k] = v
    order = ["Drawing:", "New beat:", "Next show:", "From the Walk:"]
    data["now"] = [new_lines[k] for k in order if k in new_lines][:4]
    for l in data["now"]:
        assert len(l["text"]) <= 50 and len(l["short"]) <= 24, ("too long", l)
    data["pieces"] = [pieces[p["word"]] for p in data["pieces"]]

    after = json.dumps({k: v for k, v in data.items() if k != "updated"}, sort_keys=True)
    if after == before:
        note("No changes; nothing written."); return
    data["updated"] = dt.datetime.now(dt.timezone.utc).isoformat(timespec="seconds")
    s = json.dumps(data, ensure_ascii=False, separators=(",", ":")).replace("'", "’")
    attr = s.replace("&", "&amp;").replace('"', "&quot;")
    first = data["now"][0]
    item = f'<span style="color:{first["color"]}">{first["tag"]}</span> {first["text"]}'.replace("'", "’")
    new = re.sub(r'data-rsb-hx-data="[^"]*"', lambda _: f'data-rsb-hx-data="{attr}"', original, count=1)
    new, n = re.subn(r'(<span class="rsb-hx__item">).*?</span>[^<]*(</span>)', lambda m: m.group(1) + item + m.group(2), new, count=1, flags=re.S)
    if n != 1: sys.exit("rsb-hx__item span not matched; aborting")
    note("Proposed now-lines: " + json.dumps([l["text"] for l in data["now"]], ensure_ascii=False))
    note("Cards: " + " | ".join(f'{p["word"]}: {p["title"]}' for p in data["pieces"]))
    if DRY:
        note("DRY RUN: nothing written."); return
    patch(new)
    chk = get_content()
    mm = re.search(r'data-rsb-hx-data="([^"]*)"', chk)
    good = 'data-rsb-hx="1"' in chk and mm and len(json.loads(html.unescape(mm.group(1)))["pieces"]) == 4
    if not good:
        patch(original)
        sys.exit("Hero refresh failed verification; restored previous version.")
    note("Hero updated.")

main()
