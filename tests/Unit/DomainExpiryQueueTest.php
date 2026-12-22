<?php

declare(strict_types=1);

use App\Services\DomainExpiryQueue;

function domain_expiry_fixture(bool $moreMissing = false, bool $failedUpdates = false): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE services (id INTEGER PRIMARY KEY, customer_id INTEGER);
        INSERT INTO services VALUES (10,1),(20,2);
        CREATE TABLE domains (id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, domain_name TEXT,
            registrar_provider TEXT, registrar_status TEXT, expires_at TEXT, registrar_last_error TEXT);
        INSERT INTO domains VALUES
            (1,10,1,'past.example.invalid','namesilo','expired','2026-12-07 20:00:00','PRIVATE REGISTRAR DIAGNOSTIC'),
            (2,10,1,'window-edge.example.invalid','namesilo','active','2027-01-07 23:59:59',NULL),
            (3,10,1,'too-far.example.invalid','namesilo','active','2027-01-08 00:00:00',NULL),
            (4,10,2,'foreign-binding.example.invalid','namesilo','active','2026-12-15 00:00:00',NULL),
            (5,10,1,'no-provider.example.invalid','','active','2026-12-15 00:00:00',NULL),
            (6,10,1,'unconfirmed.example.invalid','namesilo','pending','2026-12-15 00:00:00',NULL),
            (7,10,1,'invalid-date.example.invalid','namesilo','active','0000-00-00 00:00:00',NULL),
            (8,10,1,'missing-date.example.invalid','namesilo','active',NULL,NULL)");
    $insert = $pdo->prepare("INSERT INTO domains VALUES (?,20,2,?,'namesilo','active','2026-12-07 21:00:00',NULL)");
    foreach (range(10,39) as $id) {
        $insert->execute([$id,'sample-'.$id.'.example.invalid']);
    }
    if ($moreMissing) {
        $insert = $pdo->prepare("INSERT INTO domains VALUES (?,20,2,?,'namesilo','active',NULL,NULL)");
        foreach (range(40,69) as $id) {
            $insert->execute([$id, 'missing-' . $id . '.example.invalid']);
        }
        $pdo->exec("INSERT INTO domains VALUES
            (70,10,2,'foreign-missing.example.invalid','namesilo','active',NULL,NULL),
            (71,10,1,'external-missing.example.invalid','','active',NULL,NULL),
            (72,10,1,'pending-missing.example.invalid','namesilo','pending',NULL,NULL)");
    }
    if ($failedUpdates) {
        $pdo->exec("INSERT INTO domains VALUES
            (80,10,1,'later-failure.example.invalid','namesilo','active','2027-08-18 00:00:00','PRIVATE LATER DIAGNOSTIC'),
            (81,10,1,'unknown-failure.example.invalid','namesilo','active',NULL,'PRIVATE MISSING DIAGNOSTIC'),
            (82,10,2,'foreign-failure.example.invalid','namesilo','active','2027-08-18 00:00:00','PRIVATE FOREIGN DIAGNOSTIC'),
            (83,10,1,'pending-failure.example.invalid','namesilo','pending','2027-08-18 00:00:00','PRIVATE PENDING DIAGNOSTIC'),
            (84,10,1,'empty-failure.example.invalid','namesilo','active','2027-08-18 00:00:00',' '),
            (85,10,1,'external-failure.example.invalid','','active','2027-08-18 00:00:00','PRIVATE EXTERNAL DIAGNOSTIC')");
        $later = $pdo->prepare("INSERT INTO domains VALUES(?,20,2,?,'namesilo','active','2027-09-18 00:00:00','PRIVATE QUEUE DIAGNOSTIC')");
        foreach (range(90,119) as $id) {
            $later->execute([$id, 'failed-update-' . $id . '.example.invalid']);
        }
    }
    $pdo->exec('PRAGMA query_only=ON');
    return $pdo;
}

function domain_expiry_windows_fixture(): PDO
{
    $pdo = domain_expiry_fixture(false, true);
    $pdo->exec('PRAGMA query_only=OFF');
    $insert = $pdo->prepare("INSERT INTO domains VALUES (?,10,1,?,'namesilo','active',?,NULL)");
    foreach ([
        120 => '2026-12-08', 121 => '2026-12-08 23:59:59',
        122 => '2026-12-09', 123 => '2026-12-15 23:59:59',
        124 => '2026-12-16', 125 => '2027-01-07',
        126 => '2027-01-08', 127 => '2026-12-08 24:00:00',
    ] as $id => $date) {
        $insert->execute([$id, 'studio-' . $id . '.example.invalid', $date]);
    }
    $pdo->exec('PRAGMA query_only=ON');
    return $pdo;
}

return [
    'Domain review groups every usable saved date once before pagination, including date-only boundaries' => static function (): void {
        $pdo = domain_expiry_windows_fixture();
        $now = new DateTimeImmutable('2026-12-07T17:00:00-08:00');
        $windows = ['passed'=>31, 'today'=>2, 'next-7-days'=>2, 'days-8-30'=>3];
        test_assert_same(38, DomainExpiryQueue::count($pdo, $now));
        $seen = [];
        foreach (['passed'=>[1, ...range(10,39)], 'today'=>[120,121], 'next-7-days'=>[122,123], 'days-8-30'=>[124,125,2]] as $view => $expected) {
            $filter = DomainExpiryQueue::filter($view);
            test_assert_same($view, $filter);
            $list = DomainExpiryQueue::listing($pdo, $now, 1, $filter);
            test_assert_same('2026-12-08', $list['reviewDay']);
            test_assert_same($windows, $list['deadlines']);
            test_assert_same(count($expected), $list['total']);
            test_assert_same($windows[$view], DomainExpiryQueue::count($pdo, $now, $filter));
            $ids = array_column($list['records'], 'id');
            if ($list['lastPage'] > 1) {
                $last = DomainExpiryQueue::listing($pdo, $now, 999, $filter);
                test_assert_same(2, $last['page']);
                test_assert_same($windows, $last['deadlines']);
                $ids = [...$ids, ...array_column($last['records'], 'id')];
            }
            test_assert_same($expected, $ids);
            test_assert_true(array_intersect($ids, $seen) === []);
            $seen = [...$seen, ...$ids];
        }
        $last = DomainExpiryQueue::listing($pdo, $now, 2);
        test_assert_same([-1,0,0,1,7,8,30,30], array_column($last['records'], 'daysUntil'));
        $tomorrow = DomainExpiryQueue::listing($pdo, $now->modify('+1 day'), 1, 'days-8-30');
        test_assert_same([125,2,126,3], array_column($tomorrow['records'], 'id'));
        test_assert_same('due', DomainExpiryQueue::filter(['today']));
        test_assert_same('due', DomainExpiryQueue::filter('next-7-days '));
    },
    'Domain expiry queue and metric match, week-boundary, stable pagination, ownership and error projection' => static function (): void {
        $pdo = domain_expiry_fixture();
        $now = new DateTimeImmutable('2026-12-07T17:00:00-08:00');
        $first = DomainExpiryQueue::listing($pdo, $now, 1);
        $last = DomainExpiryQueue::listing($pdo, $now, 999);
        test_assert_same(32, DomainExpiryQueue::count($pdo, $now));
        test_assert_same(32,$first['total']);
        test_assert_same(2,$first['lastPage']);
        test_assert_same([1, ...range(10,38)],array_column($first['records'],'id'));
        test_assert_same(2,$last['page']);
        test_assert_same([39,2],array_column($last['records'],'id'));
        test_assert_same(['id'=>1,'serviceId'=>10,'name'=>'past.example.invalid','date'=>'2026-12-07',
            'past'=>true,'refreshFailed'=>true,'daysUntil'=>-1],$first['records'][0]);
        test_assert_same(false,$last['records'][1]['past']);
        test_assert_true(!str_contains((string) json_encode($first),'PRIVATE REGISTRAR DIAGNOSTIC'));
        test_assert_same(38,(int)$pdo->query('SELECT COUNT(*) FROM domains')->fetchColumn());
    },
    'Missing saved expiry includes legacy zero dates and nulls, not the due queue or foreign records' => static function (): void {
        $pdo = domain_expiry_fixture(true);
        $now = new DateTimeImmutable('2026-12-07T17:00:00-08:00');
        $first = DomainExpiryQueue::listing($pdo, $now, 1, 'missing');
        $last = DomainExpiryQueue::listing($pdo, $now, 99, 'missing');
        test_assert_same(32, DomainExpiryQueue::count($pdo, $now, 'missing'));
        test_assert_same(32, DomainExpiryQueue::count($pdo, $now));
        test_assert_same([7,8,...range(40,67)], array_column($first['records'], 'id'));
        test_assert_same([68,69], array_column($last['records'], 'id'));
        test_assert_same([32,2,2], [$last['total'],$last['page'],$last['lastPage']]);
        test_assert_same(['id'=>7,'serviceId'=>10,'name'=>'invalid-date.example.invalid','date'=>null,
            'past'=>false,'refreshFailed'=>false,'daysUntil'=>null], $first['records'][0]);
        test_assert_same('due', DomainExpiryQueue::filter(['missing']));
        test_assert_same('due', DomainExpiryQueue::filter('future'));
    },
    'impossible saved expiry dates are actionable and never inflate the due metric' => static function (): void {
        $pdo = domain_expiry_fixture();
        $pdo->exec('PRAGMA query_only=OFF');
        $insert = $pdo->prepare("INSERT INTO domains VALUES (?,10,1,?,'namesilo','active',?,NULL)");
        foreach ([100=>'2026-02-30 00:00:00', 101=>'2026-06-00 12:00:00', 102=>'2026-12-03 24:00:00',
            103=>'2026-11-31', 104=>'2026-12-03 16:39:00Z', 105=>'2024-02-29'] as $id=>$date) {
            $insert->execute([$id,'saved-'.$id.'.example.invalid',$date]);
        }
        $pdo->exec('PRAGMA query_only=ON');
        $now = new DateTimeImmutable('2026-12-08T01:00:00Z');
        $due = DomainExpiryQueue::listing($pdo,$now,1);
        $missing = DomainExpiryQueue::listing($pdo,$now,1,'missing');
        test_assert_same(33,DomainExpiryQueue::count($pdo,$now));
        test_assert_same(33,$due['total']);
        test_assert_same(105,$due['records'][0]['id']);
        test_assert_same(7,$missing['total']);
        test_assert_same([7,8,100,101,102,103,104],array_column($missing['records'],'id'));
        test_assert_same([null,null,null,null,null,null,null],array_column($missing['records'],'date'));
    },
    'Failed registrar updates are visible even outside the expiry window without raw diagnostics' => static function (): void {
        $pdo = domain_expiry_fixture(false, true);
        $now = new DateTimeImmutable('2026-12-08T01:00:00Z');
        $first = DomainExpiryQueue::listing($pdo, $now, 1, 'update-failed');
        $last = DomainExpiryQueue::listing($pdo, $now, 200, 'update-failed');
        test_assert_same(33, DomainExpiryQueue::count($pdo, $now, 'update-failed'));
        test_assert_same([81,1,80,...range(90,116)],array_column($first['records'],'id'));
        test_assert_same([117,118,119],array_column($last['records'],'id'));
        test_assert_same([null,'2026-12-07','2027-08-18'],array_slice(array_column($first['records'],'date'),0,3));
        test_assert_same([true,true,true],array_slice(array_column($first['records'],'refreshFailed'),0,3));
        test_assert_same(32, DomainExpiryQueue::count($pdo, $now));
        test_assert_true(!str_contains((string) json_encode($first),'PRIVATE'));
        test_assert_true(!str_contains((string) json_encode($last),'PRIVATE'));
        test_assert_same('update-failed',DomainExpiryQueue::filter('update-failed'));
        test_assert_same('due',DomainExpiryQueue::filter(['update-failed']));
    },
    'Domain expiry page keeps regular admins read-only and distinguishes unavailable from empty' => static function (): void {
        $pdo = domain_expiry_fixture(true, true);
        $db = new class($pdo) extends App\Database\Database {
            public function __construct(private PDO $fixture) {}
            public function pdo(): PDO { return $this->fixture; }
        };
        $auth = new class extends App\Services\AuthService {
            public bool $allowed = false;
            public function __construct() {}
            public function user(): ?array { return ['id'=>1]; }
            public function hasRole(string $role): bool { return $this->allowed && $role === 'admin'; }
        };
        $app = new class($auth, $db) extends App\Application {
            public bool $unavailable = false;
            public int $reads=0;
            public function __construct(private App\Services\AuthService $fixtureAuth, private App\Database\Database $fixtureDb) { parent::__construct([]); }
            public function auth(): App\Services\AuthService { return $this->fixtureAuth; }
            public function db(): App\Database\Database {
                $this->reads++;
                if ($this->unavailable) { throw new RuntimeException('PRIVATE DB DIAGNOSTIC'); }
                return $this->fixtureDb;
            }
            public function render(string $template, array $data = [], int $status = 200): App\Http\Response {
                test_assert_same('admin/domain-expiry',$template);
                extract($data, EXTR_SKIP);
                ob_start();
                try {
                    require dirname(__DIR__,2).'/views/admin/domain-expiry.php';
                    $content = (string) ob_get_contents();
                } finally { ob_end_clean(); }
                return new App\Http\Response($content, $status);
            }
        };
        $session = $_SESSION ?? null;
        $_SESSION = [];
        try {
            $controller = new App\Controllers\AdminController($app);
            $request = new App\Http\Request('GET','/admin/domains/expiring',['page'=>['bad']],[],'',[],[],[]);
            $controller->expiringDomains($request);
            test_assert_same(0,$app->reads);
            $auth->allowed = true;
            $response = $controller->expiringDomains($request);
            $body = (new ReflectionProperty($response,'body'))->getValue($response);
            foreach (['/admin/services/10#domain-1','last registrar update could not confirm','not live registrar results'] as $word) {
                test_assert_true(str_contains($body,$word),$word);
            }
            test_assert_true(!str_contains($body,'PRIVATE') && !str_contains($body,'<form'));
            test_assert_same('private, no-store',(new ReflectionProperty($response,'headers'))->getValue($response)['Cache-Control']);
            $missing = new App\Http\Request('GET','/admin/domains/expiring',['view'=>'missing','page'=>'2'],[],'',[],[],[]);
            $response = $controller->expiringDomains($missing);
            $body = (new ReflectionProperty($response,'body'))->getValue($response);
            foreach (['?view=missing" aria-current="page"', 'No usable expiry date is saved',
                '/admin/services/20#domain-68', 'Page 2 of 2', 'Previous page'] as $word) {
                test_assert_true(str_contains($body, $word), $word);
            }
            test_assert_true(!str_contains($body, '<time') && !str_contains($body,'PRIVATE'));
            $failed = new App\Http\Request('GET','/admin/domains/expiring',['view'=>'update-failed','page'=>'2'],[],'',[],[],[]);
            $response = $controller->expiringDomains($failed);
            $body = (new ReflectionProperty($response,'body'))->getValue($response);
            foreach (['?view=update-failed" aria-current="page"', 'can leave an older expiry date on record',
                '/admin/services/20#domain-117', 'Page 2 of 2', '?view=update-failed"'] as $word) {
                test_assert_true(str_contains($body, $word), $word);
            }
            test_assert_true(!str_contains($body, 'PRIVATE') && !str_contains($body, '<form'));
            $passed = new App\Http\Request('GET','/admin/domains/expiring',['view'=>'passed'],[],'',[],[],[]);
            $response = $controller->expiringDomains($passed);
            $body = (new ReflectionProperty($response,'body'))->getValue($response);
            foreach (['?view=passed" aria-current="page"', '?view=passed&amp;page=2', '?view=today',
                '?view=next-7-days', '?view=days-8-30', 'Calendar days from'] as $word) {
                test_assert_true(str_contains($body, $word), $word);
            }
            test_assert_true(!str_contains($body, 'PRIVATE') && !str_contains($body, '<form'));
            $app->unavailable = true;
            $response = $controller->expiringDomains($request);
            $body = (new ReflectionProperty($response,'body'))->getValue($response);
            test_assert_same(503,(new ReflectionProperty($response,'status'))->getValue($response));
            test_assert_true(str_contains($body,'could not be loaded') && !str_contains($body,'No matching'));
            test_assert_true(!str_contains($body,'PRIVATE'));
        } finally {
            if ($session === null) { unset($_SESSION); }
            else { $_SESSION = $session; }
        }
    },
];
