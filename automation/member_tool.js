/* Member tool frame. Lives on the bridge. A Joomla article holds <div id="mh-tool" data-home="/members-home.html"> and one script tag.
   It shows one management page (line-up, settings, shout-outs) inside the client's own site, under their header, with a way back. */
(function () {
  var box = document.getElementById("mh-tool");
  if (!box) { return; }
  var p = new URLSearchParams(location.search);
  var tool = p.get("tool") || "";
  var k = p.get("k") || "";
  var pages = { lineup: ["lineup.php", "My line-up"], settings: ["settings.php", "My settings"], res: ["answer.php", "Add a resource shout-out"] };
  var home = box.getAttribute("data-home") || "/";
  var back = '<a href="' + home.replace(/"/g, "") + '" style="display:inline-flex;align-items:center;gap:6px;background:#1f4d2e;color:#fff;text-decoration:none;font:700 15px system-ui,sans-serif;border-radius:999px;padding:10px 18px">&larr; Back to your member home</a>';
  if (!pages[tool] || !/^[a-f0-9]{32}$/.test(k)) {
    box.innerHTML = "<p>This page is just for members. Please open it from your member home.</p><p>" + back + "</p>";
    return;
  }
  var src = "https://bridge.raymondsbrowniii.com/amber/" + pages[tool][0] + "?k=" + k + (tool === "res" ? "&only=res" : "");
  box.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 12px">' + back + '<b style="font:800 18px system-ui,sans-serif;color:#1d1d1b">' + pages[tool][1] + "</b></div>";
  var f = document.createElement("iframe");
  f.src = src;
  f.title = pages[tool][1];
  f.style.cssText = "width:100%;border:0;display:block;background:#fff;border-radius:14px;height:" + (window.innerWidth >= 992 ? 1300 : 1700) + "px";
  box.appendChild(f);
  var bt = document.createElement("div");
  bt.style.cssText = "margin:12px 0 0";
  bt.innerHTML = back;
  box.appendChild(bt);
})();
