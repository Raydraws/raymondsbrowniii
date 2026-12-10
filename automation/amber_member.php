<?php
/** Member home: the page a client lands on after logging in to their site. Same page for every client.
 *  Optional per-client file public_dir/member.json: {"name","plan","note","help_email","tools":[{"title","text","url","button"}]}. */
require_once __DIR__ . '/_shell.php';
$GLOBALS['am_no_side'] = true;
$k = (string) ($_REQUEST['k'] ?? '');
if (!hash_equals(am_sig('member'), $k) && !hash_equals(am_sig('answer-page'), $k)) { http_response_code(403); am_shell('Not available', '<h1>This page is not available</h1>'); exit; }
$pub = rtrim((string) am_cfg('public_dir'), '/');
$mf = $pub . '/member.json';
$m = is_file($mf) ? (json_decode((string) file_get_contents($mf), true) ?: []) : [];
$name = trim((string) ($m['name'] ?? '')) ?: 'there';
$who = trim((string) preg_replace('/[^\p{L}\p{M}\' -]/u', '', (string) ($_GET['n'] ?? ''))); // first name of whoever is logged in on the client site
$who = mb_substr(preg_split('/\s+/', $who)[0] ?? '', 0, 30);
if ($who !== '') { $name = $who; }
$plan = trim((string) ($m['plan'] ?? '')) ?: 'Daily Post Studio: all tools included';
$note = trim((string) ($m['note'] ?? ''));
$help = trim((string) ($m['help_email'] ?? '')) ?: 'info@raydraws.com';
if (!filter_var($help, FILTER_VALIDATE_EMAIL)) { $help = 'info@raydraws.com'; }
$kA = am_sig('answer-page'); $kS = am_sig('settings'); $kL = am_sig('lineup');
if (!function_exists('kitty_stats')) {
    function kitty_stats(PDO $db): array { // same counts as the answer page
        $banked = (int) $db->query("SELECT COUNT(*) FROM statements WHERE source='answer' AND status='approved'")->fetchColumn();
        $days = $db->query("SELECT DISTINCT date(created_at) d FROM statements WHERE source='answer' ORDER BY d DESC LIMIT 60")->fetchAll(PDO::FETCH_COLUMN);
        $streak = 0; $cursor = am_today();
        if ($days && $days[0] !== $cursor) { $cursor = date('Y-m-d', strtotime('-1 day')); }
        foreach ($days as $d) { if ($d === $cursor) { $streak++; $cursor = date('Y-m-d', strtotime($cursor . ' -1 day')); } else { break; } }
        $total = (int) $db->query("SELECT COUNT(*) FROM statements WHERE source='answer' AND status='posted' AND ig_media_id <> 'preview'")->fetchColumn();
        return ['banked' => $banked, 'streak' => $streak, 'posted' => $total];
    }
}
$st = ['posted' => 0, 'banked' => 0, 'streak' => 0];
try { $st = kitty_stats(am_db()); } catch (Throwable $e) { }
$next = '';
try {
    $t = am_today();
    foreach (am_lineup(1) as $L) {
        if (!empty($L['item'])) {
            $d = (string) $L['day'];
            $when = $d === $t ? 'Today' : ($d === date('Y-m-d', strtotime($t . ' +1 day')) ? 'Tomorrow' : date('l', strtotime($d)));
            $next = $when . ': ' . (string) ($L['item']['text'] ?? '');
        }
    }
} catch (Throwable $e) { }
if (isset($_GET['embed'])) { // super-user helper: ready-to-paste Joomla snippet (put it in a Registered-only article)
    $src = 'https://bridge.raymondsbrowniii.com/' . trim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/member.php?k=' . $k . '&frag=1';
    $code = '<div id="mh-box"><p>Loading your member home...</p></div><script>(function(){var b=document.getElementById("mh-box"),u="' . $src . '";function go(n){fetch(u+(n?"&n="+encodeURIComponent(n):"")).then(function(r){return r.text();}).then(function(h){b.innerHTML=h;}).catch(function(){b.innerHTML="<p>Could not load. Please refresh the page.</p>";});}fetch("/index.php?option=com_users&view=profile",{credentials:"same-origin"}).then(function(r){return r.text();}).then(function(t){var d=new DOMParser().parseFromString(t,"text/html"),m=(d.body.textContent||"").match(/Name:\\s*(.+?)\\s*Username:/);go(m?m[1].trim().split(" ")[0]:"");}).catch(function(){go("");});})();</script>';
    am_shell('Embed code', '<h1>Embed code</h1><p>Paste this into a Joomla article (Code view) whose Access is set to Registered.</p><textarea id="ec" readonly rows="6" style="width:100%;box-sizing:border-box" onclick="this.select()">' . am_h($code) . '</textarea>');
    exit;
}
$site = rtrim((string) ($m['site'] ?? ''), '/');
if (!preg_match('#^https://[a-z0-9.-]+$#i', $site)) { $site = ''; }
$tools = [
    ['Answer a question', 'Bank a few answers. They post on days you are busy.', $site !== '' ? $site . '/daily-question.html?k=' . $kA : 'answer.php?k=' . $kA, 'Open'],
    ['Add a resource shout-out', 'Feature a group you love on your homepage.', 'answer.php?k=' . $kA . '&only=res', 'Open'],
    ['My line-up', 'See what posts next and reorder it.', 'lineup.php?k=' . $kL, 'Open'],
    ['My settings', 'Times, tone and what goes out.', 'settings.php?k=' . $kS, 'Open'],
];
if ($site !== '') { $tools[] = ['My account', 'Change your name, email or password.', $site . '/index.php?option=com_users&view=profile&layout=edit', 'Open']; }
foreach (array_slice((array) ($m['tools'] ?? []), 0, 4) as $x) {
    if (is_array($x) && !empty($x['title']) && !empty($x['url']) && preg_match('#^https?://#i', (string) $x['url'])) {
        $tools[] = [(string) $x['title'], (string) ($x['text'] ?? ''), (string) $x['url'], (string) ($x['button'] ?? 'Open')];
    }
}
$h = '<style>.mh h1,.mh h2,.nxt b{font-weight:800!important}.mh h1{margin:0 0 4px}.mh .sub{margin:0 0 18px;color:#2d5a3a}.mstats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:0 0 18px}.mstats div{background:#0a6b34;color:#fff;border-radius:18px;padding:14px;text-align:center}.mstats b{display:block;font-size:34px;line-height:1.1}.mstats span{font-size:14px}'
   . '.nxt{background:#f4fff4;border:2px solid #0a6b34;border-radius:18px;padding:14px 16px;margin:0 0 18px}.nxt b{display:block;font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#0a6b34}'
   . '.mt{display:grid;grid-template-columns:1fr;gap:14px;margin:0 0 18px}@media(min-width:700px){.mt{grid-template-columns:repeat(2,1fr)}}@media(min-width:1000px){.mt{grid-template-columns:repeat(4,1fr)}}'
   . '.mt .t{border:2px solid #0a6b34;border-radius:18px;padding:16px;display:flex;flex-direction:column;gap:8px;background:#fff}.mt .t h2{margin:0;font-size:18px}.mt .t p{margin:0;flex:1}'
   . '.mb{display:inline-block;background:#0a6b34;color:#fff;font-weight:bold;text-decoration:none;border-radius:999px;padding:10px 18px;text-align:center}.mt .t.soon{opacity:.65}'
   . '.pl{display:grid;grid-template-columns:1fr;gap:14px}@media(min-width:700px){.pl{grid-template-columns:1fr 1fr}}.pl div{background:#f4fff4;border-radius:18px;padding:16px}.pl h2{margin:0 0 6px;font-size:18px}</style>'
   . '<div class="mh"><h1>Hi ' . am_h($name) . '!</h1><p class="sub">Your tools in one place.</p>'
   . '<div class="mstats"><div><b>' . (int) $st['posted'] . '</b><span>answers posted</span></div><div><b>' . (int) $st['banked'] . '</b><span>in the kitty</span></div><div><b>' . (int) $st['streak'] . '</b><span>day streak</span></div></div>'
   . ($next !== '' ? '<div class="nxt"><b>Posting next</b>' . am_h($next) . '</div>' : '')
   . '<div class="mt">';
foreach ($tools as $t) { $h .= '<div class="t"><h2>' . am_h($t[0]) . '</h2><p>' . am_h($t[1]) . '</p><a class="mb" href="' . am_h($t[2]) . '">' . am_h($t[3]) . '</a></div>'; }
$h .= '<div class="t soon"><h2>Animate a post</h2><p>Bring a post to life with one tap. Coming soon.</p></div></div>'
   . '<div class="pl"><div><h2>Your plan</h2><p>' . am_h($plan) . '</p>' . ($note !== '' ? '<p>' . am_h($note) . '</p>' : '') . '</div>'
   . '<div><h2>Need a hand?</h2><p>Questions or want something changed? Email <a href="mailto:' . am_h($help) . '">' . am_h($help) . '</a> and we will take care of it.</p></div></div></div>';
if (isset($_GET['frag'])) { // loaded inside the client's own site
    $o = (string) ($m['site'] ?? '');
    if ($o !== '' && preg_match('#^https://[a-z0-9.-]+$#i', $o)) { header('Access-Control-Allow-Origin: ' . $o); header('Vary: Origin'); }
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    echo $h; exit;
}
am_shell('Member home', $h);
