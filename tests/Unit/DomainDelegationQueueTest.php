<?php

declare(strict_types=1);

use App\Application;
use App\Services\DomainService;

return [
    'delegation requests and sweeps reuse only the in-flight job for the same service and domain' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:', 'user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW',static fn (): string => '2026-12-06 12:00:00',0);
        $pdo->exec("CREATE TABLE domains(id INTEGER PRIMARY KEY, service_id INTEGER, status TEXT);
            CREATE TABLE jobs(id INTEGER PRIMARY KEY, type TEXT, status TEXT, payload_json TEXT,
                attempts INTEGER, max_attempts INTEGER, available_at TEXT, created_at TEXT, updated_at TEXT);
            CREATE TABLE audit_logs(id INTEGER PRIMARY KEY, actor_user_id INTEGER, action TEXT, entity_type TEXT, entity_id INTEGER,
                context_json TEXT, created_at TEXT);
            INSERT INTO domains VALUES (21,10,'pending_dns'),(22,11,'pending_dns');
            INSERT INTO jobs (id,type,status,payload_json) VALUES (90,'domain.verify_delegation','queued','{\"service_id\":99,\"domain_id\":21}');");
        $domains = new DomainService($app);
        $first = $domains->queueDelegationCheck(10,21,7);
        test_assert_true($first > 90);
        test_assert_same($first,$domains->queueDelegationCheck(10,21,8));
        $pdo->exec('UPDATE jobs SET status=\'running\' WHERE id='.$first);
        $domains->handleDelegationSweep([]);
        test_assert_same(3,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        $pdo->exec('UPDATE jobs SET status=\'completed\' WHERE id='.$first);
        test_assert_true($domains->queueDelegationCheck(10,21,8) > $first);
        test_assert_throws(static fn () => $domains->queueDelegationCheck(11,21,8), RuntimeException::class,'Domain not found');
        test_assert_throws(static fn () => $domains->queueDelegationCheck(10,999,8), RuntimeException::class,'Domain not found');
        $jobs = (int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
        $pdo->exec('DROP TABLE audit_logs');
        $pdo->exec("UPDATE jobs SET status='completed'");
        test_assert_throws(static fn () => $domains->queueDelegationCheck(10,21,8), PDOException::class);
        test_assert_same($jobs,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        test_assert_same(false,$pdo->inTransaction());
    },
    'a customer DNS check can only queue for the current exact owner' => static function (): void {
        $app = new Application(['db'=>['dsn'=>'sqlite::memory:', 'user'=>'','pass'=>'','options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]]]);
        $pdo = $app->db()->pdo();
        $pdo->sqliteCreateFunction('NOW',static fn (): string => '2026-12-06 12:00:00',0);
        $pdo->exec("CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,status TEXT,domain_name TEXT);
            CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER);
            CREATE TABLE jobs(id INTEGER PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INTEGER,max_attempts INTEGER,
                available_at TEXT,created_at TEXT,updated_at TEXT);
            CREATE TABLE audit_logs(id INTEGER PRIMARY KEY,actor_user_id INTEGER,action TEXT,entity_type TEXT,entity_id INTEGER,
                context_json TEXT,created_at TEXT);
            INSERT INTO services VALUES(10,2);
            INSERT INTO domains VALUES(21,10,2,'pending_dns','fixture.example');");
        $domains = $app->domains();
        test_assert_throws(fn () => $domains->queueDelegationCheck(10,21,7,1), RuntimeException::class,'Domain not found');
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
        $job = $domains->queueDelegationCheck(10,21,8,2);
        test_assert_same($job,$domains->queueDelegationCheck(10,21,9,2));
        $payload = json_decode((string)$pdo->query('SELECT payload_json FROM jobs')->fetchColumn(),true,8,JSON_THROW_ON_ERROR);
        test_assert_same(2,$payload['expected_customer_id']);
        // No provider is configured: a stale request must stop before lookup.
        $pdo->exec('UPDATE domains SET customer_id=3; UPDATE services SET customer_id=3');
        $domains->handleDelegationCheck(['payload'=>$payload]);
        $newJob = $domains->queueDelegationCheck(10,21,10,3);
        test_assert_true($newJob > $job);
        test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    },
];
