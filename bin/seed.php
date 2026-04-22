<?php

declare(strict_types=1);

session_start();

$app = require dirname(__DIR__) . '/bootstrap/app.php';
$pdo = $app->db()->pdo();

$pdo->exec("INSERT IGNORE INTO roles (name) VALUES ('customer'), ('staff'), ('admin')");

$createUser = static function (
    PDO $pdo,
    string $customerName,
    string $userName,
    string $email,
    string $password,
    array $roles
): void {
    $lookup = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $lookup->execute(['email' => $email]);

    if ($lookup->fetchColumn()) {
        return;
    }

    $pdo->beginTransaction();

    try {
        $customerStatement = $pdo->prepare(
            'INSERT INTO customers (name, billing_email, status, created_at, updated_at)
             VALUES (:name, :billing_email, :status, NOW(), NOW())'
        );
        $customerStatement->execute([
            'name' => $customerName,
            'billing_email' => $email,
            'status' => 'active',
        ]);

        $customerId = (int) $pdo->lastInsertId();

        $userStatement = $pdo->prepare(
            'INSERT INTO users (customer_id, name, email, password_hash, is_active, created_at, updated_at)
             VALUES (:customer_id, :name, :email, :password_hash, 1, NOW(), NOW())'
        );
        $userStatement->execute([
            'customer_id' => $customerId,
            'name' => $userName,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        $userId = (int) $pdo->lastInsertId();

        $roleStatement = $pdo->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
        $assignStatement = $pdo->prepare(
            'INSERT INTO user_roles (user_id, role_id, created_at) VALUES (:user_id, :role_id, NOW())'
        );

        foreach ($roles as $roleName) {
            $roleStatement->execute(['name' => $roleName]);
            $roleId = (int) $roleStatement->fetchColumn();
            $assignStatement->execute([
                'user_id' => $userId,
                'role_id' => $roleId,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $throwable) {
        $pdo->rollBack();
        throw $throwable;
    }
};

$adminCustomerName = env('SEED_ADMIN_NAME', 'Platform Admin');
$adminUserName = env('SEED_ADMIN_NAME', 'Admin User');
$adminEmail = env('SEED_ADMIN_EMAIL', 'admin@example.com');
$adminPassword = env('SEED_ADMIN_PASSWORD', 'ChangeMe123!');

$createUser($pdo, $adminCustomerName, $adminUserName, $adminEmail, $adminPassword, ['admin', 'staff']);

$sampleCustomerEmail = trim((string) env('SEED_CUSTOMER_EMAIL', 'owner@example.com'));
$sampleCustomerPassword = trim((string) env('SEED_CUSTOMER_PASSWORD', 'ChangeMe123!'));

if ($sampleCustomerEmail !== '' && $sampleCustomerPassword !== '') {
    $sampleCustomerName = env('SEED_CUSTOMER_NAME', 'Bright Oak Services');
    $sampleUserName = env('SEED_CUSTOMER_NAME', 'Owner User');

    $createUser(
        $pdo,
        $sampleCustomerName,
        $sampleUserName,
        $sampleCustomerEmail,
        $sampleCustomerPassword,
        ['customer']
    );
}

$productCheck = $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();

if ((int) $productCheck === 0) {
    $catalog = $app->catalog();

    $catalog->createProductWithPlan([
        'product_name' => 'Website Launch',
        'description' => 'Starter website hosting with builder access.',
        'service_type' => 'website_hosting',
        'plan_name' => 'Starter',
        'price_monthly' => 19.00,
        'storage_gb' => 10,
        'email_accounts' => 0,
        'builder_enabled' => 1,
    ], null);

    $catalog->createProductWithPlan([
        'product_name' => 'Website Launch',
        'description' => 'Growth website hosting with more capacity.',
        'service_type' => 'website_hosting',
        'plan_name' => 'Growth',
        'price_monthly' => 39.00,
        'storage_gb' => 25,
        'email_accounts' => 0,
        'builder_enabled' => 1,
    ], null);

    $catalog->createProductWithPlan([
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

$app->templates()->seedDefaults();

echo 'Seed complete.' . PHP_EOL;
