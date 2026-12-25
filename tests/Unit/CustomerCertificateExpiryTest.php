<?php

declare(strict_types=1);

$render = static function (array $record, ?DateTimeImmutable $certificateNow = null): string {
    $service = [
        'id' => 17,
        'domains' => [['id' => 21, 'domain_name' => 'owned.example.invalid']],
        'certificates' => [array_replace([
            'id' => 41,
            'domain_id' => 21,
            'common_name' => 'owned.example.invalid',
            'provider' => 'acme-dns01-certbot',
            'status' => 'active',
            'issued_at' => '1999-01-01 00:00:00',
        ], $record)],
    ];
    $isWebsiteService = true;
    $parentId = 0;
    ob_start();
    try {
        require dirname(__DIR__, 2) . '/views/customer/partials/service-certificates.php';
        return (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
};

return [
    'certificate rows for another hostname do not label the current domain active or expired' => static function () use ($render): void {
        foreach (['active', 'failed', 'pending'] as $status) {
            $html = $render(['common_name'=>'former.example.invalid', 'status'=>$status,
                'expires_at'=>'2099-01-01 00:00:00', 'last_error'=>'PRIVATE_PRIOR_HOST_FAILURE']);
            test_assert_true(str_contains($html, '>Different hostname</span>'));
            test_assert_true(str_contains($html, 'This record is not evidence for the current domain.'));
            test_assert_true(str_contains($html, '/services/17#connected-domain-21'));
            test_assert_true(str_contains($html, 'Review current domain'));
            foreach (['Recorded active', 'Expired on record', 'Review DNS for', 'PRIVATE_PRIOR_HOST_FAILURE'] as $unexpected) {
                test_assert_true(!str_contains($html, $unexpected));
            }
        }
        $missing = $render(['common_name'=>null, 'expires_at'=>'2099-01-01 00:00:00']);
        test_assert_true(str_contains($missing, '>Hostname unavailable</span>'));
    },
    'expired active record is not presented as live HTTPS evidence' => static function () use ($render): void {
        $html = $render(['expires_at' => '2000-01-01 00:00:00']);
        test_assert_true(str_contains($html, '>Expired on record</span>'));
        test_assert_true(!str_contains($html, 'Recorded active'));
        test_assert_true(str_contains($html, 'does not tell you which certificate your website serves now'));
        test_assert_true(str_contains($html, 'stop if your browser shows a security warning'));
        test_assert_true(str_contains($html, 'certificate #41'));
        test_assert_true(str_contains($html, '/services/17#connected-domain-21'));
        test_assert_true(!str_contains($html, 'This certificate request did not complete.'));
    },
    'renewal diagnostics stay hidden even when the saved active certificate expired' => static function () use ($render): void {
        $html = $render(['expires_at' => '2000-01-01T00:00:00+01:00', 'last_error' => 'private renewal diagnostic']);
        test_assert_true(str_contains($html, 'Expired on record'));
        test_assert_true(str_contains($html, 'The last certificate update did not complete.'));
        test_assert_same(1, substr_count($html, 'certificate #41'));
        test_assert_true(!str_contains($html, 'private renewal diagnostic'));
    },
    'valid unexpired active record stays distinct from expiry or failure' => static function () use ($render): void {
        $html = $render(['expires_at' => '2099-01-01T00:00:00Z']);
        test_assert_true(str_contains($html, '>Recorded active</span>'));
        test_assert_true(str_contains($html, 'Expires: 2099-01-01T00:00:00Z'));
        test_assert_true(!str_contains($html, 'Expired on record'));
    },
    'near-term review uses verified saved dates and the exact current hostname without renewal claims' => static function () use ($render): void {
        $now = new DateTimeImmutable('2026-12-25T12:00:00Z');
        $html = $render(['expires_at'=>'2027-01-04T12:00:00Z'],$now);
        test_assert_true(str_contains($html,'Within 10 days of the saved expiry'));
        test_assert_true(str_contains($html,'does not verify live HTTPS or confirm that renewal is scheduled'));
        test_assert_true(str_contains($html,'>Recorded active</span>'));
        test_assert_true(str_contains($html,'Review DNS for owned.example.invalid'));
        test_assert_same(1,substr_count($html,'certificate #41'));
        $hour = $render(['expires_at'=>'2026-12-25T12:30:00Z'],$now);
        test_assert_true(str_contains($hour,'Less than 24 hours until the saved expiry'));
        $day = $render(['expires_at'=>'2026-12-26T12:00:00Z'],$now);
        test_assert_true(str_contains($day,'Within 1 day of the saved expiry'));
        foreach ([
            ['expires_at'=>'2027-01-04T12:00:01Z'],
            ['expires_at'=>'2026-12-25T12:00:00Z'],
            ['expires_at'=>'2026-12-26T12:00:00Z','common_name'=>'former.example.invalid'],
            ['expires_at'=>'2026-12-26T12:00:00Z','domain_id'=>99],
            ['expires_at'=>'2026-12-26T12:00:00Z','provider'=>'internal-simulated'],
            ['expires_at'=>'2026-12-26T12:00:00Z','issued_at'=>'2099-01-01 00:00:00'],
            ['expires_at'=>'2026-12-26T12:00:00Z','status'=>'pending'],
        ] as $record) {
            test_assert_true(!str_contains($render($record,$now),'Recorded expiry review'));
        }
    },
    'an apparent expiry is not trusted without a usable issuance date' => static function () use ($render): void {
        foreach ([null, 'yesterday', '2001-01-01 00:00:00', '2099-01-01 00:00:00'] as $issued) {
            $html = $render(['issued_at' => $issued, 'expires_at' => '2000-01-01 00:00:00']);
            test_assert_true(str_contains($html, '>Dates need review</span>'));
            test_assert_true(str_contains($html, 'This record does not verify live HTTPS.'));
            test_assert_true(!str_contains($html, 'Expired on record'));
            test_assert_true(!str_contains($html, 'Recorded active'));
        }
    },
    'missing malformed and normalized impossible dates are unknown' => static function () use ($render): void {
        foreach ([null, '2000-02-30 00:00:00', 'yesterday', '<untrusted>', ['2000-01-01']] as $expiry) {
            $html = $render(['expires_at' => $expiry]);
            test_assert_true(str_contains($html, '>Expiry unknown</span>'));
            test_assert_true(str_contains($html, 'This record does not verify live HTTPS.'));
            test_assert_true(!str_contains($html, 'Expired on record'));
            test_assert_true(!str_contains($html, 'untrusted'));
        }
    },
    'simulated and unknown active records have no real issuance or expiration claims' => static function () use ($render): void {
        foreach (['internal-simulated' => 'Simulation only', 'legacy-issuer' => 'Issuer unverified'] as $provider => $label) {
            $html = $render(['provider' => $provider, 'issued_at' => '2000-01-01 00:00:00', 'expires_at' => '2099-01-01 00:00:00']);
            test_assert_true(str_contains($html, '>' . $label . '</span>'));
            test_assert_true(str_contains($html, 'does not establish real issuance or verify live HTTPS'));
            test_assert_true(!str_contains($html, 'Recorded active'));
            test_assert_true(!str_contains($html, 'Issued:'));
            test_assert_true(!str_contains($html, 'Expires:'));
        }
    },
    'failed or pending requests preserve their own state even with an old date' => static function () use ($render): void {
        foreach (['failed', 'pending'] as $status) {
            $html = $render(['status' => $status, 'expires_at' => '2000-01-01 00:00:00']);
            test_assert_true(str_contains($html, '>' . ucfirst($status) . '</span>'));
            test_assert_true(!str_contains($html, 'Expired on record'));
        }
    },
];
