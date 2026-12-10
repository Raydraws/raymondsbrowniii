<?php
/** Side panel card editor: the rotating promo/tip cards shown beside the owner's page on desktop. Super-user page (linked from the Studio admin). */
require_once __DIR__ . '/_shell.php';
$GLOBALS['am_no_side'] = true; // admin editor: full width, no side panel
$k = (string) ($_REQUEST['k'] ?? '');
if (!hash_equals(am_sig('cards'), $k)) { http_response_code(403); am_shell('Not available', '<h1>This page is not available</h1>'); exit; }
$file = rtrim((string) am_cfg('public_dir'), '/') . '/side_cards.json';
$defaults = [
    ['kind' => 'promo', 'title' => 'From Design by Ray Brown', 'text' => 'Websites, graphics and daily-post tools, built for people who would rather be doing what they love.', 'button' => 'See what else we can do', 'url' => 'https://designbyraybrown.com'],
    ['kind' => 'tip', 'title' => 'Tip', 'text' => 'Busy week? Answer a few extra questions now. They wait in the kitty and post on days you are busy.', 'button' => '', 'url' => ''],
    ['kind' => 'tip', 'title' => 'Tip', 'text' => 'Add a resource shout-out to feature a group you love on your homepage.', 'button' => '', 'url' => ''],
];
$cards = $defaults; $custom = false;
if (is_file($file)) { $j = json_decode((string) file_get_contents($file), true); if (is_array($j) && $j) { $cards = $j; $custom = true; } }
$msg = '';
$sk = preg_match('/^[0-9a-f]{32}$/', (string) ($_REQUEST['s'] ?? '')) ? (string) $_REQUEST['s'] : '';
$sc = preg_match('/^[a-z0-9_-]{1,40}$/i', (string) ($_REQUEST['c'] ?? '')) ? (string) $_REQUEST['c'] : 'amber';
$studio = $sk !== '' ? '/studio/studio.php?k=' . $sk . '&c=' . rawurlencode($sc) : '';
if (in_array(($_POST['do'] ?? ''), ['save', 'saveclose'], true)) {
    $rows = []; $errors = [];
    foreach ((array) ($_POST['c'] ?? []) as $i => $c) {
        if (!is_array($c) || !empty($c['remove'])) { continue; }
        $title = trim((string) ($c['title'] ?? '')); $text = trim((string) ($c['text'] ?? ''));
        $btn = trim((string) ($c['button'] ?? '')); $url = trim((string) ($c['url'] ?? ''));
        $kind = ((string) ($c['kind'] ?? '')) === 'promo' ? 'promo' : 'tip';
        if ($title === '' && $text === '') { continue; }
        if (mb_strlen($title) > 60 || mb_strlen($text) > 300 || mb_strlen($btn) > 40) { $errors[] = 'Card ' . ((int) $i + 1) . ': title up to 60, text up to 300, button up to 40 characters'; continue; }
        if ($url !== '' && !preg_match('#^https?://[^\s]+$#i', $url)) { $errors[] = 'Card ' . ((int) $i + 1) . ': the link must start with http:// or https://'; continue; }
        if ($url === '') { $btn = ''; }
        $rows[] = ['o' => (float) ($c['order'] ?? $i), 'card' => ['kind' => $kind, 'title' => $title, 'text' => $text, 'button' => $btn, 'url' => $url]];
    }
    usort($rows, fn($a, $b) => $a['o'] <=> $b['o']);
    $out = array_slice(array_map(fn($r) => $r['card'], $rows), 0, 8);
    if ($errors) { $msg = '<p class="err" role="alert">Not saved: ' . am_h(implode('; ', $errors)) . '</p>'; }
    else {
        if (is_file($file)) { @copy($file, $file . '.bak'); }
        $tmp = $file . '.tmp';
        if (file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) !== false && rename($tmp, $file)) {
            $cards = $out ?: $defaults; $custom = (bool) $out;
            am_log('side-cards', (string) count($out));
            if (($_POST['do'] ?? '') === 'saveclose' && $studio !== '') { header('Location: ' . $studio); exit; }
            $msg = '<p style="color:#0a6b34;font-weight:bold" role="status">Saved. ' . ($out ? count($out) . ' card(s) will rotate.' : 'No custom cards, so the default cards show.') . '</p>';
        } else { $msg = '<p class="err" role="alert">Could not save the cards file.</p>'; }
    }
}
$cards = array_slice(array_values($cards), 0, 8);
while (count($cards) < min(8, count($cards) + 1) && count($cards) < 8) { $cards[] = ['kind' => 'tip', 'title' => '', 'text' => '', 'button' => '', 'url' => '']; break; }
$f = 'style="width:100%;font:inherit;padding:8px;border:2px solid #0a6b34;border-radius:10px;margin:2px 0 8px;box-sizing:border-box"';
$h = '<style>.cg{display:grid;grid-template-columns:1fr;gap:14px}@media(min-width:900px){main{max-width:1280px!important}.cg{grid-template-columns:repeat(3,minmax(0,1fr))}}.cg fieldset{margin:0!important}.bar{display:flex;gap:12px;flex-wrap:wrap;align-items:center;margin:12px 0}.bar a{font-weight:bold}</style>' . ($studio !== '' ? '<p class="bar"><a href="' . am_h($studio) . '">&larr; Back to Studio</a></p>' : '') . '<h1>Side panel cards</h1><p>These cards rotate beside the page on desktop (every 9 seconds). Use <b>promo</b> for an ad or partner, <b>tip</b> for a helpful note. Order is the number on the left; remove ticks delete a card. Up to 8 cards.'
   . ($custom ? '' : ' <b>Right now the default cards show;</b> saving replaces them with yours.') . '</p>' . $msg
   . '<form method="post"><input type="hidden" name="k" value="' . am_h($k) . '"><input type="hidden" name="s" value="' . am_h($sk) . '"><input type="hidden" name="c" value="' . am_h($sc) . '"><div class="cg">';
foreach ($cards as $i => $c) {
    $n = $i + 1;
    $h .= '<fieldset style="border:2px solid #0a6b34;border-radius:14px;margin:0 0 14px;padding:12px"><legend>Card ' . $n . '</legend>'
        . '<label>Order <input type="number" name="c[' . $i . '][order]" value="' . $n . '" step="0.5" style="width:70px"></label> '
        . '<label>Kind <select name="c[' . $i . '][kind]"><option value="promo"' . (($c['kind'] ?? '') === 'promo' ? ' selected' : '') . '>promo</option><option value="tip"' . (($c['kind'] ?? '') !== 'promo' ? ' selected' : '') . '>tip</option></select></label> '
        . '<label><input type="checkbox" name="c[' . $i . '][remove]" value="1"> remove</label>'
        . '<label>Title<input ' . $f . ' name="c[' . $i . '][title]" maxlength="60" value="' . am_h((string) ($c['title'] ?? '')) . '"></label>'
        . '<label>Text<textarea ' . $f . ' rows="3" maxlength="300" name="c[' . $i . '][text]">' . am_h((string) ($c['text'] ?? '')) . '</textarea></label>'
        . '<label>Button words (optional)<input ' . $f . ' name="c[' . $i . '][button]" maxlength="40" value="' . am_h((string) ($c['button'] ?? '')) . '"></label>'
        . '<label>Link (optional, must start with https://)<input ' . $f . ' name="c[' . $i . '][url]" value="' . am_h((string) ($c['url'] ?? '')) . '"></label>'
        . '</fieldset>';
}
am_shell('Side panel cards', $h . '</div><p class="bar"><button class="go" name="do" value="saveclose">Save and close</button> <button class="go" name="do" value="save">Save and stay</button> ' . ($studio !== '' ? '<a href="' . am_h($studio) . '">Close without saving</a>' : '') . '</p></form>');
