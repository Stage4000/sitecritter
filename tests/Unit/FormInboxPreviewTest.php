<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/FormsDeliveryFixture.php';

return [
    'folder totals stay website scoped and independent of message filters and paging' => static function (): void {
        [$fixture, $app, $pdo] = forms_delivery_fixture(false);
        try {
            $insert = $pdo->prepare('INSERT INTO website_form_submissions
                (id, website_id, page_id, submitted_name, submitted_email, submitted_message, created_at, inbox_archived_at)
                VALUES (?, 20, ?, ?, ?, ?, NOW(), ?)');
            $insert->execute([701, $fixture->contactPageId, 'A', 'a@example.test', 'Inbox', null]);
            $insert->execute([702, $fixture->contactPageId, 'B', 'b@example.test', 'Archive', '2026-01-01']);
            $insert->execute([703, null, 'C', 'c@example.test', 'Invalid orphan', null]);
            $forms = $app->forms();
            $inbox = $forms->workspace(1, 10);
            test_assert_same(['inbox'=>1, 'archive'=>1], $inbox['folderCounts']);
            test_assert_same($inbox['folderCounts'], $forms->workspace(1, 10, 702, null, false, false, 'nothing')['folderCounts']);
            test_assert_same($inbox['folderCounts'], $forms->workspace(1, 10, null, null, true, true)['folderCounts']);
            $view = new App\View\View(dirname(__DIR__, 2) . '/views', $app);
            $html = $view->renderStandalone('customer/messages-index', $inbox);
            test_assert_true(str_contains($html, 'Inbox (1)') && str_contains($html, 'Archive (1)'));
            test_assert_true(str_contains($html, 'not just the current search or filter'));
            test_assert_throws(fn () => $forms->workspace(2, 10), RuntimeException::class);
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
