#!/usr/bin/env python3
"""Builds one Word file with every From the Walk entry: dated, word-counted, newest first.
Reads the public journal, so no token is needed. Usage: python walk_script.py [out.docx]"""
import html, re, sys, urllib.request
from html.parser import HTMLParser
from datetime import datetime
from docx import Document
from docx.shared import Pt

SITE = "https://www.raymondsbrowniii.com"
def get(u):
    return urllib.request.urlopen(urllib.request.Request(u, headers={"User-Agent": "walk-script/1.0"}), timeout=30).read().decode("utf-8", "replace")

class Body(HTMLParser):
    SKIP = {"script", "style", "figure", "figcaption", "video", "nav", "form", "button"}
    def __init__(self): super().__init__(); self.depth = 0; self.skip = 0; self.paras = []; self.cur = []; self.on = False; self.title = None; self.date = None; self._h1 = False
    def handle_starttag(self, t, a):
        a = dict(a)
        if t == "time" and not self.date and a.get("datetime"): self.date = a["datetime"][:10]
        if a.get("itemprop") == "articleBody" and not self.on: self.on = True; self.depth = 1; return
        if self.on:
            if t in self.SKIP: self.skip += 1
            if t not in ("br", "img", "hr", "input", "meta", "link"): self.depth += 1
            if t == "br": self.cur.append("\n")
    def handle_startendtag(self, t, a):
        if self.on and t == "br": self.cur.append(" ")
    def handle_endtag(self, t):
        if not self.on: return
        if t in ("br", "img", "hr", "input", "meta", "link"): return
        if t in self.SKIP and self.skip: self.skip -= 1
        if t in ("p", "div", "li", "h2", "h3", "h4", "blockquote"): self.flush()
        self.depth -= 1
        if self.depth <= 0: self.on = False; self.flush()
    def handle_data(self, d):
        if self.on and not self.skip: self.cur.append(d)
    def flush(self):
        s = re.sub(r"\s+", " ", "".join(self.cur)).strip()
        if s: self.paras.append(s)
        self.cur = []

def entries():
    seen = {}
    for page in ("/journal", "/journal?start=10", "/journal?start=20"):
        try: h = get(SITE + page)
        except Exception: continue
        for m in re.finditer(r'/journal/(from-the-walk-(\d{3})-[a-z0-9-]+)', h): seen[int(m.group(2))] = m.group(1)
    out = []
    for n, alias in sorted(seen.items(), reverse=True):
        h = get(f"{SITE}/journal/{alias}")
        p = Body(); p.feed(h)
        title = html.unescape(re.search(r"<title>(.*?)</title>", h, re.S).group(1)).split(" - ")[0].split(" | ")[0].strip()
        p.paras = [x for x in p.paras if x != "More from the walk" and not x.startswith("MORNING WALK")]
        text = " ".join(p.paras)
        out.append(dict(n=n, title=title, date=p.date or "", paras=p.paras, words=len(text.split()), url=f"{SITE}/journal/{alias}"))
    return out

def nice(d):
    try: return datetime.fromisoformat(d).strftime("%b %-d, %Y")
    except Exception: return d or "date n/a"

def build(es, path, extra=None):
    doc = Document(); doc.styles["Normal"].font.name = "Calibri"; doc.styles["Normal"].font.size = Pt(11)
    doc.add_heading("From the Walk: the written script", 0)
    total = sum(e["words"] for e in es)
    doc.add_paragraph(f"{len(es)} published entries, {total:,} words. Newest first. Built {datetime.now().strftime('%b %-d, %Y')} from raymondsbrowniii.com.")
    t = doc.add_table(rows=1, cols=4); t.style = "Light Grid Accent 1"
    for c, h in zip(t.rows[0].cells, ("No.", "Date", "Title", "Words")): c.text = h
    for e in es:
        r = t.add_row().cells; r[0].text = str(e["n"]); r[1].text = nice(e["date"]); r[2].text = e["title"]; r[3].text = f"{e['words']:,}"
    if extra: es = [extra] + es
    for e in es:
        doc.add_page_break()
        doc.add_heading(f"No. {e['n']}: {e['title']}", 1)
        meta = f"{nice(e['date'])}  ·  {e['words']:,} words" + ("  ·  " + e["note"] if e.get("note") else "")
        doc.add_paragraph(meta).runs[0].italic = True
        for para in e["paras"]: doc.add_paragraph(para)
    doc.save(path)

if __name__ == "__main__":
    es = entries(); out = sys.argv[1] if len(sys.argv) > 1 else "from-the-walk-script.docx"
    build(es, out); print(len(es), "entries,", sum(e["words"] for e in es), "words ->", out)
