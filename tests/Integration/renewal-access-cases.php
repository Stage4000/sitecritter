<?php
declare(strict_types=1);

use App\Application;
use App\Http\Request;

/** The caller owns the disposable migrated schema. The queue is never drained. */
function test_customer_renewal_access(array $config, int $priorJobs): void
{
    $app = new Application($config + [
        'url'=>'https://renewal.example.invalid', 'env'=>'testing', 'name'=>'SiteCritter',
        'paths'=>['views'=>dirname(__DIR__, 2).'/views', 'storage'=>sys_get_temp_dir()],
        'billing'=>['suspension_grace_days'=>2],
    ]);
    $db = $app->db()->pdo();
    $router = (static fn() => require dirname(__DIR__, 2).'/bootstrap/app.php')()->router();
    $db->exec("SET time_zone='+00:00';
        SET timestamp=UNIX_TIMESTAMP('2028-03-01 23:14:59');
        UPDATE invoices SET status='unpaid',due_at='2028-02-28 23:15:00' WHERE id=11;
        UPDATE orders SET status='pending' WHERE id=11;
        UPDATE services SET billing_status='current' WHERE id=11;
        INSERT INTO invoice_items(invoice_id,description,amount,created_at)
            VALUES (11,'Email renewal',9,NOW());
        INSERT INTO subscriptions(customer_id,service_id,status,current_amount,created_at,updated_at)
            VALUES (1,11,'active',9,NOW(),NOW());
        INSERT INTO roles(name) VALUES ('customer')");
    $password = bin2hex(random_bytes(24));
    $db->prepare("INSERT INTO users(customer_id,name,email,password_hash,created_at,updated_at)
        VALUES (1,'Fixture owner','billing@example.invalid',?,NOW(),NOW())")
        ->execute([password_hash($password, PASSWORD_DEFAULT)]);
    $db->exec("INSERT INTO user_roles(user_id,role_id,created_at)
        SELECT u.id,r.id,NOW() FROM users u JOIN roles r ON r.name='customer' WHERE u.email='billing@example.invalid'");
    $_SESSION = [];
    test_assert_true($app->auth()->attempt('billing@example.invalid', $password));
    $open = static function (int $id, int $expected = 200) use ($app, $router): string {
        $uri = '/billing/invoices/'.$id;
        $_SERVER['REQUEST_URI'] = $uri;
        $request = new Request('GET', $uri, [], [], '', ['HTTP_ACCEPT'=>'text/html','HTTPS'=>'on','HTTP_HOST'=>'renewal.example.invalid']);
        $response = $router->dispatch($request, $app);
        test_assert_same($expected, (new ReflectionProperty($response, 'status'))->getValue($response));
        return (new ReflectionProperty($response, 'body'))->getValue($response);
    };
    $suspensions = static fn(): int => (int)$db->query("SELECT COUNT(*) FROM jobs WHERE type='service.suspend'")->fetchColumn();
    $before = $open(11);
    test_assert_true(str_contains($before, 'Open service #11'), 'Unpaid renewal should identify the service');
    test_assert_same($priorJobs, $suspensions());
    $app->billing()->handleCollectionsSweep();
    test_assert_same(['overdue','overdue'], $db->query('SELECT i.status,o.status FROM invoices i JOIN orders o ON o.id=i.order_id WHERE i.id=11')->fetch(PDO::FETCH_NUM));
    test_assert_same($priorJobs, $suspensions());
    $late = $open(11);
    test_assert_true(str_contains($late, 'Open service #11'), 'Overdue renewal lost the service after the real collection sweep');
    foreach ([$before,$late] as $html) {
        test_assert_true(str_contains($html, '2028-03-01T23:15:00'));
        test_assert_true(str_contains($html, 'Email access'));
        test_assert_true(!str_contains($html, 'linked inboxes'));
    }
    test_assert_true(!str_contains($open(12, 404), '2028-03-01T23:15:00'));
    $_SESSION['admin_customer_preview'] = true;
    test_assert_true(!str_contains($open(11, 403), '2028-03-01T23:15:00'));
    unset($_SESSION['admin_customer_preview']);
    test_assert_same($priorJobs, $suspensions());
    $db->exec("SET timestamp=UNIX_TIMESTAMP('2028-03-01 23:15:00')");
    $app->billing()->handleCollectionsSweep();
    $app->billing()->handleCollectionsSweep();
    test_assert_same($priorJobs + 1, $suspensions());
    $paused = $open(11);
    test_assert_true(!str_contains($paused, '2028-03-01T23:15:00'));
    test_assert_true(str_contains($paused, 'Review the service’s current status before paying.'));
    test_assert_same(0, (int)$db->query("SELECT COUNT(*) FROM payments WHERE invoice_id=11")->fetchColumn());
    echo "[PASS] Customer renewal context survives collection and switches to recovery at the exact grace boundary.\n";
}
