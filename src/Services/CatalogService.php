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
                    pl.id, pl.name, pl.price_monthly, pl.billing_model, pl.billing_unit_amount, pl.currency, pl.storage_gb, pl.email_accounts, pl.builder_enabled
             FROM plans pl
             INNER JOIN products p ON p.id = pl.product_id
             WHERE p.is_active = 1 AND pl.is_active = 1
             ORDER BY COALESCE(pl.billing_unit_amount, pl.price_monthly) ASC, pl.id ASC'
        );

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<mixed> $input
     */
    public function createProductWithPlan(array $input, ?int $actorUserId): void
    {
        $type = $input['service_type'] ?? null;
        if (!in_array($type, ['website_hosting', 'email_service', 'domain_service'], true)) {
            throw new \RuntimeException('Choose a supported service type.');
        }
        $currency = array_key_exists('currency', $input) ? $input['currency'] : 'USD';
        $model = match ($type) {
            'email_service' => RecurringPrice::EMAIL,
            'domain_service' => RecurringPrice::DOMAIN,
            default => null,
        };
        $unit = null;
        $mailboxes = (int) ($input['email_accounts'] ?? 0);
        if ($model !== null && ($actorUserId !== null || array_key_exists('billing_unit_amount', $input))) {
            $unit = RecurringPrice::line($input['billing_unit_amount'] ?? null, $currency, 1)['unit'];
            $mailboxes = $model === RecurringPrice::EMAIL ? RecurringPrice::seats($input['email_accounts'] ?? null) : 0;
            if ($model === RecurringPrice::EMAIL) {
                RecurringPrice::line($unit, $currency, $mailboxes);
            }
            // Do not pass the annual/unit amount off as a legacy monthly plan.
            $price = '0.00';
        } else {
            if ($model === null && array_key_exists('billing_unit_amount', $input)) {
                throw new \RuntimeException('Website hosting uses a monthly plan price.');
            }
            $price = UsdAmount::decimal($input['price_monthly'] ?? null, $currency);
            $model = null;
        }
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
                'service_type' => $type,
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
                'email_accounts' => $mailboxes,
                'builder_enabled' => $type === 'website_hosting' && !empty($input['builder_enabled']) ? 1 : 0,
            ]);

            $planId = (int) $pdo->lastInsertId();
            if ($model !== null) {
                $term = $pdo->prepare('UPDATE plans SET billing_model = :model, billing_unit_amount = :amount WHERE id = :id');
                $term->execute(['model' => $model, 'amount' => $unit, 'id' => $planId]);
                if ($term->rowCount() !== 1) {
                    throw new \RuntimeException('Plan pricing could not be recorded.');
                }
            }

            $this->app->audit()->log($actorUserId, 'catalog.product_created', 'product', $productId, [
                'plan_id' => $planId,
                'service_type' => $type,
                'billing_model' => $model,
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }
}
