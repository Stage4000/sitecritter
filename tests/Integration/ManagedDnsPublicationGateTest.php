<?php

declare(strict_types=1);

namespace App\Services {
    function dns_get_record(string $name, int $mask): array
    {
        \test_assert_same('managed.fixture.invalid',$name);
        \test_assert_same(DNS_NS,$mask);
        return array_map(
            static fn(string $target): array => ['host'=>$name,'type'=>'NS','class'=>'IN','target'=>$target],
            ['ns1.fixture.invalid.','ns2.fixture.invalid.'],
        );
    }
}
namespace {
require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Services\BindAuthoritativeDnsService;
use App\Services\DnsService;

$dsn=getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1' || !is_string($dsn)
    || !str_starts_with($dsn,'mysql:') || preg_match('/(?:^|;)dbname\s*=/i',$dsn)) {
    throw new RuntimeException('This test requires a disposable MariaDB fixture.');
}
$user=(string)getenv('MIGRATION_TEST_USER');
$password=(string)getenv('MIGRATION_TEST_PASSWORD');
$opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$server=new PDO($dsn,$user,$password,$opts);
$nonce=bin2hex(random_bytes(8));
$db='sc_managed_dns_gate_'.$nonce;
$directory=sys_get_temp_dir().'/'.$db;
$host='managed.fixture.invalid';
$server->exec("CREATE DATABASE `$db`");
try {
    $connection=['dsn'=>$dsn.';dbname='.$db,'user'=>$user,'pass'=>$password,'options'=>$opts];
    // The managed-zone admission requires an explicit address; all provider I/O is simulated.
    $native=['runtime_mode'=>'bind','bind_zone_dir'=>$directory,'bind_reload_command'=>'rndc reload',
        'web_ipv4'=>'10.23.0.10',
        'nameservers'=>['ns1.fixture.invalid','ns2.fixture.invalid']];
    $reloadAllowed=false; $attempts=0;
    $provider=new BindAuthoritativeDnsService($native,null,static function(string $command)use(&$reloadAllowed,&$attempts):array{
        test_assert_same('/usr/sbin/rndc reload',$command);
        $attempts++;
        return ['exit_code'=>$reloadAllowed?0:1,'stdout'=>'','stderr'=>'synthetic managed reload refusal'];
    });
    $app=new class([
        'url'=>'https://panel.fixture.invalid','db'=>$connection,'dns'=>$native,'ssl'=>['mode'=>'simulated'],
    ],$provider) extends Application {
        private ?DnsService $fixtureDns=null;
        public function __construct(array $config,private readonly BindAuthoritativeDnsService $provider) { parent::__construct($config); }
        public function dns():DnsService { return $this->fixtureDns ??= new DnsService($this,$this->provider); }
    };
    $pdo=$app->db()->pdo();
    $witness=new PDO($connection['dsn'],$user,$password,$opts);
    foreach (glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $file) {
        $sql=file_get_contents($file); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at)
        VALUES (1,'Synthetic owner','owner@fixture.invalid',NOW(),NOW());
        INSERT INTO products(id,name,service_type,created_at,updated_at)
        VALUES (1,'Fixture hosting','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,email_accounts,currency,created_at,updated_at)
        VALUES (1,1,'Fixture plan',5,0,'USD',NOW(),NOW());
        INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
        VALUES (12,1,1,'Fixture hosting','website_hosting','active','paid',NOW(),NOW())");

    // Verify the real attachment order when the committed publication worker
    // is present. Before it lands, start from the same committed local rows.
    $hasPublicationWorker=method_exists($app->dns(),'handleZonePublication');
    if ($hasPublicationWorker) {
        $domain=$app->domains()->attachPrimaryDomain(1,12,$host,null);
        $jobOrder=$witness->query('SELECT type FROM jobs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        test_assert_true($jobOrder===['domain.verify_delegation','dns.sync_zone']
            || $jobOrder===['dns.sync_zone','domain.verify_delegation']);
    } else {
        $domain=71;
        $pdo->exec("INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,dns_target,created_at,updated_at)
            VALUES (71,1,12,'managed.fixture.invalid',1,'pending_dns','203.0.113.10',NOW(),NOW());
            INSERT INTO dns_zones(id,customer_id,service_id,domain_id,zone_name,status,created_at,updated_at)
            VALUES (81,1,12,71,'managed.fixture.invalid','pending',NOW(),NOW());
            INSERT INTO dns_records(zone_id,type,host,value,ttl,is_system_managed,created_at,updated_at)
            VALUES (81,'A','@','203.0.113.10',3600,1,NOW(),NOW());");
        $app->domains()->queueDelegationCheck(12,$domain,null);
        $app->dns()->queueReconciliationSweep(null);
    }
    $queue=$app->queue();
    $claim=static function(string $type)use($queue):array {
        for ($i=0;$i<4;$i++){
            $job=$queue->claimNext('isolated-managed-zone-worker');
            test_assert_true(is_array($job),'A real job reservation is required.');
            if ($job['type']===$type) { return $job; }
            test_assert_same('notification.deliver',$job['type']);
            // Never deliver a notification in this isolated acceptance.
            test_assert_true($queue->complete((int)$job['id'],(int)$job['attempt_id']));
        }
        throw new RuntimeException('Expected fixture work was not reserved.');
    };
    $complete=static function(array $job)use($queue):void{
        test_assert_true($queue->complete((int)$job['id'],(int)$job['attempt_id']));
    };
    $runPublication=static function(array $job)use($app,$hasPublicationWorker):void{
        if ($hasPublicationWorker) { $app->dns()->handleZonePublication($job); }
        else { $app->dns()->handleReconciliationSweep($job); }
    };

    $initialZoneStatus=$witness->query('SELECT status FROM dns_zones')->fetchColumn();
    test_assert_true(in_array($initialZoneStatus,['pending','draft'],true));
    // Even on a queue that claims publication first, another worker can finish its
    // delegation check before the reserved publication runs.
    $publicationType=$hasPublicationWorker?'dns.sync_zone':'dns.reconcile_sweep';
    $publication=($jobOrder[0] ?? null)===$publicationType ? $claim($publicationType) : null;
    $delegation=$claim('domain.verify_delegation');
    $app->domains()->handleDelegationCheck($delegation);
    $complete($delegation);
    test_assert_same(0,$attempts);
    test_assert_same('pending_dns',$witness->query('SELECT status FROM domains')->fetchColumn());
    test_assert_same($initialZoneStatus,$witness->query('SELECT status FROM dns_zones')->fetchColumn());
    test_assert_true(is_string($witness->query('SELECT delegation_checked_at FROM domains')->fetchColumn()));
    test_assert_same(null,$witness->query('SELECT delegation_error FROM domains')->fetchColumn());
    test_assert_same(0,(int)$witness->query("SELECT COUNT(*) FROM service_events WHERE event_type='dns_ready'")->fetchColumn());

    $publication ??= $claim($publicationType);
    test_assert_throws(fn()=>$runPublication($publication),RuntimeException::class);
    test_assert_true($queue->fail((int)$publication['id'],'isolation fixture: reload error',false,(int)$publication['attempt_id']));
    test_assert_same(1,$attempts);
    test_assert_same(false,$app->dns()->managedRecordsPublished(12,$domain,$host));
    $pdo->exec("UPDATE domains SET status='dns_ready'");
    test_assert_throws(fn()=>$app->ssl()->queueCertificateRequest(12,$domain,null),RuntimeException::class,'not confirmed publication');
    test_assert_same(0,(int)$witness->query('SELECT COUNT(*) FROM certificates')->fetchColumn());
    $pdo->exec("UPDATE domains SET status='pending_dns'");

    $reloadAllowed=true;
    $queue->dispatch($publicationType,$publication['payload'],null);
    $retry=$claim($publicationType);
    $runPublication($retry); $complete($retry);
    test_assert_same(true,$app->dns()->managedRecordsPublished(12,$domain,$host));
    test_assert_same('pending_dns',$witness->query('SELECT status FROM domains')->fetchColumn());
    $verified=$claim('domain.verify_delegation');
    $app->domains()->handleDelegationCheck($verified); $complete($verified);
    test_assert_same('dns_ready',$witness->query('SELECT status FROM domains')->fetchColumn());
    test_assert_same(1,(int)$witness->query("SELECT COUNT(*) FROM service_events WHERE event_type='dns_ready'")->fetchColumn());

    $certificate=$app->ssl()->queueCertificateRequest(12,$domain,null);
    test_assert_true($certificate>0);
    $ssl=$claim('ssl.request');
    $pdo->exec("UPDATE dns_records SET value='203.0.113.99' WHERE type='A'");
    test_assert_same(false,$app->dns()->managedRecordsPublished(12,$domain,$host));
    test_assert_throws(fn()=>$app->ssl()->handle($ssl),RuntimeException::class,'not ready for issuance');
    test_assert_same('pending',$witness->query('SELECT status FROM certificates')->fetchColumn());
    echo "PASS Managed DNS publication follows real queue and SSL admission; matched NS and a failed or stale reload cannot issue.\n";
    if ($hasPublicationWorker) {
        $jobPayload=$publication['payload'];
        $zonePath=$directory.'/'.$host.'.zone';
        $current=null;
        $finishedNewerJob=false;
        $beforeLock=static function() use($witness,$jobPayload,$app,$zonePath,&$current,&$finishedNewerJob):void {
            $witness->exec("UPDATE dns_records SET ttl=420 WHERE type='A'");
            $app->dns()->handleZonePublication(['payload'=>$jobPayload]);
            $current=file_get_contents($zonePath);
            test_assert_true(is_string($current) && str_contains($current,'@ 420 IN A 203.0.113.99'));
            $finishedNewerJob=true;
        };
        $lateProvider=new class($native,$beforeLock) extends BindAuthoritativeDnsService {
            public function __construct(array $config,private readonly Closure $beforeLock)
            {
                parent::__construct($config,null,static fn(string $command):array=>['exit_code'=>0,'stdout'=>'','stderr'=>'']);
            }
            public function syncCurrentZone(string $zoneName,callable $readRecords):?array
            {
                ($this->beforeLock)();
                return parent::syncCurrentZone($zoneName,$readRecords);
            }
        };
        $witness->exec("UPDATE dns_records SET ttl=120 WHERE type='A'");
        (new DnsService($app,$lateProvider))->handleZonePublication(['payload'=>$jobPayload]);
        test_assert_true($finishedNewerJob);
        $final=file_get_contents($zonePath);
        test_assert_true(is_string($final) && str_contains($final,'@ 420 IN A 203.0.113.99'));
        test_assert_true(!str_contains($final,'@ 120 IN A 203.0.113.99'));
        test_assert_same(true,$app->dns()->managedRecordsPublished(12,$domain,$host));
        $receipt=file_get_contents($zonePath.'.publication');
        $serialAttempt=file_get_contents($zonePath.'.serial-attempt');
        $skipped=$provider->syncCurrentZone($host,static function() use($directory):?array {
            $probe=fopen($directory,'r');
            test_assert_true(is_resource($probe));
            try { test_assert_same(false,flock($probe,LOCK_EX | LOCK_NB)); }
            finally { fclose($probe); }
            return null;
        });
        test_assert_same(null,$skipped);
        test_assert_same($final,file_get_contents($zonePath));
        test_assert_same($receipt,file_get_contents($zonePath.'.publication'));
        test_assert_same($serialAttempt,file_get_contents($zonePath.'.serial-attempt'));
        echo "PASS A late MariaDB publisher reloads the exact current committed records under lock; absent targets do not advance serials.\n";
    }
} finally {
    $server->exec("DROP DATABASE `$db`");
    foreach (glob($directory.'/*')?:[] as $file) { if(is_file($file)){unlink($file);} }
    if(is_dir($directory)){rmdir($directory);}
}
}
