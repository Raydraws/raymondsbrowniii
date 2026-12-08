<?php
/** Walk Desk store: track list + "used for walk" + queue. Called only by the hub plugin, signed with a shared secret. */
declare(strict_types=1);
header('Content-Type: application/json'); header('Cache-Control: no-store');
$home = getenv('WD_HOME') ?: dirname(__DIR__);
$data = getenv('WD_DATA') ?: $home . '/foc-bridge-private/data/walkdesk';
$prev = getenv('WD_PREVIEWS') ?: $home . '/downloads.raysbeats.com/previews';
$bounce = getenv('WD_BOUNCES') ?: $home . '/beats-master/_Reason Bounces';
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
$file = $data . '/state.json';
$state = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
$state += ['used' => [], 'notes' => [], 'queue' => []];
$save = function () use (&$state, $file) { $fp = fopen($file . '.tmp', 'w'); flock($fp, LOCK_EX); fwrite($fp, json_encode($state, JSON_PRETTY_PRINT)); fclose($fp); rename($file . '.tmp', $file); };
$a = (string)($req['action'] ?? ''); $slug = (string)($req['slug'] ?? ''); $walk = (int)($req['walk'] ?? 0);
if (in_array($a, ['set_used', 'set_note', 'queue_add', 'queue_remove'], true) && !isset($tracks[$slug])) out(400, ['ok' => false, 'error' => 'Unknown track.']);
if (in_array($a, ['queue_add', 'queue_remove'], true) && ($walk < 1 || $walk > 9999)) out(400, ['ok' => false, 'error' => 'Bad walk number.']);
switch ($a) {
  case 'get': break;
  case 'set_used': $w = array_values(array_unique(array_filter(array_map('intval', (array)($req['walks'] ?? [])), fn($n) => $n > 0 && $n < 10000))); sort($w); $state['used'][$slug] = $w; $save(); break;
  case 'set_note': $state['notes'][$slug] = mb_substr((string)($req['note'] ?? ''), 0, 500); $save(); break;
  case 'queue_add': foreach ($state['queue'] as $q) if ($q['walk'] === $walk && $q['slug'] === $slug) break 2; $state['queue'][] = ['walk' => $walk, 'slug' => $slug, 'added' => date('c')]; $save(); break;
  case 'queue_remove': $state['queue'] = array_values(array_filter($state['queue'], fn($q) => !($q['walk'] === $walk && $q['slug'] === $slug))); $save(); break;
  default: out(400, ['ok' => false, 'error' => 'Unknown action.']);
}
out(200, ['ok' => true, 'tracks' => array_values($tracks), 'used' => (object)$state['used'], 'notes' => (object)$state['notes'], 'queue' => $state['queue']]);
