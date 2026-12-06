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
            ], 0, 1);
            $preview = '/services/10/articles/' . $article . '/preview';
            [$status, $previous] = $send('GET', $preview);
            test_assert_same(200, $status);
            test_assert_true(str_contains($previous, 'By Sample author'));
            test_assert_true(!str_contains($previous, 'class="article-preview-intro article-preview-intro-feature"'));

            $fields = ['layout_identity'=>'1:1:10:20', 'layout' => 'feature', 'revision' => '0', '_csrf' => 'fixture-layout-token'];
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
                $real->blog()->saveDraft(1, 10, null, ['title' => 'Draft number ' . $i], 0, 1);
            }
            $pdo->exec("INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status) VALUES (11, 2, 1, 'Foreign site', 'website_hosting', 'active', 'paid');
                INSERT INTO websites (id, service_id, name, theme_json, site_path, publish_status, builder_enrolled) VALUES (21, 11, 'Foreign site', '{}', '/synthetic-unused', 'draft', 1)");
            $real->blog()->saveDraft(2, 11, null, ['title' => 'Private foreign draft'], 0, 2);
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

            $topic = 'Café & coast / "A"';
            $archivePath = $indexPath . '?topic=' . rawurlencode($topic);
            $articlesPath = '/services/10/articles';
            $topicPath = $articlesPath . '?topic=' . rawurlencode($topic);
            $editTopicQuery = '?from_drafts=1&amp;topic=' . rawurlencode($topic);
            $pdo->exec("UPDATE websites SET theme_json = '{\"accent\":\"#763ab7\"}' WHERE id = 20");
            $oldest = $real->blog()->saveDraft(1, 10, null, ['title' => 'First match', 'category' => ' ' . $topic . ' '], 0, 1);
            $matching = [$oldest];
            for ($i = 2; $i <= 27; ++$i) {
                $real->blog()->saveDraft(1, 10, null, ['title' => 'Other topic draft ' . $i, 'category' => 'Other'], 0, 1);
                $matching[] = $real->blog()->saveDraft(1, 10, null, [
                    'title' => 'Matching draft ' . $i, 'category' => $topic, 'author_name' => 'Hidden byline',
                ], 0, 1);
            }
            $real->blog()->saveDraft(1, 10, null, ['title' => 'Case variant', 'category' => 'café & coast / "A"'], 0, 1);
            $real->blog()->saveDraft(1, 10, null, ['title' => 'Accent variant', 'category' => 'Cafe & coast / "A"'], 0, 1);
            $real->blog()->saveDraft(2, 11, null, ['title' => 'Foreign match', 'category' => $topic], 0, 2);
            $changes = (int) $pdo->query('SELECT total_changes()')->fetchColumn();
            $cursor = $matching[2];
            [$status, $drafts] = $send('GET', $articlesPath);
            test_assert_same(200, $status);
            test_assert_true(str_contains($drafts, 'method="get" action="' . $articlesPath . '" role="search"'));
            test_assert_true(str_contains($drafts, 'href="' . $topicPath . '"'));
            test_assert_true(str_contains($drafts, 'aria-label="Filter by topic Café &amp; coast / &quot;A&quot;"'));
            test_assert_true(str_contains($drafts, 'href="' . $articlesPath . '/new">Write an article'));
            test_assert_true(!str_contains($drafts, 'Foreign match'));
            [$status, $filteredDrafts] = $send('GET', $articlesPath, [], ['topic' => $topic]);
            test_assert_same(200, $status);
            test_assert_same(25, substr_count($filteredDrafts, '<article class="message-card">'));
            test_assert_true(str_contains($filteredDrafts, 'Saved drafts for Café &amp; coast / &quot;A&quot;'));
            test_assert_true(str_contains($filteredDrafts, 'href="' . $topicPath . '&amp;before=' . $cursor . '">Older articles'));
            test_assert_true(str_contains($filteredDrafts, 'href="' . $articlesPath . '">Clear topic'));
            test_assert_same(1, preg_match('~href="' . preg_quote($articlesPath . '/' . $matching[26] . $editTopicQuery, '~')
                . '"\s+aria-label="Edit draft: Matching draft 27">Edit draft</a>~', $filteredDrafts));
            foreach (['Foreign match', 'Other topic draft', 'Case variant', 'Accent variant', 'First match'] as $excluded) {
                test_assert_true(!str_contains($filteredDrafts, $excluded));
            }
            [$status, $filteredOlder] = $send('GET', $articlesPath, [], ['topic' => $topic, 'before' => (string) $cursor]);
            test_assert_same(200, $status);
            test_assert_same(2, substr_count($filteredOlder, '<article class="message-card">'));
            test_assert_same(1, preg_match('~href="' . preg_quote($articlesPath . '/' . $oldest . $editTopicQuery . '&amp;before=' . $cursor, '~')
                . '"\s+aria-label="Edit draft: First match">Edit draft</a>~', $filteredOlder));
            test_assert_true(str_contains($filteredOlder, 'href="' . $topicPath . '">Newest articles'));
            test_assert_true(str_contains($send('GET', $articlesPath, [], ['topic' => 'Unknown topic'])[1], 'No saved drafts use Unknown topic'));
            test_assert_true(str_contains($send('GET', $articlesPath, [], ['topic' => ''])[1],
                'aria-label="Edit draft: Case variant">Edit draft</a>'));
            foreach ([['invalid'], ' trailing ', str_repeat('x', 81), "\xFF"] as $badTopic) {
                test_assert_same(404, $send('GET', $articlesPath, [], ['topic' => $badTopic])[0]);
            }
            test_assert_same(404, $send('GET', '/services/11/articles', [], ['topic' => $topic])[0]);

            [$status, $archive] = $send('GET', $indexPath, [], ['topic' => $topic]);
            test_assert_same(200, $status);
            test_assert_same(25, substr_count($archive, '<article '));
            test_assert_true(str_contains($archive, '<h1>Café &amp; coast / &quot;A&quot; archive preview</h1>'));
            test_assert_true(str_contains($archive, 'class="blog-index-drafts blog-index-drafts-feature" style="--blog-accent:#763ab7"'));
            test_assert_true(str_contains($archive, 'href="' . $archivePath . '&amp;before=' . $cursor . '">Older drafts'));
            test_assert_true(str_contains($archive, 'href="' . $indexPath . '">All drafts'));
            foreach (['Foreign match', 'Other topic draft', 'Case variant', 'Accent variant', 'First match', 'Hidden byline'] as $excluded) {
                test_assert_true(!str_contains($archive, $excluded));
            }
            [$status, $archiveOlder] = $send('GET', $indexPath, [], ['topic' => $topic, 'before' => (string) $cursor]);
            test_assert_same(200, $status);
            test_assert_same(2, substr_count($archiveOlder, '<article '));
            test_assert_true(str_contains($archiveOlder, '>First match</a>'));
            test_assert_true(str_contains($archiveOlder, 'href="' . $archivePath . '">Newest drafts'));
            test_assert_true(str_contains($send('GET', '/services/10/articles/' . $oldest)[1], 'href="' . $archivePath . '">Preview saved topic archive'));
            test_assert_true(str_contains($send('GET', $indexPath, [], ['topic' => 'Unknown topic'])[1], 'No saved drafts use this topic.'));
            foreach ([['invalid'], '', ' trailing ', str_repeat('x', 81), "\xFF"] as $badTopic) {
                test_assert_same(404, $send('GET', $indexPath, [], ['topic' => $badTopic])[0]);
            }
            test_assert_same(404, $send('GET', '/services/11/builder/blog-layout/preview', [], ['topic' => $topic])[0]);
            test_assert_same($changes, (int) $pdo->query('SELECT total_changes()')->fetchColumn());

            $real->blog()->saveDraft(1, 10, $oldest, ['title' => 'First match', 'category' => 'New topic'], 1, 1);
            test_assert_true(!str_contains($send('GET', $articlesPath, [], ['topic' => $topic, 'before' => (string) $cursor])[1], 'First match'));
            test_assert_same(1, preg_match('~href="' . preg_quote($articlesPath . '/' . $oldest . '?from_drafts=1&amp;topic=New%20topic', '~')
                . '"\s+aria-label="Edit draft: First match">Edit draft</a>~',
                $send('GET', $articlesPath, [], ['topic' => 'New topic'])[1]));
            test_assert_true(!str_contains($send('GET', $indexPath, [], ['topic' => $topic, 'before' => (string) $cursor])[1], 'First match'));
            test_assert_true(str_contains($send('GET', $indexPath, [], ['topic' => 'New topic'])[1], 'First match'));
            $real->blog()->restoreDraft(1, 10, $oldest, 1, 2, 1);
            test_assert_true(str_contains($send('GET', $indexPath, [], ['topic' => $topic, 'before' => (string) $cursor])[1], 'First match'));
            test_assert_true(str_contains($send('GET', $indexPath, [], ['topic' => 'New topic'])[1], 'No saved drafts use this topic.'));

            $real->blog()->saveLayout(1, 10, 1, 'reading', true, 1);
            $articleLink = '/services/10/articles/' . $oldest . '/preview';
            test_assert_true(str_contains($send('GET', $articleLink)[1], 'href="' . $archivePath . '">Café &amp; coast / &quot;A&quot;</a>'));
            test_assert_true(str_contains($send('GET', $indexPath, [], ['before' => (string) $cursor])[1], 'href="' . $archivePath . '">Café &amp; coast / &quot;A&quot;</a>'));
            $pdo->exec("UPDATE websites SET theme_json = '{\"accent\":\"red; color:transparent\"}' WHERE id = 20");
            test_assert_true(str_contains($send('GET', $indexPath, [], ['topic' => $topic])[1], 'style="--blog-accent:#124a83"'));
            test_assert_true(str_contains($send('GET', $articleLink)[1], 'style="border-top:4px solid #124a83"'));

            $checkArticle = $real->blog()->saveDraft(1, 10, null, ['title' => 'Draft to check', 'slug' => 'index'], 0, 1);
            $checkDraft = '/services/10/articles/' . $checkArticle;
            $checkPreview = $checkDraft . '/preview';
            $real->builder()->createPage(2, 11, ['title' => 'Other website Blog', 'slug' => '/blog'], null);
            $pageId = $real->builder()->createPage(1, 10, ['title' => 'Neighboring page', 'slug' => '/blogger'], null);
            $unchangedFile = $fixture->root . '/published/index.html';
            file_put_contents($unchangedFile, 'Baseline public file');
            $review = static function (array $query = []) use ($send, $checkPreview, $pdo, $unchangedFile): string {
                $before = (int) $pdo->query('SELECT total_changes()')->fetchColumn();
                [$status, $body] = $send('GET', $checkPreview, [], $query);
                test_assert_same(200, $status);
                test_assert_same($before, (int) $pdo->query('SELECT total_changes()')->fetchColumn());
                test_assert_same('Baseline public file', file_get_contents($unchangedFile));
                test_assert_true(!str_contains($body, 'method="post"') && !str_contains($body, 'Ready to publish'));
                return $body;
            };

            $issues = $review(['revision' => '99', 'body' => 'Unsaved text']);
            test_assert_true(str_contains($issues, '<details class="mb-4" open>'));
            test_assert_true(str_contains($issues, 'Saved revision 1.'));
            test_assert_true(str_contains($issues, 'href="' . $checkDraft . '#article-body">Edit the article body'));
            test_assert_true(str_contains($issues, '<code>index</code> is reserved'));
            test_assert_true(!str_contains($issues, 'Unsaved text') && !str_contains($issues, 'Review the conflicting page'));
            test_assert_true(str_contains($issues, 'Hosting files and live publication need a separate check.'));
            $real->blog()->saveDraft(1, 10, $checkArticle, ['title' => 'Draft to check', 'slug' => 'coast', 'body' => 'Saved article.'], 1, 1);
            $clear = $review();
            test_assert_true(str_contains($clear, 'Saved revision 2.') && str_contains($clear, 'No issues found in these checks.'));
            test_assert_true(str_contains($clear, '<details class="mb-4">') && !str_contains($clear, 'Review the conflicting page'));

            foreach (['/blog', '/blog/archive'] as $collisionPath) {
                $pdo->prepare('UPDATE website_pages SET slug = :slug WHERE id = :id')->execute(['slug' => $collisionPath, 'id' => $pageId]);
                $collision = $review();
                test_assert_true(str_contains($collision, '<code class="text-break">' . $collisionPath . '</code>'));
                test_assert_true(str_contains($collision, 'href="/services/10/builder/pages/' . $pageId . '">Review the conflicting page'));
                test_assert_true(!str_contains($collision, 'No issues found'));
            }

            $pdo->exec("UPDATE website_pages SET slug = '/%62log' WHERE id = " . $pageId);
            test_assert_true(str_contains($review(), 'A stored page address could not be checked.'));
            $pdo->exec('ALTER TABLE website_pages RENAME TO fixture_hidden_pages');
            try {
                $unconfirmed = $review();
                test_assert_true(str_contains($unconfirmed, 'Builder page addresses could not be checked.'));
                test_assert_true(!str_contains($unconfirmed, 'No issues found'));
            } finally {
                $pdo->exec('ALTER TABLE fixture_hidden_pages RENAME TO website_pages');
            }

            $auth->identity['customer_id'] = 2;
            test_assert_same(404, $send('GET', $path)[0]);
            test_assert_same(404, $send('GET', $indexPath)[0]);
            test_assert_same(404, $send('GET', $indexPath, [], ['topic' => $topic])[0]);
            test_assert_same(404, $send('POST', $path, $fields)[0]);
            test_assert_same(404, $send('GET', $preview)[0]);
            test_assert_same(404, $send('GET', $checkPreview)[0]);
            $auth->identity['customer_id'] = 1;
            $auth->identity['roles'] = [];
            test_assert_same(404, $send('GET', $path)[0]);
            $auth->identity = null;
            test_assert_same('/login', $send('GET', $path)[2]['Location']);
            test_assert_same('/login', $send('GET', $indexPath, [], ['topic' => $topic])[2]['Location']);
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
            $app->blog()->saveLayout(1, 10, 0, 'feature', false, 1);
            $app->blog()->saveLayout(1, 10, 1, 'feature', false, 1);
            test_assert_same(['layout' => 'reading', 'showDetails' => true, 'revision' => 0], $app->blog()->workspace(1, 11, includeLayout: true)['blogLayout']);
            test_assert_throws(fn () => $app->blog()->saveLayout(2, 10, 1, 'reading', true, 2), DomainException::class);
            test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 0, 'reading', true, 1), BlogConflict::class);
            $pdo->exec("CREATE TRIGGER fail_layout_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
            test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 1, 'reading', true, 1), RuntimeException::class);
            test_assert_same(1, (int) $pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'blog.layout_saved'")->fetchColumn());
            $pdo->exec('DROP TRIGGER fail_layout_audit');
            $app->blog()->saveLayout(1, 10, 1, 'reading', true, 1);
            test_assert_same(['feature', 'reading'], $pdo->query('SELECT layout FROM website_blog_layouts ORDER BY revision')->fetchAll(PDO::FETCH_COLUMN));
            $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_throws(fn () => $app->blog()->saveLayout(1, 10, 2, 'feature', false, 1), DomainException::class);
        } finally {
            unset($app, $pdo);
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
];
