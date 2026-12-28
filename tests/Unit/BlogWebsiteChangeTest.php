<?php
declare(strict_types=1);

use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use Tests\Support\BlogCheckedPublicationFixture;

require_once dirname(__DIR__) . '/Support/BlogCheckedPublicationFixture.php';

return [
    'Only the owner can confirm a fresh site-level Blog review once, independently of draft approvals' => static function (): void {
        $f = new BlogCheckedPublicationFixture();
        $session = $_SESSION ?? null;
        try {
            $_SESSION = ['_csrf_token' => 'synthetic-website-change'];
            $router = (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
            $id = $f->app->blog()->saveDraft(1, 10, null, ['title' => 'Orchard notes', 'body' => 'First harvest.'], 0, 1);
            $first = $f->blog->prepare(1, 10, 1, $id, 1);
            $f->blog->select(1, 10, 1, $id, 1, 0, $first['id']);
            $path = '/services/10/articles/website-change';
            $draft = '/services/10/articles/' . $id . '/release';
            $request = static function (string $url, ?array $body = null) use ($f, $router): array {
                $response = $router->dispatch(new Request($body === null ? 'GET' : 'POST', $url, [], $body ?? [], '', []), $f->app);
                $read = static fn (string $name) => (new ReflectionProperty(Response::class, $name))->getValue($response);
                return [$read('status'), $read('headers'), $read('body')];
            };
            $review = static function (string $url) use ($request): array {
                [$status, $headers, $html] = $request($url);
                test_assert_same(200, $status);
                test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
                test_assert_same(1, preg_match('/name="approval" value="([a-f0-9]{48})"/', $html, $match));
                return ['approval' => $match[1], 'confirm' => '1', 'release_action' => 'keep', '_csrf' => 'synthetic-website-change'];
            };
            test_assert_same(409, $request($path)[0]);
            $f->app->builder()->updateWebsiteSettings(1, 10,
                ['website_name' => 'New orchard', 'accent_color' => '#246', 'footer_text' => 'Open this fall'], 1);
            $f->publishBuilder();
            $f->actor = 2;
            [$status, , $body] = $request($path);
            test_assert_same(404, $status);
            test_assert_true(!str_contains($body, 'Orchard notes'));
            $f->actor = 1;
            test_assert_same(404, $request('/services/11/articles/website-change')[0]);
            $form = $review($path);
            // The router rejects and clears an invalid support session before the controller runs.
            foreach ([null, $form] as $input) {
                $_SESSION[CustomerSupportGrants::SESSION_KEY] = ['mode' => 'admin_switch'];
                test_assert_same(403, $request($path, $input)[0]);
                test_assert_true(!isset($_SESSION[CustomerSupportGrants::SESSION_KEY]));
            }
            test_assert_same(409, $request($path, ['_csrf' => 'invalid'] + $form)[0]);
            test_assert_same(409, $request($draft, ['release_action' => 'select'] + $form)[0]);
            test_assert_same(409, $request($path, $review($draft))[0]);
            test_assert_same(409, $request($path, ['release_action' => 'schedule'] + $form)[0]);
            test_assert_same(409, $request($path, $form)[0]);
            test_assert_same(409, $request($path, ['confirm' => '0'] + $review($path))[0]);
            $expired = $review($path);
            $_SESSION['blog_checked_release_reviews'][$expired['approval']]['expires'] = time() - 1;
            test_assert_same(409, $request($path, $expired)[0]);
            test_assert_same($first['id'], $f->pdo->query('SELECT release_id FROM website_blog_release_heads')->fetchColumn());

            $final = $review($path);
            $f->actor = 2;
            test_assert_same(404, $request($path, $final)[0]);
            $f->actor = 1;
            [$status, $headers] = $request($path, $final);
            test_assert_same(303, $status);
            test_assert_same('/services/10/articles?check_release=1#article-selected-release', $headers['Location']);
            test_assert_same(409, $request($path, $final)[0]);
            test_assert_same(2, (int) $f->pdo->query('SELECT generation FROM website_blog_release_heads')->fetchColumn());
        } finally {
            $f->close();
            if ($session === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $session;
            }
        }
    },
];
