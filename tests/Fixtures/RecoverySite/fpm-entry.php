<?php
declare(strict_types=1);
// Disposable HTTP adapter, installed separately from the captured application.
// Credentials stay in the private fixture jail, outside the recovery archive.
$config = json_decode(file_get_contents('/data/connection.json'), true, 16, JSON_THROW_ON_ERROR);
if (PHP_SAPI !== 'fpm-fcgi' || posix_geteuid() !== $config['uid']
    || getenv('RECOVERY_TEST_PASSWORD') !== false
    || file_get_contents('/data/tenant-marker') !== $config['marker']
    || @file_get_contents($config['foreign_file']) !== false
    || @file_get_contents('/public/../../' . ltrim($config['foreign_file'], '/')) !== false) {
    throw new RuntimeException('Synthetic FPM isolation check failed');
}
$pdo = new PDO($config['dsn'], $config['user'], $config['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
foreach ($config['foreign_queries'] as $query) {
    try {
        $pdo->query($query);
    } catch (PDOException $error) {
        if (!in_array($error->errorInfo[1] ?? null, [1044, 1142], true)) {
            throw new RuntimeException('Expected an actual SQL grant denial');
        }
        continue;
    }
    throw new RuntimeException('Synthetic FPM crossed its SQL boundary');
}
putenv('SC_FIXTURE_DSN=' . $config['dsn']);
putenv('SC_FIXTURE_USER=' . $config['user']);
putenv('SC_FIXTURE_PASSWORD=' . $config['password']);
header('X-Fixture-Sapi: ' . PHP_SAPI);
header('X-Fixture-Uid: ' . posix_geteuid());
require __DIR__ . '/router.php';
