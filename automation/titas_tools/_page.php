<?php
/** Shared page shell in the site's look: green, clouds, rounded cards, and Amber's cartoon saying hello. */

/** A pose scaled for the page (cached as a small PNG in img/). Returns an <img> tag, or '' if it cannot be made. */
function am_pose_img(string $pose, int $h): string {
    return ''; // Tita has no cartoon pose images
    if (!preg_match('/^[a-z_]+$/', $pose)) { return ''; }
    $src = am_root() . '/library/' . $pose . '.png';
    $dir = am_cfg('public_dir') . '/img';
    $file = "p_{$pose}_{$h}.png";
    if (!is_file("$dir/$file")) {
        if (!is_file($src)) { return ''; }
        if (!is_dir($dir)) { mkdir($dir, 0755, true); }
        $im = imagecreatefrompng($src);
        $sw = imagesx($im); $sh = imagesy($im);
        $dh = $h * 2; $dw = (int) round($sw * $dh / $sh); // 2x for sharp phone screens
        $out = imagecreatetruecolor($dw, $dh);
        imagealphablending($out, false); imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
        imagepng($out, "$dir/$file", 9);
        imagedestroy($im); imagedestroy($out);
    }
    [$w2, $h2] = getimagesize("$dir/$file");
    return '<img class="amber" src="img/' . $file . '" width="' . intdiv($w2, 2) . '" height="' . intdiv($h2, 2) . '" alt="">';
}

function am_greeting(): string {
    am_cfg();
    $hr = (int) date('G');
    return $hr < 12 ? 'Good morning' : ($hr < 17 ? 'Good afternoon' : 'Good evening');
}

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

function am_flag(string $f): bool { return function_exists('rf_features') ? rf_on(rf_features(), $f) : true; }
function am_side(): string {
    $k = am_side_key();
    if ($k === '') { return ''; }
    $q = '?k=' . $k; // the question page key; the other pages have their own keys
    $kS = function_exists('am_sig') ? am_sig('settings') : '';
    $kL = function_exists('am_sig') ? am_sig('lineup') : '';
    $cards = [
        ['kind' => 'promo', 'title' => 'From Design by Ray Brown', 'text' => 'Websites, graphics and daily-post tools, built for people who would rather be doing what they love.', 'button' => 'See what else we can do', 'url' => 'https://designbyraybrown.com'],
    ];
    $rc = function_exists('rf_cards') ? rf_cards() : null;
    $cards[] = ['kind' => 'tip', 'title' => 'Tip', 'text' => $rc ? $rc['tip'] : 'Busy week? Answer a few extra questions now. They wait in the kitty and post on days you are busy.', 'button' => '', 'url' => ''];
    if (am_flag('shout_out')) { $cards[] = ['kind' => 'tip', 'title' => 'Tip', 'text' => 'Add a resource shout-out to feature a group you love on your homepage.', 'button' => '', 'url' => '']; }
    $f = (function_exists('am_cfg') ? rtrim((string) am_cfg('public_dir'), '/') : __DIR__) . '/side_cards.json';
    if (is_file($f)) {
        $j = json_decode((string) file_get_contents($f), true);
        if (is_array($j) && $j) { $cards = $j; }
    }
    // way back to the member home on the client's own site (member.json), first button in the panel
    $back = '';
    $mf = (function_exists('am_cfg') ? rtrim((string) am_cfg('public_dir'), '/') : __DIR__) . '/member.json';
    if (is_file($mf)) {
        $mj = json_decode((string) file_get_contents($mf), true);
        $ms = rtrim((string) ($mj['site'] ?? ''), '/');
        if (preg_match('#^https://[a-z0-9.-]+$#i', $ms)) {
            $back = '<a class="sbtn alt" href="' . htmlspecialchars($ms . '/' . ltrim((string) ($mj['home_path'] ?? '/'), '/'), ENT_QUOTES) . '" target="_top">&larr; Member home</a>';
        }
    }
    $h = '<aside class="side"><div class="sidecard"><h2>Jump to</h2>' . $back
        . (rf_vocab()['specials'] ? '<a class="sbtn" href="specials.php' . $q . '">Daily upcoming specials</a>' : '<a class="sbtn" href="answer.php' . $q . '">Answer a question</a>')
        . (am_flag('shout_out') ? '<a class="sbtn" href="answer.php' . $q . '&amp;only=res">Add a resource shout-out</a>' : '')
        . ($kL !== '' && am_flag('lineup') ? '<a class="sbtn" href="lineup.php?k=' . $kL . '">See and reorder my line-up</a>' : '')
        . ($kS !== '' && am_flag('social_engine') ? '<a class="sbtn" href="settings.php?k=' . $kS . '">Post ending settings</a>' : '') . '</div>'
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
    if (am_flag('lineup') && function_exists('am_lineup') && function_exists('am_url') && function_exists('am_today')) {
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
    $pc = $rc ? $rc['promo'] : ['Planning a book launch?', 'Design by Ray Brown can put together a launch kit for you: graphics, a landing page and a posting plan, ready to share.', 'Ask about a launch kit', 'https://designbyraybrown.com'];
    $b .= '<div class="bcard"><h2>' . am_h($pc[0]) . '</h2><p>' . am_h($pc[1]) . '</p><a class="sbtn" href="' . am_h($pc[3]) . '" target="_blank" rel="noopener">' . am_h($pc[2]) . '</a></div>';
    $h .= '<div class="bottombar">' . $b . '</div>';
    return $h;
}

function am_page(string $title, string $body, ?string $pose = null, string $says = '', string $below = ''): void {
    header('Content-Type: text/html; charset=UTF-8');
    header("Content-Security-Policy: frame-ancestors 'self' https://titastreats.com https://www.titastreats.com");
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    $hero = '';
    if ($pose !== null) {
        $img = am_pose_img($pose, 150);
        $hero = '<div class="hero">' . $img . ($says !== '' ? '<p class="says">' . $says . '</p>' : '') . '</div>';
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">'
        . '<title>' . am_h($title) . '</title><style>
*{box-sizing:border-box}body{margin:0;font-family:"Poppins","Helvetica Neue",Arial,sans-serif;background:#8ee48e;color:#212121;-webkit-text-size-adjust:100%}
.wrap{max-width:640px;margin:0 auto;padding:18px 14px 48px}
.hero{display:flex;align-items:flex-end;gap:10px;margin:0 6px -14px;position:relative;z-index:1}
.hero img.amber{flex:0 0 auto;display:block;height:150px;width:auto}
.says{background:#fff;border-radius:22px 22px 22px 6px;padding:12px 16px;margin:0 0 34px;font-weight:700;font-size:17px;line-height:1.3;color:#1e3550;box-shadow:0 4px 0 rgba(10,107,52,.18)}
.card{background:#fff;border-radius:28px;padding:26px 22px;box-shadow:0 6px 0 rgba(10,107,52,.18);position:relative}
h1{font-size:14px;letter-spacing:.08em;text-transform:uppercase;color:#1e3550;margin:0 0 12px}
.q{font-size:24px;line-height:1.25;font-weight:700;color:#1e3550;margin:0 0 18px}
label{display:block;font-weight:600;margin-bottom:8px}
textarea{width:100%;min-height:140px;font:inherit;font-size:18px;padding:14px;border:2px solid #1e3550;border-radius:16px;resize:vertical}
textarea:focus{outline:3px solid #f27ef2;outline-offset:2px}
.hint{color:#555;font-size:14px;margin:8px 0 0}
input.f{width:100%;font:inherit;font-size:18px;padding:13px 14px;border:2px solid #1e3550;border-radius:16px;margin-bottom:14px}
input.f:focus{outline:3px solid #f27ef2;outline-offset:2px}
.opt{font-weight:400;color:#555;font-size:14px}
.res{border:2px solid #1e3550;border-radius:22px;padding:16px;display:flex;gap:14px;align-items:center;margin:0 0 8px}
.res img{max-width:96px;max-height:64px;flex:0 0 auto}.res p{margin:0}.res strong{display:block;color:#1e3550;font-size:19px}
.res span{font-size:14px;color:#555;word-break:break-all}
.count{float:right;font-variant-numeric:tabular-nums}
.row{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}
button{font:inherit;font-weight:700;font-size:17px;border:0;border-radius:28px;padding:14px 22px;cursor:pointer;min-height:52px}
button:focus-visible{outline:3px solid #212121;outline-offset:2px}
.go{background:#1e3550;color:#fff}.alt{background:#fff;color:#1e3550;border:2px solid #1e3550}.no{background:#b050b0;color:#fff}
.quiet{background:none;color:#1e3550;text-decoration:underline}
img.post{width:100%;max-width:360px;border-radius:18px;display:block;margin:0 auto 16px;border:1px solid #ddd}
.note{background:#f4fff4;border-left:5px solid #1e3550;padding:10px 14px;border-radius:8px;margin:0 0 18px}
.err{background:#fff0f0;border-left:5px solid #c0392b;padding:10px 14px;border-radius:8px;margin:0 0 18px}
.said{font-size:18px;margin:0 0 6px}
.pills{display:flex;flex-wrap:wrap;gap:8px;margin:16px 4px 0;padding:0;list-style:none}
.pills li{background:#1e3550;color:#fff;border-radius:20px;padding:7px 14px;font-size:14px;font-weight:600}
.pills li.pink{background:#b050b0}
.last{margin:18px 4px 0;display:flex;gap:12px;align-items:center;background:rgba(255,255,255,.55);border-radius:18px;padding:10px}
.last img{width:84px;height:105px;border-radius:10px;object-fit:cover;flex:0 0 auto}
.last p{margin:0;font-size:14px;line-height:1.35}.last strong{display:block;color:#1e3550}
@media (max-width:480px){.row{flex-direction:column}.row button{width:100%}.q{font-size:22px}.hero img.amber{height:128px}.says{font-size:16px}}

/* desktop-v1 */
html,body{background:#89e195}
body{position:relative}
body::before{content:"";position:absolute;top:0;left:0;right:0;height:8.3vw;min-height:48px;max-height:160px;background:none no-repeat center top/100% 100%;pointer-events:none;z-index:0}
.wrap{position:relative;z-index:1}
.side{display:none}
.bottombar{display:none}
.prog{display:none}
@media (min-width:860px){
.wrap{max-width:none;display:grid;grid-template-columns:minmax(0,1fr) 400px;column-gap:40px;align-items:start;padding:28px 56px 64px}
.hero,.card,.pills,.last{grid-column:1}
.wrap{grid-template-rows:auto 1fr auto auto auto}
.hero{grid-row:1}.card{grid-row:2;align-self:stretch;position:relative}.pills{display:none}.last{grid-row:4}
.side{display:block;grid-column:2;grid-row:1 / span 3;padding-top:40px}
.hero img.amber{height:190px}
.says{font-size:20px;padding:14px 20px}
.card{padding:36px 40px;border-radius:32px}
.q{font-size:30px}
textarea{min-height:200px;font-size:19px}
.row button{min-width:170px}
img.post{max-width:480px}
.last{margin:18px auto 0;max-width:640px;width:100%}
.sidecard{background:#fff;border-radius:28px;padding:26px 24px;box-shadow:0 6px 0 rgba(10,107,52,.18);margin:0 0 22px}
.sidecard h2{font-size:14px;letter-spacing:.08em;text-transform:uppercase;color:#1e3550;margin:0 0 14px}
.sidecard p{margin:0 0 16px;line-height:1.45;color:#333}
.sbtn{display:block;text-align:center;text-decoration:none;font-weight:700;font-size:17px;border-radius:28px;padding:14px 18px;margin:0 0 10px;background:#1e3550;color:#fff}
.sbtn.alt{background:#fff;color:#1e3550;border:2px solid #1e3550}
.sbtn:hover{filter:brightness(1.1)}
.rot{display:grid;background:#f4fff4}
.rc{display:block;grid-area:1 / 1;opacity:0;visibility:hidden;transition:opacity .5s ease}
.rc.on{opacity:1;visibility:visible}
.rc p:last-child{margin-bottom:0}
.rot .dots{grid-area:2 / 1}
.dots{display:flex;gap:8px;justify-content:center;margin-top:12px}
.dots button{width:10px;height:10px;min-height:0;padding:0;border-radius:50%;border:0;background:#b9d9bf;cursor:pointer}
.dots button.cur{background:#1e3550}
.bottombar{display:grid;grid-column:1 / -1;grid-row:5;grid-template-columns:repeat(3,minmax(0,1fr));gap:22px;margin-top:34px}
.bcard{background:#1e3550;color:#fff;border-radius:28px;padding:26px 24px;box-shadow:0 6px 0 rgba(0,0,0,.18)}
.bcard h2{font-size:14px;letter-spacing:.08em;text-transform:uppercase;color:#fff;margin:0 0 14px}
.bcard p{margin:0 0 16px;line-height:1.45;color:#fff}
.bcard .sbtn,.bcard .sbtn.alt{background:#fff;color:#1e3550;border:0}
.bcard .ups{display:flex;gap:10px;margin:0 0 14px}
.bcard .up{flex:1;text-decoration:none;color:#fff;font-weight:700;font-size:14px;text-align:center}
.bcard .up img{display:block;width:100%;aspect-ratio:1;object-fit:cover;border-radius:14px;margin-bottom:6px}
.prog{position:absolute;top:0;right:0;bottom:0;width:240px;box-sizing:border-box;background:#1e3550;color:#fff;border-radius:0 32px 32px 0;display:flex;flex-direction:column;justify-content:center;gap:20px;padding:24px;text-align:center}
.prog h2{font-size:14px;letter-spacing:.08em;text-transform:uppercase;color:#fff;margin:0}
.prog b{display:block;font-size:44px;line-height:1.05;color:#fff}
.prog span{font-size:14px;color:#fff}
@media (prefers-reduced-motion:reduce){.rc{transition:none}}
}
@media (min-width:860px) and (max-width:1180px){
.wrap{grid-template-columns:minmax(0,1fr) 300px;column-gap:24px;padding:24px 28px 56px}
.card{padding:30px 230px 30px 28px}
.prog{width:200px;padding:18px}
.prog b{font-size:36px}
.q{font-size:26px}
.sbtn{font-size:16px;padding:12px 14px}
.sidecard{padding:22px 20px}
.bottombar{gap:16px}
.bcard{padding:22px 18px}
}

/* end desktop-v1 */
</style></head><body><main class="wrap">' . $hero . '<div class="card">' . $body . am_progress() . '</div>' . $below . am_side() . '</main>
<script>
(function(){var t=document.getElementById("t"),c=document.getElementById("cnt");if(!t||!c)return;
function u(){c.textContent=t.value.length+" / 400";}t.addEventListener("input",u);u();})();
(function(){function h(){try{parent.postMessage({tHeight:Math.ceil(document.documentElement.scrollHeight)},"https://titastreats.com");}catch(e){}}window.addEventListener("load",h);window.addEventListener("resize",h);document.addEventListener("toggle",function(){setTimeout(h,50);},true);document.addEventListener("click",function(){setTimeout(h,120);});setInterval(h,1500);})();
</script></body></html>';
}
