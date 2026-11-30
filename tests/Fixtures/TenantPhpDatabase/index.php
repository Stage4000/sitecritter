<?php

declare(strict_types=1);

header('Content-Type: application/json');
$fixture = json_decode((string) file_get_contents('/data/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
$db = new PDO('mysql:host=localhost;dbname=' . $fixture['schema'] . ';charset=utf8mb4', $fixture['account'], '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $write = $db->prepare('INSERT INTO marker(value) VALUES (?)');
    $write->execute(['written by PHP']);
}
$foreignDenied = false;
try {
    $db->query('SELECT value FROM ' . $fixture['foreign_schema'] . '.marker');
} catch (PDOException $error) {
    $foreignDenied = $error->getCode() === '42000';
}
$controlDenied = false;
try {
    $db->query('SELECT value FROM sccontrolproof.marker');
} catch (PDOException $error) {
    $controlDenied = $error->getCode() === '42000';
}
echo json_encode([
    'principal' => $db->query('SELECT CURRENT_USER()')->fetchColumn(),
    'rows' => $db->query('SELECT value FROM marker ORDER BY value')->fetchAll(PDO::FETCH_COLUMN),
    'foreign_denied' => $foreignDenied,
    'control_denied' => $controlDenied,
    'auth_meta_clear' => ($_SERVER['FCGI_ROLE'] ?? 'RESPONDER') === 'RESPONDER'
        && !array_key_exists('REMOTE_USER', $_SERVER)
        && !array_key_exists('AUTH_TYPE', $_SERVER)
        && !array_key_exists('FCGI_APACHE_ROLE', $_SERVER)
        && array_filter(array_keys($_SERVER), static fn (string $key): bool => str_starts_with($key, 'SITECRITTER_')) === [],
    'sapi' => PHP_SAPI,
], JSON_THROW_ON_ERROR);
