<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';

return [
    'published and unpublished builder editors retain stale edits without replacing newer drafts or public output' => static function (): void {
        foreach ([false, true] as $published) {
            with_builder_draft_controller(static function ($app, $fixture) use ($published): void {
                $pdo = $app->db()->pdo();
                if ($published) { $app->builder()->publishWebsite(1, 10, 7); }
                $pageId = $fixture->contactPageId;
                $path = '/services/10/builder/pages/' . $pageId;
                $read = static function () use ($pdo, $pageId): array {
                    $query = $pdo->prepare('SELECT * FROM website_pages WHERE id = ?');
                    $query->execute([$pageId]);
                    return $query->fetch(PDO::FETCH_ASSOC);
                };
                $initial = $read();
                $version = (string) $initial['current_revision_id'];
                $editor = builder_draft_request($app, $path, [], 'GET');
                test_assert_same(200, $editor['status']);
                test_assert_same(1, substr_count($editor['body'], 'name="access_revision"'));
                test_assert_true(str_contains($editor['body'], 'name="access_revision" value="' . $version . '"'));
                $publicFile = $fixture->root . '/published/contact/index.html';
                test_assert_same($published, is_file($publicFile));
                $publicBefore = is_file($publicFile) ? file_get_contents($publicFile) : null;
                $input = ['_csrf' => 'synthetic-browser-token', 'title' => 'First tab save',
                    'slug' => $initial['slug'], 'hero_heading' => 'Newer saved heading', 'access_revision' => $version];
                test_assert_same(302, builder_draft_request($app, $path, $input)['status']);
                builder_draft_request($app, $path, [], 'GET');
                $saved = $read();
                $writes = $pdo->query('SELECT total_changes()')->fetchColumn();
                $session = $_SESSION;
                $stale = builder_draft_request($app, $path, array_replace($input, [
                    'title' => 'Second tab unsaved', 'hero_body' => '<script>private stale text</script>',
                ]));
                test_assert_same(422, $stale['status']);
                test_assert_same($saved, $read());
                test_assert_same($writes, $pdo->query('SELECT total_changes()')->fetchColumn());
                test_assert_same($session, $_SESSION);
                foreach (['Second tab unsaved', '&lt;script&gt;private stale text&lt;/script&gt;',
                    'This draft changed.', 'Open saved page in a new tab to compare',
                    'name="access_revision" value="' . $version . '"', 'data-unsaved="true"'] as $text) {
                    test_assert_true(str_contains($stale['body'], $text), 'Missing conflict recovery: ' . $text);
                }
                test_assert_true(!str_contains($stale['body'], '<script>private stale text</script>'));
                $fresh = array_replace($input, ['access_revision' => (string) $saved['current_revision_id'], 'title' => 'Compared and reapplied']);
                test_assert_same(302, builder_draft_request($app, $path, $fresh)['status']);
                test_assert_same('Compared and reapplied', $read()['title']);
                test_assert_same($initial['published_revision_id'], $read()['published_revision_id']);
                test_assert_same($publicBefore, is_file($publicFile) ? file_get_contents($publicFile) : null);
            });
        }
    },
    'missing malformed and oversized builder revision tokens cannot bypass the web edit guard' => static function (): void {
        with_builder_draft_controller(static function ($app, $fixture): void {
            $pdo = $app->db()->pdo();
            $path = '/services/10/builder/pages/' . $fixture->contactPageId;
            $writes = $pdo->query('SELECT total_changes()')->fetchColumn();
            foreach ([null, '', '01', '-1', '1.0', str_repeat('9', 20), ['nested']] as $version) {
                $body = ['_csrf' => 'synthetic-browser-token', 'title' => 'Keep my edit', 'slug' => '/contact'];
                if ($version !== null) { $body['access_revision'] = $version; }
                // Raw routed request deliberately omits the normal fixture's form version.
                $response = builder_draft_response($app->router()->dispatch(new App\Http\Request('POST', $path, [], $body, '', []), $app));
                test_assert_same(422, $response['status']);
                test_assert_true(str_contains($response['body'], 'missing its saved draft version'));
                test_assert_true(str_contains($response['body'], 'Keep my edit'));
                test_assert_same($writes, $pdo->query('SELECT total_changes()')->fetchColumn());
            }
        });
    },
];
