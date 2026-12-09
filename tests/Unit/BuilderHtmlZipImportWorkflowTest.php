<?php

declare(strict_types=1);

use App\Controllers\BuilderController;
use App\Http\Request;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

/** @param array<string,string> $files */
function uploadBuilderHtmlZip(BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture, array $files): ?array
{
    $pdo = $app->db()->pdo();
    $before = (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type = 'site_import.process'")->fetchColumn();
    $path = tempnam($fixture->root, 'upload-');
    test_assert_true(is_string($path));
    $zip = new ZipArchive();
    test_assert_same(true, $zip->open($path, ZipArchive::OVERWRITE));
    foreach ($files as $name => $content) {
        test_assert_same(true, $zip->addFromString($name, $content));
    }
    test_assert_true($zip->close());
    $request = new Request('POST', '/services/10/builder/imports', [], ['_csrf' => 'synthetic-browser-token'], '', [], [
        'import_file' => ['name' => 'export.zip', 'type' => 'application/zip', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK],
    ]);
    $response = builder_draft_response($app->router()->dispatch($request, $app));
    test_assert_same(302, $response['status']);
    test_assert_same('/services/10/builder', $response['headers']['Location']);
    $after = (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type = 'site_import.process'")->fetchColumn();
    if ($after === $before) {
        return null;
    }
    test_assert_same($before + 1, $after);
    $payload = $pdo->query("SELECT payload_json FROM jobs WHERE type = 'site_import.process' ORDER BY id DESC LIMIT 1")->fetchColumn();
    return ['payload' => json_decode((string) $payload, true, 512, JSON_THROW_ON_ERROR)];
}

return ['Builder HTML ZIP upload creates route-correct drafts and keeps originals' => static function (): void {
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
            'snapshot/about/index.htm' => '<title>About this company</title><body>About details</body>',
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
        test_assert_true(!str_contains($homepageHtml, 'href="missing.html'));
    });
}];
