<?php
declare(strict_types=1);

use App\Installer\InstallProgress;

function installer_progress_fixture(callable $test): void
{
    $path = tempnam(sys_get_temp_dir(), 'sitecritter-status-');
    if ($path === false) { throw new RuntimeException('Unable to create test status file.'); }
    $status = ['mode'=>'update', 'current_version'=>str_repeat('a',40), 'target_version'=>str_repeat('b',40),
        'stage'=>'migrations', 'state'=>'running', 'rollback'=>'manual_recovery_required', 'updated_at'=>'2026-10-20T12:00:00Z'];
    try { $test($path, $status, new InstallProgress()); }
    finally { unlink($path); }
}

$tests = [
    'Fresh installer progress follows both entry points through final acceptance' => static function (): void {
        installer_progress_fixture(static function ($path, $status, $progress): void {
            $status['mode'] = 'install';
            $status['current_version'] = 'none';
            foreach (['download', 'release'] as $artifact) {
                $stages = [
                    'preflight', 'configuration', 'packages', 'system_user', 'directories', $artifact,
                    'identity', 'maintenance', 'configuration_files', 'database', 'migrations', 'health_check',
                    'activation', 'services', 'acceptance', 'complete',
                ];
                foreach ($stages as $index => $stage) {
                    $status['stage'] = $stage;
                    $status['state'] = $stage === 'complete' ? 'completed' : 'running';
                    $status['rollback'] = match (true) {
                        $stage === 'complete' => 'not_available',
                        $index < 9 => 'not_started',
                        default => 'manual_recovery_required',
                    };
                    file_put_contents($path, json_encode($status, JSON_THROW_ON_ERROR));
                    $text = $progress->render($progress->read($path));
                    test_assert_true(str_contains($text, 'Stage ' . ($index + 1) . '/16: ' . str_replace('_', ' ', $stage)));
                    test_assert_same($stage !== 'complete', str_contains($text, 'last recorded state'));
                }
            }
        });
    },
    'New installer stage names do not broaden historical updates or permit early completion' => static function (): void {
        installer_progress_fixture(static function ($path, $status, $progress): void {
            foreach (['release', 'identity', 'acceptance'] as $stage) {
                $status['stage'] = $stage;
                file_put_contents($path, json_encode($status, JSON_THROW_ON_ERROR));
                test_assert_throws(static fn () => $progress->read($path), RuntimeException::class, 'invalid field');
                $early = array_replace($status, ['mode' => 'install', 'current_version' => 'none',
                    'state' => 'completed', 'rollback' => 'not_available']);
                file_put_contents($path, json_encode($early, JSON_THROW_ON_ERROR));
                test_assert_throws(static fn () => $progress->read($path), RuntimeException::class, 'inconsistent completion');
            }
            $status['mode'] = 'install';
            $status['stage'] = 'unknown';
            file_put_contents($path, json_encode($status, JSON_THROW_ON_ERROR));
            test_assert_throws(static fn () => $progress->read($path), RuntimeException::class, 'invalid field');
        });
    },
    'Installer status cannot promote material integrity into restore or update acceptance' => static function(): void {
        installer_progress_fixture(static function($path,$status,$progress): void {
            file_put_contents($path,json_encode($status,JSON_THROW_ON_ERROR));
            $text=$progress->render($progress->read($path));
            test_assert_true(str_contains($text,'Database rollback: not demonstrated'));
            test_assert_true(str_contains($text,'Code rollback: not demonstrated'));
            test_assert_true(str_contains($text,'blocked pending recovery acceptance'));
            foreach(['recovery_evidence'=>'integrity_verified','update_automation'=>'enabled'] as $key=>$value) {
                file_put_contents($path,json_encode($status+[$key=>$value],JSON_THROW_ON_ERROR));
                test_assert_throws(static fn()=>$progress->read($path),RuntimeException::class,'cannot attest');
            }
        });
    },
    'Installer blocks unsafe updates before configuration persistence' => static function(): void {
        $script=file_get_contents(dirname(__DIR__,2).'/install/ubuntu-24.04/bootstrap.sh');
        test_assert_true(is_string($script));
        $script = str_replace("\r\n", "\n", $script);
        test_assert_true(str_contains($script,"    validate_configuration\n    assert_fresh_installation\n    persist_config"));
        test_assert_true(str_contains($script,'updates are disabled pending verified backup and recovery acceptance'));
        test_assert_true(str_contains($script,'! -L "${INSTALLER_INSTALL_PATH}/current"'));
        test_assert_true(str_contains($script,'! -e "${INSTALLER_MIGRATION_MARKER}"'));
        test_assert_true(!str_contains($script,'local installed_version'));
    },
    'Installer status exposes versions stage and honest rollback state without configuration' => static function(): void {
        installer_progress_fixture(static function($path,$status,$progress): void {
            $status['db_password']='synthetic-must-not-be-exposed';
            $status['command_output']='synthetic-provider-secret';
            file_put_contents($path,json_encode($status,JSON_THROW_ON_ERROR));
            $result=$progress->read($path);
            $text=$progress->render($result);
            test_assert_same(9,count($result));
            test_assert_true(str_contains($text,'Stage 10/14: migrations'));
            test_assert_true(str_contains($text,'manual recovery required'));
            test_assert_true(!str_contains($text,'synthetic-'));
            test_assert_true(!array_key_exists('db_password',$result));
        });
    },
    'Installer progress fails closed on malformed or oversized state' => static function(): void {
        installer_progress_fixture(static function($path,$status,$progress): void {
            foreach (['{','null',str_repeat('x',4097)] as $bytes) {
                file_put_contents($path,$bytes);
                test_assert_throws(static fn()=>$progress->read($path),RuntimeException::class);
            }
        });
    },
    'Installer status rejects completion that is inconsistent with the recorded acceptance stage' => static function(): void {
        installer_progress_fixture(static function($path,$status,$progress): void {
            foreach ([
                ['state'=>'completed'],
                ['state'=>'completed','stage'=>'complete'],
                ['state'=>'running','stage'=>'complete','rollback'=>'not_available'],
            ] as $contradiction) {
                file_put_contents($path,json_encode(array_replace($status,$contradiction),JSON_THROW_ON_ERROR));
                test_assert_throws(static fn()=>$progress->read($path),RuntimeException::class,'inconsistent completion');
            }
            foreach (['completed','failed'] as $outcome) {
                $terminal = array_replace($status,['state'=>$outcome,'stage'=>'complete','rollback'=>'not_available']);
                file_put_contents($path,json_encode($terminal,JSON_THROW_ON_ERROR));
                test_assert_true(str_contains($progress->render($progress->read($path)),'Update: '.$outcome));
            }
        });
    },
    'Installer status rejects impossible UTC dates rather than displaying normalized evidence' => static function(): void {
        installer_progress_fixture(static function($path,$status,$progress): void {
            foreach (['2026-02-29T12:00:00Z','2026-10-20T24:00:00Z','2026-10-20T00:00:60Z'] as $updated) {
                file_put_contents($path,json_encode(array_replace($status,['updated_at'=>$updated]),JSON_THROW_ON_ERROR));
                test_assert_throws(static fn()=>$progress->read($path),RuntimeException::class,'invalid timestamp');
            }
            $status['updated_at'] = '2028-02-29T12:00:00Z';
            file_put_contents($path,json_encode($status,JSON_THROW_ON_ERROR));
            test_assert_same($status['updated_at'],$progress->read($path)['updated_at']);
        });
    },
    'Installer stages retain candidate until migration and health before activation' => static function(): void {
        $script=file_get_contents(dirname(__DIR__,2).'/install/ubuntu-24.04/bootstrap.sh');
        test_assert_true(is_string($script));
        $main=substr($script,(int)strrpos($script,'main() {'));
        $main=substr($main,(int)strpos($main,'stage packages'));
        test_assert_true(strpos($main,'stage maintenance') < strpos($main,'stage migrations'));
        test_assert_true(strpos($main,'install_runtime_startup_gate') < strpos($main,'prepare_application_database'));
        test_assert_true(strpos($main,'prepare_application_database') < strpos($main,'stage migrations'));
        test_assert_true(strpos($main,'stage migrations') < strpos($main,'stage health_check'));
        test_assert_true(strpos($main,'stage health_check') < strpos($main,'run_runtime_acceptance'));
        test_assert_true(str_contains($script,'if [[ "${INSTALLER_MODE}" == "install" ]]; then'));
        test_assert_true(str_contains($script,'--acknowledge-migration-repair'));
        test_assert_true(!str_contains($script,'archive/refs/heads/'));
        test_assert_true(str_contains($script,'flock -n 9'));
        test_assert_true(str_contains($script,'set +x'));
        test_assert_true(str_contains($script,'umask 077'));
        test_assert_true(str_contains($script,'chown -R --no-dereference root:root'));
        test_assert_true(str_contains($script,'complete_installation()'));
    },
];
foreach (['mode'=>'shell','stage'=>'secret-command','state'=>'success','rollback'=>'safe','current_version'=>'main','target_version'=>'main','updated_at'=>'yesterday'] as $field=>$value) {
    $tests['Installer status rejects invalid '.$field] = static function() use($field,$value): void {
        installer_progress_fixture(static function($path,$status,$progress) use($field,$value): void {
            $status[$field]=$value;
            file_put_contents($path,json_encode($status,JSON_THROW_ON_ERROR));
            test_assert_throws(static fn()=>$progress->read($path),RuntimeException::class);
        });
    };
}
return $tests;
