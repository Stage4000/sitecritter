<?php

declare(strict_types=1);

use App\Services\CatalogService;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/bootstrap.php';

// Exercise the overflow choices independently of the two-plan signup journey.
$catalog = new class extends CatalogService {
    public function __construct() {}

    public function listPlans(?int $customerId = null): array
    {
        $base = ['service_type' => 'website_hosting', 'product_name' => 'Web hosting', 'price_monthly' => '9.99',
            'currency' => 'USD', 'builder_enabled' => 1, 'storage_gb' => 12];
        return [
            ['id' => 1, 'name' => 'First'] + $base,
            ['id' => 2, 'name' => 'Second'] + $base,
            ['id' => 3, 'name' => 'Small', 'price_monthly' => '9.19', 'storage_gb' => 2] + $base,
            ['id' => 4, 'name' => 'Flexible', 'storage_gb' => 0] + $base,
            ['id' => 5, 'name' => 'Studio <b>Plus</b>', 'price_monthly' => '10.00', 'storage_gb' => 20] + $base,
            ['id' => 6, 'name' => 'Invitation only', 'raw_hosting_pilot' => 1] + $base,
        ];
    }
};
$template = 'auth/register';
$signup_plan_id = '1';
$signup_plan = $catalog->signupWebsitePlan($signup_plan_id);
?>
<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/assets/app.css">
<div class="site-auth">
    <?php require dirname(__DIR__, 2) . '/views/auth/partials/plan-choice.php'; ?>
    <form class="site-auth-form"><input type="hidden" name="plan" value="1"></form>
</div>
</html>
