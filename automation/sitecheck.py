#!/usr/bin/env python3
"""Daily homepage check. Stdlib only. Exit 1 (GitHub emails the owner) if any site is down, errors, is nearly empty, or shows defacement text."""
import sys, time, urllib.request, urllib.error

SITES = ["raydraws.com", "shop.raydraws.com", "raysbeats.com", "raysnjays.com", "artbyraybrown.com",
         "designbyraybrown.com", "raymondsbrowniii.com", "ambertheauthor.com", "thebeshertgroup.com",
         "titastreats.com", "yourdreamstoreality.com", "jamilabrown.com", "thelovecraftingcompany.com",
         "cgstalents.com", "a-semble-it.com", "25degreesofstability.com"]
BAD = ["hacked by", "defaced by", "pwned by", "owned by", "this site has been hacked"]
UA = "Mozilla/5.0 (compatible; rsb-sitecheck/1.0)"

def check(host):
    try:
        r = urllib.request.urlopen(urllib.request.Request("https://" + host + "/", headers={"User-Agent": UA}), timeout=25)
        body = r.read(400000).decode("utf-8", "replace"); low = body.lower()
        if r.status != 200: return f"HTTP {r.status}"
        if len(body) < 1500 or "<html" not in low: return f"nearly empty page ({len(body)} bytes)"
        for b in BAD:
            if b in low: return f'contains "{b}"'
        return None
    except urllib.error.HTTPError as e: return f"HTTP {e.code}"
    except Exception as e: return f"{type(e).__name__}: {str(e)[:80]}"

def main():
    bad = {}
    for h in SITES:
        err = check(h)
        if err: time.sleep(10); err = check(h)   # one retry before calling it down
        print(("DOWN " if err else "ok   ") + h + (f"  {err}" if err else ""), flush=True)
        if err: bad[h] = err
    if bad: sys.exit("PROBLEM: " + "; ".join(f"{h} ({e})" for h, e in bad.items()))

if __name__ == "__main__":
    main()
