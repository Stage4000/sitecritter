<?php

declare(strict_types=1);

use App\Installer\LegacyPlanParity;

$sample = static function (bool $pro = false): array {
    $mailboxes = [];
    for ($id = 1; $id <= ($pro ? 8 : 3); $id++) {
        $mailboxes[] = ['reference'=>$id,'quota_mib'=>1024];
    }
    return ['tenant_key'=>$pro ? '223344556677aabb' : '1122334455667788',
        'allowance'=>$pro ? 10 : 5,'currency'=>'USD','invoice_total_minor'=>$pro ? 1800 : 1000,
        'next_renewal_utc'=>'2027-01-01T08:00:00Z','mailboxes'=>$mailboxes,
        'aliases'=>[['reference'=>20,'mailbox_reference'=>1],['reference'=>21,'mailbox_reference'=>2]]];
};
$encode = static fn (array $before, array $after): string => json_encode(
    ['version'=>1, 'before'=>$before, 'after'=>$after], JSON_THROW_ON_ERROR
);

return [
    'synthetic Starter and Pro observations match without conflating aliases with purchased inboxes' => static function () use ($sample,$encode): void {
        foreach ([false,true] as $pro) {
            $before = $sample($pro);
            $after = array_reverse($before,true);
            $after['mailboxes'] = array_reverse($after['mailboxes']);
            $after['aliases'] = array_reverse($after['aliases']);
            $result = LegacyPlanParity::review($encode($before,$after),null);
            test_assert_same('matched',$result['decision']);
            test_assert_same([],$result['changes']);
            test_assert_same(['allowance'=>$pro ? 10 : 5,'mailboxes'=>$pro ? 8 : 3,'aliases'=>2],$result['source']);
            $check = LegacyPlanParity::review($encode($after,$before),$result['source_sha256']);
            test_assert_same('matched',$check['decision']);
            test_assert_same($result['source_sha256'],$check['source_sha256']);
            test_assert_true(!str_contains(json_encode($result,JSON_THROW_ON_ERROR),$before['tenant_key']));
        }
    },
    'parity blocks changed entitlement invoice settlement currency renewal and alias target even when counts match' => static function () use ($sample,$encode): void {
        $before = $sample();
        $after = $before;
        $after['allowance'] = 3;
        $after['invoice_total_minor'] = 1200;
        $after['currency'] = 'CAD';
        $after['next_renewal_utc'] = '2027-01-02T08:00:00Z';
        $after['mailboxes'][1]['quota_mib'] = 2048;
        $after['aliases'][0]['mailbox_reference'] = 2;
        $result = LegacyPlanParity::review($encode($before,$after),null);
        test_assert_same('blocked',$result['decision']);
        test_assert_same(['allowance','currency','invoice_total_minor','next_renewal_utc','mailbox_quotas','alias_targets'],$result['changes']);
        $after = $before;
        $after['mailboxes'][2]['reference'] = 42;
        $after['aliases'][0]['reference'] = 99;
        test_assert_same(['mailbox_references','alias_references'],LegacyPlanParity::review($encode($before,$after),null)['changes']);
    },
    'recorded baseline catches source drift even if both current snapshots agree' => static function () use ($sample,$encode): void {
        $before = $sample(true);
        $first = LegacyPlanParity::review($encode($before,$before),null);
        $before['invoice_total_minor'] = 0;
        test_assert_same(['source_checkpoint_changed'],LegacyPlanParity::review($encode($before,$before),$first['source_sha256'])['changes']);
        $foreign = $before; $foreign['tenant_key'] = 'aabbccddeeff0011';
        test_assert_same(['tenant_key'],LegacyPlanParity::review($encode($before,$foreign),null)['changes']);
    },
    'malformed or unredacted observations fail closed' => static function () use ($sample,$encode): void {
        $clean = $sample();
        $invalid = [];
        $row = $clean; $row['aliases'][0]['mailbox_reference'] = 999; $invalid[] = $row;
        $row = $clean; $row['aliases'][] = $row['aliases'][0]; $invalid[] = $row;
        $row = $clean; $row['mailboxes'][] = $row['mailboxes'][0]; $invalid[] = $row;
        $row = $clean; $row['mailboxes'][0]['address'] = 'private@example.invalid'; $invalid[] = $row;
        $row = $clean; $row['invoice_total_minor'] = '1000'; $invalid[] = $row;
        $row = $clean; $row['next_renewal_utc'] = '2027-02-30T08:00:00Z'; $invalid[] = $row;
        $row = $clean; $row['next_renewal_utc'] = '2027-01-01'; $invalid[] = $row;
        $row = $clean; $row['aliases'] = array_fill(0,1001,$row['aliases'][0]); $invalid[] = $row;
        foreach ($invalid as $after) {
            test_assert_throws(static fn () => LegacyPlanParity::review($encode($clean,$after),null),InvalidArgumentException::class);
        }
        test_assert_throws(static fn () => LegacyPlanParity::review(str_repeat(' ',LegacyPlanParity::MAX_BYTES + 1),null),InvalidArgumentException::class);
        test_assert_throws(static fn () => LegacyPlanParity::review($encode($clean,$clean),'a'),InvalidArgumentException::class);
    },
    'a reviewed source cannot turn ambiguous plan or mailbox observations into a match' => static function () use ($sample, $encode): void {
        foreach ([false, true] as $pro) {
            $before = $sample($pro);
            $valid = $encode($before, $before);
            $pin = LegacyPlanParity::review($valid, null)['source_sha256'];
            $after = json_encode($before, JSON_THROW_ON_ERROR);
            $prefix = '{"version":1,"before":' . $after . ',"after":';
            foreach ([
                str_replace('"version":', '"version":1,"version":', $valid),
                str_replace('"before":', '"before":{},"before":', $valid),
                $prefix . str_replace('"allowance":', '"allowance":0,"allowance":', $after) . '}',
                $prefix . str_replace('"invoice_total_minor":', '"invoice_total_minor":777,"invoice_total_mino\u0072":', $after) . '}',
                $prefix . str_replace('"quota_mib":', '"quota_mib":512,"quota_mib":', $after) . '}',
                $prefix . str_replace('"mailbox_reference":', '"mailbox_reference":3,"mailbox_reference":', $after) . '}',
                $encode($before, array_replace($before, ['mailboxes'=>(object) $before['mailboxes']])),
                $encode(array_replace($before, ['aliases'=>(object) $before['aliases']]), $before),
            ] as $ambiguous) {
                test_assert_throws(static fn () => LegacyPlanParity::review($ambiguous, $pin), InvalidArgumentException::class);
            }
            test_assert_same('matched', LegacyPlanParity::review($valid, $pin)['decision']);
        }
        $empty = ['mailboxes'=>[], 'aliases'=>[]] + $sample();
        test_assert_same('matched', LegacyPlanParity::review($encode($empty, $empty), null)['decision']);
        $wrongType = array_replace($empty, ['mailboxes'=>(object) []]);
        test_assert_throws(static fn () => LegacyPlanParity::review($encode($empty, $wrongType), null), InvalidArgumentException::class);
    },
    'offline CLI exits visibly on mismatch without printing private input or creating files' => static function () use ($sample,$encode): void {
        $run = static function (string $input, array $args=[]): array {
            $process = proc_open([PHP_BINARY, dirname(__DIR__,2).'/bin/review-legacy-plan-parity.php',...$args],
                [['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
            test_assert_true(is_resource($process));
            fwrite($pipes[0],$input); fclose($pipes[0]);
            $out=stream_get_contents($pipes[1]); fclose($pipes[1]);
            $error=stream_get_contents($pipes[2]); fclose($pipes[2]);
            return [proc_close($process),$out,$error];
        };
        $before = $sample();
        [$code,$out,$error] = $run($encode($before,$before));
        test_assert_same(0,$code); test_assert_same('',$error);
        test_assert_same('matched',json_decode($out,true,12,JSON_THROW_ON_ERROR)['decision']);
        $pin = json_decode($out, true, 12, JSON_THROW_ON_ERROR)['source_sha256'];
        $duplicate = str_replace('"aliases":', '"aliases":"PRIVATE-EXPORT","aliases":', $encode($before, $before));
        [$code, $out, $error] = $run($duplicate, ['--expected-source', $pin]);
        test_assert_same(2, $code);
        test_assert_same('', $out);
        test_assert_true(str_contains($error, 'No changes were made.') && !str_contains($error, 'PRIVATE-EXPORT'));
        $after = $before; $after['allowance'] = 10;
        [$code,$out,$error] = $run($encode($before,$after));
        test_assert_same(2,$code); test_assert_same('',$error);
        test_assert_same(['allowance'],json_decode($out,true,12,JSON_THROW_ON_ERROR)['changes']);
        [$code,$out,$error] = $run('{"email":"PRIVATE-DATA@example.invalid"}');
        test_assert_same(2,$code); test_assert_same('',$out);
        test_assert_true(str_contains($error,'No changes were made.') && !str_contains($error,'PRIVATE-DATA'));
        test_assert_same(64,$run('{}',['--expected-source','invalid'])[0]);
    },
];
