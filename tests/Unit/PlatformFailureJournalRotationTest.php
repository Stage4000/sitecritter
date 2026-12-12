<?php

declare(strict_types=1);

$rotationScenario = static function (string $scenario): void {
    $child = proc_open([PHP_BINARY, dirname(__DIR__) . '/Fixtures/PlatformFailureJournalRotation.php', $scenario],
        [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
    test_assert_true(is_resource($child));
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    test_assert_same(0, proc_close($child), (string) $errors);
    test_assert_same('', $output);
    test_assert_same('', $errors);
};

return [
    'a rotated journal does not return a reference for a retired file' => static fn () => $rotationScenario('write'),
    'a rotated journal does not show a retired record as current' => static fn () => $rotationScenario('read'),
];
