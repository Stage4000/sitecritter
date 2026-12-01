<?php

declare(strict_types=1);

use App\Services\IndustryStarterCatalog;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$arguments = $argv ?? [];
$mode = $arguments[1] ?? '--preview';
if (!in_array($mode, ['--preview', '--apply-dev'], true) || count($arguments) > 2) {
    fwrite(STDERR, "Usage: php bin/install-industry-starters.php [--preview|--apply-dev]\n");
    exit(2);
}

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$definitions = IndustryStarterCatalog::definitions();
if ($mode === '--preview') {
    foreach ($definitions as $template) {
        echo $template['name'], ' (', $template['category'], ')', PHP_EOL;
    }
    exit(0);
}

$dsn = (string) $app->config('db.dsn');
if ($app->config('url') !== 'https://test.sitecritter.com'
    || !preg_match('/(?:^mysql:|;)host=(?:127[.]0[.]0[.]1|localhost)(?:;|$)/', $dsn)) {
    fwrite(STDERR, "This starter install is scoped to the sc-dev test site and a loopback database.\n");
    exit(2);
}

try {
    $pdo = $app->db()->pdo();
    $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($database !== 'sitecritter') {
        throw new RuntimeException('Unexpected sc-dev database.');
    }
    $lock = 'sitecritter_dev_industry_starters';
    $statement = $pdo->prepare('SELECT GET_LOCK(:lock, 5)');
    $statement->execute(['lock' => $lock]);
    if ((int) $statement->fetchColumn() !== 1) {
        throw new RuntimeException('The starter install is already in progress.');
    }
    try {
        $engines = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
          WHERE TABLE_SCHEMA = DATABASE() AND UPPER(ENGINE) = 'INNODB'
          AND TABLE_NAME IN ('templates','template_pages','audit_logs')");
        if ((int) $engines->fetchColumn() !== 3) {
            throw new RuntimeException('Starter installation requires transactional tables.');
        }
        $find = $pdo->prepare('SELECT id FROM templates WHERE name = :name LIMIT 1');
        foreach ($definitions as $template) {
            $find->execute(['name' => $template['name']]);
            if ($find->fetchColumn()) {
                echo 'Existing, not overwritten: ', $template['name'], PHP_EOL;
                continue;
            }
            $id = $app->templates()->createTemplate($template, null);
            echo 'Installed template ', $id, ': ', $template['name'], PHP_EOL;
        }
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(:lock)');
        $release->execute(['lock' => $lock]);
    }
} catch (Throwable) {
    fwrite(STDERR, "Starter install could not be confirmed. Check existing templates before retrying.\n");
    exit(1);
}
