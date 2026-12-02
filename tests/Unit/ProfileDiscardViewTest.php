<?php
declare(strict_types=1);
return [
    'Account discard markup distinguishes confirmed baselines from uncertain native renders and retains the baseline version' => static function (): void {
        foreach ([[true,true,'true'],[true,false,'false'],[false,null,'true'],[true,null,'false']] as [$unsaved,$safe,$expected]) {
            $profile=['user_id'=>1,'customer_id'=>1,'full_name'=>'Saved Owner','company_name'=>'Saved Company',
                'email'=>'owner@example.test','billing_email'=>'billing@example.test','version'=>str_repeat('b',64)];
            $values=['full_name'=>'Edited names','company_name'=>'Edited company'];
            $errors=[];$message='';$form_version=str_repeat('a',64);
            unset($discardSafe);
            if($safe!==null)$discardSafe=$safe;
            ob_start();require dirname(__DIR__,2).'/views/customer/profile.php';$html=(string)ob_get_clean();
            test_assert_true(str_contains($html,'data-discard-safe="'.$expected.'"'));
            test_assert_true(str_contains($html,'data-saved-profile-version="'.str_repeat('b',64).'"'));
            test_assert_true(str_contains($html,'name="profile_version" value="'.str_repeat('a',64).'"'));
            test_assert_true(str_contains($html,'data-profile-discard hidden>Discard unsaved edits'));
            test_assert_true(str_contains($html,'href="/account"'));
        }
    },
];
