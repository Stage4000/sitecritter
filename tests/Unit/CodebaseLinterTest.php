<?php

declare(strict_types=1);

use App\Support\CodebaseLinter;

return [
    'codebase linter discovers php and shell files across the repository' => static function (): void {
        test_assert_true(class_exists(CodebaseLinter::class), 'CodebaseLinter class is missing.');

        $linter = new CodebaseLinter(dirname(__DIR__, 2));
        $targets = $linter->discoverTargets();
        $paths = array_column($targets, 'relative_path');

        test_assert_true(in_array('bin/test.php', $paths, true), 'Expected bin/test.php to be linted.');
        test_assert_true(in_array('src/Application.php', $paths, true), 'Expected src/Application.php to be linted.');
        test_assert_true(
            in_array('install/ubuntu-24.04/bootstrap.sh', $paths, true),
            'Expected install bootstrap script to be linted.'
        );

        foreach ($paths as $path) {
            test_assert_true(!str_starts_with($path, '.git/'), 'Git internals should not be lint targets.');
        }
    },
    'codebase linter can syntax check representative repository files' => static function (): void {
        test_assert_true(class_exists(CodebaseLinter::class), 'CodebaseLinter class is missing.');

        $rootPath = dirname(__DIR__, 2);
        $linter = new CodebaseLinter($rootPath);

        $phpResult = $linter->lintTarget([
            'type' => 'php',
            'path' => $rootPath . '/bin/test.php',
            'relative_path' => 'bin/test.php',
        ]);
        test_assert_true($phpResult['success'], 'Expected PHP lint to pass for bin/test.php. ' . $phpResult['output']);

        $shellResult = $linter->lintTarget([
            'type' => 'shell',
            'path' => $rootPath . '/install/ubuntu-24.04/bootstrap.sh',
            'relative_path' => 'install/ubuntu-24.04/bootstrap.sh',
        ]);
        $shellLintUnavailable = str_contains(
            (string) $shellResult['output'],
            'Unable to find a bash executable for shell script linting.'
        );
        test_assert_true(
            $shellResult['success'] || $shellLintUnavailable,
            'Expected shell lint to pass when bash is available. ' . $shellResult['output']
        );
    },
    'batched lint preserves every ordered target and detailed failures' => static function (): void {
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sitecritter-lint-' . bin2hex(random_bytes(8));
        test_assert_true(mkdir($root, 0700));
        try {
            for ($i = 0; $i < 51; ++$i) {
                file_put_contents($root . DIRECTORY_SEPARATOR . sprintf('case %02d.php', $i), '<?php return 1;');
            }
            file_put_contents($root . DIRECTORY_SEPARATOR . 'separate.sh', '#!/bin/bash' . PHP_EOL . 'printf ok');
            $linter = new CodebaseLinter($root);
            $individual = static fn (): array => array_map($linter->lintTarget(...), $linter->discoverTargets());
            $valid = $linter->run();
            test_assert_count(52, $valid);
            test_assert_same($individual(), $valid, 'Successful batches and shell lint match individual ordered results.');

            file_put_contents($root . DIRECTORY_SEPARATOR . 'case 10.php', '<?php function {');
            $failed = $linter->run();
            test_assert_same($individual(), $failed, 'A failed batch emits the same per-file diagnostics.');
            $bad = array_values(array_filter($failed, static fn (array $r): bool => !$r['success']));
            test_assert_count(1, $bad);
            test_assert_same('case 10.php', $bad[0]['relative_path']);
            test_assert_true(str_contains($bad[0]['output'], 'Parse error'));
        } finally {
            foreach (glob($root . DIRECTORY_SEPARATOR . '*') ?: [] as $path) { unlink($path); }
            rmdir($root);
        }
    },
];
