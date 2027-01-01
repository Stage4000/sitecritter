<?php

declare(strict_types=1);

use App\Services\HostingOfferBudget;

$example = static function (): string {
    $doc = file_get_contents(dirname(__DIR__, 2) . '/docs/hosting-offer-costs.md');
    test_assert_same(1, preg_match('/```json\n(.*?)\n```/s', $doc, $matches));
    return $matches[1];
};
$compare = static fn (array $data): array => HostingOfferBudget::compare(json_encode($data, JSON_THROW_ON_ERROR));

return [
    'hosting review keeps existing allocation out of incremental cash and compares the same paid seats' =>
    static function () use ($example): void {
        $result = HostingOfferBudget::compare($example());
        test_assert_same(4096, $result['total_inbox_quota_mb']);
        test_assert_same(400, $result['inbox_revenue_cents']);
        test_assert_same(3900, $result['website_revenue_cents']);
        test_assert_same(4300, $result['total_revenue_cents']);
        test_assert_same(3700, $result['operating_cost_cents']);
        test_assert_same([
            'incremental_cost_cents' => 4000, 'allocated_cost_cents' => 503, 'full_cost_cents' => 4503,
            'incremental_balance_cents' => 300, 'full_balance_cents' => -203, 'break_even_website_cents' => 1368,
        ], $result['sc_dev']);
        test_assert_same([
            'incremental_cost_cents' => 5000, 'allocated_cost_cents' => 0, 'full_cost_cents' => 5000,
            'incremental_balance_cents' => -700, 'full_balance_cents' => -700, 'break_even_website_cents' => 1534,
        ], $result['dedicated']);
        test_assert_same(1000, $result['upgrade_incremental_delta_cents']);
        test_assert_same(497, $result['upgrade_full_cost_delta_cents']);
    },
    'hosting review rounds up only when necessary and keeps cheaper dedicated quotes visible' =>
    static function () use ($example, $compare): void {
        $data = json_decode($example(), true, 5, JSON_THROW_ON_ERROR);
        $data['paid_inboxes'] = 0;
        $data['dedicated_cents'] = ['gateway' => 50, 'bandwidth' => 0];
        $report = $compare($data);
        test_assert_same(0, $report['inbox_revenue_cents']);
        test_assert_same(1501, $report['sc_dev']['break_even_website_cents']);
        test_assert_same(-250, $report['upgrade_incremental_delta_cents']);
        test_assert_same(-753, $report['upgrade_full_cost_delta_cents']);
        $data['paid_inboxes'] = 46;
        test_assert_same(0, $compare($data)['sc_dev']['break_even_website_cents']);
        $data['paid_inboxes'] = 10_000_000;
        $data['paid_websites'] = $data['website_cents'] = 1_000_000;
        test_assert_same(1_001_000_000_000, $compare($data)['total_revenue_cents']);
    },
    'hosting review never assumes missing costs, coerces money or counts unrelated terms' =>
    static function () use ($example, $compare): void {
        $sample = json_decode($example(), true, 5, JSON_THROW_ON_ERROR);
        foreach (['operations_cents', 'sc_dev_cents', 'dedicated_cents'] as $key) {
            foreach (array_keys($sample[$key]) as $line) {
                $data = $sample;
                unset($data[$key][$line]);
                test_assert_throws(static fn () => $compare($data), InvalidArgumentException::class);
            }
        }
        foreach ([
            ['version' => 2], ['currency' => 'CAD'], ['paid_websites' => 0], ['paid_inboxes' => -1],
            ['aliases' => 10], ['website_cents' => '100'], ['website_cents' => 99.8],
            ['paid_inboxes' => true], ['paid_websites' => 1_000_001], ['paid_inboxes' => 10_000_001],
            ['sc_dev_cents' => ['allocation' => 0]], ['dedicated_cents' => ['gateway' => 0]],
            ['operations_cents' => ['payment_fees' => -1]], ['operations_cents' => ['storage' => 1_000_000_001]],
        ] as $change) {
            test_assert_throws(static fn () => $compare(array_replace_recursive($sample, $change)), InvalidArgumentException::class);
        }
    },
    'actual offer CLI reports losses and withholds malformed or ambiguous observations' =>
    static function () use ($example): void {
        $run = static function (string $input, array $args = []): array {
            $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/review-hosting-offer.php', ...$args],
                [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes);
            test_assert_true(is_resource($process));
            fwrite($pipes[0], $input);
            fclose($pipes[0]);
            $out = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            return [proc_close($process), $out, $error];
        };
        [$status, $out, $error] = $run($example());
        test_assert_same(0, $status);
        test_assert_same('', $error);
        test_assert_same(HostingOfferBudget::compare($example()), json_decode($out, true, 5, JSON_THROW_ON_ERROR));
        foreach ([
            '{"private":"SENSITIVE"}', '{', str_pad($example(), HostingOfferBudget::MAX_BYTES + 1),
            str_replace('"storage":', '"storag\u0065": 0, "storage":', $example()),
        ] as $bad) {
            [$status, $out, $error] = $run($bad);
            test_assert_same(2, $status);
            test_assert_same('', $out);
            test_assert_true(str_contains($error, 'No comparison') && !str_contains($error, 'SENSITIVE'));
        }
        test_assert_same(64, $run($example(), ['unexpected'])[0]);
    },
];
