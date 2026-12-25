<?php
declare(strict_types=1);

use App\Services\CertificateExpiryQueue;

$fixture = static function (): PDO {
    $pdo = class_exists(\Pdo\Sqlite::class)
        ? new \Pdo\Sqlite('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION])
        : new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE services(id INTEGER PRIMARY KEY, customer_id INT, service_type TEXT, status TEXT, parent_hold_service_id INT, suspension_reason TEXT);
        CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INT, customer_id INT, domain_name TEXT);
        CREATE TABLE certificates(id INTEGER PRIMARY KEY, service_id INT, domain_id INT, common_name TEXT, status TEXT,
            provider TEXT, issued_at TEXT, expires_at TEXT, last_error TEXT);
        CREATE TABLE jobs(id INTEGER PRIMARY KEY, type TEXT, payload_json TEXT, status TEXT NOT NULL DEFAULT 'completed');
        CREATE TABLE job_attempts(id INTEGER PRIMARY KEY,job_id INT,status TEXT,finished_at TEXT,error_message TEXT);
        INSERT INTO services (id,customer_id,service_type,status,parent_hold_service_id)
            VALUES (1,10,'website_hosting','active',NULL),(2,20,'website_hosting','active',NULL),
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
        $expired = CertificateExpiryQueue::listing($pdo,$now,99,'expired');
        test_assert_same([1],array_column($expired['records'],'id'));
        test_assert_same([1,1,1],[$expired['total'],$expired['page'],$expired['lastPage']]);
        test_assert_same('all',CertificateExpiryQueue::filter(['expired']));
        test_assert_same('all',CertificateExpiryQueue::filter('unknown'));
        test_assert_true(!str_contains(json_encode($listing, JSON_THROW_ON_ERROR),'never disclose'));
    },
    'Incomplete certificate dates are visible separately and never counted as verified expiries' => static function () use ($fixture): void {
        $pdo = $fixture();
        $pdo->exec("INSERT INTO certificates VALUES
            (1,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-09 00:00:00',NULL),
            (2,1,11,'right.example','active','acme-dns01-certbot',NULL,'2026-12-08 00:00:00','private error'),
            (3,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00',NULL,NULL),
            (4,1,11,'right.example','active','acme-dns01-certbot','2026-12-10 00:00:00','2026-12-09 00:00:00',NULL),
            (5,1,11,'right.example','active','acme-dns01-certbot','2026-12-09 00:00:00','2026-12-11 00:00:00',NULL),
            (6,1,12,'foreign.example','active','acme-dns01-certbot',NULL,NULL,NULL),
            (7,1,11,'right.example','active','internal-simulated',NULL,NULL,NULL),
            (8,5,16,'suspended.example','active','acme-dns01-certbot',NULL,NULL,NULL)");
        $pdo->prepare("INSERT INTO jobs VALUES(41,'ssl.renew_certificate',?,'failed')")->execute([json_encode(["certificate_id"=>2,"service_id"=>1,"domain_id"=>11], JSON_THROW_ON_ERROR)]);
        $pdo->exec("INSERT INTO job_attempts VALUES(1,41,'failed','2026-12-07 21:45:00','private attempt')");
        $pdo->exec('PRAGMA query_only=ON');
        $now = new DateTimeImmutable('2026-12-07T22:00:00Z');
        $filter = CertificateExpiryQueue::filter('incomplete-dates');
        test_assert_same('incomplete-dates',$filter);
        $evidence = CertificateExpiryQueue::listing($pdo,$now,1,$filter);
        test_assert_same([3,2,4,5],array_column($evidence['records'],'id'));
        test_assert_same([null,null,null,null],array_column($evidence['records'],'expiresAt'));
        test_assert_same([false,false,false,false],array_column($evidence['records'],'expired'));
        test_assert_same([null,41,null,null],array_column($evidence['records'],'renewalJobId'));
        test_assert_same(4,CertificateExpiryQueue::count($pdo,$now,$filter));
        test_assert_same([1],array_column(CertificateExpiryQueue::listing($pdo,$now,1)['records'],'id'));
        test_assert_true(!str_contains(json_encode($evidence,JSON_THROW_ON_ERROR),'private'));
    },
    'Near-term expiry review separates expired records and caps the exact UTC ten-day window' => static function () use ($fixture): void {
        $pdo = $fixture();
        $insert = $pdo->prepare("INSERT INTO certificates VALUES (?,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00',?,NULL)");
        foreach (['2026-12-07 21:59:59','2026-12-07 22:00:00','2026-12-07 22:00:01','2026-12-17 22:00:00','2026-12-17 22:00:01'] as $i => $expires) {
            $insert->execute([$i+1,$expires]);
        }
        $pdo->exec('PRAGMA query_only=ON');
        $now = new DateTimeImmutable('2026-12-07 14:00:00-08:00');
        $filter = CertificateExpiryQueue::filter('next-10-days');
        test_assert_same('next-10-days',$filter);
        $near = CertificateExpiryQueue::listing($pdo,$now,1,$filter);
        test_assert_same([3,4],array_column($near['records'],'id'));
        test_assert_same(2,CertificateExpiryQueue::count($pdo,$now,$filter));
        test_assert_same([false,false],array_column($near['records'],'expired'));
        test_assert_same([1,2],array_column(CertificateExpiryQueue::listing($pdo,$now,1,'expired')['records'],'id'));
    },
    'Expiry review shows the latest failed renewal from the exact job and clears it after success' => static function () use ($fixture): void {
        $pdo = $fixture();
        $pdo->exec("INSERT INTO certificates VALUES
            (1,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-10 00:00:00',NULL),
            (2,2,13,'other.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-11 00:00:00',NULL)");
        $job = $pdo->prepare('INSERT INTO jobs (id,type,payload_json) VALUES (?,?,?)');
        foreach ([[3,'ssl.renew_certificate','{"certificate_id":1}'],[4,'ssl.request','{"certificate_id":2}'],
            [5,'ssl.renew_certificate','bad payload'],[6,'ssl.renew_certificate','{"certificate_id":2}']] as $row) {
            $job->execute($row);
        }
        $pdo->exec("INSERT INTO job_attempts VALUES
            (1,3,'requeued','2026-12-07 02:00:00','PRIVATE DIAGNOSTIC'),
            (2,4,'failed','2026-12-07 03:00:00',NULL),(3,5,'failed','2026-12-07 04:00:00',NULL),
            (4,6,'completed','2026-12-07 05:00:00',NULL)");
        $now = new DateTimeImmutable('2026-12-07T22:00:00Z');
        $records = CertificateExpiryQueue::listing($pdo,$now,1)['records'];
        test_assert_same([3,null],array_column($records,'renewalJobId'));
        $failed = CertificateExpiryQueue::listing($pdo,$now,1,'renewal-failed');
        test_assert_same([1],array_column($failed['records'],'id'));
        test_assert_same(1,$failed['total']);
        test_assert_same(['2026-12-07 02:00:00',null],array_column($records,'renewalFailedAt'));
        test_assert_true(!str_contains(json_encode($records, JSON_THROW_ON_ERROR),'PRIVATE DIAGNOSTIC'));
        $pdo->exec("INSERT INTO job_attempts VALUES (5,3,'completed','2026-12-07 06:00:00',NULL)");
        test_assert_same([null,null],array_column(CertificateExpiryQueue::listing($pdo,$now,1)['records'],'renewalJobId'));
        $filtered = CertificateExpiryQueue::listing($pdo,$now,1,'renewal-failed');
        test_assert_same([], $filtered['records']);
        test_assert_same(0,$filtered['total']);
    },
    'pending renewal evidence uses the exact certificate and does not erase a saved failure' => static function () use ($fixture): void {
        $pdo = $fixture();
        $pdo->exec("INSERT INTO certificates VALUES
            (1,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-10 00:00:00',NULL),
            (2,2,13,'other.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-11 00:00:00',NULL),
            (3,1,11,'right.example','active','acme-dns01-certbot','2026-11-02 00:00:00','2026-12-12 00:00:00',NULL)");
        $job = $pdo->prepare('INSERT INTO jobs VALUES (?,?,?,?)');
        foreach ([
            [1,'ssl.renew_certificate','{"certificate_id":1}','failed'],
            [2,'ssl.renew_certificate','{"certificate_id":1}','queued'],
            [3,'ssl.renew_certificate','{"certificate_id":2}','running'],
            [4,'ssl.renew_certificate','{"certificate_id":3}','completed'],
            [5,'ssl.request','{"certificate_id":1}','running'],
            [6,'ssl.renew_certificate','{"certificate_id":999}','running'],
            [7,'ssl.renew_certificate','broken private payload','running'],
        ] as $row) { $job->execute($row); }
        $pdo->exec("INSERT INTO job_attempts VALUES (1,1,'failed','2026-12-07 02:00:00','PRIVATE DIAGNOSTIC')");
        $pdo->exec('PRAGMA query_only=ON');
        $now = new DateTimeImmutable('2026-12-07T22:00:00Z');
        $records = CertificateExpiryQueue::listing($pdo,$now,1)['records'];
        test_assert_same([1,2,3],array_column($records,'id'));
        test_assert_same([false,false,false],array_column($records,'deliveryHeld'));
        test_assert_same([2,3,null],array_column($records,'pendingRenewalJobId'));
        test_assert_same(['queued','running',null],array_column($records,'pendingRenewalStatus'));
        test_assert_same([1,null,null],array_column($records,'renewalJobId'));
        test_assert_true(!str_contains(json_encode($records, JSON_THROW_ON_ERROR),'PRIVATE'));
        $failed = CertificateExpiryQueue::listing($pdo,$now,1,'renewal-failed');
        test_assert_same([1],array_column($failed['records'],'id'));
        test_assert_same([2],array_column($failed['records'],'pendingRenewalJobId'));
    },
    'Versioned renewal review attributes only the current saved certificate dates' => static function () use ($fixture): void {
        $pdo = $fixture();
        $pdo->exec("INSERT INTO certificates VALUES
            (1,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-10 00:00:00',NULL)");
        $current = hash('sha256',json_encode(['2026-11-01 00:00:00','2026-12-10 00:00:00'],JSON_THROW_ON_ERROR));
        $old = hash('sha256',json_encode(['2026-10-01 00:00:00','2026-12-08 00:00:00'],JSON_THROW_ON_ERROR));
        $bound = ['certificate_id'=>1,'service_id'=>1,'domain_id'=>11];
        $seed = $pdo->prepare("INSERT INTO jobs VALUES (?,'ssl.renew_certificate',?,?)");
        foreach ([
            [1,$bound+['saved_validity'=>$current],'failed'],
            [2,$bound+['saved_validity'=>$current],'queued'],
            [3,$bound+['saved_validity'=>$old],'running'],
            [4,$bound+['saved_validity'=>$old],'completed'],
            [5,$bound+['saved_validity'=>null],'running'],
            [6,['certificate_id'=>1,'saved_validity'=>$current],'running'],
            [7,$bound+['saved_validity'=>strtoupper($current)],'running'],
        ] as [$id,$args,$status]) { $seed->execute([$id,json_encode($args,JSON_THROW_ON_ERROR),$status]); }
        $pdo->exec("INSERT INTO job_attempts VALUES
            (1,1,'failed','2026-12-07 20:01:00','private failure'),
            (2,4,'completed','2026-12-07 20:02:00',NULL)");
        $now = new DateTimeImmutable('2026-12-07T22:00:00Z');
        $pdo->exec('PRAGMA query_only=ON');
        $view = CertificateExpiryQueue::listing($pdo,$now,1,'renewal-failed');
        test_assert_same(1,$view['total']);
        test_assert_same(1,$view['records'][0]['renewalJobId']);
        test_assert_same(2,$view['records'][0]['pendingRenewalJobId']);
        test_assert_same('queued',$view['records'][0]['pendingRenewalStatus']);
        test_assert_true(!str_contains(json_encode($view,JSON_THROW_ON_ERROR),$current));
        $pdo->exec('PRAGMA query_only=OFF');
        $pdo->exec("UPDATE certificates SET expires_at='2026-12-12 00:00:00' WHERE id=1");
        $pdo->exec('PRAGMA query_only=ON');
        $new = CertificateExpiryQueue::listing($pdo,$now,1);
        test_assert_same(null,$new['records'][0]['pendingRenewalJobId']);
        test_assert_same(null,$new['records'][0]['renewalJobId']);
        test_assert_same(0,CertificateExpiryQueue::count($pdo,$now,'renewal-failed'));
        // Legacy certificate-only jobs remain visible after the saved version changes.
        $pdo->exec('PRAGMA query_only=OFF');
        $seed->execute([8,'{"certificate_id":1}','queued']);
        $pdo->exec('PRAGMA query_only=ON');
        $legacy = CertificateExpiryQueue::listing($pdo,$now,1)['records'][0];
        test_assert_same(8,$legacy['pendingRenewalJobId']);
        test_assert_same(null,$legacy['renewalJobId']);
    },
    'Staff review includes a ready runtime and ignores a renewal bound to another service or domain' => static function () use ($fixture): void {
        $pdo = $fixture();
        $pdo->exec("UPDATE services SET status='runtime_ready' WHERE id=1;
            INSERT INTO certificates VALUES
              (1,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-10 00:00:00',NULL)");
        $job = $pdo->prepare("INSERT INTO jobs VALUES (?,'ssl.renew_certificate',?,?)");
        foreach ([
            [1, '{"certificate_id":1}', 'failed'],
            [2, '{"certificate_id":1,"service_id":"1","domain_id":11}', 'queued'],
            [3, '{"certificate_id":1,"service_id":2,"domain_id":13}', 'running'],
            [4, '{"certificate_id":1,"service_id":1,"domain_id":13}', 'running'],
            [5, '{"certificate_id":1,"service_id":null}', 'running'],
            [6, '{"certificate_id":1,"service_id":1}', 'running'],
            [7, '{"certificate_id":true,"service_id":1,"domain_id":11}', 'running'],
            [8, '{"certificate_id":1,"service_id":1,"domain_id":13}', 'failed'],
        ] as $row) { $job->execute($row); }
        $pdo->exec("INSERT INTO job_attempts VALUES
            (1,1,'failed','2026-12-07 02:00:00',NULL),
            (2,8,'completed','2026-12-07 04:00:00',NULL)");
        $pdo->exec('PRAGMA query_only=ON');
        $now = new DateTimeImmutable('2026-12-07T22:00:00Z');
        $near = CertificateExpiryQueue::listing($pdo, $now, 1, 'next-10-days');
        test_assert_same([1], array_column($near['records'], 'id'));
        test_assert_same([2], array_column($near['records'], 'pendingRenewalJobId'));
        test_assert_same([1], array_column($near['records'], 'renewalJobId'));
        $failed = CertificateExpiryQueue::listing($pdo, $now, 1, 'renewal-failed');
        test_assert_same(1, $failed['total']);
        test_assert_same([1], array_column($failed['records'], 'renewalJobId'));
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
    'Failed-renewal counts and pages use the same filtered scope before pagination' => static function () use ($fixture): void {
        $pdo=$fixture();
        $add=$pdo->prepare("INSERT INTO certificates VALUES (?,1,11,'right.example','active','acme-dns01-certbot','2026-11-01 00:00:00','2026-12-10 00:00:00',NULL)");
        $job=$pdo->prepare("INSERT INTO jobs (id,type,payload_json) VALUES (?,'ssl.renew_certificate',?)");
        $attempt=$pdo->prepare("INSERT INTO job_attempts VALUES (?,?,'failed','2026-12-07 10:00:00',NULL)");
        for ($id=1;$id<=97;$id++) {
            $add->execute([$id]);
            if ($id%2 === 0) {
                $job->execute([$id,json_encode(['certificate_id'=>$id],JSON_THROW_ON_ERROR)]);
                $attempt->execute([$id,$id]);
            }
        }
        $pdo->exec('PRAGMA query_only=ON');
        $now = new DateTimeImmutable('2026-12-07T22:00:00Z');
        $first = CertificateExpiryQueue::listing($pdo,$now,1,'renewal-failed');
        $second = CertificateExpiryQueue::listing($pdo,$now,2,'renewal-failed');
        test_assert_same(range(2,80,2),array_column($first['records'],'id'));
        test_assert_same(range(82,96,2),array_column($second['records'],'id'));
        test_assert_same([48,2,2],[$second['total'],$second['page'],$second['lastPage']]);
    },
    'staff expiry route is read-only and preserves the exact service and certificate link' => static function () use ($fixture): void {
        $pdo=$fixture();
        $pdo->exec("UPDATE services SET status='runtime_ready', suspension_reason=' PRIVATE DELIVERY HOLD ' WHERE id=1");
        $pdo->exec("INSERT INTO certificates VALUES
            (9,1,11,'right.example','active','acme-dns01-certbot','2002-01-01 00:00:00','2002-02-01 00:00:00','PRIVATE DIAGNOSTIC')");
        $pdo->prepare('INSERT INTO jobs (id,type,payload_json) VALUES (?,?,?)')->execute([33,'ssl.renew_certificate','{"certificate_id":9}']);
        $pdo->exec("INSERT INTO job_attempts VALUES (1,33,'failed','2002-02-01 00:00:00','PRIVATE DIAGNOSTIC')");
        $pdo->prepare('INSERT INTO jobs VALUES (?,?,?,?)')->execute([34,'ssl.renew_certificate','{"certificate_id":9}','running']);
        $pdo->prepare('INSERT INTO jobs VALUES (?,?,?,?)')->execute([35,'ssl.renew_certificate','{"certificate_id":9,"service_id":2,"domain_id":13}','running']);
        $pdo->exec("INSERT INTO certificates VALUES
            (10,1,11,'right.example','active','acme-dns01-certbot',NULL,NULL,'PRIVATE DETAILS'),
            (11,1,12,'foreign.example','active','acme-dns01-certbot',NULL,NULL,'PRIVATE FOREIGN'),
            (12,1,11,'right.example','active','internal-simulated',NULL,NULL,'PRIVATE SIMULATED'),
            (13,1,11,'right.example','active','acme-dns01-certbot','2002-01-01 00:00:00','2099-01-01 00:00:00',NULL)");
        $insert=$pdo->prepare("INSERT INTO certificates VALUES (?,1,11,'right.example','active','acme-dns01-certbot','2002-01-01 00:00:00','2002-02-01 00:00:00',NULL)");
        foreach (range(100,145) as $id) { $insert->execute([$id]); }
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
                ['records'=>$records,'total'=>$total,'page'=>$page,'lastPage'=>$lastPage,'certificateFilter'=>$certificateFilter]=$data;
                $certificateLookupActive = $data['certificateLookupActive'] ?? false;
                $certificateLookupId = $data['certificateLookupId'] ?? null;
                $certificateLookupInvalid = $data['certificateLookupInvalid'] ?? false;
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
            $controller=new App\Controllers\AdminCertificateExpiryController($app);
            $request=new App\Http\Request('GET','/admin/certificates/expiring',['page'=>['bad']],[],'',[],[],[]);
            $controller->index($request);
            test_assert_same(0,$app->reads);
            $auth->admin=true;
            $response=$controller->index($request);
            $html=(new ReflectionProperty($response,'body'))->getValue($response);
            test_assert_true(str_contains($html,'/admin/services/1#certificate-9'));
            test_assert_true(str_contains($html,'do not tell you which certificate a public site serves'));
            test_assert_true(str_contains($html,'Expired on record'));
            test_assert_true(str_contains($html,'Website delivery is on hold.'));
            test_assert_true(!str_contains($html,'Renewal marked running.'));
            test_assert_true(str_contains($html,'Renewal job recorded; outcome not confirmed.'));
            test_assert_true(!str_contains($html,'PRIVATE DELIVERY HOLD'));
            test_assert_true(str_contains($html,'href="/admin/jobs/34">Review pending renewal job #34'));
            test_assert_true(str_contains($html,'Latest renewal attempt failed'));
            test_assert_true(str_contains($html,'/admin/jobs/33'));
            test_assert_true(!str_contains($html,'/admin/jobs/35'));
            $filtered = $controller->index(new App\Http\Request('GET','/admin/certificates/expiring',['view'=>'renewal-failed'],[],'',[],[],[]));
            $filteredHtml=(new ReflectionProperty($filtered,'body'))->getValue($filtered);
            test_assert_true(str_contains($filteredHtml,'view=renewal-failed" aria-current="page">Latest renewal failed'));
            test_assert_true(str_contains($filteredHtml,'/admin/jobs/33'));
            test_assert_true(!str_contains($html,'PRIVATE DIAGNOSTIC') && !str_contains(strtolower($html),'method="post"'));
            $urgent = $controller->index(new App\Http\Request('GET','/admin/certificates/expiring',['view'=>'next-10-days'],[],'',[],[],[]));
            $urgentHtml = (new ReflectionProperty($urgent,'body'))->getValue($urgent);
            test_assert_true(str_contains($urgentHtml,'view=next-10-days" aria-current="page">Expiring within 10 days'));
            test_assert_true(str_contains($urgentHtml,'not a renewal schedule'));
            test_assert_true(!str_contains($urgentHtml,'/admin/services/1#certificate-9'));
            $missing = $controller->index(new App\Http\Request('GET','/admin/certificates/expiring',['view'=>'incomplete-dates'],[],'',[],[],[]));
            $missingHtml = (new ReflectionProperty($missing,'body'))->getValue($missing);
            test_assert_true(str_contains($missingHtml,'view=incomplete-dates" aria-current="page">Incomplete dates'));
            test_assert_true(str_contains($missingHtml,'Expiry unverified.'));
            test_assert_true(str_contains($missingHtml,'Website delivery is on hold.'));
            test_assert_true(str_contains($missingHtml,'/admin/services/1#certificate-10'));
            test_assert_true(!str_contains($missingHtml,'/admin/services/1#certificate-9'));
            test_assert_true(!str_contains($missingHtml,'<time') && !str_contains($missingHtml,'PRIVATE DETAILS'));
            $lookup=static fn (mixed $value): App\Http\Response => $controller->index(new App\Http\Request('GET','/admin/certificates/expiring',['certificate'=>$value,'page'=>'99','view'=>'expired'],[],'',[],[],[]));
            $body=static fn (App\Http\Response $response): string => (string) (new ReflectionProperty($response,'body'))->getValue($response);
            $status=static fn (App\Http\Response $response): int => (int) (new ReflectionProperty($response,'status'))->getValue($response);
            $exact=$lookup('#145');
            test_assert_same(200,$status($exact));
            test_assert_true(str_contains($body($exact),'Certificate #145') && str_contains($body($exact),'/admin/services/1#certificate-145'));
            test_assert_true(!str_contains($body($exact),'/admin/services/1#certificate-9') && !str_contains($body($exact),'Page 2'));
            $incomplete=$lookup('10');
            test_assert_true(str_contains($body($incomplete),'Expiry unverified.') && str_contains($body($incomplete),'/admin/services/1#certificate-10'));
            test_assert_true(!str_contains($body($incomplete),'<time') && !str_contains($body($incomplete),'PRIVATE DETAILS'));
            foreach (['11','12','13','999'] as $unavailable) {
                $read=$lookup($unavailable);
                test_assert_same(200,$status($read));
                test_assert_true(str_contains($body($read),'No matching saved certificate in the review queues.'));
                test_assert_true(!str_contains($body($read),'PRIVATE') && !str_contains($body($read),'foreign.example') && !str_contains($body($read),'right.example'));
            }
            $reads=$app->reads;
            foreach (['0','-1','001','12a','#','99999999999999999999',['7']] as $invalid) {
                $read=$lookup($invalid);
                test_assert_same(422,$status($read));
                test_assert_true(str_contains($body($read),'Enter a positive certificate number'));
            }
            test_assert_same($reads,$app->reads);
            $auth->admin=false;
            $lookup('#145');
            test_assert_same($reads,$app->reads);
            test_assert_same('private, no-store',(new ReflectionProperty($response,'headers'))->getValue($response)['Cache-Control']);
        } finally {
            if ($original===null) {unset($_SESSION);}
            else {$_SESSION=$original;}
        }
    },
];
