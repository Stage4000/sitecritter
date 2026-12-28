<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';
require_once dirname(__DIR__) . '/Support/WorkspaceNavigationSchema.php';

[$fixture, , $pdo] = forms_delivery_fixture(false);
try {
    forms_settings_actors($pdo);
    workspace_navigation_schema($pdo, $fixture);
    $app = builder_draft_controller_application($fixture, ['name'=>'SiteCritter']);
    $app->signedIn = ['id'=>1, 'customer_id'=>1, 'name'=>'Alex Morgan', 'roles'=>['customer']];
    $_SESSION = ['_csrf_token'=>'synthetic-activity-token'];
    $pdo->exec("UPDATE services SET name='Moss & Field Studio' WHERE id=10;
        UPDATE websites SET name='Moss & Field Studio' WHERE service_id=10;
        INSERT INTO service_events(service_id,event_type,message,created_at)
        VALUES (11,'website_published','NEIGHBORING_SITE','2026-10-12'),
               (12,'website_published','FOREIGN_OWNER','2026-10-12')");
    $insert = $pdo->prepare("INSERT INTO service_events(service_id,event_type,message,created_at) VALUES(10,?,?,?)");
    for ($i = 1; $i <= 45; $i++) {
        $insert->execute(['page_saved', 'Draft saved for page: Project ' . $i, '2026-09-' . sprintf('%02d', intdiv($i, 2)+1) . ' 10:15:00']);
    }
    foreach ([
        ['backup_completed','Backup created at /srv/private/HIDDEN_PATH','2026-10-03 10:32:02'],
        ['domain_attached','Connected mossandfield.example to this website.','2026-10-04 08:06:01'],
        ['dns_ready','The nameservers for mossandfield.example are ready.','2026-10-04 09:10:44'],
        ['ssl_issued','Certificate issued for mossandfield.example.','2026-10-04 09:14:05'],
        ['asset_uploaded','Image added to the media library.','2026-10-04 16:09:01'],
        ['form_submission_received','New message from your website contact form.','2026-10-05 10:13:22'],
        ['website_published','Website content published.','2026-10-06 09:30:00'],
        ['page_saved','Draft saved for page: Studio visits','2026-10-06 12:37:02'],
        ['backup_completed','Backup #42 completed.','2026-10-07 09:01:14'],
        ['page_saved','Draft saved for page: Autumn collection','2026-10-07 14:21:23'],
        ['website_published','Website content published.','2026-10-07 14:32:08'],
    ] as $event) { $insert->execute($event); }
    $mode = $argv[2] ?? '';
    if ($mode === 'custom') { $pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE service_id=10'); }
    if ($mode === 'held') { $pdo->exec("UPDATE services SET status='on_hold' WHERE id=10"); }
    if ($mode === 'foreign') { $app->signedIn['customer_id'] = 2; }
    // Route every browser request through the real customer controller with read-only storage.
    $app->db()->pdo()->exec('PRAGMA query_only=ON');
    $_SERVER['REQUEST_URI'] = '/services/10?' . ($argv[1] ?? '');
    parse_str($argv[1] ?? '', $query);
    $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
    $response = builder_draft_response($router->dispatch(new App\Http\Request('GET', '/services/10', $query, [], '', []), $app));
    if ($mode === 'foreign') {
        test_assert_same('/dashboard', $response['headers']['Location']);
        test_assert_true(!str_contains($response['body'], 'Moss &amp; Field Studio'));
        return;
    }
    test_assert_same(200, $response['status']);
    echo $response['body'];
} finally {
    $fixture->cleanup();
}
