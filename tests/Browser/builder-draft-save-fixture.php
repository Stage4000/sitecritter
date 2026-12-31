<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
$fixture = new Tests\Support\BuilderSocialLinksFixture();
try {
    $app = builder_draft_controller_application($fixture); $pdo = $app->db()->pdo();
    $app->router()->get('/services/{id}/builder/pages/{pageId}/preview', [App\Controllers\BuilderController::class, 'previewPage']);
    $app->router()->post('/services/{id}/builder/pages/{pageId}/revisions/restore', [App\Controllers\BuilderController::class, 'restoreRevision']);
    $_SESSION = ['_csrf_token' => 'synthetic-browser-token'];
    $app->builder()->publishWebsite(1, 10, 7);
    $state = static function () use ($pdo, $fixture): array {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture->root . '/published', FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) if ($file->isFile()) $files[substr($file->getPathname(), strlen($fixture->root . '/published/'))] = hash_file('sha256', $file->getPathname());
        ksort($files);
        return ['page' => $pdo->query('SELECT title,slug,current_revision_id,published_revision_id,is_published,(SELECT content_json FROM website_page_revisions WHERE id=website_pages.current_revision_id) AS content_json FROM website_pages WHERE id=2')->fetch(PDO::FETCH_ASSOC),
            'events' => (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='page_saved'")->fetchColumn(),
            'audits' => (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.page_saved'")->fetchColumn(),
            'revisions' => (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn(),
            'published' => $files, 'session' => $_SESSION];
    };
    echo json_encode(['ready' => true, 'state' => $state()], JSON_THROW_ON_ERROR) . "\n";
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
        if (isset($input['control'])) {
            switch ($input['control']) {
                case 'peer':
                    $current = (string) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id=2')->fetchColumn();
                    $app->builder()->saveDraft(1, 10, 2, ['title' => 'Peer saved title', 'slug' => '/contact', 'access_revision' => $current], 7);
                    break;
                case 'new-session': $_SESSION['_csrf_token'] = 'second-synthetic-session'; break;
                case 'signed-out': $app->signedIn = null; break;
                case 'admin': $app->signedIn = ['id' => 8, 'customer_id' => null, 'name' => 'Synthetic admin', 'roles' => ['admin']]; break;
                case 'other-customer': $app->signedIn = ['id' => 9, 'customer_id' => 2, 'name' => 'Other customer', 'roles' => ['customer']]; break;
                case 'plan-revoked': $pdo->exec('UPDATE plans SET builder_enabled=0 WHERE id=1'); break;
                case 'scope-moved': $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10'); break;
                case 'fail-audit': $pdo->exec("CREATE TRIGGER reject_inline_draft BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'PRIVATE-DB-DETAIL'); END"); break;
                case 'audit-restored': $pdo->exec('DROP TRIGGER reject_inline_draft'); break;
                default: throw new RuntimeException('Unknown fixture control');
            }
            echo json_encode(['controlled' => true, 'state' => $state()], JSON_THROW_ON_ERROR) . "\n"; continue;
        }
        $_SERVER['REQUEST_URI'] = $input['path'];
        $response = $app->router()->dispatch(new App\Http\Request($input['method'] ?? 'GET', $input['path'], $input['query'] ?? [], $input['form'] ?? [], '', $input['headers'] ?? []), $app);
        echo json_encode(builder_draft_response($response) + ['state' => $state()], JSON_THROW_ON_ERROR) . "\n";
    }
} finally { $fixture->cleanup(); }
