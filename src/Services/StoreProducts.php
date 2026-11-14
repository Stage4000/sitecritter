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
    private const TABLES = ['website_store_products', 'websites', 'services', 'plans', 'audit_logs'];
    private const PAGE_SIZE = 25;

    public function __construct(private readonly Application $app)
    {
    }

    /** @return array<mixed> */
    public function workspace(int $customerId, int $serviceId, ?int $productId = null, ?int $before = null, bool $list = false): array
    {
        $site = $this->ownedSite($customerId, $serviceId);
        $websiteId = (int) $site['id'];
        $product = null;
        $products = [];
        $nextBefore = null;
        if ($productId !== null || $list) {
            $sql = 'SELECT d.id, d.revision, d.name, d.sku, d.description, d.price_usd, d.available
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

    /** @param array<mixed> $input */
    public function saveDraft(int $customerId, int $serviceId, ?int $productId, int $revision, array $input, int $actorId): int
    {
        if ($revision < 0 || $revision >= PHP_INT_MAX || ($productId !== null && $productId < 1)) {
            throw new DomainException('The draft version could not be verified.');
        }
        $fields = $this->fields($input);
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($pdo->inTransaction() || !in_array($driver, ['mysql', 'sqlite'], true)
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new RuntimeException('A transactional connection is required.');
        }

        try {
            if (!$pdo->beginTransaction()) {
                throw new RuntimeException('Product draft transaction could not begin.');
            }
            $this->verifyTables($driver === 'mysql');
            $site = $this->ownedSite($customerId, $serviceId, $driver === 'mysql');
            $fields['website'] = (int) $site['id'];
            if ($productId !== null) {
                $product = $this->rows('SELECT revision FROM website_store_products WHERE id = :id AND website_id = :website',
                    ['id' => $productId, 'website' => $fields['website']])[0] ?? null;
                if ($product === null) {
                    throw new DomainException('Product draft unavailable.');
                }
                if ((int) $product['revision'] !== $revision) {
                    throw new StoreProductConflict('This product changed in another tab.');
                }
            } elseif ($revision !== 0) {
                throw new StoreProductConflict('The draft version could not be verified.');
            }

            $duplicate = $this->rows('SELECT id FROM website_store_products WHERE website_id = :website AND sku = :sku',
                ['website' => $fields['website'], 'sku' => $fields['sku']])[0] ?? null;
            if ($duplicate !== null && (int) $duplicate['id'] !== $productId) {
                throw new DomainException('A product draft already uses this SKU on this website.');
            }

            if ($productId === null) {
                $insert = $pdo->prepare('INSERT INTO website_store_products
                    (website_id, revision, name, sku, description, price_usd, available, created_at, updated_at)
                    VALUES (:website, 1, :name, :sku, :description, :price, :available, NOW(), NOW())');
                $insert->execute($fields);
                $productId = (int) $pdo->lastInsertId();
            } else {
                $update = $pdo->prepare('UPDATE website_store_products SET name = :name, sku = :sku,
                    description = :description, price_usd = :price, available = :available,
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
            if (!$pdo->commit()) {
                throw new RuntimeException('The product draft commit could not be confirmed.');
            }
            return $productId;
        } catch (Throwable $error) {
            $this->rollbackIfActive($pdo, $error);
            throw $error;
        }
    }

    private function rollbackIfActive(PDO $pdo, Throwable $error): void
    {
        if ($pdo->inTransaction() && !$pdo->rollBack()) {
            throw new RuntimeException('The product draft rollback could not be confirmed.', 0, $error);
        }
    }

    /** @return array<mixed> */
    private function ownedSite(int $customerId, int $serviceId, bool $lock = false): array
    {
        $site = $this->rows('SELECT w.id, w.name, w.builder_enrolled, s.service_type, p.builder_enabled
            FROM websites w INNER JOIN services s ON s.id = w.service_id INNER JOIN plans p ON p.id = s.plan_id
            WHERE s.id = :service AND s.customer_id = :customer' . ($lock ? ' FOR UPDATE' : ''),
            ['service' => $serviceId, 'customer' => $customerId])[0] ?? null;
        if ($site === null || !BuilderEnrollmentPolicy::allows($site + ['website' => $site])) {
            throw new DomainException('Website products are unavailable.');
        }
        return $site;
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
        $sku = strtoupper($this->plainText($input['sku'] ?? null, 64, 'Enter a SKU up to 64 characters.'));
        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]*\z/D', $sku)) {
            throw new DomainException('Use letters, numbers, dashes or underscores in the SKU, starting with a letter or number.');
        }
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
        $available = $input['available'] ?? null;
        if (!in_array($available, ['0', '1'], true)) {
            throw new DomainException('Choose the availability shown in the preview.');
        }
        return ['name' => $name, 'sku' => $sku, 'description' => $description, 'price' => $price, 'available' => (int) $available];
    }

    private function plainText(mixed $value, int $limit, string $message): string
    {
        if (!is_string($value) || strlen($value) > $limit || !preg_match('//u', $value)
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new DomainException($message);
        }
        return trim($value);
    }

    private function verifyTables(bool $verifyEngines): void
    {
        $pdo = $this->app->db()->pdo();
        foreach (self::TABLES as $table) {
            $probe = $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
            if (!$probe instanceof PDOStatement) {
                throw new RuntimeException('Product draft tables could not be verified.');
            }
            $probe->closeCursor();
        }
        if ($verifyEngines) {
            $names = implode(',', array_map(static fn (string $table): string => "'" . $table . "'", self::TABLES));
            $probe = $pdo->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . $names . ')');
            if (!$probe instanceof PDOStatement) {
                throw new RuntimeException('Product draft storage engines could not be verified.');
            }
            $engines = $probe->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach (self::TABLES as $table) {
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
