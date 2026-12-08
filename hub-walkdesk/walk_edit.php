<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg); post_guard();
$csrf = $_SESSION['csrf']; $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
/** Split a body into paragraph / other segments without changing a byte of the "other" parts. */
function split_body(string $body): array {
  $parts = preg_split('#(<p\b[^>]*>.*?</p>)#is', $body, -1, PREG_SPLIT_DELIM_CAPTURE); $seg = [];
  foreach ($parts as $i => $p) {
    if ($i % 2 === 1 && preg_match('#^(<p\b[^>]*>)(.*)</p>$#is', $p, $m)) $seg[] = ['t' => 'p', 'open' => $m[1], 'inner' => $m[2]];
    elseif (trim($p) !== '') $seg[] = ['t' => 'o', 'html' => $p];
  }
  return $seg;
}
function join_body(array $seg): string { return implode("\n", array_map(fn($s) => $s['t'] === 'p' ? $s['open'] . $s['inner'] . '</p>' : trim($s['html']), $seg)); }
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $do = (string)($_POST['do'] ?? '');
  if ($do === 'save') {
    $cur = bridge($cfg, ['action' => 'walk_get', 'id' => $id]);
    if (!$cur || $cur['hash'] !== ($_POST['hash'] ?? '')) { header('Location: ?id=' . $id . '&m=stale'); exit; }
    $seg = split_body($cur['walk']['text']);
    if (count($seg) !== (int)($_POST['nseg'] ?? -1)) { header('Location: ?id=' . $id . '&m=stale'); exit; }
    $out = [];
    foreach ($seg as $i => $s) {
      if ($s['t'] === 'p') { if (!empty($_POST['del'][$i])) continue; $s['inner'] = (string)($_POST['p'][$i] ?? $s['inner']); }
      $out[] = $s;
      $add = trim((string)($_POST['add'][$i] ?? ''));
      if ($add !== '') $out[] = ['t' => 'p', 'open' => '<p>', 'inner' => strpos($add, '<') === false ? nl2br(htmlspecialchars($add, ENT_QUOTES, 'UTF-8'), false) : $add];
    }
    $r = bridge($cfg, ['action' => 'walk_save', 'id' => $id, 'title' => (string)($_POST['title'] ?? ''), 'body' => join_body($out), 'hash' => $cur['hash']]);
    header('Location: ?id=' . $id . '&m=' . ($r ? 'saved' : 'fail')); exit;
  }
  if ($do === 'undo') { $r = bridge($cfg, ['action' => 'walk_restore', 'id' => $id]); header('Location: ?id=' . $id . '&m=' . ($r ? 'undone' : 'noundo')); exit; }
  if ($do === 'publish' || $do === 'unpublish') { $r = bridge($cfg, ['action' => 'walk_state', 'id' => $id, 'state' => $do === 'publish' ? 1 : 0, 'confirm' => $do === 'publish']); header('Location: ?id=' . $id . '&m=' . ($r ? $do : 'fail')); exit; }
  http_response_code(400); exit('Bad request');
}
$d = bridge($cfg, ['action' => 'walk_get', 'id' => $id]);
page_top('Edit walk', 'morning');
if (!$d) { echo '<p><b>Could not load that walk.</b> <a href="/walk-desk/morning.php">Back to the list</a></p>'; exit; }
$w = $d['walk']; $seg = split_body($w['text']);
$flash = ['saved' => 'Saved. The earlier version is kept (Undo last save).', 'undone' => 'Restored the earlier version.', 'noundo' => 'No earlier version to restore.', 'stale' => 'This walk changed since you opened it, so nothing was saved. Your edit page is reloaded.', 'fail' => 'That did not save. Nothing was changed.', 'publish' => 'Published.', 'unpublish' => 'Moved back to draft.'][$_GET['m'] ?? ''] ?? '';
echo ($flash ? '<p><b>' . h($flash) . '</b></p>' : '') . '<p><a href="/walk-desk/morning.php">&larr; Morning Walk</a> &nbsp; No. ' . (int)$w['n'] . ' · ' . ($w['state'] === 1 ? 'published' : '<span class=tag>draft</span>') . '</p>';
echo '<form method=post style="display:grid;gap:12px"><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=id value=' . $id . '><input type=hidden name=hash value="' . h($d['hash']) . '"><input type=hidden name=nseg value=' . count($seg) . '>';
echo '<label><b>Title</b></label><input type=text name=title value="' . h($w['title']) . '" maxlength=200 style="font-size:20px">';
foreach ($seg as $i => $s) {
  if ($s['t'] === 'o') { echo '<div class="card dim"><small>Kept as is (photo, video or other block): ' . h(mb_substr(trim(strip_tags($s['html'])) ?: preg_replace('/\s+/', ' ', substr($s['html'], 0, 80)), 0, 80)) . '</small></div>'; continue; }
  echo '<div class=card><textarea name="p[' . $i . ']" id="p' . $i . '" rows=' . max(3, min(14, (int)ceil(mb_strlen(strip_tags($s['inner'])) / 90) + 1)) . ' style="width:100%;box-sizing:border-box;padding:8px;font:inherit">' . h($s['inner']) . '</textarea>';
  echo '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><button type=button onclick="polish(' . $i . ')">Clean it up</button><label><input type=checkbox name="del[' . $i . ']" value=1> Delete this paragraph</label><input type=text name="add[' . $i . ']" placeholder="Add a paragraph below this one" size=34></div><div id="r' . $i . '"></div></div>';
}
echo '<div style="display:flex;gap:8px;flex-wrap:wrap"><button class=o name=do value=save>Save changes</button></div></form>';
echo '<form method=post style="display:flex;gap:8px;margin-top:14px;flex-wrap:wrap"><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=id value=' . $id . '><button name=do value=undo>Undo last save' . ($d['revisions'] ? ' (' . (int)$d['revisions'] . ' saved)' : '') . '</button>' . ($w['state'] === 1 ? '<button name=do value=unpublish onclick="return confirm(\'Move this walk back to draft? It disappears from the site.\')">Unpublish</button>' : '<button class=o name=do value=publish onclick="return confirm(\'Publish this walk now? It goes live on the site.\')">Publish</button>') . '</form>';
echo '<script>const CSRF=' . json_encode($csrf) . ';
async function polish(i){const ta=document.getElementById("p"+i),box=document.getElementById("r"+i);box.textContent="Working...";
 try{const r=await fetch("/walk-desk/polish.php",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({csrf:CSRF,text:ta.value})});const j=await r.json();
 if(!j.ok){box.textContent=j.error||"Failed.";return}
 box.innerHTML="";const pre=document.createElement("div");pre.style.cssText="background:#E9E4DA;padding:8px;border-radius:6px;white-space:pre-wrap";pre.textContent=j.text;
 const use=document.createElement("button");use.type="button";use.textContent="Use this";use.onclick=()=>{ta.value=j.text;box.textContent="Applied. Press Save changes to keep it."};
 box.append(pre,use)}catch(e){box.textContent="Failed."}}</script>';
