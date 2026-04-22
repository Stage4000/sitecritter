<?php

declare(strict_types=1);

namespace App\Installer;

use RuntimeException;

class InstallerConfig
{
    public function githubTarballUrl(string $repoSlug, string $branch = 'main'): string
    {
        $repoSlug = trim($repoSlug, " \t\n\r\0\x0B/");
        $branch = trim($branch);

        if ($repoSlug === '' || !preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repoSlug)) {
            throw new RuntimeException('GitHub repository slug must be in owner/repository format.');
        }

        if ($branch === '') {
            throw new RuntimeException('GitHub branch name is required.');
        }

        return 'https://github.com/' . $repoSlug . '/archive/refs/heads/' . rawurlencode($branch) . '.tar.gz';
    }

    public function fromEnvironment(): array
    {
        return $this->normalize([
            'app_name' => (string) (getenv('INSTALLER_APP_NAME') ?: ''),
            'hostname' => (string) (getenv('INSTALLER_HOSTNAME') ?: ''),
            'app_url' => (string) (getenv('INSTALLER_APP_URL') ?: ''),
            'install_path' => (string) (getenv('INSTALLER_INSTALL_PATH') ?: ''),
            'system_user' => (string) (getenv('INSTALLER_SYSTEM_USER') ?: ''),
            'db_host' => (string) (getenv('INSTALLER_DB_HOST') ?: ''),
            'db_port' => (string) (getenv('INSTALLER_DB_PORT') ?: ''),
            'db_name' => (string) (getenv('INSTALLER_DB_NAME') ?: ''),
            'db_user' => (string) (getenv('INSTALLER_DB_USER') ?: ''),
            'db_pass' => (string) (getenv('INSTALLER_DB_PASS') ?: ''),
            'mail_host' => (string) (getenv('INSTALLER_MAIL_HOST') ?: ''),
            'mail_ip' => (string) (getenv('INSTALLER_MAIL_IP') ?: ''),
            'mail_imap_port' => (string) (getenv('INSTALLER_MAIL_IMAP_PORT') ?: ''),
            'mail_pop_port' => (string) (getenv('INSTALLER_MAIL_POP_PORT') ?: ''),
            'mail_smtp_port' => (string) (getenv('INSTALLER_MAIL_SMTP_PORT') ?: ''),
            'mail_security' => (string) (getenv('INSTALLER_MAIL_SECURITY') ?: ''),
            'mail_dkim_public_key' => (string) (getenv('INSTALLER_MAIL_DKIM_PUBLIC_KEY') ?: ''),
            'ssl_renewal_window_days' => (string) (getenv('INSTALLER_SSL_RENEWAL_WINDOW_DAYS') ?: ''),
            'dns_nameservers' => (string) (getenv('INSTALLER_DNS_NAMESERVERS') ?: ''),
            'stripe_secret_key' => (string) (getenv('INSTALLER_STRIPE_SECRET_KEY') ?: ''),
            'stripe_webhook_secret' => (string) (getenv('INSTALLER_STRIPE_WEBHOOK_SECRET') ?: ''),
            'registrar_provider' => (string) (getenv('INSTALLER_REGISTRAR_PROVIDER') ?: ''),
            'registrar_api_key' => (string) (getenv('INSTALLER_REGISTRAR_API_KEY') ?: ''),
            'registrar_api_secret' => (string) (getenv('INSTALLER_REGISTRAR_API_SECRET') ?: ''),
            'seed_admin_name' => (string) (getenv('INSTALLER_ADMIN_NAME') ?: ''),
            'seed_admin_email' => (string) (getenv('INSTALLER_ADMIN_EMAIL') ?: ''),
            'seed_admin_password' => (string) (getenv('INSTALLER_ADMIN_PASSWORD') ?: ''),
            'seed_customer_name' => (string) (getenv('INSTALLER_CUSTOMER_NAME') ?: ''),
            'seed_customer_email' => (string) (getenv('INSTALLER_CUSTOMER_EMAIL') ?: ''),
            'seed_customer_password' => (string) (getenv('INSTALLER_CUSTOMER_PASSWORD') ?: ''),
        ]);
    }

    public function normalize(array $input): array
    {
        $hostname = $this->required($input, 'hostname');
        $installPath = $this->cleanPath($input['install_path'] ?? '/opt/unified-hosting-platform');

        $config = [
            'app_name' => $this->string($input, 'app_name', 'Unified Hosting Platform'),
            'hostname' => $hostname,
            'app_url' => $this->string($input, 'app_url', 'https://' . $hostname),
            'install_path' => $installPath,
            'system_user' => $this->string($input, 'system_user', 'unifiedhosting'),
            'db_host' => $this->string($input, 'db_host', '127.0.0.1'),
            'db_port' => (int) $this->string($input, 'db_port', '3306'),
            'db_name' => $this->required($input, 'db_name'),
            'db_user' => $this->required($input, 'db_user'),
            'db_pass' => $this->required($input, 'db_pass'),
            'mail_host' => $this->string($input, 'mail_host', 'mail.' . $hostname),
            'mail_ip' => $this->required($input, 'mail_ip'),
            'mail_imap_port' => (int) $this->string($input, 'mail_imap_port', '993'),
            'mail_pop_port' => (int) $this->string($input, 'mail_pop_port', '995'),
            'mail_smtp_port' => (int) $this->string($input, 'mail_smtp_port', '465'),
            'mail_security' => $this->string($input, 'mail_security', 'SSL/TLS'),
            'mail_dkim_public_key' => $this->string($input, 'mail_dkim_public_key', 'replace-with-public-key'),
            'ssl_renewal_window_days' => (int) $this->string($input, 'ssl_renewal_window_days', '30'),
            'dns_nameservers' => $this->normalizeCsv(
                $this->string($input, 'dns_nameservers', 'ns1.' . $hostname . ',ns2.' . $hostname)
            ),
            'stripe_secret_key' => trim((string) ($input['stripe_secret_key'] ?? '')),
            'stripe_webhook_secret' => trim((string) ($input['stripe_webhook_secret'] ?? '')),
            'registrar_provider' => trim((string) ($input['registrar_provider'] ?? '')),
            'registrar_api_key' => trim((string) ($input['registrar_api_key'] ?? '')),
            'registrar_api_secret' => trim((string) ($input['registrar_api_secret'] ?? '')),
            'seed_admin_name' => $this->string($input, 'seed_admin_name', 'Platform Admin'),
            'seed_admin_email' => $this->required($input, 'seed_admin_email'),
            'seed_admin_password' => $this->required($input, 'seed_admin_password'),
            'seed_customer_name' => trim((string) ($input['seed_customer_name'] ?? '')),
            'seed_customer_email' => trim((string) ($input['seed_customer_email'] ?? '')),
            'seed_customer_password' => trim((string) ($input['seed_customer_password'] ?? '')),
        ];

        $config['db_dsn'] = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['db_host'],
            $config['db_port'],
            $config['db_name']
        );
        $config['release_path'] = $installPath . '/current';
        $config['public_path'] = $config['release_path'] . '/public';

        return $config;
    }

    private function required(array $input, string $key): string
    {
        $value = trim((string) ($input[$key] ?? ''));

        if ($value === '') {
            throw new RuntimeException('Installer configuration value "' . $key . '" is required.');
        }

        return $value;
    }

    private function string(array $input, string $key, string $default): string
    {
        $value = trim((string) ($input[$key] ?? ''));

        return $value === '' ? $default : $value;
    }

    private function normalizeCsv(string $value): string
    {
        $items = array_values(array_filter(array_map(
            static fn (string $item): string => trim($item),
            explode(',', $value)
        )));

        return implode(',', array_values(array_unique($items)));
    }

    private function cleanPath(string $value): string
    {
        $path = trim($value);

        if ($path === '') {
            return '/opt/unified-hosting-platform';
        }

        return rtrim($path, '/');
    }
}
