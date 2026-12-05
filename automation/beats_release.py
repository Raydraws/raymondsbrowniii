#!/usr/bin/env python3
"""Daily beat release. Stdlib only. Env: SHOPIFY_TOKEN, SHOPIFY_STORE, DRY_RUN (default 1).
Publishes DRAFT products tagged `queue` whose `released:YYYY-MM-DD` tag is today or earlier (America/New_York):
preview URL must return 200 -> drop `queue` and `members`, set ACTIVE, publish to both sales channels, verify in products.json.
Then rotates the free shelf (runs every day, even with nothing due): non-members hear only FREE_SLOTS beats.
The newest released beats stay free; any older free beat gets the `members` tag. The newest free beat carries
the `genre:latest release` tag, which the site's custom.css turns into the "Latest" stroke + badge.
Exit 1 if anything was held or failed, so GitHub emails the owner."""
import json, os, sys, urllib.request, urllib.error
from datetime import datetime
from zoneinfo import ZoneInfo

STORE = os.environ.get("SHOPIFY_STORE", "1ybdai-hd.myshopify.com")
TOKEN = os.environ.get("SHOPIFY_TOKEN", "")
VER = os.environ.get("SHOPIFY_API_VERSION", "2026-10")
DRY = os.environ.get("DRY_RUN", "1") != "0"
PUBS = ["gid://shopify/Publication/119091691591", "gid://shopify/Publication/119091789895"]
FEED = "https://shop.raydraws.com/collections/beats/products.json?limit=250"
ACCESS = ""
FREE_SLOTS = int(os.environ.get("FREE_SLOTS", "3"))
# genre:latest release (not plain "latest") so the site's existing card code puts it in data-tags; CSS styles that
LATEST = "genre:latest release"
BEATS_Q = "status:active product_type:'Music - Beat License'"
TODAY = datetime.now(ZoneInfo("America/New_York")).date().isoformat()
log = lambda *a: print(*a, flush=True)

def get_token():
    """Dev Dashboard apps: swap client id + secret for a short-lived token. Falls back to SHOPIFY_TOKEN."""
    cid, sec = os.environ.get("SHOPIFY_CLIENT_ID", ""), os.environ.get("SHOPIFY_CLIENT_SECRET", "")
    if not (cid and sec): return TOKEN
    body = json.dumps({"client_id": cid, "client_secret": sec, "grant_type": "client_credentials"}).encode()
    req = urllib.request.Request(f"https://{STORE}/admin/oauth/access_token", data=body, method="POST",
        headers={"Content-Type": "application/json", "User-Agent": "rsb-automation/1.0"})
    try:
        return json.loads(urllib.request.urlopen(req, timeout=30).read())["access_token"]
    except urllib.error.HTTPError as e:
        raise SystemExit(f"Token exchange failed, HTTP {e.code}: {e.read().decode()[:300]}")

def gql(q, v=None):
    req = urllib.request.Request(f"https://{STORE}/admin/api/{VER}/graphql.json",
        data=json.dumps({"query": q, "variables": v or {}}).encode(), method="POST",
        headers={"Content-Type": "application/json", "X-Shopify-Access-Token": ACCESS, "User-Agent": "rsb-automation/1.0"})
    try:
        r = json.loads(urllib.request.urlopen(req, timeout=30).read())
    except urllib.error.HTTPError as e:
        raise SystemExit(f"HTTP {e.code}: {e.read().decode()[:400]}")
    if r.get("errors"): raise SystemExit(f"GraphQL errors: {json.dumps(r['errors'])[:500]}")
    return r["data"]

def mut(q, v, key):
    d = gql(q, v)[key]
    if d.get("userErrors"): raise RuntimeError(json.dumps(d["userErrors"])[:400])
    return d

def head_ok(url):
    try:
        req = urllib.request.Request(url, method="HEAD", headers={"User-Agent": "rsb-automation/1.0"})
        return urllib.request.urlopen(req, timeout=20).status == 200
    except Exception:
        return False

def tag_val(tags, prefix):
    for t in tags:
        if t.startswith(prefix): return t[len(prefix):]

def tag(pid, tags, add=True):
    key = "tagsAdd" if add else "tagsRemove"
    mut("mutation($id:ID!,$t:[String!]!){%s(id:$id,tags:$t){userErrors{message}}}" % key, {"id": pid, "t": tags}, key)

def rotate_free():
    """Keep exactly the FREE_SLOTS most recently published free beats open; lock older ones; move `latest`."""
    nodes = gql('query($q:String!){ products(first:100, query:$q) { nodes { id title tags publishedAt } } }', {"q": BEATS_Q})["products"]["nodes"]
    free = sorted([p for p in nodes if "members" not in p["tags"] and p.get("publishedAt")],
                  key=lambda p: p["publishedAt"], reverse=True)
    keep, lock = free[:FREE_SLOTS], free[FREE_SLOTS:]
    log("free shelf:", ", ".join(p["title"] for p in keep) or "(none)")
    newest = keep[0]["id"] if keep else None
    for p in lock:
        log(("DRY would lock:" if DRY else "locked (members):"), p["title"])
        if not DRY: tag(p["id"], ["members"])
    for p in nodes:
        has = LATEST in p["tags"]
        if p["id"] == newest and not has:
            log(("DRY would badge:" if DRY else "latest badge ->"), p["title"])
            if not DRY: tag(p["id"], [LATEST])
        elif p["id"] != newest and has:
            if not DRY: tag(p["id"], [LATEST, "genre:latest", "latest"], add=False)

def main():
    global ACCESS
    ACCESS = get_token()
    if not ACCESS: raise SystemExit("No Shopify credentials set")
    log("beats", TODAY, "DRY" if DRY else "LIVE")
    nodes = gql('{ products(first:100, query:"status:draft tag:queue") { nodes { id title handle tags } } }')["products"]["nodes"]
    due = []
    for p in nodes:
        d = tag_val(p["tags"], "released:")
        if d and d <= TODAY: due.append(p)
    problems = []
    if not due: log("nothing due")
    for p in sorted(due, key=lambda x: tag_val(x["tags"], "released:")):
        prev = tag_val(p["tags"], "preview:")
        if not prev or not head_ok(prev):
            log("HELD (no preview):", p["title"]); problems.append(p["title"]); continue
        if DRY: log("DRY would release:", p["title"]); continue
        try:
            mut("mutation($id:ID!,$t:[String!]!){tagsRemove(id:$id,tags:$t){userErrors{message}}}", {"id": p["id"], "t": ["queue"]}, "tagsRemove")
            # new drops go on the free shelf; rotate_free() then locks the oldest free beat
            mut("mutation($id:ID!,$t:[String!]!){tagsRemove(id:$id,tags:$t){userErrors{message}}}", {"id": p["id"], "t": ["members"]}, "tagsRemove")
            mut("mutation($p:ProductUpdateInput!){productUpdate(product:$p){userErrors{message}}}", {"p": {"id": p["id"], "status": "ACTIVE"}}, "productUpdate")
            mut("mutation($id:ID!,$i:[PublicationInput!]!){publishablePublish(id:$id,input:$i){userErrors{message}}}",
                {"id": p["id"], "i": [{"publicationId": x} for x in PUBS]}, "publishablePublish")
        except Exception as e:
            log("FAILED:", p["title"], e); problems.append(p["title"]); continue
        feed = json.loads(urllib.request.urlopen(urllib.request.Request(FEED, headers={"User-Agent": "rsb-automation/1.0"}), timeout=30).read())
        if any(x["handle"] == p["handle"] for x in feed["products"]): log("released:", p["title"])
        else: log("released but not yet in feed:", p["title"])
    try:
        rotate_free()
    except Exception as e:
        log("ROTATE FAILED:", e); problems.append("free-shelf rotation")
    if problems: sys.exit("Held/failed: " + ", ".join(problems))

if __name__ == "__main__":
    main()
