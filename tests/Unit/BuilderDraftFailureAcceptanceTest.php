<?php

declare(strict_types=1);

use App\Services\BuilderPageSubmission;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

$tests = [];
foreach (['create', 'edit'] as $mode) {
    $tests[$mode . ' duplicate slug retains authored fields in a request-local escaped error response'] = static function () use ($mode): void {
        with_builder_draft_controller(static function ($app, $fixture) use ($mode): void {
            $path = '/services/10/builder/pages' . ($mode === 'edit' ? '/' . $fixture->contactPageId : '');
            $attack = '</textarea><script>window.leaked=true</script>';
            $input = ['_csrf' => 'synthetic-browser-token', 'title' => 'Retained title', 'slug' => '/',
                'seo_title' => 'Retained SEO', 'seo_description' => $attack, 'hero_heading' => 'Edited starter heading',
                'hero_body' => $attack, 'accent_color' => '#198754', 'features_items' => "One\nTwo",
                'section_order' => 'content,hero,features,gallery,form', 'form_heading' => 'Retained contact heading',
                'is_homepage' => '1', 'ignored_secret' => 'DO-NOT-RETAIN', 'pixabay_q' => 'DO-NOT-SEARCH'];
            $session = $_SESSION;
            $before = $app->db()->pdo()->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn();
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $response = builder_draft_request($app, $path, $input);
                test_assert_same(422, $response['status']);
                test_assert_same('no-store', $response['headers']['Cache-Control']);
                foreach (['Retained title', 'Retained SEO', 'Edited starter heading', '#198754', 'Retained contact heading',
                    'content,hero,features,gallery,form', 'Another page already uses that slug.', 'aria-invalid="true"', 'data-unsaved="true"',
                    htmlspecialchars($attack, ENT_QUOTES, 'UTF-8')] as $text) {
                    test_assert_true(str_contains($response['body'], $text), 'Lost submitted content/error: ' . $text);
                }
                foreach ([$attack, 'DO-NOT-RETAIN', 'DO-NOT-SEARCH'] as $text) {
                    test_assert_true(!str_contains($response['body'], $text));
                }
                test_assert_true(!str_contains($response['body'], 'aria-label="Draft quality score"'));
                test_assert_true(str_contains($response['body'], 'refresh quality checks for the retained edits'));
                test_assert_same($session, $_SESSION, 'Failed submissions must not persist draft data in session.');
            }
            test_assert_same($before, $app->db()->pdo()->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
            test_assert_same(2, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            $saved = builder_draft_request($app, $path, array_replace($input, ['slug' => '/recovered-' . $mode]));
            test_assert_same(302, $saved['status']);
            $reloaded = builder_draft_request($app, $saved['headers']['Location'], [], 'GET');
            test_assert_same(200, $reloaded['status']);
            test_assert_true(str_contains($reloaded['body'], 'Edited starter heading'));
            test_assert_true(str_contains($reloaded['body'], 'Retained SEO'));
            test_assert_true(!str_contains($reloaded['body'], 'builder-draft-errors'));
            test_assert_true(str_contains($reloaded['body'], 'data-unsaved="false"'));
            test_assert_same($session, $_SESSION, 'Success must leave no retained draft state after consuming its status flash.');
        });
    };
    $tests[$mode . ' unexpected database write failure retains edits without exposing driver details or partial writes'] = static function () use ($mode): void {
        with_builder_draft_controller(static function ($app, $fixture) use ($mode): void {
            $pdo = $app->db()->pdo();
            $pdo->exec("CREATE TRIGGER reject_revision BEFORE INSERT ON website_page_revisions BEGIN SELECT RAISE(ABORT, 'PRIVATE-SQL-DETAILS'); END");
            $path = '/services/10/builder/pages' . ($mode === 'edit' ? '/' . $fixture->contactPageId : '');
            $response = builder_draft_request($app, $path, ['_csrf' => 'synthetic-browser-token', 'title' => 'Storage failure title',
                'slug' => '/storage-failure', 'hero_body' => 'Keep this authored content.', 'seo_description' => 'Keep this SEO.']);
            test_assert_same(503, $response['status']);
            test_assert_true(str_contains($response['body'], 'The save could not be confirmed.'));
            test_assert_true(str_contains($response['body'], 'Keep this authored content.'));
            test_assert_true(str_contains($response['body'], 'Keep this SEO.'));
            test_assert_true(!str_contains($response['body'], 'PRIVATE-SQL-DETAILS'));
            test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
            test_assert_true(!$pdo->inTransaction());
            $pdo->exec('DROP TRIGGER reject_revision');
            $retried = builder_draft_request($app, $path, ['_csrf' => 'synthetic-browser-token', 'title' => 'Storage failure title',
                'slug' => '/storage-failure', 'hero_body' => 'Keep this authored content.', 'seo_description' => 'Keep this SEO.']);
            test_assert_same(302, $retried['status']);
            test_assert_same(3, (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
        });
    };
}
$tests['missing and malformed editor values return field errors without unsafe coercion or writes'] = static function (): void {
    with_builder_draft_controller(static function ($app, $fixture): void {
        $response = builder_draft_request($app, '/services/10/builder/pages/' . $fixture->homePageId, [
            '_csrf' => 'synthetic-browser-token', 'title' => '', 'slug' => '', 'hero_body' => ['bad' => 'shape'], 'form_intro' => 'Keep my valid text.',
        ]);
        test_assert_same(422, $response['status']);
        foreach (['Enter a page title.', 'Enter a page slug.', 'Enter a single text value for hero body.', 'Keep my valid text.', 'draft-title-error', 'draft-slug-error'] as $text) {
            test_assert_true(str_contains($response['body'], $text));
        }
        test_assert_same(2, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
    });
};
$tests['oversized drafts are rejected before writes with an explicit recovery message and no session growth'] = static function (): void {
    with_builder_draft_controller(static function ($app): void {
        $session = $_SESSION;
        $response = builder_draft_request($app, '/services/10/builder/pages', ['_csrf' => 'synthetic-browser-token',
            'title' => 'Oversized', 'slug' => '/oversized', 'hero_body' => str_repeat('x', BuilderPageSubmission::MAX_BYTES)]);
        test_assert_same(413, $response['status']);
        test_assert_true(str_contains($response['body'], 'could not be retained'));
        test_assert_true(!str_contains($response['body'], str_repeat('x', 1000)));
        test_assert_same($session, $_SESSION);
        test_assert_same(2, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
        $withinLimit = (new BuilderPageSubmission())->read(['title' => 'a', 'slug' => '/', 'hero_body' => str_repeat('x', BuilderPageSubmission::MAX_BYTES - 2)]);
        test_assert_same(false, $withinLimit['too_large']);
        test_assert_same(BuilderPageSubmission::MAX_BYTES - 2, strlen($withinLimit['values']['hero_body']));
    });
};
$tests['multiple tabs failures and successful saves never reuse edits across pages or later requests'] = static function (): void {
    with_builder_draft_controller(static function ($app, $fixture): void {
        $first = '/services/10/builder/pages/' . $fixture->homePageId;
        $second = '/services/10/builder/pages/' . $fixture->contactPageId;
        $token = ['_csrf' => 'synthetic-browser-token'];
        $tabA = builder_draft_request($app, $first, $token + ['title' => 'Tab A', 'slug' => '/contact', 'hero_body' => 'Only tab A text']);
        $tabB = builder_draft_request($app, $second, $token + ['title' => 'Tab B', 'slug' => '/', 'hero_body' => 'Only tab B text']);
        $samePageTab = builder_draft_request($app, $first, $token + ['title' => 'Tab A second window', 'slug' => '/contact', 'hero_body' => 'Separate same-page tab text']);
        test_assert_true(str_contains($tabA['body'], 'Only tab A text') && !str_contains($tabA['body'], 'Only tab B text'));
        test_assert_true(str_contains($tabB['body'], 'Only tab B text') && !str_contains($tabB['body'], 'Only tab A text'));
        test_assert_true(str_contains($samePageTab['body'], 'Separate same-page tab text') && !str_contains($samePageTab['body'], 'Only tab A text'));
        test_assert_true(!str_contains($tabA['body'], 'Separate same-page tab text'));
        $saved = builder_draft_request($app, $first, $token + ['title' => 'Saved A', 'slug' => '/', 'hero_heading' => 'Saved heading', 'hero_body' => 'Corrected tab A text']);
        test_assert_same(302, $saved['status']);
        $reload = builder_draft_request($app, $first, [], 'GET');
        test_assert_true(str_contains($reload['body'], 'Corrected tab A text'));
        test_assert_true(!str_contains($reload['body'], 'Only tab A text'));
        test_assert_true(!str_contains($reload['body'], 'builder-draft-errors'));
        test_assert_true(str_contains($reload['body'], 'data-unsaved="false"'));
        $other = builder_draft_request($app, $second, [], 'GET');
        test_assert_true(!str_contains($other['body'], 'Only tab B text'));
        test_assert_true(!isset($_SESSION['_old_input']));
    });
};
$tests['foreign pages users guest and invalid csrf never receive a retained editor response'] = static function (): void {
    with_builder_draft_controller(static function ($app, $fixture): void {
        $path = '/services/10/builder/pages/' . $fixture->homePageId;
        $body = ['_csrf' => 'synthetic-browser-token', 'title' => 'PRIVATE-POST', 'slug' => '/', 'hero_body' => 'PRIVATE-POST'];
        $app->db()->pdo()->exec("INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status) VALUES (11, 2, 1, 'Foreign service', 'website_hosting', 'active', 'paid');
            INSERT INTO websites (id, service_id, name, theme_json, site_path, publish_status, builder_enrolled) VALUES (21, 11, 'Foreign site', '{}', '/synthetic-unused-path', 'draft', 1);
            INSERT INTO website_pages (id, website_id, title, slug, is_homepage, is_published) VALUES (99, 21, 'Foreign page', '/foreign', 0, 0)");
        foreach ([2, null] as $customer) {
            $app->signedIn = $customer === null ? null : ['id' => 8, 'customer_id' => $customer, 'name' => 'Other', 'roles' => ['customer']];
            $response = builder_draft_request($app, $path, $body);
            test_assert_same(302, $response['status']);
            test_assert_true(!str_contains($response['body'], 'PRIVATE-POST'));
        }
        $app->signedIn = ['id' => 7, 'customer_id' => 1, 'name' => 'Owner', 'roles' => ['customer']];
        foreach ([$path, '/services/10/builder/pages/999', '/services/10/builder/pages/99', '/services/11/builder/pages/99'] as $target) {
            $response = builder_draft_request($app, $target, array_replace($body, $target === $path ? ['_csrf' => 'wrong'] : []));
            test_assert_same(302, $response['status']);
            test_assert_true(!str_contains($response['body'], 'PRIVATE-POST'));
        }
        test_assert_true(!isset($_SESSION['_old_input']));
        test_assert_same(2, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
        $app->signedIn = ['id' => 8, 'customer_id' => 2, 'name' => 'Other', 'roles' => ['customer']];
        $otherUser = builder_draft_request($app, '/services/11/builder/pages/99', [], 'GET');
        test_assert_same(200, $otherUser['status']);
        test_assert_true(!str_contains($otherUser['body'], 'PRIVATE-POST'));
    });
};
return $tests;
