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
            'DNS_NAMESERVERS=' . $this->quote($values['dns_nameservers']),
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
            '',
            'STRIPE_SECRET_KEY=' . $this->quote($values['stripe_secret_key']),
            'STRIPE_WEBHOOK_SECRET=' . $this->quote($values['stripe_webhook_secret']),
            '',
            'REGISTRAR_PROVIDER=' . $this->quote($values['registrar_provider']),
            'REGISTRAR_API_KEY=' . $this->quote($values['registrar_api_key']),
            'REGISTRAR_API_SECRET=' . $this->quote($values['registrar_api_secret']),
            '',
            'SEED_ADMIN_NAME=' . $this->quote($values['seed_admin_name']),
            'SEED_ADMIN_EMAIL=' . $this->quote($values['seed_admin_email']),
            'SEED_ADMIN_PASSWORD=' . $this->quote($values['seed_admin_password']),
            'SEED_CUSTOMER_NAME=' . $this->quote($values['seed_customer_name']),
            'SEED_CUSTOMER_EMAIL=' . $this->quote($values['seed_customer_email']),
            'SEED_CUSTOMER_PASSWORD=' . $this->quote($values['seed_customer_password']),
        ];

        return implode(PHP_EOL, $lines) . PHP_EOL;
    }

    public function renderApacheVhost(array $input): string
    {
        $values = $this->config->normalize($input);

        return <<<APACHE
<VirtualHost *:80>
    ServerName {$values['hostname']}
    ServerAdmin webmaster@localhost
    DocumentRoot {$values['public_path']}

    <Directory {$values['public_path']}>
        AllowOverride All
        Require all granted
        Options FollowSymLinks
        DirectoryIndex index.php
    </Directory>

    ErrorLog \${APACHE_LOG_DIR}/{$values['system_user']}-error.log
    CustomLog \${APACHE_LOG_DIR}/{$values['system_user']}-access.log combined
</VirtualHost>

APACHE;
    }

    public function renderWorkerService(array $input): string
    {
        $values = $this->config->normalize($input);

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
ExecStart=/usr/bin/php {$values['release_path']}/bin/worker.php
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target

UNIT;
    }

    public function renderSchedulerService(array $input): string
    {
        $values = $this->config->normalize($input);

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
ExecStart=/usr/bin/php {$values['release_path']}/bin/schedule.php

UNIT;
    }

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
