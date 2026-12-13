<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/StoreEstimatesFixture.php';

return [
    'Estimate list identifies empty, working, fixed and changed versions within its site' => static function (): void {
        with_store_estimates_fixture(static function (callable $send, PDO $db, object $fixture, App\Application $app): void {
            $model = $app->storeEstimates();
            $path = '/services/10/store/estimates';
            test_assert_same(302, $send('POST', '/services/10/store/products/new', store_product_draft())['status']);
            $model->create(1, 10, 1, 'Office kit', '', hash('sha256', 'estimate-status-create'));
            $model->create(1, 11, 1, 'Other site estimate', '', hash('sha256', 'estimate-status-other'));

            $list = $model->workspace(1, 10);
            test_assert_same(1, count($list['estimates']));
            test_assert_same(0, (int) $list['estimates'][0]['item_count']);
            test_assert_same(null, $list['estimates'][0]['current_copy_id']);
            $empty = $send('GET', $path);
            test_assert_same(200, $empty['status']);
            test_assert_true(str_contains($empty['body'], 'Add items to estimate'));
            test_assert_true(!str_contains($empty['body'], 'Other site estimate'));
            test_assert_same(404, $send('GET', $path, [], 2)['status']);

            $model->add(1, 10, 1, 1, 1, 1, null, 1, null, '2', hash('sha256', 'estimate-status-add'));
            $working = $model->workspace(1, 10)['estimates'][0];
            test_assert_same(1, (int) $working['item_count']);
            test_assert_same(0, (int) $working['has_copy']);
            test_assert_true(str_contains($send('GET', $path)['body'], 'Working estimate'));

            $copy = $model->saveCopy(1, 10, 1, 1, 2, 'Office kit', '', [1 => '2'], hash('sha256', 'estimate-status-copy'));
            $fixed = $model->workspace(1, 10)['estimates'][0];
            test_assert_same((int) $copy['copy_id'], (int) $fixed['current_copy_id']);
            test_assert_same(1, (int) $fixed['has_copy']);
            $fixedPage = $send('GET', $path)['body'];
            test_assert_true(str_contains($fixedPage, 'Fixed copy saved for this version'));
            test_assert_true(str_contains($fixedPage, $path . '/1/copies/' . (int) $copy['copy_id']));

            $model->saveDraft(1, 10, 1, 1, (int) $copy['revision'], 'Office kit', '', [1 => '3'], hash('sha256', 'estimate-status-change'));
            $changed = $model->workspace(1, 10)['estimates'][0];
            test_assert_same(1, (int) $changed['item_count']);
            test_assert_same(null, $changed['current_copy_id']);
            test_assert_same(1, (int) $changed['has_copy']);
            $changedPage = $send('GET', $path)['body'];
            test_assert_true(str_contains($changedPage, 'Changes since the last fixed copy'));
            test_assert_true(!str_contains($changedPage, $path . '/1/copies/' . (int) $copy['copy_id']));
            test_assert_same(1, (int) $db->query('SELECT COUNT(*) FROM website_store_estimate_copies')->fetchColumn());
        });
    },
];
