<?php
declare(strict_types=1);
require __DIR__ . '/lib.php'; require_login($cfg); post_guard();
$u = $GLOBALS['wd_user'] ?? null; $msg = ''; $bad = false;
$avDir = __DIR__ . '/avatars';
function avatar_url(int $id): ?string { $f = __DIR__ . "/avatars/$id.jpg"; return is_file($f) ? "/walk-desk/avatars/$id.jpg?v=" . filemtime($f) : null; }
if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $d = joomla_db(); $p = $d['p'] ?? ''; $do = (string)($_POST['do'] ?? '');
  try {
    if (!$d) throw new RuntimeException('Could not reach the site database.');
    $row = $d['pdo']->prepare("SELECT password FROM {$p}users WHERE id = ?"); $row->execute([$u['id']]); $hash = (string)$row->fetchColumn();
    if ($do === 'profile') {
      $name = trim((string)($_POST['name'] ?? '')); $user = trim((string)($_POST['username'] ?? '')); $tz = (string)($_POST['tz'] ?? ''); $email = strtolower(trim((string)($_POST['email'] ?? '')));
      if ($name === '' || mb_strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) throw new RuntimeException('Check the name and email.');
      if (!preg_match('/^[A-Za-z0-9._@+-]{3,150}$/', $user)) throw new RuntimeException('Login name: 3 or more letters, numbers or . _ @ + -');
      if ($tz !== '' && !in_array($tz, DateTimeZone::listIdentifiers(), true)) throw new RuntimeException('Pick a time zone from the list.');
      if (!password_verify((string)($_POST['cur'] ?? ''), $hash)) throw new RuntimeException('Current password is not right.');
      $x = $d['pdo']->prepare("SELECT COUNT(*) FROM {$p}users WHERE LOWER(username) = ? AND id <> ?"); $x->execute([strtolower($user), $u['id']]); if ((int)$x->fetchColumn()) throw new RuntimeException('That login name is taken.');
      $pr = json_decode($u['params'], true); if (!is_array($pr)) $pr = []; if ($tz === '') unset($pr['timezone']); else $pr['timezone'] = $tz;
      $x = $d['pdo']->prepare("SELECT COUNT(*) FROM {$p}users WHERE LOWER(email) = ? AND id <> ?"); $x->execute([$email, $u['id']]); if ((int)$x->fetchColumn()) throw new RuntimeException('That email is already used by another account.');
      $d['pdo']->prepare("UPDATE {$p}users SET name = ?, username = ?, email = ?, params = ? WHERE id = ?")->execute([$name, $user, $email, json_encode($pr, JSON_UNESCAPED_SLASHES), $u['id']]); $msg = 'Saved.';
    } elseif ($do === 'password') {
      $new = (string)($_POST['new'] ?? '');
      if (!password_verify((string)($_POST['cur'] ?? ''), $hash)) throw new RuntimeException('Current password is not right.');
      if (strlen($new) < 12 || $new !== (string)($_POST['new2'] ?? '')) throw new RuntimeException('New password must be at least 12 characters and typed twice the same.');
      $nh = password_hash($new, PASSWORD_BCRYPT); if (!password_verify($new, $nh)) throw new RuntimeException('Could not make the password.');
      $d['pdo']->prepare("UPDATE {$p}users SET password = ? WHERE id = ?")->execute([$nh, $u['id']]); $msg = 'Password changed. Use the new one next time you log in.';
    } elseif ($do === 'photo') {
      $f = $_FILES['photo'] ?? null; if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 8000000) throw new RuntimeException('Choose a photo under 8 MB.');
      $info = @getimagesize($f['tmp_name']); if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new RuntimeException('JPG, PNG or WebP only.');
      if (!function_exists('imagecreatetruecolor')) throw new RuntimeException('Image tools are not available on the server.');
      $src = match ($info[2]) { IMAGETYPE_JPEG => imagecreatefromjpeg($f['tmp_name']), IMAGETYPE_PNG => imagecreatefrompng($f['tmp_name']), default => imagecreatefromwebp($f['tmp_name']) };
      $w = imagesx($src); $hh = imagesy($src); $s = min($w, $hh); $dst = imagecreatetruecolor(400, 400); imagefill($dst, 0, 0, imagecolorallocate($dst, 233, 228, 218));
      imagecopyresampled($dst, $src, 0, 0, (int)(($w - $s) / 2), (int)(($hh - $s) / 2), 400, 400, $s, $s);
      if (!is_dir($avDir) && !@mkdir($avDir, 0755)) throw new RuntimeException('Could not make the photo folder.');
      if (!imagejpeg($dst, "$avDir/{$u['id']}.jpg", 88)) throw new RuntimeException('Could not save the photo.'); $msg = 'Photo updated.';
    }
    $q = $d['pdo']->prepare("SELECT name, username, email, params FROM {$p}users WHERE id = ?"); $q->execute([$u['id']]); $u = array_merge($u, $q->fetch(PDO::FETCH_ASSOC) ?: []);
  } catch (Throwable $e) { $bad = true; $msg = $e instanceof RuntimeException ? $e->getMessage() : 'That did not save. Nothing was changed.'; }
}
$w = walks($cfg); $d2 = bridge($cfg, ['action' => 'get']);
page_top('My page', 'home');
$csrf = $_SESSION['csrf'];
$icon = '<svg width=34 height=34 viewBox="0 0 24 24" fill="none" stroke="#FF3C00" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden=true><circle cx=13 cy=4 r=2 fill="#FF3C00"/><path d="M9 21l2-6-3-3 2-5 3 2 3 3 3 1M11 15l4 2 1 4M8 12l-3 3"/></svg>';
$card = fn($href, $t, $s, $on = true, $ic = '') => '<div class="card' . ($on ? '' : ' dim') . '"><div style="display:flex;gap:10px;align-items:center">' . $ic . '<b style="font-size:20px">' . h($t) . '</b></div><span>' . h($s) . '</span>' . ($on ? '<a class="btn o" href="' . h($href) . '">Open</a>' : '<span class=tag>Coming soon</span>') . '</div>';
if ($msg) echo '<p style="text-align:center"><b style="color:' . ($bad ? '#b00020' : '#1a7f37') . '">' . h($msg) . '</b></p>';
if ($u) {
  $av = avatar_url($u['id']); $tzNow = (json_decode($u['params'], true) ?: [])['timezone'] ?? ''; $when = $u['registered'] ? date('F j, Y', strtotime($u['registered'])) : '';
  echo '<div class="card" style="margin-bottom:16px"><div style="display:flex;gap:18px;flex-wrap:wrap;align-items:center"><div style="text-align:center">'
    . ($av ? '<img src="' . h($av) . '" alt="" width=120 height=120 style="border-radius:50%;object-fit:cover">' : '<div style="width:120px;height:120px;border-radius:50%;background:#E9E4DA;display:grid;place-items:center;font-size:44px;font-weight:800">' . h(mb_strtoupper(mb_substr($u['name'], 0, 1))) . '</div>')
    . '<form method=post enctype="multipart/form-data" style="margin-top:8px;justify-content:center"><input type=hidden name=csrf value="' . $csrf . '"><input type=file name=photo accept="image/jpeg,image/png,image/webp" style="max-width:150px"><button name=do value=photo>Update photo</button></form></div>'
    . '<div style="flex:1;min-width:240px"><b style="font-size:26px">' . h($u['name']) . '</b><br><span>' . h($u['email']) . '</span><br><small>Login: ' . h($u['username']) . ' · Member since ' . h($when) . ' · Last visit ' . h($u['lastvisit'] && $u['lastvisit'] > '2000' ? date('F j, Y g:i a', strtotime($u['lastvisit'] . ' UTC')) : 'this one') . ' · Super User</small><br><a href="/index.php?option=com_users&view=methods">Two-factor login</a> · <a href="/index.php?option=com_users&view=profile&wd=0">More settings: passkeys, language, notifications</a></div></div>'
    . '<details><summary><b>Edit my information</b></summary><form method=post style="margin:10px 0"><input type=hidden name=csrf value="' . $csrf . '"><label>Name</label><input type=text name=name value="' . h($u['name']) . '" maxlength=100><label>Login name</label><input type=text name=username value="' . h($u['username']) . '" maxlength=150><label>Email</label><input type=text name=email value="' . h($u['email']) . '" maxlength=100><label>Time zone</label><select name=tz><option value="">Site default</option>' . implode('', array_map(fn($z) => '<option' . ($z === ($tzNow ?? '') ? ' selected' : '') . '>' . h($z) . '</option>', DateTimeZone::listIdentifiers())) . '</select><input type=password name=cur placeholder="Current password" autocomplete=current-password><button name=do value=profile>Save</button></form>'
    . '<form method=post style="margin:10px 0"><input type=hidden name=csrf value="' . $csrf . '"><b>Change password</b><input type=password name=cur placeholder="Current password" autocomplete=current-password><input type=password name=new placeholder="New (12+ characters)" autocomplete=new-password><input type=password name=new2 placeholder="New again" autocomplete=new-password><button name=do value=password>Change password</button></form></details></div>';
} else echo '<p style="text-align:center"><small>Signed in with the Walk Desk password. Log in to the site with your own account to see and edit your profile.</small></p>';
echo '<div class="grid">'
  . $card('/walk-desk/morning.php', 'Morning Walk', 'Every From the Walk entry in one place: play the beat, see which walk it scored, edit the words paragraph by paragraph, tidy with one click, start a new walk by typing it, and queue music for the next ones. ' . count($w) . ' published walks, ' . ($d2 ? count($d2['tracks']) : 0) . ' tracks.', true, $icon)
  . $card('/walk-desk/media.php', 'Photos and videos', 'Add, view and remove each walk\'s media, pick the main photo and edit captions (removals go to a 30-day trash).', true, '<svg width=34 height=34 viewBox="0 0 24 24" fill=none stroke="#FF3C00" stroke-width=2 stroke-linecap=round stroke-linejoin=round aria-hidden=true><rect x=3 y=4 width=18 height=16 rx=2 /><circle cx=9 cy=10 r=1.8 fill="#FF3C00" /><path d="M21 16l-5-5-8 9" /></svg>') . '</div>';
echo '<p style="text-align:center;margin-top:28px"><a class="btn" href="/walk-desk/?out=1">Log out</a></p>';
