<?php
declare(strict_types=1);

namespace App\View;

use App\Services\CatalogService;

/**
 * Display hints from this customer's visible plans. Never authorizes an order.
 * @psalm-api Read by the customer dashboard, first-visit and website directory views.
 */
final readonly class WebsitePlanGuide
{
    private function __construct(
        public bool $builder,
        public bool $existing,
        public bool $email,
        public bool $readFailed = false,
    ) {}

    public static function forCustomer(CatalogService $catalog, int $customerId): self
    {
        $builder = $existing = $email = false;
        try {
            $plans = $catalog->listPlans($customerId);
        } catch (\PDOException) {
            // An optional catalog read must not block access to owned sites or invoices.
            return new self(false, false, false, true);
        }
        foreach ($plans as $plan) {
            if (!is_array($plan)) {
                continue;
            }
            if (($plan['service_type'] ?? null) === 'website_hosting') {
                $builder = $builder || in_array($plan['builder_enabled'] ?? null, [1, '1', true], true);
                $existing = $existing || in_array($plan['builder_enabled'] ?? null, [0, '0', false], true);
            } elseif (($plan['service_type'] ?? null) === 'email_service') {
                $email = true;
            }
        }
        return new self($builder, $existing, $email);
    }

    public function hasWebsite(): bool
    {
        return $this->builder || $this->existing;
    }
}
