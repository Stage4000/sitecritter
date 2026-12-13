<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreProductsFixture.php';

function with_store_settings_inline(callable $work): void
{
    with_store_products_fixture(static function ($send, $db, $fixture, $app, $auth) use ($work): void {
        $post = static function (array $changes = [], string $query = '') use ($send): array {
            $response = $send('POST', '/services/10/store/settings' . $query, array_replace([
                '_csrf'=>'store-fixture-token', 'settings_identity'=>'1:1:10:20', 'revision'=>'0', 'low_stock_threshold'=>'5',
            ], $changes), 1, ['customer'], ['HTTP_ACCEPT'=>'application/json']);
            $response['json'] = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
            return $response;
        };
        $work($post, $db, $app, $auth, $send, $fixture);
    });
}

return [
    'Store settings return a scoped decimal receipt without changing catalog stock checkout or publication' => static function (): void {
        with_store_settings_inline(static function ($post, $db, $app, $auth, $send, $fixture): void {
            $before = scandir($fixture->root . '/published');
            $result = $post(['low_stock_threshold'=>'0005']);
            test_assert_same(200, $result['status']);
            test_assert_same(['ok'=>true,'snapshot'=>['identity'=>'1:1:10:20','revision'=>'1','values'=>['low_stock_threshold'=>'5']]], $result['json']);
            test_assert_same('no-store', $result['headers']['Cache-Control']);
            test_assert_same('Accept', $result['headers']['Vary']);
            foreach (['website_store_products','website_store_variants','website_store_checkout_drafts','jobs'] as $table) {
                test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
            }
            test_assert_same($before, scandir($fixture->root . '/published'));
            $html = $send('GET', '/services/10/store/settings', [], 1, ['customer'], ['HTTP_ACCEPT'=>'application/json']);
            test_assert_true(str_contains($html['body'], 'data-store-settings-snapshot'));
        });
    },
    'Scoped threshold repeats avoid extra revision and audit while internal callers retain strict revisions' => static function (): void {
        with_store_settings_inline(static function ($post, $db, $app): void {
            $post(); $before = $db->query('SELECT * FROM website_store_settings')->fetchAll();
            test_assert_same('1', $post()['json']['snapshot']['revision']);
            test_assert_same($before, $db->query('SELECT * FROM website_store_settings')->fetchAll());
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM audit_logs WHERE action="store.stock_threshold_saved"')->fetchColumn());
            test_assert_throws(fn () => $app->storeProducts()->saveStockThreshold(1,10,0,'5',1), App\Services\StoreProductConflict::class);
            test_assert_same(409, $post(['revision'=>'2'])['status']);
            $conflict = $post(['low_stock_threshold'=>'9']);
            test_assert_same(409, $conflict['status']);
            test_assert_same(['identity'=>'1:1:10:20','revision'=>'1','values'=>['low_stock_threshold'=>'5']], $conflict['json']['current']);
        });
    },
    'Store settings require body identity CSRF and canonical revision and expose only field validation errors' => static function (): void {
        with_store_settings_inline(static function ($post, $db): void {
            foreach (['','-1','0.5','2147483648',true,[],null] as $bad) {
                $result = $post(['low_stock_threshold'=>$bad]);
                test_assert_same(422, $result['status']);
                test_assert_same(['threshold'=>'Enter a whole number of units from 0 to 2,147,483,647.'], $result['json']['errors']);
            }
            foreach (['01','+1','1.0',[],null,'9223372036854775808'] as $bad) {
                $result = $post(['revision'=>$bad], '?revision=0');
                test_assert_same(422, $result['status']); test_assert_same(['ok'=>false], $result['json']);
            }
            test_assert_same(419, $post(['_csrf'=>null], '?_csrf=store-fixture-token')['status']);
            test_assert_same(403, $post(['settings_identity'=>null], '?settings_identity=1:1:10:20')['status']);
            test_assert_same(422, $post(['low_stock_threshold'=>null], '?low_stock_threshold=5')['status']);
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_store_settings')->fetchColumn());
        });
    },
    'An invalid saved stock threshold cannot produce a settings receipt or a follow-up write' => static function (): void {
        with_store_settings_inline(static function ($post, $db, $app, $auth, $send): void {
            test_assert_same(200, $post()['status']);
            $db->exec('UPDATE website_store_settings SET low_stock_threshold = -1 WHERE website_id = 20');
            $before = $db->query('SELECT * FROM website_store_settings')->fetchAll();
            $get = $send('GET', '/services/10/store/settings', [], 1, ['customer']);
            test_assert_same(503, $get['status']);
            test_assert_true(!str_contains($get['body'], 'data-store-settings-snapshot'));
            $result = $post(['revision'=>'1','low_stock_threshold'=>'9']);
            test_assert_same(503, $result['status']);
            test_assert_same(['ok'=>false], $result['json']);
            test_assert_same($before, $db->query('SELECT * FROM website_store_settings')->fetchAll());
        });
    },
    'Store threshold writes recheck active customer and roles under their transaction locks' => static function (): void {
        with_store_settings_inline(static function ($post, $db): void {
            foreach (['UPDATE users SET is_active=0 WHERE id=1','UPDATE users SET customer_id=2 WHERE id=1','DELETE FROM user_roles WHERE user_id=1','INSERT INTO user_roles VALUES(1,2)'] as $change) {
                $db->exec($change); test_assert_same(403, $post()['status']);
                $db->exec('UPDATE users SET is_active=1,customer_id=1 WHERE id=1;DELETE FROM user_roles WHERE user_id=1;INSERT INTO user_roles VALUES(1,1)');
            }
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_store_settings')->fetchColumn());
        });
    },
    'Store settings refresh the original session inside the locked save and reject an old account form' => static function (): void {
        with_store_settings_inline(static function ($post, $db, $app, $auth): void {
            $auth->onRead = static function ($reads) use ($auth): void { if ($reads === 2) { $auth->actorId = 2; } };
            test_assert_same(403, $post()['status']); test_assert_same(2, $auth->reads);
            $auth->onRead = null;
            test_assert_same(403, $post()['status']);
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_store_settings')->fetchColumn());
        });
    },
    'Store settings deny signed-out staff foreign websites and revoked enrollment' => static function (): void {
        with_store_settings_inline(static function ($post, $db, $app, $auth, $send): void {
            $headers = ['HTTP_ACCEPT'=>'application/json'];
            foreach ([[null,['customer'],401],[1,['admin','customer'],403],[1,[],404],[2,['customer'],404]] as [$customer,$roles,$status]) {
                test_assert_same($status, $send('POST','/services/10/store/settings',[], $customer,$roles,$headers)['status']);
            }
            test_assert_throws(fn () => $app->storeProducts()->saveStockThreshold(1,10,0,'5',1,21), App\Services\StoreWritePermissionChanged::class);
            $db->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20'); test_assert_same(404, $post()['status']);
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_store_settings')->fetchColumn());
        });
    },
    'Store settings audit failure rolls back both first insert and later update with no private error text' => static function (): void {
        with_store_settings_inline(static function ($post, $db): void {
            $fail = static function () use ($db): void { $db->exec("CREATE TRIGGER deny_inline_threshold BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'private-fixture-only'); END"); };
            $fail(); $result = $post(); test_assert_same(503,$result['status']);
            test_assert_true(!str_contains($result['body'],'private-fixture-only'));
            test_assert_same(0,(int)$db->query('SELECT COUNT(*) FROM website_store_settings')->fetchColumn());
            $db->exec('DROP TRIGGER deny_inline_threshold'); $post(); $before=$db->query('SELECT * FROM website_store_settings')->fetchAll();
            $fail(); test_assert_same(503,$post(['revision'=>'1','low_stock_threshold'=>'9'])['status']);
            test_assert_same($before,$db->query('SELECT * FROM website_store_settings')->fetchAll());
            test_assert_same(1,(int)$db->query('SELECT COUNT(*) FROM audit_logs WHERE action="store.stock_threshold_saved"')->fetchColumn());
        });
    },
    'Store threshold revisions remain exact above JavaScript safe integer precision' => static function (): void {
        with_store_settings_inline(static function ($post,$db): void {
            $post(); $db->exec('UPDATE website_store_settings SET revision=9007199254740993 WHERE website_id=20');
            test_assert_same('9007199254740994',$post(['revision'=>'9007199254740993','low_stock_threshold'=>'9'])['json']['snapshot']['revision']);
        });
    },
];
