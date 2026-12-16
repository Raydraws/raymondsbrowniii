<?php
/** Feature switches, client-site side. Pulls this site's signed on/off list from the Studio Desk and caches it.
 *  Needs three keys in <client folder>/flags.php: flags_url, flags_site, flags_secret.
 *  If any is missing, gating is OFF and every feature shows, exactly as before (this protects grandfathered clients).
 *  Last good list is kept; a list that is unsigned, for another site, or older than the cached one is ignored. */
const RF_TTL = 60;    // seconds between pulls (one small request at most per minute per client)
const RF_RETRY = 30;  // seconds to wait after a failed pull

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
    // keys live in <client folder>/flags.php (returns an array), so the client's config.php is never touched; am_cfg is the fallback
    $fd = defined('AM_CLIENT_DIR') ? AM_CLIENT_DIR : dirname(__DIR__); // Amber is the engine's own root folder (no clients/ subfolder), so her keys sit beside config.php
    $c = is_file($fd . '/flags.php') ? (array) (require $fd . '/flags.php') : [];
    $get = function (string $k) use ($c) { return $c[$k] ?? (function_exists('am_cfg') ? am_cfg($k) : null); };
    $url = trim((string) $get('flags_url'));
    $site = (int) $get('flags_site');
    $secret = (string) $get('flags_secret');
    if ($url === '' || $site <= 0 || strlen($secret) < 32) { return $memo = null; }
    $dir = (defined('AM_CLIENT_DIR') ? AM_CLIENT_DIR : dirname(__DIR__)) . '/data';
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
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
    $GLOBALS['rf_settings'] = [];
    foreach ($cur['features'] as $k => $f) { $out[(string) $k] = !empty($f['on']); $GLOBALS['rf_settings'][(string) $k] = is_array($f['settings'] ?? null) ? $f['settings'] : []; }
    return $memo = $out;
}
/** Is this feature on? Unknown feature or gating off = on. */
function rf_on(?array $ff, string $feature): bool {
    return $ff === null || !array_key_exists($feature, $ff) || $ff[$feature];
}
/** A feature's settings from the Desk's gear (empty array when gating is off or nothing is set). Never holds secrets. */
function rf_settings(string $feature): array {
    rf_features();
    return (array) ($GLOBALS['rf_settings'][$feature] ?? []);
}
/** The red-dot alert note Ray set in the Desk for a feature ('' when none). Plain text, 80 characters at most. */
function rf_note(string $feature): string {
    return trim((string) (rf_settings($feature)['status_note'] ?? ''));
}
/** Applies the starter set picked in the Desk's gear (settings + question bank) once per choice. Silent on any problem; never blocks a page. */
function rf_apply_starter(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    try {
        $ff = rf_features();
        if ($ff === null || !rf_on($ff, 'social_engine') || !function_exists('am_root') || !function_exists('am_cfg')) { return; }
        $slug = (string) (rf_settings('social_engine')['starter'] ?? '');
        if ($slug === '' || !preg_match('/^[a-z0-9-]{1,60}$/', $slug)) { return; }
        am_cfg(); // loads studio.php
        if (!function_exists('studio_coll_apply') || !function_exists('studio_read')) { return; }
        $dir = am_root();
        if ((string) (studio_read($dir)['collection'] ?? '') === $slug) { return; }
        studio_coll_apply($dir, $slug, true);
    } catch (Throwable $e) { /* leave it for the next visit */ }
}

/** Industry wording: what the main daily tool is called. Restaurants enter daily specials instead of answering questions. */
function rf_vocab(): array {
    $st = (string) (rf_settings('social_engine')['starter'] ?? '');
    if ($st === 'restaurant') { return ['specials' => true, 'label' => 'What are the daily upcoming specials?', 'desc' => 'Enter up to 4 specials a day, up to 7 days ahead.']; }
    return ['specials' => false, 'label' => 'Answer a question', 'desc' => 'Bank a few answers. They post on days you are busy.'];
}

/** Side-card text for the question page: industry defaults by starter set, each part overridable from the Desk's gear. Never holds secrets. */
function rf_cards(): array {
    $st = (string) (rf_settings('social_engine')['starter'] ?? '');
    $d = [
        'restaurant' => ['tip' => 'Post your special while it is fresh: answer one question each morning and let the engine do the rest.',
            'promo' => ['Need a menu or holiday graphic?', 'Design by Ray Brown can design seasonal menus, gift-box labels and promo graphics for you.', 'Ask about graphics']],
        'service-business' => ['tip' => 'A before-and-after or a happy customer makes the best post. Answer one question a day.',
            'promo' => ['Want a booking or quote page?', 'Design by Ray Brown can add a simple page so customers can ask for a quote in one tap.', 'Ask about a page']],
        'artist-musician' => ['tip' => 'Share the story behind a piece or a track. One answer becomes a post.',
            'promo' => ['Releasing something new?', 'Design by Ray Brown can put together release graphics, a landing page and a posting plan.', 'Ask about a release kit']],
        'author-personal-brand' => ['tip' => 'Busy week? Answer a few extra questions now. They wait in the kitty and post on days you are busy.',
            'promo' => ['Planning a book launch?', 'Design by Ray Brown can put together a launch kit for you: graphics, a landing page and a posting plan, ready to share.', 'Ask about a launch kit']],
    ];
    $x = $d[$st] ?? ['tip' => 'Busy week? Answer a few extra questions now. They wait in the kitty and post on days you are busy.',
        'promo' => ['Need fresh graphics or a new page?', 'Design by Ray Brown can help with graphics, pages and a posting plan, ready to share.', 'Ask about it']];
    $o = rf_settings('social_engine');
    $url = (string) ($o['promo_url'] ?? '');
    return [
        'tip' => trim((string) ($o['tip_text'] ?? '')) !== '' ? (string) $o['tip_text'] : $x['tip'],
        'promo' => [
            trim((string) ($o['promo_title'] ?? '')) !== '' ? (string) $o['promo_title'] : $x['promo'][0],
            trim((string) ($o['promo_text'] ?? '')) !== '' ? (string) $o['promo_text'] : $x['promo'][1],
            trim((string) ($o['promo_button'] ?? '')) !== '' ? (string) $o['promo_button'] : $x['promo'][2],
            preg_match('#^https://#i', $url) ? $url : 'https://designbyraybrown.com',
        ],
    ];
}
