<?php

declare(strict_types=1);

// The same documents go through SQLite and the operator CLI on MariaDB.
// Dispatch names come from bin/worker.php in production. A new handler must
// also have a positive example and an explicit decision about empty targets.
$version = str_repeat('a1', 32);
$certificate = '"certificate_id":8,"service_id":1,"domain_id":3';
$registration = '"service_id":1,"domain_name":"site.example","expected_customer_id":9,"expected_provider":"namesilo","years":2';
$renewal = '"service_id":1,"domain_id":3,"expected_customer_id":9,"expected_provider":"namesilo","years":1,"expected_domain_name":"site.example"';
$zone = '"service_id":1,"domain_id":3,"zone_id":7,"domain_name":"site.example"';

$sweeps = [
    'billing.renewal_sweep', 'billing.collections_sweep', 'domain.delegation_sweep',
    'domain.registrar_sync_sweep', 'dns.reconcile_sweep', 'ssl.renewal_sweep',
    'email.mailbox_reconcile_sweep', 'backup.daily_sweep',
];
$targets = [
    'service.provision' => '{"service_id":1}',
    'service.suspend' => '{"service_id":1,"expected_customer_id":"9"}',
    'service.reactivate' => '{"service_id":"1","expected_customer_id":9}',
    'backup.create' => '{"backup_id":"1"}',
    'backup.restore' => '{"backup_id":1,"backup_restore_id":"2"}',
    'backup.offsite_replicate' => '{"backup_id":1,"replication_id":"4"}',
    'forms.deliver' => '{"intent_id":1}',
    'account.recovery.deliver' => '{"reset_id":7}',
    'notification.deliver' => '{"notification_id":"1"}',
    'email.mailbox_provision' => '{"mailbox_id":8}',
    'site_import.process' => '{"import_job_id":9}',
    'domain.verify_delegation' => '{"service_id":1,"domain_id":"3","expected_customer_id":9}',
    'domain.sync' => '{"service_id":1,"domain_id":3}',
    'domain.register' => '{' . $registration . '}',
    'domain.renew' => '{' . $renewal . ',"expected_expires_at":"2028-10-11 00:00:00"}',
    'dns.sync_zone' => '{' . $zone . '}',
    'ssl.request' => '{' . $certificate . '}',
    'ssl.renew_certificate' => '{' . $certificate . ',"saved_validity":"' . $version . '"}',
];

$valid = [];
$invalid = [];
foreach ($sweeps as $type) {
    $valid[] = [$type, '[]'];
}
foreach ($targets as $type => $document) {
    $valid[] = [$type, $document];
    $invalid[] = [$type, '{}'];
}

return [
    'valid' => array_merge($valid, [
        ['domain.verify_delegation', '{"service_id":1,"domain_id":3}'],
        ['domain.register', '{"service_id":"1","domain_name":"site.example"}'],
        ['domain.renew', '{"service_id":1,"domain_id":3,"expected_provider":"simulated","years":"10"}'],
        ['ssl.renew_certificate', '{"certificate_id":"8"}'],
        ['ssl.renew_certificate', '{' . $certificate . '}'],
    ]),
    'invalid' => array_merge($invalid, [
        ['forms.deliver', '{"intent_id":1,"extra":"private-queue-value"}'],
        ['forms.deliver', '{"intent_id":"1"}'],
        ['account.recovery.deliver', '{"reset_id":"7"}'],
        ['account.recovery.deliver', '{"reset_id":7,"extra":false}'],
        ['account.recovery.deliver', '{"reset_id":0}'],
        ['notification.deliver', '{"notification_id":false}'],
        ['email.mailbox_provision', '{"mailbox_id":"03"}'],
        ['site_import.process', '{"import_job_id":"1private-queue-value"}'],
        ['domain.verify_delegation', '{"service_id":1,"domain_id":3,"expected_customer_id":null}'],
        ['domain.sync', '{"domain_id":3}'],
        ['domain.register', '{"service_id":1,"domain_name":" "}'],
        ['domain.register', '{"service_id":1,"domain_name":"site.example","expected_customer_id":9}'],
        ['domain.register', '{"service_id":1,"domain_name":"site.example","expected_provider":"namesilo"}'],
        ['domain.register', '{' . $registration . ',"extra":0}'],
        ['domain.register', '{"service_id":1,"domain_name":"site.example","expected_provider":"SIMULATED"}'],
        ['domain.renew', '{"service_id":1,"domain_id":3,"years":11}'],
        ['domain.renew', '{"service_id":1,"domain_id":3,"years":0}'],
        ['domain.renew', '{' . $renewal . '}'],
        ['domain.renew', '{' . $renewal . ',"expected_expires_at":null}'],
        ['dns.sync_zone', '{' . $zone . ',"extra":1}'],
        ['dns.sync_zone', '{"zone_id":7,"service_id":"1","domain_id":3,"domain_name":"site.example"}'],
        ['dns.sync_zone', '{"zone_id":7,"service_id":1,"domain_id":3,"domain_name":false}'],
        ['ssl.request', '{"certificate_id":8}'],
        ['ssl.renew_certificate', '{"certificate_id":8,"service_id":1}'],
        ['ssl.renew_certificate', '{"certificate_id":8,"domain_id":3}'],
        ['ssl.renew_certificate', '{"certificate_id":8,"saved_validity":"' . $version . '"}'],
        ['ssl.renew_certificate', '{' . $certificate . ',"saved_validity":null}'],
        ['ssl.renew_certificate', '{' . $certificate . ',"saved_validity":"a1"}'],
        ['ssl.renew_certificate', '{' . $certificate . ',"saved_validity":"' . strtoupper($version) . '"}'],
    ]),
];
