<?php
declare(strict_types=1);

use App\Application;
use App\Controllers\BuilderController;
use App\Database\Database;
use App\Http\Request;
use App\Services\AuthService;
use Tests\Support\BuilderPublicationFixture;

require_once __DIR__ . '/BuilderPublicationFixture.php';
require_once __DIR__ . '/BuilderDraftControllerFixture.php';

final class BuilderPublishedZipTestApplication extends Application
{
    /** @var array{id:int,customer_id:int,name:string,roles:list<string>} */
    public array $actor = ['id'=>1, 'customer_id'=>1, 'name'=>'Synthetic owner', 'roles'=>['customer']];
    public bool $switched = false;

    public function __construct(private readonly Application $source)
    {
        parent::__construct($source->config());
        $this->router()->get('/services/{id}/builder/published-zip', [BuilderController::class, 'downloadPublishedZip']);
        $this->router()->get('/services/{id}/builder', [BuilderController::class, 'index']);
    }
    public function db(): Database { return $this->source->db(); }
    public function auth(): AuthService
    {
        return new class($this) extends AuthService {
            public function __construct(private readonly BuilderPublishedZipTestApplication $fixture) { }
            public function user(): ?array { return $this->fixture->actor; }
            public function refreshRealUser(): ?array { return $this->fixture->actor; }
            public function inCustomerSupport(): bool { return $this->fixture->switched; }
        };
    }
    public function get(string $path = '/services/10/builder/published-zip'): array
    {
        return builder_draft_response($this->router()->dispatch(new Request('GET', $path, [], [], '', []), $this));
    }
}

/** @return array<string,string> */
function published_zip_test_entries(string $bytes): array
{
    $path = tempnam(sys_get_temp_dir(), 'sc-published-test-');
    test_assert_true(is_string($path));
    $zip = new ZipArchive();
    try {
        file_put_contents($path, $bytes);
        test_assert_same(true, $zip->open($path));
        $entries = [];
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i); $body = $zip->getFromIndex($i);
                test_assert_true(is_string($name) && is_string($body));
                $entries[$name] = $body;
            }
            return $entries;
        } finally { $zip->close(); }
    } finally { unlink($path); }
}

function published_zip_fixture_attach_image(BuilderPublicationFixture $fixture): void
{
    $pdo = $fixture->app->db()->pdo();
    $directory = $fixture->source->root . '/uploads/service-10';
    test_assert_true(mkdir($directory, 0700, true));
    test_assert_true(copy(dirname(__DIR__, 2) . '/public/assets/sitecritter-guide-mascot.webp', $directory . '/export.webp'));
    $pdo->exec("INSERT INTO website_assets (website_id, public_path, stored_name, alt_text)
        VALUES (20, '/uploads/service-10/export.webp', 'export.webp', 'Fixture mascot')");
    $fixture->app->builder()->saveDraft(1, 10, $fixture->source->contactPageId, [
        'title'=>'Contact','slug'=>'/contact','hero_heading'=>'Contact','hero_body'=>'Contact the synthetic team.',
        'hero_image_url'=>'/uploads/service-10/export.webp',
    ], null);
}

