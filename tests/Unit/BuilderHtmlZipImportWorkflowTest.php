<?php

declare(strict_types=1);

use App\Controllers\BuilderController;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderHtmlZipControllerFixture.php';

return [
'Builder HTML ZIP upload creates route-correct drafts and keeps originals' => static function (): void {
    with_builder_draft_controller(static function (BuilderDraftControllerApplication $unused, BuilderSocialLinksFixture $fixture): void {
        $app = builder_draft_controller_application($fixture, ['paths' => [
            'imports' => $fixture->root . '/imports', 'uploads' => $fixture->root . '/uploads',
            'views' => dirname(__DIR__, 2) . '/views',
        ]]);
        $app->router()->post('/services/{id}/builder/imports', [BuilderController::class, 'uploadImport']);
        $pdo = $app->db()->pdo();
        $migration = file_get_contents(dirname(__DIR__, 2) . '/migrations/010_site_imports.sql');
        test_assert_true(is_string($migration));
        $pdo->exec('DROP TABLE import_jobs');
        $pdo->exec(str_replace('BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'INTEGER PRIMARY KEY', $migration));
        $pdo->exec('CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY, type TEXT, status TEXT, payload_json TEXT, attempts INTEGER, max_attempts INTEGER, available_at TEXT, created_at TEXT, updated_at TEXT)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT, event_type TEXT, subject TEXT, message TEXT, status TEXT, context_json TEXT, created_at TEXT)');
        $source = [
            'snapshot/services/index.html' => '<title>Our services</title><body>Service details <a href="../about/index.htm">About our team</a></body>',
            'snapshot/index.html' => '<title>Migrated homepage</title><body>Welcome <a href="missing.html?do-not-retain=yes">Missing</a><a href="services/">View services</a><script>doNotCopy()</script></body>',
            'snapshot/about/index.htm' => '<html><head><title>About this company</title></head><body><p>'
                . str_repeat('Long opening sentence. ', 14) . '</p><p>Keep literal &lt;example&gt; and &amp;lt;.</p><p>0</p>'
                . '<template>Do not carry this template text.</template></body></html>',
            'snapshot/settings.json' => '{"title":"Not a page"}',
        ];

        $app->signedIn['customer_id'] = 2;
        test_assert_same(null, uploadBuilderHtmlZip($app, $fixture, $source), 'Wrong owner must not queue a migration.');
        $app->signedIn['customer_id'] = 1;

        $blocked = uploadBuilderHtmlZip($app, $fixture, $source);
        test_assert_true(is_array($blocked));
        test_assert_throws(static fn () => $app->imports()->handle($blocked), RuntimeException::class, 'empty Builder');
        test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());

        $pdo->exec('DELETE FROM website_pages');
        $pdo->exec('DELETE FROM website_page_revisions');
        $sentinel = $fixture->root . '/published/index.html';
        file_put_contents($sentinel, 'Keep the previously served static website.');
        $job = uploadBuilderHtmlZip($app, $fixture, $source);
        test_assert_true(is_array($job));
        $duplicate = uploadBuilderHtmlZip($app, $fixture, $source);
        test_assert_true(is_array($duplicate));
        $app->imports()->handle($job);
        test_assert_throws(static fn () => $app->imports()->handle($duplicate), RuntimeException::class, 'empty Builder');
        test_assert_same('Keep the previously served static website.', file_get_contents($sentinel));
        $pages = $pdo->query('SELECT slug, is_homepage, is_published FROM website_pages ORDER BY slug')->fetchAll();
        test_assert_same([
            ['slug' => '/', 'is_homepage' => 1, 'is_published' => 0],
            ['slug' => '/about', 'is_homepage' => 0, 'is_published' => 0],
            ['slug' => '/services', 'is_homepage' => 0, 'is_published' => 0],
        ], $pages);
        $dashboard = builder_draft_request($app, '/services/10/builder', [], 'GET');
        test_assert_same(200, $dashboard['status']);
        foreach (['Migrated homepage', 'About this company', 'Our services', 'missing.html', 'drafts', 'not imported', 'partial'] as $needle) {
            test_assert_true(str_contains($dashboard['body'], $needle), 'Missing dashboard detail: ' . $needle);
        }
        test_assert_true(!str_contains($dashboard['body'], 'do-not-retain'));
        $allRevisions = implode(' ', $pdo->query('SELECT content_json FROM website_page_revisions')->fetchAll(PDO::FETCH_COLUMN));
        test_assert_true(!str_contains($allRevisions, 'doNotCopy'));
        test_assert_true(str_contains($allRevisions, 'Service details'));
        $findPage = $pdo->prepare('SELECT id FROM website_pages WHERE slug = ?');
        $findPage->execute(['/']);
        $homepage = (int) $findPage->fetchColumn();
        $findPage->execute(['/services']);
        $services = (int) $findPage->fetchColumn();
        $findPage->execute(['/about']);
        $about = (int) $findPage->fetchColumn();
        $homepageHtml = $app->builder()->previewHtml(1, 10, $homepage);
        $servicesHtml = $app->builder()->previewHtml(1, 10, $services);
        $aboutHtml = $app->builder()->previewHtml(1, 10, $about);
        test_assert_true(preg_match('~href="/services"[^>]*>View services</a>~', $homepageHtml) === 1);
        test_assert_true(preg_match('~href="/about"[^>]*>About our team</a>~', $servicesHtml) === 1);
        test_assert_true(!str_contains($aboutHtml, 'href="#contact"'));
        $saved = $pdo->prepare('SELECT r.content_json FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id WHERE p.id=?');
        $saved->execute([$about]);
        $draft = json_decode((string)$saved->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        test_assert_same('Imported content from a previous site export.', $draft['sections'][0]['subheading']);
        test_assert_same(rtrim(str_repeat('Long opening sentence. ', 14)) . "\n\nKeep literal <example> and &lt;.\n\n0", $draft['sections'][1]['body']);
        test_assert_true(str_contains($aboutHtml, 'Keep literal &lt;example&gt; and &amp;lt;.'));
        test_assert_true(!str_contains($aboutHtml, 'Do not carry this template text.'));
        test_assert_true(!str_contains($homepageHtml, 'href="missing.html'));
    });
},
    'Import staging removes only an exact archive after a confirmed queue rollback' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $unused, BuilderSocialLinksFixture $fixture): void {
            $app = builder_draft_controller_application($fixture, ['paths'=>[
                'imports'=>$fixture->root . '/imports','uploads'=>$fixture->root . '/uploads',
                'views'=>dirname(__DIR__, 2) . '/views',
            ]]);
            $pdo = $app->db()->pdo();
            $migration = file_get_contents(dirname(__DIR__, 2) . '/migrations/010_site_imports.sql');
            test_assert_true(is_string($migration));
            $pdo->exec('DROP TABLE import_jobs');
            $pdo->exec(str_replace('BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','INTEGER PRIMARY KEY',$migration));
            $pdo->exec('CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY, type TEXT, status TEXT, payload_json TEXT, attempts INTEGER, max_attempts INTEGER, available_at TEXT, created_at TEXT, updated_at TEXT)');
            $pdo->exec('CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, channel TEXT, event_type TEXT, subject TEXT, message TEXT, status TEXT, context_json TEXT, created_at TEXT)');
            $folder = $fixture->root . '/imports/service-10';
            test_assert_true(mkdir($folder, 0700, true));
            file_put_contents($folder . '/prior.html','Original saved source');
            $files = static fn (): array => glob($folder . '/*.html') ?: [];
            $upload = static function () use ($fixture): array {
                $path = tempnam($fixture->root, 'upload-cleanup-');
                test_assert_true(is_string($path));
                file_put_contents($path, '<title>Dummy upload</title><p>Owned fixture</p>');
                return ['name'=>'dummy.html', 'tmp_name'=>$path, 'error'=>UPLOAD_ERR_OK, 'type'=>'text/html'];
            };
            $enqueue = static fn (array $input): int => $app->imports()->queueSiteImport(1,10,$input,1);
            $counts = static function () use ($pdo): array {
                return array_map(static fn (string $table): int => (int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(),
                    ['import_jobs','jobs','notifications','audit_logs','service_events']);
            };
            $before = $counts();

            $pdo->exec("CREATE TRIGGER fail_upload_receipt BEFORE INSERT ON audit_logs
                WHEN NEW.action='site_import.queued' BEGIN SELECT RAISE(ABORT,'synthetic receipt failure'); END");
            test_assert_throws(static fn () => $enqueue($upload()), PDOException::class, 'synthetic receipt failure');
            test_assert_same($before,$counts());
            test_assert_same([$folder . '/prior.html'],$files());
            test_assert_same('Original saved source',file_get_contents($folder . '/prior.html'));
            test_assert_same(false,$pdo->inTransaction());
            $pdo->exec('DROP TRIGGER fail_upload_receipt');

            $ambient = $upload();
            $pdo->beginTransaction();
            test_assert_throws(static fn () => $enqueue($ambient), RuntimeException::class, 'own supported');
            test_assert_true($pdo->inTransaction());
            test_assert_true(is_file($ambient['tmp_name']));
            $pdo->rollBack();

            // Failure at commit is materially different: do not discard a private
            // file based solely on an unconfirmed receipt, even when rollback works.
            $pdo->exec("PRAGMA foreign_keys=ON;
                CREATE TABLE fixture_parent (id INTEGER PRIMARY KEY);
                CREATE TABLE fixture_commit_guard(parent_id INTEGER NOT NULL REFERENCES fixture_parent(id) DEFERRABLE INITIALLY DEFERRED);
                CREATE TRIGGER fail_upload_commit AFTER INSERT ON import_jobs
                    BEGIN INSERT INTO fixture_commit_guard VALUES(42); END");
            test_assert_throws(static fn () => $enqueue($upload()), PDOException::class, 'FOREIGN KEY');
            test_assert_same($before,$counts());
            test_assert_count(2,$files());
            test_assert_same(false,$pdo->inTransaction());
            $pdo->exec('DROP TRIGGER fail_upload_commit');

            $accepted = $enqueue($upload());
            test_assert_true($accepted > 0);
            $path = $pdo->query('SELECT storage_path FROM import_jobs WHERE id=' . $accepted)->fetchColumn();
            test_assert_true(is_string($path) && in_array($path,$files(),true));
            test_assert_same('Original saved source',file_get_contents($folder . '/prior.html'));
        });
    },
];
