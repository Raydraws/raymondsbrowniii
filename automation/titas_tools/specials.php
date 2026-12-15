<?php
/** Daily specials: a week view (today + 6 days), up to 4 specials a day, optional link per day, sold out, closed, repeat weekly,
 *  and a one-tap graphic for each day. Key-locked like the question page. Data lives in the client's own database. */
require __DIR__ . '/_engine.php';
require __DIR__ . '/_page.php';
require_once AM_ENGINE . '/web/rsb_flags.php';

$k = (string) ($_REQUEST['k'] ?? '');
if (!hash_equals(am_page_key(), $k) || !rf_on(rf_features(), 'social_engine')) { http_response_code(403); am_page('Not available', '<p>This page is not available.</p>'); exit; }

$db = am_db();
$db->exec("CREATE TABLE IF NOT EXISTS specials (id INTEGER PRIMARY KEY, day TEXT NOT NULL, slot INTEGER NOT NULL, name TEXT NOT NULL DEFAULT '', price TEXT NOT NULL DEFAULT '', descr TEXT NOT NULL DEFAULT '', sold_out INTEGER NOT NULL DEFAULT 0, series TEXT NOT NULL DEFAULT '', updated TEXT, UNIQUE(day, slot))");
$db->exec("CREATE TABLE IF NOT EXISTS special_days (day TEXT PRIMARY KEY, closed INTEGER NOT NULL DEFAULT 0, link_title TEXT NOT NULL DEFAULT '', link_url TEXT NOT NULL DEFAULT '')");

const SP_SLOTS = 4;   // specials per day
const SP_DAYS = 7;    // days shown (today + 6)
const SP_REPEAT = 8;  // weeks a "repeat weekly" special is copied forward

$today = am_today();
$days = [];
for ($i = 0; $i < SP_DAYS; $i++) { $days[] = date('Y-m-d', strtotime("$today +$i day")); }
$clean = function ($v, int $n): string { return mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) $v))), 0, $n); };
$msg = '';

try {
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'save') {
        $S = (array) ($_POST['s'] ?? []); $L = (array) ($_POST['l'] ?? []); $C = (array) ($_POST['c'] ?? []);
        $del = $db->prepare('DELETE FROM specials WHERE day = ?');
        $ins = $db->prepare('INSERT OR REPLACE INTO specials (day, slot, name, price, descr, sold_out, series, updated) VALUES (?,?,?,?,?,?,?,?)');
        $cp = $db->prepare('INSERT OR IGNORE INTO specials (day, slot, name, price, descr, sold_out, series, updated) VALUES (?,?,?,?,?,0,?,?)');
        $sd = $db->prepare('INSERT OR REPLACE INTO special_days (day, closed, link_title, link_url) VALUES (?,?,?,?)');
        $now = am_now(); $count = 0;
        $db->beginTransaction();
        foreach ($days as $d) {
            $del->execute([$d]);
            $slot = 0;
            for ($s = 0; $s < SP_SLOTS; $s++) {
                $r = (array) ($S[$d][$s] ?? []);
                $name = $clean($r['name'] ?? '', 80);
                if ($name === '') { continue; }
                $price = $clean($r['price'] ?? '', 20); $descr = $clean($r['desc'] ?? '', 220);
                $series = !empty($r['rep']) ? bin2hex(random_bytes(6)) : '';
                $ins->execute([$d, $slot, $name, $price, $descr, !empty($r['sold']) ? 1 : 0, $series, $now]);
                if ($series !== '') {
                    for ($w = 1; $w <= SP_REPEAT; $w++) { $cp->execute([date('Y-m-d', strtotime("$d +$w week")), $slot, $name, $price, $descr, $series, $now]); }
                }
                $slot++; $count++;
            }
            $lu = am_clean_url((string) ($L[$d]['url'] ?? ''));
            $sd->execute([$d, !empty($C[$d]) ? 1 : 0, $lu ? $clean($L[$d]['title'] ?? '', 40) : '', $lu ?: '']);
        }
        $db->commit();
        am_log('specials-saved', $count . ' specials');
        $msg = 'Saved. ' . $count . ($count === 1 ? ' special is' : ' specials are') . ' lined up for the week.';
    } elseif ($do === 'copy') {
        $n = 0;
        foreach ($days as $d) {
            $has = (int) $db->query("SELECT COUNT(*) FROM specials WHERE day = " . $db->quote($d))->fetchColumn();
            if ($has) { continue; }
            $src = date('Y-m-d', strtotime("$d -7 day"));
            $st = $db->prepare('INSERT OR IGNORE INTO specials (day, slot, name, price, descr, sold_out, series, updated) SELECT ?, slot, name, price, descr, 0, series, ? FROM specials WHERE day = ?');
            $st->execute([$d, am_now(), $src]); $n += $st->rowCount();
        }
        $msg = $n ? 'Copied ' . $n . ' specials from last week into the empty days. Check them, then save.' : 'Nothing to copy: last week has no specials, or these days already have some.';
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) { $db->rollBack(); }
    am_log('specials-error', $e->getMessage());
    $msg = 'Something went wrong, so nothing was changed. Please try again.';
}

// load the week
$rows = []; $meta = [];
foreach ($db->query("SELECT * FROM specials WHERE day >= " . $db->quote($days[0]) . " AND day <= " . $db->quote($days[SP_DAYS - 1]) . " ORDER BY day, slot") as $r) { $rows[$r['day']][(int) $r['slot']] = $r; }
foreach ($db->query("SELECT * FROM special_days WHERE day >= " . $db->quote($days[0]) . " AND day <= " . $db->quote($days[SP_DAYS - 1])) as $r) { $meta[$r['day']] = $r; }

$body = '<h1>What are the daily upcoming specials?</h1><p class="hint" style="margin:0 0 14px">Add up to ' . SP_SLOTS . ' a day, up to a week ahead. Tick <b>Repeat weekly</b> for a regular special. Tap <b>Sold out</b> the moment something runs out.</p>';
if ($msg !== '') { $body .= '<p class="note" role="status">' . am_h($msg) . '</p>'; }
$body .= '<form method="post" action="specials.php" id="spf"><input type="hidden" name="k" value="' . am_h($k) . '">';
foreach ($days as $i => $d) {
    $label = $i === 0 ? 'Today' : ($i === 1 ? 'Tomorrow' : date('l', strtotime($d)));
    $full = date('D, M j', strtotime($d));
    $m = $meta[$d] ?? ['closed' => 0, 'link_title' => '', 'link_url' => ''];
    $n = isset($rows[$d]) ? count($rows[$d]) : 0;
    $body .= '<details class="spd" data-day="' . am_h($d) . '"' . ($i < 2 || $n ? ' open' : '') . '><summary><b>' . am_h($label) . '</b> <span class="hint">' . am_h($full) . ($n ? ' · ' . $n . ' special' . ($n === 1 ? '' : 's') : '') . ($m['closed'] ? ' · closed' : '') . '</span></summary>';
    $body .= '<label class="chk"><input type="checkbox" name="c[' . am_h($d) . ']" value="1"' . ($m['closed'] ? ' checked' : '') . '> Closed this day (no specials post)</label>';
    $vis = max(1, $n);
    for ($s = 0; $s < SP_SLOTS; $s++) {
        $r = $rows[$d][$s] ?? ['name' => '', 'price' => '', 'descr' => '', 'sold_out' => 0, 'series' => ''];
        $p = 's[' . am_h($d) . '][' . $s . ']';
        $body .= '<div class="slot" data-slot="' . $s . '"' . ($s >= $vis ? ' hidden' : '') . '>'
            . '<div class="np"><input class="f nm" name="' . $p . '[name]" maxlength="80" placeholder="Special ' . ($s + 1) . ' (name)" value="' . am_h($r['name']) . '" aria-label="Special ' . ($s + 1) . ' name">'
            . '<input class="f pr" name="' . $p . '[price]" maxlength="20" placeholder="Price" value="' . am_h($r['price']) . '" aria-label="Special ' . ($s + 1) . ' price"></div>'
            . '<textarea class="ds" name="' . $p . '[desc]" maxlength="220" placeholder="Describe it and say what you want the post to say" aria-label="Special ' . ($s + 1) . ' description">' . am_h($r['descr']) . '</textarea>'
            . '<div class="opts"><label class="chk"><input type="checkbox" class="so" name="' . $p . '[sold]" value="1"' . ($r['sold_out'] ? ' checked' : '') . '> Sold out</label>'
            . '<label class="chk"><input type="checkbox" name="' . $p . '[rep]" value="1"' . ($r['series'] !== '' ? ' checked' : '') . '> Repeat weekly</label></div></div>';
    }
    $body .= '<button type="button" class="alt add" data-add>+ Add another special</button>';
    $body .= '<div class="lk"><input class="f" name="l[' . am_h($d) . '][title]" maxlength="40" placeholder="Link title (optional), like Full menu" value="' . am_h($m['link_title']) . '" aria-label="Link title">'
        . '<input class="f" name="l[' . am_h($d) . '][url]" maxlength="200" placeholder="Link (optional), like a menu PDF or order page" value="' . am_h($m['link_url']) . '" aria-label="Link address"></div>'
        . '<button type="button" class="alt" data-gfx>Download this day\'s graphic</button></details>';
}
$body .= '<div class="row"><button class="go" name="do" value="save">Save the week</button><button class="alt" name="do" value="copy" formnovalidate>Copy last week into empty days</button></div></form>';
$brand = preg_match('/^#[0-9a-f]{6}$/i', (string) am_cfg('brand_color')) ? (string) am_cfg('brand_color') : '#1e3550';
$biz = (string) (am_cfg('site_label') ?: am_cfg('from_name'));
$body .= '<style>.note{background:#eef8ee;border-left:5px solid #1e3550;padding:10px 14px;border-radius:8px;margin:0 0 16px}details.spd{border:2px solid #1e3550;border-radius:18px;padding:12px 16px;margin:0 0 12px;background:#fff}details.spd summary{cursor:pointer;font-size:18px;padding:4px 0}.slot{margin:12px 0;padding:12px 0;border-top:1px dashed #b9d9bf}.np{display:grid;grid-template-columns:1fr 120px;gap:10px}.np .f{margin-bottom:10px}textarea.ds{min-height:76px;font-size:16px}.opts{display:flex;gap:18px;flex-wrap:wrap}.chk{display:inline-flex;gap:8px;align-items:center;font-weight:600;margin:6px 0;cursor:pointer}.chk input{width:20px;height:20px}.lk{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:12px}button.add,button[data-gfx]{margin:6px 10px 6px 0}@media(max-width:560px){.np,.lk{grid-template-columns:1fr}}</style>';
$body .= '<script>(function(){var BR=' . json_encode($brand) . ',BIZ=' . json_encode($biz) . ';
document.querySelectorAll("[data-add]").forEach(function(b){var d=b.closest("details");function chk(){b.hidden=!d.querySelector(".slot[hidden]")}chk();b.addEventListener("click",function(){var s=d.querySelector(".slot[hidden]");if(s){s.hidden=false;s.querySelector(".nm").focus()}chk()})});
function wrap(c,t,w){var o=[],l="";String(t).split(" ").forEach(function(x){var n=l?l+" "+x:x;if(c.measureText(n).width>w&&l){o.push(l);l=x}else l=n});if(l)o.push(l);return o}
document.querySelectorAll("[data-gfx]").forEach(function(b){b.addEventListener("click",function(){var d=b.closest("details"),day=d.getAttribute("data-day"),it=[];
d.querySelectorAll(".slot").forEach(function(s){var n=s.querySelector(".nm").value.trim();if(n)it.push({n:n,p:s.querySelector(".pr").value.trim(),d:s.querySelector(".ds").value.trim(),so:s.querySelector(".so").checked})});
if(!it.length){alert("Add at least one special first.");return}
var W=1080,H=1350,cv=document.createElement("canvas");cv.width=W;cv.height=H;var c=cv.getContext("2d"),F="Poppins,Helvetica,Arial,sans-serif";
c.fillStyle=BR;c.fillRect(0,0,W,H);c.fillStyle="#fff";c.textBaseline="top";
var dt=new Date(day+"T12:00:00"),lab=d.querySelector("summary b").textContent;
c.font="700 34px "+F;c.fillStyle="rgba(255,255,255,.75)";c.fillText((lab==="Today"?"TODAY":lab.toUpperCase())+" · "+dt.toLocaleDateString("en-US",{month:"long",day:"numeric"}).toUpperCase(),80,80);
c.fillStyle="#fff";c.font="800 84px "+F;c.fillText(it.length>1?"Today’s specials":"Special of the day",80,130);
var big=it.length<=2,ns=big?54:44,ds=big?34:29,y=270,gap=big?60:40;
it.forEach(function(x){c.font="700 "+ns+"px "+F;var pw=x.p?c.measureText(x.p).width+30:0;var nl=wrap(c,x.n,W-160-pw);
nl.slice(0,2).forEach(function(t,i){c.fillStyle="#fff";c.font="700 "+ns+"px "+F;c.fillText(t,80,y);if(i===0&&x.p){c.textAlign="right";c.fillText(x.p,W-80,y);c.textAlign="left"}
if(x.so){var w=c.measureText(t).width;c.fillRect(80,y+ns*0.55,w,4)}y+=ns*1.25});
if(x.so){c.font="800 "+(ds+4)+"px "+F;c.fillStyle="#ffd166";c.fillText("SOLD OUT",80,y);y+=ds*1.5}
if(x.d){c.font="400 "+ds+"px "+F;c.fillStyle="rgba(255,255,255,.88)";wrap(c,x.d,W-160).slice(0,3).forEach(function(t){c.fillText(t,80,y);y+=ds*1.4})}
y+=gap});
c.fillStyle="rgba(255,255,255,.9)";c.font="700 36px "+F;c.fillText(BIZ,80,H-110);
cv.toBlob(function(bl){var a=document.createElement("a");a.href=URL.createObjectURL(bl);a.download="specials-"+day+".png";document.body.appendChild(a);a.click();a.remove()},"image/png")})});
})();</script>';
am_page('Daily specials', $body, null, am_greeting() . ', Tita! What are the specials?');
