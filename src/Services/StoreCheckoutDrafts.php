<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;

/**
 * @phpstan-type EstimateSource array{product_name:string,product_revision:int,variant_name:?string,variant_revision:?int,sku:string,price:string,product_available:bool,variant_available:bool,stock_quantity:?int,has_variants:bool}
 * @psalm-type EstimateSource array{product_name:string,product_revision:int,variant_name:?string,variant_revision:?int,sku:string,price:string,product_available:bool,variant_available:bool,stock_quantity:?int,has_variants:bool}
 */
final class StoreCheckoutDrafts
{
    private const PAGE_SIZE = 25;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<mixed> */
    public function workspace(int $customerId, int $serviceId, ?int $draftId = null, ?int $before = null, string $search = '', ?int $after = null, ?int $relatedDraftId = null, ?string $fromDate = null, ?string $throughDate = null): array
    {
        $catalog = $this->app->storeProducts()->workspace($customerId, $serviceId);
        $scope = ['website' => (int) $catalog['website']['id'], 'customer' => $customerId, 'service' => $serviceId];
        $currentTargets = $draftId === null ? '' : ',
            CASE WHEN EXISTS (SELECT 1 FROM website_store_products current_product
                WHERE current_product.id=q.product_id AND current_product.website_id=q.website_id)
                THEN q.product_id ELSE NULL END AS current_product_id,
            CASE WHEN EXISTS (SELECT 1 FROM website_store_variants current_variant
                INNER JOIN website_store_products current_parent ON current_parent.id=current_variant.product_id
                    AND current_parent.website_id=current_variant.website_id
                WHERE current_variant.id=q.variant_id AND current_variant.product_id=q.product_id
                    AND current_variant.website_id=q.website_id)
                THEN q.variant_id ELSE NULL END AS current_variant_id';
        $sql = 'SELECT q.id, q.product_id, q.variant_id, q.product_name, q.variant_name, q.sku, q.quantity, q.currency, q.unit_price_minor, q.subtotal_minor, q.created_at' . $currentTargets . '
            FROM website_store_checkout_drafts q
            INNER JOIN websites w ON w.id = q.website_id
            INNER JOIN services s ON s.id = w.service_id AND s.customer_id = q.customer_id
            INNER JOIN plans p ON p.id = s.plan_id
            WHERE q.website_id = :website AND q.customer_id = :customer AND s.id = :service
                AND s.service_type = \'website_hosting\' AND p.builder_enabled = 1 AND w.builder_enrolled = 1';
        if ($draftId !== null) {
            $draft = $this->rows($sql . ' AND q.id = :draft', $scope + ['draft' => $draftId])[0] ?? null;
            if ($draft === null) {
                throw new DomainException('Saved quote unavailable.');
            }
            return $catalog + ['draft' => $draft, 'previewAccent' => $this->app->storeProducts()->previewAccent($customerId, $serviceId)];
        }
        $relatedQuote = null;
        if ($relatedDraftId !== null) {
            $relatedQuote = $this->rows($sql . ' AND q.id = :related_draft', $scope + ['related_draft' => $relatedDraftId])[0] ?? null;
            if ($relatedQuote === null) { throw new DomainException('Saved quote unavailable.'); }
            $sql .= ' AND q.product_id = :related_product';
            $scope['related_product'] = (int) $relatedQuote['product_id'];
            if ($relatedQuote['variant_id'] === null) {
                $sql .= ' AND q.variant_id IS NULL';
            } else {
                $sql .= ' AND q.variant_id = :related_variant';
                $scope['related_variant'] = (int) $relatedQuote['variant_id'];
            }
        }
        if ($search !== '') {
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (q.product_name LIKE :search_product ESCAPE '!' OR q.variant_name LIKE :search_variant ESCAPE '!'
                OR q.sku LIKE :search_sku ESCAPE '!'";
            $reference = preg_match('/\A#([1-9][0-9]*)\z/D', $search, $referenceMatch) === 1
                ? filter_var($referenceMatch[1], FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
            if ($reference !== false) {
                $sql .= ' OR q.id = :search_reference';
                $scope['search_reference'] = (int) $reference;
            }
            $sql .= ')';
            $scope += ['search_product' => $pattern, 'search_variant' => $pattern, 'search_sku' => $pattern];
        }
        if ($fromDate !== null) {
            $sql .= ' AND q.created_at >= :saved_from';
            $scope['saved_from'] = $fromDate . ' 00:00:00';
        }
        if ($throughDate !== null) {
            // Saved timestamps use the schema's whole-second DATETIME precision.
            $sql .= ' AND q.created_at <= :saved_through';
            $scope['saved_through'] = $throughDate . ' 23:59:59';
        }
        if ($before !== null && $after !== null) {
            throw new DomainException('Choose one quote page direction.');
        }
        $filteredSql = $sql;
        $filteredScope = $scope;
        // Reuse the exact ownership and literal-search predicate, before applying the page cursor.
        $resultTotal = (int) ($this->rows('SELECT COUNT(*) AS total FROM (' . $sql . ') quote_results', $scope)[0]['total'] ?? 0);
        if ($before !== null) {
            $sql .= ' AND q.id < :before';
            $scope['before'] = $before;
        } elseif ($after !== null) {
            $sql .= ' AND q.id > :after';
            $scope['after'] = $after;
        }
        $ascending = $after !== null;
        $drafts = $this->rows($sql . ' ORDER BY q.id ' . ($ascending ? 'ASC' : 'DESC') . ' LIMIT ' . (self::PAGE_SIZE + 1), $scope);
        $hasMore = count($drafts) > self::PAGE_SIZE;
        if ($hasMore) { array_pop($drafts); }
        if ($ascending) { $drafts = array_reverse($drafts); }
        $next = null;
        $newer = null;
        if ($drafts !== []) {
            $newestId = (int) $drafts[0]['id'];
            $oldestId = (int) $drafts[count($drafts) - 1]['id'];
            if ($ascending) {
                $newer = $hasMore ? $newestId : null;
            } else {
                $next = $hasMore ? $oldestId : null;
            }
            if ($before !== null || $after !== null) {
                // Confirm the opposite page in the same scope, including arbitrary or stale cursor hints.
                $opposite = $this->rows($filteredSql . ' AND q.id ' . ($ascending ? '<' : '>') . ' :opposite LIMIT 1',
                    $filteredScope + ['opposite' => $ascending ? $oldestId : $newestId]);
                if ($opposite !== []) {
                    if ($ascending) { $next = $oldestId; } else { $newer = $newestId; }
                }
            }
        }
        return array_replace($catalog, ['drafts' => $drafts, 'before' => $before, 'after' => $after,
            'nextBefore' => $next, 'nextAfter' => $newer, 'relatedQuote' => $relatedQuote, 'quoteResultTotal' => $resultTotal]);
    }

    public static function validOperationKey(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1 ? $value : null;
    }

    /** @return array{source:EstimateSource,eligibility:string,...} */
    public function estimate(int $customerId, int $serviceId, int $productId, ?int $variantId = null): array
    {
        $catalog = $this->app->storeProducts()->workspace($customerId, $serviceId);
        $source = $this->source($customerId, $serviceId, (int) $catalog['website']['id'], $productId, $variantId);
        return $catalog + ['source' => $source, 'eligibility' => $this->availability($source)];
    }

    public function save(
        int $customerId, int $serviceId, int $actorId, int $productId, ?int $variantId,
        int $productRevision, ?int $variantRevision, mixed $requestedQuantity, mixed $operationKey,
    ): int {
        $operationKey = self::validOperationKey($operationKey);
        if ($operationKey === null) {
            throw new StoreProductConflict('Open a fresh quote form before saving.');
        }
        $quantity = $this->quantity($requestedQuantity);
        $keyHash = hash('sha256', $operationKey);
        $requestHash = hash('sha256', json_encode([$productId, $variantId, $productRevision, $variantRevision, $quantity], JSON_THROW_ON_ERROR));
        return $this->app->storeProducts()->writeCheckoutDraft(
            $customerId, $serviceId, $actorId,
            function (PDO $pdo, int $websiteId) use (
                $customerId, $serviceId, $actorId, $productId, $variantId, $productRevision, $variantRevision, $quantity, $keyHash, $requestHash
            ): int {
                $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                $scope = ['website' => $websiteId, 'customer' => $customerId, 'key' => $keyHash];
                $prior = $this->rows('SELECT id, request_hash FROM website_store_checkout_drafts
                    WHERE website_id = :website AND customer_id = :customer AND operation_key_hash = :key' . $lock, $scope)[0] ?? null;
                if ($prior !== null) {
                    if (!hash_equals((string) $prior['request_hash'], $requestHash)) {
                        throw new StoreProductConflict('This form already saved a different quote. Open a fresh form for another estimate.');
                    }
                    return (int) $prior['id'];
                }
                $source = $this->source($customerId, $serviceId, $websiteId, $productId, $variantId, $lock);
                if ($productRevision !== $source['product_revision'] || $variantRevision !== $source['variant_revision']) {
                    throw new StoreProductConflict('The product or variant changed. Review its saved details before preparing another quote.');
                }
                $eligibility = $this->availability($source);
                if ($eligibility !== '') {
                    throw new DomainException($eligibility);
                }
                if ($source['stock_quantity'] !== null && $quantity > $source['stock_quantity']) {
                    throw new StoreQuoteQuantityValidation('Enter a quantity within the variant’s recorded stock.');
                }
                $unit = $this->toMinorUnits($source['price']);
                if ($unit !== 0 && $quantity > intdiv(PHP_INT_MAX, $unit)) {
                    throw new StoreQuoteQuantityValidation('The subtotal is too large. Enter a smaller quantity.');
                }
                $subtotal = $unit * $quantity;
                $insert = $pdo->prepare('INSERT INTO website_store_checkout_drafts
                    (website_id, customer_id, operation_key_hash, request_hash, product_id, product_revision, variant_id, variant_revision,
                        product_name, variant_name, sku, quantity, currency, unit_price_minor, subtotal_minor, created_at)
                    VALUES (:website, :customer, :key, :request, :product, :product_revision, :variant, :variant_revision,
                        :product_name, :variant_name, :sku, :quantity, \'USD\', :unit, :subtotal, NOW())');
                $insert->execute($scope + [
                    'request' => $requestHash, 'product' => $productId, 'product_revision' => $productRevision,
                    'variant' => $variantId, 'variant_revision' => $variantRevision, 'product_name' => $source['product_name'],
                    'variant_name' => $source['variant_name'], 'sku' => $source['sku'], 'quantity' => $quantity,
                    'unit' => $unit, 'subtotal' => $subtotal,
                ]);
                $id = (int) $pdo->lastInsertId();
                $this->app->audit()->log($actorId, 'store.checkout_quote_saved', 'website_store_checkout_draft', $id, [
                    'website_id' => $websiteId, 'quantity' => $quantity, 'currency' => 'USD', 'subtotal_minor' => $subtotal,
                ]);
                return $id;
            },
        );
    }

    /** @return EstimateSource */
    private function source(int $customerId, int $serviceId, int $websiteId, int $productId, ?int $variantId, string $lock = ''): array
    {
        $scope = ['website' => $websiteId, 'service' => $serviceId, 'customer' => $customerId, 'product' => $productId];
        $site = ' INNER JOIN websites w ON w.id = a.website_id INNER JOIN services s ON s.id = w.service_id INNER JOIN plans p ON p.id = s.plan_id';
        $owner = ' AND a.website_id = :website AND s.id = :service AND s.customer_id = :customer
            AND s.service_type = \'website_hosting\' AND w.builder_enrolled = 1 AND p.builder_enabled = 1';
        $product = $this->rows('SELECT a.name, a.revision, a.sku, a.available, a.price_usd
            FROM website_store_products a' . $site . ' WHERE a.id = :product' . $owner . $lock, $scope)[0] ?? null;
        if ($product === null) {
            throw new DomainException('Product draft unavailable.');
        }
        $variant = null;
        $hasVariants = $this->rows('SELECT a.id FROM website_store_variants a' . $site
            . ' WHERE a.product_id = :product' . $owner . ' ORDER BY a.id LIMIT 1' . $lock, $scope) !== [];
        if ($variantId !== null) {
            $variant = $this->rows('SELECT a.name, a.revision, a.sku, a.available, a.stock_quantity
                FROM website_store_variants a' . $site . ' WHERE a.product_id = :product AND a.id = :variant' . $owner . $lock,
                $scope + ['variant' => $variantId])[0] ?? null;
            if ($variant === null) {
                throw new DomainException('Product variant unavailable.');
            }
        }
        return [
            'product_name' => (string) $product['name'], 'product_revision' => (int) $product['revision'],
            'variant_name' => $variant === null ? null : (string) $variant['name'],
            'variant_revision' => $variant === null ? null : (int) $variant['revision'],
            'sku' => (string) ($variant['sku'] ?? $product['sku']),
            'price' => UsdAmount::decimal($product['price_usd'], 'USD'),
            'product_available' => (int) $product['available'] === 1,
            'variant_available' => $variant !== null && (int) $variant['available'] === 1,
            'stock_quantity' => $variant === null ? null : (int) $variant['stock_quantity'],
            'has_variants' => $hasVariants,
        ];
    }

    /** @param array{product_available:bool,has_variants:bool,variant_revision:?int,variant_available:bool,stock_quantity:?int} $source */
    private function availability(array $source): string
    {
        if (!$source['product_available']) {
            return 'This product is unavailable.';
        }
        if ($source['has_variants'] && $source['variant_revision'] === null) {
            return 'Choose an available variant to prepare a quote.';
        }
        if ($source['variant_revision'] !== null && (!$source['variant_available'] || ($source['stock_quantity'] ?? 0) <= 0)) {
            return 'This variant is unavailable or out of stock.';
        }
        return '';
    }

    /** Normalize a suggested quantity using the same bounds as an explicit save. */
    public function quantity(mixed $input): int
    {
        if (is_string($input) && preg_match('/\A[0-9]{1,10}\z/D', $input)) {
            $count = filter_var(ltrim($input, '0'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => StoreProducts::MAX_STOCK_QUANTITY],
            ]);
            if ($count !== false) {
                return $count;
            }
        }
        throw new StoreQuoteQuantityValidation('Enter a positive whole number of units.');
    }

    private function toMinorUnits(string $decimal): int
    {
        $digits = ltrim(str_replace('.', '', $decimal), '0');
        $minor = filter_var($digits === '' ? '0' : $digits, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($minor === false) {
            throw new DomainException('The saved price is too large for a quote.');
        }
        return $minor;
    }

    public static function formatAmount(string|int $minorUnits): string
    {
        $digits = str_pad((string) $minorUnits, 3, '0', STR_PAD_LEFT);
        return substr($digits, 0, -2) . '.' . substr($digits, -2);
    }

    /** @param array<string,int|string> $parameters
     * @return list<array<mixed>>
     */
    private function rows(string $query, array $parameters): array
    {
        $statement = $this->app->db()->prepare($query);
        $statement->execute($parameters);
        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }
}
