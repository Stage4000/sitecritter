<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/RegistrarLedgerFixture.php';

use App\Services\RegistrarOperationLedger;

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
        (new App\Controllers\AdminController($app))->jobDetail(new App\Http\Request('GET','/admin/jobs/1',[],[],'',[],[],['id'=>(string)$job['id']]));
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
];
