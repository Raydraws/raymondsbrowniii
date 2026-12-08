<?php
// Read-only probe of the hub's Joomla API from the bridge. Prints key names, counts and status codes only.
$c = require getenv('HOME') . '/foc-bridge-private/config.php';
$s = $c['sites']['hub']; $base = rtrim($s['base_url'], '/') . '/api/index.php/v1';
function call($base, $s, $path) { $ch = curl_init($base . $path); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => ['X-Joomla-Token: ' . $s['token'], 'Accept: application/vnd.api+json']]); $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return [$code, json_decode((string)$r, true)]; }
[$code, $j] = call($base, $s, '/content/articles/61');
echo "single 61: HTTP $code attribute keys: " . implode(',', array_keys($j['data']['attributes'] ?? [])) . "\n";
echo "single 61: relationship keys: " . implode(',', array_keys($j['data']['relationships'] ?? [])) . "\n";
$a = $j['data']['attributes'] ?? [];
foreach (['introtext', 'fulltext', 'text', 'articletext', 'images', 'catid', 'access', 'language', 'metadesc'] as $k) if (isset($a[$k])) echo "  $k: " . (is_string($a[$k]) ? 'string len ' . strlen($a[$k]) : json_encode($a[$k])) . "\n";
foreach (['?filter[category]=9&page[limit]=50', '?filter[category]=9&filter[state]=*&page[limit]=50', '?filter[category]=9&filter[published]=*&page[limit]=50', '?filter[category]=9&filter[state]=0&page[limit]=50', '?filter[search]=walk&page[limit]=50'] as $q) {
  [$code, $j] = call($base, $s, '/content/articles' . $q);
  $ids = array_map(fn($d) => ($d['attributes']['id'] ?? '?') . ':' . ($d['attributes']['state'] ?? '?'), $j['data'] ?? []);
  echo "list $q => HTTP $code count=" . count($ids) . " first=" . implode(',', array_slice($ids, 0, 4)) . " listAttrKeys=" . implode(',', array_keys(($j['data'][0]['attributes'] ?? []))) . "\n";
}
[$code, $j] = call($base, $s, '/content/categories?filter[search]=Journal'); echo "categories HTTP $code: " . implode(' | ', array_map(fn($d) => ($d['attributes']['id'] ?? '?') . '=' . ($d['attributes']['title'] ?? '?'), $j['data'] ?? [])) . "\n";
