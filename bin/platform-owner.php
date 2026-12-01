<?php

declare(strict_types=1);

use App\Installer\InitialAdmin;
use App\Services\PlatformSuperAdmin;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$arguments = $argv ?? [];
try {
    // Explicit expected identity is required. Use stdin for the sign-in address.
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $mode = $arguments[1] ?? '';
    if ($mode === 'inspect' && count($arguments) === 2) {
        echo json_encode(PlatformSuperAdmin::firstAccountStatus($app->db()->pdo()), JSON_THROW_ON_ERROR) . PHP_EOL;
        exit;
    }
    $id = PlatformSuperAdmin::id($arguments[2] ?? null);
    if (!in_array($mode, ['check', 'adopt'], true) || $id === null || count($arguments) !== 3) {
        throw new RuntimeException('Usage: platform-owner.php inspect OR check|adopt EXPECTED_USER_ID (verified sign-in email on stdin).');
    }
    $email = InitialAdmin::email(stream_get_contents(STDIN, 1024));
    $pdo = $app->db()->pdo();
    $pdo->beginTransaction();
    try {
        $bound = PlatformSuperAdmin::ownerId($pdo, true);
        PlatformSuperAdmin::bindFirstActiveAdmin($pdo, $id, $email, $mode === 'adopt');
        if (!$pdo->commit()) { throw new RuntimeException('Owner binding commit not confirmed.'); }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $error;
    }
    echo $mode === 'adopt' || $bound !== null ? "Expected owner is bound.\n" : "Eligible first administrator verified; no changes made.\n";
} catch (Throwable) {
    fwrite(STDERR, "Owner operation stopped; verify the expected first active admin and migration. No replacement is permitted.\n");
    exit(1);
}
