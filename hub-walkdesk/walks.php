<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg);
$r = bridge($cfg, ['action' => 'walk_list']); $pub = walks($cfg, isset($_GET['refresh']));
page_top('Walk content', 'walks');
if (!$r) { echo '<p><b>Could not reach the bridge or Joomla.</b> Try again in a minute.</p>'; exit; }
$m = ['saved' => 'Saved.', 'drafted' => 'Draft created.'][$_GET['m'] ?? ''] ?? '';
echo ($m ? '<p><b>' . h($m) . '</b></p>' : '') . '<p><a class="btn o" href="/walk-desk/new_walk.php">New walk (typed entry)</a> &nbsp; ' . count($r['walks']) . ' walks &nbsp; <a href="?refresh=1">Refresh credits</a></p><div class="grid">';
foreach ($r['walks'] as $x) {
  $cr = $pub[$x['n']]['credits'] ?? [];
  $nn = sprintf('%03d', $x['n']);
  echo '<div class=card><div class=chip>' . thumb($cfg, ['thumb' => "/images/journal/walk/$nn/from-the-walk-$nn-square.jpg"], 96) . '<div><b>No. ' . (int)$x['n'] . '</b> ' . ($x['state'] === 1 ? '' : '<span class=tag>draft</span>') . '<br>' . h($x['title']) . '<br><small>' . h(substr($x['created'], 0, 10)) . ' · ' . (int)$x['words'] . ' words</small></div></div>';
  echo '<small>Music credit: ' . ($cr ? h(implode(', ', $cr)) : '<i>none found</i>') . '</small><div style="display:flex;gap:6px"><a class="btn o" href="/walk-desk/walk_edit.php?id=' . (int)$x['id'] . '">Edit</a>' . ($x['state'] === 1 ? '<a class=btn href="' . h($cfg['site'] . '/journal/' . $x['alias']) . '" target=_blank rel=noopener>View</a>' : '') . '</div></div>';
}
echo '</div>';
