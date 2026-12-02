<?php
declare(strict_types=1);

use App\Application;
use App\Services\SignupTrialEnrollment;

return [
    'trial enrollment stays unavailable without an explicit internal enablement' => static function (): void {
        foreach ([null, false, '1', 1, 'true'] as $flag) {
            $service = new SignupTrialEnrollment(new Application(['billing'=>['signup_trials_enabled'=>$flag]]));
            test_assert_throws(static fn () => $service->start(1, 1, 1, '1', str_repeat('a', 64)),
                RuntimeException::class, 'not available yet');
        }
    },
    'trial acceptance rejects implicit consent and switched identities before database access' => static function (): void {
        $prior = $_SESSION ?? [];
        try {
            $_SESSION = ['auth_user_id'=>1];
            $service = new SignupTrialEnrollment(new Application(['billing'=>['signup_trials_enabled'=>true]]));
            foreach ([true, 1, 'yes', null, ['1'], '0'] as $consent) {
                test_assert_throws(static fn () => $service->start(1, 1, 1, $consent, str_repeat('a', 64)),
                    RuntimeException::class, 'Sign in directly');
            }
            foreach (['', str_repeat('A', 64), str_repeat('a', 63), [], true] as $hash) {
                test_assert_throws(static fn () => $service->start(1, 1, 1, '1', $hash), RuntimeException::class, 'Sign in directly');
            }
            foreach (['customer_support_session', 'admin_customer_preview'] as $marker) {
                $_SESSION = ['auth_user_id'=>1, $marker=>[]];
                test_assert_throws(static fn () => $service->start(1, 1, 1, '1', str_repeat('a', 64)),
                    RuntimeException::class, 'Sign in directly');
            }
            $_SESSION = ['auth_user_id'=>2];
            test_assert_throws(static fn () => $service->start(1, 1, 1, '1', str_repeat('a', 64)), RuntimeException::class, 'Sign in directly');
        } finally { $_SESSION = $prior; }
    },
];
