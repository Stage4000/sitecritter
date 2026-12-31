<?php

declare(strict_types=1);

$rootPath = dirname(__DIR__);

// The native MTA operator must supply these separately from the inbound MX IP.
$outboundMail = [
    'domain' => env('MAIL_OUTBOUND_DOMAIN', ''),
    'ipv4' => env('MAIL_OUTBOUND_IPV4', ''),
    'host' => env('MAIL_HOST', ''),
];

return [
    'name' => env('APP_NAME', 'Unified Hosting Platform'),
    'env' => env('APP_ENV', 'local'),
    'platform_failure_capture' => env('PLATFORM_FAILURE_CAPTURE', '0') === '1',
    'customer_support_enabled' => env('CUSTOMER_SUPPORT_ENABLED', '0') === '1',
    'panel_maintenance' => [
        'starts_at' => env('PANEL_MAINTENANCE_START_UTC', ''),
        'ends_at' => env('PANEL_MAINTENANCE_END_UTC', ''),
    ],
    'url' => env('APP_URL', 'http://localhost:8000'),
    'builder_project_draft_save_service' => filter_var(env('BUILDER_PROJECT_DRAFT_SAVE_SERVICE', '0'),
        FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0,
    'builder_project_export_service' => filter_var(env('BUILDER_PROJECT_EXPORT_SERVICE', '0'),
        FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0,
    'builder_google_fonts_root' => env('BUILDER_GOOGLE_FONTS_ROOT', ''),
    'builder_google_fonts_website' => (int) env('BUILDER_GOOGLE_FONTS_WEBSITE', '0'),
    'mail_storage_pilot_service' => filter_var(getenv('MAIL_STORAGE_SHOW_PILOT_SERVICE'), FILTER_VALIDATE_INT,
        ['options'=>['min_range'=>1]]) ?: 0,
    'statistics_pilot_service' => (filter_var(env('STATISTICS_PILOT_SERVICE', '0'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0),
    'statistics_pilot_timezone' => env('STATISTICS_PILOT_TIMEZONE', 'UTC'),
    'support_builder_enabled' => env('SUPPORT_BUILDER_WIDGETS_ENABLED', '0') === '1',
    'support_public_origin' => env('SUPPORT_PUBLIC_ORIGIN', ''),
    'billing' => [
        'initial_invoice_waivers_enabled' => env('BILLING_INITIAL_INVOICE_WAIVERS_ENABLED', '0') === '1',
        'invoice_due_days' => (int) env('BILLING_INVOICE_DUE_DAYS', '1'),
        'suspension_grace_days' => (int) env('BILLING_SUSPENSION_GRACE_DAYS', '7'),
    ],
    'ssl' => [
        'renewal_window_days' => env('SSL_RENEWAL_WINDOW_DAYS', 'auto'),
        'provider' => env('SSL_PROVIDER', 'simulated'),
        'wildcard_enabled' => env('SSL_WILDCARD_ENABLED', '1') === '1',
        'acme_email' => env('SSL_ACME_EMAIL', ''),
        'acme_server' => env('SSL_ACME_SERVER', ''),
        'certbot_bin' => env('SSL_CERTBOT_BIN', 'certbot'),
        'dns_credentials_file' => env('SSL_DNS_CREDENTIALS_FILE', ''),
        'dns_propagation_seconds' => max(1, (int) env('SSL_DNS_PROPAGATION_SECONDS', '30')),
        'force_renewal' => env('SSL_FORCE_RENEWAL', '0') === '1',
    ],
    'dns' => [
        'runtime_mode' => env('DNS_RUNTIME_MODE', 'simulated'),
        'web_ipv4' => env('DNS_WEB_IPV4', ''),
        'nameservers' => array_values(array_filter(array_map(
            static fn (string $value): string => trim($value),
            explode(',', env('DNS_NAMESERVERS', 'ns1.example.test,ns2.example.test'))
        ))),
        'bind_zone_dir' => env('DNS_BIND_ZONE_DIR', $rootPath . '/storage/dns/zones'),
        'bind_reload_command' => env('DNS_BIND_RELOAD_COMMAND', ''),
        'soa_mname' => env('DNS_SOA_MNAME', ''),
        'soa_rname' => env('DNS_SOA_RNAME', ''),
        'default_ttl' => max(60, (int) env('DNS_DEFAULT_TTL', '3600')),
    ],
    'security' => [
        'form_requests_per_site_per_minute' => max(0, min(10000, (int) env('FORMS_REQUESTS_PER_SITE_PER_MINUTE', '60'))),
        'auth_rate_limit' => [
            'login_attempts' => max(1, (int) env('AUTH_LOGIN_RATE_LIMIT_ATTEMPTS', '6')),
            'login_window_seconds' => max(1, (int) env('AUTH_LOGIN_RATE_LIMIT_WINDOW_SECONDS', '900')),
            'login_lockout_seconds' => max(1, (int) env('AUTH_LOGIN_RATE_LIMIT_LOCKOUT_SECONDS', '900')),
            'register_attempts' => max(1, (int) env('AUTH_REGISTER_RATE_LIMIT_ATTEMPTS', '5')),
            'register_admission_attempts' => max(1, (int) env('AUTH_REGISTER_ADMISSION_ATTEMPTS', '12')),
            'register_window_seconds' => max(1, (int) env('AUTH_REGISTER_RATE_LIMIT_WINDOW_SECONDS', '3600')),
            'register_lockout_seconds' => max(1, (int) env('AUTH_REGISTER_RATE_LIMIT_LOCKOUT_SECONDS', '3600')),
        ],
    ],
    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY', ''),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET', ''),
        'sandbox_payment_method_configuration' => env('STRIPE_SANDBOX_PAYMENT_METHOD_CONFIGURATION', ''),
    ],
    'pixabay' => [
        'api_key' => env('PIXABAY_API_KEY', ''),
        'base_url' => env('PIXABAY_API_URL', 'https://pixabay.com/api/'),
        'default_per_page' => max(3, (int) env('PIXABAY_DEFAULT_PER_PAGE', '12')),
    ],
    'registrar' => [
        'provider' => env('REGISTRAR_PROVIDER', 'simulated'),
        'api_key' => env('REGISTRAR_API_KEY', ''),
        'api_secret' => env('REGISTRAR_API_SECRET', ''),
        'namesilo_endpoint' => env('REGISTRAR_NAMESILO_ENDPOINT', 'https://www.namesilo.com/api'),
    ],
    'mail' => [
        'host' => env('MAIL_HOST', 'mail.example.test'),
        // Independent, operator-reviewed binding. Never infer permission from mail app instructions.
        'webmail_service_id' => env('WEBMAIL_SERVICE_ID', ''),
        'webmail_service_ids' => env('WEBMAIL_SERVICE_IDS', ''),
        'webmail_imaps_host' => env('WEBMAIL_IMAPS_HOST', ''),
        'native_session_rotation_service' => (int) env('MAIL_NATIVE_SESSION_ROTATION_SERVICE_ID', '0'),
        'ip' => env('MAIL_IP', '203.0.113.25'),
        'imap_port' => (int) env('MAIL_IMAP_PORT', '993'),
        'pop_port' => (int) env('MAIL_POP_PORT', '995'),
        'smtp_port' => (int) env('MAIL_SMTP_PORT', '465'),
        'security' => env('MAIL_SECURITY', 'SSL/TLS'),
        'imap_security' => env('MAIL_IMAP_SECURITY', ''),
        'smtp_security' => env('MAIL_SMTP_SECURITY', ''),
        'pop_enabled' => env('MAIL_POP_ENABLED', '1') !== '0',
        'dkim_public_key' => env('MAIL_DKIM_PUBLIC_KEY', 'replace-with-public-key'),
        'from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@example.test'),
        'from_name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Unified Hosting Platform')),
    ],
    'forms_delivery' => [
        'outbound' => $outboundMail,
        'enabled' => env('FORMS_EMAIL_ENABLED', '0') === '1',
        'transport' => env('FORMS_EMAIL_TRANSPORT', 'log'),
        'from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@example.test'),
    ],
    'notifications' => [
        'outbound' => $outboundMail,
        'email_transport' => env('NOTIFICATION_EMAIL_TRANSPORT', 'log'),
        'recovery_key' => env('ACCOUNT_RECOVERY_KEY', ''),
        'mail_from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@example.test'),
        'mail_from_name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Unified Hosting Platform')),
        'operator_alert_email' => env('OPERATOR_ALERT_EMAIL', ''),
    ],
    'backup' => [
        'daily_enabled' => env('BACKUP_DAILY_ENABLED', '1') === '1',
        'offsite_enabled' => env('BACKUP_OFFSITE_ENABLED', '0') === '1',
        'offsite_require_readback' => env('BACKUP_OFFSITE_REQUIRE_READBACK', '0') === '1',
        'offsite_encryption_key' => env('BACKUP_OFFSITE_ENCRYPTION_KEY', ''),
        'sftp_host' => env('BACKUP_OFFSITE_SFTP_HOST', ''),
        'sftp_port' => (int) env('BACKUP_OFFSITE_SFTP_PORT', '22'),
        'sftp_known_hosts' => env('BACKUP_OFFSITE_SFTP_KNOWN_HOSTS', ''),
        'sftp_user' => env('BACKUP_OFFSITE_SFTP_USER', ''),
        'sftp_password' => env('BACKUP_OFFSITE_SFTP_PASSWORD', ''),
        'sftp_remote_path' => env('BACKUP_OFFSITE_SFTP_REMOTE_PATH', '/unified-hosting-backups'),
    ],
    'db' => [
        'dsn' => env('DB_DSN', 'mysql:host=127.0.0.1;port=3306;dbname=unified_hosting;charset=utf8mb4'),
        'user' => env('DB_USER', 'root'),
        'pass' => env('DB_PASS', ''),
        'options' => [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ],
    ],
    'paths' => [
        'root' => $rootPath,
        'views' => $rootPath . '/views',
        'storage' => $rootPath . '/storage',
        'sites' => $rootPath . '/storage/sites',
        'mail' => $rootPath . '/storage/mail',
        'backups' => $rootPath . '/storage/backups',
        'imports' => $rootPath . '/storage/imports',
        'uploads' => $rootPath . '/public/uploads',
        'migrations' => $rootPath . '/migrations',
    ],
];
