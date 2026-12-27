<?php
declare(strict_types=1);

use Tests\Support\SiteConnectionFixture;

require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

$phoneSite = static function (): SiteConnectionFixture {
    $site = new SiteConnectionFixture();
    $site->pdo->exec("
        ALTER TABLE domains ADD COLUMN delegation_error TEXT;
        UPDATE domains SET status='ssl_active' WHERE id=30;
        ALTER TABLE websites ADD COLUMN builder_enrolled INTEGER;
        ALTER TABLE websites ADD COLUMN publish_status TEXT;
        ALTER TABLE certificates ADD COLUMN domain_id INTEGER;
        ALTER TABLE certificates ADD COLUMN provider TEXT;
        ALTER TABLE certificates ADD COLUMN common_name TEXT;
        ALTER TABLE certificates ADD COLUMN last_error TEXT;
        ALTER TABLE certificates ADD COLUMN issued_at TEXT;
        ALTER TABLE certificates ADD COLUMN expires_at TEXT;
        UPDATE certificates SET domain_id=30, provider='acme-dns01-certbot', common_name='example.com',
          status='active', issued_at='2030-04-09 10:00:00', expires_at='2030-05-09 10:00:00' WHERE id=1
    ");
    return $site;
};
$readPhone = static fn (SiteConnectionFixture $site, array $query = ['phone' => '1'], string $accept = 'application/json'): array =>
    $site->dispatch('GET', '/services/10/connection', [], $query, ['HTTP_ACCEPT' => $accept]);

return [
    'Phone check returns only the canonical destination and binding without visiting the site or writing records' =>
    static function () use ($phoneSite, $readPhone): void {
        $site = $phoneSite();
        try {
            $tables = ['services', 'domains', 'certificates', 'jobs', 'site_connection_heads', 'site_connection_operations', 'audit_logs'];
            $before = array_map($site->rows(...), $tables);
            [$status, $headers, $body] = $readPhone($site);
            test_assert_same(200, $status);
            test_assert_same('application/json; charset=utf-8', $headers['Content-Type']);
            test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_same('nosniff', $headers['X-Content-Type-Options']);
            $expected = ['serviceId' => 10, 'websiteId' => null, 'domainId' => 30, 'address' => 'https://example.com/'];
            test_assert_same($expected, json_decode($body, true, 8, JSON_THROW_ON_ERROR));
            $site->pdo->exec("INSERT INTO websites VALUES(50,10,'Private name',1,'draft')");
            test_assert_same(409, $readPhone($site)[0]);
            $site->pdo->exec("UPDATE websites SET publish_status='published'");
            $expected['websiteId'] = 50;
            test_assert_same($expected, json_decode($readPhone($site)[2], true, 8, JSON_THROW_ON_ERROR));
            test_assert_same($before, array_map($site->rows(...), $tables));
            test_assert_same(0, $site->observer->calls);
        } finally { $site->close(); }
    },

    'Phone check rejects other identities, invalid requests, holds and ambiguous destinations' =>
    static function () use ($phoneSite, $readPhone): void {
        $site = $phoneSite();
        try {
            foreach ([null, 2, 3, 4, 5] as $actor) {
                $site->actor = $actor;
                [$status, , $body] = $readPhone($site);
                test_assert_true(in_array($status, [403, 404], true));
                test_assert_same('{}', $body);
            }
            $site->actor = 1;
            foreach (['admin_customer_preview', 'customer_support_session'] as $key) {
                $_SESSION[$key] = true;
                [$status, , $body] = $readPhone($site);
                test_assert_same(403, $status);
                // Support sessions may be stopped by the router before reaching the controller.
                test_assert_true(!str_contains($body, 'example.com'));
                unset($_SESSION[$key]);
            }
            foreach ([['phone' => ['1']], ['phone' => '0'], ['phone' => '1', 'address' => 'https://example.net/'],
                ['phone' => '1', 'summary' => '1']] as $query) {
                test_assert_same(422, $readPhone($site, $query)[0]);
            }
            test_assert_same(422, $readPhone($site, ['phone' => '1'], 'text/html')[0]);
            test_assert_same(0, $site->observer->calls);
        } finally { $site->close(); }

        foreach ([
            "UPDATE services SET status='suspended'",
            "UPDATE services SET suspension_reason='billing'",
            'UPDATE services SET parent_hold_service_id=11',
            'UPDATE domains SET customer_id=2 WHERE id=30',
            'UPDATE domains SET is_primary=0 WHERE id=30',
            'UPDATE domains SET service_id=10 WHERE id=31',
            "UPDATE domains SET domain_name='bad.example.net/path'",
            "UPDATE domains SET delegation_error='PRIVATE_SAVED_ERROR'",
            "UPDATE domains SET status='pending_dns'",
            "UPDATE certificates SET common_name='example.net'",
            "UPDATE certificates SET provider='internal-simulated'",
            'UPDATE certificates SET service_id=12',
            'UPDATE certificates SET domain_id=31',
            "UPDATE certificates SET expires_at='2030-04-10 10:00:00'",
            "UPDATE certificates SET issued_at='2030-04-10 10:01:00'",
            "UPDATE certificates SET last_error='PRIVATE_SAVED_ERROR'",
            "INSERT INTO certificates(id,service_id,domain_id,status) VALUES(2,10,30,'revoked')",
            "INSERT INTO websites VALUES(50,10,'First',1,'published'),(51,10,'Second',1,'published')",
        ] as $change) {
            $site = $phoneSite();
            try {
                $site->pdo->exec($change);
                [$status, , $body] = $readPhone($site);
                test_assert_same(409, $status, $change);
                test_assert_same('{}', $body);
                test_assert_same(0, $site->observer->calls);
            } finally { $site->close(); }
        }
    },

    'Phone check considers the latest matching check even while it is in flight or unreadable' =>
    static function () use ($phoneSite, $readPhone): void {
        $site = $phoneSite();
        try {
            $site->prepare();
            $site->observer->result['tlsExpiresAt'] = '2030-04-10T10:01:00Z';
            $site->check();
            test_assert_same(200, $readPhone($site)[0]);
            $site->advance(61);
            test_assert_same(409, $readPhone($site)[0]);
            $during = null;
            $site->observer->callback = static function () use (&$during, $site, $readPhone): void {
                $during = $readPhone($site)[0];
            };
            $site->observer->result = [
                'dns' => ['state' => 'failed', 'reason' => 'no_addresses'],
                'tls' => ['state' => 'not_checked', 'reason' => 'dns_not_passed'],
                'content' => ['state' => 'not_checked', 'reason' => 'dns_not_passed'],
                'addressCount' => 0, 'httpStatus' => null,
            ];
            $site->check();
            test_assert_same(409, $during);
            test_assert_same(409, $readPhone($site)[0]);
            $site->pdo->exec("UPDATE site_connection_operations SET observation_json='broken' WHERE operation='check'");
            [$status, , $body] = $readPhone($site);
            test_assert_same(503, $status);
            test_assert_same('{}', $body);
            test_assert_same(2, $site->observer->calls);
        } finally { $site->close(); }
    },
];
