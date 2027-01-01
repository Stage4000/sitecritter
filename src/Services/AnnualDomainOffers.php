<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/**
 * A website plan or a bare annual price is never an offer for an arbitrary name.
 * @phpstan-type Offer array{suffix:string,plan:int,registration:string,renewal:string}
 */
final class AnnualDomainOffers
{
    public function __construct(private readonly Application $app) {}

    public static function enabled(Application $app): bool
    {
        return $app->config('env') === 'testing'
            && $app->config('registrar.order_rehearsal') === true
            && $app->config('registrar.provider') === 'simulated';
    }

    /** @return array<int, Offer> Indexed by the catalog plan. */
    public function listing(): array
    {
        return self::enabled($this->app) ? $this->savedRates() : [];
    }

    /**
     * Add context to the editor's registration rate even when sales are held.
     * A saved renewal is neither a checkout quote nor a customer's contract.
     *
     * @param list<array<string, mixed>> $plans
     * @return list<array<string, mixed>>
     */
    public function withRenewalNotes(array $plans): array
    {
        try {
            $rates = $this->savedRates();
        } catch (\PDOException) {
            // Keep the rest of the catalog and any rejected draft available.
            return $plans;
        }

        foreach ($plans as $index => $plan) {
            $rate = $rates[(int) $plan['id']] ?? null;
            // The catalog and suffix table were read separately. Never pair
            // a newer registration rate with an older catalog row.
            if ($rate !== null && $plan['service_type'] === 'domain_service'
                && $plan['billing_model'] === RecurringPrice::DOMAIN
                && $rate['registration'] === $plan['billing_unit_amount']) {
                $plans[$index]['domain_renewal'] = ['suffix' => $rate['suffix'], 'amount' => $rate['renewal']];
            }
        }
        return $plans;
    }

    /** @return array<int, Offer> */
    private function savedRates(): array
    {
        $offers = [];
        $statement = $this->app->db()->pdo()->prepare(self::SELECT . ' ORDER BY a.suffix');
        $statement->execute();
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $offer = self::price($row);
            if ($offer !== null) {
                $offers[$offer['plan']] = $offer;
            }
        }
        return $offers;
    }

    /** @return Offer|null */
    public function forSuffix(string $suffix, bool $lock): ?array
    {
        if (!self::enabled($this->app)) {
            return null;
        }
        $stmt = $this->app->db()->pdo()->prepare(self::SELECT . ' AND a.suffix = ?' . ($lock ? ' LOCK IN SHARE MODE' : ''));
        $stmt->execute([$suffix]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::price($row) : null;
    }

    private const SELECT = "SELECT a.suffix, a.plan_id, a.renewal_amount, p.billing_unit_amount, p.currency
        FROM annual_domain_offers a
        JOIN plans p ON p.id = a.plan_id
        JOIN products product ON product.id = p.product_id
        WHERE product.service_type = 'domain_service' AND product.is_active = 1 AND p.is_active = 1
          AND p.billing_model = 'domain_annual' AND p.price_monthly = 0 AND p.currency = 'USD'";

    /**
     * @param array<mixed> $row
     * @return Offer|null
     */
    private static function price(array $row): ?array
    {
        if (!is_string($row['suffix']) || !preg_match('/\A[a-z]{2,63}\z/', $row['suffix'])) {
            return null;
        }
        try {
            return [
                'suffix' => $row['suffix'],
                'plan' => (int) $row['plan_id'],
                'registration' => RecurringPrice::line($row['billing_unit_amount'], $row['currency'], 1)['total'],
                'renewal' => RecurringPrice::line($row['renewal_amount'], $row['currency'], 1)['total'],
            ];
        } catch (RuntimeException) {
            return null;
        }
    }
}
