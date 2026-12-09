<?php
declare(strict_types=1);
// Walk Desk "Photos and videos": manage each walk's media folder (images/journal/walk/NNN/). Super Users only (require_login).
// Add, view, pick the main photo, edit captions, remove to a 30-day trash. Nothing is ever hard-deleted by hand; the trash empties itself after 30 days.
// Every change then rebuilds the gallery in the published article through the bridge (hash guarded, with the usual undo).
require __DIR__ . '/lib.php'; require_login($cfg); post_guard();
$csrf = $_SESSION['csrf'];
$WEB = rtrim(getenv('WD_WEBROOT') ?: dirname(__DIR__), '/');
$BASE = $WEB . '/images/journal/walk'; $URL = '/images/journal/walk';
const TRASH_DAYS = 30; const MAX_IMG = 30 * 1048576; const MAX_VID = 250 * 1048576;

$nn = fn(int $n): string => sprintf('%03d', $n);
function wd_dir(string $base, int $n): string { return $base . '/' . sprintf('%03d', $n); }
function wd_trash_root(string $base, int $n): string { return $base . '/_trash/' . sprintf('%03d', $n); }
function wd_safe_dirs(string $base): void { if (!is_dir($base . '/_trash')) { @mkdir($base . '/_trash', 0755, true); } $f = $base . '/_trash/.htaccess'; if (!is_file($f)) @file_put_contents($f, "Require all denied\n"); }
/** numbers of media present: ['photo'=>[n..], 'video'=>[n..]] */
function wd_scan(string $dir): array {
  $o = ['photo' => [], 'video' => []];
  foreach (glob($dir . '/photo-*-full.jpg') ?: [] as $f) if (preg_match('/photo-(\d+)-full\.jpg$/', $f, $m) && is_file(str_replace('-full', '-square', $f))) $o['photo'][] = (int)$m[1];
  foreach (glob($dir . '/video-*.mp4') ?: [] as $f) if (preg_match('/video-(\d+)\.mp4$/', $f, $m)) $o['video'][] = (int)$m[1];
  sort($o['photo']); sort($o['video']); return $o;
}
function wd_files(string $kind, int $i): array { return $kind === 'photo' ? ["photo-$i-full.jpg", "photo-$i-square.jpg"] : ["video-$i.mp4", "video-$i-poster.jpg", "video-$i-9x16.mp4", "video-$i-4x5.mp4"]; }
function wd_purge(string $base): int {
  $gone = 0; $cut = time() - TRASH_DAYS * 86400;
  foreach (glob($base . '/_trash/*/*', GLOB_ONLYDIR) ?: [] as $b) {
    $meta = @json_decode((string)@file_get_contents($b . '/meta.json'), true); $t = (int)($meta['at'] ?? filemtime($b));
    if ($t < $cut) { foreach (glob($b . '/*') ?: [] as $f) @unlink($f); @unlink($b . '/.keep'); if (@rmdir($b)) $gone++; }
  }
  return $gone;
}
/** make the full (max 2400px) and square (900px, centre crop) jpgs from an uploaded image */
function wd_make_photo(string $tmp, string $dir, int $i): ?string {
  $info = @getimagesize($tmp); if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return 'Not a JPG, PNG or WebP image.';
  if ($info[0] * $info[1] > 80000000) return 'That image is too large to process.';
  $src = match ($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp), IMAGETYPE_PNG => @imagecreatefrompng($tmp), default => @imagecreatefromwebp($tmp) };
  if (!$src) return 'Could not read that image.';
  if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) { $ex = @exif_read_data($tmp); $o = (int)($ex['Orientation'] ?? 1); $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0; if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) $src = $r; } }
  $w = imagesx($src); $h = imagesy($src); $k = min(1.0, 2400 / max($w, $h)); $fw = (int)round($w * $k); $fh = (int)round($h * $k);
  $full = imagecreatetruecolor($fw, $fh); imagecopyresampled($full, $src, 0, 0, 0, 0, $fw, $fh, $w, $h);
  $side = min($w, $h); $sq = imagecreatetruecolor(900, 900); imagecopyresampled($sq, $src, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), 900, 900, $side, $side);
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  $ok = imagejpeg($full, "$dir/photo-$i-full.jpg", 88) && imagejpeg($sq, "$dir/photo-$i-square.jpg", 85);
  return $ok ? null : 'Could not save the photo files.';
}
/** headline images from a gallery photo: wide hero (1800x800) + square intro (900x900) */
function wd_make_main(string $dir, int $n, int $i, string $focus): bool {
  $src = @imagecreatefromjpeg("$dir/photo-$i-full.jpg"); if (!$src) return false; $w = imagesx($src); $h = imagesy($src);
  $tw = 1800; $th = 800; $ratio = $tw / $th; $cw = $w; $ch = (int)round($w / $ratio); if ($ch > $h) { $ch = $h; $cw = (int)round($h * $ratio); }
  $fy = ['top' => 0.0, 'center' => 0.5, 'bottom' => 1.0][$focus] ?? 0.5; $x = (int)(($w - $cw) / 2); $y = (int)(($h - $ch) * $fy);
  $wide = imagecreatetruecolor($tw, $th); imagecopyresampled($wide, $src, 0, 0, $x, $y, $tw, $th, $cw, $ch);
  $side = min($w, $h); $sq = imagecreatetruecolor(900, 900); imagecopyresampled($sq, $src, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) * $fy), 900, 900, $side, $side);
  $nn = sprintf('%03d', $n);
  return imagejpeg($wide, "$dir/from-the-walk-$nn-wide.jpg", 88) && imagejpeg($sq, "$dir/from-the-walk-$nn-square.jpg", 85);
}
/** rebuild the photos + videos blocks of the article from the folder, keeping each item's existing caption and alt. Pure function of (body, folder state, overrides). */
function wd_rebuild(string $body, string $URLdir, array $present, array $cap = [], ?array $main = null, ?array $heroCap = null): string {
  $esc = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
  // existing figures by file name
  $old = [];
  foreach (['rsb-walk-photos', 'rsb-walk-videos'] as $cls) if (preg_match('#<div class="' . $cls . '">(.*?)</div>#s', $body, $bm)) preg_match_all('#<figure>.*?</figure>#s', $bm[1], $fm) && array_map(function ($f) use (&$old) { if (preg_match('#/((?:photo-\d+-full\.jpg)|(?:video-\d+\.mp4))#', $f, $k)) $old[$k[1]] = $f; }, $fm[0]);
  $get = function (string $fig, string $re): string { return preg_match($re, $fig, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : ''; };
  $photos = ''; foreach ($present['photo'] as $i) {
    $k = "photo-$i-full.jpg"; $f = $old[$k] ?? ''; $alt = $get($f, '#<img[^>]*\balt="([^"]*)"#');
    $cHtml = preg_match('#<figcaption>(.*?)</figcaption>#s', $f, $cm) ? $cm[1] : ''; if (isset($cap[$k])) $cHtml = $esc($cap[$k]);
    if ($alt === '') $alt = trim(html_entity_decode(strip_tags($cHtml), ENT_QUOTES, 'UTF-8')) ?: 'Photo from the walk';
    $photos .= "<figure><a href=\"$URLdir/photo-$i-full.jpg\"><img src=\"$URLdir/photo-$i-square.jpg\" alt=\"" . $esc($alt) . "\" loading=\"lazy\" width=\"900\" height=\"900\" /></a>" . ($cHtml !== '' ? "<figcaption>$cHtml</figcaption>" : '') . "</figure>\n";
  }
  $videos = ''; foreach ($present['video'] as $i) {
    $k = "video-$i.mp4"; $f = $old[$k] ?? '';
    if ($f && !isset($cap[$k])) { $videos .= $f; continue; }
    $c = $cap[$k] ?? ''; $poster = in_array($i, $present['poster'] ?? [], true) ? " poster=\"$URLdir/video-$i-poster.jpg\"" : '';
    $videos .= "<figure><video preload=\"none\"$poster src=\"$URLdir/video-$i.mp4\"></video>" . ($c !== '' ? '<figcaption>' . $esc($c) . '</figcaption>' : '') . '</figure>';
  }
  // photos block + heading
  $pbRe = '#(<h2>More from the walk</h2>\s*)?<div class="rsb-walk-photos">.*?</div>\s*#s';
  $pb = $photos !== '' ? "<h2>More from the walk</h2>\n<div class=\"rsb-walk-photos\">\n$photos</div>" : '';
  if (preg_match($pbRe, $body)) $body = preg_replace($pbRe, $pb === '' ? '' : str_replace('\\', '\\\\', $pb) . "\n", $body, 1); elseif ($pb !== '') $body = rtrim($body) . "\n" . $pb;
  // videos block
  $vbRe = '#<div class="rsb-walk-videos">.*?</div>\s*#s'; $vb = $videos !== '' ? "<div class=\"rsb-walk-videos\">$videos</div>" : '';
  if (preg_match($vbRe, $body)) $body = preg_replace($vbRe, $vb === '' ? '' : str_replace('\\', '\\\\', $vb) . "\n", $body, 1);
  elseif ($vb !== '') { $kRe = '#(<p class="rsb-walk-kicker">.*?</p>)#s'; $body = preg_match($kRe, $body) ? preg_replace($kRe, '$1' . "\n" . str_replace(['\\', '$'], ['\\\\', '\\$'], $vb), $body, 1) : $vb . "\n" . $body; }
  // headline (hero) figure
  if ($heroCap && preg_match('#<figure class="rsb-walk-main">.*?</figure>#s', $body, $hm) && str_contains($hm[0], '<figcaption>' . $heroCap[0] . '</figcaption>')) $body = str_replace($hm[0], str_replace('<figcaption>' . $heroCap[0] . '</figcaption>', $heroCap[1] === '' ? '' : '<figcaption>' . $heroCap[1] . '</figcaption>', $hm[0]), $body);
  if ($main) {
    $v = (int)$main['v']; $hero = '<figure class="rsb-walk-main"><img src="' . $main['src'] . '?v=' . $v . '" alt="' . $esc($main['alt']) . '" width="1800" height="800" />' . ($main['cap'] !== '' ? '<figcaption>' . $esc($main['cap']) . '</figcaption>' : '') . '</figure>';
    $hRe = '#<figure class="rsb-walk-main">.*?</figure>#s';
    $body = preg_match($hRe, $body) ? preg_replace($hRe, str_replace(['\\', '$'], ['\\\\', '\\$'], $hero), $body, 1) : $hero . "\n" . $body;
  }
  return $body;
}

// ---------------------------------------------------------------- walk list (from the bridge) + the one chosen
$wl = bridge($cfg, ['action' => 'walk_list']); $rows = $wl['walks'] ?? [];
$n = (int)($_GET['n'] ?? $_POST['n'] ?? ($rows[0]['n'] ?? 0)); $cur = null; foreach ($rows as $r) if ((int)$r['n'] === $n) $cur = $r;
$msg = ''; $err = '';

function wd_sync(array $cfg, array $cur, string $URLdir, array $present, array $cap = [], ?array $main = null, ?array $heroCap = null): ?string {
  $g = bridge($cfg, ['action' => 'walk_get', 'id' => (int)$cur['id']]); if (!$g || empty($g['ok'])) return 'Could not read the page from the bridge.';
  $new = wd_rebuild((string)$g['walk']['text'], $URLdir, $present, $cap, $main, $heroCap);
  if (preg_replace('/\s+/', '', $new) === preg_replace('/\s+/', '', (string)$g['walk']['text'])) return null;
  $s = bridge($cfg, ['action' => 'walk_save', 'id' => (int)$cur['id'], 'title' => (string)$g['walk']['title'], 'body' => $new, 'hash' => $g['hash']]);
  return ($s && !empty($s['ok'])) ? null : (string)($s['error'] ?? 'The page did not update.');
}

if ($cur && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $do = (string)($_POST['do'] ?? ''); $dir = wd_dir($BASE, $n); $URLdir = "$URL/" . $nn($n); wd_safe_dirs($BASE);
  $cap = []; $main = null; $heroCap = null; $flash = ''; $bad = '';
  $presentNow = function () use ($dir) { $p = wd_scan($dir); $p['poster'] = array_values(array_filter($p['video'], fn($i) => is_file("$dir/video-$i-poster.jpg"))); return $p; };
  if ($do === 'upload') {
    if (!is_dir($dir)) @mkdir($dir, 0755, true); $made = 0; $skipped = [];
    $up = $_FILES['files'] ?? null; $cnt = $up ? count((array)$up['name']) : 0;
    for ($k = 0; $k < $cnt; $k++) {
      $name = (string)$up['name'][$k]; $tmp = (string)$up['tmp_name'][$k]; $e = (int)$up['error'][$k]; if ($e === UPLOAD_ERR_NO_FILE) continue;
      if ($e !== UPLOAD_ERR_OK) { $skipped[] = "$name (upload failed, code $e; the file may be over the server's size limit)"; continue; }
      $p = wd_scan($dir); $sz = (int)$up['size'][$k]; $head = (string)@file_get_contents($tmp, false, null, 0, 12);
      if (strlen($head) >= 8 && substr($head, 4, 4) === 'ftyp') {                       // video
        if ($sz > MAX_VID) { $skipped[] = "$name (over " . (MAX_VID >> 20) . ' MB)'; continue; }
        $i = ($p['video'] ? max($p['video']) : 0) + 1; if (move_uploaded_file($tmp, "$dir/video-$i.mp4") || @rename($tmp, "$dir/video-$i.mp4")) { @chmod("$dir/video-$i.mp4", 0644); $made++; } else $skipped[] = "$name (could not save)";
      } else {                                                                          // photo
        if ($sz > MAX_IMG) { $skipped[] = "$name (over " . (MAX_IMG >> 20) . ' MB)'; continue; }
        $i = ($p['photo'] ? max($p['photo']) : 0) + 1; $r = wd_make_photo($tmp, $dir, $i); if ($r === null) $made++; else $skipped[] = "$name ($r)";
      }
    }
    $flash = $made ? "Added $made file" . ($made > 1 ? 's' : '') . '.' : ''; if ($skipped) $bad = 'Skipped: ' . implode('; ', $skipped);
    if (!$made && !$skipped) $bad = 'Choose at least one photo or video first.';
    if (!$made) { $do = 'none'; }
  }
  elseif ($do === 'remove') {
    $kind = ($_POST['kind'] ?? '') === 'video' ? 'video' : 'photo'; $i = (int)($_POST['i'] ?? 0);
    $tb = wd_trash_root($BASE, $n) . '/' . date('Ymd-His') . "-$kind$i"; @mkdir($tb, 0755, true); $moved = 0;
    foreach (wd_files($kind, $i) as $f) if (is_file("$dir/$f") && @rename("$dir/$f", "$tb/$f")) $moved++;
    if ($moved) { file_put_contents("$tb/meta.json", json_encode(['kind' => $kind, 'i' => $i, 'at' => time(), 'caption' => (string)($_POST['cap'] ?? '')])); $flash = ucfirst($kind) . " $i moved to the trash. You have " . TRASH_DAYS . ' days to restore it.'; }
    else { @rmdir($tb); $bad = 'Nothing to remove.'; $do = 'none'; }
  }
  elseif ($do === 'restore') {
    $b = basename((string)($_POST['batch'] ?? '')); $tb = wd_trash_root($BASE, $n) . '/' . $b; $meta = @json_decode((string)@file_get_contents("$tb/meta.json"), true);
    if (!$b || !is_dir($tb) || !$meta) { $bad = 'That trash item was not found.'; $do = 'none'; }
    else {
      $kind = $meta['kind'] === 'video' ? 'video' : 'photo'; $i = (int)$meta['i']; $p = wd_scan($dir);
      $to = in_array($i, $p[$kind], true) ? max($p[$kind]) + 1 : $i;                  // number taken since? take the next free one
      foreach (wd_files($kind, $i) as $f) if (is_file("$tb/$f")) { $dest = $to === $i ? $f : str_replace(["-$i-", "-$i."], ["-$to-", "-$to."], $f); @rename("$tb/$f", "$dir/$dest"); }
      if ($meta['caption'] !== '') $cap[$kind === 'video' ? "video-$to.mp4" : "photo-$to-full.jpg"] = (string)$meta['caption'];
      @unlink("$tb/meta.json"); @rmdir($tb); $flash = ucfirst($kind) . " restored" . ($to !== $i ? " as number $to" : '') . '.';
    }
  }
  elseif ($do === 'caption') {
    $kind = ($_POST['kind'] ?? '') === 'video' ? 'video' : 'photo'; $i = (int)($_POST['i'] ?? 0); $c = trim(mb_substr((string)($_POST['caption'] ?? ''), 0, 300));
    $key = $kind === 'video' ? "video-$i.mp4" : "photo-$i-full.jpg"; if (!is_file("$dir/" . ($kind === 'video' ? "video-$i.mp4" : "photo-$i-full.jpg"))) { $bad = 'That item is gone.'; $do = 'none'; }
    elseif ($c === trim(html_entity_decode(strip_tags((string)(preg_match('#/' . preg_quote($key, '#') . '".*?<figcaption>(.*?)</figcaption></figure>#s', (string)(bridge($cfg, ['action' => 'walk_get', 'id' => (int)$cur['id']])['walk']['text'] ?? ''), $m0) ? $m0[1] : '')), ENT_QUOTES, 'UTF-8'))) { $flash = 'Caption unchanged.'; $do = 'none'; }
    else { $cap[$key] = $c; $flash = 'Caption saved.'; if ($kind === 'photo') { $gg = bridge($cfg, ['action' => 'walk_get', 'id' => (int)$cur['id']]); $oldc = preg_match('#/photo-' . $i . '-full\.jpg".*?<figcaption>(.*?)</figcaption></figure>#s', (string)($gg['walk']['text'] ?? ''), $mm) ? $mm[1] : null; if ($oldc !== null) $heroCap = [$oldc, htmlspecialchars($c, ENT_QUOTES, 'UTF-8')]; } }
  }
  elseif ($do === 'main') {
    $i = (int)($_POST['i'] ?? 0); if (!is_file("$dir/photo-$i-full.jpg") || !wd_make_main($dir, $n, $i, (string)($_POST['focus'] ?? 'center'))) { $bad = 'Could not make the headline image.'; $do = 'none'; } else $flash = "Photo $i is now the main photo.";
  }
  elseif ($do !== 'sync') { $do = 'none'; }
  if ($do !== 'none') {
    $present = $presentNow();
    if ($do === 'main') {
      $i = (int)($_POST['i'] ?? 0); $g = bridge($cfg, ['action' => 'walk_get', 'id' => (int)$cur['id']]); $alt = ''; $cHtml = '';
      if ($g && preg_match('#/photo-' . $i . '-full\.jpg".*?alt="([^"]*)".*?</a>(?:<figcaption>(.*?)</figcaption>)?</figure>#s', (string)$g['walk']['text'], $m)) { $alt = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'); $cHtml = html_entity_decode(strip_tags((string)($m[2] ?? '')), ENT_QUOTES, 'UTF-8'); }
      $main = ['src' => "$URL/" . $nn($n) . '/from-the-walk-' . $nn($n) . '-wide.jpg', 'alt' => $alt !== '' ? $alt : ($cHtml !== '' ? $cHtml : 'Photo from the walk'), 'cap' => $cHtml, 'v' => time()];
    }
    $fail = wd_sync($cfg, $cur, $URL . '/' . $nn($n), $present, $cap, $main, $heroCap);
    if ($fail) $bad = trim($bad . ' The files were saved, but the page did not update (' . $fail . '). Press "Update the page" to retry.');
    else $flash .= ' The page gallery is up to date.';
  }
  header('Location: /walk-desk/media.php?n=' . $n . '&m=' . rawurlencode(trim($flash)) . ($bad ? '&e=' . rawurlencode($bad) : '')); exit;
}

// ---------------------------------------------------------------- page
$purged = is_dir($BASE) ? wd_purge($BASE) : 0;
page_top('Photos and videos', 'media');
$msg = (string)($_GET['m'] ?? ''); $err = (string)($_GET['e'] ?? '');
echo '<h1 style="font-size:28px">Photos and videos</h1>';
if ($msg) echo '<p style="text-align:center"><b>' . h($msg) . '</b></p>'; if ($err) echo '<p style="text-align:center;color:#a00"><b>' . h($err) . '</b></p>';
if (!$rows) { echo '<p style="text-align:center"><b>Could not reach the bridge.</b> Try again in a minute.</p>'; exit; }
echo '<form method=get style="justify-content:center;margin:6px 0 16px"><label><b>Walk</b> <select name=n onchange="this.form.submit()">';
foreach ($rows as $r) echo '<option value=' . (int)$r['n'] . ((int)$r['n'] === $n ? ' selected' : '') . '>No. ' . (int)$r['n'] . ' · ' . h($r['title']) . ((int)$r['state'] !== 1 ? ' (draft)' : '') . '</option>';
echo '</select></label> <noscript><button>Go</button></noscript></form>';
if (!$cur) { echo '<p>Pick a walk.</p>'; exit; }
if (is_dir($BASE) && !is_writable($BASE)) echo '<p style="text-align:center;color:#a00"><b>The images folder is read-only here, so uploads will not work.</b></p>';
$dir = wd_dir($BASE, $n); $p = wd_scan($dir); $nnn = $nn($n);
$g = bridge($cfg, ['action' => 'walk_get', 'id' => (int)$cur['id']]); $html = (string)($g['walk']['text'] ?? '');
$capOf = function (string $key) use ($html): string { return preg_match('#/' . preg_quote($key, '#') . '".*?(?:<figcaption>(.*?)</figcaption>)?</figure>#s', $html, $m) ? html_entity_decode(strip_tags((string)($m[1] ?? '')), ENT_QUOTES, 'UTF-8') : ''; };
$mainFile = is_file("$dir/from-the-walk-$nnn-wide.jpg"); $v = fn(string $f) => $URL . "/$nnn/$f?v=" . (int)@filemtime("$dir/$f");
$csrfIn = '<input type=hidden name=csrf value="' . h($csrf) . '"><input type=hidden name=n value=' . $n . '>';
echo '<div class=card style="margin-bottom:16px"><b style="font-size:20px">Main photo (the headline image)</b>';
echo $mainFile ? '<img src="' . h($v("from-the-walk-$nnn-wide.jpg")) . '" alt="" style="width:100%;border-radius:8px;aspect-ratio:9/4;object-fit:cover">' : '<span>No main photo yet. Pick one below with "Make main photo".</span>';
echo '<span class=tag style="justify-self:start">Shows at the top of the page and as the walk\'s card image</span></div>';
echo '<div class=card style="margin-bottom:16px"><b style="font-size:20px">Add photos and videos</b><form method=post enctype=multipart/form-data>' . $csrfIn . '<input type=hidden name=do value=upload><input type=file name="files[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4"><button class="btn o">Upload</button></form><span>Photos (JPG, PNG, WebP up to ' . (MAX_IMG >> 20) . ' MB) are resized for the page automatically. Videos must be MP4 up to ' . (MAX_VID >> 20) . ' MB (the server may set a lower limit). New items join the gallery automatically.</span></div>';
echo '<div class=card style="margin-bottom:16px"><b style="font-size:20px">Videos (' . count($p['video']) . ')</b>';
if (!$p['video']) echo '<span>No videos in this walk\'s folder.</span>';
echo '<div class=grid>';
foreach ($p['video'] as $i) {
  $key = "video-$i.mp4"; $poster = is_file("$dir/video-$i-poster.jpg") ? ' poster="' . h($v("video-$i-poster.jpg")) . '"' : '';
  echo '<div class=card style="background:#F6F3EC"><video controls preload=metadata' . $poster . ' src="' . h($URL . "/$nnn/video-$i.mp4") . '#t=0.5" style="width:100%;border-radius:8px;background:#000;max-height:260px"></video><b>Video ' . $i . '</b>';
  echo '<form method=post>' . $csrfIn . '<input type=hidden name=do value=caption><input type=hidden name=kind value=video><input type=hidden name=i value=' . $i . '><input type=text name=caption value="' . h($capOf($key)) . '" maxlength=300 placeholder="Caption" style="flex:1;min-width:140px"><button class=btn>Save caption</button></form>';
  echo '<form method=post onsubmit="return confirm(\'Move video ' . $i . ' to the trash? You can restore it for ' . TRASH_DAYS . ' days.\')">' . $csrfIn . '<input type=hidden name=do value=remove><input type=hidden name=kind value=video><input type=hidden name=i value=' . $i . '><input type=hidden name=cap value="' . h($capOf($key)) . '"><button class=btn>Remove to trash</button></form></div>';
}
echo '</div></div>';
echo '<div class=card style="margin-bottom:16px"><b style="font-size:20px">Photos (' . count($p['photo']) . ')</b>';
if (!$p['photo']) echo '<span>No photos in this walk\'s folder.</span>';
echo '<div class=grid>';
foreach ($p['photo'] as $i) {
  $key = "photo-$i-full.jpg"; $c = $capOf($key);
  echo '<div class=card style="background:#F6F3EC"><a href="' . h($v("photo-$i-full.jpg")) . '" target=_blank rel=noopener><img loading=lazy src="' . h($v("photo-$i-square.jpg")) . '" alt="" style="width:100%;border-radius:8px;aspect-ratio:1/1;object-fit:cover"></a><b>Photo ' . $i . '</b>';
  echo '<form method=post>' . $csrfIn . '<input type=hidden name=do value=caption><input type=hidden name=kind value=photo><input type=hidden name=i value=' . $i . '><input type=text name=caption value="' . h($c) . '" maxlength=300 placeholder="Caption" style="flex:1;min-width:140px"><button class=btn>Save caption</button></form>';
  echo '<form method=post>' . $csrfIn . '<input type=hidden name=do value=main><input type=hidden name=i value=' . $i . '><select name=focus title="Which part to keep in the wide crop"><option value=center>Center crop</option><option value=top>Keep the top</option><option value=bottom>Keep the bottom</option></select><button class="btn o">Make main photo</button></form>';
  echo '<form method=post onsubmit="return confirm(\'Move photo ' . $i . ' to the trash? You can restore it for ' . TRASH_DAYS . ' days.\')">' . $csrfIn . '<input type=hidden name=do value=remove><input type=hidden name=kind value=photo><input type=hidden name=i value=' . $i . '><input type=hidden name=cap value="' . h($c) . '"><button class=btn>Remove to trash</button></form></div>';
}
echo '</div></div>';
// trash
$items = []; foreach (glob(wd_trash_root($BASE, $n) . '/*', GLOB_ONLYDIR) ?: [] as $b) { $m = @json_decode((string)@file_get_contents($b . '/meta.json'), true); if ($m) $items[] = ['b' => basename($b), 'm' => $m]; }
echo '<div class=card style="margin-bottom:16px"><b style="font-size:20px">Trash (' . count($items) . ')</b><span>Removed items stay here for ' . TRASH_DAYS . ' days, then clear out on their own. Nothing is deleted by hand.</span>';
foreach ($items as $it) {
  $m = $it['m']; $left = max(0, TRASH_DAYS - (int)floor((time() - (int)$m['at']) / 86400)); $thumb = $m['kind'] === 'photo' ? 'photo-' . (int)$m['i'] . '-square.jpg' : '';
  echo '<div class=chip>' . ($thumb ? '<span style="width:56px;height:56px;background:#E9E4DA;border-radius:6px;display:inline-block;flex:none"></span>' : '') . '<span style="flex:1"><b>' . h(ucfirst($m['kind'])) . ' ' . (int)$m['i'] . '</b>' . ($m['caption'] !== '' ? ' · ' . h($m['caption']) : '') . '<br><span class=tag>' . $left . ' days left</span></span><form method=post>' . $csrfIn . '<input type=hidden name=do value=restore><input type=hidden name=batch value="' . h($it['b']) . '"><button class="btn o">Restore</button></form></div>';
}
echo '</div>';
echo '<form method=post style="justify-content:center">' . $csrfIn . '<input type=hidden name=do value=sync><button class=btn>Update the page</button> <span>Rebuilds this walk\'s gallery from the folder if it ever looks out of step.</span></form>';
echo '<p style="text-align:center"><a href="/walk-desk/">Back to My page</a></p>';
