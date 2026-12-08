<?php
/** Walk Desk store: track list + "used for walk" + queue. Called only by the hub plugin, signed with a shared secret. */
declare(strict_types=1);
header('Content-Type: application/json'); header('Cache-Control: no-store');
$home = getenv('WD_HOME') ?: dirname(__DIR__);
$data = getenv('WD_DATA') ?: $home . '/foc-bridge-private/data/walkdesk';
$prev = getenv('WD_PREVIEWS') ?: $home . '/downloads.raysbeats.com/previews';
$bounce = getenv('WD_BOUNCES') ?: $home . '/beats-master/_Reason Bounces';
$cfgFile = getenv('WD_CONFIG') ?: $home . '/foc-bridge-private/config.php';
function out(int $c, array $b): never { http_response_code($c); echo json_encode($b, JSON_UNESCAPED_SLASHES); exit; }
$secretFile = $data . '/secret';
if (!is_file($secretFile)) out(503, ['ok' => false, 'error' => 'Not set up.']);
$secret = trim((string)file_get_contents($secretFile));
$raw = file_get_contents('php://input') ?: '';
$ts = (int)($_SERVER['HTTP_X_DESK_TS'] ?? 0); $sig = (string)($_SERVER['HTTP_X_DESK_SIG'] ?? '');
if (abs(time() - $ts) > 300 || !hash_equals(hash_hmac('sha256', $ts . '.' . $raw, $secret), $sig)) out(401, ['ok' => false, 'error' => 'Bad signature.']);
$req = json_decode($raw, true); if (!is_array($req)) out(400, ['ok' => false, 'error' => 'Bad JSON.']);
$norm = fn(string $s) => strtolower(preg_replace('/[^a-z0-9]/i', '', $s));
$titles = [];
foreach (glob($bounce . '/* - CLEAN.wav') ?: [] as $f) { $t = basename($f, ' - CLEAN.wav'); $titles[$norm($t)] = $t; }
$tracks = [];
foreach (glob($prev . '/*-preview.mp3') ?: [] as $f) { $slug = basename($f, '-preview.mp3'); $tracks[$slug] = ['slug' => $slug, 'title' => $titles[$slug] ?? ucfirst($slug), 'file' => basename($f)]; }
ksort($tracks);
$libFile = __DIR__ . '/walklib.json';
foreach ((is_file($libFile) ? json_decode((string)file_get_contents($libFile), true) : []) ?: [] as $L) $tracks[$L['slug']] = ['slug' => $L['slug'], 'title' => $L['title'], 'file' => $L['file'], 'kind' => 'library', 'made' => $L['made']];
$file = $data . '/state.json';
$state = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
$state += ['used' => [], 'notes' => [], 'queue' => []];
$save = function () use (&$state, $file) { $fp = fopen($file . '.tmp', 'w'); flock($fp, LOCK_EX); fwrite($fp, json_encode($state, JSON_PRETTY_PRINT)); fclose($fp); rename($file . '.tmp', $file); };
$a = (string)($req['action'] ?? ''); $slug = (string)($req['slug'] ?? ''); $walk = (int)($req['walk'] ?? 0);
$trackActs = ['set_used', 'set_note', 'queue_add', 'queue_remove'];
if (in_array($a, $trackActs, true) && !isset($tracks[$slug])) out(400, ['ok' => false, 'error' => 'Unknown track.']);
if (in_array($a, ['queue_add', 'queue_remove'], true) && ($walk < 1 || $walk > 9999)) out(400, ['ok' => false, 'error' => 'Bad walk number.']);

// ---- walk text: through the hub's Joomla API (the token stays on this server) ----
function joomla(string $cfgFile, string $method, string $path, ?array $body = null): array {
  static $site = null; if ($site === null) { $c = is_file($cfgFile) ? (require $cfgFile) : []; $site = $c['sites']['hub'] ?? []; }
  if (empty($site['token']) || empty($site['base_url'])) return [0, null];
  $ch = curl_init(rtrim($site['base_url'], '/') . '/api/index.php/v1' . $path);
  $h = ['X-Joomla-Token: ' . $site['token'], 'Accept: application/vnd.api+json'];
  $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CUSTOMREQUEST => $method];
  if ($body !== null) { $o[CURLOPT_POSTFIELDS] = json_encode($body); $h[] = 'Content-Type: application/json'; }
  $o[CURLOPT_HTTPHEADER] = $h; curl_setopt_array($ch, $o); $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return [$code, json_decode((string)$r, true)];
}
function walk_row(array $d): ?array {
  $at = $d['attributes'] ?? []; $alias = (string)($at['alias'] ?? '');
  if (!preg_match('/^from-the-walk-(\d{3})-/', $alias, $m)) return null;
  return ['id' => (int)($at['id'] ?? 0), 'n' => (int)$m[1], 'alias' => $alias, 'title' => (string)($at['title'] ?? ''), 'state' => (int)($at['state'] ?? 0), 'created' => (string)($at['created'] ?? ''), 'text' => (string)($at['text'] ?? ''), 'metadesc' => (string)($at['metadesc'] ?? ''), 'images' => $at['images'] ?? []];
}
function walk_fetch(string $cfgFile, int $id): ?array { [$c, $j] = joomla($cfgFile, 'GET', '/content/articles/' . $id); return $c === 200 && isset($j['data']) ? walk_row($j['data']) : null; }
function norm_html(string $s): string { return preg_replace('/\s+/', ' ', trim($s)); }
$revDir = $data . '/revisions';
function backup_walk(string $revDir, array $w): void {
  @mkdir($revDir, 0700, true);
  file_put_contents($revDir . '/' . $w['id'] . '-' . date('Ymd-His') . '.json', json_encode(['title' => $w['title'], 'text' => $w['text'], 'state' => $w['state'], 'saved' => date('c')]));
  $f = glob($revDir . '/' . $w['id'] . '-*.json') ?: []; sort($f); foreach (array_slice($f, 0, max(0, count($f) - 30)) as $old) @unlink($old);
}
function write_walk(string $cfgFile, string $revDir, array $cur, ?string $title, ?string $body): array {
  backup_walk($revDir, $cur);
  $want = $body ?? $cur['text'];
  foreach ([['articletext' => $want], ['introtext' => $want, 'fulltext' => '']] as $fields) {
    $payload = $fields + ($title !== null ? ['title' => $title] : []);
    [$c] = joomla($cfgFile, 'PATCH', '/content/articles/' . $cur['id'], $payload);
    $now = walk_fetch($cfgFile, $cur['id']);
    if ($now && norm_html($now['text']) === norm_html($want) && ($title === null || $now['title'] === $title)) return ['ok' => true, 'walk' => $now];
  }
  return ['ok' => false, 'error' => 'Joomla did not apply the change. Nothing was lost; the earlier version is kept.'];
}
if (str_starts_with($a, 'walk_') || $a === 'polish') {
  if ($a === 'walk_list') {
    [$c, $j] = joomla($cfgFile, 'GET', '/content/articles?page[limit]=100'); if ($c !== 200) out(502, ['ok' => false, 'error' => 'Could not reach Joomla.']);
    $rows = []; foreach ($j['data'] ?? [] as $d) if ($r = walk_row($d)) { $r['words'] = str_word_count(strip_tags($r['text'])); unset($r['text'], $r['images'], $r['metadesc']); $rows[] = $r; }
    usort($rows, fn($x, $y) => $y['n'] <=> $x['n']); out(200, ['ok' => true, 'walks' => $rows, 'next' => ($rows ? max(array_column($rows, 'n')) : 0) + 1]);
  }
  if ($a === 'walk_create') {
    $title = trim(mb_substr((string)($req['title'] ?? ''), 0, 120)); $text = trim((string)($req['text'] ?? ''));
    if ($text === '' || strlen($text) > 100000) out(400, ['ok' => false, 'error' => 'Write something first.']);
    [$c, $j] = joomla($cfgFile, 'GET', '/content/articles?page[limit]=100'); if ($c !== 200) out(502, ['ok' => false, 'error' => 'Could not reach Joomla.']);
    $max = 0; foreach ($j['data'] ?? [] as $d) if ($r = walk_row($d)) $max = max($max, $r['n']);
    $n = $max + 1; $nn = sprintf('%03d', $n); if ($title === '') $title = 'Untitled walk ' . $n;
    $slug2 = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-') ?: 'untitled';
    $paras = array_filter(array_map('trim', preg_split("/\R{2,}/", $text)));
    $body = '<p><strong>MORNING WALK</strong> · From the Walk · No. ' . $n . "</p>\n" . implode("\n", array_map(fn($p) => '<p>' . nl2br(htmlspecialchars($p, ENT_QUOTES, 'UTF-8'), false) . '</p>', $paras));
    $payload = ['title' => $title, 'alias' => "from-the-walk-$nn-$slug2", 'articletext' => $body, 'catid' => 9, 'state' => 0, 'language' => '*', 'access' => 1,
      'images' => ['image_intro' => 'https://raymondsbrowniii.com/images/journal/walk/placeholder/walk-placeholder.png', 'image_intro_alt' => 'Morning Walk placeholder']];
    [$c, $j2] = joomla($cfgFile, 'POST', '/content/articles', $payload);
    $made = ($c === 200 || $c === 201) && isset($j2['data']) ? walk_row($j2['data']) : null;
    if (!$made) out(502, ['ok' => false, 'error' => 'Joomla did not create the draft (HTTP ' . $c . ').']);
    out(200, ['ok' => true, 'id' => $made['id'], 'n' => $made['n'], 'state' => $made['state']]);
  }
  if ($a === 'polish') {
    $text = trim((string)($req['text'] ?? '')); if ($text === '' || strlen($text) > 20000) out(400, ['ok' => false, 'error' => 'Nothing to clean up.']);
    $keyFile = $data . '/anthropic.key'; if (!is_file($keyFile)) out(200, ['ok' => false, 'error' => 'Clean it up is not switched on yet (no API key saved).']);
    $payload = ['model' => getenv('WD_MODEL') ?: 'claude-haiku-5-5', 'max_tokens' => 4000, 'system' => 'You are a light copy editor for a personal journal written by voice. Fix only spelling, punctuation, capitalization, obvious speech-to-text mistakes and filler repeats. Keep the writer\'s words, voice, order and meaning. Never add ideas or sentences. Keep any HTML tags exactly as they are. Reply with the corrected text only.', 'messages' => [['role' => 'user', 'content' => $text]]];
    $ch = curl_init(getenv('WD_API') ?: 'https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['content-type: application/json', 'anthropic-version: 2023-06-01', 'x-api-key: ' . trim((string)file_get_contents($keyFile))]]);
    $r = json_decode((string)curl_exec($ch), true); curl_close($ch);
    $t = $r['content'][0]['text'] ?? null; if (!is_string($t) || trim($t) === '') out(502, ['ok' => false, 'error' => 'The cleanup call failed.']);
    out(200, ['ok' => true, 'text' => trim($t)]);
  }
  $id = (int)($req['id'] ?? 0); if ($id < 1) out(400, ['ok' => false, 'error' => 'Bad id.']);
  $cur = walk_fetch($cfgFile, $id); if (!$cur) out(404, ['ok' => false, 'error' => 'That walk was not found.']);
  if ($a === 'walk_get') { $revs = glob($revDir . '/' . $id . '-*.json') ?: []; out(200, ['ok' => true, 'walk' => $cur, 'revisions' => count($revs), 'hash' => md5($cur['text'])]); }
  if ($a === 'walk_save') {
    $title = trim((string)($req['title'] ?? '')); $body = (string)($req['body'] ?? '');
    if ($title === '' || mb_strlen($title) > 200 || trim($body) === '' || strlen($body) > 200000) out(400, ['ok' => false, 'error' => 'Title and text are both needed.']);
    if (isset($req['hash']) && $req['hash'] !== md5($cur['text'])) out(409, ['ok' => false, 'error' => 'This walk changed since you opened it. Reload and try again.']);
    $r = write_walk($cfgFile, $revDir, $cur, $title, $body); out($r['ok'] ? 200 : 502, $r + ['hash' => isset($r['walk']) ? md5($r['walk']['text']) : null]);
  }
  if ($a === 'walk_restore') {
    $f = glob($revDir . '/' . $id . '-*.json') ?: []; sort($f); if (!$f) out(404, ['ok' => false, 'error' => 'No earlier version saved yet.']);
    $rev = json_decode((string)file_get_contents(end($f)), true); $r = write_walk($cfgFile, $revDir, $cur, (string)$rev['title'], (string)$rev['text']);
    if ($r['ok']) @unlink(end($f)); out($r['ok'] ? 200 : 502, $r);
  }
  if ($a === 'walk_state') {
    $st = (int)($req['state'] ?? -1); if (!in_array($st, [0, 1], true)) out(400, ['ok' => false, 'error' => 'Bad state.']);
    if ($st === 1 && empty($req['confirm'])) out(400, ['ok' => false, 'error' => 'Publishing needs confirmation.']);
    backup_walk($revDir, $cur); joomla($cfgFile, 'PATCH', '/content/articles/' . $id, ['state' => $st]);
    $now = walk_fetch($cfgFile, $id); out($now && $now['state'] === $st ? 200 : 502, ['ok' => (bool)($now && $now['state'] === $st), 'state' => $now['state'] ?? null]);
  }
  out(400, ['ok' => false, 'error' => 'Unknown action.']);
}

$file = $data . '/state.json';
$state = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
$state += ['used' => [], 'notes' => [], 'queue' => []];
$save = function () use (&$state, $file) { $fp = fopen($file . '.tmp', 'w'); flock($fp, LOCK_EX); fwrite($fp, json_encode($state, JSON_PRETTY_PRINT)); fclose($fp); rename($file . '.tmp', $file); };
switch ($a) {
  case 'get': break;
  case 'set_used': $w = array_values(array_unique(array_filter(array_map('intval', (array)($req['walks'] ?? [])), fn($n) => $n > 0 && $n < 10000))); sort($w); $state['used'][$slug] = $w; $save(); break;
  case 'set_note': $state['notes'][$slug] = mb_substr((string)($req['note'] ?? ''), 0, 500); $save(); break;
  case 'queue_add': foreach ($state['queue'] as $q) if ($q['walk'] === $walk && $q['slug'] === $slug) break 2; $state['queue'][] = ['walk' => $walk, 'slug' => $slug, 'added' => date('c')]; $save(); break;
  case 'queue_remove': $state['queue'] = array_values(array_filter($state['queue'], fn($q) => !($q['walk'] === $walk && $q['slug'] === $slug))); $save(); break;
  default: out(400, ['ok' => false, 'error' => 'Unknown action.']);
}
out(200, ['ok' => true, 'tracks' => array_values($tracks), 'used' => (object)$state['used'], 'notes' => (object)$state['notes'], 'queue' => $state['queue']]);
