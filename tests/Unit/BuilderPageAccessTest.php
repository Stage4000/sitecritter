<?php

declare(strict_types=1);

use App\Services\BuilderPageAccess;

require_once dirname(__DIR__) . '/Support/PaidAccessFixture.php';

return [
    'Restricted Builder compatibility saves recheck actor authority even without access fields' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $path = '/services/10/builder/pages/' . $fixture->homePageId;
            $csrf = ['_csrf' => 'paid-access-fixture'];
            $offer = ['name' => 'Members offer', 'price' => '5.00', 'term' => 'once', 'pages' => [(string) $fixture->homePageId],
                'revision' => '0', 'create_key' => str_repeat('d', 32)] + $csrf;
            test_assert_same(302, $send('POST', '/services/10/paid-access/new', $offer)['status']);
            preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $path)['body'], $revision);
            $content = ['title' => 'Private notes', 'slug' => '/', 'hero_heading' => 'Private notes', 'hero_body' => 'Saved member text'] + $csrf;
            test_assert_same(302, $send('POST', $path, $content + ['access_visibility' => 'members', 'access_offer' => '1',
                'access_visitor_copy' => 'Join to read', 'access_revision' => $revision[1]])['status']);
            preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $path)['body'], $revision);
            $content['access_revision'] = $revision[1];
            $snapshot = static fn (): array => [
                $db->query('SELECT id, current_revision_id, title, slug FROM website_pages ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
                $db->query('SELECT * FROM website_page_revisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
                $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
            ];
            $before = $snapshot();
            foreach ([
                ['UPDATE users SET is_active = 0 WHERE id = 1', 'UPDATE users SET is_active = 1 WHERE id = 1'],
                ['DELETE FROM user_roles WHERE user_id = 1', 'INSERT INTO user_roles VALUES (1, 1)'],
                ['INSERT INTO user_roles VALUES (1, 2)', 'DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2'],
                ['UPDATE users SET customer_id = 2 WHERE id = 1', 'UPDATE users SET customer_id = 1 WHERE id = 1'],
            ] as [$revoke, $restore]) {
                $db->exec($revoke);
                $response = $send('POST', $path, ['hero_body' => 'Attempt after permission change'] + $content);
                test_assert_same(422, $response['status']);
                test_assert_true(str_contains($response['body'], 'Your website permissions changed'));
                test_assert_same($before, $snapshot());
                $db->exec($restore);
            }
            test_assert_same(302, $send('POST', $path, ['hero_body' => 'Authorized compatibility update'] + $content)['status']);
            $raw = $db->query('SELECT content_json FROM website_page_revisions ORDER BY id DESC LIMIT 1')->fetchColumn();
            test_assert_same(1, BuilderPageAccess::policy(json_decode((string) $raw, true))['offer_id']);
            test_assert_true(str_contains($raw, 'Authorized compatibility update'));
            test_assert_true(!str_contains($send('GET', $path . '/preview')['body'], 'Authorized compatibility update'));
        });
    },

    'Builder link review scans open drafts while restricted and unverifiable drafts keep their addresses' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $builder = '/services/10/builder';
            $form = ['_csrf' => 'paid-access-fixture'];
            test_assert_same(302, $send('POST', $builder . '/publish', $form)['status']);
            $publicHtml = [$fixture->publishedHtml(), $fixture->publishedHtml('contact/index.html')];

            $create = static function (string $slug, string $title) use ($send, $builder, $form): string {
                $response = $send('POST', $builder . '/pages', ['slug' => $slug, 'title' => $title] + $form);
                test_assert_same(302, $response['status']);
                return $response['headers']['Location'];
            };
            $private = $create('/members-only', 'Unlisted workshop title');
            $privateId = basename($private);
            $offer = ['name' => 'Members workshop', 'price' => '5.00', 'term' => 'once', 'pages' => [$privateId],
                'revision' => '0', 'create_key' => str_repeat('c', 32)] + $form;
            test_assert_same(302, $send('POST', '/services/10/paid-access/new', $offer)['status']);
            test_assert_same(1, preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $private)['body'], $revision));
            test_assert_same(302, $send('POST', $private, [
                'title' => 'Unlisted workshop title', 'slug' => '/members-only', 'hero_heading' => 'Unlisted workshop heading',
                'hero_body' => 'Unlisted workshop body', 'seo_description' => 'Unlisted workshop metadata',
                'access_visibility' => 'members', 'access_offer' => '1', 'access_visitor_copy' => 'Ask about joining.',
                'access_revision' => $revision[1],
            ] + $form)['status']);
            test_assert_true(str_contains($send('GET', $private . '/preview?access_preview=active')['body'], 'Unlisted workshop body'));

            $damaged = $create('/damaged-draft', 'Unverifiable policy title');
            $wrongPage = $create('/wrong-revision', 'Wrong revision title');
            $schema = ['page_access' => ['mode' => 'unknown'], 'sections' => [['type' => 'hero',
                'button' => ['label' => 'Hidden broken link', 'url' => '/hidden-damaged-link']]]];
            $updateRevision = $db->prepare('UPDATE website_page_revisions SET content_json = :schema WHERE id =
                (SELECT current_revision_id FROM website_pages WHERE id = :page)');
            $updateRevision->execute(['schema' => json_encode($schema, JSON_THROW_ON_ERROR), 'page' => (int) basename($damaged)]);
            $updatePointer = $db->prepare('UPDATE website_pages SET current_revision_id =
                (SELECT current_revision_id FROM website_pages WHERE id = :other) WHERE id = :page');
            $updatePointer->execute(['other' => $fixture->contactPageId, 'page' => (int) basename($wrongPage)]);
            $home = $builder . '/pages/' . $fixture->homePageId;
            preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $home)['body'], $homeRevision);
            test_assert_same(302, $send('POST', $home, [
                'title' => 'Home', 'slug' => '/', 'is_homepage' => '1', 'hero_heading' => 'Home',
                'button_label' => 'Read the workshop', 'button_url' => '/members-only#notes',
                'access_revision' => $homeRevision[1],
            ] + $form)['status']);

            $beforeWrites = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only = ON');
            $report = static function (string $rules) use ($send, $builder, $form): string {
                $response = $send('POST', $builder, ['redirects' => $rules] + $form);
                test_assert_same(200, $response['status']);
                test_assert_same('private, no-store', $response['headers']['Cache-Control']);
                test_assert_same(1, preg_match('~<section[^>]+aria-labelledby="link-review-results"[^>]*>(.*?)</section>~s', $response['body'], $results));
                return $results[1];
            };
            $ordinary = $report('/old-contact -> /contact');
            test_assert_true(str_contains($ordinary, 'Checked 2 saved pages.'));
            test_assert_true(str_contains($ordinary, '<code>/old-contact</code> to <code>/contact</code>'));
            test_assert_true(str_contains($ordinary, 'Read the workshop') && str_contains($ordinary, '/members-only#notes'));
            test_assert_true(str_contains($ordinary, 'This address does not lead to a saved page available to everyone.'));
            foreach (['These results are partial', 'Unlisted workshop', 'Unverifiable policy title', 'Wrong revision title', 'hidden-damaged-link'] as $excluded) {
                test_assert_true(!str_contains($ordinary, $excluded));
            }
            foreach (['/members-only', '/damaged-draft', '/wrong-revision'] as $unavailable) {
                $asSource = $report($unavailable . ' -> /contact');
                test_assert_true(str_contains($asSource, 'starting address is already used'));
                test_assert_true(!str_contains($asSource, '>Redirect preview</h4>'));
                $asTarget = $report('/old-page -> /intermediate' . "\n" . '/intermediate -> ' . $unavailable);
                test_assert_true(str_contains($asTarget, 'does not end at a saved Builder page available to everyone'));
                test_assert_true(!str_contains($asTarget, '>Redirect preview</h4>'));
            }
            test_assert_same($beforeWrites, $db->query('SELECT total_changes()')->fetchColumn());
            test_assert_same($publicHtml, [$fixture->publishedHtml(), $fixture->publishedHtml('contact/index.html')]);
        });
    },

    'Builder privately drafts a same-site access policy and previews a themed redacted page' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $pagePath = '/services/10/builder/pages/' . $fixture->homePageId;
            $form = ['_csrf' => 'paid-access-fixture'];
            $offer = ['name' => 'Studio offer draft', 'price' => '5.00', 'term' => 'once', 'pages' => [(string) $fixture->homePageId],
                'revision' => '0', 'create_key' => str_repeat('b', 32)] + $form;
            test_assert_same(302, $send('POST', '/services/10/paid-access/new', $offer)['status']);
            test_assert_same(1, preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $pagePath)['body'], $revision));
            $input = ['title' => 'Private studio notebook', 'slug' => '/', 'seo_description' => 'Hidden studio metadata', 'is_homepage' => '1',
                'hero_heading' => 'Private studio heading', 'hero_body' => 'Private member-only copy', 'accent_color' => '#347891',
                'access_visibility' => 'members', 'access_offer' => '1', 'access_visitor_copy' => 'Ask about joining & supporting the studio.',
                'access_revision' => $revision[1]] + $form;
            test_assert_same(422, $send('POST', $pagePath, ['access_offer' => '999'] + $input)['status']);
            test_assert_same(422, $send('POST', $pagePath, ['access_visitor_copy' => ''] + $input)['status']);
            test_assert_same(422, $send('POST', $pagePath, ['hero_image_url' => '/uploads/workshop-card.pdf'] + $input)['status']);
            $db->exec('INSERT INTO user_roles VALUES (1, 2)');
            test_assert_same(422, $send('POST', $pagePath, $input)['status']);
            $db->exec('DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2');
            test_assert_same(302, $send('POST', $pagePath, $input)['status']);
            test_assert_same(422, $send('POST', $pagePath, ['access_visibility' => 'everyone'] + $input)['status']);
            $state = $db->query('SELECT content_json FROM website_page_revisions ORDER BY id DESC LIMIT 1')->fetchColumn();
            test_assert_same(1, BuilderPageAccess::policy(json_decode((string) $state, true))['offer_revision']);

            $preview = $pagePath . '/preview';
            foreach (['visitor', 'pending', 'invalid'] as $mode) {
                $response = $send('GET', $preview . '?access_preview=' . $mode);
                test_assert_same(200, $response['status']);
                test_assert_same('private, no-store', $response['headers']['Cache-Control']);
                foreach (['Private studio notebook', 'Private studio heading', 'Private member-only copy', 'Hidden studio metadata', 'Studio offer draft'] as $private) {
                    test_assert_true(!str_contains($response['body'], $private));
                }
                test_assert_true(str_contains($response['body'], '#347891'));
                test_assert_true(str_contains($response['body'], $mode === 'pending' ? 'Payment is processing' : 'Ask about joining &amp; supporting the studio.'));
            }
            test_assert_true(str_contains($send('GET', $preview . '?access_preview=active')['body'], 'Private member-only copy'));
            test_assert_same('/login', $send('GET', $preview . '?access_preview=active', [], null)['headers']['Location']);
            $supportPreview = $send('GET', $preview . '?access_preview=active', [], 1, 'support');
            test_assert_same(404, $supportPreview['status']);
            test_assert_same('private, no-store', $supportPreview['headers']['Cache-Control']);
            test_assert_true(!isset($supportPreview['headers']['Location']));
            test_assert_true(!str_contains($supportPreview['body'], 'Private member-only copy'));
            test_assert_true(!str_contains($send('GET', $preview . '?access_preview=active', [], 2)['body'], 'Private member-only copy'));

            $compatSave = $input;
            foreach (['access_visibility', 'access_offer', 'access_visitor_copy', 'access_revision'] as $field) {
                unset($compatSave[$field]);
            }
            preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $pagePath)['body'], $currentRevision);
            $compatSave['access_revision'] = $currentRevision[1];
            test_assert_same(302, $send('POST', $pagePath, $compatSave)['status']);
            test_assert_true(!str_contains($send('GET', $preview)['body'], 'Private member-only copy'));
            $before = $db->query('SELECT published_revision_id FROM website_pages ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
            $events = $db->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
            $audit = $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            test_assert_same(302, $send('POST', '/services/10/builder/publish', $form)['status']);
            test_assert_same($before, $db->query('SELECT published_revision_id FROM website_pages ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            test_assert_same($events, $db->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_same($audit, $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_true(!file_exists($fixture->root . '/published/index.html'));
        });
    },

    'Saved Builder preview stays on the exact reviewed revision and preserves the selected simulation' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $pageId = $fixture->homePageId;
            $path = '/services/10/builder/pages/' . $pageId;
            $csrf = ['_csrf' => 'paid-access-fixture'];
            $offer = ['name' => 'Studio membership', 'price' => '5.00', 'term' => 'once', 'pages' => [(string) $pageId],
                'revision' => '0', 'create_key' => str_repeat('d', 32)] + $csrf;
            test_assert_same(302, $send('POST', '/services/10/paid-access/new', $offer)['status']);
            test_assert_same(1, preg_match('/name="access_revision" value="([0-9]+)"/', $send('GET', $path)['body'], $before));
            $input = ['title' => 'Studio notebook', 'slug' => '/', 'is_homepage' => '1',
                'hero_heading' => 'Studio notebook', 'hero_body' => 'The workshop notes for members.',
                'access_visibility' => 'members', 'access_offer' => '1', 'access_visitor_copy' => 'Join the studio.',
                'access_revision' => $before[1]] + $csrf;
            test_assert_same(302, $send('POST', $path, $input)['status']);

            $query = $db->prepare('SELECT current_revision_id FROM website_pages WHERE id = ?');
            $query->execute([$pageId]);
            $current = (int) $query->fetchColumn();
            test_assert_true($current > 0);
            $preview = $path . '/preview?reviewed_revision=' . $current . '&access_preview=';
            $visitor = $send('GET', $preview . 'visitor');
            $pending = $send('GET', $preview . 'pending');
            $member = $send('GET', $preview . 'active');
            foreach ([$visitor, $pending, $member] as $response) {
                test_assert_same(200, $response['status']);
                test_assert_same('private, no-store', $response['headers']['Cache-Control']);
            }
            test_assert_true(str_contains($visitor['body'], 'Join the studio.'));
            test_assert_true(str_contains($pending['body'], 'Payment is processing'));
            test_assert_true(!str_contains($visitor['body'], 'The workshop notes for members.'));
            test_assert_true(!str_contains($pending['body'], 'The workshop notes for members.'));
            test_assert_true(str_contains($member['body'], 'The workshop notes for members.'));
            $stale = $send('GET', $path . '/preview?reviewed_revision=' . ($current + 1) . '&access_preview=active');
            test_assert_same(409, $stale['status']);
            test_assert_true(str_contains($stale['body'], 'Saved preview changed'));
            test_assert_true(!str_contains($stale['body'], 'The workshop notes for members.'));
        });
    },

    'Builder denies gated restore, legacy output and form receipts without changing existing files' => static function (): void {
        with_paid_access_fixture(static function (callable $send, PDO $db, object $fixture): void {
            $siteRoot = $fixture->root . '/sites';
            $public = $siteRoot . '/service-10/public';
            mkdir($public, 0700, true);
            $publicPath = str_replace('\\', '/', (string) realpath($public));
            file_put_contents($publicPath . '/index.html', 'Previously public fixture');
            $db->prepare('UPDATE websites SET site_path=:path WHERE id=20')->execute(['path' => $publicPath]);
            $appConfig = $fixture->application()->config();
            $appConfig['paths']['sites'] = $siteRoot;
            $app = new App\Application($appConfig);
            $gate = ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Join the studio'];
            $schema = ['page_access' => $gate, 'sections' => [['type' => 'form', 'enabled' => true, 'success_message' => 'Private receipt']]];
            $snapshot = ['service' => ['id' => 10], 'website' => ['site_path' => $publicPath, 'pages' => [['slug' => '/', 'current_content' => $schema]]]];
            $restore = new ReflectionMethod(App\Services\BackupService::class, 'websiteFromRestoreSnapshot');
            test_assert_throws(fn () => $restore->invoke($app->backups(), 10, $snapshot), RuntimeException::class, 'Protected publishing');

            $update = $db->prepare('UPDATE website_page_revisions SET content_json = :json WHERE id = (SELECT current_revision_id FROM website_pages WHERE id = :page)');
            $update->execute(['json' => json_encode($schema, JSON_THROW_ON_ERROR), 'page' => $fixture->homePageId]);
            $db->exec("UPDATE websites SET publish_status='published' WHERE id=20");
            $db->prepare('UPDATE website_pages SET published_revision_id=current_revision_id,is_published=1 WHERE id=:page')->execute(['page' => $fixture->homePageId]);
            test_assert_throws(fn () => $app->builder()->restorePublishedSiteForService(10), RuntimeException::class, 'Protected publishing');
            test_assert_throws(fn () => $app->builder()->syncPublishedOutputForService(10), RuntimeException::class, 'Protected publishing');
            test_assert_same('Previously public fixture', file_get_contents($publicPath . '/index.html'));
            $snapshot['website']['pages'][0]['current_content'] = ['sections' => []];
            $website = $restore->invoke($app->backups(), 10, $snapshot);
            $replaceWebsite = new ReflectionMethod(App\Services\BackupService::class, 'restoreWebsiteSnapshot');
            test_assert_throws(fn () => $replaceWebsite->invoke($app->backups(), 10, $website), RuntimeException::class, 'Protected publishing');
            $response = $send('POST', '/forms/submit/20/' . $fixture->homePageId, ['name'=>'Visitor','email'=>'visitor@example.test','message'=>'Hello'], null);
            test_assert_same(503, $response['status']);
            test_assert_true(!str_contains($response['body'], 'Private receipt'));
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
        });
    },
];
