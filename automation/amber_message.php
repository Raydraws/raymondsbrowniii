<?php
/** Member "Message Ray" form handler. Posted from the member home modal into a small iframe.
 *  Every message is saved outside the web folder; it is also emailed when the server file
 *  ~/amber-engine/message_to.txt holds an address (set on the server, never in the repo). */
require_once __DIR__ . '/_shell.php';
$pub = rtrim((string) am_cfg('public_dir'), '/');
$mf = $pub . '/member.json';
$m = is_file($mf) ? (json_decode((string) file_get_contents($mf), true) ?: []) : [];
$site = trim((string) ($m['site'] ?? ''));
$origin = preg_match('#^https://[a-z0-9.-]+#i', $site, $o) ? $o[0] : '';
header_remove('X-Frame-Options');
if ($origin !== '') {
    $twin = preg_match('#^https://www\.#i', $origin) ? preg_replace('#^https://www\.#i', 'https://', $origin) : preg_replace('#^https://#', 'https://www.', $origin);
    header('Content-Security-Policy: frame-ancestors ' . $origin . ' ' . $twin);
}
header('Cache-Control: no-store');
function mm_out(string $msg, bool $ok): void {
    echo '<!doctype html><meta charset="utf-8"><body style="margin:0;font:600 15px system-ui,sans-serif;color:' . ($ok ? '#1b6b2f' : '#b00020') . '">' . htmlspecialchars($msg) . '</body>';
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { mm_out('Please use the form on your member page.', false); }
$k = (string) ($_POST['k'] ?? '');
if (!hash_equals(am_sig('member'), $k) && !hash_equals(am_sig('answer-page'), $k)) { mm_out('This form is not available.', false); }
if (trim((string) ($_POST['website'] ?? '')) !== '') { mm_out('Sent. Thank you!', true); } // honeypot: pretend success
$name = trim((string) preg_replace('/[\r\n\t]+/', ' ', (string) ($_POST['name'] ?? '')));
$email = trim((string) ($_POST['email'] ?? ''));
$msg = trim((string) ($_POST['message'] ?? ''));
if ($name === '' || mb_strlen($name) > 60) { mm_out('Please add your name.', false); }
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) { mm_out('Please add a valid email so I can reply.', false); }
if (mb_strlen($msg) < 3 || mb_strlen($msg) > 3000) { mm_out('Please write a short message (up to 3000 characters).', false); }
$data = dirname(__DIR__) . '/data';
if (!is_dir($data)) { @mkdir($data, 0700, true); }
$log = $data . '/messages.jsonl';
$ip = substr(hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . am_sig('member')), 0, 12);
$recent = 0;
if (is_file($log)) {
    foreach (array_slice(file($log, FILE_IGNORE_NEW_LINES) ?: [], -200) as $line) {
        $r = json_decode($line, true);
        if (is_array($r) && ($r['ip'] ?? '') === $ip && (int) ($r['ts'] ?? 0) > time() - 3600) { $recent++; }
    }
}
if ($recent >= 5) { mm_out('That is a lot of messages in a short time. Please try again in an hour.', false); }
$client = trim((string) ($m['name'] ?? '')) ?: 'a client';
file_put_contents($log, json_encode(['ts' => time(), 'ip' => $ip, 'client' => $client, 'site' => $site, 'name' => $name, 'email' => $email, 'message' => $msg], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
$to = is_file(dirname(__DIR__) . '/message_to.txt') ? trim((string) file_get_contents(dirname(__DIR__) . '/message_to.txt')) : '';
if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
    $body = "From: $name <$email>\nClient site: $client ($site)\n\n$msg\n";
    @mail($to, 'Member message from ' . $name . ' (' . $client . ')', $body, "From: Member messages <noreply@bridge.raymondsbrowniii.com>\r\nReply-To: " . $email . "\r\nContent-Type: text/plain; charset=UTF-8");
}
mm_out('Sent. Thank you, I will write back soon!', true);
