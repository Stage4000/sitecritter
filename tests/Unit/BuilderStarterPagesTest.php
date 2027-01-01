<?php

declare(strict_types=1);

use App\Services\BuilderBlockStack;
use App\Services\BuilderPageValidationException;
use App\Services\BuilderStarterPages;
use App\Services\BuilderStarterReview;
use Tests\Support\BuilderPublicationFixture;
use Tests\Support\BuilderStarterSchema;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderStarterSchema.php';

$withSite = static function (callable $run): void {
    $site = new BuilderPublicationFixture();
    try {
        $pdo = $site->app->db()->pdo();
        BuilderStarterSchema::prepare($pdo);
        App\Installer\BuilderStarterLibrary::install($site->app);
        $model = new BuilderStarterPages($site->app);
        $rows = $pdo->query("SELECT p.slug, p.id FROM template_pages p INNER JOIN templates t ON t.id = p.template_id
            WHERE t.name = 'Restaurant and Cafe Launch'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $template = (int) $pdo->query("SELECT id FROM templates WHERE name = 'Restaurant and Cafe Launch'")->fetchColumn();
        $menu = (int) $rows['/menu'];
        $booking = (int) $rows['/reservations'];
        $fields = [
            "take_$menu" => '1', "title_$menu" => 'Dinner menu', "slug_$menu" => '/supper',
            "take_$booking" => '1', "title_$booking" => 'Ask about a table', "slug_$booking" => '/visit/book',
        ];
        $run($site, $pdo, $model, $fields, $template, $menu, $booking);
    } finally {
        $site->cleanup();
    }
};

$snapshot = static function (PDO $pdo): array {
    $snapshot = [];
    foreach (['websites', 'website_pages', 'website_page_revisions', 'service_events', 'audit_logs', 'website_builder_releases'] as $table) {
        $snapshot[$table] = $pdo->query("SELECT * FROM $table ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    }
    return $snapshot;
};

return [
    'Starter review projects only selected drafts into the correct site navigation' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template, $menu, $booking) use ($snapshot): void {
                $before = $snapshot($pdo);
                $plan = $model->plan(1, 10, 1, $template, $fields);
                $review = new BuilderStarterReview($plan);
                $links = $review->navigation($plan['websiteId'], '/supper');
                test_assert_same(['starter-' . $menu, 'starter-' . $booking], array_column($links, 'id'));
                test_assert_same(['/supper', '/visit/book'], array_column($links, 'slug'));
                test_assert_same(0, $review->missingCount());
                test_assert_same([], $review->connections);
                test_assert_throws(static fn () => $review->navigation($plan['websiteId'] + 1, '/supper'), DomainException::class);
                test_assert_throws(static fn () => $review->navigation($plan['websiteId'], '/contact'), DomainException::class);
                $hidden = new BuilderStarterReview($model->plan(1, 10, 1, $template, $fields + ['hide' => '1']));
                test_assert_same([], $hidden->navigation($plan['websiteId'], '/supper'));
                $html = $hidden->preview($site->app, 1, 10, $menu);
                test_assert_true(str_contains($html, 'src="data:image/webp;base64,'));
                test_assert_true(str_contains($html, 'href="/visit/book"'));
                test_assert_true(!str_contains($html, '>Ask about a table</a>'));

                unset($fields["take_$booking"]);
                $partial = new BuilderStarterReview($model->plan(1, 10, 1, $template, $fields));
                test_assert_same(2, $partial->missingCount());
                test_assert_same([$booking => ['count' => 2, 'missing' => true]], $partial->connections);
                test_assert_throws(static fn () => $partial->preview($site->app, 1, 10, $booking), DomainException::class);
                test_assert_same(null, $partial->revise($fields, [], $menu, true));
                $mapped = $partial->revise($fields, ["link_$booking" => '/contact'], $booking, false);
                $connected = new BuilderStarterReview($model->plan(1, 10, 1, $template, $mapped));
                test_assert_same(0, $connected->missingCount());
                test_assert_same([$booking => ['count' => 2, 'missing' => false]], $connected->connections);
                $included = $connected->revise($mapped, [], $booking, true);
                test_assert_true(!isset($included["link_$booking"]));
                test_assert_same($plan['version'], $model->plan(1, 10, 1, $template, $included)['version']);
                test_assert_same($before, $snapshot($pdo));
            });
        },
    'Starter openings are typed, bounded and covered by the checked draft version' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template, $menu) use ($snapshot): void {
                $before = $snapshot($pdo);
                $original = $model->plan(1, 10, 1, $template, $fields);
                $first = $original['drafts'][0]['schema']['sections'][0];
                $title = "headline_$menu";
                $intro = "intro_$menu";
                $headline = 'À table • 春の料理';
                $copy = "This week’s menu <spring> & tea.\nPlease ask about ingredients.";
                $changed = $fields + [$title => $headline, $intro => str_replace("\n", "\r\n", $copy)];
                $edited = $model->plan(1, 10, 1, $template, $changed);
                test_assert_same([], $edited['errors']);
                test_assert_same(array_replace($first, ['heading' => $headline, 'body' => $copy]),
                    $edited['drafts'][0]['schema']['sections'][0]);
                test_assert_same($original['drafts'][1], $edited['drafts'][1]);
                test_assert_true($original['version'] !== $edited['version']);
                $html = (new BuilderStarterReview($edited))->preview($site->app, 1, 10, $menu);
                test_assert_true(str_contains($html, $headline));
                test_assert_true(str_contains($html, '&lt;spring&gt; &amp; tea.'));
                test_assert_true(!str_contains($html, '<spring>'));
                $custom = $changed + ["subhead_$menu" => 'Evening menu', "button_$menu" => 'Find a seat'];
                $revised = $model->plan(1, 10, 1, $template, $custom);
                test_assert_same([], $revised['errors']);
                $hero = $revised['drafts'][0]['schema']['sections'][0];
                test_assert_same('Evening menu', $hero['subheading']);
                test_assert_same(['label' => 'Find a seat', 'url' => '/visit/book'], $hero['button']);
                test_assert_same('Find a seat', $revised['options'][$menu]['links'][0]['label']);
                test_assert_true($edited['version'] !== $revised['version']);
                foreach ([["button_$menu", '  '], ["button_$menu", str_repeat('春', 41)],
                    ["subhead_$menu", str_repeat('茶', 267)], ["subhead_$menu", "hi\x07"]] as [$key, $value]) {
                    $bad = $model->plan(1, 10, 1, $template, array_replace($custom, [$key => $value]));
                    test_assert_true(isset($bad['errors'][$key]));
                    test_assert_same([], $bad['drafts']);
                }
                test_assert_throws(
                    static fn () => $site->app->builder()->addStarterPages(1, 10, 1, $template, $custom, $edited['version']),
                    BuilderPageValidationException::class
                );
                foreach ([[$title, '  '], [$title, str_repeat('春', 101)], [$intro, str_repeat('e', 801)], [$intro, "ab\x07c"]] as [$key, $bad]) {
                    $invalid = $model->plan(1, 10, 1, $template, $fields + [$key => $bad]);
                    test_assert_true(isset($invalid['errors'][$key]));
                    test_assert_same([], $invalid['drafts']);
                }
                test_assert_throws(
                    static fn () => $site->app->builder()->addStarterPages(1, 10, 1, $template, $changed, $original['version']),
                    BuilderPageValidationException::class
                );
                test_assert_same($before, $snapshot($pdo));
            });
        },
    'Every installed design can add editable drafts without assigning the homepage or changing the original site' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model) use ($snapshot): void {
                $before = $snapshot($pdo);
                foreach ($site->app->templates()->activeTemplates() as $summary) {
                    $template = (int) $summary['id'];
                    $choices = $model->plan(1, 10, 1, $template, null);
                    $fields = [];
                    foreach ($choices['options'] as $id => $option) {
                        test_assert_same(false, $option['selected']);
                        test_assert_true(!in_array($option['slug'], ['/', '/contact'], true));
                        $fields += ["take_$id" => '1', "slug_$id" => $option['slug'], "title_$id" => $option['title']];
                    }
                    $plan = $model->plan(1, 10, 1, $template, $fields);
                    test_assert_same([], $plan['errors'], $summary['name']);
                    test_assert_same(count($choices['options']), count($plan['drafts']));
                    $review = new BuilderStarterReview($plan);
                    test_assert_same(array_keys($choices['options']), array_values($review->pages));
                    foreach ($review->pages as $slug => $id) {
                        $html = $review->preview($site->app, 1, 10, $id);
                        test_assert_true(str_contains($html, '<body inert'), $summary['name'] . $slug);
                        test_assert_true(str_contains($html, "form-action 'none'"));
                        test_assert_true(!str_contains($html, '/assets/builder-demos/'), $summary['name'] . $slug);
                    }
                    $roundTrip = $fields;
                    foreach ($plan['options'] as $id => $option) {
                        foreach ($option['opening'] as $key => $value) {
                            $roundTrip[$key . '_' . $id] = $value;
                        }
                    }
                    $unchanged = $model->plan(1, 10, 1, $template, $roundTrip);
                    test_assert_same([], $unchanged['errors'], $summary['name']);
                    test_assert_same($plan['version'], $unchanged['version'], $summary['name']);
                    foreach ($plan['drafts'] as $draft) {
                        test_assert_same(0, $draft['isHomepage']);
                        test_assert_true(!empty(BuilderBlockStack::stored($draft['schema'])));
                    }
                }
                test_assert_same($before, $snapshot($pdo));
            });
        },
    'Conflicting titles start with distinct menu labels in the sample, editor and chooser but preserve typed titles' =>
        static function () use ($withSite): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template): void {
                $header = App\Services\BuilderSiteHeader::original()->values();
                $header['items'] = [['id' => '2', 'label' => 'STAY FOR LUNCH']];
                $pdo->prepare('UPDATE websites SET theme_json = ?')->execute([json_encode(['site_header' => $header], JSON_THROW_ON_ERROR)]);
                $plan = $model->plan(1, 10, 1, $template, null);
                $home = reset($plan['options']);
                test_assert_same('Home', $home['sample']);
                test_assert_same('Stay for lunch 2', $home['title']);
                $id = $home['id'];
                $single = $site->app->builder()->createPageDraftForCustomerService(1, 10, $id);
                test_assert_same($home['title'], $single['page']['title']);
                test_assert_true(str_contains($site->app->builder()->previewTemplatePage(1, 10, $id), '>Stay for lunch 2</a>'));
                $choice = ["take_$id" => '1', "title_$id" => 'Our kitchen', "slug_$id" => '/our-kitchen'];
                $review = $model->plan(1, 10, 1, $template, $choice);
                test_assert_same('Our kitchen', $review['drafts'][0]['title']);
                $long = str_repeat('é', 255);
                $shortened = BuilderStarterPages::draftTitle($long, [], [$long => true]);
                test_assert_same(255, mb_strlen($shortened));
                test_assert_true(str_ends_with($shortened, ' 2'));
            });
        },
    'One accepted review adds each selected draft once and keeps both existing pages and the checked release' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template) use ($snapshot): void {
                $site->publish();
                $before = $snapshot($pdo);
                $fields['hide'] = '1';
                $plan = $model->plan(1, 10, 1, $template, $fields);
                $save = static fn () => $site->app->builder()->addStarterPages(1, 10, 1, $template, $fields, $plan['version']);
                $ids = $save();
                test_assert_count(2, $ids);
                $after = $snapshot($pdo);
                foreach (['websites', 'website_builder_releases'] as $table) {
                    test_assert_same($before[$table], $after[$table]);
                }
                foreach (['website_pages', 'website_page_revisions', 'service_events', 'audit_logs'] as $table) {
                    test_assert_same($before[$table], array_slice($after[$table], 0, count($before[$table])));
                    test_assert_same(count($before[$table]) + 2, count($after[$table]));
                }
                foreach (array_slice($after['website_pages'], -2) as $index => $page) {
                    test_assert_same($ids[$index], (int) $page['id']);
                    test_assert_same(0, (int) $page['is_published']);
                    test_assert_same(null, $page['published_revision_id']);
                    test_assert_same(0, (int) $page['is_homepage']);
                    test_assert_true($plan['drafts'][$index]['schema']['hide_from_navigation']);
                    $revision = $after['website_page_revisions'][count($before['website_page_revisions']) + $index];
                    test_assert_same((int) $revision['id'], (int) $page['current_revision_id']);
                    test_assert_same(1, (int) $revision['revision_number']);
                    test_assert_same($plan['drafts'][$index]['schema'], json_decode($revision['content_json'], true, 16, JSON_THROW_ON_ERROR));
                }
                test_assert_throws($save, BuilderPageValidationException::class);
                test_assert_same($after, $snapshot($pdo));
            });
        },
    'Local buttons follow selected destinations including cards and packages without changing text, contacts or fragments' =>
        static function () use ($withSite): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template, $menu): void {
                $sections = [
                    ['type' => 'hero', 'heading' => 'See /reservations', 'button' => ['label' => 'Book', 'url' => '/reservations?seat=2#contact']],
                    ['type' => 'cards', 'items' => [
                        ['heading' => 'Same page', 'button' => ['label' => 'Top', 'url' => '#top']],
                        ['heading' => 'Elsewhere', 'button' => ['label' => 'Details', 'url' => 'https://example.test/reservations']],
                        ['heading' => 'Call', 'button' => ['label' => 'Call', 'url' => 'tel:+15555550101']],
                        ['heading' => 'Menu', 'button' => ['label' => 'Menu', 'url' => '/menu/']],
                    ]],
                    ['type' => 'pricing', 'plans' => [['heading' => 'Dinner', 'price' => 'Ask', 'button' => ['label' => 'Visit', 'url' => '/reservations']]]],
                    ['type' => 'cta', 'button' => ['label' => 'Contact', 'url' => '/contact']],
                    ['type' => 'cta', 'button' => ['label' => 'Other', 'url' => '/elsewhere']],
                ];
                $pdo->prepare('UPDATE template_pages SET content_json = ? WHERE id = ?')
                    ->execute([json_encode(['version' => 2, 'theme' => [], 'sections' => $sections], JSON_THROW_ON_ERROR), $menu]);
                $review = $model->plan(1, 10, 1, $template, $fields);
                test_assert_same([], $review['errors']);
                $saved = $review['drafts'][0]['schema']['sections'];
                test_assert_same('See /reservations', $saved[0]['heading']);
                test_assert_same('/visit/book?seat=2#contact', $saved[0]['button']['url']);
                test_assert_same($saved[0]['button']['url'], $review['options'][$menu]['links'][0]['href']);
                test_assert_same(['#top', 'https://example.test/reservations', 'tel:+15555550101', '/supper'],
                    array_column(array_column($saved[1]['items'], 'button'), 'url'));
                test_assert_same('/visit/book', $saved[2]['plans'][0]['button']['url']);
                test_assert_same('/contact', $saved[3]['button']['url']);
                test_assert_same('/elsewhere', $saved[4]['button']['url']);
                test_assert_same(['new', 'new', 'new', 'saved', 'check'], array_column($review['options'][$menu]['links'], 'kind'));
            });
        },
    'A legacy missing contact form follows the chosen Contact page while an on-page form retains its fragment' =>
        static function () use ($withSite): void {
            $withSite(static function ($site, $pdo, $model): void {
                $template = (int) $pdo->query("SELECT id FROM templates WHERE name = 'Local Services Starter'")->fetchColumn();
                $options = array_column($model->plan(1, 10, 1, $template, null)['options'], 'id', 'from');
                $home = $options['/'];
                $contact = $options['/contact'];
                $fields = ["take_$home" => '1', "title_$home" => 'Garden care', "slug_$home" => '/garden',
                    "take_$contact" => '1', "title_$contact" => 'Ask a question', "slug_$contact" => '/get-in-touch'];
                $current = $model->plan(1, 10, 1, $template, $fields);
                test_assert_same('/get-in-touch', $current['drafts'][0]['schema']['sections'][0]['button']['url']);
                test_assert_same('#contact', $current['drafts'][1]['schema']['sections'][0]['button']['url']);

                $legacy = ['version' => 1, 'theme' => [], 'sections' => [
                    ['type' => 'hero', 'heading' => 'Our work', 'button' => ['label' => 'Request a quote', 'url' => '#contact']],
                ]];
                $change = $pdo->prepare('UPDATE template_pages SET content_json = ? WHERE id = ?');
                $change->execute([json_encode($legacy, JSON_THROW_ON_ERROR), $home]);
                $only = $fields;
                unset($only["take_$contact"]);
                $unchanged = $model->plan(1, 10, 1, $template, $only);
                test_assert_same('#contact', $unchanged['drafts'][0]['schema']['sections'][0]['button']['url']);
                $linked = $model->plan(1, 10, 1, $template, $fields);
                test_assert_same('/get-in-touch', $linked['drafts'][0]['schema']['sections'][0]['button']['url']);
                test_assert_same('#contact', $linked['options'][$home]['links'][0]['from']);
                test_assert_same('/get-in-touch', $linked['options'][$home]['links'][0]['href']);
                $legacy['sections'][] = ['type' => 'form', 'enabled' => true, 'heading' => 'Contact', 'submit_label' => 'Ask'];
                $change->execute([json_encode($legacy, JSON_THROW_ON_ERROR), $home]);
                $local = $model->plan(1, 10, 1, $template, $fields);
                test_assert_same('#contact', $local['drafts'][0]['schema']['sections'][0]['button']['url']);
            });
        },
    'A bad address, omitted field or unknown choice cannot silently reduce the reviewed set' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template, $menu, $booking) use ($snapshot): void {
                $version = $model->plan(1, 10, 1, $template, $fields)['version'];
                $before = $snapshot($pdo);
                $partial = $fields;
                unset($partial["slug_$booking"]);
                foreach ([
                    [[], 'selection'],
                    [$partial, "take_$booking"],
                    [['take_999999' => '1'] + $fields, 'selection'],
                    [["title_$menu" => "Title\nMore"] + $fields, "title_$menu"],
                    [["slug_$booking" => '/supper'] + $fields, "slug_$booking"],
                    [["slug_$booking" => '/contact'] + $fields, "slug_$booking"],
                    [["slug_$booking" => '//elsewhere'] + $fields, "slug_$booking"],
                    [["slug_$booking" => '/visit#now'] + $fields, "slug_$booking"],
                ] as [$invalid, $key]) {
                    $plan = $model->plan(1, 10, 1, $template, $invalid);
                    test_assert_true(isset($plan['errors'][$key]));
                    test_assert_same([], $plan['drafts']);
                    test_assert_throws(static fn () => $site->app->builder()->addStarterPages(1, 10, 1, $template, $invalid, $version),
                        BuilderPageValidationException::class);
                    test_assert_same($before, $snapshot($pdo));
                }
            });
        },
    'Adding starter pages rejects stale content, site settings and page revisions even when the count is unchanged' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template, $menu) use ($snapshot): void {
                foreach ([
                    "UPDATE template_pages SET content_json = replace(content_json, 'menu', 'list') WHERE id = $menu",
                    "UPDATE websites SET theme_json = '{\"accent\":\"#112233\"}' WHERE id = 20",
                    'UPDATE website_pages SET current_revision_id = current_revision_id + 10 WHERE id = 1',
                ] as $change) {
                    $version = $model->plan(1, 10, 1, $template, $fields)['version'];
                    $pdo->exec($change);
                    $before = $snapshot($pdo);
                    test_assert_throws(static fn () => $site->app->builder()->addStarterPages(1, 10, 1, $template, $fields, $version),
                        BuilderPageValidationException::class, 'changed');
                    test_assert_same($before, $snapshot($pdo));
                }
            });
        },
    'A second audit failure rolls back all pages, events, revisions and audits, allowing a clean retry' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template) use ($snapshot): void {
                $version = $model->plan(1, 10, 1, $template, $fields)['version'];
                $save = static fn () => $site->app->builder()->addStarterPages(1, 10, 1, $template, $fields, $version);
                $before = $snapshot($pdo);
                $pdo->exec("CREATE TRIGGER stop_second BEFORE INSERT ON audit_logs
                    WHEN NEW.action = 'builder.page_created' AND (SELECT COUNT(*) FROM website_pages) = 4
                    BEGIN SELECT RAISE(ABORT, 'second audit'); END");
                test_assert_throws($save, PDOException::class, 'second audit');
                test_assert_same(false, $pdo->inTransaction());
                test_assert_same($before, $snapshot($pdo));
                $pdo->exec('DROP TRIGGER stop_second');
                test_assert_count(2, $save());
            });
        },
    'Recheck account, role, service, enrollment and template state at the point of writing' =>
        static function () use ($withSite, $snapshot): void {
            $withSite(static function ($site, $pdo, $model, $fields, $template) use ($snapshot): void {
                $version = $model->plan(1, 10, 1, $template, $fields)['version'];
                $save = static fn () => $site->app->builder()->addStarterPages(1, 10, 1, $template, $fields, $version);
                foreach ([
                    ['UPDATE users SET is_active = 0', 'UPDATE users SET is_active = 1'],
                    ['INSERT INTO user_roles VALUES (1,2)', 'DELETE FROM user_roles WHERE role_id = 2'],
                    ['UPDATE services SET parent_hold_service_id = 98', 'UPDATE services SET parent_hold_service_id = NULL'],
                    ["UPDATE services SET status = 'suspended'", "UPDATE services SET status = 'active'"],
                    ['UPDATE websites SET builder_enrolled = 0', 'UPDATE websites SET builder_enrolled = 1'],
                    ['UPDATE plans SET builder_enabled = 0', 'UPDATE plans SET builder_enabled = 1'],
                    ['UPDATE services SET customer_id = 2', 'UPDATE services SET customer_id = 1'],
                    ['UPDATE templates SET is_active = 0', 'UPDATE templates SET is_active = 1'],
                ] as [$stop, $restore]) {
                    $pdo->exec($stop);
                    $before = $snapshot($pdo);
                    test_assert_throws($save, DomainException::class);
                    test_assert_same($before, $snapshot($pdo));
                    $pdo->exec($restore);
                }
            });
        },
];
