<?php

declare(strict_types=1);

use App\Services\BuilderBlockText;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderSavedPrices;
use App\Services\BuilderSavedText;
use App\View\BuilderTextSearch;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Price review returns only named fields from eligible blocks and resumes on its own saved revision' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publish();
            $selected = $fixture->publication->selectedDelivery(1, 10);
            $db = $fixture->app->db()->pdo();
            $cards = array_fill(0, 6, [
                'heading' => 'Shared table', 'price' => 'Dinner €34', 'unit' => 'per guest',
                'button' => ['label' => 'Private CTA', 'url' => '/private-path'],
            ]);
            $blocks = array_fill(0, 5, ['type' => 'pricing', 'plans' => $cards]);
            $blocks[0]['plans'][0] = ['price' => '0', 'unit' => 'Free'];
            $blocks[0]['plans'][1] = ['heading' => '🔆 Brunch'];
            $blocks[0]['plans'][2] = ['heading' => 'Garden', 'price' => '🌷 50'];
            array_unshift($blocks, ['type' => 'pricing', 'draft_only' => true, 'plans' => [['heading' => 'Hidden', 'price' => '9999']]]);
            $fixture->app->builder()->saveDraft(1, 10, 1, [
                'title' => 'Seasonal menu', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
            ], 1);
            $pages = $db->query('SELECT * FROM website_pages ORDER BY id')->fetchAll();
            $revision = $pages[0]['current_revision_id'];
            $search = new BuilderSavedPrices($fixture->app);
            $run = static fn (string $cursor): array => $search->prices(1, 1, 10, '1:1:10:20', $cursor);
            $first = $run('');
            test_assert_same([], $first['settings']);
            $hits = $first['pages'][0]['hits'];
            test_assert_same(24, count($hits));
            test_assert_same(['name' => '', 'price' => '0', 'note' => 'Free'], $hits[0]['card']);
            test_assert_same("#design-2-find-$revision-plans.1.heading-0-9", $hits[1]['target']);
            test_assert_same("#design-2-find-$revision-plans.2.price-0-5", $hits[2]['target']);
            test_assert_same(['name' => 'Shared table', 'price' => 'Dinner €34', 'note' => 'per guest'], $hits[3]['card']);
            test_assert_same("prices:1:$revision:24", $first['next']);
            $next = $run($first['next']);
            test_assert_same('', $next['next']);
            test_assert_same(6, count($next['pages'][0]['hits']));
            test_assert_same("#design-6-find-$revision-plans.0.price-0-10", $next['pages'][0]['hits'][0]['target']);
            test_assert_same(0, preg_match('/Private CTA|private-path|Hidden|9999/', json_encode([$first, $next], JSON_THROW_ON_ERROR)));
            test_assert_same($pages, $db->query('SELECT * FROM website_pages ORDER BY id')->fetchAll());
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
            foreach (['prices:', 'prices:1:0:3', "1:$revision:24"] as $invalid) {
                test_assert_throws(static fn () => $run($invalid), BuilderPageValidationException::class);
            }
            test_assert_throws(static fn () => (new BuilderSavedText($fixture->app))->search(1, 1, 10, '1:1:10:20', 'table', cursor: $first['next']), BuilderPageValidationException::class);
            $fixture->app->builder()->saveDraft(1, 10, 1, [
                'title' => 'New menu', 'slug' => '/', 'is_homepage' => 1, 'hero_heading' => 'New menu',
            ], 1);
            test_assert_throws(static fn () => $run($first['next']), BuilderPageValidationException::class, 'changed');
        } finally {
            $fixture->cleanup();
        }
    },
    'Price review never borrows a card across membership, tenant, revision or service boundaries' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $page = $db->prepare('INSERT INTO website_pages(id,website_id,title,slug,current_revision_id) VALUES(?,?,?,?,?)');
            $write = $db->prepare('INSERT INTO website_page_revisions(id,page_id,content_json) VALUES(?,?,?)');
            foreach (range(3, 24) as $id) {
                $page->execute([$id, $id === 4 ? 21 : 20, 'Menu ' . $id, '/menu-' . $id, 100 + $id]);
                $content = ['version' => 2, 'theme' => [], 'sections' => [['type' => 'pricing', 'plans' => [
                    ['heading' => 'Menu ' . $id, 'price' => '$' . $id],
                ]]]];
                if ($id === 3) $content['page_access'] = ['mode' => 'members'];
                if ($id === 6) $content['sections'][0]['plans'][0]['price'] = ['unsafe'];
                if ($id >= 7 && $id < 24) $content['sections'][0]['draft_only'] = true;
                $write->execute([100 + $id, $id === 5 ? 4 : $id, json_encode($content, JSON_THROW_ON_ERROR)]);
            }
            $search = new BuilderSavedPrices($fixture->app);
            $run = static fn (string $cursor): array => $search->prices(1, 1, 10, '1:1:10:20', $cursor);
            $first = $run('');
            test_assert_same([], $first['pages']);
            test_assert_same(3, $first['skipped']);
            test_assert_same('prices:22:0:0', $first['next']);
            test_assert_same([24], array_column($run($first['next'])['pages'], 'id'));
            test_assert_throws(static fn () => $search->prices(1, 1, 10, '1:1:10:21'), DomainException::class);
            $db->exec("UPDATE services SET status='suspended' WHERE id=10");
            test_assert_throws(static fn () => $run($first['next']), DomainException::class);
        } finally {
            $fixture->cleanup();
        }
    },
    'Website text returns first literal matches in typed copy with exact DOM offsets and no writes' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->publish();
            $db = $fixture->app->db()->pdo();
            $selected = $fixture->publication->selectedDelivery(1, 10);
            $fixture->app->builder()->saveDraft(1, 10, 1, [
                'title' => 'At the pier', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([
                    ['type' => 'content', 'heading' => 'Caféine', 'body' => '🚲 Café $[5]. Café'],
                    ['type' => 'cta', 'button' => ['label' => 'CAFÉ', 'url' => 'https://cafe.invalid/SecretPath']],
                    ['type' => 'content', 'heading' => 'SecretNotes', 'draft_only' => true],
                    ['type' => 'form', 'enabled' => false, 'heading' => 'SecretForm'],
                ], JSON_THROW_ON_ERROR),
            ], 1);
            $pages = $db->query('SELECT * FROM website_pages ORDER BY id')->fetchAll();
            $revision = $pages[0]['current_revision_id'];
            $search = new BuilderSavedText($fixture->app);
            $run = static fn (string $phrase, bool $sensitive = false, bool $whole = false): array =>
                $search->search(1, 1, 10, '1:1:10:20', $phrase, $sensitive, $whole);
            $matches = $run('café');
            test_assert_same(2, $matches['checked']);
            test_assert_same(0, $matches['skipped']);
            test_assert_same('', $matches['next']);
            test_assert_same(['Café', 'Café', 'CAFÉ'], array_column($matches['pages'][0]['hits'], 'match'));
            $hits = $run('Café', true, true)['pages'][0]['hits'];
            test_assert_count(1, $hits);
            test_assert_same("🚲 ", $hits[0]['before']);
            test_assert_same(' $[5]. Café', $hits[0]['after']);
            test_assert_same("#design-1-find-$revision-body-3-7", $hits[0]['target']);
            test_assert_same('$[5].', $run('$[5].')['pages'][0]['hits'][0]['match']);
            test_assert_same([], $run('Secret')['pages']);
            test_assert_same([], $run('Public sample home')['pages']);
            test_assert_same([], $run('At the pier')['pages']);
            test_assert_same($pages, $db->query('SELECT * FROM website_pages ORDER BY id')->fetchAll());
            test_assert_same($selected, $fixture->publication->selectedDelivery(1, 10));
        } finally {
            $fixture->cleanup();
        }
    },
    'Text projection skips hidden blocks without renumbering and discards non-copy metadata' => static function (): void {
        $stack = ['version' => 2, 'theme' => [], 'sections' => [
            ['type' => 'hero', 'image_alt' => 'Private alternate', 'image_url' => '/uploads/photo.jpg', 'anchor' => 'sample'],
            ['type' => 'content', 'body' => 'Private notes', 'draft_only' => true],
            ['type' => 'pricing', 'plans' => [
                ['price' => '$50', 'features' => ['Session'], 'button' => ['label' => 'Reserve', 'url' => '/hidden']],
                ['price' => '$60', 'features' => ['Print', 'Frame']],
            ]],
            ['type' => 'gallery', 'photo_settings' => [['alt' => 'Alternate', 'caption' => 'Daylight']]],
            ['type' => 'form', 'enabled' => true, 'choice' => ['options' => ['Prints', 'Albums']], 'success_message' => 'Received'],
        ]];
        $fields = iterator_to_array(BuilderBlockText::fields(json_encode($stack, JSON_THROW_ON_ERROR)));
        test_assert_same(['$50','Reserve','Session','$60','Print','Frame','Daylight','Received','Prints','Albums'], array_column($fields, 'text'));
        test_assert_same([3,3,3,3,3,3,4,5,5,5], array_column($fields, 'block'));
        test_assert_same('plans.1.features.1', $fields[5]['path']);
        test_assert_same('photo_settings.0.caption', $fields[6]['path']);
        test_assert_same('choice.options.1', $fields[9]['path']);
        test_assert_same('Package 2 · Feature 2', $fields[5]['label']);
    },
    'Searching a long page resumes at the first unsent field and stops on a changed revision' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $fixture->app->builder()->saveDraft(1, 10, 1, [
                'title' => 'Long', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode(array_fill(0, 30, ['type' => 'content', 'body' => 'Trail']), JSON_THROW_ON_ERROR),
            ], 1);
            $search = new BuilderSavedText($fixture->app);
            $run = static fn (string $cursor): array => $search->search(1, 1, 10, '1:1:10:20', 'Trail', cursor: $cursor);
            $first = $run('');
            test_assert_same(range(1, 24), array_column($first['pages'][0]['hits'], 'block'));
            $last = $run($first['next']);
            test_assert_same(range(25, 30), array_column($last['pages'][0]['hits'], 'block'));
            test_assert_same('', $last['next']);
            $fixture->app->builder()->saveDraft(1, 10, 1, [
                'title' => 'Long', 'slug' => '/', 'is_homepage' => 1, 'hero_heading' => 'New trail',
            ], 1);
            test_assert_throws(static fn () => $run($first['next']), BuilderPageValidationException::class, 'changed');
            foreach (['00:2:3', '1:0:4', 'invalid', '12345678901234567890:0:0'] as $invalid) {
                test_assert_throws(static fn () => $run($invalid), BuilderPageValidationException::class);
            }
        } finally {
            $fixture->cleanup();
        }
    },
    'Search windows include sparse later pages but never foreign, mismatched, corrupt or protected content' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $put = $db->prepare('INSERT INTO website_pages(id,website_id,title,slug,current_revision_id) VALUES(?,?,?,?,?)');
            $write = $db->prepare('INSERT INTO website_page_revisions(id,page_id,content_json) VALUES(?,?,?)');
            foreach (range(3, 23) as $i) {
                $put->execute([$i, $i === 6 ? 21 : 20, 'Page ' . $i, '/page-' . $i, 100 + $i]);
                $content = ['version' => 2, 'theme' => [], 'sections' => [['type' => 'hero', 'heading' => $i <= 7 || $i > 20 ? 'Target' : 'Studio']]];
                if ($i === 3) $content['page_access'] = ['mode' => 'members'];
                if ($i === 7) {
                    // Even the first window of a long page must reject an unsupported trailing block.
                    $content['sections'] = array_fill(0, 26, ['type' => 'content', 'body' => 'Target']);
                    $content['sections'][] = ['type' => 'unknown'];
                }
                $write->execute([100 + $i, $i === 4 ? 6 : $i, $i === 5 ? '{' : json_encode($content, JSON_THROW_ON_ERROR)]);
            }
            $search = new BuilderSavedText($fixture->app);
            $run = static fn (string $cursor): array => $search->search(1, 1, 10, '1:1:10:20', 'Target', cursor: $cursor);
            $first = $run('');
            test_assert_same(4, $first['skipped']);
            test_assert_same(16, $first['checked']);
            test_assert_same([21], array_column($first['pages'], 'id'));
            $next = $run($first['next']);
            test_assert_same([22,23], array_column($next['pages'], 'id'));
            test_assert_same('', $next['next']);
            $db->exec('UPDATE plans SET builder_enabled=0');
            test_assert_throws(static fn () => $run($first['next']), DomainException::class);
        } finally {
            $fixture->cleanup();
        }
    },
    'Website text pins actor, owner and enrollment and rejects invalid search values' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $db = $fixture->app->db()->pdo();
            $search = new BuilderSavedText($fixture->app);
            $run = static fn (string $value): array => $search->search(1, 1, 10, '1:1:10:20', $value);
            foreach ([' ', "\xFF", "a\nb", str_repeat('語', 121)] as $invalid) {
                test_assert_throws(static fn () => $run($invalid), BuilderPageValidationException::class);
            }
            foreach (['2:1:10:20', '1:2:10:20', '1:1:11:20', '1:1:10:21'] as $wrong) {
                test_assert_throws(static fn () => $search->search(1, 1, 10, $wrong, 'Sample'), DomainException::class);
            }
            test_assert_throws(static fn () => $search->search(1, 2, 10, '1:2:10:20', 'Sample'), DomainException::class);
            foreach ([
                "customers SET status='closed'", "services SET status='suspended'", 'services SET parent_hold_service_id=100',
                'users SET is_active=0', 'users SET customer_id=2', 'websites SET builder_enrolled=0',
            ] as $update) {
                $db->beginTransaction();
                $db->exec('UPDATE ' . $update);
                test_assert_throws(static fn () => $run('Sample'), DomainException::class);
                $db->rollBack();
            }
            test_assert_same('Public ', $run('Sample')['pages'][0]['hits'][0]['before']);
            $actor = ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
            $site = $fixture->app->builder()->websiteForCustomerService(1, 10);
            $identity = static fn (array $user): ?string => BuilderTextSearch::identity($user, $site['service'], $site['website']);
            test_assert_same('1:1:10:20', $identity($actor));
            test_assert_same(null, $identity($actor + ['support_mode' => 'admin_switch']));
            foreach (['support_agent', 'support', 'admin'] as $role) {
                test_assert_same(null, $identity(['roles' => ['customer', $role]] + $actor));
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
