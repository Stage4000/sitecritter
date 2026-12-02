<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';

return [
    'origin page filter keeps saved deleted-page receipts scoped through inbox and archive' => static function (): void {
        [$fixture, $app, $pdo] = forms_delivery_fixture(false);
        try {
            $insert = $pdo->prepare('INSERT INTO website_form_submissions
                (id, website_id, page_id, source_page_id, source_page_title, submitted_name, submitted_email, submitted_message, created_at, inbox_archived_at)
                VALUES (?, 20, ?, ?, ?, ?, ?, ?, NOW(), ?)');
            $insert->execute([701, $fixture->contactPageId, $fixture->contactPageId, 'Contact', 'A', 'a@example.test', 'First', null]);
            $insert->execute([702, null, 9001, 'Retired page', 'B', 'b@example.test', 'Second', null]);
            $insert->execute([703, null, 9001, 'Retired page', 'C', 'c@example.test', 'Third', '2026-01-01']);
            $forms = $app->forms();
            $all = $forms->workspace(1, 10);
            test_assert_same([702, 701], array_map('intval', array_column($all['messages'], 'id')));
            $old = $forms->workspace(1, 10, null, null, false, false, '', 9001);
            test_assert_same([702], array_map('intval', array_column($old['messages'], 'id')));
            test_assert_same([703], array_map('intval', array_column($forms->workspace(1, 10, null, null, true, false, '', 9001)['messages'], 'id')));
            test_assert_same([], $forms->workspace(1, 10, null, null, false, false, 'First', 9001)['messages']);
            test_assert_same([701], array_map('intval', array_column($forms->workspace(1, 10, null, null, false, false, '', $fixture->contactPageId)['messages'], 'id')));
            test_assert_same('Retired page', $old['sourcePages'][array_search(9001, array_map('intval', array_column($old['sourcePages'], 'id')), true)]['title']);
            $view = new App\View\View(dirname(__DIR__, 2) . '/views', $app);
            $html = $view->renderStandalone('customer/messages-index', $old);
            test_assert_true(str_contains($html, 'name="page"') && str_contains($html, 'page=9001') && str_contains($html, 'Clear page filter'));
            test_assert_true(!str_contains($html, 'a@example.test') && !str_contains($html, 'b@example.test'));
            test_assert_throws(fn () => $forms->workspace(2, 10, null, null, false, false, '', 9001), RuntimeException::class);
            test_assert_throws(fn () => $forms->workspace(1, 10, null, null, false, false, '', -1), RuntimeException::class);
        } finally { $fixture->cleanup(); }
    },
    'site-scoped inbox and archive show escaped bounded openings while detail keeps the original' => static function (): void {
        [$fixture, $app, $pdo] = forms_delivery_fixture(false);
        try {
            $long = "<details> hello\n\t" . str_repeat('é', 170) . ' Only in detail';
            $short = "Archived\n hello!";
            $create = $pdo->prepare('INSERT INTO website_form_submissions
                (id, website_id, page_id, submitted_name, submitted_email, submitted_phone, submitted_message, created_at, inbox_archived_at)
                VALUES (?, 20, ?, ?, ?, ?, ?, NOW(), ?)');
            $create->execute([601, $fixture->contactPageId, 'Visitor', 'still-private@example.test', '12345', $long, null]);
            $create->execute([602, $fixture->contactPageId, 'Visitor', 'still-private@example.test', '12345', $short, '2026-01-01']);
            $view = new App\View\View(dirname(__DIR__, 2) . '/views', $app);
            $inbox = $app->forms()->workspace(1, 10);
            $item = $inbox['messages'][0];
            test_assert_same(601, (int) $item['id']);
            test_assert_same(false, isset($item['submitted_email'], $item['submitted_phone'], $item['submitted_message']));
            test_assert_true(str_starts_with($item['message_preview'], '<details> hello '));
            test_assert_true(str_ends_with($item['message_preview'], '…'));
            test_assert_true(mb_strlen($item['message_preview'], 'UTF-8') <= 121);
            $html = $view->renderStandalone('customer/messages-index', $inbox);
            test_assert_true(str_contains($html, '&lt;details&gt; hello '));
            test_assert_true(!str_contains($html, '<details> hello'));
            test_assert_true(!str_contains($html, 'still-private@example.test') && !str_contains($html, 'Only in detail'));
            $archive = $app->forms()->workspace(1, 10, null, null, true);
            test_assert_same('Archived hello!', $archive['messages'][0]['message_preview']);
            test_assert_true(str_contains($view->renderStandalone('customer/messages-index', $archive), 'Archived hello!'));
            test_assert_same($long, $app->forms()->workspace(1, 10, null, 601)['message']['submitted_message']);
            try {
                $app->forms()->workspace(2, 10);
                throw new LogicException('Cross-customer inbox was visible.');
            } catch (RuntimeException $error) {
                test_assert_same('Website messages are unavailable.', $error->getMessage());
            }
        } finally {
            $fixture->cleanup();
        }
    },
];
