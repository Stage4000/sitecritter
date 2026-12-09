<?php

declare(strict_types=1);

use App\Controllers\BuilderController;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

/** @param array<string,string> $values */
function builder_revision_restore_request(BuilderDraftControllerApplication $app, int $page, array $values): array
{
    return builder_draft_request($app, '/services/10/builder/pages/' . $page . '/revisions/restore', $values);
}

return [
    'Builder restore appends owned historical design without changing the current page identity or live output' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture): void {
            $app->router()->post('/services/{id}/builder/pages/{pageId}/revisions/restore', [BuilderController::class, 'restoreRevision']);
            $id = $fixture->contactPageId;
            $path = '/services/10/builder/pages/' . $id;
            $pdo = $app->db()->pdo();
            $builder = $app->builder();
            $old = $builder->saveDraft(1, 10, $id, [
                'title'=>'Historical contact', 'slug'=>'/old-contact', 'hero_heading'=>'Saved original heading',
                'hero_body'=>'Earlier body copy.', 'accent_color'=>'#1456a1',
            ], null);
            $builder->publishWebsite(1, 10, null);
            $published = $fixture->publishedHtml('old-contact/index.html');
            $current = $builder->saveDraft(1, 10, $id, [
                'title'=>'Current contact', 'slug'=>'/contact', 'seo_title'=>'Current search title', 'seo_description'=>'Current search summary.',
                'hero_heading'=>'Edited replacement heading', 'hero_body'=>'Newer page body.',
            ], null);
            $editor = builder_draft_request($app, $path, [], 'GET');
            test_assert_true(str_contains($editor['body'], 'id="builder-revision-restore-form"'));
            test_assert_true(str_contains($editor['body'], 'Restore revision 2 as draft'));
            $valid = ['_csrf'=>'synthetic-browser-token', 'source_revision'=>$old['revision'], 'expected_revision'=>$current['revision']];
            $count = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions WHERE page_id = ' . $id)->fetchColumn();
            $before = $count();

            builder_revision_restore_request($app, $id, array_replace($valid, ['_csrf' => 'expired']));
            $foreignSource = $builder->pageForCustomerService(1, 10, $fixture->homePageId)['page']['current_revision_id'];
            builder_revision_restore_request($app, $id, array_replace($valid, ['source_revision' => (string) $foreignSource]));
            builder_revision_restore_request($app, $id, array_replace($valid, ['expected_revision' => $old['revision']]));
            builder_revision_restore_request($app, $id, array_replace($valid, ['source_revision' => $current['revision']]));
            $app->signedIn['customer_id'] = 2;
            builder_revision_restore_request($app, $id, $valid);
            $app->signedIn['customer_id'] = 1;
            test_assert_same($before, $count(), 'Every unauthenticated, stale, and cross-page operation must leave history unchanged.');

            $pdo->exec("CREATE TRIGGER fail_restore_event BEFORE INSERT ON audit_logs
                WHEN NEW.action = 'builder.page_draft_restored'
                BEGIN SELECT RAISE(ABORT, 'synthetic late failure'); END");
            builder_revision_restore_request($app, $id, $valid);
            test_assert_same($before, $count(), 'The new revision rolls back after a late audit failure.');
            test_assert_same($current['revision'], (string) $builder->pageForCustomerService(1, 10, $id)['page']['current_revision_id']);
            $pdo->exec('DROP TRIGGER fail_restore_event');

            $response = builder_revision_restore_request($app, $id, $valid);
            test_assert_same(302, $response['status']);
            test_assert_same($path . '#builder-revision-history', $response['headers']['Location']);
            test_assert_same($before + 1, $count());
            $after = $builder->pageForCustomerService(1, 10, $id)['page'];
            test_assert_same('Current contact', $after['title']);
            test_assert_same('/contact', $after['slug']);
            test_assert_same('Current search title', $after['seo_title']);
            test_assert_same('Current search summary.', $after['seo_description']);
            test_assert_same($old['revision'], (string) $after['published_revision_id']);
            test_assert_same('#1456a1', $after['current_content']['theme']['accent']);
            test_assert_same($published, $fixture->publishedHtml('old-contact/index.html'));
            $preview = $builder->previewHtml(1, 10, $id);
            test_assert_true(str_contains($preview, 'Saved original heading'));
            test_assert_true(!str_contains($preview, 'Edited replacement heading'));
            test_assert_same(1, (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'builder.page_draft_restored'")->fetchColumn());
            builder_revision_restore_request($app, $id, $valid);
            test_assert_same($before + 1, $count(), 'Repeated form submissions must not append another revision.');
        });
    },
    'Builder restore refuses to copy historical members-only content or modify a restricted current draft' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture): void {
            $id = $fixture->contactPageId;
            $builder = $app->builder();
            $pdo = $app->db()->pdo();
            $old = $builder->pageForCustomerService(1, 10, $id)['page'];
            $current = $builder->saveDraft(1, 10, $id, ['title'=>'Current','slug'=>'/contact','hero_heading'=>'Current'], null);
            $source = (int) $old['current_revision_id'];
            $currentId = (int) $current['revision'];
            $protected = $old['current_content'] + ['page_access' => [
                'mode'=>'members', 'offer_id'=>1, 'offer_revision'=>1, 'visitor_copy'=>'Protected content.',
            ]];
            $write = $pdo->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = ?');
            $write->execute([json_encode($protected, JSON_THROW_ON_ERROR), $source]);
            test_assert_throws(fn () => $builder->restoreDraftDesign(1, 10, $id, $source, $currentId, 7),
                App\Services\BuilderPageValidationException::class);
            $write->execute([$old['current_content_json'], $source]);
            $write->execute([json_encode($protected, JSON_THROW_ON_ERROR), $currentId]);
            test_assert_throws(fn () => $builder->restoreDraftDesign(1, 10, $id, $source, $currentId, 7),
                App\Services\BuilderPageValidationException::class);
            test_assert_same(2, (int) $pdo->query('SELECT COUNT(*) FROM website_page_revisions WHERE page_id = ' . $id)->fetchColumn());
            test_assert_same($currentId, (int) $pdo->query('SELECT current_revision_id FROM website_pages WHERE id = ' . $id)->fetchColumn());
        });
    },
];
