<?php
declare(strict_types=1);

use App\Services\StatisticsDailyImport;

// Local operator entry point only. The production web routes and scheduler do not call it.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(64);
}
if (getenv('SITECRITTER_PRIVATE_STATISTICS_IMPORT') !== '1') {
    fwrite(STDERR, "Private statistics import is disabled.\n");
    exit(78);
}
$args = $argv ?? [];
$mode = $args[1] ?? '--preview';
$digest = null;
if ($mode === '--apply' && count($args) === 3
    && preg_match('/^--reviewed-sha256=([a-f0-9]{64})$/D', $args[2], $match) === 1) {
    $digest = $match[1];
} elseif ($mode !== '--preview' || count($args) > 2) {
    fwrite(STDERR, "Supply one aggregate JSON batch on stdin; use --preview or --apply --reviewed-sha256=VALUE.\n");
    exit(64);
}
$dsn = getenv('SITECRITTER_PILOT_STATISTICS_DSN');
$user = getenv('SITECRITTER_PILOT_STATISTICS_DB_USER');
$password = getenv('SITECRITTER_PILOT_STATISTICS_DB_PASSWORD');
$service = filter_var(getenv('STATISTICS_PILOT_SERVICE'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$zone = getenv('STATISTICS_PILOT_TIMEZONE');
if (!is_string($dsn) || preg_match('~\Amysql:unix_socket=/[a-zA-Z0-9_./-]+;dbname=[a-zA-Z0-9_]+;charset=utf8mb4\z~D', $dsn) !== 1
    || !is_string($user) || $user === '' || strtolower($user) === 'root' || $service === false || !is_string($zone)) {
    fwrite(STDERR, "Use a dedicated local pilot database account and a pinned service and timezone.\n");
    exit(78);
}
try {
    require_once dirname(__DIR__) . '/src/Services/StatisticsPeriod.php';
    require_once dirname(__DIR__) . '/src/Support/UniqueJsonObjectKeys.php';
    require_once dirname(__DIR__) . '/src/Services/StatisticsDailyImport.php';
    $json = stream_get_contents(STDIN, StatisticsDailyImport::MAX_BYTES + 1);
    if (!is_string($json) || strlen($json) > StatisticsDailyImport::MAX_BYTES) {
        throw new DomainException('The input batch is too large or could not be read.');
    }
    $pdo = new PDO($dsn, $user, is_string($password) ? $password : '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $result = StatisticsDailyImport::process($pdo, $json, $service, $zone, new DateTimeImmutable('now'), $digest);
    fwrite(STDOUT, json_encode(['mode' => substr($mode, 2)] + $result, JSON_THROW_ON_ERROR) . "\n");
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(65);
} catch (JsonException) {
    fwrite(STDERR, "The aggregate batch is not valid JSON.\n");
    exit(65);
} catch (Throwable) {
    fwrite(STDERR, "The statistics import could not finish; verify saved state before retrying.\n");
    exit(75);
}
