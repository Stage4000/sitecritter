<?php

declare(strict_types=1);

use App\Services\ForumCategoryFilters;

require_once dirname(__DIR__) . '/Support/ForumWorkspaceFixture.php';

/** @return array{App\Application, Closure} */
function forum_directory_fixture(): array
{
    $app = forum_fixture(forum_fixture_auth());
    for ($n = 1; $n <= 55; ++$n) {
        $saved = $app->forumCategories()->save(1, 10, 1, null, null, 'Guide ' . $n, 'PRIVATE guide details');
        if ($n % 2 === 1) { $app->forumCategories()->setArchived(1, 10, 1, $saved['id'], 1, true); }
    }
    $app->forumCategories()->save(1, 11, 1, null, null, 'Guide foreign website', 'PRIVATE foreign details');
    return [$app, forum_fixture_dispatch($app)];
}

return [
    'Category filters bound Unicode preserve literal symbols and build only scoped local return links' => static function (): void {
        $filter = ForumCategoryFilters::fromInput("\u{00A0}Été 東京 %_!\\\u{00A0}", 'archived', '31');
        test_assert_same([], $filter->errors);
        test_assert_same('Été 東京 %_!\\', $filter->search);
        test_assert_same(31, $filter->before);
        $query = '?q=' . rawurlencode($filter->search) . '&status=archived&before=31';
        test_assert_same('/services/10/forum' . $query, $filter->listUrl(10));
        test_assert_same('/services/10/forum/categories/7' . $query, $filter->categoryUrl(10, 7));
        test_assert_same('/services/10/forum/categories/new' . $query, $filter->categoryUrl(10, null));
        test_assert_same('/services/10/forum?q=' . rawurlencode($filter->search) . '&status=archived', $filter->listUrl(10, null, false));
        test_assert_same([], ForumCategoryFilters::fromInput(str_repeat('界', 80))->errors);
        test_assert_same('0', ForumCategoryFilters::fromInput('0')->search);
        foreach ([['bad'], true, 7, str_repeat('界', 81), str_repeat('x', 321), "bad\nname", "bad\0name", "\xFF"] as $queryValue) {
            test_assert_true(isset(ForumCategoryFilters::fromInput($queryValue)->errors['q']));
        }
        foreach ([['active'], 1, '', 'Active', 'unknown'] as $status) {
            test_assert_true(isset(ForumCategoryFilters::fromInput(null, $status)->errors['status']));
        }
        foreach ([[], '0', '-1', '01', '1.0', '1e2', str_repeat('9', 40), true] as $before) {
            test_assert_true(isset(ForumCategoryFilters::fromInput(null, null, $before)->errors['before']));
        }
    },
    'Category name and status filters run before keyset paging and never cross website scope' => static function (): void {
        [$app] = forum_directory_fixture();
        $categories = $app->forumCategories();
        $active = $categories->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'active'));
        test_assert_same(range(54, 6, -2), array_column($active['categories'], 'id'));
        test_assert_same(6, $active['nextBefore']);
        $older = $categories->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'active', 6));
        test_assert_same([4, 2], array_column($older['categories'], 'id'));
        test_assert_same(null, $older['nextBefore']);
        $archived = $categories->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'archived'));
        test_assert_same(range(55, 7, -2), array_column($archived['categories'], 'id'));
        test_assert_same(7, $archived['nextBefore']);
        test_assert_same([5, 3, 1], array_column($categories->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'archived', 7))['categories'], 'id'));
        test_assert_same([], $categories->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('foreign'))['categories']);
        test_assert_same([], $categories->workspace(1, 10, null, null, ForumCategoryFilters::fromInput('Guide', 'active', 2))['categories']);
        test_assert_throws(fn () => $categories->workspace(2, 10, null, null, ForumCategoryFilters::fromInput('Guide')), DomainException::class);
    },
    'Category SQL name search treats percent underscore escape symbols and Unicode as literal input' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $service = $app->forumCategories();
        foreach (['Savings 100% done', 'Topic_under', 'Bang! one', 'Path\\part', 'Été 東京', 'Other name'] as $name) {
            $service->save(1, 10, 1, null, null, $name, '');
        }
        foreach (['%' => 'Savings 100% done', '_' => 'Topic_under', '!' => 'Bang! one', '\\' => 'Path\\part', '東京' => 'Été 東京'] as $query => $expected) {
            $result = $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput($query));
            test_assert_same([$expected], array_column($result['categories'], 'name'));
        }
        test_assert_same([], $service->workspace(1, 10, null, null, ForumCategoryFilters::fromInput("%' OR 1=1 --"))['categories']);
    },
    'Invalid category filters retain correction show no broad records and still enforce the real site fences' => static function (): void {
        [$app, $send] = forum_directory_fixture();
        foreach ([['q' => ['Guide']], ['status' => ['active']], ['q' => str_repeat('界', 81), 'status' => 'archived'], ['q' => 'Guide', 'status' => 'unknown'], ['before' => '0']] as $query) {
            [$status, , $body] = $send('GET', '/services/10/forum', [], $query);
            test_assert_same(422, $status);
            test_assert_true(str_contains($body, 'Category results are hidden'));
            test_assert_true(!str_contains($body, 'PRIVATE guide details'));
            test_assert_true(!str_contains($body, 'data-forum-component="category-v1"'));
            test_assert_true(str_contains($body, 'role="search" aria-label="Filter Forum categories"'));
            if (isset($query['q']) && is_string($query['q'])) { test_assert_true(str_contains($body, 'value="' . e($query['q']) . '"')); }
        }
        test_assert_same(404, $send('GET', '/services/12/forum', [], ['status' => 'bad'])[0]);
        $app->db()->pdo()->exec('UPDATE websites SET builder_enrolled=0 WHERE service_id=10');
        test_assert_same(404, $send('GET', '/services/10/forum', [], ['q' => ['bad']])[0]);
    },
    'Category directory reads are write free and clear links reset only the chosen filter and cursor' => static function (): void {
        [$app, $send] = forum_directory_fixture();
        $pdo = $app->db()->pdo();
        $before = $pdo->query('SELECT total_changes()')->fetchColumn();
        [$status, , $body] = $send('GET', '/services/10/forum', [], ['q' => 'Guide', 'status' => 'active', 'before' => '6']);
        test_assert_same(200, $status);
        foreach ([
            'href="/services/10/forum?status=active">Clear name search',
            'href="/services/10/forum?q=Guide">Clear status filter',
            'href="/services/10/forum?q=Guide&amp;status=active">Newest categories',
            'href="/services/10/forum/categories/2?q=Guide&amp;status=active&amp;before=6"',
            'href="/services/10/forum/categories/new?q=Guide&amp;status=active&amp;before=6"',
        ] as $expected) { test_assert_true(str_contains($body, $expected), $expected); }
        test_assert_true(!str_contains($body, 'name="before"'), 'Applying filters starts at the newest matching page');
        $send('GET', '/services/10/forum/categories/2', [], ['q' => 'Guide', 'status' => 'active', 'before' => '6']);
        $send('GET', '/services/10/forum', [], ['q' => ['invalid']]);
        test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
    },
    'Category native create save archive restore errors and inline receipts retain the same bounded directory context' => static function (): void {
        [$app, $send] = forum_directory_fixture();
        $_SESSION['_csrf_token'] = 'category-directory-test';
        $query = ['q' => 'Guide', 'status' => 'active', 'before' => '6'];
        $return = '/services/10/forum?q=Guide&status=active&before=6';
        $action = '/services/10/forum/categories/2?q=Guide&amp;status=active&amp;before=6';
        [$status, , $body] = $send('GET', '/services/10/forum/categories/2', [], $query);
        test_assert_same(200, $status);
        test_assert_true(str_contains($body, 'action="' . $action . '"'));
        test_assert_true(str_contains($body, 'href="' . e($return) . '"'));
        $form = ['_csrf' => 'category-directory-test', 'action' => 'save', 'revision' => '1', 'name' => 'Guide renamed', 'description' => 'Updated'];
        foreach ([['revision' => '0'], ['name' => ''], ['_csrf' => 'bad']] as $change) {
            [$status, , $body] = $send('POST', '/services/10/forum/categories/2', array_replace($form, $change), $query);
            test_assert_true(in_array($status, [409, 422, 403], true));
            test_assert_true(str_contains($body, 'action="' . $action . '"'));
            test_assert_true(str_contains($body, 'href="' . e($return) . '"'));
            test_assert_true(str_contains($body, 'data-category-recovery href="' . $action . '"'));
        }
        test_assert_same($return, $send('POST', '/services/10/forum/categories/2', $form, $query)[1]['Location']);
        $archive = ['_csrf' => 'category-directory-test', 'action' => 'archive', 'revision' => '2'];
        test_assert_same($return, $send('POST', '/services/10/forum/categories/2', $archive, $query)[1]['Location']);
        test_assert_same($return, $send('POST', '/services/10/forum/categories/2', array_replace($archive, ['action' => 'restore', 'revision' => '3']), $query)[1]['Location']);
        $inline = array_replace($form, ['revision' => '4', 'category_identity' => '1:1:10:2']);
        [$status, , $body] = $send('POST', '/services/10/forum/categories/2', $inline, $query, ['HTTP_ACCEPT' => 'application/json']);
        test_assert_same(200, $status);
        test_assert_same('5', json_decode($body, true)['snapshot']['revision']);
        test_assert_same($return, $send('POST', '/services/10/forum/categories/new', array_replace($form, ['name' => 'Guide new']), $query)[1]['Location']);
        test_assert_same('/services/10/forum', $send('POST', '/services/10/forum/categories/2', array_replace($form, ['revision' => '5']), ['q' => ['bad'], 'return' => 'https://evil.invalid'])[1]['Location']);
    },
    'Native category writes accept CSRF actions and saved fields only from the submitted body' => static function (): void {
        $app = forum_fixture(forum_fixture_auth());
        $app->forumCategories()->save(1, 10, 1, null, null, 'Original', 'Private details');
        $send = forum_fixture_dispatch($app);
        $_SESSION['_csrf_token'] = 'category-directory-test';
        $form = ['_csrf' => 'category-directory-test', 'action' => 'save', 'revision' => '1', 'name' => 'Changed', 'description' => 'Changed details'];
        $original = $app->forumCategories()->workspace(1, 10, 1)['category'];
        test_assert_same(403, $send('POST', '/services/10/forum/categories/1', [], $form)[0]);
        foreach (['_csrf' => 403, 'action' => 422, 'revision' => 409, 'name' => 422] as $field => $expected) {
            $body = $form;
            unset($body[$field]);
            test_assert_same($expected, $send('POST', '/services/10/forum/categories/1', $body, [$field => $form[$field]])[0]);
            test_assert_same($original, $app->forumCategories()->workspace(1, 10, 1)['category']);
        }
        foreach (['archive', 'restore'] as $action) {
            test_assert_same(403, $send('POST', '/services/10/forum/categories/1', [], ['_csrf' => 'category-directory-test', 'action' => $action, 'revision' => '1'])[0]);
            test_assert_same(409, $send('POST', '/services/10/forum/categories/1', ['_csrf' => 'category-directory-test', 'action' => $action], ['revision' => '1'])[0]);
            test_assert_same($original, $app->forumCategories()->workspace(1, 10, 1)['category']);
        }
        $body = $form;
        unset($body['description']);
        test_assert_same(303, $send('POST', '/services/10/forum/categories/1', $body, ['description' => 'Query must not be saved'])[0]);
        test_assert_same('', $app->forumCategories()->workspace(1, 10, 1)['category']['description']);
        test_assert_same(403, $send('POST', '/services/10/forum/categories/new', [], $form)[0]);
    },
];
