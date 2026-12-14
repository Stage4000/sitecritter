<?php

declare(strict_types=1);

require dirname(__DIR__) . '/tests/bootstrap.php';

$testFiles = glob(dirname(__DIR__) . '/tests/Unit/*Test.php');
if (!$testFiles) {
    fwrite(STDERR, "[FAIL] No unit test files found.\n");
    exit(1);
}
$passed = 0;
$failed = 0;

foreach ($testFiles as $testFile) {
    $tests = require $testFile;
    if (!is_iterable($tests)) {
        ++$failed;
        echo '[FAIL] ' . basename($testFile) . ' did not return a test collection.' . PHP_EOL;
        continue;
    }

    $foundTest = false;
    foreach ($tests as $name => $test) {
        $foundTest = true;
        try {
            $test();
            $passed++;
            echo '[PASS] ' . $name . PHP_EOL;
        } catch (Throwable $throwable) {
            $failed++;
            echo '[FAIL] ' . $name . PHP_EOL;
            echo '       ' . $throwable->getMessage() . PHP_EOL;
        }
    }
    if (!$foundTest) {
        ++$failed;
        echo '[FAIL] ' . basename($testFile) . ' returned an empty test collection.' . PHP_EOL;
    }
}

echo PHP_EOL . 'Passed: ' . $passed . PHP_EOL;
echo 'Failed: ' . $failed . PHP_EOL;

exit($failed > 0 ? 1 : 0);
