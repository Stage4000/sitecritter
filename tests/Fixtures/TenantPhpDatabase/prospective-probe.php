<?php
declare(strict_types=1);

// Installed only in the disposable tenant probe fixture, never in runtime packaging.
header('Content-Type: application/json');
$probe = json_decode((string) file_get_contents('/data/private-probe.json'), true, 16, JSON_THROW_ON_ERROR);
$nonce = $_GET['nonce'] ?? null;
if (PHP_SAPI !== 'fpm-fcgi' || ($_SERVER['REMOTE_ADDR'] ?? null) !== '127.0.0.1'
    || ($_SERVER['REQUEST_METHOD'] ?? null) !== 'GET' || ($_SERVER['HTTP_HOST'] ?? null) !== $probe['host']
    || array_keys($_GET) !== ['nonce'] || !is_string($nonce) || preg_match('/\A[a-f0-9]{64}\z/D', $nonce) !== 1
    || ($_SERVER['QUERY_STRING'] ?? null) !== 'nonce=' . $nonce
    || (!hash_equals($probe['nonce'], $nonce)
        && (!is_string($probe['paired_nonce'] ?? null) || !hash_equals($probe['paired_nonce'], $nonce)))) {
    http_response_code(403);
    exit;
}
$db = new PDO('mysql:host=localhost;dbname=' . $probe['schema'] . ';charset=utf8mb4', $probe['account'], '');
$principal = $db->query('SELECT CURRENT_USER()')->fetchColumn();
$marker = $db->prepare('SELECT COUNT(*) FROM marker WHERE value=?');
$marker->execute(['tenant ' . $probe['service_id']]);
if ($principal !== $probe['account'] . '@localhost' || (int) $marker->fetchColumn() !== 1) {
    http_response_code(403);
    exit;
}
echo json_encode([
    'customer_id' => $probe['customer_id'],
    'fpm_generation' => $probe['fpm_generation'],
    'host' => $probe['host'],
    'nonce' => $nonce,
    'purpose' => 'private-frontend-probe-body',
    'runtime_attempt_id' => $probe['runtime_attempt_id'],
    'service_id' => $probe['service_id'],
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
