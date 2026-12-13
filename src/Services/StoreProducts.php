<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

final class StoreProducts
{
    private const SITE_WRITE_TABLES = ['users', 'user_roles', 'roles', 'websites', 'services', 'plans', 'audit_logs'];
    private const CATALOG_TABLES = ['website_store_products', 'website_store_variants'];
    private const PAGE_SIZE = 25;
    public const MAX_STOCK_QUANTITY = 2_147_483_647;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<string,mixed> */
    public function workspace(int $customerId, int $serviceId, ?int $productId = null, ?int $before = null, bool $list = false, string $search = '', string $availability = '', string $productStock = ''): array
    {
        $site = $this->ownedSite($customerId, $serviceId);
        $websiteId = (int) $site['id'];
        $product = null;
        $products = [];
        $nextBefore = null;
        if ($productId !== null || $list) {
            $sql = 'SELECT d.id, d.revision, d.name, d.sku, d.description, d.price_usd, d.available, d.image_asset_id, d.image_alt_text
                FROM website_store_products d
                INNER JOIN websites w ON w.id = d.website_id
                INNER JOIN services s ON s.id = w.service_id
                INNER JOIN plans p ON p.id = s.plan_id
                WHERE d.website_id = :website AND s.customer_id = :customer AND s.id = :service
                    AND s.service_type = \'website_hosting\' AND p.builder_enabled = 1 AND w.builder_enrolled = 1';
            $parameters = ['website' => $websiteId, 'customer' => $customerId, 'service' => $serviceId];
            if ($productId !== null) {
                $product = $this->rows($sql . ' AND d.id = :product', $parameters + ['product' => $productId])[0] ?? null;
                if ($product === null) {
                    throw new DomainException('Product draft unavailable.');
                }
            } else {
                if ($search !== '') {
                    $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                    $sql .= " AND (d.name LIKE :search_name ESCAPE '!' OR d.sku LIKE :search_sku ESCAPE '!')";
                    $parameters['search_name'] = $pattern;
                    $parameters['search_sku'] = $pattern;
                }
                if (in_array($availability, ['available', 'unavailable'], true)) {
                    $sql .= ' AND d.available = :available';
                    $parameters['available'] = $availability === 'available' ? 1 : 0;
                }
                $sql .= self::productStockCondition($productStock);
                if ($before !== null) {
                    $sql .= ' AND d.id < :before';
                    $parameters['before'] = $before;
                }
                $products = $this->rows($sql . ' ORDER BY d.id DESC LIMIT ' . (self::PAGE_SIZE + 1), $parameters);
                if (count($products) > self::PAGE_SIZE) {
                    array_pop($products);
                    $nextBefore = (int) $products[self::PAGE_SIZE - 1]['id'];
                }
            }
        }

        return [
            'service' => ['id' => $serviceId],
            'website' => ['id' => $websiteId, 'name' => $site['name']],
            'canEdit' => true,
            'product' => $product,
            'products' => $products,
            'before' => $before,
            'nextBefore' => $nextBefore,
        ];
    }

    /** Export a bounded, private view of saved product drafts across every list page.
     * @return array<mixed>
     */
    public function catalogWorksheet(int $customerId, int $serviceId, string $search = '', string $availability = '', string $productStock = ''): array
    {
        if (!mb_check_encoding($search, 'UTF-8') || mb_strlen($search, 'UTF-8') > 80
            || preg_match('/[\x00-\x1F\x7F]/', $search) === 1
            || !in_array($availability, ['', 'available', 'unavailable'], true)
            || !self::allowsProductStockFilter($productStock)) {
            throw new StoreProductValidation('Choose a valid name, SKU, availability or option stock filter.');
        }
        $site = $this->ownedSite($customerId, $serviceId);
        $websiteId = (int) $site['id'];
        $sql = 'SELECT d.id, d.revision, d.name, d.sku, d.price_usd, d.available
            FROM website_store_products d
            INNER JOIN websites w ON w.id = d.website_id
            INNER JOIN services s ON s.id = w.service_id
            INNER JOIN plans p ON p.id = s.plan_id
            WHERE d.website_id = :website AND s.customer_id = :customer AND s.id = :service
                AND s.service_type = \'website_hosting\' AND p.builder_enabled = 1 AND w.builder_enrolled = 1';
        $parameters = ['website'=>$websiteId, 'customer'=>$customerId, 'service'=>$serviceId];
        if (trim($search) !== '') {
            $pattern = '%' . strtr(trim($search), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (d.name LIKE :search_name ESCAPE '!' OR d.sku LIKE :search_sku ESCAPE '!')";
            $parameters['search_name'] = $pattern;
            $parameters['search_sku'] = $pattern;
        }
        if ($availability !== '') {
            $sql .= ' AND d.available = :available';
            $parameters['available'] = $availability === 'available' ? 1 : 0;
        }
        $products = $this->rows($sql . self::productStockCondition($productStock) . ' ORDER BY d.id DESC LIMIT 5001', $parameters);
        if (count($products) > 5000) {
            throw new StoreProductValidation('More than 5,000 product drafts match. Narrow your filters before downloading.');
        }
        return ['website'=>$site, 'products'=>$products, 'recordedAt'=>gmdate('Y-m-d H:i:s') . ' UTC'];
    }

    public static function allowsProductStockFilter(mixed $value): bool
    {
        return in_array($value, ['', 'out', 'low'], true);
    }

    private static function productStockCondition(string $filter): string
    {
        // Rooted in the already authorized product/site query; correlate both
        // keys even if a stale option references the wrong website.
        $predicate = match ($filter) {
            '' => '',
            'out' => 'v.stock_quantity = 0',
            'low' => 'v.stock_quantity > 0 AND v.stock_quantity <= COALESCE((
                SELECT o.low_stock_threshold FROM website_store_settings o WHERE o.website_id = d.website_id
            ), 0)',
            default => throw new DomainException('Unknown option stock filter.'),
        };
        return $predicate === '' ? '' : ' AND EXISTS (
            SELECT 1 FROM website_store_variants v
            WHERE v.website_id = d.website_id AND v.product_id = d.id AND v.available = 1 AND ' . $predicate . ')';
    }

    /** Saved product presentation only; all data retains the existing owner/site scope.
     * @return array<string,mixed>
     */
    public function previewWorkspace(int $customerId, int $serviceId, int $productId, ?int $before = null): array
    {
        $context = $this->variantWorkspace($customerId, $serviceId, $productId, null, $before, true);
        $context['previewAccent'] = $this->previewAccent($customerId, $serviceId);
        return $context;
    }

    /** Only a saved decorative accent is projected into private Store previews. */
    public function previewAccent(int $customerId, int $serviceId): string
    {
        $site = $this->ownedSite($customerId, $serviceId);
        $settings = (new BuilderSiteSettings())->hydrate(is_string($site['theme_json'] ?? null) ? $site['theme_json'] : null);
        $accent = (string) $settings['accent'];
        return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/D', $accent)
            ? strtolower($accent) : '#0d6efd';
    }

    /** @param array<mixed> $input */
    public function saveDraft(int $customerId, int $serviceId, ?int $productId, int $revision, array $input, int $actorId): int
    {
        return (int) $this->saveDraftWithReceipt($customerId, $serviceId, $productId, $revision, $input, $actorId)['product_id'];
    }

    /** @param array<mixed> $input
     * @param (callable():void)|null $authorize
     * @return array{service_id:string,product_id:string,previous_revision:string,revision:string,values:array<string,string>}
     */
    public function saveDraftWithReceipt(int $customerId, int $serviceId, ?int $productId, int $revision, array $input, int $actorId,
        ?int $websiteIdentity = null, ?callable $authorize = null): array
    {
        $this->verifyRevision($productId, $revision);
        try { $fields = $this->fields($input); $photo = $this->photoFields($input); }
        catch (DomainException $error) { throw new StoreProductValidation($error->getMessage(), 0, $error); }
        return $this->writeForOwnedSite($customerId, $serviceId, $actorId, [...self::CATALOG_TABLES, 'website_assets'], function (PDO $pdo, int $websiteId) use ($fields, $photo, $productId, $revision, $actorId, $customerId, $serviceId, $websiteIdentity, $authorize): array {
            if ($authorize !== null) $authorize();
            if ($websiteIdentity !== null && $websiteIdentity !== $websiteId) throw new StoreWritePermissionChanged('This form belongs to a different website.');
            $fields['website'] = $websiteId;
            $product = null;
            if ($productId !== null) {
                $product = $this->rows('SELECT revision,image_asset_id,image_alt_text FROM website_store_products WHERE id = :id AND website_id = :website' . $this->currentRead(),
                    ['id' => $productId, 'website' => $fields['website']])[0] ?? null;
                if ($product === null) {
                    throw new DomainException('Product draft unavailable.');
                }
                if ((int) $product['revision'] !== $revision) {
                    throw new StoreProductConflict('This product changed in another tab.');
                }
            }
            $fields['image'] = $photo['supplied'] ? $photo['id'] : ($product['image_asset_id'] ?? null);
            $fields['image_alt'] = $photo['supplied'] ? $photo['description'] : (string) ($product['image_alt_text'] ?? '');
            if ($photo['supplied'] && $photo['id'] !== null) {
                try { $reference = (new WebsiteMedia($this->app))->reference($customerId, $serviceId, $actorId, $photo['id'], true); }
                catch (DomainException $error) { throw new StoreProductValidation('Choose an available photo from this website’s Media library.', 0, $error); }
                if (!$reference['available']) { throw new StoreProductValidation('This photo is unavailable. Choose another image in Media or select No photo.'); }
            }
            if ($fields['image'] === null) { $fields['image_alt'] = ''; }
            try { $this->verifyAvailableSku($websiteId, $fields['sku'], $productId, null); }
            catch (DomainException $error) { throw new StoreProductValidation($error->getMessage(), 0, $error); }

            if ($productId === null) {
                $insert = $pdo->prepare('INSERT INTO website_store_products
                    (website_id, revision, name, sku, description, price_usd, available, image_asset_id, image_alt_text, created_at, updated_at)
                    VALUES (:website, 1, :name, :sku, :description, :price, :available, :image, :image_alt, NOW(), NOW())');
                $insert->execute($fields);
                $productId = (int) $pdo->lastInsertId();
            } else {
                $update = $pdo->prepare('UPDATE website_store_products SET name = :name, sku = :sku,
                    description = :description, price_usd = :price, available = :available, image_asset_id = :image, image_alt_text = :image_alt,
                    revision = revision + 1, updated_at = NOW()
                    WHERE website_id = :website AND id = :product AND revision = :revision');
                $update->execute($fields + ['product' => $productId, 'revision' => $revision]);
                if ($update->rowCount() !== 1) {
                    throw new StoreProductConflict('This product changed in another tab.');
                }
            }
            $this->app->audit()->log($actorId, 'store.product_draft_saved', 'website_store_product', $productId, [
                'website_id' => $fields['website'],
                'revision' => $revision + 1,
            ]);
            return ['service_id' => (string) $serviceId, 'product_id' => (string) $productId,
                'previous_revision' => (string) $revision, 'revision' => (string) ($revision + 1), 'values' => [
                    'name' => $fields['name'], 'sku' => $fields['sku'], 'description' => $fields['description'],
                    'price' => $fields['price'], 'available' => (string) $fields['available'],
                    'image_asset_id' => $fields['image'] === null ? '' : (string) $fields['image'], 'image_alt_text' => $fields['image_alt'],
                ]];
        });
    }

    /** @return array<string,mixed> */
    public function variantWorkspace(int $customerId, int $serviceId, int $productId, ?int $variantId, ?int $before, bool $list, bool $forQuote = false, string $stockFilter = '', string $search = ''): array
    {
        $context = $this->workspace($customerId, $serviceId, $productId);
        $variant = null;
        $variants = [];
        $nextBefore = null;
        if ($variantId !== null || $list) {
            $sql = 'SELECT v.id, v.revision, v.name, v.sku, v.stock_quantity, v.available
                FROM website_store_variants v
                INNER JOIN websites w ON w.id = v.website_id
                INNER JOIN services s ON s.id = w.service_id
                INNER JOIN plans p ON p.id = s.plan_id
                WHERE v.website_id = :website AND v.product_id = :product AND s.customer_id = :customer AND s.id = :service
                    AND s.service_type = \'website_hosting\' AND p.builder_enabled = 1 AND w.builder_enrolled = 1';
            $parameters = ['website' => (int) $context['website']['id'], 'product' => $productId, 'customer' => $customerId, 'service' => $serviceId];
            if ($variantId !== null) {
                $variant = $this->rows($sql . ' AND v.id = :variant', $parameters + ['variant' => $variantId])[0] ?? null;
                if ($variant === null) {
                    throw new DomainException('Product variant unavailable.');
                }
            } else {
                [$sql, $parameters] = $this->variantFilters($sql, $parameters, $stockFilter, $search, $forQuote,
                    $customerId, $serviceId, (int) $context['website']['id']);
                if ($before !== null) {
                    $sql .= ' AND v.id < :before';
                    $parameters['before'] = $before;
                }
                $variants = $this->rows($sql . ' ORDER BY v.id DESC LIMIT ' . (self::PAGE_SIZE + 1), $parameters);
                if (count($variants) > self::PAGE_SIZE) {
                    array_pop($variants);
                    $nextBefore = (int) $variants[self::PAGE_SIZE - 1]['id'];
                }
            }
        }
        $threshold = $list && !$forQuote ? $this->stockSettings($customerId, $serviceId, (int) $context['website']['id'])['low_stock_threshold'] : 0;
        return array_replace($context, ['variant' => $variant, 'variants' => $variants, 'before' => $before, 'nextBefore' => $nextBefore,
            'lowStockThreshold' => $threshold]);
    }

    /** Shared predicates keep worksheets and the native option list in agreement.
     * @param array<string,mixed> $parameters
     * @return array{string,array<string,mixed>}
     */
    private function variantFilters(string $sql, array $parameters, string $stockFilter, string $search, bool $forQuote,
        int $customerId, int $serviceId, int $websiteId, ?int $savedThreshold = null): array
    {
        if ($search !== '') {
            $pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $sql .= " AND (v.name LIKE :search_name ESCAPE '!' OR v.sku LIKE :search_sku ESCAPE '!')";
            $parameters['search_name'] = $pattern;
            $parameters['search_sku'] = $pattern;
        }
        if (!$forQuote && $stockFilter !== '') {
            $threshold = $savedThreshold ?? $this->stockSettings($customerId, $serviceId, $websiteId)['low_stock_threshold'];
            $sql .= match ($stockFilter) {
                'out' => ' AND v.available = 1 AND v.stock_quantity = 0',
                'low' => ' AND v.available = 1 AND v.stock_quantity > 0 AND v.stock_quantity <= :threshold',
                'unavailable' => ' AND v.available = 0',
                default => throw new DomainException('Unknown stock filter.'),
            };
            if ($stockFilter === 'low') { $parameters['threshold'] = $threshold; }
        }
        if ($forQuote) {
            $sql .= ' AND v.available = 1 AND v.stock_quantity > 0
                AND EXISTS (SELECT 1 FROM website_store_products d
                    WHERE d.id = v.product_id AND d.website_id = v.website_id AND d.available = 1)';
        }
        return [$sql, $parameters];
    }

    /** A bounded, read-only worksheet includes every matching option, independent of list pagination.
     * @return array<mixed>
     */
    public function stockCountWorksheet(int $customerId, int $serviceId, int $productId, int $actorId, string $stockFilter = '', string $search = ''): array
    {
        if (!in_array($stockFilter, ['', 'out', 'low', 'unavailable'], true)
            || !mb_check_encoding($search, 'UTF-8') || mb_strlen($search, 'UTF-8') > 80
            || preg_match('/[\x00-\x1F\x7F]/', $search) === 1) {
            throw new StoreProductValidation('Choose a stock status and a single search of 80 characters or fewer, without line breaks.');
        }
        $this->requireCurrentActor($actorId, $customerId, false);
        $context = $this->workspace($customerId, $serviceId, $productId);
        $websiteId = (int) $context['website']['id'];
        $sql = 'SELECT v.id, v.revision, v.name, v.sku, v.stock_quantity, v.available
            FROM website_store_variants v
            INNER JOIN websites w ON w.id = v.website_id
            INNER JOIN services s ON s.id = w.service_id
            INNER JOIN plans p ON p.id = s.plan_id
            WHERE v.website_id = :website AND v.product_id = :product AND s.customer_id = :customer AND s.id = :service
                AND s.service_type = \'website_hosting\' AND p.builder_enabled = 1 AND w.builder_enrolled = 1';
        $threshold = $this->stockSettings($customerId, $serviceId, $websiteId)['low_stock_threshold'];
        [$sql, $parameters] = $this->variantFilters($sql,
            ['website'=>$websiteId, 'product'=>$productId, 'customer'=>$customerId, 'service'=>$serviceId],
            $stockFilter, trim($search), false, $customerId, $serviceId, $websiteId, $threshold);
        $variants = $this->rows($sql . ' ORDER BY v.id DESC LIMIT ' . (StoreStockWorksheet::MAX_ROWS + 1), $parameters);
        if (count($variants) > StoreStockWorksheet::MAX_ROWS) {
            throw new StoreProductValidation('This worksheet has more than 5,000 matching variants. Narrow the name, SKU or stock filter and download again. No partial worksheet was downloaded.');
        }
        return $context + ['variants'=>$variants,
            'lowStockThreshold'=>$threshold,
            'recordedAt'=>gmdate('Y-m-d H:i:s') . ' UTC'];
    }

    /** @param array<mixed> $input */
    public function saveVariant(int $customerId, int $serviceId, int $productId, ?int $variantId, int $revision, array $input, int $actorId): int
    {
        $this->verifyRevision($variantId, $revision);
        $name = $this->plainText($input['name'] ?? null, 150, 'Shorten the variant name.');
        if ($name === '') {
            throw new DomainException('Enter a variant name, such as Blue or Large.');
        }
        $sku = $this->normalizeSku($input['sku'] ?? null);
        $quantity = $this->stockQuantity($input['stock_quantity'] ?? null);
        $available = $this->availability($input['available'] ?? null);

        return $this->writeForOwnedSite($customerId, $serviceId, $actorId, self::CATALOG_TABLES, function (PDO $pdo, int $websiteId) use (
            $productId, $variantId, $revision, $actorId, $name, $sku, $quantity, $available
        ): int {
            $target = ['website' => $websiteId, 'product' => $productId];
            if ($this->rows('SELECT id FROM website_store_products WHERE website_id = :website AND id = :product' . $this->currentRead(), $target) === []) {
                throw new DomainException('Product draft unavailable.');
            }
            $previousQuantity = null;
            if ($variantId !== null) {
                $variant = $this->rows('SELECT revision, stock_quantity FROM website_store_variants
                    WHERE website_id = :website AND product_id = :product AND id = :variant' . $this->currentRead(),
                    $target + ['variant' => $variantId])[0] ?? null;
                if ($variant === null) {
                    throw new DomainException('Product variant unavailable.');
                }
                if ((int) $variant['revision'] !== $revision) {
                    throw new StoreProductConflict('This variant changed in another tab.');
                }
                $previousQuantity = (int) $variant['stock_quantity'];
            }
            $this->verifyAvailableSku($websiteId, $sku, null, $variantId);
            $fields = $target + ['name' => $name, 'sku' => $sku, 'quantity' => $quantity, 'available' => $available];
            if ($variantId === null) {
                $insert = $pdo->prepare('INSERT INTO website_store_variants
                    (website_id, product_id, revision, name, sku, stock_quantity, available, created_at, updated_at)
                    VALUES (:website, :product, 1, :name, :sku, :quantity, :available, NOW(), NOW())');
                $insert->execute($fields);
                $variantId = (int) $pdo->lastInsertId();
            } else {
                $update = $pdo->prepare('UPDATE website_store_variants SET name = :name, sku = :sku,
                    stock_quantity = :quantity, available = :available, revision = revision + 1, updated_at = NOW()
                    WHERE website_id = :website AND product_id = :product AND id = :variant AND revision = :revision');
                $update->execute($fields + ['variant' => $variantId, 'revision' => $revision]);
                if ($update->rowCount() !== 1) {
                    throw new StoreProductConflict('This variant changed in another tab.');
                }
            }
            $this->app->audit()->log($actorId, 'store.variant_draft_saved', 'website_store_variant', $variantId, [
                'website_id' => $websiteId, 'product_id' => $productId, 'revision' => $revision + 1,
                'stock_quantity' => $quantity, 'previous_stock_quantity' => $previousQuantity,
            ]);
            return $variantId;
        });
    }

    /** Private retained inventory history; no stock or audit rows are modified.
     * @return array<mixed>
     */
    public function stockHistoryWorkspace(int $customerId, int $serviceId, int $productId, int $variantId, int $actorId, ?int $before = null, ?int $through = null): array
    {
        if (($before !== null && $before < 1) || ($through !== null && $through < 1)) throw new DomainException('Invalid history page.');
        $this->requireCurrentActor($actorId, $customerId, false);
        $context = $this->variantWorkspace($customerId, $serviceId, $productId, $variantId, null, false);
        $websiteId = (int) $context['website']['id'];
        // CASE prevents malformed legacy JSON from breaking the scoped read on either SQL engine.
        $document = "CASE WHEN JSON_VALID(a.context_json) THEN a.context_json ELSE '{}' END";
        $sql = 'SELECT a.id, a.context_json, a.created_at, u.name AS actor_name FROM audit_logs a
            LEFT JOIN users u ON u.id = a.actor_user_id AND u.customer_id = :actor_customer
            WHERE a.entity_type = \'website_store_variant\' AND a.entity_id = :variant
                AND a.action = \'store.variant_draft_saved\'
                AND CAST(JSON_EXTRACT(' . $document . ', \'$.website_id\') AS CHAR) = :website_context
                AND CAST(JSON_EXTRACT(' . $document . ', \'$.product_id\') AS CHAR) = :product_context';
        $parameters = ['actor_customer'=>$customerId, 'variant'=>$variantId,
            'website_context'=>(string) $websiteId, 'product_context'=>(string) $productId];
        if ($before !== null) { $sql .= ' AND a.id < :before'; $parameters['before'] = $before; }
        if ($through !== null) { $sql .= ' AND a.id <= :through'; $parameters['through'] = $through; }
        $records = $this->rows($sql . ' ORDER BY a.id DESC LIMIT ' . (self::PAGE_SIZE + 1), $parameters);
        $pinnedThrough = $through ?? CustomerSupportGrants::id($records[0]['id'] ?? null);
        $next = null;
        if (count($records) > self::PAGE_SIZE) {
            array_pop($records);
            $next = (int) $records[self::PAGE_SIZE - 1]['id'];
        }
        $history = [];
        foreach ($records as $record) {
            $entry = StoreStockHistoryEntry::fromRow($record, $websiteId, $productId);
            if ($entry !== null) $history[] = $entry;
        }
        return array_replace($context, ['history'=>$history, 'historyBefore'=>$before, 'historyThrough'=>$pinnedThrough, 'historyNextBefore'=>$next]);
    }

    /** @return array<mixed> */
    public function settingsWorkspace(int $customerId, int $serviceId): array
    {
        $context = $this->workspace($customerId, $serviceId);
        return $context + ['settings' => $this->stockSettings($customerId, $serviceId, (int) $context['website']['id'])];
    }

    /** @return array{revision:int,low_stock_threshold:int} */
    private function stockSettings(int $customerId, int $serviceId, int $websiteId): array
    {
        $setting = $this->rows('SELECT o.revision, o.low_stock_threshold
            FROM website_store_settings o
            INNER JOIN websites w ON w.id = o.website_id
            INNER JOIN services s ON s.id = w.service_id
            INNER JOIN plans p ON p.id = s.plan_id
            WHERE o.website_id = :website AND s.customer_id = :customer AND s.id = :service
                AND s.service_type = \'website_hosting\' AND p.builder_enabled = 1 AND w.builder_enrolled = 1',
            ['website' => $websiteId, 'customer' => $customerId, 'service' => $serviceId])[0] ?? [];
        return ['revision' => (int) ($setting['revision'] ?? 0), 'low_stock_threshold' => (int) ($setting['low_stock_threshold'] ?? 0)];
    }

    public const STOCK_QUANTITY_NOTICE = 'Enter a whole number of units from 0 to 2,147,483,647.';

    public function validateStockThreshold(mixed $input): int
    {
        return $this->stockQuantity($input);
    }

    public function saveStockThreshold(int $customerId, int $serviceId, int $revision, mixed $input, int $actorId, ?int $websiteIdentity = null, ?callable $authorize = null): int
    {
        if ($revision < 0 || $revision >= PHP_INT_MAX) {
            throw new DomainException('The settings version could not be verified.');
        }
        $threshold = $this->validateStockThreshold($input);
        return $this->writeForOwnedSite($customerId, $serviceId, $actorId, ['website_store_settings'], function (PDO $pdo, int $websiteId) use ($revision, $threshold, $actorId, $websiteIdentity, $authorize): int {
            if ($websiteIdentity !== null && $websiteIdentity !== $websiteId) {
                throw new StoreWritePermissionChanged('This website changed. Reopen its saved settings.');
            }
            if ($authorize !== null) { $authorize(); }
            $record = $this->rows('SELECT revision, low_stock_threshold FROM website_store_settings WHERE website_id = :website' . $this->currentRead(),
                ['website' => $websiteId])[0] ?? null;
            $previous = (int) ($record['low_stock_threshold'] ?? 0);
            $current = (int) ($record['revision'] ?? 0);
            if ($revision > $current || ($revision !== $current && ($websiteIdentity === null || $threshold !== $previous))) {
                throw new StoreSettingsConflict($current, $previous);
            }
            if ($threshold === $previous) {
                return $current;
            }
            $fields = ['website' => $websiteId, 'threshold' => $threshold];
            if ($record === null) {
                $insert = $pdo->prepare('INSERT INTO website_store_settings (website_id, revision, low_stock_threshold, updated_at)
                    VALUES (:website, 1, :threshold, NOW())');
                $insert->execute($fields);
            } else {
                $update = $pdo->prepare('UPDATE website_store_settings SET low_stock_threshold = :threshold,
                    revision = revision + 1, updated_at = NOW() WHERE website_id = :website AND revision = :revision');
                $update->execute($fields + ['revision' => $revision]);
                if ($update->rowCount() !== 1) {
                    throw new StoreProductConflict('These store settings changed in another tab.');
                }
            }
            $newRevision = $revision + 1;
            $this->app->audit()->log($actorId, 'store.stock_threshold_saved', 'website_store_settings', $websiteId, [
                'revision' => $newRevision, 'low_stock_threshold' => $threshold, 'previous_low_stock_threshold' => $previous,
            ]);
            return $newRevision;
        });
    }

    /** @param callable(PDO,int):int $save */
    public function writeCheckoutDraft(int $customerId, int $serviceId, int $actorId, callable $save): int
    {
        return $this->writeForOwnedSite(
            $customerId,
            $serviceId,
            $actorId,
            [...self::CATALOG_TABLES, 'website_store_checkout_drafts', 'customers'],
            $save,
        );
    }

    /** @template T
     * @param callable(PDO,int):T $save
     * @return T
     */
    public function writeEstimateWorkspace(int $customerId, int $serviceId, int $actorId, callable $save): mixed
    {
        return $this->writeForOwnedSite($customerId, $serviceId, $actorId,
            [...self::CATALOG_TABLES, 'customers', 'website_store_estimates', 'website_store_estimate_lines',
                'website_store_estimate_copies', 'website_store_estimate_copy_lines', 'website_store_estimate_operations'], $save);
    }

    /** Stock counts share the established actor/site lock order and add their receipt participant.
     * @template T
     * @param callable(PDO,int):T $save
     * @return T
     */
    public function stockCountWrite(int $customerId, int $serviceId, int $actorId, callable $save): mixed
    {
        return $this->writeForOwnedSite($customerId, $serviceId, $actorId,
            [...self::CATALOG_TABLES, 'website_store_stock_count_operations'], $save);
    }

    /** @template T
     * @param list<string> $tables
     * @param callable(PDO,int):T $save
     * @return T
     */
    private function writeForOwnedSite(int $customerId, int $serviceId, int $actorId, array $tables, callable $save): mixed
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver, ['mysql', 'sqlite'], true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('A transactional connection is required.');
        }
        try {
            if (!$pdo->beginTransaction()) {
                throw new RuntimeException('Store draft transaction could not begin.');
            }
            $this->verifyTables([...self::SITE_WRITE_TABLES, ...$tables], $driver === 'mysql');
            $this->requireCurrentActor($actorId, $customerId, $driver === 'mysql');
            $site = $this->ownedSite($customerId, $serviceId, $driver === 'mysql');
            $saved = $save($pdo, (int) $site['id']);
            if (!$pdo->commit()) {
                throw new RuntimeException('The store draft commit could not be confirmed.');
            }
            return $saved;
        } catch (Throwable $error) {
            $this->rollbackIfActive($pdo, $error);
            throw $error;
        }
    }

    private function requireCurrentActor(int $actorId, int $customerId, bool $lock): void
    {
        // Take the actor and role locks before the website lock, as in Paid Access.
        $actor = $this->rows(
            'SELECT id FROM users WHERE id = :actor AND customer_id = :customer AND is_active = 1' . ($lock ? ' FOR UPDATE' : ''),
            ['actor' => $actorId, 'customer' => $customerId],
        )[0] ?? null;
        $roles = $actor === null ? [] : array_column($this->rows(
            'SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :actor'
                . ($lock ? ' LOCK IN SHARE MODE' : ''),
            ['actor' => $actorId],
        ), 'name');
        if (!in_array('customer', $roles, true) || in_array('admin', $roles, true)) {
            throw new StoreWritePermissionChanged('Your website permissions changed. Return to the dashboard and reopen this website.');
        }
    }

    private function verifyRevision(?int $id, int $revision): void
    {
        if ($revision < 0 || $revision >= PHP_INT_MAX || ($id !== null && $id < 1)) {
            throw new DomainException('The draft version could not be verified.');
        }
        if ($id === null && $revision !== 0) {
            throw new StoreProductConflict('The draft version could not be verified.');
        }
    }

    private function verifyAvailableSku(int $websiteId, string $sku, ?int $productId, ?int $variantId): void
    {
        // All product and variant writes hold the same website row lock before checking both tables.
        $binding = ['website' => $websiteId, 'sku' => $sku];
        $products = $this->rows('SELECT id FROM website_store_products WHERE website_id = :website AND sku = :sku AND id <> :exclude' . $this->currentRead(),
            $binding + ['exclude' => $productId ?? 0]);
        $variants = $this->rows('SELECT id FROM website_store_variants WHERE website_id = :website AND sku = :sku AND id <> :exclude' . $this->currentRead(),
            $binding + ['exclude' => $variantId ?? 0]);
        if ($products !== [] || $variants !== []) {
            throw new DomainException('A product or variant already uses this SKU on this website.');
        }
    }

    private function currentRead(): string
    {
        return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    private function rollbackIfActive(PDO $pdo, Throwable $error): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('The store draft rollback could not be confirmed.', 0, $error);
        }
    }

    /** @return array<mixed> */
    private function ownedSite(int $customerId, int $serviceId, bool $lock = false): array
    {
        $site = $this->rows('SELECT w.id, w.name, w.theme_json, w.builder_enrolled, s.service_type, p.builder_enabled
            FROM websites w INNER JOIN services s ON s.id = w.service_id INNER JOIN plans p ON p.id = s.plan_id
            WHERE s.id = :service AND s.customer_id = :customer' . ($lock ? ' FOR UPDATE' : ''),
            ['service' => $serviceId, 'customer' => $customerId])[0] ?? null;
        if ($site === null || !BuilderEnrollmentPolicy::allows($site + ['website' => $site])) {
            throw new DomainException('Website products are unavailable.');
        }
        return $site;
    }

    /**
     * Review a proposed draft sheet against only this website. Preview performs no writes.
     * A future creation action must recheck the site and SKUs under the ordinary write lock.
     * @psalm-api The owner-only product worksheet review calls this.
     * @return array{site:array<mixed>,rows:list<array{line:int,name:string,sku:string,price:string,description:string,issue:?string}>,notice:string}
     */
    public function draftSheetPreview(int $customer, int $service, mixed $raw = null): array
    {
        $site = $this->ownedSite($customer, $service);
        if ($raw === null) {
            return ['site'=>$site, 'rows'=>[], 'notice'=>''];
        }
        try {
            $cells = StoreProductDraftSheet::parse($raw);
        } catch (StoreProductValidation $error) {
            return ['site'=>$site, 'rows'=>[], 'notice'=>$error->getMessage()];
        }

        $skuUses = [];
        $rows = [];
        foreach ($cells as $cell) {
            $line = $cell['line'];
            try {
                $draft = $this->fields($cell + ['available'=>'0']);
            } catch (DomainException $invalid) {
                $rows[] = ['line'=>$line, 'name'=>'', 'sku'=>'', 'price'=>'', 'description'=>'', 'issue'=>$invalid->getMessage()];
                continue;
            }
            $skuUses[$draft['sku']] = ($skuUses[$draft['sku']] ?? 0) + 1;
            $rows[] = ['line'=>$line, 'name'=>$draft['name'], 'sku'=>$draft['sku'], 'price'=>$draft['price'],
                'description'=>$draft['description'], 'issue'=>null];
        }
        $existing = [];
        if ($skuUses !== []) {
            $params = ['website'=>(int) $site['id']];
            $placeholders = [];
            foreach (array_map('strval', array_keys($skuUses)) as $index => $sku) {
                $parameter = 'sku' . $index;
                $placeholders[] = ':' . $parameter;
                $params[$parameter] = $sku;
            }
            $marks = implode(',', $placeholders);
            foreach (['website_store_products','website_store_variants'] as $table) {
                foreach ($this->rows("SELECT sku FROM $table WHERE website_id = :website AND UPPER(sku) IN ($marks)", $params) as $taken) {
                    if (is_string($taken['sku'] ?? null)) {
                        $existing[strtoupper($taken['sku'])] = true;
                    }
                }
            }
        }
        foreach ($rows as &$row) {
            if ($row['issue'] !== null) { continue; }
            if (($skuUses[$row['sku']] ?? 0) > 1) {
                $row['issue'] = 'This SKU appears more than once in the sheet.';
            } elseif (isset($existing[$row['sku']])) {
                $row['issue'] = 'A saved product or option in this Store already uses this SKU.';
            }
        }
        unset($row);
        return ['site'=>$site, 'rows'=>$rows, 'notice'=>''];
    }

    /** @param array<mixed> $input
     * @return array{name:string,sku:string,description:string,price:string,available:int}
     */
    private function fields(array $input): array
    {
        $name = $this->plainText($input['name'] ?? null, 150, 'Enter a product name under 150 bytes.');
        if ($name === '') {
            throw new DomainException('Enter a product name.');
        }
        $sku = $this->normalizeSku($input['sku'] ?? null);
        $description = $this->plainText($input['description'] ?? '', 4000, 'Shorten the product description.');
        $price = $input['price'] ?? null;
        if (!is_string($price)) {
            throw new DomainException('Enter a valid USD price, such as 19.99.');
        }
        try {
            $price = UsdAmount::decimal(trim($price), 'USD');
        } catch (RuntimeException $error) {
            throw new DomainException('Enter a valid USD price with up to two decimal places, such as 19.99.', 0, $error);
        }
        $available = $this->availability($input['available'] ?? null);
        return ['name' => $name, 'sku' => $sku, 'description' => $description, 'price' => $price, 'available' => $available];
    }

    /** Older forms that omit both photo fields keep the existing reference.
     * @param array<mixed> $input
     * @return array{supplied:bool,id:?int,description:string}
     */
    private function photoFields(array $input): array
    {
        $value = $input['image_asset_id'] ?? null;
        if ($value === null) { return ['supplied' => false, 'id' => null, 'description' => '']; }
        if (!is_string($value)) { throw new DomainException('Choose a photo from this website’s Media library.'); }
        $id = $value === '' ? null : filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) { throw new DomainException('Choose a photo from this website’s Media library.'); }
        $description = $this->plainText($input['image_alt_text'] ?? '', 255, 'Use a shorter photo description.');
        if (preg_match('/[\x00-\x1F\x7F]/', $description)) { throw new DomainException('Use a one-line photo description.'); }
        return ['supplied' => true, 'id' => $id, 'description' => $description];
    }

    private function normalizeSku(mixed $value): string
    {
        $sku = strtoupper($this->plainText($value, 64, 'Enter a SKU up to 64 characters.'));
        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]*\z/D', $sku)) {
            throw new DomainException('Use letters, numbers, dashes or underscores in the SKU, starting with a letter or number.');
        }
        return $sku;
    }

    private function availability(mixed $available): int
    {
        if (!in_array($available, ['0', '1'], true)) {
            throw new DomainException('Choose an availability option.');
        }
        return (int) $available;
    }

    private function stockQuantity(mixed $value): int
    {
        if (is_string($value) && strlen($value) <= 10 && preg_match('/\A[0-9]+\z/D', $value)) {
            $digits = ltrim($value, '0');
            $quantity = filter_var($digits === '' ? '0' : $digits, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => self::MAX_STOCK_QUANTITY],
            ]);
            if ($quantity !== false) {
                return $quantity;
            }
        }
        throw new DomainException(self::STOCK_QUANTITY_NOTICE);
    }

    private function plainText(mixed $value, int $limit, string $message): string
    {
        if (!is_string($value) || strlen($value) > $limit || !preg_match('//u', $value)
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new DomainException($message);
        }
        return trim($value);
    }

    /** @param list<string> $tables */
    private function verifyTables(array $tables, bool $verifyEngines): void
    {
        $pdo = $this->app->db()->pdo();
        foreach ($tables as $table) {
            $probe = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
            if (!$probe instanceof PDOStatement) {
                throw new RuntimeException('Product draft tables could not be verified.');
            }
            $probe->closeCursor();
        }
        if ($verifyEngines) {
            $names = implode(',', array_map(static fn (string $table): string => "'" . $table . "'", $tables));
            $probe = $pdo->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $names . ')');
            if (!$probe instanceof PDOStatement) {
                throw new RuntimeException('Product draft storage engines could not be verified.');
            }
            $engines = $probe->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($tables as $table) {
                if (strtolower((string) ($engines[$table] ?? '')) !== 'innodb') {
                    throw new RuntimeException('Product draft tables must use InnoDB.');
                }
            }
        }
    }

    /** @param array<string,int|string> $parameters
     * @return list<array<mixed>>
     */
    private function rows(string $sql, array $parameters): array
    {
        $query = $this->app->db()->pdo()->prepare($sql);
        $query->execute($parameters);
        return array_values($query->fetchAll(PDO::FETCH_ASSOC));
    }
}
