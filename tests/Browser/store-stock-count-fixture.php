<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/StoreStockCountFixture.php';

$seedOptions = $argv[1] ?? '3';
if (!in_array($seedOptions, ['0', '3'], true)) { throw new InvalidArgumentException('Invalid synthetic option count.'); }
with_store_stock_count_fixture(static function (callable $send, StoreStockCountFixturePdo $database, object $fixture, App\Application $app, object $auth) use ($seedOptions): void {
    stock_count_seed($database, (int)$seedOptions);
    $snapshot = static function () use ($database): array {
        return ['variants' => $database->query('SELECT id, website_id, product_id, revision, name, sku, stock_quantity, available FROM website_store_variants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'products' => $database->query('SELECT id, website_id, revision, name, sku, description, price_usd, available FROM website_store_products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            'stockAudits' => $database->query("SELECT entity_id, context_json FROM audit_logs WHERE action='store.variant_draft_saved' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
            'audits' => (int) $database->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(),
            'operations' => (int) $database->query('SELECT COUNT(*) FROM website_store_stock_count_operations')->fetchColumn(),
            'checkoutDrafts' => (int) $database->query('SELECT COUNT(*) FROM website_store_checkout_drafts')->fetchColumn(),
            'jobs' => (int) $database->query('SELECT COUNT(*) FROM jobs')->fetchColumn(),
            'publication' => $database->query('SELECT id,publish_status,published_at FROM websites ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)];
    };
    echo json_encode(['ready' => true], JSON_THROW_ON_ERROR) . "\n"; flush();
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
        if (($input['control'] ?? '') === 'drift') {
            $id = $input['id'] ?? null; $quantity = $input['quantity'] ?? null;
            if (!is_int($id) || $id < 1 || $id > 3 || !is_int($quantity) || $quantity < 0 || $quantity > 2147483647) { throw new InvalidArgumentException('Invalid synthetic stock drift.'); }
            $change = $database->prepare('UPDATE website_store_variants SET stock_quantity=?,revision=revision+1 WHERE id=? AND website_id=20 AND product_id=1');
            $change->execute([$quantity, $id]);
        } elseif (($input['control'] ?? '') === 'invalidate-latest-receipt') {
            $request = $database->prepare('UPDATE website_store_stock_count_operations SET result_hash=?
                WHERE id=(SELECT MAX(id) FROM website_store_stock_count_operations WHERE website_id=20 AND product_id=1)');
            $request->execute([str_repeat('0', 64)]);
        } elseif (isset($input['control'])) { throw new InvalidArgumentException('Unknown synthetic fixture control.'); }
        $url = $input['path'] ?? '/services/10/store/products/1/stock-count';
        $method = $input['method'] ?? 'GET';
        if (isset($input['commitFault'])) {
            if ($method !== 'POST' || !str_ends_with((string) parse_url($url, PHP_URL_PATH), '/stock-count/apply')
                || !in_array($input['commitFault'], ['before', 'after'], true)) { throw new InvalidArgumentException('Commit fault requires explicit synthetic count apply.'); }
            $database->commitFault = $input['commitFault'];
        }
        $fields = $input['form'] ?? [];
        if (isset($input['formEncoded'])) { parse_str($input['formEncoded'], $fields); }
        $customer = array_key_exists('customer', $input) ? $input['customer'] : 1;
        $_SERVER['REQUEST_URI'] = $url; // Match the native request context used by the shared layout.
        $response = $send($method, $url, $fields, $customer, $input['roles'] ?? ['customer'], $input['server'] ?? []);
        $response['bodyBase64'] = base64_encode($response['body']); unset($response['body']);
        $response['state'] = $snapshot();
        echo json_encode($response, JSON_THROW_ON_ERROR) . "\n"; flush();
    }
});
