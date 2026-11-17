<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';
[$fixture, $source, $pdo] = forms_delivery_fixture(false);
try {
    $app = builder_draft_controller_application($fixture);
    $pdo->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
        ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
        CREATE TABLE roles (id INTEGER PRIMARY KEY,name TEXT);
        CREATE TABLE user_roles (user_id INTEGER,role_id INTEGER,PRIMARY KEY(user_id,role_id));
        INSERT INTO users (id,name,customer_id) VALUES (7,'Synthetic customer',1);
        INSERT INTO roles VALUES (1,'customer'); INSERT INTO user_roles VALUES (7,1);");
    require_once dirname(__DIR__) . '/Support/WorkspaceNavigationSchema.php';
    workspace_navigation_schema($pdo, $fixture);
    if ($app->formDelivery()->platformEnabled()) { throw new RuntimeException('Delivery must remain disabled.'); }
    $_SESSION = ['_csrf_token' => 'synthetic-browser-token'];
    $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
    echo json_encode(['ready' => true, 'page' => $fixture->contactPageId], JSON_THROW_ON_ERROR) . "\n";
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        $app->signedIn = !empty($input['signedOut']) ? null : ['id' => 7, 'customer_id' => $input['customer'] ?? 1,
            'name' => 'Synthetic customer', 'roles' => $input['roles'] ?? ['customer']];
        $url = parse_url($input['path']); parse_str($url['query'] ?? '', $query);
        $response = builder_draft_response($router->dispatch(new App\Http\Request($input['method'] ?? 'GET',
            $url['path'], $query, $input['form'] ?? [], '', []), $app));
        $response['state'] = ['revisions' => (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),
            'jobs' => (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
            'audits' => (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
            'published' => scandir($fixture->root . '/published')];
        echo json_encode($response, JSON_THROW_ON_ERROR) . "\n";
    }
} finally { $fixture->cleanup(); }
