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
forum_reply_fixture_schema($pdo);
echo "{\"ready\":true}\n";
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
    if (($input['failReport'] ?? false) === true) { $pdo->exec("CREATE TRIGGER IF NOT EXISTS reject_report BEFORE INSERT ON forum_thread_reports BEGIN SELECT RAISE(ABORT,'fixture report storage failure'); END"); }
    if (($input['failReport'] ?? null) === false) { $pdo->exec('DROP TRIGGER IF EXISTS reject_report'); }
    if (($input['failDecision'] ?? false) === true) { $pdo->exec("CREATE TRIGGER IF NOT EXISTS reject_decision BEFORE INSERT ON forum_reply_decisions BEGIN SELECT RAISE(ABORT,'fixture decision failure'); END"); }
    if (($input['failDecision'] ?? null) === false) { $pdo->exec('DROP TRIGGER IF EXISTS reject_decision'); }
    if (($input['failReply'] ?? false) === true) { $pdo->exec("CREATE TRIGGER IF NOT EXISTS reject_reply BEFORE INSERT ON forum_thread_replies BEGIN SELECT RAISE(ABORT,'fixture storage failure'); END"); }
    if (($input['failReply'] ?? null) === false) { $pdo->exec('DROP TRIGGER IF EXISTS reject_reply'); }
    if (($input['failCategory'] ?? false) === true) { $pdo->exec("CREATE TRIGGER IF NOT EXISTS reject_category BEFORE UPDATE ON forum_categories BEGIN SELECT RAISE(ABORT,'fixture category failure'); END"); }
    if (($input['failCategory'] ?? null) === false) { $pdo->exec('DROP TRIGGER IF EXISTS reject_category'); }
    if (($input['failVersion'] ?? false) === true) { $pdo->exec("CREATE TRIGGER IF NOT EXISTS reject_version BEFORE INSERT ON forum_thread_versions BEGIN SELECT RAISE(ABORT,'fixture version failure'); END"); }
    if (($input['failVersion'] ?? null) === false) { $pdo->exec('DROP TRIGGER IF EXISTS reject_version'); }
    $auth->identity = ($input['signedOut'] ?? false) ? null : ['id' => $input['user'] ?? 1,
        'customer_id' => $input['customer'] ?? 1, 'roles' => $input['roles'] ?? ['customer'], 'name' => 'Fixture owner'];
    if (array_key_exists('theme', $input)) {
        $pdo->prepare('UPDATE websites SET theme_json=:theme WHERE service_id=:service')->execute([
            'theme' => $input['theme'], 'service' => ($input['themeService'] ?? 10) === 11 ? 11 : 10]);
    }
    if (($input['actor'] ?? '') === 'revoke') { $pdo->exec('DELETE FROM user_roles WHERE user_id=1'); }
    if (($input['actor'] ?? '') === 'restore') { $pdo->exec('INSERT OR IGNORE INTO user_roles VALUES (1,1)'); }
    if (($input['corruptReportedOpeningVersion'] ?? false) === true) {
        $pdo->exec("UPDATE forum_thread_versions SET snapshot_sha256='" . str_repeat('0', 64) . "' WHERE thread_id=1 AND revision=1");
    }
    $url = parse_url($input['path']);
    parse_str($url['query'] ?? '', $query);
    [$status, $headers, $body] = $send($input['method'] ?? 'GET', $url['path'], $input['form'] ?? [], $query, $input['headers'] ?? []);
    echo json_encode(['status' => $status, 'headers' => $headers, 'body' => $body,
        'reports' => $pdo->query('SELECT * FROM forum_thread_reports ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        'reportDecisions' => $pdo->query('SELECT * FROM forum_report_decisions ORDER BY report_id,revision')->fetchAll(PDO::FETCH_ASSOC),
        'categories' => $pdo->query('SELECT * FROM forum_categories ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        'decisions' => $pdo->query('SELECT * FROM forum_reply_decisions ORDER BY reply_id,revision')->fetchAll(PDO::FETCH_ASSOC),
        'replies' => $pdo->query('SELECT * FROM forum_thread_replies ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        'versions' => $pdo->query('SELECT * FROM forum_thread_versions ORDER BY thread_id,revision')->fetchAll(PDO::FETCH_ASSOC),
        'audits' => $pdo->query('SELECT * FROM audit_logs ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
        'threads' => $pdo->query('SELECT * FROM forum_threads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)], JSON_THROW_ON_ERROR) . "\n";
}
