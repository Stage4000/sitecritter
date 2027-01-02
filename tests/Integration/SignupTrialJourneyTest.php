<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';

use App\Application;
use App\Controllers\AccountReviewController;
use App\Controllers\AdminSignupTrialOffersController;
use App\Controllers\CustomerController;
use App\Controllers\SignupTrialController;
use App\Http\Request;
use App\Http\Response;
use App\Services\BillingService;
use App\Services\SignupTrialTerms;
use App\Services\StripeService;

$dsn=getenv('MIGRATION_TEST_DSN');
if(getenv('MIGRATION_TEST_ALLOW_CREATE')!=='1'||!is_string($dsn)||$dsn===''||preg_match('/(?:^|;)dbname\s*=/i',$dsn)){
    fwrite(STDERR,"Explicit disposable MariaDB configuration is required.\n");exit(1);
}
$server=new PDO($dsn,(string)getenv('MIGRATION_TEST_USER'),(string)getenv('MIGRATION_TEST_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$database='sitecritter_trial_journey_'.bin2hex(random_bytes(8));
$server->exec('CREATE DATABASE `'.$database.'`');
try {
    $configuration=['name'=>'Journey fixture','url'=>'https://fixture.invalid','paths'=>['views'=>dirname(__DIR__,2).'/views'],
        'billing'=>['signup_trials_enabled'=>true],'notifications'=>['email_transport'=>'log'],
        'db'=>['dsn'=>$dsn.';dbname='.$database,'user'=>(string)getenv('MIGRATION_TEST_USER'),
            'pass'=>(string)getenv('MIGRATION_TEST_PASSWORD'),'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]]];
    $app=new Tests\Support\TrialLedgerApplication($configuration);$pdo=$app->db()->pdo();
    foreach(glob(dirname(__DIR__,2).'/migrations/*.sql')?:[] as $migration){$sql=file_get_contents($migration);test_assert_true(is_string($sql));$pdo->exec($sql);}
    $pdo->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
        INSERT INTO customers(id,name,billing_email,created_at,updated_at) VALUES
            (1,'First','first@example.invalid',NOW(),NOW()),(2,'Second','second@example.invalid',NOW(),NOW()),(3,'Third','third@example.invalid',NOW(),NOW());
        INSERT INTO users(id,customer_id,name,email,password_hash,created_at,updated_at) VALUES
            (1,NULL,'Owner','owner@example.invalid','fixture',NOW(),NOW()),(2,1,'First','first@example.invalid','fixture',NOW(),NOW()),
            (3,2,'Second','second@example.invalid','fixture',NOW(),NOW()),(4,3,'Third','third@example.invalid','fixture',NOW(),NOW());
        INSERT INTO user_roles VALUES(1,1,NOW()),(2,2,NOW()),(3,2,NOW()),(4,2,NOW());
        UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1;
        INSERT INTO products(id,name,service_type,created_at,updated_at) VALUES(1,'Journey website','website_hosting',NOW(),NOW());
        INSERT INTO plans(id,product_id,name,price_monthly,created_at,updated_at) VALUES(1,1,'Journey plan',12.70,NOW(),NOW())");
    $app->router()->get('/admin/trial-offers',[AdminSignupTrialOffersController::class,'index']);
    $app->router()->post('/admin/trial-offers/{id}',[AdminSignupTrialOffersController::class,'save']);
    $ordinary = new Application($configuration, new Tests\Support\BuilderOfferRuntime());
    $unavailable = new Application($configuration);
    foreach ([$app, $ordinary, $unavailable] as $client) {
        $client->router()->get('/catalog',[CustomerController::class,'catalog']);
        $client->router()->get('/trials/{id}',[SignupTrialController::class,'show']);
        $client->router()->post('/trials/{id}',[SignupTrialController::class,'accept']);
        $client->router()->post('/trials/{id}/cancel',[SignupTrialController::class,'cancel']);
        $client->router()->post('/trials/{id}/setup',[SignupTrialController::class,'provision']);
    }
    $as=static function(int $id)use($app):void{$app->auth()->logout();$_SESSION=['auth_user_id'=>$id,'_csrf_token'=>'journey-csrf'];};
    $request=static function(string $path,string $method='GET',array $body=[],?Application $client=null)use($app):array{
        $client ??= $app;
        $response=$client->router()->dispatch(new Request($method,$path,[],$body,'',[]),$client);
        return [(new ReflectionProperty(Response::class,'status'))->getValue($response),
            (new ReflectionProperty(Response::class,'body'))->getValue($response)];
    };
    $fingerprint=static function(string $html):string{
        test_assert_true(preg_match('/name="terms_sha256" value="([a-f0-9]{64})"/',$html,$matches)===1);
        return $matches[1];
    };
    $confirmation=static fn(string $identity,string $hash):array=>['_csrf'=>'journey-csrf','trial_identity'=>$identity,
        'terms_sha256'=>$hash,'accept_paid_conversion'=>'1'];

    $as(2);test_assert_same(403,$request('/admin/trial-offers')[0]);
    test_assert_same(404,$request('/trials/1')[0]);
    $as(1);test_assert_same(200,$request('/admin/trial-offers')[0]);
    test_assert_same(303,$request('/admin/trial-offers/1','POST',['_csrf'=>'journey-csrf','revision'=>'0','trial_days'=>'14','enabled'=>'1'])[0]);
    test_assert_same('1',(string)$pdo->query('SELECT revision FROM signup_trial_offers WHERE plan_id=1')->fetchColumn());
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM services')->fetchColumn());
    $as(2);test_assert_true(str_contains($request('/catalog')[1],'Review trial terms'));
    $review=$request('/trials/1');test_assert_same(200,$review[0]);$firstHash=$fingerprint($review[1]);
    test_assert_true(str_contains($review[1],'14-day trial'));test_assert_true(str_contains($review[1],'$12.70 USD per month'));
    $first=$confirmation('2:1',$firstHash);
    // Same account, real terms and CSRF. A previously opened form must not
    // start a clock when ordinary setup is available but trial setup is not.
    $snapshot = static function () use ($pdo): array {
        $rows = [];
        foreach (['signup_trial_enrollments', 'services', 'subscriptions', 'service_events', 'audit_logs',
            'invoices', 'payments', 'orders', 'websites', 'jobs'] as $table) {
            $rows[$table] = $pdo->query('SELECT * FROM ' . $table)->fetchAll();
        }
        return $rows;
    };
    // Both direct customer pages must work with the default unavailable hosting runtime.
    $billingPages = static function (array $expected, array $absent, bool $enabled = true) use ($request, $configuration): void {
        $configuration['billing']['signup_trials_enabled'] = $enabled;
        $configuration['public_support_email'] = $enabled ? null : 'help+trial@example.invalid';
        foreach (['/dashboard' => CustomerController::class, '/account/review' => AccountReviewController::class] as $path => $controller) {
            $client = new Application($configuration);
            $client->router()->get($path, [$controller, $path === '/dashboard' ? 'dashboard' : 'show']);
            [$status, $html] = $request($path, 'GET', [], $client);
            test_assert_same(200, $status);
            if (!$enabled && $path === '/dashboard') {
                test_assert_true(str_contains($html, 'Saved billing rate: <strong>$12.70</strong>'));
                test_assert_true(str_contains($html, 'Saved period end:'));
            }
            foreach ($expected as $text) {
                test_assert_true(str_contains($html, $text), $path . ' should show ' . $text);
            }
            foreach ($absent as $text) {
                test_assert_true(!str_contains($html, $text), $path . ' should omit ' . $text);
            }
        }
    };
    $trialLink = 'href="/trials/1#trial-overview"';
    $empty = $snapshot();
    test_assert_same([], $empty['signup_trial_enrollments']);
    foreach ([$ordinary, $unavailable] as $client) {
        [$status, $catalog] = $request('/catalog', client: $client);
        test_assert_same(200, $status);
        test_assert_same($client === $ordinary, str_contains($catalog, 'Journey plan'));
        test_assert_true(!str_contains($catalog, '/trials/1'));
        [$status, $unavailablePage] = $request('/trials/1', client: $client);
        test_assert_same(404, $status);
        [$status, $refused] = $request('/trials/1', 'POST', $first, $client);
        test_assert_same(409, $status);
        foreach ([$unavailablePage, $refused] as $html) {
            test_assert_true(str_contains($html, 'This trial is unavailable'));
            test_assert_true(str_contains($html, 'href="/catalog">Back to plans'));
            test_assert_true(!str_contains($html, 'accept_paid_conversion'));
            test_assert_true(!str_contains($html, 'href="/trials/1"'));
        }
        test_assert_true(str_contains($refused, 'This request didn’t start a trial'));
        test_assert_true(!str_contains($unavailablePage, 'This request didn’t start a trial'));
        test_assert_same($empty, $snapshot());
    }
    echo "No new trial link, consent, dates, service or job without trial support. Ordinary sales retain their own policy.\n";
    test_assert_same(303,$request('/trials/1','POST',$first)[0]);
    $firstRecord=$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id=1')->fetch();
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM services WHERE customer_id=1')->fetchColumn());
    test_assert_same(303,$request('/trials/1','POST',$first)[0]);
    test_assert_same($firstRecord,$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id=1')->fetch());
    $recorded = $snapshot();
    foreach ([$ordinary, $unavailable] as $client) {
        test_assert_true(str_contains($request('/catalog', client: $client)[1], 'View your recorded trial terms and dates'));
        [$status, $html] = $request('/trials/1', client: $client);
        test_assert_same(200, $status);
        test_assert_true(str_contains($html, 'Website setup is awaiting environment readiness.'));
        test_assert_true(!str_contains($html, 'name="request_setup"'));
        test_assert_same(303, $request('/trials/1','POST', $first, $client)[0]);
        $changed = array_replace($first, ['terms_sha256' => str_repeat('0', 64)]);
        test_assert_same(409, $request('/trials/1','POST', $changed, $client)[0]);
        test_assert_same(409, $request('/trials/1/setup','POST', $first + ['request_setup' => '1'], $client)[0]);
        test_assert_same($recorded, $snapshot());
    }
    echo "Owner configuration flows into private customer review and one explicit, repeatable enrollment.\n";

    $as(4);$stale=$confirmation('4:3',$fingerprint($request('/trials/1')[1]));
    $as(1);$pdo->exec('UPDATE plans SET price_monthly=25.50 WHERE id=1');
    test_assert_same(303,$request('/admin/trial-offers/1','POST',['_csrf'=>'journey-csrf','revision'=>'1','trial_days'=>'7','enabled'=>'1'])[0]);
    $as(4);test_assert_same(409,$request('/trials/1','POST',$stale)[0]);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM signup_trial_enrollments WHERE customer_id=3')->fetchColumn());
    $as(2);$original=$request('/trials/1');test_assert_true(str_contains($original[1],'$12.70 USD per month'));
    test_assert_same($firstRecord,$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id=1')->fetch());
    $beforeReview = $snapshot();
    $billingPages(['Trial setup pending', '$12.70 USD per month', 'datetime="' . str_replace(' ', 'T', $firstRecord['trial_ends_at']) . 'Z"', $trialLink],
        ['$25.50 USD per month', 'Not scheduled', 'name="cancel_trial"', $firstHash]);
    $billingPages(['We couldn’t confirm the trial terms', 'href="mailto:help%2Btrial@example.invalid"'],
        [$trialLink, '$12.70 USD per month', 'Not scheduled'], false);
    $user = $app->auth()->refreshUser();
    $app->auth()->renderInCustomerSupport($user, static function () use ($app, $user): Response {
        test_assert_same(null, App\Services\CustomerTrialNotice::forAccount($app, $user));
        return new Response('');
    });
    test_assert_same($beforeReview, $snapshot());

    // Even a valid JSON object cannot stand in for the original consent.
    $pdo->exec("UPDATE signup_trial_enrollments SET accepted_terms='{}' WHERE customer_id=1");
    $billingPages(['We couldn’t confirm the trial terms'],
        [$trialLink, '$12.70 USD per month', 'Not scheduled', 'Email SiteCritter support']);
    $pdo->prepare('UPDATE signup_trial_enrollments SET accepted_terms=? WHERE customer_id=1')
        ->execute([$firstRecord['accepted_terms']]);
    $cancel=['_csrf'=>'journey-csrf','trial_identity'=>'2:1','terms_sha256'=>$firstHash,'cancel_trial'=>'1'];
    test_assert_same(303,$request('/trials/1/cancel','POST',$cancel,$unavailable)[0]);
    $canceled = $snapshot();
    $billingPages(['Trial canceled', 'Review canceled trial', $trialLink],
        ['Trial setup pending', 'Review terms and cancellation', 'Saved billing rate', 'Not scheduled']);
    test_assert_same($canceled, $snapshot());
    test_assert_same(303,$request('/trials/1/cancel','POST',$cancel,$ordinary)[0]);
    test_assert_same(303,$request('/trials/1','POST',$first,$unavailable)[0]);
    test_assert_same($canceled, $snapshot());
    test_assert_same(303,$request('/trials/1/cancel','POST',$cancel)[0]);
    test_assert_true(str_contains($request('/trials/1')[1],'No invoice will be created from this trial.'));
    test_assert_same(null,$app->billing()->convertExpiredSignupTrial(1));
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id=1')->fetchColumn());
    test_assert_same($firstRecord['accepted_terms'],$pdo->query('SELECT accepted_terms FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    echo "Offer edits invalidate stale consent while preserving an existing contract and allowing cancellation without billing.\n";

    $as(3);$secondReview=$request('/trials/1');$secondHash=$fingerprint($secondReview[1]);
    test_assert_true(str_contains($secondReview[1],'7-day trial'));test_assert_true(str_contains($secondReview[1],'$25.50 USD per month'));
    $second=$confirmation('3:2',$secondHash);test_assert_same(303,$request('/trials/1','POST',$second)[0]);
    $secondRecord=$pdo->query('SELECT * FROM signup_trial_enrollments WHERE customer_id=2')->fetch();
    $as(1);test_assert_same(303,$request('/admin/trial-offers/1','POST',['_csrf'=>'journey-csrf','revision'=>'2','trial_days'=>'7'])[0]);
    test_assert_same(0,(int)$pdo->query('SELECT enabled FROM signup_trial_offers WHERE plan_id=1')->fetchColumn());
    $pdo->exec('UPDATE plans SET price_monthly=99.99 WHERE id=1');
    $as(3);test_assert_true(str_contains($request('/trials/1')[1],'$25.50 USD per month'));
    $as(4);test_assert_same(409,$request('/trials/1','POST',$stale)[0]);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM signup_trial_enrollments WHERE customer_id=3')->fetchColumn());

    $billingPages([], [$trialLink, 'Trial setup pending', 'Review canceled trial', '$12.70 USD per month']);
    $as(3);
    $billingPages(['Trial setup pending', '$25.50 USD per month', $trialLink],
        ['Review canceled trial', '$12.70 USD per month', '$99.99 USD per month']);
    $pdo->exec("UPDATE services SET status='active' WHERE customer_id=2;
        UPDATE signup_trial_enrollments SET status='active' WHERE customer_id=2");
    $billingPages(['Active trial', 'an unpaid invoice is created automatically', 'no automatic charge', $trialLink],
        ['Trial setup pending', 'Not scheduled']);
    $pdo->exec("UPDATE subscriptions SET next_invoice_at=NULL WHERE customer_id=2");
    $billingPages(['We couldn’t confirm the trial terms'], [$trialLink, 'Active trial', 'Not scheduled']);

    // Stand in for successful hosting admission only. No runtime or native acceptance is exercised here.
    $ends=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->modify('-1 second');
    $starts=$ends->modify('-7 days');
    $terms=SignupTrialTerms::fromPlan(['id'=>1,'name'=>'Journey plan','product_name'=>'Journey website','price_monthly'=>'25.50',
        'currency'=>'USD','service_type'=>'website_hosting','plan_active'=>1,'product_active'=>1],7,2);
    $accepted=$terms->accept(2,3,'1',$secondHash,$starts);
    $pdo->prepare("UPDATE signup_trial_enrollments SET status='active',accepted_at=?,trial_starts_at=?,trial_ends_at=?,accepted_terms=? WHERE customer_id=2")
        ->execute([$accepted['accepted_at'],$accepted['trial_starts_at'],$accepted['trial_ends_at'],json_encode($accepted,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)]);
    $pdo->prepare("UPDATE subscriptions SET current_period_starts_at=?,current_period_ends_at=?,next_invoice_at=? WHERE customer_id=2")
        ->execute([$accepted['trial_starts_at'],$accepted['trial_ends_at'],$accepted['trial_ends_at']]);
    $pdo->exec("UPDATE services SET status='active' WHERE customer_id=2");
    $billingPages(['Trial period ended', 'Check invoices before canceling', $trialLink],
        ['Active trial', 'Trial setup pending', 'Not scheduled']);
    $app->billing()->handleRenewalSweep([]);$app->billing()->handleRenewalSweep([]);
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id=2')->fetchColumn());
    $billingPages([], [$trialLink, 'Trial period ended', 'Review terms and cancellation']);
    echo "Customer billing pages follow the owned trial through expiry, cancellation and conversion without new offers.\n";
    $invoice=$pdo->query('SELECT * FROM invoices WHERE customer_id=2')->fetch();
    test_assert_same('25.50',$invoice['total_amount']);test_assert_same('unpaid',$invoice['status']);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    test_assert_same(0,(int)$pdo->query("SELECT COUNT(*) FROM jobs WHERE type='service.provision'")->fetchColumn());
    echo "Retired offers cannot alter accepted pricing; admitted expired trial converts once through the recurring invoice flow.\n";

    $providerCalls=0;
    $stripe=new StripeService('','whsec_journey_fixture',static function()use(&$providerCalls):array{$providerCalls++;throw new LogicException('Provider HTTP is prohibited.');});
    $billing=new BillingService($app,$stripe);
    $deliver=static function(int $amount=2550)use($billing,$invoice):void{
        $payload=json_encode(['type'=>'checkout.session.completed','data'=>['object'=>['id'=>'cs_journey_fixture_'.$invoice['id'],
            'object'=>'checkout.session','mode'=>'payment','status'=>'complete','payment_status'=>'paid','amount_total'=>$amount,'currency'=>'usd',
            'client_reference_id'=>(string)$invoice['id'],'metadata'=>['invoice_id'=>(string)$invoice['id'],'customer_id'=>'2']]]],JSON_THROW_ON_ERROR);
        $time=time();$billing->handleStripeWebhook($payload,'t='.$time.',v1='.hash_hmac('sha256',$time.'.'.$payload,'whsec_journey_fixture'));
    };
    test_assert_throws(static fn()=>$deliver(1270),RuntimeException::class,'does not match');
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    $deliver();$paid=$pdo->query('SELECT * FROM subscriptions WHERE customer_id=2')->fetch();
    test_assert_same('active',$paid['status']);test_assert_same('25.50',$paid['current_amount']);
    test_assert_true(is_string($paid['activated_at']));test_assert_same('current',$pdo->query('SELECT billing_status FROM services WHERE customer_id=2')->fetchColumn());
    $deliver();test_assert_same($paid,$pdo->query('SELECT * FROM subscriptions WHERE customer_id=2')->fetch());
    test_assert_same(1,(int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
    $as(3);$lateCancel=['_csrf'=>'journey-csrf','trial_identity'=>'3:2','terms_sha256'=>$secondHash,'cancel_trial'=>'1'];
    test_assert_same(409,$request('/trials/1/cancel','POST',$lateCancel)[0]);
    test_assert_same('paid',$pdo->query('SELECT status FROM invoices WHERE id='.(int)$invoice['id'])->fetchColumn());
    echo "Signed exact-price settlement starts one paid period; repeated delivery and late cancellation cannot alter the paid invoice.\n";

    $pdo->exec('UPDATE subscriptions SET next_invoice_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE customer_id=2');
    $app->billing()->handleRenewalSweep([]);$app->billing()->handleRenewalSweep([]);
    test_assert_same(2,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id=2')->fetchColumn());
    $next=$pdo->query('SELECT * FROM invoices WHERE customer_id=2 ORDER BY id DESC LIMIT 1')->fetch();
    test_assert_same('25.50',$next['total_amount']);test_assert_same('unpaid',$next['status']);
    test_assert_same(0,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id<>2')->fetchColumn());
    test_assert_same(0,$providerCalls);
    test_assert_same('canceled',$pdo->query('SELECT status FROM signup_trial_enrollments WHERE customer_id=1')->fetchColumn());
    $disabled=new SignupTrialController(new Application(['billing'=>['signup_trials_enabled'=>false]]));
    $disabledResponse=$disabled->show(new Request('GET','/trials/1',[],[],'',[]));
    test_assert_same(404,(new ReflectionProperty(Response::class,'status'))->getValue($disabledResponse));
    echo "Subsequent renewal keeps the accepted price, canceled/unaccepted accounts remain unbilled, provider HTTP stays unused and public enablement stays off.\n";
} finally {
    if(isset($pdo)&&$pdo->inTransaction()){$pdo->rollBack();}
    $server->exec('DROP DATABASE `'.$database.'`');
}
