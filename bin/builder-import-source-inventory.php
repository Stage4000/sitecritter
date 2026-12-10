<?php

declare(strict_types=1);

use App\Services\BuilderImportSourceInventory;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_IMPORT_SOURCE_INVENTORY') !== '1') {
    fwrite(STDERR, "Private import source inventory is disabled.\n");
    exit(78);
}
if (count($argv ?? []) !== 3) {
    fwrite(STDERR, "Usage: builder-import-source-inventory.php CUSTOMER_ID SERVICE_ID\n");
    exit(64);
}
$id = static fn (string $value): int|false => preg_match('/\A[1-9][0-9]*\z/', $value) === 1
    ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$customer = $id($argv[1]);
$service = $id($argv[2]);
if ($customer === false || $service === false) {
    fwrite(STDERR, "Supply exact positive customer and service identifiers.\n");
    exit(64);
}
$dsn = getenv('SITECRITTER_IMPORT_INVENTORY_DSN');
$user = getenv('SITECRITTER_IMPORT_INVENTORY_DB_USER');
$password = getenv('SITECRITTER_IMPORT_INVENTORY_DB_PASSWORD');
$root = getenv('SITECRITTER_IMPORT_INVENTORY_ROOT');
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~', $dsn) !== 1
    || !is_string($user) || trim($user) === '' || strtolower(trim($user)) === 'root'
    || !is_string($root) || !str_starts_with($root, '/') || $root === '/') {
    fwrite(STDERR, "Use the configured import directory and a dedicated read-only local database account.\n");
    exit(78);
}
try {
    require_once dirname(__DIR__) . '/src/Services/BuilderImportSourceInventory.php';
    $pdo = new PDO($dsn, $user, is_string($password) ? $password : '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $result = BuilderImportSourceInventory::inspect($pdo, $customer, $service, $root);
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR) . "\n");
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(78);
} catch (Throwable) {
    fwrite(STDERR, "Import source inventory is unavailable. Nothing was changed.\n");
    exit(75);
}
