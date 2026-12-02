<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
$service = ['mail_forwarders' => [
    ['id'=>7, 'source_address'=>'sales@example.test', 'destination_address'=>'owner@example.test'],
    ['id'=>8, 'source_address'=>str_repeat('a', 48) . '@example.test', 'destination_address'=>'staff@example.test'],
]];
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Forwarder directory fixture</title><main class="p-3">
<?php require dirname(__DIR__, 2) . '/views/customer/partials/forwarder-directory.php'; ?>
</main></html>
