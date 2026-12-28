<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';

// Read-only view scenarios. Navigation can locate a saved record but cannot
// change its state. Only the test process supplies a new synthetic snapshot.
$app = new class([
    'name' => 'SiteCritter', 'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
    'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
]) extends App\Application {
    public function auth(): App\Services\AuthService
    {
        return new class($this) extends App\Services\AuthService {
            public function user(): ?array { return ['id'=>7, 'customer_id'=>1, 'name'=>'Avery Lane', 'roles'=>['customer']]; }
            public function hasRole(string $role): bool { return $role === 'customer'; }
            public function inCustomerSupport(): bool { return false; }
        };
    }
};
$_SESSION = ['_csrf_token'=>'synthetic-order-token'];
$scenario = 'due';
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
    if (isset($input['scenario'])) {
        $scenario = $input['scenario'];
        echo "{}\n";
        continue;
    }
    $uri = $input['path'];
    $_SERVER['REQUEST_URI'] = $uri;
    $path = (string) parse_url($uri, PHP_URL_PATH);
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
    if (preg_match('~^/designs/([a-z-]+)/preview$~D', $path, $match)) {
        $html = $app->builder()->publicDesignPreview($match[1], $query['design_sections'] ?? null, $query['design_style'] ?? null);
        echo json_encode(['html'=>$html], JSON_THROW_ON_ERROR) . "\n";
        continue;
    }
    if ($path !== '/dashboard') {
        throw new RuntimeException('Only the dashboard and public samples are available in this fixture.');
    }
    [$status, $state] = match ($scenario) {
        'due', 'review', 'offline', 'long' => ['unpaid','awaiting_payment'],
        'evidence' => ['overdue','awaiting_payment'],
        'queued' => ['paid','queued'],
        'preparing' => ['paid','provisioning'],
        'hold' => ['paid','suspended'],
        'failed' => ['paid','failed'],
        'waived' => ['waived','queued'],
        'active', 'recorded-hold', 'existing', 'custom', 'email' => ['paid','active'],
    };
    $name = $scenario === 'long' ? 'Studio <img> & ' . str_repeat('Bluebell', 14)
        : ($scenario === 'email' ? 'Team email' : 'Studio web · Studio plan');
    $service = [
        'id'=>15, 'name'=>$name, 'status'=>$state, 'billing_status'=>$status,
        'suspension_reason'=>$scenario === 'recorded-hold' ? 'PRIVATE_HOLD_REASON' : null,
        'service_type'=>$scenario === 'email' ? 'email_service' : 'website_hosting',
        'product_name'=>'Studio web', 'plan_name'=>'Studio plan', 'builder_enabled'=>1,
        'website'=>$state === 'active' ? [
            'id'=>21, 'service_id'=>15, 'builder_enrolled'=>(int) in_array($scenario, ['active', 'existing', 'recorded-hold'], true),
            'publish_status'=>'draft', 'published_at'=>null, 'import_jobs'=>[],
            'pages'=>$scenario === 'existing' ? [['id'=>1, 'title'=>'A saved page', 'slug'=>'saved']] : [],
        ] : null,
    ];
    $invoice = [
        'id'=>204, 'order_type'=>'initial', 'status'=>$status, 'billed_service_id'=>15,
        'billed_service_name'=>$name, 'billed_service_status'=>$state, 'currency'=>'USD',
        'total_amount'=>'12.00', 'due_at'=>'2026-12-21 16:00:00', 'saved_payment'=>(int) ($scenario === 'evidence'),
        'paid_at'=>$status === 'paid' ? '2026-12-20 10:24:00' : null,
    ];
    $data = [
        'app'=>$app, 'authUser'=>$app->auth()->user(), 'flashes'=>[],
        'services'=>[$service], 'subscriptions'=>[], 'notifications'=>[],
        'stripe_checkout_enabled'=>$scenario !== 'offline', 'checkoutReview'=>$scenario === 'review' ? [204=>true] : [],
        'invoices'=>[$invoice, ['id'=>205, 'order_type'=>'renewal', 'status'=>'unpaid', 'paid_at'=>null,
            'total_amount'=>'38.00', 'saved_payment'=>0] + $invoice],
        'invoiceSearchInput'=>$query['invoice_search'] ?? null, 'invoiceFilterInput'=>$query['invoice_status'] ?? null,
        'websiteStatus'=>$query['website_status'] ?? null,
        'invoiceHistoryPageInput'=>$query['invoice_history_page'] ?? null,
        'checkoutReturn'=>array_intersect_key($query, ['checkout_invoice'=>true,'payment'=>true]),
    ];
    $content = $app->view()->renderStandalone('customer/dashboard', $data);
    $html = $app->view()->renderStandalone('layouts/app', $data + ['content'=>$content, 'platformDisplayName'=>'SiteCritter']);
    echo json_encode(['html'=>$html], JSON_THROW_ON_ERROR) . "\n";
}
