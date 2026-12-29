<?php

declare(strict_types=1);

use App\Services\NativeMailAdmission;

return [
    'Native submission refuses unavailable DNS before transport and preserves deliberate Forms recovery' => static function (): void {
        $process = proc_open([
            PHP_BINARY, '-d', 'disable_functions=mail,dns_get_record', '-d', 'sendmail_path=/bin/false',
            dirname(__DIR__) . '/Support/NativeMailHandoff.php',
        ], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
        test_assert_true(is_resource($process));
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        test_assert_same(0, proc_close($process), (string) $output);
        test_assert_same("Verified native handoff boundary\n", $output);
    },
    'Injecting the transport never authorizes an unbound sender' => static function (): void {
        $calls = 0;
        $submit = static function () use (&$calls): bool { ++$calls; return true; };
        $mail = new App\Services\TransactionalEmailService('mail', 'sender@studio.test', 'Studio', '', $submit);
        test_assert_throws(static fn() => $mail->send('owner@studio.test', 'Subject', 'Body'),
            App\Services\NotificationTransportRefused::class, 'outgoing sender');
        $alerts = new App\Services\FormsDeliveryTransport(['transport'=>'mail', 'from_address'=>'sender@studio.test'], $submit);
        test_assert_same('failed_preflight', $alerts->send('owner@studio.test', 'Body'));
        test_assert_same(0, $calls);
    },
    'Native mail requires an explicit aligned sending identity before asking DNS' => static function (): void {
        $calls = 0;
        $resolver = static function () use (&$calls): array { ++$calls; return []; };
        $binding = ['domain' => 'studio.test', 'ipv4' => '192.0.2.36'];
        foreach ([[], ['domain' => 'studio.test'], ['ipv4' => '192.0.2.36'],
            ['domain' => 'studio.test', 'ipv4' => 'not an IP'], ['domain' => 'test', 'ipv4' => '192.0.2.36']] as $config) {
            test_assert_same(false, (new NativeMailAdmission($config, $resolver))->allows('hello@studio.test'));
        }
        $gate = new NativeMailAdmission($binding, $resolver);
        test_assert_same(true, $gate->configuredFor('hello@studio.test'));
        foreach (['hello@notstudio.test', 'x@other.studio.test', 'x@studio.test.invalid', "x\n@studio.test"] as $sender) {
            test_assert_same(false, $gate->allows($sender));
        }
        test_assert_same(0, $calls);
    },
    'Every native submission requires current exact owner answers and an explicit egress match' => static function (): void {
        $binding = ['domain' => 'studio.test', 'ipv4' => '192.0.2.36'];
        $sender = 'owner@Studio.TEST';
        $spf = 'v=spf1 ip4:192.0.2.36 -all';
        $dmarc = 'v=DMARC1; p=reject; aspf=s;';
        $answers = [['other=unrelated', $spf], [$dmarc]];
        $seen = [];
        $gate = new NativeMailAdmission($binding, static function (string $name, int $type) use (&$answers, &$seen): array {
            $seen[] = [$name, $type];
            $lines = $answers[$name === 'studio.test.' ? 0 : 1];
            return array_map(static fn(string $text): array => ['host' => $name, 'type' => 'TXT', 'txt' => $text], $lines);
        });
        test_assert_same(true, $gate->allows($sender));
        test_assert_same([['studio.test.', DNS_TXT], ['_dmarc.studio.test.', DNS_TXT]], $seen);
        foreach ([
            [[], [$dmarc]], [[$spf], []], [[$spf, $spf], [$dmarc]], [[$spf], [$dmarc, $dmarc]],
            [['v=spf1 ip4:192.0.2.37 -all'], [$dmarc]], [['v=spf1 +all'], [$dmarc]],
            [[$spf . ' +all'], [$dmarc]], [['v=spf1 include:other.test -all'], [$dmarc]],
            [[$spf], ['v=DMARC1']], [[$spf], ['v=DMARC1;']], [[$spf], ['v=DMARC1; p=reject;;']],
            [[$spf], ['v=DMARC1; p=reject; p=none']], [[$spf], ['v=DMARC1; p=wrong']],
            [[$spf], ['v=DMARC1; rua=mailto:x@studio.test']], [[$spf], ['v=DMARC1; p=none; rua=not-an-address']],
            [[$spf], ['v=DMARC1; p=reject; sp=bad']], [[$spf], ["v=DMARC1; p=reject\n"]],
        ] as $revision) {
            $answers = $revision;
            test_assert_same(false, $gate->allows($sender));
        }
        $answers = [[$spf], ['v=DMARC1; p=quarantine; adkim=r']];
        test_assert_same(true, $gate->allows($sender));
        foreach ([false, null, [], [null], [['type' => 'CNAME', 'host' => 'studio.test']],
            [['type' => 'TXT', 'host' => 'other.test', 'txt' => $spf]]] as $bad) {
            test_assert_same(false, (new NativeMailAdmission($binding, static fn() => $bad))->allows($sender));
        }
        $offline = new NativeMailAdmission($binding, static fn() => throw new RuntimeException('Resolver unavailable'));
        test_assert_same(false, $offline->allows($sender));
    },
    'The managed mail template requires matching live MX and A records without following untrusted targets' => static function (): void {
        $binding = ['domain' => 'studio.test', 'ipv4' => '192.0.2.36', 'host' => 'mx.studio.test'];
        $sender = 'team@studio.test';
        $mx = ['host' => 'studio.test', 'type' => 'MX', 'target' => 'MX.STUDIO.TEST.'];
        $address = ['host' => 'mx.studio.test', 'type' => 'A', 'ip' => $binding['ipv4']];
        $seen = [];
        $resolver = static function (string $owner, int $type) use (&$mx, &$address, &$seen): array {
            $seen[] = [$owner, $type];
            return match ($type) {
                DNS_TXT => [['host' => $owner, 'type' => 'TXT', 'txt' => str_starts_with($owner, '_dmarc.')
                    ? 'v=DMARC1; p=none; rua=mailto:postmaster@studio.test' : 'v=spf1 mx a:mx.studio.test -all']],
                DNS_MX => [$mx],
                DNS_A => [$address],
            };
        };
        $gate = new NativeMailAdmission($binding, $resolver);
        test_assert_same(true, $gate->allows($sender));
        test_assert_same([['studio.test.', DNS_TXT], ['_dmarc.studio.test.', DNS_TXT],
            ['studio.test.', DNS_MX], ['mx.studio.test.', DNS_A]], $seen);
        $address['ip'] = '192.0.2.99';
        test_assert_same(false, $gate->allows($sender));
        $address['ip'] = $binding['ipv4'];
        $mx['target'] = 'mx.studio.test..';
        test_assert_same(false, $gate->allows($sender));
        $mx['target'] = 'foreign.test';
        $seen = [];
        test_assert_same(false, $gate->allows($sender));
        test_assert_same([['studio.test.', DNS_TXT], ['_dmarc.studio.test.', DNS_TXT], ['studio.test.', DNS_MX]], $seen);
    },
];
