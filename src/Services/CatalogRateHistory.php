<?php

declare(strict_types=1);

namespace App\Services;

/** Project only recorded USD rates. Never reconstruct missing history from a current plan. */
final class CatalogRateHistory
{
    /**
     * @param array<mixed> $context
     * @return array{plan:int,unit:string,previous:?string,current:string,initial:bool}|null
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
            ['domain_service', RecurringPrice::DOMAIN] => 'Domain · per year',
            ['email_service', null] => 'Business email · flat monthly rate',
            ['domain_service', null] => 'Domain · flat monthly rate',
            default => null,
        };
        $current = self::amount($context['rate_usd'] ?? null);
        if ($plan === null || $unit === null || $current === null
            || ($context['billing_model'] !== null && $current === '$0.00')) {
            return null;
        }

        $previous = null;
        if (!$initial) {
            $previous = self::amount($context['rate_before_usd'] ?? null);
            $fields = $context['changed_fields'] ?? null;
            if ($previous === null || !is_array($fields) || $fields === [] || !array_is_list($fields)
                || in_array('price', $fields, true) !== ($current !== $previous)) {
                return null;
            }
            if ($previous === $current) {
                $previous = null;
            }
        }
        return compact('plan', 'unit', 'previous', 'current', 'initial');
    }

    private static function amount(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,7})\.[0-9]{2}\z/', $value) === 1
            ? '$' . $value : null;
    }
}
