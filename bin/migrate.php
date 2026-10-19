<?php

declare(strict_types=1);

session_start();

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$pdo = $app->db()->pdo();

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        migration VARCHAR(255) NOT NULL UNIQUE,
        applied_at DATETIME NOT NULL
    )'
);

$existing = $pdo->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
$applied = array_fill_keys($existing, true);

$files = glob($app->config('paths.migrations') . '/*.sql') ?: [];
sort($files);

foreach ($files as $file) {
    $name = basename($file);

    if (isset($applied[$name])) {
        continue;
    }

    $sql = file_get_contents($file);

    if ($sql === false) {
        throw new RuntimeException('Unable to read migration file: ' . $name);
    }

    try {
        // MySQL/MariaDB DDL implicitly commits. A migration file is not atomic.
        $pdo->exec($sql);
        $statement = $pdo->prepare('INSERT INTO migrations (migration, applied_at) VALUES (:migration, NOW())');
        $statement->execute(['migration' => $name]);
        echo 'Applied migration: ' . $name . PHP_EOL;
    } catch (Throwable $throwable) {
        fwrite(STDERR, 'Migration failed: ' . $name . PHP_EOL
            . 'Schema or data changes may already be applied; no rollback was performed. '
            . 'Inspect and repair the database before retrying.' . PHP_EOL
            . $throwable->getMessage() . PHP_EOL);
        exit(1);
    }
}

echo 'Migrations complete.' . PHP_EOL;
