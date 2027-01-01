<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Controllers\AdminController;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB fixture configuration is required.\n"); exit(1);
}
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_product_edit_fixture_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `' . $database . '`');
$previous = $_SESSION ?? [];
$_SESSION = ['_csrf_token' => 'synthetic-catalog-csrf'];

function catalog_request(Application $app, string $path, array $input): array
{
    $response = $app->router()->dispatch(new Request('POST', $path, [], $input, '', ['REMOTE_ADDR' => '192.0.2.99']), $app);
    $field = static fn(string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
    return ['headers' => $field('headers'), 'status' => $field('status'), 'body'=>$field('body')];
}
function catalog_counts(PDO $pdo): array
{
    $counts = [];
    foreach (['products','plans','orders','order_items','invoices','invoice_items','services','subscriptions','jobs','notifications','audit_logs'] as $table) {
        $counts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }
    return $counts;
}
function catalog_identity(Application $app, ?int $user): void
{
    $app->auth()->logout();
    if ($user !== null) { $_SESSION['auth_user_id'] = $user; }
    consume_flashes();
}

try {
    $app = new Application(['name'=>'Synthetic catalog', 'paths'=>['views'=>dirname(__DIR__,2).'/views'], 'url' => 'https://fixture.invalid', 'db' => ['dsn' => $dsn . ';dbname=' . $database,
        'user' => (string) getenv('MIGRATION_TEST_USER'), 'pass' => (string) getenv('MIGRATION_TEST_PASSWORD'),
        'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]],
        'notifications' => ['email_transport' => 'log']], new Tests\Support\BuilderOfferRuntime());
    $pdo = $app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: [] as $migration) {
        $sql = file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES(1,'Synthetic customer','customer@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
        (1,NULL,'Synthetic admin','admin@example.invalid','unused-synthetic-hash',1,NOW(),NOW()),
        (2,1,'Synthetic customer','customer@example.invalid','unused-synthetic-hash',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,2,NOW())");

    $pdo->exec("UPDATE platform_owner SET user_id=1, bound_at=NOW() WHERE singleton=1;
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at)
        VALUES (3,NULL,'Ordinary admin','ordinary@example.invalid','fixture',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(3,1,NOW())");
    $app->router()->get('/admin/products', [AdminController::class, 'products']);
    $app->router()->post('/admin/products/{id}/edit', [AdminController::class, 'updateProduct']);
    $app->router()->post('/admin/products/{id}/remove-from-sale', [AdminController::class, 'removeProductFromSale']);
    $app->router()->get('/admin/audit', [AdminController::class, 'audit']);
    $audit = static function (array $filters = []) use ($app): array {
        $request = new Request('GET', '/admin/audit', $filters + ['q' => 'catalog.product'], [], '', []);
        $response = $app->router()->dispatch($request, $app);
        return [(new ReflectionProperty(Response::class, 'status'))->getValue($response),
            (new ReflectionProperty(Response::class, 'body'))->getValue($response)];
    };
    $offer = ['product_name'=>'Fixture first', 'plan_name'=>'Fixture plan', 'description'=>'Original description','storage_gb'=>7,'email_accounts'=>5,'builder_enabled'=>'1'];
    $app->catalog()->createProductWithPlan($offer + ['service_type'=>'website_hosting','price_monthly'=>'19.00'], 1);
    $hostPlan = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $app->billing()->createOrderFromPlan(1, $hostPlan, 2);
    $host = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    $pdo->exec("UPDATE services SET status='active' WHERE id=$host");
    $app->catalog()->createProductWithPlan($offer + ['service_type'=>'email_service','billing_unit_amount'=>'4.17'], 1);
    $plan = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $invoice = $app->billing()->createOrderWithInboxQuantity(1, $plan, 2, $host, '2');
    $emailService = (int) $pdo->query('SELECT MAX(id) FROM services')->fetchColumn();
    $app->catalog()->createProductWithPlan($offer + ['service_type'=>'domain_service','billing_unit_amount'=>'17.88'], 1);
    $domain = (int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $row = static fn (int $id): array => array_column($app->catalog()->listPlans(), null, 'id')[$id];
    $input = ['product_name'=>'Fixture renamed','description'=>'Edited & <escaped>','plan_name'=>'New plan label','price'=>'6.43',
        'edit_version'=>App\Services\CatalogService::productEditVersion($row($plan)), '_csrf'=>'synthetic-catalog-csrf',
        'billing_model'=>'domain_annual','service_type'=>'website_hosting','email_accounts'=>1000,'storage_gb'=>99];
    $path = '/admin/products/'.$plan.'/edit';
    $before = catalog_counts($pdo);
    foreach ([null,2,3] as $nonOwner) {
        catalog_identity($app, $nonOwner);
        test_assert_same(403, catalog_request($app, $path, $input)['status']);
        test_assert_same(403, $audit()[0]);
    }
    catalog_identity($app, 1);
    $_SESSION['admin_customer_preview'] = ['id'=>1];
    test_assert_same(403, catalog_request($app, $path, $input)['status']);
    test_assert_same(403, $audit()[0]);
    unset($_SESSION['admin_customer_preview']);
    test_assert_same(403,catalog_request($app,$path,array_replace($input,['_csrf'=>['synthetic-catalog-csrf']]))['status']);
    test_assert_same($before,catalog_counts($pdo));
    foreach (['0.00','199999.999','200000.00','1e2','99.999'] as $bad) {
        $rejected=catalog_request($app,$path,array_replace($input,['price'=>$bad]));
        test_assert_same(422,$rejected['status']);
        test_assert_same('private, no-store, max-age=0',$rejected['headers']['Cache-Control']);
        $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$rejected['body']);
        $draftPrice=(new DOMXPath($dom))->query('//form[@action="'.$path.'"]//input[@name="price"]')->item(0);
        test_assert_true($draftPrice instanceof DOMElement);test_assert_same($bad,$draftPrice->getAttribute('value'));
        test_assert_same('4.17',$row($plan)['billing_unit_amount']);
        test_assert_same($before,catalog_counts($pdo));
        consume_flashes();
    }
    $pdo->exec("CREATE TRIGGER fixture_reject_product_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $unconfirmed=catalog_request($app,$path,$input);
    test_assert_same(503,$unconfirmed['status']);
    test_assert_true(str_contains($unconfirmed['body'],'Saving could not be confirmed.'));
    test_assert_true(!str_contains($unconfirmed['body'],'action="'.$path.'"'));
    test_assert_true(!str_contains($unconfirmed['body'],'Synthetic audit failure'));
    test_assert_same('4.17',$row($plan)['billing_unit_amount']);
    test_assert_same('Fixture first',$row($plan)['product_name']);
    test_assert_same($before,catalog_counts($pdo));
    $pdo->exec('DROP TRIGGER fixture_reject_product_audit');
    consume_flashes();
    echo "[PASS] Scope, CSRF, invalid USD/rate limits, transactional audit rollback\n";

    $changed = catalog_request($app,$path,$input);
    test_assert_same(303,$changed['status']);
    test_assert_same('/admin/products',$changed['headers']['Location']);
    $after = $row($plan);
    test_assert_same('6.43',$after['billing_unit_amount']);
    test_assert_same('Fixture renamed',$after['product_name']);
    test_assert_same('New plan label',$after['name']);
    test_assert_same('Edited & <escaped>',$after['product_description']);
    test_assert_same('email_per_inbox_month',$after['billing_model']);
    test_assert_same('email_service',$after['service_type']);
    test_assert_same(5,(int)$after['email_accounts']);
    test_assert_same(7,(int)$after['storage_gb']);
    test_assert_same($before['audit_logs']+1,catalog_counts($pdo)['audit_logs']);
    $audited = catalog_counts($pdo);
    [$status, $history] = $audit();
    test_assert_same(200, $status);
    foreach (['$19.00', 'Website hosting · per month', 'Business email · per inbox per month',
              'Domain · per year', '$17.88', 'Previous rate', '$4.17', 'New rate', '$6.43'] as $label) {
        test_assert_true(str_contains($history, $label), 'Missing recorded catalog rate ' . $label);
    }
    test_assert_true(!str_contains($history, 'Edited &amp;') && !str_contains($history, 'Fixture renamed'));
    test_assert_same($audited, catalog_counts($pdo));
    $stale=catalog_request($app,$path,array_replace($input,['price'=>'8.99']));
    test_assert_same(409,$stale['status']);
    test_assert_true(str_contains($stale['body'],'Your draft is kept below'));
    test_assert_true(!str_contains($stale['body'],'action="'.$path.'"'));
    test_assert_same('6.43',$row($plan)['billing_unit_amount']);
    test_assert_same($audited,catalog_counts($pdo));

    test_assert_same('8.34',$pdo->query("SELECT total_amount FROM invoices WHERE id=$invoice")->fetchColumn());
    test_assert_same('8.34',$pdo->query("SELECT current_amount FROM subscriptions WHERE service_id=$emailService")->fetchColumn());
    $new = $app->billing()->createOrderWithInboxQuantity(1,$plan,2,$host,'2');
    test_assert_same('12.86',$pdo->query("SELECT total_amount FROM invoices WHERE id=$new")->fetchColumn());
    $pdo->exec("UPDATE invoices SET status='paid' WHERE id=$invoice;
                UPDATE subscriptions SET status='active',next_invoice_at='2000-01-01 00:00:00' WHERE service_id=$emailService");
    $app->billing()->handleRenewalSweep([]);
    test_assert_same('8.34',$pdo->query('SELECT total_amount FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn());

    $directory = static function () use ($app): string {
        $response = $app->router()->dispatch(new Request('GET', '/admin/products', [], [], '', []), $app);
        test_assert_same(200, (new ReflectionProperty(Response::class, 'status'))->getValue($response));
        return (new ReflectionProperty(Response::class, 'body'))->getValue($response);
    };
    $pdo->exec("INSERT INTO annual_domain_offers (suffix, plan_id, renewal_amount) VALUES ('studio', $domain, 28.75)");
    $directoryBefore = catalog_counts($pdo);
    $details = $directory();
    test_assert_true(str_contains($details, '$17.88') && str_contains($details, '.studio renewal stays at $28.75'));
    test_assert_true(!App\Services\AnnualDomainOffers::enabled($app));
    test_assert_same([], (new App\Services\AnnualDomainOffers($app))->listing());
    test_assert_same(null, (new App\Services\AnnualDomainOffers($app))->forSuffix('studio', false));
    $pdo->exec("UPDATE annual_domain_offers SET renewal_amount = 0 WHERE plan_id = $domain");
    test_assert_true(str_contains($directory(), 'Renewal price unconfirmed'));
    $pdo->exec("UPDATE annual_domain_offers SET renewal_amount = 28.75, suffix = '<invalid>' WHERE plan_id = $domain");
    test_assert_true(!str_contains($directory(), '$28.75'));
    $pdo->exec("UPDATE annual_domain_offers SET suffix = 'studio' WHERE plan_id = $domain");
    foreach ([2, 3] as $nonOwner) {
        catalog_identity($app, $nonOwner);
        $denied = $app->router()->dispatch(new Request('GET', '/admin/products', [], [], '', []), $app);
        test_assert_same(403, (new ReflectionProperty(Response::class, 'status'))->getValue($denied));
        test_assert_true(!str_contains((new ReflectionProperty(Response::class, 'body'))->getValue($denied), '$28.75'));
    }
    catalog_identity($app, 1);
    test_assert_same($directoryBefore, catalog_counts($pdo));
    $annual = $row($domain);
    $annualEdit = array_replace($input, ['price'=>'23.00', 'renewal_amount'=>'1.00',
        'edit_version'=>App\Services\CatalogService::productEditVersion($annual)]);
    $rejectedAnnual = catalog_request($app, '/admin/products/'.$domain.'/edit', array_replace($annualEdit, ['price'=>'-1']));
    test_assert_same(422, $rejectedAnnual['status']);
    test_assert_true(str_contains($rejectedAnnual['body'], '.studio renewal stays at $28.75'));
    test_assert_same(303, catalog_request($app, '/admin/products/'.$domain.'/edit', $annualEdit)['status']);
    test_assert_same('28.75', $pdo->query("SELECT renewal_amount FROM annual_domain_offers WHERE plan_id=$domain")->fetchColumn());
    $updated = $directory();
    test_assert_true(str_contains($updated, '$23.00') && str_contains($updated, '.studio renewal stays at $28.75'));
    echo "[PASS] Editor-only annual prices stay independent through rejected and saved price changes; checkout remains held\n";
    test_assert_same('domain_annual',$row($domain)['billing_model']);
    test_assert_same('23.00',$row($domain)['billing_unit_amount']);
    $domainHistory = $audit(['entity'=>'product', 'entity_id'=>(string) $annual['product_id']])[1];
    test_assert_true(str_contains($domainHistory, '$17.88') && str_contains($domainHistory, '$23.00'));
    test_assert_true(!str_contains($domainHistory, '$6.43'));
    test_assert_same('0.00',$row($domain)['price_monthly']);
    echo "[PASS] Stale form refused, supported fields only, existing invoices and renewal snapshots unchanged, annual rate remains annual\n";

    $product = $row($plan);
    $pid = (int) $product['product_id'];
    $removePath = '/admin/products/'.$pid.'/remove-from-sale';
    $reviewRemoval = static function () use ($directory, $removePath): array {
        $dom = new DOMDocument();
        test_assert_true($dom->loadHTML($directory(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING));
        $form = (new DOMXPath($dom))->query("//form[@action='$removePath']//input[@name='removal_version']");
        test_assert_same(1, $form->length);
        return ['_csrf'=>'synthetic-catalog-csrf', 'confirm_remove'=>'1',
            'removal_version'=>$form->item(0)->getAttribute('value')];
    };
    $onePlan = $reviewRemoval();
    $pdo->exec("INSERT INTO plans (product_id,name,price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,created_at,updated_at)
        SELECT product_id,'Sibling plan',price_monthly,currency,storage_gb,email_accounts,builder_enabled,is_active,NOW(),NOW() FROM plans WHERE id=$plan");
    $sibling = (int) $pdo->lastInsertId();
    test_assert_same((int) $product['product_id'], (int) $row($sibling)['product_id']);
    $before = catalog_counts($pdo);
    test_assert_same(303, catalog_request($app, $removePath, $onePlan)['status']);
    test_assert_same(1, (int) $pdo->query("SELECT is_active FROM products WHERE id=$pid")->fetchColumn(),
        'A confirmation prepared before a sibling was added must leave the product on sale.');
    test_assert_same($before, catalog_counts($pdo));
    $post = $reviewRemoval();
    $pdo->exec("UPDATE plans SET name='Revised & <unpublished>' WHERE id=$sibling");
    test_assert_same(303, catalog_request($app, $removePath, $post)['status']);
    test_assert_same(1, (int) $pdo->query("SELECT is_active FROM products WHERE id=$pid")->fetchColumn());
    test_assert_true(str_contains($directory(), 'Revised &amp; &lt;unpublished&gt;'));
    $pdo->exec("UPDATE plans SET name='Sibling plan', raw_hosting_pilot=1 WHERE id=$sibling");
    $partial = $directory();
    test_assert_true(!str_contains($partial, 'Sibling plan') && !str_contains($partial, $removePath));
    test_assert_true(str_contains($partial, 'Removal is unavailable'));
    test_assert_same(303, catalog_request($app, $removePath, $post)['status']);
    test_assert_same(1, (int) $pdo->query("SELECT is_active FROM products WHERE id=$pid")->fetchColumn());
    test_assert_same($before, catalog_counts($pdo));
    $pdo->exec("UPDATE plans SET raw_hosting_pilot=0 WHERE id=$sibling");
    test_assert_same($post, $reviewRemoval());
    echo "[PASS] Product withdrawal requires the saved set of plans and refuses incomplete or stale reviews\n";
    catalog_identity($app, 3);
    test_assert_same(403, catalog_request($app, $removePath, $post)['status']);
    catalog_identity($app, 1);
    test_assert_same(403, catalog_request($app, $removePath, array_replace($post, ['_csrf'=>'bad']))['status']);
    test_assert_same(422, catalog_request($app, $removePath, array_replace($post, ['confirm_remove'=>'0']))['status']);
    $before = catalog_counts($pdo);
    catalog_request($app, $removePath, array_replace($post, ['removal_version'=>str_repeat('0', 64)]));
    test_assert_same($before, catalog_counts($pdo));
    test_assert_same('6.43', $row($plan)['billing_unit_amount']);
    $pdo->exec("CREATE TRIGGER fixture_reject_removal_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    catalog_request($app, $removePath, $post);
    $pdo->exec('DROP TRIGGER fixture_reject_removal_audit');
    test_assert_same($before, catalog_counts($pdo));
    test_assert_same('6.43', $row($plan)['billing_unit_amount']);
    test_assert_same(303, catalog_request($app, $removePath, $post)['status']);
    $receipt = $pdo->query("SELECT context_json FROM audit_logs WHERE entity_type='product'
        AND entity_id=$pid AND action='catalog.product_removed_from_sale'")->fetchColumn();
    test_assert_same(['plan_ids'=>[$plan, $sibling]], json_decode($receipt, true, flags: JSON_THROW_ON_ERROR));
    $visible = array_column($app->catalog()->listPlans(), null, 'id');
    test_assert_true(!isset($visible[$plan], $visible[$sibling]) && isset($visible[$hostPlan]));
    test_assert_true(!isset($visible[$plan]) && !isset($visible[$sibling]));
    $after = catalog_counts($pdo);
    $removedHistory = $audit(['entity'=>'product', 'entity_id'=>(string) $pid])[1];
    test_assert_true(str_contains($removedHistory, 'Product removed from sale'));
    test_assert_true(str_contains($removedHistory, '$4.17') && str_contains($removedHistory, '$6.43'));
    test_assert_true(!str_contains($removedHistory, '$8.99') && !str_contains($removedHistory, '$23.00'));
    test_assert_same($after, catalog_counts($pdo));
    echo "[PASS] Catalog audit shows the saved units and previous rates after removal, without unrelated or rejected values.\n";
    $before['audit_logs']++;
    test_assert_same($before, $after);
    catalog_request($app, $removePath, $post);
    try {
        $app->billing()->createOrderWithInboxQuantity(1, $plan, 2, $host, '2');
        throw new LogicException('A removed plan was ordered.');
    } catch (RuntimeException $error) {
        test_assert_same('The selected plan is not available.', $error->getMessage());
    }
    test_assert_same($after, catalog_counts($pdo));
    test_assert_same('8.34', $pdo->query("SELECT total_amount FROM invoices WHERE id=$invoice")->fetchColumn());
    test_assert_same('8.34', $pdo->query("SELECT current_amount FROM subscriptions WHERE service_id=$emailService")->fetchColumn());
    $pdo->exec("UPDATE invoices i JOIN order_items oi ON oi.order_id=i.order_id
                SET i.status='paid' WHERE oi.service_id=$emailService AND i.status IN ('unpaid','overdue');
                UPDATE subscriptions SET next_invoice_at='2000-01-01 00:00:00' WHERE service_id=$emailService");
    $priorInvoiceCount = catalog_counts($pdo)['invoices'];
    $app->billing()->handleRenewalSweep([]);
    test_assert_same($priorInvoiceCount + 1, catalog_counts($pdo)['invoices']);
    test_assert_same('8.34', $pdo->query('SELECT total_amount FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn());
    echo "[PASS] Scoped product removal blocks new orders, rolls back on audit faults, and preserves invoices and renewals\n";
    // Assert both actual transaction orderings. A trigger pauses the first writer
    // after it holds the catalog row; the other writer must wait on that row.
    $barrier = 'fixture_catalog_race_' . bin2hex(random_bytes(6));
    $childCode = <<<'CHILD'
require $argv[1];
$app = new App\Application(['url'=>'https://fixture.invalid', 'db'=>['dsn'=>$argv[2],
    'user'=>(string)getenv('MIGRATION_TEST_USER'),'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),
    'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]],
    'notifications'=>['email_transport'=>'log']], new Tests\Support\BuilderOfferRuntime());
$_SESSION=['auth_user_id'=>1];
try {
    if ($argv[3]==='remove') {
        $app->catalog()->removeProductFromSale((int)$argv[4], $argv[6], 1);
        echo 'removed';
    } elseif ($argv[3]==='inboxes') {
        $app->billing()->createOrderWithInboxQuantity(1, (int)$argv[5], 2, (int)$argv[4], '2');
        echo 'ordered';
    } else {
        $app->billing()->createOrderFromPlan(1, (int)$argv[5], 2);
        echo 'ordered';
    }
} catch (RuntimeException $e) {
    if ($argv[3]==='order' && $e->getMessage()==='The selected plan is not available.') { echo 'unavailable'; exit(0); }
    if (in_array($argv[3], ['order','inboxes'], true) && $e->getMessage()==='The selected plan changed. Review the current details and try again.') {
        echo 'changed'; exit(0);
    }
    fwrite(STDERR,$e->getMessage()); exit(1);
}
CHILD;
    $spawn = static function (string $task, int $pid, int $plan, string $version) use ($childCode,$dsn,$database): array {
        $proc = proc_open([PHP_BINARY,'-r',$childCode,dirname(__DIR__).'/bootstrap.php',$dsn.';dbname='.$database,$task,(string)$pid,(string)$plan,$version],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if (!is_resource($proc)) throw new RuntimeException('Synthetic worker could not start.');
        fclose($pipes[0]);
        return [$proc,$pipes];
    };
    $read = static function (array $worker): string {
        [$p,$pipes]=$worker;
        $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($p)!==0) throw new RuntimeException('Synthetic worker error: '.$err);
        return (string)$out;
    };
    $waitFor = static function (string $sql) use ($pdo): void {
        for ($i=0;$i<100;++$i) {
            if ((int)$pdo->query($sql)->fetchColumn()>0) return;
            usleep(50000);
        }
        throw new RuntimeException('Synthetic lock barrier did not become observable.');
    };
    foreach (['remove','order'] as $first) {
        $app->catalog()->createProductWithPlan($offer + ['service_type'=>'website_hosting','price_monthly'=>'16.73'],1);
        $racePlan=(int)$pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
        $raceProduct=$row($racePlan); $racePid=(int)$raceProduct['product_id'];
        $raceVersion=App\Services\CatalogService::productRemovalVersion($raceProduct, [$raceProduct]);
        $ordersBefore=catalog_counts($pdo)['orders'];
        $where=$first==='remove' ? "ON products FOR EACH ROW BEGIN IF OLD.id=$racePid AND NEW.is_active=0" : "ON orders FOR EACH ROW BEGIN IF NEW.customer_id=1";
        $event=$first==='remove' ? 'UPDATE' : 'INSERT';
        $pdo->exec("CREATE TRIGGER fixture_pause_race BEFORE $event $where THEN DO GET_LOCK('$barrier',15); DO RELEASE_LOCK('$barrier'); END IF; END");
        test_assert_same(1,(int)$pdo->query("SELECT GET_LOCK('$barrier',1)")->fetchColumn());
        $workers=[];
        try {
            $workers[$first]=$spawn($first,$racePid,$racePlan,$raceVersion);
            $waitFor("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND STATE='User lock'");
            $second=$first==='remove'?'order':'remove';
            $workers[$second]=$spawn($second,$racePid,$racePlan,$raceVersion);
            // The second writer must remain inside its catalog locking read
            // while the first holds the row, not merely complete afterwards.
            // The locked order read now includes current plan fields for raw-offer admission.
            // Its distinct prefix plus FOR UPDATE still excludes the preliminary catalog read.
            $prefix = $second==='order' ? 'SELECT pl.*, p.service_type%FROM products' : 'SELECT id AS product_id';
            $waitFor("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                WHERE ID<>CONNECTION_ID() AND TIME>=1 AND INFO LIKE '$prefix%' AND INFO LIKE '%FOR UPDATE%'");
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('$barrier')");
        }
        test_assert_same('removed',$read($workers['remove']));
        test_assert_same($first==='remove'?'unavailable':'ordered',$read($workers['order']));
        $pdo->exec('DROP TRIGGER fixture_pause_race');
        test_assert_same($ordersBefore+($first==='order'?1:0),catalog_counts($pdo)['orders']);
        test_assert_same(0,(int)$pdo->query("SELECT is_active FROM products WHERE id=$racePid")->fetchColumn());
    }
    echo "[PASS] Order and product removal serialize in both transaction orderings\n";

    foreach (['website_hosting','email_service'] as $type) {
        $seatOrder = $type === 'email_service';
        $field = $seatOrder ? 'billing_unit_amount' : 'price_monthly';
        $app->catalog()->createProductWithPlan($offer + ['service_type'=>$type, $field=>'11.23'],1);
        $pendingPlan=(int)$pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
        $before=catalog_counts($pdo);
        $pdo->beginTransaction();
        try {
            $pdo->exec("UPDATE plans SET $field=12.34 WHERE id=$pendingPlan");
            $worker=$spawn($seatOrder?'inboxes':'order',$host,$pendingPlan,'');
            $waitFor("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                WHERE ID<>CONNECTION_ID() AND TIME>=1 AND INFO LIKE 'SELECT pl.*, p.service_type%FROM products%' AND INFO LIKE '%FOR UPDATE%'");
            $pdo->commit();
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
        }
        test_assert_same('changed',$read($worker));
        test_assert_same($before,catalog_counts($pdo));
        $retried=$seatOrder ? $app->billing()->createOrderWithInboxQuantity(1,$pendingPlan,2,$host,'2')
            : $app->billing()->createOrderFromPlan(1,$pendingPlan,2);
        test_assert_same($seatOrder?'24.68':'12.34',$pdo->query("SELECT total_amount FROM invoices WHERE id=$retried")->fetchColumn());
    }
    test_assert_same('8.34',$pdo->query("SELECT current_amount FROM subscriptions WHERE service_id=$emailService")->fetchColumn());
    echo "[PASS] Changed website and inbox prices under lock leave no invoices or entitlements; retry uses current terms\n";

} finally {
    $_SESSION = $previous;
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE '.chr(96).$database.chr(96));
}
echo "Passed: 7; Failed: 0\n";
