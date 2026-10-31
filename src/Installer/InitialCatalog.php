<?php
declare(strict_types=1);
namespace App\Installer;
use PDO;
use RuntimeException;
final class InitialCatalog
{
    /** @param callable(array<mixed>, null): mixed $createProduct */
    public static function seed(PDO $pdo, callable $createProduct, callable $seedTemplates): void
    {
        $query = $pdo->query('SELECT COUNT(*) FROM products');
        if ($query === false) { throw new RuntimeException('Unable to inspect existing catalog'); }
        $productCheck = $query->fetchColumn();
        if ((int) $productCheck === 0) {
        
            $createProduct([
                'product_name' => 'Website Launch',
                'description' => 'Starter website hosting with builder access.',
                'service_type' => 'website_hosting',
                'plan_name' => 'Starter',
                'price_monthly' => 19.00,
                'storage_gb' => 10,
                'email_accounts' => 0,
                'builder_enabled' => 1,
            ], null);
        
            $createProduct([
                'product_name' => 'Website Launch',
                'description' => 'Growth website hosting with more capacity.',
                'service_type' => 'website_hosting',
                'plan_name' => 'Growth',
                'price_monthly' => 39.00,
                'storage_gb' => 25,
                'email_accounts' => 0,
                'builder_enabled' => 1,
            ], null);
        
            $createProduct([
                'product_name' => 'Business Email',
                'description' => 'Business mailbox add-on bound to an active website hosting service and its primary domain.',
                'service_type' => 'email_service',
                'plan_name' => 'Team Mail',
                'price_monthly' => 12.00,
                'storage_gb' => 5,
                'email_accounts' => 10,
                'builder_enabled' => 0,
            ], null);
        }
        
        $seedTemplates();
        
    }
}
