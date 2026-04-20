<?php

declare(strict_types=1);

use Sitecritter\Bootstrap;
use Sitecritter\PlatformService;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
require_once dirname(__DIR__) . '/src/PlatformService.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

$db = Bootstrap::db();
$service = new PlatformService($db);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

$sendJson = static function (array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
};

$body = static function (): array {
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);

    return is_array($decoded) ? $decoded : [];
};

try {
    if ($method === 'GET' && $path === '/health') {
        $sendJson(['status' => 'ok']);
        exit;
    }

    if ($method === 'POST' && $path === '/api/register') {
        $in = $body();
        $result = $service->registerCustomer((string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''), (string) ($in['company_name'] ?? ''));
        $sendJson($result, 201);
        exit;
    }

    if ($method === 'POST' && $path === '/api/login') {
        $in = $body();
        $result = $service->login((string) ($in['email'] ?? ''), (string) ($in['password'] ?? ''));
        $sendJson($result);
        exit;
    }

    if ($method === 'POST' && $path === '/api/plans') {
        $in = $body();
        $result = $service->createPlan((string) ($in['code'] ?? ''), (string) ($in['name'] ?? ''), (int) ($in['monthly_price_cents'] ?? 0));
        $sendJson($result, 201);
        exit;
    }

    if ($method === 'POST' && $path === '/api/orders') {
        $in = $body();
        $result = $service->createOrder((int) ($in['customer_id'] ?? 0), (int) ($in['plan_id'] ?? 0), isset($in['domain']) ? (string) $in['domain'] : null);
        $sendJson($result, 201);
        exit;
    }

    if ($method === 'POST' && $path === '/api/jobs/run-next') {
        $result = $service->runNextJob();
        $sendJson($result);
        exit;
    }

    if ($method === 'GET' && $path === '/api/dashboard') {
        $sendJson($service->dashboard());
        exit;
    }

    if ($method === 'GET' && $path === '/') {
        $dashboard = $service->dashboard();
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Sitecritter Platform</title>
  <style>
    body{font-family:Arial,sans-serif;background:#f6f8fa;margin:0;padding:24px;color:#0f172a}
    h1{margin:0 0 16px}
    .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}
    .card{background:#fff;border-radius:8px;padding:14px;border:1px solid #e2e8f0}
    .label{font-size:13px;color:#475569}
    .value{font-size:22px;font-weight:700;margin-top:4px}
    .next{margin-top:16px;background:#0f172a;color:#fff;border-radius:8px;padding:12px}
  </style>
</head>
<body>
  <h1>Customer dashboard</h1>
  <div class="grid">
    <div class="card"><div class="label">Is my website live?</div><div class="value"><?= htmlspecialchars($dashboard['website_live'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="card"><div class="label">Is my domain connected?</div><div class="value"><?= htmlspecialchars($dashboard['domain_connected'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="card"><div class="label">Is SSL working?</div><div class="value"><?= htmlspecialchars($dashboard['ssl_working'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="card"><div class="label">Do I have unpaid invoices?</div><div class="value"><?= (int) $dashboard['unpaid_invoices'] ?></div></div>
    <div class="card"><div class="label">Are my business emails set up?</div><div class="value"><?= htmlspecialchars($dashboard['business_email_ready'], ENT_QUOTES, 'UTF-8') ?></div></div>
  </div>
  <div class="next"><strong>What should I do next?</strong> <?= htmlspecialchars($dashboard['next_step'], ENT_QUOTES, 'UTF-8') ?></div>
</body>
</html>
<?php
        exit;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
} catch (Throwable $e) {
    $sendJson(['error' => $e->getMessage()], 422);
}
