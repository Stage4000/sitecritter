<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Project an already visibility-filtered catalog into public, comparable monthly rates. */
final class PublicPlanComparison
{
    /**
     * @param array<mixed> $plans
     * @return array{
     *   websites:list<array{id:int,name:string,product:string,price:string,cents:int,storage:int,builder:bool}>,
     *   email:list<array{id:int,name:string,price:string,cents:int,maximum:int}>,
     *   approval:bool
     * }
     */
    public static function fromPlans(array $plans): array
    {
        $websites = $email = [];
        $approval = false;
        foreach ($plans as $plan) {
            if (!is_array($plan) || !empty($plan['raw_hosting_pilot'])) continue;
            $type = $plan['service_type'] ?? null;
            if (!in_array($type, ['website_hosting', 'email_service'], true)) continue;
            if (!empty($plan['free_website_signup'])) {
                $approval = $approval || FreeWebsiteSignup::eligible($plan);
                continue;
            }
            $id = filter_var($plan['id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($id === false) continue;
            $perInbox = $type === 'email_service' && ($plan['billing_model'] ?? null) === RecurringPrice::EMAIL;
            try {
                $rate = RecurringPrice::forOrder($plan, $perInbox ? 1 : null);
                $cents = UsdAmount::minorUnits($rate['unit']);
                $offer = ['id'=>$id, 'name'=>(string) $plan['name'], 'price'=>$rate['unit'], 'cents'=>$cents];
                if ($type === 'website_hosting') {
                    $websites[] = $offer + ['product'=>(string) $plan['product_name'], 'storage'=>(int) $plan['storage_gb'],
                        'builder'=>!empty($plan['builder_enabled'])];
                } else {
                    // Zero means a flat monthly price. Never multiply that rate by inbox count.
                    $email[] = $offer + ['maximum'=>$perInbox
                        ? min(RecurringPrice::seats($plan['email_accounts']), intdiv(RecurringPrice::MAX_INVOICE_CENTS, $cents))
                        : 0];
                }
            } catch (RuntimeException) {
                // Never advertise an unsupported or malformed price as a purchasable offer.
                continue;
            }
        }
        return compact('websites', 'email', 'approval');
    }
}
