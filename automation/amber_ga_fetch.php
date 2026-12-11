<?php
/** Daily Google Analytics digest. Run from cron: php ga_fetch.php
 *  Reads each client's member.json ("ga4_property": "<number>"), asks the GA4 Data API for the last 7 days
 *  (plus the 7 before, for the change), and saves a small cache the member home page shows.
 *  Needs a service-account key at ~/amber-engine/ga-key.json (kept on the server only, never in the repo). */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = __DIR__;
$of = $root . '/ga-oauth.json';   // preferred: Ray's own consent (client id, secret, refresh token)
$keyf = $root . '/ga-key.json';  // or a service-account key
$oa = is_file($of) ? json_decode((string) file_get_contents($of), true) : null;
$key = is_file($keyf) ? json_decode((string) file_get_contents($keyf), true) : null;
$useOauth = is_array($oa) && !empty($oa['client_id']) && !empty($oa['client_secret']) && !empty($oa['refresh_token']);
if (!$useOauth && (!is_array($key) || empty($key['private_key']) || empty($key['client_email']))) { fwrite(STDERR, "no Google credentials yet\n"); exit(0); }
$pub = rtrim((string) getenv('HOME'), '/') . '/bridge.raymondsbrowniii.com/amber'; // client web folder (holds member.json)
$m = is_file($pub . '/member.json') ? (json_decode((string) file_get_contents($pub . '/member.json'), true) ?: []) : [];
$prop = preg_replace('/\D/', '', (string) ($m['ga4_property'] ?? ''));
if ($prop === '') { fwrite(STDERR, "no ga4_property in member.json\n"); exit(0); }

function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function post(string $url, array $hdr, string $body): array {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $hdr, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $r = curl_exec($c); $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    return [$code, json_decode((string) $r, true) ?: []];
}
if ($useOauth) {
    [$c, $t] = post('https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'refresh_token', 'client_id' => $oa['client_id'], 'client_secret' => $oa['client_secret'], 'refresh_token' => $oa['refresh_token']]));
} else {
    $now = time();
    $jwt = b64u('{"alg":"RS256","typ":"JWT"}') . '.' . b64u(json_encode(['iss' => $key['client_email'], 'scope' => 'https://www.googleapis.com/auth/analytics.readonly', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3000]));
    if (!openssl_sign($jwt, $sig, $key['private_key'], OPENSSL_ALGO_SHA256)) { fwrite(STDERR, "sign failed\n"); exit(1); }
    [$c, $t] = post('https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . b64u($sig)]));
}
if ($c !== 200 || empty($t['access_token'])) { fwrite(STDERR, "token error $c " . substr((string) ($t['error'] ?? ''), 0, 60) . "\n"); exit(1); }
$auth = ['Authorization: Bearer ' . $t['access_token'], 'Content-Type: application/json'];
$run = function (array $body) use ($prop, $auth): ?array {
    [$c, $r] = post("https://analyticsdata.googleapis.com/v1beta/properties/$prop:runReport", $auth, json_encode($body));
    if ($c !== 200) { fwrite(STDERR, "report error $c " . substr(json_encode($r['error']['message'] ?? ''), 0, 200) . "\n"); return null; }
    return $r;
};
$cur = ['startDate' => '7daysAgo', 'endDate' => 'yesterday'];
$tot = $run(['dateRanges' => [$cur, ['startDate' => '14daysAgo', 'endDate' => '8daysAgo']], 'metrics' => [['name' => 'activeUsers'], ['name' => 'screenPageViews'], ['name' => 'sessions']]]);
if ($tot === null) { exit(1); }
$now7 = [0, 0, 0]; $prev7 = [0, 0, 0];
foreach ($tot['rows'] ?? [] as $row) {
    $which = ($row['dimensionValues'][0]['value'] ?? '') === 'date_range_1' ? 'prev7' : 'now7';
    foreach ($row['metricValues'] as $i => $mv) { ${$which}[$i] = (int) $mv['value']; }
}
$top = function (string $dim, string $met, int $n) use ($run, $cur): array {
    $r = $run(['dateRanges' => [$cur], 'dimensions' => [['name' => $dim]], 'metrics' => [['name' => $met]], 'orderBys' => [['metric' => ['metricName' => $met], 'desc' => true]], 'limit' => $n]);
    $o = [];
    foreach ($r['rows'] ?? [] as $row) { $o[] = [mb_substr((string) $row['dimensionValues'][0]['value'], 0, 80), (int) $row['metricValues'][0]['value']]; }
    return $o;
};
$out = ['updated' => gmdate('c'), 'users' => $now7[0], 'users_prev' => $prev7[0], 'views' => $now7[1], 'views_prev' => $prev7[1], 'sessions' => $now7[2],
    'pages' => $top('pageTitle', 'screenPageViews', 5), 'sources' => $top('sessionDefaultChannelGroup', 'sessions', 5), 'devices' => $top('deviceCategory', 'activeUsers', 3)];
$dir = $root . '/data';
if (!is_dir($dir)) { mkdir($dir, 0700, true); }
$tmp = $dir . '/ga_' . $prop . '.json.tmp';
file_put_contents($tmp, json_encode($out)); chmod($tmp, 0600); rename($tmp, $dir . '/ga_' . $prop . '.json');
echo "ga digest saved for $prop\n";
