<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

$fixture = new Tests\Support\BuilderSocialLinksFixture();
try {
    $app = builder_draft_controller_application($fixture);
    $pdo = $app->db()->pdo();
    $_SESSION = ['_csrf_token' => 'synthetic-directory-token'];
    $app->router()->post('/services/{id}/builder/canvas', [App\Controllers\BuilderSectionsController::class, 'canvas']);
    $app->router()->get('/login', [App\Controllers\AuthController::class, 'showLogin']);
    $app->router()->get('/websites', [App\Controllers\CustomerController::class, 'websites']);
    $app->router()->get('/services/{id}/switch-website', [App\Controllers\CustomerController::class, 'websites']);
    $app->router()->get('/services/{id}/builder/pages/{pageId}/preview', [App\Controllers\BuilderController::class, 'previewPage']);

    $pdo->exec(<<<'SQL'
        ALTER TABLE customers ADD COLUMN status TEXT DEFAULT 'active';
        ALTER TABLE users ADD COLUMN customer_id INTEGER;
        ALTER TABLE users ADD COLUMN is_active INTEGER;
        INSERT INTO users (id, name, customer_id, is_active) VALUES (7, 'Synthetic customer', 1, 1);
        ALTER TABLE website_assets ADD COLUMN public_path TEXT;
        ALTER TABLE website_assets ADD COLUMN alt_text TEXT;
        ALTER TABLE domains ADD COLUMN customer_id INTEGER;
        ALTER TABLE domains ADD COLUMN is_primary INTEGER;
        UPDATE websites SET name = 'Fern & Field' WHERE id = 20;
        UPDATE services SET name = 'Fern & Field' WHERE id = 10;
        INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status) VALUES
            (11, 2, 1, 'Other customer', 'website_hosting', 'active', 'paid'),
            (9, 1, 1, 'West Pier Surf', 'website_hosting', 'active', 'paid'),
            (8, 1, 1, 'Needle Club', 'website_hosting', 'active', 'paid'),
            (7, 1, 1, 'June Studio', 'website_hosting', 'active', 'paid'),
            (6, 1, 1, 'Acorn Tools', 'website_hosting', 'queued', 'paid'),
            (5, 1, 1, 'Slow Travel', 'website_hosting', 'suspended', 'paid'),
            (4, 1, 1, 'City Coffee', 'website_hosting', 'active', 'paid');
        UPDATE services SET parent_hold_service_id = 10 WHERE id = 4;
        INSERT INTO websites (id, service_id, name, publish_status, builder_enrolled, theme_json) VALUES
            (21, 11, 'Hidden studio', 'draft', 1, '{}'),
            (19, 9, 'West Pier Surf', 'draft', 1, '{}'),
            (18, 8, 'Needle Club', 'draft', 0, '{}'),
            (17, 7, 'June Studio', 'draft', 1, '{}'),
            (15, 5, 'Slow Travel', 'draft', 1, '{}'),
            (14, 4, 'City Coffee', 'draft', 1, '{}');
        INSERT INTO domains VALUES (1,10,'fern-field.example.test',1,1), (2,9,'westpier.example.test',1,1),
            (3,8,'needleclub.example.test',1,1), (4,9,'not-yours.example.test',2,1);
        ALTER TABLE domains ADD COLUMN registrar_provider TEXT;
        ALTER TABLE domains ADD COLUMN registrar_status TEXT DEFAULT 'external';
        ALTER TABLE domains ADD COLUMN expires_at TEXT;
        ALTER TABLE domains ADD COLUMN registrar_last_error TEXT;
        SQL);
    $draft = static function (string $key): array {
        $content = App\Services\BuilderPageDesigns::page($key)['content'];
        return ['content_mode' => 'blocks', 'block_stack_json' => json_encode($content['sections'], JSON_THROW_ON_ERROR),
            'accent_color' => $content['theme']['accent'], 'title' => 'Home', 'slug' => '/', 'is_homepage' => 1];
    };
    $app->builder()->saveDraft(1, 10, 1, $draft('flowers') + ['access_revision' => '1'], 7);
    $app->builder()->createPage(1, 9, $draft('surf'), 7);
    $pdo->exec("UPDATE website_pages SET updated_at = '2026-03-04 10:05:00';
        UPDATE website_pages SET title = 'Wedding enquiries', updated_at = '2026-03-05 11:30:00' WHERE id = 2");
    $changes = $pdo->query('SELECT total_changes()')->fetchColumn();
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        if (isset($input['control'])) {
            $beforeControl = $pdo->query('SELECT total_changes()')->fetchColumn();
            switch ($input['control']) {
                case 'page-batch':
                    for ($i = 1; $i <= 14; ++$i) {
                        $app->builder()->createPage(1, 10, ['title' => 'Studio & work ' . $i, 'slug' => '/work-' . $i], 7);
                    }
                    break;
                case 'pause':
                    $pdo->exec("UPDATE services SET status = 'suspended' WHERE id = 10");
                    break;
                case 'hold':
                    $pdo->exec('UPDATE services SET parent_hold_service_id = 9 WHERE id = 10');
                    break;
                case 'members':
                    $schema = json_decode($pdo->query('SELECT content_json FROM website_page_revisions WHERE id = 3')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
                    $schema['page_access'] = ['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Join the flower club'];
                    $pdo->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = 3')->execute([json_encode($schema, JSON_THROW_ON_ERROR)]);
                    break;
                case 'photo-review':
                    $photo = '/assets/builder-demos/studio-hero.webp';
                    $detail = '/assets/builder-demos/studio-detail.webp';
                    $post = $draft('flowers');
                    $post['block_stack_json'] = json_encode([
                        ['type' => 'content', 'heading' => 'Inside the studio', 'body' => 'Our workshop.',
                            'image_url' => $photo, 'image_alt' => 'Studio entrance'],
                        ['type' => 'gallery', 'heading' => 'Private sketches', 'draft_only' => true, 'items' => [$detail]],
                        ['type' => 'gallery', 'heading' => 'Oak & linen', 'style' => ['expand_photos' => true],
                            'items' => [$photo, $photo, $detail],
                            'photo_settings' => [
                                ['alt' => 'Window at sunrise', 'caption' => 'East window'],
                                ['alt' => 'Table and bench', 'caption' => 'Oak & linen / detail'],
                                ['alt' => 'Plant by a window'],
                            ]],
                        ['type' => 'cards', 'heading' => 'Workshops', 'items' => [
                            ['heading' => 'Drawing', 'body' => 'Sketch together.', 'image_url' => $photo],
                            ['heading' => 'Making', 'body' => 'Learn by doing.'],
                            ['heading' => 'Weaving', 'body' => 'Use a loom.', 'image_url' => $detail],
                        ]],
                        ['type' => 'testimonials', 'heading' => 'Studio visitors', 'quotes' => [
                            ['quote' => 'Small groups.', 'name' => 'Alex'],
                            ['quote' => 'A quiet room.', 'name' => 'Cleo', 'image_url' => $photo, 'image_alt' => 'Cleo'],
                        ]],
                    ], JSON_THROW_ON_ERROR);
                    $app->builder()->saveDraft(1, 10, 1, $post + ['access_revision' => '3'], 7);
                    break;
                case 'private-block':
                    $content = App\Services\BuilderPageDesigns::page('flowers')['content'];
                    array_splice($content['sections'], 1, 0, [[
                        'type' => 'content', 'heading' => 'Not for the visitor', 'body' => 'Hidden plans', 'draft_only' => true,
                    ]]);
                    $post = $draft('flowers');
                    $post['block_stack_json'] = json_encode($content['sections'], JSON_THROW_ON_ERROR);
                    $app->builder()->saveDraft(1, 10, 1, $post + ['access_revision' => '3'], 7);
                    break;
                case 'rewrite':
                    $pdo->exec('UPDATE website_pages SET is_published = 1, published_revision_id = 3 WHERE id = 1');
                    $sections = [];
                    for ($i = 1; $i <= 30; ++$i) {
                        $sections[] = ['type' => 'content', 'heading' => "Studio $i · 上海", 'body' =>
                            $i === 30 ? str_repeat('多', 180) : "Paper & ink for studio $i."];
                    }
                    $post = $draft('flowers');
                    $post['block_stack_json'] = json_encode($sections, JSON_THROW_ON_ERROR);
                    $app->builder()->saveDraft(1, 10, 1, $post + ['access_revision' => '3'], 7);
                    break;
                case 'wording':
                case 'appearance-only':
                    $pdo->exec('UPDATE website_pages SET is_published = 1, published_revision_id = 3 WHERE id = 1');
                    $post = $draft('flowers');
                    $post['accent_color'] = '#832340';
                    if ($input['control'] === 'wording') {
                        $sections = json_decode($post['block_stack_json'], true, 512, JSON_THROW_ON_ERROR);
                        $sections[0]['subheading'] = 'Garden flowers for autumn weddings';
                        $sections[3]['entries'][0]['answer'] = 'Yes. Pick up your bouquet at the studio on Friday afternoon.';
                        $post['block_stack_json'] = json_encode($sections, JSON_THROW_ON_ERROR);
                    }
                    $app->builder()->saveDraft(1, 10, 1, $post + ['access_revision' => '3'], 7);
                    break;
                case 'withdraw':
                    $pdo->exec('UPDATE website_pages SET is_published = 0 WHERE id = 1');
                    break;
                case 'versions':
                    $enquiry = App\Services\BuilderPageDesigns::page('flowers')['content'];
                    $enquiry['sections'] = array_values(array_filter($enquiry['sections'],
                        static fn (array $block): bool => in_array($block['type'], ['content', 'form'], true)));
                    $pdo->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = 2')
                        ->execute([json_encode($enquiry, JSON_THROW_ON_ERROR)]);
                    $pdo->exec("UPDATE website_page_revisions SET created_at = '2026-03-04 10:05:00';
                        UPDATE website_page_revisions SET created_at = '2026-03-05 15:20:00' WHERE page_id = 1;
                        UPDATE website_page_revisions SET created_at = '2026-03-06 11:30:00' WHERE page_id = 3;
                        UPDATE website_pages SET is_published = 1, published_revision_id = 1 WHERE id = 1;
                        UPDATE website_pages SET is_published = 1, published_revision_id = current_revision_id WHERE id = 3");
                    break;
                case 'peer':
                    $version = $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = 1')->fetchColumn();
                    $app->builder()->saveDraft(1, 10, 1, $draft('vinyl') + ['access_revision' => (string) $version], 7);
                    break;
                case 'revoke':
                    $pdo->exec('UPDATE services SET customer_id = 2 WHERE id = 10');
                    break;
                case 'mixed-role':
                    $app->signedIn['roles'][] = 'support';
                    break;
                case 'actor-moved':
                    $pdo->exec('UPDATE users SET customer_id = 2 WHERE id = 7');
                    break;
                case 'expired-support':
                    $_SESSION['customer_support_session'] = ['mode' => 'admin_switch'];
                    break;
                case 'admin-preview':
                    $_SESSION['admin_customer_preview'] = ['customer_id' => 1];
                    break;
                case 'signed-out':
                    $app->signedIn = null;
                    break;
                case 'many':
                    $insert = $pdo->prepare("INSERT INTO services (id, customer_id, plan_id, name, service_type, status, billing_status)
                        VALUES (?, 1, 1, 'Agency & Design', 'website_hosting', 'provisioning', 'paid')");
                    for ($id = 101; $id <= 129; $id += 2) {
                        $insert->execute([$id]);
                    }
                    break;
                case 'unusual':
                    $pdo->prepare('UPDATE website_pages SET title = ? WHERE id = 2')->execute(['<img src="/outside">' . str_repeat('W', 98)]);
                    $pdo->prepare('UPDATE websites SET name = ? WHERE id = 20')->execute([str_repeat('Multilingual工作室', 12)]);
                    $pdo->prepare('UPDATE domains SET domain_name = ? WHERE id = 1')->execute([str_repeat('site', 41) . '.test']);
                    break;
                default:
                    throw new RuntimeException('Unexpected fixture action.');
            }
            // Exclude synthetic setup and peer edits, retaining every write caused by navigation.
            $changes += $pdo->query('SELECT total_changes()')->fetchColumn() - $beforeControl;
            echo "{}\n";
            continue;
        }
        $_SERVER['REQUEST_URI'] = $input['path'];
        $path = parse_url($input['path'], PHP_URL_PATH);
        parse_str((string) parse_url($input['path'], PHP_URL_QUERY), $query);
        if ($path === '/dashboard') {
            $services = $pdo->query('SELECT s.*, p.builder_enabled, p.name AS plan_name, pr.name AS product_name
                FROM services s JOIN plans p ON p.id = s.plan_id JOIN products pr ON pr.id = p.product_id
                WHERE s.customer_id = 1')->fetchAll();
            foreach ($services as &$service) {
                $detail = $app->services()->forCustomer(1, (int) $service['id']);
                $service['website'] = $detail['website'];
                $service['dashboard_domains'] = array_column($detail['domains'], 'domain_name');
            }
            unset($service);
            $search = App\Services\DashboardServiceSearch::query($query['service_search'] ?? null);
            $status = App\Services\DashboardWebsiteFilter::query($query['website_status'] ?? null);
            $result = $app->render('customer/dashboard', [
                'services' => $services, 'invoices' => [], 'subscriptions' => [], 'notifications' => [],
                'serviceSearch' => $search, 'websiteStatus' => $status,
                'recentDesigns' => App\Services\DashboardRecentPages::forCustomer(
                    $pdo, 1, $services, $search, $status, App\Controllers\SiteConnectionController::canOfferWorkspace($app->signedIn ?? [])
                ),
            ]);
        } elseif (isset($input['save']) && $path === '/services/10/builder/pages/1') {
            $beforeSave = $pdo->query('SELECT total_changes()')->fetchColumn();
            parse_str($input['save'], $fields);
            $result = $app->router()->dispatch(new App\Http\Request('POST', $path, [], $fields, $input['save'],
                ['HTTP_ACCEPT' => $input['accept']]), $app);
            $writes = $pdo->query('SELECT total_changes()')->fetchColumn() - $beforeSave;
            echo json_encode(builder_draft_response($result) + ['writes' => $writes], JSON_THROW_ON_ERROR) . "\n";
            $changes += $writes;
            continue;
        } elseif (isset($input['canvas']) && preg_match('~^/services/(9|10)/builder/canvas$~D', $path)) {
            $result = $app->router()->dispatch(new App\Http\Request('POST', $path, [], $input['canvas'], '', []), $app);
        } else {
            $result = $app->router()->dispatch(new App\Http\Request('GET', $path, $query, [], '', []), $app);
        }
        echo json_encode(builder_draft_response($result) + [
            'writes' => $pdo->query('SELECT total_changes()')->fetchColumn() - $changes,
        ], JSON_THROW_ON_ERROR) . "\n";
    }
} finally {
    $fixture->cleanup();
}
