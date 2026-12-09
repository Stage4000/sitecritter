<?php
declare(strict_types=1);

use App\Application;
use App\Controllers\BuilderController;
use App\Database\Database;
use App\Http\Request;
use App\Services\AuthService;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublishedZipFixture.php';

return [
    'the own-customer ZIP returns exactly the static checked release, with no later draft or operational metadata' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = new BuilderPublishedZipTestApplication($fixture->app);
            test_assert_same(404, $app->get()['status']);
            published_zip_fixture_attach_image($fixture);
            $release = $fixture->publish();
            $artifact = $fixture->publication->selectedDelivery(1, 10)['artifact'];
            $fixture->app->builder()->saveDraft(1, 10, $fixture->source->homePageId, [
                'title'=>'Home','slug'=>'/','is_homepage'=>'1','hero_heading'=>'Private draft must not be exported',
            ], null);
            $view = $app->get('/services/10/builder');
            test_assert_same(200, $view['status']);
            test_assert_true(str_contains($view['body'], 'Download published website (ZIP)'));
            $d = $app->get();
            test_assert_same(200, $d['status'], (string) ($d['status'] !== 200 ? $d['body'] : ''));
            test_assert_same('application/zip', $d['headers']['Content-Type']);
            test_assert_same('private, no-store', $d['headers']['Cache-Control']);
            test_assert_same('nosniff', $d['headers']['X-Content-Type-Options']);
            test_assert_same('attachment; filename="sitecritter-published-' . substr($release,0,12) . '.zip"', $d['headers']['Content-Disposition']);
            $entries = published_zip_test_entries($d['body']);
            test_assert_true(str_contains($entries['SITECRITTER-EXPORT.txt'], 'root of a static web server'));
            unset($entries['SITECRITTER-EXPORT.txt']);
            test_assert_same($artifact['files'], $entries);
            test_assert_true(!str_contains($entries['index.html'], 'Private draft must not be exported'));
            test_assert_true(isset($entries['contact/index.html']));
            $images = array_filter(array_keys($entries), static fn (string $name): bool => str_starts_with($name, 'media/'));
            test_assert_count(1, $images);
            test_assert_true(str_contains($entries['contact/index.html'], '/' . reset($images)));
            test_assert_true(!isset($entries['manifest.json'], $entries['.htaccess']));
            test_assert_same($d['body'], $app->get()['body'], 'Archive must be deterministic for the same selection.');

            $pdo = $app->db()->pdo();
            $app->switched = true;
            test_assert_same(403, $app->get()['status']);
            $app->switched = false;
            $pdo->exec("INSERT INTO users VALUES (2,'Other owner',2,1); INSERT INTO user_roles VALUES (2,1)");
            $app->actor = ['id'=>2,'customer_id'=>2,'name'=>'Other customer','roles'=>['customer']];
            test_assert_same(404, $app->get()['status']);
            $app->actor = ['id'=>1,'customer_id'=>1,'name'=>'Synthetic owner','roles'=>['customer']];
            $pdo->exec('UPDATE users SET is_active = 0 WHERE id = 1');
            test_assert_same(404, $app->get()['status']);
            $pdo->exec('UPDATE users SET is_active = 1 WHERE id = 1');
            $pdo->exec('INSERT INTO user_roles VALUES (1,2)');
            test_assert_same(404, $app->get()['status']);
            $pdo->exec('DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2');
            $pdo->exec("UPDATE services SET status = 'suspended' WHERE id = 10");
            test_assert_same(404, $app->get()['status']);
            $pdo->exec("UPDATE services SET status = 'active', parent_hold_service_id = 10 WHERE id = 10");
            test_assert_same(404, $app->get()['status']);
            $pdo->exec("UPDATE services SET parent_hold_service_id = NULL WHERE id = 10");
            $pdo->exec("UPDATE website_builder_releases SET payload_json='{}'");
            $corrupt = $app->get();
            test_assert_same(409, $corrupt['status']);
            test_assert_true(!isset($corrupt['headers']['Content-Disposition']));
        } finally { $fixture->cleanup(); }
    },
    'a selected release with an unbundled remote image is refused without fetching its URL' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->app->builder()->saveDraft(1, 10, $fixture->source->contactPageId, [
                'title'=>'Contact','slug'=>'/contact','hero_heading'=>'Contact','hero_body'=>'Read this public page.',
                'hero_image_url'=>'https://never-fetch.example.invalid/remote.webp',
            ], null);
            $fixture->publish();
            $app = new BuilderPublishedZipTestApplication($fixture->app);
            $artifact = $fixture->publication->selectedDelivery(1, 10)['artifact'];
            test_assert_true(str_contains($artifact['files']['contact/index.html'], 'https://never-fetch.example.invalid/remote.webp'));
            $response = $app->get();
            test_assert_same(409, $response['status']);
            test_assert_true(!isset($response['headers']['Content-Disposition']));
        } finally { $fixture->cleanup(); }
    },
    'a selected release with native forms is refused without including any partial ZIP' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->app->builder()->saveDraft(1, 10, $fixture->source->contactPageId, [
                'title'=>'Contact','slug'=>'/contact','hero_heading'=>'Contact','hero_body'=>'Send the sample team a note.',
                'form_enabled'=>'1','form_heading'=>'Contact the team','form_intro'=>'Use this form.',
                'form_submit_label'=>'Send a message','form_success_message'=>'Message received.',
            ], null);
            $fixture->publish();
            $artifact = $fixture->publication->selectedDelivery(1, 10)['artifact'];
            test_assert_true(str_contains($artifact['files']['contact/index.html'], '<form'));
            $response = (new BuilderPublishedZipTestApplication($fixture->app))->get();
            test_assert_same(409, $response['status']);
            test_assert_true(str_contains($response['body'], 'Interactive forms'));
            test_assert_true(!isset($response['headers']['Content-Disposition']));
        } finally { $fixture->cleanup(); }
    },
];
