<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Unit/ForumWorkspaceTest.php';
$_SESSION = ['_csrf_token' => 'forum-browser-token'];
$auth = forum_fixture_auth();
$app = forum_fixture($auth);
$app->forumCategories()->save(1, 10, 1, null, null, 'Questions <guide>', 'Private');
$send = forum_fixture_dispatch($app);
$pdo = $app->db()->pdo();
echo "{\"ready\":true}\n";
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
    if (array_key_exists('theme', $input)) {
        $pdo->prepare('UPDATE websites SET theme_json=:theme WHERE service_id=:service')->execute([
            'theme' => $input['theme'], 'service' => ($input['themeService'] ?? 10) === 11 ? 11 : 10]);
    }
    if (($input['actor'] ?? '') === 'revoke') { $pdo->exec('DELETE FROM user_roles WHERE user_id=1'); }
    if (($input['actor'] ?? '') === 'restore') { $pdo->exec('INSERT OR IGNORE INTO user_roles VALUES (1,1)'); }
    $url = parse_url($input['path']);
    parse_str($url['query'] ?? '', $query);
    [$status, $headers, $body] = $send($input['method'] ?? 'GET', $url['path'], $input['form'] ?? [], $query);
    echo json_encode(['status' => $status, 'headers' => $headers, 'body' => $body,
        'threads' => $pdo->query('SELECT * FROM forum_threads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)], JSON_THROW_ON_ERROR) . "\n";
}
