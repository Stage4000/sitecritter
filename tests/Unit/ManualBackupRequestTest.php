<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/Support/ManualBackupFixture.php';

return [
    'Manual backup request commits backup event notification delivery job backup job and audits together' => static function(): void {
        $app = manual_backup_fixture(); $pdo = $app->db()->pdo();
        $job = $app->backups()->queueManualBackupForCustomer(1,10,1);
        test_assert_same(['backups'=>1,'service_events'=>1,'notifications'=>1,'jobs'=>2,'audit_logs'=>3], manual_backup_counts($pdo));
        $row = $pdo->query('SELECT * FROM jobs WHERE id=' . $job)->fetch();
        test_assert_same('backup.create', $row['type']);
        test_assert_same(['service_id'=>10,'backup_id'=>1], json_decode($row['payload_json'], true));
        test_assert_same('queued', $pdo->query('SELECT status FROM backups')->fetchColumn());
        test_assert_same('queued', $pdo->query('SELECT status FROM notifications')->fetchColumn());
        test_assert_same(false, $pdo->inTransaction());
    },
    'Manual backup repeated requests are no-ops while queued or running and allowed after completion or failure' => static function(): void {
        foreach (['queued','running'] as $status) {
            $app=manual_backup_fixture(); $pdo=$app->db()->pdo();$app->backups()->queueManualBackupForCustomer(1,10,1);
            $pdo->exec("UPDATE backups SET status='$status'");$before=manual_backup_counts($pdo);
            test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),App\Services\ManualBackupPending::class);
            test_assert_same($before,manual_backup_counts($pdo));test_assert_same(false,$pdo->inTransaction());
        }
        foreach (['completed','failed'] as $status) {
            $app=manual_backup_fixture();$pdo=$app->db()->pdo();$app->backups()->queueManualBackupForCustomer(1,10,1);
            $pdo->exec("UPDATE backups SET status='$status'; UPDATE jobs SET status='$status' WHERE type='backup.create'");$app->backups()->queueManualBackupForCustomer(1,10,1);
            test_assert_same(2,manual_backup_counts($pdo)['backups']);
        }
    },
    'Manual backup every SQL failure rolls back all request records and permits a clean explicit retry' => static function(): void {
        foreach (['backups','service_events','notifications','jobs','audit_logs'] as $table) {
            $app=manual_backup_fixture();$pdo=$app->db()->pdo();$before=manual_backup_counts($pdo);
            $pdo->exec("CREATE TRIGGER reject_request BEFORE INSERT ON $table BEGIN SELECT RAISE(ABORT,'synthetic internal failure'); END;");
            test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class,'Check the backup list');
            test_assert_same($before,manual_backup_counts($pdo));test_assert_same(false,$pdo->inTransaction());
            $pdo->exec('DROP TRIGGER reject_request');$app->backups()->queueManualBackupForCustomer(1,10,1);
            test_assert_same(1,manual_backup_counts($pdo)['backups']);
        }
    },
    'Manual backup final job or final audit failure rolls back previously queued notification too' => static function(): void {
        foreach (["ON jobs WHEN NEW.type='backup.create'", "ON audit_logs WHEN NEW.action='job.queued' AND NEW.entity_id=2"] as $condition) {
            $app=manual_backup_fixture();$pdo=$app->db()->pdo();
            $pdo->exec("CREATE TRIGGER reject_late BEFORE INSERT $condition BEGIN SELECT RAISE(ABORT,'late synthetic failure'); END;");
            test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class);
            test_assert_same(['backups'=>0,'service_events'=>0,'notifications'=>0,'jobs'=>0,'audit_logs'=>0],manual_backup_counts($pdo));
        }
    },
    'Manual backup verifies live actor and service tenant before writes' => static function(): void {
        foreach ([[2,10,2],[1,20,1],[1,10,2],[1,10,3],[1,10,99],[1,99,1],[0,10,1],[1,0,1],[1,10,0]] as [$customer,$service,$actor]) {
            $app=manual_backup_fixture();$pdo=$app->db()->pdo();
            test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer($customer,$service,$actor),DomainException::class);
            test_assert_same(['backups'=>0,'service_events'=>0,'notifications'=>0,'jobs'=>0,'audit_logs'=>0],manual_backup_counts($pdo));
        }
        $app=manual_backup_fixture();$app->backups()->queueManualBackupForCustomer(1,10,1);$app->backups()->queueManualBackupForCustomer(2,20,2);
        test_assert_same(2,manual_backup_counts($app->db()->pdo())['backups']);
    },
    'Manual backup refuses nested transaction without committing or rolling back caller work' => static function(): void {
        $app=manual_backup_fixture();$pdo=$app->db()->pdo();$pdo->beginTransaction();$pdo->exec('INSERT INTO services VALUES(30,1)');
        test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class,'existing transaction');
        test_assert_true($pdo->inTransaction());test_assert_same(3,(int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());
        test_assert_same(0,manual_backup_counts($pdo)['backups']);$pdo->rollBack();
    },
    'Manual backup missing table and silent PDO refuse writes' => static function(): void {
        $app=manual_backup_fixture();$pdo=$app->db()->pdo();$pdo->exec('DROP TABLE audit_logs');
        test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class);
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM backups')->fetchColumn());
        $app=manual_backup_fixture();$pdo=$app->db()->pdo();$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_SILENT);
        test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),RuntimeException::class,'transactional connection');
    },
    'Manual backup unconfirmed commit is not retried or reported as success' => static function(): void {
        $pdo=new class('sqlite::memory:') extends PDO {
            public int $commits=0;
            public function commit():bool{$this->commits++;parent::commit();return false;}
        };
        $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        foreach(['services','users','backups','service_events','notifications','audit_logs','jobs'] as $table){$pdo->exec('CREATE TABLE '.$table.'(id INTEGER PRIMARY KEY)');}
        $calls=0;
        test_assert_throws(static function()use($pdo,&$calls):void{App\Services\ManualBackupTransaction::run($pdo,static function()use($pdo,&$calls):void{$calls++;$pdo->exec('INSERT INTO backups VALUES(1)');});},RuntimeException::class,'Check the backup list');
        test_assert_same(1,$calls);test_assert_same(1,$pdo->commits);test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM backups')->fetchColumn());test_assert_same(false,$pdo->inTransaction());
    },
    'Manual backup failed rollback remains an uncertain outcome without automatic retry' => static function(): void {
        $pdo=new class('sqlite::memory:') extends PDO {
            public function rollBack():bool{return false;}
            public function cleanup():void{parent::rollBack();}
        };
        $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        foreach(['services','users','backups','service_events','notifications','audit_logs','jobs'] as $table){$pdo->exec('CREATE TABLE '.$table.'(id INTEGER PRIMARY KEY)');}
        $calls=0;
        try {
            test_assert_throws(static function()use($pdo,&$calls):void{App\Services\ManualBackupTransaction::run($pdo,static function()use($pdo,&$calls):void{$calls++;$pdo->exec('INSERT INTO backups VALUES(1)');throw new RuntimeException('synthetic write failure');});},RuntimeException::class,'Check the backup list');
            test_assert_same(1,$calls);test_assert_true($pdo->inTransaction());
        }finally{$pdo->cleanup();}
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM backups')->fetchColumn());
    },
    'Manual backup dedup follows queued running work even when backup status failed and permits retry after terminal job' => static function(): void {
        foreach (['queued','running'] as $jobStatus) {
            $app=manual_backup_fixture();$pdo=$app->db()->pdo();$app->backups()->queueManualBackupForCustomer(1,10,1);
            $pdo->exec("UPDATE backups SET status='failed'; UPDATE jobs SET status='$jobStatus' WHERE type='backup.create'");
            test_assert_true($app->backups()->hasPendingManualBackup(10));
            test_assert_throws(fn()=>$app->backups()->queueManualBackupForCustomer(1,10,1),App\Services\ManualBackupPending::class);
            test_assert_same(1,manual_backup_counts($pdo)['backups']);
        }
        foreach (['failed','completed'] as $jobStatus) {
            $app=manual_backup_fixture();$pdo=$app->db()->pdo();$app->backups()->queueManualBackupForCustomer(1,10,1);
            $pdo->exec("UPDATE jobs SET status='$jobStatus' WHERE type='backup.create'");
            test_assert_same('queued',$pdo->query('SELECT status FROM backups')->fetchColumn());
            test_assert_same(false,$app->backups()->hasPendingManualBackup(10));
            $app->backups()->queueManualBackupForCustomer(1,10,1);test_assert_same(2,manual_backup_counts($pdo)['backups']);
        }
    },
    'Manual backup active job query isolates service type and tolerates unrelated malformed payloads' => static function(): void {
        $app=manual_backup_fixture();$pdo=$app->db()->pdo();$app->backups()->queueManualBackupForCustomer(2,20,2);
        $pdo->exec("INSERT INTO jobs(type,status,payload_json) VALUES('backup.create','queued','not-json'),('notification.deliver','running','{}')");
        test_assert_same(false,$app->backups()->hasPendingManualBackup(10));test_assert_true($app->backups()->hasPendingManualBackup(20));
        $app->backups()->queueManualBackupForCustomer(1,10,1);test_assert_same(2,manual_backup_counts($pdo)['backups']);
    },
];
