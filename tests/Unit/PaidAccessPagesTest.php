<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/MemberDownloadFixture.php';

return [
    'A private page PDF uses only its saved publication and a current grant to that page' => static function (): void {
        $app = member_download_fixture_app();
        $db = $app->db()->pdo();
        $send = member_download_dispatch($app);
        $downloads = $app->paidAccessDownloads();
        $pages = $app->paidAccessPages();
        $oldSession = $_SESSION ?? [];
        $_SESSION = ['_csrf_token' => 'fixture-attachment-csrf'];
        try {
            $downloads->createMember(1, 10, 1, 'Page reader');
            $downloads->createMember(1, 10, 1, 'Standalone reader');
            $downloads->createMember(2, 11, 2, 'Foreign reader');
            $key = $downloads->workspace(1, 10)['portalKey'];
            $foreign = $downloads->workspace(2, 11)['portalKey'];
            $pdf = member_download_fixture_pdf();
            $secondPdf = str_replace('Workshop fixture', 'Replacement handout', $pdf);
            $downloads->addPdf(1, 10, 1, 'Notes <handout>', $pdf);
            $downloads->addPdf(1, 10, 1, 'Replacement notes', $secondPdf);
            $downloads->addPdf(2, 11, 2, 'Foreign notes', $pdf);
            $downloads->grant(1, 10, 1, 2, 1, 0);

            $owner = '/services/10/paid-access/private-pages';
            $portal = '/my-access/' . $key;
            $reader = $portal . '/pages/1';
            $firstLink = $reader . '/attachments/1';
            $secondLink = $reader . '/attachments/2';
            $create = ['action' => 'save', 'draft' => '0', 'create_key' => str_repeat('c', 32), 'title' => 'Workshop',
                'body' => 'Private notes', '_csrf' => 'fixture-attachment-csrf'];
            $newPage = $send('GET', $owner)['body'];
            test_assert_true(str_contains($newPage, 'Notes &lt;handout&gt;') && !str_contains($newPage, 'Foreign notes'));
            test_assert_same(409, $send('POST', $owner, ['attachment_id' => '3'] + $create)['status']);
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM paid_access_private_pages')->fetchColumn());
            test_assert_same(303, $send('POST', $owner, ['attachment_id' => '1'] + $create)['status']);
            test_assert_same(404, $send('HEAD', $firstLink)['status']);
            $pages->publish(1, 10, 1, 1, 1, 0, true);
            $pages->grant(1, 10, 1, 1, 1, 1, 7);
            test_assert_same(404, $send('GET', $firstLink)['status']);

            $app->memberDownloadSession()->signIn($key, 2);
            test_assert_same(200, $send('HEAD', $portal . '/downloads/1')['status']);
            test_assert_same(404, $send('HEAD', $firstLink)['status']);
            $app->memberDownloadSession()->signIn($foreign, 3);
            test_assert_same(404, $send('GET', '/my-access/' . $foreign . '/pages/1/attachments/1')['status']);
            $app->memberDownloadSession()->signIn($key, 1);
            $html = $send('GET', $reader)['body'];
            test_assert_true(str_contains($html, $firstLink) && str_contains($html, 'Notes &lt;handout&gt;'));
            test_assert_same(404, $send('HEAD', $portal . '/downloads/1')['status']);
            $file = $send('GET', $firstLink, [], ['asset' => '2']);
            $head = $send('HEAD', $firstLink);
            test_assert_same($pdf, $file['body']);
            test_assert_same(200, $head['status']);
            test_assert_same('', $head['body']);
            test_assert_same($file['headers'], $head['headers']);
            test_assert_same('private, no-store', $file['headers']['Cache-Control']);
            test_assert_same((string) strlen($pdf), $file['headers']['Content-Length']);

            $pages->save(1, 10, 1, 1, 1, null, 'Revised workshop', 'Private revision');
            test_assert_same(1, (int) $pages->workspace(1, 10, 1)['page']['attachment_id']);
            test_assert_throws(fn () => $pages->save(1, 10, 1, 1, 2, null, 'Bad selection', 'Private draft', 3), DomainException::class);
            test_assert_same(2, (int) $pages->workspace(1, 10, 1)['page']['draft_revision']);
            $pages->save(1, 10, 1, 1, 2, null, 'New workshop', 'New notes', 2);
            $listing = $pages->workspace(1, 10, null)['pages'];
            test_assert_count(1, $listing);
            test_assert_same([1,3,1], [(int) $listing[0]['id'],(int) $listing[0]['draft_revision'],(int) $listing[0]['published_revision']]);
            test_assert_same(['New workshop','Workshop'], [$listing[0]['title'],$listing[0]['published_title']]);
            test_assert_true(!array_key_exists('body',$listing[0]));
            $detail = $pages->workspace(1, 10, 1)['page'];
            test_assert_same([2,1], [(int) $detail['attachment_id'],(int) $detail['published_attachment_id']]);
            test_assert_same($pdf, $send('GET', $firstLink)['body']);
            $pages->publish(1, 10, 1, 1, 3, 1, true);
            test_assert_same(404, $send('HEAD', $secondLink)['status']);
            $pages->grant(1, 10, 1, 1, 2, 1, 7);
            test_assert_same(404, $send('HEAD', $firstLink)['status']);
            test_assert_same($secondPdf, $send('GET', $secondLink)['body']);
            $db->exec('UPDATE paid_access_page_grants SET expires_at = 1 WHERE generation = 2');
            test_assert_same(404, $send('GET', $secondLink)['status']);
            $pages->grant(1, 10, 1, 1, 2, 1, 0, 1);
            $pages->revoke(1, 10, 1, 1, 2, 1, 2);
            test_assert_same(404, $send('HEAD', $secondLink)['status']);
            $pages->grant(1, 10, 1, 1, 2, 1, 0, 3);

            $pages->save(1, 10, 1, 1, 3, null, 'No handout', 'Notes on the page', '');
            test_assert_same($secondPdf, $send('GET', $secondLink)['body']);
            $pages->publish(1, 10, 1, 1, 4, 2, true);
            $pages->grant(1, 10, 1, 1, 3, 1, 0);
            test_assert_true(!str_contains($send('GET', $reader)['body'], '/attachments/'));
            test_assert_same(404, $send('GET', $reader . '/attachments/3')['status']);
            test_assert_same(404, $send('HEAD', $secondLink)['status']);
        } finally {
            $_SESSION = $oldSession;
        }
    },

    'Private pages serve only a granted immutable publication and same-draft republishing never revives old grants' => static function (): void {
        $app = member_download_fixture_app();
        $send = member_download_dispatch($app);
        $private = $app->paidAccessDownloads();
        $owner = '/services/10/paid-access/private-pages';
        $detail = $owner . '/1';
        $oldSession = $_SESSION ?? [];
        $_SESSION = ['_csrf_token' => 'fixture-page-csrf', 'auth_user_id' => 1];
        try {
            test_assert_true(str_contains($send('GET', $owner)['body'], 'Add a member'));
            $private->createMember(1, 10, 1, 'Workshop Member');
            $key = $private->workspace(1, 10)['portalKey'];
            $member = '/my-access/' . $key;
            $page = $member . '/pages/1';
            $csrf = ['_csrf' => 'fixture-page-csrf'];
            $create = ['action' => 'save', 'draft' => '0', 'create_key' => str_repeat('a', 32),
                'title' => 'Studio <notes>', 'body' => "Private first version\n<Saved as plain text>"];
            test_assert_same(403, $send('POST', $owner, $create)['status']);
            $saved = $send('POST', $owner, $create + $csrf);
            test_assert_same(303, $saved['status']);
            test_assert_same($detail, $saved['headers']['Location']);
            test_assert_same(409, $send('POST', $owner, $create + $csrf)['status']);
            test_assert_same(404, $send('GET', $page)['status']);
            test_assert_same(404, $send('HEAD', $page)['status']);

            $code = $private->issueCode(1, 10, 1, 1);
            $token = $app->memberDownloadSession()->csrf($key);
            test_assert_same(303, $send('POST', $member, ['action' => 'sign_in', 'code' => $code, '_csrf' => $token])['status']);
            test_assert_same(404, $send('GET', $page)['status']);
            test_assert_true(!str_contains($send('GET', $member)['body'], 'Studio &lt;notes&gt;'));
            $publish = ['action' => 'publish', 'generation' => '0', 'draft' => '1'] + $csrf;
            test_assert_same(303, $send('POST', $detail, $publish)['status']);
            test_assert_same(409, $send('POST', $detail, $publish)['status']);
            test_assert_same(404, $send('GET', $page)['status']);
            $grant = ['action' => 'grant', 'generation' => '1', 'member' => '1', 'days' => '0'] + $csrf;
            test_assert_same(303, $send('POST', $detail, $grant)['status']);
            $html = $send('GET', $page);
            $head = $send('HEAD', $page);
            test_assert_same(200, $html['status']);
            test_assert_same(200, $head['status']);
            test_assert_same('', $head['body']);
            test_assert_same($html['headers'], $head['headers']);
            test_assert_same('private, no-store', $html['headers']['Cache-Control']);
            test_assert_same('no-referrer', $html['headers']['Referrer-Policy']);
            test_assert_true(str_contains($html['body'], '<link rel="stylesheet" href="/assets/member-access.css">'));
            test_assert_true(!str_contains($html['body'], 'cdn.jsdelivr.net') && !str_contains($html['body'], '<script'));
            test_assert_true(str_contains($html['body'], 'Studio &lt;notes&gt;') && str_contains($html['body'], '&lt;Saved as plain text&gt;'));
            test_assert_true(!str_contains($html['body'], '<Saved as plain text>'));
            test_assert_true(str_contains($send('GET', $member)['body'], $page));

            $edit = ['action' => 'save', 'draft' => '1', 'title' => 'Private revision two', 'body' => 'Private second version'] + $csrf;
            test_assert_same(303, $send('POST', $detail, $edit)['status']);
            test_assert_same(409, $send('POST', $detail, ['body' => 'Retain unsaved notes'] + $edit)['status']);
            test_assert_true(str_contains($send('GET', $page)['body'], 'Private first version'));
            test_assert_true(!str_contains($send('GET', $member)['body'], 'Private revision two'));
            test_assert_same(409, $send('POST', $detail, ['generation' => '1'] + $publish)['status']);
            test_assert_same(303, $send('POST', $detail, ['generation' => '1', 'draft' => '2'] + $publish)['status']);
            test_assert_same(404, $send('GET', $page)['status']);
            test_assert_same(409, $send('POST', $detail, $grant)['status']);
            test_assert_same(303, $send('POST', $detail, ['generation' => '2'] + $grant)['status']);
            test_assert_true(str_contains($send('GET', $page)['body'], 'Private second version'));
            test_assert_same(303, $send('POST', $detail, ['action' => 'unpublish', 'generation' => '2', 'draft' => '2'] + $publish)['status']);
            test_assert_same(404, $send('GET', $page)['status']);
            test_assert_same(303, $send('POST', $detail, ['generation' => '3', 'draft' => '2'] + $publish)['status']);
            test_assert_same(404, $send('HEAD', $page)['status']);
            test_assert_same(409, $send('POST', $detail, ['generation' => '2'] + $grant)['status']);
            test_assert_same(303, $send('POST', $detail, ['generation' => '4'] + $grant)['status']);
            test_assert_same(200, $send('HEAD', $page)['status']);
            test_assert_same([1, 2, 4], array_map('intval', $app->db()->pdo()->query('SELECT generation FROM paid_access_private_publications ORDER BY generation')->fetchAll(PDO::FETCH_COLUMN)));
            test_assert_same(404, $send('GET', '/private-pages/1')['status']);
        } finally {
            $_SESSION = $oldSession;
        }
    },

    'Private page publication rolls back and access fails closed after grant, member, actor, or site changes' => static function (): void {
        $app = member_download_fixture_app();
        $db = $app->db()->pdo();
        $send = member_download_dispatch($app);
        $private = $app->paidAccessDownloads();
        $pages = $app->paidAccessPages();
        $oldSession = $_SESSION ?? [];
        $_SESSION = ['_csrf_token' => 'fixture-page-csrf'];
        try {
            $private->createMember(1, 10, 1, 'Local reader');
            $private->createMember(1, 10, 1, 'Other member');
            $private->createMember(2, 11, 2, 'Foreign reader');
            $local = $private->workspace(1, 10)['portalKey'];
            $foreign = $private->workspace(2, 11)['portalKey'];
            $pageId = $pages->save(1, 10, 1, null, 0, str_repeat('b', 32), 'Secret fixture', 'Private body');
            $foreignId = $pages->save(2, 11, 2, null, 0, str_repeat('b', 32), 'Foreign fixture', 'Other foreign text');
            $detail = '/services/10/paid-access/private-pages/' . $pageId;
            $memberPath = '/my-access/' . $local . '/pages/' . $pageId;
            $publish = ['action' => 'publish', 'generation' => '0', 'draft' => '1', '_csrf' => 'fixture-page-csrf'];
            test_assert_same(404, $send('GET', '/services/11/paid-access/private-pages/' . $foreignId)['status']);
            $db->exec("CREATE TRIGGER reject_private_publication_audit BEFORE INSERT ON audit_logs WHEN NEW.action = 'paid_access.private_page_published' BEGIN SELECT RAISE(ABORT, 'missing audit'); END");
            test_assert_same(503, $send('POST', $detail, $publish)['status']);
            test_assert_same(0, (int) $db->query('SELECT COUNT(*) FROM paid_access_private_publications')->fetchColumn());
            $db->exec('DROP TRIGGER reject_private_publication_audit');
            $db->exec('INSERT INTO user_roles VALUES (1,2)');
            test_assert_same(409, $send('POST', $detail, $publish)['status']);
            $db->exec('DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2');
            test_assert_same(303, $send('POST', $detail, $publish)['status']);
            test_assert_throws(fn () => $pages->grant(1, 10, 1, $pageId, 1, 3, 0), DomainException::class);
            $pages->grant(1, 10, 1, $pageId, 1, 1, 7);

            $app->memberDownloadSession()->signIn($local, 2);
            $denied = $send('GET', $memberPath);
            test_assert_same(404, $denied['status']);
            test_assert_same('private, no-store', $denied['headers']['Cache-Control']);
            test_assert_true(!str_contains($denied['body'], 'Secret fixture'));
            $app->memberDownloadSession()->signIn($local, 1);
            test_assert_same(404, $send('HEAD', '/my-access/' . $foreign . '/pages/' . $pageId)['status']);
            test_assert_same(404, $send('HEAD', '/my-access/' . $local . '/pages/' . $foreignId)['status']);
            $db->exec('UPDATE paid_access_page_grants SET expires_at = 1');
            test_assert_same(404, $send('HEAD', $memberPath)['status']);
            test_assert_throws(fn () => $pages->grant(1, 10, 1, $pageId, 1, 1, 0), DomainException::class);
            $pages->grant(1, 10, 1, $pageId, 1, 1, 0, 1);
            $pages->revoke(1, 10, 1, $pageId, 1, 1, 2);
            test_assert_throws(fn () => $pages->grant(1, 10, 1, $pageId, 1, 1, 0, 1), DomainException::class);
            test_assert_same(404, $send('HEAD', $memberPath)['status']);
            $pages->grant(1, 10, 1, $pageId, 1, 1, 0, 3);

            $db->exec("UPDATE services SET status = 'suspended' WHERE id = 10");
            test_assert_same(404, $send('HEAD', $memberPath)['status']);
            $db->exec("UPDATE services SET status = 'active', customer_id = 2 WHERE id = 10");
            test_assert_same(404, $send('GET', $memberPath)['status']);
            $db->exec('UPDATE services SET customer_id = 1 WHERE id = 10');
            $private->revokeMember(1, 10, 1, 1);
            test_assert_same(404, $send('GET', $memberPath)['status']);
            $db->exec('DROP TABLE paid_access_page_grants');
            $error = $send('HEAD', $memberPath);
            test_assert_same(503, $error['status']);
            test_assert_same('', $error['body']);
            test_assert_same('private, no-store', $error['headers']['Cache-Control']);
        } finally {
            $_SESSION = $oldSession;
        }
    },
];
