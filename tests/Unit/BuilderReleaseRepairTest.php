<?php

declare(strict_types=1);

use App\View\BuilderPublicationView;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

$withMove = static function (callable $test): void {
    $fixture = new BuilderPublicationFixture();
    try {
        $save = static fn (string $url): array => $fixture->app->builder()->saveDraft(1, 10, $fixture->source->homePageId, [
            'title' => 'Welcome', 'slug' => '/', 'is_homepage' => 1, 'hero_heading' => 'Welcome',
            'hero_body' => 'Visit our new showroom.', 'button_label' => 'Call & collect', 'button_url' => $url,
        ], null);
        $save('/contact');
        $selected = $fixture->publish();
        $fixture->rename('/visit');
        $test($fixture, $selected, $save);
    } finally {
        $fixture->cleanup();
    }
};
$render = static fn (array $context, ?array $submitted = null): string =>
    BuilderPublicationView::body($context, ['roles' => ['customer']], null, null, $submitted);

return [
    'A blocked release offers only the exact current move and staging never changes the selected version' =>
        static function () use ($withMove, $render): void {
            $withMove(static function (BuilderPublicationFixture $f, string $selected) use ($render): void {
                $review = $f->publication->review(1, 10);
                test_assert_same(null, $review['candidate']);
                test_assert_same(['/contact -> /visit'], array_values($review['link_repair_tokens']));
                $token = array_key_first($review['link_repair_tokens']);
                $body = $render($review);
                test_assert_true(str_contains($body, 'name="stage_move"') && str_contains($body, 'Call &amp; collect'));
                test_assert_true(!str_contains($body, 'value="publish"') && !str_contains($body, 'class="release-page-diff"'));
                $revision = $f->revision();
                $before = $f->app->db()->pdo()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
                $staged = $f->publication->stageSuggestion(1, 10, $revision, $token, '/older -> /', []);
                test_assert_same("/older -> /\n/contact -> /visit", $staged['rules']);
                test_assert_same($revision, $f->revision());
                test_assert_same($before, $f->app->db()->pdo()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
                $pending = $render($review, ['revision' => $revision, 'rules' => $staged['rules'], 'omitted' => []]);
                test_assert_true(!str_contains($pending, 'name="stage_move"'));
                $f->rename('/newer');
                test_assert_throws(fn () => $f->publication->stageSuggestion(1, 10, $revision, $token, '', []), RuntimeException::class);
                test_assert_same($selected, $f->publication->context(1, 10)['redirect_state']['selected_release_id']);
                test_assert_same(['/contact -> /newer'], array_values($f->publication->review(1, 10)['link_repair_tokens']));
            });
        },
    'The link shortcut is withheld for sections, omitted targets, invalid origins and full redirect tables' =>
        static function () use ($withMove, $render): void {
            $withMove(static function (BuilderPublicationFixture $f, string $selected, callable $save) use ($render): void {
                $unavailable = static function () use ($f, $render): void {
                    $review = $f->publication->review(1, 10);
                    test_assert_true($review['report']['issues'] !== [] && $review['candidate'] === null);
                    test_assert_same([], $review['link_repair_tokens'] ?? []);
                    test_assert_true(!str_contains($render($review), 'name="stage_move"'));
                };
                $save('/contact#directions');
                $unavailable();
                $save('/contact');
                $f->publication->save(1, 10, 1, $f->revision(), '', [$f->source->contactPageId]);
                $unavailable();
                $rules = array_map(static fn (int $n): string => "/old-$n -> /", range(1, 20));
                $f->publication->save(1, 10, 1, $f->revision(), implode("\n", $rules), []);
                $unavailable();
                $f->publication->save(1, 10, 1, $f->revision(), '', []);
                $f->app->db()->pdo()->exec("UPDATE domains SET domain_name='different.example.invalid'");
                $unavailable();
                test_assert_same($selected, $f->publication->context(1, 10)['redirect_state']['selected_release_id']);
            });
        },
    'An address change cannot suggest a redirect to a members-only or unverified page' =>
        static function () use ($withMove, $render): void {
            $withMove(static function (BuilderPublicationFixture $f) use ($render): void {
                $pdo = $f->app->db()->pdo();
                $revision = $pdo->query('SELECT current_revision_id FROM website_pages WHERE id=' . $f->source->contactPageId)->fetchColumn();
                $restrict = $pdo->prepare('UPDATE website_page_revisions SET content_json=json_set(content_json, \'$.page_access\', json(?)) WHERE id=?');
                foreach ([['mode' => 'members', 'offer_id' => 1, 'offer_revision' => 1, 'visitor_copy' => 'Protected offer details'], ['mode' => 'invalid']] as $policy) {
                    $restrict->execute([json_encode($policy, JSON_THROW_ON_ERROR), $revision]);
                    $review = $f->publication->review(1, 10);
                    test_assert_same([], $review['link_repair_tokens'] ?? []);
                    $html = $render($review);
                    test_assert_true(!str_contains($html, 'Protected offer details'));
                    test_assert_true(!str_contains($html, 'name="stage_move"'));
                    test_assert_true(!str_contains($html, 'value="publish"'));
                }
            });
        },
    'A mixed review puts broken links ahead of working redirects and counts only blockers' =>
        static function () use ($withMove, $render): void {
            $withMove(static function (BuilderPublicationFixture $f, string $selected, callable $save) use ($render): void {
                $save('/old-shop');
                $f->app->builder()->createPage(1, 10, [
                    'title' => 'Locations', 'slug' => '/locations', 'hero_heading' => 'Where to find us',
                    'hero_body' => 'Visit this week.', 'button_label' => 'Find our shop', 'button_url' => '/contact',
                ], null);
                $f->publication->save(1, 10, 1, $f->revision(), '/old-shop -> /', []);
                $review = $f->publication->review(1, 10);
                test_assert_count(2, $review['report']['issues']);
                $body = $render($review);
                test_assert_true(str_contains($body, '1 saved link needs review'));
                test_assert_true(str_contains($body, 'Optional update'));
                test_assert_true(strpos($body, '<bdi>Find our shop</bdi>') < strpos($body, '<bdi>Call &amp; collect</bdi>'));
                test_assert_same(1, substr_count($body, 'name="stage_move"'));
                test_assert_true(!str_contains($body, 'value="publish"'));
                test_assert_same($selected, $review['redirect_state']['selected_release_id']);
            });
        },
    'Link labels are inert, distinct destinations are reachable from their source page and malformed checks offer no repair' =>
        static function () use ($withMove, $render): void {
            $withMove(static function (BuilderPublicationFixture $f) use ($render): void {
                $review = $f->publication->review(1, 10);
                $first = $review['report']['issues'][0];
                $review['report']['issues'][] = ['label' => '<img src=x onerror=alert(1)>', 'destination' => '/other'] + $first;
                $body = $render($review);
                test_assert_true(str_contains($body, '&lt;img src=x onerror=alert(1)&gt;'));
                test_assert_true(!str_contains($body, '<img src=x') && !str_contains($body, 'href="/other"'));
                foreach ([1, 2] as $index) {
                    test_assert_same(1, substr_count($body, 'id="release-link-' . $index . '"'));
                    test_assert_same(1, substr_count($body, 'href="#release-link-' . $index . '"'));
                }
                $review['report']['issues'][] = ['page_id' => 0];
                $incomplete = $render($review);
                test_assert_true(str_contains($incomplete, 'The link check did not finish.'));
                test_assert_true(!str_contains($incomplete, 'name="stage_move"'));
            });
        },
];
