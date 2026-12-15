/* Member tool frame. Lives on the bridge. A Joomla article holds <div id="mh-tool" data-home="/members-home.html"> and one script tag.
   It shows one management page (line-up, settings, shout-outs) inside the client's own site, under their header, with a way back. */
(function () {
  var box = document.getElementById("mh-tool");
  if (!box) { return; }
  var p = new URLSearchParams(location.search);
  var tool = p.get("tool") || "";
  var k = p.get("k") || "";
  var pages = { specials: ["specials.php", "Daily upcoming specials"], lineup: ["lineup.php", "My line-up"], settings: ["settings.php", "Post ending settings"], res: ["answer.php", "Add a resource shout-out"], animate: ["animate.php", "Animate a post"] };
  var home = box.getAttribute("data-home") || "/";
  var back = '<a href="' + home.replace(/"/g, "") + '" style="display:inline-flex;align-items:center;gap:6px;background:#1e3550;color:#fff;text-decoration:none;font:700 15px system-ui,sans-serif;border-radius:999px;padding:10px 18px">&larr; Back to your member home</a>';
  if (!pages[tool] || !/^[a-f0-9]{32}$/.test(k)) {
    box.innerHTML = '<div style="padding:28px 20px;max-width:720px;margin:0 auto;box-sizing:border-box;font:17px/1.5 system-ui,sans-serif;color:#222"><p style="margin:0 0 18px">This page is just for members. Please open it from your member home.</p><p style="margin:0">' + back + "</p></div>";
    return;
  }
  var src = "https://bridge.raymondsbrowniii.com/titas/" + pages[tool][0] + "?k=" + k + (tool === "res" ? "&only=res" : "");
  box.innerHTML = ""; // the tool sits flush under the site header, so its clouds join the header; the way back is in the right panel (below the tool on phones)
  var f = document.createElement("iframe");
  f.src = src;
  f.title = pages[tool][1];
  f.style.cssText = "width:100%;border:0;display:block;background:transparent;border-radius:0;height:" + (window.innerWidth >= 992 ? 1300 : 1700) + "px";
  box.appendChild(f);
  window.addEventListener("message", function (e) { // the tool tells us how tall it is, so there is no scrollbar inside the page
    if (e.origin === "https://bridge.raymondsbrowniii.com" && e.source === f.contentWindow && e.data && e.data.tHeight) { f.style.height = Math.max(400, Math.min(6000, +e.data.tHeight)) + "px"; }
  });
  if (window.innerWidth < 860) { // wide screens have "Member home" in the tool's right panel; phones have no panel, so keep the way back here
    var bt = document.createElement("div");
    bt.style.cssText = "margin:16px;text-align:center";
    bt.innerHTML = back;
    box.appendChild(bt);
  }
  // keep the site login alive while a tool is open: the tool lives on another address, so the site sees no activity and would log the member out
  setInterval(function () {
    fetch("/index.php?option=com_ajax&format=json&ka=" + Date.now(), { credentials: "same-origin", cache: "no-store" }).catch(function () {});
  }, 240000);
})();
