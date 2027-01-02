<?php
declare(strict_types=1);

return [
    'Advanced setup and direct rendering agree on database passwords without exposing rejected input' => static function (): void {
        $environment = [
            'INSTALLER_HOSTNAME' => 'panel.example.test',
            'INSTALLER_DB_NAME' => 'synthetic_db',
            'INSTALLER_DB_USER' => 'synthetic_user',
            'INSTALLER_MAIL_IP' => '192.0.2.10',
            'INSTALLER_ADMIN_EMAIL' => 'admin@example.test',
        ];
        $run = static function (array $command, array $env, string $input = ''): array {
            $child = proc_open($command, [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes, dirname(__DIR__, 2), $env);
            test_assert_true(is_resource($child));
            fwrite($pipes[0], $input);
            fclose($pipes[0]);
            $out = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            return [proc_close($child), $out, $error];
        };
        $prompt = ['bash', '-c', 'source install/ubuntu-24.04/bootstrap.sh; collect_database_password'];
        $render = [PHP_BINARY, 'bin/install-render.php', 'env'];
        foreach ([' leading', "trailing\t", "edge'", "'edge", 'double"quote', 'back\slash', "two\nlines", "carriage\rreturn", '0'] as $value) {
            $saved = ['INSTALLER_DB_PASS' => $value] + $environment;
            $checks = [$run($prompt, $saved), $run($render, $saved)];
            if (!str_contains($value, "\n")) {
                $checks[] = $run($prompt, $environment, $value . "\n");
            }
            foreach ($checks as [$status, $result, $error]) {
                test_assert_true($status === 1 && trim($result) === '');
                test_assert_true(str_contains($error, 'database password') && !str_contains($error, $value));
            }
        }

        foreach ([str_repeat('ab', 32), "studio's #1 = 青!"] as $value) {
            [$status, $result, $error] = $run($prompt, $environment, $value . "\n");
            test_assert_true($status === 0 && trim($result) === '' && $error === '');
            [$status, $result, $error] = $run($render, ['INSTALLER_DB_PASS' => $value] + $environment);
            test_assert_true($status === 0 && $error === '');
            test_assert_true(str_contains($result, 'DB_PASS="' . $value . '"' . "\n"));
        }
    },
];
