<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';

// Production views, layout and onboarding rules; synthetic owned read-only data.
$maintenance = match ($argv[1] ?? '') {
    'upcoming'=>[3600, 7200], 'active'=>[-3600, 3600], 'expired'=>[-7200, -3600],
    default=>null,
};
$clock = time();
$notice = $maintenance === null ? [] : [
    'starts_at'=>gmdate('Y-m-d\\TH:i:s\\Z',$clock+$maintenance[0]),
    'ends_at'=>gmdate('Y-m-d\\TH:i:s\\Z',$clock+$maintenance[1]),
];
$app = new class(['name' => 'SiteCritter', 'panel_maintenance'=>$notice,'paths' => ['views' => dirname(__DIR__, 2) . '/views'],
    'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]]]) extends App\Application {
    public function auth(): App\Services\AuthService {
        return new class($this) extends App\Services\AuthService {
            public function __construct(App\Application $app) { parent::__construct($app); }
            public function user(): ?array { return ['id' => 7, 'customer_id' => 1, 'name' => 'Synthetic Owner', 'roles' => ['customer']]; }
            public function refreshUser(): ?array { return $this->user(); }
            public function hasRole(string $role): bool { return $role === 'customer'; }
            public function inCustomerSupport(): bool { return false; }
        };
    }
};
$_SESSION = ['_csrf_token' => 'synthetic-navigation-token'];
$invoiceRouter = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
$app->db()->pdo()->exec("CREATE TABLE orders(id INTEGER PRIMARY KEY,customer_id INTEGER,order_type TEXT,status TEXT,paid_at TEXT,currency TEXT,total_amount TEXT);
    CREATE TABLE invoices(id INTEGER PRIMARY KEY,customer_id INTEGER,order_id INTEGER,status TEXT,total_amount TEXT,currency TEXT,due_at TEXT,paid_at TEXT);
    CREATE TABLE invoice_items(id INTEGER PRIMARY KEY,invoice_id INTEGER,description TEXT,amount TEXT);
    CREATE TABLE order_items(id INTEGER PRIMARY KEY,order_id INTEGER,service_id INTEGER,quantity INTEGER,unit_amount TEXT,total_amount TEXT);
    CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,status TEXT,billing_status TEXT,service_type TEXT);
    CREATE TABLE subscriptions(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,last_invoice_id INTEGER);
    CREATE TABLE raw_hosting_invoice_coverage(id INTEGER PRIMARY KEY,subscription_id INTEGER,invoice_id INTEGER,
        period_kind TEXT,starts_at_utc TEXT,ends_at_utc TEXT,amount_cents INTEGER,currency TEXT);
    CREATE TABLE service_events(service_id INTEGER,event_type TEXT);
    CREATE TABLE payments(invoice_id INTEGER,gateway TEXT,paid_at TEXT,amount NUMERIC);
    INSERT INTO orders VALUES(99,1,'initial','unpaid',NULL,'USD','19.00'),(100,1,'renewal','paid','2026-12-08','USD','9.00'),
        (101,1,'renewal','paid','2026-11-30','USD','6.46'),(125,1,'renewal','paid','2026-12-01','USD','12.50'),
        (132,1,'renewal','pending',NULL,'USD','12.50');
    INSERT INTO order_items VALUES(1,100,11,1,'9.00','9.00'),(2,101,10,1,'6.46','6.46'),
        (3,125,10,1,'12.50','12.50'),(4,132,10,1,'12.50','12.50');
    INSERT INTO services VALUES(11,1,'reactivating','current','email_service'),(10,1,'active','paid','website_hosting');
    INSERT INTO subscriptions VALUES(1,1,11,131),(2,1,10,125);
    INSERT INTO service_events VALUES(10,'raw_hosting_prepaid');
    INSERT INTO payments VALUES(101,'stripe','2026-11-30',6.46),(125,'stripe','2026-12-01',12.50);
    INSERT INTO raw_hosting_invoice_coverage VALUES
        (1,2,101,'bridge','2026-11-30 12:00:00','2026-12-01 00:00:00',646,'USD'),
        (2,2,125,'monthly','2026-12-01 00:00:00','2027-01-01 00:00:00',1250,'USD');
    INSERT INTO invoices VALUES(130,1,99,'unpaid','19.00','USD','2026-12-10',NULL),
        (131,1,100,'paid','9.00','USD','2026-12-10','2026-12-08'),
        (101,1,101,'paid','6.46','USD','2026-11-30','2026-11-30'),
        (125,1,125,'paid','12.50','USD','2026-12-01','2026-12-01'),
        (132,1,132,'overdue','12.50','USD','2026-12-10',NULL);
    INSERT INTO invoice_items VALUES(1,130,'Website hosting <North>','10.00'),(2,130,'Business email (2 inboxes)','9.00');");

// Keep the routed invoice fixture's services schema aligned with the saved hold projection.
$app->db()->pdo()->exec("ALTER TABLE services ADD COLUMN parent_hold_service_id INTEGER;
    ALTER TABLE services ADD COLUMN suspension_reason TEXT;");

$app->db()->pdo()->exec("ALTER TABLE services ADD COLUMN name TEXT;
    ALTER TABLE services ADD COLUMN plan_id INTEGER DEFAULT 1;
    UPDATE services SET name = 'First website' WHERE id = 10;
    CREATE TABLE plans(id INTEGER PRIMARY KEY, builder_enabled INTEGER);
    CREATE TABLE websites(id INTEGER PRIMARY KEY,service_id INTEGER,name TEXT,builder_enrolled INTEGER);
    CREATE TABLE domains(id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,domain_name TEXT,is_primary INTEGER);
    INSERT INTO plans VALUES(1,1),(2,0);
    INSERT INTO services(id,customer_id,name,status,service_type,parent_hold_service_id,plan_id) VALUES
        (13,1,'Harbor Studio','active','website_hosting',NULL,1),
        (14,1,'Coffee & Co.','active','website_hosting',99,1),
        (22,1,'Fieldwork','active','website_hosting',NULL,1),
        (23,1,'The Coast House','active','website_hosting',NULL,2),
        (24,1,'Spring Workshop','awaiting_payment','website_hosting',NULL,1),
        (25,2,'Private neighboring site','active','website_hosting',NULL,1);
    INSERT INTO websites VALUES(1,13,'Harbor Studio',1),(2,14,'Coffee & Co.',1),(3,22,'Fieldwork',1),
        (4,23,'The Coast House',0),(5,25,'Private neighboring site',1);
    INSERT INTO domains VALUES(1,1,10,'first.example.invalid',1),(2,1,13,'harbor.example.invalid',1),
        (3,1,22,'fieldwork.example.invalid',1),(4,1,23,'coast.example.invalid',1),
        (5,2,22,'other-owner.example.invalid',1);");

$domain = ['id' => 21, 'is_primary' => 1, 'domain_name' => 'first.example.invalid', 'status' => 'pending_dns',
    'dns_target' => '192.0.2.10', 'delegation_checked_at' => '2026-12-01 15:25:00', 'delegation_error' => 'Expected nameservers: ns1.example.invalid. Observed: ns1.old.example.invalid.',
    'registrar_provider' => null, 'registrar_status' => null, 'expires_at' => null,
    'registrar_last_error' => 'Synthetic registrar provider failure: /private/registrar/provider-state.log'];
$website = ['id' => 10, 'customer_id' => 1, 'product_name' => 'Website Hosting', 'plan_name' => 'Custom website',
    'name' => 'First website', 'service_type' => 'website_hosting', 'status' => 'runtime_ready', 'billing_status' => 'paid',
    'storage_gb' => 5, 'email_accounts' => 0, 'builder_enabled' => 0, 'website' => null,
    'suspension_reason' => null, 'suspended_at' => null, 'parent_service' => null,
    'mail_settings' => ['hostname' => 'mail.example.invalid', 'imap_port' => 993, 'pop_port' => 995, 'smtp_port' => 465, 'security' => 'SSL/TLS'],
    'domains' => [$domain], 'dashboard_domains' => [$domain['domain_name']]];
foreach (['backups', 'backup_restores', 'events', 'dns_records', 'certificates', 'child_services', 'mailboxes', 'mail_forwarders', 'dns_nameservers', 'provisioning_steps'] as $key) { $website[$key] = []; }
$website['dns_nameservers'] = ['ns1.example.invalid', 'ns2.example.invalid'];
$website['dns_records'] = [
    ['zone_name' => 'first.example.invalid', 'type' => 'TXT', 'host' => 'selector._domainkey',
        'value' => 'v=DKIM1;  p=' . str_repeat('a', 210) . '<fixture>', 'ttl' => 3600, 'priority' => null],
    ['zone_name' => 'first.example.invalid', 'type' => 'MX', 'host' => '@', 'value' => 'mail.example.invalid',
        'ttl' => 600, 'priority' => 0],
];
$website['certificates'] = [['id' => 41, 'domain_id' => 21, 'common_name' => 'first.example.invalid',
    'status' => 'failed', 'provider' => 'synthetic', 'issued_at' => null, 'expires_at' => null,
    'last_error' => 'Synthetic certificate provider failure: /private/acme/backend-state.log']];
$email = array_merge($website, ['id' => 11, 'name' => 'First email service', 'service_type' => 'email_service',
    'product_name' => 'Business Email', 'plan_name' => 'Two inboxes', 'status' => 'active', 'email_accounts' => 2,
    'parent_service_id' => 10, 'parent_service' => $website]);
unset($email['dashboard_domains']);
foreach ([31 => 'info@first.example.invalid', 32 => 'billing@first.example.invalid'] as $id => $address) {
    $email['mailboxes'][] = ['id' => $id, 'service_id' => 11, 'email_address' => $address, 'display_name' => 'Synthetic <Owner>',
        'status' => $id === 31 ? 'active' : 'suspended', 'quota_mb' => 1024, 'provisioned_at' => '2026-12-01 08:00:00',
        'mailbox_path' => '/private/mail/fixture-' . $id, 'service_hold' => 0,
        'last_error' => $id === 31 ? 'Synthetic mailbox provider failure: /private/mail/diagnostic.log' : null, 'responder_enabled' => 0, 'responder_subject' => '', 'responder_message' => ''];
}
$website['child_services'] = [$email, array_replace($email, ['id' => 91, 'customer_id' => 2, 'name' => 'Foreign mail']),
    array_replace($email, ['id' => 92, 'parent_service_id' => 20, 'name' => 'Other website mail'])];
$services = [$website, $email];
foreach ($services as &$item) { $item['onboarding'] = (new App\Services\OnboardingService())->serviceChecklist($item); }
unset($item);
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
    $uri = $input['path'];
    $path = parse_url($uri, PHP_URL_PATH);
    $accountPath = in_array($path, ['/account', '/account/review'], true);
    if ($accountPath) {
        require_once __DIR__ . '/account-review-fixture.php';
    }
    if ($accountPath || $path === '/websites' || preg_match('#^/services/[0-9]+/switch-website$#D', $path)) {
        $_SERVER['REQUEST_URI'] = $uri;
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $directoryQuery);
        $response = $invoiceRouter->dispatch(new App\Http\Request('GET', $path, $directoryQuery, [], '', []), $app);
        $html = (new ReflectionProperty(App\Http\Response::class, 'body'))->getValue($response);
        echo json_encode(['html' => $html], JSON_THROW_ON_ERROR) . "\n";
        fflush(STDOUT);
        continue;
    }
    if (in_array($path, ['/billing/invoices/101','/billing/invoices/125','/billing/invoices/126','/billing/invoices/130','/billing/invoices/131','/billing/invoices/132'], true)) {
        $_SERVER['REQUEST_URI'] = $uri;
        parse_str((string)parse_url($uri, PHP_URL_QUERY), $invoiceQuery);
        if (in_array($path, ['/billing/invoices/131', '/billing/invoices/132'], true)) {
            $hold = ($invoiceQuery['invoice_fixture'] ?? '') === 'held';
            $app->db()->pdo()->prepare('UPDATE services SET parent_hold_service_id=?, suspension_reason=? WHERE id IN (10,11)')
                ->execute([$hold ? 900 : null, $hold ? 'PRIVATE_INVOICE_HOLD_NOTE' : null]);
        }
        if (isset($invoiceQuery['invoice_brand'])) {
            $app->db()->pdo()->exec('CREATE TABLE IF NOT EXISTS platform_public_settings(singleton INTEGER PRIMARY KEY,display_name TEXT)');
            $app->db()->pdo()->prepare('INSERT OR REPLACE INTO platform_public_settings VALUES(1,?)')->execute(['North & Field Studio']);
        }
        if (in_array($path, ['/billing/invoices/130', '/billing/invoices/132'], true)) {
            $id = (int) basename($path);
            $app->db()->pdo()->prepare('DELETE FROM payments WHERE invoice_id=?')->execute([$id]);
            $app->db()->pdo()->prepare('UPDATE invoices SET paid_at=? WHERE id=?')->execute([
                ($invoiceQuery['payment_review'] ?? null) === 'date' ? '2026-12-09' : null, $id]);
            if (($invoiceQuery['payment_review'] ?? null) === 'record') {
                $app->db()->pdo()->prepare('INSERT INTO payments VALUES(?,?,?,?)')->execute([$id,'stripe','2026-12-09',19.00]);
            }
        }
        if ($path === '/billing/invoices/130') {
            $amount = ($invoiceQuery['invoice_fixture'] ?? '') === 'difference' ? '8.99' : '9.00';
            $app->db()->pdo()->prepare('UPDATE invoice_items SET amount=? WHERE id=2')->execute([$amount]);
        }
        $response = $invoiceRouter->dispatch(new App\Http\Request('GET', $path, [], [], '', []), $app);
        $html = (new ReflectionProperty(App\Http\Response::class, 'body'))->getValue($response);
        echo json_encode(['html'=>$html], JSON_THROW_ON_ERROR) . "\n";
        fflush(STDOUT);
        continue;
    }
    parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
    if (!in_array($path, ['/dashboard', '/services/10', '/services/11', '/services/12', '/services/13', '/services/14', '/services/15', '/services/16', '/services/17', '/services/18', '/services/19', '/services/20', '/services/21', '/services/22', '/services/23', '/services/24', '/services/25', '/services/38'], true)) { throw new RuntimeException('Read-only fixture route required.'); }
    $_SERVER['REQUEST_URI'] = $uri;
    $authUser = $app->auth()->user();
    $data = ['app' => $app, 'authUser' => $authUser, 'flashes' => [], 'services' => $services,
        'invoices' => [], 'subscriptions' => [], 'notifications' => []];
    $storageFixture = $query['storage_fixture'] ?? $input['mailboxStorageFixture'] ?? null;
    if (in_array($storageFixture, ['fresh','stale','near','reached','old-reached','just-under'], true)) {
        $sample = $storageFixture;
        $used = match ($sample) { 'near'=>1006632960, 'just-under'=>1073740800, 'reached','old-reached'=>1073741824, 'stale'=>4096, default=>0 };
        $storage = ['usedBytes'=>$used,'limitBytes'=>1073741824,
            'observedAt'=>'2026-12-08T07:00:00Z','stale'=>in_array($sample, ['stale','old-reached'], true)];
        $data['savedMailboxStorage'] = [31=>$storage + [
            'capacityWarning'=>App\Services\MailboxStorageObservation::capacityWarning($storage),
        ]];
    }
    $websiteHoldState = $input['websiteHoldState'] ?? null;
    $heldWebsite = in_array($websiteHoldState, ['on_hold', 'reactivating'], true)
        ? array_replace($website, ['status'=>$websiteHoldState, 'suspension_reason'=>'Internal hold fixture: /private/hold/customer-record'])
        : null;
    if ($path === '/dashboard') {
        if (($query['updates_fixture'] ?? null) === '1') {
            $data['notifications'] = [
                ['subject'=>'First ' . str_repeat('x', 100), 'created_at'=>'2026-12-25T02:03:04-08:00',
                    'message'=>"Literal <img src=missing>
" . str_repeat('z', 150)],
                ['subject'=>'Second saved update', 'created_at'=>'2026-12-24 12:01:02', 'message'=>'Saved in a separate system.'],
                ['subject'=>'Unknown timestamp update', 'created_at'=>'invalid-internal-record', 'message'=>'The update itself remains readable.'],
            ];
        }
        $emailCatalogState = $query['email_catalog_fixture'] ?? null;
        if (in_array($emailCatalogState, ['eligible','no-parent','support','filtered','missing'], true)) {
            $pdo = $app->db()->pdo();
            $pdo->exec('SAVEPOINT email_catalog_fixture');
            try {
                $pdo->exec("CREATE TABLE products(id INTEGER PRIMARY KEY,name TEXT,description TEXT,service_type TEXT,is_active INTEGER);
                    ALTER TABLE plans ADD COLUMN product_id INTEGER;
                    ALTER TABLE plans ADD COLUMN name TEXT;
                    ALTER TABLE plans ADD COLUMN price_monthly TEXT;
                    ALTER TABLE plans ADD COLUMN billing_model TEXT;
                    ALTER TABLE plans ADD COLUMN billing_unit_amount TEXT;
                    ALTER TABLE plans ADD COLUMN currency TEXT;
                    ALTER TABLE plans ADD COLUMN storage_gb INTEGER;
                    ALTER TABLE plans ADD COLUMN email_accounts INTEGER;
                    ALTER TABLE plans ADD COLUMN is_active INTEGER;
                    ALTER TABLE plans ADD COLUMN free_website_signup INTEGER;
                    ALTER TABLE plans ADD COLUMN raw_hosting_pilot INTEGER;
                    INSERT INTO products VALUES (1,'Hosting','Hosting fixture','website_hosting',1),(2,'Email','Email fixture','email_service',1);
                    UPDATE plans SET product_id=1,name='Starter',is_active=1 WHERE id=1;
                    INSERT INTO plans(id,product_id,name,price_monthly,billing_model,billing_unit_amount,currency,storage_gb,email_accounts,builder_enabled,is_active,free_website_signup,raw_hosting_pilot)
                        VALUES (24,2,'Email','0.00','email_per_inbox_month','4.17','USD',5,10,0,1,0,0);");
                if ($emailCatalogState === 'no-parent') {
                    $pdo->exec("UPDATE services SET status='suspended' WHERE customer_id=1 AND service_type='website_hosting'");
                }
                if ($emailCatalogState === 'missing') {
                    $pdo->exec('UPDATE plans SET is_active=0 WHERE id=24');
                }
                $data['can_browse_business_email'] = $app->catalog()->canBrowseBusinessEmail(1);
            } finally {
                $pdo->exec('ROLLBACK TO SAVEPOINT email_catalog_fixture');
                $pdo->exec('RELEASE SAVEPOINT email_catalog_fixture');
            }
            $data['services'] = $emailCatalogState === 'filtered' ? [$website, $email] : [$website];
            $data['inCustomerSupport'] = $emailCatalogState === 'support';
            $data['support_ordering_enabled'] = $data['inCustomerSupport'];
        }
        if (in_array($query['empty_websites_fixture'] ?? null, ['owner', 'support'], true)) {
            $data['services'] = [$email];
            $data['inCustomerSupport'] = $query['empty_websites_fixture'] === 'support';
            $data['support_ordering_enabled'] = $data['inCustomerSupport'];
        }
        if (in_array($query['assistance_review_fixture'] ?? null, ['read-only', 'full'], true)) {
            $data['inCustomerSupport'] = true;
            $data['support_ordering_enabled'] = $query['assistance_review_fixture'] === 'full';
            $data['services'] = [
                array_replace($website, ['name'=>'Website setup needs review', 'status'=>'failed']),
                array_replace($email, ['id'=>31, 'name'=>'Business email needs review', 'status'=>'provisioning_failed']),
                array_replace($email, ['id'=>32, 'name'=>'Paused email', 'status'=>'suspended']),
                array_replace($email, ['id'=>33, 'name'=>'Ready email', 'status'=>'active']),
                array_replace($email, ['id'=>34, 'name'=>'Queued email', 'status'=>'queued']),
                array_replace($email, ['id'=>35, 'name'=>'Domain <script> ' . str_repeat('Long name ', 8),
                    'service_type'=>'domain_service', 'product_name'=>'Domain registration', 'status'=>'on_hold',
                    'suspension_reason'=>'Private operations note is not part of the review']),
            ];
            if (isset($query['assistance_review_more'])) {
                foreach ([36, 37, 38] as $id) {
                    $data['services'][] = array_replace($email, ['id'=>$id, 'name'=>'More paused service ' . $id, 'status'=>'suspended']);
                }
            }
        }
        if ($heldWebsite !== null) {
            $guide = new App\Services\OnboardingService();
            $heldWebsite['onboarding'] = $guide->serviceChecklist($heldWebsite);
            $data['services'] = [$heldWebsite];
            $data['dashboard_onboarding'] = $guide->dashboardSummary([$heldWebsite]);
        }
        if (isset($query['recent_pages'])) {
            $data['services'] = [];
            foreach ([22=>'North Studio', 23=>'South Studio'] as $id=>$name) {
                $data['services'][] = array_replace($website, [
                    'id'=>$id, 'name'=>$name, 'status'=>'active', 'billing_status'=>'not_required',
                    'builder_enabled'=>1, 'onboarding'=>[], 'dashboard_domains'=>[], 'domains'=>[],
                    'website'=>['id'=>$id+30, 'service_id'=>$id, 'builder_enrolled'=>1, 'publish_status'=>'draft',
                        'pages'=>$id === 22
                            ? [['id'=>701, 'title'=>'Summer menu', 'updated_at'=>'2026-12-10 12:40:00']]
                            : [['id'=>714, 'title'=>'Open studios', 'is_homepage'=>1, 'updated_at'=>'2026-12-10 12:39:00'],
                               ['id'=>709, 'title'=>str_repeat('longword', 12), 'updated_at'=>'2026-12-10 12:35:00']]],
                ]);
            }
        }
        if (isset($query['first_homepage'])) {
            $first = array_replace($website, ['id'=>22, 'status'=>'active', 'domains'=>[], 'dashboard_domains'=>[],
                'builder_enabled'=>1, 'website'=>['id'=>52,'builder_enrolled'=>1,'publish_status'=>'draft','pages'=>[],'import_jobs'=>[]]]);
            $guide = new App\Services\OnboardingService();
            $first['onboarding'] = $guide->serviceChecklist($first);
            $data['services'] = [$first];
            $data['dashboard_onboarding'] = $guide->dashboardSummary([$first]);
            $data['dashboard_onboarding']['homepages'] = $query['first_homepage'] === 'blank'
                ? [] : [['id'=>75, 'name'=>'Summer studio & workshop'], ['id'=>88, 'name'=>str_repeat('Long design name ', 12)]];
        }
        if (($query['builder_fixture'] ?? null) === '1') {
            $builderWebsite = array_replace($website, ['id' => 22, 'name' => 'Builder website', 'status' => 'active',
                'builder_enabled' => 1, 'child_services' => [], 'website' => ['id' => 52, 'builder_enrolled' => 1,
                    'publish_status' => 'draft', 'pages' => [], 'recent_submissions' => [],
                    'site_path' => '/synthetic/site', 'published_at' => null]]);
            $builderWebsite['onboarding'] = (new App\Services\OnboardingService())->serviceChecklist($builderWebsite);
            $data['services'][] = $builderWebsite;
        }
        if (($query['subscription_fixture'] ?? null) === '1') {
            $data['subscriptions'] = [[
                'product_name'=>'Studio subscription', 'plan_name'=>'Owned website plan', 'status'=>'active',
                'service_status'=>'active', 'service_id'=>10, 'service_name'=>'First website', 'bound_last_invoice_id'=>105,
                'current_period_ends_at'=>'2026-12-15 00:00:00', 'next_invoice_at'=>'2026-12-15 00:00:00',
                'current_amount'=>'19.00', 'currency'=>'USD', 'billing_interval'=>'month', 'interval_count'=>1,
            ]];
        }
        if (in_array($query['subscription_fixture'] ?? '', ['rates', 'mismatch', 'allocation'], true)) {
            $common = [
                'status'=>'active', 'service_status'=>'active', 'product_name'=>'Hosting', 'plan_name'=>'Studio',
                'current_period_ends_at'=>'2026-12-15 00:00:00', 'next_invoice_at'=>'2026-12-15 00:00:00',
                'currency'=>'USD', 'billing_interval'=>'month', 'interval_count'=>1,
                'price_monthly'=>'987.65',
            ];
            $data['subscriptions'] = [
                ['service_id'=>10, 'service_name'=>'First website', 'current_amount'=>'19.00'] + $common,
                ['service_id'=>11, 'service_name'=>'Front desk & inquiries', 'product_name'=>'Business email',
                    'current_amount'=>'12.51', 'billing_model'=>'email_per_inbox_month', 'billing_unit_amount'=>'4.17',
                    'service_type'=>'email_service',
                    'purchased_mailbox_slots'=>$query['subscription_fixture'] === 'allocation' ? 2 : 3,
                    'billing_quantity'=>$query['subscription_fixture'] === 'mismatch' ? 4 : 3] + $common,
                ['service_id'=>12, 'service_name'=>'Annual <account>', 'product_name'=>'Email',
                    'current_amount'=>'46.35', 'billing_interval'=>'year'] + $common,
                ['service_id'=>13, 'service_name'=>'Old website', 'status'=>'cancelled', 'current_amount'=>'57.15'] + $common,
            ];
        }
        if (($query['subscription_fixture'] ?? null) === 'builder-month') {
            $firstSubscription = [
                'product_name'=>'Studio hosting', 'plan_name'=>'Porcelain', 'status'=>'active',
                'service_status'=>'active', 'billing_status'=>'current', 'service_id'=>10, 'service_name'=>'First website',
                'last_invoice_id'=>126, 'bound_last_invoice_id'=>126, 'billing_model'=>'builder_month_from_ready',
                'billing_quantity'=>1, 'currency'=>'USD', 'billing_interval'=>'month', 'interval_count'=>1,
                'activated_at'=>'2026-10-31 12:00:00', 'current_period_starts_at'=>'2026-10-31 12:00:00',
                'current_period_ends_at'=>'2026-11-30 12:00:00', 'next_invoice_at'=>'2026-11-30 12:00:00',
            ];
            $data['subscriptions'] = [
                ['current_amount'=>'12.50', 'billing_unit_amount'=>'12.50'] + $firstSubscription,
                ['current_amount'=>'30.00', 'billing_unit_amount'=>'30.00', 'service_id'=>13, 'service_name'=>'Harbor Studio',
                    'last_invoice_id'=>135, 'bound_last_invoice_id'=>135] + $firstSubscription,
            ];
        }
        $websiteStates = ($input['websiteStates'] ?? false) === true;
        if ($websiteStates) {
            $data['services'][] = array_replace($website, ['id' => 30, 'name' => 'Paused website',
                'status' => 'suspended', 'dashboard_domains' => ['paused.example.invalid'], 'onboarding' => []]);
            $data['services'][] = array_replace($website, ['id' => 31, 'name' => 'New website',
                'status' => 'provisioning', 'dashboard_domains' => [], 'onboarding' => []]);
        }
        if (($query['invoice_fixture'] ?? null) === '1' || $websiteStates) {
            $invoice = ['order_type' => 'renewal', 'due_at' => '2026-12-10', 'total_amount' => 19.00, 'currency' => 'USD', 'paid_at' => null];
            $data['invoices'] = [
                ['id' => 41, 'status' => 'unpaid'] + $invoice,
                ['id' => 42, 'status' => 'overdue'] + $invoice,
                ['id' => 43, 'status' => 'paid', 'paid_at' => '2026-12-01'] + $invoice,
                ['id' => 44, 'status' => 'waived'] + $invoice,
            ];
        }
        if (($query['checkout_review_fixture'] ?? null) === '1') {
            $data['checkoutReview'] = [42=>true,43=>true];
            $data['checkoutReturn'] = array_intersect_key($query, ['checkout_invoice'=>true,'payment'=>true]);
            $data['stripe_checkout_enabled'] = true;
        }
        if (($query['checkout_saved_payment_fixture'] ?? null) === '1') {
            $data['invoices'][] = ['id'=>47,'status'=>'unpaid','paid_at'=>'2026-12-16 12:30:00'] + $invoice;
            $data['invoices'][] = ['id'=>48,'status'=>'overdue','saved_payment'=>1] + $invoice;
        }
        if (($input['invoiceRecords'] ?? false) === true) {
            if (!empty($input['interruptedCheckout']) && !isset($checkoutSeeded)) {
                $app->db()->pdo()->exec("ALTER TABLE invoices ADD COLUMN stripe_checkout_exposure INTEGER DEFAULT 0;
                    CREATE TABLE invoice_stripe_checkout_attempts(invoice_id INTEGER PRIMARY KEY,customer_id INTEGER,
                        session_id TEXT,started_epoch INTEGER);
                    UPDATE invoices SET stripe_checkout_exposure=1 WHERE id=130;
                    INSERT INTO invoice_stripe_checkout_attempts VALUES (130,1,NULL,1)");
                $checkoutSeeded = true;
            }
            // The dashboard links and the routed detail must refer to the same saved invoices.
            $data['invoices'] = $app->db()->pdo()->query('SELECT i.*, o.order_type, s.id AS billed_service_id,
                s.name AS billed_service_name, s.status AS billed_service_status,
                EXISTS(SELECT 1 FROM payments p WHERE p.invoice_id=i.id) AS saved_payment
                FROM invoices i JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id'
                . App\Services\ServiceQueryService::billedInvoiceServiceJoin()
                . ' WHERE i.customer_id=1 ORDER BY i.id DESC')->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($input['interruptedCheckout'])) {
                $data['stripe_checkout_enabled'] = true;
                $data['checkoutReview'] = App\Services\StripeCheckoutReview::forInvoices($app->db()->pdo(), 1, $data['invoices']);
            }
            $data['invoiceServiceInput'] = $query['invoice_service'] ?? null;
            $data['invoiceSearchInput'] = $query['invoice_search'] ?? null;
        }
        if (($input['invoiceHistory'] ?? false) === true) {
            $invoice = ['order_type'=>'renewal','due_at'=>'2026-12-10','total_amount'=>19.00,'currency'=>'USD','paid_at'=>'2026-12-01',
                'billed_service_id'=>10,'billed_service_name'=>'Studio hosting'];
            $data['invoices'] = [['id'=>130,'status'=>'unpaid','paid_at'=>null] + $invoice, ['id'=>129,'status'=>'overdue','paid_at'=>null] + $invoice];
            for ($id=125;$id>=101;--$id) {
                $setupStatus = $id === 101 ? ($query['checkout_setup_fixture'] ?? null) : null;
                $setup = in_array($setupStatus,['queued','runtime_ready','failed','provisioning_failed','activation_failed','on_hold'],true)
                    ? ['order_type'=>'initial','billed_service_status'=>$setupStatus] : [];
                $data['invoices'][] = ['id'=>$id,'status'=>'paid'] + $setup + $invoice;
            }
            $data['invoiceSearchInput'] = $query['invoice_search'] ?? null;
            $data['invoiceHistoryPageInput'] = $query['invoice_history_page'] ?? null;
            $data['invoiceDueFromInput'] = $query['invoice_due_from'] ?? null;
            $data['checkoutReturn'] = array_intersect_key($query, ['checkout_invoice'=>true,'payment'=>true]);
        }
        if (($query['invoice_fixture'] ?? null) === 'currency' || isset($query['invoice_balance_fixture'])) {
            $base = ['order_type'=>'renewal','due_at'=>'2026-12-10','paid_at'=>null];
            $data['invoices'] = [
                ['id'=>45,'status'=>'unpaid','total_amount'=>'19.99','currency'=>'USD','billed_service_name'=>'Studio'] + $base,
                ['id'=>46,'status'=>'overdue','total_amount'=>'0.01','currency'=>'usd','billed_service_name'=>'Studio'] + $base,
                ['id'=>47,'status'=>'overdue','total_amount'=>'12.40','currency'=>'EUR','billed_service_name'=>'Workshop'] + $base,
                ['id'=>48,'status'=>'paid','total_amount'=>'300.00','currency'=>'USD','billed_service_name'=>'Studio','paid_at'=>'2026-12-01'] + $base,
                ['id'=>49,'status'=>'waived','total_amount'=>'200.00','currency'=>'USD','billed_service_name'=>'Studio'] + $base,
            ];
            if (($query['invoice_balance_fixture'] ?? null) === 'invalid') {
                $data['invoices'][2]['currency'] = null;
            }
            $data['invoiceSearchInput'] = $query['invoice_search'] ?? null;
        }
        $data['serviceSearch'] = App\Services\DashboardServiceSearch::query($query['service_search'] ?? null);
        $data['websiteStatus'] = App\Services\DashboardWebsiteFilter::query($query['website_status'] ?? null);
        if ($websiteStates) $data['invoiceSearchInput'] = $query['invoice_search'] ?? null;
        if (isset($query['work_fixture'])) {
            require_once dirname(__DIR__) . '/Support/DashboardWorkQueuesFixture.php';
            $work = new Tests\Support\DashboardWorkQueuesFixture();
            unset($work->services[19]);
            if ($query['work_fixture'] === 'partial') {
                $work->pdo->exec('DROP TABLE forum_thread_reports');
            }
            if (in_array($query['work_fixture'], ['missing', 'support-missing'], true)) {
                $work->pdo->exec('DROP TABLE forum_thread_reports; DROP TABLE website_form_submissions; DROP TABLE website_articles');
            } elseif ($query['work_fixture'] === 'clear') {
                $work->pdo->exec('DELETE FROM website_form_submissions; DELETE FROM forum_thread_reports; DELETE FROM website_articles');
            }
            $data['services'] = $work->services;
            $data['workQueues'] = $work->queues($data['serviceSearch'], $data['websiteStatus']);
            $data['inCustomerSupport'] = in_array($query['work_fixture'], ['support', 'support-missing'], true);
            $data['invoiceSearchInput'] = $query['invoice_search'] ?? null;
        }
        $content = $app->view()->renderStandalone('customer/dashboard', $data);
    } else {
        $service = $path === '/services/10' ? ($heldWebsite ?? $website) : $email;
        if ($path === '/services/10' && in_array($query['hold_notice_fixture'] ?? null, ['with-note', 'without-note'], true)) {
            $service['status'] = 'suspended';
            $service['suspension_reason'] = $query['hold_notice_fixture'] === 'with-note' ? 'Internal hold fixture: /private/hold/customer-record' : null;
        }
        $mailboxFixture = $path === '/services/11' ? ($query['mailbox_fixture'] ?? null) : null;
        if (in_array($mailboxFixture, ['queued', 'failed', 'held', 'missing'], true)) {
            $service['mailboxes'][0]['status'] = match ($mailboxFixture) {
                'held' => 'suspended',
                'missing' => 'active',
                default => $mailboxFixture,
            };
            if ($mailboxFixture === 'held') {
                $service['mailboxes'][0]['service_hold'] = 1;
            } elseif ($mailboxFixture === 'missing') {
                $service['mailboxes'][0]['mailbox_path'] = null;
            }
        }
        if ($path === '/services/12') { $service['id'] = 12; $service['mailboxes'] = []; }
        if ($path === '/services/13' || $path === '/services/14') {
            $service = array_replace($website, ['id' => (int) basename($path), 'status' => 'active', 'child_services' => []]);
            if ($path === '/services/14') { $service['parent_hold_service_id'] = 99; }
        }
        if ($path === '/services/22') {
            $service = array_replace($website, ['id' => 22, 'status' => 'active', 'child_services' => [],
                'builder_enabled' => 1, 'website' => ['id' => 52, 'builder_enrolled' => 1, 'publish_status' => 'draft',
                    'pages' => [], 'recent_submissions' => [], 'site_path' => '/synthetic/site', 'published_at' => null]]);
        }
        if (in_array($path, ['/services/23', '/services/24'], true)) {
            $service = array_replace($website, ['id' => (int) basename($path), 'status' => $path === '/services/23' ? 'active' : 'awaiting_payment',
                'billing_status' => $path === '/services/23' ? 'paid' : 'unpaid', 'domains' => [], 'certificates' => [], 'child_services' => []]);
        }
        if ($path === '/services/10' && ($query['setup_fixture'] ?? '') === 'free') {
            $service['status'] = 'queued';
            $service['billing_status'] = 'not_required';
        }
        if ($path === '/services/10' && ($query['setup_fixture'] ?? '') === 'preparing') {
            $service['status'] = 'provisioning';
        }
        if ($path === '/services/24') {
            $data['showServiceInvoices'] = ($query['setup_fixture'] ?? '') !== 'support';
        }
        if ($path === '/services/10' && in_array($query['prepaid_fixture'] ?? null, ['builder','builder-failed','builder-support'], true)) {
            $service = array_replace($service, [
                'status' => $query['prepaid_fixture'] === 'builder' ? 'queued' : 'failed',
                'builder_enabled' => 1, 'builder_prepaid_marker_count' => 1, 'billing_status' => 'paid',
                'website' => null, 'domains' => [], 'certificates' => [], 'child_services' => [],
            ]);
            $data['showServiceInvoices'] = $query['prepaid_fixture'] !== 'builder-support';
            $data['pendingRawInvoice'] = 130;
        }
        if ($path === '/services/10' && in_array($query['prepaid_fixture'] ?? null, ['owned','support'], true)) {
            $data['showServiceInvoices'] = $query['prepaid_fixture'] === 'owned';
            $data['pendingRawInvoice'] = 130;
        }
        if ($path === '/services/10' && in_array($query['coverage_fixture'] ?? null, ['waived','waived-support'], true)) {
            $db = $app->db()->pdo();
            if (!$db->query('SELECT 1 FROM invoices WHERE id=126')->fetchColumn()) {
                $db->exec("CREATE TABLE raw_hosting_bridge_waivers(subscription_id INTEGER,first_invoice_id INTEGER,
                        starts_at_utc TEXT,ends_at_utc TEXT,calculated_cents INTEGER,waived_cents INTEGER,currency TEXT);
                    DELETE FROM raw_hosting_invoice_coverage WHERE subscription_id=2;
                    INSERT INTO orders VALUES(126,1,'initial','paid','2026-10-31','USD','12.50');
                    INSERT INTO order_items VALUES(5,126,10,1,'12.50','12.50');
                    INSERT INTO invoices VALUES(126,1,126,'paid','12.50','USD','2026-10-31','2026-10-31');
                    INSERT INTO payments VALUES(126,'stripe','2026-10-31',12.50);
                    INSERT INTO raw_hosting_invoice_coverage VALUES
                        (3,2,126,'first','2026-10-31 12:00:00','2026-11-30 12:00:00',1250,'USD');
                    INSERT INTO raw_hosting_bridge_waivers VALUES
                        (2,126,'2026-11-30 12:00:00','2026-12-01 00:00:00',21,21,'USD');");
            }
            $data['showServiceInvoices'] = $query['coverage_fixture'] === 'waived';
            $data['rawPaidPosition'] = 'ended';
            $data['rawPaidCoverage'] = App\Services\RawHostingCoverageSummary::latestForWebsite($db, 1, 10);
        }
        if ($path === '/services/10' && in_array($query['coverage_fixture'] ?? null, ['owned','support'], true)) {
            $data['showServiceInvoices'] = $query['coverage_fixture'] === 'owned';
            $data['rawPaidCoverage'] = ['invoiceId'=>101,'label'=>'Prorated period to the next billing month',
                'startsAt'=>'2026-11-30 12:00:00 UTC','endsAt'=>'2026-12-01 00:00:00 UTC'];
        }
        if ($path === '/services/10' && in_array($query['coverage_fixture'] ?? null, ['upcoming','upcoming-support','upcoming-uncertain'], true)) {
            $data['showServiceInvoices'] = $query['coverage_fixture'] !== 'upcoming-support';
            $data['rawPaidPosition'] = 'upcoming';
            $data['rawPaidCoverage'] = ['invoiceId'=>125,'label'=>'Monthly period',
                'startsAt'=>'2026-12-01 00:00:00 UTC','endsAt'=>'2027-01-01 00:00:00 UTC'];
            if ($query['coverage_fixture'] !== 'upcoming-uncertain') {
                $data['rawCurrentCoverage'] = ['invoiceId'=>101,'label'=>'Prorated period to the next billing month',
                    'startsAt'=>'2026-11-30 12:00:00 UTC','endsAt'=>'2026-12-01 00:00:00 UTC'];
            }
        }
        if ($path === '/services/15') { $service = array_replace($email, ['id' => 15, 'parent_service' => array_replace($website, ['customer_id' => 2])]); }
        if (in_array($path, ['/services/16', '/services/17', '/services/18', '/services/19'], true)) {
            $fixtureId = (int) basename($path);
            $service = array_replace($website, ['id' => $fixtureId, 'child_services' => [],
                'domains' => $fixtureId === 16 ? [] : [array_replace($domain, ['status' => 'dns_ready', 'delegation_error' => null])]]);
            if ($fixtureId === 17) {
                // A pending certificate for an additional domain cannot block the primary retry.
                $service['domains'][] = array_replace($domain, ['id' => 22, 'is_primary' => 0,
                    'domain_name' => 'second.example.invalid', 'status' => 'dns_ready', 'delegation_checked_at' => null, 'delegation_error' => null]);
                $service['certificates'][] = array_replace($website['certificates'][0], ['id' => 42,
                    'domain_id' => 22, 'common_name' => 'second.example.invalid', 'status' => 'pending', 'last_error' => null]);
            }
            if ($fixtureId === 17 && ($query['ssl_fixture'] ?? null) === 'failed-delegation') {
                $service['domains'][0]['delegation_error'] = 'Synthetic saved delegation mismatch';
            }
            if ($fixtureId === 17 && ($query['ssl_fixture'] ?? null) === 'offset-delegation-time') {
                $service['domains'][0]['delegation_checked_at'] = '2026-12-01T10:25:00-05:00';
            }
            if ($fixtureId === 17 && ($query['ssl_fixture'] ?? null) === 'unusable-delegation-times') {
                $service['domains'][0]['delegation_checked_at'] = '2099-12-01 15:25:00';
                $service['domains'][1]['delegation_checked_at'] = '2026-02-31 15:25:00';
            }
            if ($fixtureId === 17 && ($query['ssl_fixture'] ?? null) === 'ambiguous') {
                $service['domains'][1]['is_primary'] = 1;
            }
            if ($fixtureId === 18 || $fixtureId === 19) {
                $service['certificates'][0]['status'] = $fixtureId === 18 ? 'pending' : 'active';
                $service['certificates'][0]['provider'] = 'acme-dns01-certbot';
                $service['certificates'][0]['last_error'] = $fixtureId === 19 ? 'Synthetic renewal worker diagnostic' : null;
                if ($fixtureId === 19) {
                    $service['certificates'][0]['issued_at'] = '2000-01-01 00:00:00';
                    $service['certificates'][0]['expires_at'] = '2099-01-01 00:00:00';
                    if (in_array($query['ssl_fixture'] ?? null,['near-expiry','far-expiry','former-near-expiry'],true)) {
                        $service['certificates'][0]['issued_at'] = gmdate('Y-m-d H:i:s',time()-30*86400);
                        $service['certificates'][0]['expires_at'] = gmdate('Y-m-d H:i:s',time()+($query['ssl_fixture']==='far-expiry'?11:5)*86400+3600);
                        $service['certificates'][0]['last_error'] = null;
                        if ($query['ssl_fixture']==='former-near-expiry') $service['certificates'][0]['common_name']='previous.example.invalid';
                    } elseif (($query['ssl_fixture'] ?? null) === 'expired-primary') {
                        $service['certificates'][0]['expires_at'] = '2000-02-01 00:00:00';
                    } elseif (($query['ssl_fixture'] ?? null) === 'former-primary') {
                        $service['certificates'][0]['common_name'] = 'previous.example.invalid';
                    } elseif (($query['ssl_fixture'] ?? null) === 'missing-hostname') {
                        $service['certificates'][0]['common_name'] = '';
                    } elseif (($query['ssl_fixture'] ?? null) === 'unknown-date') {
                        $service['certificates'][0]['expires_at'] = null;
                    } elseif (($query['ssl_fixture'] ?? null) === 'failed-with-dates') {
                        $service['certificates'][0]['status'] = 'failed';
                    } elseif (($query['ssl_fixture'] ?? null) === 'pending-with-dates') {
                        $service['certificates'][0]['status'] = 'pending';
                        $service['certificates'][0]['last_error'] = null;
                    }
                }
            }
        }
        if ($path === '/services/10') {
            $data['domain_check_feedback'] = ['domain_id' => 21, 'type' => 'success', 'message' => 'DNS check queued. The last recorded result stays visible until the new check finishes.'];
        }
        if ($path === '/services/10' && ($query['backup_layout_fixture'] ?? '') === '1') {
            $commonBackup = ['backup_type'=>'manual','size_bytes'=>null,'last_error'=>null,'storage_path'=>null];
            $service['backups'] = [
                ['id'=>42,'status'=>'failed','created_at'=>'2026-12-02 05:00:00','completed_at'=>null,'last_error'=>'Synthetic private backup diagnostic'] + $commonBackup,
                ['id'=>41,'status'=>'completed','created_at'=>'2026-12-01 05:00:00','completed_at'=>'2026-12-01 05:16:00','content_summary'=>['coverage'=>App\Services\BackupRecoveryScope::coverage(true)]] + $commonBackup,
            ];
            $service['backup_restores'] = [
                ['id'=>7,'backup_id'=>41,'status'=>'failed','created_at'=>'2026-12-01 06:00:00','started_at'=>'2026-12-01 06:15:00','completed_at'=>'2026-12-01 06:18:21','last_error'=>'Synthetic private backup diagnostic'],
            ];
        }
        if ($path === '/services/20' || $path === '/services/21') {
            $service['id'] = (int) basename($path);
            $service['domains'][0]['status'] = 'dns_ready';
            $service['domains'][0]['delegation_error'] = null;
            $service['mailboxes'] = [array_replace($email['mailboxes'][0], [
                'status' => $path === '/services/20' ? 'queued' : 'failed',
                'last_error' => null,
            ])];
        }
        if ($path === '/services/17' && ($query['renewal_fixture'] ?? null) === '1') {
            $service['domains'][0]['expires_at'] = gmdate('Y-m-d 00:00:00', time() - 86400);
            $service['domains'][1] = array_replace($service['domains'][1], [
                'expires_at' => gmdate('Y-m-d 00:00:00', time() + 5 * 86400),
                'registrar_provider' => 'namesilo', 'registrar_status' => 'active', 'registrar_last_error' => null,
            ]);
        }
        if ($path === '/services/17' && ($query['registrar_pending_fixture'] ?? null) === '1') {
            $service['domains'][0] = array_replace($service['domains'][0], [
                'expires_at'=>gmdate('Y-m-d 00:00:00',time()+3*86400),'registrar_provider'=>'namesilo',
                'registrar_status'=>'pending','registrar_last_error'=>null,
            ]);
            $service['domains'][1] = array_replace($service['domains'][1], [
                'expires_at'=>gmdate('Y-m-d 00:00:00',time()+5*86400),'registrar_provider'=>'namesilo',
                'registrar_status'=>'active','registrar_last_error'=>null,
            ]);
        }
        $domainSearch = $service['service_type'] === 'website_hosting' ? App\Services\DashboardServiceSearch::query($query['domain_search'] ?? null) : '';
        if ($path === '/services/17' && ($query['registrar_record_fixture'] ?? null) === '1') {
            $service['domains'][0] = array_replace($service['domains'][0], [
                'expires_at'=>'2026-11-01 00:00:00','registrar_provider'=>'namesilo',
                'registrar_status'=>'active','registrar_last_error'=>'PRIVATE_REGISTRAR_DIAGNOSTIC',
            ]);
            $service['domains'][1] = array_replace($service['domains'][1], [
                'expires_at'=>'0000-00-00 00:00:00','registrar_provider'=>'namesilo','registrar_status'=>'active',
            ]);
        }
        $data['registrarRecordReview'] = $service['service_type'] === 'website_hosting'
            ? App\Services\DomainRenewalNotice::needsRecordReview($service['domains']) : [];
        $connectedDomains = $service['domains'];
        if ($domainSearch !== '') {
            $connectedDomains = array_values(array_filter($connectedDomains, static fn (array $domain): bool =>
                stripos((string) $domain['domain_name'], $domainSearch) !== false));
        }
        if ($service['service_type'] === 'email_service' && ($query['mail_dns_fixture'] ?? '') === '1') {
            $service['dns_records'][] = ['zone_name'=>'first.example.invalid','type'=>'TXT','host'=>'sample._domainkey',
                'value'=>'v=DKIM1; k=rsa; p=replace-with-public-key','ttl'=>3600];
            $service['dns_records'][] = ['zone_name'=>'other.example.invalid','type'=>'TXT','host'=>'@',
                'value'=>'v=spf1 -all','ttl'=>3600];
            $data['service']=$service;
        }
        if ($service['service_type'] === 'email_service' && ($query['mail_dns_fixture'] ?? '') === 'dmarc') {
            $service['dns_records'][] = ['zone_name'=>'first.example.invalid','type'=>'TXT','host'=>'_dmarc',
                'value'=>'v=DMARC1; p=reject; t=y; rua=mailto:PRIVATE_REPORT@example.invalid','ttl'=>3600];
            $data['service']=$service;
        }
        if ($service['service_type'] === 'email_service' && ($query['mail_dns_fixture'] ?? '') === 'conflict') {
            $service['dns_records'][] = ['zone_name'=>'first.example.invalid','type'=>'MX','host'=>'@',
                'value'=>'.','ttl'=>600,'priority'=>0];
            $data['service']=$service;
        }
        if ($service['service_type'] === 'email_service' && ($query['mail_dns_fixture'] ?? '') === 'dkim-conflict') {
            $service['dns_records'][] = ['zone_name'=>'first.example.invalid','type'=>'CNAME',
                'host'=>'SELECTOR._DOMAINKEY.first.example.invalid.','value'=>'signing-target.example.invalid.','ttl'=>600];
            $data['service']=$service;
        }
        if (($input['blankMx'] ?? false) === true && in_array($path, ['/services/10','/services/11'], true)) {
            $service['dns_records'][] = ['zone_name'=>'first.example.invalid','type'=>'MX','host'=>'@',
                'value'=>'','ttl'=>600,'priority'=>29];
            $data['service']=$service;
        }
        if (($input['spfZones'] ?? false) === true && in_array($path, ['/services/10','/services/11'], true)) {
            array_push($service['dns_records'],
                ['zone_name'=>'first.example.invalid','type'=>'TXT','host'=>'@','value'=>'v=spf1 -all','ttl'=>600],
                ['zone_name'=>'first.example.invalid','type'=>'TXT','host'=>'FIRST.example.invalid.','value'=>'v=spf1 ~all','ttl'=>600],
                ['zone_name'=>'second.example.invalid','type'=>'TXT','host'=>'@','value'=>'v=spf1 ?all','ttl'=>600]);
            $data['service']=$service;
        }
        if (($input['dmarcZones'] ?? false) === true && in_array($path, ['/services/10','/services/11'], true)) {
            array_push($service['dns_records'],
                ['zone_name'=>'first.example.invalid','type'=>'TXT','host'=>'_dmarc','value'=>'v=DMARC1; p=none','ttl'=>600],
                ['zone_name'=>'first.example.invalid','type'=>'TXT','host'=>'_DMARC.first.example.invalid.','value'=>'v=DMARC1; p=reject','ttl'=>600],
                ['zone_name'=>'first.example.invalid','type'=>'CNAME','host'=>'_dmarc','value'=>'not-txt.example.invalid','ttl'=>600],
                ['zone_name'=>'second.example.invalid','type'=>'TXT','host'=>'_dmarc','value'=>'v=DMARC1; p=quarantine','ttl'=>600]);
            $data['service']=$service;
        }
        if ($path === '/services/10' && ($input['dnsZones'] ?? false) === true) {
            $service['dns_records'][] = ['zone_name'=>'second.example.invalid','type'=>'TXT','host'=>'selector._domainkey',
                'value'=>'SECOND-ZONE-TXT','ttl'=>3600];
            $data['service']=$service;
        }
        if ($path === '/services/10' && ($input['dkimDnsZones'] ?? false) === true) {
            $service['dns_records'][] = ['zone_name'=>'first.example.invalid','type'=>'CNAME',
                'host'=>'SELECTOR._DOMAINKEY.first.example.invalid.','value'=>'signing-target.example.invalid.','ttl'=>600];
            $data['service']=$service;
        }
        if ($path === '/services/10' && ($input['mailDnsZones'] ?? false) === true) {
            $service['dns_records'][] = ['zone_name'=>'second.example.invalid','type'=>'MX','host'=>'@',
                'value'=>'other-mail.example.invalid','ttl'=>3600,'priority'=>10];
            $data['service']=$service;
        }
        $data['dnsRecordFilter'] = App\Services\SavedDnsRecordFilter::apply($service['dns_records'], $query['dns_type'] ?? null, $query['dns_host'] ?? null, $query['dns_zone'] ?? null);
        if ($path === '/services/12' && in_array($query['domain_fixture'] ?? null, ['primary', 'no-primary', 'two-primaries'], true)) {
            $service['domains'] = [
                array_replace($domain, ['id' => 22, 'domain_name' => 'second.example.invalid',
                    'is_primary' => $query['domain_fixture'] === 'two-primaries' ? 1 : 0]),
                array_replace($domain, ['is_primary' => $query['domain_fixture'] === 'no-primary' ? 0 : 1]),
            ];
            $connectedDomains = $service['domains'];
        }
        if (in_array($path, ['/services/11', '/services/12'], true) && ($query['forwarder_pilot_fixture'] ?? '') === '1') {
            $service['parent_service']['status'] = 'active';
            foreach ($service['domains'] as &$eligibleDomain) {
                if ((int) $eligibleDomain['id'] === 21) { $eligibleDomain['status'] = 'dns_ready'; }
            }
            unset($eligibleDomain);
            if ($path === '/services/12') { $service['mailboxes'] = [$email['mailboxes'][0]]; }
            foreach ($service['mailboxes'] as &$savedInbox) {
                $savedInbox['service_id'] = (int) $service['id'];
                $savedInbox['domain_id'] = 21;
                $savedInbox['local_part'] = strstr($savedInbox['email_address'], '@', true);
            }
            unset($savedInbox);
        }
        if ($path === '/services/11' && ($query['feedback_fixture'] ?? null) === 'mailbox') {
            $data['mail_action_feedback'] = ['section' => 'business-email', 'type' => 'success',
                'message' => 'Autoresponder settings updated.', 'mailbox_id' => 32];
        }
        if ($path === '/services/11') {
            $service['mail_forwarders'] = [
                ['id' => 71, 'source_address' => 'sales@first.example.invalid', 'destination_address' => 'first-destination@example.invalid'],
                ['id' => 72, 'source_address' => 'orders@first.example.invalid', 'destination_address' => 'second-destination@example.invalid'],
            ];
        }
        if ($path === '/services/11' && in_array($query['replacement_fixture'] ?? null, ['ready', 'none'], true)) {
            $service['parent_service']['status'] = 'active';
            $service['domains'][0]['status'] = 'dns_ready';
            foreach ($service['mailboxes'] as &$savedInbox) {
                $savedInbox['domain_id'] = 21;
                $savedInbox['local_part'] = strstr($savedInbox['email_address'], '@', true);
            }
            unset($savedInbox);
            if ($query['replacement_fixture'] === 'ready') {
                $service['mailboxes'][] = array_replace($service['mailboxes'][0], [
                    'id'=>33,'email_address'=>str_repeat('a', 48).'@first.example.invalid',
                    'local_part'=>str_repeat('a', 48),'last_error'=>null]);
            }
            $service['email_accounts'] = count($service['mailboxes']);
            $service['mail_forwarders'][0] = [
                'id'=>71,'service_id'=>11,'domain_id'=>21,'source_address'=>'sales@first.example.invalid',
                'destination_address'=>'info@first.example.invalid','status'=>'paused'];
        }
        if ($path === '/services/25') {
            $service['id'] = 25;
            $service['mailboxes'][1]['email_address'] = 'billing@second.example.invalid';
        }
        if ($path === '/services/11' && ($query['mail_profile'] ?? null) === 'split') {
            $service['mail_settings'] = array_replace($service['mail_settings'], [
                'smtp_port' => 587, 'imap_security' => 'SSL/TLS', 'smtp_security' => 'STARTTLS', 'pop_enabled' => false,
            ]);
        }
        if ($path === '/services/38') {
            $service['id'] = 38;
            $service['email_accounts'] = 32;
            $service['mail_forwarders'] = [['id'=>71,'service_id'=>38,'source_address'=>'orders@first.example.invalid','destination_address'=>'team128@first.example.invalid']];
            for ($id=101; $id<=130; $id++) {
                $service['mailboxes'][] = array_replace($email['mailboxes'][0], ['id'=>$id,
                    'service_id'=>38,'email_address'=>'team'.$id.'@first.example.invalid','last_error'=>null,'service_hold'=>$id === 128 ? 1 : 0]);
            }
            if (($query['feedback_fixture'] ?? null) === 'paged') {
                $data['mail_action_feedback'] = ['section'=>'business-email','type'=>'success','message'=>'Mailbox password updated.','mailbox_id'=>128];
            }
        }
        $emailSetupState = $input['emailSetupState'] ?? '';
        if ($path === '/services/11' && in_array($emailSetupState, ['queued', 'failed', 'awaiting_payment'], true)) {
            $service['status'] = $emailSetupState;
            $service['billing_status'] = $emailSetupState === 'awaiting_payment' ? 'unpaid' : 'current';
            $service['mailboxes'] = [];
            $service['last_error'] = 'Synthetic private email setup error.';
        }
        $forwardingSetup = $query['onboarding_mail_fixture'] ?? null;
        if ($path === '/services/11' && in_array($forwardingSetup, ['held','paused','enabled'], true)) {
            $service['email_accounts'] = 5;
            $service['parent_hold_service_id'] = $forwardingSetup === 'held' ? 10 : null;
            foreach ($service['mail_forwarders'] as &$savedForwarder) {
                $savedForwarder['status'] = $forwardingSetup === 'enabled' ? 'active' : 'paused';
            }
            unset($savedForwarder);
        }
        $data['showSavedEmailInventory'] = ($query['inventory_fixture'] ?? null) === 'owner';
        $data['emailDirectoryFilters'] = App\Services\EmailDirectorySearch::apply($service, $query['mailbox_search'] ?? null, $query['forwarder_search'] ?? null, $query['mailbox_state'] ?? null, $query['mailbox_domain'] ?? null, $query['mailbox_page'] ?? null, $data['mail_action_feedback']['mailbox_id'] ?? null,
            mailboxReference: $query['mailbox_reference'] ?? null, storageInput: $query['mailbox_storage'] ?? null, storage: $data['savedMailboxStorage'] ?? null);
        if ($path === '/services/22' && isset($query['first_homepage'])) {
            $service['domains'] = [];
            $service['website']['import_jobs'] = [];
            $data['onboarding'] = (new App\Services\OnboardingService())->serviceChecklist($service);
            $data['onboarding']['next_step']['homepages'] = [['id'=>75, 'name'=>'Summer studio & workshop']];
        }
        $content = $app->view()->renderStandalone('customer/service-detail', $data + ['service' => $service,
            'domainSearch' => $domainSearch, 'connectedDomains' => $connectedDomains,
            'onboarding' => (new App\Services\OnboardingService())->serviceChecklist($service)]);
    }
    $html = $app->view()->renderStandalone('layouts/app', $data + ['content' => $content, 'platformDisplayName' => 'SiteCritter']);
    echo json_encode(['html' => $html], JSON_THROW_ON_ERROR) . "\n";
}
