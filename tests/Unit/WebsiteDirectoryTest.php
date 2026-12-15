<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\WebsiteDirectory;
use App\View\SiteNavigationView;

$database = static function (): PDO {
    $pdo = new PDO('sqlite::memory:');
    $pdo->exec("CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER, service_type TEXT,
        name TEXT, status TEXT, plan_id INTEGER, parent_hold_service_id INTEGER);
        CREATE TABLE plans (id INTEGER PRIMARY KEY, builder_enabled INTEGER);
        CREATE TABLE websites (id INTEGER PRIMARY KEY, service_id INTEGER, name TEXT, builder_enrolled INTEGER);
        CREATE TABLE domains (id INTEGER PRIMARY KEY, customer_id INTEGER, service_id INTEGER, domain_name TEXT, is_primary INTEGER);
        INSERT INTO plans VALUES (1,1), (2,0);
        INSERT INTO services VALUES
            (101,1,'website_hosting','Pine 50%','active',1,NULL),
            (72,1,'website_hosting','Pine 500','active',2,NULL),
            (66,1,'website_hosting','Access on hold','active',1,101),
            (55,1,'website_hosting','Museum','active',1,NULL),
            (44,1,'website_hosting','Gallery','active',1,NULL),
            (33,1,'website_hosting','Order pending','queued',1,NULL),
            (18,2,'website_hosting','Private','active',1,NULL),
            (12,1,'email_service','Email service','active',1,NULL);
        INSERT INTO websites VALUES (1,101,'Blue_Lake',1),(2,72,'Blue lake',1),(3,66,'Primary',1),
            (4,55,'Bring your own site',0),(5,18,'Private studio',1);
        INSERT INTO domains VALUES (1,2,101,'other-owner.example.invalid',1),(2,1,101,'blue.example.invalid',1),
            (3,1,101,'second.example.invalid',1),(4,1,101,'alias.example.invalid',0)");
    return $pdo;
};
$find = static fn (PDO $pdo, array $query): array => WebsiteDirectory::find($pdo, 1, new Request('GET', '/websites', $query, [], '', []));

return [
    'Verify the source website before showing a scoped list and ignore untrusted source hints' => static function () use ($database, $find): void {
        $pdo = $database();
        $open = static fn (string $id): ?array => WebsiteDirectory::find($pdo, 1,
            new Request('GET', '/services/' . $id . '/switch-website', ['from' => '18'], [], '', [], [], ['id' => $id]));
        test_assert_same(null, $open('18'));
        test_assert_same(null, $open('12'));
        test_assert_same(null, $open('00101'));
        test_assert_same(101, $open('101')['source']);
        test_assert_same(null, $find($pdo, ['from' => '101'])['source']);
    },
    'Website search is literal and customer scoped, including the primary domain' => static function () use ($database, $find): void {
        $pdo = $database();
        $rows = $find($pdo, [])['sites'];
        test_assert_same([101,72,66,55,44,33], array_column($rows, 'id'));
        test_assert_same('blue.example.invalid', $rows[0]['domain']);
        foreach (['50%', '_', 'blue.example', '#101', '101'] as $q) {
            test_assert_same([101], array_column($find($pdo, ['q' => $q])['sites'], 'id'));
        }
        foreach (['other-owner', 'private', 'alias.example', 'email service'] as $q) {
            test_assert_same([], $find($pdo, ['q' => $q])['sites']);
        }
        foreach ([['q' => ['x']], ['q' => str_repeat('X', 121)], ['q' => "a\x00b"], ['older'=>'1','newer'=>'1'], ['newer'=>['2']], ['older'=>'0']] as $bad) {
            $view = $find($pdo, $bad);
            test_assert_true($view['notice'] !== '');
            test_assert_same([], $view['sites']);
        }
    },
    'Only offer the requested tool on eligible websites and never carry a record path' => static function () use ($database, $find): void {
        $pdo = $database();
        foreach (['builder'=>'/builder', 'redirects'=>'/builder/releases', 'articles'=>'/articles', 'media'=>'/media'] as $tool => $path) {
            $sites = $find($pdo, ['tool' => $tool])['sites'];
            test_assert_same([$path,null,null,null,null,null], array_column($sites, 'shortcut'));
        }
        test_assert_same(['/forms','/forms',null,'/forms',null,null], array_column($find($pdo, ['tool'=>'messages'])['sites'], 'shortcut'));
        test_assert_same(['#site-health'], array_unique(array_column($find($pdo, ['tool'=>'health'])['sites'], 'shortcut')));
        foreach (['../articles', 'messages/7', 'https://outside.invalid', ['builder']] as $invalid) {
            $view = $find($pdo, ['tool'=>$invalid]);
            test_assert_same('overview', $view['tool']);
            test_assert_same([null], array_values(array_unique(array_column($view['sites'], 'shortcut'))));
        }
    },
    'A website search pages both ways over gaps without skipping or repeating matches' => static function () use ($database, $find): void {
        $pdo = $database();
        $insert = $pdo->prepare("INSERT INTO services VALUES (?,1,'website_hosting','Studio','active',1,NULL)");
        for ($i = 1; $i <= 25; ++$i) {
            $insert->execute([200 + 3 * $i]);
        }
        $query = ['q' => 'studio', 'tool' => 'statistics'];
        $first = $find($pdo, $query);
        $second = $find($pdo, $query + ['older'=>(string) $first['older']]);
        $last = $find($pdo, $query + ['older'=>(string) $second['older']]);
        test_assert_same(null, $first['newer']);
        test_assert_same(null, $last['older']);
        test_assert_same(range(275,203,-3), array_column(array_merge($first['sites'],$second['sites'],$last['sites']), 'id'));
        test_assert_same($second, $find($pdo, $query + ['newer'=>(string) $last['newer']]));
        test_assert_same($first, $find($pdo, $query + ['newer'=>(string) $second['newer']]));
    },
    'The switcher stays out of staff, email and delegated customer sessions' => static function (): void {
        $customer = ['roles'=>['customer']];
        test_assert_true(str_contains(SiteNavigationView::switchLink(18, null, $customer, 'messages'), '/services/18/switch-website?tool=messages'));
        test_assert_same('', SiteNavigationView::switchLink(18, 'email_service', $customer, 'messages'));
        test_assert_same('', SiteNavigationView::switchLink(18, null, ['roles'=>['admin','customer']], 'builder'));
        test_assert_same('', SiteNavigationView::switchLink(18, null, $customer + ['support_mode'=>'admin_switch'], 'builder'));

        $identity = new class extends AuthService {
            public function __construct() {}
            public bool $delegated = false;
            public ?array $actor = null;
            public function user(): ?array { return $this->actor; }
            public function hasRole(string $role): bool { return in_array($role, $this->actor['roles'] ?? [], true); }
            public function inCustomerSupport(): bool { return $this->delegated; }
        };
        $app = new class($identity) extends Application {
            public function __construct(private readonly AuthService $identity) { parent::__construct([]); }
            public function auth(): AuthService { return $this->identity; }
        };
        $controller = new CustomerController($app);
        $session = $_SESSION ?? [];
        try {
            $request = new Request('GET', '/websites', [], [], '', []);
            $headers = new ReflectionProperty(Response::class, 'headers');
            foreach ([[null,'/login'], [['admin','customer'],'/admin'], [['staff'],'/login'], [['customer'],'/dashboard']] as [$roles,$location]) {
                $identity->actor = $roles === null ? null : ['customer_id'=>1,'roles'=>$roles];
                $identity->delegated = $roles === ['customer'];
                test_assert_same($location, $headers->getValue($controller->websites($request))['Location']);
            }
        } finally {
            $_SESSION = $session;
        }
    },
];
