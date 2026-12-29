<?php

declare(strict_types=1);

use App\Services\BuilderPageSubmission;
use App\Services\CustomerSupportGrants;
use App\View\BuilderSearchListings;
use Tests\Support\BuilderSectionLibraryFixture;

require_once dirname(__DIR__) . '/Support/BuilderSectionLibraryFixture.php';

return [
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
