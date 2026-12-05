#!/usr/bin/env python3
"""Weekly site audit. Stdlib only. Env: ACCEPT=1 to accept current state as the new baseline.
Looks for exploit signs, exposed files, expiring certs, dead links and changes since the last approved baseline.
Writes report.md only if something needs attention (the workflow turns it into a GitHub issue = email)."""
import json, os, re, socket, ssl, time, urllib.request, urllib.error
from datetime import datetime, timezone
from urllib.parse import urljoin, urlparse

HERE = os.path.dirname(os.path.abspath(__file__))
BASE = os.path.join(HERE, "baseline.json")
SITES = ["raydraws.com", "shop.raydraws.com", "raysbeats.com", "raysnjays.com", "artbyraybrown.com",
         "designbyraybrown.com", "raymondsbrowniii.com", "ambertheauthor.com", "thebeshertgroup.com",
         "titastreats.com", "yourdreamstoreality.com", "jamilabrown.com", "thelovecraftingcompany.com",
         "cgstalents.com", "a-semble-it.com", "25degreesofstability.com"]
UA = "Mozilla/5.0 (compatible; rsb-audit/1.0)"
ACCEPT = os.environ.get("ACCEPT") == "1"
YEAR = datetime.now().year
EXPOSED = ["/.env", "/.git/config", "/configuration.php.bak", "/configuration.php~", "/configuration.php.save",
           "/wp-config.php.bak", "/phpinfo.php", "/info.php", "/backup.zip", "/site.zip", "/dump.sql", "/database.sql", "/error_log"]
PATTERNS = {
    "obfuscated JavaScript (eval of decoded text)": r"eval\(\s*(atob|unescape|string\.fromcharcode)",
    "document.write(unescape(...))": r"document\.write\(\s*unescape",
    "meta refresh redirect": r'<meta[^>]+http-equiv=["\']?refresh',
    "spam keywords on the page": r"\b(viagra|cialis|payday loans?|replica watches|online casino|porn)\b",
    "defacement text": r"(hacked by|defaced by|pwned by)",
}

def get(url, method="GET", n=300000):
    req = urllib.request.Request(url, method=method, headers={"User-Agent": UA})
    try:
        r = urllib.request.urlopen(req, timeout=25)
        return r.status, (r.read(n).decode("utf-8", "replace") if method == "GET" else "")
    except urllib.error.HTTPError as e: return e.code, ""
    except Exception: return 0, ""

def cert_days(host):
    try:
        with socket.create_connection((host, 443), timeout=15) as s:
            with ssl.create_default_context().wrap_socket(s, server_hostname=host) as t:
                exp = datetime.strptime(t.getpeercert()["notAfter"], "%b %d %H:%M:%S %Y %Z").replace(tzinfo=timezone.utc)
        return (exp - datetime.now(timezone.utc)).days
    except Exception: return None

def ext_hosts(body, host):
    out = set()
    for u in re.findall(r'<(?:script|iframe)[^>]+src=["\']([^"\']+)', body, re.I):
        if not u.startswith(("http", "//")): continue
        n = urlparse(u if u.startswith("http") else "https:" + u).netloc.lower()
        if n and n != host and not n.endswith("." + host): out.add(n)
    return sorted(out)

def audit(host, base):
    hi, lo, snap = [], [], {}
    st, body = get(f"https://{host}/")
    if st in (0, 403, 429, 503): time.sleep(45); st, body = get(f"https://{host}/")   # timeout, bot protection or rate limit: wait and retry once
    if st == 0: time.sleep(60); st, body = get(f"https://{host}/")   # slow shared host: one more try
    if st in (403, 429): return [], [f"blocked the audit bot (HTTP {st}); the daily check covers whether it is up"], snap
    if st == 0: return [], ["homepage did not answer the audit bot after 3 tries; the daily check covers whether it is up"], snap
    if st != 200: return [f"homepage returned {st}"], lo, snap
    low = body.lower()
    for name, rx in PATTERNS.items():
        if re.search(rx, low): hi.append(name)
    hosts = ext_hosts(body, host)
    t = re.search(r"<title[^>]*>(.*?)</title>", body, re.I | re.S)
    snap = {"ext_hosts": hosts, "title": re.sub(r"\s+", " ", t.group(1)).strip() if t else ""}
    old = base.get(host)
    if old:
        new = sorted(set(hosts) - set(old.get("ext_hosts", [])))
        if new: hi.append("NEW outside script/iframe source(s): " + ", ".join(new))
        if snap["title"] != old.get("title"): lo.append(f'page title changed: "{old.get("title")}" -> "{snap["title"]}"')
    d = cert_days(host)
    if d is None: lo.append("could not read the SSL certificate")
    elif d < 21: (hi if d < 7 else lo).append(f"SSL certificate expires in {d} days")
    if get(f"https://{host}/zz-rsb-no-such-page-7431")[0] != 200:   # skip catch-all sites
        for p in EXPOSED:
            s, b = get(f"https://{host}{p}", n=2000)
            if s == 200 and ("<html" not in b.lower()[:400] or "php version" in b.lower()): hi.append(f"exposed file reachable: {p}")
    seen, dead = set(), []
    for u in re.findall(r'<a[^>]+href=["\']([^"\']+)', body, re.I):
        if u.startswith(("#", "mailto:", "tel:", "javascript:")): continue
        full = urljoin(f"https://{host}/", u)
        if urlparse(full).netloc != host or full in seen: continue
        seen.add(full)
        if len(seen) > 40: break
        s, _ = get(full, "HEAD")
        if s in (405, 403, 0): s, _ = get(full, n=1000)
        if s in (404, 410) or s >= 500: dead.append(f"{u} ({s})")
    if dead: lo.append("dead links: " + "; ".join(dead[:8]) + (f" (+{len(dead)-8} more)" if len(dead) > 8 else ""))
    m = re.findall(r"(?:©|&copy;|copyright)[^0-9<]{0,20}((?:19|20)\d{2})(?:\s*[-–]\s*((?:19|20)\d{2}))?", low)
    if m:
        y = max(int(a[1] or a[0]) for a in m)
        if y < YEAR: lo.append(f"footer copyright year is {y}, not {YEAR}")
    return hi, lo, snap

def main():
    base = json.load(open(BASE)) if os.path.exists(BASE) else {}
    new_base, lines, flagged = dict(base), [], 0
    for h in SITES:
        time.sleep(3)
        hi, lo, snap = audit(h, base)
        if snap and (ACCEPT or h not in base): new_base[h] = snap
        print(("ISSUE " if hi else "note  " if lo else "ok    ") + h, flush=True)
        if hi or lo:
            flagged += 1; lines.append(f"### {h}")
            lines += [f"- **{x}**" for x in hi] + [f"- {x}" for x in lo]
    json.dump(new_base, open(BASE, "w"), indent=1, sort_keys=True)
    if lines:
        open("report.md", "w").write("Weekly site audit. Bold = look at it today, plain = tidy when convenient.\n\n" + "\n".join(lines) +
            "\n\nIf a change is expected (e.g. you added an analytics script), accept it by running the Weekly audit workflow with accept=1.\n")
    print("flagged sites:", flagged)

if __name__ == "__main__":
    main()
