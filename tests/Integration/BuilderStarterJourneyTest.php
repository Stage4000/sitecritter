<?php

declare(strict_types=1);

use App\Application;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Request;
use App\Services\BuilderPageDesigns;
use App\Services\BuilderRedirectPublication;

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

// Each design gets a fresh database. Never run a worker or connect to a provisioned website.
$dsn = getenv('MIGRATION_TEST_DSN');
if (PHP_SAPI !== 'cli' || getenv('MIGRATION_TEST_ALLOW_CREATE') !== '1' || !is_string($dsn)
    || !preg_match('~\Amysql:(?:host=127\.0\.0\.1;port=[1-9][0-9]{0,4}|unix_socket=/[^;\x00-\x1f]+);charset=utf8mb4\z~D', $dsn)) {
    fwrite(STDERR, "Explicit disposable local MariaDB configuration is required.\n");
    exit(1);
}
$root = dirname(__DIR__, 2);
$router = (static fn () => require dirname(__DIR__, 2) . '/bootstrap/app.php')()->router();
$user = (string) getenv('MIGRATION_TEST_USER');
$password = (string) getenv('MIGRATION_TEST_PASSWORD');
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
$server = new PDO($dsn, $user, $password, $options);
$directory = BuilderPageDesigns::directory();

$preferences = [
    'surf' => 'Bring a friend',
    'bakery' => 'Sunday', 'pilates' => 'Morning flow', 'gardens' => 'Planting plan',
    'portraits' => 'Room to roam', 'stoneware' => 'Loop jug', 'courtyard' => 'Private appointment',
    'residency' => 'Writing', 'rooms' => 'The canopy suite', 'office-hours' => 'The long middle',
];
foreach (['flowers', 'vinyl', ...array_keys($preferences)] as $design) {
    $database = 'sc_starter_' . bin2hex(random_bytes(8));
    $server->exec("CREATE DATABASE `$database`");
    $scratch = sys_get_temp_dir() . '/' . $database;
    $createdScratch = false;
    try {
        // Isolate network admission counters as well as the data for each new tenant.
        $createdScratch = mkdir($scratch, 0700);
        test_assert_true($createdScratch, 'Expected a fresh private starter directory.');
        $app = new Application([
            'name' => 'SiteCritter', 'url' => 'https://platform.example.test',
            'paths' => [
                'root' => $root, 'views' => $root . '/views',
                'storage' => $scratch,
                'uploads' => $scratch . '/uploads',
                'sites' => $scratch . '/sites',
            ],
            'db' => ['dsn' => $dsn . ';dbname=' . $database, 'user' => $user, 'pass' => $password, 'options' => $options],
            'builder' => ['release_bindings' => [1 => [
                'website_id' => 1, 'customer_id' => 1, 'origin' => 'https://site.customer-1.invalid',
            ]]],
            'dns' => ['authoritative_mode' => 'disabled'],
            'notifications' => ['email_transport' => 'log'],
        ], new Tests\Support\BuilderOfferRuntime());
        $db = $app->db()->pdo();
        foreach (glob($root . '/migrations/*.sql') ?: [] as $migration) {
            $db->exec((string) file_get_contents($migration));
        }
        $db->exec("INSERT INTO roles(id,name) VALUES(1,'admin'),(2,'customer');
            INSERT INTO users(id,customer_id,name,email,password_hash,is_active,created_at,updated_at)
                VALUES(1,NULL,'Owner','owner@example.invalid','fixture',1,NOW(),NOW());
            INSERT INTO user_roles(user_id,role_id,created_at) VALUES(1,1,NOW());
            UPDATE platform_owner SET user_id=1,bound_at=NOW() WHERE singleton=1");

        $token = ['_csrf' => 'starter-journey'];
        $session = static function (?int $actor) use (&$app): void {
            $app->auth()->logout();
            $_SESSION = ['_csrf_token' => 'starter-journey'];
            if ($actor !== null) {
                $_SESSION['auth_user_id'] = $actor;
            }
        };
        $visit = static function (string $url, ?array $body = null, int $expected = 200) use ($router, &$app): array {
            $method = $body === null ? 'GET' : 'POST';
            $path = (string) parse_url($url, PHP_URL_PATH);
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $_SERVER['REQUEST_URI'] = $url;
            $request = new Request($method, $path, $query, $body ?? [], '', ['REMOTE_ADDR' => '192.0.2.70']);
            $response = builder_draft_response($router->dispatch($request, $app));
            test_assert_same($expected, $response['status'], "$method $path");
            return $response;
        };

        $session(1);
        $app->catalog()->createProductWithPlan([
            'product_name' => 'Studio web', 'plan_name' => 'Studio plan', 'description' => 'An editable website',
            'storage_gb' => 1, 'email_accounts' => 0, 'service_type' => 'website_hosting', 'price_monthly' => '0.00',
            'free_website_signup' => '1', 'builder_enabled' => '1',
        ], 1);
        $session(null);
        $visit('/');
        $visit('/register');
        $signup = $visit('/register', $token + [
            'company_name' => 'Fern Studio', 'full_name' => 'Studio User', 'email' => 'studio@example.invalid',
            'password' => bin2hex(random_bytes(16)),
        ], 302);
        test_assert_same('/catalog', $signup['headers']['Location']);
        test_assert_same(2, (int) $app->auth()->user()['id']);
        test_assert_true(!str_contains($visit('/catalog')['body'], 'action="/orders/free-website"'));

        $session(1);
        $visit('/admin/customers/1/free-website-enrollment', $token + ['plan_id' => '1'], 303);
        $session(2);
        test_assert_true(str_contains($visit('/catalog')['body'], 'action="/orders/free-website"'));
        $order = $visit('/orders/free-website', $token + ['plan_id' => '1'], 303);
        test_assert_same('/services/1#website', $order['headers']['Location']);
        test_assert_same('queued', $db->query('SELECT status FROM services WHERE id=1')->fetchColumn());

        // Fixture boundary. Supply the records normally produced by provisioning.
        $db->exec("UPDATE services SET status='active' WHERE id=1;
            INSERT INTO websites (id,service_id,name,site_path,publish_status,theme_json,builder_enrolled,created_at,updated_at)
                VALUES(1,1,'Fern Studio','/synthetic-not-served','draft','{}',1,NOW(),NOW());
            INSERT INTO domains(id,customer_id,service_id,domain_name,is_primary,status,created_at,updated_at)
                VALUES(1,1,1,'site.customer-1.invalid',1,'dns_ready',NOW(),NOW())");
        // Existing enrolled sites remain usable after intake stops. Do not
        // carry the synthetic setup capability into authoring or publication.
        $app = new Application($app->config());
        test_assert_same(false, $app->hostingRuntime()->capabilities()->supports('provision'));
        test_assert_same([], $app->catalog()->listPlans(1));
        test_assert_true(!str_contains($visit('/catalog')['body'], 'action="/orders/free-website"'));

        $base = '/services/1/builder';
        test_assert_true(str_contains($visit('/dashboard')['body'], '/services/1'));
        test_assert_true(str_contains($visit('/services/1')['body'], 'href="' . $base . '"'));
        test_assert_true(str_contains($visit($base)['body'], 'data-page-design="' . $design . '"'));
        $create = $base . '/pages/create?design=' . $design;
        $blocks = $app->builder()->createPageDraftForCustomerService(1, 1, null, $design)['block_stack'];
        test_assert_same(5, count($blocks));
        foreach ([$create . '&design_preview=1', $create] as $url) {
            test_assert_true(str_contains($visit($url)['body'], $blocks[0]['heading']));
        }
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());

        $blocks[0]['heading'] = 'Fern Studio presents ' . $directory[$design]['title'];
        $created = $visit($base . '/pages', $token + [
            'title' => $directory[$design]['title'], 'slug' => '/', 'is_homepage' => '1',
            'accent_color' => $directory[$design]['accent'], 'content_mode' => 'blocks',
            'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
        ], 302);
        $page = $base . '/pages/1';
        test_assert_same($page, $created['headers']['Location']);
        test_assert_true(str_contains($visit($page . '/preview')['body'], $blocks[0]['heading']));
        if ($design === 'surf') {
            // Use the identity supplied by the signed-in Builder, including after new intake stops.
            $desk = $visit($base)['body'];
            test_assert_true(str_contains($desk, 'Review prices'));
            test_assert_same(1, preg_match('~name="identity" value="(2:1:1:1)"~', $desk, $identity));
            $prices = $token + ['identity' => $identity[1], 'review' => 'prices'];
            $response = $visit($base . '/find', $prices);
            test_assert_true(str_contains($response['headers']['Cache-Control'], 'no-store'));
            test_assert_true(str_contains($response['body'], 'Group lesson'));
            test_assert_true(str_contains($response['body'], 'per surfer'));
            test_assert_true(str_contains($response['body'], '<bdi>$60</bdi>'));
            test_assert_true(str_contains($response['body'], $page . '#design-2-find-1-plans.0.price-0-3'));
            $other = $visit($base . '/find', ['identity' => '2:1:1:2'] + $prices, 404);
            test_assert_true(!str_contains($other['body'], 'Group lesson'));
            $session(1);
            $admin = $visit($base . '/find', $prices, 403);
            test_assert_true(!str_contains($admin['body'], 'Group lesson'));
            $session(2);
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
        }
        if ($design === 'flowers') {
            // Cross the real router with the links rendered inside the canvas.
            // Intake is still held. Existing sites retain everyday content access.
            $editor = $visit($page)['body'];
            test_assert_same(1, preg_match('~<details[^>]* data-website-tools>(.*?)</details>~s', $editor, $tools));
            preg_match_all('~<a href="([^"]+)" target="_blank" rel="noopener"~', $tools[1], $destinations);
            test_assert_same([
                '/services/1/forms', '/services/1/articles', '/services/1/store/products',
                '/services/1/forum', '/services/1/paid-access',
            ], $destinations[1]);
            $hub = $visit('/services/1')['body'];
            test_assert_true(str_contains($hub, 'id="site-content-hub-heading"'));
            foreach ($destinations[1] as $destination) {
                $workspace = $visit($destination)['body'];
                test_assert_true(str_contains($workspace, 'href="/services/1#site-content-hub-heading"'), $destination);
            }
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
        }
        $publication = new BuilderRedirectPublication($app);
        $review = $visit($base . '/releases')['body'];
        // Only the hero was edited. The example facts, pricing or reply remain.
        // Keep this advice specific to the first review and out of visitor HTML.
        $reminder = 'Check the listing examples.';
        test_assert_same($design === 'courtyard', str_contains($review, $reminder));
        test_assert_same(1, substr_count($review, 'class="release-starter-review"'), $design);
        test_assert_true(str_contains($review, 'href="' . $page . '#design-1-samples-'));
        test_assert_same(null, $publication->selected(1, 1));
        test_assert_same(1, preg_match('/name="candidate" value="([a-f0-9]{64})"/', $review, $candidate));
        $visit($base . '/releases', $token + [
            'revision' => (string) $publication->context(1, 1)['redirect_state']['revision'],
            'candidate' => $candidate[1], 'action' => 'publish', 'confirm' => '1',
        ]);
        $release = $publication->selected(1, 1);
        test_assert_true(!str_contains($visit($base . '/releases')['body'], $reminder));

        $session(null);
        $delivery = new CheckedBuilderReleaseHttp($publication);
        $read = static function (string $path) use ($delivery): string {
            $result = builder_draft_response($delivery->respond(1, 1, 'site.customer-1.invalid', 'GET', $path));
            test_assert_same(200, $result['status']);
            return $result['body'];
        };
        $html = $read('/');
        test_assert_true($html === $release['files']['index.html']);
        test_assert_true(!str_contains($html, $reminder));
        test_assert_true(!str_contains($html, 'release-starter-review'));
        test_assert_true(str_contains($html, $blocks[0]['heading']));
        $photos = 0;
        foreach ($release['files'] as $path => $bytes) {
            if (str_starts_with($path, 'media/')) {
                test_assert_true(str_contains($html, $path));
                test_assert_true($bytes === $read('/' . $path));
                ++$photos;
            }
        }
        test_assert_same(2, $photos);
        test_assert_true(str_contains($html, 'https://platform.example.test/forms/submit/1/1'));
        $request = [
            'name' => 'Example Visitor', 'email' => 'reader@example.invalid', 'message' => 'Could we arrange a visit?',
            'form_attempt' => bin2hex(random_bytes(16)), 'contact_extra' => '',
        ];
        if (isset($preferences[$design])) {
            // A receipt from a form without this question must not be accepted
            // as if its visitor saw the current set of options.
            if ($design === 'surf') {
                $visit('/forms/submit/1/1', $request, 409);
                test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            }
            // Submit the version from the delivered page, just as a visitor's browser does.
            test_assert_same(1, preg_match('/name="choice_version" value="([a-f0-9]{64})"/', $html, $version));
            test_assert_true(str_contains($html, $preferences[$design]));
            $request['choice_version'] = $version[1];
            $request['choice_answer'] = '1';
        }
        $visit('/forms/submit/1/1', $request);
        $visit('/forms/submit/1/1', $request);
        test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());

        $session(2);
        $dashboard = $visit('/dashboard')['body'];
        test_assert_true(str_contains($dashboard, 'href="/services/1/forms?review=needs"'));
        test_assert_true(str_contains($dashboard, '1 message'));
        foreach (['Example Visitor', 'reader@example.invalid', 'Could we arrange a visit?'] as $private) {
            test_assert_true(!str_contains($dashboard, $private));
        }
        test_assert_true(str_contains($visit('/services/1/forms?review=needs')['body'], 'Example Visitor'));
        test_assert_true(str_contains($visit('/services/1/forms')['body'], 'Example Visitor'));
        $message = '/services/1/forms/1';
        $detail = $visit($message)['body'];
        if (isset($preferences[$design])) {
            test_assert_true(str_contains($detail, $blocks[4]['choice']['label']));
            test_assert_true(str_contains($detail, $preferences[$design]));
        }
        test_assert_same(1, preg_match('/name="revision" value="([0-9]+)"/', $detail, $revision));
        $visit($message . '/review-status', $token + ['action' => 'reviewed', 'revision' => $revision[1]], 302);
        test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_form_submissions WHERE inbox_reviewed_at IS NOT NULL')->fetchColumn());
        test_assert_true(!str_contains($visit('/dashboard')['body'], 'data-work-queues'));
        test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
        if ($design === 'flowers') {
            // A florist hosts a supper. Add two café pages to an established
            // mixed-industry site without replacing its published homepage.
            App\Installer\BuilderStarterLibrary::install($app);
            $ids = $db->query("SELECT p.slug, p.id FROM template_pages p INNER JOIN templates t ON t.id=p.template_id
                WHERE t.name = 'Restaurant and Cafe Launch'")->fetchAll(PDO::FETCH_KEY_PAIR);
            $menu = (int) $ids['/menu'];
            $table = (int) $ids['/reservations'];
            $template = (int) $db->query("SELECT id FROM templates WHERE name='Restaurant and Cafe Launch'")->fetchColumn();
            $choose = $base . '/templates/' . $template . '/add';
            test_assert_true(str_contains($visit($base)['body'], $choose));
            $value = static function (string $document, string $name): string {
                test_assert_same(1, preg_match('/name="' . preg_quote($name, '/') . '" value="([a-f0-9]{64})"/', $document, $result));
                return $result[1];
            };
            $proposal = $token + [
                'design_version' => $value($visit($choose)['body'], 'design_version'),
                "take_$menu" => '1', "title_$menu" => 'Garden supper', "slug_$menu" => '/supper',
                "title_$table" => 'Join us', "slug_$table" => '/join-us',
            ];
            $partial = $visit($choose, $proposal + ['action' => 'review'])['body'];
            test_assert_true(str_contains($partial, '2 buttons need a destination'));
            $complete = $visit($choose, $proposal + [
                'action' => 'include:' . $table, 'version' => $value($partial, 'version'),
                "revise_headline_$menu" => 'Dinner in the flower studio',
                "revise_intro_$menu" => "An evening of flowers.\nA changing menu.",
            ])['body'];
            test_assert_true(str_contains($complete, 'Add 2 drafts and edit'));
            test_assert_true(!str_contains($complete, '2 buttons need a destination'));
            $add = $proposal + [
                'action' => 'add', 'version' => $value($complete, 'version'), "take_$table" => '1',
                "headline_$menu" => 'Dinner in the flower studio',
                "intro_$menu" => "An evening of flowers.\r\nA changing menu.",
            ];
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            $session(1);
            $visit($choose, $add, 404);
            $session(2);
            $visit($choose, array_replace($add, ["intro_$menu" => 'Changed after review']), 409);
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            $saved = $visit($choose, $add, 302);
            test_assert_same($base . '/pages/2#design', $saved['headers']['Location']);
            $visit($choose, $add, 409);
            test_assert_same(3, (int) $db->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            test_assert_same($release['id'], $publication->selected(1, 1)['id']);
            test_assert_true($read('/') === $html);
            $review = $visit($base . '/releases')['body'];
            $visit($base . '/releases', $token + [
                'revision' => (string) $publication->context(1, 1)['redirect_state']['revision'],
                'candidate' => $value($review, 'candidate'), 'action' => 'publish', 'confirm' => '1',
            ]);
            test_assert_true($publication->selected(1, 1)['id'] !== $release['id']);
            $supper = $read('/supper/');
            test_assert_true(str_contains($supper, 'Dinner in the flower studio'));
            test_assert_true(str_contains($supper, 'An evening of flowers.'));
            test_assert_true(!str_contains($supper, '/reservations'));
            test_assert_same(2, substr_count($supper, 'href="/join-us"'));
            test_assert_true(str_contains($read('/join-us/'), '/forms/submit/1/3'));
            test_assert_true(str_contains($read('/'), 'href="/supper/"'));
            $visit($base . '/releases', $token + [
                'revision' => (string) $publication->context(1, 1)['redirect_state']['revision'],
                'release' => $release['id'], 'action' => 'rollback', 'confirm' => '1',
            ]);
            test_assert_same($release['id'], $publication->selected(1, 1)['id']);
            test_assert_true($read('/') === $html);
            foreach (['/supper/', '/join-us/'] as $path) {
                test_assert_same(404, builder_draft_response($delivery->respond(1, 1, 'site.customer-1.invalid', 'GET', $path))['status']);
            }
            test_assert_true(str_contains($visit($base . '/pages/2/preview')['body'], 'Dinner in the flower studio'));
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_form_submissions WHERE inbox_reviewed_at IS NOT NULL')->fetchColumn());
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
            echo "[PASS] Review, edit and add supper pages to the florist, then publish and restore its previous release\n";
        }

        if ($design === 'courtyard') {
            // Reuse the published listing as a second, independent viewing page.
            // Keep the first page, inquiry, media and last release intact throughout.
            $savedRevision = (string) $db->query('SELECT current_revision_id FROM website_pages WHERE id = 1')->fetchColumn();
            $copyUrl = $base . '/pages/create?copy_page_id=1&copy_revision=' . $savedRevision;
            test_assert_true(str_contains($visit($page)['body'], e($copyUrl) . '#builder-copy'));
            $copyForm = $visit($copyUrl);
            test_assert_same('private, no-store', $copyForm['headers']['Cache-Control']);
            test_assert_same(1, preg_match('/name="block_stack_json"[^>]+value="([^"]+)"/', $copyForm['body'], $match));
            $copied = json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR);
            test_assert_same($blocks[0]['heading'], $copied[0]['heading']);
            $copied[0]['heading'] = 'Evening viewing appointments';
            $input = $token + [
                'title' => 'Private appointments', 'slug' => '/', 'content_mode' => 'blocks', 'hide_from_navigation' => '1',
                'exclude_from_search' => '1', 'share_card' => 'text', 'accent_color' => $directory[$design]['accent'],
                'block_stack_json' => json_encode($copied, JSON_THROW_ON_ERROR),
            ];
            $retry = $visit($base . '/pages', $input, 422);
            test_assert_true(str_contains($retry['body'], 'data-retry-address="/home-2"'));
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_pages')->fetchColumn());
            $input['slug'] = '/evening';
            $next = $visit($base . '/pages', $input, 302);
            test_assert_same($base . '/pages/2', $next['headers']['Location']);
            test_assert_true(str_contains($visit($next['headers']['Location'] . '/preview')['body'], $copied[0]['heading']));
            test_assert_same($release['id'], $publication->selected(1, 1)['id']);
            test_assert_true($read('/') === $html);
            $review = $visit($base . '/releases')['body'];
            test_assert_same(1, preg_match('/name="candidate" value="([a-f0-9]{64})"/', $review, $candidate));
            $visit($base . '/releases', $token + [
                'revision' => (string) $publication->context(1, 1)['redirect_state']['revision'],
                'candidate' => $candidate[1], 'action' => 'publish', 'confirm' => '1',
            ]);
            $second = $publication->selected(1, 1);
            test_assert_true($second['id'] !== $release['id']);
            $session(null);
            $viewing = $read('/evening/');
            test_assert_true(str_contains($viewing, $copied[0]['heading']));
            test_assert_true(str_contains($viewing, 'name="robots" content="noindex"'));
            test_assert_true(str_contains($viewing, '/forms/submit/1/2'));
            test_assert_true(!str_contains($read('/'), '/evening'));
            test_assert_true(!str_contains($read('/sitemap.xml'), '/evening'));
            $media = static fn (array $files): array => array_filter($files,
                static fn (string $name): bool => str_starts_with($name, 'media/'), ARRAY_FILTER_USE_KEY);
            test_assert_true($media($release['files']) === $media($second['files']));
            $session(2);
            $visit($base . '/releases', $token + [
                'revision' => (string) $publication->context(1, 1)['redirect_state']['revision'],
                'release' => $release['id'], 'action' => 'rollback', 'confirm' => '1',
            ]);
            test_assert_same($release['id'], $publication->selected(1, 1)['id']);
            test_assert_true($read('/') === $html);
            test_assert_same(404, builder_draft_response($delivery->respond(1, 1, 'site.customer-1.invalid', 'GET', '/evening/'))['status']);
            test_assert_same($savedRevision, (string) $db->query('SELECT current_revision_id FROM website_pages WHERE id = 1')->fetchColumn());
            test_assert_true(str_contains($visit($base . '/pages/2/preview')['body'], $copied[0]['heading']));
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn());
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
            echo "[PASS] Reuse saved Courtyard page through address conflict, independent form, checked release and rollback\n";
        }
        echo "[PASS] $design from signup through publication, exact media, retry and inbox review\n";
    } finally {
        $server->exec("DROP DATABASE `$database`");
        if ($createdScratch && is_dir($scratch) && !is_link($scratch)) {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($entries as $entry) {
                if ($entry->isLink() || !$entry->isDir()) {
                    unlink($entry->getPathname());
                } else {
                    rmdir($entry->getPathname());
                }
            }
            rmdir($scratch);
        }
    }
}
