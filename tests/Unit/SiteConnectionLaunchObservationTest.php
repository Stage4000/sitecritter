<?php

declare(strict_types=1);

use App\Services\SiteConnectionNotFound;
use App\Services\SiteConnectionUnavailable;
use Tests\Support\SiteConnectionFixture;

require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

return [
    'launch overview projects only current saved results with exact expiry and no new observation' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $service = $fixture->service();
            test_assert_same(null, $service->launchObservation(1, 10, 1));
            $fixture->prepare();
            $fixture->observer->mode('mismatch');
            $fixture->check();
            $count = (int)$fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn();
            $id = (int) $fixture->pdo->query("SELECT MAX(id) FROM site_connection_operations WHERE operation='check'")->fetchColumn();
            $expected = ['id'=>$id, 'domainId'=>(int) $fixture->pdo->query("SELECT id FROM domains WHERE service_id=10 AND is_primary=1")->fetchColumn(),
                'hostname'=>'example.com', 'completedAt'=>'2030-04-10T10:00:00Z', 'stale'=>false, 'dns'=>'passed', 'tls'=>'passed', 'content'=>'failed'];
            test_assert_same($expected, $fixture->service()->launchObservation(1, 10, 1));
            $fixture->advance(900);
            test_assert_same($expected, $fixture->service()->launchObservation(1, 10, 1));
            $fixture->advance(1);
            $expected['stale'] = true;
            test_assert_same($expected, $fixture->service()->launchObservation(1, 10, 1));
            test_assert_same($count, (int)$fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn());
            test_assert_same(1, $fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'launch overview flags a fresh observed HTTPS expiry at one day but not stale observations' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->prepare();
            $fixture->observer->mode('passed');
            $fixture->observer->result['tlsExpiresAt'] = '2030-04-11T10:00:01Z';
            $fixture->check();
            $before = $fixture->service()->launchObservation(1, 10, 1);
            test_assert_same('2030-04-11T10:00:01Z', $before['tlsExpiresAt']);
            test_assert_same(false, $before['tlsExpiryAttention']);
            $fixture->advance(1);
            test_assert_same(true, $fixture->service()->launchObservation(1, 10, 1)['tlsExpiryAttention']);
            $fixture->advance(900);
            $stale = $fixture->service()->launchObservation(1, 10, 1);
            test_assert_same(true, $stale['stale']);
            test_assert_same($before['tlsExpiresAt'], $stale['tlsExpiresAt']);
            test_assert_same(false, $stale['tlsExpiryAttention']);
            test_assert_same(1, $fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'launch overview stops promoting a fresh check exactly when its verification file expires' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->prepare();
            $fixture->advance(3540);
            $fixture->observer->mode('mismatch');
            $fixture->check();
            $fixture->advance(59);
            $before = $fixture->service()->launchObservation(1, 10, 1);
            test_assert_same(false, $before['stale']);
            test_assert_same(false, isset($before['verificationExpired']));
            $fixture->advance(1);
            $expired = $fixture->service()->launchObservation(1, 10, 1);
            test_assert_same(true, $expired['verificationExpired'] ?? null);
            test_assert_same(false, $expired['stale']);
            test_assert_same($before['id'], $expired['id']);
            test_assert_same('failed', $expired['content']);
            test_assert_same($before['completedAt'], $expired['completedAt']);
            test_assert_same(1, $fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'launch overview distinguishes an expired observed certificate from a new failure' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->prepare();
            $fixture->observer->mode('passed');
            $fixture->observer->result['tlsExpiresAt'] = '2030-04-10T10:01:00Z';
            $fixture->check();
            $fixture->advance(59);
            $before = $fixture->service()->launchObservation(1, 10, 1);
            test_assert_same(false, isset($before['observedCertificateExpired']));
            $fixture->advance(1);
            $expired = $fixture->service()->launchObservation(1, 10, 1);
            test_assert_same(true, $expired['observedCertificateExpired'] ?? null);
            test_assert_same('passed', $expired['tls']);
            test_assert_same(1, $fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'launch overview rejects foreign service and old domain, holds and replaced file' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->prepare();
            $fixture->check();
            $fixture->actor = 2;
            test_assert_throws(static fn () => $fixture->service()->launchObservation(2, 10, 2), SiteConnectionNotFound::class);
            $fixture->actor = 1;
            $fixture->pdo->exec("UPDATE services SET status='suspended' WHERE id=10");
            test_assert_same(null, $fixture->service()->launchObservation(1, 10, 1));
            $fixture->pdo->exec("UPDATE services SET status='active' WHERE id=10");
            $fixture->pdo->exec("UPDATE domains SET domain_name='example.net' WHERE service_id=10 AND is_primary=1");
            test_assert_same(null, $fixture->service()->launchObservation(1, 10, 1));
            $fixture->pdo->exec("UPDATE domains SET domain_name='example.com' WHERE service_id=10 AND is_primary=1");
            $fixture->pdo->exec("UPDATE site_connection_heads SET challenge_id='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', challenge_version=challenge_version+1 WHERE service_id=10");
            test_assert_same(null, $fixture->service()->launchObservation(1, 10, 1));
        } finally { $fixture->close(); }
    },
    'an impossible connection completion cannot become current or shareable passing evidence' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->prepare();
            $fixture->observer->mode('passed');
            $fixture->check();
            $old = $fixture->workspace()['latest']['id'];
            $fixture->advance(61);
            $fixture->check();
            $id = $fixture->workspace()['latest']['id'];
            test_assert_same($id, $fixture->service()->launchObservation(1, 10, 1)['id']);
            test_assert_same('https://example.com/', $fixture->workspace()['openAddress']);
            $count = (int)$fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn();
            $alter = $fixture->pdo->prepare('UPDATE site_connection_operations SET completed_at=? WHERE id=?');
            foreach (['2030-04-10 10:01:00', '2030-04-10 10:01:02'] as $invalid) {
                $alter->execute([$invalid,$id]);
                test_assert_same(null, $fixture->service()->launchObservation(1, 10, 1));
                $workspace = $fixture->workspace();
                test_assert_same(null, $workspace['openAddress']);
                test_assert_same(null, $workspace['comparison']);
                test_assert_same($id, $workspace['history'][0]['id']);
                test_assert_same('uncertain', $workspace['history'][0]['state']);
                test_assert_same(null, $workspace['history'][0]['completedAt']);
                test_assert_same('passed', $fixture->service()->savedObservation(1, 10, 1, $old)['state']);
                test_assert_throws(static fn () => $fixture->service()->savedObservation(1, 10, 1, $id), SiteConnectionUnavailable::class);
                test_assert_throws(static fn () => $fixture->service()->selectedComparison(1, 10, 1, $id, $old), SiteConnectionNotFound::class);
            }
            test_assert_same($count, (int)$fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn());
            test_assert_same(2, $fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'launch overview does not show older success during an unsettled check and withholds bad data' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->prepare();
            $fixture->check();
            $fixture->advance(61);
            $fixture->observer->callback = static function () use ($fixture): void {
                test_assert_same(null, $fixture->service()->launchObservation(1, 10, 1));
            };
            $fixture->check();
            $fixture->pdo->exec("UPDATE site_connection_operations SET completed_at='2030-04-11 10:00:00' WHERE id=(SELECT MAX(id) FROM site_connection_operations)");
            test_assert_same(null, $fixture->service()->launchObservation(1, 10, 1));
            $fixture->pdo->exec("UPDATE site_connection_operations SET completed_at='2030-04-10 10:01:01', observation_json='not-json' WHERE id=(SELECT MAX(id) FROM site_connection_operations)");
            test_assert_throws(static fn () => $fixture->service()->launchObservation(1, 10, 1), SiteConnectionUnavailable::class);
        } finally { $fixture->close(); }
    },
];
