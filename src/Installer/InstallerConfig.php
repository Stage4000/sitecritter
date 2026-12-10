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

    /**
     * @return array<mixed>
     */
    public function fromEnvironment(): array
    {
        $backupKnownHosts = getenv('INSTALLER_BACKUP_OFFSITE_SFTP_KNOWN_HOSTS');
        $dnsWebIpv4 = getenv('INSTALLER_DNS_WEB_IPV4');
        return $this->normalize([
            'quickstart' => getenv('INSTALLER_QUICKSTART') === '1',
            'quickstart_php_backend' => getenv('INSTALLER_QUICKSTART_PHP_BACKEND') ?: 'modphp',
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
            'mail_from_address' => (string) (getenv('INSTALLER_MAIL_FROM_ADDRESS') ?: ''),
            'mail_from_name' => (string) (getenv('INSTALLER_MAIL_FROM_NAME') ?: ''),
            'notification_email_transport' => (string) (getenv('INSTALLER_NOTIFICATION_EMAIL_TRANSPORT') ?: ''),
            'operator_alert_email' => (string) (getenv('INSTALLER_OPERATOR_ALERT_EMAIL') ?: ''),
            'backup_daily_enabled' => (string) (getenv('INSTALLER_BACKUP_DAILY_ENABLED') ?: ''),
            'backup_offsite_enabled' => (string) (getenv('INSTALLER_BACKUP_OFFSITE_ENABLED') ?: ''),
            'backup_offsite_encryption_key' => (string) (getenv('INSTALLER_BACKUP_OFFSITE_ENCRYPTION_KEY') ?: ''),
            'backup_offsite_sftp_host' => (string) (getenv('INSTALLER_BACKUP_OFFSITE_SFTP_HOST') ?: ''),
            'backup_offsite_sftp_port' => (string) (getenv('INSTALLER_BACKUP_OFFSITE_SFTP_PORT') ?: ''),
            'backup_offsite_sftp_known_hosts' => is_string($backupKnownHosts) ? $backupKnownHosts : '',
            'backup_offsite_sftp_user' => (string) (getenv('INSTALLER_BACKUP_OFFSITE_SFTP_USER') ?: ''),
            'backup_offsite_sftp_password' => (string) (getenv('INSTALLER_BACKUP_OFFSITE_SFTP_PASSWORD') ?: ''),
            'backup_offsite_sftp_remote_path' => (string) (getenv('INSTALLER_BACKUP_OFFSITE_SFTP_REMOTE_PATH') ?: ''),
            'ssl_renewal_window_days' => (string) (getenv('INSTALLER_SSL_RENEWAL_WINDOW_DAYS') ?: ''),
            'ssl_provider' => (string) (getenv('INSTALLER_SSL_PROVIDER') ?: ''),
            'ssl_wildcard_enabled' => (string) (getenv('INSTALLER_SSL_WILDCARD_ENABLED') ?: ''),
            'ssl_acme_email' => (string) (getenv('INSTALLER_SSL_ACME_EMAIL') ?: ''),
            'ssl_acme_server' => (string) (getenv('INSTALLER_SSL_ACME_SERVER') ?: ''),
            'ssl_certbot_bin' => (string) (getenv('INSTALLER_SSL_CERTBOT_BIN') ?: ''),
            'ssl_dns_credentials_file' => (string) (getenv('INSTALLER_SSL_DNS_CREDENTIALS_FILE') ?: ''),
            'ssl_dns_propagation_seconds' => (string) (getenv('INSTALLER_SSL_DNS_PROPAGATION_SECONDS') ?: ''),
            'ssl_force_renewal' => (string) (getenv('INSTALLER_SSL_FORCE_RENEWAL') ?: ''),
            'dns_runtime_mode' => (string) (getenv('INSTALLER_DNS_RUNTIME_MODE') ?: ''),
            'dns_web_ipv4' => $dnsWebIpv4 === false ? '' : $dnsWebIpv4,
            'dns_nameservers' => (string) (getenv('INSTALLER_DNS_NAMESERVERS') ?: ''),
            'dns_bind_zone_dir' => (string) (getenv('INSTALLER_DNS_BIND_ZONE_DIR') ?: ''),
            'dns_bind_reload_command' => (string) (getenv('INSTALLER_DNS_BIND_RELOAD_COMMAND') ?: ''),
            'dns_soa_mname' => (string) (getenv('INSTALLER_DNS_SOA_MNAME') ?: ''),
            'dns_soa_rname' => (string) (getenv('INSTALLER_DNS_SOA_RNAME') ?: ''),
            'dns_default_ttl' => (string) (getenv('INSTALLER_DNS_DEFAULT_TTL') ?: ''),
            'stripe_secret_key' => (string) (getenv('INSTALLER_STRIPE_SECRET_KEY') ?: ''),
            'stripe_webhook_secret' => (string) (getenv('INSTALLER_STRIPE_WEBHOOK_SECRET') ?: ''),
            'registrar_provider' => (string) (getenv('INSTALLER_REGISTRAR_PROVIDER') ?: ''),
            'registrar_api_key' => (string) (getenv('INSTALLER_REGISTRAR_API_KEY') ?: ''),
            'registrar_api_secret' => (string) (getenv('INSTALLER_REGISTRAR_API_SECRET') ?: ''),
            'registrar_namesilo_endpoint' => (string) (getenv('INSTALLER_REGISTRAR_NAMESILO_ENDPOINT') ?: ''),
            'seed_admin_name' => (string) (getenv('INSTALLER_ADMIN_NAME') ?: ''),
            'seed_admin_email' => (string) (getenv('INSTALLER_ADMIN_EMAIL') ?: ''),
            'seed_admin_password' => '',
            'seed_customer_name' => (string) (getenv('INSTALLER_CUSTOMER_NAME') ?: ''),
            'seed_customer_email' => (string) (getenv('INSTALLER_CUSTOMER_EMAIL') ?: ''),
            'seed_customer_password' => '',
        ]);
    }

    /**
     * @param array<mixed> $input
     * @return array<mixed>
     */
    public function normalize(array $input): array
    {
        $hostname = $this->required($input, 'hostname');
        $installPath = $this->cleanPath($input['install_path'] ?? '/opt/unified-hosting-platform');

        $quickstart = ($input['quickstart'] ?? false) === true;
        $backend = $input['quickstart_php_backend'] ?? 'modphp';
        if (!in_array($backend, ['modphp', 'fpm85'], true) || ($backend === 'fpm85' && !$quickstart)) {
            throw new \RuntimeException('Invalid quickstart PHP backend');
        }
        $config = [
            'quickstart' => $quickstart,
            'quickstart_php_backend' => $backend,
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
            'mail_from_address' => $this->string($input, 'mail_from_address', 'no-reply@' . $hostname),
            'mail_from_name' => $this->string($input, 'mail_from_name', $this->string($input, 'app_name', 'Unified Hosting Platform')),
            'notification_email_transport' => $this->string($input, 'notification_email_transport', 'log'),
            'operator_alert_email' => trim((string) ($input['operator_alert_email'] ?? '')),
            'backup_daily_enabled' => $this->normalizeBooleanString($this->string($input, 'backup_daily_enabled', '1')),
            'backup_offsite_enabled' => $this->normalizeBooleanString($this->string($input, 'backup_offsite_enabled', '0')),
            'backup_offsite_encryption_key' => trim((string) ($input['backup_offsite_encryption_key'] ?? '')),
            'backup_offsite_sftp_host' => trim((string) ($input['backup_offsite_sftp_host'] ?? '')),
            'backup_offsite_sftp_port' => (int) $this->string($input, 'backup_offsite_sftp_port', '22'),
            'backup_offsite_sftp_known_hosts' => trim((string) ($input['backup_offsite_sftp_known_hosts'] ?? '')),
            'backup_offsite_sftp_user' => trim((string) ($input['backup_offsite_sftp_user'] ?? '')),
            'backup_offsite_sftp_password' => trim((string) ($input['backup_offsite_sftp_password'] ?? '')),
            'backup_offsite_sftp_remote_path' => $this->string($input, 'backup_offsite_sftp_remote_path', '/unified-hosting-backups'),
            'ssl_renewal_window_days' => $this->string($input, 'ssl_renewal_window_days', 'auto'),
            'ssl_provider' => $this->string($input, 'ssl_provider', 'simulated'),
            'ssl_wildcard_enabled' => $this->normalizeBooleanString($this->string($input, 'ssl_wildcard_enabled', '1')),
            'ssl_acme_email' => trim((string) ($input['ssl_acme_email'] ?? '')),
            'ssl_acme_server' => trim((string) ($input['ssl_acme_server'] ?? '')),
            'ssl_certbot_bin' => $this->string($input, 'ssl_certbot_bin', 'certbot'),
            'ssl_dns_credentials_file' => trim((string) ($input['ssl_dns_credentials_file'] ?? '')),
            'ssl_dns_propagation_seconds' => max(1, (int) $this->string($input, 'ssl_dns_propagation_seconds', '30')),
            'ssl_force_renewal' => $this->normalizeBooleanString($this->string($input, 'ssl_force_renewal', '0')),
            'dns_runtime_mode' => $this->string($input, 'dns_runtime_mode', 'simulated'),
            'dns_web_ipv4' => trim((string) ($input['dns_web_ipv4'] ?? '')),
            'dns_nameservers' => $this->normalizeCsv(
                $this->string($input, 'dns_nameservers', 'ns1.' . $hostname . ',ns2.' . $hostname)
            ),
            'dns_bind_zone_dir' => $this->string($input, 'dns_bind_zone_dir', '/etc/bind/zones/platform'),
            'dns_bind_reload_command' => $this->string($input, 'dns_bind_reload_command', 'rndc reload'),
            'dns_soa_mname' => trim((string) ($input['dns_soa_mname'] ?? '')),
            'dns_soa_rname' => trim((string) ($input['dns_soa_rname'] ?? '')),
            'dns_default_ttl' => max(60, (int) $this->string($input, 'dns_default_ttl', '3600')),
            'stripe_secret_key' => trim((string) ($input['stripe_secret_key'] ?? '')),
            'stripe_webhook_secret' => trim((string) ($input['stripe_webhook_secret'] ?? '')),
            'registrar_provider' => $this->string($input, 'registrar_provider', 'simulated'),
            'registrar_api_key' => trim((string) ($input['registrar_api_key'] ?? '')),
            'registrar_api_secret' => trim((string) ($input['registrar_api_secret'] ?? '')),
            'registrar_namesilo_endpoint' => $this->string($input, 'registrar_namesilo_endpoint', 'https://www.namesilo.com/api'),
            'seed_admin_name' => $this->string($input, 'seed_admin_name', 'Platform Admin'),
            'seed_admin_email' => $this->required($input, 'seed_admin_email'),
            'seed_admin_password' => '',
            'seed_customer_name' => trim((string) ($input['seed_customer_name'] ?? '')),
            'seed_customer_email' => trim((string) ($input['seed_customer_email'] ?? '')),
            'seed_customer_password' => '',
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

    /**
     * @param array<mixed> $input
     */
    private function required(array $input, string $key): string
    {
        $value = trim((string) ($input[$key] ?? ''));

        if ($value === '') {
            throw new RuntimeException('Installer configuration value "' . $key . '" is required.');
        }

        return $value;
    }

    /**
     * @param array<mixed> $input
     */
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

    private function normalizeBooleanString(string $value): string
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
    }
}
