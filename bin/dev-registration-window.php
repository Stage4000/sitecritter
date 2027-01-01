<?php

declare(strict_types=1);

// One CLI process keeps both observations on the same connection. No snapshot
// files, account values, web routes or credentials in the report.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    return;
}
if (($argc ?? 0) !== 1) {
    fwrite(STDERR, "Usage: php bin/dev-registration-window.php\n");
    exit(2);
}

/** @return array<string, string> */
function registrationObservation(PDO $db): array
{
    // Each query gets a new consistent read. Never leave a transaction open
    // across the operator's browser checks. Treat a schema change as a stop.
    $sql = <<<'SQL'
        SET STATEMENT max_statement_time=5 FOR
        SELECT
          (SELECT COUNT(*) FROM customers) AS customers_seen,
          (SELECT COALESCE(MAX(id),0) FROM customers) AS customer_last,
          (SELECT COUNT(*) FROM users) AS users_seen,
          (SELECT COALESCE(MAX(id),0) FROM users) AS user_last,
          (SELECT COUNT(*) FROM user_roles) AS assignments_seen,
          (SELECT COUNT(*) FROM audit_logs WHERE action='customer.registered') AS signups,
          (SELECT COALESCE(MAX(id),0) FROM audit_logs WHERE action='customer.registered') AS signup_last,
          MAX(CASE WHEN table_name='customers' THEN auto_increment END) AS customer_next,
          MAX(CASE WHEN table_name='users' THEN auto_increment END) AS user_next
        FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name IN ('customers','users','user_roles','audit_logs')
          AND table_type='BASE TABLE' AND engine='InnoDB'
        HAVING COUNT(*)=4
        SQL;
    $statement = $db->query($sql);
    if ($statement === false) {
        throw new RuntimeException();
    }
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row) || count($row) !== 9) {
        throw new RuntimeException();
    }
    $values = [];
    foreach ($row as $key => $value) {
        if (!is_string($key) || (!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)) {
            throw new RuntimeException();
        }
        $values[$key] = (string) $value;
    }
    return $values;
}

try {
    $app = require dirname(__DIR__) . '/bootstrap/app.php';
    $dsn = getenv('DB_DSN');
    $user = getenv('DB_USER');
    if (!in_array($app->config('url'), ['https://test.sitecritter.com', 'https://test.sitecritter.com/'], true)
        || !is_string($dsn) || !str_starts_with($dsn, 'mysql:')
        || !is_string($user) || trim($user) === '') {
        throw new RuntimeException();
    }
    $db = $app->db()->pdo();
    $db->exec('SET SESSION TRANSACTION READ ONLY');
    $mode = $db->query('SELECT @@session.tx_read_only AND @@session.autocommit');
    if (!$mode || (int) $mode->fetchColumn() !== 1 || $db->inTransaction()) {
        throw new RuntimeException();
    }
    $started = gmdate('Y-m-d\TH:i:s\Z');
    $before = registrationObservation($db);
    fwrite(STDERR, "Window open. Complete the private development checks and type compare within five minutes.\n");
    $read = [STDIN];
    $write = $except = null;
    if (stream_select($read, $write, $except, 300) !== 1
        || !in_array(fread(STDIN, 16), ["compare\n", "compare\r\n"], true)) {
        throw new RuntimeException();
    }
    $changed = $before !== registrationObservation($db);
    echo json_encode([
        'format' => 1,
        'started_utc' => $started,
        'ended_utc' => gmdate('Y-m-d\TH:i:s\Z'),
        'registration_counters' => $changed ? 'changed' : 'unchanged',
        'access_verified' => false,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit($changed ? 3 : 0);
} catch (Throwable) {
    fwrite(STDERR, "Registration comparison unavailable. Check the development target, database and observation window privately.\n");
    exit(2);
}
