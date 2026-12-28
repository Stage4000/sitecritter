<?php

declare(strict_types=1);

// Real PHP views and renderers on disposable SQLite. Publication fixtures dispatch
// actual registered routes on an injected synthetic application; no live accounts or providers.
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';
require_once __DIR__ . '/screenshot-builder-section-contexts.php';
require_once __DIR__ . '/screenshot-builder-project-preview-contexts.php';
require_once __DIR__ . '/screenshot-builder-design-contexts.php';
require_once __DIR__ . '/screenshot-workspace-contexts.php';
require_once __DIR__ . '/screenshot-media-description-contexts.php';
require_once __DIR__ . '/screenshot-forum-publication-contexts.php';
require_once __DIR__ . '/screenshot-blog-body-contexts.php';
require_once __DIR__ . '/screenshot-operator-alert-contexts.php';
require_once __DIR__ . '/screenshot-store-catalog-contexts.php';
require_once __DIR__ . '/screenshot-store-variant-batch-contexts.php';
require_once __DIR__ . '/screenshot-site-connection-contexts.php';
require_once __DIR__ . '/screenshot-paid-member-contexts.php';
require_once __DIR__ . '/screenshot-store-stock-count-contexts.php';
require_once __DIR__ . '/screenshot-forum-thread-version-contexts.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$directory = $argv[1] ?? '';
if ($directory === '' || !is_dir($directory) || count(scandir($directory) ?: []) !== 2) {
    throw new RuntimeException('Provide an existing empty disposable fixture directory.');
}
$root = dirname(__DIR__, 2);
$fixture = new Tests\Support\BuilderSocialLinksFixture();
$generate = static function (Tests\Support\BuilderSocialLinksFixture $fixture, string $directory, string $root): void {
    $entries = [];
    $ownedFixtureSources = []; $controllerExtensions = []; $ownedImages = [];
    $app = $fixture->application();$pdo = $app->db()->pdo();
    // Render owner-only controls through the real policy on this disposable DB.
    // This injected view identity is not live authentication or permission proof.
    $pdo->exec("ALTER TABLE users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
        INSERT INTO users(id,name,is_active) VALUES(999,'Synthetic owner',1);
        CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY,user_id INTEGER);
        INSERT INTO platform_owner VALUES(1,999);
        CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY)");
    // Full actual template schema on this synthetic fixture connection only.
    $pdo->exec('DROP TABLE template_pages; DROP TABLE templates;
        CREATE TABLE templates(id INTEGER PRIMARY KEY,name TEXT,category TEXT,description TEXT,theme_json TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
        CREATE TABLE template_pages(id INTEGER PRIMARY KEY,template_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,sort_order INTEGER,content_json TEXT,created_at TEXT,updated_at TEXT);');
    $app->templates()->seedDefaults();
    $builder = $app->builder();$context = $builder->websiteForCustomerService(1, 10);
    $service = $context['service'];
    $service = array_merge($service, [
        'id' => 10, 'name' => 'Synthetic hosting service', 'customer_name' => 'Synthetic Customer',
        'plan_name' => 'Synthetic Builder Plan', 'product_name' => 'Website Hosting',
        'service_type' => 'website_hosting', 'status' => 'runtime_ready', 'billing_status' => 'paid',
        'storage_gb' => 5, 'email_accounts' => 0, 'suspension_reason' => null, 'suspended_at' => null,
        'parent_service' => null, 'website' => null,
        'mail_settings' => ['hostname' => 'mail.example.invalid', 'imap_port' => 993, 'pop_port' => 995, 'smtp_port' => 465, 'security' => 'Fixture only'],
    ]);
    foreach (['backup_restores','backups','certificates','child_services','dns_nameservers','dns_records','domains','events','mail_forwarders','mailboxes','provisioning_steps'] as $key) { $service[$key] = []; }
    $job = ['id' => 100, 'type' => 'domain_registrar_sync', 'status' => 'queued', 'attempts' => 0, 'max_attempts' => 3,
        'reserved_by' => '', 'last_error' => '', 'updated_at' => '2026-10-27 00:00:00', 'payload' => ['fixture' => true], 'attempts_log' => [], 'provisioning_steps' => []];
    $plan = ['id' => 1, 'name' => 'Synthetic Builder Plan', 'product_name' => 'Website Hosting', 'service_type' => 'website_hosting', 'currency' => 'USD',
        'price_monthly' => '12.00', 'storage_gb' => 5, 'email_accounts' => 0, 'builder_enabled' => 1];
    $metrics = array_fill_keys(['customers','services','unpaid_invoices','overdue_invoices','queued_jobs','mailboxes','subscriptions','pending_domains','expiring_registered_domains','failed_mailboxes','queued_notifications','failed_notifications','unconfirmed_notifications','expiring_certificates','incomplete_certificate_dates','open_operator_alerts'], 0);
    $base = ['app' => $app, 'service' => $service, 'services' => [], 'plans' => [$plan], 'email_parent_services' => [],
        'jobs' => [$job], 'job' => $job, 'alerts' => [], 'entries' => [], 'customers' => [],
        'jobStatuses' => ['queued'=>'Queued','running'=>'Running','completed'=>'Completed','failed'=>'Failed'],
        'customer' => ['name' => 'Synthetic Customer', 'billing_email' => 'billing@example.invalid', 'services' => [], 'domains' => [], 'invoices' => [], 'subscriptions' => []],
        'metrics' => $metrics, 'invoices' => [], 'notifications' => [], 'subscriptions' => [], 'mailbox_metrics' => [], 'stripe_checkout_enabled' => false,
        'onboarding' => ['completed' => 0, 'total' => 1, 'progress' => 0, 'status_label' => 'Fixture: public delivery held', 'steps' => []],
        'templates' => $app->templates()->adminTemplates(),
        'profile' => ['user_id' => 1, 'customer_id' => 1, 'email' => 'demo@example.invalid', 'billing_email' => 'billing@example.invalid', 'full_name' => 'Synthetic Customer', 'company_name' => 'Synthetic Business'],
        'values' => ['full_name' => 'Synthetic Customer', 'company_name' => 'Synthetic Business'], 'errors' => [], 'message' => '', 'unsaved' => false, 'form_version' => 'fixture-version',
        'recovery_available' => true, 'reset_valid' => true, 'reset_token' => 'synthetic-screenshot-only'];
    $render = static function (string $view, array $data, string $role) use ($root, $app): string {
        extract($data, EXTR_SKIP);
        $_SESSION = ['_csrf_token' => 'synthetic-screenshot-token'];
        $authUser = $role === 'public' ? null : ['name' => 'Synthetic ' . $role, 'roles' => [$role]];
        if ($role === 'admin') { $authUser['id'] = 999; }
        $flashes = [];
        if ($view === 'member/private-page') {
            $content = \App\View\MemberScreenView::memberPage($data['page'], $data['path']);
        } elseif ($view === 'member/downloads') {
            $content = \App\View\MemberScreenView::memberDownloads(
                $data['website'], $data['path'], $data['csrf'], $data['admitted'],
                $data['files'] ?? [], $data['pages'] ?? [], $data['notice'],
            );
        } else {
            ob_start();
            try { require $root . '/views/' . $view . '.php';$content = (string) ob_get_contents(); } finally { ob_end_clean(); }
        }
        if ($view === 'admin/customer-preview') { return str_replace('<main>', '<main><p>Synthetic preview fixture. No customer access was used.</p>', $content); }
        if (str_starts_with($view, 'member/')) { return str_replace('<main ', '<aside class="container alert alert-warning mt-3">Synthetic member view. No live login or access-grant acceptance.</aside><main ', $content); }
        $content = '<div class="container"><p class="alert alert-warning">Synthetic ' . e($role) . ' view fixture. No live accounts, registrar, billing, mail or hosting acceptance.</p></div>' . $content;
        ob_start();
        try { require $root . '/views/layouts/app.php';return (string) ob_get_contents(); } finally { ob_end_clean(); }
    };
    $save = static function (string $id, string $html, array $metadata) use ($directory, &$entries): void {
        $file = $id . '.html';
        if (file_put_contents($directory . '/' . $file, $html, LOCK_EX) === false) { throw new RuntimeException('Fixture write failed.'); }
        $entries[] = ['id' => $id, 'file' => $file, 'sha256' => hash('sha256', $html), 'status' => 'synthetic-rendered-fixture', ...$metadata];
    };
    $base += ['registrarHolds'=>['rows'=>[['operationId'=>51,'state'=>'unverified','jobId'=>null,'domain'=>null],
        ['operationId'=>50,'state'=>'uncertain','jobId'=>42,'domain'=>'example.test']], 'nextBefore'=>null],
        'registrarHoldBefore'=>null, 'registrarHoldNotice'=>''];
    $routes = [
        ['/', 'home', 'public'], ['/login', 'auth/login', 'public'], ['/register', 'auth/register', 'public'],
        ['/forgot-password', 'auth/forgot-password', 'public'], ['/reset-password', 'auth/reset-password', 'public'],
        ['/websites', 'customer/websites', 'customer'], ['/services/{id}/switch-website', 'customer/websites', 'customer'],
        ['/dashboard', 'customer/dashboard', 'customer'], ['/account', 'customer/profile', 'customer'], ['/catalog', 'customer/catalog', 'customer'],
        ['/billing/invoices/{id}', 'customer/invoice-details', 'customer'],
        ['/trials/{id}', 'customer/signup-trial', 'customer'],
        ['/support/services/{id}', 'support/service', 'customer'],
        ['/support/services/{id}/pages/{pageId}', 'support/draft', 'customer'],
        ['/templates/{id}/preview', 'builder-preview', 'customer'],
        ['/admin/staff', 'admin/staff', 'admin'], ['/admin/support', 'admin/support-inbox', 'admin'],
        ['/admin/platform-settings', 'admin/platform-settings', 'admin'],
        ['/admin/trial-offers', 'admin/trial-offers', 'admin'],
        ['/services/{id}', 'customer/service-detail', 'customer'], ['/services/{id}/builder', 'customer/builder-index', 'customer'],
        ['/services/{id}/builder/releases', 'customer/builder-publication', 'customer'],
        ['/services/{id}/builder/pages/create', 'customer/builder-page-form', 'customer'],
        ['/services/{id}/builder/pages/{pageId}', 'customer/builder-page-form', 'customer'],
        ['/services/{id}/builder/pages/{pageId}/preview', 'builder-preview', 'customer'],
        ['/admin', 'admin/dashboard', 'admin'], ['/admin/customers', 'admin/customers', 'admin'],
        ['/admin/customers/new', 'admin/customer-new', 'admin'], ['/admin/customers/{id}', 'admin/customer-detail', 'admin'],
        ['/admin/customer-preview', 'admin/customer-preview', 'admin'], ['/admin/products', 'admin/products', 'admin'],
        ['/admin/mail/failed-mailboxes', 'admin/failed-mailboxes', 'admin'],
        ['/admin/templates', 'admin/templates', 'admin'], ['/admin/services', 'admin/services', 'admin'],
        ['/admin/services/{id}', 'admin/service-detail', 'admin'], ['/admin/jobs', 'admin/jobs', 'admin'],
        ['/admin/jobs/{id}', 'admin/job-detail', 'admin'], ['/admin/audit', 'admin/audit', 'admin'],
        ['/admin/certificates/expiring', 'admin/certificate-expiry', 'admin'],
        ['/admin/registrar-holds', 'admin/registrar-holds', 'admin'],
        ['/admin/domains/expiring', 'admin/domain-expiry', 'admin'],
        ['/services/{id}/builder/blog-layout', 'customer/blog-layout', 'customer'],
        ['/services/{id}/builder/blog-layout/preview', 'customer/blog-index-preview', 'customer'],
        ['/services/{id}/articles', 'customer/articles-index', 'customer'],
        ['/services/{id}/articles/planner', 'customer/article-planner', 'customer'],
        ['/services/{id}/articles/time-preview', 'customer/article-time-preview', 'customer'],
        ['/services/{id}/articles/topics', 'customer/article-topics', 'customer'],
        ['/services/{id}/articles/new', 'customer/article-editor', 'customer'],
        ['/services/{id}/articles/{articleId}/versions/{version}', 'customer/article-version', 'customer'],
        ['/services/{id}/articles/{articleId}/preview', 'customer/article-preview', 'customer'],
        ['/services/{id}/articles/{articleId}/release', 'customer/blog-release-review', 'customer'],
        ['/services/{id}/articles/{articleId}', 'customer/article-editor', 'customer'],
        ['/services/{id}/forum', 'customer/forum-index', 'customer'],
        ['/services/{id}/forum/appearance-preview', 'customer/forum-appearance-preview', 'customer'],
        ['/services/{id}/forum/categories/new', 'customer/forum-category', 'customer'],
        ['/services/{id}/forum/categories/{categoryId}', 'customer/forum-category', 'customer'],
        ['/services/{id}/forum/threads', 'customer/forum-threads', 'customer'],
        ['/services/{id}/forum/categories/{categoryId}/threads/new', 'customer/forum-thread', 'customer'],
        ['/services/{id}/forum/threads/{threadId}', 'customer/forum-thread', 'customer'],
        ['/services/{id}/forum/threads/{threadId}/replies', 'customer/forum-replies', 'customer'],
        ['/services/{id}/forum/threads/{threadId}/replies/{replyId}/moderation', 'customer/forum-reply-decision', 'customer'],
        ['/services/{id}/forum/threads/{threadId}/move', 'customer/forum-thread-move', 'customer'],
        ['/services/{id}/forum/reports', 'customer/forum-reports', 'customer'],
        ['/services/{id}/forum/threads/{threadId}/report', 'customer/forum-report', 'customer'],
        ['/services/{id}/forum/reports/{reportId}', 'customer/forum-report', 'customer'],
        ['/services/{id}/store/products', 'customer/store-product-list', 'customer'],
        ['/services/{id}/store/products/sheet-preview', 'customer/store-product-sheet', 'customer'],
        ['/services/{id}/store/products/new', 'customer/store-product-editor', 'customer'],
        ['/services/{id}/store/products/{productId}/preview', 'customer/store-product-preview', 'customer'],
        ['/services/{id}/store/products/{productId}', 'customer/store-product-editor', 'customer'],
        ['/services/{id}/store/products/{productId}/variants', 'customer/store-variant-list', 'customer'],
        ['/services/{id}/store/products/{productId}/stock-count', 'customer/store-stock-count', 'customer'],
        ['/services/{id}/store/products/{productId}/stock-count/receipts/{operationKey}', 'customer/store-stock-count', 'customer'],
        ['/services/{id}/store/products/{productId}/variants/new', 'customer/store-variant-editor', 'customer'],
        ['/services/{id}/store/products/{productId}/variants/{variantId}', 'customer/store-variant-editor', 'customer'],
        ['/services/{id}/store/products/{productId}/variants/{variantId}/stock-history', 'customer/store-stock-history', 'customer'],
        ['/services/{id}/store/settings', 'customer/store-settings', 'customer'],
        ['/services/{id}/store/estimates', 'customer/store-estimate-index', 'customer'],
        ['/services/{id}/store/estimates/new', 'customer/store-estimate-new', 'customer'],
        ['/services/{id}/store/estimates/{estimateId}', 'customer/store-estimate-detail', 'customer'],
        ['/services/{id}/store/estimates/{estimateId}/items/new', 'customer/store-estimate-add', 'customer'],
        ['/services/{id}/store/estimates/{estimateId}/items/{lineId}/review', 'customer/store-estimate-review', 'customer'],
        ['/services/{id}/store/estimates/{estimateId}/items/{lineId}/remove', 'customer/store-estimate-remove', 'customer'],
        ['/services/{id}/store/estimates/{estimateId}/copies/{copyId}', 'customer/store-estimate-copy', 'customer'],
        ['/services/{id}/store/estimates/{estimateId}/copies/{copyId}/reuse', 'customer/store-estimate-reuse', 'customer'],
        ['/services/{id}/store/quotes', 'customer/store-quotes', 'customer'],
        ['/services/{id}/store/quotes/{draftId}', 'customer/store-quote-detail', 'customer'],
        ['/services/{id}/store/products/{productId}/quote', 'customer/store-quote-editor', 'customer'],
        ['/services/{id}/store/products/{productId}/variants/{variantId}/quote', 'customer/store-quote-editor', 'customer'],
        ['/services/{id}/paid-access', 'customer/paid-access-index', 'customer'],
        ['/services/{id}/paid-access/member-downloads', 'customer/member-downloads', 'customer'],
        ['/services/{id}/paid-access/private-pages', 'customer/private-pages', 'customer'],
        ['/services/{id}/paid-access/private-pages/{pageId}', 'customer/private-pages', 'customer'],
        ['/services/{id}/paid-access/new', 'customer/paid-access-editor', 'customer'],
        ['/services/{id}/paid-access/{offerId}/review', 'customer/paid-access-review', 'customer'],
        ['/services/{id}/paid-access/{offerId}', 'customer/paid-access-editor', 'customer'],
        ['/services/{id}/forms/retention-preview', 'customer/forms-retention-preview', 'customer'],
        ['/services/{id}/forms', 'customer/messages-index', 'customer'],
        ['/services/{id}/statistics', 'customer/statistics', 'customer'],
        ['/services/{id}/media', 'customer/media-index', 'customer'],
        ['/services/{id}/forms/email-settings', 'customer/email-alert-settings', 'customer'],
        ['/services/{id}/forms/{submissionId}', 'customer/message-detail', 'customer'],
        ['/my-access/{portalKey}', 'member/downloads', 'public'],
        ['/my-access/{portalKey}/pages/{pageId}', 'member/private-page', 'public'],
    ];
    $builderSectionScreens = screenshot_builder_section_screens();
    $builderProjectScreens = screenshot_builder_project_preview_screens();
    $ownedFixtureSources[] = 'tests/Browser/screenshot-builder-project-preview-contexts.php';
    $ownedFixtureSources[] = 'tests/Browser/screenshot-builder-design-contexts.php';
    $controllerExtensions += $builderProjectScreens['routes'];
    $forumPublicationScreens = screenshot_forum_publication_screens();
    $mediaDescriptionScreens = screenshot_media_description_screens();
    array_push($ownedFixtureSources, 'tests/Browser/screenshot-media-description-contexts.php', 'tests/Browser/screenshot-owned-images.mjs', 'public/assets/media-descriptions.css');
    $controllerExtensions += $mediaDescriptionScreens['routes'];
    array_push($ownedImages, ...$mediaDescriptionScreens['images']);
    $operatorAlertScreens = screenshot_operator_alert_screens();
    $blogBodyScreens = screenshot_blog_body_screens();
    array_push($ownedFixtureSources, 'tests/Browser/screenshot-blog-body-contexts.php', 'tests/Browser/screenshot-owned-images.mjs', 'public/assets/article-body.css');
    $controllerExtensions += $blogBodyScreens['routes'];
    array_push($ownedImages, ...$blogBodyScreens['images']);
    $storeCatalogScreens = screenshot_store_catalog_screens();
    $variantBatchScreens = screenshot_store_variant_batch_screens();
    $ownedFixtureSources[] = 'tests/Browser/screenshot-store-variant-batch-contexts.php';
    $ownedFixtureSources[] = 'public/assets/store-variant-batch.css';
    $controllerExtensions += $variantBatchScreens['routes'];
    array_push($ownedImages, ...$variantBatchScreens['images']);
    $connectionScreens = screenshot_site_connection_screens();
    $paidMemberScreens = screenshot_paid_member_screens();
    $stockCountContexts = screenshot_store_stock_count_contexts($base);
    $forumThreadVersionScreens = screenshot_forum_thread_version_screens();
    $imageAssets = [];
    foreach ($storeCatalogScreens['images'] as $image) {
        $file = 'catalog-photo-' . $image['sha256'] . '.' . $image['extension'];
        if (file_put_contents($directory . '/' . $file, $image['bytes'], LOCK_EX) === false) { throw new RuntimeException('Synthetic image write failed.'); }
        $imageAssets[] = ['path' => $image['path'], 'file' => $file, 'mime' => $image['mime'], 'sha256' => $image['sha256'],
            'status' => 'synthetic-approved-image-fixture'];
    }
    foreach ($builderSectionScreens['images'] as $image) {
        $file = 'builder-photo-' . $image['sha256'] . '.' . $image['extension'];
        if (file_put_contents($directory . '/' . $file, $image['bytes'], LOCK_EX) === false) { throw new RuntimeException('Synthetic Builder photo write failed.'); }
        $imageAssets[] = ['origin'=>$image['origin'], 'path'=>$image['path'], 'file'=>$file, 'mime'=>$image['mime'], 'sha256'=>$image['sha256'],
            'status'=>'synthetic-builder-image-fixture'];
    }
    foreach ($ownedImages as $image) {
        if (!is_string($image['bytes']) || strlen($image['bytes']) < 1 || strlen($image['bytes']) > 2097152 || hash('sha256', $image['bytes']) !== $image['sha256']) { throw new RuntimeException('Frozen owned photo could not be verified.'); }
        $file = 'owned-photo-' . $image['sha256'] . '.' . $image['extension'];
        if (file_put_contents($directory . '/' . $file, $image['bytes'], LOCK_EX) === false) { throw new RuntimeException('Frozen owned photo write failed.'); }
        $metadata = ['path'=>$image['path'], 'file'=>$file, 'mime'=>$image['mime'], 'sha256'=>$image['sha256'], 'status'=>'synthetic-owned-image-fixture'];
        if (array_key_exists('origin', $image)) { $metadata['origin'] = $image['origin']; }
        $imageAssets[] = $metadata;
    }
    $controllerScreens = $forumPublicationScreens['routes'] + $operatorAlertScreens['routes'] + $storeCatalogScreens['routes'] + $connectionScreens['routes'] + $paidMemberScreens['routes'];
    $controllerScreens += $controllerExtensions + $builderSectionScreens['routes'];
    foreach ($controllerScreens as $controllerRoute => $controllerScreen) {
        $routes[] = [$controllerRoute, $controllerScreen['view'] ?? '', $controllerScreen['role']];
    }
    $routes[] = ['/designs/{key}/preview', 'builder-preview', 'public'];
    $routes[] = ['/designs/{key}/review', 'public/design-review', 'public'];
    foreach ($routes as $i => [$route, $view, $role]) {
        if (isset($controllerScreens[$route])) {
            $screen = $controllerScreens[$route];
            $metadata = ['kind' => 'route', 'route' => $route, 'role' => $role,
                'renderer' => 'actual application controllers on disposable SQL',
                'authentication' => 'synthetic injected identities; not live login acceptance'];
            if (isset($screen['view'])) { $metadata['view'] = $screen['view']; }
            foreach (['preview_path','capture_preview_path'] as $previewField) { if (isset($screen[$previewField])) { $metadata[$previewField] = $screen[$previewField]; } }
            $save('page-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), $screen['html'], $metadata);
            continue;
        }
        $data = screenshot_workspace_context($view, $route, $base);
        if (in_array($view, ['auth/register', 'auth/login'], true)) {
            // Exercise the plan picker through the actual public auth views.
            $data['signup_plan_id'] = '22';
            $data['signup_plan'] = [
                'selected' => ['id'=>22, 'name'=>'Starter', 'product'=>'Synthetic Website Hosting',
                    'storage'=>10, 'builder'=>true, 'price'=>'12.00'],
                'alternatives' => [['id'=>23, 'name'=>'Plus', 'product'=>'Synthetic Website Hosting',
                    'storage'=>25, 'builder'=>true, 'price'=>'22.00']],
                'approval' => false,
            ];
        }
        if ($view === 'admin/dashboard') {
            $data['metrics']['services'] = 9;
            $data['metrics']['customers'] = 2;
            $data['websiteLaunchCounts'] = ['failed'=>1, 'verification'=>2, 'preparing'=>1, 'payment'=>1];
        }
        if ($view === 'customer/forms-retention-preview') {
            $data += ['serviceId'=>10, 'cutoff'=>'2026-12-05',
                'counts'=>['older'=>12,'clear'=>9,'needsReview'=>3,'inbox'=>7,'archive'=>5,'inboxNeedsReview'=>1,'archiveNeedsReview'=>2],
                'historyThrough'=>'2026-12-04', 'notice'=>null];
        }
        if ($view === 'customer/store-product-sheet') {
            $data += ['site'=>['name'=>'Synthetic Store'], 'productsPath'=>'/services/10/store/products',
                'sheetText'=>'', 'previewing'=>false, 'hasIssues'=>false, 'rows'=>[], 'notice'=>''];
        }
        if ($view === 'customer/service-detail') {
            $data['service']['events'] = [
                ['event_type'=>'backup_completed', 'message'=>'Builder content and settings were saved.', 'created_at'=>'2026-12-07 12:00:00'],
                ['event_type'=>'dns_ready', 'message'=>'The expected nameservers are recorded.', 'created_at'=>'2026-12-06 17:12:00'],
            ];
        }
        if ($view === 'customer/store-stock-count') {
            $state = str_ends_with($route, '/receipts/{operationKey}') ? 'receipt' : 'entry';
            $data = $stockCountContexts[$state]['data'];
        }
        if ($view === 'admin/certificate-expiry') {
            $data += ['total'=>1, 'page'=>1, 'lastPage'=>1, 'records'=>[
                ['id'=>14,'serviceId'=>10,'domain'=>'demo.example.invalid','expired'=>false,'expiresAt'=>'2026-12-11 10:00:00',
                    'renewalJobId'=>41,'renewalFailedAt'=>'2026-12-08 03:10:00'],
            ]];
        }
        if ($view === 'admin/domain-expiry') {
            $data = array_replace($data, ['total'=>31, 'page'=>1, 'lastPage'=>2, 'records'=>[
                ['id'=>31,'serviceId'=>10,'name'=>'expired.example.invalid','date'=>'2026-12-07','past'=>true,'refreshFailed'=>true],
            ]]);
        }
        if ($view === 'customer/article-topics') {
            // Render saved draft/topic context only; never dispatch review or confirmation.
            $data = array_replace($data, [
                'query' => App\Services\BlogTopicQuery::fromInput([]),
                'notice' => '', 'review' => null, 'selection' => [], 'topicAction' => 'assign',
                'destination' => '', 'actionsAllowed' => false, 'articleCount' => 1, 'topicCount' => 1,
                'unclassifiedCount' => 0, 'topics' => [['label' => 'Synthetic topic', 'count' => 1]],
                'nextTopicAfter' => null, 'matchingCount' => 1, 'nextBefore' => null,
                'articles' => [[
                    'id' => 1, 'title' => 'Synthetic draft', 'topic' => 'Synthetic topic', 'revision' => 1,
                    'summary' => '', 'activePlan' => false, 'stalePlan' => false, 'pendingApproval' => false,
                    'selectable' => true,
                ]],
            ]);
        }
        if ($view === 'admin/failed-mailboxes') {
            $data += ['invalidCursor'=>false, 'before'=>null, 'nextBefore'=>null, 'rows'=>[
                ['id'=>14,'serviceId'=>10,'address'=>'sample@example.invalid','customer'=>'Synthetic customer',
                    'service'=>'Example email','updated'=>'2026-12-07 10:00:00'],
            ]];
        }
        if ($view === 'admin/trial-offers') {
            $data['offers'] = [[
                'id' => 1, 'product_name' => 'Synthetic website hosting', 'name' => 'Monthly fixture plan',
                'price_monthly' => '19.00', 'currency' => 'USD', 'enabled' => false,
                'revision' => 0, 'eligible' => true, 'trial_days' => 14,
            ]];
        }
        if ($view === 'admin/customer-detail') {
            $data['customer']['invoices'] = [
                ['id'=>41,'order_type'=>'renewal','status'=>'paid','total_amount'=>'19.00','due_at'=>'2026-12-10',
                    'billed_service_id'=>10,'billed_service_name'=>'Synthetic website service'],
                ['id'=>42,'order_type'=>'initial','status'=>'unpaid','total_amount'=>'12.51','due_at'=>'2026-12-11'],
            ];
        }
        if ($view === 'admin/service-detail') {
            $data['service']['id'] = 10;
            $data['service']['customer_id'] = 1;
        }
        if ($role === 'admin' && str_starts_with($view, 'admin/') && !in_array($view, ['admin/support-inbox', 'admin/customer-preview'], true)) {
            // Populate real staff tables with disposable, explicitly synthetic data.
            $data['customers'] = [['id'=>1,'name'=>'Synthetic organization with a longer name','billing_email'=>'synthetic-accounts@example.invalid','status'=>'active','service_count'=>2]];
            $data['services'] = [array_replace($service, ['status'=>'active','billing_status'=>'paid','updated_at'=>'2026-10-27 00:00:00']),
                array_replace($service, ['id'=>11,'status'=>'suspended','billing_status'=>'unpaid','updated_at'=>'2026-10-27 00:00:00','suspension_reason'=>'Synthetic hold for visual review'])];
            $data['jobs'] = [array_replace($job, ['status'=>'failed','attempts'=>2,'reserved_by'=>'synthetic-worker-for-rendering-only',
                'last_error'=>'Synthetic failed operation: no provider was contacted.'])];
            $data['job'] = $data['jobs'][0];
            $data['entries'] = [['id'=>1,'actor_name'=>'Synthetic operator','action'=>'synthetic.visual_review','entity_type'=>'service','entity_id'=>10,
                'context_json'=>'{"fixture":"read-only display with a longer context value"}','created_at'=>'2026-10-27 00:00:00']];
            $data['customer']['services'] = $data['services'];
            $data['customer']['invoices'] = [['id'=>1,'order_type'=>'initial','status'=>'unpaid','total_amount'=>'12.00','due_at'=>'2026-10-27 00:00:00']];
            $data['service']['dns_records'] = [['zone_name'=>'synthetic.example.invalid','type'=>'TXT','host'=>'synthetic.example.invalid',
                'value'=>'synthetic-display-value-that-does-not-represent-a-provider-record']];
            $data['service']['website'] = ['publish_status'=>'draft','site_path'=>'/synthetic/held-output',
                'pages'=>[['title'=>'Synthetic homepage','slug'=>'synthetic-homepage','is_homepage'=>1]]];
            $data['paymentHistory'] = ['available'=>true,'rows'=>[['month'=>'2026-09','label'=>'Sep 2026','payment_count'=>2,'amount_cents'=>2400],
                ['month'=>'2026-10','label'=>'Oct 2026','payment_count'=>1,'amount_cents'=>1200]]];
        }
        if ($view === 'admin/customer-detail') {
            $data['invoiceServiceRecord'] = ['id'=>10,'name'=>'Synthetic website service'];
            $data['customer']['id'] = 1;
            $data['customer']['invoices'] = [['id'=>41,'order_type'=>'renewal','status'=>'paid','total_amount'=>'19.00','due_at'=>'2026-12-10',
                'billed_service_id'=>10,'billed_service_name'=>'Synthetic website service']];
        }
        if ($view === 'admin/service-detail') {
            $data['service']['certificates'] = [[
                'id'=>47,'common_name'=>'synthetic.example.invalid','provider'=>'acme-dns01-certbot','status'=>'active',
                'issued_at'=>'2020-01-01 08:00:00','expires_at'=>'2020-04-01 08:00:00',
                'last_error'=>'SYNTHETIC_PRIVATE_CERTIFICATE_PROVIDER_OUTPUT',
            ]];
            // Render the held/running restore partial without dispatching any recovery action.
            $data['service']['backup_restores'] = [[
                'backup_id' => 1, 'status' => 'running', 'created_at' => '2026-10-27 00:00:00',
                'requested_by_name' => 'Synthetic admin', 'started_at' => '2026-10-27 00:01:00',
                'completed_at' => null, 'notes' => null, 'last_error' => null,
            ]];
            $data['service']['provisioning_steps'] = [[
                'service_id' => $data['service']['id'], 'job_id' => 39, 'step_key' => 'filesystem.ensure_site_structure',
                'status' => 'failed', 'message' => 'synthetic-private-provisioning-output',
                'started_at' => '2026-10-27 00:00:00', 'completed_at' => '2026-10-27 00:00:03',
            ]];
        }
        if ($view === 'support/service') {
            $data = array_merge($data, ['service' => ['name' => 'Synthetic website', 'product_name' => 'Website hosting', 'plan_name' => 'Starter', 'status' => 'active'],
                'switched' => true, 'pages' => [['id' => 1, 'title' => 'Synthetic homepage']], 'serviceId' => 1]);
        }
        if ($view === 'support/draft') {
            $data = array_merge($data, ['serviceId' => 1, 'pageId' => 1, 'editor' => [
                'title' => 'Synthetic homepage', 'revision' => 1, 'fields' => ['fixture-title' => ['label' => 'Heading', 'value' => 'Synthetic heading', 'limit' => 80]],
            ]]);
        }
        if ($view === 'admin/staff') {
            $data = array_merge($data, ['staff'=>[['id'=>1,'name'=>'Synthetic owner','email'=>'owner@example.invalid','staff_role'=>'Original owner','is_active'=>1]],
                'unavailable'=>false,'after'=>0,'next'=>null]);
        }
        if ($view === 'admin/platform-settings') {
            $state = ['label'=>'Not configured · synthetic fixture','canReplace'=>true];
            $data = array_merge($data, ['platformName'=>'Synthetic SiteCritter','platformEnvironment'=>'fixture','namesiloMarkup'=>'10.00','namesiloExampleRates'=>[
                'Registration'=>['cost'=>'10.05','estimate'=>'11.06','fetched_at'=>'2026-12-01 11:00 UTC'],
                'Renewal'=>['cost'=>'11.95','estimate'=>'13.15','fetched_at'=>'2026-12-01 11:00 UTC'],
                'Transfer'=>['cost'=>'10.40','estimate'=>'11.44','fetched_at'=>'2026-12-01 11:00 UTC'],
            ],
                'canManageGrants'=>true,'pixabayCredential'=>$state,'namesiloCredential'=>$state,'stripePaymentsCredential'=>$state,'stripeWebhookCredential'=>$state]);
        }
        if ($view === 'admin/support-inbox') {
            $shell = file_get_contents($root.'/public/support/index.html');
            if (!is_string($shell) || substr_count($shell,'<!-- support-inbox-content:start -->')!==1 || substr_count($shell,'<!-- support-inbox-content:end -->')!==1) {
                throw new RuntimeException('Shipped support shell markers missing.');
            }
            $start = strpos($shell,'<!-- support-inbox-content:start -->')+strlen('<!-- support-inbox-content:start -->');
            $data['supportInboxMarkup'] = substr($shell,$start,strpos($shell,'<!-- support-inbox-content:end -->')-$start);
            $data['staffSupportInbox'] = true;
        }
        if ($view === 'admin/customer-new') {
            $data = array_merge($data, ['name' => '', 'billingEmail' => '', 'errors' => [], 'customerFormNonce' => 'synthetic-form-marker']);
        }
        if ($view === 'customer/websites') {
            // Render both route shapes with the real directory view and synthetic service data.
            $switching = $route !== '/websites';
            $data['directory'] = [
                'source' => $switching ? 10 : null, 'query' => '', 'tool' => $switching ? 'builder' : 'overview',
                'label' => $switching ? 'Edit website' : 'Overview',
                'from_tool' => $switching ? 'builder' : 'overview',
                'back_url' => $switching ? '/services/10/builder' : '/dashboard#websites',
                'back_label' => $switching ? 'Back to Builder' : 'All services',
                'choices' => ['overview' => 'Overview', 'builder' => 'Edit website'],
                'newer' => null, 'older' => null, 'notice' => '',
                'sites' => [
                    ['id'=>10, 'name'=>'Synthetic Garden', 'domain'=>'garden.example.test',
                        'service'=>'Synthetic Garden', 'status'=>'Active', 'state'=>'active', 'builder'=>true, 'shortcut'=>$switching ? '/builder' : null],
                    ['id'=>11, 'name'=>'Synthetic Studio', 'domain'=>'studio.example.test',
                        'service'=>'Synthetic Studio', 'status'=>'Active', 'state'=>'active', 'builder'=>true, 'shortcut'=>$switching ? '/builder' : null],
                ],
            ];
        }
        if ($view === 'customer/signup-trial') {
            // Display synthetic terms only; neither trial action is dispatched.
            $data = array_merge($data, ['planId'=>1, 'identity'=>'synthetic-review-only', 'terms'=>[
                'product_name'=>'Synthetic Website Hosting', 'plan_name'=>'Synthetic Trial',
                'trial_days'=>14, 'paid_amount'=>'12.00', 'terms_sha256'=>str_repeat('a', 64),
            ]]);
        }
        if ($view === 'customer/article-planner') {
            // Render the real customer view without dispatching either planner POST.
            $data = array_merge($data, [
                'query' => App\Services\BlogPlannerQuery::fromInput(['month'=>'2030-04', 'timezone'=>'UTC'], new DateTimeImmutable('2030-04-05T00:00:00Z')),
                'notice'=>'', 'review'=>null, 'plans'=>[], 'total'=>0, 'drafts'=>[], 'nextAfter'=>null,
                'nextDraftBefore'=>null, 'plannerActionsAllowed'=>true, 'shiftDays'=>'7', 'workspaceSection'=>'articles',
            ]);
        }
        if ($view === 'home') {
            $data['comparison'] = \App\Services\PublicPlanComparison::fromPlans($data['plans']);
        }
        if ($view === 'customer/invoice-details') {
            $data = array_merge($data, [
                'invoiceNumber'=>130, 'invoiceStatus'=>'unpaid', 'invoiceTotal'=>'19.00', 'currency'=>'USD',
                'dueAt'=>'2026-12-10 00:00:00', 'paidAt'=>'', 'linesLimited'=>false,
                'lines'=>[['description'=>'Synthetic website hosting', 'amount'=>'10.00'],
                    ['description'=>'Synthetic business email (2 inboxes)', 'amount'=>'9.00']],
            ]);
        }
        if ($view === 'customer/dashboard') {
            // Share the saved homepage and its revision with the embedded preview capture.
            $home = $builder->pageForCustomerService(1, (int) $service['id'], $fixture->homePageId)['page'];
            $data['services'] = [array_replace($service, [
                'status' => 'active', 'builder_enabled' => 1,
                'website' => array_replace($context['website'], [
                    'service_id' => $service['id'], 'builder_enrolled' => 1, 'publish_status' => 'draft',
                    'pages' => [array_intersect_key($home, array_flip(['id', 'title', 'is_homepage', 'updated_at']))],
                ]),
            ])];
            $data['recentDesigns'] = App\Services\DashboardRecentPages::forCustomer($pdo, 1, $data['services'], '', '');
            if (empty($data['recentDesigns'][0]['revision'])) {
                throw new RuntimeException('The saved dashboard preview must reference the fixture homepage.');
            }
            $data['subscriptions'] = [[
                'product_name' => 'Business Email', 'plan_name' => 'Synthetic inbox plan',
                'status' => 'active', 'service_status' => 'active',
                'current_amount' => '12.51', 'currency' => 'USD', 'billing_interval' => 'month', 'interval_count' => 1,
                'billing_model' => 'email_per_inbox_month', 'billing_unit_amount' => '4.17', 'billing_quantity' => 3,
                'current_period_ends_at' => '2026-12-15 00:00:00', 'next_invoice_at' => '2026-12-15 00:00:00',
            ]];
        }
        if ($view === 'admin/customer-preview') {
            $data = array_merge($data, ['name' => 'Synthetic Customer', 'expires' => '12:10:00 UTC', 'services' => [], 'invoices' => []]);
        }
        if ($view === 'customer/builder-index') { $data = array_merge($data, $context, ['builder_content_export_allowed' => true]); }
        if ($view === 'customer/builder-publication') {
            $data = array_merge($data, $context, ['redirect_state' => ['revision' => 0, 'rules_text' => '', 'omitted_json' => '[]', 'selected_release_id' => null],
                'releases' => [], 'suggestions' => [], 'candidate' => null, 'release_error' => 'Synthetic review only. No publication destination is bound.',
                'publication_error' => null, 'publication_notice' => null, 'submitted' => null]);
        }
        if ($view === 'customer/builder-page-form') {
            $data = array_merge($data, str_ends_with($route, '/create') ? $builder->createPageDraftForCustomerService(1, 10) : $builder->pageForCustomerService(1, 10, $fixture->homePageId));
            $data['mode'] = str_ends_with($route, '/create') ? 'create' : 'edit';
            // Exercise both editor variants with synthetic data and no publication destination.
            $data['website']['checked_release_binding'] = $data['mode'] === 'edit';
            $data['pixabay'] = ['enabled' => false, 'query' => '', 'error' => null, 'results' => []];
        }
        $metadata = ['kind' => 'route', 'route' => $route, 'view' => $view, 'role' => $role, 'authentication' => 'injected-view-role-not-login-proof'];
        if ($view === 'public/design-review') {
            $public = new App\Application(['paths' => ['views' => $root . '/views']]);
            $request = new App\Http\Request('GET', '/designs/flowers/review', [], [], '', []);
            $request->setRouteParams(['key' => 'flowers']);
            $response = (new App\Controllers\HomeController($public))->designReview($request);
            $html = (new ReflectionProperty($response, 'body'))->getValue($response);
            $metadata['renderer'] = 'actual public layout review with the matching sample preview';
        } elseif ($view === 'builder-preview') {
            if ($route === '/designs/{key}/preview') {
                $public = new App\Application(['url' => 'http://screenshots.invalid']);
                $html = $public->builder()->publicDesignPreview('flowers');
                if ($html === null) { throw new RuntimeException('Built-in page design unavailable.'); }
                $metadata['renderer'] = 'actual-publicDesignPreview; built-in page without a website';
            } elseif ($route === '/templates/{id}/preview') {
                $template = $app->templates()->activeTemplates()[0];
                $template = $app->templates()->templateWithPages((int)$template['id']);
                if (!is_array($template)) { throw new RuntimeException('Synthetic template unavailable.'); }
                $html = $builder->templatePreview($template,null);
                if (!is_string($html)) { throw new RuntimeException('Synthetic template preview unavailable.'); }
                $metadata['renderer'] = 'actual-templatePreview; view fixture, no controller authorization claim';
            } else {
                $html = $builder->previewHtml(1, (int) $service['id'], $fixture->homePageId);
                $metadata['reviewed_revision'] = (int) $builder->pageForCustomerService(1, (int) $service['id'],
                    $fixture->homePageId)['page']['current_revision_id'];
            }
            $metadata['preview_path'] = strtr($route, ['{key}' => 'flowers', '{id}' => (string) $service['id'], '{pageId}' => (string) $fixture->homePageId]);
        } else {
            $html = $render($view, $data, $role);
        }
        $save('page-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), $html, $metadata);
    }
    $save('state-forum-publication-review', $forumPublicationScreens['review'],
        ['kind' => 'state', 'view' => 'customer/forum-publication-review', 'role' => 'customer']);
    $save('state-builder-project-download-blocked',
        $render('customer/builder-project-download-blocked', ['serviceId' => (int) $service['id']], 'customer'),
        ['kind' => 'error', 'view' => 'customer/builder-project-download-blocked', 'role' => 'customer']);
    $save('state-builder-first-visit', screenshot_empty_builder(),
        ['kind' => 'state', 'view' => 'customer/builder-index', 'role' => 'customer',
            'renderer' => 'direct owner with an active Builder service and no pages']);
    $designStates = screenshot_builder_design_states();
    $save('state-builder-design-website', $designStates['overview'],
        ['kind' => 'state', 'view' => 'customer/service-detail', 'role' => 'customer',
            'renderer' => 'owner service overview after saving and publishing a built-in design on disposable SQL']);
    $save('state-builder-release-changes',
        $render('customer/builder-publication', $designStates['review'], 'customer'),
        ['kind' => 'state', 'view' => 'customer/builder-publication', 'role' => 'customer',
            'renderer' => 'owner release review after editing only the shared footer on disposable SQL']);
    foreach ($builderProjectScreens['states'] as $state => $screen) {
        $save('state-' . $state, $screen['html'], ['kind'=>'state', 'role'=>$screen['role'], 'view'=>$screen['view'],
            'renderer'=>'actual owner Builder project preview on disposable SQL']);
    }
    foreach ($builderSectionScreens['states'] as $state => $screen) {
        $save('state-' . $state, $screen['html'],
            ['kind'=>'state', 'role'=>$screen['role'], 'view'=>$screen['view'],
                'renderer'=>'actual routed Builder section library on disposable SQL']);
    }
    foreach ($operatorAlertScreens['states'] as $state => $screen) {
        $save('state-operator-alert-' . $state, $screen['html'],
            ['kind' => 'state', 'view' => $screen['view'], 'role' => $screen['role']]);
    }
    foreach ($mediaDescriptionScreens['states'] as $state => $screen) {
        $save('state-media-description-' . $state, $screen['html'],
            ['kind'=>'state', 'role'=>$screen['role'], 'view'=>$screen['view'], 'renderer'=>'actual routed media descriptions on disposable SQL']);
    }
    foreach ($storeCatalogScreens['states'] as $state => $screen) {
        $metadata = ['kind' => 'state', 'role' => $screen['role']];
        if (isset($screen['view'])) { $metadata['view'] = $screen['view']; }
        $save('state-store-catalog-' . $state, $screen['html'], $metadata);
    }
    foreach ($blogBodyScreens['states'] as $state => $screen) {
        $save('state-blog-body-' . $state, $screen['html'],
            ['kind'=>'state', 'role'=>$screen['role'], 'view'=>$screen['view'], 'renderer'=>'actual routed structured Blog on disposable SQL']);
    }
    foreach ($connectionScreens['states'] as $state => $screen) {
        $save('state-site-connection-' . $state, $screen['html'],
            ['kind' => 'state', 'role' => $screen['role'], 'view' => $screen['view']]);
    }
    foreach ($variantBatchScreens['states'] as $state => $screen) {
        $save('state-variant-batch-' . $state, $screen['html'],
            ['kind'=>'state', 'role'=>$screen['role'], 'view'=>$screen['view'], 'renderer'=>'actual routed variant batch on disposable SQL']);
    }
    foreach ($paidMemberScreens['states'] as $state => $screen) {
        $save('state-paid-member-' . $state, $screen['html'],
            ['kind' => 'state', 'role' => $screen['role'], 'view' => $screen['view']]);
    }
    foreach (['review', 'paused', 'unavailable'] as $state) {
        $screen = $stockCountContexts[$state];
        $save('state-store-stock-count-' . $state, $render($screen['view'], $screen['data'], 'customer'),
            ['kind'=>'state', 'role'=>'customer', 'view'=>$screen['view'],
                'renderer'=>'actual PHP view with explicit synthetic DTO; no stock mutation acceptance claim']);
    }
    foreach ($forumThreadVersionScreens['states'] as $state => $screen) {
        $save('state-forum-thread-' . $state, $screen['html'],
            ['kind'=>'state', 'role'=>$screen['role'], 'view'=>$screen['view'],
                'renderer'=>'actual routed Forum history on disposable SQL']);
    }
    // The service page also renders a separate mailbox setup state. Include the real view
    // with saved synthetic settings so coverage observes its contextual help partial.
    $mailSetup = $base;
    $mailSetup['service'] = array_replace($service, [
        'id' => 11, 'name' => 'Synthetic email service', 'service_type' => 'email_service',
        'product_name' => 'Business Email', 'status' => 'active', 'email_accounts' => 2,
        'domains' => [
            ['id' => 22, 'domain_name' => 'secondary-mail.example.invalid', 'is_primary' => 0, 'status' => 'dns_ready', 'dns_target' => '192.0.2.10'],
            ['id' => 21, 'domain_name' => 'primary-mail.example.invalid', 'is_primary' => 1, 'status' => 'dns_ready', 'dns_target' => '192.0.2.10'],
        ],
    ]);
    $save('state-mail-connection-setup', $render('customer/service-detail', $mailSetup, 'customer'),
        ['kind' => 'error', 'view' => 'customer/service-detail', 'role' => 'customer']);
    // Preserve the first-time setup screen and separately render an owned mailbox
    // match with the actual return fields and its in-place save confirmation.
    $mailManage = $mailSetup;
    $mailManage['service']['mailboxes'] = [[
        'id' => 31, 'email_address' => 'billing@primary-mail.example.invalid', 'display_name' => 'Billing',
        'status' => 'active', 'quota_mb' => 1024, 'provisioned_at' => '2026-12-01 08:00:00',
        'mailbox_path' => '/synthetic/no-live-mailbox', 'last_error' => null, 'responder_enabled' => 0,
        'responder_subject' => '', 'responder_message' => '',
    ]];
    $mailManage['emailDirectoryFilters'] = App\Services\EmailDirectorySearch::apply($mailManage['service'], 'Billing', 'orders');
    $mailManage['mail_action_feedback'] = ['section' => 'business-email', 'type' => 'success',
        'message' => 'Autoresponder settings updated.', 'mailbox_id' => 31];
    $mailManageHtml = $render('customer/service-detail', $mailManage, 'customer');
    if (!str_contains($mailManageHtml, 'type="hidden" name="mailbox_search" value="Billing"')
        || !str_contains($mailManageHtml, 'type="hidden" name="forwarder_search" value="orders"')
        || !str_contains($mailManageHtml, 'Autoresponder settings updated.')) {
        throw new RuntimeException('Synthetic mailbox management state lacks return filters or confirmation.');
    }
    $save('state-mailbox-saved-feedback', $mailManageHtml,
        ['kind' => 'state', 'view' => 'customer/service-detail', 'role' => 'customer']);
    // Keep the standalone custom-site fixture and also cover the enrolled website's operations hub.
    $siteOperations = $base;
    $siteOperations['service'] = array_replace($service, [
        'status' => 'active', 'builder_enabled' => 1,
        'website' => array_replace($context['website'], [
            'builder_enrolled' => 1, 'publish_status' => 'draft', 'pages' => [], 'recent_submissions' => [],
        ]),
    ]);
    $save('state-website-content-hub', $render('customer/service-detail', $siteOperations, 'customer'),
        ['kind' => 'error', 'view' => 'customer/service-detail', 'role' => 'customer']);
    // Use the same saved homepage as the read-only preview route. List view also includes the contact page.
    $pdo->exec('ALTER TABLE domains ADD COLUMN customer_id INTEGER;
        ALTER TABLE domains ADD COLUMN is_primary INTEGER');
    foreach (['cards' => 'Home', 'list' => ''] as $layout => $search) {
        $query = ['view' => 'pages', 'layout' => $layout, 'q' => $search];
        $savedPages = App\Services\WebsiteDirectory::find($pdo, 1, new App\Http\Request('GET', '/websites', $query, [], '', []));
        if (count($savedPages['page_library']['pages'] ?? []) !== ($layout === 'cards' ? 1 : 2)) {
            throw new RuntimeException('Expected the saved Builder pages in the website directory.');
        }
        $save('state-saved-pages-' . $layout, $render('customer/websites', ['directory' => $savedPages], 'customer'),
            ['kind' => 'state', 'view' => 'customer/websites', 'role' => 'customer']);
    }
    $save('state-first-visit', $render('customer/dashboard', $base, 'customer'),
        ['kind' => 'state', 'view' => 'customer/dashboard', 'role' => 'customer']);
    $firstWebsite = $siteOperations['service'];
    $guide = new App\Services\OnboardingService();
    $firstWebsite['onboarding'] = $guide->serviceChecklist($firstWebsite);
    $firstDashboard = array_replace($base, ['services' => [$firstWebsite],
        'dashboard_onboarding' => $guide->dashboardSummary([$firstWebsite])]);
    $firstDashboard['dashboard_onboarding']['homepages'] = [['id' => 75, 'name' => 'Summer studio']];
    $save('state-first-homepage', $render('customer/dashboard', $firstDashboard, 'customer'),
        ['kind' => 'state', 'view' => 'customer/dashboard', 'role' => 'customer']);
    foreach (['pending', 'builder'] as $stage) {
        $ready = $stage === 'builder';
        $ordered = array_replace($firstWebsite, [
            'name'=>'Summer studio', 'status'=>$ready ? 'active' : 'awaiting_payment',
            'billing_status'=>$ready ? 'current' : 'unpaid', 'website'=>$ready ? $firstWebsite['website'] : null,
        ]);
        $ordered['onboarding'] = $guide->serviceChecklist($ordered);
        $orderDashboard = array_replace($base, [
            'services'=>[$ordered], 'stripe_checkout_enabled'=>true,
            'checkoutReturn'=>['payment'=>'success', 'checkout_invoice'=>'204'],
            'invoices'=>[[
                'id'=>204, 'order_type'=>'initial', 'status'=>$ready ? 'paid' : 'unpaid',
                'billed_service_id'=>$ordered['id'], 'billed_service_name'=>$ordered['name'],
                'billed_service_status'=>$ordered['status'], 'total_amount'=>'12.00', 'currency'=>'USD',
                'due_at'=>'2026-12-21 16:00:00', 'paid_at'=>$ready ? '2026-12-20 10:24:00' : null,
            ]],
        ]);
        $orderHtml = $render('customer/dashboard', $orderDashboard, 'customer');
        if (!str_contains($orderHtml, 'data-order-stage="' . $stage . '"')) {
            throw new RuntimeException('Customer order state missing from the dashboard.');
        }
        $save('state-order-' . $stage, $orderHtml, ['kind'=>'state', 'view'=>'customer/dashboard', 'role'=>'customer']);
    }
    $customOperations = $base;
    $customOperations['service'] = array_replace($service, ['status' => 'active', 'builder_enabled' => 0, 'website' => null]);
    $save('state-custom-website-operations', $render('customer/service-detail', $customOperations, 'customer'),
        ['kind' => 'error', 'view' => 'customer/service-detail', 'role' => 'customer']);
    $save('state-dormant-support-consent', $render('support/consent', ['grants'=>[],'now'=>1], 'customer'), ['kind'=>'error','view'=>'support/consent','role'=>'customer']);
    $save('state-support-code', $render('support/code', ['code'=>'synthetic-example-not-a-live-code','customerId'=>1], 'admin'), ['kind'=>'error','view'=>'support/code','role'=>'admin']);
    $save('state-support-unavailable', $render('support/unavailable', ['canEnd'=>true], 'admin'), ['kind'=>'error','view'=>'support/unavailable','role'=>'admin']);
    $save('error-404', $render('errors/404', $base, 'public'), ['kind' => 'error', 'route' => '/missing-fixture-page', 'view' => 'errors/404', 'role' => 'public']);
    foreach (['articles-unavailable','forum-unavailable','messages-unavailable','paid-access-unavailable','store-products-unavailable','store-stock-worksheet-unavailable','store-stock-history-unavailable','store-quote-variant-picker','statistics-error','builder-support-widget','media-unavailable','store-estimate-recovery','store-estimate-unavailable'] as $name) {
        $view = 'customer/' . $name;
        $save('state-' . $name, $render($view, screenshot_workspace_context($view, '', $base), 'customer'), ['kind'=>'error','view'=>$view,'role'=>'customer']);
    }
    $formsExportUnavailable = 'customer/messages-export-unavailable';
    $save('state-forms-export-unavailable', $render($formsExportUnavailable, [
        'back' => '/services/10/forms?received_from=2026-12-01',
        'notice' => 'This selection is too large. Narrow it by date or search, then download again. No messages were downloaded.',
    ], 'customer'), ['kind' => 'error', 'view' => $formsExportUnavailable, 'role' => 'customer']);
    $inboxView = 'customer/messages-index';
    $formPages = \App\Services\FormInboxSources::read($pdo, 1, 10, 20, withTotals: true);
    if (!$formPages?->pages) {
        throw new RuntimeException('Missing synthetic form pages.');
    }
    $newInbox = array_replace(screenshot_workspace_context($inboxView, '', $base), [
        'messages' => [], 'folderCounts' => ['inbox' => 0, 'archive' => 0],
        'canBrowseForms' => true, 'formSources' => $formPages,
    ]);
    foreach (['welcome' => null, 'pages' => 1] as $state => $start) {
        $save('state-forms-' . $state, $render($inboxView, ['formPageStart' => $start] + $newInbox, 'customer'),
            ['kind' => 'state', 'view' => $inboxView, 'role' => 'customer']);
    }
    $templateInventory = [];
    foreach ($app->templates()->activeTemplates() as $template) {
        $id = (int) $template['id'];$builder->applyTemplate(1, 10, $id, null);
        $pages = $builder->websiteForCustomerService(1, 10)['website']['pages'];
        $expected = $app->templates()->templateWithPages($id)['pages'];
        $identity = static function (array $rows): array {
            $values = array_map(static fn (array $row): string => (string) $row['slug'] . '|' . (string) $row['title'], $rows);
            sort($values);return $values;
        };
        if ($identity($pages) !== $identity($expected)) { throw new RuntimeException('Template page inventory mismatch.'); }
        $templateInventory[] = ['id' => $id, 'name' => $template['name'], 'page_count' => count($pages)];
        foreach ($pages as $page) {
            $save('template-' . $id . '-page-' . (int) $page['id'], $builder->previewHtml(1, 10, (int) $page['id']),
                ['kind' => 'template', 'template_id' => $id, 'template_name' => $template['name'], 'page_title' => $page['title'], 'slug' => $page['slug'],
                    'route' => '/services/{id}/builder/pages/{pageId}/preview', 'role' => 'customer', 'renderer' => 'actual-seedDefaults-applyTemplate-previewHtml']);
        }
    }
    $viewRoot = str_replace('\\', '/', $root) . '/views/';
    $included = array_map(static fn (string $file): string => str_replace('\\', '/', $file), get_included_files());
    $partials = array_values(array_map(static fn (string $file): string => substr($file, strlen($viewRoot), -4),
        array_filter($included, static fn (string $file): bool => str_starts_with($file, $viewRoot) && str_contains($file, '/partials/'))));
    file_put_contents($directory . '/manifest.json', json_encode(['version' => 1, 'scope' => 'synthetic views and disposable builder SQL, no live services',
        'routes' => array_column($routes, 0), 'rendered_partials' => $partials, 'owned_fixture_sources' => array_values(array_unique($ownedFixtureSources)),
        'templates' => $templateInventory, 'entries' => $entries, 'image_assets' => $imageAssets], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
};
try {
    $generate($fixture, $directory, $root);
} finally {
    gc_collect_cycles();
    try {
        $fixture->cleanup();
    } finally {
        restore_error_handler();
    }
}
