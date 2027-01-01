<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\AuthController;
use App\Controllers\BuilderController;
use App\Controllers\BuilderPublicationController;
use App\Controllers\CustomerController;
use App\Controllers\PublicFormController;
use App\Controllers\SiteWorkspaceController;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Request;
use App\Http\Response;
use App\Installer\BuilderStarterLibrary;
use App\Services\AuthService;
use App\Services\BuilderRedirectPublication;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderStarterSchema;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

$fixture = new BuilderPublicationFixture();
try {
    $config = $fixture->app->config();
    $config['paths']['storage'] = $fixture->source->root;
    $app = new class($config, $fixture->app) extends Application {
        public function __construct(array $config, private Application $source)
        {
            // Registration needs a visible offer. Activation below remains an explicit fixture step.
            parent::__construct($config, new Tests\Support\BuilderOfferRuntime());
        }
        public function db(): App\Database\Database { return $this->source->db(); }
        public function auth(): AuthService
        {
            return new class($this) extends AuthService {
                public function __construct(private Application $app) { parent::__construct($app); }
                // SQLite has no MySQL GROUP_CONCAT ... SEPARATOR syntax.
                public function user(): ?array
                {
                    $pdo = $this->app->db()->pdo();
                    $q = $pdo->prepare('SELECT id, customer_id, name, email, is_active FROM users
                        WHERE id = ? AND auth_generation = ? AND is_active = 1');
                    $q->execute([$_SESSION['auth_user_id'] ?? null, $_SESSION['auth_generation'] ?? null]);
                    $user = $q->fetch(PDO::FETCH_ASSOC);
                    if (!$user) return null;
                    $q = $pdo->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ?');
                    $q->execute([$user['id']]);
                    $user['roles'] = $q->fetchAll(PDO::FETCH_COLUMN);
                    return $user;
                }
                public function refreshUser(): ?array { return $this->user(); }
                public function refreshRealUser(): ?array { return $this->user(); }
            };
        }
    };
    $pdo = $app->db()->pdo();
    $pdo->exec("ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN ip_address TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN user_agent TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT;");
    // Start without the fixture owner or sample pages. The first registration owns ID 1.
    $pdo->exec("DELETE FROM user_roles; DELETE FROM users; DELETE FROM customers;
        DELETE FROM website_page_revisions; DELETE FROM website_pages;
        UPDATE services SET status = 'pending', customer_id = 0;
        ALTER TABLE users ADD COLUMN email TEXT; CREATE UNIQUE INDEX users_email ON users(email);
        ALTER TABLE users ADD COLUMN password_hash TEXT;
        ALTER TABLE users ADD COLUMN auth_generation INTEGER NOT NULL DEFAULT 0;
        ALTER TABLE users ADD COLUMN created_at TEXT;
        ALTER TABLE users ADD COLUMN updated_at TEXT;
        ALTER TABLE customers ADD COLUMN billing_email TEXT;
        ALTER TABLE customers ADD COLUMN created_at TEXT;
        ALTER TABLE customers ADD COLUMN updated_at TEXT;
        ALTER TABLE user_roles ADD COLUMN created_at TEXT;
        ALTER TABLE products ADD COLUMN description TEXT DEFAULT 'Build a site';
        ALTER TABLE products ADD COLUMN service_type TEXT DEFAULT 'website_hosting';
        ALTER TABLE products ADD COLUMN is_active INTEGER DEFAULT 1;
        ALTER TABLE plans ADD COLUMN price_monthly TEXT DEFAULT '12.00';
        ALTER TABLE plans ADD COLUMN billing_model TEXT;
        ALTER TABLE plans ADD COLUMN billing_unit_amount TEXT;
        ALTER TABLE plans ADD COLUMN currency TEXT DEFAULT 'USD';
        ALTER TABLE plans ADD COLUMN is_active INTEGER DEFAULT 1;
        ALTER TABLE plans ADD COLUMN free_website_signup INTEGER DEFAULT 0;
        ALTER TABLE plans ADD COLUMN raw_hosting_pilot INTEGER DEFAULT 0");
    BuilderStarterSchema::prepare($pdo);
    BuilderStarterLibrary::install($app);
    // Empty account history for the routed customer dashboard.
    $pdo->exec("ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
        ALTER TABLE backups ADD COLUMN backup_type TEXT;
        ALTER TABLE backups ADD COLUMN status TEXT;
        ALTER TABLE backups ADD COLUMN completed_at TEXT;
        ALTER TABLE domains ADD COLUMN delegation_error TEXT;
        ALTER TABLE mailboxes ADD COLUMN service_hold INTEGER DEFAULT 0;
        ALTER TABLE certificates ADD COLUMN common_name TEXT;
        ALTER TABLE certificates ADD COLUMN status TEXT;
        ALTER TABLE certificates ADD COLUMN provider TEXT;
        ALTER TABLE certificates ADD COLUMN issued_at TEXT;
        ALTER TABLE certificates ADD COLUMN expires_at TEXT;
        ALTER TABLE certificates ADD COLUMN last_error TEXT;
        CREATE TABLE invoices (id INTEGER PRIMARY KEY, customer_id INTEGER, order_id INTEGER);
        CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, order_type TEXT, status TEXT, paid_at TEXT);
        CREATE TABLE order_items (order_id INTEGER, service_id INTEGER);
        CREATE TABLE payments (invoice_id INTEGER);
        CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, last_invoice_id INTEGER);
        CREATE TABLE notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, status TEXT)");
    $router = $app->router();
    $router->get('/dashboard', [CustomerController::class, 'dashboard']);
    $router->get('/services/{id}', [CustomerController::class, 'serviceDetail']);
    $router->get('/register', [AuthController::class, 'showRegister']);
    $router->post('/register', [AuthController::class, 'register']);
    $router->get('/templates/{id}/preview', static fn (Request $request, Application $app) =>
        (new App\Controllers\TemplatePreviewController($app))->show($request));
    $router->get('/catalog', [CustomerController::class, 'catalog']);
    $base = '/services/{id}/builder';
    $router->get($base, [BuilderController::class, 'index']);
    $router->get($base . '/pages/create', [BuilderController::class, 'createPage']);
    $router->post($base . '/find', [App\Controllers\BuilderSectionsController::class, 'findText']);
    $router->post($base . '/canvas', [App\Controllers\BuilderSectionsController::class, 'canvas']);
    $router->post($base . '/homepage/prepare', [App\Controllers\BuilderHomepageGuideController::class, 'prepare']);
    $router->post($base . '/pages', [BuilderController::class, 'storePage']);
    $router->post($base . '/templates/apply', [BuilderController::class, 'applyTemplate']);
    $router->post($base . '/settings', [BuilderController::class, 'updateSettings']);
    $router->get($base . '/pages/{pageId}', [BuilderController::class, 'editPage']);
    $router->post($base . '/pages/{pageId}', [BuilderController::class, 'updatePage']);
    $router->get($base . '/pages/{pageId}/preview', [BuilderController::class, 'previewPage']);
    $router->get($base . '/releases', [BuilderPublicationController::class, 'show']);
    $router->post($base . '/releases', [BuilderPublicationController::class, 'update']);
    $router->post($base . '/listings/{page}', [App\Controllers\BuilderListingsController::class, 'draft']);
    $router->get('/services/{id}/forms', [SiteWorkspaceController::class, 'messages']);
    $router->get('/services/{id}/forms/{submissionId}', [SiteWorkspaceController::class, 'message']);
    $router->post('/forms/submit/{websiteId}/{pageId}', [PublicFormController::class, 'submit']);
    $delivery = new CheckedBuilderReleaseHttp(new BuilderRedirectPublication($app));
    $_SESSION = ['_csrf_token' => 'starter-journey'];
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
        if (isset($input['activate'])) {
            // Explicit test boundary. No orders, payments, DNS or hosting jobs.
            if (($app->auth()->user()['customer_id'] ?? null) !== 1) {
                throw new LogicException('Expected the owner created by registration.');
            }
            $pdo->exec("UPDATE services SET customer_id = 1, status = 'active' WHERE id = 10 AND status = 'pending'");
            if (!empty($input['without_domain'])) {
                $pdo->exec('DELETE FROM domains WHERE service_id = 10');
            }
            $response = new Response('', 204);
        } elseif (isset($input['visitor'])) {
            // The separate browser submitting a published form has no owner session.
            $owner = $_SESSION;
            $_SESSION = [];
            try {
                $response = $router->dispatch(new Request('POST', $input['path'], [], $input['form'], '', []), $app);
            } finally {
                $_SESSION = $owner;
            }
        } elseif (isset($input['public'])) {
            $response = $delivery->respond(1, 10, 'site.customer-1.invalid', 'GET', $input['path']);
        } else {
            $_SERVER['REQUEST_URI'] = $input['path'];
            $response = $router->dispatch(new Request($input['method'], $input['path'],
                $input['query'] ?? [], $input['form'] ?? [], '', $input['headers'] ?? []), $app);
        }
        $read = static fn (string $key): mixed => (new ReflectionProperty(Response::class, $key))->getValue($response);
        echo json_encode(['status' => $read('status'), 'headers' => $read('headers'),
            'body' => base64_encode($read('body'))], JSON_THROW_ON_ERROR) . "\n";
        flush();
    }
} finally {
    $fixture->cleanup();
}
