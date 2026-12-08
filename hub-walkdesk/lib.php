<?php
/** Walk Desk shared code: sign-in gate, bridge calls, walk list (read from the public journal), page shell. */
declare(strict_types=1);
$cfg = require __DIR__ . '/config.php';
$cfg += ['site' => 'https://www.raymondsbrowniii.com'];
header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('Referrer-Policy: same-origin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/walk-desk/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
session_name('walkdesk'); session_start();
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function norm(string $s): string { return strtolower(preg_replace('/[^a-z0-9]/i', '', $s)); }
function bridge(array $cfg, array $req): ?array {
  $body = json_encode($req); $ts = time(); $sig = hash_hmac('sha256', $ts . '.' . $body, $cfg['secret']);
  $ch = curl_init($cfg['bridge_url']);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Desk-Ts: $ts", "X-Desk-Sig: $sig"]]);
  $r = curl_exec($ch); curl_close($ch); $j = is_string($r) ? json_decode($r, true) : null;
  return is_array($j) && !empty($j['ok']) ? $j : null;
}
function fetch_url(string $u): string {
  $ch = curl_init($u); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'walk-desk/1.0']);
  $r = curl_exec($ch); curl_close($ch); return is_string($r) ? $r : '';
}
/** Published walks from the public journal: [number => [n, alias, title, date, credits[], thumb, url]]. Cached 15 min. */
function walks(array $cfg, bool $fresh = false): array {
  $cache = __DIR__ . '/.walks-cache.json';
  if (!$fresh && is_file($cache) && filemtime($cache) > time() - 900) { $c = json_decode((string)file_get_contents($cache), true); if (is_array($c)) return $c; }
  $seen = [];
  foreach (['/journal', '/journal?start=10', '/journal?start=20', '/journal?start=30'] as $p) {
    $html = fetch_url($cfg['site'] . $p);
    if (preg_match_all('#/journal/(from-the-walk-(\d{3})-[a-z0-9-]+)#', $html, $m, PREG_SET_ORDER)) foreach ($m as $x) $seen[(int)$x[2]] = $x[1];
  }
  $out = [];
  foreach ($seen as $n => $alias) {
    $html = fetch_url($cfg['site'] . '/journal/' . $alias); if ($html === '') continue;
    $title = preg_match('#<title>(.*?)</title>#s', $html, $t) ? trim(explode(' - ', html_entity_decode($t[1]))[0]) : $alias;
    $date = preg_match('#<time[^>]*datetime="(\d{4}-\d{2}-\d{2})#', $html, $d) ? $d[1] : '';
    preg_match_all('#Music:\s*([^<·]+?)\s*(?:·|<)#u', $html, $c);
    $credits = array_values(array_unique(array_map(fn($s) => trim(html_entity_decode($s)), $c[1] ?? [])));
    $nn = sprintf('%03d', $n);
    $out[$n] = ['n' => $n, 'alias' => $alias, 'title' => $title, 'date' => $date, 'credits' => $credits,
      'thumb' => "/images/journal/walk/$nn/from-the-walk-$nn-square.jpg", 'url' => $cfg['site'] . '/journal/' . $alias];
  }
  krsort($out);
  if ($out) @file_put_contents($cache, json_encode($out));
  return $out;
}
function thumb(array $cfg, array $w, int $px = 72): string {
  return '<img src="' . h($cfg['site'] . $w['thumb']) . '" alt="" width=' . $px . ' height=' . $px . ' loading=lazy style="border-radius:8px;object-fit:cover;background:#d9d2c4" onerror="this.onerror=null;this.src=\'' . h($cfg['site']) . '/images/journal/walk/placeholder/walk-placeholder.png\'">';
}
/** Gate: shows the password page and exits unless signed in. */
function require_login(array $cfg): void {
  if (isset($_GET['out'])) { $_SESSION = []; session_destroy(); header('Location: /walk-desk/'); exit; }
  if (!empty($_SESSION['ok'])) return;
  $err = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lock = sys_get_temp_dir() . '/walkdesk-fail-' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($lock) && filemtime($lock) > time() - 900 ? (int)file_get_contents($lock) : 0;
    if ($fails >= 8) $err = 'Too many tries. Wait 15 minutes.';
    elseif (!empty($cfg['pw_hash']) && password_verify((string)($_POST['pw'] ?? ''), $cfg['pw_hash'])) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); @unlink($lock); header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?')); exit; }
    else { file_put_contents($lock, (string)($fails + 1)); usleep(800000); $err = 'Nope.'; }
  }
  echo '<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title>Walk Desk</title><body style="font-family:system-ui;background:#E9E4DA;color:#311D00;display:grid;place-items:center;min-height:100vh;margin:0"><form method=post style="display:grid;gap:12px;width:min(320px,86vw)"><b style="font-size:28px">Walk Desk</b><input type=password name=pw placeholder=Password autofocus style="padding:12px;border:2px solid #311D00;border-radius:8px"><button style="padding:12px;background:#FF3C00;color:#fff;border:0;border-radius:8px;font-weight:700">Open</button><i>' . h($err) . '</i></form>';
  exit;
}
function post_guard(): void { if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Bad token'); } }
/** The hub's own header, footer and styles, read from the live homepage (cached 1 hour). Empty array = fall back to the plain page. */
function site_shell(): array {
  $cache = __DIR__ . '/.shell-cache.json';
  if (is_file($cache) && time() - filemtime($cache) < 3600) { $c = json_decode((string)file_get_contents($cache), true); if (is_array($c) && !empty($c['header'])) return $c; }
  $html = fetch_url('https://raymondsbrowniii.com/'); $sh = [];
  if (strlen($html) > 5000 && preg_match('#<head[^>]*>(.*?)</head>#is', $html, $hd) && preg_match('#<header id="sp-header".*?</header>#is', $html, $hh) && preg_match('#<footer id="sp-footer".*?</footer>#is', $html, $ft)) {
    preg_match_all('#<link[^>]+rel=["\']stylesheet["\'][^>]*>|<style\b[^>]*>.*?</style>#is', $hd[1], $css);
    preg_match('#<body[^>]*class="([^"]*)"#i', $html, $bc); preg_match('#<div class="offcanvas-menu.*?</div>\s*</div>\s*</div>#is', $html, $oc);
    preg_match_all('#<script[^>]+src=[^>]*></script>#i', $html, $js);
    $sh = ['css' => implode("\n", $css[0]), 'header' => $hh[0], 'footer' => $ft[0], 'cls' => $bc[1] ?? '', 'js' => implode("\n", $js[0])];
    @file_put_contents($cache, json_encode($sh));
  }
  return $sh;
}
function page_top(string $title, string $active = ''): void {
  $sh = site_shell(); $GLOBALS['wd_shell'] = $sh;
  echo '<!doctype html><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><meta name=robots content="noindex,nofollow"><title>' . h($title) . ' · Walk Desk</title>' . ($sh['css'] ?? '') . '<style>
.wd{--bg:#E9E4DA;--ink:#311D00;--o:#FF3C00;font-family:system-ui,sans-serif;color:var(--ink);max-width:1100px;margin:auto;padding:24px 16px 40px}' . ($sh ? '' : 'body{background:#E9E4DA;margin:0}') . '
.wd h1{font-size:34px;margin:8px 0}.wd nav{display:flex;gap:14px;flex-wrap:wrap;margin:4px 0 14px}.wd nav a{color:var(--ink);font-weight:600;text-decoration:none;padding:6px 0;border-bottom:3px solid transparent}.wd nav a.on{border-color:var(--o)}
.wd .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}@media(max-width:820px){.wd .grid{grid-template-columns:1fr}}
.wd .card{background:#fff;border-radius:14px 14px 14px 0;padding:14px;display:grid;gap:10px;align-content:start}.wd form{display:flex;gap:6px;flex-wrap:wrap;align-items:center}
.wd input[type=text],.wd input[type=number],.wd input[type=password],.wd select,.wd textarea{padding:8px;border:1px solid var(--ink);border-radius:6px;max-width:100%}.wd button,.wd .btn{padding:8px 12px;background:var(--ink);color:#fff;border:0;border-radius:6px;text-decoration:none;font-size:14px;cursor:pointer}.wd .o{background:var(--o)}
.wd audio{width:100%}.wd a{color:var(--o)}.wd .chip{display:flex;gap:8px;align-items:center;font-size:13px}.wd .tag{font-size:12px;background:#E9E4DA;border-radius:99px;padding:2px 8px}.wd .dim{opacity:.6}</style>'
    . '<body' . ($sh ? ' class="' . h($sh['cls']) . '"' : '') . '>' . ($sh ? '<div class="body-wrapper"><div class="body-innerwrapper">' . $sh['header'] . '<section id="sp-main-body" style="background:#E9E4DA">' : '') . '<div class="wd"><h1>Walk Desk</h1><nav>'
    . '<a class="' . ($active === 'home' ? 'on' : '') . '" href="/walk-desk/">Home</a><a class="' . ($active === 'walks' ? 'on' : '') . '" href="/walk-desk/walks.php">Walk content</a><a class="' . ($active === 'tracks' ? 'on' : '') . '" href="/walk-desk/tracks.php">Walk tracks</a><a href="/walk-desk/?out=1">Sign out</a></nav>';
  register_shutdown_function(function () {
    $sh = $GLOBALS['wd_shell'] ?? []; echo '</div>' . ($sh ? '</section>' . $sh['footer'] . '</div></div>' . $sh['js'] : '');
  });
}
