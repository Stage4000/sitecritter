<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';

// Real layout and navigation policy; authentication and page content are fixtures.
$app = new class([
    'name' => 'Synthetic panel',
    'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
    'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
]) extends App\Application {
    public ?array $sidebarUser = null;
    public bool $sidebarSupport = false;
    public function auth(): App\Services\AuthService
    {
        return new class($this) extends App\Services\AuthService {
            public function __construct(private readonly App\Application $fixture) {}
            public function user(): ?array { return $this->fixture->sidebarUser; }
            public function inCustomerSupport(): bool { return $this->fixture->sidebarSupport; }
        };
    }
};
$app->db()->pdo()->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, is_active INTEGER);
    INSERT INTO users VALUES (1,1),(2,1),(7,1);
    CREATE TABLE platform_owner (singleton INTEGER PRIMARY KEY, user_id INTEGER);
    INSERT INTO platform_owner VALUES (1,1);
    CREATE TABLE platform_super_admin_grants (user_id INTEGER PRIMARY KEY);
    CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
    INSERT INTO roles VALUES (1,'admin'),(2,'customer');
    CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER);
    INSERT INTO user_roles VALUES (1,1),(2,1),(7,2);");
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
    $mode = $input['mode'] ?? 'customer';
    $_SESSION = ['_csrf_token' => 'synthetic-sidebar-token'];
    if ($mode === 'support') $_SESSION['customer_support_session'] = ['synthetic' => true];
    if ($mode === 'preview') $_SESSION['admin_customer_preview'] = ['synthetic' => true];
    $app->sidebarSupport = $mode === 'support';
    $app->sidebarUser = $mode === 'guest' ? null : [
        'id' => $mode === 'owner' ? 1 : ($mode === 'staff' ? 2 : 7),
        'name' => $input['name'] ?? 'Synthetic account',
        'roles' => in_array($mode, ['owner', 'staff'], true) ? ['admin'] : ['customer'],
    ];
    $_SERVER['REQUEST_URI'] = $input['path'] ?? '/dashboard';
    $content = '<div class="container"><h1>Navigation fixture</h1><p>Isolated synthetic content.</p><a href="#last-section">Last section</a><div style="height:1200px"></div><h2 id="last-section">Last section</h2></div>';
    if (($input['surface'] ?? '') === 'website') {
        $content = \App\View\SiteNavigationView::render(
            serviceId: 10, serviceType: 'website_hosting', authUser: $app->sidebarUser,
            workspaceSection: 'overview', canEdit: !empty($input['builder']),
            workspaceBuilderEditor: false, workspaceArticleIndex: false, workspaceForumEditor: false,
            workspaceProductsIndex: false, workspaceOfferIndex: false, workspaceHasSiteRecord: true, hasMessage: false
        ) . $content;
    } elseif (($input['surface'] ?? '') === 'dashboard') {
        parse_str((string) parse_url($input['path'] ?? '/dashboard', PHP_URL_QUERY), $invoiceQuery);
        $invoices = [];
        $showInvoiceFixture = !empty($input['invoiceFixture']);
        if ($showInvoiceFixture) {
            $detail = ['order_type' => 'initial', 'due_at' => '2026-04-25 00:00:00', 'total_amount' => '19.00', 'currency' => 'USD', 'paid_at' => null];
            $invoices = [
                ['id' => 6, 'status' => 'paid', 'due_at' => '2026-04-24 23:59:59', 'billed_service_id' => 11, 'billed_service_name' => 'Workshop mail', 'paid_at' => '2026-04-24 00:00:00'] + $detail,
                ['id' => 5, 'status' => 'overdue', 'billed_service_id' => 10, 'billed_service_name' => 'Workshop hosting'] + $detail,
                ['id' => 4, 'status' => 'waived'] + $detail,
                ['id' => 3, 'status' => 'unpaid', 'due_at' => '2026-04-26 00:00:00'] + $detail,
            ];
        }
        $services = [];
        if (!empty($input['websiteFixture'])) {
            $site = [
                'name' => 'Workshop', 'product_name' => 'Hosting', 'plan_name' => 'Website',
                'service_type' => 'website_hosting', 'billing_status' => 'paid', 'builder_enabled' => 0,
            ];
            $services = [
                ['id' => 10, 'status' => 'active', 'dashboard_domains' => ['workshop.example.test', 'studio.example.test']] + $site,
                ['id' => 13, 'status' => 'suspended', 'dashboard_domains' => ['archive.example.test']] + $site,
            ];
        }
        $guide = [];
        if (isset($input['websiteGuide'])) {
            $available = match ($input['websiteGuide']) {
                'both' => [['service_type' => 'website_hosting', 'builder_enabled' => 1], ['service_type' => 'website_hosting', 'builder_enabled' => 0]],
                'existing' => [['service_type' => 'website_hosting', 'builder_enabled' => 0]],
                'none', 'error' => [],
                default => throw new LogicException('Unknown synthetic website visibility case'),
            };
            $catalog = new class($available, $input['websiteGuide'] === 'error') extends App\Services\CatalogService {
                public function __construct(private readonly array $visible, private readonly bool $failed) {}
                public function listPlans(?int $customerId = null): array
                {
                    if ($this->failed) throw new PDOException('Synthetic optional catalog failure');
                    return $this->visible;
                }
            };
            $guide['websiteGuide'] = App\View\WebsitePlanGuide::forCustomer($catalog, 7);
        }
        $content = $app->view()->renderStandalone('customer/dashboard', $guide + [
            'invoiceFilterInput' => $invoiceQuery['invoice_status'] ?? null,
            'invoiceSearchInput' => $invoiceQuery['invoice_search'] ?? null,
            'invoiceDueFromInput' => $invoiceQuery['invoice_due_from'] ?? null,
            'invoiceServiceInput' => $invoiceQuery['invoice_service'] ?? null,
            'invoiceDueThroughInput' => $invoiceQuery['invoice_due_through'] ?? null,
            'serviceSearch' => \App\Services\DashboardServiceSearch::query($invoiceQuery['service_search'] ?? null),
            'websiteStatus' => $invoiceQuery['website_status'] ?? null,
            'services' => $services, 'invoices' => $invoices, 'subscriptions' => [], 'notifications' => [],
            'stripe_checkout_enabled' => $showInvoiceFixture,
        ]);
    } elseif (($input['surface'] ?? '') === 'catalog') {
        $content = $app->view()->renderStandalone('customer/catalog', [
            'plans' => [[
                'id' => 1, 'service_type' => 'website_hosting', 'product_name' => 'Synthetic hosting',
                'name' => 'Synthetic plan', 'price_monthly' => 10, 'storage_gb' => 1,
                'email_accounts' => 0, 'builder_enabled' => false,
            ]], 'email_parent_services' => [],
        ]);
    }
    $html = $app->view()->renderStandalone('layouts/app', [
        'app' => $app, 'authUser' => $app->sidebarUser, 'flashes' => [],
        'platformDisplayName' => $input['brand'] ?? 'SiteCritter',
        'staffSupportInbox' => !empty($input['staffInbox']),
        'content' => $content,
    ]);
    echo json_encode(['html' => $html], JSON_THROW_ON_ERROR) . "\n";
}
