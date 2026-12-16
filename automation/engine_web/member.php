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
require_once __DIR__ . '/rsb_flags.php'; // feature switches from the Studio Desk (null = not set up for this client: nothing is hidden)
$ff = rf_features(); rf_apply_starter();
if (!rf_on($ff, 'member_home')) { http_response_code(403); am_shell('Not available', '<h1>This page is not available</h1><p>Please contact the studio.</p>'); exit; }
if (!is_array($m['switch_off'] ?? null)) { $m['switch_off'] = []; }
if (!rf_on($ff, 'analytics')) { $m['switch_off']['sections'] = array_merge((array) ($m['switch_off']['sections'] ?? []), ['traffic']); }
if (!rf_on($ff, 'my_files')) { $m['files'] = false; }
if (!rf_on($ff, 'proposals')) { $m['proposals'] = []; }
if (!rf_on($ff, 'message_ray')) { $m['request_tile'] = false; }
$name = trim((string) ($m['name'] ?? '')) ?: 'there';
$who = trim((string) preg_replace('/[^\p{L}\p{M}\' -]/u', '', (string) ($_GET['n'] ?? ''))); // first name of whoever is logged in on the client site
$who = mb_substr(preg_split('/\s+/', $who)[0] ?? '', 0, 30);
$GLOBALS['mh_who'] = $who; $GLOBALS['mh_user'] = mb_substr((string) preg_replace('/[^A-Za-z0-9._@-]/', '', (string) ($_GET['u'] ?? '')), 0, 60); // who is logged in on the client site
if ($who !== '') { $name = $who; }
$plan = trim((string) ($m['plan'] ?? '')) ?: 'Your website by Design by Ray Brown';
$note = trim((string) ($m['note'] ?? ''));
$ac = is_array($m['account'] ?? null) ? $m['account'] : []; // optional: start, balance, invoices[{label,amount,due,url}], items[{label,value}]
/** Optional member.json "featured": one highlighted item at the top (e.g. a proposed design), with a "tell Ray what you think" button
 *  that opens the Message Ray form:  {"label","title","text","url","button"}.  Optional "also": more items, shown under the tools. */
function mh_featured(array $m): string {
    $f = $m['featured'] ?? null;
    if (!is_array($f) || empty($f['title']) || in_array('featured', (array) ($m['switch_off']['sections'] ?? []), true)) { return ''; }
    if (!empty($f['proposal']) && preg_match('/^[a-z0-9_-]{1,40}$/', (string) $f['proposal'])) { // "proposal": key of an entry in "proposals" (private page, see proposal.php)
        $on = false;
        foreach ((array) ($m['proposals'] ?? []) as $pp) { if (is_array($pp) && (string) ($pp['key'] ?? '') === (string) $f['proposal'] && empty($pp['off'])) { $on = true; } }
        if (!$on) { return ''; }
        $hl = '';
        if (rf_features() !== null) { // managed from the Desk: only the listed people see a proposal, and the bar takes the Desk's highlight color
            $ps = rf_settings('proposals');
            $rc = array_filter(array_map('trim', explode(',', mb_strtolower((string) ($ps['recipients'] ?? '')))));
            $me = array_filter([mb_strtolower((string) ($GLOBALS['mh_who'] ?? '')), mb_strtolower((string) ($GLOBALS['mh_user'] ?? ''))]);
            if (!array_intersect($rc, $me)) { return ''; }
            $hl = preg_match('/^#[0-9a-f]{6}$/i', (string) ($ps['highlight'] ?? '')) ? (string) $ps['highlight'] : '#ee4b25';
        }
        $f['url'] = 'https://bridge.raymondsbrowniii.com/' . trim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/proposal.php?k=' . am_sig('proposal') . '&p=' . rawurlencode((string) $f['proposal']);
    }
    if (!preg_match('#^https://#i', (string) ($f['url'] ?? ''))) { return ''; }
    $c = (isset($hl) && $hl !== '') ? $hl : '#0a6b34'; $bg = (isset($hl) && $hl !== '') ? 'background:' . $hl . '1f' : 'background:#fff';
    return '<div style="border:2px solid ' . $c . ';border-radius:18px;padding:18px 20px;margin:0 0 16px;' . $bg . ';display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between" class="ft">'
        . '<div style="flex:1 1 320px"><p style="margin:0 0 4px;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:' . $c . '">' . am_h((string) ($f['label'] ?? 'New for you')) . '</p>'
        . '<h2 style="margin:0 0 6px;font-size:22px;color:' . $c . '">' . am_h((string) $f['title']) . '</h2><p style="margin:0">' . am_h((string) ($f['text'] ?? '')) . '</p></div>'
        . '<div style="display:flex;flex-wrap:wrap;gap:10px"><a class="mb" href="' . am_h((string) $f['url']) . '" target="_blank" rel="noopener">' . am_h((string) ($f['button'] ?? 'Open')) . '</a></div></div>'; // one button: the proposal page itself has the comment box
}
function mh_also(array $m): string {
    if (in_array('also', (array) ($m['switch_off']['sections'] ?? []), true)) { return ''; }
    $o = '';
    foreach (array_slice((array) ($m['also'] ?? []), 0, 6) as $x) {
        if (!is_array($x) || empty($x['title']) || !preg_match('#^https://#i', (string) ($x['url'] ?? ''))) { continue; }
        $o .= '<div class="t"><h2>' . am_h((string) $x['title']) . '</h2><p>' . am_h((string) ($x['text'] ?? '')) . '</p><a class="mb" href="' . am_h((string) $x['url']) . '" target="_blank" rel="noopener">' . am_h((string) ($x['button'] ?? 'Open')) . '</a></div>';
    }
    return $o === '' ? '' : '<h2 style="font-size:15px;letter-spacing:.06em;text-transform:uppercase;margin:22px 0 8px">Also in your account</h2><div class="mt">' . $o . '</div>';
}
function mh_traffic(array $m): string { if (in_array('traffic', (array) ($m['switch_off']['sections'] ?? []), true)) { return ''; } // "Your website this week", from the daily Google Analytics cache (amber_ga_fetch.php)
    $prop = preg_replace('/\D/', '', (string) ($m['ga4_property'] ?? ''));
    $f = dirname(__DIR__) . '/data/ga_' . $prop . '.json';
    if ($prop === '' || !is_file($f)) { return ''; }
    $g = json_decode((string) file_get_contents($f), true);
    if (!is_array($g) || !isset($g['users'])) { return ''; }
    $chg = function (int $a, int $b): string {
        if ($b <= 0) { return $a > 0 ? 'new this week' : ''; }
        $p = (int) round(($a - $b) / $b * 100);
        return $p === 0 ? 'same as last week' : (abs($p) . '% ' . ($p > 0 ? 'more' : 'fewer') . ' than last week');
    };
    $list = function (string $title, array $rows): string {
        if (!$rows) { return ''; }
        $o = '<div><b>' . am_h($title) . '</b><ol>';
        foreach ($rows as $r) { $o .= '<li>' . am_h((string) $r[0]) . ' <span>' . (int) $r[1] . '</span></li>'; }
        return $o . '</ol></div>';
    };
    $dt = !empty($g['updated']) ? gmdate('M j', strtotime((string) $g['updated'])) : '';
    $line = (int) $g['users'] === 0 ? 'No visitors recorded yet this week. New tracking takes a few days to show up.' : ((int) $g['users'] . ' people visited, and pages were viewed ' . (int) $g['views'] . ' times.');
    $c = $chg((int) $g['users'], (int) ($g['users_prev'] ?? 0));
    return '<div class="wk"><h2>Your website this week</h2><p class="wl">' . am_h($line) . ($c !== '' && (int) $g['users'] > 0 ? ' That is ' . am_h($c) . '.' : '') . '</p><div class="wg">'
        . $list('Most visited pages', $g['pages'] ?? []) . $list('How people found you', $g['sources'] ?? []) . $list('What they used', $g['devices'] ?? [])
        . '</div><p class="wn">Last 7 days' . ($dt !== '' ? ', updated ' . am_h($dt) : '') . '. Refreshes every morning.</p></div>';
}
function mh_account(string $plan, string $note, array $ac): string {
    $cell = function (string $label, string $html): string { return '<div><b>' . am_h($label) . '</b>' . $html . '</div>'; };
    $c = $cell('Your plan', '<p>' . am_h($plan) . '</p>' . ($note !== '' ? '<p>' . am_h($note) . '</p>' : ''));
    $v = trim((string) ($ac['start'] ?? ''));
    if ($v !== '') { $c .= $cell('Project started', '<p>' . am_h($v) . '</p>'); }
    $v = trim((string) ($ac['balance'] ?? ''));
    if ($v !== '') { $c .= $cell('Balance', '<p>' . am_h($v) . '</p>'); }
    if (isset($ac['invoices']) && is_array($ac['invoices'])) {
        $rows = '';
        foreach (array_slice($ac['invoices'], 0, 6) as $iv) {
            if (!is_array($iv)) { continue; }
            $t = trim((string) ($iv['label'] ?? 'Invoice')) . (($iv['amount'] ?? '') !== '' ? ': ' . $iv['amount'] : '') . (($iv['due'] ?? '') !== '' ? ' (due ' . $iv['due'] . ')' : '');
            $u = trim((string) ($iv['url'] ?? ''));
            $rows .= '<p>' . am_h($t) . (preg_match('#^https://#i', $u) ? ' <a href="' . am_h($u) . '" target="_blank" rel="noopener">View &rarr;</a>' : '') . '</p>';
        }
        $c .= $cell('Invoices', $rows !== '' ? $rows : '<p>Nothing due right now.</p>');
    }
    if (isset($ac['items']) && is_array($ac['items'])) {
        foreach (array_slice($ac['items'], 0, 6) as $it) {
            if (is_array($it) && trim((string) ($it['label'] ?? '')) !== '') { $c .= $cell((string) $it['label'], '<p>' . am_h((string) ($it['value'] ?? '')) . '</p>'); }
        }
    }
    return '<div class="acct"><div class="ah"><h2>Your account</h2><label class="ob" for="mrm">Need a hand?</label></div><div class="ag">' . $c . '</div></div>';
}
$kA = am_sig('answer-page'); $kS = am_sig('settings'); $kL = am_sig('lineup'); $kM = am_sig('animate');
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
    $code = '<div id="mh-box"><p>Loading your member home...</p></div><script>(function(){var b=document.getElementById("mh-box"),u="' . $src . '";function go(n,x){fetch(u+(n?"&n="+encodeURIComponent(n):"")+(x?"&u="+encodeURIComponent(x):"")).then(function(r){return r.text();}).then(function(h){b.innerHTML=h;}).catch(function(){b.innerHTML="<p>Could not load. Please refresh the page.</p>";});}fetch("/index.php?option=com_users&view=profile",{credentials:"same-origin"}).then(function(r){return r.text();}).then(function(t){var d=new DOMParser().parseFromString(t,"text/html"),m=(d.body.textContent||"").match(/Name:\\s*(.+?)\\s*Username:/);var q=(d.body.textContent||"").match(/Username:\\s*(\\S+)/);go(m?m[1].trim().split(" ")[0]:"",q?q[1]:"");}).catch(function(){go("");});})();</script>';
    am_shell('Embed code', '<h1>Embed code</h1><p>Paste this into a Joomla article (Code view) whose Access is set to Registered.</p><textarea id="ec" readonly rows="6" style="width:100%;box-sizing:border-box" onclick="this.select()">' . am_h($code) . '</textarea>');
    exit;
}
$site = rtrim((string) ($m['site'] ?? ''), '/');
if (!preg_match('#^https://[a-z0-9.-]+$#i', $site)) { $site = ''; }
// tools open inside the client's own site (under their header, with a way back) when a tool page exists there
$qp = (string) ($m['question_path'] ?? '/daily-question.html');
$tp = $site . (string) ($m['tool_path'] ?? '/component/content/article/member-tool.html?catid=2') . '&tool=';
$jobs = am_cfg('jobs'); $hasPost = ($ff !== null) ? rf_on($ff, 'social_engine') : (!is_array($jobs) || in_array('post', $jobs, true)); // a client without daily posts gets a member home without the posting tools
$off = array_map('strval', (array) ($m['tools_off'] ?? [])); if (!rf_on($ff, 'shout_out')) { $off[] = 'shoutout'; } // per-client switches in member.json, e.g. ["shoutout","animate"]
$tools = [];
if ($hasPost) {
    $vo = rf_vocab();
    if ($vo['specials']) { $tools[] = [$vo['label'], $vo['desc'], $site !== '' ? $tp . 'specials&k=' . $kA : 'specials.php?k=' . $kA, 'Open']; }
    else $tools[] = ['Answer a question', 'Bank a few answers. They post on days you are busy.', $site !== '' ? $site . $qp . (strpos($qp, '?') === false ? '?' : '&') . 'k=' . $kA : 'answer.php?k=' . $kA, 'Open'];
    if (!in_array('shoutout', $off, true)) { $tools[] = ['Add a resource shout-out', 'Feature a group you love on your homepage.', $site !== '' ? $tp . 'res&k=' . $kA : 'answer.php?k=' . $kA . '&only=res', 'Open']; }
    $tools[] = ['My line-up', 'See what posts next and reorder it.', $site !== '' ? $tp . 'lineup&k=' . $kL : 'lineup.php?k=' . $kL, 'Open'];
    $tools[] = ['Post ending settings', 'Times, tone and what goes out.', $site !== '' ? $tp . 'settings&k=' . $kS : 'settings.php?k=' . $kS, 'Open'];
    if (!in_array('animate', $off, true) && rf_on($ff, 'animate')) { $tools[] = ['Animate a post', 'Bring your next post to life with one tap.', $site !== '' ? $tp . 'animate&k=' . $kM : 'animate.php?k=' . $kM, 'Open']; }
}
if ($site !== '') { $tools[] = ['My account', 'Change your name, email or password.', $site . '/index.php?option=com_users&view=profile&layout=edit', 'Open']; }
foreach (array_slice((array) ($m['tools'] ?? []), 0, 4) as $x) {
    if (is_array($x) && !empty($x['title']) && !empty($x['url']) && preg_match('#^https?://#i', (string) $x['url'])) {
        $tools[] = [(string) $x['title'], (string) ($x['text'] ?? ''), (string) $x['url'], (string) ($x['button'] ?? 'Open')];
    }
}
// "Edit my page" tiles (member.json "edit_pages") and the "Request a site change" tile (member.json "request_tile": true)
foreach (array_slice((array) ($m['edit_pages'] ?? []), 0, 3) as $ep) {
    if (is_array($ep) && preg_match('/^[a-z0-9_-]{1,30}$/', (string) ($ep['key'] ?? ''))) {
        $tools[] = ['Edit my ' . (string) ($ep['title'] ?? 'page'), 'Change the words on this page. You see your changes before anything is saved.', 'pages.php?k=' . am_sig('pages') . '&p=' . rawurlencode((string) $ep['key']), 'Open'];
    }
}
if (!empty($m['files'])) { $tools[] = [(string) ($m['files_title'] ?? 'My files'), 'Your private storage for photos, videos and documents. Add, view, save or delete them any time.', 'files.php?k=' . am_sig('files'), 'Open']; } // member.json "files": true (see files.php)
if (!empty($m['request_tile'])) { $tools[] = ['Request a site change', 'Tell Ray what you would like added, changed or fixed on your website.', '#message', 'Send a request']; }
// "My account" then "My shop" always lead the tiles, on every client's member home; the rest keep their order
$pin = static function (array $t): int { $n = strtolower(trim((string) $t[0])); return $n === 'my account' ? 0 : ($n === 'my shop' ? 1 : 2); };
$ti = 0; $tools = array_map(static function ($t) use (&$ti) { return [$ti++, $t]; }, $tools);
usort($tools, static function ($a, $b) use ($pin) { return [$pin($a[1]), $a[0]] <=> [$pin($b[1]), $b[0]]; });
$tools = array_map(static function ($x) { return $x[1]; }, $tools);
// owner switches: hide or show a Design by Ray Brown section (needs the page key; sends the owner back to their site)
$base0 = 'https://bridge.raymondsbrowniii.com/' . trim(dirname($_SERVER['SCRIPT_NAME'] ?? '/amber/member.php'), '/') . '/';
$secs = ['updates' => 'Updates', 'deals' => 'Member deals', 'events' => 'Events'];
$hide = array_values(array_intersect(array_keys($secs), (array) ($m['hide'] ?? [])));
if (isset($_GET['toggle']) && isset($secs[(string) $_GET['toggle']])) {
    $t = (string) $_GET['toggle'];
    $hide = in_array($t, $hide, true) ? array_values(array_diff($hide, [$t])) : array_merge($hide, [$t]);
    $m['hide'] = $hide;
    $tmp = $mf . '.tmp';
    if (@file_put_contents($tmp, json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) !== false) { @rename($tmp, $mf); }
    $back = ($site !== '' ? $site : '') . (string) ($m['home_path'] ?? '/');
    header('Location: ' . (preg_match('#^https://#', $back) ? $back : $base0 . 'member.php?k=' . $k)); exit;
}
// Design by Ray Brown content: pulled from designbyraybrown.com, cached for 6 hours, built-in text if it is unreachable
$feedDefaults = [
    'updates' => [['title' => 'Welcome to your member home', 'text' => 'Your tools live here. New ones will show up as they are added.', 'url' => '', 'button' => '']],
    'deals' => [['title' => 'Member deals', 'text' => 'Offers from Design by Ray Brown and its partners will appear here.', 'url' => '', 'button' => '']],
    'events' => [['title' => 'Events', 'text' => 'Workshops and meetups will be listed here when they are scheduled.', 'url' => '', 'button' => '']],
];
$feed = $feedDefaults;
$cf = $pub . '/dbrb_feed.cache.json';
$raw = null;
if (is_file($cf) && time() - filemtime($cf) < 21600) { $raw = @file_get_contents($cf); }
if ($raw === null || $raw === false) {
    $ctx = stream_context_create(['http' => ['timeout' => 3, 'header' => "User-Agent: member-home\r\n"]]);
    $got = @file_get_contents('https://designbyraybrown.com/member-feed.json', false, $ctx);
    if ($got !== false && is_array(json_decode($got, true))) { $raw = $got; @file_put_contents($cf, $got); }
    elseif (is_file($cf)) { $raw = @file_get_contents($cf); @touch($cf, time() - 21600 + 900); } // stale copy is better than none; retry in 15 minutes
    else { @file_put_contents($cf, '{}'); @touch($cf, time() - 21600 + 900); } // nothing published yet: do not wait on it for every visit
}
$j = is_string($raw) ? json_decode($raw, true) : null;
if (is_array($j)) {
    foreach (array_keys($secs) as $sk) {
        $rows = [];
        foreach (array_slice((array) ($j[$sk] ?? []), 0, 2) as $r) {
            if (!is_array($r) || empty($r['title'])) { continue; }
            $u = (string) ($r['url'] ?? ''); if (!preg_match('#^https?://#i', $u)) { $u = ''; }
            $rows[] = ['title' => mb_substr((string) $r['title'], 0, 80), 'text' => mb_substr((string) ($r['text'] ?? ''), 0, 280), 'url' => $u, 'button' => mb_substr((string) ($r['button'] ?? ''), 0, 30)];
        }
        if ($rows) { $feed[$sk] = $rows; }
    }
}
$self = $base0 . 'member.php?k=' . $k; // absolute links, so they work when this page is shown inside the client's site
foreach ($tools as $ti => $tt) { if (!preg_match('#^https?://#i', $tt[2])) { $tools[$ti][2] = $base0 . $tt[2]; } }
$GLOBALS['mh_tiles'] = array_map(static function ($t) { return (string) $t[0]; }, $tools);
if (!empty($GLOBALS['mh_list_only'])) { return; } // manage.php asks only for the list of tiles
$offT = array_map('strval', (array) ($m['switch_off']['tiles'] ?? [])); // owner switches (manage.php)
if (!rf_on($ff, 'lineup')) { $offT[] = 'My line-up'; }
$tools = array_values(array_filter($tools, static function ($t) use ($offT) { return !in_array((string) $t[0], $offT, true); }));
function mh_ico(string $n): string { // small line icons (24px), drawn in the current text colour
    $d = ['chat' => 'M4 5h16v11H9l-5 4z', 'heart' => 'M12 20s-7-4.6-7-10a4 4 0 0 1 7-2.5A4 4 0 0 1 19 10c0 5.400-7 10-7 10z', 'list' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01', 'sliders' => 'M4 7h10M18 7h2M4 17h2M10 17h10M14 4v6M6 14v6', 'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c0-4 3.500-6 8-6s8 2 8 6', 'spark' => 'M12 3l2 6 6 2-6 2-2 6-2-6-6-2 6-2z', 'bell' => 'M6 17h12l-2-3v-4a4 4 0 0 0-8 0v4zM10 20h4', 'tag' => 'M3 12V4h8l10 10-8 8zM7.500 8h.01', 'cal' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4'];
    return '<svg class="ic" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($d[$n] ?? $d['spark']) . '"/></svg>';
}
$secIco = ['updates' => 'bell', 'deals' => 'tag', 'events' => 'cal'];
$head = '<svg class="hd" viewBox="-4 0 108 131" width="34" height="41" fill="none" stroke="currentColor" stroke-linejoin="round" aria-hidden="true"><defs><clipPath id="mhHeadClip"><path d="M50 6 C73 6 90 23 90 48 C91 62 91 77 86 91 C80 107 57 121 50 125 C43 121 20 107 14 91 C9 77 9 62 10 48 C10 23 27 6 50 6 Z"/></clipPath></defs><g clip-path="url(#mhHeadClip)" fill="currentColor" stroke="none"><path d="M0 76 C17 77 29 103 50 103 C71 103 83 77 100 76 L100 131 L0 131 Z"/><path d="M27 98 C29 88 38 82.5 50 82.5 C62 82.5 71 88 73 98 C67 92.5 58 90 50 90 C42 90 33 92.5 27 98 Z"/></g><path stroke-width="7" d="M50 6 C73 6 90 23 90 48 C91 62 91 77 86 91 C80 107 57 121 50 125 C43 121 20 107 14 91 C9 77 9 62 10 48 C10 23 27 6 50 6 Z"/><path stroke-width="3.9" stroke-linecap="round" d="M10 53 C4 49 0.5 57 2 64 C3.2 69.5 7 71.5 10.2 69"/></svg>';
$chev = '<svg class="chev" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
$bar = '<details class="dbar" id="dbar" open><summary class="dsum" aria-label="Design by Ray Brown toolbar"><a class="dbrand" href="https://designbyraybrown.com" target="_blank" rel="noopener" style="color:inherit;text-decoration:none">' . $head . '<span class="dstack"><span>DB</span><span class="o">RB</span></span><span class="dtag">Powered by<b>Design by Ray Brown</b></span></a>'
    . '<span class="dtoggle"><span class="tc">Open the DBRB Toolbar</span><span class="to">Minimize</span>' . $chev . '</span></summary><div class="dbody"><div class="dcols">';
foreach ($secs as $sk => $label) {
    if (in_array($sk, $hide, true)) { continue; }
    $r = $feed[$sk][0];
    $bar .= '<div class="dcol"><span class="dl">' . mh_ico($secIco[$sk]) . am_h($label) . '</span><b>' . am_h($r['title']) . '</b><span class="dt">' . am_h($r['text']) . '</span>'
        . (($r['url'] !== '' && $r['button'] !== '') ? '<a class="lk" href="' . am_h($r['url']) . '" target="_blank" rel="noopener">' . am_h($r['button']) . ' &rarr;</a>' : '')
        . '<a class="dx" href="' . am_h($self . '&toggle=' . $sk) . '">Hide</a></div>';
}
$bar .= '</div><div class="dact">' . (!rf_on($ff, 'message_ray') ? '' : '<input type="checkbox" id="mrm" hidden><label class="ob" for="mrm">Message Ray</label><div class="mrm"><label class="mrm-bg" for="mrm"></label><div class="mrm-box"><label class="mrm-x" for="mrm">&times;</label><h2>Message Ray</h2><p>Questions or something to change? Send it here and I will write back.</p><form method="post" action="' . am_h($base0 . 'message.php') . '" target="mrm-f"><input type="hidden" name="k" value="' . am_h($k) . '"><label class="f">Your name</label><input type="text" name="name" maxlength="60" value="' . am_h($who) . '" required><label class="f">Your email (so I can reply)</label><input type="email" name="email" maxlength="120" required><label class="f">Message</label><textarea name="message" maxlength="3000" required></textarea><input class="hp" type="text" name="website" tabindex="-1" autocomplete="off"><button class="ob" type="submit">Send message</button></form><iframe name="mrm-f" title="Send status"></iframe></div></div>') . '</div>';
if ($hide) {
    $bar .= '<p class="hid">Hidden: ';
    foreach ($hide as $sk) { $bar .= '<a href="' . am_h($self . '&toggle=' . $sk) . '">Show ' . am_h(strtolower($secs[$sk])) . '</a>'; }
    $bar .= '</p>';
}
$bar .= '</div></details>';
$tIco = ['Answer a question' => 'chat', 'What are the daily upcoming specials?' => 'chat', 'Add a resource shout-out' => 'heart', 'My line-up' => 'list', 'Post ending settings' => 'sliders', 'Animate a post' => 'spark', 'My account' => 'user', 'My shop' => 'tag'];
$h = '<style>.mh h1,.mh h2,.nxt b{font-weight:800!important}.mh h1{margin:0 0 4px}.mh .sub{margin:0 0 18px;color:#2d5a3a}.mstats{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:0 0 18px}.mstats div{background:#0a6b34;color:#fff;border-radius:18px;padding:14px;text-align:center}.mstats b{display:block;font-size:34px;line-height:1.1}.mstats span{font-size:14px}'
   . '.nxt{background:#f4fff4;border:2px solid #0a6b34;border-radius:18px;padding:14px 16px;margin:0 0 18px}.nxt b{display:block;font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#0a6b34}'
   . '.mt{display:grid;grid-template-columns:1fr;gap:14px;margin:0 0 18px}@media(min-width:700px){.mt{grid-template-columns:repeat(2,1fr)}}@media(min-width:1000px){.mt{grid-template-columns:repeat(4,1fr)}}'
   . '.mt .t{position:relative;border:2px solid #0a6b34;border-radius:18px;padding:16px;display:flex;flex-direction:column;gap:8px;background:#fff}.mt .t h2{margin:0;font-size:18px}.mt .t p{margin:0;flex:1}.mt .t .al{position:absolute;top:10px;right:10px;width:14px;height:14px;border-radius:50%;background:#d11;box-shadow:0 0 0 3px #fff}.mt .t .alt{flex:0 0 auto;color:#a30f0f;font-size:14px}'
   . '.mb{display:inline-block;background:#0a6b34;color:#fff;font-weight:bold;text-decoration:none;border-radius:999px;padding:10px 18px;text-align:center}.mt .t.soon{opacity:.65}'
   . '.pl{display:grid;grid-template-columns:1fr;gap:14px}@media(min-width:700px){.pl{grid-template-columns:1fr 1fr}}.pl div{background:#f4fff4;border-radius:18px;padding:16px}.pl h2{margin:0 0 6px;font-size:18px}.dbrb{margin:26px 0 0}.dbrb .eye{display:block;font-weight:800;letter-spacing:.12em;font-size:13px;text-transform:uppercase;color:#ff3c00;margin:0 0 10px}.dg{display:grid;grid-template-columns:1fr;gap:14px}@media(min-width:900px){.dg{grid-template-columns:repeat(3,1fr)}}.dc{background:#fff;border:2px solid #1d1d1b;border-radius:14px 14px 14px 44px;padding:16px 16px 20px;display:flex;flex-direction:column;gap:6px}.dc h2{margin:0;font-size:18px}.dc h3{margin:0;font-size:16px;font-weight:800}.dc p{margin:0}.dc .lk{margin-top:6px;font-weight:700;color:#ff3c00}.dc .hd{margin-top:auto;font-size:13px}.dc .hd a{color:#555}.hid{margin:10px 0 0;font-size:14px}.hid a{color:#ff3c00;font-weight:700;margin-right:12px}.msg{display:flex;flex-wrap:wrap;gap:14px;align-items:center;margin:22px 0 0;padding:18px;background:#fff;border:2px solid #ff3c00;border-radius:14px 14px 14px 44px}.msg b{flex:1 1 220px;font-size:18px}.ob{display:inline-block;background:#ff3c00;color:#fff!important;font-weight:800;text-decoration:none;border-radius:999px;padding:12px 22px}.pw{margin:22px 0 0;text-align:center;font-size:14px;color:#2d5a3a}.pw a{color:#1d1d1b;font-weight:800}.dbar{background:#1d1d1b;color:#fff;border-top:5px solid #ff3c00;border-radius:14px 14px 14px 44px;padding:12px 20px;margin:0 0 20px}.dsum{display:flex;align-items:center;justify-content:space-between;gap:12px;cursor:pointer;list-style:none}.dsum::-webkit-details-marker{display:none}.dsum:focus-visible{outline:3px solid #ff3c00;outline-offset:4px}.dbrand{display:flex;align-items:center;gap:12px}.dbrand .hd{color:#fff;flex:none}.dstack{display:flex;flex-direction:column;font-weight:900;font-size:19px;line-height:1;letter-spacing:.08em}.dstack .o{color:#ff3c00}.dtoggle{display:flex;align-items:center;gap:6px;font-weight:800;font-size:14px;color:#fff;white-space:nowrap}.dtoggle .chev{transition:transform .2s}.dbar[open] .dtoggle .chev{transform:rotate(180deg)}.dbar .to{display:none}.dbar[open] .to{display:inline}.dbar[open] .tc{display:none}.dbody{display:grid;grid-template-columns:1fr;gap:14px;margin-top:14px;padding-bottom:6px}@media(min-width:1000px){.dbody{grid-template-columns:1fr auto;align-items:center;gap:22px}}.dtag{font-size:12px;line-height:1.2;text-transform:uppercase;letter-spacing:.08em;color:#cfcfcb}.dtag b{display:block;color:#fff;font-size:13px}.dcols{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px}.dcol{display:flex;flex-direction:column;gap:3px;border-left:2px solid #3a3a37;padding-left:12px}.dl{display:flex;align-items:center;gap:6px;font-size:12px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#ff3c00}.dcol b{font-size:15px}.dt{font-size:13px;color:#e4e4e0}.dbar .lk{font-weight:800;color:#ff3c00;text-decoration:none}.dx{font-size:12px;color:#9d9d98!important}.dact{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.wk{background:#f4fff4;border:2px solid #0a6b34;border-radius:18px;padding:18px;margin:0 0 18px}.wk h2{margin:0 0 6px;font-size:20px}.wk .wl{margin:0 0 12px;font-size:17px}.wk .wg{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}.wk .wg>div{background:#fff;border-radius:14px;padding:12px 14px}.wk b{font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#0a6b34}.wk ol{margin:6px 0 0;padding-left:20px}.wk li{margin:4px 0}.wk li span{float:right;font-weight:800;color:#0a6b34;margin-left:8px}.wk .wn{margin:10px 0 0;font-size:13px;color:#555}.acct{background:#1f4d2e;color:#fff;border-radius:18px;padding:20px;margin:20px 0 0}.acct .ah{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.acct h2{margin:0;font-size:20px;color:#fff!important}.acct .ag{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin-top:14px}.acct .ag>div{background:rgba(255,255,255,.1);border-radius:12px;padding:12px 14px}.acct .ag b{display:block;font-size:12px;letter-spacing:.06em;text-transform:uppercase;opacity:.85;margin-bottom:4px}.acct .ag p{margin:0 0 4px;color:#fff}.acct .ag a{color:#fff;font-weight:700}
label.ob{cursor:pointer}.mrm{display:none;position:fixed;inset:0;z-index:99999;align-items:center;justify-content:center;padding:16px}
#mrm:checked~.mrm{display:flex}.mrm-bg{position:absolute;inset:0;background:rgba(0,0,0,.55);cursor:pointer}
.mrm-box{position:relative;background:#fff;color:#1d1d1b;border-radius:18px 18px 18px 44px;border-top:6px solid #ff3c00;padding:22px;width:100%;max-width:460px;max-height:92vh;overflow:auto;box-shadow:0 20px 60px rgba(0,0,0,.4)}
.mrm-box h2{margin:0 0 4px;font-size:22px}.mrm-box p{margin:0 0 12px;font-size:14px}.mrm-box label.f{display:block;font-size:13px;font-weight:700;margin:10px 0 4px}
.mrm-box input[type=text],.mrm-box input[type=email],.mrm-box textarea{width:100%;box-sizing:border-box;border:2px solid #1d1d1b;border-radius:10px;padding:10px;font:inherit;background:#fff}
.mrm-box textarea{min-height:110px;resize:vertical}.mrm-box .hp{position:absolute;left:-9999px}
.mrm-x{position:absolute;top:8px;right:14px;font-size:26px;line-height:1;cursor:pointer;color:#1d1d1b}
.mrm-box button{margin-top:14px;border:0;cursor:pointer;font:inherit}.mrm-box iframe{width:100%;height:46px;border:0;margin-top:8px}.dn{color:#fff!important;font-size:13px;text-decoration:underline}.dbar .hid{grid-column:1/-1;margin:0;color:#cfcfcb}.ob{display:inline-block;background:#ff3c00;color:#fff!important;font-weight:800;text-decoration:none;border-radius:999px;padding:11px 20px}.pw{margin:22px 0 0;text-align:center;font-size:14px;color:#2d5a3a}.pw a{color:#1d1d1b;font-weight:800}.mt .t h2{display:flex;align-items:center;gap:8px}.mt .ic{flex:none;color:#0a6b34}.mt .t,.ft,.nxt,.wk,.wk .wg>div,.msg,.pl div,.dc{color:#1d1d1b}.mt .t h2,.mt .t p,.ft h2,.ft p,.wk h2,.wk p,.wk li,.wk ol,.msg b,.pl h2,.pl p,.dc h2,.dc h3,.dc p{color:#1d1d1b}</style>'
   . '<div class="mh"><h1>Hi ' . am_h($name) . '!</h1><p class="sub">Your tools in one place.</p>'
   . $bar
   . (!$hasPost ? '' : '<div class="mstats"><div><b>' . (int) $st['posted'] . '</b><span>answers posted</span></div><div><b>' . (int) $st['banked'] . '</b><span>in the kitty</span></div><div><b>' . (int) $st['streak'] . '</b><span>day streak</span></div></div>')
   . ($hasPost && $next !== '' ? '<div class="nxt"><b>Posting next</b>' . am_h($next) . '</div>' : '')
   . mh_featured($m)
   . '<div class="mt">';
$tFeat = ['What are the daily upcoming specials?' => 'social_engine', 'Answer a question' => 'social_engine', 'Post ending settings' => 'social_engine', 'Add a resource shout-out' => 'shout_out', 'My line-up' => 'lineup', 'Animate a post' => 'animate', (string) ($m['files_title'] ?? 'My files') => 'my_files', 'Request a site change' => 'message_ray'];
foreach ($tools as $t) { $al = isset($tFeat[$t[0]]) ? rf_note($tFeat[$t[0]]) : ''; $h .= '<div class="t">' . ($al !== '' ? '<span class="al" title="' . am_h($al) . '" aria-hidden="true"></span>' : '') . '<h2>' . mh_ico($tIco[$t[0]] ?? 'spark') . am_h($t[0]) . '</h2><p>' . am_h($t[1]) . '</p>' . ($al !== '' ? '<p class="alt"><b>Needs attention:</b> ' . am_h($al) . '</p>' : '') . (substr($t[2], -8) === '#message' ? '<label class="mb" for="mrm" style="cursor:pointer">' . am_h($t[3]) . '</label>' : '<a class="mb" href="' . am_h($t[2]) . '">' . am_h($t[3]) . '</a>') . '</div>'; }
$h .= '</div>'
   . mh_also($m) . mh_traffic($m)
   . mh_account($plan, $note, $ac);
$h .= '</div>';
// client colors from member.json "colors": {"main","tint","dark","soft"} (six-digit hex). Amber's greens are the default.
$mc = is_array($m['colors'] ?? null) ? $m['colors'] : [];
$hex = fn($v, string $d): string => (is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v)) ? $v : $d;
$h = str_replace(['#0a6b34', '#f4fff4', '#1f4d2e', '#2d5a3a'], [$hex($mc['main'] ?? null, '#0a6b34'), $hex($mc['tint'] ?? null, '#f4fff4'), $hex($mc['dark'] ?? null, '#1f4d2e'), $hex($mc['soft'] ?? null, '#2d5a3a')], $h);
if (isset($_GET['frag'])) { // loaded inside the client's own site
    $o = (string) ($m['site'] ?? '');
    if ($o !== '' && preg_match('#^https://[a-z0-9.-]+$#i', $o)) {
        $req = (string) ($_SERVER['HTTP_ORIGIN'] ?? ''); // also allow the www / non-www twin of her site
        $twin = preg_match('#^https://www\.#i', $o) ? preg_replace('#^https://www\.#i', 'https://', $o) : preg_replace('#^https://#', 'https://www.', $o);
        header('Access-Control-Allow-Origin: ' . (strcasecmp($req, $twin) === 0 ? $twin : $o)); header('Vary: Origin');
    }
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    echo $h; exit;
}
am_shell('Member home', $h);
