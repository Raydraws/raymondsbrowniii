<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg);
$w = walks($cfg, isset($_GET['refresh']));
page_top('Walk content', 'walks');
echo '<p>' . count($w) . ' published walks. <a href="?refresh=1">Refresh list</a> &nbsp; <span class=tag>Text editing is the next piece to build; for now each walk opens on the site.</span></p><div class="grid">';
foreach ($w as $x) {
  echo '<div class=card><div class=chip>' . thumb($cfg, $x, 96) . '<div><b>No. ' . (int)$x['n'] . '</b><br>' . h($x['title']) . '<br><small>' . h($x['date'] ?: 'date n/a') . '</small></div></div>';
  echo '<small>Music credit: ' . ($x['credits'] ? h(implode(', ', $x['credits'])) : '<i>none found</i>') . '</small><a class=btn href="' . h($x['url']) . '" target=_blank rel=noopener>View on site</a></div>';
}
echo '</div>';
