<?php
declare(strict_types=1);

use App\Services\OffsiteBackupCopyProof;

final class DetachedBackupReceiptReadHook extends PDOStatement
{
    protected function __construct(private readonly Closure $afterRead) {}

    public function fetch(int $mode=PDO::FETCH_DEFAULT, int $cursorOrientation=PDO::FETCH_ORI_NEXT, int $cursorOffset=0): mixed
    {
        $row=parent::fetch($mode,$cursorOrientation,$cursorOffset);
        if (is_array($row)) {
            $this->closeCursor();
            ($this->afterRead)();
        }
        return $row;
    }
}

return [
    'A detached copy match is withheld when its saved receipt changes while checking bytes' => static function (): void {
        $root=sys_get_temp_dir().'/sc-detached-receipt-'.bin2hex(random_bytes(8));
        mkdir($root,0700);
        $db=$root.'/fixture.db';
        $file=$root.'/backup-5-replication-8.enc.json';
        try {
            $opts=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION];
            $write=new PDO('sqlite:'.$db,null,null,$opts);
            $read=new PDO('sqlite:'.$db,null,null,$opts);
            $write->exec("CREATE TABLE backups(id INTEGER PRIMARY KEY,service_id INTEGER);
                CREATE TABLE backup_offsite_replications(id INTEGER PRIMARY KEY,service_id INTEGER,backup_id INTEGER,
                    provider TEXT,status TEXT,encrypted INTEGER,destination_path TEXT,size_bytes INTEGER,checksum_sha256 TEXT);
                INSERT INTO backups VALUES(5,1)");
            $bytes='synthetic encrypted artifact';
            file_put_contents($file,$bytes);
            $insert=$write->prepare("INSERT INTO backup_offsite_replications
                VALUES(8,1,5,'sftp','completed',1,'/offsite/service-1/2026/12/11/backup-5-replication-8.enc.json',?,?)");
            $new=static function () use ($write,$insert,$bytes): void {
                $write->exec('DELETE FROM backup_offsite_replications');
                $insert->execute([strlen($bytes),hash('sha256',$bytes)]);
            };
            $read->exec('PRAGMA query_only=ON');
            $change=null;
            $read->setAttribute(PDO::ATTR_STATEMENT_CLASS,[DetachedBackupReceiptReadHook::class,[
                static function () use (&$change,$write): void {
                    if ($change===null) { return; }
                    $staged=$change;$change=null;
                    $write->exec($staged);
                },
            ]]);
            foreach ([
                "UPDATE backup_offsite_replications SET checksum_sha256='".str_repeat('e',64)."' WHERE id=8",
                "UPDATE backup_offsite_replications SET status='failed' WHERE id=8",
                "DELETE FROM backup_offsite_replications WHERE id=8",
            ] as $sql) {
                $new();
                $change=$sql;
                test_assert_same('receipt_changed',OffsiteBackupCopyProof::inspect($read,1,5,8,$root));
                test_assert_same($bytes,file_get_contents($file));
            }
            $new();
            test_assert_same('verified',OffsiteBackupCopyProof::inspect($read,1,5,8,$root));
            $read->beginTransaction();
            try {
                test_assert_same('receipt_unavailable',OffsiteBackupCopyProof::inspect($read,1,5,8,$root));
            } finally { $read->rollBack(); }
        } finally {
            unset($write,$read,$insert);
            foreach ([$file,$db] as $local) { if (is_file($local)) { unlink($local); } }
            rmdir($root);
        }
    },
];
