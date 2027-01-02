<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/src/Installer/InitialAdmin.php';
use App\Installer\InitialAdmin;
try {
    $mode = $argv[1] ?? '';
    if ($mode === 'hash') {
        // Password is read only from stdin, never command arguments/environment/files.
        echo InitialAdmin::hash(stream_get_contents(STDIN, 1024));
    } elseif ($mode === 'validate-email') {
        echo InitialAdmin::email(stream_get_contents(STDIN, 1024));
    } elseif ($mode === 'create') {
        $identity = InitialAdmin::identity(stream_get_contents(STDIN, 4096));
        $app = require dirname(__DIR__) . '/bootstrap/app.php';
        InitialAdmin::create($app->db()->pdo(), $identity);
        echo "Initial administrator created; no demo users were seeded.\n";
    } elseif ($mode === 'verify') {
        $app = require dirname(__DIR__) . '/bootstrap/app.php';
        InitialAdmin::verify($app->db()->pdo(), stream_get_contents(STDIN, 1024));
        echo "owner-confirmed\n";
    } else {
        throw new RuntimeException('Usage: install-initial-admin.php hash|validate-email|create|verify (input on stdin)');
    }
} catch (Throwable $error) {
    // Do not include DB exceptions/input in unattended logs.
    fwrite(STDERR, "Initial administrator operation failed; validate input or inspect private database state.\n");
    exit(1);
}
