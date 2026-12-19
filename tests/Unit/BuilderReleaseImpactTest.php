<?php

declare(strict_types=1);

use App\Services\BuilderReleaseImpact;
use App\Services\BuilderReleasePreview;
use App\Services\BuilderSiteDesignEditor;
use App\Services\BuilderSiteStyles;
use App\View\BuilderPublicationView;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$withComparison = static function (callable $test): void {
    $fixture = new BuilderPublicationFixture();
    $session = $_SESSION ?? [];
    try {
        unset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY]);
        $test($fixture, new BuilderReleasePreview($fixture->app));
    } finally {
        $_SESSION = $session;
        $fixture->cleanup();
    }
};

return [
    'Release review follows shared output without disclosing old copy or rewriting page revisions' => static function () use ($withComparison): void {
        $withComparison(static function (BuilderPublicationFixture $f, BuilderReleasePreview $preview): void {
            $settings = ['website_name' => 'Harbor Notes', 'accent_color' => '#484855', 'footer_text' => 'Previous address'];
            $f->app->builder()->updateWebsiteSettings(1, 10, $settings, 1);
            $selected = $f->publish();
            $before = $f->publication->context(1, 10);
            $settings['footer_text'] = 'Find us on the pier';
            $f->app->builder()->updateWebsiteSettings(1, 10, $settings, 1);
            $review = $f->publication->review(1, 10);
            $candidate = $review['candidate'];
            $impact = $review['impact'];
            test_assert_same($before['website']['pages'], $review['website']['pages']);
            test_assert_same([1 => ['footer'], 2 => ['footer']], $impact->pages);
            $result = $preview->read(1, 10, $candidate['id'], null, null);
            test_assert_same(['Output changed', 'Output changed'], array_column($result['pages'], 'change'));
            test_assert_same([['area' => 'footer', 'label' => 'Footer', 'section' => null]], $result['pages'][0]['steps']);
            test_assert_same($impact->comparison, $result['comparison']);
            test_assert_same($candidate['files']['index.html'], $result['pages'][0]['html']);
            test_assert_true(str_contains($result['pages'][0]['html'], 'Find us on the pier'));
            test_assert_true(!str_contains(json_encode($result, JSON_THROW_ON_ERROR), $selected));
            foreach ([$review, $result, $f->publication->context(1, 10)] as $data) {
                test_assert_true(!str_contains(serialize($data), 'Previous address'));
            }

            $render = static fn (array $roles, ?array $submitted = null): string =>
                BuilderPublicationView::body($review, ['roles' => $roles], null, null, $submitted);
            $html = $render(['customer']);
            test_assert_same(2, substr_count($html, 'data-release-page-state="output"'));
            test_assert_true(!str_contains($html, 'This saved draft matches the selected release.'));
            test_assert_true(str_contains($html, 'data-review-changes aria-haspopup'));
            test_assert_true(!str_contains($render(['customer', 'support']), 'data-review-tour'));
            test_assert_true(!str_contains($render(['customer'], ['rules' => '', 'omitted' => [2]]), 'id="release-output"'));

            $settings['accent_color'] = '#305284';
            $settings['website_name'] = 'Port Notes';
            $f->app->builder()->updateWebsiteSettings(1, 10, $settings, 1);
            $latest = $f->publication->review(1, 10);
            // With page-specific colors, changing the site default did not
            // change the stylesheet. Applying site styles must do so.
            test_assert_same(['header', 'footer'], $latest['impact']->pages[1]);
            $editor = new BuilderSiteDesignEditor($f->app);
            $style = $editor->read(1, 1, 10, '1:1:10:20', 'styles');
            $design = ['font' => 'editorial', 'color' => '#21634e', 'buttons' => 'pill', 'palette' => 'grove',
                'source' => 'site', 'width' => 'narrow'];
            $editor->save(1, 1, 10, '1:1:10:20', $style['version'],
                BuilderSiteStyles::fromRequest(json_encode($design, JSON_THROW_ON_ERROR)), static function (): void {});
            $styled = $f->publication->review(1, 10);
            test_assert_same(['styles', 'header', 'footer'], $styled['impact']->pages[1]);
            test_assert_true($impact->comparison !== $latest['impact']->comparison);
            test_assert_same(null, $preview->read(1, 10, $candidate['id'], null, null));
            test_assert_same($selected, $f->publication->selected(1, 10)['id']);
        });
    },
    'Release review distinguishes a redirect from rendered page changes, moves and removals' => static function () use ($withComparison): void {
        $withComparison(static function (BuilderPublicationFixture $f, BuilderReleasePreview $preview): void {
            $pub = $f->publication;
            test_assert_same(null, $pub->review(1, 10)['impact']);
            $f->publish();
            test_assert_same(null, $pub->review(1, 10)['impact']);
            $pub->save(1, 10, 1, $f->revision(), '/visit -> /contact', []);
            $routing = $pub->review(1, 10);
            test_assert_same([], $routing['impact']->pages);
            test_assert_true(!str_contains(BuilderPublicationView::body($routing, null, null, null, null), 'id="release-output"'));
            $pub->save(1, 10, 1, $f->revision(), '', []);
            $f->rename();
            $moved = $pub->review(1, 10);
            test_assert_same(['header'], $moved['impact']->pages[1]);
            test_assert_same(['details', 'header', 'content'], $moved['impact']->pages[2]);
            $result = $preview->read(1, 10, $moved['candidate']['id'], null, null);
            test_assert_same(['Output changed', 'Moved'], array_column($result['pages'], 'change'));
            $pub->save(1, 10, 1, $f->revision(), '', [2]);
            $reduced = $pub->review(1, 10);
            test_assert_same([1 => ['header']], $reduced['impact']->pages);
            $result = $preview->read(1, 10, $reduced['candidate']['id'], null, null);
            test_assert_same(['1'], array_column($result['pages'], 'id'));
            test_assert_true(!str_contains(serialize($result), 'Contact our sample team.'));
            $f->publish();
            $pub->save(1, 10, 1, $f->revision(), '', []);
            $restored = $pub->review(1, 10);
            test_assert_same(['new'], $restored['impact']->pages[2]);
        });
    },
    'Release comparison uses current positions only for unambiguous section edits' => static function () use ($withComparison): void {
        $withComparison(static function (BuilderPublicationFixture $f): void {
            $save = static function (array $titles) use ($f): void {
                $stack = array_map(static fn (string $title): array => ['type' => 'content', 'heading' => $title, 'body' => 'From the studio.'], $titles);
                $f->app->builder()->saveDraft(1, 10, 1, [
                    'title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                    'block_stack_json' => json_encode($stack, JSON_THROW_ON_ERROR),
                ], 1);
            };
            $save(['Spring', 'Summer', 'Fall']);
            $f->publish();
            $save(['Spring', 'Solstice', 'Harvest']);
            $changed = $f->publication->review(1, 10);
            test_assert_same([1 => ['content']], $changed['impact']->pages);
            test_assert_same([2, 3], array_column($changed['impact']->steps(1), 'section'));
            $save(['Spring', 'Fall']);
            $shorter = $f->publication->review(1, 10);
            test_assert_same([['area' => 'content', 'label' => 'Page sections', 'section' => null]], $shorter['impact']->steps(1));
            $save(['Spring', 'Summer', 'Fall']);
            $restored = $f->publication->review(1, 10);
            test_assert_same([], $restored['impact']->pages);
            $legacy = BuilderReleaseImpact::compare(str_repeat('a', 64), [1 => '<main>Earlier output</main>'], $restored['candidate']);
            test_assert_same([1 => ['page'], 2 => ['new']], $legacy->pages);
        });
    },
    'Release review rejects foreign or inconsistent historical files even with a matching manifest checksum' => static function () use ($withComparison): void {
        $withComparison(static function (BuilderPublicationFixture $f): void {
            $f->publish();
            $db = $f->app->db()->pdo();
            $saved = json_decode($db->query('SELECT payload_json FROM website_builder_releases')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
            $f->rename();
            foreach (['customer_id', 'service_id', 'website_id', 'missing', 'duplicate'] as $case) {
                $payload = $saved;
                $manifest = json_decode($payload['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
                if ($case === 'missing') {
                    unset($payload['files']['index.html'], $manifest['files']['index.html']);
                } elseif ($case === 'duplicate') {
                    $manifest['pages'][1]['page_id'] = $manifest['pages'][0]['page_id'];
                } else {
                    $manifest['site'][$case] = 999;
                }
                $payload['manifestJson'] = json_encode($manifest, JSON_THROW_ON_ERROR);
                $payload['id'] = hash('sha256', $payload['manifestJson']);
                $db->prepare('UPDATE website_builder_releases SET payload_json = ?, id = ?')
                    ->execute([json_encode($payload, JSON_THROW_ON_ERROR), $payload['id']]);
                $db->prepare('UPDATE website_redirect_drafts SET selected_release_id = ?')->execute([$payload['id']]);
                $review = $f->publication->review(1, 10);
                test_assert_true($review['selected_error'] !== null);
                test_assert_same(null, $review['selected_page_bindings']);
                test_assert_same(null, $review['impact']);
                test_assert_true(!str_contains(BuilderPublicationView::body($review, null, null, null, null), 'id="release-output"'));
            }
        });
    },
];
