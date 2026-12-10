<?php

declare(strict_types=1);

use App\Services\RawSiteRestoreReview;

function raw_site_restore_review_fixture(): array
{
    return [
        'backup'=>['customer_id'=>1,'service_id'=>10,'job_id'=>31,'attempt_id'=>41],
        'backup_receipt_sha256'=>str_repeat('a',64),
        'destination'=>['customer_id'=>1,'service_id'=>20,'authority_sha256'=>str_repeat('b',64)],
        'restore_request_id'=>51,
    ];
}

return [
    'raw review pins the exact source, separate destination and restore request without storage effects' => static function (): void {
        $plan = raw_site_restore_review_fixture();
        $saved = RawSiteRestoreReview::fingerprint($plan);
        $ordered = array_reverse($plan, true);
        $ordered['backup'] = array_reverse($ordered['backup'], true);
        test_assert_same($saved, RawSiteRestoreReview::fingerprint($ordered));
        RawSiteRestoreReview::assertUnchanged($ordered, $saved);
        foreach ([['backup','service_id',11], ['backup','job_id',33], ['backup','attempt_id',42],
            ['destination','service_id',22], ['destination','authority_sha256',str_repeat('c',64)]] as [$side,$field,$change]) {
            $fresh = $plan; $fresh[$side][$field] = $change;
            test_assert_throws(fn () => RawSiteRestoreReview::assertUnchanged($fresh, $saved), DomainException::class);
        }
        test_assert_throws(fn () => RawSiteRestoreReview::assertUnchanged(
            array_replace($plan, ['backup_receipt_sha256'=>str_repeat('c',64)]), $saved), DomainException::class);
        test_assert_throws(fn () => RawSiteRestoreReview::assertUnchanged(
            array_replace($plan, ['restore_request_id'=>52]), $saved), DomainException::class);
    },
    'private raw review CLI defaults off and never applies or accepts an ambiguous record' => static function (): void {
        $invoke = static function (string $input, bool $enabled = true, array $arguments = []): array {
            $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/raw-site-restore-review.php', ...$arguments],
                [['pipe','r'], ['pipe','w'], ['pipe','w']], $pipes, null,
                ['SITECRITTER_PRIVATE_RAW_RESTORE_REVIEW'=>$enabled ? '1' : '0']);
            test_assert_true(is_resource($process));
            fwrite($pipes[0], $input);
            fclose($pipes[0]);
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            return [proc_close($process), $stdout, $stderr];
        };
        $plan = raw_site_restore_review_fixture();
        $json = json_encode($plan, JSON_THROW_ON_ERROR);
        test_assert_same([78, '', "Private raw restore review is disabled.\n"], $invoke($json, false));
        [$status, $output, $error] = $invoke($json . "\n");
        test_assert_same(0, $status);
        test_assert_same('', $error);
        test_assert_same(['mode'=>'review_only','review_sha256'=>RawSiteRestoreReview::fingerprint($plan),'restore_authorized'=>false],
            json_decode($output, true, 8, JSON_THROW_ON_ERROR));

        test_assert_same(64, $invoke($json, true, ['--apply'])[0]);
        $duplicate = substr($json, 0, -1) . ',"restore_request_id":51}';
        foreach ([$duplicate, $json . str_repeat('x', 4097), $json . ' PRIVATE-FIXTURE'] as $input) {
            [$status, $out, $error] = $invoke($input);
            test_assert_same(65, $status);
            test_assert_same('', $out);
            test_assert_true(!str_contains($error, 'PRIVATE-FIXTURE'));
        }
    },
    'raw review refuses same-site, cross-owner, malformed and incomplete destination proposals' => static function (): void {
        $plan = raw_site_restore_review_fixture();
        foreach ([
            array_replace($plan, ['destination'=>array_replace($plan['destination'], ['service_id'=>10])]),
            array_replace($plan, ['destination'=>array_replace($plan['destination'], ['customer_id'=>2])]),
            array_replace($plan, ['destination'=>array_replace($plan['destination'], ['authority_sha256'=>str_repeat('0',64)])]),
            array_replace($plan, ['restore_request_id'=>'51']),
            array_replace($plan, ['backup_receipt_sha256'=>str_repeat('A',64)]),
            array_replace($plan, ['backup'=>array_diff_key($plan['backup'], ['attempt_id'=>true])]),
            $plan+['path'=>'PRIVATE-FIXTURE'],
        ] as $invalid) {
            test_assert_throws(fn () => RawSiteRestoreReview::fingerprint($invalid), DomainException::class);
        }
    },
];
