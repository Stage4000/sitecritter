<?php
declare(strict_types=1);

use App\Services\TrialProgress;

$renderTrialBilling = static function (string $state, ?string $databaseNow = null, ?int $trialInvoiceId = null): string {
    $accepted = [
        'product_name' => 'Website hosting', 'plan_name' => 'Starter', 'paid_amount' => '12.70',
        'trial_starts_at' => '2026-12-01 12:00:00', 'trial_ends_at' => '2026-12-15 12:00:00',
        'terms_sha256' => str_repeat('a', 64),
    ];
    $record = ['status' => $state, 'canceled_at' => $state === 'canceled' ? '2026-12-05 10:00:00' : null];
    if ($databaseNow !== null) {
        $record['database_now'] = $databaseNow;
        $progress = TrialProgress::summarize($record, $accepted);
    }
    $identity = '1:2';
    $planId = 7;
    ob_start();
    require dirname(__DIR__, 2) . '/views/customer/signup-trial.php';
    return (string) ob_get_clean();
};

return [
    'At the recorded end, status changes without claiming an invoice or removing cancellation' => static function () use ($renderTrialBilling): void {
        foreach (['pending', 'active'] as $state) {
            $before = $renderTrialBilling($state, '2026-12-15 11:59:59');
            test_assert_true(!str_contains($before, 'Your trial period has ended.'));
            $atEnd = $renderTrialBilling($state, '2026-12-15 12:00:00');
            test_assert_true(str_contains($atEnd, 'Your trial period has ended.'));
            test_assert_true(!str_contains($atEnd, 'Your trial is active.'));
            test_assert_true(!str_contains($atEnd, 'Your trial request is recorded.'));
            test_assert_true(!str_contains($atEnd, 'an invoice was created'));
            test_assert_true(!str_contains($atEnd, '/dashboard#invoices'));
            test_assert_true(!str_contains($atEnd, 'action="/trials/7/setup"'));
            test_assert_true(str_contains($atEnd, 'action="/trials/7/cancel"'));
        }
    },
    'Converted trial links directly to recorded invoices without starting checkout or claiming payment' => static function () use ($renderTrialBilling): void {
        $html = $renderTrialBilling('converted', null, 42);
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $links = $xpath->query('//a[@href="/billing/invoices/42"]');
        if ($links === false) { throw new RuntimeException('Invoice link query failed.'); }
        test_assert_same(1, $links->length);
        test_assert_same('Review trial invoice #42', (string) $xpath->evaluate('normalize-space(//a[@href="/billing/invoices/42"])'));
        test_assert_true(str_contains($html, 'The paid service period starts only after payment.'));
        test_assert_true(str_contains($html, '$12.70 USD per month'));
        test_assert_same(2, (int) $xpath->evaluate('count(//dl//time[@datetime])'));
        test_assert_same(0, (int) $xpath->evaluate('count(//form)'));
    },
    'A converted trial with unverified invoice evidence shows the dashboard fallback without inferring payment' => static function () use ($renderTrialBilling): void {
        $html = $renderTrialBilling('converted');
        test_assert_true(str_contains($html, 'The linked invoice could not be verified.'));
        test_assert_true(str_contains($html, 'href="/dashboard#invoices"'));
        test_assert_true(!str_contains($html, 'an invoice was created'));
        test_assert_true(!str_contains($html, '/billing/invoices/'));
        test_assert_true(!str_contains($html, '<form'));
    },
    'Unconverted trials keep explicit native cancellation and do not imply an invoice exists' => static function () use ($renderTrialBilling): void {
        foreach (['pending', 'active', 'canceled'] as $state) {
            $html = $renderTrialBilling($state);
            test_assert_true(!str_contains($html, 'Review invoices and payment status'));
            $document = new DOMDocument();
            $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $cancellable = $state !== 'canceled';
            test_assert_same($cancellable ? 1 : 0, (int) $xpath->evaluate('count(//form[@method="post"][@action="/trials/7/cancel"])'));
            if ($cancellable) {
                test_assert_same(1, (int) $xpath->evaluate('count(//input[@name="cancel_trial"][@required][not(@checked)])'));
                test_assert_same(1, (int) $xpath->evaluate('count(//input[@name="trial_identity"][@value="1:2"])'));
                test_assert_same(1, (int) $xpath->evaluate('count(' . '//input[@name="terms_sha256"][@value="' . str_repeat('a', 64) . '"]' . ')'));
                test_assert_same(1, (int) $xpath->evaluate('count(//form//input[@name="_csrf"])'));
                test_assert_same(0, (int) $xpath->evaluate('count(//details//form[@action="/trials/7/cancel"])'));
            } else {
                test_assert_true(str_contains($html, 'No invoice will be created from this trial.'));
            }
        }
    },
];
