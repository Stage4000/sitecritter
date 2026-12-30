<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderLinkReview;
use App\Services\ManagedPathRegistry;
use App\View\BuilderLinkRepair;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'Link repair opens only a known saved source within the visual editor bounds' => static function (): void {
        test_assert_same('#design-1-link-7', BuilderLinkRepair::fragment(7, 1, null));
        test_assert_same('#design-2-link-18-words-2', BuilderLinkRepair::fragment(18, 2, 2));
        test_assert_same('', BuilderLinkRepair::fragment(1, null, 1));
        test_assert_same('', BuilderLinkRepair::fragment(0, 1, 1));
        test_assert_same('', BuilderLinkRepair::fragment(9, 0, 1));
        test_assert_same('', BuilderLinkRepair::fragment(9, \App\Services\BuilderBlockStack::MAX_BLOCKS + 1, null));
        test_assert_same('', BuilderLinkRepair::fragment(7, 2, 0));
        test_assert_same('', BuilderLinkRepair::fragment(7, 2, \App\Services\BuilderInlineText::MAX_RUNS + 1));
    },

    'Builder link review refuses incomplete saved rendering records' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $builder = $fixture->application()->builder();
            test_assert_throws(
                static fn () => $builder->reviewSavedLinks(['service' => ['id' => 10], 'website' => ['theme' => []]], ''),
                RuntimeException::class,
                'Saved website rendering context is not available',
            );
            test_assert_throws(
                static fn () => $builder->reviewSavedLinks(['service' => ['id' => 0], 'website' => ['theme' => [], 'pages' => []]], ''),
                RuntimeException::class,
                'A saved service is required to review links',
            );
        } finally {
            $fixture->cleanup();
        }
    },
    'same-site links honor default ports encoded characters and stored Builder paths' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $review = new BuilderLinkReview($app->managedContentPaths());
            $long = '/' . str_repeat('a', 254);
            $pages = [
                ['id' => 1, 'title' => 'Home', 'slug' => '/', 'current_content_json' => '{}'],
                ['id' => 2, 'title' => 'Introduction', 'slug' => '/docs/-intro', 'current_content_json' => '{}'],
                ['id' => 3, 'title' => 'Long path', 'slug' => $long, 'current_content_json' => '{}'],
            ];
            $html = static fn (array $page): string => $page['id'] === 1
                ? '<a href="/docs/%2dintro/index.html#contact">Valid encoded address</a>'
                  . '<a href="https://example.test:443/missing?fixture_secret=not-shown">Missing same-site page</a>'
                  . '<a href="https://example.test:443/missing?fixture_secret=not-shown">Repeated same-site link</a>'
                  . '<a href="https://other.example.test/missing">Off-site link</a>'
                  . '<a href="/docs%2F-intro">Encoded separator</a>'
                : '<p id="contact">Saved section</p>';
            $report = $review->review(10, $pages, ['example.test'], '/old -> ' . $long, $html);
            test_assert_true($report['complete']);
            test_assert_same(3, $report['scanned_pages']);
            test_assert_same([], $report['errors']);
            test_assert_same([$long], array_column($report['redirects'], 'final'));
            test_assert_same(['/missing', '/docs%2F-intro'], array_column($report['issues'], 'destination'));
            test_assert_true(!str_contains(json_encode($report, JSON_THROW_ON_ERROR), 'fixture_secret'));
        } finally {
            unset($review, $app);
            $fixture->cleanup();
        }
    },

    'registered Builder link review reads the owner’s saved drafts without changing the website' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        $session = $_SESSION ?? null;
        try {
            $source = $fixture->application();
            $config = $source->config();
            $config['paths']['views'] = dirname(__DIR__, 2) . '/views';
            $config['name'] = 'Builder link review fixture';
            $auth = new class extends AuthService {
                public ?int $customerId = 1;

                public function __construct() {}

                public function user(): ?array
                {
                    return $this->customerId === null ? null : [
                        'id' => $this->customerId, 'customer_id' => $this->customerId,
                        'name' => 'Sample customer', 'roles' => ['customer'],
                    ];
                }
            };
            $registry = new class implements ManagedPathRegistry {
                public function rootsForService(int $serviceId, int $customerId): array
                {
                    return $serviceId === 10 && $customerId === 1 ? ['/blog'] : [];
                }
            };
            $app = new class($config, $source, $auth, $registry) extends Application {
                public function __construct(
                    array $config,
                    private readonly Application $source,
                    private readonly AuthService $fixtureAuth,
                    ManagedPathRegistry $registry
                ) {
                    parent::__construct($config, managedPathRegistry: $registry);
                }

                public function auth(): AuthService
                {
                    return $this->fixtureAuth;
                }

                public function db(): Database
                {
                    return $this->source->db();
                }
            };

            $source->builder()->publishWebsite(1, 10, null);
            $linkLabel = '<strong data-review-fixture="label">Missing page</strong>';
            $source->builder()->saveDraft(1, 10, $fixture->homePageId, [
                'title' => 'Saved draft title', 'slug' => '/', 'is_homepage' => '1',
                'hero_heading' => 'Review the saved draft', 'button_label' => $linkLabel,
                'button_url' => '/missing-review-target#section',
            ], null);
            $source->builder()->saveDraft(1, 10, $fixture->contactPageId, [
                'title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Contact',
                'button_label' => 'Former contact link', 'button_url' => '/former-contact',
            ], null);

            $publicSnapshot = static function () use ($fixture): array {
                $root = $fixture->root . '/published';
                $snapshot = [];
                $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
                foreach ($entries as $entry) {
                    $snapshot[substr($entry->getPathname(), strlen($root))] = $entry->isDir() ? 'directory' : hash_file('sha256', $entry->getPathname());
                }
                ksort($snapshot);
                return $snapshot;
            };
            $beforePublic = $publicSnapshot();
            test_assert_true($beforePublic !== [], 'The fixture must already have published content.');
            test_assert_true(!str_contains($fixture->publishedHtml(), 'missing-review-target'));

            $pdo = $source->db()->pdo();
            $beforeWrites = $pdo->query('SELECT total_changes()')->fetchColumn();
            $pdo->exec('PRAGMA query_only = ON');
            $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
            $post = static function (string $path, array $form = [], array $query = []) use ($app, $router): array {
                $_SESSION = ['_csrf_token' => 'synthetic-link-review-token'];
                $response = $router->dispatch(new Request('POST', $path, $query, $form, '', []), $app);
                $property = static fn (string $name): mixed => (new ReflectionProperty(Response::class, $name))->getValue($response);
                return [$property('status'), $property('headers'), $property('body'), $_SESSION['_flashes'] ?? []];
            };
            $path = '/services/10/builder';
            $csrf = ['_csrf' => 'synthetic-link-review-token'];
            $rules = "/former-contact -> /interim-contact\n/interim-contact -> /contact";

            $auth->customerId = null;
            [$status, $headers] = $post($path, $csrf);
            test_assert_same(302, $status);
            test_assert_same('/login', $headers['Location']);

            $auth->customerId = 2;
            [$status, $headers, $body, $foreignNotice] = $post($path, $csrf + ['redirects' => $rules]);
            test_assert_same(302, $status);
            test_assert_same('/services/10', $headers['Location']);
            test_assert_same('', $body);
            [, , , $missingNotice] = $post('/services/999/builder', $csrf);
            test_assert_same($missingNotice, $foreignNotice, 'Another customer should receive the same notice as for a missing website.');

            $auth->customerId = 1;
            [$status, $headers, $body] = $post($path, ['redirects' => $rules, '_csrf' => 'wrong-token'], $csrf);
            test_assert_same(302, $status);
            test_assert_same($path . '#link-review', $headers['Location']);
            test_assert_same('', $body);

            [$status, $headers, $body] = $post($path, $csrf + ['redirects' => $rules]);
            test_assert_same(200, $status);
            test_assert_same('private, no-store', $headers['Cache-Control']);
            test_assert_true(str_contains($body, 'Checked 2 saved pages.'));
            test_assert_true(str_contains($body, 'action="' . $path . '#link-review-results"'));
            test_assert_true(str_contains($body, 'form="link-review-form"'));
            test_assert_true(str_contains($body, 'Final destination <code>/contact</code> after 2 redirects.'));
            test_assert_true(str_contains($body, 'Link directly to /contact.'));
            test_assert_true(str_contains($body, 'Saved draft title'));
            test_assert_true(str_contains($body, '/missing-review-target#section'));
            test_assert_true(str_contains($body, 'href="' . $path . '/pages/' . $fixture->homePageId . '" aria-label="Edit page Saved draft title"'));
            test_assert_true(str_contains($body, e($linkLabel)));
            test_assert_true(!str_contains($body, $linkLabel), 'A saved link label should appear as text in the report.');

            $unsafeInput = '</textarea><strong data-review-fixture="input">';
            [$status, , $body] = $post($path, $csrf + ['redirects' => $unsafeInput]);
            test_assert_same(200, $status);
            test_assert_true(str_contains($body, e($unsafeInput)));
            test_assert_true(!str_contains($body, $unsafeInput));
            test_assert_true(str_contains($body, 'Enter two same-site page paths'));

            [$status, , $body] = $post($path, $csrf + ['redirects' => '/blog/old -> /contact']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($body, 'conflict with managed content'));
            test_assert_true(!str_contains($body, '>Redirect preview</h4>'));

            $invalidMaps = [
                '/contact/ -> /' => 'starting address is already used',
                "/duplicate/ -> /contact\n/duplicate -> /" => 'more than one redirect',
                "/first -> /second\n/second -> /first" => 'redirects form a loop',
                "/one -> /two\n/two -> /three\n/three -> /four\n/four -> /five\n/five -> /six\n/six -> /contact" => 'longer than five redirects',
                '/external -> //other.example.test/path' => 'Enter two same-site page paths',
                '/old -> /gone' => 'does not end at a saved Builder page',
            ];
            foreach ($invalidMaps as $invalidMap => $notice) {
                [$status, , $body] = $post($path, $csrf + ['redirects' => $invalidMap]);
                test_assert_same(200, $status);
                test_assert_true(str_contains($body, $notice));
                test_assert_true(!str_contains($body, '>Redirect preview</h4>'));
            }

            [$status, , $body] = $post($path, $csrf + ['redirects' => '/missing-review-target -> /contact']);
            test_assert_same(200, $status);
            test_assert_true(str_contains($body, 'The proposed destination has no matching section.'));
            test_assert_true(str_contains($body, 'Choose an existing section at /contact or link to the whole page.'));

            // Render a Store advisory through the actual Builder overview. The
            // Store fixture separately proves the real state transition and block index.
            $viewContext = $app->builder()->websiteForCustomerService(1, 10);
            $revision = (int) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id=' . $fixture->homePageId)->fetchColumn();
            test_assert_true($revision > 0);
            $viewContext['link_review'] = [
                'errors' => [], 'redirects' => [], 'scanned_pages' => 1, 'complete' => true,
                'issues' => [[
                    'page_id' => $fixture->homePageId, 'page_title' => 'Saved draft title', 'path' => '/',
                    'label' => 'Buy the bowl', 'destination' => 'https://panel.example.invalid/store/' . str_repeat('a', 32) . '/products/100',
                    'reason' => \App\Services\BuilderStoreLinkReview::REMOVED, 'repair' => 'Choose another Store destination.',
                    'block' => 1,
                ]],
            ];
            $storeHtml = $app->view()->render('customer/builder-index', $viewContext);
            test_assert_true(str_contains($storeHtml, 'Store advisory · Does not block publishing.'));
            test_assert_true(str_contains($storeHtml, 'href="' . $path . '/pages/' . $fixture->homePageId . '#design-1-link-' . $revision
                . '" aria-label="Edit block 1 Saved draft title"'));
            test_assert_true(str_contains($storeHtml, 'This product is not in the published Store catalog.'));
            test_assert_same($beforeWrites, $pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same($beforePublic, $publicSnapshot(), 'Review must leave the published tree intact.');
        } finally {
            $_SESSION = $session;
            unset($post, $router, $app, $pdo, $source);
            gc_collect_cycles();
            $fixture->cleanup();
        }
    },
];
