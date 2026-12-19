<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\WebsiteDirectory;
use App\Services\WebsiteDirectoryPages;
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
$pages = static function (PDO $pdo): void {
    $pdo->exec("CREATE TABLE website_pages (id INTEGER PRIMARY KEY, website_id INTEGER, title TEXT, slug TEXT,
        is_homepage INTEGER, updated_at TEXT, current_revision_id INTEGER);
        CREATE TABLE website_page_revisions (id INTEGER PRIMARY KEY, page_id INTEGER);
        INSERT INTO website_pages VALUES
            (7,1,'Home','/',1,'2026-08-18 02:03:04',107),
            (8,1,'Our work','/work',0,'2026-08-19 02:03:04',108),
            (9,5,'Another customer','/',1,'2026-08-30 02:03:04',109),
            (10,3,'Held page','/',1,'2026-08-30 02:03:04',110);
        INSERT INTO website_page_revisions VALUES (107,7),(108,8),(109,9),(110,10)");
};

return [
    'Verify the source website before showing a scoped list and ignore untrusted source hints' => static function () use ($database, $find): void {
        $pdo = $database();
        $open = static fn (string $id): ?array => WebsiteDirectory::find($pdo, 1,
            new Request('GET', '/services/' . $id . '/switch-website', ['from' => '18'], [], '', [], [], ['id' => $id]));
        test_assert_same(null, $open('18'));
        test_assert_same(null, $open('12'));
        test_assert_same(null, $open('00101'));
        test_assert_same(101, $open('101')['source']);
        test_assert_same('list', $open('101')['layout']);
        test_assert_same('cards', $find($pdo, [])['layout']);
        test_assert_same(null, $find($pdo, ['from' => '101'])['source']);
    },
    'The scoped Back link preserves only the allowed original website tool' => static function () use ($database, $find): void {
        $pdo = $database();
        $open = static fn (string $id, array $query): ?array => WebsiteDirectory::find($pdo, 1,
            new Request('GET', '/services/' . $id . '/switch-website', $query, [], '', [], [], ['id' => $id]));
        $query = ['from_tool' => 'messages', 'tool' => 'builder', 'q' => 'Pine 500',
            'return' => 'https://outside.invalid', 'message' => '11'];
        $view = $open('101', $query);
        test_assert_same('builder', $view['tool']);
        test_assert_same('messages', $view['from_tool']);
        test_assert_same('Back to Messages', $view['back_label']);
        test_assert_same('/services/101/forms', $view['back_url']);
        test_assert_same([72], array_column($view['sites'], 'id'), 'The origin does not depend on current results.');
        test_assert_same('/services/101#site-health', $open('101', ['from_tool' => 'health'])['back_url']);
        test_assert_same('/services/101/builder', $open('101', ['from_tool' => 'builder'])['back_url']);
        foreach (['https://outside.invalid', 'messages/11', '../forms', ['messages'], null] as $invalid) {
            $fallback = $open('101', ['from_tool' => $invalid, 'tool' => 'messages']);
            test_assert_same('messages', $fallback['tool']);
            test_assert_same('overview', $fallback['from_tool']);
            test_assert_same('/services/101', $fallback['back_url']);
        }
        test_assert_same('/services/66', $open('66', $query)['back_url'], 'Held sites return to overview.');
        test_assert_same('/services/44', $open('44', $query)['back_url'], 'Messages needs a site record.');
        test_assert_same('/services/72', $open('72', ['from_tool' => 'builder'])['back_url'], 'Builder needs an eligible plan.');
        test_assert_same(null, $open('18', $query), 'Another customer cannot be the origin.');
        test_assert_same('/dashboard#websites', $find($pdo, $query)['back_url']);
        test_assert_same('overview', $find($pdo, $query)['from_tool']);
    },
    'Website search is literal and customer scoped, including the primary domain' => static function () use ($database, $find): void {
        $pdo = $database();
        $pdo->exec("UPDATE services SET name = 'Museum #101' WHERE id = 55");
        $rows = $find($pdo, [])['sites'];
        test_assert_same([101,72,66,55,44,33], array_column($rows, 'id'));
        test_assert_same('blue.example.invalid', $rows[0]['domain']);
        foreach (['50%', '_', 'blue.example', '#101'] as $q) {
            test_assert_same([101], array_column($find($pdo, ['q' => $q])['sites'], 'id'));
        }
        test_assert_same([101,55], array_column($find($pdo, ['q' => '101'])['sites'], 'id'));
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
        test_assert_same([], $first['position']);
        test_assert_same(['older' => $first['older']], $second['position']);
        $second['position'] = ['newer' => $last['newer']];
        $first['position'] = ['newer' => $second['newer']];
        test_assert_same($second, $find($pdo, $query + ['newer'=>(string) $last['newer']]));
        test_assert_same($first, $find($pdo, $query + ['newer'=>(string) $second['newer']]));
    },
    'Website filters precede pagination and cannot grant a shortcut or broaden customer scope' => static function () use ($find, $database): void {
        $pdo = $database();
        $ids = static fn (array $options): array => array_column($find($pdo, $options)['sites'], 'id');
        test_assert_same([101], $ids(['show' => 'builder']));
        test_assert_same([33], $ids(['show' => 'setup']));
        test_assert_same([66], $ids(['show' => 'attention']));
        test_assert_same([], $ids(['show' => 'setup', 'q' => 'Pine']));
        test_assert_same([], $find($pdo, [])['activity']);
        foreach (['../../', ['builder'], '1 OR 1=1'] as $bad) {
            $view = $find($pdo, ['show' => $bad, 'layout' => $bad]);
            test_assert_same('all', $view['show']);
            test_assert_same('cards', $view['layout']);
            test_assert_same([101,72,66,55,44,33], array_column($view['sites'], 'id'));
        }
        $insert = $pdo->prepare("INSERT INTO services VALUES (?,1,'website_hosting','Order',?,1,NULL)");
        for ($id = 200; $id < 226; ++$id) {
            $insert->execute([$id, $id % 2 ? 'provisioning' : 'suspended']);
        }
        $options = ['show' => 'attention', 'tool' => 'builder'];
        $first = $find($pdo, $options);
        test_assert_same(range(224,202,-2), $ids($options));
        test_assert_same([200,66], $ids(['older' => (string) $first['older']] + $options));
        test_assert_same(array_fill(0, 12, null), array_column($first['sites'], 'shortcut'));
    },
    'Website cards distinguish the homepage from the most recent saved page without reading page content' => static function () use ($find, $database, $pages): void {
        $pdo = $database();
        $pages($pdo);
        $activity = $find($pdo, [])['activity'];
        test_assert_same([101], array_keys($activity));
        test_assert_same(2, $activity[101]['count']);
        test_assert_same(107, $activity[101]['home']['revision']);
        test_assert_same(8, $activity[101]['recent']['id']);
        test_assert_same('Our work', $activity[101]['recent']['title']);
        test_assert_same('2026-08-19', $activity[101]['recent']['updated']->format('Y-m-d'));
        test_assert_same([], $find($pdo, ['layout' => 'list'])['activity']);
        test_assert_same([], $find($pdo, ['q' => 'Museum'])['activity']);
        $pdo->exec("UPDATE website_pages SET updated_at = '2026-08-18 02:03:04'");
        test_assert_same(7, $find($pdo, [])['activity'][101]['recent']['id']);
        $pdo->exec('DELETE FROM website_pages WHERE website_id = 1');
        test_assert_same(['count' => 0, 'home' => null, 'recent' => null], $find($pdo, [])['activity'][101]);
    },
    'Website metadata rejects ambiguous homes, foreign revisions, moved sites, revoked access and delegated sessions' => static function () use ($database, $pages): void {
        $pdo = $database();
        $pages($pdo);
        $read = static fn (): array => WebsiteDirectoryPages::read($pdo, 1, [101 => 1, 72 => 2, 66 => 3, 55 => 4, 18 => 5]);
        test_assert_same([], WebsiteDirectoryPages::read($pdo, 1, [101 => 5]));
        test_assert_same([101], array_keys($read()));
        $pdo->exec("UPDATE website_pages SET is_homepage = 1, slug = '/' WHERE id = 8");
        test_assert_same(null, $read()[101]['home']);
        $pdo->exec("UPDATE website_pages SET is_homepage = 0, slug = '/work', current_revision_id = 107 WHERE id = 8;
            UPDATE website_pages SET current_revision_id = 109 WHERE id = 7");
        test_assert_same(['count' => 2, 'home' => null, 'recent' => null], $read()[101]);
        $saved = $_SESSION ?? [];
        try {
            $_SESSION['customer_support_session'] = 1;
            test_assert_same([], $read());
            $_SESSION = ['admin_customer_preview' => 1];
            test_assert_same([], $read());
        } finally {
            $_SESSION = $saved;
        }
        $pdo->exec('UPDATE services SET customer_id = 2 WHERE id = 101');
        test_assert_same([], $read());
        $pdo->exec("UPDATE services SET customer_id = 1, status = 'suspended' WHERE id = 101");
        test_assert_same([], $read());
    },
    'The switcher stays out of staff, email and delegated customer sessions' => static function (): void {
        $customer = ['roles'=>['customer']];
        test_assert_true(str_contains(SiteNavigationView::switchLink(18, null, $customer, 'messages'), '/services/18/switch-website?tool=messages&amp;from_tool=messages'));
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
