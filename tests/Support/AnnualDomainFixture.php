<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Http\Request;
use App\Http\Router;
use PDO;
use ReflectionProperty;

/** Use the actual routes, account registration and annual checkout in a disposable migrated database. */
final class AnnualDomainFixture
{
    private Router $router;
    public Application $app;

    public function __construct(array $db)
    {
        $this->router = (static fn () => require dirname(__DIR__, 2) . '/bootstrap/app.php')()->router();
        $this->app = new Application([
            'name' => 'SiteCritter', 'url' => 'https://annual.example.test', 'env' => 'testing', 'db' => $db,
            'registrar' => ['provider' => 'simulated', 'order_rehearsal' => true],
            'paths' => ['views' => dirname(__DIR__, 2) . '/views', 'storage' => sys_get_temp_dir()],
            'security' => ['auth_rate_limit' => ['register_attempts' => 5, 'register_admission_attempts' => 12]],
        ]);
        $this->app->db()->pdo()->exec("INSERT INTO roles(name) VALUES ('customer'), ('support');
            INSERT INTO products(id, name, service_type, created_at, updated_at)
                VALUES (94, 'Domain names', 'domain_service', NOW(), NOW());
            INSERT INTO plans(id, product_id, name, price_monthly, billing_model, billing_unit_amount,
                storage_gb, builder_enabled, email_accounts, created_at, updated_at) VALUES
                (94,94,'Studio .com',0,'domain_annual',18.99,0,0,0,NOW(),NOW()),
                (95,94,'Studio .net',0,'domain_annual',21.50,0,0,0,NOW(),NOW());
            INSERT INTO annual_domain_offers(suffix, plan_id, renewal_amount)
                VALUES ('com',94,22.49),('net',95,24.95)");
        $_SESSION = [];
    }

    /** Existing website customer, before annual checkout or standalone links. */
    public static function legacyOwner(PDO $db): void
    {
        $db->exec("INSERT INTO customers(id,name,billing_email,created_at,updated_at)
            VALUES (60,'Existing owner','custody@example.invalid',NOW(),NOW());
            INSERT INTO products(id,name,service_type,created_at,updated_at)
            VALUES (60,'Legacy site','website_hosting',NOW(),NOW());
            INSERT INTO plans(id,product_id,name,price_monthly,email_accounts,created_at,updated_at)
            VALUES (60,60,'Existing rate',19.95,1,NOW(),NOW());
            INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
            VALUES (60,60,60,'Existing site','website_hosting','active','paid',NOW(),NOW());
            INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,registrar_provider,
                registrar_domain_id,registrar_status,registrar_auto_renew,registered_at,expires_at,created_at,updated_at)
            VALUES (60,60,60,'Evergreen.COM.',0,'dns_ready','namesilo','fixture-private-id','active',0,
                '2027-03-31 22:00:00','2028-03-31 22:00:00',NOW(),NOW())");
    }

    public function visit(string $uri, array $body = [], ?Application $app = null): array
    {
        $app ??= $this->app;
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['REQUEST_METHOD'] = $body ? 'POST' : 'GET';
        $app->auth()->refreshUser();
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $request = new Request($_SERVER['REQUEST_METHOD'], parse_url($uri, PHP_URL_PATH), $query, $body, '',
            ['REMOTE_ADDR' => '192.0.2.24', 'HTTPS' => 'on', 'HTTP_HOST' => 'annual.example.test']);
        $response = $this->router->dispatch($request, $app);
        return [
            'status' => (new ReflectionProperty($response, 'status'))->getValue($response),
            'headers' => (new ReflectionProperty($response, 'headers'))->getValue($response),
            'html' => (new ReflectionProperty($response, 'body'))->getValue($response),
        ];
    }

    /**
     * Supply an existing website independently of ordering, without a runtime.
     * @return array{host:int,site:int}
     */
    public function website(int $customer, string $name): array
    {
        $pdo = $this->app->db()->pdo();
        $pdo->exec("INSERT INTO products(name, service_type, created_at, updated_at)
            VALUES ('Existing sites', 'website_hosting', NOW(), NOW())");
        $product = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO plans(product_id,name,price_monthly,storage_gb,email_accounts,created_at,updated_at)
            VALUES (?,'Existing site',12.00,5,0,NOW(),NOW())")->execute([$product]);
        $plan = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO services
            (customer_id,plan_id,name,service_type,status,billing_status,created_at,updated_at)
            VALUES (?,?,?,'website_hosting','active','paid',NOW(),NOW())")->execute([$customer,$plan,$name]);
        $host = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO websites
            (service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at)
            VALUES (?,?,'/fixture-not-served','draft','{}',0,NOW(),NOW())")->execute([$host, $name]);
        return ['host'=>$host,'site'=>(int) $pdo->lastInsertId()];
    }

    /** Add a separate catalog editor to this disposable database. */
    public function signInCatalogAdmin(): int
    {
        $db = $this->app->db()->pdo();
        $db->exec("INSERT INTO roles(name) VALUES ('admin')");
        $admin = (int) $db->lastInsertId();
        $db->exec("INSERT INTO users(name,email,password_hash,is_active,created_at,updated_at)
            VALUES ('Pricing owner','price-owner@example.invalid','unused',1,NOW(),NOW())");
        $actor = (int) $db->lastInsertId();
        $db->exec("INSERT INTO user_roles(user_id,role_id,created_at) VALUES ($actor,$admin,NOW());
            UPDATE platform_owner SET user_id=$actor, bound_at=NOW() WHERE singleton=1");
        $_SESSION = ['auth_user_id' => $actor];
        $this->app->auth()->refreshUser();
        return $actor;
    }

    public function register(string $name): array
    {
        $_SESSION = [];
        $result = $this->visit('/register');
        test_assert_same(200, $result['status']);
        $result = $this->visit('/register', [
            '_csrf' => csrf_token(), 'company_name' => $name, 'full_name' => 'Jamie Lake',
            'email' => strtolower($name) . '@example.invalid', 'password' => bin2hex(random_bytes(18)),
        ]);
        test_assert_same('/catalog', $result['headers']['Location']);
        return $this->app->auth()->refreshUser();
    }
}
