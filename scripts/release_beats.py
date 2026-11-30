#!/usr/bin/env python3
"""Release queued beats on shop.raydraws.com on their release date - no Claude needed.

A beat is "queued" when it is a DRAFT product in the Beats collection with the tag
"queue" and a tag "released:YYYY-MM-DD". On or after that date (America/New_York)
this script:
  1. checks the preview MP3 from its "preview:<url>" tag answers 200 (else HOLD),
  2. removes "queue", adds "members" (Ray: only 3 beats are open to non-members),
  3. sets the product ACTIVE and publishes it to Online Store + Shop.

Env:
  SHOPIFY_ADMIN_TOKEN  (secret) Admin API token from a Shopify custom app with
                       read_products, write_products, read_publications, write_publications
  SHOPIFY_STORE        myshopify domain, default 1ybdai-hd.myshopify.com
  DRY_RUN              1/true = print what would happen, write nothing
"""
import os, sys, json, datetime as dt, urllib.request, urllib.error
from zoneinfo import ZoneInfo

STORE = os.environ.get("SHOPIFY_STORE", "1ybdai-hd.myshopify.com")
TOKEN = os.environ.get("SHOPIFY_ADMIN_TOKEN", "")
DRY = os.environ.get("DRY_RUN", "0").lower() in ("1", "true")
API = f"https://{STORE}/admin/api/2025-10/graphql.json"
BEATS = "gid://shopify/Collection/292799217735"
PUBLICATIONS = ["gid://shopify/Publication/119091691591",  # Online Store
                "gid://shopify/Publication/119091789895"]  # Shop
ET = ZoneInfo("America/New_York")
UA = "Mozilla/5.0 (compatible; CollectiveBeatRelease)"


def note(msg):
    print("::notice::" + str(msg).replace("\n", "%0A")[:900])


def gql(query, variables=None):
    body = json.dumps({"query": query, "variables": variables or {}}).encode()
    r = urllib.request.Request(API, data=body, method="POST", headers={
        "Content-Type": "application/json", "X-Shopify-Access-Token": TOKEN, "User-Agent": UA})
    with urllib.request.urlopen(r, timeout=30) as resp:
        out = json.loads(resp.read())
    if out.get("errors"):
        raise RuntimeError(json.dumps(out["errors"])[:800])
    return out["data"]


def user_errors(data, key):
    errs = (data.get(key) or {}).get("userErrors") or []
    if errs:
        raise RuntimeError(f"{key}: {json.dumps(errs)[:600]}")


def url_ok(url):
    try:
        r = urllib.request.Request(url, headers={"User-Agent": UA, "Range": "bytes=0-0"})
        with urllib.request.urlopen(r, timeout=20) as resp:
            return resp.status in (200, 206)
    except Exception:
        return False


QUEUED = """query($after: String) {
  products(first: 100, after: $after, query: "tag:queue AND status:draft") {
    pageInfo { hasNextPage endCursor }
    nodes { id title handle tags collections(first: 10) { nodes { id } } }
  }
}"""


def queued_beats():
    after, out = None, []
    while True:
        d = gql(QUEUED, {"after": after})["products"]
        for p in d["nodes"]:
            if any(c["id"] == BEATS for c in p["collections"]["nodes"]):
                out.append(p)
        if not d["pageInfo"]["hasNextPage"]:
            return out
        after = d["pageInfo"]["endCursor"]


def tag_value(tags, prefix):
    for t in tags:
        if t.startswith(prefix):
            return t[len(prefix):].strip()
    return None


def release(p):
    pid = p["id"]
    user_errors(gql("""mutation($id: ID!, $tags: [String!]!) {
        tagsRemove(id: $id, tags: $tags) { userErrors { field message } } }""",
                    {"id": pid, "tags": ["queue"]}), "tagsRemove")
    user_errors(gql("""mutation($id: ID!, $tags: [String!]!) {
        tagsAdd(id: $id, tags: $tags) { userErrors { field message } } }""",
                    {"id": pid, "tags": ["members"]}), "tagsAdd")
    user_errors(gql("""mutation($p: ProductUpdateInput!) {
        productUpdate(product: $p) { userErrors { field message } } }""",
                    {"p": {"id": pid, "status": "ACTIVE"}}), "productUpdate")
    user_errors(gql("""mutation($id: ID!, $input: [PublicationInput!]!) {
        publishablePublish(id: $id, input: $input) { userErrors { field message } } }""",
                    {"id": pid, "input": [{"publicationId": x} for x in PUBLICATIONS]}),
                "publishablePublish")


def main():
    if not TOKEN:
        print("::warning::SHOPIFY_ADMIN_TOKEN secret is not set yet; skipping (nothing released)")
        return 0
    today = dt.datetime.now(ET).date()
    released, held, waiting = [], [], []
    for p in queued_beats():
        raw = tag_value(p["tags"], "released:")
        try:
            due = dt.date.fromisoformat(raw) if raw else None
        except ValueError:
            due = None
        if due is None:
            held.append(f"{p['title']} (no valid released: tag)")
            continue
        if due > today:
            waiting.append(f"{p['title']} {due}")
            continue
        preview = tag_value(p["tags"], "preview:")
        if not preview or not url_ok(preview):
            held.append(f"{p['title']} (preview missing or not 200)")
            continue
        if DRY:
            released.append(f"{p['title']} [dry run]")
            continue
        try:
            release(p)
            released.append(p["title"])
        except Exception as e:
            held.append(f"{p['title']} ({e})")
    note(f"Today {today} ET | released: {released or 'none'} | held: {held or 'none'} | "
         f"still queued: {len(waiting)}")
    summary = os.environ.get("GITHUB_STEP_SUMMARY")
    if summary:
        with open(summary, "a") as f:
            f.write(f"### Beat release {today}\n\n")
            f.write("**Released:** " + (", ".join(released) or "none") + "\n\n")
            f.write("**Held:** " + (", ".join(held) or "none") + "\n\n")
            f.write("**Still queued:** " + (", ".join(waiting) or "none") + "\n")
    # A held beat fails the run, so GitHub emails Ray.
    return 1 if held else 0


if __name__ == "__main__":
    sys.exit(main())
