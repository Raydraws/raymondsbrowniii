<?php
/** Feature switches, client-site side. Pulls this site's signed on/off list from the Studio Desk and caches it.
 *  Needs three keys in the member app's config (am_cfg): flags_url, flags_site, flags_secret.
 *  If any is missing, gating is OFF and every feature shows, exactly as before (this protects grandfathered clients).
 *  Last good list is kept; a list that is unsigned, for another site, or older than the cached one is ignored. */
const RF_TTL = 900;   // seconds between pulls
const RF_RETRY = 120; // seconds to wait after a failed pull

function rf_canon(array $p): string {
    unset($p['sig']);
    $sort = function (array $a) use (&$sort): array {
        foreach ($a as $k => $v) { if (is_array($v)) { $a[$k] = $sort($v); } }
        ksort($a);
        return $a;
    };
    return json_encode($sort($p), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
function rf_ok($p, int $site, string $secret): bool {
    return is_array($p) && (int) ($p['site'] ?? 0) === $site && is_array($p['features'] ?? null)
        && is_string($p['sig'] ?? null) && hash_equals(hash_hmac('sha256', rf_canon($p), $secret), $p['sig']);
}
function rf_read(string $f, int $site, string $secret): ?array {
    $p = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return rf_ok($p, $site, $secret) ? $p : null;
}
/** feature => bool, or null when gating is not configured (show everything). */
function rf_features(): ?array {
    static $memo = false;
    if ($memo !== false) { return $memo; }
    $get = function_exists('am_cfg') ? 'am_cfg' : null;
    $url = $get ? trim((string) $get('flags_url')) : '';
    $site = $get ? (int) $get('flags_site') : 0;
    $secret = $get ? (string) $get('flags_secret') : '';
    if ($url === '' || $site <= 0 || strlen($secret) < 32) { return $memo = null; }
    $dir = dirname(__DIR__) . '/data';
    $cache = $dir . '/flags_' . $site . '.json';
    $try = $dir . '/flags_' . $site . '.try';
    $cur = rf_read($cache, $site, $secret);
    $age = is_file($cache) ? time() - (int) filemtime($cache) : PHP_INT_MAX;
    $lastTry = is_file($try) ? time() - (int) filemtime($try) : PHP_INT_MAX;
    if (!$cur || ($age > RF_TTL && $lastTry > RF_RETRY)) {
        @touch($try);
        $ts = time();
        $q = $url . (strpos($url, '?') === false ? '?' : '&') . 'task=flags&site=' . $site . '&ts=' . $ts
           . '&sig=' . hash_hmac('sha256', 'flags|' . $site . '|' . $ts, $secret);
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'ignore_errors' => true], 'ssl' => ['verify_peer' => true]]);
        $new = json_decode((string) @file_get_contents($q, false, $ctx), true);
        if (rf_ok($new, $site, $secret) && (!$cur || (int) $new['version'] >= (int) $cur['version'])) {
            $tmp = $cache . '.tmp';
            if (@file_put_contents($tmp, json_encode($new)) !== false) { @rename($tmp, $cache); }
            $cur = $new;
        } elseif ($cur) {
            @touch($cache); // keep serving the last good list; the retry gap stops hammering the Desk
        }
    }
    if (!$cur) { return $memo = null; } // never had a good list: show everything rather than lock a client out
    $out = [];
    foreach ($cur['features'] as $k => $f) { $out[(string) $k] = !empty($f['on']); }
    return $memo = $out;
}
/** Is this feature on? Unknown feature or gating off = on. */
function rf_on(?array $ff, string $feature): bool {
    return $ff === null || !array_key_exists($feature, $ff) || $ff[$feature];
}
