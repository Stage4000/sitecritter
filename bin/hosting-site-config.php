<?php
declare(strict_types=1);

use App\Hosting\ApacheSiteConfig;
use App\Hosting\RuntimeTarget;

$arguments = $argv ?? [];
if (PHP_SAPI !== 'cli' || count($arguments) !== 3) {
    fwrite(STDERR, "Usage: php bin/hosting-site-config.php SERVICE_ID CUSTOMER_ID\n"); exit(64);
}
$ids = [];
foreach (array_slice($arguments, 1) as $argument) {
    if (preg_match('/\A[1-9][0-9]*\z/D', $argument) !== 1
        || filter_var($argument, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
        fwrite(STDERR, "A valid service and customer identity are required.\n"); exit(64);
    }
    $ids[] = (int) $argument;
}
try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $service = $app->services()->forCustomer($ids[1], $ids[0]);
    if (!$service) { throw new RuntimeException('Service binding not found.'); }
    $target = RuntimeTarget::fromService($service, (string) $app->config('paths.sites'), $service['website'] ?? null);
    $host = parse_url((string) $app->config('url'), PHP_URL_HOST);
    if (!is_string($host)) { throw new RuntimeException('Control-plane hostname is required.'); }
    $state = $service['status'] === 'active' && empty($service['parent_hold_service_id']) ? 'active' : 'suspended';
    $domains = $app->db()->pdo()->query('SELECT service_id, customer_id, domain_name, is_primary, status FROM domains ORDER BY id LIMIT 10001')->fetchAll(PDO::FETCH_ASSOC);
    fwrite(STDOUT, (new ApacheSiteConfig())->renderPreview($target, $domains, $host, $state));
} catch (Throwable) {
    fwrite(STDERR, "Unable to render site configuration; verify trusted service domain and path bindings.\n"); exit(1);
}
