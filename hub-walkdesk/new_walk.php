<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg); post_guard();
$csrf = $_SESSION['csrf'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $r = bridge($cfg, ['action' => 'walk_create', 'title' => (string)($_POST['title'] ?? ''), 'text' => (string)($_POST['text'] ?? '')]);
  header('Location: ' . ($r ? '/walk-desk/walk_edit.php?id=' . (int)$r['id'] . '&m=saved' : '/walk-desk/new_walk.php?m=fail')); exit;
}
$l = bridge($cfg, ['action' => 'walk_list']);
page_top('New walk', 'morning');
echo (($_GET['m'] ?? '') === 'fail' ? '<p><b>That did not save. Your text is still in your browser history; try again.</b></p>' : '') . '<p><a href="/walk-desk/morning.php">&larr; Morning Walk</a></p>';
echo '<p>' . ($l ? 'This will be saved as <b>No. ' . (int)$l['next'] . '</b>, as an unpublished draft. Nothing goes live until you publish it.' : 'Could not read the walk list.') . '</p>';
echo '<form method=post style="display:grid;gap:10px"><input type=hidden name=csrf value="' . $csrf . '"><input type=text name=title placeholder="Title (optional)" maxlength=120 style="font-size:20px"><textarea name=text id=t rows=16 placeholder="Type or paste your walk. A blank line starts a new paragraph." style="padding:10px;font:inherit"></textarea><div id=r></div><div style="display:flex;gap:8px"><button type=button onclick="polish()">Clean it up</button><button class=o>Save as draft</button></div></form>';
echo '<script>const CSRF=' . json_encode($csrf) . ';
async function polish(){const ta=document.getElementById("t"),box=document.getElementById("r");box.textContent="Working...";
 try{const r=await fetch("/walk-desk/polish.php",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({csrf:CSRF,text:ta.value})});const j=await r.json();
 if(!j.ok){box.textContent=j.error||"Failed.";return}
 box.innerHTML="";const pre=document.createElement("div");pre.style.cssText="background:#fff;padding:10px;border-radius:8px;white-space:pre-wrap";pre.textContent=j.text;
 const use=document.createElement("button");use.type="button";use.textContent="Use this version";use.onclick=()=>{ta.value=j.text;box.textContent="Applied."};box.append(pre,use)}catch(e){box.textContent="Failed."}}</script>';
