<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

use App\Services\RegistrarOperationLedger;

function registrar_hold_queue_fixture(bool $isAdmin = true): array
{
    [$source, $pdo] = registrar_ledger_fixture();
    $ledger = new RegistrarOperationLedger($pdo);
    for ($id = 1; $id <= 15; $id++) {
        $job = registrar_ledger_claim($source, registrar_ledger_payload('domain.register', 'hold-' . $id . '.example.test'));
        test_assert_same($id, $ledger->hold($job)['operation_id']);
    }
    $pdo->exec("UPDATE domain_registrar_operations SET state='uncertain' WHERE id=13;
        UPDATE domain_registrar_operations SET state='cancelled',active_domain=NULL WHERE id=12;
        UPDATE jobs SET payload_json='raw-fixture-provider-body' WHERE id=14;
        DELETE FROM jobs WHERE id=15;");
    $app = new class($isAdmin, new RegistrarLedgerDatabase($pdo)) extends App\Application {
        public function __construct(private readonly bool $isAdmin, private readonly App\Database\Database $fixtureDb) { parent::__construct([]); }
        public function auth(): App\Services\AuthService
        {
            return new class($this->isAdmin) extends App\Services\AuthService {
                public function __construct(private readonly bool $isAdmin) {}
                public function user(): ?array { return ['id'=>$this->isAdmin ? 10 : 11]; }
                public function refreshUser(): ?array { return $this->user(); }
                public function hasRole(string $role): bool { return $this->isAdmin && $role === 'admin'; }
            };
        }
        public function db(): App\Database\Database
        {
            if (!$this->isAdmin) { throw new RuntimeException('The admin guard must run before reading the ledger.'); }
            return $this->fixtureDb;
        }
        public function render(string $template, array $data = [], int $status = 200): App\Http\Response
        {
            test_assert_true(in_array($template,['admin/jobs','admin/registrar-holds'],true));
            extract($data, EXTR_SKIP);
            ob_start();
            require dirname(__DIR__, 2) . '/views/' . $template . '.php';
            return new App\Http\Response((string)ob_get_clean(), $status);
        }
    };
    return [$app, $pdo];
}

function registrar_hold_queue_request(App\Application $app, array $query): array
{
    $queue = ($query['view'] ?? null) === 'registrar-holds';
    unset($query['view']);
    $request = new App\Http\Request('GET',$queue ? '/admin/registrar-holds' : '/admin/jobs',$query,[],'',[],[],[]);
    $controller = new App\Controllers\AdminController($app);
    $response = $queue ? $controller->registrarHoldQueue($request) : $controller->jobs($request);
    $result = [];
    foreach (['status','body','headers'] as $field) {
        $result[$field] = (new ReflectionProperty(App\Http\Response::class, $field))->getValue($response);
    }
    return $result;
}

return [
    'Registrar summary reads only allowlisted bound state without writing or dispatching' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);$ledger = new RegistrarOperationLedger($pdo);$ledger->hold($job);
        foreach (['held','uncertain','cancelled'] as $state) {
            $pdo->prepare('UPDATE domain_registrar_operations SET state=:s,active_domain=:d')->execute(['s' => $state, 'd' => $state === 'cancelled' ? null : 'synthetic-example.invalid']);
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            $summary = $ledger->summaryForJob((int) $job['id']);
            test_assert_same(['availability','operation_id','job_id','service_id','customer_id','domain_name','revision','state'], array_keys($summary));
            test_assert_same($state, $summary['state']);test_assert_same('synthetic-example.invalid', $summary['domain_name']);
            test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());test_assert_same([], $app->messages->notifications);
        }
    },
    'Registrar summary refuses corrupt foreign orphaned or changed bindings without leaking identity' => static function (): void {
        foreach (["UPDATE domain_registrar_operations SET active_domain='foreign.invalid'", "UPDATE domain_registrar_operations SET state='cancelled'", "UPDATE domain_registrar_operations SET dispatch_fenced_at='2099-01-01'", "UPDATE domain_registrar_operations SET context_json='bad'", "UPDATE domain_registrar_operations SET domain_name='<script>foreign</script>'", "UPDATE domain_registrar_operations SET state='dispatch-now'", 'UPDATE services SET customer_id=3 WHERE id=1', 'DELETE FROM services WHERE id=1', 'DELETE FROM customers WHERE id=2', "UPDATE jobs SET payload_json='{}'", "UPDATE jobs SET type='domain.renew'", 'UPDATE domain_registrar_operations SET customer_id=3', 'UPDATE domain_registrar_operations SET revision=0'] as $sql) {
            [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);$ledger = new RegistrarOperationLedger($pdo);$ledger->hold($job);$pdo->exec($sql);
            test_assert_same(['availability' => 'inconsistent'], $ledger->summaryForJob((int) $job['id']));
        }
    },
    'Registrar absent optional ledger is explicit but unrelated database errors are not concealed' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);$ledger = new RegistrarOperationLedger($pdo);
        test_assert_same(['availability' => 'absent'], $ledger->summaryForJob((int) $job['id']));
        test_assert_same(null, $ledger->summaryForJob(999));
        $pdo->exec('DROP TABLE domain_registrar_operations');test_assert_same(['availability' => 'unavailable'], $ledger->summaryForJob((int) $job['id']));
        $pdo->exec('CREATE TABLE domain_registrar_operations(id INTEGER)');test_assert_throws(static fn () => $ledger->summaryForJob((int) $job['id']), PDOException::class);
    },
    'Simulated domain jobs do not display a NameSilo intent warning when no ledger record exists' => static function (): void {
        [$app, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($app);$pdo->exec("UPDATE jobs SET payload_json='{}'");$ledger = new RegistrarOperationLedger($pdo);
        test_assert_same(null, $ledger->summaryForJob((int) $job['id']));$pdo->exec('DROP TABLE domain_registrar_operations');
        test_assert_same(null, $ledger->summaryForJob((int) $job['id']));
    },
    'Registrar read projection never requests MySQL writer locks' => static function (): void {
        $pdo = new class extends PDO {
            public array $queries = [];
            public function __construct() { parent::__construct('sqlite::memory:'); }
            public function getAttribute(int $attribute): mixed { return $attribute === PDO::ATTR_DRIVER_NAME ? 'mysql' : parent::getAttribute($attribute); }
            public function prepare(string $query, array $options = []): PDOStatement|false { $this->queries[] = $query;return parent::prepare($query, $options); }
        };
        $pdo->exec('CREATE TABLE jobs(id INTEGER,type TEXT,payload_json TEXT); CREATE TABLE domain_registrar_operations(job_id INTEGER)');
        $pdo->prepare('INSERT INTO jobs VALUES(1,:type,:payload)')->execute(['type'=>'domain.register','payload'=>'{"expected_provider":"namesilo"}']);$pdo->queries=[];
        test_assert_same(['availability'=>'absent'], (new RegistrarOperationLedger($pdo))->summaryForJob(1));
        test_assert_same(2, count($pdo->queries));
        foreach ($pdo->queries as $query) { test_assert_true(str_starts_with($query, 'SELECT '));test_assert_true(!str_contains(strtoupper($query), 'FOR UPDATE')); }
    },
    'Registrar summary queries remain behind existing controller admin guard' => static function (): void {
        $auth = new class extends App\Services\AuthService {
            public function __construct() {}
            public function user(): ?array { return ['id' => 11]; }
            public function hasRole(string $role): bool { return false; }
        };
        $app = new class($auth) extends App\Application {
            public function __construct(private readonly App\Services\AuthService $fake) { parent::__construct([]); }
            public function auth(): App\Services\AuthService { return $this->fake; }
            public function db(): App\Database\Database { throw new RuntimeException('Unauthorized database query'); }
            public function services(): App\Services\ServiceQueryService { throw new RuntimeException('Unauthorized service query'); }
        };
        $response = (new App\Controllers\AdminController($app))->jobDetail(new App\Http\Request('GET','/admin/jobs/1',[],[],'',[],[],['id' => '1']));
        test_assert_true($response instanceof App\Http\Response);
        $headers = (new ReflectionProperty($response,'headers'))->getValue($response);
        test_assert_same('/dashboard', $headers['Location']);
        test_assert_same('private, no-store', $headers['Cache-Control'] ?? null);
        test_assert_same('no-referrer', $headers['Referrer-Policy'] ?? null);
    },
    'Authorized admin job controller passes the real bound registrar projection into its render' => static function (): void {
        [$fixture, $pdo] = registrar_ledger_fixture();$job = registrar_ledger_claim($fixture);(new RegistrarOperationLedger($pdo))->hold($job);
        $auth = new class extends App\Services\AuthService {
            public function __construct() {}
            public function user(): ?array { return ['id'=>10]; }
            public function hasRole(string $role): bool { return $role === 'admin'; }
        };
        $queries = new class($job) extends App\Services\ServiceQueryService {
            public function __construct(private readonly array $job) {}
            public function jobDetail(int $jobId): ?array { return $jobId === (int) $this->job['id'] ? $this->job : null; }
        };
        $app = new class($auth, $queries, new RegistrarLedgerDatabase($pdo)) extends App\Application {
            public array $captured = [];
            public function __construct(private readonly App\Services\AuthService $fakeAuth, private readonly App\Services\ServiceQueryService $queries, private readonly App\Database\Database $database) { parent::__construct([]); }
            public function auth(): App\Services\AuthService { return $this->fakeAuth; }
            public function services(): App\Services\ServiceQueryService { return $this->queries; }
            public function db(): App\Database\Database { return $this->database; }
            public function render(string $template, array $data = [], int $status = 200): App\Http\Response { $this->captured = ['template'=>$template,'data'=>$data];return new App\Http\Response('fixture', $status); }
        };
        $before = $pdo->query('SELECT total_changes()')->fetchColumn();
        $controller = new App\Controllers\AdminController($app);
        $response = $controller->jobDetail(new App\Http\Request('GET','/admin/jobs/1',[],[],'',[],[],['id'=>(string)$job['id']]));
        $missing = $controller->jobDetail(new App\Http\Request('GET','/admin/jobs/999',[],[],'',[],[],['id'=>'999']));
        foreach ([$response,$missing] as $result) {
            $headers = (new ReflectionProperty($result,'headers'))->getValue($result);
            test_assert_same('private, no-store', $headers['Cache-Control'] ?? null);
            test_assert_same('no-referrer', $headers['Referrer-Policy'] ?? null);
        }
        test_assert_same('/admin/jobs', (new ReflectionProperty($missing,'headers'))->getValue($missing)['Location']);
        test_assert_same('admin/job-detail', $app->captured['template']);test_assert_same('held', $app->captured['data']['registrarIntent']['state']);
        test_assert_same((int)$job['id'], $app->captured['data']['registrarIntent']['job_id']);test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
    },
    'Registrar job view escapes allowlisted fields and offers no paid action' => static function (): void {
        $job = ['id'=>1,'type'=>'domain.register','status'=>'failed','attempts'=>1,'max_attempts'=>3,'reserved_by'=>'test','updated_at'=>'test','payload'=>[], 'attempts_log'=>[], 'provisioning_steps'=>[]];
        $registrarIntent = ['availability'=>'available','operation_id'=>1,'job_id'=>1,'service_id'=>1,'customer_id'=>2,'domain_name'=>'<script>alert(1)</script>','revision'=>1,'state'=>'uncertain'];
        ob_start();require dirname(__DIR__,2) . '/views/admin/job-detail.php';$html = ob_get_clean();
        test_assert_true(!str_contains($html, '<script>'));test_assert_true(str_contains($html, '&lt;script&gt;'));
        test_assert_true(str_contains($html, 'Reconciliation is required'));test_assert_true(str_contains($html, 'Paid registrar dispatch is disabled'));
        test_assert_true(str_contains($html, 'value="quarantine"'));
        test_assert_true(!str_contains($html, 'value="cancel-unexecuted"'));
    },
    'Registrar holds retain moved or orphaned records without leaking raw state or offering a write' => static function (): void {
        [$app, $pdo] = registrar_hold_queue_fixture();
        $changes = $pdo->query('SELECT total_changes()')->fetchColumn();
        $ledger = new RegistrarOperationLedger($pdo);
        $page = $ledger->unresolvedPage(null);
        test_assert_same([15,14,13,11,10,9,8,7,6,5,4,3], array_column($page['rows'],'operationId'));
        test_assert_same(3, $page['nextBefore']);
        test_assert_same(['operationId'=>15,'state'=>'unverified','jobId'=>null,'domain'=>null], $page['rows'][0]);
        test_assert_same(['operationId'=>14,'state'=>'unverified','jobId'=>null,'domain'=>null], $page['rows'][1]);
        test_assert_same(['operationId'=>13,'state'=>'uncertain','jobId'=>13,'domain'=>'hold-13.example.test'], $page['rows'][2]);
        test_assert_same([2,1],array_column($ledger->unresolvedPage(3)['rows'],'operationId'));
        test_assert_same(null,$ledger->unresolvedPage(3)['nextBefore']);
        $first = registrar_hold_queue_request($app,['view'=>'registrar-holds']);
        test_assert_same(200,$first['status']);
        test_assert_same('private, no-store',$first['headers']['Cache-Control']);
        foreach (['hold-15.example.test','hold-14.example.test','/admin/jobs/15','/admin/jobs/14','raw-fixture-provider-body','context_sha256'] as $hidden) {
            test_assert_true(!str_contains($first['body'],$hidden), 'Unexpected disclosure: ' . $hidden);
        }
        test_assert_true(preg_match('/<form\b[^>]*method="get"/i', $first['body']) === 1);
        test_assert_true(preg_match('/<form\b[^>]*method=["\']post/i', $first['body']) === 0);
        test_assert_true(str_contains($first['body'],'Inspect job #13'));
        test_assert_true(str_contains($first['body'],'/admin/registrar-holds?before=3'));
        test_assert_same($changes,$pdo->query('SELECT total_changes()')->fetchColumn());
    },
    'Exact hold lookup finds older unresolved references and preserves unverified redaction without mutation' => static function (): void {
        [$app,$pdo]=registrar_hold_queue_fixture();
        $before=$pdo->query('SELECT total_changes()')->fetchColumn();
        $ledger=new RegistrarOperationLedger($pdo);
        test_assert_same([1],array_column($ledger->unresolvedPage(null,1)['rows'],'operationId'));
        test_assert_same([15],array_column($ledger->unresolvedPage(1,15)['rows'],'operationId'));
        test_assert_same(['rows'=>[], 'nextBefore'=>null],$ledger->unresolvedPage(null,12));
        $lookup=registrar_hold_queue_request($app,['view'=>'registrar-holds','hold'=>'#1','before'=>'3']);
        test_assert_same(200,$lookup['status']);
        test_assert_same('private, no-store',$lookup['headers']['Cache-Control']);
        test_assert_true(str_contains($lookup['body'],'Inspect job #1'));
        test_assert_true(!str_contains($lookup['body'],'Inspect job #13'));
        test_assert_true(!str_contains($lookup['body'],'Older holds'));
        foreach ([14,15] as $id) {
            $hidden=registrar_hold_queue_request($app,['view'=>'registrar-holds','hold'=>(string)$id]);
            test_assert_same(200,$hidden['status']);
            test_assert_true(str_contains($hidden['body'],'Hold #'.$id));
            test_assert_true(str_contains($hidden['body'],'Could not verify the original job or site'));
            test_assert_true(!str_contains($hidden['body'],'hold-'.$id.'.example.test'));
            test_assert_true(!str_contains($hidden['body'],'/admin/jobs/'.$id));
            test_assert_true(!str_contains($hidden['body'],'raw-fixture-provider-body'));
        }
        foreach (['12','999'] as $absent) {
            $response=registrar_hold_queue_request($app,['view'=>'registrar-holds','hold'=>$absent]);
            test_assert_same(200,$response['status']);
            test_assert_true(str_contains($response['body'],'No unresolved hold matches #'.$absent));
        }
        foreach (['#0','##1','1 OR 1=1',['1'],str_repeat('9',50)] as $invalid) {
            $response=registrar_hold_queue_request($app,['view'=>'registrar-holds','hold'=>$invalid]);
            test_assert_same(422,$response['status']);
            test_assert_true(str_contains($response['body'],'Enter one valid hold number'));
            test_assert_true(!str_contains($response['body'],'Inspect job #'));
            test_assert_true(!str_contains($response['body'],'hold-13.example.test'));
            test_assert_true(str_contains($response['body'],'Clear hold lookup'));
        }
        test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        [$noAccess]=registrar_hold_queue_fixture(false);
        $denied=registrar_hold_queue_request($noAccess,['view'=>'registrar-holds','hold'=>'#1']);
        test_assert_same('/dashboard',$denied['headers']['Location']);
    },
    'Registrar hold recovery keeps ordinary Jobs usable and refuses non-admin access before query' => static function (): void {
        [$app,$pdo] = registrar_hold_queue_fixture();
        $invalid = registrar_hold_queue_request($app,['view'=>'registrar-holds','before'=>['injected']]);
        test_assert_same(422,$invalid['status']);
        test_assert_true(str_contains($invalid['body'],'Newest holds'));
        test_assert_true(!str_contains($invalid['body'],'hold-13.example.test'));
        $pdo->exec('DROP TABLE domain_registrar_operations');
        $unavailable = registrar_hold_queue_request($app,['view'=>'registrar-holds']);
        test_assert_same(503,$unavailable['status']);
        test_assert_true(str_contains($unavailable['body'],'Saved registrar holds are unavailable'));
        test_assert_true(!str_contains($unavailable['body'],'domain_registrar_operations'));
        $ordinary = registrar_hold_queue_request($app,[]);
        test_assert_same(200,$ordinary['status']);
        test_assert_true(str_contains($ordinary['body'],'aria-label="Jobs table"'));
        [$noAccess] = registrar_hold_queue_fixture(false);
        $denied = registrar_hold_queue_request($noAccess,['view'=>'registrar-holds']);
        test_assert_same('/dashboard',$denied['headers']['Location']);
        test_assert_true(!str_contains($denied['body'],'hold-13.example.test'));
    },
];
