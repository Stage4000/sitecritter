<?php
declare(strict_types=1);

use App\Services\CertificateExpiryQueue;

$fixture = static function (): PDO {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INT, service_type TEXT, status TEXT, parent_hold_service_id INT);
        CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INT, customer_id INT, domain_name TEXT);
        CREATE TABLE certificates(id INTEGER PRIMARY KEY, service_id INT, domain_id INT, common_name TEXT, status TEXT,
            provider TEXT, issued_at TEXT, expires_at TEXT, last_error TEXT);
        INSERT INTO services VALUES (1,10,'website_hosting','active',NULL),(2,20,'website_hosting','active',NULL),
            (3,10,'website_hosting','active',2),(4,10,'email_service','active',NULL),(5,10,'website_hosting','suspended',NULL);
        INSERT INTO domains VALUES (11,1,10,'right.example'),(12,1,20,'foreign.example'),(13,2,20,'other.example'),
            (14,3,10,'held.example'),(15,4,10,'mail.example'),(16,5,10,'suspended.example');");
    return $pdo;
};

return [
    'saved expiry review includes exact UTC boundaries and excludes simulated or stale scope' => static function () use ($fixture): void {
        $pdo=$fixture();
        $pdo->exec("INSERT INTO certificates VALUES
            (1,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-07 22:00:00','never disclose this'),
            (2,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2027-01-06 22:00:00',NULL),
            (3,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2027-01-06 22:00:01',NULL),
            (4,1,11,'right.example','active','internal-simulated','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (5,1,11,'right.example','active','acme-dns01-certbot',NULL,'2026-12-09 00:00:00',NULL),
            (6,1,11,'right.example','failed','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (7,1,13,'other.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (8,1,12,'foreign.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (9,3,14,'held.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (10,4,15,'mail.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (11,5,16,'suspended.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (12,1,11,'changed.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (13,1,11,'right.example','active','acme-dns01-certbot','2026-12-20 00:00:00','2026-12-09 00:00:00',NULL)");
        $now = new DateTimeImmutable('2026-12-07 14:00:00-08:00');
        $pdo->exec('PRAGMA query_only=ON');
        $listing=CertificateExpiryQueue::listing($pdo,$now,1);
        test_assert_same(2,CertificateExpiryQueue::count($pdo,$now));
        test_assert_same([1,2],array_column($listing['records'],'id'));
        test_assert_same([true,false],array_column($listing['records'],'expired'));
        test_assert_true(!str_contains(json_encode($listing, JSON_THROW_ON_ERROR),'never disclose'));
    },
    'expiry review bounds pages and keeps tied dates in deterministic order' => static function () use ($fixture): void {
        $pdo=$fixture();
        $add=$pdo->prepare("INSERT INTO certificates VALUES (?,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-10 00:00:00',NULL)");
        foreach (range(47,1) as $id) {$add->execute([$id]);}
        $now = new DateTimeImmutable('2026-12-07T22:00:00Z');
        $first=CertificateExpiryQueue::listing($pdo,$now,1);
        $last=CertificateExpiryQueue::listing($pdo,$now,9999);
        test_assert_same(range(1,40),array_column($first['records'],'id'));
        test_assert_same(range(41,47),array_column($last['records'],'id'));
        test_assert_same([47,2,2],[$last['total'],$last['page'],$last['lastPage']]);
    },
    'staff expiry route is read-only and preserves the exact service and certificate link' => static function () use ($fixture): void {
        $pdo=$fixture();
        $pdo->exec("INSERT INTO certificates VALUES
            (9,1,11,'right.example','active','acme-dns01-certbot','2002-01-01 00:00:00','2002-02-01 00:00:00','PRIVATE DIAGNOSTIC')");
        $pdo->exec('PRAGMA query_only=ON');
        $auth=new class extends App\Services\AuthService {
            public bool $admin=false;
            public function __construct() {}
            public function user(): ?array { return ['id'=>10]; }
            public function hasRole(string $role): bool { return $this->admin && $role==='admin'; }
        };
        $database=new class($pdo) extends App\Database\Database {
            public function __construct(private readonly PDO $fixture) {}
            public function pdo(): PDO { return $this->fixture; }
        };
        $app=new class($auth,$database) extends App\Application {
            public int $reads=0;
            public function __construct(private readonly App\Services\AuthService $fixtureAuth, private readonly App\Database\Database $fixtureDb) { parent::__construct([]); }
            public function auth(): App\Services\AuthService { return $this->fixtureAuth; }
            public function db(): App\Database\Database {$this->reads++; return $this->fixtureDb;}
            public function render(string $template, array $data=[], int $status=200): App\Http\Response {
                test_assert_same('admin/certificate-expiry',$template);
                ['records'=>$records,'total'=>$total,'page'=>$page,'lastPage'=>$lastPage]=$data;
                ob_start();
                try {
                    require dirname(__DIR__,2).'/views/admin/certificate-expiry.php';
                    $content=(string) ob_get_contents();
                } finally { ob_end_clean(); }
                return new App\Http\Response($content,$status);
            }
        };
        $original=$_SESSION??null;
        $_SESSION=[];
        try {
            $controller=new App\Controllers\AdminController($app);
            $request=new App\Http\Request('GET','/admin/certificates/expiring',['page'=>['bad']],[],'',[],[],[]);
            $controller->expiringCertificates($request);
            test_assert_same(0,$app->reads);
            $auth->admin=true;
            $response=$controller->expiringCertificates($request);
            $html=(new ReflectionProperty($response,'body'))->getValue($response);
            test_assert_true(str_contains($html,'/admin/services/1#certificate-9'));
            test_assert_true(str_contains($html,'do not tell you which certificate a public site serves'));
            test_assert_true(str_contains($html,'Expired on record'));
            test_assert_true(!str_contains($html,'PRIVATE DIAGNOSTIC') && !str_contains($html,'<form'));
            test_assert_same('private, no-store',(new ReflectionProperty($response,'headers'))->getValue($response)['Cache-Control']);
        } finally {
            if ($original===null) {unset($_SESSION);}
            else {$_SESSION=$original;}
        }
    },
];
