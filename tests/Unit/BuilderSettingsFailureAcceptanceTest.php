<?php

declare(strict_types=1);

use App\Services\BuilderSettingsSubmission;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

return [
    'settings validation retains only escaped public fields with repeat retry and success cleanup' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $attack = '</textarea><script>window.settingsLeaked=true</script>';
            $input = ['_csrf' => 'synthetic-browser-token', 'website_name' => '', 'footer_text' => $attack,
                'default_seo_description' => 'Retained settings SEO.', 'business_address' => 'Retained address.',
                'business_name' => '', 'social_links' => 'Public | https://social.example.test/profile',
                'smtp_password' => 'SECRET-SMTP', 'api_key' => 'SECRET-API', 'password' => 'SECRET-PASSWORD'];
            $session = $_SESSION;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $response = builder_draft_request($app, '/services/10/builder/settings', $input);
                test_assert_same(422, $response['status']);
                test_assert_same('no-store', $response['headers']['Cache-Control']);
                foreach (['Enter a website name.', 'aria-invalid="true"', 'data-unsaved="true"', 'Retained settings SEO.', 'Retained address.', htmlspecialchars($attack, ENT_QUOTES, 'UTF-8')] as $text) {
                    test_assert_true(str_contains($response['body'], $text));
                }
                foreach ([$attack, 'SECRET-SMTP', 'SECRET-API', 'SECRET-PASSWORD'] as $text) {
                    test_assert_true(!str_contains($response['body'], $text));
                }
                test_assert_same($session, $_SESSION);
                test_assert_same('Synthetic Site', $app->db()->pdo()->query('SELECT name FROM websites WHERE id = 20')->fetchColumn());
            }
            $saved = builder_draft_request($app, '/services/10/builder/settings', array_replace($input, ['website_name' => 'Corrected settings']));
            test_assert_same(302, $saved['status']);
            $get = builder_draft_request($app, '/services/10/builder', [], 'GET');
            test_assert_true(str_contains($get['body'], 'Retained settings SEO.'));
            test_assert_true(str_contains($get['body'], htmlspecialchars($attack, ENT_QUOTES, 'UTF-8')));
            test_assert_true(!str_contains($get['body'], 'builder-settings-errors'));
            test_assert_true(str_contains($get['body'], 'data-unsaved="false"'));
            test_assert_same($session, $_SESSION);
            foreach (['theme_json', 'name'] as $column) {
                $stored = (string) $app->db()->pdo()->query('SELECT ' . $column . ' FROM websites WHERE id = 20')->fetchColumn();
                test_assert_true(!str_contains($stored, 'SECRET-'));
            }
            test_assert_true(!str_contains(json_encode($app->db()->pdo()->query('SELECT * FROM audit_logs')->fetchAll(), JSON_THROW_ON_ERROR), 'SECRET-'));
        });
    },
    'settings credential links malformed text and oversized payloads reject before writing without retaining credentials' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $session = $_SESSION;
            $response = builder_draft_request($app, '/services/10/builder/settings', ['_csrf' => 'synthetic-browser-token', 'website_name' => 'Bad input',
                'business_email' => 'invalid', 'business_phone' => ['bad'], 'footer_text' => "bad\xffencoding",
                'social_links' => "Safe | https://social.example.test/profile\nPrivate | https://private-user:PRIVATE-PASSWORD@example.test/profile\nToken | https://example.test/?access_token=PRIVATE-TOKEN\nBare | private-user:PRIVATE-BARE@example.test/\nRelative | //private-user:PRIVATE-RELATIVE@example.test/\nBare token | example.test/?api_key=PRIVATE-BARE-TOKEN\nFragment | https://example.test/#access_token=PRIVATE-FRAGMENT"]);
            test_assert_same(422, $response['status']);
            foreach (['Safe | https://social.example.test/profile', 'Links containing credentials were not retained.', 'Enter a valid public business email', 'Enter valid UTF-8 text', 'Enter a single text value'] as $text) {
                test_assert_true(str_contains($response['body'], $text));
            }
            foreach (['private-user', 'PRIVATE-PASSWORD', 'PRIVATE-TOKEN', 'PRIVATE-BARE', 'PRIVATE-RELATIVE', 'PRIVATE-BARE-TOKEN', 'PRIVATE-FRAGMENT', "\xff"] as $secret) {
                test_assert_true(!str_contains($response['body'], $secret));
            }
            $tooLarge = builder_draft_request($app, '/services/10/builder/settings', ['_csrf' => 'synthetic-browser-token',
                'website_name' => 'Large', 'footer_text' => str_repeat('x', BuilderSettingsSubmission::MAX_BYTES)]);
            test_assert_same(413, $tooLarge['status']);
            test_assert_true(str_contains($tooLarge['body'], 'could not be retained'));
            test_assert_true(!str_contains($tooLarge['body'], str_repeat('x', 1000)));
            $boundary = (new BuilderSettingsSubmission())->read(['website_name' => 'a', 'footer_text' => str_repeat('x', BuilderSettingsSubmission::MAX_BYTES - 1)]);
            test_assert_same(false, $boundary['too_large']);
            test_assert_same($session, $_SESSION);
            test_assert_same('Synthetic Site', $app->db()->pdo()->query('SELECT name FROM websites WHERE id = 20')->fetchColumn());
        });
    },
    'settings metadata event and audit faults roll back together and allow deliberate retry' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $pdo = $app->db()->pdo();
            $input = ['_csrf' => 'synthetic-browser-token', 'website_name' => 'Authored settings name', 'footer_text' => 'Authored settings footer'];
            foreach (['websites' => 'UPDATE', 'service_events' => 'INSERT', 'audit_logs' => 'INSERT'] as $table => $operation) {
                $pdo->exec("CREATE TRIGGER reject_settings BEFORE " . $operation . ' ON ' . $table . " BEGIN SELECT RAISE(ABORT, 'PRIVATE-STORAGE-DETAIL'); END");
                $response = builder_draft_request($app, '/services/10/builder/settings', $input);
                test_assert_same(503, $response['status']);
                test_assert_true(str_contains($response['body'], 'The save could not be confirmed.'));
                test_assert_true(str_contains($response['body'], 'Authored settings footer'));
                test_assert_true(!str_contains($response['body'], 'PRIVATE-STORAGE-DETAIL'));
                test_assert_same('Synthetic Site', $pdo->query('SELECT name FROM websites WHERE id = 20')->fetchColumn());
                test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type = 'website_settings_updated'")->fetchColumn());
                test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'builder.website_settings_updated'")->fetchColumn());
                test_assert_true(!$pdo->inTransaction());
                $pdo->exec('DROP TRIGGER reject_settings');
            }
            $retried = builder_draft_request($app, '/services/10/builder/settings', $input);
            test_assert_same(302, $retried['status']);
            test_assert_same('Authored settings name', $pdo->query('SELECT name FROM websites WHERE id = 20')->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type = 'website_settings_updated'")->fetchColumn());
        });
    },
    'settings saves refuse ambient transactions without committing or rolling back caller work' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $pdo = $app->db()->pdo();
            $pdo->exec('CREATE TABLE caller_work (value TEXT)');
            $pdo->beginTransaction();
            $pdo->exec("INSERT INTO caller_work VALUES ('unrelated')");
            test_assert_throws(static fn () => $app->builder()->updateWebsiteSettings(1, 10, ['website_name' => 'Refused ambient'], null), RuntimeException::class);
            test_assert_true($pdo->inTransaction());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM caller_work')->fetchColumn());
            test_assert_same('Synthetic Site', $pdo->query('SELECT name FROM websites WHERE id = 20')->fetchColumn());
            $pdo->rollBack();
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM caller_work')->fetchColumn());
        });
    },
    'settings failures remain separate across tabs services and users and never recover before authorization' => static function (): void {
        with_builder_draft_controller(static function ($app): void {
            $pdo = $app->db()->pdo();
            $pdo->exec("INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status) VALUES (11, 1, 1, 'Second site', 'website_hosting', 'active', 'paid'), (12, 2, 1, 'Foreign site', 'website_hosting', 'active', 'paid');
                INSERT INTO websites (id, service_id, name, theme_json, site_path, publish_status, builder_enrolled) VALUES (21, 11, 'Second site', '{}', '/synthetic-unused', 'draft', 1), (22, 12, 'Foreign site', '{}', '/synthetic-unused-foreign', 'draft', 1)");
            $session = $_SESSION;
            $token = ['_csrf' => 'synthetic-browser-token'];
            $first = builder_draft_request($app, '/services/10/builder/settings', $token + ['website_name' => '', 'footer_text' => 'ONLY-FIRST-TAB']);
            $second = builder_draft_request($app, '/services/11/builder/settings', $token + ['website_name' => '', 'footer_text' => 'ONLY-SECOND-TAB']);
            $same = builder_draft_request($app, '/services/10/builder/settings', $token + ['website_name' => '', 'footer_text' => 'ONLY-SAME-SITE-TAB']);
            test_assert_true(str_contains($first['body'], 'ONLY-FIRST-TAB') && !str_contains($first['body'], 'ONLY-SECOND-TAB'));
            test_assert_true(str_contains($second['body'], 'ONLY-SECOND-TAB') && !str_contains($second['body'], 'ONLY-FIRST-TAB'));
            test_assert_true(str_contains($same['body'], 'ONLY-SAME-SITE-TAB') && !str_contains($same['body'], 'ONLY-FIRST-TAB'));
            test_assert_same($session, $_SESSION);
            foreach (['/services/12/builder/settings', '/services/999/builder/settings'] as $path) {
                $refused = builder_draft_request($app, $path, $token + ['website_name' => '', 'footer_text' => 'PRIVATE-REFUSED']);
                test_assert_same(302, $refused['status']);
                test_assert_true(!str_contains($refused['body'], 'PRIVATE-REFUSED'));
            }
            $invalidCsrf = builder_draft_request($app, '/services/10/builder/settings', ['_csrf' => 'wrong', 'footer_text' => 'PRIVATE-REFUSED']);
            test_assert_same(302, $invalidCsrf['status']);
            $app->signedIn = null;
            test_assert_same(302, builder_draft_request($app, '/services/10/builder/settings', $token)['status']);
            $app->signedIn = ['id' => 8, 'customer_id' => 2, 'name' => 'Other', 'roles' => ['customer']];
            test_assert_same(302, builder_draft_request($app, '/services/10/builder/settings', $token)['status']);
            $get = builder_draft_request($app, '/services/12/builder', [], 'GET');
            test_assert_same(200, $get['status']);
            foreach (['ONLY-FIRST-TAB', 'ONLY-SECOND-TAB', 'ONLY-SAME-SITE-TAB', 'PRIVATE-REFUSED'] as $text) {
                test_assert_true(!str_contains($get['body'], $text));
            }
            test_assert_true(!isset($_SESSION['_old_input']));
        });
    },
];
