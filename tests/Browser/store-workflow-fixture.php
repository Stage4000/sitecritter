<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/StoreProductsFixture.php';

with_store_products_fixture(static function (callable $send, PDO $db, object $fixture, App\Application $app, App\Services\AuthService $auth): void {
    // Empty read-only dashboard dependencies; no provider or financial operation.
    $db->exec('ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
        ALTER TABLE domains ADD COLUMN customer_id INTEGER;
        ALTER TABLE domains ADD COLUMN is_primary INTEGER;
        ALTER TABLE domains ADD COLUMN status TEXT;
        ALTER TABLE domains ADD COLUMN delegation_error TEXT;
        ALTER TABLE certificates ADD COLUMN status TEXT;
        ALTER TABLE certificates ADD COLUMN common_name TEXT;
        ALTER TABLE certificates ADD COLUMN provider TEXT;
        ALTER TABLE certificates ADD COLUMN issued_at TEXT;
        ALTER TABLE certificates ADD COLUMN expires_at TEXT;
        ALTER TABLE certificates ADD COLUMN last_error TEXT;
        CREATE TABLE invoices (id INTEGER PRIMARY KEY, order_id INTEGER, customer_id INTEGER);
        CREATE TABLE payments (invoice_id INTEGER NOT NULL);
        CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, order_type TEXT, status TEXT, paid_at TEXT);
        CREATE TABLE order_items (order_id INTEGER, service_id INTEGER);
        CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, service_id INTEGER, customer_id INTEGER, last_invoice_id INTEGER);
        CREATE TABLE notifications (id INTEGER PRIMARY KEY, customer_id INTEGER, status TEXT NOT NULL DEFAULT "queued");');
    $state = static function () use ($db, $fixture): array {
        $result = [];
        foreach (['website_store_products', 'website_store_variants', 'website_store_settings', 'website_store_checkout_drafts'] as $table) {
            $result[$table] = $db->query('SELECT * FROM ' . $table . ' ORDER BY website_id')->fetchAll(PDO::FETCH_ASSOC);
        }
        $result['audits'] = (int) $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
        $result['settingsAudits'] = (int) $db->query("SELECT COUNT(*) FROM audit_logs WHERE action='store.stock_threshold_saved'")->fetchColumn();
        $result['jobs'] = (int) $db->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
        $result['published'] = scandir($fixture->root . '/published');
        return $result;
    };
    echo "{\"ready\":true}\n"; flush();
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
        if ($input['largeRevision'] ?? false) {
            $app->storeProducts()->saveStockThreshold(1,10,0,'5',1);
            $db->exec('UPDATE website_store_settings SET revision=9007199254740993 WHERE website_id=20');
        }
        $auth->actorId = $input['actor'] ?? null;
        if (array_key_exists('theme', $input)) {
            $db->prepare('UPDATE websites SET theme_json=? WHERE service_id=?')->execute([
                $input['theme'], ($input['themeService'] ?? 10) === 11 ? 11 : 10]);
        }
        if (($input['previewStorage'] ?? true) === false) {
            $db->exec('ALTER TABLE website_store_variants RENAME TO held_preview_options');
        }
        if (isset($input['actorChange'])) {
            $sql = match ($input['actorChange']) {
                'inactive' => 'UPDATE users SET is_active=0 WHERE id=1',
                'role' => 'DELETE FROM user_roles WHERE user_id=1',
                'admin' => 'INSERT INTO user_roles VALUES (1,2)',
                'customer' => 'UPDATE users SET customer_id=2 WHERE id=1',
                'reset' => 'UPDATE users SET is_active=1,customer_id=1 WHERE id=1; DELETE FROM user_roles WHERE user_id=1; INSERT INTO user_roles VALUES(1,1)',
                default => throw new RuntimeException('Unknown fixture actor change.'),
            };
            $db->exec($sql);
        }
        if (($input['quoteStorage'] ?? true) === false) {
            $db->exec('ALTER TABLE website_store_checkout_drafts RENAME TO held_quote_preview');
        }
        if ($input['failAudit'] ?? false) { $db->exec("CREATE TRIGGER fail_settings_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'private-settings-fixture-fault'); END"); }
        if (($input['historyStorage'] ?? true) === false) $db->exec('ALTER TABLE audit_logs RENAME TO held_history_audits');
        try {
            $response = $send($input['method'] ?? 'GET', $input['path'], $input['form'] ?? [],
                ($input['signedOut'] ?? false) ? null : ($input['customer'] ?? 1), $input['roles'] ?? ['customer'], $input['server'] ?? []);
        } finally {
            if (($input['historyStorage'] ?? true) === false) $db->exec('ALTER TABLE held_history_audits RENAME TO audit_logs');
            if ($input['failAudit'] ?? false) { $db->exec('DROP TRIGGER fail_settings_audit'); }
        }
        if (($input['previewStorage'] ?? true) === false) {
            $db->exec('ALTER TABLE held_preview_options RENAME TO website_store_variants');
        }
        if (($input['quoteStorage'] ?? true) === false) {
            $db->exec('ALTER TABLE held_quote_preview RENAME TO website_store_checkout_drafts');
        }
        $response['state'] = $state();
        echo json_encode($response, JSON_THROW_ON_ERROR) . "\n"; flush();
    }
});
