<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

use App\Services\SiteConnectionObservation;
use App\Services\SiteConnectionObserver;
use Tests\Support\SiteConnectionFixture;

/** Explicit typed synthetic outcomes; this fixture never constructs the production network observer. */
final class SiteConnectionBrowserObserver implements SiteConnectionObserver
{
    public string $mode = 'passed';
    public int $calls = 0;

    public function observe(string $hostname, string $challengeId, string $expectedBytes): array
    {
        ++$this->calls;
        if ($this->mode === 'unavailable') { return SiteConnectionObservation::unavailable(); }
        $content = match ($this->mode) {
            'mismatch' => ['state' => 'failed', 'reason' => 'challenge_mismatch'],
            'redirect', 'missing', 'denied', 'server_error' => ['state' => 'failed', 'reason' => 'http_status'],
            default => ['state' => 'passed', 'reason' => 'matched'],
        };
        return SiteConnectionObservation::validate([
            'dns' => ['state' => 'passed', 'reason' => 'public_addresses'],
            'tls' => ['state' => 'passed', 'reason' => 'verified'], 'content' => $content,
            'addressCount' => 1, 'httpStatus' => match ($this->mode) { 'redirect' => 302, 'missing' => 404, 'denied' => 403, 'server_error' => 503, default => 200 },
        ] + match ($this->mode) {
            'passed' => ['tlsExpiresAt'=>'2031-01-01T12:34:56Z'],
            'passed-renewed' => ['tlsExpiresAt'=>'2031-02-01T12:34:56Z'],
            default => [],
        });
    }
}

$fixture = new SiteConnectionFixture();
$observer = new SiteConnectionBrowserObserver();
$fixture->observer = $observer;
try {
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $value = match ($input['op']) {
            'route' => (static function () use ($fixture, $input): array {
                [$status, $headers, $body] = $fixture->dispatch($input['method'] ?? 'GET', $input['path'], $input['form'] ?? [], $input['query'] ?? []);
                return ['status' => $status, 'headers' => (object) $headers, 'body' => $body];
            })(),
            'state' => ['calls' => $observer->calls],
            'writes' => (int) $fixture->pdo->query('SELECT total_changes()')->fetchColumn(),
            'advance' => (static function () use ($fixture, $input): bool { $fixture->now = $fixture->now->modify('+' . (int) $input['seconds'] . ' seconds'); return true; })(),
            'observer' => (static function () use ($observer, $input): bool {
                if (!in_array($input['mode'], ['passed', 'passed-renewed', 'mismatch', 'unavailable', 'redirect', 'missing', 'denied', 'server_error'], true)) { throw new RuntimeException('Unknown synthetic observation.'); }
                $observer->mode = $input['mode']; return true;
            })(),
            'fault' => (static function () use ($fixture, $input): bool {
                if ($input['mode'] !== 'commit_after' || !property_exists($fixture->pdo, 'commitFault')) { throw new RuntimeException('Unknown fixture fault.'); }
                $fixture->pdo->commitFault = 'after'; return true;
            })(),
            'target' => (static function () use ($fixture, $input): bool { $q = $fixture->pdo->prepare('UPDATE domains SET domain_name=? WHERE service_id=10 AND is_primary=1'); $q->execute([$input['hostname']]); return true; })(),
            'hold' => (static function () use ($fixture, $input): bool { $fixture->pdo->exec('UPDATE services SET parent_hold_service_id=' . ($input['enabled'] ? '10' : 'NULL') . ' WHERE id=10'); return true; })(),
            'skew-completion' => (static function () use ($fixture): int {
                $id = (int)$fixture->pdo->query("SELECT MAX(id) FROM site_connection_operations WHERE operation='check'")->fetchColumn();
                $q = $fixture->pdo->prepare('UPDATE site_connection_operations SET completed_at=? WHERE id=?');
                $q->execute([$fixture->now->modify('-1 second')->format('Y-m-d H:i:s'), $id]);
                return $id;
            })(),
            'remove-domain' => (static function () use ($fixture): bool { $fixture->pdo->exec('UPDATE domains SET is_primary=0 WHERE service_id=10'); return true; })(),
            default => throw new RuntimeException('Unknown fixture operation.'),
        };
        echo json_encode(['value' => $value], JSON_THROW_ON_ERROR), "\n";
        flush();
    }
} finally { $fixture->close(); }
