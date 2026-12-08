<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg);
$w = walks($cfg); $d = bridge($cfg, ['action' => 'get']);
page_top('Home', 'home');
$card = fn($href, $t, $s, $on = true) => '<div class="card' . ($on ? '' : ' dim') . '"><b style="font-size:20px">' . h($t) . '</b><span>' . h($s) . '</span>' . ($on ? '<a class="btn o" href="' . h($href) . '">Open</a>' : '<span class=tag>Coming soon</span>') . '</div>';
echo '<div class="grid">'
  . $card('/walk-desk/walks.php', 'Edit walk content', count($w) . ' published walks. Titles, dates, images and credits.')
  . $card('/walk-desk/tracks.php', 'Walk tracks', $d ? count($d['tracks']) . ' beats, ' . count($d['queue']) . ' queued for upcoming walks.' : 'Bridge not reachable right now.')
  . $card('', 'Photos and videos', 'Add, view and remove each walk\'s media (deletes go to a 30-day trash).', false)
  . $card('', 'Your profile', 'Members will edit their own content here later.', false) . '</div>';
