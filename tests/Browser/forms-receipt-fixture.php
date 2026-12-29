<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\BuilderController;
use App\Controllers\CustomerController;
use App\Controllers\PublicFormController;
use App\Controllers\SiteWorkspaceController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';

$unbound = ($argv[1] ?? '') === '--unbound-sender';
[$fixture, $source, $database] = forms_delivery_fixture($unbound, !$unbound);
try {
    $config = $source->config();
    $config['paths']['views'] = dirname(__DIR__, 2) . '/views';
    $config['name'] = 'SiteCritter fixture';
    $auth = new class extends AuthService {
        public ?int $customerId = null;
        public bool $administrator = false;
        public bool $supportSession = false;

        public function __construct() {}

        public function user(): ?array
        {
            if ($this->customerId === null) {
                return null;
            }
            return ['id' => $this->customerId, 'customer_id' => $this->customerId, 'name' => 'Sample account',
                'roles' => [$this->administrator ? 'admin' : 'customer']];
        }

        public function hasRole(string $role): bool
        {
            return $this->customerId !== null && $role === ($this->administrator ? 'admin' : 'customer');
        }

        public function inCustomerSupport(): bool
        {
            return $this->supportSession;
        }
    };
    $app = new class($config, $auth, $source) extends Application {
        public function __construct(array $config, private readonly AuthService $fixtureAuth, private readonly Application $source)
        {
            parent::__construct($config);
        }

        public function auth(): AuthService
        {
            return $this->fixtureAuth;
        }

        public bool $showTestRetryEligibility = false;

        public function config(?string $key = null, mixed $default = null): mixed
        {
            if ($this->showTestRetryEligibility && $key === 'forms_delivery.enabled') {
                return true;
            }
            return parent::config($key, $default);
        }

        public function db(): App\Database\Database
        {
            return $this->source->db();
        }
    };
    if ($app->formDelivery()->platformEnabled()) {
        throw new RuntimeException('The fixture must never enable email delivery.');
    }
    // The service overview also queries the type of any pending manual backup.
    $database->exec('ALTER TABLE backups ADD COLUMN backup_type TEXT');
    $database->exec("ALTER TABLE users ADD COLUMN customer_id INTEGER;
        ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE user_roles (user_id INTEGER, role_id INTEGER, PRIMARY KEY (user_id, role_id));
        INSERT INTO users (id,name,customer_id) VALUES (1,'Owner',1),(2,'Another customer',2);
        INSERT INTO roles VALUES (1,'customer'); INSERT INTO user_roles VALUES (1,1),(2,1);");
    $app->builder()->saveDraft(1, 10, $fixture->contactPageId, [
        'title' => 'Contact',
        'slug' => '/contact',
        'hero_heading' => 'Contact the sample website',
        'hero_body' => 'Use this page to reach the sample website owner.',
        'content_heading' => 'Questions and comments',
        'content_body' => 'Tell us how we can help and include a reply address.',
        'form_enabled' => '1',
        'form_heading' => 'Contact the website owner',
        'form_intro' => 'Write a note for the sample website.',
        'form_submit_label' => 'Send message',
        'form_success_message' => 'Thanks for contacting the sample website.',
    ], null);
    $app->builder()->publishWebsite(1, 10, null);
    $contact = $fixture->publishedHtml('contact/index.html');
    if (!str_contains($contact, '/forms/submit/20/' . $fixture->contactPageId)) {
        throw new RuntimeException('The published contact form is missing.');
    }

    $router = $app->router();
    $router->get('/services/{id}', [CustomerController::class, 'serviceDetail']);
    $router->get('/services/{id}/builder', [BuilderController::class, 'index']);
    $router->get('/services/{id}/builder/pages/{pageId}', [BuilderController::class, 'editPage']);
    $router->post('/services/{id}/builder/pages/{pageId}', [BuilderController::class, 'updatePage']);
    $router->get('/services/{id}/builder/pages/{pageId}/preview', [BuilderController::class, 'previewPage']);
    $router->get('/services/{id}/forms', [SiteWorkspaceController::class, 'messages']);
    $router->post('/services/{id}/forms/export', [SiteWorkspaceController::class, 'exportInbox']);
    $router->get('/services/{id}/forms/retention-preview', [App\Controllers\FormsRetentionPreviewController::class, 'show']);
    $router->get('/services/{id}/forms/email-settings', [SiteWorkspaceController::class, 'emailSettings']);
    $router->post('/services/{id}/forms/email-settings', [SiteWorkspaceController::class, 'saveEmailSettings']);
    $router->get('/services/{id}/forms/{submissionId}', [SiteWorkspaceController::class, 'message']);
    $router->get('/services/{id}/forms/{submissionId}/download', [SiteWorkspaceController::class, 'downloadMessage']);
    $router->post('/services/{id}/forms/inbox-status', [SiteWorkspaceController::class, 'changeInboxBatch']);
    $router->post('/services/{id}/forms/{submissionId}/inbox-status', [SiteWorkspaceController::class, 'changeInboxStatus']);
    $router->post('/services/{id}/forms/{submissionId}/retry-email', [SiteWorkspaceController::class, 'retryEmail']);
    $router->post('/services/{id}/forms/{submissionId}/review-status', [SiteWorkspaceController::class, 'changeReviewStatus']);
    $router->post('/forms/submit/{websiteId}/{pageId}', [PublicFormController::class, 'submit']);
    $body = new ReflectionProperty(Response::class, 'body');
    $status = new ReflectionProperty(Response::class, 'status');
    $headers = new ReflectionProperty(Response::class, 'headers');
    $report = static function () use ($database): array {
        return [
            'messages' => (int) $database->query('SELECT COUNT(*) FROM website_form_submissions')->fetchColumn(),
            'events' => (int) $database->query("SELECT COUNT(*) FROM service_events WHERE event_type='form_submission_received'")->fetchColumn(),
            'audits' => (int) $database->query("SELECT COUNT(*) FROM audit_logs WHERE action='form.submitted'")->fetchColumn(),
            'alerts' => $database->query('SELECT state FROM form_delivery_intents ORDER BY id')->fetchAll(PDO::FETCH_COLUMN),
            'jobs' => (int) $database->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
        ];
    };
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $auth->customerId = $input['customer'] ?? null;
        $auth->administrator = (bool) ($input['administrator'] ?? false);
        $auth->supportSession = (bool) ($input['supportSession'] ?? false);
        // Preserve one-request flash state across the actual redirect/GET pair.
        $_SESSION['_csrf_token'] = 'fixture-forms-token';
        if ($input['siteAlerts'] ?? false) {
            $app->formDelivery()->saveSettings(1, 10, 'sample-recipient@example.test', true, 0);
        }
        if ($input['seedInbox'] ?? false) {
            $submission = $database->prepare('INSERT INTO website_form_submissions
                (id,website_id,page_id,submitted_name,submitted_email,submitted_phone,submitted_message,created_at)
                VALUES (:id,20,:page,:name,:email,:phone,:message,NOW())');
            for ($id = 1; $id <= (int)($input['seedExportRows'] ?? 28); $id++) {
                $submission->execute(['id' => $id, 'page' => $fixture->contactPageId,
                    'name' => (string)($input['seedInboxNames'][$id] ?? ($id === 28 ? 'Archived sample visitor' : 'Sample visitor ' . $id)),
                    'email' => (string)($input['seedInboxEmails'][$id] ?? 'sample-visitor@example.test'),
                    'phone' => (string)($input['seedInboxPhones'][$id] ?? '555-0100'),
                    'message' => (string)($input['seedInboxMessages'][$id] ?? ("First message line\n" . str_repeat('LongMessageWord', 32)))]);
            }
            if ($input['seedOneReviewed'] ?? false) {
                $database->exec('UPDATE website_form_submissions SET inbox_reviewed_at=NOW() WHERE id=27');
            }
            if ($input['seedInboxDates'] ?? false) {
                $database->exec("UPDATE website_form_submissions SET created_at = CASE
                    WHEN id = 27 THEN '2026-12-05 23:59:59'
                    WHEN id = 28 THEN '2026-12-05 00:00:00'
                    WHEN id = 26 THEN '2026-12-06 00:00:00'
                    ELSE '2026-12-04 23:59:59' END");
            }
            if ($input['seedAlertAttention'] ?? false) {
                $database->exec("INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,created_at,updated_at)
                    VALUES (27,20,10,1,'fixture@example.test',1,'unknown',NOW(),NOW()),
                    (28,20,10,1,'fixture@example.test',1,'failed_preflight',NOW(),NOW())");
            }
            if ($input['seedInterruptedAlert'] ?? false) {
                $database->exec("INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,attempts,created_at,updated_at)
                    VALUES (27,20,10,1,'fixture@example.test',1,'sending',1,NOW(),'2000-01-01 00:00:00'),
                    (26,20,10,1,'fixture@example.test',1,'sending',1,NOW(),'2099-01-01 00:00:00')");
            }
            if (($input['seedStoppedAlert'] ?? false) || ($input['seedDelayedAlert'] ?? false) || ($input['seedWaitingAlert'] ?? false)) {
                $database->exec("INSERT INTO form_delivery_intents (id,submission_id,website_id,service_id,customer_id,recipient,config_revision,state,attempts,created_at,updated_at)
                    VALUES (70,27,20,10,1,'fixture@example.test',1,'queued',0,NOW(),NOW())");
                $jobId = $app->queue()->dispatch('forms.deliver', ['intent_id'=>70]);
                if ($input['seedWaitingAlert'] ?? false) {
                    $database->prepare("UPDATE jobs SET available_at='2000-01-01 00:00:00' WHERE id=?")->execute([$jobId]);
                } elseif ($input['seedDelayedAlert'] ?? false) {
                    $database->prepare("UPDATE jobs SET status='running', attempts=1, reserved_at='2000-01-01 00:00:00',
                        reserved_by='fixture-private-delayed-alert' WHERE id=?")->execute([$jobId]);
                } else {
                    $database->prepare("UPDATE jobs SET status='failed',last_error='fixture-private-stopped-alert' WHERE id=?")->execute([$jobId]);
                }
                $database->prepare('UPDATE form_delivery_intents SET job_id=? WHERE id=70')->execute([$jobId]);
            }
            if ($input['seedReadOnlyRetryCases'] ?? false) {
                $database->exec("UPDATE form_delivery_intents SET recipient='sample-recipient@example.test' WHERE submission_id=28");
                $database->exec("INSERT INTO form_delivery_intents (submission_id,website_id,service_id,customer_id,recipient,config_revision,state,attempts,created_at,updated_at)
                    VALUES (26,20,10,1,'sample-recipient@example.test',1,'failed_preflight',3,NOW(),NOW()),
                           (24,20,10,1,'prior-recipient@example.test',1,'failed_preflight',1,NOW(),NOW())");
            }
            if ($app->forms()->changeInboxStatus(1, 10, 28, 1, 0, true) !== 'saved') {
                throw new RuntimeException('The synthetic archive could not be initialized.');
            }
        }
        if ($input['oneFormDraft'] ?? false) {
            $app->builder()->unpublishWebsite(1, 10, null);
            $app->builder()->saveDraft(1, 10, $fixture->homePageId, [
                'title' => 'Home', 'slug' => '/', 'is_homepage' => '1',
                'hero_heading' => 'Welcome', 'hero_body' => 'See the latest work from our studio.',
            ], null);
        }
        if ($input['publishFixture'] ?? false) {
            $app->builder()->publishWebsite(1, 10, null);
        }
        if ($input['pausedDraft'] ?? false) {
            $app->builder()->saveDraft(1, 10, $fixture->contactPageId, [
                'title' => 'Contact', 'slug' => '/contact', 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([
                    ['type' => 'hero', 'heading' => 'Contact our team', 'body' => 'Send questions to the studio.'],
                    ['type' => 'form', 'enabled' => false, 'heading' => 'Unpublished sample text'],
                ], JSON_THROW_ON_ERROR),
            ], 1);
        }
        if ($input['removedSource'] ?? false) {
            $database->exec("UPDATE website_form_submissions SET source_page_id=page_id,
                source_page_title='Previous page', page_id=NULL WHERE id=27");
        }
        if (array_key_exists('builderEnrolled', $input)) {
            $enrollment = $database->prepare('UPDATE websites SET builder_enrolled = :enrolled WHERE id = 20');
            $enrollment->execute(['enrolled' => $input['builderEnrolled'] ? 1 : 0]);
        }
        $failure = $input['failAudit'] ?? false;
        if ($failure) {
            $database->exec("CREATE TRIGGER fail_sample_form_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'fixture-audit-fault'); END");
        }
        // Only a select GET can exercise the eligible retry button. Never activate the fixture's
        // settings, public submission, worker, or retry routes.
        $app->showTestRetryEligibility = ($input['showTestRetryEligibility'] ?? false)
            && $input['method'] === 'GET' && in_array($input['path'], ['/services/10/forms/24','/services/10/forms/26','/services/10/forms/27','/services/10/forms/28'], true);
        $query = $input['query'] ?? [];
        if (isset($input['queryString'])) { parse_str($input['queryString'], $query); }
        try {
            $response = $input['path'] === '/contact'
                ? new Response($contact)
                : $router->dispatch(new Request($input['method'], $input['path'], $query, $input['form'] ?? [], '', $input['server'] ?? []), $app);
        } finally {
            $app->showTestRetryEligibility = false;
            if ($failure) {
                $database->exec('DROP TRIGGER fail_sample_form_audit');
            }
        }
        echo json_encode([
            'status' => $status->getValue($response),
            'body' => $body->getValue($response),
            'location' => $headers->getValue($response)['Location'] ?? null,
            'headers' => $headers->getValue($response),
            'settingsAudits' => (int)$database->query("SELECT COUNT(*) FROM audit_logs WHERE action='form.email_settings_saved'")->fetchColumn(),
            'state' => $report(),
            'settings' => $database->query('SELECT recipient,enabled,revision FROM form_delivery_settings ORDER BY website_id')->fetchAll(PDO::FETCH_ASSOC),
        ], JSON_THROW_ON_ERROR) . "\n";
        flush();
    }
} finally {
    unset($report, $router, $app, $source, $database);
    gc_collect_cycles();
    $fixture->cleanup();
}
