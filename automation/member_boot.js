/* Member Home loader. Lives on the bridge; the Joomla article only holds <div id="mh-box" data-k="..."> and a script tag.
   Loads the page right away (greeting "there"), swaps in the first name when Joomla's profile page answers,
   and retries a stalled or dropped request instead of giving up. */
(function () {
  var b = document.getElementById("mh-box");
  if (!b) { return; }
  var k = b.getAttribute("data-k");
  var base = "https://bridge.raymondsbrowniii.com/amber/member.php?k=" + encodeURIComponent(k) + "&frag=1&n=there";
  var who = "";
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
    tf(base, 9000).then(function (r) {
      if (!r.ok) { throw new Error("status"); }
      return r.text();
    }).then(function (h) {
      b.innerHTML = h;
      hi();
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
    }).catch(function () { if (n < 2) { prof(n + 1); } });
  }
  load(0);
  prof(0);
})();
