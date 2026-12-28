<?php

declare(strict_types=1);

use App\Services\BuilderPageAccess;

require_once dirname(__DIR__) . '/Support/PaidAccessFixture.php';

return [
    'An open Builder tab cannot silently pick up a repriced offer or lose its existing private policy' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $page = '/services/10/builder/pages/' . $fixture->homePageId;
            $csrf = ['_csrf' => 'paid-access-fixture'];
            $offer = ['name' => 'Drawing club', 'price' => '5.00', 'term' => 'once', 'pages' => [(string) $fixture->homePageId],
                'revision' => '0', 'create_key' => str_repeat('d', 32)] + $csrf;
            test_assert_same(302, $send('POST', '/services/10/paid-access/new', $offer)['status']);
            $load = static function () use ($send, $page): string {
                test_assert_same(1, preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $page)['body'], $match));
                return $match[1];
            };
            $input = ['title' => 'Drawing lessons', 'slug' => '/', 'is_homepage' => '1',
                'hero_heading' => 'Composition', 'hero_body' => 'Private workshop', 'accent_color' => '#347891',
                'access_visibility' => 'members', 'access_offer' => '1', 'access_visitor_copy' => 'Join this workshop.'] + $csrf;
            test_assert_same(302, $send('POST', $page, ['access_revision' => $load()] + $input)['status']);
            $revision = $load();
            $saved = static fn (): array => $db->query('SELECT id,content_json FROM website_page_revisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $before = $saved();

            $changed = ['revision' => '1', 'price' => '18.00', 'term' => 'monthly'] + $offer;
            test_assert_same(302, $send('POST', '/services/10/paid-access/1', $changed)['status']);
            $audit = $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            $edits = ['access_revision' => $revision, 'hero_body' => 'Keep my new lesson text'] + $input;
            $stale = $send('POST', $page, $edits);
            test_assert_same(422, $stale['status']);
            test_assert_same('no-store', $stale['headers']['Cache-Control']);
            test_assert_true(str_contains($stale['body'], 'The offer changed'));
            test_assert_true(str_contains($stale['body'], 'Keep my new lesson text'));
            test_assert_true(!str_contains($stale['body'], 'value="1:2" selected'));
            foreach (['1:1', '1:3', '01:2', '1:02', '1:2:3', '2:2', '1:2 ', ['1:2']] as $bad) {
                test_assert_same(422, $send('POST', $page, ['access_offer' => $bad] + $edits)['status']);
            }
            test_assert_same($before, $saved());
            test_assert_same($audit, $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            $form = $send('GET', $page)['body'];
            test_assert_true(str_contains($form, 'value="1:2"'));
            test_assert_true(!str_contains($form, 'value="1:2" selected'));
            test_assert_true(str_contains($form, 'version 1'));
            test_assert_same(302, $send('POST', $page, ['access_offer' => '1:2'] + $edits)['status']);
            $rows = $saved();
            test_assert_count(count($before) + 1, $rows);
            $content = $rows[array_key_last($rows)]['content_json'];
            test_assert_same(2, BuilderPageAccess::policy(json_decode($content, true))['offer_revision']);
            test_assert_true(str_contains($send('GET', $page)['body'], 'value="1:2" selected'));
            test_assert_true(!str_contains($send('GET', $page . '/preview?access_preview=visitor')['body'], 'Keep my new lesson text'));
            test_assert_true(str_contains($send('GET', $page . '/preview?access_preview=active')['body'], 'Keep my new lesson text'));
        });
    },
];
