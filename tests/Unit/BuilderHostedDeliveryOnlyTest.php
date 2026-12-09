<?php

declare(strict_types=1);

use App\Application;
use App\Database\Database;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Request;
use App\Services\AuthService;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

return ['Builder keeps selected hosted delivery and content JSON, not a runnable website download' => static function (): void {
    $fixture = new BuilderPublicationFixture();
    $previousSession = $_SESSION ?? [];
    $_SESSION = [];
    try {
        $fixture->publish();
        $hosted = new CheckedBuilderReleaseHttp($fixture->publication);
        $published = static fn (): array => builder_draft_response($hosted->respond(1, 10, 'site.customer-1.invalid', 'GET', '/'));
        $before = $published();
        test_assert_same(200, $before['status']);
        test_assert_true(str_contains($before['body'], 'Public sample home.'));
        $selected = $fixture->publication->selectedDelivery(1, 10);
        test_assert_true(is_array($selected));

        $app = new class($fixture->app) extends Application {
            public function __construct(private readonly Application $source) { parent::__construct($source->config()); }
            public function db(): Database { return $this->source->db(); }
            public function auth(): AuthService {
                return new class extends AuthService {
                    public function __construct() {}
                    public function user(): ?array { return ['id'=>1,'customer_id'=>1,'name'=>'Synthetic owner','roles'=>['customer']]; }
                    public function refreshUser(): ?array { return $this->user(); }
                    public function refreshRealUser(): ?array { return $this->user(); }
                };
            }
        };
        // Use the same route table the website bootstraps, not a fixture-local route list.
        $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
        $get = static fn (string $path): array => builder_draft_response(
            $router->dispatch(new Request('GET', $path, [], [], '', []), $app)
        );
        $removed = $get('/services/10/builder/published-zip');
        test_assert_same(404, $removed['status']);
        test_assert_true(!isset($removed['headers']['Content-Disposition']));
        $dashboard = $get('/services/10/builder');
        test_assert_same(200, $dashboard['status']);
        test_assert_true(!str_contains($dashboard['body'], 'published-zip'));
        test_assert_true(!str_contains($dashboard['body'], 'Download published website (ZIP)'));
        test_assert_true(str_contains($dashboard['body'], '/services/10/builder/content-export'));

        $authored = $get('/services/10/builder/content-export');
        test_assert_same(200, $authored['status']);
        test_assert_true(str_starts_with($authored['headers']['Content-Type'], 'application/json'));
        test_assert_true(str_contains($authored['headers']['Content-Disposition'], '.json'));
        $data = json_decode($authored['body'], true, 32, JSON_THROW_ON_ERROR);
        test_assert_same('sitecritter-builder-content', $data['format']);
        test_assert_same(1, $data['version']);
        test_assert_same('/', $data['pages'][0]['slug']);
        test_assert_true(in_array('Published HTML', $data['exclusions'], true));
        test_assert_same($before, $published());
        test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
    } finally {
        $fixture->cleanup();
        $_SESSION = $previousSession;
    }
}];
