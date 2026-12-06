<?php

declare(strict_types=1);

use App\Services\EmailDirectorySearch;

return [
    'Mailbox domain is an exact saved address suffix and combines with status and search' => static function (): void {
        $service = ['service_type'=>'email_service', 'mailboxes'=>[
            ['id'=>1, 'email_address'=>'billing@North.example.invalid', 'status'=>'active'],
            ['id'=>2, 'email_address'=>'billing@other.north.example.invalid', 'status'=>'active'],
            ['id'=>3, 'email_address'=>'info@north.example.invalid', 'status'=>'suspended'],
        ], 'mail_forwarders'=>[['id'=>71, 'source_address'=>'orders@other.north.example.invalid']]];
        $result = EmailDirectorySearch::apply($service, 'billing', 'orders', 'active', 'NORTH.example.invalid');
        test_assert_same(['north.example.invalid','other.north.example.invalid'],$result['mailboxDomains']);
        test_assert_same([1],array_column($result['mailboxes'],'id'));
        test_assert_same([71],array_column($result['forwarders'],'id'));
        test_assert_same([], EmailDirectorySearch::apply($service, null, null, null, 'foreign.example.invalid')['mailboxes']);
        test_assert_same('', EmailDirectorySearch::mailboxDomain(['north.example.invalid']));
        $service['mailboxes'][] = false;
        $service['mail_forwarders'] = 'not a record list';
        $sparse = EmailDirectorySearch::apply($service, null, null, null, 'north.example.invalid');
        test_assert_same([1,3], array_column($sparse['mailboxes'],'id'));
        test_assert_same([], $sparse['forwarders']);
    },
    'Email directory filters the two saved lists independently without changing the service' => static function (): void {
        $service = [
            'service_type' => 'email_service',
            'email_accounts' => 2,
            'mailboxes' => [
                ['id' => 31, 'email_address' => 'info@example.invalid', 'display_name' => 'Équipe', 'status' => 'active'],
                ['id' => 32, 'email_address' => 'billing@example.invalid', 'display_name' => null, 'status' => 'suspended'],
            ],
            'mail_forwarders' => [
                ['id' => 71, 'source_address' => 'sales@example.invalid', 'destination_address' => 'one@example.invalid'],
                ['id' => 72, 'source_address' => 'orders@example.invalid', 'destination_address' => 'two@example.invalid'],
            ],
        ];
        $savedService = $service;
        $result = EmailDirectorySearch::apply($service, '  équipe  ', 'ORDERS@');
        test_assert_same([31], array_column($result['mailboxes'], 'id'));
        test_assert_same([72], array_column($result['forwarders'], 'id'));
        test_assert_same('équipe', $result['mailboxQuery']);
        test_assert_same($savedService, $service);
        test_assert_same([32], array_column(EmailDirectorySearch::apply($service, 'BILLING@', null)['mailboxes'], 'id'));
        test_assert_same([], EmailDirectorySearch::apply($service, null, 'two@')['forwarders']);
        $filtered = EmailDirectorySearch::apply($service, 'billing', 'orders', 'suspended');
        test_assert_same('suspended', $filtered['mailboxState']);
        test_assert_same([32], array_column($filtered['mailboxes'], 'id'));
        test_assert_same([72], array_column($filtered['forwarders'], 'id'));
        test_assert_same([], EmailDirectorySearch::apply($service, 'billing', null, 'active')['mailboxes']);
        test_assert_same([31, 32], array_column(EmailDirectorySearch::apply($service, null, null, ['active'])['mailboxes'], 'id'));
    },
    'Email directory rejects non-text filters and never searches a website record' => static function (): void {
        $service = [
            'service_type' => 'email_service',
            'mailboxes' => [['id' => 31, 'email_address' => 'info@example.invalid']],
            'mail_forwarders' => [['id' => 71, 'source_address' => 'sales@example.invalid']],
        ];
        $result = EmailDirectorySearch::apply($service, ['info'], str_repeat('a', 121));
        test_assert_same('', $result['mailboxQuery']);
        test_assert_same('', $result['forwarderQuery']);
        test_assert_same([31], array_column($result['mailboxes'], 'id'));
        test_assert_same([71], array_column($result['forwarders'], 'id'));
        $result = EmailDirectorySearch::apply(array_replace($service, ['service_type' => 'website_hosting']), 'info', 'sales', 'active');
        test_assert_same(['mailboxQuery' => '', 'forwarderQuery' => '', 'mailboxState' => '', 'mailboxDomain' => '', 'mailboxDomains' => [], 'mailboxes' => [], 'forwarders' => []], $result);
    },
];
