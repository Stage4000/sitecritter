<?php
declare(strict_types=1);
require_once __DIR__.'/BuilderSocialLinksFixture.php';
function blog_fixture():array
{
 $fixture=new Tests\Support\BuilderSocialLinksFixture();$app=$fixture->application();$pdo=$app->db()->pdo();$pdo->sqliteCreateFunction('NOW',static fn():string=>'2026-01-01 00:00:00');
 $sql=file_get_contents(dirname(__DIR__,2).'/migrations/025_website_articles.sql');$sql=str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','BIGINT UNSIGNED','LONGTEXT',' ENGINE=InnoDB'],['INTEGER PRIMARY KEY AUTOINCREMENT','INTEGER','TEXT',''],$sql);$sql=preg_replace('/ INDEX idx_articles_website \(website_id,id\),\R/','',$sql);$sql=str_replace('UNIQUE KEY uq_article_revision','UNIQUE',$sql);$pdo->exec($sql);
 $layouts = file_get_contents(dirname(__DIR__, 2) . '/migrations/033_website_blog_layouts.sql');
 $pdo->exec(str_replace(['BIGINT UNSIGNED', 'TINYINT(1)', ' ENGINE=InnoDB'], ['INTEGER', 'INTEGER', ''], $layouts));
 $pdo->exec("ALTER TABLE website_assets ADD COLUMN original_name TEXT; ALTER TABLE website_assets ADD COLUMN public_path TEXT;INSERT INTO website_assets(id,website_id,original_name,public_path) VALUES(1,20,'Photo','/uploads/service-10/photo.jpg'),(2,999,'Foreign','/uploads/service-10/foreign.jpg'),(3,20,'Unsafe','//external.test/x.jpg');");return [$fixture,$app,$pdo];
}

/** Dispatch real article routes with synthetic account state and a disposable database. */
function with_blog_photo_routes(callable $test): void
{
    [$fixture, $source, $pdo] = blog_fixture();
    $session = $_SESSION ?? null;
    $_SESSION = ['_csrf_token' => 'blog-photo-token'];
    try {
        $auth = new class extends App\Services\AuthService {
            public int $customer = 1;
            public function __construct() {}
            public function user(): ?array
            {
                return ['id' => $this->customer, 'customer_id' => $this->customer, 'roles' => ['customer'], 'name' => 'Sample writer'];
            }
            public function refreshUser(): ?array { return $this->user(); }
        };
        $root = dirname(__DIR__, 2);
        $config = $source->config();
        $config['name'] = 'Blog fixture';
        $config['paths']['views'] = $root . '/views';
        $app = new class($config, $auth, $source) extends App\Application {
            public function __construct(array $config, private readonly App\Services\AuthService $identity, private readonly App\Application $source)
            {
                parent::__construct($config);
            }
            public function auth(): App\Services\AuthService { return $this->identity; }
            public function db(): App\Database\Database { return $this->source->db(); }
        };
        $production = (static fn (string $path): App\Application => require $path . '/bootstrap/app.php')($root);
        $router = $production->router();
        $send = static function (string $method, string $path, array $fields = [], int $customer = 1) use ($app, $auth, $router): array {
            $auth->customer = $customer;
            $response = $router->dispatch(new App\Http\Request($method, $path, [], $fields, '', []), $app);
            $value = static fn (string $property): mixed => (new ReflectionProperty(App\Http\Response::class, $property))->getValue($response);
            return ['status' => $value('status'), 'body' => $value('body'), 'headers' => $value('headers')];
        };
        $test($send, $pdo);
    } finally {
        if ($session === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $session;
        }
        unset($send, $router, $app, $source, $pdo);
        gc_collect_cycles();
        $fixture->cleanup();
    }
}
