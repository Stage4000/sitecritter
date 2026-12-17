<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;

/**
 * Private working estimates and immutable copies, separate from orders and payments.
 *
 * @phpstan-import-type EstimateSource from StoreCheckoutDrafts
 * @psalm-import-type EstimateSource from StoreCheckoutDrafts
 * @phpstan-type RecordedLine array{product_id:int,product_revision:int,variant_id:?int,variant_revision:?int,product_name:string,variant_name:?string,sku:string,quantity:int,unit_price_minor:int,subtotal_minor:int}
 * @psalm-type RecordedLine array{product_id:int,product_revision:int,variant_id:?int,variant_revision:?int,product_name:string,variant_name:?string,sku:string,quantity:int,unit_price_minor:int,subtotal_minor:int}
 */
final class StoreEstimates
{
    public const MAX_LINES = 50;
    private const PAGE_SIZE = 25;
    private const LINE_FIELDS = ['product_id', 'product_revision', 'variant_id', 'variant_revision',
        'product_name', 'variant_name', 'sku', 'quantity', 'unit_price_minor', 'subtotal_minor'];

    public function __construct(private readonly Application $app) {}

    /** @return array{before?:?int,lines?:list<array<mixed>>,...} */
    public function workspace(int $customer, int $service, ?int $id = null, ?int $before = null, ?int $copyBefore = null, string $search = ''): array
    {
        $catalog = $this->app->storeProducts()->workspace($customer, $service);
        $site = self::catalogSiteId($catalog);
        if ($id === null) {
            $parameters = $this->scope($site, $customer);
            $cursor = '';
            if (preg_match('/^#([0-9]+)$/D', $search, $reference) === 1) {
                $before = null;
                $estimateId = filter_var(ltrim($reference[1], '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($estimateId === false) {
                    return ['estimates' => [], 'before' => null, 'nextBefore' => null] + $catalog;
                }
                $cursor = ' AND e.id = :reference';
                $parameters['reference'] = $estimateId;
            } else {
                if ($before !== null) { $cursor = ' AND e.id < :before'; $parameters['before'] = $before; }
                if ($search !== '') {
                    $cursor .= " AND e.title LIKE :title_pattern ESCAPE '!'";
                    $parameters['title_pattern'] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                }
            }
            $items = $this->rows('SELECT e.id, e.revision, e.title, e.created_at, e.updated_at,
                (SELECT COUNT(*) FROM website_store_estimate_lines line
                    WHERE line.estimate_id=e.id AND line.website_id=e.website_id AND line.customer_id=e.customer_id) AS item_count,
                (SELECT fixed.id FROM website_store_estimate_copies fixed
                    WHERE fixed.estimate_id=e.id AND fixed.website_id=e.website_id AND fixed.customer_id=e.customer_id
                    AND fixed.draft_revision=e.revision LIMIT 1) AS current_copy_id,
                EXISTS(SELECT 1 FROM website_store_estimate_copies earlier
                    WHERE earlier.estimate_id=e.id AND earlier.website_id=e.website_id AND earlier.customer_id=e.customer_id) AS has_copy
                FROM website_store_estimates e
                WHERE e.website_id=:website AND e.customer_id=:customer' . $cursor . ' ORDER BY e.id DESC LIMIT 26', $parameters);
            $next = count($items) > self::PAGE_SIZE ? (int) $items[self::PAGE_SIZE - 1]['id'] : null;
            return ['estimates' => array_slice($items, 0, self::PAGE_SIZE), 'before' => $before, 'nextBefore' => $next] + $catalog;
        }
        $draft = $this->draft($site, $customer, $id);
        $lines = $this->lines($site, $customer, $id);
        $total = StoreEstimateMath::total($lines);
        foreach ($lines as &$line) {
            $current = $this->current($customer, $service, $line);
            $line['source_status'] = $current === null || $current['eligibility'] !== '' ? 'unavailable'
                : ($this->sameSource($line, $current['source']) ? 'current' : 'changed');
        }
        unset($line);
        $parameters = $this->scope($site, $customer) + ['estimate' => $id];
        $cursor = '';
        if ($copyBefore !== null) { $cursor = ' AND id < :before'; $parameters['before'] = $copyBefore; }
        $copies = $this->rows('SELECT id, draft_revision, title, total_minor, created_at FROM website_store_estimate_copies
            WHERE estimate_id=:estimate AND website_id=:website AND customer_id=:customer' . $cursor . ' ORDER BY id DESC LIMIT 26', $parameters);
        $nextCopy = count($copies) > self::PAGE_SIZE ? (int) $copies[self::PAGE_SIZE - 1]['id'] : null;
        $saved = $this->rows('SELECT id FROM website_store_estimate_copies
            WHERE estimate_id=:estimate AND website_id=:website AND customer_id=:customer AND draft_revision=:revision',
            $this->scope($site, $customer) + ['estimate' => $id, 'revision' => (int) $draft['revision']])[0] ?? null;
        return ['estimate' => $draft, 'lines' => $lines, 'before' => null, 'totalMinor' => $total,
            'copies' => array_slice($copies, 0, self::PAGE_SIZE), 'copyBefore' => $copyBefore, 'nextCopyBefore' => $nextCopy,
            'currentCopyId' => $saved === null ? null : (int) $saved['id']] + $catalog;
    }

    /** @return array{lines:list<array<mixed>>,totalMinor:int,...} */
    public function copy(int $customer, int $service, int $estimate, int $copy): array
    {
        $catalog = $this->app->storeProducts()->workspace($customer, $service);
        $scope = $this->scope(self::catalogSiteId($catalog), $customer) + ['estimate' => $estimate, 'copy' => $copy];
        $saved = $this->rows('SELECT * FROM website_store_estimate_copies
            WHERE id=:copy AND estimate_id=:estimate AND website_id=:website AND customer_id=:customer', $scope)[0] ?? null;
        if ($saved === null) { throw new StoreEstimateNotFound('Saved estimate unavailable.'); }
        unset($scope['estimate']);
        $lines = $this->rows('SELECT * FROM website_store_estimate_copy_lines
            WHERE copy_id=:copy AND website_id=:website AND customer_id=:customer ORDER BY line_number', $scope);
        $total = StoreEstimateMath::total($lines);
        if ($lines === [] || count($lines) > self::MAX_LINES || $saved['currency'] !== 'USD'
            || $total !== StoreEstimateMath::minor($saved['total_minor'])
            || !hash_equals((string) $saved['content_hash'], $this->contentHash((string) $saved['title'], (string) $saved['notes'], $lines))) {
            throw new RuntimeException('Saved estimate integrity could not be verified.');
        }
        foreach ($lines as $index => $line) {
            if ((int) $line['line_number'] !== $index + 1) { throw new RuntimeException('Saved estimate lines could not be verified.'); }
        }
        return ['savedEstimate' => $saved, 'lines' => $lines, 'totalMinor' => $total] + $catalog;
    }

    /** Exact immutable amounts only; omit the private title, notes, and SKUs. */
    public function copyText(int $customer, int $service, int $estimate, int $copy): string
    {
        $saved = $this->copy($customer, $service, $estimate, $copy);
        $text = [
            'SiteCritter fixed estimate #' . $copy,
            'Saved item estimate - not an order or payment receipt.',
            '',
        ];
        foreach ($saved['lines'] as $line) {
            if (!is_string($line['product_name'] ?? null)) {
                throw new RuntimeException('Saved estimate line could not be verified.');
            }
            $item = self::documentLabel($line['product_name']);
            if (is_string($line['variant_name'] ?? null)) {
                $item .= ' / ' . self::documentLabel($line['variant_name']);
            }
            $text[] = $item;
            $text[] = '  Quantity: ' . StoreEstimateMath::minor($line['quantity'] ?? null);
            $text[] = '  Unit price: ' . StoreCheckoutDrafts::formatAmount(StoreEstimateMath::minor($line['unit_price_minor'] ?? null)) . ' USD';
            $text[] = '  Line subtotal: ' . StoreCheckoutDrafts::formatAmount(StoreEstimateMath::minor($line['subtotal_minor'] ?? null)) . ' USD';
            $text[] = '';
        }
        $text[] = 'Fixed item total: ' . StoreCheckoutDrafts::formatAmount($saved['totalMinor']) . ' USD';
        $text[] = 'Tax, delivery and final checkout are not included. Stock is not reserved and no payment is taken.';
        return implode("\n", $text) . "\n";
    }

    /** @param array<string,mixed> $catalog */
    private static function catalogSiteId(array $catalog): int
    {
        $website = $catalog['website'] ?? null;
        if (!is_array($website) || !is_int($website['id'] ?? null) || $website['id'] < 1) {
            throw new StoreEstimateNotFound('Website estimates are unavailable.');
        }
        return $website['id'];
    }

    private static function documentLabel(string $value): string
    {
        $label = trim(preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $value) ?? '');
        return $label === '' ? 'Saved item' : $label;
    }

    /** @return array<mixed> */
    public function review(int $customer, int $service, int $estimate, int $line): array
    {
        $context = $this->workspace($customer, $service, $estimate);
        $selected = null;
        foreach (($context['lines'] ?? []) as $candidate) { if ((int) $candidate['id'] === $line) { $selected = $candidate; break; } }
        if ($selected === null) { throw new StoreEstimateNotFound('Estimate item unavailable.'); }
        $current = $this->current($customer, $service, $selected);
        $currentSubtotal = null;
        $savedQuantityExceedsStock = false;
        if ($current !== null && $current['eligibility'] === '') {
            $quantity = StoreEstimateMath::quantity((string) $selected['quantity']);
            $stock = $current['source']['stock_quantity'];
            $savedQuantityExceedsStock = $stock !== null && $quantity > $stock;
            if (!$savedQuantityExceedsStock) {
                try {
                    $currentSubtotal = StoreEstimateMath::subtotal(StoreEstimateMath::unitPrice($current['source']['price']), $quantity);
                } catch (DomainException) {
                    // Keep the review usable when the new price cannot be totaled for the saved quantity.
                }
            }
        }
        return $context + ['line' => $selected, 'current' => $current, 'currentSubtotalMinor' => $currentSubtotal,
            'savedQuantityExceedsStock' => $savedQuantityExceedsStock];
    }

    /** @return array{estimate_id:int,revision:int,copy_id:?int} */
    public function create(int $customer, int $service, int $actor, mixed $title, mixed $notes, mixed $key): array
    {
        $details = $this->detailsFields($title, $notes);
        return $this->operation($customer, $service, $actor, $key, 'create', $details, function (PDO $pdo, int $site) use ($customer, $actor, $details): array {
            $statement = $pdo->prepare('INSERT INTO website_store_estimates
                (website_id,customer_id,revision,title,notes,created_at,updated_at) VALUES (:website,:customer,1,:title,:notes,NOW(),NOW())');
            $statement->execute($this->scope($site, $customer) + $details);
            $id = (int) $pdo->lastInsertId();
            $this->audit($actor, 'created', $id, $site, 1);
            return $this->result($id, 1);
        });
    }

    /** @return array{estimate_id:int,revision:int,copy_id:?int} */
    public function reuseCopy(int $customer, int $service, int $actor, int $sourceEstimate, int $copyId,
        mixed $title, mixed $notes, mixed $key): array
    {
        $details = $this->detailsFields($title, $notes);
        return $this->operation($customer, $service, $actor, $key, 'reuse', compact('sourceEstimate', 'copyId', 'details'),
            function (PDO $pdo, int $site) use ($customer, $service, $actor, $sourceEstimate, $copyId, $details): array {
                $saved = $this->copy($customer, $service, $sourceEstimate, $copyId);
                $this->execute('INSERT INTO website_store_estimates (website_id,customer_id,revision,title,notes,created_at,updated_at)
                    VALUES (:website,:customer,1,:title,:notes,NOW(),NOW())', $this->scope($site, $customer) + $details);
                $id = (int) $pdo->lastInsertId();
                $columns = implode(',', self::LINE_FIELDS); $values = ':' . implode(',:', self::LINE_FIELDS);
                foreach ($saved['lines'] as $line) {
                    $recorded = $this->canonicalLine($line);
                    $this->execute('INSERT INTO website_store_estimate_lines (estimate_id,website_id,customer_id,source_key,' . $columns . ')
                        VALUES (:estimate,:website,:customer,:source_key,' . $values . ')', $this->scope($site, $customer)
                        + ['estimate' => $id, 'source_key' => $recorded['product_id'] . ':' . ($recorded['variant_id'] ?? 0)] + $recorded);
                }
                $this->audit($actor, 'created_from_copy', $id, $site, 1, ['source_copy_id' => $copyId]);
                return $this->result($id, 1);
            });
    }

    /** @param array<mixed> $quantities
     * @return array{estimate_id:int,revision:int,copy_id:?int}
     */
    public function saveDraft(int $customer, int $service, int $actor, int $id, int $revision,
        mixed $title, mixed $notes, array $quantities, mixed $key): array
    {
        $details = $this->detailsFields($title, $notes);
        $quantities = $this->quantityFields($quantities);
        return $this->operation($customer, $service, $actor, $key, 'draft', compact('id', 'revision', 'details', 'quantities'),
            function (PDO $pdo, int $site) use ($customer, $service, $actor, $id, $revision, $details, $quantities): array {
                $next = $this->applyDraft($customer, $service, $actor, $site, $id, $revision, $details, $quantities);
                return $this->result($id, $next);
            });
    }

    /** @return array{estimate_id:int,revision:int,copy_id:?int} */
    public function add(int $customer, int $service, int $actor, int $id, int $revision, int $product, ?int $variant,
        int $productRevision, ?int $variantRevision, mixed $quantity, mixed $key): array
    {
        $quantity = StoreEstimateMath::quantity($quantity);
        $payload = compact('id', 'revision', 'product', 'variant', 'productRevision', 'variantRevision', 'quantity');
        return $this->operation($customer, $service, $actor, $key, 'add', $payload,
            function (PDO $pdo, int $site) use ($customer, $service, $actor, $id, $revision, $product, $variant, $productRevision, $variantRevision, $quantity): array {
                $this->draft($site, $customer, $id, $revision);
                $lines = $this->lines($site, $customer, $id);
                if (count($lines) >= self::MAX_LINES) { throw new DomainException('This estimate has 50 items. Start another estimate to add more.'); }
                $sourceKey = $product . ':' . ($variant ?? 0);
                foreach ($lines as $line) {
                    if ($line['source_key'] === $sourceKey) { throw new DomainException('This item is already in the estimate. Change its quantity instead.'); }
                }
                $source = $this->admitted($customer, $service, $product, $variant, $productRevision, $variantRevision, $quantity);
                $line = $this->snapshot($product, $variant, $source, $quantity);
                StoreEstimateMath::total([...$lines, $line]);
                $columns = implode(',', self::LINE_FIELDS);
                $values = ':' . implode(',:', self::LINE_FIELDS);
                $this->execute('INSERT INTO website_store_estimate_lines (estimate_id,website_id,customer_id,source_key,' . $columns . ')
                    VALUES (:estimate,:website,:customer,:source_key,' . $values . ')',
                    $this->scope($site, $customer) + ['estimate' => $id, 'source_key' => $sourceKey] + $line);
                return $this->changed($actor, $site, $customer, $id, $revision, 'item_added');
            });
    }

    /** @return array{estimate_id:int,revision:int,copy_id:?int} */
    public function acceptTerms(int $customer, int $service, int $actor, int $id, int $revision, int $lineId,
        int $productRevision, ?int $variantRevision, mixed $quantity, mixed $key): array
    {
        $quantity = StoreEstimateMath::quantity($quantity);
        return $this->operation($customer, $service, $actor, $key, 'review', compact('id', 'revision', 'lineId', 'productRevision', 'variantRevision', 'quantity'),
            function (PDO $pdo, int $site) use ($customer, $service, $actor, $id, $revision, $lineId, $productRevision, $variantRevision, $quantity): array {
                $this->draft($site, $customer, $id, $revision);
                $line = $this->line($site, $customer, $id, $lineId);
                $product = (int) $line['product_id']; $variant = $this->nullableInt($line['variant_id']);
                $source = $this->admitted($customer, $service, $product, $variant, $productRevision, $variantRevision, $quantity);
                $replacement = $this->snapshot($product, $variant, $source, $quantity);
                $this->replacementTotal($site, $customer, $id, $lineId, $replacement);
                if ($this->canonicalLine($line) === $this->canonicalLine($replacement)) { return $this->result($id, $revision); }
                $assignments = implode(',', array_map(static fn(string $column): string => $column . '=:' . $column, self::LINE_FIELDS));
                $this->execute('UPDATE website_store_estimate_lines SET ' . $assignments . '
                    WHERE id=:line AND estimate_id=:estimate AND website_id=:website AND customer_id=:customer',
                    $this->scope($site, $customer) + ['estimate' => $id, 'line' => $lineId] + $replacement);
                return $this->changed($actor, $site, $customer, $id, $revision, 'terms_accepted', ['line_id' => $lineId]);
            });
    }

    /** @return array{estimate_id:int,revision:int,copy_id:?int} */
    public function remove(int $customer, int $service, int $actor, int $id, int $revision, int $lineId, mixed $key): array
    {
        return $this->operation($customer, $service, $actor, $key, 'remove', compact('id', 'revision', 'lineId'),
            function (PDO $pdo, int $site) use ($customer, $actor, $id, $revision, $lineId): array {
                $this->draft($site, $customer, $id, $revision);
                $this->line($site, $customer, $id, $lineId);
                $this->execute('DELETE FROM website_store_estimate_lines WHERE id=:line AND estimate_id=:estimate AND website_id=:website AND customer_id=:customer',
                    $this->scope($site, $customer) + ['estimate' => $id, 'line' => $lineId]);
                return $this->changed($actor, $site, $customer, $id, $revision, 'item_removed', ['line_id' => $lineId]);
            });
    }

    /** @param array<mixed> $quantities
     * @return array{estimate_id:int,revision:int,copy_id:?int}
     */
    public function saveCopy(int $customer, int $service, int $actor, int $id, int $revision,
        mixed $title, mixed $notes, array $quantities, mixed $key): array
    {
        $details = $this->detailsFields($title, $notes);
        $quantities = $this->quantityFields($quantities);
        return $this->operation($customer, $service, $actor, $key, 'copy', compact('id', 'revision', 'details', 'quantities'),
            function (PDO $pdo, int $site) use ($customer, $service, $actor, $id, $revision, $details, $quantities): array {
                $revision = $this->applyDraft($customer, $service, $actor, $site, $id, $revision, $details, $quantities);
                $draft = $this->draft($site, $customer, $id);
                $scope = $this->scope($site, $customer) + ['estimate' => $id];
                $existing = $this->rows('SELECT id FROM website_store_estimate_copies
                    WHERE estimate_id=:estimate AND website_id=:website AND customer_id=:customer AND draft_revision=:revision', $scope + ['revision' => $revision])[0] ?? null;
                if ($existing !== null) { return $this->result($id, $revision, (int) $existing['id']); }
                $lines = $this->lines($site, $customer, $id);
                if ($lines === []) { throw new DomainException('Add at least one item before saving a copy.'); }
                if (count($lines) > self::MAX_LINES) { throw new DomainException('This estimate has too many items.'); }
                $total = StoreEstimateMath::total($lines);
                foreach ($lines as $line) {
                    $source = $this->admitted($customer, $service, (int) $line['product_id'], $this->nullableInt($line['variant_id']),
                        (int) $line['product_revision'], $this->nullableInt($line['variant_revision']), (int) $line['quantity']);
                    if (!$this->sameSource($line, $source)) { throw new StoreProductConflict('An item changed. Review its current terms before saving a copy.'); }
                }
                $this->execute('INSERT INTO website_store_estimate_copies
                    (estimate_id,website_id,customer_id,draft_revision,title,notes,currency,total_minor,content_hash,created_at)
                    VALUES (:estimate,:website,:customer,:revision,:title,:notes,\'USD\',:total,:hash,NOW())', $scope + [
                        'revision' => $revision, 'title' => $draft['title'], 'notes' => $draft['notes'], 'total' => $total,
                        'hash' => $this->contentHash((string) $draft['title'], (string) $draft['notes'], $lines)]);
                $copy = (int) $pdo->lastInsertId();
                $columns = implode(',', self::LINE_FIELDS); $values = ':' . implode(',:', self::LINE_FIELDS);
                foreach ($lines as $number => $line) {
                    $this->execute('INSERT INTO website_store_estimate_copy_lines
                        (copy_id,website_id,customer_id,line_number,' . $columns . ') VALUES (:copy,:website,:customer,:number,' . $values . ')',
                        $this->scope($site, $customer) + ['copy' => $copy, 'number' => $number + 1] + $this->canonicalLine($line));
                }
                $this->audit($actor, 'copy_saved', $id, $site, $revision, ['copy_id' => $copy, 'total_minor' => $total, 'currency' => 'USD']);
                return $this->result($id, $revision, $copy);
            });
    }

    /** @param array<mixed> $payload
     * @param callable(PDO,int):array{estimate_id:int,revision:int,copy_id:?int} $save
     * @return array{estimate_id:int,revision:int,copy_id:?int}
     */
    private function operation(int $customer, int $service, int $actor, mixed $key, string $action, array $payload, callable $save): array
    {
        if (!is_string($key) || preg_match('/\A[a-f0-9]{64}\z/D', $key) !== 1) {
            throw new StoreProductConflict('Open a fresh saved estimate before making this change.');
        }
        $keyHash = hash('sha256', $key);
        $requestHash = hash('sha256', json_encode(['actor' => $actor, 'action' => $action, 'payload' => $payload], JSON_THROW_ON_ERROR));
        return $this->app->storeProducts()->writeEstimateWorkspace($customer, $service, $actor,
            function (PDO $pdo, int $site) use ($customer, $actor, $keyHash, $requestHash, $action, $save): array {
                $scope = $this->scope($site, $customer) + ['key' => $keyHash];
                $prior = $this->rows('SELECT estimate_id,result_revision,copy_id,request_hash FROM website_store_estimate_operations
                    WHERE website_id=:website AND customer_id=:customer AND operation_key_hash=:key', $scope)[0] ?? null;
                if ($prior !== null) {
                    if (!hash_equals((string) $prior['request_hash'], $requestHash)) { throw new StoreProductConflict('This action already saved a different change. Open the current saved estimate.'); }
                    return $this->result((int) $prior['estimate_id'], (int) $prior['result_revision'], $this->nullableInt($prior['copy_id']));
                }
                $result = $save($pdo, $site);
                $this->execute('INSERT INTO website_store_estimate_operations
                    (estimate_id,website_id,customer_id,actor_id,operation_key_hash,request_hash,action,result_revision,copy_id,created_at)
                    VALUES (:estimate,:website,:customer,:actor,:key,:request,:action,:revision,:copy,NOW())', $scope + [
                        'estimate' => $result['estimate_id'], 'actor' => $actor, 'request' => $requestHash, 'action' => $action,
                        'revision' => $result['revision'], 'copy' => $result['copy_id']]);
                return $result;
            });
    }

    /** @return array<mixed> */
    private function draft(int $site, int $customer, int $id, ?int $revision = null): array
    {
        $draft = $this->rows('SELECT * FROM website_store_estimates WHERE id=:estimate AND website_id=:website AND customer_id=:customer',
            $this->scope($site, $customer) + ['estimate' => $id])[0] ?? null;
        if ($draft === null) { throw new StoreEstimateNotFound('Working estimate unavailable.'); }
        if ($revision !== null && ($revision < 1 || $revision >= PHP_INT_MAX || $revision !== (int) $draft['revision'])) {
            throw new StoreProductConflict('This estimate changed in another tab. Open its current saved copy before editing again.');
        }
        return $draft;
    }

    /** @return list<array<mixed>> */
    private function lines(int $site, int $customer, int $id): array
    {
        return $this->rows('SELECT * FROM website_store_estimate_lines WHERE estimate_id=:estimate AND website_id=:website AND customer_id=:customer ORDER BY id',
            $this->scope($site, $customer) + ['estimate' => $id]);
    }

    /** @return array<mixed> */
    private function line(int $site, int $customer, int $id, int $line): array
    {
        foreach ($this->lines($site, $customer, $id) as $candidate) { if ((int) $candidate['id'] === $line) { return $candidate; } }
        throw new StoreEstimateNotFound('This item is not in the estimate.');
    }

    /** @param array<mixed> $line
     * @return null|array{source:EstimateSource,eligibility:string,...}
     */
    private function current(int $customer, int $service, array $line): ?array
    {
        try {
            $current = $this->app->storeCheckoutDrafts()->estimate($customer, $service, (int) $line['product_id'], $this->nullableInt($line['variant_id']));
            StoreEstimateMath::unitPrice($current['source']['price']);
            return $current;
        } catch (DomainException|RuntimeException) { return null; }
    }

    /** @return EstimateSource */
    private function admitted(int $customer, int $service, int $product, ?int $variant, int $productRevision, ?int $variantRevision, int $quantity): array
    {
        $estimate = $this->app->storeCheckoutDrafts()->estimate($customer, $service, $product, $variant);
        $source = $estimate['source'];
        if ($source['product_revision'] !== $productRevision || $source['variant_revision'] !== $variantRevision) {
            throw new StoreProductConflict('An item changed in the catalog. Review its current terms before saving this estimate.');
        }
        if ($estimate['eligibility'] !== '') { throw new DomainException($estimate['eligibility']); }
        if ($source['stock_quantity'] !== null && $quantity > $source['stock_quantity']) {
            throw new DomainException('Enter a quantity within this option’s recorded stock.');
        }
        return $source;
    }

    /** @param array<mixed> $line
     * @param EstimateSource $source
     */
    private function sameSource(array $line, array $source): bool
    {
        return (int) $line['product_revision'] === $source['product_revision']
            && $this->nullableInt($line['variant_revision']) === $source['variant_revision']
            && $line['product_name'] === $source['product_name'] && $line['variant_name'] === $source['variant_name']
            && $line['sku'] === $source['sku'] && StoreEstimateMath::minor($line['unit_price_minor']) === StoreEstimateMath::unitPrice($source['price']);
    }

    /** @param EstimateSource $source
     * @return RecordedLine
     */
    private function snapshot(int $product, ?int $variant, array $source, int $quantity): array
    {
        $unit = StoreEstimateMath::unitPrice($source['price']);
        return ['product_id' => $product, 'product_revision' => $source['product_revision'], 'variant_id' => $variant,
            'variant_revision' => $source['variant_revision'], 'product_name' => $source['product_name'], 'variant_name' => $source['variant_name'],
            'sku' => $source['sku'], 'quantity' => $quantity, 'unit_price_minor' => $unit, 'subtotal_minor' => StoreEstimateMath::subtotal($unit, $quantity)];
    }

    /** @param array<mixed> $line
     * @return RecordedLine
     */
    private function canonicalLine(array $line): array
    {
        return ['product_id' => (int) $line['product_id'], 'product_revision' => (int) $line['product_revision'],
            'variant_id' => $this->nullableInt($line['variant_id']), 'variant_revision' => $this->nullableInt($line['variant_revision']),
            'product_name' => (string) $line['product_name'], 'variant_name' => $line['variant_name'] === null ? null : (string) $line['variant_name'],
            'sku' => (string) $line['sku'], 'quantity' => (int) $line['quantity'], 'unit_price_minor' => StoreEstimateMath::minor($line['unit_price_minor']),
            'subtotal_minor' => StoreEstimateMath::minor($line['subtotal_minor'])];
    }

    /** @param list<array<mixed>> $lines */
    private function contentHash(string $title, string $notes, array $lines): string
    {
        return hash('sha256', json_encode(['title' => $title, 'notes' => $notes, 'currency' => 'USD', 'total' => StoreEstimateMath::total($lines),
            'lines' => array_map($this->canonicalLine(...), $lines)], JSON_THROW_ON_ERROR));
    }

    /** @param array{title:string,notes:string} $details
     * @param array<int,int> $quantities
     */
    private function applyDraft(int $customer, int $service, int $actor, int $site, int $id, int $revision, array $details, array $quantities): int
    {
        $draft = $this->draft($site, $customer, $id, $revision);
        $lines = $this->lines($site, $customer, $id);
        if (array_map(static fn(array $line): int => (int) $line['id'], $lines) !== array_keys($quantities)) {
            throw new StoreProductConflict('The estimate item list changed. Open its current saved copy before editing again.');
        }
        $updates = [];
        foreach ($lines as &$line) {
            $lineId = (int) $line['id']; $quantity = $quantities[$lineId];
            if ((int) $line['quantity'] === $quantity) { continue; }
            $source = $this->admitted($customer, $service, (int) $line['product_id'], $this->nullableInt($line['variant_id']),
                (int) $line['product_revision'], $this->nullableInt($line['variant_revision']), $quantity);
            if (!$this->sameSource($line, $source)) { throw new StoreProductConflict('An item changed. Review its current terms before changing its quantity.'); }
            $line['quantity'] = $quantity;
            $line['subtotal_minor'] = StoreEstimateMath::subtotal(StoreEstimateMath::minor($line['unit_price_minor']), $quantity);
            $updates[$lineId] = ['quantity' => $quantity, 'subtotal' => $line['subtotal_minor']];
        }
        unset($line);
        StoreEstimateMath::total($lines);
        if ($updates === [] && $draft['title'] === $details['title'] && $draft['notes'] === $details['notes']) { return $revision; }
        $scope = $this->scope($site, $customer) + ['estimate' => $id];
        $this->execute('UPDATE website_store_estimates SET title=:title,notes=:notes
            WHERE id=:estimate AND website_id=:website AND customer_id=:customer', $scope + $details);
        foreach ($updates as $lineId => $values) {
            $this->execute('UPDATE website_store_estimate_lines SET quantity=:quantity,subtotal_minor=:subtotal
                WHERE id=:line AND estimate_id=:estimate AND website_id=:website AND customer_id=:customer', $scope + ['line' => $lineId] + $values);
        }
        return $this->changed($actor, $site, $customer, $id, $revision, 'draft_saved', ['quantity_changes' => count($updates)])['revision'];
    }

    /** @param array<mixed> $input
     * @return array<int,int>
     */
    private function quantityFields(array $input): array
    {
        if (count($input) > self::MAX_LINES) { throw new DomainException('This estimate has too many items.'); }
        $quantities = [];
        foreach (array_keys($input) as $id) {
            $line = self::quantityLineId($id);
            $quantities[$line] = StoreEstimateMath::quantity($input[$id]);
        }
        ksort($quantities, SORT_NUMERIC);
        return $quantities;
    }

    private static function quantityLineId(int|string $id): int
    {
        $text = (string) $id;
        if (preg_match('/^[1-9][0-9]*$/D', $text) !== 1) {
            throw new DomainException('The estimate item list could not be verified.');
        }
        $line = filter_var($text, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($line === false) {
            throw new DomainException('The estimate item list could not be verified.');
        }
        return $line;
    }

    /** @param array<mixed> $replacement */
    private function replacementTotal(int $site, int $customer, int $id, int $lineId, array $replacement): void
    {
        $lines = $this->lines($site, $customer, $id);
        foreach ($lines as &$line) { if ((int) $line['id'] === $lineId) { $line = $replacement; } }
        unset($line);
        StoreEstimateMath::total($lines);
    }

    /** @param array<mixed> $extra
     * @return array{estimate_id:int,revision:int,copy_id:?int}
     */
    private function changed(int $actor, int $site, int $customer, int $id, int $revision, string $action, array $extra = []): array
    {
        $statement = $this->app->db()->prepare('UPDATE website_store_estimates SET revision=:next,updated_at=NOW()
            WHERE id=:estimate AND website_id=:website AND customer_id=:customer AND revision=:revision');
        $statement->execute($this->scope($site, $customer) + ['estimate' => $id, 'revision' => $revision, 'next' => $revision + 1]);
        if ($statement->rowCount() !== 1) { throw new StoreProductConflict('The estimate changed. Open its current saved copy.'); }
        $this->audit($actor, $action, $id, $site, $revision + 1, $extra);
        return $this->result($id, $revision + 1);
    }

    /** @param array<mixed> $extra */
    private function audit(int $actor, string $action, int $id, int $site, int $revision, array $extra = []): void
    {
        $this->app->audit()->log($actor, 'store.estimate_' . $action, 'website_store_estimate', $id,
            ['website_id' => $site, 'revision' => $revision] + $extra);
    }

    /** @return array{title:string,notes:string} */
    private function detailsFields(mixed $title, mixed $notes): array
    {
        if (!is_string($title) || !mb_check_encoding($title, 'UTF-8') || trim($title) === '' || mb_strlen($title, 'UTF-8') > 150
            || preg_match('/[\x00-\x1F\x7F]/', $title) === 1) { throw new DomainException('Enter an estimate name of 150 characters or fewer.'); }
        if (!is_string($notes) || !mb_check_encoding($notes, 'UTF-8') || mb_strlen($notes, 'UTF-8') > 2000
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $notes) === 1) { throw new DomainException('Shorten the private notes to 2000 characters or fewer.'); }
        return ['title' => trim($title), 'notes' => str_replace(["\r\n", "\r"], "\n", $notes)];
    }

    private function nullableInt(mixed $value): ?int { return $value === null ? null : (int) $value; }
    /** @return array{website:int,customer:int} */
    private function scope(int $site, int $customer): array { return ['website' => $site, 'customer' => $customer]; }
    /** @return array{estimate_id:int,revision:int,copy_id:?int} */
    private function result(int $id, int $revision, ?int $copy = null): array { return ['estimate_id' => $id, 'revision' => $revision, 'copy_id' => $copy]; }

    /** @param array<string,mixed> $parameters
     * @return list<array<mixed>>
     */
    private function rows(string $sql, array $parameters): array
    {
        $statement = $this->app->db()->prepare($sql); $statement->execute($parameters);
        return array_values($statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @param array<string,mixed> $parameters */
    private function execute(string $sql, array $parameters): void
    {
        $this->app->db()->prepare($sql)->execute($parameters);
    }
}
