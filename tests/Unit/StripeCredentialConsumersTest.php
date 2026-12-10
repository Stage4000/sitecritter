<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\WebhookController;
use App\Http\Request;
use App\Http\Response;
use App\Services\StripeService;
use Tests\Support\BillingRenewalApplication;

require_once dirname(__DIR__) . '/Support/BillingRenewalFakes.php';

return [
    'Checkout needs both encrypted credentials while signed webhooks need only the signing secret' => static function (): void {
        $env = [];
        $values = ['SC_SETTINGS_MASTER_VERSION'=>'V42','SC_SETTINGS_MASTER_KEY_V42'=>base64_encode(str_repeat('K', 32)),
            'SC_SETTINGS_CRYPTO_SCOPE'=>'synthetic-credential-consumers'];
        foreach ($values as $name=>$value) {
            $env[$name] = getenv($name);
            putenv($name.'='.$value);
        }
        try {
            $app = new Application(['url'=>'https://test.sitecritter.com',
                'db'=>['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'', 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
                'stripe'=>['secret_key'=>'sk_test_DeploymentFixture23','webhook_secret'=>'whsec_DeploymentFixture23']]);
            $pdo = $app->db()->pdo();
            $pdo->exec('CREATE TABLE platform_integration_credentials (setting_name TEXT PRIMARY KEY, key_version TEXT, nonce_base64 TEXT, ciphertext_base64 TEXT)');
            $set = static function (string $type,string $value) use ($pdo,$values): void {
                $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
                $aad = "sitecritter-platform-credential-v1\0".$values['SC_SETTINGS_CRYPTO_SCOPE']."\0".$type."\0V42";
                $encrypted = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($value,$aad,$nonce,str_repeat('K',32));
                $pdo->prepare('INSERT OR REPLACE INTO platform_integration_credentials VALUES (?,?,?,?)')->execute([$type,'V42',base64_encode($nonce),base64_encode($encrypted)]);
            };
            $controller = new WebhookController($app);
            $deliver = static function (array $event,string $signingKey) use ($controller): array {
                $data=json_encode($event,JSON_THROW_ON_ERROR);
                $ts=time();
                $signature="t=$ts,v1=".hash_hmac('sha256',$ts.'.'.$data,$signingKey);
                $reply=$controller->stripe(new Request('POST','/webhooks/stripe',[],[],$data,['HTTP_STRIPE_SIGNATURE'=>$signature]));
                return [(new ReflectionProperty(Response::class,'status'))->getValue($reply),(new ReflectionProperty(Response::class,'body'))->getValue($reply)];
            };
            $event=['type'=>'account.updated','livemode'=>false];
            test_assert_true($app->billing()->stripeCheckoutEnabled());
            test_assert_same([200,'ok'],$deliver($event,'whsec_DeploymentFixture23'));

            $set('stripe_secret_key','sk_test_EncryptedFixture23');
            $set('stripe_webhook_secret','whsec_EncryptedFixture23');
            test_assert_true($app->billing()->stripeCheckoutEnabled());
            test_assert_same([200,'ok'],$deliver($event,'whsec_EncryptedFixture23'));
            foreach (['whsec_DeploymentFixture23','sk_test_EncryptedFixture23'] as $wrong) {
                test_assert_same([400,'Stripe webhook was rejected.'],$deliver($event,$wrong));
            }
            foreach ([true,0,'false',null] as $mode) {
                test_assert_same([400,'Stripe webhook was rejected.'],$deliver(['type'=>'account.updated','livemode'=>$mode],'whsec_EncryptedFixture23'));
            }
            test_assert_same([400,'Stripe webhook was rejected.'],$deliver(['type'=>'account.updated'],'whsec_EncryptedFixture23'));

            $pdo->exec("UPDATE platform_integration_credentials SET
                   nonce_base64=(SELECT nonce_base64 FROM platform_integration_credentials WHERE setting_name='stripe_secret_key'),
                   ciphertext_base64=(SELECT ciphertext_base64 FROM platform_integration_credentials WHERE setting_name='stripe_secret_key')
                   WHERE setting_name='stripe_webhook_secret'");
            test_assert_same(false,$app->billing()->stripeCheckoutEnabled());
            test_assert_same([400,'Stripe webhook was rejected.'],$deliver($event,'sk_test_EncryptedFixture23'));
            test_assert_same([400,'Stripe webhook was rejected.'],$deliver($event,'whsec_DeploymentFixture23'));
            $pdo->exec("UPDATE platform_integration_credentials SET ciphertext_base64='broken' WHERE setting_name='stripe_webhook_secret'");
            test_assert_same(false,$app->billing()->stripeCheckoutEnabled());
            test_assert_same([400,'Stripe webhook was rejected.'],$deliver($event,'whsec_DeploymentFixture23'));
            $set('stripe_webhook_secret','whsec_EncryptedFixture23');
            $pdo->exec("UPDATE platform_integration_credentials SET ciphertext_base64='broken' WHERE setting_name='stripe_secret_key'");
            test_assert_same(false,$app->billing()->stripeCheckoutEnabled());
            test_assert_same([200,'ok'],$deliver($event,'whsec_EncryptedFixture23'));
        } finally {
            foreach ($env as $name=>$previous) {
                putenv($previous===false ? $name : $name.'='.$previous);
            }
        }
    },
    'Stripe provider or transport errors do not reveal credential material' => static function (): void {
        $leak = 'synthetic secret and request information';
        foreach ([
            static fn (): array => ['status'=>401,'body'=>json_encode(['error'=>['message'=>$leak]],JSON_THROW_ON_ERROR)],
            static fn (): never => throw new RuntimeException($leak),
        ] as $transport) {
            $stripe = new StripeService('sk_test_Fixture', '', $transport);
            try {
                $stripe->createCheckoutSession(1,1,'usd',100,'https://example.invalid/success','https://example.invalid/cancel');
                throw new LogicException('Synthetic provider error did not fail.');
            } catch (RuntimeException $error) {
                test_assert_true(!str_contains($error->getMessage(),$leak));
            }
        }
    },
    'only the exact configured sc-dev host rejects live deployment keys and non-test events' => static function (): void {
        foreach (['https://test.sitecritter.com'=>true, 'https://test.sitecritter.com.example.invalid'=>false, 'https://sitecritter.example.invalid'=>false] as $url=>$dev) {
            $app=new Application(['url'=>$url,'db'=>['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'', 'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]],
                'stripe'=>['secret_key'=>'sk_live_SyntheticNeverSent93','webhook_secret'=>'whsec_SyntheticModeFixture93']]);
            $app->db()->pdo()->exec('CREATE TABLE platform_integration_credentials (setting_name TEXT PRIMARY KEY, key_version TEXT, nonce_base64 TEXT, ciphertext_base64 TEXT)');
            test_assert_same(!$dev,$app->billing()->stripeCheckoutEnabled());
            $event='{"type":"account.updated","livemode":true}';
            $ts=time();
            $signature="t=$ts,v1=".hash_hmac('sha256',$ts.'.'.$event,'whsec_SyntheticModeFixture93');
            $res=(new WebhookController($app))->stripe(new Request('POST','/webhooks/stripe',[],[],$event,['HTTP_STRIPE_SIGNATURE'=>$signature,'HTTP_HOST'=>'test.sitecritter.com']));
            test_assert_same($dev?400:200,(new ReflectionProperty(Response::class,'status'))->getValue($res));
        }
    },
    'a signed paid live event cannot settle sc-dev while the same signed test event can' => static function (): void {
        $app = new BillingRenewalApplication(url:'https://test.sitecritter.com');
        $controller = new WebhookController($app);
        $deliver = static function (bool $live) use ($controller): int {
            $payload = json_encode([
                'type'=>'checkout.session.completed','livemode'=>$live,
                'data'=>['object'=>['id'=>'cs_test_renewal_mode_fixture','object'=>'checkout.session','mode'=>'payment','status'=>'complete',
                    'payment_status'=>'paid','amount_total'=>9000,'currency'=>'usd','metadata'=>['invoice_id'=>'1','customer_id'=>'1']]],
            ],JSON_THROW_ON_ERROR);
            $ts=time();
            $signature="t=$ts,v1=".hash_hmac('sha256',$ts.'.'.$payload,'whsec_renewal_fixture');
            $res=$controller->stripe(new Request('POST','/webhooks/stripe',[],[],$payload,['HTTP_STRIPE_SIGNATURE'=>$signature]));
            return (new ReflectionProperty(Response::class,'status'))->getValue($res);
        };
        $pdo = $app->db()->pdo();
        test_assert_same(400,$deliver(true));
        test_assert_same(0,(int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        test_assert_same('overdue',$pdo->query('SELECT status FROM invoices')->fetchColumn());
        test_assert_same(200,$deliver(false));
        test_assert_same(1,(int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn());
        test_assert_same('paid',$pdo->query('SELECT status FROM invoices')->fetchColumn());
    },
];
