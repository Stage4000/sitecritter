<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/AdminServiceReviewFixture.php';
$fixture=admin_service_review_fixture();
try{
    $pdo=$fixture->pdo;$pdo->exec('PRAGMA query_only=OFF');
    $pdo->exec("ALTER TABLE backups ADD COLUMN status TEXT;
        ALTER TABLE backups ADD COLUMN backup_type TEXT;
        ALTER TABLE backups ADD COLUMN created_at TEXT;
        ALTER TABLE backups ADD COLUMN completed_at TEXT;
        ALTER TABLE backups ADD COLUMN storage_path TEXT;
        ALTER TABLE backups ADD COLUMN last_error TEXT;
        ALTER TABLE backups ADD COLUMN size_bytes INTEGER;
        ALTER TABLE backups ADD COLUMN content_summary_json TEXT;
        ALTER TABLE backup_restores ADD COLUMN backup_id INTEGER;
        ALTER TABLE backup_restores ADD COLUMN status TEXT;
        ALTER TABLE backup_restores ADD COLUMN created_at TEXT;
        ALTER TABLE backup_restores ADD COLUMN started_at TEXT;
        ALTER TABLE backup_restores ADD COLUMN completed_at TEXT;
        ALTER TABLE backup_restores ADD COLUMN notes TEXT;
        ALTER TABLE backup_restores ADD COLUMN last_error TEXT;
        CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,status TEXT,created_at TEXT,completed_at TEXT,destination_path TEXT,last_error TEXT,checksum_sha256 TEXT);
        INSERT INTO backups(id,service_id,status,backup_type,created_at,completed_at) VALUES
          (12,11,'completed','manual','2026-12-07 01:30:00','2026-12-07 01:45:00'),
          (13,12,'completed','manual','2026-12-07 01:30:00','2026-12-07 01:45:00');
        INSERT INTO backup_restores(id,service_id,requested_by_user_id,backup_id,status,created_at,started_at,completed_at) VALUES
          (71,11,4,12,'running','2026-12-07 02:00:00','2026-12-07 02:01:00',NULL),
          (70,11,4,12,'completed','2026-12-06 02:00:00','2026-12-06 02:01:00','2026-12-06 02:04:21');
        INSERT INTO backup_offsite_replications VALUES
          (1,11,12,'needs_review','2026-12-07 02:00:00',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
          (2,11,12,'running','invalid',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
          (3,12,13,'needs_review','2026-12-07 02:00:00',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
          (4,11,13,'needs_review','2026-12-07 02:00:00',NULL,'/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM'),
          (5,11,12,'completed','2026-12-07 01:45:00','2026-12-07 02:15:00','/private/remote','PRIVATE_ERROR','PRIVATE_CHECKSUM')");
    $mode=$argv[1]??'owner';
    if($mode==='missing')$pdo->exec('DROP TABLE backup_offsite_replications');
    if($mode==='empty')$pdo->exec('DELETE FROM backup_offsite_replications WHERE service_id=11');
    if($mode==='staff')$fixture->actor=6;
    $before=$pdo->query('SELECT total_changes()')->fetchColumn();$pdo->exec('PRAGMA query_only=ON');
    [$status,$headers,$body]=$fixture->dispatch('GET','/admin/services/11');
    test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
    test_assert_same(0,$fixture->observer->calls);
    echo json_encode(['status'=>$status,'headers'=>$headers,'body'=>$body],JSON_THROW_ON_ERROR);
}finally{$fixture->close();}
