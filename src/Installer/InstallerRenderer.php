<?php

declare(strict_types=1);

namespace App\Installer;

class InstallerRenderer
{
    private readonly InstallerConfig $config;

    public function __construct(?InstallerConfig $config = null)
    {
        $this->config = $config ?? new InstallerConfig();
    }

    /**
     * @param array<mixed> $input
     */
    public function renderEnv(array $input): string
    {
        $values = $this->config->normalize($input);

        $lines = [
            'APP_NAME=' . $this->quote($values['app_name']),
            'APP_ENV=production',
            'APP_URL=' . $this->quote($values['app_url']),
            '',
            'BILLING_INVOICE_DUE_DAYS=1',
            'BILLING_SUSPENSION_GRACE_DAYS=7',
            'SSL_RENEWAL_WINDOW_DAYS=' . $values['ssl_renewal_window_days'],
            'SSL_PROVIDER=' . $this->quote($values['ssl_provider']),
            'SSL_WILDCARD_ENABLED=' . $values['ssl_wildcard_enabled'],
            'SSL_ACME_EMAIL=' . $this->quote($values['ssl_acme_email']),
            'SSL_ACME_SERVER=' . $this->quote($values['ssl_acme_server']),
            'SSL_CERTBOT_BIN=' . $this->quote($values['ssl_certbot_bin']),
            'SSL_DNS_CREDENTIALS_FILE=' . $this->quote($values['ssl_dns_credentials_file']),
            'SSL_DNS_PROPAGATION_SECONDS=' . $values['ssl_dns_propagation_seconds'],
            'SSL_FORCE_RENEWAL=' . $values['ssl_force_renewal'],
            'DNS_RUNTIME_MODE=' . $this->quote($values['dns_runtime_mode']),
            'DNS_NAMESERVERS=' . $this->quote($values['dns_nameservers']),
            'DNS_BIND_ZONE_DIR=' . $this->quote($values['dns_bind_zone_dir']),
            'DNS_BIND_RELOAD_COMMAND=' . $this->quote($values['dns_bind_reload_command']),
            'DNS_SOA_MNAME=' . $this->quote($values['dns_soa_mname']),
            'DNS_SOA_RNAME=' . $this->quote($values['dns_soa_rname']),
            'DNS_DEFAULT_TTL=' . $values['dns_default_ttl'],
            '',
            'DB_DSN=' . $this->quote($values['db_dsn']),
            'DB_USER=' . $this->quote($values['db_user']),
            'DB_PASS=' . $this->quote($values['db_pass']),
            '',
            'MAIL_HOST=' . $this->quote($values['mail_host']),
            'MAIL_IP=' . $this->quote($values['mail_ip']),
            'MAIL_IMAP_PORT=' . $values['mail_imap_port'],
            'MAIL_POP_PORT=' . $values['mail_pop_port'],
            'MAIL_SMTP_PORT=' . $values['mail_smtp_port'],
            'MAIL_SECURITY=' . $this->quote($values['mail_security']),
            'MAIL_DKIM_PUBLIC_KEY=' . $this->quote($values['mail_dkim_public_key']),
            'MAIL_FROM_ADDRESS=' . $this->quote($values['mail_from_address']),
            'MAIL_FROM_NAME=' . $this->quote($values['mail_from_name']),
            'NOTIFICATION_EMAIL_TRANSPORT=' . $this->quote($values['notification_email_transport']),
            'OPERATOR_ALERT_EMAIL=' . $this->quote($values['operator_alert_email']),
            'BACKUP_DAILY_ENABLED=' . $values['backup_daily_enabled'],
            'BACKUP_OFFSITE_ENABLED=' . $values['backup_offsite_enabled'],
            'BACKUP_OFFSITE_ENCRYPTION_KEY=' . $this->quote($values['backup_offsite_encryption_key']),
            'BACKUP_OFFSITE_SFTP_HOST=' . $this->quote($values['backup_offsite_sftp_host']),
            'BACKUP_OFFSITE_SFTP_PORT=' . $values['backup_offsite_sftp_port'],
            'BACKUP_OFFSITE_SFTP_USER=' . $this->quote($values['backup_offsite_sftp_user']),
            'BACKUP_OFFSITE_SFTP_PASSWORD=' . $this->quote($values['backup_offsite_sftp_password']),
            'BACKUP_OFFSITE_SFTP_REMOTE_PATH=' . $this->quote($values['backup_offsite_sftp_remote_path']),
            '',
            'STRIPE_SECRET_KEY=' . $this->quote($values['stripe_secret_key']),
            'STRIPE_WEBHOOK_SECRET=' . $this->quote($values['stripe_webhook_secret']),
            '',
            'REGISTRAR_PROVIDER=' . $this->quote($values['registrar_provider']),
            'REGISTRAR_API_KEY=' . $this->quote($values['registrar_api_key']),
            'REGISTRAR_API_SECRET=' . $this->quote($values['registrar_api_secret']),
            'REGISTRAR_NAMESILO_ENDPOINT=' . $this->quote($values['registrar_namesilo_endpoint']),
            '',
            'SEED_ADMIN_NAME=' . $this->quote($values['seed_admin_name']),
            'SEED_ADMIN_EMAIL=' . $this->quote($values['seed_admin_email']),
            'SEED_ADMIN_PASSWORD=' . $this->quote($values['seed_admin_password']),
            'SEED_CUSTOMER_NAME=' . $this->quote($values['seed_customer_name']),
            'SEED_CUSTOMER_EMAIL=' . $this->quote($values['seed_customer_email']),
            'SEED_CUSTOMER_PASSWORD=' . $this->quote($values['seed_customer_password']),
        ];

        if ($values['quickstart']) {
            $lines = array_values(array_filter($lines, static fn (string $line): bool => !str_starts_with($line, 'SEED_')));
        }

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    /**
     * @param array<mixed> $input
     */
    public function renderApacheVhost(array $input): string
    {
        $values = $this->config->normalize($input);

        $listen = $values['quickstart'] ? 'Listen 127.0.0.1:8080' : '';
        $bind = $values['quickstart'] ? '127.0.0.1:8080' : '*:80';
        $handler = $values['quickstart_php_backend'] === 'fpm85'
            ? 'AcceptPathInfo Off' . PHP_EOL . '    <FilesMatch "\.php$">' . PHP_EOL . '        SetHandler "proxy:unix:/run/php/php8.5-fpm.sock|fcgi://localhost/"' . PHP_EOL . '    </FilesMatch>' : '';
        return <<<APACHE
{$listen}
<VirtualHost {$bind}>
    ServerName {$values['hostname']}
    ServerAdmin webmaster@localhost
    DocumentRoot {$values['public_path']}

    <Directory {$values['public_path']}>
        AllowOverride All
        Require all granted
        Options FollowSymLinks
        DirectoryIndex index.php
    {$handler}
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/{$values['system_user']}-error.log
    CustomLog \${APACHE_LOG_DIR}/{$values['system_user']}-access.log combined
</VirtualHost>

APACHE;
    }

    /**
     * @param array<mixed> $input
     */
    public function renderWorkerService(array $input): string
    {
        $values = $this->config->normalize($input);
        $phpBinary = $values['quickstart_php_backend'] === 'fpm85' ? '/usr/bin/php8.5' : '/usr/bin/php';

        return <<<UNIT
[Unit]
Description=Unified Hosting Platform Worker
After=network-online.target mariadb.service
Wants=network-online.target

[Service]
Type=simple
User={$values['system_user']}
Group=www-data
WorkingDirectory={$values['release_path']}
Environment=HOME=/var/lib/{$values['system_user']}
ExecStart={$phpBinary} {$values['release_path']}/bin/worker.php
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target

UNIT;
    }

    /**
     * @param array<mixed> $input
     */
    public function renderSchedulerService(array $input): string
    {
        $values = $this->config->normalize($input);
        $phpBinary = $values['quickstart_php_backend'] === 'fpm85' ? '/usr/bin/php8.5' : '/usr/bin/php';

        return <<<UNIT
[Unit]
Description=Unified Hosting Platform Scheduler
After=network-online.target mariadb.service
Wants=network-online.target

[Service]
Type=oneshot
User={$values['system_user']}
Group=www-data
WorkingDirectory={$values['release_path']}
Environment=HOME=/var/lib/{$values['system_user']}
ExecStart={$phpBinary} {$values['release_path']}/bin/schedule.php

UNIT;
    }

    /**
     * @param array<mixed> $input
     */
    public function renderSchedulerTimer(array $input): string
    {
        $this->config->normalize($input);

        return <<<UNIT
[Unit]
Description=Run Unified Hosting Platform Scheduler Every 5 Minutes

[Timer]
OnBootSec=2min
OnUnitActiveSec=5min
Unit=unified-hosting-scheduler.service
Persistent=true

[Install]
WantedBy=timers.target

UNIT;
    }

    private function quote(string $value): string
    {
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

        return '"' . $escaped . '"';
    }
}
