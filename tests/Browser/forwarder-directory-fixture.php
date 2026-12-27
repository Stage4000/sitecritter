<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
$canManageForwarders = ($argv[1] ?? null) === 'manage';
$_SESSION = ['_csrf_token'=>'synthetic-forwarder-token'];
$target = static fn (int $id, string $local): array => ['id'=>$id,'service_id'=>10,'domain_id'=>20,
    'email_address'=>$local.'@example.test','local_part'=>$local,'status'=>'active','service_hold'=>0,
    'provisioned_at'=>'2026-12-01','mailbox_path'=>'synthetic-not-for-display','quota_mb'=>1024];
$service = ['id'=>10, 'customer_id'=>1, 'service_type'=>'email_service','status'=>'active', 'parent_service_id'=>9,
    'parent_service'=>['id'=>9,'customer_id'=>1,'service_type'=>'website_hosting','status'=>'active'],
    'domains'=>[['id'=>20,'domain_name'=>'example.test','status'=>'active']],
    'mailboxes'=>[
        $target(21,'owner'),
        ...(($argv[4]??'')==='none' ? [] : [$target(22,'new-inbox'),$target(23,'another')]),
        array_replace($target(24,'suspended'),['status'=>'suspended']),
        array_replace($target(25,'held'),['service_hold'=>1]),
        array_replace($target(26,'foreign'),['service_id'=>99]),
        array_replace($target(27,'unprovisioned'),['provisioned_at'=>null]),
        $target(28,'sales'),
    ],
    'mail_forwarders' => [
    ['id'=>7, 'service_id'=>10,'domain_id'=>20,'source_address'=>'sales@example.test', 'destination_address'=>($argv[3]??'owner@example.test'), 'status'=>(($argv[2]??'active') === 'paused'?'paused':'active')],
    ['id'=>8, 'source_address'=>str_repeat('a', 48) . '@example.test', 'destination_address'=>'staff@example.test'],
]];

?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Forwarder directory fixture</title><main class="p-3">
<?php require dirname(__DIR__, 2) . '/views/customer/partials/forwarder-directory.php'; ?>
<h2 id="saved-mailboxes" tabindex="-1">Saved mailboxes</h2></main></html>
