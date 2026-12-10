<?php
/** Side panel + brand background + rolling clouds for the owner pages built with am_shell (line-up, settings, ...).
 *  Only active for a client that has side_theme.json in its public folder: {"clouds":"https://.../clouds.gif","bg":"#89e195"}. Other clients are untouched.
 *  Cards come from side_cards.json in the same folder (edited on cards.php). */
function am_shell_extra(): string {
    if (!empty($GLOBALS['am_no_side']) || http_response_code() >= 400) { return ''; }
    $dir = rtrim((string) am_cfg('public_dir'), '/');
    $tf = $dir . '/side_theme.json';
    if (!is_file($tf)) { return ''; }
    $t = json_decode((string) file_get_contents($tf), true); if (!is_array($t)) { $t = []; }
    $bg = (isset($t['bg']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string) $t['bg'])) ? $t['bg'] : '#89e195';
    $cl = (isset($t['clouds']) && preg_match('#^https?://[^\s"\'<>()]+$#', (string) $t['clouds'])) ? $t['clouds'] : '';
    $q = '?k=' . am_sig('answer-page');
    $kS = am_sig('settings'); $kL = am_sig('lineup');
    $cards = [
        ['kind' => 'promo', 'title' => 'From Design by Ray Brown', 'text' => 'Websites, graphics and daily-post tools, built for people who would rather be doing what they love.', 'button' => 'See what else we can do', 'url' => 'https://designbyraybrown.com'],
        ['kind' => 'tip', 'title' => 'Tip', 'text' => 'Busy week? Answer a few extra questions now. They wait in the kitty and post on days you are busy.', 'button' => '', 'url' => ''],
        ['kind' => 'tip', 'title' => 'Tip', 'text' => 'Add a resource shout-out to feature a group you love on your homepage.', 'button' => '', 'url' => ''],
    ];
    $f = $dir . '/side_cards.json';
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
    $css = '<style>html,body{background:' . $bg . '}'
        . ($cl !== '' ? '.stripe{position:relative;z-index:1}.stripe::after{content:"";position:absolute;top:100%;left:0;right:0;height:8.3vw;min-height:48px;max-height:160px;background:url(' . $cl . ') no-repeat center top/100% 100%;pointer-events:none}' : '')
        . '.emb .top{display:none}.emb .stripe{height:0}.emb main{margin-top:0!important;padding-top:24px!important}main{position:relative;z-index:1}.side{display:none}'
        . '@media(min-width:860px){main{max-width:1180px;display:grid;grid-template-columns:minmax(0,1fr) 400px;column-gap:40px;align-items:start;padding:0 40px}'
        . 'main>.card{grid-column:1}.side{display:block;grid-column:2;grid-row:1;padding-top:0}'
        . '.sidecard{background:#fff;border-radius:28px;padding:26px 24px;box-shadow:0 6px 0 rgba(10,107,52,.18);margin:0 0 22px}'
        . '.sidecard h2{font-size:14px;letter-spacing:.08em;text-transform:uppercase;color:#0a6b34;margin:0 0 14px}.sidecard p{margin:0 0 16px;line-height:1.45;color:#333}'
        . '.sbtn{display:block;text-align:center;text-decoration:none;font-weight:700;font-size:17px;border-radius:28px;padding:14px 18px;margin:0 0 10px;background:#0a6b34;color:#fff}'
        . '.sbtn.alt{background:#fff;color:#0a6b34;border:2px solid #0a6b34}.sbtn:hover{filter:brightness(1.1)}'
        . '.rot{min-height:210px;background:#f4fff4}.rc{display:none;animation:rcin .6s ease}.rc.on{display:block}.rc:last-of-type{margin:0}'
        . '@keyframes rcin{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}'
        . '.dots{display:flex;gap:8px;justify-content:center;margin-top:12px}.dots button{width:10px;height:10px;min-height:0;padding:0;margin:0;border-radius:50%;border:0;background:#b9d9bf;cursor:pointer}.dots button.cur{background:#0a6b34}'
        . '@media(prefers-reduced-motion:reduce){.rc{animation:none}}}</style>';
    // inside the client's own website (an iframe) the site header is already there, so hide this page's own header bar
    $emb = '<script>try{if(self!==top){document.documentElement.className+=" emb";}}catch(e){document.documentElement.className+=" emb";}</script>';
    return $css . $emb . $h;
}
