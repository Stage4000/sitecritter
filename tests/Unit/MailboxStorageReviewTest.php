<?php
declare(strict_types=1);

use App\Services\EmailDirectorySearch;

return [
    'Mailbox storage review uses the exact saved mailbox set and filters before pagination' => static function (): void {
        $service=['id'=>38,'service_type'=>'email_service','status'=>'active','mailboxes'=>[]];
        $samples=[];
        for ($id=1;$id<=32;$id++) {
            $service['mailboxes'][]=['id'=>$id,'service_id'=>$id===32 ? 99 : 38,'status'=>$id===31 ? 'suspended' : 'active',
                'service_hold'=>$id===30 ? 1 : 0,'email_address'=>'team'.$id.'@example.invalid'];
            if ($id >= 15) { $samples[$id]=['stale'=>$id===29,'capacityWarning'=>'reached']; }
        }
        $review=EmailDirectorySearch::apply($service,'team',null,'active','example.invalid','2',storageInput:'review',storage:$samples);
        test_assert_same([true,14,14,2],[$review['storageReview'],$review['storageWarnings'],$review['mailboxMatches'],$review['mailboxPages']]);
        test_assert_same([27,28],array_column($review['mailboxes'],'id'));
        $combined=EmailDirectorySearch::apply($service,'team18',null,'active','example.invalid',storageInput:'review',storage:$samples);
        test_assert_same([18],array_column($combined['mailboxes'],'id'));
        test_assert_same(1,$combined['storageWarningsInResults'] ?? null);
        $emptyScope=EmailDirectorySearch::apply($service,'team2',null,'suspended','example.invalid',storage:$samples);
        test_assert_same(14,$emptyScope['storageWarnings']);
        test_assert_same(0,$emptyScope['storageWarningsInResults'] ?? null);
        $allScope=EmailDirectorySearch::apply($service,'team',null,'active','example.invalid','2',storage:$samples);
        test_assert_same(14,$allScope['storageWarningsInResults'] ?? null,'Count matching warnings across pages');
        $exact=EmailDirectorySearch::apply($service,null,null,mailboxReference:'6',storageInput:'review',storage:$samples);
        test_assert_same([6],array_column($exact['mailboxes'],'id'));
        test_assert_same(false,$exact['storageReview']);
        $noPilot=EmailDirectorySearch::apply($service,null,null,storageInput:'review');
        test_assert_same([false,null,32],[$noPilot['storageReview'],$noPilot['storageWarnings'],$noPilot['mailboxMatches']]);
        $held=EmailDirectorySearch::apply($service+['parent_hold_service_id'=>7],null,null,storageInput:'review',storage:$samples);
        test_assert_same([0,[]],[$held['storageWarnings'],$held['mailboxes']]);
        $invalid=EmailDirectorySearch::apply($service,null,null,storageInput:['review'],storage:$samples);
        test_assert_same([false,32],[$invalid['storageReview'],$invalid['mailboxMatches']]);
    },
];
