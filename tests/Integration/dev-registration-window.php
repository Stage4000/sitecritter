<?php

declare(strict_types=1);

/** @param array<string, string> $environment */
function check_observation_isolation(App\Application $writer, array $environment): void
{
    $reader = new App\Application(['url' => $environment['APP_URL']] + $writer->config());
    $connection = $reader->db()->pdo();
    $connection->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');
    $count = "SELECT COUNT(*) FROM audit_logs WHERE action='fixture.observation'";
    $db = $writer->db()->pdo();
    $db->beginTransaction();
    $writer->audit()->log(null, 'fixture.observation', 'fixture', null);
    test_assert_same(1, (int) $connection->query($count)->fetchColumn());

    $previous = ['DB_DSN' => getenv('DB_DSN'), 'DB_USER' => getenv('DB_USER')];
    try {
        foreach (array_keys($previous) as $key) {
            putenv($key . '=' . $environment[$key]);
        }
        $observer = App\Support\DevelopmentObservation::connect($reader);
    } finally {
        foreach ($previous as $key => $value) {
            putenv($value === false ? $key : $key . '=' . $value);
        }
    }
    test_assert_same(0, (int) $observer->query($count)->fetchColumn());
    test_assert_same(1, (int) $observer->query('SELECT @@session.tx_read_only')->fetchColumn());
    test_assert_same(false, $observer->inTransaction());
    $db->commit();
    test_assert_same(1, (int) $observer->query($count)->fetchColumn());
}

/**
 * Run the same command an operator uses, on a second connection to the
 * disposable database. Check the complete output so it cannot leak a row.
 * @param array<string, string> $environment
 */
function check_registration_window(array $environment, ?callable $during, int $expected, string $input = "compare\n"): void
{
    $child = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/dev-registration-window.php'],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $environment);
    test_assert_true(is_resource($child));
    try {
        if ($during !== null) {
            stream_set_timeout($pipes[2], 15);
            test_assert_same("Window open. Complete the private development checks and type compare within five minutes.\n", fgets($pipes[2]));
            $during();
            if ($input !== '') {
                test_assert_same(strlen($input), fwrite($pipes[0], $input));
            }
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
    } finally {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) fclose($pipe);
        }
        $status = proc_close($child);
    }
    test_assert_same($expected, $status);
    if ($expected === 2) {
        test_assert_same('', $output);
        test_assert_same("Registration comparison unavailable. Check the development target, database and observation window privately.\n", $errors);
        return;
    }
    test_assert_same('', $errors);
    $record = json_decode($output, true, 8, JSON_THROW_ON_ERROR);
    test_assert_same(['format', 'started_utc', 'ended_utc', 'registration_counters', 'access_verified'], array_keys($record));
    test_assert_same(1, $record['format']);
    foreach (['started_utc', 'ended_utc'] as $field) {
        test_assert_same(1, preg_match('/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\z/', $record[$field]));
    }
    test_assert_same($expected === 0 ? 'unchanged' : 'changed', $record['registration_counters']);
    test_assert_same(false, $record['access_verified']);
}
