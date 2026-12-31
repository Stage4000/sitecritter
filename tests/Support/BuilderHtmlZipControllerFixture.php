<?php
declare(strict_types=1);

use App\Controllers\BuilderController;
use App\Http\Request;
use Tests\Support\BuilderSocialLinksFixture;

require_once __DIR__ . '/BuilderDraftControllerFixture.php';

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
    $site = $pdo->query('SELECT * FROM websites WHERE id=20')->fetch(PDO::FETCH_ASSOC);
    $site['pages'] = $pdo->query('SELECT * FROM website_pages WHERE website_id=20')->fetchAll(PDO::FETCH_ASSOC);
    $request = new Request('POST', '/services/10/builder/imports', [], [
        '_csrf' => 'synthetic-browser-token', 'replace_drafts' => App\Services\BuilderReplacementReview::version($site),
    ], '', [], [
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
