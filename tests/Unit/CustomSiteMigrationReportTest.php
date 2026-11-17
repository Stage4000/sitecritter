<?php

declare(strict_types=1);

/** @return array{int, string, string} */
function run_migration_dry_run(string $source, string $target, ?string $previous = null): array
{
    $repo = dirname(__DIR__, 2);
    $command = [PHP_BINARY, $repo . '/bin/plan-site-migration.php', $source, $target];
    if ($previous !== null) {
        $command[] = $previous;
    }
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repo);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start the migration dry run.');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($process), (string) $output, (string) $errors];
}

function with_migration_fixture_copy(callable $test): void
{
    $fixtures = dirname(__DIR__) . '/Fixtures/CustomSiteMigration';
    $root = realpath(sys_get_temp_dir()) . '/sitecritter-migration-test-' . bin2hex(random_bytes(8));
    $files = [
        'source/fixture.json', 'source/public/index.html', 'source/public/status.php', 'source/public/harbor.css',
        'source/database/notes.json',
        'target/fixture.json', 'target/public/index.html', 'target/database/notes.json',
    ];
    $directories = ['source', 'source/public', 'source/database', 'target', 'target/public', 'target/database'];
    if (!mkdir($root, 0700)) {
        throw new RuntimeException('Cannot create the disposable migration fixture.');
    }
    try {
        foreach ($directories as $directory) {
            test_assert_true(mkdir($root . '/' . $directory, 0700));
        }
        foreach ($files as $file) {
            test_assert_true(copy($fixtures . '/' . $file, $root . '/' . $file));
        }
        $test($root);
    } finally {
        foreach ([...$files, 'target/public/health.php', 'target/public/harbor.css', 'previous.json', 'source/.env'] as $file) {
            if (is_file($root . '/' . $file)) {
                unlink($root . '/' . $file);
            }
        }
        foreach (array_reverse($directories) as $directory) {
            rmdir($root . '/' . $directory);
        }
        rmdir($root);
    }
}

return [
    'Migration CLI generates deterministic source and target counts, checksums and a read-only plan' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            file_put_contents($root . '/source/.env', 'DEMO_PASSWORD=fixture-secret-should-never-appear');
            $snapshot = static function () use ($root): array {
                $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
                $digests = [];
                foreach ($files as $file) {
                    $digests[$file->getPathname()] = hash_file('sha256', $file->getPathname());
                }
                ksort($digests);
                return $digests;
            };
            $before = $snapshot();
            [$exit, $json, $error] = run_migration_dry_run($root . '/source', $root . '/target');
            test_assert_same(0, $exit);
            test_assert_same('', $error);
            test_assert_same([$exit, $json, $error], run_migration_dry_run($root . '/source', $root . '/target'));
            test_assert_same($before, $snapshot());
            foreach (['fixture-secret', '.env', 'High tide at dawn', 'Harbor Notes is responding', $root] as $privateValue) {
                test_assert_true(!str_contains($json, $privateValue));
            }
            $report = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            test_assert_same('synthetic_inventory_only', $report['scope']);
            test_assert_same('review', $report['decision']);
            $preflight = $report['preflight'];
            test_assert_same('public', $preflight['webroot']);
            test_assert_same([
                'php_version' => '8.2', 'php_supported' => true, 'database' => 'SQLite', 'required_extensions' => ['pdo_sqlite'],
            ], $preflight['source_runtime']);
            test_assert_same('8.5', $preflight['target_runtime']['php_version']);
            test_assert_same([['/', '/'], ['/status.php', '/health.php']], array_map(
                static fn (array $route): array => [$route['source'], $route['target']],
                $preflight['routes'],
            ));
            test_assert_same([], $preflight['scheduled_jobs']);
            test_assert_true($preflight['required_configuration'] !== []);
            test_assert_true($preflight['unsupported'] !== [] && $preflight['unresolved'] !== []);
            test_assert_same([1, 1, 1, 2], array_values(array_slice($report['source'], 0, 4)));
            test_assert_same([1, 0, 1, 1], array_values(array_slice($report['target'], 0, 4)));
            test_assert_same(1, $report['source']['asset_files']);
            test_assert_same(0, $report['target']['asset_files']);
            test_assert_same(['matched', 'target_missing', 'target_changed', 'target_missing'], array_column($report['mapping'], 'comparison'));
            test_assert_same('source:public/status.php', $report['mapping'][1]['source_id']);
            test_assert_same('target:public/health.php', $report['mapping'][1]['target_id']);
            test_assert_same(hash_file('sha256', $root . '/source/public/status.php'), $report['mapping'][1]['source']['sha256']);
            test_assert_same('source:public/harbor.css', $report['mapping'][3]['source_id']);
            test_assert_same(hash_file('sha256', $root . '/source/public/harbor.css'), $report['mapping'][3]['source']['sha256']);
            test_assert_same([null, null, null, null], array_column($report['mapping'], 'source_since_previous'));
            test_assert_same(3, count($report['cutover']));
            test_assert_same(2, count($report['rollback']));
        });
    },
    'Migration compares two runs without changing logical identities and ignores database export formatting' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            [$exit, $before] = run_migration_dry_run($root . '/source', $root . '/target');
            test_assert_same(0, $exit);
            $first = json_decode($before, true, 32, JSON_THROW_ON_ERROR);
            unset($first['preflight']);
            array_pop($first['mapping']);
            $previous = json_encode($first, JSON_THROW_ON_ERROR);
            file_put_contents($root . '/previous.json', $previous);

            file_put_contents($root . '/source/public/index.html', '<h1>Updated synthetic page</h1>');
            copy($root . '/source/public/status.php', $root . '/target/public/health.php');
            unlink($root . '/source/public/status.php');
            file_put_contents($root . '/source/database/notes.json',
                '{"rows":[{"message":"The pier reopened.","id":2},{"id":1,"message":"High tide at dawn."}],"table":"notes","schema_version":1}');
            file_put_contents($root . '/target/database/notes.json',
                '{"schema_version":1,"table":"notes","rows":[{"id":1,"message":"High tide at dawn."},{"id":2,"message":"The pier reopened."}]}');
            [$secondExit, $after, $error] = run_migration_dry_run($root . '/source', $root . '/target', $root . '/previous.json');
            test_assert_same(2, $secondExit);
            test_assert_same('', $error);
            $second = json_decode($after, true, 32, JSON_THROW_ON_ERROR);
            test_assert_same(array_column($first['mapping'], 'source_id'), array_slice(array_column($second['mapping'], 'source_id'), 0, 3));
            test_assert_same(array_column($first['mapping'], 'target_id'), array_slice(array_column($second['mapping'], 'target_id'), 0, 3));
            test_assert_same(['changed', 'missing', 'unchanged', null], array_column($second['mapping'], 'source_since_previous'));
            test_assert_same(['unchanged', 'added', 'changed', null], array_column($second['mapping'], 'target_since_previous'));
            test_assert_same(['target_changed', 'source_missing', 'matched', 'target_missing'], array_column($second['mapping'], 'comparison'));
            test_assert_same($first['mapping'][2]['source']['sha256'], $second['mapping'][2]['source']['sha256']);
            test_assert_same(['required_source_artifact_missing'], array_keys($second['blockers']));
            test_assert_same($previous, file_get_contents($root . '/previous.json'));

            file_put_contents($root . '/previous.json', $before);
            copy($root . '/source/public/harbor.css', $root . '/target/public/harbor.css');
            [$assetExit, $withAsset, $assetError] = run_migration_dry_run($root . '/source', $root . '/target', $root . '/previous.json');
            test_assert_same(2, $assetExit); // The missing source PHP file still blocks the rehearsal.
            test_assert_same('', $assetError);
            $asset = json_decode($withAsset, true, 32, JSON_THROW_ON_ERROR)['mapping'][3];
            test_assert_same('matched', $asset['comparison']);
            test_assert_same('unchanged', $asset['source_since_previous']);
            test_assert_same('added', $asset['target_since_previous']);
        });
    },
    'Migration blocks an incompatible profile with complete inventory and never executes source PHP' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            file_put_contents($root . '/source/fixture.json',
                '{"fixture_id":"harbor-notes-demo","php_version":"5.6","database_engine":"unsupported-fixture"}');
            file_put_contents($root . '/source/public/status.php', '<?php throw new RuntimeException("must never execute this fixture");');
            $digest = hash_file('sha256', $root . '/source/public/status.php');
            [$exit, $json, $error] = run_migration_dry_run($root . '/source', $root . '/target');
            test_assert_same(2, $exit);
            test_assert_same('', $error);
            $report = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            test_assert_same('blocked', $report['decision']);
            test_assert_same(['php_runtime_unsupported', 'database_engine_unsupported'], array_keys($report['blockers']));
            test_assert_same([
                'php_version' => '5.6', 'php_supported' => false, 'database' => null, 'required_extensions' => [],
            ], $report['preflight']['source_runtime']);
            test_assert_same($digest, $report['mapping'][1]['source']['sha256']);
            test_assert_true(!str_contains($json, 'must never execute') && !str_contains($json, 'unsupported-fixture'));
            test_assert_same($digest, hash_file('sha256', $root . '/source/public/status.php'));

            file_put_contents($root . '/previous.json', '{"token":"fixture-sensitive-text"}');
            [$invalid, $output, $message] = run_migration_dry_run($root . '/source', $root . '/target', $root . '/previous.json');
            test_assert_same(2, $invalid);
            test_assert_same('', $output);
            test_assert_true(str_contains($message, 'Dry run blocked') && !str_contains($message, 'fixture-sensitive-text')
                && !str_contains($message, $root));
        });
    },
    'Migration refuses linked artifacts, overlapping fixtures and nonlocal input paths' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            $source = $root . '/source';
            $target = $root . '/target';
            foreach ([
                [$source, $source, null], ['https://example.invalid/private-fixture', $target, null],
                [$source, $target, $source . '/fixture.php'],
            ] as [$from, $to, $previous]) {
                [$exit, $output, $message] = run_migration_dry_run($from, $to, $previous);
                test_assert_same(2, $exit);
                test_assert_same('', $output);
                test_assert_true(str_contains($message, 'Dry run blocked') && !str_contains($message, $root)
                    && !str_contains($message, 'private-fixture'));
            }
            if (PHP_OS_FAMILY !== 'Windows') {
                $linked = $target . '/public/health.php';
                test_assert_true(symlink($source . '/public/status.php', $linked));
                try {
                    [$exit, $output, $message] = run_migration_dry_run($source, $target);
                    test_assert_same(2, $exit);
                    test_assert_same('', $output);
                    test_assert_true(str_contains($message, 'Dry run blocked'));
                    test_assert_true(is_link($linked));
                } finally {
                    unlink($linked);
                }
            }
        });
    },
];
