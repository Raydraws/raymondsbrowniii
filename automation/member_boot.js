/* Member Home loader. Lives on the bridge; the Joomla article only holds <div id="mh-box" data-k="..."> and a script tag.
   Loads the page right away (greeting "there"), swaps in the first name when Joomla's profile page answers,
   and retries a stalled or dropped request instead of giving up. */
(function () {
  var b = document.getElementById("mh-box");
  if (!b) { return; }
  var k = b.getAttribute("data-k");
  var root = b.getAttribute("data-base") || "";
  if (!/^https:\/\/bridge\.raymondsbrowniii\.com\/[a-z0-9_-]+\/$/.test(root)) { root = "https://bridge.raymondsbrowniii.com/amber/"; } // only this bridge, one client folder
  var base = root + "member.php?k=" + encodeURIComponent(k) + "&frag=1&n=there";
  var who = "", user = ""; // first name and username of whoever is logged in (from Joomla's profile page)
  var st = document.createElement("style");
  st.textContent = ".pagenavigation{display:none!important}";
  document.head.appendChild(st);
  function csrf() {
    try {
      var o = document.querySelector("script.joomla-script-options");
      return JSON.parse(o.textContent)["csrf.token"] || "";
    } catch (e) { return ""; }
  }
  var BTN = "border:2px solid #1d1d1b;background:#fff;color:#1d1d1b;font:700 14px system-ui,sans-serif;border-radius:999px;padding:8px 16px;cursor:pointer";
  function q(sel) { return b.querySelector(sel); }
  function seen() { try { localStorage.setItem("mhTour", "1"); } catch (e) {} }
  var STEPS = [
    { t: "Welcome to your member home", x: "This is your home base after you log in. It is a growing project: new tools will be added over time, and they will show up right here when they are ready. Here is a quick look around." },
    { sel: ".mh h1", t: "Your home page", x: "You will land here every time you log in. Tap Help at the top right whenever you want this tour again." },
    { sel: "#dbar", t: "The Design by Ray Brown toolbar", x: "Updates, member deals and events from Ray will appear here. Tap Minimize to tuck it away, and Open the DBRB Toolbar to bring it back." },
    { sel: ".mstats", t: "Your numbers", x: "Answers posted so far, answers waiting in the kitty (saved up for busy days), and your day streak." },
    { sel: ".nxt", t: "Posting next", x: "A peek at what goes out next, so you always know what is coming." },
    { sel: ".mt", t: "Your tools", x: "Everything you can do from here lives in these boxes. Tap Open on any of them. More tools will appear in this space as they are built." },
    { sel: "#dbar label.ob", t: "Message Ray", x: "Have a question or want something changed? Tap this button and write to Ray without leaving the page." },
    { sel: ".acct", t: "Your account", x: "Your plan and renewal date live here, along with your project start date, balance and invoices when there is something to show. Tap Need a hand? any time." },
    { t: "You are all set", x: "That is the whole tour. Tap Help at the top right to see it again. We will keep adding to this page." }
  ];
  function tour() {
    if (document.getElementById("mh-tour")) { return; }
    var live = STEPS.filter(function (s) { return !s.sel || q(s.sel); });
    var i = 0;
    var ov = document.createElement("div");
    ov.id = "mh-tour";
    ov.style.cssText = "position:fixed;inset:0;z-index:100000";
    var sp = document.createElement("div");
    sp.style.cssText = "position:fixed;border-radius:14px;box-shadow:0 0 0 9999px rgba(0,0,0,.62);pointer-events:none;transition:all .2s";
    var cd = document.createElement("div");
    cd.setAttribute("role", "dialog");
    cd.setAttribute("aria-label", "Page tour");
    cd.style.cssText = "position:fixed;background:#fff;color:#1d1d1b;border-top:6px solid #ff3c00;border-radius:16px 16px 16px 36px;padding:18px 20px;width:min(360px,calc(100vw - 24px));box-shadow:0 14px 44px rgba(0,0,0,.45);font:15px/1.45 system-ui,sans-serif";
    ov.appendChild(sp);
    ov.appendChild(cd);
    document.body.appendChild(ov);
    function end() {
      seen();
      window.removeEventListener("resize", place);
      window.removeEventListener("scroll", place, true);
      document.removeEventListener("keydown", key);
      ov.remove();
    }
    function key(e) {
      if (e.key === "Escape") { end(); }
      else if (e.key === "ArrowRight") { go(1); }
      else if (e.key === "ArrowLeft") { go(-1); }
    }
    function go(d) {
      var n = i + d;
      if (n < 0) { return; }
      if (n >= live.length) { end(); return; }
      i = n;
      draw();
    }
    function draw() {
      var s = live[i];
      if (s.sel && s.sel.indexOf("#dbar") === 0) { var db = document.getElementById("dbar"); if (db) { db.open = true; } }
      cd.innerHTML = '<div style="font-size:12px;font-weight:700;letter-spacing:.06em;color:#ff3c00;text-transform:uppercase;margin-bottom:4px">Step ' + (i + 1) + " of " + live.length + '</div><div style="font-weight:800;font-size:18px;margin-bottom:6px"></div><div></div>'
        + '<div style="display:flex;gap:8px;align-items:center;margin-top:14px;flex-wrap:wrap"><button type="button" data-a="skip" style="border:0;background:none;color:#555;text-decoration:underline;cursor:pointer;font:inherit;padding:8px 0">Skip</button><span style="flex:1"></span>'
        + (i > 0 ? '<button type="button" data-a="back" style="' + BTN + '">Back</button>' : "")
        + '<button type="button" data-a="next" style="border:0;background:#ff3c00;color:#fff;font:700 14px system-ui,sans-serif;border-radius:999px;padding:9px 18px;cursor:pointer">' + (i === live.length - 1 ? "Done" : "Next") + "</button></div>";
      cd.children[1].textContent = s.t;
      cd.children[2].textContent = s.x;
      cd.onclick = function (e) {
        var a = e.target && e.target.getAttribute && e.target.getAttribute("data-a");
        if (a === "next") { go(1); } else if (a === "back") { go(-1); } else if (a === "skip") { end(); }
      };
      var el = s.sel ? q(s.sel) : null;
      if (el) {
        if (window.innerWidth < 700) { el.scrollIntoView({ block: "start", behavior: "instant" }); window.scrollBy(0, -70); }
        else { el.scrollIntoView({ block: "center", behavior: "instant" }); }
      }
      place();
      var nb = cd.querySelector('[data-a="next"]');
      if (nb) { nb.focus(); }
    }
    function place() {
      var s = live[i], el = s && s.sel ? q(s.sel) : null;
      var vw = window.innerWidth, vh = window.innerHeight, cw = cd.offsetWidth, ch = cd.offsetHeight;
      if (!el) {
        sp.style.cssText += ";left:50%;top:50%;width:0;height:0";
        cd.style.left = Math.max(12, (vw - cw) / 2) + "px";
        cd.style.top = Math.max(12, (vh - ch) / 2) + "px";
        return;
      }
      var r = el.getBoundingClientRect();
      sp.style.left = (r.left - 6) + "px";
      sp.style.top = (r.top - 6) + "px";
      sp.style.width = (r.width + 12) + "px";
      sp.style.height = (r.height + 12) + "px";
      var left = Math.min(Math.max(12, r.left), vw - cw - 12);
      var top;
      if (vw < 700 || r.height > vh * 0.55) { top = vh - ch - 12; }
      else if (r.bottom + 14 + ch < vh) { top = r.bottom + 14; }
      else if (r.top - 14 - ch > 0) { top = r.top - 14 - ch; }
      else { top = vh - ch - 12; }
      cd.style.left = left + "px";
      cd.style.top = Math.max(12, top) + "px";
    }
    window.addEventListener("resize", place);
    window.addEventListener("scroll", place, true);
    document.addEventListener("keydown", key);
    draw();
  }
  function tools() {
    var mh = q(".mh");
    if (!mh || q(".mh-tools")) { return; }
    var w = document.createElement("div");
    w.className = "mh-tools";
    w.style.cssText = "float:right;display:flex;gap:8px;align-items:flex-start;margin:0 0 8px 12px";
    var hb = document.createElement("button");
    hb.type = "button";
    hb.textContent = "Help";
    hb.style.cssText = BTN;
    hb.onclick = tour;
    w.appendChild(hb);
    var t = csrf();
    if (t) {
      var f = document.createElement("form");
      f.className = "mh-out";
      f.method = "post";
      f.action = "/index.php?option=com_users&task=user.logout";
      f.style.cssText = "margin:0";
      f.innerHTML = '<input type="hidden" name="' + t + '" value="1"><input type="hidden" name="return" value="' + btoa("/") + '"><button type="submit" style="' + BTN + '">Log out</button>';
      w.appendChild(f);
    }
    mh.insertBefore(w, mh.firstChild);
    var first = true;
    try { first = localStorage.getItem("mhTour") !== "1"; } catch (e) {}
    if (first) { setTimeout(tour, 700); }
  }
  function hi() {
    var h = b.getElementsByTagName("h1")[0];
    if (h && who && h.firstChild) { h.firstChild.nodeValue = "Hi " + who + "!"; }
  }
  function tf(url, ms, opt) {
    var c = new AbortController();
    var t = setTimeout(function () { c.abort(); }, ms);
    opt = opt || {};
    opt.signal = c.signal;
    return fetch(url, opt).then(function (r) { clearTimeout(t); return r; }, function (e) { clearTimeout(t); throw e; });
  }
  function load(n) {
    var u = base + (who ? "&n=" + encodeURIComponent(who) : "") + (user ? "&u=" + encodeURIComponent(user) : "");
    tf(u, 9000).then(function (r) {
      if (!r.ok) { throw new Error("status"); }
      return r.text();
    }).then(function (h) {
      b.innerHTML = h;
      hi();
      tools();
    }).catch(function () {
      if (n < 4) { setTimeout(function () { load(n + 1); }, 1500); }
      else { b.innerHTML = "<p>Could not load. Please refresh the page.</p>"; }
    });
  }
  function prof(n) {
    tf("/index.php?option=com_users&view=profile", 15000, { credentials: "same-origin" }).then(function (r) { return r.text(); }).then(function (t) {
      var d = new DOMParser().parseFromString(t, "text/html");
      var m = (d.body.textContent || "").match(/Name:\s*(.+?)\s*Username:/);
      if (m) { who = m[1].trim().split(" ")[0]; hi(); }
      var un = (d.body.textContent || "").match(/Username:\s*(\S+)/);
      if (un) { user = un[1]; }
      if ((m || un) && !frame) { load(0); } // reload once with who is signed in, so per-person items (like a proposal) show for the right people
    }).catch(function () { if (n < 2) { prof(n + 1); } });
  }
  /* Tools that live on the bridge (My files, Edit my page) open right here inside the site, in place of the member home,
     with a Back button above them. The browser's own Back button works too. */
  var ORIGIN = "https://bridge.raymondsbrowniii.com", frame = null;
  function backHome() {
    if (!frame) { return; }
    frame = null;
    b.innerHTML = "<p>Loading your member home...</p>";
    load(0);
    b.scrollIntoView({ block: "start" });
  }
  function openTool(url, title) {
    b.innerHTML = '<div class="mh-in" style="margin:0 0 14px"><button type="button" class="mh-back" style="' + BTN + '">\u2190 Back to your member home</button></div>'
      + '<iframe style="display:block;width:100%;height:85vh;min-height:520px;border:0;border-radius:14px;background:#f5f5f2" allow="fullscreen"></iframe>';
    frame = b.querySelector("iframe");
    frame.title = title;
    frame.src = url;
    b.querySelector(".mh-back").onclick = function () { if (history.state && history.state.mhTool) { history.back(); } else { backHome(); } };
    try { history.pushState({ mhTool: 1 }, ""); } catch (e) {}
    b.scrollIntoView({ block: "start" });
  }
  window.addEventListener("popstate", function () { backHome(); });
  window.addEventListener("message", function (e) {
    if (e.origin !== ORIGIN || !frame || e.source !== frame.contentWindow) { return; }
    var h = e.data && e.data.mhH;
    if (typeof h === "number" && h > 200 && h < 200000) { frame.style.height = Math.ceil(h) + "px"; }
  });
  b.addEventListener("click", function (e) {
    var a = e.target && e.target.closest ? e.target.closest("a") : null;
    if (!a || !b.contains(a)) { return; }
    var href = a.href || "";
    if (href.indexOf(root) !== 0 || !/\/(files|pages)\.php\?/.test(href)) { return; }
    e.preventDefault();
    var t = a.closest(".t"), h2 = t ? t.querySelector("h2") : null;
    openTool(href, h2 ? h2.textContent.trim() : "Member tool");
  });
  load(0);
  prof(0);
})();
