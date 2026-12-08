<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
header('Content-Type: application/json');
$in = json_decode((string)file_get_contents('php://input'), true) ?: [];
$u = joomla_user();
if (!$u || !$u['super'] || !hash_equals($_SESSION['csrf'] ?? '', (string)($in['csrf'] ?? ''))) { http_response_code(401); exit('{"ok":false,"error":"Sign in again."}'); }
$r = bridge($cfg, ['action' => 'polish', 'text' => (string)($in['text'] ?? '')]);
echo json_encode($r ?: ['ok' => false, 'error' => 'Clean it up is not available right now.']);
