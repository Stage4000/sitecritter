<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
$canManageForwarders = ($argv[1] ?? null) === 'manage';
$_SESSION = ['_csrf_token'=>'synthetic-forwarder-token'];
$service = ['id'=>10, 'status'=>'active', 'parent_service_id'=>9, 'mail_forwarders' => [
    ['id'=>7, 'source_address'=>'sales@example.test', 'destination_address'=>($argv[3]??'owner@example.test'), 'status'=>(($argv[2]??'active') === 'paused'?'paused':'active')],
    ['id'=>8, 'source_address'=>str_repeat('a', 48) . '@example.test', 'destination_address'=>'staff@example.test'],
]];
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Forwarder directory fixture</title><main class="p-3">
<?php require dirname(__DIR__, 2) . '/views/customer/partials/forwarder-directory.php'; ?>
</main></html>
