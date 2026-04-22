<?php

declare(strict_types=1);

$rootPath = dirname(__DIR__);

return [
    'name' => env('APP_NAME', 'Unified Hosting Platform'),
    'env' => env('APP_ENV', 'local'),
    'url' => env('APP_URL', 'http://localhost:8000'),
    'billing' => [
        'invoice_due_days' => (int) env('BILLING_INVOICE_DUE_DAYS', '1'),
        'suspension_grace_days' => (int) env('BILLING_SUSPENSION_GRACE_DAYS', '7'),
    ],
    'ssl' => [
        'renewal_window_days' => (int) env('SSL_RENEWAL_WINDOW_DAYS', '30'),
    ],
    'dns' => [
        'nameservers' => array_values(array_filter(array_map(
            static fn (string $value): string => trim($value),
            explode(',', env('DNS_NAMESERVERS', 'ns1.example.test,ns2.example.test'))
        ))),
    ],
    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY', ''),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET', ''),
    ],
    'registrar' => [
        'provider' => env('REGISTRAR_PROVIDER', ''),
        'api_key' => env('REGISTRAR_API_KEY', ''),
        'api_secret' => env('REGISTRAR_API_SECRET', ''),
    ],
    'mail' => [
        'host' => env('MAIL_HOST', 'mail.example.test'),
        'ip' => env('MAIL_IP', '203.0.113.25'),
        'imap_port' => (int) env('MAIL_IMAP_PORT', '993'),
        'pop_port' => (int) env('MAIL_POP_PORT', '995'),
        'smtp_port' => (int) env('MAIL_SMTP_PORT', '465'),
        'security' => env('MAIL_SECURITY', 'SSL/TLS'),
        'dkim_public_key' => env('MAIL_DKIM_PUBLIC_KEY', 'replace-with-public-key'),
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
