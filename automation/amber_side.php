/** Side panel (desktop only; CSS hides it on phones). Fixed "Jump to" buttons, then a rotating card area.
 *  Rotating cards come from side_cards.json next to this file (a list of {kind,title,text,button,url}); if it is missing the defaults below are used.
 *  kind: "promo" (partner or Design by Ray Brown ad) or "tip". Same panel for every client. */
/** The page key from the request, only when it is the real question-page key and the page is not an error page. */
function am_side_key(): string {
    $k = (isset($_REQUEST['k']) && preg_match('/^[a-f0-9]{32}$/', (string) $_REQUEST['k'])) ? (string) $_REQUEST['k'] : '';
    if ($k === '' || !function_exists('am_sig') || !hash_equals(am_sig('answer-page'), $k) || http_response_code() >= 400) { return ''; }
    return $k;
}

/** Progress panel shown on the right side of the main card (desktop only; CSS hides it on phones). */
function am_progress(): string {
    if (am_side_key() === '' || !function_exists('kitty_stats') || !function_exists('am_db')) { return ''; }
    try { $st = kitty_stats(am_db()); } catch (Throwable $e) { return ''; }
    return '<div class="prog" aria-label="Your progress"><h2>Your progress</h2>'
        . '<div><b>' . (int) $st['posted'] . '</b><span>answers posted</span></div>'
        . '<div><b>' . (int) $st['banked'] . '</b><span>in the kitty</span></div>'
        . '<div><b>' . (int) $st['streak'] . '</b><span>day streak</span></div></div>';
}

function am_side(): string {
    $k = am_side_key();
    if ($k === '') { return ''; }
    $q = '?k=' . $k; // the question page key; the other pages have their own keys
    $kS = function_exists('am_sig') ? am_sig('settings') : '';
    $kL = function_exists('am_sig') ? am_sig('lineup') : '';
    $cards = [
        ['kind' => 'promo', 'title' => 'From Design by Ray Brown', 'text' => 'Websites, graphics and daily-post tools, built for people who would rather be doing what they love.', 'button' => 'See what else we can do', 'url' => 'https://designbyraybrown.com'],
        ['kind' => 'tip', 'title' => 'Tip', 'text' => 'Busy week? Answer a few extra questions now. They wait in the kitty and post on days you are busy.', 'button' => '', 'url' => ''],
        ['kind' => 'tip', 'title' => 'Tip', 'text' => 'Add a resource shout-out to feature a group you love on your homepage.', 'button' => '', 'url' => ''],
    ];
    $f = (function_exists('am_cfg') ? rtrim((string) am_cfg('public_dir'), '/') : __DIR__) . '/side_cards.json';
    if (is_file($f)) {
        $j = json_decode((string) file_get_contents($f), true);
        if (is_array($j) && $j) { $cards = $j; }
    }
    $h = '<aside class="side"><div class="sidecard"><h2>Jump to</h2>'
        . '<a class="sbtn" href="answer.php' . $q . '">Answer a question</a>'
        . '<a class="sbtn" href="answer.php' . $q . '&amp;only=res">Add a resource shout-out</a>'
        . ($kL !== '' ? '<a class="sbtn" href="lineup.php?k=' . $kL . '">See and reorder my line-up</a>' : '')
        . ($kS !== '' ? '<a class="sbtn" href="settings.php?k=' . $kS . '">My settings</a>' : '') . '</div>'
        . '<div class="sidecard rot" id="rot">';
    $n = 0;
    foreach (array_slice($cards, 0, 8) as $c) {
        if (!is_array($c)) { continue; }
        $url = (string) ($c['url'] ?? '');
        if ($url !== '' && !preg_match('#^https?://#i', $url)) { $url = ''; }
        $btn = (string) ($c['button'] ?? '');
        $h .= '<div class="rc' . ($n === 0 ? ' on' : '') . ((($c['kind'] ?? '') === 'promo') ? ' promo' : '') . '">'
            . '<h2>' . am_h((string) ($c['title'] ?? '')) . '</h2><p>' . am_h((string) ($c['text'] ?? '')) . '</p>'
            . (($url !== '' && $btn !== '') ? '<a class="sbtn alt" href="' . am_h($url) . '" target="_blank" rel="noopener sponsored">' . am_h($btn) . '</a>' : '')
            . '</div>';
        $n++;
    }
    $h .= '<div class="dots" id="rdots"></div></div></aside>'
        . '<script>(function(){var r=document.getElementById("rot");if(!r)return;var c=r.querySelectorAll(".rc"),d=document.getElementById("rdots"),i=0,t;'
        . 'if(c.length<2){return;}'
        . 'for(var j=0;j<c.length;j++){(function(j){var b=document.createElement("button");b.type="button";b.setAttribute("aria-label","Card "+(j+1));b.onclick=function(){go(j);};d.appendChild(b);})(j);}'
        . 'function go(n){c[i].classList.remove("on");i=n;c[i].classList.add("on");var b=d.children;for(var j=0;j<b.length;j++){b[j].className=j===i?"cur":"";}}'
        . 'function start(){if(window.matchMedia&&matchMedia("(prefers-reduced-motion: reduce)").matches)return;t=setInterval(function(){go((i+1)%c.length);},9000);}'
        . 'r.onmouseenter=function(){clearInterval(t);};r.onmouseleave=start;go(0);start();})();</script>';
    // bottom row (desktop only, dark green): coming up, links to the client's own site, add-on card
    $b = '';
    if (function_exists('am_lineup') && function_exists('am_url') && function_exists('am_today')) {
        try {
            $up = ''; $t = am_today();
            foreach (am_lineup(3) as $L) {
                $r = $L['item'] ?? null; if (!$r) { continue; }
                $d = (string) $L['day'];
                $n = $d === $t ? 'Today' : ($d === date('Y-m-d', strtotime($t . ' +1 day')) ? 'Tomorrow' : date('D', strtotime($d)));
                $img = (!empty($r['image']) && is_file(rtrim((string) am_cfg('public_dir'), '/') . '/img/' . $r['image'])) ? '<img src="' . am_h(am_url('img/' . $r['image'])) . '" alt="">' : '';
                $up .= '<a class="up" href="lineup.php?k=' . $kL . '">' . $img . '<span>' . am_h($n) . '</span></a>';
            }
            if ($up !== '') { $b .= '<div class="bcard"><h2>Coming up</h2><div class="ups">' . $up . '</div><a class="sbtn" href="lineup.php?k=' . $kL . '">See and reorder my line-up</a></div>'; }
        } catch (Throwable $e) { /* skip this card */ }
    }
    $tf = (function_exists('am_cfg') ? rtrim((string) am_cfg('public_dir'), '/') : __DIR__) . '/side_theme.json';
    $theme = is_file($tf) ? json_decode((string) file_get_contents($tf), true) : null;
    $sl = '';
    foreach (array_slice((array) ($theme['site_links'] ?? []), 0, 4) as $l) {
        if (!is_array($l) || empty($l['label']) || empty($l['url']) || !preg_match('#^https?://#i', (string) $l['url'])) { continue; }
        $sl .= '<a class="sbtn" href="' . am_h((string) $l['url']) . '" target="_blank" rel="noopener">' . am_h((string) $l['label']) . '</a>';
    }
    if ($sl !== '') { $b .= '<div class="bcard"><h2>From your site</h2><p>Jump to a page on your website, handy for sharing.</p>' . $sl . '</div>'; }
    $b .= '<div class="bcard"><h2>Planning a book launch?</h2><p>Design by Ray Brown can put together a launch kit for you: graphics, a landing page and a posting plan, ready to share.</p><a class="sbtn" href="https://designbyraybrown.com" target="_blank" rel="noopener">Ask about a launch kit</a></div>';
    $h .= '<div class="bottombar">' . $b . '</div>';
    return $h;
}

