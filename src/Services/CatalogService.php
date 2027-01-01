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

    /** Public navigation hint only; pricing and ordering always use the current catalog. */
    public static function signupPlanId(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $value) === 1 ? $value : null;
    }

    /**
     * Use the same public rates as the homepage for both the current hint and its alternatives.
     * Approval-only offers contribute generic guidance even when their ID was requested directly.
     *
     * @return array{selected:array<mixed>|null,alternatives:list<array<mixed>>,approval:bool}|null
     */
    public function signupWebsitePlan(mixed $value): ?array
    {
        $id = self::signupPlanId($value);
        if ($id === null) return null;

        $comparison = PublicPlanComparison::fromPlans($this->listPlans());
        $selected = null;
        $alternatives = [];
        foreach ($comparison['websites'] as $offer) {
            if ((string) $offer['id'] === $id) {
                $selected = $offer;
            } else {
                $alternatives[] = $offer;
            }
        }
        return ['selected' => $selected, 'alternatives' => $alternatives, 'approval' => $comparison['approval']];
    }

    /**
     * @return array<mixed>
     */
    public function listPlans(?int $customerId = null): array
    {
        $policy = new RawHostingPurchasePolicy($this->app);
        return array_values(array_filter($this->activePlans(),
            static fn (array $plan): bool => $policy->visible($plan, $customerId)));
    }

    /**
     * Keep ordinary offers available to staff for editing or retirement, even when sales are held.
     *
     * @return list<array<string, mixed>>
     */
    public function plansForManagement(bool $reviewDomainRates = false): array
    {
        $policy = new RawHostingPurchasePolicy($this->app);
        $plans = [];
        $incomplete = [];
        foreach ($this->activePlans() as $plan) {
            if ($policy->restricted($plan)) {
                $incomplete[(int) $plan['product_id']] = true;
            } else {
                $plans[] = $plan;
            }
        }
        foreach ($plans as $index => $plan) {
            if (isset($incomplete[(int) $plan['product_id']])) {
                $plans[$index]['removal_unavailable'] = true;
            }
        }
        if (!$reviewDomainRates || !in_array(RecurringPrice::DOMAIN, array_column($plans, 'billing_model'), true)) {
            return $plans;
        }

        return (new AnnualDomainOffers($this->app))->withRenewalNotes($plans);
    }

    /** @return array<array<string, mixed>> */
    private function activePlans(): array
    {
        $statement = $this->app->db()->query(
            'SELECT p.id AS product_id, p.name AS product_name, p.description AS product_description, p.service_type, p.is_active,
                    pl.id, pl.name, pl.price_monthly, pl.billing_model, pl.billing_unit_amount, pl.currency, pl.storage_gb, pl.email_accounts, pl.builder_enabled, pl.free_website_signup, pl.raw_hosting_pilot
             FROM plans pl
             INNER JOIN products p ON p.id = pl.product_id
             WHERE p.is_active = 1 AND pl.is_active = 1
             ORDER BY COALESCE(pl.billing_unit_amount, pl.price_monthly) ASC, pl.id ASC'
        );

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function canBrowseBusinessEmail(int $customerId): bool
    {
        if ($this->app->services()->listActiveHostingParentsForCustomer($customerId) === []) {
            return false;
        }
        return in_array('email_service', array_column($this->listPlans($customerId), 'service_type'), true);
    }

    /** @param array<mixed> $plan */
    public static function productEditVersion(array $plan): string
    {
        return hash('sha256', serialize([
            (string) $plan['product_id'], (string) $plan['id'], (string) $plan['product_name'],
            (string) ($plan['product_description'] ?? ''), (string) $plan['name'], (string) $plan['service_type'],
            $plan['billing_model'] ?? null, (string) ($plan['billing_unit_amount'] ?? $plan['price_monthly']),
            (string) $plan['currency'], (string) $plan['email_accounts'],
        ]));
    }

    /** @param array<string,mixed> $input */
    public function updateProductPlan(int $planId, array $input, int $actorId): bool
    {
        $productName = self::editorText($input['product_name'] ?? null, 255, true);
        $description = self::editorText($input['description'] ?? null, 2000, false);
        $planName = self::editorText($input['plan_name'] ?? null, 255, true);
        $version = $input['edit_version'] ?? null;
        if (!is_string($version) || preg_match('/\A[a-f0-9]{64}\z/D', $version) !== 1 || !is_string($input['price'] ?? null)) {
            throw new \RuntimeException('Reload the product and submit a valid price.');
        }

        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new \RuntimeException('Product editing requires transactional catalog storage.');
        }

        try {
            $engineCount = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                AND TABLE_NAME IN ('products','plans','platform_owner','platform_super_admin_grants','users','roles','user_roles','audit_logs')");
            if (!$engineCount instanceof \PDOStatement || (int) $engineCount->fetchColumn() !== 8 || PlatformSuperAdmin::ownerId($pdo, true) === null
                || (new PlatformSuperAdmin($this->app))->currentAccess() === null
                || PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null) !== $actorId) {
                throw new \RuntimeException('Product editing is not currently authorized.');
            }
            $statement = $pdo->prepare('SELECT p.id AS product_id, p.name AS product_name, p.description AS product_description,
                    p.service_type, pl.id, pl.name, pl.price_monthly, pl.billing_model, pl.billing_unit_amount, pl.currency, pl.email_accounts, pl.free_website_signup
                FROM plans pl INNER JOIN products p ON p.id = pl.product_id
                WHERE pl.id = ? AND pl.is_active = 1 AND p.is_active = 1 FOR UPDATE');
            $statement->execute([$planId]);
            $plan = $statement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($plan) || !hash_equals(self::productEditVersion($plan), $version)) {
                throw new \RuntimeException('This plan changed or is no longer available. Reload before editing.');
            }

            $model = $plan['billing_model'];
            $type = $plan['service_type'];
            $priceColumn = 'price_monthly';
            if ($model === null && $plan['billing_unit_amount'] === null) {
                $price = UsdAmount::decimal($input['price'], $plan['currency']);
            } elseif ($model === RecurringPrice::EMAIL && $type === 'email_service') {
                $price = RecurringPrice::line($input['price'], $plan['currency'], RecurringPrice::seats($plan['email_accounts']))['unit'];
                $priceColumn = 'billing_unit_amount';
            } elseif ($model === RecurringPrice::DOMAIN && $type === 'domain_service') {
                $price = RecurringPrice::line($input['price'], $plan['currency'], 1)['unit'];
                $priceColumn = 'billing_unit_amount';
            } else {
                throw new \RuntimeException('This plan has billing terms that cannot be edited here.');
            }

            if (FreeWebsiteSignup::eligible($plan) && $price !== '0.00') {
                throw new \RuntimeException('Create a separate paid plan instead of changing a free website plan.');
            }

            $changed = [];
            if ($productName !== $plan['product_name']) { $changed[] = 'product_name'; }
            if ($description !== (string) $plan['product_description']) { $changed[] = 'description'; }
            if ($planName !== $plan['name']) { $changed[] = 'plan_name'; }
            if ($price !== (string) $plan[$priceColumn]) { $changed[] = 'price'; }
            if ($changed === []) {
                $pdo->rollBack();
                return false;
            }
            if (in_array('product_name', $changed, true) || in_array('description', $changed, true)) {
                $pdo->prepare('UPDATE products SET name = ?, description = ?, updated_at = NOW() WHERE id = ?')
                    ->execute([$productName, $description, $plan['product_id']]);
            }
            if (in_array('plan_name', $changed, true) || in_array('price', $changed, true)) {
                $pdo->prepare("UPDATE plans SET name = ?, {$priceColumn} = ?, updated_at = NOW() WHERE id = ?")
                    ->execute([$planName, $price, $planId]);
            }
            $this->app->audit()->log($actorId, 'catalog.product_updated', 'product', (int) $plan['product_id'], [
                'plan_id' => $planId,
                'billing_model' => $model,
                'service_type' => $type,
                'changed_fields' => $changed,
                'rate_before_usd' => (string) $plan[$priceColumn],
                'rate_usd' => $price,
            ]);
            if (!$pdo->commit()) {
                throw new \RuntimeException('Product changes could not be confirmed.');
            }
            return true;
        } catch (\Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }

    /**
     * Bind the confirmation to the saved plan names and IDs shown to the owner.
     * Price sorting in the directory can differ from the database lock order.
     *
     * @param array<mixed> $product
     * @param list<array<mixed>> $plans
     */
    public static function productRemovalVersion(array $product, array $plans): string
    {
        $names = [];
        foreach ($plans as $plan) {
            $names[(int) $plan['id']] = (string) $plan['name'];
        }
        ksort($names, SORT_NUMERIC);
        return hash('sha256', serialize([
            (string) $product['product_id'], (string) $product['product_name'],
            (string) ($product['product_description'] ?? ''), (string) $product['service_type'], $names,
        ]));
    }

    public function removeProductFromSale(int $productId, string $version, int $actorId): void
    {
        if (preg_match('/\A[a-f0-9]{64}\z/D', $version) !== 1) {
            throw new \RuntimeException('Reload the product before removing it.');
        }
        $pdo = $this->app->db()->pdo();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new \RuntimeException('Product removal requires transactional catalog storage.');
        }

        try {
            $engineCount = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND ENGINE = 'InnoDB'
                AND TABLE_NAME IN ('products','plans','platform_owner','platform_super_admin_grants','users','roles','user_roles','audit_logs')");
            if (!$engineCount instanceof \PDOStatement || (int) $engineCount->fetchColumn() !== 8
                || PlatformSuperAdmin::ownerId($pdo, true) === null
                || (new PlatformSuperAdmin($this->app))->currentAccess() === null
                || PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null) !== $actorId) {
                throw new \RuntimeException('Product removal is not currently authorized.');
            }
            $query = $pdo->prepare('SELECT id AS product_id, name AS product_name, description AS product_description, service_type
                FROM products WHERE id = ? AND is_active = 1 FOR UPDATE');
            $query->execute([$productId]);
            $product = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($product)) {
                throw new \RuntimeException('This product changed or is already removed. Reload the catalog before trying again.');
            }
            $query = $pdo->prepare('SELECT id, name, raw_hosting_pilot FROM plans
                WHERE product_id = ? AND is_active = 1 ORDER BY id FOR UPDATE');
            $query->execute([$productId]);
            $plans = [];
            $policy = new RawHostingPurchasePolicy($this->app);
            while (($plan = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
                if ($policy->restricted($plan)) {
                    throw new \RuntimeException('This product includes plans outside the directory. Removal is unavailable.');
                }
                $plans[] = $plan;
            }
            if ($plans === [] || !hash_equals(self::productRemovalVersion($product, $plans), $version)) {
                throw new \RuntimeException('The plans available for removal changed. Review the current plans before trying again.');
            }
            $query = $pdo->prepare('UPDATE products SET is_active = 0, updated_at = NOW() WHERE id = ? AND is_active = 1');
            $query->execute([$productId]);
            if ($query->rowCount() !== 1) {
                throw new \RuntimeException('The product could not be removed.');
            }
            // Preserve product, plan, order, service and recurring snapshots.
            $this->app->audit()->log($actorId, 'catalog.product_removed_from_sale', 'product', $productId, [
                'plan_ids' => array_map('intval', array_column($plans, 'id')),
            ]);
            if (!$pdo->commit()) {
                throw new \RuntimeException('The change could not be confirmed. Reload the catalog before retrying.');
            }
        } catch (\Throwable $error) {
            self::rollbackIfOpen($pdo);
            throw $error;
        }
    }

    /** Re-read mutable transaction state after a statement or commit failure. */
    private static function rollbackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    private static function editorText(mixed $value, int $limit, bool $required): string
    {
        if (!is_string($value) || strlen($value) > $limit || preg_match('//u', $value) !== 1
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1 || ($required && trim($value) === '')) {
            throw new \RuntimeException('Enter valid product and plan details within the stated limits.');
        }
        return trim($value);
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
        $freeSignup = ($input['free_website_signup'] ?? null) === '1';
        if ($freeSignup && ($type !== 'website_hosting' || $price !== '0.00' || $currency !== 'USD')) {
            throw new \RuntimeException('Free signup requires a $0.00 USD website hosting plan.');
        }
        $pdo = $this->app->db()->pdo();
        $pdo->beginTransaction();

        try {
            if ($freeSignup && ($actorUserId === null || PlatformSuperAdmin::ownerId($pdo, true) === null
                || (new PlatformSuperAdmin($this->app))->currentAccess() === null
                || PlatformSuperAdmin::id($this->app->auth()->user()['id'] ?? null) !== $actorUserId)) {
                throw new \RuntimeException('Super admin access is required to offer free website signup.');
            }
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
            if ($freeSignup) {
                $pdo->prepare('UPDATE plans SET free_website_signup = 1 WHERE id = ?')->execute([$planId]);
            }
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
                'rate_usd' => $unit ?? $price,
            ]);

            $pdo->commit();
        } catch (\Throwable $throwable) {
            $pdo->rollBack();
            throw $throwable;
        }
    }
}
