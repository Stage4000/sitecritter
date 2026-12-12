<?php
declare(strict_types=1);

use App\Application;
use App\Services\BillingService;
use App\Services\SignupTrialConversionTerms;
use App\Services\SignupTrialTerms;

$fixture = static function (): array {
    $terms=SignupTrialTerms::fromPlan(['id'=>7,'name'=>'Recorded plan','product_name'=>'Recorded website',
        'service_type'=>'website_hosting','plan_active'=>1,'product_active'=>1,'price_monthly'=>'12.70','currency'=>'USD'],14,3);
    $snapshot=$terms->snapshot();
    $accepted=$terms->accept(3,11,'1',$snapshot['terms_sha256'],new DateTimeImmutable('2026-10-25 01:30:00+00:00'));
    return ['customer_id'=>3,'plan_id'=>7,'accepted_by'=>11,'offer_revision'=>3,'trial_days'=>14,
        'paid_amount'=>'12.70','currency'=>'USD','terms_sha256'=>$snapshot['terms_sha256'],
        'accepted_at'=>$accepted['accepted_at'],'trial_starts_at'=>$accepted['trial_starts_at'],'trial_ends_at'=>$accepted['trial_ends_at'],
        'accepted_terms'=>json_encode($accepted,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)];
};
return [
    'conversion reconstructs the recorded acceptance without a current catalog or payment mandate' => static function () use ($fixture): void {
        $row=$fixture();$accepted=SignupTrialConversionTerms::accepted($row);
        test_assert_same('12.70',$accepted['paid_amount']);test_assert_same('2026-11-08 01:30:00',$accepted['paid_billing_starts_at']);
        test_assert_same(true,$accepted['accepted_paid_conversion']);test_assert_same('Recorded plan',$accepted['plan_name']);
        test_assert_same($accepted,SignupTrialConversionTerms::accepted(array_replace($row,['accepted_by'=>null])));
    },
    'conversion rejects corrupted consent, dates, identities, money and hash without repairing the record' => static function () use ($fixture): void {
        $row=$fixture();
        foreach (['customer_id'=>4,'plan_id'=>8,'accepted_by'=>12,'offer_revision'=>4,'trial_days'=>15,'paid_amount'=>'99.00',
            'currency'=>'EUR','terms_sha256'=>str_repeat('a',64),'accepted_at'=>'2026-02-30 01:30:00',
            'trial_starts_at'=>'2026-10-25 00:00:00','trial_ends_at'=>'2026-11-09 01:30:00',
            'accepted_terms'=>'null'] as $key=>$value) {
            test_assert_throws(static fn()=>SignupTrialConversionTerms::accepted(array_replace($row,[$key=>$value])),RuntimeException::class);
        }
        foreach (['accepted_paid_conversion'=>false,'schema_version'=>2,'conversion'=>'free_forever','actor_user_id'=>12,
            'paid_amount'=>'12.700','paid_billing_starts_at'=>'2026-11-09 01:30:00','unknown_field'=>'extra'] as $key=>$value) {
            $copy=$row;$accepted=json_decode($copy['accepted_terms'],true,512,JSON_THROW_ON_ERROR);$accepted[$key]=$value;
            $copy['accepted_terms']=json_encode($accepted,JSON_THROW_ON_ERROR);
            test_assert_throws(static fn()=>SignupTrialConversionTerms::accepted($copy),RuntimeException::class);
        }
        foreach (['broken', [], false] as $json) {
            test_assert_throws(static fn()=>SignupTrialConversionTerms::accepted(array_replace($row,['accepted_terms'=>$json])),RuntimeException::class);
        }
        test_assert_same($fixture(),$row);
    },
    'conversion preserves exact consent order and scalar types and rejects a stale embedded digest' => static function () use ($fixture): void {
        $row=$fixture();
        $accepted=json_decode($row['accepted_terms'],true,512,JSON_THROW_ON_ERROR);
        test_assert_same($accepted,SignupTrialConversionTerms::accepted($row));
        $digest=$accepted['terms_sha256'];
        $last=substr($digest,-1)==='a' ? 'b' : 'a';
        $reordered=['terms_sha256'=>$digest]+$accepted;
        foreach ([$reordered,array_replace($accepted,['terms_sha256'=>substr($digest,0,-1).$last]),
            array_replace($accepted,['schema_version'=>1.0]),array_replace($accepted,['schema_version'=>'1'])]
            as $candidate) {
            $copy=array_replace($row,['accepted_terms'=>json_encode($candidate,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)]);
            test_assert_throws(static fn()=>SignupTrialConversionTerms::accepted($copy),RuntimeException::class);
        }
    },
    'automatic conversion does not access billing storage without the internal boolean enablement' => static function (): void {
        foreach ([null,false,'1',1,'true'] as $flag) {
            test_assert_same(null,(new BillingService(new Application(['billing'=>['signup_trials_enabled'=>$flag]])))->convertExpiredSignupTrial(3));
        }
    },
];
