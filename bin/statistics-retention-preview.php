<?php
declare(strict_types=1);

use App\Services\StatisticsRetentionPreview;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_STATISTICS_RETENTION_PREVIEW') !== '1') {
    fwrite(STDERR, "Private statistics retention preview is disabled.\n");
    exit(78);
}
$args = $_SERVER['argv'] ?? [];
$argumentCount = count($args);
if ($argumentCount < 4 || $argumentCount > 5 || ($argumentCount === 5 && $args[4] !== '--include-page-breakdown')) {
    fwrite(STDERR, "Usage: statistics-retention-preview.php YYYY-MM-DD CUSTOMER_ID WEBSITE_ID_OR_ZERO [--include-page-breakdown]\n");
    exit(64);
}
$includePages = $argumentCount === 5;
$customer = filter_var($args[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$website = filter_var($args[3], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
if ($customer === false || $website === false) {
    fwrite(STDERR, "Supply a positive customer ID and a website ID (zero for a custom site without a Builder row).\n");
    exit(64);
}
$dsn = getenv('SITECRITTER_PILOT_STATISTICS_DSN');
$user = getenv('SITECRITTER_PILOT_STATISTICS_PREVIEW_DB_USER');
$password = getenv('SITECRITTER_PILOT_STATISTICS_PREVIEW_DB_PASSWORD');
$service = filter_var(getenv('STATISTICS_PILOT_SERVICE'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$zone = getenv('STATISTICS_PILOT_TIMEZONE');
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~D', $dsn) !== 1
    || !is_string($user) || $user === '' || strtolower($user) === 'root' || $service === false || !is_string($zone)) {
    fwrite(STDERR, "Use a dedicated read-only local database account and a pinned service and timezone.\n");
    exit(78);
}
try {
    require_once dirname(__DIR__) . '/src/Services/StatisticsPeriod.php';
    require_once dirname(__DIR__) . '/src/Services/StatisticsRetentionPreview.php';
    $pdo = new PDO($dsn, $user, is_string($password) ? $password : '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $result = StatisticsRetentionPreview::inspect($pdo, $service, $customer, $website, $zone, $args[1], new DateTimeImmutable('now'), $includePages);
    fwrite(STDOUT, json_encode(['mode' => 'preview_only'] + $result, JSON_THROW_ON_ERROR) . "\n");
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(65);
} catch (Throwable) {
    fwrite(STDERR, "Statistics retention preview could not read the saved inventory.\n");
    exit(75);
}
