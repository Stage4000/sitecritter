<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

function inline_builder_request($app, array $values, string $path = '/services/10/builder/pages/2'): array
{
    return builder_draft_response($app->router()->dispatch(new App\Http\Request('POST', $path, [], $values, '', ['HTTP_ACCEPT' => 'application/json']), $app));
}
function inline_builder_values($app): array
{
    return ['_csrf' => 'synthetic-browser-token', 'draft_request_id' => str_repeat('a', 32), 'title' => 'Inline saved title',
        'slug' => '/inline-draft', 'hero_body' => 'Private authored draft',
        'access_revision' => (string) $app->db()->pdo()->query('SELECT current_revision_id FROM website_pages WHERE id=2')->fetchColumn()];
}
return [
    'writing recovery belongs only to the clean direct customer editor' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $visit = static fn (): array => builder_draft_request($app, '/services/10/builder/pages/2', [], 'GET');
            $seen = static fn (array $response): bool => str_contains($response['body'], 'data-writing-owner=');
            $owner = $app->signedIn;
            $editor = $visit();
            test_assert_same(200, $editor['status']);
            test_assert_true($seen($editor));
            test_assert_same(false, $seen(builder_draft_request($app, '/services/10/builder/pages/2', [
                '_csrf' => 'synthetic-browser-token', 'title' => 'Retained changes', 'slug' => '/contact', 'access_revision' => '0',
            ])));
            foreach (['admin_switch', 'consent'] as $mode) {
                $app->signedIn = $owner + ['support_mode' => $mode];
                test_assert_same(false, $seen($visit()));
            }
            $app->signedIn = $owner;
            foreach (['admin_customer_preview', \App\Services\CustomerSupportGrants::SESSION_KEY] as $key) {
                $_SESSION[$key] = ['fixture' => true];
                test_assert_same(false, $seen($visit()));
                unset($_SESSION[$key]);
            }
            $app->signedIn = ['id' => 9, 'customer_id' => 2, 'name' => 'Another customer', 'roles' => ['customer']];
            $outside = $visit();
            test_assert_same(302, $outside['status']);
            test_assert_same('/services/10/builder', $outside['headers']['Location']);
            test_assert_same(false, $seen($outside));
        });
    },
    'native Builder save explains a lost session without retaining an unauthorized submission' => static function (): void {
        foreach (['/services/10/builder/pages', '/services/10/builder/pages/2'] as $path) {
            with_builder_draft_controller(static function ($app) use ($path): void {
                $input = inline_builder_values($app);
                $before = $_SESSION;
                $count = static fn () => $app->db()->pdo()->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn();
                $revisions = $count();
                $input['_csrf'] = 'expired';
                $changed = builder_draft_request($app, $path, $input);
                test_assert_same(302, $changed['status']);
                test_assert_same(str_ends_with($path, '/2') ? $path : '/services/10/builder', $changed['headers']['Location']);
                $notice = App\Support\FlashMessages::consume();
                test_assert_same('danger', $notice[0]['type']);
                test_assert_true(str_contains($notice[0]['message'], 'session changed'));
                test_assert_true(str_contains($notice[0]['message'], 'weren’t saved'));
                test_assert_true(!str_contains($notice[0]['message'], $input['title']));
                test_assert_same($before, $_SESSION);

                $app->signedIn = null;
                $lost = builder_draft_request($app, $path, $input);
                test_assert_same(302, $lost['status']);
                test_assert_same('/login', $lost['headers']['Location']);
                $prompt = App\Support\FlashMessages::consume();
                test_assert_same('warning', $prompt[0]['type']);
                test_assert_true(str_contains($prompt[0]['message'], 'weren’t saved'));
                test_assert_true(str_contains($prompt[0]['message'], 'same account'));
                test_assert_true(!str_contains($prompt[0]['message'], $input['title']));
                test_assert_same($before, $_SESSION);
                test_assert_same($revisions, $count());
            });
        }
    },
    'inline Builder never acknowledges a draft whose transaction fails at commit' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $pdo = $app->db()->pdo();
            $pdo->exec('PRAGMA foreign_keys=ON');
            $pdo->exec('CREATE TABLE inline_commit_probe (customer_id INTEGER REFERENCES customers(id) DEFERRABLE INITIALLY DEFERRED)');
            $pdo->exec('CREATE TRIGGER reject_inline_commit AFTER INSERT ON audit_logs BEGIN INSERT INTO inline_commit_probe VALUES (999); END');
            $before = [];
            foreach (['website_pages', 'website_page_revisions', 'service_events', 'audit_logs'] as $name) $before[$name] = $pdo->query('SELECT * FROM ' . $name)->fetchAll();
            $response = inline_builder_request($app, inline_builder_values($app));
            test_assert_same(503, $response['status']); test_assert_true(!isset(json_decode($response['body'], true)['receipt']));
            test_assert_same(false, $pdo->inTransaction());
            foreach ($before as $name => $rows) test_assert_same($rows, $pdo->query('SELECT * FROM ' . $name)->fetchAll());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM inline_commit_probe')->fetchColumn());
        });
    },
    'inline Builder returns its committed revision without publishing or retaining authored session data' => static function (): void {
        with_builder_draft_controller(static function ($app, $fixture): void {
            $app->builder()->publishWebsite(1, 10, 7);
            $file = $fixture->root . '/published/contact/index.html'; $before = file_get_contents($file); $session = $_SESSION;
            $input = inline_builder_values($app); $response = inline_builder_request($app, $input);
            test_assert_same(200, $response['status']); test_assert_same('private, no-store', $response['headers']['Cache-Control']);
            $body = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR);
            test_assert_same(true, $body['ok']); test_assert_same($input['draft_request_id'], $body['request_id']);
            test_assert_same('10', $body['receipt']['service_id']); test_assert_same('2', $body['receipt']['page_id']);
            test_assert_same(['title' => 'Inline saved title', 'slug' => '/inline-draft', 'seo_title' => 'Inline saved title', 'seo_description' => ''], $body['receipt']['metadata']);
            test_assert_same($input['access_revision'], $body['receipt']['previous_revision']);
            $version = (string) $app->db()->pdo()->query('SELECT current_revision_id FROM website_pages WHERE id=2')->fetchColumn();
            test_assert_same($version, $body['receipt']['revision']); test_assert_true($version !== $input['access_revision']);
            test_assert_same($before, file_get_contents($file)); test_assert_same($session, $_SESSION);
            test_assert_true(!str_contains($response['body'], 'Private authored draft'));
            $peer = array_replace($input, ['title' => 'Peer saved later', 'access_revision' => $version]);
            $later = inline_builder_request($app, $peer); test_assert_same(200, $later['status']);
            test_assert_same($version, $body['receipt']['revision']);
            test_assert_true($version !== json_decode($later['body'], true)['receipt']['revision']);
            $stale = inline_builder_request($app, $input); test_assert_same(409, $stale['status']);
            test_assert_true(!str_contains($stale['body'], 'Peer saved later'));
            test_assert_same(4, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
        });
    },
    'inline Builder validation and request-binding failures make no partial changes' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $pdo = $app->db()->pdo(); $base = inline_builder_values($app);
            foreach ([['draft_request_id' => ''], ['draft_request_id' => ['bad']], ['_csrf' => 'wrong'], ['_csrf' => ['bad']],
                ['access_revision' => ''], ['access_revision' => ['bad']], ['title' => ''], ['slug' => '/'], ['hero_body' => ['bad']],
                ['hero_body' => str_repeat('x', App\Services\BuilderPageSubmission::MAX_BYTES + 1)]] as $change) {
                $response = inline_builder_request($app, array_replace($base, $change));
                test_assert_true(in_array($response['status'], [400, 419, 422, 413], true));
                $body = json_decode($response['body'], true, 32, JSON_THROW_ON_ERROR); test_assert_same(false, $body['ok']);
                test_assert_true(!isset($body['receipt']));
                test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
                test_assert_same('Contact', $pdo->query('SELECT title FROM website_pages WHERE id=2')->fetchColumn());
            }
        });
    },
    'inline Builder errors redact late database failures and roll back every draft effect' => static function (): void {
        foreach (['website_page_revisions' => 'INSERT', 'website_pages' => 'UPDATE', 'service_events' => 'INSERT', 'audit_logs' => 'INSERT'] as $table => $operation) {
            with_builder_draft_controller(static function ($app) use ($table, $operation): void {
                $pdo = $app->db()->pdo(); $snapshot = [];
                foreach (['website_pages', 'website_page_revisions', 'service_events', 'audit_logs'] as $name) $snapshot[$name] = $pdo->query('SELECT * FROM ' . $name)->fetchAll();
                $pdo->exec('CREATE TRIGGER reject_inline_draft BEFORE ' . $operation . ' ON ' . $table . " BEGIN SELECT RAISE(ABORT,'PRIVATE-SQL-DETAIL'); END");
                $response = inline_builder_request($app, inline_builder_values($app));
                test_assert_same(503, $response['status']); test_assert_true(!str_contains($response['body'], 'PRIVATE-SQL-DETAIL'));
                test_assert_same(false, json_decode($response['body'], true)['ok']); test_assert_true(!$pdo->inTransaction());
                foreach ($snapshot as $name => $rows) test_assert_same($rows, $pdo->query('SELECT * FROM ' . $name)->fetchAll());
            });
        }
    },
    'inline Builder cannot cross customer route enrollment or account boundaries' => static function (): void {
        foreach (['signed-out', 'admin', 'other-customer', 'wrong-page', 'wrong-service', 'plan-revoked', 'scope-moved'] as $case) {
            with_builder_draft_controller(static function ($app) use ($case): void {
                $input = inline_builder_values($app); $path = '/services/10/builder/pages/2';
                if ($case === 'signed-out') $app->signedIn = null;
                elseif ($case === 'admin') $app->signedIn = ['id' => 8, 'customer_id' => null, 'name' => 'Synthetic admin', 'roles' => ['admin']];
                elseif ($case === 'other-customer') $app->signedIn = ['id' => 9, 'customer_id' => 2, 'name' => 'Other customer', 'roles' => ['customer']];
                elseif ($case === 'wrong-page') $path = '/services/10/builder/pages/999';
                elseif ($case === 'wrong-service') $path = '/services/999/builder/pages/2';
                elseif ($case === 'plan-revoked') $app->db()->pdo()->exec('UPDATE plans SET builder_enabled=0');
                elseif ($case === 'scope-moved') $app->db()->pdo()->exec('UPDATE services SET customer_id=2 WHERE id=10');
                $response = inline_builder_request($app, $input, $path);
                test_assert_true(in_array($response['status'], [401, 403, 404], true), $case);
                test_assert_same(false, json_decode($response['body'], true)['ok']);
                test_assert_same(2, (int) $app->db()->pdo()->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
            });
        }
    },
];
