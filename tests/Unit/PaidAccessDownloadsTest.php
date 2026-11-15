<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/MemberDownloadFixture.php';

return [
    'Private downloads use a one-time website member session before emitting PDF bytes and HEAD metadata' => static function (): void {
        $app = member_download_fixture_app();
        $db = $app->db()->pdo();
        $send = member_download_dispatch($app);
        $owner = '/services/10/paid-access/member-downloads';
        $session = $_SESSION ?? [];
        $_SESSION = ['_csrf_token' => 'owner-csrf', 'auth_user_id' => 1];
        try {
            $post = ['_csrf' => 'owner-csrf'];
            test_assert_same(200, $send('GET', $owner)['status']);
            test_assert_same(403, $send('POST', $owner, ['action' => 'add_member', 'name' => 'Sample Member'])['status']);
            test_assert_same(303, $send('POST', $owner, ['action' => 'add_member', 'name' => 'Sample Member'] + $post)['status']);
            test_assert_same(404, $send('GET', '/services/11/paid-access/member-downloads')['status']);
            $reveal = $send('POST', $owner, ['action' => 'issue_code', 'member' => '1'] + $post);
            test_assert_same('private, no-store', $reveal['headers']['Cache-Control']);
            test_assert_same(1, preg_match('/id="member-issued-code"[^>]*>([a-f0-9]{64})</', $reveal['body'], $matches));
            $code = $matches[1];
            $downloads = $app->paidAccessDownloads();
            $key = $downloads->workspace(1, 10)['portalKey'];
            $path = '/my-access/' . $key;
            $asset = $path . '/downloads/1';
            test_assert_same(hash('sha256', $code), $db->query('SELECT code_hash FROM paid_access_members WHERE id = 1')->fetchColumn());
            test_assert_true(!str_contains($send('GET', $owner)['body'], $code));
            test_assert_true(!str_contains((string) json_encode($_SESSION), $code));
            test_assert_true(!str_contains((string) json_encode($db->query('SELECT * FROM audit_logs')->fetchAll()), $code));
            test_assert_same(422, $send('POST', $owner, ['action' => 'add_pdf', 'title' => 'Private Workshop Notes'] + $post)['status']);
            $sample = member_download_fixture_pdf();
            $downloads->addPdf(1, 10, 1, 'Private Workshop Notes', $sample);
            test_assert_same(303, $send('POST', $owner, ['action' => 'grant', 'member' => '1', 'asset' => '1', 'days' => '7'] + $post)['status']);
            foreach (['GET', 'HEAD'] as $method) {
                $denial = $send($method, $asset);
                test_assert_same(404, $denial['status']);
                test_assert_same('private, no-store', $denial['headers']['Cache-Control']);
                test_assert_true(!isset($denial['headers']['Content-Disposition']) && !str_contains($denial['body'], 'Private Workshop Notes'));
            }
            $portal = $send('GET', $path);
            test_assert_true(!str_contains($portal['body'], 'Private Workshop Notes') && !str_contains($portal['body'], 'Sample owner'));
            $csrf = $app->memberDownloadSession()->csrf($key);
            test_assert_same(403, $send('POST', $path, ['action' => 'sign_in', 'code' => $code])['status']);
            test_assert_same(422, $send('POST', $path, ['action' => 'sign_in', '_csrf' => $csrf], ['code' => $code])['status']);
            test_assert_same(303, $send('POST', $path, ['action' => 'sign_in', '_csrf' => $csrf, 'code' => $code])['status']);
            test_assert_same(1, $app->sessionRotations);
            test_assert_same(null, $db->query('SELECT code_hash FROM paid_access_members WHERE id = 1')->fetchColumn());
            test_assert_true(str_contains($send('GET', $path)['body'], 'Private Workshop Notes'));

            $get = $send('GET', $asset, [], [], ['HTTP_IF_NONE_MATCH' => '*', 'HTTP_RANGE' => 'bytes=0-20']);
            $head = $send('HEAD', $asset);
            test_assert_same(200, $get['status']);
            test_assert_same(200, $head['status']);
            test_assert_same($sample, $get['body']);
            test_assert_same('', $head['body']);
            test_assert_same($get['headers'], $head['headers']);
            test_assert_same((string) strlen($sample), $head['headers']['Content-Length']);
            test_assert_same('private, no-store', $head['headers']['Cache-Control']);
            test_assert_same('nosniff', $head['headers']['X-Content-Type-Options']);
            test_assert_true(str_starts_with($head['headers']['Content-Disposition'], 'attachment'));
            test_assert_same(404, $send('GET', '/uploads/member-download.pdf')['status']);

            $csrf = $app->memberDownloadSession()->csrf($key);
            test_assert_same(303, $send('POST', $path, ['action' => 'sign_out', '_csrf' => $csrf])['status']);
            test_assert_same(1, $_SESSION['auth_user_id']);
            test_assert_same(404, $send('GET', $asset)['status']);
            test_assert_same(422, $send('POST', $path, ['action' => 'sign_in', '_csrf' => $app->memberDownloadSession()->csrf($key), 'code' => $code])['status']);
        } finally {
            $_SESSION = $session;
        }
    },

    'Private download writes recheck current owner and admission denies foreign, expired, revoked and held resources' => static function (): void {
        $app = member_download_fixture_app();
        $db = $app->db()->pdo();
        $send = member_download_dispatch($app);
        $service = $app->paidAccessDownloads();
        $session = $_SESSION ?? [];
        $_SESSION = ['_csrf_token' => 'owner-csrf'];
        try {
            $service->createMember(1, 10, 1, 'First Member');
            $service->createMember(2, 11, 2, 'Foreign Member');
            $trueKey = $service->workspace(1, 10)['portalKey'];
            $foreignKey = $service->workspace(2, 11)['portalKey'];
            $service->addPdf(1, 10, 1, 'Private content', member_download_fixture_pdf());
            $service->addPdf(2, 11, 2, 'Foreign content', member_download_fixture_pdf());
            test_assert_throws(fn () => $service->grant(1, 10, 1, 2, 1, 0), DomainException::class);
            test_assert_throws(fn () => $service->grant(1, 10, 1, 1, 2, 0), DomainException::class);
            $service->grant(1, 10, 1, 1, 1, 0);
            test_assert_throws(fn () => $service->grant(1, 10, 1, 1, 1, 0), DomainException::class);
            $code = $service->issueCode(1, 10, 1, 1);
            test_assert_same(null, $service->redeem($foreignKey, $code));
            $db->exec('UPDATE paid_access_members SET code_expires = 1 WHERE id = 1');
            test_assert_same(null, $service->redeem($trueKey, $code));
            $nextCode = $service->issueCode(1, 10, 1, 1);
            test_assert_same(null, $service->redeem($trueKey, $code));
            test_assert_same(1, $service->redeem($trueKey, $nextCode));
            $app->memberDownloadSession()->signIn($trueKey, 1);
            $path = '/my-access/' . $trueKey . '/downloads/1';
            test_assert_same(404, $send('HEAD', '/my-access/' . $foreignKey . '/downloads/2')['status']);
            test_assert_same(200, $send('HEAD', $path)['status']);
            $db->exec('UPDATE services SET parent_hold_service_id = 9 WHERE id = 10');
            test_assert_same(404, $send('HEAD', $path)['status']);
            $db->exec('UPDATE services SET parent_hold_service_id = NULL WHERE id = 10');
            $db->exec('UPDATE paid_access_asset_grants SET expires_at = 1 WHERE website_id = 20');
            test_assert_same(404, $send('GET', $path)['status']);
            $ownerPath = '/services/10/paid-access/member-downloads';
            $oldGrant = ['_csrf' => 'owner-csrf', 'action' => 'grant', 'days' => '0', 'member' => '1', 'asset' => '1'];
            test_assert_same(409, $send('POST', $ownerPath, $oldGrant)['status']);
            test_assert_same(404, $send('HEAD', $path)['status']);
            test_assert_true(str_contains($send('GET', $ownerPath)['body'], 'Restore access'));
            $oldRestore = ['action' => 'restore_grant', 'revision' => '1'] + $oldGrant;
            test_assert_same(303, $send('POST', $ownerPath, $oldRestore)['status']);
            test_assert_throws(fn () => $service->revokeGrant(1, 10, 1, 1, 1, 1), DomainException::class);
            test_assert_same(200, $send('HEAD', $path)['status']);
            $service->revokeGrant(1, 10, 1, 1, 1, 2);
            test_assert_same(404, $send('HEAD', $path)['status']);
            test_assert_same(409, $send('POST', $ownerPath, $oldGrant)['status']);
            test_assert_same(409, $send('POST', $ownerPath, $oldRestore)['status']);
            test_assert_same(404, $send('GET', $path)['status']);
            test_assert_same(303, $send('POST', $ownerPath, ['revision' => '3'] + $oldRestore)['status']);
            $db->exec('INSERT INTO user_roles VALUES (1,2)');
            $revoke = ['_csrf' => 'owner-csrf', 'action' => 'revoke_member', 'member' => '1'];
            test_assert_same(409, $send('POST', '/services/10/paid-access/member-downloads', $revoke)['status']);
            test_assert_same(200, $send('GET', $path)['status']);
            $db->exec('DELETE FROM user_roles WHERE user_id = 1 AND role_id = 2');
            test_assert_same(303, $send('POST', '/services/10/paid-access/member-downloads', $revoke)['status']);
            test_assert_same(404, $send('GET', $path)['status']);
            test_assert_throws(fn () => $service->issueCode(1, 10, 1, 1), DomainException::class);
            $db->exec('DROP TABLE paid_access_asset_grants');
            $unavailable = $send('HEAD', $path);
            test_assert_same(503, $unavailable['status']);
            test_assert_same('', $unavailable['body']);
            test_assert_same('private, no-store', $unavailable['headers']['Cache-Control']);
        } finally {
            $_SESSION = $session;
        }
    },
];
