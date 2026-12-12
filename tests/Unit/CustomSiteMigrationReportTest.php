<?php

declare(strict_types=1);

/** @return array{int, string, string} */
function run_migration_dry_run(string $source, string $target, ?string $previous = null): array
{
    $arguments = [$source, $target];
    if ($previous !== null) {
        $arguments[] = $previous;
    }
    return run_custom_site_migration_cli($arguments);
}

/** @param list<string> $arguments
 * @return array{int, string, string}
 */
function run_custom_site_migration_cli(array $arguments): array
{
    $repo = dirname(__DIR__, 2);
    $command = [PHP_BINARY, $repo . '/bin/plan-site-migration.php', ...$arguments];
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

/** @return array<string, string|false> */
function migration_fixture_digests(string $root): array
{
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    $digests = [];
    foreach ($files as $file) {
        $digests[$file->getPathname()] = hash_file('sha256', $file->getPathname());
    }
    ksort($digests);
    return $digests;
}

return [
    'Migration CLI generates deterministic source and target counts, checksums and a read-only plan' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            file_put_contents($root . '/source/.env', 'DEMO_PASSWORD=fixture-secret-should-never-appear');
            $before = migration_fixture_digests($root);
            [$exit, $json, $error] = run_migration_dry_run($root . '/source', $root . '/target');
            test_assert_same(0, $exit);
            test_assert_same('', $error);
            test_assert_same([$exit, $json, $error], run_migration_dry_run($root . '/source', $root . '/target'));
            test_assert_same($before, migration_fixture_digests($root));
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
    'Candidate verification rejects incomplete copies and accepts exact mapped artifacts against the recorded source' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            $source = $root . '/source';
            $target = $root . '/target';
            file_put_contents($source . '/public/status.php', '<?php throw new RuntimeException("fixture PHP must stay inert");');
            [$inventoryExit, $inventoryJson] = run_migration_dry_run($source, $target);
            test_assert_same(0, $inventoryExit);
            $inventory = json_decode($inventoryJson, true, 32, JSON_THROW_ON_ERROR);
            test_assert_same('review', $inventory['decision']);
            $expected = $inventory['source']['snapshot_sha256'];
            $arguments = ['--verify-candidate', $source, $target, $expected];
            $before = migration_fixture_digests($root);
            [$exit, $json, $error] = run_custom_site_migration_cli($arguments);
            test_assert_same(2, $exit);
            test_assert_same('', $error);
            $blocked = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            test_assert_same('synthetic_candidate_verification', $blocked['scope']);
            test_assert_same('blocked', $blocked['decision']);
            test_assert_same(true, $blocked['source_checkpoint_matches']);
            test_assert_same(['candidate_target_mismatch'], array_keys($blocked['blockers']));
            test_assert_same(['matched', 'target_missing', 'target_changed', 'target_missing'], array_column($blocked['mapping'], 'comparison'));
            test_assert_same($before, migration_fixture_digests($root));

            test_assert_true(copy($source . '/public/status.php', $target . '/public/health.php'));
            test_assert_true(copy($source . '/public/harbor.css', $target . '/public/harbor.css'));
            file_put_contents($target . '/database/notes.json',
                '{"rows":[{"message":"The pier reopened.","id":2},{"message":"High tide at dawn.","id":1}],"table":"notes","schema_version":1}');
            $before = migration_fixture_digests($root);
            [$exit, $json, $error] = run_custom_site_migration_cli($arguments);
            test_assert_same(0, $exit);
            test_assert_same('', $error);
            $verified = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            test_assert_same('verified', $verified['decision']);
            test_assert_same([], $verified['blockers']);
            test_assert_same(true, $verified['source_checkpoint_matches']);
            test_assert_same([$expected, $expected], [$verified['source']['snapshot_sha256'], $verified['target']['snapshot_sha256']]);
            test_assert_same(['matched', 'matched', 'matched', 'matched'], array_column($verified['mapping'], 'comparison'));
            test_assert_true(!str_contains($json, $root) && !str_contains($json, 'fixture PHP must stay inert'));
            test_assert_same($before, migration_fixture_digests($root));
        });
    },
    'Candidate verification blocks matching copies from a changed source and keeps invalid checkpoint input private' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            $source = $root . '/source';
            $target = $root . '/target';
            [, $json] = run_migration_dry_run($source, $target);
            $expected = json_decode($json, true, 32, JSON_THROW_ON_ERROR)['source']['snapshot_sha256'];
            test_assert_true(copy($source . '/public/status.php', $target . '/public/health.php'));
            test_assert_true(copy($source . '/database/notes.json', $target . '/database/notes.json'));
            file_put_contents($source . '/public/harbor.css', 'body { color: teal; }');
            test_assert_true(copy($source . '/public/harbor.css', $target . '/public/harbor.css'));
            [$exit, $json, $error] = run_custom_site_migration_cli(['--verify-candidate', $source, $target, $expected]);
            test_assert_same(2, $exit);
            test_assert_same('', $error);
            $blocked = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            test_assert_same(false, $blocked['source_checkpoint_matches']);
            test_assert_same(['source_checkpoint_changed'], array_keys($blocked['blockers']));
            test_assert_same(['matched', 'matched', 'matched', 'matched'], array_column($blocked['mapping'], 'comparison'));

            $privateInput = 'fixture-sensitive-invalid-checkpoint';
            [$invalid, $output, $message] = run_custom_site_migration_cli(['--verify-candidate', $source, $target, $privateInput]);
            test_assert_same(2, $invalid);
            test_assert_same('', $output);
            test_assert_true(str_contains($message, 'expected source SHA-256') && !str_contains($message, $privateInput)
                && !str_contains($message, $root));
        });
    },
    'Reviewed migration checkpoint rejects compatible profile drift without rejecting the expected artifact staging' => static function (): void {
        with_migration_fixture_copy(static function (string $root): void {
            $source=$root.'/source';
            $target=$root.'/target';
            $profile=static fn(string $php): string=>json_encode([
                'php_version'=>$php,'database_engine'=>'sqlite','fixture_id'=>'harbor-notes-demo',
            ],JSON_THROW_ON_ERROR);
            file_put_contents($source.'/fixture.json',$profile('8.2'));
            file_put_contents($target.'/fixture.json',$profile('8.5'));
            [$status,$plan]=run_migration_dry_run($source,$target);
            test_assert_same(0,$status);
            $plan=json_decode($plan,true,32,JSON_THROW_ON_ERROR);
            $checkpoint=$plan['review_checkpoint_sha256'];
            $verify=static fn(): array=>run_custom_site_migration_cli(['--verify-checkpoint',$source,$target,$checkpoint]);
            [$incomplete,$json]=$verify();
            test_assert_same(2,$incomplete);
            test_assert_same(true,json_decode($json,true,32,JSON_THROW_ON_ERROR)['review_checkpoint_matches']);
            foreach (['public/status.php'=>'public/health.php','public/harbor.css'=>'public/harbor.css','database/notes.json'=>'database/notes.json'] as $from=>$to) {
                test_assert_true(copy($source.'/'.$from,$target.'/'.$to));
            }
            file_put_contents($target.'/fixture.json','{ "fixture_id":"harbor-notes-demo", "database_engine":"sqlite", "php_version":"8.5" }');
            [$ready,$json]=$verify();
            test_assert_same(0,$ready);
            test_assert_same('synthetic_reviewed_profile_verification',json_decode($json,true,32,JSON_THROW_ON_ERROR)['scope']);
            foreach ([[$source,'8.3','8.2'],[$target,'8.4','8.5']] as [$rootToChange,$changed,$original]) {
                file_put_contents($rootToChange.'/fixture.json',$profile($changed));
                $before=migration_fixture_digests($root);
                [$blocked,$json,$error]=$verify();
                test_assert_same(2,$blocked);
                test_assert_same('',$error);
                $report=json_decode($json,true,32,JSON_THROW_ON_ERROR);
                test_assert_same(false,$report['review_checkpoint_matches']);
                test_assert_same(['review_checkpoint_changed'],array_keys($report['blockers']));
                test_assert_same(['matched','matched','matched','matched'],array_column($report['mapping'],'comparison'));
                test_assert_same(0,run_custom_site_migration_cli(['--verify-candidate',$source,$target,$plan['source']['snapshot_sha256']])[0]);
                test_assert_same($before,migration_fixture_digests($root));
                test_assert_true(!str_contains($json,$root));
                file_put_contents($rootToChange.'/fixture.json',$profile($original));
            }
        });
    },
];
