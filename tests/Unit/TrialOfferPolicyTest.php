<?php
declare(strict_types=1);

use App\Application;
use App\Hosting\HeldNativeHostingRuntime;
use App\Services\RawHostingPurchasePolicy;
use Tests\Support\BuilderOfferRuntime;

return [
    'Ordinary setup and trial policy are independent admission requirements' => static function (): void {
        $website = ['id' => 1, 'service_type' => 'website_hosting', 'builder_enabled' => 1];
        $unavailable = new RawHostingPurchasePolicy(new Application([]));
        test_assert_same(false, $unavailable->allowsStandardOffer($website));
        test_assert_same(false, $unavailable->allowsTrialOffer($website));

        $ordinary = new RawHostingPurchasePolicy(new Application([], new BuilderOfferRuntime()));
        test_assert_true($ordinary->allowsStandardOffer($website));
        test_assert_same(false, $ordinary->allowsTrialOffer($website));

        $transport = static fn(string $request): never => throw new LogicException('No broker I/O during offer checks.');
        $accepted = false;
        $broker = new HeldNativeHostingRuntime($transport, trialPolicy: static function () use (&$accepted): bool {
            if (!$accepted) { throw new RuntimeException('Policy verification unavailable.'); }
            return true;
        });
        $app = new Application([], $broker);
        $policy = new RawHostingPurchasePolicy($app);
        test_assert_same(false, $app->hostingRuntime()->trialPolicyAccepted());
        test_assert_same(false, $policy->allowsTrialOffer($website));
        $accepted = true;
        test_assert_true($app->hostingRuntime()->trialPolicyAccepted());
        test_assert_same(false, $policy->allowsTrialOffer($website));
    },
    'Acceptance cannot turn a pilot, non-website or malformed plan into a trial' => static function (): void {
        $policy = new RawHostingPurchasePolicy(new Tests\Support\TrialLedgerApplication([]));
        $website = ['id' => 1, 'service_type' => 'website_hosting', 'builder_enabled' => 1];
        test_assert_true($policy->allowsTrialOffer($website));
        foreach (['service_type' => 'email_hosting', 'raw_hosting_pilot' => 1, 'builder_enabled' => null] as $field => $value) {
            test_assert_same(false, $policy->allowsTrialOffer([$field => $value] + $website));
        }
    },
];
