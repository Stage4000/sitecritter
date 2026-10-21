<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;

class CatalogService
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @return array<mixed>
     */
    public function listPlans(): array
    {
        $statement = $this->app->db()->query(
            'SELECT p.id AS product_id, p.name AS product_name, p.service_type, p.is_active,
                    pl.id, pl.name, pl.price_monthly, pl.currency, pl.storage_gb, pl.email_accounts, pl.builder_enabled
             FROM plans pl
             INNER JOIN products p ON p.id = pl.product_id
             WHERE p.is_active = 1 AND pl.is_active = 1
             ORDER BY pl.price_monthly ASC, pl.id ASC'
        );

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<mixed> $input
     */
    public function createProductWithPlan(array $input, ?int $actorUserId): void
    {
        $price = UsdAmount::decimal($input['price_monthly'] ?? null, array_key_exists('currency', $input) ? $input['currency'] : 'USD');
        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            $productStatement = $pdo->prepare(
                'INSERT INTO products (name, description, service_type, is_active, created_at, updated_at)
                 VALUES (:name, :description, :service_type, 1, NOW(), NOW())'
            );
            $productStatement->execute([
                'name' => trim((string) $input['product_name']),
                'description' => trim((string) $input['description']),
                'service_type' => trim((string) $input['service_type']),
            ]);

            $productId = (int) $pdo->lastInsertId();

            $planStatement = $pdo->prepare(
                'INSERT INTO plans
                    (product_id, name, price_monthly, currency, storage_gb, email_accounts, builder_enabled, is_active, created_at, updated_at)
                 VALUES
                    (:product_id, :name, :price_monthly, :currency, :storage_gb, :email_accounts, :builder_enabled, 1, NOW(), NOW())'
            );
            $planStatement->execute([
                'product_id' => $productId,
                'name' => trim((string) $input['plan_name']),
                'price_monthly' => $price,
                'currency' => 'USD',
                'storage_gb' => (int) $input['storage_gb'],
                'email_accounts' => (int) $input['email_accounts'],
                'builder_enabled' => !empty($input['builder_enabled']) ? 1 : 0,
            ]);

            $planId = (int) $pdo->lastInsertId();

            $this->app->audit()->log($actorUserId, 'catalog.product_created', 'product', $productId, [
                'plan_id' => $planId,
                'service_type' => trim((string) $input['service_type']),
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }
}
