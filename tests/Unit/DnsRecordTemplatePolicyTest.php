<?php

declare(strict_types=1);

use App\Services\DnsRecordTemplatePolicy;

return [
    'web record template includes apex and www records' => static function (): void {
        test_assert_true(class_exists(DnsRecordTemplatePolicy::class), 'DnsRecordTemplatePolicy class is missing.');

        $policy = new DnsRecordTemplatePolicy();
        $records = $policy->requiredWebRecords('example.com', '203.0.113.10');

        test_assert_count(2, $records);
        test_assert_same('A', $records[0]['type']);
        test_assert_same('@', $records[0]['host']);
        test_assert_same('CNAME', $records[1]['type']);
        test_assert_same('www', $records[1]['host']);
    },
    'mail record template includes the managed mail baseline' => static function (): void {
        test_assert_true(class_exists(DnsRecordTemplatePolicy::class), 'DnsRecordTemplatePolicy class is missing.');

        $policy = new DnsRecordTemplatePolicy();
        $records = $policy->requiredMailRecords('example.com', 'mail.example.test', '203.0.113.25', 'dkim-key');

        test_assert_count(6, $records);
        test_assert_same('MX', $records[1]['type']);
        test_assert_same('_dmarc', $records[3]['host']);
        test_assert_same('default._domainkey', $records[4]['host']);
    },
    'missing record detection is idempotent' => static function (): void {
        test_assert_true(class_exists(DnsRecordTemplatePolicy::class), 'DnsRecordTemplatePolicy class is missing.');

        $policy = new DnsRecordTemplatePolicy();
        $required = $policy->requiredWebRecords('example.com', '203.0.113.10');
        $existing = [
            ['type' => 'A', 'host' => '@', 'value' => '203.0.113.10', 'priority' => null],
        ];

        $missing = $policy->missingRecords($existing, $required);

        test_assert_count(1, $missing);
        test_assert_same('www', $missing[0]['host']);
    },
];
