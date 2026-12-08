<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

/** Real owner routes on disposable SQL; the typed observer is entirely synthetic. */
function screenshot_site_connection_screens(): array
{
    $fixture = new Tests\Support\SiteConnectionFixture();
    $path = '/services/10/connection';
    $screen = static function (int $expected = 200) use ($fixture, $path): string {
        [$status, , $body] = $fixture->dispatch('GET', $path);
        if ($status !== $expected || strlen($body) < 100) {
            throw new RuntimeException('The synthetic connection screen did not render its expected response.');
        }
        return $body;
    };
    $action = static function (string $action, int $expected = 303) use ($fixture, $path): void {
        $workspace = $fixture->workspace();
        $body = ['_csrf' => csrf_token(), 'action' => $action,
            'expected_revision' => (string) $workspace['revision'], 'target_binding' => $workspace['targetBinding'],
            'request_key' => bin2hex(random_bytes(16))];
        if ($action === 'check') { $body['challenge_id'] = $workspace['challenge']['id']; }
        [$status] = $fixture->dispatch('POST', $path, $body);
        if ($status !== $expected) { throw new RuntimeException('The synthetic connection action was not confirmed.'); }
    };
    $state = static fn (string $html, string $view = 'customer/site-connection'): array =>
        ['html' => $html, 'view' => $view, 'role' => 'customer'];
    try {
        $initial = $screen();
        $action('prepare');
        $prepared = $screen();
        $action('check');
        $completed = $screen();
        $fixture->advance(61);
        if (!$fixture->observer instanceof Tests\Support\SiteConnectionFixtureObserver) {
            throw new RuntimeException('Connection screenshot fixtures require the synthetic observer.');
        }
        $fixture->observer->mode('mismatch');
        $action('check');
        $fixture->advance(901);
        $stale = $screen();
        $recordId = (int) $fixture->pdo->query("SELECT MAX(id) FROM site_connection_operations WHERE operation='check'")->fetchColumn();
        [$recordStatus, , $record] = $fixture->dispatch('GET', $path, [], ['review_check' => (string) $recordId]);
        if ($recordStatus !== 200 || !str_contains($record, 'Saved connection check #' . $recordId)) {
            throw new RuntimeException('The saved connection record did not render its exact private view.');
        }
        $fixture->pdo->commitFault = 'after';
        // action() reads the current workspace once before the check's start transaction.
        $fixture->pdo->commitFaultAt = $fixture->pdo->commitCalls + 2;
        $action('check', 503);
        $fixture->advance(21);
        $uncertain = $screen();
        $fixture->pdo->exec('UPDATE services SET parent_hold_service_id=10 WHERE id=10');
        $held = $screen();
        $fixture->pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=10');
        $fixture->pdo->exec('UPDATE domains SET is_primary=0 WHERE service_id=10');
        $missing = $screen();
        $fixture->actor = null;
        $unavailable = $screen(403);
        return ['routes' => ['/services/{id}/connection' => $state($initial)], 'states' => [
            'prepared' => $state($prepared), 'completed' => $state($completed), 'stale-failure' => $state($stale),
            'uncertain' => $state($uncertain), 'held' => $state($held), 'missing-domain' => $state($missing),
            'unavailable' => $state($unavailable, 'customer/site-connection-unavailable'),
            'saved-record' => $state($record, 'customer/site-connection-record'),
        ]];
    } finally { $fixture->close(); }
}
