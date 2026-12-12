<?php

declare(strict_types=1);

use App\Installer\InstallerConfig;
use App\Installer\InstallerRenderer;

return [
    'installer github tarball urls target a main-branch archive' => static function (): void {
        test_assert_true(class_exists(InstallerConfig::class), 'InstallerConfig class is missing.');

        $config = new InstallerConfig();
        $url = $config->githubTarballUrl('acme/unified-hosting-platform', 'main');

        test_assert_same(
            'https://github.com/acme/unified-hosting-platform/archive/refs/heads/main.tar.gz',
            $url
        );
    },
    'installer env rendering includes operational settings but never account seeds' => static function (): void {
        test_assert_true(class_exists(InstallerRenderer::class), 'InstallerRenderer class is missing.');

        $renderer = new InstallerRenderer();
        $env = $renderer->renderEnv([
            'hostname' => 'panel.example.test',
            'db_name' => 'unified_hosting',
            'db_user' => 'platform',
            'db_pass' => 's3cret!',
            'mail_ip' => '203.0.113.25',
            'dns_runtime_mode' => 'bind',
            'dns_web_ipv4' => '10.24.17.9',
            'dns_nameservers' => 'ns1.example.test,ns2.example.test',
            'dns_bind_zone_dir' => '/etc/bind/zones/platform',
            'ssl_provider' => 'acme_dns01',
            'ssl_acme_email' => 'ops@company.test',
            'ssl_dns_credentials_file' => '/etc/letsencrypt/rfc2136.ini',
            'backup_offsite_sftp_known_hosts' => '/etc/sitecritter/offsite_known_hosts',
            'seed_admin_email' => 'admin@company.test',
            'seed_admin_password' => 'ChangeMe123!',
            'stripe_secret_key' => 'sk_test_123',
            'registrar_provider' => 'openprovider',
            'registrar_namesilo_endpoint' => 'https://www.namesilo.com/api',
        ]);

        test_assert_true(str_contains($env, 'APP_URL="https://panel.example.test"'));
        test_assert_true(str_contains($env, 'DNS_NAMESERVERS="ns1.example.test,ns2.example.test"'));
        test_assert_true(str_contains($env, 'DNS_RUNTIME_MODE="bind"'));
        test_assert_true(str_contains($env, 'DNS_WEB_IPV4="10.24.17.9"'));
        test_assert_true(str_contains($env, 'DNS_BIND_ZONE_DIR="/etc/bind/zones/platform"'));
        test_assert_true(str_contains($env, 'SSL_PROVIDER="acme_dns01"'));
        test_assert_true(str_contains($env, 'SSL_ACME_EMAIL="ops@company.test"'));
        test_assert_true(str_contains($env, 'SSL_DNS_CREDENTIALS_FILE="/etc/letsencrypt/rfc2136.ini"'));
        test_assert_true(str_contains($env, 'DB_DSN="mysql:host=127.0.0.1;port=3306;dbname=unified_hosting;charset=utf8mb4"'));
        test_assert_true(str_contains($env, 'BACKUP_OFFSITE_SFTP_KNOWN_HOSTS="/etc/sitecritter/offsite_known_hosts"'));
        test_assert_true(!str_contains($env, 'SEED_'));
        test_assert_true(!str_contains($env, 'ChangeMe123!'));
        test_assert_true(str_contains($env, 'STRIPE_SECRET_KEY="sk_test_123"'));
        test_assert_true(str_contains($env, 'REGISTRAR_PROVIDER="openprovider"'));
        test_assert_true(str_contains($env, 'REGISTRAR_NAMESILO_ENDPOINT="https://www.namesilo.com/api"'));
    },
    'installer apache vhost points at the current release public directory' => static function (): void {
        test_assert_true(class_exists(InstallerRenderer::class), 'InstallerRenderer class is missing.');

        $renderer = new InstallerRenderer();
        $config = [
            'hostname' => 'panel.example.test',
            'install_path' => '/opt/unified-hosting-platform',
            'db_name' => 'unified_hosting',
            'db_user' => 'platform',
            'db_pass' => 's3cret!',
            'mail_ip' => '203.0.113.25',
            'seed_admin_email' => 'admin@company.test',
            'seed_admin_password' => 'ChangeMe123!',
        ];

        $vhost = $renderer->renderApacheVhost($config);

        test_assert_true(str_contains($vhost, 'ServerName panel.example.test'));
        test_assert_true(str_contains($vhost, 'DocumentRoot /opt/unified-hosting-platform/current/public'));
        test_assert_true(str_contains($vhost, 'AllowOverride All'));
    },
    'installer systemd units wire the worker and scheduler to the release path' => static function (): void {
        test_assert_true(class_exists(InstallerRenderer::class), 'InstallerRenderer class is missing.');

        $renderer = new InstallerRenderer();
        $config = [
            'hostname' => 'panel.example.test',
            'install_path' => '/opt/unified-hosting-platform',
            'system_user' => 'unifiedhosting',
            'db_name' => 'unified_hosting',
            'db_user' => 'platform',
            'db_pass' => 's3cret!',
            'mail_ip' => '203.0.113.25',
            'seed_admin_email' => 'admin@company.test',
            'seed_admin_password' => 'ChangeMe123!',
        ];

        $workerUnit = $renderer->renderWorkerService($config);
        $timerUnit = $renderer->renderSchedulerTimer($config);

        test_assert_true(str_contains(
            $workerUnit,
            'ExecStart=/usr/bin/php /opt/unified-hosting-platform/current/bin/worker.php'
        ));
        test_assert_true(str_contains($workerUnit, 'User=unifiedhosting'));
        test_assert_true(str_contains($workerUnit, 'Restart=always'));
        test_assert_true(str_contains($workerUnit, 'RestartPreventExitStatus=78'));
        test_assert_true(str_contains($timerUnit, 'OnBootSec=2min'));
        test_assert_true(str_contains($timerUnit, 'OnCalendar=*-*-* *:0/5:00'));
        test_assert_true(!str_contains($timerUnit, 'OnUnitActiveSec='));
        test_assert_true(str_contains($timerUnit, 'Persistent=true'));
    },
];
