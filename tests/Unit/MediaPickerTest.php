<?php

declare(strict_types=1);

use App\Http\Request;

require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

/** Exercise the registered routes with real session and website ownership checks. */
function with_media_picker(callable $test): void
{
    $session = $_SESSION ?? [];
    $fixture = new WebsiteMediaFixture();
    try {
        $_SESSION = ['auth_user_id' => 7, '_csrf_token' => 'media-picker-session'];
        $app = $fixture->application('https://platform.example.test');
        $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
        $request = static function (
            int $status = 200,
            string $method = 'GET',
            string $service = '10',
            array $query = [],
            array $form = [],
            array $files = [],
            string $accept = 'application/json',
            bool $support = false
        ) use ($router, $app): array {
            $path = '/services/' . $service . '/media/picker';
            $headers = ['HTTP_ACCEPT' => $accept];
            if ($method === 'POST') { $headers['CONTENT_TYPE'] = 'multipart/form-data; boundary=fixture'; }
            $send = static fn () => $router->dispatch(new Request($method, $path, $query, $form, '', $headers, $files), $app);
            $response = builder_draft_response($support
                ? $app->auth()->renderInCustomerSupport(['id' => 7, 'customer_id' => 1, 'roles' => ['customer']], $send)
                : $send());
            test_assert_same($status, $response['status'], $method . ' ' . $path);
            test_assert_same('application/json; charset=utf-8', $response['headers']['Content-Type']);
            test_assert_same('private, no-store, max-age=0', $response['headers']['Cache-Control']);
            test_assert_same('nosniff', $response['headers']['X-Content-Type-Options']);
            test_assert_same('same-origin', $response['headers']['Cross-Origin-Resource-Policy']);
            test_assert_same('no-referrer', $response['headers']['Referrer-Policy']);
            test_assert_true(!isset($response['headers']['Location']));
            $result = json_decode($response['body'], true, 16, JSON_THROW_ON_ERROR);
            if ($status >= 400) {
                test_assert_same(['error'], array_keys($result));
                test_assert_true(is_string($result['error']) && $result['error'] !== '');
                test_assert_true(!preg_match('~SQLSTATE|/uploads/|private-name|media-picker-session|fixture.sqlite~', $result['error']));
            }
            return $result;
        };
        $test($request, $fixture, $app);
    } finally {
        $_SESSION = $session;
        $fixture->cleanup();
    }
}

return [
    'Media picker searches names and descriptions literally and pages one site without writes' => static function (): void {
        with_media_picker(static function ($request, WebsiteMediaFixture $fixture): void {
            $fixture->seed(11, 'Another owned site.png', 'Bay');
            $fixture->seed(12, 'Foreign site.png', 'Bay');
            $first = $fixture->seed(10, 'Bay 10%_!.png', 'The harbor');
            $ids = [$first['id']];
            for ($i = 1; $i <= 26; ++$i) {
                $ids[] = $fixture->seed(10, 'Boat ' . $i . '.png', 'Bay at sunset')['id'];
            }
            $fixture->seed(10, 'Unrelated.png', 'Hill');
            $state = $fixture->state();
            $before = $_SESSION;
            $page = $request(query: ['q' => ' Bay ']);
            test_assert_same(['service', 'assets', 'nextBefore'], array_keys($page));
            test_assert_same(10, $page['service']);
            test_assert_count(24, $page['assets']);
            test_assert_same($ids[3], $page['nextBefore']);
            $more = $request(query: ['q' => 'Bay', 'before' => (string) $page['nextBefore']]);
            test_assert_same(null, $more['nextBefore']);
            test_assert_same(array_reverse($ids), array_column([...$page['assets'], ...$more['assets']], 'id'));
            test_assert_same([[
                'id' => $first['id'], 'original_name' => 'Bay 10%_!.png', 'alt_text' => 'The harbor',
                'public_path' => $first['public_path'], 'available' => true,
            ]], $request(query: ['q' => '%_!'])['assets']);
            test_assert_same([], $request(query: ['q' => 'No such file'])['assets']);
            test_assert_same($before, $_SESSION);
            test_assert_same($state, $fixture->state());
        });
    },
    'Media picker reports unavailable images without disclosing an unowned path' => static function (): void {
        with_media_picker(static function ($request, WebsiteMediaFixture $fixture, $app): void {
            $missing = $fixture->seed(10, 'Missing.png');
            unlink($fixture->root . $missing['public_path']);
            $invalid = $fixture->seed(10, 'Moved.png');
            $foreign = $fixture->seed(12, 'private-name.png');
            $app->db()->pdo()->prepare('UPDATE website_assets SET public_path=? WHERE id=?')
                ->execute([$foreign['public_path'], $invalid['id']]);
            $rows = $request()['assets'];
            test_assert_count(2, $rows);
            test_assert_same([false, false], array_column($rows, 'available'));
            test_assert_same([null, $missing['public_path']], array_column($rows, 'public_path'));
        });
    },
    'Media picker refuses foreign sites, stale roles, support sessions and withdrawn enrollment' => static function (): void {
        with_media_picker(static function ($request, WebsiteMediaFixture $fixture, $app): void {
            $fixture->seed(10, 'private-name.png');
            $state = $fixture->state();
            $pdo = $app->db()->pdo();
            $request();
            foreach (['0', 'unknown', '+10', '12', '999'] as $id) {
                $request(404, service: $id);
                $request(404, 'POST', $id, form: ['_csrf' => 'media-picker-session']);
            }
            unset($_SESSION['auth_user_id']);
            $request(403);
            $_SESSION['auth_user_id'] = 9;
            $request(403);
            $request(404, support: true);
            $request(404, 'POST', form: ['_csrf' => 'media-picker-session'], support: true);
            $_SESSION['auth_user_id'] = 7;
            $pdo->exec("INSERT INTO roles VALUES(3,'support_agent'); INSERT INTO user_roles VALUES(7,3,NOW())");
            $request(403);
            $pdo->exec('DELETE FROM user_roles WHERE user_id=7 AND role_id=3');
            $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE service_id=10');
            $request(404);
            $pdo->exec('UPDATE websites SET builder_enrolled=1 WHERE service_id=10');
            $request();
            $pdo->exec('DELETE FROM user_roles WHERE user_id=7');
            $request(404);
            test_assert_same($state, $fixture->state());
        });
    },
    'Media picker requires JSON, a bounded search, a positive cursor and a body CSRF token' => static function (): void {
        with_media_picker(static function ($request, WebsiteMediaFixture $fixture): void {
            $photo = $fixture->seed(10, 'private-name.png');
            $state = $fixture->state();
            foreach (['', 'text/html', 'application/jsonp'] as $accept) {
                $request(406, accept: $accept);
                $request(406, 'POST', accept: $accept);
            }
            foreach ([['q' => []], ['q' => "bad\0query"], ['q' => "\xFF"], ['q' => str_repeat('é', 61)],
                ['before' => '0'], ['before' => '-2'], ['before' => '1.5'], ['before' => ' 5'], ['before' => []]] as $query) {
                $request(422, query: $query);
            }
            $valid = ['_csrf' => 'media-picker-session', 'alt_text' => 'A harbor'];
            $request(403, 'POST', query: $valid);
            $request(403, 'POST', form: ['_csrf' => []]);
            $request(403, 'POST', form: ['_csrf' => 'stale']);
            $request(422, 'POST', form: $valid);
            $files = ['asset' => ['error' => UPLOAD_ERR_OK, 'name' => 'private-name.png',
                'tmp_name' => $fixture->root . $photo['public_path']]];
            $request(422, 'POST', form: $valid, files: $files);
            $request(422, 'POST', form: ['alt_text' => []] + $valid, files: $files);
            $request(422, 'POST', form: ['alt_text' => str_repeat('x', 256)] + $valid, files: $files);
            $request(422, 'POST', form: $valid, files: ['asset' => ['error' => [UPLOAD_ERR_OK]]]);
            test_assert_same($state, $fixture->state());
        });
    },
    'Media picker failures return a private error without database details or a false upload receipt' => static function (): void {
        with_media_picker(static function ($request, WebsiteMediaFixture $fixture, $app): void {
            $fixture->seed(10, 'private-name.png');
            $app->db()->pdo()->exec('DROP TABLE website_assets');
            $request(503);
            $request(503, 'POST', form: ['_csrf' => 'media-picker-session', 'alt_text' => '']);
        });
    },
];
