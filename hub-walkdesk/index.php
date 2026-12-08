<?php
/** Walk Desk (hub, private). Standalone page: password gate, then tracks / used-for-walk / queue via the bridge. */
declare(strict_types=1);
$cfg = require __DIR__ . '/config.php';           // bridge_url, secret, pw_hash (config.php returns nothing to browsers: it is PHP)
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('Referrer-Policy: same-origin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/walk-desk/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
session_name('walkdesk'); session_start();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
function bridge(array $cfg, array $req): ?array {
  $body = json_encode($req); $ts = time(); $sig = hash_hmac('sha256', $ts . '.' . $body, $cfg['secret']);
  $ch = curl_init($cfg['bridge_url']);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Desk-Ts: $ts", "X-Desk-Sig: $sig"]]);
  $r = curl_exec($ch); curl_close($ch); $j = is_string($r) ? json_decode($r, true) : null;
  return is_array($j) && !empty($j['ok']) ? $j : null;
}
$err = '';
if (isset($_GET['out'])) { $_SESSION = []; session_destroy(); header('Location: /walk-desk/'); exit; }
if (empty($_SESSION['ok'])) {
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lock = sys_get_temp_dir() . '/walkdesk-fail-' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($lock) && filemtime($lock) > time() - 900 ? (int)file_get_contents($lock) : 0;
    if ($fails >= 8) $err = 'Too many tries. Wait 15 minutes.';
    elseif (!empty($cfg['pw_hash']) && password_verify((string)($_POST['pw'] ?? ''), $cfg['pw_hash'])) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); @unlink($lock); header('Location: /walk-desk/'); exit; }
    else { file_put_contents($lock, (string)($fails + 1)); usleep(800000); $err = 'Nope.'; }
  }
  echo '<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title>Walk Desk</title><body style="font-family:system-ui;background:#E9E4DA;color:#311D00;display:grid;place-items:center;min-height:100vh;margin:0"><form method=post style="display:grid;gap:12px;width:min(320px,86vw)"><b style="font-size:28px">Walk Desk</b><input type=password name=pw placeholder=Password autofocus style="padding:12px;border:2px solid #311D00;border-radius:8px"><button style="padding:12px;background:#FF3C00;color:#fff;border:0;border-radius:8px;font-weight:700">Open</button><i>' . $h($err) . '</i></form>';
  exit;
}
$csrf = $_SESSION['csrf'];
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Bad token'); }
  $a = (string)($_POST['do'] ?? ''); $slug = (string)($_POST['slug'] ?? '');
  if ($a === 'used') { $w = array_filter(array_map('intval', preg_split('/[\s,]+/', (string)($_POST['walks'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))); $r = bridge($cfg, ['action' => 'set_used', 'slug' => $slug, 'walks' => array_values($w)]); }
  elseif ($a === 'queue_add' || $a === 'queue_remove') $r = bridge($cfg, ['action' => $a, 'slug' => $slug, 'walk' => (int)($_POST['walk'] ?? 0)]);
  elseif ($a === 'note') $r = bridge($cfg, ['action' => 'set_note', 'slug' => $slug, 'note' => (string)($_POST['note'] ?? '')]);
  else $r = null;
  header('Location: /walk-desk/?p=' . max(1, (int)($_GET['p'] ?? 1)) . ($r ? '' : '&e=1') . '#t-' . rawurlencode($slug)); exit;
}
$d = bridge($cfg, ['action' => 'get']);
echo '<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title>Walk Desk</title><style>body{font-family:system-ui;background:#E9E4DA;color:#311D00;margin:0;padding:16px;max-width:900px;margin:auto}h1{font-size:34px;margin:8px 0}.row{background:#fff;border-radius:12px 12px 12px 0;padding:12px;margin:10px 0;display:grid;gap:8px}form{display:flex;gap:6px;flex-wrap:wrap;align-items:center}input[type=text],input[type=number]{padding:8px;border:1px solid #311D00;border-radius:6px}button{padding:8px 12px;background:#311D00;color:#fff;border:0;border-radius:6px}.o{background:#FF3C00}audio{width:100%}a{color:#FF3C00}</style><body><h1>Walk Tracks</h1><a href="?out=1">Sign out</a>';
if (!$d) { echo '<p><b>Could not reach the bridge.</b> Try again in a minute.</p>'; exit; }
if (isset($_GET['e'])) echo '<p><b>That did not save.</b> Try again.</p>';
$tracks = $d['tracks']; $per = 8; $pages = max(1, (int)ceil(count($tracks) / $per)); $p = min($pages, max(1, (int)($_GET['p'] ?? 1)));
$q = []; foreach ($d['queue'] as $x) $q[$x['slug']][] = $x['walk'];
if ($d['queue']) { echo '<div class=row><b>Queue</b>'; foreach ($d['queue'] as $x) { echo '<form method=post action="?p=' . $p . '"><span>Walk ' . (int)$x['walk'] . ': ' . $h($x['slug']) . '</span><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . $h($x['slug']) . '"><input type=hidden name=walk value=' . (int)$x['walk'] . '><button name=do value=queue_remove>Remove</button></form>'; } echo '</div>'; }
foreach (array_slice($tracks, ($p - 1) * $per, $per) as $t) {
  $s = $t['slug']; $u = $d['used'][$s] ?? []; $n = $d['notes'][$s] ?? '';
  echo '<div class=row id="t-' . $h($s) . '"><b>' . $h($t['title']) . '</b><audio controls preload=none src="https://downloads.raysbeats.com/previews/' . rawurlencode($t['file']) . '"></audio>';
  echo '<form method=post action="?p=' . $p . '"><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . $h($s) . '"><label>Used for walk #</label><input type=text name=walks value="' . $h(implode(', ', $u)) . '" size=14><button name=do value=used>Save</button></form>';
  echo '<form method=post action="?p=' . $p . '"><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . $h($s) . '"><label>Queue for walk #</label><input type=number name=walk min=1 max=9999 style="width:90px"><button class=o name=do value=queue_add>Queue</button>' . (isset($q[$s]) ? ' <small>queued: ' . $h(implode(', ', $q[$s])) . '</small>' : '') . '</form>';
  echo '<form method=post action="?p=' . $p . '"><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . $h($s) . '"><input type=text name=note value="' . $h($n) . '" placeholder="Note" maxlength=500 size=30><button name=do value=note>Save note</button></form></div>';
}
echo '<p>';
for ($i = 1; $i <= $pages; $i++) echo $i === $p ? "<b>$i</b> " : '<a href="?p=' . $i . '">' . $i . '</a> ';
echo '</p>';
