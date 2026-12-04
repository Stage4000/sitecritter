<?php
declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderContentExport;
use App\Services\CustomerSupportGrants;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

/** Only SQLite's role aggregation is adapted; identity is refreshed from real rows. */
final class ContentExportTestApplication extends Application
{
    public bool $supportContext = false;
    public int $refreshes = 0;
    public function auth(): AuthService
    {
        return new class($this) extends AuthService {
            public function __construct(private readonly ContentExportTestApplication $fixture) {}
            public function user(): ?array { return ['id' => 1, 'customer_id' => 1, 'roles' => ['customer'], 'is_active' => 1]; }
            public function inCustomerSupport(): bool { return $this->fixture->supportContext; }
            public function refreshRealUser(): ?array
            {
                $this->fixture->refreshes++;
                $query = $this->fixture->db()->pdo()->prepare('SELECT * FROM users WHERE id = ?');
                $query->execute([$_SESSION['auth_user_id'] ?? 0]);
                $user = $query->fetch(PDO::FETCH_ASSOC);
                if (!is_array($user) || !(bool) $user['is_active']) { return null; }
                $roles = $this->fixture->db()->pdo()->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ?');
                $roles->execute([$user['id']]);
                $user['roles'] = $roles->fetchAll(PDO::FETCH_COLUMN);
                return $user;
            }
        };
    }
}

function content_export_fixture(callable $test): void
{
    $previous = $_SESSION ?? [];
    $_SESSION = ['auth_user_id' => 1, 'unrelated-tab' => 'retained'];
    $fixture = new BuilderPublicationFixture();
    try {
        $app = new ContentExportTestApplication($fixture->app->config());
        // Consume the literal production registration, without loading .env or
        // substituting a direct controller call for real Request/Router dispatch.
        $bootstrap = file_get_contents(dirname(__DIR__, 2) . '/bootstrap/app.php');
        $pattern = <<<'REGEX'
~^\$app->router\(\)->get\('([^']*/content-export)', \[([A-Za-z\\]+)::class, '([^']+)'\]\);$~m
REGEX;
        test_assert_same(1, preg_match($pattern, $bootstrap, $route));
        $app->router()->get($route[1], [$route[2], $route[3]]);
        $send = static function (string $path = '/services/10/builder/content-export', string $method = 'GET') use ($app): array {
            $response = $app->router()->dispatch(new Request($method, $path, [], [], '', []), $app);
            $value = static fn (string $key): mixed => (new ReflectionProperty(Response::class, $key))->getValue($response);
            return ['status' => $value('status'), 'body' => $value('body'), 'headers' => $value('headers')];
        };
        $set = static function (string $raw) use ($app, $fixture): void {
            $query = $app->db()->pdo()->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = (SELECT current_revision_id FROM website_pages WHERE id = ?)');
            $query->execute([$raw, $fixture->source->homePageId]);
        };
        $test($app, $fixture, $send, $set);
    } finally { $fixture->cleanup(); $_SESSION = $previous; }
}

return [
    'Builder content download accepts stored Unicode JSON expanded beyond the editor request budget' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send, $set): void {
            $raw = json_encode(array_fill(0, 15, ['type' => 'content', 'heading' => 'Saved multilingual copy',
                'body' => str_repeat('界', 5000)]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $submission = (new \App\Services\BuilderPageSubmission())->read([
                'title' => 'Multilingual page', 'slug' => '/', 'content_mode' => 'blocks', 'block_stack_json' => $raw,
            ]);
            test_assert_same([], $submission['errors']);
            $blocks = \App\Services\BuilderBlockStack::parse($raw, [], 'https://platform.example.test');
            $stored = json_encode(['version' => 2, 'sections' => $blocks], JSON_THROW_ON_ERROR);
            test_assert_true(strlen($stored) > \App\Services\BuilderPageSubmission::MAX_BYTES);
            test_assert_true(strlen($stored) < BuilderContentExport::MAX_BYTES);
            $set($stored);
            $db = $app->db()->pdo();
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only = ON');
            $response = $send();
            test_assert_same(200, $response['status']);
            $download = json_decode($response['body'], true, 64, JSON_THROW_ON_ERROR);
            test_assert_same($blocks, $download['pages'][0]['content']['sections']);
            test_assert_same($before, $db->query('SELECT total_changes()')->fetchColumn());
        });
    },

    'Builder content download preserves multibyte metadata accepted by authoring and storage' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send): void {
            $name = str_repeat('界', 255);
            $title = str_repeat('頁', 255);
            $seo = str_repeat('🌱', 255);
            $description = str_repeat('説明', 3000);
            test_assert_same([], (new \App\Services\BuilderSettingsSubmission())->read(['website_name' => $name])['errors']);
            test_assert_same([], (new \App\Services\BuilderPageSubmission())->read([
                'title' => $title, 'slug' => '/', 'seo_title' => $seo, 'seo_description' => $description,
            ])['errors']);
            $db = $app->db()->pdo();
            $db->prepare('UPDATE websites SET name = ?')->execute([$name]);
            $db->prepare('UPDATE website_pages SET title = ?, seo_title = ?, seo_description = ? WHERE id = ?')
                ->execute([$title, $seo, $description, $fixture->source->homePageId]);
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $db->exec('PRAGMA query_only = ON');
            $response = $send();
            test_assert_same(200, $response['status']);
            $download = json_decode($response['body'], true, 64, JSON_THROW_ON_ERROR);
            test_assert_same($name, $download['website']['name']);
            test_assert_same($title, $download['pages'][0]['title']);
            test_assert_same($seo, $download['pages'][0]['seo_title']);
            test_assert_same($description, $download['pages'][0]['seo_description']);
            test_assert_same($before, $db->query('SELECT total_changes()')->fetchColumn());
        });
    },

    'Builder content download exports current protected authored values and declares exclusions without changing publication' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send, $set): void {
            $db = $app->db()->pdo();
            $fixture->publish();
            $schema = ['version' => 2, 'theme' => (object) ['empty' => (object) [], 'list' => [], 'ratio' => 2.0],
                'sections' => [
                    ['type' => 'cards', 'heading' => 'Current draft — café', 'style' => ['tone' => 'dark'], 'items' => [['title' => 'Saved card', 'body' => 'Owned private text', 'image' => '/uploads/sites/10/card.png', 'link' => ['label' => 'Read', 'url' => '/draft']]]],
                    ['type' => 'process', 'steps' => [['title' => 'Prepare', 'body' => 'Draft process']]],
                    ['type' => 'testimonials', 'quotes' => [['quote' => 'Authored quotation', 'name' => 'Owned identity']]],
                ], 'page_access' => ['mode' => 'members', 'offer_id' => 8801, 'offer_revision' => 44, 'visitor_copy' => 'POLICY-CANARY'],
                'provider_settings' => ['secret' => 'OPERATIONAL-CANARY']];
            $set(json_encode($schema, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
            $db->exec("UPDATE websites SET theme_json = '{\"accent\":\"#abc\",\"footer_text\":\" Current footer \",\"provider_secret\":\"THEME-SECRET\",\"support_component\":\"SUPPORT-SECRET\"}'");
            $before = $db->query('SELECT total_changes()')->fetchColumn();
            $files = [];
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture->source->root . '/published', FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) { if ($file->isFile()) { $files[$file->getPathname()] = hash_file('sha256', $file->getPathname()); } }
            $db->exec('PRAGMA query_only = ON');
            $response = $send();
            test_assert_same(200, $response['status']);
            test_assert_same('application/json; charset=utf-8', $response['headers']['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-builder-content.json"', $response['headers']['Content-Disposition']);
            test_assert_same('private, no-store', $response['headers']['Cache-Control']);
            test_assert_same('nosniff', $response['headers']['X-Content-Type-Options']);
            $download = json_decode($response['body'], false, 64, JSON_THROW_ON_ERROR);
            test_assert_same(['format', 'version', 'access_rules_included', 'exclusions', 'website', 'pages'], array_keys((array) $download));
            test_assert_same(false, $download->access_rules_included);
            test_assert_true(in_array('Access rules', $download->exclusions, true));
            test_assert_same(['name', 'theme'], array_keys((array) $download->website));
            test_assert_same('#abc', $download->website->theme->accent);
            test_assert_same('Current footer', $download->website->theme->footer_text);
            test_assert_count(2, $download->pages);
            $content = $download->pages[0]->content;
            unset($schema['page_access'], $schema['provider_settings']);
            test_assert_same(json_encode($schema, JSON_PRESERVE_ZERO_FRACTION), json_encode($content, JSON_PRESERVE_ZERO_FRACTION));
            test_assert_same(2.0, $content->theme->ratio);
            test_assert_true($content->theme->empty instanceof stdClass);
            test_assert_same([], $content->theme->list);
            foreach (['POLICY-CANARY', 'OPERATIONAL-CANARY', 'THEME-SECRET', 'SUPPORT-SECRET', 'offer_id', 'revision_id', 'customer_id', 'service_id', 'website_id'] as $secret) {
                test_assert_true(!str_contains($response['body'], $secret), 'Excluded data: ' . $secret);
            }
            test_assert_same($before, $db->query('SELECT total_changes()')->fetchColumn());
            foreach ($files as $path => $hash) { test_assert_same($hash, hash_file('sha256', $path)); }
            test_assert_same('retained', $_SESSION['unrelated-tab']);
        });
    },

    'Builder content export keeps legacy absent version and faithful JSON scalar and container types' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send, $set): void {
            foreach (['{"sections":[],"theme":{}}', '{"version":1,"sections":[{"type":"content","data":{"float":2.0,"empty":{},"list":[],"text":"900719925474099312345 and \"42\"","small":0.00001,"large":1e20,"zero":-0.0}}]}'] as $raw) {
                $set($raw);
                $response = $send();
                test_assert_same(200, $response['status']);
                $source = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
                $actual = json_decode($response['body'], false, 64, JSON_THROW_ON_ERROR)->pages[0]->content;
                test_assert_same(json_encode($source, JSON_PRESERVE_ZERO_FRACTION), json_encode($actual, JSON_PRESERVE_ZERO_FRACTION));
            }
        });
    },

    'Builder content download refuses malformed, lossy numeric and oversized current schemas without partial JSON' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send, $set): void {
            foreach ([null, '', '{', '[]', '{"version":2.0,"sections":[]}', '{"version":3,"sections":[]}', '{"sections":{}}',
                '{"sections":[],"theme":{"integer":9223372036854775808}}', '{"sections":[],"theme":{"integer":100000000000000000000}}',
                '{"sections":[],"theme":{"decimal":0.123456789012345678901}}', '{"sections":[],"theme":{"tiny":1e-999}}',
                '{"sections":[],"theme":{"huge":1e999}}', '{"sections":[],"theme":{"bad":"' . "\xff" . '"}}',
                '{"sections":[{"body":"' . str_repeat('x', BuilderContentExport::MAX_BYTES) . '"}]}', '{"sections":[],"theme":' . str_repeat('[', 65) . '0' . str_repeat(']', 65) . '}'] as $raw) {
                $query = $app->db()->pdo()->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = (SELECT current_revision_id FROM website_pages WHERE id = ?)');
                $query->execute([$raw, $fixture->source->homePageId]);
                $before = $app->db()->pdo()->query('SELECT total_changes()')->fetchColumn();
                $response = $send();
                test_assert_same(409, $response['status'], 'Malformed schema must refuse.');
                test_assert_true(!isset($response['headers']['Content-Disposition']));
                test_assert_true(str_contains($response['body'], 'Back to Builder'));
                test_assert_true(!str_contains($response['body'], '9223372036854775808'));
                test_assert_same($before, $app->db()->pdo()->query('SELECT total_changes()')->fetchColumn());
            }
        });
    },

    'Builder content numeric verification accepts long escaped authored text and refuses a hidden unsafe integer' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send, $set): void {
            foreach ([str_repeat('a', 200000), str_repeat('\\"', 16000)] as $text) {
                $raw = json_encode(['sections' => [['type' => 'content', 'body' => $text]], 'theme' => (object) ['ratio' => 2.0]], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
                $set($raw);
                $response = $send();
                test_assert_same(200, $response['status']);
                test_assert_same($text, json_decode($response['body'], true, 64, JSON_THROW_ON_ERROR)['pages'][0]['content']['sections'][0]['body']);
                $unsafe = substr($raw, 0, -1) . ',"unsafe":123456789012345678901234567890}';
                $set($unsafe);
                test_assert_same(409, $send()['status']);
            }
        });
    },

    'Builder content download refuses missing or wrong-page current revision rather than exporting published fallback' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send): void {
            $db = $app->db()->pdo();
            foreach (['NULL', '999999', '(SELECT current_revision_id FROM website_pages WHERE id = ' . $fixture->source->contactPageId . ')'] as $pointer) {
                $db->exec('UPDATE website_pages SET current_revision_id = ' . $pointer . ' WHERE id = ' . $fixture->source->homePageId);
                test_assert_same(409, $send()['status']);
            }
        });
    },

    'Builder content download refreshes activation customer role and tenancy despite a cached customer identity' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send): void {
            $db = $app->db()->pdo();
            test_assert_same(200, $send()['status']);
            foreach ([
                ["UPDATE users SET is_active = 0 WHERE id = 1", "UPDATE users SET is_active = 1 WHERE id = 1", 302],
                ['DELETE FROM user_roles WHERE user_id = 1', 'INSERT INTO user_roles VALUES (1,1)', 403],
                ['INSERT INTO user_roles VALUES (1,2)', 'DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2', 403],
                ['UPDATE users SET customer_id = 2 WHERE id = 1', 'UPDATE users SET customer_id = 1 WHERE id = 1', 404],
            ] as [$change, $restore, $status]) {
                $db->exec($change);
                test_assert_same($status, $send()['status']);
                $db->exec($restore);
            }
            test_assert_true($app->refreshes >= 5);
            unset($_SESSION['auth_user_id']);
            $signedOut = $send();
            test_assert_same(302, $signedOut['status']);
            test_assert_same('/login', $signedOut['headers']['Location']);
            test_assert_same('private, no-store', $signedOut['headers']['Cache-Control']);
            test_assert_same('nosniff', $signedOut['headers']['X-Content-Type-Options']);
        });
    },

    'Builder content download denies delegated markers and effective support context before content reads' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send): void {
            $db = $app->db()->pdo();
            $db->exec('DROP TABLE website_pages');
            foreach ([null, 'malformed', [], ['customer_id' => 1]] as $marker) {
                $_SESSION[CustomerSupportGrants::SESSION_KEY] = $marker;
                test_assert_same(403, $send()['status']);
            }
            unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
            $app->supportContext = true;
            $refreshes = $app->refreshes;
            test_assert_same(403, $send()['status']);
            test_assert_same($refreshes, $app->refreshes);
        });
    },

    'Builder content download scopes Builder entitlement and current tenant without requiring active hosting' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send): void {
            $db = $app->db()->pdo();
            $db->exec("UPDATE services SET status = 'suspended', parent_hold_service_id = 50");
            test_assert_same(200, $send()['status']);
            foreach ([
                ['UPDATE plans SET builder_enabled = 0', 'UPDATE plans SET builder_enabled = 1'],
                ['UPDATE websites SET builder_enrolled = 0', 'UPDATE websites SET builder_enrolled = 1'],
                ["UPDATE services SET service_type = 'domain'", "UPDATE services SET service_type = 'website_hosting'"],
                ['UPDATE services SET customer_id = 2', 'UPDATE services SET customer_id = 1'],
                ["UPDATE customers SET status = 'inactive' WHERE id = 1", "UPDATE customers SET status = 'active' WHERE id = 1"],
            ] as [$change, $restore]) {
                $db->exec($change);
                test_assert_same(404, $send()['status']);
                $db->exec($restore);
            }
            test_assert_same(404, $send('/services/999999/builder/content-export')['status']);
            test_assert_same(404, $send('/services/0/builder/content-export')['status']);
        });
    },

    'Builder content download enforces complete page-count and aggregate response bounds' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send, $set): void {
            $db = $app->db()->pdo();
            $copy = $db->prepare('INSERT INTO website_pages (id,website_id,title,slug,is_homepage,current_revision_id) VALUES (?,20,?,?,0,?)');
            $revision = $db->prepare('INSERT INTO website_page_revisions (id,page_id,revision_number,content_json) VALUES (?,?,1,?)');
            for ($id = 1000; $id < 1098; $id++) {
                $revision->execute([$id, $id, '{"sections":[]}']);
                $copy->execute([$id, 'Saved page', '/page-' . $id, $id]);
            }
            test_assert_same(200, $send()['status']);
            $revision->execute([1098,1098,'{"sections":[]}']);
            $copy->execute([1098,'One too many','/too-many',1098]);
            test_assert_same(409, $send()['status']);
            $db->exec('DELETE FROM website_pages WHERE id = 1098');
            $large = '{"sections":[{"type":"content","body":"' . str_repeat('x', 250000) . '"}]}';
            $db->prepare('UPDATE website_page_revisions SET content_json = ?')->execute([$large]);
            test_assert_same(409, $send()['status']);
        });
    },

    'Builder content export partial renders without application context and requires explicit permission' => static function (): void {
        foreach ([null, false, true] as $permission) {
            $html = (static function (?bool $permission): string {
                $service = ['id' => 10];
                if ($permission !== null) { $builder_content_export_allowed = $permission; }
                ob_start();
                try {
                    require dirname(__DIR__, 2) . '/views/customer/partials/builder-content-export.php';
                    return (string) ob_get_contents();
                } finally { ob_end_clean(); }
            })($permission);
            test_assert_same($permission === true, str_contains($html, 'href="/services/10/builder/content-export"'));
            test_assert_true(str_contains($html, 'Access rules are not included.'));
        }
    },

    'Builder content export handles zero saved pages and refuses malformed settings and metadata' => static function (): void {
        content_export_fixture(static function ($app, $fixture, $send): void {
            $db = $app->db()->pdo();
            foreach (['[]', '{', '{"bad":"' . "\xff" . '"}'] as $theme) {
                $db->prepare('UPDATE websites SET theme_json = ?')->execute([$theme]);
                test_assert_same(409, $send()['status']);
            }
            $db->exec('UPDATE websites SET theme_json = NULL');
            $db->exec("UPDATE website_pages SET title = NULL");
            test_assert_same(409, $send()['status']);
            $db->exec('DELETE FROM website_pages');
            $empty = $send();
            test_assert_same(200, $empty['status']);
            test_assert_same([], json_decode($empty['body'], true, 64, JSON_THROW_ON_ERROR)['pages']);
            test_assert_throws(static fn () => (new BuilderContentExport($app))->download(0,10), DomainException::class);
        });
    },
];
