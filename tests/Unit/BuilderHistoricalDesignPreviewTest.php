<?php

declare(strict_types=1);

use App\Controllers\BuilderController;
use App\Http\Request;
use Tests\Support\BuilderSocialLinksFixture;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

/** @param array<mixed> $query */
function history_preview_test_request(BuilderDraftControllerApplication $app, int $page, array $query): array
{
    $path = '/services/10/builder/pages/' . $page . '/preview';
    return builder_draft_response($app->router()->dispatch(new Request('GET', $path, $query, [], '', []), $app));
}

return [
    'private revision preview renders exact earlier content without selecting it or changing published bytes' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture): void {
            $app->router()->get('/services/{id}/builder/pages/{pageId}/preview', [BuilderController::class, 'previewPage']);
            $id = $fixture->contactPageId;
            $builder = $app->builder();
            $old = $builder->saveDraft(1, 10, $id, [
                'title'=>'Original contact','slug'=>'/contact','hero_heading'=>'Original saved design','hero_body'=>'Earlier text.',
                'form_enabled'=>'1','form_heading'=>'Old form','form_intro'=>'An earlier contact form.',
            ], null);
            $builder->publishWebsite(1, 10, null);
            $published = $fixture->publishedHtml('contact/index.html');
            $new = $builder->saveDraft(1, 10, $id, [
                'title'=>'Shared current title','slug'=>'/contact','hero_heading'=>'Current saved design','hero_body'=>'Newer text.',
            ], null);
            $history = ['history_revision'=>$old['revision']];
            $response = history_preview_test_request($app, $id, $history);
            test_assert_same(200, $response['status']);
            test_assert_same('private, no-store', $response['headers']['Cache-Control']);
            test_assert_same('noindex', $response['headers']['X-Robots-Tag']);
            test_assert_true(str_contains($response['headers']['Content-Security-Policy'], "form-action 'none'"));
            test_assert_true(str_contains($response['body'], 'Private preview of revision 2'));
            test_assert_true(str_contains($response['body'], 'Original saved design'));
            test_assert_true(!str_contains($response['body'], 'Current saved design'));
            test_assert_true(!str_contains($response['body'], '<form'));
            test_assert_true(str_contains($response['body'], '#builder-revision-history'));

            $editor = builder_draft_request($app, '/services/10/builder/pages/' . $id, [], 'GET');
            test_assert_true(str_contains($editor['body'], 'Preview revision 2 in a new tab'));
            test_assert_true(str_contains($editor['body'], '?history_revision=' . $old['revision']));
            test_assert_true(str_contains($editor['body'], 'Restore revision 2 as draft'));
            test_assert_true(str_contains(history_preview_test_request($app, $id, [])['body'], 'Current saved design'));
            test_assert_same(409, history_preview_test_request($app, $id, ['reviewed_revision'=>$old['revision']])['status']);
            $before = $builder->pageForCustomerService(1, 10, $id)['page'];
            test_assert_same($new['revision'], (string) $before['current_revision_id']);
            test_assert_same($old['revision'], (string) $before['published_revision_id']);
            test_assert_same($published, $fixture->publishedHtml('contact/index.html'));
            test_assert_same(3, count($before['revisions']));

            foreach (['0', 'malformed', ['unexpected'], $new['revision']] as $value) {
                test_assert_same(404, history_preview_test_request($app, $id, ['history_revision'=>$value])['status']);
            }
            foreach (['preview_font', 'access_preview', 'reviewed_revision'] as $mode) {
                test_assert_same(404, history_preview_test_request($app, $id, $history + [$mode=>'1'])['status']);
            }
            test_assert_same(404, history_preview_test_request($app, $fixture->homePageId, $history)['status']);
            $app->signedIn['customer_id'] = 2;
            $foreign = history_preview_test_request($app, $id, $history);
            test_assert_same(404, $foreign['status']);
            test_assert_true(!str_contains($foreign['body'], 'Original saved design'));
            $app->signedIn['customer_id'] = 1;
            $app->db()->pdo()->exec('UPDATE plans SET builder_enabled = 0 WHERE id = 1');
            test_assert_same(404, history_preview_test_request($app, $id, $history)['status']);
        });
    },
    'historical preview refuses members-only history rather than rendering previously protected copy' => static function (): void {
        with_builder_draft_controller(static function (BuilderDraftControllerApplication $app, BuilderSocialLinksFixture $fixture): void {
            $app->router()->get('/services/{id}/builder/pages/{pageId}/preview', [BuilderController::class, 'previewPage']);
            $id = $fixture->contactPageId;
            $old = $app->builder()->pageForCustomerService(1, 10, $id)['page'];
            $current = $app->builder()->saveDraft(1, 10, $id, ['title'=>'Now public','slug'=>'/contact','hero_heading'=>'New public'], null);
            $protected = $old['current_content'] + ['page_access' => [
                'mode'=>'members','offer_id'=>1,'offer_revision'=>1,'visitor_copy'=>'Private evidence',
            ]];
            $query = $app->db()->pdo()->prepare('UPDATE website_page_revisions SET content_json = ? WHERE id = ?');
            $query->execute([json_encode($protected, JSON_THROW_ON_ERROR), $old['current_revision_id']]);
            $response = history_preview_test_request($app, $id, ['history_revision'=>(string) $old['current_revision_id']]);
            test_assert_same(404, $response['status']);
            test_assert_true(!str_contains($response['body'], 'Private evidence'));
            $query->execute([$old['current_content_json'], $old['current_revision_id']]);
            $query->execute([json_encode($protected, JSON_THROW_ON_ERROR), (int) $current['revision']]);
            $response = history_preview_test_request($app, $id, ['history_revision'=>(string) $old['current_revision_id']]);
            test_assert_same(404, $response['status'], 'Current protected pages must not expose saved historical designs.');
            test_assert_true(!str_contains($response['body'], 'Private evidence'));
        });
    },
];
