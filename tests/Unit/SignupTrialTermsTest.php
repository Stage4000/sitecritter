<?php
declare(strict_types=1);
use App\Services\SignupTrialTerms;

function signup_trial_plan(): array {
    return ['id'=>7,'service_type'=>'website_hosting','plan_active'=>1,'product_active'=>1,
        'name'=>'Website','product_name'=>'Hosting','price_monthly'=>'19.99','currency'=>'USD',
        'billing_model'=>null,'billing_unit_amount'=>null,'free_website_signup'=>0];
}
return [
    'Trial acceptance snapshots exact monthly paid terms and UTC conversion boundary without changing the offer' => static function (): void {
        $plan=signup_trial_plan();$original=$plan;$terms=SignupTrialTerms::fromPlan($plan,14,3);
        $snapshot=$terms->snapshot();
        $record=$terms->accept(11,23,'1',$snapshot['terms_sha256'],new DateTimeImmutable('2026-10-25 12:30:00 America/New_York'));
        test_assert_same('19.99',$record['paid_amount']);test_assert_same('USD',$record['currency']);
        test_assert_same('month',$record['billing_interval']);test_assert_same(1,$record['interval_count']);
        test_assert_same('automatic_paid_billing',$record['conversion']);
        test_assert_same(true,$record['accepted_paid_conversion']);
        test_assert_same(11,$record['customer_id']);test_assert_same(23,$record['actor_user_id']);
        test_assert_same('2026-10-25 16:30:00',$record['trial_starts_at']);
        test_assert_same('2026-11-08 16:30:00',$record['trial_ends_at']);
        test_assert_same($record['trial_ends_at'],$record['paid_billing_starts_at']);
        test_assert_same($snapshot,$terms->snapshot());test_assert_same($original,$plan);
        $plan['price_monthly']='29.99';
        test_assert_same('19.99',$record['paid_amount']);
        test_assert_same($record,json_decode(json_encode($record,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR));
    },
    'Trial terms require an explicit exact acceptance and current offer fingerprint' => static function (): void {
        $terms=SignupTrialTerms::fromPlan(signup_trial_plan(),7,1);$hash=$terms->snapshot()['terms_sha256'];
        $now=new DateTimeImmutable('2026-12-02 12:00:00 UTC');
        foreach ([null,'',false,true,0,1,'0','yes',[]] as $consent) {
            test_assert_throws(fn()=>$terms->accept(1,1,$consent,$hash,$now),RuntimeException::class);
        }
        foreach ([null,[],str_repeat('0',64),strtoupper((string)$hash)] as $badHash) {
            test_assert_throws(fn()=>$terms->accept(1,1,'1',$badHash,$now),RuntimeException::class);
        }
        test_assert_throws(fn()=>$terms->accept(0,1,'1',$hash,$now),RuntimeException::class);
        test_assert_throws(fn()=>$terms->accept(1,0,'1',$hash,$now),RuntimeException::class);
        foreach (['price_monthly'=>'20.00','name'=>'Renamed','product_name'=>'New label'] as $key=>$value) {
            $plan=signup_trial_plan();$plan[$key]=$value;
            test_assert_throws(fn()=>SignupTrialTerms::fromPlan($plan,7,1)->accept(1,1,'1',$hash,$now),RuntimeException::class);
        }
        test_assert_throws(fn()=>SignupTrialTerms::fromPlan(signup_trial_plan(),8,1)->accept(1,1,'1',$hash,$now),RuntimeException::class);
        test_assert_throws(fn()=>SignupTrialTerms::fromPlan(signup_trial_plan(),7,2)->accept(1,1,'1',$hash,$now),RuntimeException::class);
    },
    'Trial offers reject inactive free unsupported and unpayable plan terms' => static function (): void {
        foreach (['id'=>0,'service_type'=>'email_service','plan_active'=>0,'product_active'=>0,
            'free_website_signup'=>1,'price_monthly'=>'0.00','currency'=>'EUR','billing_model'=>'email_per_inbox_month',
            'billing_unit_amount'=>'1.00','name'=>"\xff",'product_name'=>['invalid']] as $key=>$value) {
            $plan=signup_trial_plan();$plan[$key]=$value;
            test_assert_throws(fn()=>SignupTrialTerms::fromPlan($plan,14,1),RuntimeException::class);
        }
        foreach ([0,-1,91] as $days) test_assert_throws(fn()=>SignupTrialTerms::fromPlan(signup_trial_plan(),$days,1),RuntimeException::class);
        test_assert_throws(fn()=>SignupTrialTerms::fromPlan(signup_trial_plan(),14,0),RuntimeException::class);
        foreach (['0.01','999999.99'] as $amount) {
            $plan=signup_trial_plan();$plan['price_monthly']=$amount;
            test_assert_same($amount,SignupTrialTerms::fromPlan($plan,90,1)->snapshot()['paid_amount']);
        }
    },
];
