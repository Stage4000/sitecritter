<?php
declare(strict_types=1);

namespace App\View;

use App\Services\CatalogService;

/** Display hints from this customer's visible plans. Never authorizes an order. */
final readonly class WebsitePlanGuide
{
    private function __construct(
        public bool $builder,
        public bool $existing,
        public bool $email,
    ) {}

    public static function forCustomer(CatalogService $catalog, int $customerId): self
    {
        $builder = $existing = $email = false;
        try {
            $plans = $catalog->listPlans($customerId);
        } catch (\PDOException) {
            // An optional catalog read must not block access to owned sites or invoices.
            return new self(false, false, false);
        }
        foreach ($plans as $plan) {
            if (!is_array($plan)) {
                continue;
            }
            $type = $plan['service_type'] ?? null;
            if ($type === 'website_hosting') {
                $flag = $plan['builder_enabled'] ?? null;
                $builder = $builder || in_array($flag, [1, '1', true], true);
                $existing = $existing || in_array($flag, [0, '0', false], true);
            } elseif ($type === 'email_service') {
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
