<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use App\Application;
use App\Controllers\AdminFreeWebsiteEnrollmentController;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\FreeWebsiteSignup;

$dsn = getenv('MIGRATION_TEST_DSN');
if (getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn) || $dsn === '' || preg_match('/(?:^|;)dbname\s*=/i', $dsn)) {
    fwrite(STDERR, "Explicit disposable MariaDB configuration is required.\n");
    exit(1);
}
$server = new PDO($dsn, (string) getenv('MIGRATION_TEST_USER'), (string) getenv('MIGRATION_TEST_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database = 'sitecritter_free_website_fixture_' . bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');
try {
    $app = new Application(['url'=>'https://fixture.invalid','name'=>'SiteCritter Fixture',
        'paths'=>['views'=>dirname(__DIR__, 2).'/views'],'db'=>['dsn'=>$dsn.';dbname='.$database,
        'user'=>(string) getenv('MIGRATION_TEST_USER'), 'pass'=>(string) getenv('MIGRATION_TEST_PASSWORD'),
        'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]],
        'notifications'=>['email_transport'=>'log']], new Tests\Support\BuilderOfferRuntime());
    $pdo=$app->db()->pdo();
    foreach (glob(dirname(__DIR__, 2).'/migrations/*.sql') ?: [] as $migration) {
        $sql=file_get_contents($migration); test_assert_true(is_string($sql)); $pdo->exec($sql);
    }
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at)
        VALUES(1,'One','one@example.invalid',NOW(),NOW()),(2,'Two','two@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at) VALUES
        (1,NULL,'Owner','owner@example.invalid','fixture',1,NOW(),NOW()),(2,1,'One','one@example.invalid','fixture',1,NOW(),NOW()),
        (3,2,'Two','two@example.invalid','fixture',1,NOW(),NOW());
        INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW()),(2,2,NOW()),(3,2,NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1");
    $role = static function (int $id) use ($app): void {
        $app->auth()->logout();
        $_SESSION=['auth_user_id'=>$id,'_csrf_token'=>'free-fixture'];
    };
    $offer=['product_name'=>'Fixture web','plan_name'=>'Fixture plan','description'=>'','storage_gb'=>1,
        'email_accounts'=>0,'service_type'=>'website_hosting','builder_enabled'=>'1','price_monthly'=>'0.00'];
    $role(2);
    try {
        $app->catalog()->createProductWithPlan($offer+['free_website_signup'=>'1'],2);
        throw new LogicException('Non-owner designated a free plan.');
    } catch (RuntimeException $err) {
        test_assert_true(str_contains($err->getMessage(),'Super admin'));
    }
    $role(1);
    $app->catalog()->createProductWithPlan($offer,1);
    $legacy=(int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $names = ['product_name'=>str_pad('Community ', 180, 'c') . ' North', 'plan_name'=>str_pad('Studio ', 120, 's') . ' Starter'];
    $app->catalog()->createProductWithPlan($names + $offer + ['free_website_signup'=>'1'],1);
    $free=(int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();
    $positive=array_replace($offer,['price_monthly'=>'12.70']);
    $app->catalog()->createProductWithPlan($positive,1);
    $paid=(int) $pdo->query('SELECT MAX(id) FROM plans')->fetchColumn();

    $app->router()->get('/catalog',[CustomerController::class,'catalog']);
    $catalog = static function () use ($app): string {
        $response=$app->router()->dispatch(new Request('GET','/catalog',[],[],'',['REMOTE_ADDR'=>'192.0.2.70']),$app);
        test_assert_same(200,(new ReflectionProperty(Response::class,'status'))->getValue($response));
        return (string)(new ReflectionProperty(Response::class,'body'))->getValue($response);
    };
    $app->router()->post('/orders/free-website',[CustomerController::class,'startFreeWebsite']);
    $dispatch = static function (int $plan, string $token='free-fixture') use ($app): array {
        $r=$app->router()->dispatch(new Request('POST','/orders/free-website',[],['plan_id'=>(string)$plan,'_csrf'=>$token],'',['REMOTE_ADDR'=>'192.0.2.70']),$app);
        return [(new ReflectionProperty(Response::class,'status'))->getValue($r),(new ReflectionProperty(Response::class,'headers'))->getValue($r)];
    };
    $app->router()->post('/admin/customers/{id}/free-website-enrollment',[AdminFreeWebsiteEnrollmentController::class,'approve']);
    $approve = static function (int $customer, int $plan, string $token='free-fixture') use ($app): int {
        $r=$app->router()->dispatch(new Request('POST','/admin/customers/'.$customer.'/free-website-enrollment',[],
            ['plan_id'=>(string)$plan,'_csrf'=>$token],'',['REMOTE_ADDR'=>'192.0.2.70']),$app);
        return (new ReflectionProperty(Response::class,'status'))->getValue($r);
    };
    $role(2);
    test_assert_same(403,$approve(1,$free));
    test_assert_same(403,$dispatch($free,'wrong')[0]);
    test_assert_same('/catalog',$dispatch($legacy)[1]['Location']);
    test_assert_same('/catalog',$dispatch($paid)[1]['Location']);
    test_assert_same('/catalog',$dispatch($free)[1]['Location']);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $role(1);
    test_assert_same(403,$approve(1,$free,'wrong'));
    $held = new FreeWebsiteSignup(new Application($app->config()));
    test_assert_throws(fn() => $held->approve(1, $free, 1), RuntimeException::class, 'not available');
    test_assert_same(303,$approve(1,$legacy));
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM free_website_enrollments')->fetchColumn());
    test_assert_same(303,$approve(1,$free));
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM free_website_enrollments WHERE customer_id=1 AND approved_by=1 AND consumed_at IS NULL')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());

    $role(2);
    test_assert_throws(fn() => $held->start(1, $free, 2), RuntimeException::class, 'not available');
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());
    test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $grant = new FreeWebsiteSignup($app);
    test_assert_same([$free=>['started'=>false,'service_id'=>null]],$grant->enrollmentStates(1));
    test_assert_same([],$grant->enrollmentStates(2));
    test_assert_true(str_contains($catalog(),'action="/orders/free-website"'));
    $r=$dispatch($free);
    test_assert_same(303,$r[0]);
    test_assert_true(preg_match('/^\/services\/[1-9][0-9]*#website$/D',$r[1]['Location'])===1);
    test_assert_same($r[1]['Location'],$dispatch($free)[1]['Location']);
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM services WHERE status="queued" AND billing_status="not_required"')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='catalog.free_website_started'")->fetchColumn());
    foreach (['orders','invoices','payments','subscriptions'] as $table) {
        test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn());
    }
    $prior = $pdo->query('SELECT * FROM services WHERE customer_id=1 AND plan_id='.$free)->fetch(PDO::FETCH_ASSOC);
    test_assert_same([$free=>['started'=>true,'service_id'=>(int)$prior['id']]],$grant->enrollmentStates(1));
    test_assert_true(str_starts_with($prior['name'], 'Community ') && str_contains($prior['name'], ' North - Studio '));
    test_assert_true(str_ends_with($prior['name'], ' Starter') && mb_strlen($prior['name'], 'UTF-8') <= 255);
    test_assert_true($grant->grantedTo($prior));
    test_assert_same((int) $prior['id'], $held->start(1, $free, 2));
    $consumedCatalog = $catalog();
    test_assert_true(str_contains($consumedCatalog,'href="/services/'.(int)$prior['id'].'#website"'));
    test_assert_true(!str_contains($consumedCatalog,'action="/orders/free-website"'));
    test_assert_same(false, $grant->grantedTo(array_replace($prior, ['customer_id'=>2])));
    test_assert_same(false, $grant->grantedTo(array_replace($prior, ['plan_id'=>$legacy])));
    $pdo->exec("UPDATE service_events SET event_type='other' WHERE service_id=".(int)$prior['id']);
    test_assert_same(false, $grant->grantedTo($prior));
    $pdo->exec("UPDATE service_events SET event_type='free_website_granted' WHERE service_id=".(int)$prior['id']);
    $pdo->exec("UPDATE services SET status='active' WHERE id=".(int)$prior['id']);
    $prior['status']='active';
    $publication = new App\Services\BuilderRedirectPublication($app);
    $origin = new ReflectionMethod($publication, 'origin');
    $context = ['service'=>$prior, 'website'=>['id'=>100]];
    try {
        $origin->invoke($publication, $context);
        throw new LogicException('Missing origin binding was admitted.');
    } catch (RuntimeException $error) {
        test_assert_true(str_contains($error->getMessage(), 'not bound a checked-release destination'));
    }
    try {
        $origin->invoke($publication, ['service'=>array_replace($prior, ['status'=>'suspended']), 'website'=>['id'=>100]]);
        throw new LogicException('Suspended site made it through the payment gate.');
    } catch (RuntimeException $error) {
        test_assert_true(str_contains($error->getMessage(), 'held or inactive'));
    }
    $role(3);
    test_assert_same('/catalog',$dispatch($free)[1]['Location']);
    $role(1);
    test_assert_same(303,$approve(1,$free));
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM free_website_enrollments WHERE customer_id=1 AND consumed_at IS NOT NULL')->fetchColumn());
    test_assert_same(303,$approve(2,$free));
    $role(3);
    $pdo->exec("CREATE TRIGGER fixture_refuse_free_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture error'");
    test_assert_same('/catalog',$dispatch($free)[1]['Location']);
    $pdo->exec('DROP TRIGGER fixture_refuse_free_audit');
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM free_website_enrollments WHERE customer_id=2 AND consumed_at IS NULL AND service_id IS NULL')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $other=$dispatch($free);
    test_assert_true($other[1]['Location']!==$r[1]['Location'] && str_starts_with($other[1]['Location'],'/services/'));
    $pdo->exec('UPDATE free_website_enrollments SET service_id=NULL WHERE customer_id=2 AND plan_id='.$free);
    test_assert_same([$free=>['started'=>true,'service_id'=>null]],$grant->enrollmentStates(2));
    $pdo->exec('UPDATE free_website_enrollments SET service_id=NULL WHERE customer_id=1 AND plan_id='.$free);
    $pdo->exec('UPDATE free_website_enrollments SET service_id='.(int)$prior['id'].' WHERE customer_id=2 AND plan_id='.$free);
    test_assert_same([$free=>['started'=>true,'service_id'=>null]],$grant->enrollmentStates(2));
    test_assert_same('/catalog',$dispatch($free)[1]['Location']);
    $mismatched = $catalog();
    test_assert_true(str_contains($mismatched,'original website is no longer available'));
    test_assert_true(!str_contains($mismatched,'href="/services/'.(int)$prior['id'].'#website"'));
    test_assert_true(!str_contains($mismatched,'action="/orders/free-website"'));
    $pdo->exec('UPDATE plans SET is_active=0 WHERE id='.$free);
    test_assert_same('/catalog',$dispatch($free)[1]['Location']);
    test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn());
    $invoice=$app->billing()->createOrderFromPlan(2,$paid,3);
    test_assert_true($invoice>0);
    test_assert_same('12.70',$pdo->query('SELECT total_amount FROM invoices WHERE id='.$invoice)->fetchColumn());
    echo "Free plan eligibility, authorized route, retry, rollback, tenant separation and unchanged paid order verified.\n";
} finally {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    $server->exec('DROP DATABASE `'.$database.'`');
}
