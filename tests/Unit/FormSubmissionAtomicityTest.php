<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

use App\Services\FormSubmissionTransaction;

function atomic_form_fixture(): array
{
    $fixture=new Tests\Support\BuilderSocialLinksFixture();$app=$fixture->application();$pdo=$app->db()->pdo();
    $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT; ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT; ALTER TABLE website_form_submissions ADD COLUMN ip_address TEXT; ALTER TABLE website_form_submissions ADD COLUMN user_agent TEXT; ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT;');
    $pdo->prepare('UPDATE website_page_revisions SET content_json=:raw WHERE page_id=:page')->execute(['raw'=>'{"sections":[{"type":"form","enabled":true,"success_message":"Stored receipt"}]}','page'=>$fixture->contactPageId]);
    $pdo->exec("UPDATE websites SET publish_status='published'; UPDATE website_pages SET is_published=1,published_revision_id=current_revision_id");
    return [$fixture,$app,$pdo,new App\Http\Request('POST','/forms/submit',[],['name'=>'Test','email'=>'test@example.test','message'=>'Synthetic'],'',[])];
}

class AtomicReceiptFaultPDO extends PDO
{
    public array $trace=[];
    public string $driver='sqlite';
    public string $engine='InnoDB';
    public string $fault='';
    public function __construct() {parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$this->exec('CREATE TABLE website_form_submissions(id INTEGER);CREATE TABLE service_events(id INTEGER);CREATE TABLE audit_logs(id INTEGER);CREATE TABLE form_delivery_settings(id INTEGER);CREATE TABLE form_delivery_intents(id INTEGER);CREATE TABLE jobs(id INTEGER);CREATE TABLE job_attempts(id INTEGER);CREATE TABLE websites(id INTEGER);CREATE TABLE services(id INTEGER);CREATE TABLE website_pages(id INTEGER);CREATE TABLE website_page_revisions(id INTEGER)');}
    public function getAttribute(int $attribute): mixed {return $attribute===PDO::ATTR_DRIVER_NAME?$this->driver:parent::getAttribute($attribute);}
    public function beginTransaction(): bool {$this->trace[]='begin';return $this->fault==='begin-false'?false:parent::beginTransaction();}
    public function query(string $query, ?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        $this->trace[]=$query;
        if(str_contains($query,'information_schema.TABLES')) {
            $pinPage = str_contains($query, 'website_page_revisions');
            $query="SELECT 'website_form_submissions' AS TABLE_NAME,'InnoDB' AS ENGINE UNION ALL SELECT 'service_events','InnoDB'";
            $query.=" UNION ALL SELECT 'form_delivery_settings','InnoDB' UNION ALL SELECT 'form_delivery_intents','InnoDB' UNION ALL SELECT 'jobs','InnoDB' UNION ALL SELECT 'job_attempts','InnoDB' UNION ALL SELECT 'websites','InnoDB' UNION ALL SELECT 'services','InnoDB' UNION ALL SELECT 'website_pages','InnoDB'";
            if ($pinPage) { $query .= " UNION ALL SELECT 'website_page_revisions','InnoDB'"; }
            if($this->engine!=='missing') {$query.=" UNION ALL SELECT 'audit_logs','".$this->engine."'";}
        }
        return parent::query($query);
    }
    public function commit(): bool {
        $this->trace[]='commit';
        if($this->fault==='commit-false') {return false;}
        if($this->fault==='commit-throw') {throw new PDOException('fixture commit error');}
        if($this->fault==='commit-after') {parent::commit();throw new PDOException('fixture lost acknowledgement');}
        return parent::commit();
    }
    public function rollBack(): bool {$this->trace[]='rollback';if($this->fault==='rollback-false'){return false;}if($this->fault==='rollback-throw'){throw new PDOException('fixture rollback error');}return parent::rollBack();}
    public function cleanup(): void {if(parent::inTransaction()){parent::rollBack();}}
}

return [
    'Actual form receipt commits all three rows or rolls every write back on event and audit failures' => static function(): void {
        foreach(['success','service_events','audit_logs'] as $fail) {
            [$fixture,$app,$pdo,$request]=atomic_form_fixture();try {
                $tables=['website_form_submissions','service_events','audit_logs'];$before=[];foreach($tables as $table){$before[$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();}
                if($fail!=='success') {$pdo->exec("CREATE TRIGGER reject_receipt BEFORE INSERT ON $fail BEGIN SELECT RAISE(FAIL,'synthetic failure'); END");}
                if($fail==='success'){
                    test_assert_same('Stored receipt',$app->forms()->submit(20,$fixture->contactPageId,$request));
                    $receipt = $pdo->query('SELECT source_page_id, source_page_title FROM website_form_submissions')->fetch(PDO::FETCH_ASSOC);
                    test_assert_same($fixture->contactPageId, (int) $receipt['source_page_id']);
                    test_assert_same('Contact', $receipt['source_page_title']);
                }
                else{test_assert_throws(static fn()=>$app->forms()->submit(20,$fixture->contactPageId,$request),RuntimeException::class,'could not be confirmed');}
                foreach($tables as $table){test_assert_same($before[$table]+($fail==='success'?1:0),(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());}
                test_assert_same(false,$pdo->inTransaction());
            }finally{$fixture->cleanup();}
        }
    },
    'A repeated receipt token saves one message and never overwrites it with different content' => static function (): void {
        [$fixture,$app,$pdo,$request]=atomic_form_fixture();
        try {
            $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN attempt_token_sha256 TEXT;
                ALTER TABLE website_form_submissions ADD COLUMN attempt_revision_id INTEGER;
                CREATE UNIQUE INDEX form_attempt_fixture ON website_form_submissions(website_id,source_page_id,attempt_token_sha256)');
            $token=str_repeat('a',32);
            $input=['name'=>'Test','email'=>'test@example.test','message'=>'Synthetic','form_attempt'=>$token];
            $post=static fn(array $body,array $query=[]):App\Http\Request=>new App\Http\Request('POST','/forms/submit',$query,$body,'',[]);
            $submit=static fn(array $body,array $query=[]):string=>$app->forms()->submit(20,$fixture->contactPageId,$post($body,$query));
            test_assert_same('Stored receipt',$submit($input));
            test_assert_same('Stored receipt',$submit($input));
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='form_submission_received'")->fetchColumn());
            test_assert_same(hash('sha256',$token),$pdo->query('SELECT attempt_token_sha256 FROM website_form_submissions')->fetchColumn());
            test_assert_throws(fn()=>$submit(array_replace($input,['message'=>'Different attempt'])),RuntimeException::class,'matches a different message');
            test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same('Stored receipt',$submit(array_diff_key($input,['form_attempt'=>true]),['form_attempt'=>$token]));
            test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_throws(fn()=>$submit(array_replace($input,['form_attempt'=>['bad']])),RuntimeException::class);
            test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
        } finally {$fixture->cleanup();}
    },
    'A published target removed between validation and locking writes no receipt or delivery' => static function (): void {
        [$fixture, $source, $pdo, $request] = atomic_form_fixture();
        try {
            $replace = static function () use ($pdo, $fixture): void {
                $change = $pdo->prepare('UPDATE website_pages SET is_published = 0 WHERE id=:page');
                $change->execute(['page' => $fixture->contactPageId]);
            };
            $connection = new class($source->config('db.dsn'), $replace) extends PDO {
                public function __construct(string $dsn, private readonly Closure $replace)
                {
                    parent::__construct($dsn, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                }

                public function beginTransaction(): bool
                {
                    ($this->replace)();
                    return parent::beginTransaction();
                }
            };
            $database = new class($connection) extends App\Database\Database {
                public function __construct(private readonly PDO $connection) { parent::__construct([]); }
                public function pdo(): PDO { return $this->connection; }
            };
            $app = new class($source->config(), $database) extends App\Application {
                public function __construct(array $config, private readonly App\Database\Database $database) { parent::__construct($config); }
                public function db(): App\Database\Database { return $this->database; }
            };
            $activity = (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
            test_assert_throws(static fn () => $app->forms()->submit(20, $fixture->contactPageId, $request),
                RuntimeException::class, App\Services\FormService::TARGET_CHANGED_ERROR);
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM form_delivery_intents')->fetchColumn());
            test_assert_same($activity, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_same(false, $connection->inTransaction());
        } finally {
            unset($app, $database, $connection, $replace, $pdo, $source);
            $fixture->cleanup();
        }
    },
    'Receipt refuses ambient transactions without committing or rolling back the callers work' => static function(): void {
        $pdo=new AtomicReceiptFaultPDO();$pdo->beginTransaction();$pdo->exec('INSERT INTO service_events VALUES(9)');$calls=0;
        test_assert_throws(static function()use($pdo,&$calls){FormSubmissionTransaction::run($pdo,static function()use(&$calls){$calls++;});},RuntimeException::class,'existing transaction');
        test_assert_same(0,$calls);test_assert_same(true,$pdo->inTransaction());test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());$pdo->cleanup();
    },
    'MySQL engine verification follows metadata reads and refuses missing or nontransactional tables before writes' => static function(): void {
        foreach(['InnoDB','MyISAM','missing'] as $engine){$pdo=new AtomicReceiptFaultPDO();$pdo->driver='mysql';$pdo->engine=$engine;$calls=0;
            $run=static function()use($pdo,&$calls){return FormSubmissionTransaction::run($pdo,static function()use($pdo,&$calls){$calls++;$pdo->exec('INSERT INTO website_form_submissions VALUES(1)');return 'ok';});};
            if($engine==='InnoDB'){test_assert_same('ok',$run());test_assert_same(1,$calls);}else{test_assert_throws($run,RuntimeException::class);test_assert_same(0,$calls);}
            test_assert_same('begin',$pdo->trace[0]);test_assert_same('SELECT * FROM website_form_submissions LIMIT 0',$pdo->trace[1]);test_assert_same('SELECT * FROM service_events LIMIT 0',$pdo->trace[2]);test_assert_same('SELECT * FROM audit_logs LIMIT 0',$pdo->trace[3]);test_assert_true(str_contains($pdo->trace[11],'information_schema'));test_assert_same(false,$pdo->inTransaction());
        }
    },
    'Submission lock profile verifies the published revision table before invoking the write' => static function (): void {
        $pdo = new AtomicReceiptFaultPDO();
        $pdo->driver = 'mysql';
        test_assert_same('saved', FormSubmissionTransaction::run($pdo, static fn (): string => 'saved', pinPublishedPage: true));
        test_assert_true(in_array('SELECT * FROM website_page_revisions LIMIT 0', $pdo->trace, true));
        $pdo->exec('DROP TABLE website_page_revisions');
        test_assert_throws(static fn () => FormSubmissionTransaction::run($pdo, static function (): void {
            throw new LogicException('Must not reach the write.');
        }, pinPublishedPage: true), RuntimeException::class);
        test_assert_same(false, $pdo->inTransaction());
    },
    'Unsupported driver silent error mode and unavailable table fail without invoking writes' => static function(): void {
        foreach(['driver','silent','missing'] as $case){$pdo=new AtomicReceiptFaultPDO();$calls=0;if($case==='driver'){$pdo->driver='pgsql';}elseif($case==='silent'){$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_SILENT);}else{$pdo->exec('DROP TABLE audit_logs');}
            test_assert_throws(static function()use($pdo,&$calls){FormSubmissionTransaction::run($pdo,static function()use(&$calls){$calls++;});},RuntimeException::class);test_assert_same(0,$calls);test_assert_same(false,$pdo->inTransaction());
        }
    },
    'Begin commit and rollback faults never replay writes or report successful receipt including lost commit acknowledgement' => static function(): void {
        foreach(['begin-false','commit-false','commit-throw','commit-after','rollback-false','rollback-throw'] as $fault){$pdo=new AtomicReceiptFaultPDO();$pdo->fault=$fault;$calls=0;
            test_assert_throws(static function()use($pdo,$fault,&$calls){FormSubmissionTransaction::run($pdo,static function()use($pdo,$fault,&$calls){$calls++;$pdo->exec('INSERT INTO website_form_submissions VALUES(1)');if(str_starts_with($fault,'rollback')){throw new RuntimeException('write failure');}});},RuntimeException::class);
            test_assert_same($fault==='begin-false'?0:1,$calls);$pdo->cleanup();test_assert_same($fault==='commit-after'?1:0,(int)$pdo->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
        }
    },
];
