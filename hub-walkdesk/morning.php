<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg); post_guard();
$csrf = $_SESSION['csrf'];
$sort = (string)($_GET['sort'] ?? 'track'); $src = (string)($_GET['src'] ?? 'all'); if (!in_array($src, ['all', 'store', 'library', 'nomusic'], true)) $src = 'all'; $p = max(1, (int)($_GET['p'] ?? 1));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $a = (string)($_POST['do'] ?? ''); $slug = (string)($_POST['slug'] ?? '');
  if ($a === 'used') { $nums = array_filter(array_map('intval', preg_split('/[\s,]+/', (string)($_POST['walks'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))); $r = bridge($cfg, ['action' => 'set_used', 'slug' => $slug, 'walks' => array_values($nums)]); }
  elseif ($a === 'queue_add' || $a === 'queue_remove') $r = bridge($cfg, ['action' => $a, 'slug' => $slug, 'walk' => (int)($_POST['walk'] ?? 0)]);
  elseif ($a === 'note') $r = bridge($cfg, ['action' => 'set_note', 'slug' => $slug, 'note' => (string)($_POST['note'] ?? '')]);
  else $r = null;
  header('Location: /walk-desk/morning.php?sort=' . urlencode($sort) . '&src=' . urlencode($src) . '&p=' . $p . ($r ? '' : '&e=1') . '#t-' . rawurlencode($slug)); exit;
}
$d = bridge($cfg, ['action' => 'get']); $walks = walks($cfg, isset($_GET['refresh'])); $wl = bridge($cfg, ['action' => 'walk_list']);
page_top('Morning Walk', 'morning');
if (!$d) { echo '<p><b>Could not reach the bridge.</b> Try again in a minute.</p>'; exit; }
$ids = []; $allWalks = []; foreach (($wl['walks'] ?? []) as $x) { $ids[(int)$x['n']] = $x; $allWalks[(int)$x['n']] = $x; }
$msg = ['saved' => 'Saved.', 'drafted' => 'Draft created.'][$_GET['m'] ?? ''] ?? '';
if (isset($_GET['e'])) $msg = 'That did not save. Try again.';
echo ($msg ? '<p style="text-align:center"><b>' . h($msg) . '</b></p>' : '') . '<p style="text-align:center"><a class="btn o" href="/walk-desk/new_walk.php">New walk (typed entry)</a> &nbsp; <a href="?refresh=1&sort=' . h($sort) . '&src=' . h($src) . '">Refresh credits</a></p>';
$btns = function (int $n) use ($ids, $walks, $cfg): string {
  $o = ''; if (isset($ids[$n])) $o .= '<a class="btn o" href="/walk-desk/walk_edit.php?id=' . (int)$ids[$n]['id'] . '">Edit</a>';
  $pub = $walks[$n]['url'] ?? (isset($ids[$n]) && (int)$ids[$n]['state'] === 1 ? $cfg['site'] . '/journal/' . $ids[$n]['alias'] : '');
  if ($pub) $o .= '<a class="btn" href="' . h($pub) . '" target=_blank rel=noopener>View</a>';
  return '<span class=acts>' . $o . '</span>';
};
$chip = function (int $n, string $extra = '') use ($walks, $ids, $cfg, $btns): string {
  $wk = $walks[$n] ?? null; $x = $ids[$n] ?? null; $title = $wk['title'] ?? ($x['title'] ?? ''); $date = $wk['date'] ?? substr((string)($x['created'] ?? ''), 0, 10);
  $nn = sprintf('%03d', $n);
  return '<div class=chip>' . thumb($cfg, ['thumb' => "/images/journal/walk/$nn/from-the-walk-$nn-square.jpg"], 56) . '<span style="flex:1"><b>No. ' . $n . '</b>' . ($x && (int)$x['state'] !== 1 ? ' <span class=tag>draft</span>' : '') . ' ' . h($title) . '<br><small>' . h($date) . h($extra) . '</small></span>' . $btns($n) . '</div>';
};
$bySlug = []; foreach ($d['tracks'] as $t) $bySlug[$t['slug']] = $t + ['nums' => [], 'auto' => []];
foreach ($d['used'] as $s => $nums) if (isset($bySlug[$s])) $bySlug[$s]['nums'] = array_map('intval', $nums);
$unmatched = [];
foreach ($walks as $wk) foreach ($wk['credits'] as $c) { $s = norm($c); if (isset($bySlug[$s])) $bySlug[$s]['auto'][] = $wk['n']; elseif (isset($bySlug['lib-' . $s])) $bySlug['lib-' . $s]['auto'][] = $wk['n']; else $unmatched[$c][] = $wk['n']; }
$withMusic = [];
foreach ($bySlug as $s => &$t) { $t['all'] = array_values(array_unique(array_merge($t['nums'], $t['auto']))); sort($t['all']); foreach ($t['all'] as $n) $withMusic[$n] = 1; $t['wl'] = array_values(array_filter(array_map(fn($n) => $walks[$n] ?? null, $t['all']))); } unset($t);
$first = fn($t) => $t['wl'] ? $t['wl'][0] : null;
$latest = fn($t) => $t['wl'] ? max(array_column($t['wl'], 'date')) : '';
$labels = ['track' => 'Track A to Z', 'walkname' => 'Walk name A to Z', 'walknum' => 'Walk number (low to high)', 'date' => 'Walk date (newest first)', 'used' => 'Used first', 'unused' => 'Unused first'];
if (!isset($labels[$sort])) $sort = 'track';
$srcLabels = ['all' => 'Everything', 'store' => 'Raysbeats.com', 'library' => 'Loose MP3s', 'nomusic' => 'Walks with no track'];
$bar = '<form method=get class=bar><span><label>Show</label><select name=src onchange="this.form.submit()">';
foreach ($srcLabels as $k => $l) $bar .= '<option value="' . $k . '"' . ($k === $src ? ' selected' : '') . '>' . h($l) . '</option>';
$bar .= '</select></span>';
if ($src !== 'nomusic') { $bar .= '<span><label>Sort</label><select name=sort onchange="this.form.submit()">'; foreach ($labels as $k => $l) $bar .= '<option value="' . $k . '"' . ($k === $sort ? ' selected' : '') . '>' . h($l) . '</option>'; $bar .= '</select></span>'; }
$per = 6; $q = []; foreach ($d['queue'] as $x) $q[$x['slug']][] = $x['walk'];
$pager = function (int $pages) use (&$p, $sort, $src) { $o = '<p style="text-align:center">'; for ($i = 1; $i <= $pages; $i++) $o .= $i === $p ? "<b>$i</b> " : '<a href="?sort=' . h($sort) . '&src=' . h($src) . '&p=' . $i . '">' . $i . '</a> '; return $o . '</p>'; };
if ($src === 'nomusic') {
  $list = array_values(array_filter($allWalks, fn($x) => !isset($withMusic[(int)$x['n']]))); usort($list, fn($a, $b) => $b['n'] <=> $a['n']);
  $pages = max(1, (int)ceil(count($list) / $per)); $p = min($pages, $p);
  echo $bar . '<span class=tag>' . count($list) . ' walks with no music credit or track</span></form><div class="grid" style="margin-top:12px">';
  foreach (array_slice($list, ($p - 1) * $per, $per) as $x) echo '<div class=card>' . $chip((int)$x['n'], ' · ' . (int)$x['words'] . ' words') . '</div>';
  echo '</div>' . $pager($pages); exit;
}
$list = array_values(array_filter($bySlug, fn($t) => $src === 'all' || (($t['kind'] ?? 'store') === $src)));
$cmp = ['track' => fn($a, $b) => strcasecmp($a['title'], $b['title']),
  'walkname' => fn($a, $b) => (!$a['wl'] <=> !$b['wl']) ?: (($a['wl'] && $b['wl']) ? strcasecmp($first($a)['title'], $first($b)['title']) : strcasecmp($a['title'], $b['title'])),
  'walknum' => fn($a, $b) => (!$a['all'] <=> !$b['all']) ?: ((($a['all'][0] ?? 0) <=> ($b['all'][0] ?? 0)) ?: strcasecmp($a['title'], $b['title'])),
  'date' => fn($a, $b) => (!$latest($a) <=> !$latest($b)) ?: (strcmp($latest($b), $latest($a)) ?: strcasecmp($a['title'], $b['title'])),
  'used' => fn($a, $b) => (!$a['all'] <=> !$b['all']) ?: strcasecmp($a['title'], $b['title']),
  'unused' => fn($a, $b) => (!$b['all'] <=> !$a['all']) ?: strcasecmp($a['title'], $b['title'])];
usort($list, $cmp[$sort]);
echo $bar . '<span class=tag>' . count(array_filter($list, fn($t) => $t['all'])) . ' used, ' . count(array_filter($list, fn($t) => !$t['all'])) . ' unused</span></form>';
if ($d['queue']) { echo '<div class=card style="margin:12px 0"><b>Queue for upcoming walks</b>'; foreach ($d['queue'] as $x) echo '<form method=post action="?sort=' . h($sort) . '&src=' . h($src) . '&p=' . $p . '"><span>Walk ' . (int)$x['walk'] . ': ' . h($bySlug[$x['slug']]['title'] ?? $x['slug']) . '</span><input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . h($x['slug']) . '"><input type=hidden name=walk value=' . (int)$x['walk'] . '><button name=do value=queue_remove>Remove</button></form>'; echo '</div>'; }
$pages = max(1, (int)ceil(count($list) / $per)); $p = min($pages, $p);
echo '<div class="grid" style="margin-top:12px">';
foreach (array_slice($list, ($p - 1) * $per, $per) as $t) {
  $s = $t['slug']; $act = '?sort=' . h($sort) . '&src=' . h($src) . '&p=' . $p; $hid = '<input type=hidden name=csrf value="' . $csrf . '"><input type=hidden name=slug value="' . h($s) . '">';
  $lib = ($t['kind'] ?? '') === 'library';
  echo '<div class=card id="t-' . h($s) . '"><div><b style="font-size:18px">' . h($t['title']) . '</b> ' . ($t['all'] ? '' : '<span class=tag>unused</span>') . ($lib ? ' <span class=tag>loose mp3</span>' : '') . '</div>';
  echo '<audio controls preload=none src="' . ($lib ? 'https://www.raysbeats.com/images/audio/raysbeats/' : 'https://downloads.raysbeats.com/previews/') . rawurlencode($t['file']) . '"></audio>';
  foreach ($t['all'] as $n) { if (isset($walks[$n]) || isset($ids[$n])) echo $chip((int)$n, in_array($n, $t['auto'], true) ? ' · from credits' : ''); else echo '<small>Also walk ' . (int)$n . ' (not found)</small>'; }
  echo '<div class=two><form method=post action="' . $act . '">' . $hid . '<input type=text name=walks value="' . h(implode(', ', $t['nums'])) . '" placeholder="Used for walk #" aria-label="Used for walk number"><button name=do value=used>Save</button></form>'
    . '<form method=post action="' . $act . '">' . $hid . '<input type=number name=walk min=1 max=9999 placeholder="Queue walk #" aria-label="Queue for walk number"><button class=o name=do value=queue_add>Queue</button></form></div>'
    . (isset($q[$s]) ? '<small>queued: walk ' . h(implode(', ', $q[$s])) . '</small>' : '');
  echo '<form method=post action="' . $act . '">' . $hid . '<input type=text name=note value="' . h($d['notes'][$s] ?? '') . '" placeholder="Note" maxlength=500 style="flex:1"><button name=do value=note>Save note</button></form></div>';
}
echo '</div>' . $pager($pages);
if ($unmatched) { echo '<p><small>Credited on walks but not in any track list: '; foreach ($unmatched as $c => $ns) echo h($c) . ' (walk ' . h(implode(', ', $ns)) . '); '; echo '</small></p>'; }
