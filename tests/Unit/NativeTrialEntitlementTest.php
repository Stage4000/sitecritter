<?php
declare(strict_types=1);

use App\Services\SignupTrialTerms;
use SiteCritter\Native\TrialEntitlement;

require_once dirname(__DIR__,2).'/native/trial-entitlement.php';

$fixture=static function():array{
    $terms=SignupTrialTerms::fromPlan(['id'=>7,'name'=>'Plan é','product_name'=>'Website / 雪','service_type'=>'website_hosting',
        'plan_active'=>1,'product_active'=>1,'currency'=>'USD','price_monthly'=>'12.70'],14,3);
    $hash=$terms->snapshot()['terms_sha256'];
    $accepted=$terms->accept(2,3,'1',$hash,new DateTimeImmutable('2026-10-25 01:30:00+00:00'));
    return ['customer_id'=>2,'service_id'=>5,'plan_id'=>7,'accepted_by'=>3,'offer_revision'=>3,'trial_days'=>14,
        'paid_amount'=>'12.70','currency'=>'USD','terms_sha256'=>$hash,
        'accepted_terms'=>json_encode($accepted,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),
        'accepted_at'=>$accepted['accepted_at'],'trial_starts_at'=>$accepted['trial_starts_at'],'trial_ends_at'=>$accepted['trial_ends_at'],
        'status'=>'active','converted_invoice_id'=>null,'converted_at'=>null,'canceled_at'=>null,
        'provisioning_job_id'=>19,'provisioning_queued_at'=>'2026-10-25 01:30:00','subscription_id'=>11,
        'subscription_status'=>'trialing','subscription_amount'=>'12.70','subscription_currency'=>'USD',
        'billing_interval'=>'month','interval_count'=>1,'billing_model'=>null,'billing_unit_amount'=>null,'billing_quantity'=>null,
        'activated_at'=>null,'last_invoice_id'=>null,'period_starts_at'=>$accepted['trial_starts_at'],
        'period_ends_at'=>$accepted['trial_ends_at'],'next_invoice_at'=>$accepted['trial_ends_at'],
        'database_now'=>'2026-10-25 01:30:00','service_billing_status'=>'trialing','customer_status'=>'active',
        'parent_hold_service_id'=>null,'suspension_reason'=>null,'accepted_event'=>1];
};
$allows=static fn(array $row):bool=>TrialEntitlement::allows(json_encode($row,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION),5,2,19,$row['terms_sha256']??null);

return [
    'native trial grant matches the application canonical Unicode consent and exact UTC boundaries' => static function()use($fixture,$allows):void{
        $row=$fixture();test_assert_true($allows($row));
        foreach(['2026-10-25 01:30:00','2026-11-08 01:29:59'] as $time){test_assert_true($allows(array_replace($row,['database_now'=>$time])));}
        foreach(['2026-10-25 01:29:59','2026-11-08 01:30:00','2026-11-09 01:30:00'] as $time){test_assert_same(false,$allows(array_replace($row,['database_now'=>$time])));}
        test_assert_true($allows(array_replace($row,['accepted_by'=>null])));
        test_assert_same($fixture(),$row);
    },
    'native trial grant refuses changed authority state contract price dates and provisioning intent' => static function()use($fixture,$allows):void{
        $row=$fixture();
        $changes=['customer_id'=>4,'service_id'=>6,'plan_id'=>8,'accepted_by'=>4,'offer_revision'=>4,'trial_days'=>15,
            'paid_amount'=>'13.00','currency'=>'EUR','terms_sha256'=>str_repeat('a',64),
            'status'=>'canceled','converted_invoice_id'=>2,'converted_at'=>'2026-10-25 01:30:00',
            'canceled_at'=>'2026-10-25 01:30:00','provisioning_job_id'=>20,
            'provisioning_queued_at'=>'2026-10-25 01:29:59','subscription_id'=>0,'subscription_status'=>'active',
            'subscription_amount'=>'13.00','subscription_currency'=>'EUR','billing_interval'=>'year','interval_count'=>2,
            'billing_model'=>'email_per_inbox_month','billing_unit_amount'=>'12.70','billing_quantity'=>1,
            'activated_at'=>'2026-10-25 01:30:00','last_invoice_id'=>1,'period_starts_at'=>'2026-10-25 01:30:01',
            'period_ends_at'=>'2026-11-08 01:30:01','next_invoice_at'=>'2026-11-08 01:30:01',
            'service_billing_status'=>'trial_canceled','customer_status'=>'suspended','parent_hold_service_id'=>9,
            'suspension_reason'=>'Manual hold','accepted_event'=>0,'accepted_at'=>'2026-02-30 00:00:00',
            'trial_starts_at'=>'2026-10-25 01:30:01','trial_ends_at'=>'2026-11-08 01:30:01'];
        foreach($changes as $key=>$value){test_assert_same(false,$allows(array_replace($row,[$key=>$value])),'Accepted corrupt '.$key);}
        foreach(array_keys($row) as $key){$copy=$row;unset($copy[$key]);test_assert_same(false,$allows($copy),'Accepted missing '.$key);}
        $raw=json_encode($row,JSON_THROW_ON_ERROR);
        test_assert_same(false,TrialEntitlement::allows($raw,5,2,19,str_repeat('b',64)));
        test_assert_same(false,TrialEntitlement::allows($raw,5,2,20,$row['terms_sha256']));
    },
    'native trial grant matches the embedded digest and preserves canonical consent shape' => static function()use($fixture,$allows):void{
        $row=$fixture();
        $accepted=json_decode($row['accepted_terms'],true,512,JSON_THROW_ON_ERROR);
        test_assert_true($allows($row));
        $digest=$accepted['terms_sha256'];
        $last=substr($digest,-1)==='a' ? 'b' : 'a';
        $reordered=$accepted;
        unset($reordered['terms_sha256']);
        $cases=[$reordered,$reordered+['terms_sha256'=>$digest]];
        foreach ([null,42,substr($digest,0,-1).$last,substr($digest,0,-1)] as $wrong) {
            $cases[]=array_replace($accepted,['terms_sha256'=>$wrong]);
        }
        foreach ($cases as $terms) {
            test_assert_same(false,$allows(array_replace($row,['accepted_terms'=>json_encode($terms,JSON_THROW_ON_ERROR)])));
        }
    },
    'native trial grant never repairs implicit consent unknown terms oversized input or unsafe scalar types' => static function()use($fixture,$allows):void{
        $row=$fixture();$accepted=json_decode($row['accepted_terms'],true,512,JSON_THROW_ON_ERROR);
        foreach(['accepted_paid_conversion'=>false,'conversion'=>'free_forever','schema_version'=>2,'actor_user_id'=>4,'extra'=>'unexpected'] as $key=>$value){
            $terms=$accepted;$terms[$key]=$value;$copy=$row;$copy['accepted_terms']=json_encode($terms,JSON_THROW_ON_ERROR);
            test_assert_same(false,$allows($copy));
        }
        foreach(['0.00','12.7','012.70','1000000.00',12.70,true,null] as $money){test_assert_same(false,$allows(array_replace($row,['paid_amount'=>$money,'subscription_amount'=>$money])));}
        foreach([0,'0',-1,true,1.0,'01','9223372036854775808'] as $id){test_assert_same(false,$allows(array_replace($row,['subscription_id'=>$id])));}
        foreach([null,false,[],str_repeat('x',TrialEntitlement::MAX_PROJECTION_BYTES+1),'{}','null','broken'] as $raw){
            test_assert_same(false,TrialEntitlement::allows($raw,5,2,19,$row['terms_sha256']));
        }
        test_assert_same($fixture(),$row);
    },
];
