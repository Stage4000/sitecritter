<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/PaidAccessFixture.php';

function paid_access_offer_input(int $page, array $values = []): array
{
    return $values + ['name' => 'Sample <b>lessons</b>', 'term' => 'once', 'price' => '19.9', 'pages' => [(string) $page],
        'revision' => '0', 'create_key' => str_repeat('a', 32), '_csrf' => 'paid-access-fixture'];
}

return [
    'Paid Access saves and reviews a private offer and preserves the old terms on edit' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base = '/services/10/paid-access';
            $start = $send('GET', $base);
            test_assert_same(200, $start['status']);
            test_assert_true(str_contains($start['body'], 'Create your first offer draft'), 'First-offer help is missing.');
            test_assert_true(str_contains($start['body'], 'Creating a draft does not collect a payment.'), 'The private draft boundary is unclear.');
            test_assert_same(2, substr_count($start['body'], 'href="' . $base . '/new"'));
            $new = $send('GET', $base . '/new');
            test_assert_same(1, preg_match('/name="create_key" value="([a-f0-9]{32})"/', $new['body'], $key));
            $input = paid_access_offer_input($fixture->homePageId, ['create_key' => $key[1], 'currency' => 'GBP']);
            $saved = $send('POST', $base . '/new', $input);
            test_assert_same(302, $saved['status']);
            test_assert_same($base . '/1/review', $saved['headers']['Location']);
            $review = $send('GET', $saved['headers']['Location']);
            foreach (['Sample &lt;b&gt;lessons&lt;/b&gt;', '19.90 USD', 'One payment', 'Home', 'Checkout is unavailable.'] as $label) {
                test_assert_true(str_contains($review['body'], $label), 'Missing ' . $label);
            }
            test_assert_true(!str_contains($review['body'], 'action="' . $base));
            test_assert_same(404, $send('POST', $base . '/1/checkout', $input)['status']);
            $edit = $send('POST', $base . '/1', paid_access_offer_input($fixture->contactPageId, [
                'term' => 'monthly', 'price' => '1.01', 'revision' => '1',
            ]));
            test_assert_same(302, $edit['status']);
            $snapshots = $db->query('SELECT term, currency, amount_minor, page_ids_json FROM paid_access_offer_revisions ORDER BY revision')->fetchAll();
            test_assert_same([['once', 'USD', 1990, json_encode([$fixture->homePageId])],
                ['monthly', 'USD', 101, json_encode([$fixture->contactPageId])]], array_map('array_values', $snapshots));
            test_assert_true(str_contains($send('GET', $base)['body'], 'Monthly subscription'));
            $state = (int)$db->query('SELECT total_changes()')->fetchColumn();
            $changed = $send('GET',$base . '/1/review');
            test_assert_same('private, no-store',$changed['headers']['Cache-Control'] ?? null);
            foreach (['Compare with saved version 1','Saved version 2','19.90 USD','1.01 USD','Added pages','Removed pages','Contact','Home'] as $label) {
                test_assert_true(str_contains($changed['body'],$label),'Missing comparison label ' . $label);
            }
            $db->prepare('UPDATE website_pages SET website_id=21, title=? WHERE id=?')
                ->execute(['FOREIGN TITLE',$fixture->homePageId]);
            $moved = $send('GET',$base . '/1/review');
            test_assert_true(str_contains($moved['body'],'Unavailable page'));
            test_assert_true(!str_contains($moved['body'],'FOREIGN TITLE'));
            test_assert_same($state+1,(int)$db->query('SELECT total_changes()')->fetchColumn());
            $db->prepare('UPDATE paid_access_offer_revisions SET page_ids_json=? WHERE revision=1')->execute(['bad ledger']);
            $corrupt = $send('GET',$base . '/1/review');
            test_assert_same(200,$corrupt['status']);
            test_assert_true(str_contains($corrupt['body'],'The previous saved version is unavailable for comparison.'));
            test_assert_true(!str_contains($corrupt['body'],'bad ledger'));


        });
    },
    'Copying an owned offer opens a no-write editor and skips pages no longer on the same site' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base = '/services/10/paid-access';
            $input = paid_access_offer_input($fixture->homePageId, [
                'pages' => [(string)$fixture->homePageId, (string)$fixture->contactPageId],
                'term' => 'yearly', 'price' => '19.90',
            ]);
            test_assert_same(302, $send('POST',$base . '/new',$input)['status']);
            $db->exec('UPDATE website_pages SET website_id=21 WHERE id=' . (int)$fixture->contactPageId);
            $writes = (int)$db->query('SELECT total_changes()')->fetchColumn();
            $copy = $send('GET',$base . '/new?copy=1');
            test_assert_same(200,$copy['status']);
            test_assert_same('private, no-store',$copy['headers']['Cache-Control']);
            test_assert_true(str_contains($copy['body'],'Copy of Sample &lt;b&gt;lessons&lt;/b&gt;'));
            test_assert_true(str_contains($copy['body'],'A page in the saved offer is unavailable.'));
            test_assert_true(str_contains($copy['body'],'name="revision" value="0"'));
            test_assert_true(str_contains($copy['body'],'action="' . $base . '/new"'));
            test_assert_true(str_contains($copy['body'],'value="' . $fixture->homePageId . '" checked'));
            test_assert_true(!str_contains($copy['body'],'value="' . $fixture->contactPageId . '"'));
            foreach ([$base . '/new?copy[]=1', '/services/11/paid-access/new?copy=1', $base . '/new?copy=99999'] as $path) {
                test_assert_same(404,$send('GET',$path)['status']);
            }
            test_assert_same(404,$send('GET',$base . '/new?copy=1',[],2)['status']);
            test_assert_same($writes,(int)$db->query('SELECT total_changes()')->fetchColumn());
        });
    },
    'Offer page references distinguish duplicate titles and preserve only the saved reference after removal' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base='/services/10/paid-access';
            $db->prepare('UPDATE website_pages SET title=? WHERE id IN (?,?)')
                ->execute(['Shared lesson title',$fixture->homePageId,$fixture->contactPageId]);
            $new=$send('GET',$base.'/new')['body'];
            test_assert_true(str_contains($new,'/ · Page #'.$fixture->homePageId));
            test_assert_true(str_contains($new,'/contact · Page #'.$fixture->contactPageId));
            test_assert_true(!str_contains($new,'/external · Page #134'));
            $input=paid_access_offer_input($fixture->homePageId,['pages'=>[(string)$fixture->homePageId,(string)$fixture->contactPageId]]);
            test_assert_same(302,$send('POST',$base.'/new',$input)['status']);
            $review=$send('GET',$base.'/1/review')['body'];
            test_assert_true(str_contains($review,'/contact · Page #'.$fixture->contactPageId));
            $db->prepare('DELETE FROM website_pages WHERE id=?')->execute([$fixture->contactPageId]);
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            $removed=$send('GET',$base.'/1/review')['body'];
            test_assert_true(str_contains($removed,'Saved page #'.$fixture->contactPageId));
            test_assert_true(!str_contains($removed,'/contact · Page #'.$fixture->contactPageId));
            test_assert_same(404,$send('GET',$base.'/1/review',[],2)['status']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
        });
    },
    'Paid Access keeps offers and page choices scoped to the enrolled site' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base = '/services/10/paid-access';
            test_assert_same('/login', $send('GET', $base, [], null)['headers']['Location']);
            test_assert_same('/admin', $send('GET', $base, [], 1, 'admin')['headers']['Location']);
            test_assert_same(404, $send('GET', $base, [], 1, 'support')['status']);
            test_assert_same(404, $send('GET', $base, [], 2)['status']);
            test_assert_same(422, $send('POST', $base . '/new', paid_access_offer_input(133))['status']);
            test_assert_same(422, $send('POST', $base . '/new', paid_access_offer_input(134))['status']);
            test_assert_same(302, $send('POST', $base . '/new', paid_access_offer_input($fixture->homePageId))['status']);
            test_assert_same(404, $send('GET', '/services/11/paid-access/1/review')['status']);
            test_assert_same(404, $send('GET', '/services/12/paid-access/1/review', [], 2)['status']);
            $db->exec('UPDATE websites SET builder_enrolled = 0 WHERE id = 20');
            test_assert_same(404, $send('GET', $base . '/1/review')['status']);
        });
    },
    'Paid Access creation retries, stale updates and partial writes keep the correct offer revision' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base = '/services/10/paid-access';
            $input = paid_access_offer_input($fixture->homePageId);
            $first = $send('POST', $base . '/new', $input);
            test_assert_same(302, $first['status']);
            test_assert_same(302, $send('POST', $base . '/1', ['revision' => '1', 'term' => 'yearly'] + $input)['status']);
            test_assert_same($first['headers']['Location'], $send('POST', $base . '/new', $input)['headers']['Location']);
            test_assert_same(409, $send('POST', $base . '/new', ['name' => 'Another offer'] + $input)['status']);
            $stale = $send('POST', $base . '/1', ['revision' => '1', 'name' => 'Copied edit'] + $input);
            test_assert_same(409, $stale['status']);
            test_assert_true(str_contains($stale['body'], 'Copied edit'));
            test_assert_true(!str_contains($stale['body'], 'Save and review draft'));
            $db->exec("CREATE TRIGGER reject_offer_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'sample failure'); END");
            $broken = $send('POST', $base . '/1', ['revision' => '2', 'name' => 'Unconfirmed draft'] + $input);
            test_assert_same(503, $broken['status']);
            test_assert_same(2, (int) $db->query('SELECT current_revision FROM paid_access_offers')->fetchColumn());
            test_assert_same(2, (int) $db->query('SELECT COUNT(*) FROM paid_access_offer_revisions')->fetchColumn());
        });
    },
    'Paid Access validation rejects malformed prices and retains a recoverable form' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $base = '/services/10/paid-access';
            foreach ([['price' => '0'], ['price' => '19.999'], ['price' => '1000000'], ['price' => '1e2'], ['term' => 'daily'], ['_csrf' => 'bad'], ['pages' => [[10]]]] as $values) {
                $result = $send('POST', $base . '/new', paid_access_offer_input($fixture->homePageId, $values));
                test_assert_same(422, $result['status']);
                test_assert_true(str_contains($result['body'], 'Save and review draft'));
            }
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM paid_access_offers')->fetchColumn());
            $send('POST', $base . '/new', paid_access_offer_input($fixture->homePageId));
            $db->exec('DELETE FROM website_pages WHERE id = ' . $fixture->homePageId);
            test_assert_true(str_contains($send('GET', $base . '/1/review')['body'], 'Unavailable page'));
            test_assert_true(str_contains($send('GET', $base . '/1')['body'], 'A page in the saved offer is unavailable'));
        });
    },
    'Paid Access fences saving when an active actor changes after the controller check' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $path = '/services/10/paid-access/new';
            $input = paid_access_offer_input($fixture->homePageId);
            foreach ([
                ['DELETE FROM user_roles WHERE user_id = 1', 'INSERT INTO user_roles VALUES (1,1)'],
                ['INSERT INTO user_roles VALUES (1,2)', 'DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2'],
                ['UPDATE users SET is_active = 0 WHERE id = 1', 'UPDATE users SET is_active = 1 WHERE id = 1'],
                ['UPDATE users SET customer_id = 2 WHERE id = 1', 'UPDATE users SET customer_id = 1 WHERE id = 1'],
            ] as [$revoke, $restore]) {
                $db->exec($revoke);
                $result = $send('POST', $path, $input);
                test_assert_same(409, $result['status']);
                test_assert_true(str_contains($result['body'], 'Your website permissions changed'));
                test_assert_true(!str_contains($result['body'], 'Save and review draft'));
                $db->exec($restore);
            }
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM paid_access_offers')->fetchColumn());
            test_assert_same(302, $send('POST', $path, $input)['status']);
        });
    },
];
