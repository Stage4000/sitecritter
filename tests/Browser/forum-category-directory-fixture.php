<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/ForumWorkspaceFixture.php';
$_SESSION = ['_csrf_token' => 'forum-directory-browser'];
$auth = forum_fixture_auth();
$app = forum_fixture($auth);
$categories = $app->forumCategories();
for ($n = 1; $n <= 55; ++$n) {
    $saved = $categories->save(1, 10, 1, null, null, 'Guide ' . $n, 'Private category ' . $n);
    if ($n % 2 === 1) { $categories->setArchived(1, 10, 1, $saved['id'], 1, true); }
}
foreach (['Savings 100% done', 'Topic_under', 'Bang! one', 'Path\\part', 'Été 東京'] as $name) {
    $categories->save(1, 10, 1, null, null, $name, 'Private literal-name category');
}
$categories->save(1, 11, 1, null, null, 'Guide foreign website', 'PRIVATE FOREIGN CATEGORY');
$send = forum_fixture_dispatch($app);
$pdo = $app->db()->pdo();
echo "{\"ready\":true}\n";
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
    $auth->identity = ($input['signedOut'] ?? false) ? null : ['id' => $input['user'] ?? 1,
        'customer_id' => $input['customer'] ?? 1, 'roles' => $input['roles'] ?? ['customer'], 'name' => 'Fixture owner'];
    $url = parse_url($input['path'] ?? '/services/10/forum');
    parse_str($url['query'] ?? '', $query);
    [$status, $headers, $body] = $send($input['method'] ?? 'GET', $url['path'], $input['form'] ?? [], $query, $input['headers'] ?? []);
    echo json_encode(['status' => $status, 'headers' => $headers, 'body' => $body,
        'changes' => (int) $pdo->query('SELECT total_changes()')->fetchColumn(),
        'categories' => $pdo->query('SELECT id,website_id,name,description,is_archived,revision FROM forum_categories ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)], JSON_THROW_ON_ERROR) . "\n";
}
