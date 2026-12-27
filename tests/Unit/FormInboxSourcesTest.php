<?php

declare(strict_types=1);

use App\Services\FormInboxSources;
use App\View\BuilderPageVersion;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Form pages follow actual draft moves, publish, pause, rollback, removal and withdrawal' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app = $fixture->app;
            $pdo = $app->db()->pdo();
            $page = $fixture->source->contactPageId;
            $save = static function (array $blocks) use ($app, $page): void {
                $app->builder()->saveDraft(1, 10, $page, [
                    'title' => 'Contact', 'slug' => '/contact', 'content_mode' => 'blocks',
                    'block_stack_json' => json_encode($blocks, JSON_THROW_ON_ERROR),
                ], 1);
            };
            $read = static fn () => FormInboxSources::read($pdo, 1, 10, 20);
            $hero = ['type' => 'hero', 'heading' => 'Get in touch', 'body' => 'Start planning a visit to the studio.'];
            $note = ['type' => 'content', 'heading' => 'Draft notes', 'body' => 'Never in the inbox', 'draft_only' => true];
            $form = ['type' => 'form', 'heading' => 'Plan your visit', 'enabled' => true,
                'submit_label' => 'Ask the studio', 'success_message' => 'We will reply soon.'];
            test_assert_same([], $read()->pages);
            $save([$hero, $note, $form]);
            $before = (int) $pdo->query('SELECT total_changes()')->fetchColumn();
            $draft = $read();
            test_assert_same($before, (int) $pdo->query('SELECT total_changes()')->fetchColumn());
            test_assert_same(false, $draft->incomplete);
            test_assert_same(1, count($draft->pages));
            $source = $draft->pages[0];
            test_assert_same([BuilderPageVersion::Draft, true, null], [$source['version'], $source['draft'], $source['published']]);
            $revision = $pdo->query("SELECT current_revision_id FROM website_pages WHERE id = $page")->fetchColumn();
            test_assert_same("/services/10/builder/pages/$page#design-3-review-$revision", $source['edit']);
            test_assert_true(!str_contains(serialize($draft), 'Never in the inbox'));
            test_assert_true(!str_contains(serialize($draft), 'Plan your visit'));

            $first = $fixture->publish();
            test_assert_same(BuilderPageVersion::Published, $read()->pages[0]['version']);
            $form['enabled'] = false;
            $save([$hero, $form]);
            $paused = $read()->pages[0];
            test_assert_same([BuilderPageVersion::Changed, false, true, 2], [
                $paused['version'], $paused['draft'], $paused['published'], $paused['position'],
            ]);
            test_assert_true($paused['edit'] !== $source['edit']);
            $fixture->publish();
            test_assert_same(false, $read()->pages[0]['published']);
            $fixture->publication->rollback(1, 10, 1, $fixture->revision(), $first);
            test_assert_same($paused, $read()->pages[0]);
            $save([$hero]);
            $removed = $read()->pages[0];
            test_assert_same([null, true, null], [$removed['draft'], $removed['published'], $removed['position']]);
            test_assert_same("/services/10/builder/pages/$page", $removed['edit']);
            $fixture->publication->withdraw(1, 10, 1, $fixture->revision());
            test_assert_same([], $read()->pages);
        } finally {
            $fixture->cleanup();
        }
    },
    'Classic form targets follow the editor order and never cross a site, enrollment, session or revision boundary' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $session = $_SESSION ?? [];
        try {
            $app = $fixture->app;
            $pdo = $app->db()->pdo();
            $page = $fixture->source->contactPageId;
            $home = $fixture->source->homePageId;
            $app->builder()->saveDraft(1, 10, $page, ['title' => 'Questions', 'slug' => '/contact',
                'hero_heading' => 'Talk to us', 'form_enabled' => '1', 'section_order' => 'hero,form,content,features,gallery'], null);
            $read = static fn () => FormInboxSources::read($pdo, 1, 10, 20, $page, true);
            test_assert_same(2, $read()->pages[0]['position']);
            $pdo->exec("INSERT INTO website_form_submissions
                    (id,website_id,page_id,source_page_id,source_page_title,inbox_archived_at) VALUES
                    (91,20,$page,NULL,NULL,NULL),
                    (92,20,$page,$page,'Former title','2026-12-01'),
                    (93,20,$home,$page,'Mismatched reference',NULL),
                    (94,21,$page,$page,'Different website',NULL),
                    (95,20,$page,NULL,'Partial snapshot',NULL)");
            test_assert_same(null, $read()->totals);
            test_assert_same([$page => ['inbox' => 1, 'archive' => 1]],
                FormInboxSources::read($pdo, 1, 10, 20, withTotals: true)->totals);
            test_assert_same([], FormInboxSources::read($pdo, 1, 10, 20, $home, true)->pages);
            test_assert_same(null, FormInboxSources::read($pdo, 2, 10, 20));
            test_assert_same(null, FormInboxSources::read($pdo, 1, 11, 20));
            test_assert_same(null, FormInboxSources::read($pdo, 1, 10, 21));
            foreach (['customer_support_session', 'admin_customer_preview'] as $flag) {
                $_SESSION[$flag] = true;
                test_assert_same(null, $read());
                unset($_SESSION[$flag]);
            }
            $pdo->exec('UPDATE websites SET builder_enrolled=0');
            test_assert_same(null, $read());
            $pdo->exec('UPDATE websites SET builder_enrolled=1; UPDATE services SET parent_hold_service_id=123');
            test_assert_same(null, $read());
            $pdo->exec("UPDATE services SET parent_hold_service_id=NULL;
                UPDATE website_pages SET current_revision_id=(SELECT current_revision_id FROM website_pages WHERE id=$page) WHERE id=$home");
            $result = FormInboxSources::read($pdo, 1, 10, 20);
            test_assert_same(true, $result->incomplete);
            test_assert_same([$page], array_column($result->pages, 'id'));
        } finally {
            $_SESSION = $session;
            $fixture->cleanup();
        }
    },
    'The form directory bounds each read and skips damaged or restricted designs without guessing a block' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $pdo = $fixture->app->db()->pdo();
            $page = $pdo->prepare('INSERT INTO website_pages (id,website_id,title,slug,current_revision_id,is_published) VALUES (?,20,?,?,?,0)');
            $revision = $pdo->prepare('INSERT INTO website_page_revisions (id,page_id,content_json) VALUES (?,?,?)');
            $block = ['type' => 'form', 'enabled' => true];
            $valid = ['version' => 2, 'theme' => [], 'sections' => [$block]];
            $cases = [
                10 => 'invalid json',
                11 => json_encode($valid + ['page_access' => ['mode' => 'members']]),
                12 => json_encode(['sections' => [$block, $block]] + $valid),
                13 => json_encode(['sections' => [['type' => 'form', 'enabled' => 'no']]] + $valid),
            ];
            foreach (range(10, 23) as $id) {
                $page->execute([$id, "Page $id", "/page-$id", $id]);
                $revision->execute([$id, $id, $cases[$id] ?? json_encode($valid)]);
            }
            $first = FormInboxSources::read($pdo, 1, 10, 20);
            test_assert_same(true, $first->incomplete);
            test_assert_same(range(14, 19), array_column($first->pages, 'id'));
            $last = FormInboxSources::read($pdo, 1, 10, 20, $first->next);
            test_assert_same(range(20, 23), array_column($last->pages, 'id'));
            test_assert_same(null, $last->next);
            test_assert_same(false, $last->incomplete);
        } finally {
            $fixture->cleanup();
        }
    },
];
