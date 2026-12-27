<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/AdminServiceReviewFixture.php';
$fixture=admin_service_review_fixture();
try{
    $pdo=$fixture->pdo;$pdo->exec('PRAGMA query_only=OFF');
    $pdo->exec("ALTER TABLE backups ADD COLUMN backup_type TEXT;
        ALTER TABLE jobs ADD COLUMN status TEXT;
        ALTER TABLE domains ADD COLUMN delegation_error TEXT;
        ALTER TABLE domains ADD COLUMN delegation_checked_at TEXT;
        ALTER TABLE certificates ADD COLUMN common_name TEXT;
        ALTER TABLE certificates ADD COLUMN provider TEXT;
        ALTER TABLE certificates ADD COLUMN issued_at TEXT;
        ALTER TABLE certificates ADD COLUMN expires_at TEXT;
        ALTER TABLE certificates ADD COLUMN last_error TEXT;
        ALTER TABLE dns_zones ADD COLUMN customer_id INTEGER;
        ALTER TABLE dns_zones ADD COLUMN domain_id INTEGER;
        UPDATE services SET status='active',name='Existing custom website' WHERE id=11;
        UPDATE plans SET builder_enabled=0 WHERE id=1;
        UPDATE domains SET domain_name='harbor-workshop-and-design.example.invalid',status='dns_ready',delegation_checked_at='2026-12-07 02:15:00' WHERE id=31;
        UPDATE domains SET domain_name='foreign.example.invalid' WHERE id=32;
        INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,dns_target) VALUES(81,1,11,'maple.example.invalid',0,'dns_ready','192.0.2.1');
        INSERT INTO dns_zones(id,service_id,zone_name,status,customer_id,domain_id) VALUES
          (1,11,'harbor-workshop-and-design.example.invalid','active',1,31),(2,11,'maple.example.invalid','active',1,81),(3,12,'foreign.example.invalid','active',2,32);
        INSERT INTO dns_records(id,zone_id,type,host,value,ttl,priority,is_system_managed) VALUES
          (1,1,'A','@','192.0.2.1',3600,NULL,0),
          (2,1,'TXT','selector._domainkey','v=DKIM1; p=SYNTHETIC_PUBLIC_RECORD',3600,NULL,0),
          (3,1,'MX','@','mail.harbor-workshop-and-design.example.invalid.',600,10,0),
          (4,2,'TXT','selector._domainkey','v=DKIM1; p=SECOND_SYNTHETIC_RECORD',3600,NULL,0),
          (5,2,'A','@','192.0.2.2',600,NULL,0),
          (6,3,'TXT','@','PRIVATE_FOREIGN_RECORD',3600,NULL,0);
        DELETE FROM provisioning_steps WHERE service_id=11;");
    $mode=$argv[1]??'owner';$fixture->actor=$mode==='foreign'?2:1;
    if($mode==='empty')$pdo->exec("DELETE FROM dns_records WHERE zone_id IN (1,2)");
    parse_str($argv[2]??'',$query);
    $before=$pdo->query('SELECT total_changes()')->fetchColumn();$pdo->exec('PRAGMA query_only=ON');
    [$status,$headers,$body]=$fixture->dispatch('GET','/services/11',query:$query);
    test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
    test_assert_same(0,$fixture->observer->calls);
    echo json_encode(['status'=>$status,'headers'=>$headers,'body'=>$body],JSON_THROW_ON_ERROR);
}finally{$fixture->close();}
