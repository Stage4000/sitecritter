<?php

declare(strict_types=1);

return [
    'installer environment input keeps its established empty and literal-zero fallbacks' => static function (): void {
        $read = static function (array $changes): array {
            $environment = array_replace([
                'INSTALLER_HOSTNAME' => 'panel.example.test',
                'INSTALLER_DB_NAME' => 'synthetic_db',
                'INSTALLER_DB_USER' => 'synthetic_user',
                'INSTALLER_DB_PASS' => 'fixture-only-passphrase',
                'INSTALLER_MAIL_IP' => '192.0.2.10',
                'INSTALLER_ADMIN_EMAIL' => 'admin@example.test',
            ], $changes);
            $script = <<<'CODE'
require 'src/Installer/InstallerConfig.php';
$config = (new App\Installer\InstallerConfig())->fromEnvironment();
echo json_encode(array_intersect_key($config, array_flip(['app_name', 'quickstart_php_backend', 'db_port', 'backup_daily_enabled'])), JSON_THROW_ON_ERROR);
CODE;
            $process = proc_open([PHP_BINARY, '-r', $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
            test_assert_true(is_resource($process));
            fclose($pipes[0]);
            $result = stream_get_contents($pipes[1]);
            $diagnostic = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            test_assert_true(proc_close($process) === 0 && $diagnostic === '');
            return json_decode((string) $result, true, 16, JSON_THROW_ON_ERROR);
        };
        $defaults = $read([]);
        test_assert_same($defaults, $read([
            'INSTALLER_APP_NAME' => '',
            'INSTALLER_QUICKSTART_PHP_BACKEND' => '0',
            'INSTALLER_DB_PORT' => '0',
        ]));
        test_assert_same($defaults, $read(['INSTALLER_APP_NAME' => '0']));
        $custom = $read(['INSTALLER_APP_NAME' => 'Synthetic custom installer', 'INSTALLER_DB_PORT' => '3307']);
        test_assert_same('Synthetic custom installer', $custom['app_name']);
        test_assert_same(3307, $custom['db_port']);
    },
];
