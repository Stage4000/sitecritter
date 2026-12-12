<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\BuilderController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderService;
use Tests\Support\HostingOnlyApplication;

require_once dirname(__DIR__) . '/Support/HostingOnlyFakes.php';

return [
    'legacy unpublish uses the atomic writer and does not save a failed withdrawal' => static function (): void {
        $site = sys_get_temp_dir() . '/sc-builder-unpublish-' . bin2hex(random_bytes(8));
        mkdir($site, 0700);
        $index = $site . '/index.html';
        try {
            $app = new HostingOnlyApplication(1, $site);
            $pdo = $app->db()->pdo();
            $pdo->exec("ALTER TABLE website_pages ADD COLUMN updated_at TEXT;
                INSERT INTO website_pages (id, website_id, is_published) VALUES (1, 1, 1);
                CREATE TABLE websites (id INTEGER PRIMARY KEY, publish_status TEXT, updated_at TEXT);
                INSERT INTO websites VALUES (1, 'published', NULL);
                CREATE TABLE service_events (service_id INTEGER, event_type TEXT, message TEXT, created_at TEXT)");
            $builder = new class($app, $site) extends BuilderService {
                public function __construct(Application $app, private readonly string $scope) { parent::__construct($app); }

                public function websiteForCustomerService(int $customerId, int $serviceId): array
                {
                    test_assert_same([1, 1], [$customerId, $serviceId]);
                    return ['website' => ['id' => 1, 'site_path' => $this->scope],
                        'service' => ['customer_name' => 'Owned fixture']];
                }
            };
            mkdir($index, 0700);
            test_assert_throws(fn () => $builder->unpublishWebsite(1, 1, null), RuntimeException::class, 'regular file');
            test_assert_same('published', $pdo->query('SELECT publish_status FROM websites')->fetchColumn());
            test_assert_same(1, (int) $pdo->query('SELECT is_published FROM website_pages')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());

            rmdir($index);
            file_put_contents($index, 'Previous homepage');
            chmod($index, 0640);
            $oldReader = fopen($index, 'rb');
            test_assert_true(is_resource($oldReader));
            try {
                $builder->unpublishWebsite(1, 1, null);
                test_assert_same('Previous homepage', stream_get_contents($oldReader));
            } finally {
                fclose($oldReader);
            }
            clearstatcache(true, $index);
            test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites')->fetchColumn());
            test_assert_same(0, (int) $pdo->query('SELECT is_published FROM website_pages')->fetchColumn());
            test_assert_same('website_unpublished', $pdo->query('SELECT event_type FROM service_events')->fetchColumn());
            test_assert_true(str_contains((string) file_get_contents($index), 'This website is currently unpublished.'));
            test_assert_same(0640, fileperms($index) & 0777);
            test_assert_same([], glob($site . '/.sitecritter-page-*'));
        } finally {
            if (is_dir($index)) rmdir($index);
            elseif (is_file($index)) unlink($index);
            rmdir($site);
        }
    },
    'builder homepage unpublish requires a form-body acknowledgement and preserves the audit actor' => static function (): void {
        $app = new class extends Application {
            public array $calls = [];
            public string $destination = '';

            public function __construct() { parent::__construct([]); }

            public function auth(): AuthService
            {
                return new class extends AuthService {
                    public function __construct() {}
                    public function user(): ?array { return ['id' => 7, 'customer_id' => 3, 'roles' => ['customer']]; }
                    public function hasRole(string $role): bool { return $role === 'customer'; }
                    public function inCustomerSupport(): bool { return false; }
                };
            }

            public function builder(): BuilderService
            {
                return new class(function (int $customer, int $service, ?int $actor): void {
                    $this->calls[] = [$customer, $service, $actor];
                }) extends BuilderService {
                    public function __construct(private readonly Closure $record) {}
                    public function unpublishWebsite(int $customerId, int $serviceId, ?int $actorUserId): void
                    {
                        ($this->record)($customerId, $serviceId, $actorUserId);
                    }
                };
            }

            public function redirect(string $url, int $status = 302): Response
            {
                $this->destination = $url;
                return new Response('', $status);
            }
        };
        $previous = $_SESSION ?? [];
        try {
            $_SESSION = [];
            $builder = new BuilderController($app);
            $csrf = csrf_token();
            $post = static fn (array $body, array $query = []) => $builder->unpublish(new Request(
                'POST', '/services/317/builder/unpublish', $query, $body, '', [], [], ['id' => '317']
            ));
            foreach ([[], ['confirm_unpublish' => ['1']], ['confirm_unpublish' => '0']] as $missing) {
                $post(['_csrf' => $csrf] + $missing, ['confirm_unpublish' => '1']);
                test_assert_same('/services/317/builder#unpublish-homepage', $app->destination);
            }
            $post(['_csrf' => 'expired', 'confirm_unpublish' => '1']);
            test_assert_same('/services/317/builder', $app->destination);
            test_assert_same([], $app->calls);
            $post(['_csrf' => $csrf, 'confirm_unpublish' => '1']);
            test_assert_same([[3, 317, 7]], $app->calls);
            test_assert_same('/services/317/builder', $app->destination);
        } finally {
            $_SESSION = $previous;
        }
    },
];
