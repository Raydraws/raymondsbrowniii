<?php

namespace Raydraws\Plugin\System\Dbrbdesk;

/**
 * Feature switches: the one list of switchable tools, its defaults, and the signing used when a client site
 * pulls its own list from the Studio Desk. No Joomla code in here, so it can be tested on its own.
 *
 * Each feature is stored as {"on": bool, "settings": {}}. Settings are empty for now; the shape leaves room
 * for per-tool options later without changing the file format.
 */
final class Flags
{
    /** key => [label, group, on for a new client, one-line help]. Add a row here and every site's row shows it. */
    public const FEATURES = [
        'member_home'   => ['Member home', 'Core', 1, 'The page clients land on after they log in.'],
        'message_ray'   => ['Message Ray', 'Core', 1, 'Chat button that reaches the studio.'],
        'my_files'      => ['My files', 'Core', 1, 'Where the client sends and finds files.'],
        'proposals'     => ['Design proposals', 'Add-ons', 0, 'Proposal pages with the view-and-comment button.'],
        'social_engine' => ['Social Media Engine', 'Add-ons', 0, 'Daily posts: Answer a question and post settings.'],
        'shout_out'     => ['Shout out', 'Add-ons', 0, 'Feature a group on the homepage.'],
        'lineup'        => ['Post line-up', 'Add-ons', 0, 'See what posts next and reorder it.'],
        'analytics'     => ['Website this week', 'Add-ons', 0, 'Google Analytics summary on the member home.'],
    ];

    /**
     * Per-tool settings (the gear in the Desk). feature => key => [label, type, default, help].
     * Types: text, email, time (HH:MM), digits, select:a|b|c. Secrets (tokens, passwords) never belong here:
     * this list is signed, not encrypted, and is cached on the client's server.
     */
    public const SETTINGS = [
        'social_engine' => [
            'contact_email'   => ['Send questions to', 'email', '', 'Where the daily question email goes. Use your own address while testing.'],
            'starter'         => ['Starter set', 'select:|restaurant|service-business|social-media|author-personal-brand|artist-musician', '', 'Question bank and defaults to start from.'],
            'post_mode'       => ['Posting', 'select:approval|auto', 'approval', 'Approval first sends each post to you. Auto needs the client\'s Instagram connected.'],
            'ask_time'        => ['Ask time', 'time', '11:00', 'When the daily question goes out (Eastern).'],
            'post_time'       => ['Post time', 'time', '08:00', 'When the approved post goes out (Eastern).'],
            'metricool_brand' => ['Metricool brand', 'text', '', 'Brand name or ID. Tokens are never stored here.'],
            'ig_handle'       => ['Instagram handle', 'text', '', 'Without the @.'],
        ],
        'message_ray' => [
            'notify_email' => ['Send messages to', 'email', '', 'Leave blank to use the studio address.'],
        ],
        'analytics' => [
            'ga4_property' => ['Google Analytics 4 property', 'digits', '', 'The number only.'],
        ],
    ];

    /** Validate one feature's submitted settings against SETTINGS: unknown keys dropped, bad values fall back to the default. */
    public static function cleanSettings(string $feature, array $in): array
    {
        $out = [];
        foreach (self::SETTINGS[$feature] ?? [] as $k => [$label, $type, $def]) {
            $v = array_key_exists($k, $in) ? trim(strip_tags((string) $in[$k])) : $def;
            if ($type === 'email') {
                $v = ($v === '' || filter_var($v, FILTER_VALIDATE_EMAIL)) ? mb_substr($v, 0, 120) : $def;
            } elseif ($type === 'time') {
                $v = preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : $def;
            } elseif ($type === 'digits') {
                $v = mb_substr(preg_replace('/\D/', '', $v), 0, 20);
            } elseif (strncmp($type, 'select:', 7) === 0) {
                $v = \in_array($v, explode('|', substr($type, 7)), true) ? $v : $def;
            } else {
                $v = mb_substr(preg_replace('/\s+/', ' ', $v), 0, 80);
            }
            $out[$k] = $v;
        }

        return $out;
    }

    /** How far a signed request may differ from the server clock, in seconds. */
    public const SKEW = 600;

    public static function defaults(string $kind): array
    {
        $out = [];
        foreach (self::FEATURES as $k => $f) {
            $out[$k] = $kind === 'mine' ? true : (bool) $f[2];
        }

        return $out;
    }

    /** A preset is a full on/off map: 'basic' = a new client's defaults, 'all' = everything on. */
    public static function preset(string $name): ?array
    {
        if ($name === 'basic') {
            return self::defaults('client');
        }
        if ($name === 'all') {
            return array_fill_keys(array_keys(self::FEATURES), true);
        }

        return null;
    }

    /**
     * Stored rows (feature => ['enabled' => 0/1, 'settings' => '{}' or array]) over the defaults for the site's kind.
     * Unknown features in storage are ignored; a feature with no row takes its default.
     */
    public static function merge(string $kind, array $stored): array
    {
        $out = [];
        foreach (self::defaults($kind) as $k => $on) {
            $row = $stored[$k] ?? null;
            $set = [];
            if ($row !== null) {
                $on  = (bool) $row['enabled'];
                $raw = $row['settings'] ?? [];
                $set = \is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
            }
            $out[$k] = ['on' => $on, 'settings' => $set];
        }

        return $out;
    }

    public static function canonical(array $payload): string
    {
        unset($payload['sig']);

        return json_encode(self::ksortDeep($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function ksortDeep(array $a): array
    {
        foreach ($a as $k => $v) {
            if (\is_array($v)) {
                $a[$k] = self::ksortDeep($v);
            }
        }
        ksort($a);

        return $a;
    }

    public static function sign(array $payload, string $secret): string
    {
        return hash_hmac('sha256', self::canonical($payload), $secret);
    }

    public static function verify(array $payload, string $secret): bool
    {
        return isset($payload['sig']) && \is_string($payload['sig']) && $secret !== ''
            && hash_equals(self::sign($payload, $secret), $payload['sig']);
    }

    /** What the site sends to ask for its list: HMAC over "flags|<site id>|<unix time>". */
    public static function requestSig(int $siteId, int $ts, string $secret): string
    {
        return hash_hmac('sha256', 'flags|' . $siteId . '|' . $ts, $secret);
    }

    public static function requestOk(int $siteId, int $ts, string $sig, string $secret, int $now): bool
    {
        return $secret !== '' && abs($now - $ts) <= self::SKEW && hash_equals(self::requestSig($siteId, $ts, $secret), $sig);
    }

    /** The signed list a site receives. version only ever goes up (it is the time of the newest change). */
    public static function build(int $siteId, string $kind, array $stored, int $version, int $now, string $secret): array
    {
        $p = [
            'site'     => $siteId,
            'version'  => $version,
            'issued'   => gmdate('Y-m-d\TH:i:s\Z', $now),
            'features' => self::merge($kind, $stored),
        ];
        $p['sig'] = self::sign($p, $secret);

        return $p;
    }
}
