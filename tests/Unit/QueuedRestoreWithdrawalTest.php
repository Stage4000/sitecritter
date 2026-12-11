<?php
declare(strict_types=1);

use App\Services\BackupRecoveryScope;
use App\Services\BackupService;
use App\Services\CheckedBuilderReleaseBackup;
use App\Services\QueuedRestoreWithdrawal;

$fixture = static function (string $scope=BackupRecoveryScope::BUILDER_METADATA): PDO {
    $pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $pdo->sqliteCreateFunction('NOW',static fn(): string=>'2026-12-07 23:00:00',0);
    $pdo->exec("CREATE TABLE services(id INT PRIMARY KEY);
        CREATE TABLE backups(id INT PRIMARY KEY,service_id INT,content_summary_json TEXT,status TEXT,storage_path TEXT);
        CREATE TABLE backup_restores(id INT PRIMARY KEY,service_id INT,backup_id INT,status TEXT,
            notes TEXT,execution_claim TEXT,started_at TEXT,completed_at TEXT);
        CREATE TABLE jobs(id INT PRIMARY KEY,type TEXT,status TEXT,payload_json TEXT,attempts INT,
            reserved_at TEXT,reserved_by TEXT,completed_at TEXT,updated_at TEXT);
        CREATE TABLE job_attempts(id INT PRIMARY KEY,job_id INT);
        CREATE TABLE users(id INT PRIMARY KEY,is_active INT);
        CREATE TABLE roles(id INT PRIMARY KEY,name TEXT);
        CREATE TABLE user_roles(user_id INT,role_id INT);
        CREATE TABLE service_events(service_id INT,event_type TEXT,message TEXT,created_at TEXT);
        CREATE TABLE audit_logs(actor_user_id INT,action TEXT,entity_type TEXT,entity_id INT,context_json TEXT,created_at TEXT);
        CREATE TABLE notifications(id INT PRIMARY KEY);
        INSERT INTO services VALUES(1),(2);
        INSERT INTO backups VALUES(19,1,'snapshot metadata stays untouched','completed','/private/example'),(29,2,NULL,'completed','/private/example-neighbor');
        INSERT INTO backup_restores VALUES(21,1,19,'queued',NULL,NULL,NULL,NULL),(22,2,29,'queued',NULL,NULL,NULL,NULL);
        INSERT INTO users VALUES(5,1),(6,0),(7,1);
        INSERT INTO roles VALUES(1,'admin'),(2,'customer');
        INSERT INTO user_roles VALUES(5,1),(6,1),(7,2);");
    $job=$pdo->prepare("INSERT INTO jobs VALUES(31,'backup.restore','queued',?,0,NULL,NULL,NULL,NULL)");
    $job->execute([json_encode(['service_id'=>1,'backup_id'=>19,'backup_restore_id'=>21,'recovery_scope'=>$scope],JSON_THROW_ON_ERROR)]);
    return $pdo;
};

return [
    'withdrawal atomically cancels the exact unstarted restore and job and leaves the backup alone' => static function () use ($fixture): void {
        foreach ([BackupRecoveryScope::BUILDER_METADATA,CheckedBuilderReleaseBackup::SCOPE] as $scope) {
            $pdo=$fixture($scope);
            $details=QueuedRestoreWithdrawal::preview($pdo,31);
            test_assert_same([1,19,21],[$details['serviceId'],$details['backupId'],$details['restoreId']]);
            QueuedRestoreWithdrawal::withdraw($pdo,31,5,$details['receipt']);
            test_assert_same('cancelled',$pdo->query('SELECT status FROM jobs WHERE id=31')->fetchColumn());
            test_assert_same(['cancelled','queued'],$pdo->query('SELECT status FROM backup_restores ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same('snapshot metadata stays untouched',$pdo->query('SELECT content_summary_json FROM backups WHERE id=19')->fetchColumn());
            test_assert_same('backup.restore_withdrawn',$pdo->query('SELECT action FROM audit_logs WHERE entity_id=21 AND actor_user_id=5')->fetchColumn());
            test_assert_same('backup_restore_withdrawn',$pdo->query('SELECT event_type FROM service_events')->fetchColumn());
            test_assert_same(null,QueuedRestoreWithdrawal::preview($pdo,31));
            test_assert_throws(static fn()=>QueuedRestoreWithdrawal::withdraw($pdo,31,5,$details['receipt']),DomainException::class);
            $db=new class($pdo) extends App\Database\Database {
                public function __construct(private readonly PDO $fixture) {}
                public function pdo(): PDO { return $this->fixture; }
            };
            $app=new class($db) extends App\Application {
                public function __construct(private readonly App\Database\Database $fixture) { parent::__construct([]); }
                public function db(): App\Database\Database { return $this->fixture; }
            };
            (new BackupService($app))->handleRestore(['payload'=>['service_id'=>1,'backup_id'=>19,'backup_restore_id'=>21,'recovery_scope'=>$scope]]);
            test_assert_same('cancelled',$pdo->query('SELECT status FROM backup_restores WHERE id=21')->fetchColumn());
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
        }
    },
    'withdrawal denies a reserved, previously attempted, changed, foreign or ambiguous job' => static function () use ($fixture): void {
        foreach (["UPDATE jobs SET status='running'", "UPDATE jobs SET reserved_by='worker'", "UPDATE jobs SET attempts=1",
            "INSERT INTO job_attempts VALUES(99,31)", "UPDATE backup_restores SET started_at='2026-12-07' WHERE id=21",
            "UPDATE backup_restores SET execution_claim='already-claimed' WHERE id=21", "UPDATE backups SET service_id=2 WHERE id=19",
            "UPDATE jobs SET payload_json='{}'", "UPDATE jobs SET payload_json=payload_json||' '",
            "INSERT INTO jobs SELECT 32,type,status,payload_json,attempts,reserved_at,reserved_by,completed_at,updated_at FROM jobs WHERE id=31"
        ] as $change) {
            $pdo=$fixture();
            $before=QueuedRestoreWithdrawal::preview($pdo,31);
            $pdo->exec($change);
            test_assert_throws(static fn()=>QueuedRestoreWithdrawal::withdraw($pdo,31,5,$before['receipt']),DomainException::class);
            test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id=21')->fetchColumn());
        }
    },
    'only a current administrator can withdraw and an audit failure unwinds both states' => static function () use ($fixture): void {
        $pdo=$fixture();
        $details=QueuedRestoreWithdrawal::preview($pdo,31);
        foreach ([6,7,99] as $id) {
            test_assert_throws(static fn()=>QueuedRestoreWithdrawal::withdraw($pdo,31,$id,$details['receipt']),DomainException::class);
        }
        $pdo->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'audit rejected'); END");
        test_assert_throws(static fn()=>QueuedRestoreWithdrawal::withdraw($pdo,31,5,$details['receipt']),RuntimeException::class);
        test_assert_same('queued',$pdo->query('SELECT status FROM jobs WHERE id=31')->fetchColumn());
        test_assert_same('queued',$pdo->query('SELECT status FROM backup_restores WHERE id=21')->fetchColumn());
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
        $pdo->exec('DROP TRIGGER fail_audit');
        QueuedRestoreWithdrawal::withdraw($pdo,31,5,$details['receipt']);
    },
    'job view needs a server-verified receipt and explicit accessible confirmation' => static function () use ($fixture): void {
        $job=['id'=>31,'status'=>'queued','type'=>'backup.restore','attempts'=>0,'max_attempts'=>5,'reserved_by'=>null,
            'updated_at'=>'2026-12-07 23:00:00','payload'=>[],'attempts_log'=>[],'provisioning_steps'=>[]];
        $render=static function (?array $restoreWithdrawal) use ($job): string {
            ob_start();
            try {
                require dirname(__DIR__,2).'/views/admin/job-detail.php';
                return (string) ob_get_contents();
            } finally {ob_end_clean();}
        };
        $before=$_SESSION??null;
        $_SESSION=[];
        try {
            $pdo=$fixture();
            $html=$render(QueuedRestoreWithdrawal::preview($pdo,31));
            test_assert_true(str_contains($html,'method="post" action="/admin/jobs/31/withdraw-backup-restore"'));
            test_assert_true(str_contains($html,'name="confirm" type="checkbox" value="withdraw" required'));
            test_assert_true(str_contains($html,'for="confirm-restore-withdrawal"') && str_contains($html,'name="_csrf"'));
            $pdo->exec("UPDATE jobs SET attempts=1");
            test_assert_true(!str_contains($render(QueuedRestoreWithdrawal::preview($pdo,31)),'withdraw-backup-restore'));
        } finally {
            if ($before===null) {unset($_SESSION);}
            else {$_SESSION=$before;}
        }
    },
    'the staff action rejects forged consent, bad CSRF, nonadmins and impersonation before touching the queue' => static function () use ($fixture): void {
        $pdo=$fixture();
        $preview=QueuedRestoreWithdrawal::preview($pdo,31);
        $auth=new class extends App\Services\AuthService {
            public bool $admin=true;
            public function __construct() {}
            public function user(): ?array {return ['id'=>5];}
            public function refreshUser(): ?array {return $this->user();}
            public function hasRole(string $role): bool {return $this->admin && $role==='admin';}
        };
        $db=new class($pdo) extends App\Database\Database {
            public function __construct(private readonly PDO $fixture) {}
            public function pdo(): PDO {return $this->fixture;}
        };
        $app=new class($auth,$db) extends App\Application {
            public int $reads=0;
            public function __construct(private readonly App\Services\AuthService $fixtureAuth,private readonly App\Database\Database $fixtureDb) {parent::__construct([]);}
            public function auth(): App\Services\AuthService {return $this->fixtureAuth;}
            public function db(): App\Database\Database {$this->reads++;return $this->fixtureDb;}
        };
        $controller=new App\Controllers\AdminController($app);
        $path='/admin/jobs/31/withdraw-backup-restore';
        $dispatch=static fn(array $body) => $controller->withdrawBackupRestore(new App\Http\Request('POST',$path,[],$body,'',[],[],['id'=>'31']));
        $before=$_SESSION??null;
        $_SESSION=[];
        try {
            $confirmed=['_csrf'=>csrf_token(),'confirm'=>'withdraw','receipt'=>$preview['receipt']];
            $invalid = $dispatch(array_replace($confirmed,['_csrf'=>'invalid']));
            $dispatch(array_replace($confirmed,['confirm'=>['withdraw']]));
            $auth->admin=false;
            $dispatch($confirmed);
            $auth->admin=true;
            $_SESSION['admin_customer_preview']=true;
            $impersonating = $dispatch($confirmed);
            unset($_SESSION['admin_customer_preview']);
            test_assert_same(0,$app->reads);
            test_assert_same('queued',$pdo->query('SELECT status FROM jobs')->fetchColumn());
            $response=$dispatch($confirmed);
            test_assert_same(303,(new ReflectionProperty($response,'status'))->getValue($response));
            test_assert_same('/admin/jobs/31', (new ReflectionProperty($response,'headers'))->getValue($response)['Location']);
            test_assert_same('cancelled',$pdo->query('SELECT status FROM jobs')->fetchColumn());
            foreach ([$response,$invalid,$impersonating] as $result) {
                $headers = (new ReflectionProperty($result,'headers'))->getValue($result);
                test_assert_same('private, no-store', $headers['Cache-Control'] ?? null);
                test_assert_same('no-referrer', $headers['Referrer-Policy'] ?? null);
            }
        } finally {
            if ($before===null) {unset($_SESSION);}
            else {$_SESSION=$before;}
        }
    },
];
