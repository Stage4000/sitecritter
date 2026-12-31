<?php

declare(strict_types=1);

use App\Services\BuilderPageSubmission;
use App\Services\CustomerSupportGrants;
use App\View\BuilderSearchListings;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

return [
    'listing quick edit reads and revises only the owner’s saved search text and detects stale retries' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $id = $fixture->source->source->contactPageId;
            $path = '/services/10/builder/listings/' . $id;
            $form = ['_csrf' => 'section-library-token', 'site' => '20', 'identity' => '1:1:10:20',
                'operation' => 'read', 'attempt' => str_repeat('b', 32)];
            $before = $fixture->snapshot();
            $read = $fixture->dispatch('POST', $path, $form);
            test_assert_same(200, $read['status'], $read['body']);
            test_assert_same('private, no-store', $read['headers']['Cache-Control']);
            test_assert_true(!str_contains($read['body'], 'Keep this existing'));
            $original = json_decode($read['body'], true, 16, JSON_THROW_ON_ERROR)['listing'];
            test_assert_same('/contact', $original['path']);
            test_assert_same($before, $fixture->snapshot());
            $save = ['operation' => 'save', 'version' => $original['version'],
                'seo_title' => '秋の花', 'seo_description' => 'A <special> day.'] + $form;
            foreach (['seo_title' => ["\xFE", [], str_repeat('🌸', 256), "one\ntwo"],
                'seo_description' => [null, ['x'], "a\0b", str_repeat('界', 21846)]] as $field => $invalid) {
                foreach ($invalid as $bad) {
                    $response = $fixture->dispatch('POST', $path, [$field => $bad] + $save);
                    test_assert_same(422, $response['status']);
                    test_assert_same($field, json_decode($response['body'], true, 16, JSON_THROW_ON_ERROR)['field']);
                }
            }
            test_assert_same($before, $fixture->snapshot());
            $content = static fn () => $fixture->pdo->query('SELECT r.content_json,p.slug,p.title,p.published_revision_id
                FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id WHERE p.id=' . $id)->fetch(PDO::FETCH_ASSOC);
            $document = $content();
            $result = $fixture->dispatch('POST', $path, $save + ['title' => 'Ignored', 'slug' => '/bad', 'block_stack_json' => '[]']);
            test_assert_same(200, $result['status'], $result['body']);
            $receipt = json_decode($result['body'], true, 16, JSON_THROW_ON_ERROR);
            test_assert_same('saved', $receipt['outcome']);
            test_assert_same($original['version'], $receipt['previous']);
            test_assert_same($save['seo_title'], $receipt['listing']['title']);
            test_assert_same($save['seo_description'], $receipt['listing']['description']);
            test_assert_true($original['revision'] !== $receipt['listing']['revision']);
            test_assert_same($document, $content());
            $after = $fixture->snapshot();
            test_assert_same($before['revisions'] + 1, $after['revisions']);
            test_assert_same($before['audits'] + 1, $after['audits']);
            test_assert_same($before['releases'], $after['releases']);
            test_assert_same(409, $fixture->dispatch('POST', $path, $save)['status']);
            $retry = ['version' => $receipt['listing']['version']] + $save;
            $same = $fixture->dispatch('POST', $path, $retry);
            test_assert_same('unchanged', json_decode($same['body'], true, 16, JSON_THROW_ON_ERROR)['outcome']);
            $fixture->pdo->exec("UPDATE websites SET theme_json='{\"default_seo_title\":\"Changed elsewhere\"}' WHERE id=20");
            test_assert_same(409, $fixture->dispatch('POST', $path, $retry)['status']);
            test_assert_same($after, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },

    'published listing comparison uses the checked page and refuses missing, stale or unreadable selections' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $id = $fixture->source->source->contactPageId;
            $path = '/services/10/builder/listings/' . $id;
            $form = ['_csrf' => 'section-library-token', 'site' => '20', 'identity' => '1:1:10:20',
                'operation' => 'read', 'attempt' => str_repeat('a', 32)];
            $read = static fn () => json_decode($fixture->dispatch('POST', $path, $form)['body'], true, 16, JSON_THROW_ON_ERROR)['listing'];
            $draft = $read();
            test_assert_same('', $draft['selected']);
            $compare = ['operation' => 'compare', 'version' => $draft['version']] + $form;
            test_assert_same(404, $fixture->dispatch('POST', $path, $compare)['status']);
            $fixture->source->publish();
            $selected = $read();
            test_assert_same($draft['revision'], $selected['selected']);
            $result = $fixture->dispatch('POST', $path, ['operation' => 'save', 'version' => $selected['version'],
                'seo_title' => 'Next title', 'seo_description' => 'Our updated description'] + $form);
            test_assert_same(200, $result['status']);
            test_assert_same(404, $fixture->dispatch('POST', $path, $compare)['status']);
            $query = ['version' => $read()['version']] + $compare;
            $before = $fixture->snapshot();
            $current = $fixture->dispatch('POST', $path, $query);
            test_assert_same(200, $current['status'], $current['body']);
            $text = json_decode($current['body'], true, 16, JSON_THROW_ON_ERROR)['published'];
            test_assert_same($selected['title'], $text['title']);
            test_assert_same($selected['revision'], $text['revision']);
            test_assert_same('/contact', $text['path']);
            test_assert_true(!str_contains($current['body'], 'Keep this existing'));
            test_assert_same($before, $fixture->snapshot());
            $fixture->identity->actor = 2;
            test_assert_same(404, $fixture->dispatch('POST', $path, ['identity' => '2:2:10:20'] + $query)['status']);
            $fixture->identity->actor = 1;
            $fixture->pdo->exec("UPDATE website_builder_releases SET payload_json='{}'");
            test_assert_same(404, $fixture->dispatch('POST', $path, $query)['status']);
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },

    'listing quick edit refuses other identities, staff, held services and private or skipped drafts' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $id = $fixture->source->source->contactPageId;
            $path = '/services/10/builder/listings/' . $id;
            $form = ['_csrf' => 'section-library-token', 'site' => '20', 'identity' => '1:1:10:20',
                'operation' => 'read', 'attempt' => str_repeat('a', 32)];
            $current = $fixture->dispatch('POST', $path, $form);
            $version = json_decode($current['body'], true, 16, JSON_THROW_ON_ERROR)['listing']['version'];
            $save = ['operation' => 'save', 'seo_title' => 'Blocked', 'seo_description' => '', 'version' => $version] + $form;
            $before = $fixture->snapshot();
            $deny = static function (array $override = []) use ($fixture, $path, $form, $save): void {
                foreach ([$form, $save] as $request) {
                    $response = $fixture->dispatch('POST', $path, $override + $request);
                    test_assert_same(404, $response['status']);
                    test_assert_true(!str_contains($response['body'], '/contact'));
                }
            };
            test_assert_same(403, $fixture->dispatch('POST', $path, ['_csrf' => null] + $save, $form)['status']);
            test_assert_same(422, $fixture->dispatch('POST', $path, ['version' => []] + $save)['status']);
            $deny(['identity' => '1:1:10:99', 'site' => '99']);
            $deny(['identity' => '1:2:10:20']);
            $fixture->identity->actor = 3;
            $deny(['identity' => '3:1:10:20']);
            $fixture->identity->actor = 2;
            $deny(['identity' => '2:2:10:20']);
            $fixture->identity->actor = 1;
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = null;
            $deny();
            unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
            foreach ([
                ['UPDATE services SET parent_hold_service_id=99 WHERE id=10', 'UPDATE services SET parent_hold_service_id=NULL WHERE id=10'],
                ["UPDATE services SET status='suspended' WHERE id=10", "UPDATE services SET status='active' WHERE id=10"],
                ['UPDATE plans SET builder_enabled=0', 'UPDATE plans SET builder_enabled=1'],
                ['UPDATE websites SET builder_enrolled=0', 'UPDATE websites SET builder_enrolled=1'],
                ["UPDATE customers SET status='inactive'", "UPDATE customers SET status='active'"],
                ['UPDATE users SET is_active=0 WHERE id=1', 'UPDATE users SET is_active=1 WHERE id=1'],
                ['INSERT INTO user_roles VALUES (1,2)', 'DELETE FROM user_roles WHERE user_id=1 AND role_id=2'],
            ] as [$mutation, $restore]) {
                $fixture->pdo->exec($mutation);
                $deny();
                $fixture->pdo->exec($restore);
                test_assert_same(200, $fixture->dispatch('POST', $path, $form)['status']);
            }
            $change = $fixture->pdo->prepare('UPDATE website_page_revisions SET content_json=?
                WHERE id=(SELECT current_revision_id FROM website_pages WHERE id=?)');
            foreach (['{"exclude_from_search":true}', '{"page_access":{"mode":"members","offer_id":1,"offer_revision":1,"visitor_copy":"Private"}}', '{'] as $schema) {
                $change->execute([$schema, $id]);
                $deny();
            }
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },

    'saved listings use actual defaults and ignore other sites, members and excluded title collisions' => static function (): void {
        $row = [
            'id' => 1, 'current_revision_id' => 8, 'website_id' => 3, 'title' => 'Home',
            'slug' => '/', 'current_content_json' => '{}', 'seo_title' => null, 'seo_description' => null,
        ];
        $title = 'Home | Forest & stream';
        $skip = json_encode(['exclude_from_search' => true], JSON_THROW_ON_ERROR);
        $members = json_encode(['page_access' => [
            'mode' => 'members', 'offer_id' => 11, 'offer_revision' => 1, 'visitor_copy' => 'Private',
        ]], JSON_THROW_ON_ERROR);
        $site = [
            'id' => 3, 'theme' => ['default_seo_title' => 'Forest & stream', 'default_seo_description' => 'A walk'],
            'pages' => [
                $row,
                ['id' => 2, 'slug' => '/special', 'seo_title' => $title, 'current_content_json' => $skip] + $row,
                ['id' => 3, 'slug' => '/private', 'current_content_json' => $members] + $row,
                ['id' => 4, 'website_id' => 4] + $row,
                ['id' => 5, 'slug' => '/corrupt', 'current_content_json' => 'invalid'] + $row,
                ['id' => 6, 'current_revision_id' => null] + $row,
            ],
        ];
        $rows = BuilderSearchListings::rows($site);
        test_assert_same([1, 2], array_column($rows, 'page'));
        test_assert_same($title, $rows[0]['title']);
        test_assert_same('A walk', $rows[0]['description']);
        test_assert_same([false, false], array_column($rows, 'repeated'));
        test_assert_same([false, true], array_column($rows, 'excluded'));
        $site['pages'][] = ['id' => 7, 'seo_title' => $title, 'slug' => '/custom', 'seo_description' => 'Owner copy'] + $row;
        $rows = BuilderSearchListings::rows($site);
        test_assert_same([true, false, true], array_column($rows, 'repeated'));
        test_assert_same('Owner copy', $rows[2]['description']);
    },

    'the routed page directory and edits offer search tools only to the direct owner' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $base = '/services/10/builder';
            $id = $fixture->source->source->contactPageId;
            $edit = $base . '/pages/' . $id;
            $fixture->pdo->exec("UPDATE website_pages SET seo_description = '<img src=x onerror=alert(1)>' WHERE id = " . $id);
            $before = $fixture->snapshot();
            $dashboard = $fixture->dispatch('GET', $base);
            test_assert_same(200, $dashboard['status']);
            test_assert_true(str_contains($dashboard['body'], 'id="builder-search-listings"'));
            test_assert_true(str_contains($dashboard['body'], '&lt;img src=x onerror=alert(1)&gt;'));
            test_assert_true(!str_contains($dashboard['body'], '<img src=x onerror=alert(1)>'));
            test_assert_true(str_contains($fixture->dispatch('GET', $edit)['body'], 'data-search-edit'));
            $_SESSION[CustomerSupportGrants::SESSION_KEY] = null;
            foreach ([$base, $edit] as $route) {
                $help = $fixture->dispatch('GET', $route);
                test_assert_true(!str_contains($help['body'], 'id="builder-search-listings"'));
                test_assert_true(!str_contains($help['body'], 'data-search-edit'));
            }
            unset($_SESSION[CustomerSupportGrants::SESSION_KEY]);
            $fixture->identity->actor = 2;
            foreach ([$base, $edit] as $route) {
                $other = $fixture->dispatch('GET', $route);
                test_assert_same(302, $other['status']);
                test_assert_true(!str_contains($other['body'], 'onerror'));
            }
            test_assert_same($before, $fixture->snapshot());
        } finally {
            $fixture->close();
        }
    },

    'creation uses the site suffix only when selected and preserves a custom title on another page' => static function (): void {
        $fixture = new BuilderSectionLibraryFixture();
        try {
            $fixture->pdo->exec("UPDATE websites SET theme_json = '{\"default_seo_title\":\"The Grove\"}' WHERE id = 20");
            $base = '/services/10/builder/pages';
            foreach ([
                ['walk', 'site', '', 'Walk | The Grove'],
                ['directions', 'site', 'Finding us', 'Finding us'],
                ['classes', '', '', 'Classes'],
            ] as [$slug, $fallback, $title, $expected]) {
                $create = $fixture->dispatch('POST', $base, [
                    '_csrf' => 'section-library-token', 'title' => ucfirst($slug), 'slug' => '/' . $slug,
                    'seo_title_default' => $fallback, 'seo_title' => $title,
                ]);
                test_assert_same(302, $create['status']);
                $preview = $fixture->dispatch('GET', $create['headers']['Location'] . '/preview');
                test_assert_same(200, $preview['status']);
                test_assert_true(str_contains($preview['body'], '<title>' . $expected . '</title>'), $slug);
            }
        } finally {
            $fixture->close();
        }
    },

    'Unicode title capacity uses characters and search description capacity uses bytes' => static function (): void {
        $submission = new BuilderPageSubmission();
        $valid = [
            'title' => str_repeat('頁', 255), 'slug' => '/studio',
            'seo_title' => str_repeat('🌱', 255), 'seo_description' => str_repeat('界', 21845),
        ];
        test_assert_same([], $submission->read($valid)['errors']);
        foreach (['title', 'seo_title', 'seo_description'] as $field) {
            $invalid = $valid;
            $invalid[$field] .= 'x';
            $result = $submission->read($invalid);
            test_assert_same([$field], array_keys($result['errors']));
            test_assert_same($invalid[$field], $result['values'][$field]);
        }
    },
];
