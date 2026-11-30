<?php
declare(strict_types=1);
// Synthetic application only; connection settings stay outside the archive.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (($_SERVER['HTTP_HOST'] ?? '') !== 'recovery-a.test') {
    http_response_code(404);
    exit;
}
$static = ['/' => 'home.html', '/assets/site.css' => 'assets/site.css', '/uploads/logo.svg' => 'uploads/logo.svg'];
if (isset($static[$path])) {
    readfile(__DIR__ . '/' . $static[$path]);
    exit;
}
if ($path !== '/catalog') {
    http_response_code(404);
    exit;
}
try {
    $pdo = new PDO(getenv('SC_FIXTURE_DSN'), getenv('SC_FIXTURE_USER'), getenv('SC_FIXTURE_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $statement = $pdo->prepare('SELECT p.sku, p.title, p.price, HEX(p.payload) AS payload_hex, p.note, c.name AS category FROM products p JOIN categories c ON c.id=p.category_id ORDER BY p.id');
    $statement->execute();
    header('Content-Type: application/json');
    echo json_encode($statement->fetchAll(PDO::FETCH_ASSOC), JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(503);
    echo 'Synthetic database unavailable';
}
