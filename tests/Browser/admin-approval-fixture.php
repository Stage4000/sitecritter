<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/AdminAccountLookupFixture.php';

// One private record for the whole native form journey, including redirects.
$fixture = admin_record_fixture();
$pdo = $fixture->pdo;
$snapshot = static function () use ($pdo): array {
    return array_map(static fn(string $name): array => $pdo->query("SELECT * FROM $name ORDER BY id")->fetchAll(),
        ['orders', 'services', 'invoices']);
};
$before = $snapshot();
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
    if ($input === 'restore') {
        $pdo->exec('ALTER TABLE customers ADD COLUMN raw_hosting_approval_revision INTEGER NOT NULL DEFAULT 0;
            CREATE TABLE customer_raw_hosting_access(customer_id INTEGER PRIMARY KEY, approved_by INTEGER, approved_at TEXT)');
        echo "{\"restored\":true}\n";
        continue;
    }
    if ($input === 'verify') {
        echo json_encode([
            'unchanged' => $snapshot() === $before,
            'grants' => (int) $pdo->query('SELECT COUNT(*) FROM customer_raw_hosting_access')->fetchColumn(),
            'revisions' => $pdo->query('SELECT id, raw_hosting_approval_revision FROM customers
                WHERE raw_hosting_approval_revision <> 0')->fetchAll(PDO::FETCH_NUM),
            'audit' => $pdo->query("SELECT actor_user_id, action, entity_id FROM audit_logs
                WHERE entity_type = 'customer' ORDER BY id")->fetchAll(PDO::FETCH_NUM),
        ], JSON_THROW_ON_ERROR), "\n";
        continue;
    }
    if (!in_array($input['method'] . ' ' . $input['path'], [
        'GET /admin/customers/1', 'POST /admin/customers/1/raw-hosting-access',
    ], true)) {
        throw new RuntimeException('Unexpected approval route.');
    }
    parse_str($input['body'], $body);
    parse_str($input['query'], $query);
    [$status, $headers, $body] = $fixture->dispatch($input['method'], $input['path'], $body, $query);
    echo json_encode(compact('status', 'headers', 'body'), JSON_THROW_ON_ERROR), "\n";
}
$fixture->close();
