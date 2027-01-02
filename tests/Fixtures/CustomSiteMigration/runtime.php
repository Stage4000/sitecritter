<?php

declare(strict_types=1);

// Synthetic runtime for the loopback rehearsal. Delegate only the staged public files.
$route = $_SERVER['REQUEST_URI'] ?? '';
if ($route === '/journal.php?chapter=2&view=notes') {
    header('Location: /notes', true, 302);
    return true;
}
$mysql = getenv('HARBOR_MARIADB_SOCKET');
if ($mysql !== false && $route === '/uploads/notice.txt') {
    return false;
}
if (in_array($route, ['/', '/harbor.css', '/health.php'], true)) {
    return false;
}
if ($route !== '/notes') {
    http_response_code(404);
    return true;
}

if ($mysql !== false) {
    // Only the isolated fixture supplies the socket and a read-only account.
    $schema = getenv('HARBOR_SCHEMA');
    if (!in_array($schema, ['prior', 'candidate', 'reconciled'], true)) {
        http_response_code(503);
        return true;
    }
    $pdo = new PDO("mysql:unix_socket=$mysql;dbname=$schema;charset=utf8mb4", 'harbor', getenv('HARBOR_PASS'));
    $notes = $pdo->query('SELECT id, message FROM notes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($notes, JSON_THROW_ON_ERROR);
    return true;
}

$database = dirname($_SERVER['DOCUMENT_ROOT']) . '/database/notes.sqlite';
if (!is_file($database)) {
    http_response_code(503);
    return true;
}

$pdo = new PDO('sqlite:' . $database, options: [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
]);
$notes = $pdo->query('SELECT id, message FROM notes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
header('Content-Type: application/json');
echo json_encode($notes, JSON_THROW_ON_ERROR);
return true;
