<?php
declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

return [
    'Private invoice details show exact recorded lines, currency and status without serving other owners' => static function (): void {
        $beforeSession = $_SESSION ?? [];
        $_SESSION = [];
        try {
            $app = new class(['db'=>['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'',
                'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]], 'paths'=>['views'=>dirname(__DIR__, 2).'/views']]) extends Application {
                public ?array $actor = ['id'=>7, 'customer_id'=>1, 'roles'=>['customer']];
                public bool $support = false;
                public function auth(): AuthService
                {
                    return new class($this->actor, $this->support) extends AuthService {
                        public function __construct(private readonly ?array $fixtureActor, private readonly bool $support) {}
                        public function refreshUser(): ?array { return $this->fixtureActor; }
                        public function user(): ?array { return $this->fixtureActor; }
                        public function hasRole(string $role): bool { return in_array($role, $this->fixtureActor['roles'] ?? [], true); }
                        public function inCustomerSupport(): bool { return $this->support; }
                    };
                }
                public function render(string $template, array $data = [], int $status = 200): Response
                {
                    return new Response($this->view()->renderStandalone($template, $data), $status);
                }
            };
            $pdo = $app->db()->pdo();
            $pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY,customer_id INTEGER);
                CREATE TABLE invoices (id INTEGER PRIMARY KEY,customer_id INTEGER,order_id INTEGER,status TEXT,total_amount TEXT,currency TEXT,due_at TEXT,paid_at TEXT);
                CREATE TABLE invoice_items (id INTEGER PRIMARY KEY,invoice_id INTEGER,description TEXT,amount TEXT);
                INSERT INTO orders VALUES (101,1),(102,2),(103,1),(104,1);
                INSERT INTO invoices VALUES
                  (201,1,101,'unpaid','37.19','CAD','2026-12-10',NULL),
                  (202,2,102,'paid','10.00','USD','2026-12-10','2026-12-02'),
                  (203,1,102,'paid','10.00','USD','2026-12-10','2026-12-02'),
                  (204,1,103,'waived','8.00','USD','2026-12-10',NULL),
                  (205,1,104,'paid','39.00','USD','2026-12-10','2026-12-02');
                INSERT INTO invoice_items VALUES
                  (1,201,'Website hosting <North>','25.00'),(2,201,'Email hosting (2 inboxes)','12.19'),
                  (3,202,'Private invoice line','10.00'),(4,203,'Inconsistent invoice record','10.00')");
            for ($i=0; $i<101; $i++) {
                $pdo->exec("INSERT INTO invoice_items(invoice_id,description,amount) VALUES (205,'Do not show a partial breakdown','0.01')");
            }
            $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
            $send = static function (string $path) use ($router, $app): array {
                $reply = $router->dispatch(new Request('GET', $path, [], [], '', []), $app);
                return array_map(static fn(string $field): mixed => (new ReflectionProperty(Response::class, $field))->getValue($reply),
                    ['status','headers','body']);
            };
            $snapshot = $pdo->query('SELECT * FROM invoice_items')->fetchAll(PDO::FETCH_ASSOC);
            [$status,$headers,$body] = $send('/billing/invoices/201');
            test_assert_same(200, $status);
            test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
            test_assert_same('noindex, nofollow', $headers['X-Robots-Tag']);
            foreach (['Invoice #201','37.19 CAD','Website hosting &lt;North&gt;','Email hosting (2 inboxes)','12.19 CAD','Unpaid','invoice_search=%23201#invoice-201'] as $expected) {
                test_assert_true(str_contains($body, $expected));
            }
            test_assert_true(!str_contains($body, 'Private invoice line'));
            test_assert_true(!str_contains($body, '<form'));
            foreach (['202','203','bad','9999'] as $id) {
                [$notFound,, $hidden] = $send('/billing/invoices/'.$id);
                test_assert_same(404, $notFound);
                test_assert_same('Invoice not found.', $hidden);
            }
            [,,$waived] = $send('/billing/invoices/204');
            test_assert_true(str_contains($waived, 'No payment was collected'));
            test_assert_true(str_contains($waived, 'No item breakdown is recorded'));
            [,,$bounded] = $send('/billing/invoices/205');
            test_assert_true(str_contains($bounded, 'more saved charges'));
            test_assert_true(!str_contains($bounded, 'Do not show a partial breakdown'));
            test_assert_same($snapshot, $pdo->query('SELECT * FROM invoice_items')->fetchAll(PDO::FETCH_ASSOC));
            $app->support = true;
            test_assert_same(403, $send('/billing/invoices/201')[0]);
            $app->support = false;
            $_SESSION['admin_customer_preview'] = true;
            test_assert_same(403, $send('/billing/invoices/201')[0]);
            $_SESSION = [];
            $app->actor = ['id'=>7,'customer_id'=>1,'roles'=>['member']];
            test_assert_same(403, $send('/billing/invoices/201')[0]);
            $app->actor = null;
            test_assert_same(302, $send('/billing/invoices/201')[0]);
        } finally {
            $_SESSION = $beforeSession;
        }
    },
];
