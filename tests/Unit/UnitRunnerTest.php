<?php

declare(strict_types=1);

return [
    'Unit runner rejects missing, invalid and empty collections even beside a passing test' => static function (): void {
        $root = sys_get_temp_dir() . '/sitecritter-test-runner-' . bin2hex(random_bytes(8));
        $unit = $root . '/tests/Unit';
        mkdir($unit, 0700, true);
        mkdir($root . '/bin', 0700);
        $run = static function (int $expected, string ...$messages) use ($root): void {
            $process = proc_open([PHP_BINARY, $root . '/bin/test.php'], [
                1 => ['pipe', 'w'], 2 => ['redirect', 1],
            ], $pipes, $root);
            test_assert_true(is_resource($process));
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            test_assert_same($expected, proc_close($process), $output);
            foreach ($messages as $message) {
                test_assert_true(str_contains($output, $message), $output);
            }
        };

        try {
            copy(dirname(__DIR__, 2) . '/bin/test.php', $root . '/bin/test.php');
            file_put_contents($root . '/tests/bootstrap.php', "<?php\n");
            $run(1, 'No unit test files found');
            file_put_contents($unit . '/ValidTest.php', '<?php return ["neighbor" => static function (): void {}];');
            $run(0, '[PASS] neighbor', 'Passed: 1', 'Failed: 0');

            // A script without a return value makes require return the integer 1.
            file_put_contents($unit . '/ScriptTest.php', '<?php');
            file_put_contents($unit . '/EmptyTest.php', '<?php return [];');
            $run(1, '[FAIL] ScriptTest.php', '[FAIL] EmptyTest.php', '[PASS] neighbor', 'Passed: 1', 'Failed: 2');
        } finally {
            foreach (glob($unit . '/*.php') ?: [] as $file) {
                unlink($file);
            }
            unlink($root . '/tests/bootstrap.php');
            unlink($root . '/bin/test.php');
            rmdir($unit);
            rmdir($root . '/tests');
            rmdir($root . '/bin');
            rmdir($root);
        }
    },
];
