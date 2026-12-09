<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }

use Tests\Support\BuilderPublicationFixture;

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderPublishedZipFixture.php';

if (($argv[1] ?? null) === '--read') {
    $input = (string) stream_get_contents(STDIN);
    $decoded = base64_decode($input, true);
    test_assert_true(is_string($decoded));
    echo json_encode(array_map('base64_encode', published_zip_test_entries($decoded)), JSON_THROW_ON_ERROR);
    exit(0);
}

$fixture = new BuilderPublicationFixture();
try {
    published_zip_fixture_attach_image($fixture);
    $fixture->publish();
    $app = new BuilderPublishedZipTestApplication($fixture->app);
    $page = $app->get('/services/10/builder');
    $response = $app->get();
    $response['body'] = base64_encode($response['body']);
    echo json_encode(['page' => $page, 'download' => $response], JSON_THROW_ON_ERROR);
} finally { $fixture->cleanup(); }
