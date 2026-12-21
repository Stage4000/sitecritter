<?php

declare(strict_types=1);

use App\Services\EmailDirectorySearch;

return [
    'Mailbox pages apply after filters and can focus only a matching owned record' => static function (): void {
        $mailboxes = [];
        for ($id=1; $id<=30; $id++) {
            $mailboxes[] = ['id'=>$id,'email_address'=>'team'.$id.'@example.invalid','status'=>$id<=25?'active':'queued'];
        }
        $service = ['service_type'=>'email_service','mailboxes'=>$mailboxes,
            'mail_forwarders'=>[['id'=>71,'source_address'=>'orders@example.invalid']]];
        $page = EmailDirectorySearch::apply($service,'team','orders','active','example.invalid','2');
        test_assert_same([2,3,25],[$page['mailboxPage'],$page['mailboxPages'],$page['mailboxMatches']]);
        test_assert_same(range(13,24),array_column($page['mailboxes'],'id'));
        test_assert_same([71],array_column($page['forwarders'],'id'));
        test_assert_same([25],array_column(EmailDirectorySearch::apply($service,'team',null,'active',null,'90000')['mailboxes'],'id'));
        test_assert_same(1,EmailDirectorySearch::apply($service,'team',null,'active',null,['2'])['mailboxPage']);
        test_assert_same(3,EmailDirectorySearch::apply($service,'team',null,'active',null,'1',25)['mailboxPage']);
        test_assert_same(1,EmailDirectorySearch::apply($service,'team',null,'active',null,'1',26)['mailboxPage']);
        test_assert_same(1,EmailDirectorySearch::apply($service,'team',null,'active',null,'1',200)['mailboxPage']);
    },
    'service-hold filtering uses the saved flag rather than mailbox status and runs before paging' => static function (): void {
        $mailboxes = [];
        for ($id=1; $id<=28; ++$id) {
            $mailboxes[] = ['id'=>$id,'service_id'=>38,'status'=>$id===28?'suspended':'active',
                'email_address'=>'team'.$id.'@example.invalid','service_hold'=>match($id){25=>1,26=>'1',27=>'yes',28=>true,default=>0}];
        }
        $service = ['id'=>38,'service_type'=>'email_service','mailboxes'=>$mailboxes,
            'mail_forwarders'=>[['id'=>71,'source_address'=>'orders@example.invalid']]];
        $held=EmailDirectorySearch::apply($service,'team','orders','service_hold','example.invalid','3');
        test_assert_same([25,26,28],array_column($held['mailboxes'],'id'));
        test_assert_same([1,1,3],[$held['mailboxPage'],$held['mailboxPages'],$held['mailboxMatches']]);
        test_assert_same([71],array_column($held['forwarders'],'id'));
        test_assert_same([],EmailDirectorySearch::apply($service,'team',null,'service_hold','foreign.invalid')['mailboxes']);
        test_assert_same([28],array_column(EmailDirectorySearch::apply($service,null,null,'suspended')['mailboxes'],'id'));
        $exact=EmailDirectorySearch::apply($service,null,null,'service_hold',null,null,null,'14');
        test_assert_same([14],array_column($exact['mailboxes'],'id'));
        test_assert_same('',$exact['mailboxState']);
    },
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
        test_assert_same(['storageReview'=>false,'storageWarnings'=>null,'storageWarningsInResults'=>null,'mailboxQuery' => '', 'forwarderQuery' => '', 'mailboxState' => '', 'mailboxDomain' => '', 'mailboxDomains' => [], 'mailboxPage' => 1, 'mailboxPages' => 1, 'mailboxMatches' => 0, 'mailboxListQuery' => [], 'exactMailbox' => false, 'mailboxes' => [], 'forwarders' => []], $result);
    },
    'exact mailbox lookup refuses hidden foreign missing duplicate or malformed records without fallback' => static function (): void {
        $service = ['id'=>38,'service_type'=>'email_service','mailboxes'=>[
            ['id'=>12,'service_id'=>38,'email_address'=>'info@example.invalid'],
            ['id'=>13,'service_id'=>'38','email_address'=>'staff@example.invalid'],
            ['id'=>14,'service_id'=>39,'email_address'=>'other@example.invalid'],
            ['id'=>15,'service_id'=>38,'email_address'=>'first@example.invalid'],
            ['id'=>15,'service_id'=>38,'email_address'=>'ambiguous@example.invalid'],
        ],'mail_forwarders'=>[['id'=>71,'source_address'=>'orders@example.invalid']]];
        $exact = EmailDirectorySearch::apply($service, 'no-match', 'orders', 'failed', 'filtered.invalid', '2', 12, '13');
        test_assert_same(true,$exact['exactMailbox']);
        test_assert_same([13],array_column($exact['mailboxes'],'id'));
        test_assert_same([71],array_column($exact['forwarders'],'id'));
        test_assert_same(['','','',1],[$exact['mailboxQuery'],$exact['mailboxState'],$exact['mailboxDomain'],$exact['mailboxPage']]);
        test_assert_same(['mailbox_search'=>'no-match','mailbox_state'=>'failed','mailbox_domain'=>'filtered.invalid'],$exact['mailboxListQuery']);
        $untrusted = EmailDirectorySearch::apply($service, ['staff'], null, 'not-a-status', '//example.invalid', ['2'], null, '13', 'review');
        test_assert_same([], $untrusted['mailboxListQuery']);
        test_assert_same([13], array_column($untrusted['mailboxes'], 'id'));
        foreach (['14','15','99','013','0',['13'],''] as $bad) {
            $result = EmailDirectorySearch::apply($service, null, null, null, null, null, null, $bad);
            test_assert_same(true,$result['exactMailbox']);
            test_assert_same([],$result['mailboxes']);
        }
    },
];
