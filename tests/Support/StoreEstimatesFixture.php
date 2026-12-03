<?php

declare(strict_types=1);

require_once __DIR__ . '/StoreProductsFixture.php';

/** Production routes and services on a disposable, FK-enforcing SQLite database. */
function with_store_estimates_fixture(callable $test): void
{
    with_store_products_fixture(static function (callable $send, PDO $db, object $fixture, App\Application $app, App\Services\AuthService $auth) use ($test): void {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/080_store_estimate_workspaces.sql');
        test_assert_true(is_string($sql));
        $sql = str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'BIGINT UNSIGNED', ' ENGINE=InnoDB'], ['INTEGER PRIMARY KEY', 'INTEGER', ''], $sql);
        $sql = preg_replace('/UNIQUE KEY [a-z_]+ /', 'UNIQUE ', $sql);
        $sql = preg_replace('/^\s*INDEX [a-z_]+ \([^\n]+\),\n/m', '', (string) $sql);
        $db->exec((string) $sql);
        $test($send, $db, $fixture, $app, $auth);
    });
}

/** @return array<string,string> */
function estimate_create_fields(array $overrides = []): array
{
    return $overrides + ['_csrf' => 'store-fixture-token', 'operation_key' => hash('sha256', 'create-estimate'), 'title' => 'Office kit', 'notes' => 'Private plan'];
}

/** @return array<string,list<array<mixed>>> */
function estimate_database_state(PDO $db): array
{
    $state = [];
    foreach (['website_store_estimates', 'website_store_estimate_lines', 'website_store_estimate_copies',
        'website_store_estimate_copy_lines', 'website_store_estimate_operations', 'website_store_products',
        'website_store_variants', 'website_store_checkout_drafts', 'audit_logs', 'jobs'] as $table) {
        $state[$table] = $db->query('SELECT * FROM ' . $table . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $state;
}
