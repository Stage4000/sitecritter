<?php

declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Services\AuthService;
use App\Services\BlogConflict;
use App\Services\BlogService;

require_once dirname(__DIR__) . '/Support/BlogFixture.php';

return [
    'Blog layout settings save and preview a saved draft through the website routes' => static function (): void {
        [$fixture, $real, $pdo] = blog_fixture();
        $previousSession = $_SESSION ?? null;
        $_SESSION = ['_csrf_token' => 'fixture-layout-token'];
        try {
            $auth = new class extends AuthService {
                public ?array $identity = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
                public function __construct() {}
                public function refreshUser(): ?array { return $this->identity; }
            };
            $app = new class($auth, $real->blog()) extends Application {
                public function __construct(private readonly AuthService $identity, private readonly BlogService $blog) { parent::__construct([]); }
                public function auth(): AuthService { return $this->identity; }
                public function blog(): BlogService { return $this->blog; }
                public function render(string $template, array $data = [], int $status = 200): Response
                {
                    extract($data, EXTR_SKIP);
                    ob_start();
                    try {
                        require dirname(__DIR__, 2) . '/views/' . $template . '.php';
                        return new Response((string) ob_get_contents(), $status);
                    } finally {
                        ob_end_clean();
                    }
                }
            };
            $routes = static fn (): Router => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router();
            $router = $routes();
            $send = static function (string $method, string $path, array $form = [], array $query = []) use ($app, $router): array {
                $response = $router->dispatch(new Request($method, $path, $query, $form, '', []), $app);
                $value = static fn (string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
                return [$value('status'), $value('body'), $value('headers')];
            };

            $path = '/services/10/builder/blog-layout';
            $indexPath = $path . '/preview';
            [$status, $empty] = $send('GET', $path);
            test_assert_same(200, $status);
            test_assert_true(str_contains($empty, 'Save an article draft'));
            test_assert_true(str_contains($empty, 'href="/services/10/builder" aria-current="location"'));
            test_assert_true(str_contains($empty, 'href="' . $indexPath . '">Preview article list'));
            [$status, $emptyIndex] = $send('GET', $indexPath);
            test_assert_same(200, $status);
            test_assert_true(str_contains($emptyIndex, 'Save an article draft to see it here.'));

            $article = $real->blog()->saveDraft(1, 10, null, [
                'title' => 'Saved <draft>',
                'body' => 'Saved story',
                'summary' => '<b>Saved summary</b>',
                'author_name' => 'Sample author',
                'category' => 'Sample topic',
                'asset_id' => '1',
            ], 0);
            $preview = '/services/10/articles/' . $article . '/preview';
            [$status, $previous] = $send('GET', $preview);
            test_assert_same(200, $status);
            test_assert_true(str_contains($previous, 'By Sample author'));
            test_assert_true(!str_contains($previous, 'class="article-preview-intro article-preview-intro-feature"'));

            $fields = ['layout' => 'feature', 'revision' => '0', '_csrf' => 'fixture-layout-token'];
            test_assert_same(403, $send('POST', $path, ['_csrf' => 'wrong'] + $fields)[0]);
            test_assert_same(422, $send('POST', $path, ['layout' => ['feature']] + $fields)[0]);
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());

            [$status, , $headers] = $send('POST', $path, $fields);
            test_assert_same(303, $status);
            test_assert_same($path, $headers['Location']);
            [$status, $saved] = $send('GET', $path);
            test_assert_same(200, $status);
            test_assert_true(str_contains($saved, 'value="feature" checked'));
            test_assert_true(str_contains($saved, 'href="' . $preview . '">Preview Saved &lt;draft&gt;'));

            [$status, $rendered] = $send('GET', $preview);
            test_assert_same(200, $status);
            test_assert_true(str_contains($rendered, 'class="article-preview-intro article-preview-intro-feature"'));
            test_assert_true(str_contains($rendered, 'Saved &lt;draft&gt;') && str_contains($rendered, 'Saved story'));
            test_assert_true(str_contains($rendered, 'src="/uploads/service-10/photo.jpg"'));
            test_assert_true(!str_contains($rendered, 'By Sample author') && !str_contains($rendered, 'Sample topic'));
            test_assert_true(str_contains($rendered, 'href="' . $path . '">Change Blog layout'));

            [$status, $stale] = $send('POST', $path, ['layout' => 'reading'] + $fields);
            test_assert_same(409, $status);
            test_assert_true(str_contains($stale, 'Open saved layout') && !str_contains($stale, '>Save layout<'));
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn());
            test_assert_same(['.', '..'], scandir($fixture->root . '/published'));

            for ($i = 2; $i <= 27; ++$i) {
                $real->blog()->saveDraft(1, 10, null, ['title' => 'Draft number ' . $i], 0);
            }
            $pdo->exec("INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status) VALUES (11, 2, 1, 'Foreign site', 'website_hosting', 'active', 'paid');
                INSERT INTO websites (id, service_id, name, theme_json, site_path, publish_status, builder_enrolled) VALUES (21, 11, 'Foreign site', '{}', '/synthetic-unused', 'draft', 1)");
            $real->blog()->saveDraft(2, 11, null, ['title' => 'Private foreign draft'], 0);
            $changes = (int) $pdo->query('SELECT total_changes()')->fetchColumn();
            [$status, $firstPage] = $send('GET', $indexPath);
            test_assert_same(200, $status);
            test_assert_same(25, substr_count($firstPage, '<article '));
            test_assert_true(str_contains($firstPage, 'class="blog-index-drafts blog-index-drafts-feature"'));
            test_assert_true(str_contains($firstPage, 'href="' . $indexPath . '?before=3">Older drafts'));
            test_assert_true(!str_contains($firstPage, 'Private foreign draft') && !str_contains($firstPage, 'Saved &lt;draft&gt;'));

            [$status, $older] = $send('GET', $indexPath, [], ['before' => '3']);
            test_assert_same(200, $status);
            test_assert_same(2, substr_count($older, '<article '));
            test_assert_true(str_contains($older, 'href="' . $preview . '">Saved &lt;draft&gt;'));
            test_assert_true(str_contains($older, '&lt;b&gt;Saved summary&lt;/b&gt;'));
            test_assert_true(!str_contains($older, 'Sample author') && !str_contains($older, 'Sample topic') && !str_contains($older, 'Saved story'));
            test_assert_same(404, $send('GET', $indexPath, [], ['before' => ['invalid']])[0]);
            test_assert_same(404, $send('GET', '/services/11/builder/blog-layout/preview')[0]);
            test_assert_same($changes, (int) $pdo->query('SELECT total_changes()')->fetchColumn());

            $auth->identity['customer_id'] = 2;
            test_assert_same(404, $send('GET', $path)[0]);
            test_assert_same(404, $send('GET', $indexPath)[0]);
            test_assert_same(404, $send('POST', $path, $fields)[0]);
            test_assert_same(404, $send('GET', $preview)[0]);
            $auth->identity['customer_id'] = 1;
            $auth->identity['roles'] = [];
            test_assert_same(404, $send('GET', $path)[0]);
            $auth->identity = null;
            test_assert_same('/login', $send('GET', $path)[2]['Location']);
        } finally {
            if ($previousSession === null) {
                unset($_SESSION);
            } else {
                $_SESSION = $previousSession;
            }
            unset($router, $app, $real, $pdo);
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
    'Blog layout revisions stay site-owned and roll back if the audit write fails' => static function (): void {
        [$fixture, $app, $pdo] = blog_fixture();
        try {
            $pdo->exec("UPDATE websites SET builder_enrolled=1 WHERE id=20;
                INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status) VALUES (11, 1, 1, 'Second site', 'website_hosting', 'active', 'paid');
                INSERT INTO websites (id, service_id, name, theme_json, site_path, publish_status, builder_enrolled) VALUES (21, 11, 'Second site', '{}', '/synthetic-unused', 'draft', 1)");
            $app->blog()->saveLayout(1, 10, 0, 'feature', false);
            $app->blog()->saveLayout(1, 10, 1, 'feature', false);
            test_assert_same(['layout' => 'reading', 'showDetails' => true, 'revision' => 0], $app->blog()->workspace(1, 11, includeLayout: true)['blogLayout']);
            test_assert_throws(fn () => $app->blog()->saveLayout(2, 10, 1, 'reading', true), DomainException::class);
            test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 0, 'reading', true), BlogConflict::class);
            $pdo->exec("CREATE TRIGGER fail_layout_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
            test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 1, 'reading', true), RuntimeException::class);
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'blog.layout_saved'")->fetchColumn());
            $pdo->exec('DROP TRIGGER fail_layout_audit');
            $app->blog()->saveLayout(1, 10, 1, 'reading', true);
            test_assert_same(['feature', 'reading'], $pdo->query('SELECT layout FROM website_blog_layouts ORDER BY revision')->fetchAll(PDO::FETCH_COLUMN));
            $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 2, 'feature', false), DomainException::class);
        } finally {
            unset($app, $pdo);
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
];
