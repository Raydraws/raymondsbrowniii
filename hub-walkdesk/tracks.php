<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg); post_guard();
$csrf = $_SESSION['csrf'];
$sort = (string)($_GET['sort'] ?? 'track'); $src = (string)($_GET['src'] ?? 'all'); if (!in_array($src, ['all', 'store', 'library'], true)) $src = 'all'; $p = max(1, (int)($_GET['p'] ?? 1));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = (string)($_POST['do'] ?? ''); $slug = (string)($_POST['slug'] ?? '');
  if ($a === 'used') { $nums = array_filter(array_map('intval', preg_split('/[\s,]+/', (string)($_POST['walks'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))); $r = bridge($cfg, ['action' => 'set_used', 'slug' => $slug, 'walks' => array_values($nums)]); }
  elseif ($a === 'queue_add' || $a === 'queue_remove') $r = bridge($cfg, ['action' => $a, 'slug' => $slug, 'walk' => (int)($_POST['walk'] ?? 0)]);
  elseif ($a === 'note') $r = bridge($cfg, ['action' => 'set_note', 'slug' => $slug, 'note' => (string)($_POST['note'] ?? '')]);
  else $r = null;
  header('Location: /walk-desk/tracks.php?sort=' . urlencode($sort) . '&src=' . urlencode($src) . '&p=' . $p . ($r ? '' : '&e=1') . '#t-' . rawurlencode($slug)); exit;
}
$d = bridge($cfg, ['action' => 'get']); $walks = walks($cfg);
page_top('Walk tracks', 'tracks');
if (!$d) { echo '<p><b>Could not reach the bridge.</b> Try again in a minute.</p>'; exit; }
if (isset($_GET['e'])) echo '<p><b>That did not save.</b> Try again.</p>';
// per track: manual walk numbers + numbers found in walk credits
$bySlug = []; foreach ($d['tracks'] as $t) $bySlug[$t['slug']] = $t + ['nums' => [], 'auto' => []];
foreach ($d['used'] as $s => $nums) if (isset($bySlug[$s])) $bySlug[$s]['nums'] = array_map('intval', $nums);
$unmatched = [];
foreach ($walks as $wk) foreach ($wk['credits'] as $c) { $s = norm($c); if (isset($bySlug[$s])) $bySlug[$s]['auto'][] = $wk['n']; elseif (isset($bySlug['lib-' . $s])) $bySlug['lib-' . $s]['auto'][] = $wk['n']; else $unmatched[$c][] = $wk['n']; }
foreach ($bySlug as $s => &$t) { $t['all'] = array_values(array_unique(array_merge($t['nums'], $t['auto']))); sort($t['all']); $t['wl'] = array_values(array_filter(array_map(fn($n) => $walks[$n] ?? null, $t['all']))); } unset($t);
$first = fn($t) => $t['wl'] ? $t['wl'][0] : null;
$latest = fn($t) => $t['wl'] ? max(array_column($t['wl'], 'date')) : '';
$list = array_values(array_filter($bySlug, fn($t) => $src === 'all' || (($t['kind'] ?? 'store') === $src)));
$cmp = ['track' => fn($a, $b) => strcasecmp($a['title'], $b['title']),
  'walkname' => fn($a, $b) => (!$a['wl'] <=> !$b['wl']) ?: (($a['wl'] && $b['wl']) ? strcasecmp($first($a)['title'], $first($b)['title']) : strcasecmp($a['title'], $b['title'])),
  'walknum' => fn($a, $b) => (!$a['all'] <=> !$b['all']) ?: ((($a['all'][0] ?? 0) <=> ($b['all'][0] ?? 0)) ?: strcasecmp($a['title'], $b['title'])),
  'date' => fn($a, $b) => (!$latest($a) <=> !$latest($b)) ?: (strcmp($latest($b), $latest($a)) ?: strcasecmp($a['title'], $b['title'])),
  'used' => fn($a, $b) => (!$a['all'] <=> !$b['all']) ?: strcasecmp($a['title'], $b['title']),
  'unused' => fn($a, $b) => (!$b['all'] <=> !$a['all']) ?: strcasecmp($a['title'], $b['title'])];
if (!isset($cmp[$sort])) $sort = 'track';
usort($list, $cmp[$sort]);
$labels = ['track' => 'Track A to Z', 'walkname' => 'Walk name A to Z', 'walknum' => 'Walk number (low to high)', 'date' => 'Walk date (newest first)', 'used' => 'Used first', 'unused' => 'Unused first'];
echo '<form method=get class=bar><span><label>Show</label><select name=src onchange="this.form.submit()">'; foreach (['all' => 'Everything', 'store' => 'Raysbeats.com', 'library' => 'Loose MP3s'] as $k => $l) echo '<option value="' . $k . '"' . ($k === $src ? ' selected' : '') . '>' . h($l) . '</option>'; echo '</select></span><span><label>Sort</label><select name=sort onchange="this.form.submit()">';
foreach ($labels as $k => $l) echo '<option value="' . $k . '"' . ($k === $sort ? ' selected' : '') . '>' . h($l) . '</option>';
echo '</select></span><noscript><button>Go</button></noscript><span class=tag>' . count(array_filter($list, fn($t) => $t['all'])) . ' used, ' . count(array_filter($list, fn($t) => !$t['all'])) . ' unused</span></form>';
if ($d['queue']) { echo '<div class=card style="margin:12px 0"><b>Queue for upcoming walks</b>'; foreach ($d['queue'] as $x) echo '<form method=post action="?sort=' . h($sort) . '&p=' . $p . '"><span>Walk ' . (int)$x['walk'] . ': ' . h($bySlug[$x['slug']]['title'] ?? $x['slug']) . '</span><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . h($x['slug']) . '"><input type=hidden name=walk value=' . (int)$x['walk'] . '><button name=do value=queue_remove>Remove</button></form>'; echo '</div>'; }
$q = []; foreach ($d['queue'] as $x) $q[$x['slug']][] = $x['walk'];
$per = 9; $pages = max(1, (int)ceil(count($list) / $per)); $p = min($pages, $p);
echo '<div class="grid" style="margin-top:12px">';
foreach (array_slice($list, ($p - 1) * $per, $per) as $t) {
  $s = $t['slug']; $act = '?sort=' . h($sort) . '&src=' . h($src) . '&p=' . $p; $hid = '<input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . h($s) . '">';
  echo '<div class=card id="t-' . h($s) . '"><b style="font-size:18px">' . h($t['title']) . '</b> ' . ($t['all'] ? '' : '<span class=tag>unused</span>');
  $lib = ($t['kind'] ?? '') === 'library';
  echo ($lib ? '<span class=tag>loose mp3</span>' : '') . '<audio controls preload=none src="' . ($lib ? 'https://www.raysbeats.com/images/audio/raysbeats/' : 'https://downloads.raysbeats.com/previews/') . rawurlencode($t['file']) . '"></audio>';
  foreach ($t['wl'] as $wk) echo '<div class=chip>' . thumb($cfg, $wk, 56) . '<span><a href="' . h($wk['url']) . '" target=_blank rel=noopener>No. ' . (int)$wk['n'] . '</a> ' . h($wk['title']) . '<br><small>' . h($wk['date']) . (in_array($wk['n'], $t['auto'], true) ? ' · from credits' : '') . '</small></span></div>';
  $extra = array_diff($t['all'], array_column($t['wl'], 'n')); if ($extra) echo '<small>Also walk ' . h(implode(', ', $extra)) . ' (not published)</small>';
  echo '<form method=post action="' . $act . '">' . $hid . '<label>Used for walk #</label><input type=text name=walks value="' . h(implode(', ', $t['nums'])) . '" size=12><button name=do value=used>Save</button></form>';
  echo '<form method=post action="' . $act . '">' . $hid . '<label>Queue for walk #</label><input type=number name=walk min=1 max=9999 style="width:80px"><button class=o name=do value=queue_add>Queue</button>' . (isset($q[$s]) ? ' <small>queued: ' . h(implode(', ', $q[$s])) . '</small>' : '') . '</form>';
  echo '<form method=post action="' . $act . '">' . $hid . '<input type=text name=note value="' . h($d['notes'][$s] ?? '') . '" placeholder="Note" maxlength=500 size=24><button name=do value=note>Save note</button></form></div>';
}
echo '</div><p>';
for ($i = 1; $i <= $pages; $i++) echo $i === $p ? "<b>$i</b> " : '<a href="?sort=' . h($sort) . '&src=' . h($src) . '&p=' . $i . '">' . $i . '</a> ';
echo '</p>';
if ($unmatched) { echo '<p><small>Credited on walks but not in the preview library: '; foreach ($unmatched as $c => $ns) echo h($c) . ' (walk ' . h(implode(', ', $ns)) . '); '; echo '</small></p>'; }
