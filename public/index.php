<?php

declare(strict_types=1);

use Sitecritter\Bootstrap;
use Sitecritter\PlatformService;

require_once dirname(__DIR__) . '/src/Bootstrap.php';
require_once dirname(__DIR__) . '/src/PlatformService.php';

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");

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

$queryInt = static function (string $key): ?int {
    if (!isset($_GET[$key])) {
        return null;
    }

    $value = filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT);
    if ($value === false || $value === null) {
        throw new RuntimeException(sprintf('Invalid integer query parameter: %s', $key));
    }

    return (int) $value;
};

$requireAuth = static function () use ($sendJson): array {
    $userId = $_SESSION['user_id'] ?? null;
    if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
        $sendJson(['error' => 'Authentication required.'], 401);
        exit;
    }

    return [
        'user_id' => (int) $userId,
        'role' => (string) ($_SESSION['role'] ?? ''),
        'customer_id' => isset($_SESSION['customer_id']) ? (int) $_SESSION['customer_id'] : 0,
    ];
};

$requireRole = static function (string $requiredRole) use ($sendJson, $requireAuth): array {
    $auth = $requireAuth();
    if ($auth['role'] !== $requiredRole) {
        $sendJson(['error' => 'Forbidden.'], 403);
        exit;
    }

    return $auth;
};

$resolveCustomerId = static function (array $auth, ?int $requestedCustomerId = null): int {
    if (($auth['role'] ?? '') === 'admin') {
        $resolved = (int) ($requestedCustomerId ?? $auth['customer_id'] ?? 0);
        if ($resolved <= 0) {
            throw new RuntimeException('Customer ID is required.');
        }
        return $resolved;
    }

    $resolved = (int) ($auth['customer_id'] ?? 0);
    if ($resolved <= 0) {
        throw new RuntimeException('Customer ID is required.');
    }

    return $resolved;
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
        $_SESSION['user_id'] = (int) $result['user_id'];
        $_SESSION['role'] = (string) $result['role'];
        $_SESSION['customer_id'] = (int) ($result['customer_id'] ?? 0);
        $sendJson($result);
        exit;
    }

    if ($method === 'POST' && $path === '/api/logout') {
        $_SESSION = [];
        session_destroy();
        $sendJson(['status' => 'logged_out']);
        exit;
    }

    if ($method === 'POST' && $path === '/api/plans') {
        $requireRole('admin');
        $in = $body();
        $result = $service->createPlan((string) ($in['code'] ?? ''), (string) ($in['name'] ?? ''), (int) ($in['monthly_price_cents'] ?? 0));
        $sendJson($result, 201);
        exit;
    }

    if ($method === 'POST' && $path === '/api/orders') {
        $auth = $requireAuth();
        $in = $body();
        $customerId = $auth['role'] === 'admin' ? (int) ($in['customer_id'] ?? 0) : $auth['customer_id'];
        $result = $service->createOrder($customerId, (int) ($in['plan_id'] ?? 0), isset($in['domain']) ? (string) $in['domain'] : null);
        $sendJson($result, 201);
        exit;
    }

    if ($method === 'GET' && $path === '/api/invoices') {
        $auth = $requireAuth();
        $customerId = $resolveCustomerId($auth, $queryInt('customer_id'));
        $sendJson(['invoices' => $service->listInvoices($customerId)]);
        exit;
    }

    if ($method === 'POST' && $path === '/api/invoices/pay') {
        $auth = $requireAuth();
        $in = $body();
        $customerId = $resolveCustomerId($auth, isset($in['customer_id']) ? (int) $in['customer_id'] : null);
        $sendJson($service->payInvoice($customerId, (int) ($in['invoice_id'] ?? 0)));
        exit;
    }

    if ($method === 'POST' && $path === '/api/jobs/run-next') {
        $requireRole('admin');
        $result = $service->runNextJob();
        $sendJson($result);
        exit;
    }

    if ($method === 'GET' && $path === '/api/dashboard') {
        $auth = $requireAuth();
        $sendJson($service->dashboard($auth['customer_id']));
        exit;
    }

    if ($method === 'GET' && $path === '/api/admin/jobs') {
        $requireRole('admin');
        $sendJson(['jobs' => $service->adminQueueJobs()]);
        exit;
    }

    if ($method === 'GET' && $path === '/login') {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Login</title></head><body><h1>Login required</h1><p>Use <code>POST /api/login</code> to authenticate.</p></body></html>';
        exit;
    }

    if ($method === 'GET' && $path === '/') {
        $auth = $requireAuth();
        if ($auth['customer_id'] <= 0) {
            header('Location: /login', true, 302);
            exit;
        }
        $dashboard = $service->dashboard($auth['customer_id']);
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
    .hint{margin-top:6px;font-size:13px;color:#334155;line-height:1.35}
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
    <div class="card">
      <div class="label">Billing status</div>
      <div class="value"><?= htmlspecialchars($dashboard['billing_status'], ENT_QUOTES, 'UTF-8') ?></div>
      <div class="hint"><?= htmlspecialchars($dashboard['billing_message'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="card"><div class="label">Are my business emails set up?</div><div class="value"><?= htmlspecialchars($dashboard['business_email_ready'], ENT_QUOTES, 'UTF-8') ?></div></div>
    <div class="card">
      <div class="label">Provisioning status</div>
      <div class="value"><?= htmlspecialchars($dashboard['provisioning_status'], ENT_QUOTES, 'UTF-8') ?></div>
      <div class="hint"><?= htmlspecialchars($dashboard['provisioning_eta'], ENT_QUOTES, 'UTF-8') ?></div>
      <div class="hint"><?= htmlspecialchars($dashboard['provisioning_message'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  </div>
  <div class="next"><strong>What should I do next?</strong> <?= htmlspecialchars($dashboard['next_step'], ENT_QUOTES, 'UTF-8') ?></div>
</body>
</html>
<?php
        exit;
    }

    if ($method === 'GET' && $path === '/admin/queue') {
        $requireRole('admin');
        $jobs = $service->adminQueueJobs();
        header('Content-Type: text/html; charset=utf-8');
        ?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Admin Queue</title>
  <style>
    body{font-family:Arial,sans-serif;background:#f8fafc;margin:0;padding:24px;color:#0f172a}
    h1{margin:0 0 16px}
    table{width:100%;border-collapse:collapse;background:#fff;border:1px solid #e2e8f0}
    th,td{padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:left;font-size:14px;vertical-align:top}
    th{background:#f1f5f9}
    .error{color:#b91c1c}
  </style>
</head>
<body>
  <h1>Provisioning queue</h1>
  <table>
    <thead>
      <tr><th>ID</th><th>Type</th><th>Status</th><th>Attempts</th><th>Payload</th><th>Last error</th></tr>
    </thead>
    <tbody>
      <?php foreach ($jobs as $job): ?>
      <tr>
        <td><?= (int) $job['id'] ?></td>
        <td><?= htmlspecialchars((string) $job['type'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= htmlspecialchars((string) $job['status'], ENT_QUOTES, 'UTF-8') ?></td>
        <td><?= (int) $job['attempts'] ?></td>
        <td><pre><?= htmlspecialchars(json_encode($job['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?></pre></td>
        <td class="error"><?= htmlspecialchars((string) ($job['last_error'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</body>
</html>
<?php
        exit;
    }

    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
} catch (Throwable $e) {
    error_log('Sitecritter request error: ' . $e->getMessage());
    $sendJson(['error' => 'Request could not be processed.'], 422);
}
