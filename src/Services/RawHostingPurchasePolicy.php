<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** A dedicated paid-only pilot offer, invisible and unavailable by default. */
final class RawHostingPurchasePolicy
{
    // USD Stripe minimum for the existing one-time card checkout.
    public const MIN_CARD_CENTS = 50;

    public function __construct(private readonly Application $app) {}

    /**
     * Existing pilot plans remain private if the selected configuration changes.
     * @param array<mixed> $plan
     */
    public function restricted(array $plan): bool
    {
        $configured = $this->configuredPlanId();
        return self::marked($plan) || ($configured !== null && (int) ($plan['id'] ?? 0) === $configured);
    }

    /** @param array<mixed> $plan */
    private static function marked(array $plan): bool
    {
        return in_array($plan['raw_hosting_pilot'] ?? null, [1, '1', true], true);
    }

    private function configuredPlanId(): ?int
    {
        return PlatformSuperAdmin::id($this->app->config('billing.raw_hosting_pilot_plan_id'));
    }

    /**
     * Read-only offer configuration for the direct staff customer screen.
     * A configured offer is not proof of activation or native runtime acceptance.
     */
    public function staffOfferState(): string
    {
        $actor = $this->app->auth()->user();
        if (!PlatformSuperAdmin::isDirectSession() || !in_array('admin', $actor['roles'] ?? [], true)) {
            return 'unknown';
        }
        if ($this->app->config('billing.raw_hosting_pilot_sales_enabled', false) !== true) {
            return 'paused';
        }
        $planId = $this->configuredPlanId();
        if ($planId === null) {
            return 'plan_unavailable';
        }
        try {
            $query = $this->app->db()->pdo()->prepare('SELECT pl.*, p.service_type
                FROM plans pl JOIN products p ON p.id = pl.product_id
                WHERE pl.id = ? AND pl.is_active = 1 AND p.is_active = 1');
            $query->execute([$planId]);
            $plan = $query->fetch(PDO::FETCH_ASSOC);
            if (!is_array($plan)) {
                return 'plan_inactive_or_missing';
            }
            $blocker = $this->offerBlocker($plan);
            if ($blocker !== null) {
                return $blocker;
            }
            return $this->app->billing()->stripeSettlementConfigured() ? 'configured' : 'settlement_unavailable';
        } catch (\PDOException) {
            return 'unknown';
        }
    }

    /**
     * Only new, ordinary offers. A historical hosting plan does not establish
     * that this installation can take on another custom website. This check
     * neither designates a pilot plan nor grants access to one.
     *
     * @param array<mixed> $plan
     */
    public function allowsStandardOffer(array $plan): bool
    {
        if ($this->restricted($plan)) {
            return false;
        }
        return $this->supportsStandardPlan($plan);
    }

    /**
     * Both checks are required before starting a billing clock. A normal
     * website adapter cannot stand in for trial acceptance, and a trial-aware
     * preparation broker is still held for delivery.
     * @param array<mixed> $plan
     */
    public function allowsTrialOffer(array $plan): bool
    {
        return ($plan['service_type'] ?? null) === 'website_hosting'
            && $this->allowsStandardOffer($plan)
            && $this->app->hostingRuntime()->trialPolicyAccepted();
    }

    /** @param array<mixed> $plan */
    private function supportsStandardPlan(array $plan): bool
    {
        if (($plan['service_type'] ?? null) !== 'website_hosting') {
            return true;
        }
        // A Builder option is not an existing enrolled site. Both plans start
        // with the same website provisioning job. Broker preparation currently
        // ends at runtime_ready with delivery held.
        $runtime = $this->app->hostingRuntime();
        if ($runtime->usesBrokerPreparation()) {
            return false;
        }
        return match ($plan['builder_enabled'] ?? null) {
            1, '1', true => $runtime->capabilities()->supports('provision'),
            0, '0', false => $this->runtimeBlocker() === null,
            default => false,
        };
    }

    /** @param array<mixed> $plan */
    public function visible(array $plan, ?int $customerId): bool
    {
        if (!$this->restricted($plan)) {
            if (($plan['service_type'] ?? null) === 'website_hosting' && !empty($plan['builder_enabled'])
                && !FreeWebsiteSignup::eligible($plan)) {
                try {
                    $price = RecurringPrice::forOrder($plan, null);
                    if (UsdAmount::minorUnits($price['total'], $plan['currency']) < self::MIN_CARD_CENTS) {
                        return false;
                    }
                } catch (RuntimeException) {
                    return false;
                }
            }
            return $this->supportsStandardPlan($plan);
        }
        if ($customerId === null || !$this->offerReady($plan) || !$this->app->billing()->stripeSettlementConfigured()) {
            return false;
        }
        try {
            return $this->approvedActiveCustomer($this->app->db()->pdo(), $customerId, '');
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Recheck the approval and offer with the same customer lock used to revoke approval.
     * The caller has already locked the latest plan and has not created any billing rows.
     * @param array<mixed> $plan
     */
    public function assertMayOrder(PDO $pdo, array $plan, int $customerId, string $lock): void
    {
        try {
            if ($pdo->inTransaction() && $this->offerReady($plan)
                && $this->app->billing()->stripeSettlementConfigured()
                && $this->approvedActiveCustomer($pdo, $customerId, $lock)) {
                return;
            }
        } catch (\PDOException) {
            // Avoid exposing installation state and SQL diagnostics to customers.
        }
        throw new RuntimeException('The selected hosting plan is not available.');
    }

    /** @param array<mixed> $plan */
    private function offerReady(array $plan): bool
    {
        return $this->offerBlocker($plan) === null;
    }

    /**
     * Fixed, non-sensitive categories shared by catalog admission and staff review.
     * @param array<mixed> $plan
     * @return 'plan_not_eligible'|'unsupported_price'|'runtime_recovery_unavailable'|'runtime_operations_unavailable'|null
     */
    private function offerBlocker(array $plan): ?string
    {
        if (!self::marked($plan) || (int) ($plan['id'] ?? 0) !== $this->configuredPlanId()
            || $this->app->config('billing.raw_hosting_pilot_sales_enabled', false) !== true
            || !PlatformSuperAdmin::isDirectSession()
            || ($plan['service_type'] ?? null) !== 'website_hosting'
            || !in_array($plan['builder_enabled'] ?? null, [0, '0', false], true)
            || !in_array($plan['free_website_signup'] ?? null, [0, '0', false], true)) {
            return 'plan_not_eligible';
        }
        // Do not advertise an offer the existing invoice rules cannot price.
        try {
            $quote = RecurringPrice::forOrder($plan, null);
            if (UsdAmount::minorUnits($quote['total'], $plan['currency']) < self::MIN_CARD_CENTS) return 'unsupported_price';
        } catch (RuntimeException) {
            return 'unsupported_price';
        }
        return $this->runtimeBlocker();
    }

    /** @return 'runtime_recovery_unavailable'|'runtime_operations_unavailable'|null */
    private function runtimeBlocker(): ?string
    {
        $runtime = $this->app->hostingRuntime()->capabilities();
        if (!$runtime->filesRecovery || !$runtime->databaseRecovery) {
            return 'runtime_recovery_unavailable';
        }
        foreach (['provision', 'suspend', 'reactivate'] as $operation) {
            if (!$runtime->supports($operation)) {
                return 'runtime_operations_unavailable';
            }
        }
        return null;
    }

    private function approvedActiveCustomer(PDO $pdo, int $customerId, string $lock): bool
    {
        $customer = $pdo->prepare('SELECT status FROM customers WHERE id = ?' . $lock);
        $customer->execute([$customerId]);
        if ($customer->fetchColumn() !== 'active') {
            return false;
        }
        // Use a current read under MySQL rather than a pre-lock repeatable-read snapshot.
        $approval = $pdo->prepare('SELECT 1 FROM customer_raw_hosting_access WHERE customer_id = ?' . $lock);
        $approval->execute([$customerId]);
        return $approval->fetchColumn() !== false;
    }
}
