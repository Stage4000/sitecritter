<?php

declare(strict_types=1);

use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderSocialLinksFixture.php';

return [
    'social links survive real database save reload settings view preview and publish' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $label = '</textarea><script>alert("fixture")</script>';
            $expectedLinks = [
                ['label' => 'Facebook', 'url' => 'https://facebook.com/synthetic-fixture'],
                ['label' => 'Instagram', 'url' => 'https://instagram.com/synthetic-fixture'],
                ['label' => $label, 'url' => 'https://social.example.test/profile?a=1&b=2'],
            ];
            $app->builder()->updateWebsiteSettings(1, 10, [
                'website_name' => 'Synthetic Site',
                'social_links' => "Facebook | https://facebook.com/synthetic-fixture\r\ninstagram.com/synthetic-fixture\n"
                    . $label . " | https://social.example.test/profile?a=1&b=2\n"
                    . "Unsafe | javascript:alert(1)\nCredentials | https://user:pass@social.example.test/\nRelative | /profile",
            ], null);

            $reloaded = $fixture->application();
            $pdo = $reloaded->db()->pdo();
            $stored = json_decode((string) $pdo->query('SELECT theme_json FROM websites WHERE id = 20')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
            test_assert_same($expectedLinks, $stored['social_links'], 'Database must contain normalized links only.');
            test_assert_same('Synthetic fixture footer.', $stored['footer_text'], 'Saving links must preserve existing settings.');

            $context = $reloaded->builder()->websiteForCustomerService(1, 10);
            test_assert_same($expectedLinks, $context['website']['theme']['social_links']);
            $expectedText = implode(PHP_EOL, array_map(static fn (array $link): string => $link['label'] . ' | ' . $link['url'], $expectedLinks));
            test_assert_same($expectedText, $context['website']['social_links_text']);
            $settingsHtml = $fixture->settingsHtml($context);
            test_assert_true(str_contains($settingsHtml, 'name="social_links"'));
            test_assert_true(str_contains($settingsHtml, htmlspecialchars($expectedText, ENT_QUOTES, 'UTF-8')));
            test_assert_true(!str_contains($settingsHtml, $label), 'A social label must not break out of its textarea.');

            $previews = [];
            foreach ([$fixture->homePageId, $fixture->contactPageId] as $pageId) {
                $previews[] = $reloaded->builder()->previewHtml(1, 10, $pageId);
            }
            test_assert_true(!is_file($fixture->root . '/published/index.html'), 'Preview must not publish files.');
            test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites WHERE id = 20')->fetchColumn());

            $reloaded->builder()->publishWebsite(1, 10, null);
            $published = [$fixture->publishedHtml(), $fixture->publishedHtml('contact/index.html')];
            foreach (array_merge($previews, $published) as $html) {
                test_assert_same(1, substr_count($html, '<div class="social-card">'));
                foreach ($expectedLinks as $link) {
                    $anchor = '<a href="' . htmlspecialchars($link['url'], ENT_QUOTES, 'UTF-8')
                        . '" target="_blank" rel="noopener noreferrer">'
                        . htmlspecialchars($link['label'], ENT_QUOTES, 'UTF-8') . '</a>';
                    test_assert_true(str_contains($html, $anchor), 'Preview and published files must share escaped social anchors.');
                }
                test_assert_true(!str_contains($html, 'javascript:'));
                test_assert_true(!str_contains($html, 'user:pass@'));
                test_assert_true(!str_contains($html, '<script>'), 'Social labels must never become executable markup.');
            }
            foreach ($previews as $html) {
                test_assert_true(str_contains($html, '<div class="preview-banner">Preview mode</div>'));
            }
            foreach ($published as $html) {
                test_assert_true(!str_contains($html, '<div class="preview-banner">'));
            }
            test_assert_same('published', $pdo->query('SELECT publish_status FROM websites WHERE id = 20')->fetchColumn());
            test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM website_pages WHERE is_published = 1 AND published_revision_id = current_revision_id')->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type = 'website_settings_updated'")->fetchColumn());
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'builder.website_settings_updated'")->fetchColumn());

            $fixture->application()->builder()->publishWebsite(1, 10, null);
            test_assert_same($published[0], $fixture->publishedHtml(), 'Repeated publish must not duplicate social markup.');
            test_assert_same($published[1], $fixture->publishedHtml('contact/index.html'));
        } finally {
            $fixture->cleanup();
        }
    },
    'social settings preserve missing input and remove links only after explicit clear and republish' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $builder = $fixture->application()->builder();
            $initial = $builder->websiteForCustomerService(1, 10);
            test_assert_same([], $initial['website']['theme']['social_links'], 'Pre-existing sites without this key must still load.');
            test_assert_same('', $initial['website']['social_links_text']);
            test_assert_true(!str_contains($builder->previewHtml(1, 10, $fixture->homePageId), '<div class="social-card">'));

            $builder->updateWebsiteSettings(1, 10, [
                'website_name' => 'Synthetic Site', 'social_links' => 'https://x.com/synthetic-fixture',
            ], null);
            $expected = [['label' => 'X', 'url' => 'https://x.com/synthetic-fixture']];
            $reloaded = $fixture->application()->builder();
            $reloaded->updateWebsiteSettings(1, 10, ['website_name' => 'Renamed Synthetic Site'], null);
            test_assert_same($expected, $fixture->application()->builder()->websiteForCustomerService(1, 10)['website']['theme']['social_links']);

            $reloaded->publishWebsite(1, 10, null);
            $oldPublished = $fixture->publishedHtml();
            $reloaded->updateWebsiteSettings(1, 10, ['website_name' => 'Renamed Synthetic Site', 'social_links' => ''], null);
            $cleared = $fixture->application()->builder();
            $context = $cleared->websiteForCustomerService(1, 10);
            test_assert_same([], $context['website']['theme']['social_links']);
            test_assert_same('', $context['website']['social_links_text']);
            test_assert_true(!str_contains($cleared->previewHtml(1, 10, $fixture->homePageId), '<div class="social-card">'));
            test_assert_same($oldPublished, $fixture->publishedHtml(), 'Saving settings must not unexpectedly rewrite the live output.');

            $cleared->publishWebsite(1, 10, null);
            foreach ([$fixture->publishedHtml(), $fixture->publishedHtml('contact/index.html')] as $html) {
                test_assert_true(!str_contains($html, '<div class="social-card">'), 'Republish must remove the social card on every page.');
                test_assert_true(!str_contains($html, 'https://x.com/synthetic-fixture'));
                test_assert_true(str_contains($html, 'Renamed Synthetic Site'));
                test_assert_true(str_contains($html, 'Synthetic fixture footer.'));
            }
        } finally {
            $fixture->cleanup();
        }
    },
    'social settings workflow rejects another customer before database or published output changes' => static function (): void {
        $fixture = new BuilderSocialLinksFixture();
        try {
            $app = $fixture->application();
            $builder = $app->builder();
            $builder->updateWebsiteSettings(1, 10, ['website_name' => 'Synthetic Site', 'social_links' => 'https://instagram.com/synthetic-fixture'], null);
            $builder->publishWebsite(1, 10, null);
            $before = $fixture->publishedHtml();
            $pdo = $app->db()->pdo();
            $themeBefore = $pdo->query('SELECT theme_json FROM websites WHERE id = 20')->fetchColumn();
            $eventsBefore = $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn();

            test_assert_throws(static fn () => $builder->updateWebsiteSettings(2, 10, ['website_name' => 'Other customer edit', 'social_links' => ''], null), RuntimeException::class, 'Service not found.');
            test_assert_throws(static fn () => $builder->previewHtml(2, 10, $fixture->homePageId), RuntimeException::class, 'Service not found.');
            test_assert_throws(static fn () => $builder->publishWebsite(2, 10, null), RuntimeException::class, 'Service not found.');
            test_assert_same($themeBefore, $pdo->query('SELECT theme_json FROM websites WHERE id = 20')->fetchColumn());
            test_assert_same($eventsBefore, $pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_same($before, $fixture->publishedHtml());
        } finally {
            $fixture->cleanup();
        }
    },
];
