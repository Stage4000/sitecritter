<?php

declare(strict_types=1);

namespace App\Services;

/** Project only recorded USD rates. Never reconstruct missing history from a current plan. */
final class CatalogRateHistory
{
    private const DETAILS = [
        'product_name' => 'Product name',
        'description' => 'Description',
        'plan_name' => 'Plan name',
    ];

    /**
     * @param array<mixed> $context
     * @return array{plan:int,unit:string,previous:?string,current:string,initial:bool,registration:bool,difference:?string,details:list<string>}|null
     */
    public static function fromEvent(string $action, array $context): ?array
    {
        $initial = $action === 'catalog.product_created';
        if ((!$initial && $action !== 'catalog.product_updated') || !array_key_exists('billing_model', $context)) {
            return null;
        }
        $plan = PlatformSuperAdmin::id($context['plan_id'] ?? null);
        $unit = match ([$context['service_type'] ?? null, $context['billing_model']]) {
            ['website_hosting', null] => 'Website hosting · per month',
            ['email_service', RecurringPrice::EMAIL] => 'Business email · per inbox per month',
            ['domain_service', RecurringPrice::DOMAIN] => 'Domain · per year of registration',
            ['email_service', null] => 'Business email · flat monthly rate',
            ['domain_service', null] => 'Domain · flat monthly rate',
            default => null,
        };
        $current = self::amount($context['rate_usd'] ?? null);
        if ($plan === null || $unit === null || $current === null
            || ($context['billing_model'] !== null && $current === '$0.00')) {
            return null;
        }

        $registration = $context['billing_model'] === RecurringPrice::DOMAIN;
        $details = [];
        $difference = null;
        $previous = null;
        if (!$initial) {
            $previous = self::amount($context['rate_before_usd'] ?? null);
            $fields = $context['changed_fields'] ?? null;
            if ($previous === null || !is_array($fields) || $fields === [] || !array_is_list($fields)
                || in_array('price', $fields, true) !== ($current !== $previous)) {
                return null;
            }
            // Match the fields written by CatalogService. Never echo labels or values from event metadata.
            $seen = [];
            foreach ($fields as $field) {
                if (!is_string($field) || isset($seen[$field]) || ($field !== 'price' && !isset(self::DETAILS[$field]))) {
                    return null;
                }
                $seen[$field] = true;
            }
            $details = array_values(array_intersect_key(self::DETAILS, $seen));
            if ($previous === $current) {
                $previous = null;
            } else {
                // Both values have passed the fixed two-decimal USD check, including legacy zero rates.
                $delta = self::cents($current) - self::cents($previous);
                $difference = sprintf('%s $%d.%02d', $delta > 0 ? 'Up' : 'Down', intdiv(abs($delta), 100), abs($delta) % 100);
            }
        }
        return compact('plan', 'unit', 'previous', 'current', 'initial', 'registration', 'difference', 'details');
    }

    private static function cents(string $rate): int
    {
        return (int) str_replace(['$', '.'], '', $rate);
    }

    private static function amount(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,7})\.[0-9]{2}\z/', $value) === 1
            ? '$' . $value : null;
    }
}
