<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/bootstrap.php';
set_error_handler(static function(int $severity,string $message,string $file,int $line): never { throw new ErrorException($message,0,$severity,$file,$line); });
$domain=($argv[3]??'')==='domain';
if ($domain) {
    require dirname(__DIR__) . '/Unit/DomainExpiryQueueTest.php';
    $pdo=domain_expiry_fixture();
    $pdo->exec('PRAGMA query_only=OFF');
    $pdo->exec("DELETE FROM domains WHERE id NOT IN (1,8)");
    $insert=$pdo->prepare("INSERT INTO domains VALUES (?,20,2,?,'namesilo','active','2026-12-07 21:00:00',NULL)");
    if (($argv[2]??'')==='many') {
        $pdo->beginTransaction();
        for ($id=100;$id<12444;++$id) $insert->execute([$id,'domain-'.$id.'.example.invalid']);
        $pdo->commit();
    }
} else {
require dirname(__DIR__) . '/Unit/CertificateExpiryQueueTest.php';
$pdo=$fixture();
$pdo->exec("UPDATE services SET status='runtime_ready', suspension_reason=' PRIVATE DELIVERY HOLD ' WHERE id=1;
    INSERT INTO certificates VALUES
    (9,1,11,'right.example','active','acme-dns01-certbot','2002-01-01 00:00:00','2002-02-01 00:00:00','PRIVATE DIAGNOSTIC'),
    (10,1,11,'right.example','active','acme-dns01-certbot',NULL,NULL,'PRIVATE DETAILS'),
    (11,1,12,'foreign.example','active','acme-dns01-certbot',NULL,NULL,'PRIVATE FOREIGN'),
    (12,1,11,'right.example','active','internal-simulated',NULL,NULL,'PRIVATE SIMULATED')");
$pdo->prepare('INSERT INTO jobs (id,type,payload_json) VALUES (?,?,?)')->execute([33,'ssl.renew_certificate','{"certificate_id":9}']);
$pdo->exec("INSERT INTO job_attempts VALUES (1,33,'failed','2002-02-01 00:00:00','PRIVATE DIAGNOSTIC')");
$pdo->prepare('INSERT INTO jobs VALUES (?,?,?,?)')->execute([34,'ssl.renew_certificate','{"certificate_id":9}','running']);
$pdo->prepare('INSERT INTO jobs VALUES (?,?,?,?)')->execute([35,'ssl.renew_certificate','{"certificate_id":9,"service_id":2,"domain_id":13}','running']);
if (($argv[2] ?? '') === 'many') {
    $insert=$pdo->prepare("INSERT INTO certificates VALUES (?,1,11,'right.example','active','acme-dns01-certbot','2002-01-01 00:00:00','2002-02-01 00:00:00',NULL)");
    $pdo->beginTransaction();
    for($id=100;$id<12444;++$id) $insert->execute([$id]);
    $pdo->commit();
}
}
$pdo->exec('PRAGMA query_only=ON');
$auth=new class extends App\Services\AuthService {
    public function __construct() {}
    public function user(): ?array { return ['id'=>10,'name'=>'Synthetic operator','roles'=>['admin']]; }
    public function hasRole(string $role): bool { return $role==='admin'; }
};
$database=new class($pdo) extends App\Database\Database {
    public function __construct(private readonly PDO $fixture) {}
    public function pdo(): PDO { return $this->fixture; }
};
$app=new class($auth,$database) extends App\Application {
    public function __construct(private readonly App\Services\AuthService $fixtureAuth, private readonly App\Database\Database $fixtureDb) { parent::__construct(['name'=>'SiteCritter']); }
    public function auth(): App\Services\AuthService { return $this->fixtureAuth; }
    public function db(): App\Database\Database {return $this->fixtureDb;}
    public function render(string $template, array $data=[], int $status=200): App\Http\Response {
        test_assert_true(in_array($template,['admin/certificate-expiry','admin/domain-expiry'],true));
        extract($data,EXTR_SKIP);
        ob_start();try{require dirname(__DIR__,2).'/views/'.$template.'.php';$body=(string)ob_get_contents();}finally{ob_end_clean();}
        return new App\Http\Response(App\View\DefaultLayout::render($this,$this->auth()->user(),[],'SiteCritter','Certificate expiry review',null,false,$body),$status);
    }
};
$_SESSION=[];
$query=json_decode($argv[1]??'{}',true,512,JSON_THROW_ON_ERROR);
$path=$domain?'/admin/domains/expiring':'/admin/certificates/expiring';
$_SERVER['REQUEST_URI']=$path.($query===[]?'':'?'.http_build_query($query));
$before=(int)$pdo->query('SELECT total_changes()')->fetchColumn();
$request=new App\Http\Request('GET',$path,$query,[],'',[],[],[]);
$response=$domain?(new App\Controllers\AdminController($app))->expiringDomains($request):(new App\Controllers\AdminCertificateExpiryController($app))->index($request);
test_assert_same($before,(int)$pdo->query('SELECT total_changes()')->fetchColumn());
echo json_encode(['status'=>(new ReflectionProperty($response,'status'))->getValue($response),'body'=>(new ReflectionProperty($response,'body'))->getValue($response)],JSON_THROW_ON_ERROR);
