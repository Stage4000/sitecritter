<?php

declare(strict_types=1);

use App\Services\BindAuthoritativeDnsService;
use App\Services\BindZoneRenderer;
use App\Services\BindZoneFilePublication;

return [
    'bind zone renderer outputs soa, ns, and record lines with fqdn normalization' => static function (): void {
        test_assert_true(class_exists(BindZoneRenderer::class), 'BindZoneRenderer class is missing.');

        $renderer = new BindZoneRenderer();
        $zone = $renderer->render(
            'example.com',
            [
                ['type' => 'A', 'host' => '@', 'value' => '203.0.113.10', 'ttl' => 3600, 'priority' => null],
                ['type' => 'CNAME', 'host' => 'www', 'value' => 'example.com', 'ttl' => 3600, 'priority' => null],
                ['type' => 'MX', 'host' => '@', 'value' => 'mail.example.com', 'ttl' => 3600, 'priority' => 10],
                ['type' => 'TXT', 'host' => '@', 'value' => 'v=spf1 mx -all', 'ttl' => 3600, 'priority' => null],
            ],
            ['ns1.example.com', 'ns2.example.com'],
            3600,
            2026042401
        );

        test_assert_true(str_contains($zone, '$TTL 3600'));
        test_assert_true(str_contains($zone, '@ IN SOA ns1.example.com. hostmaster.example.com.'));
        test_assert_true(str_contains($zone, '@ IN NS ns1.example.com.'));
        test_assert_true(str_contains($zone, '@ 3600 IN A 203.0.113.10'));
        test_assert_true(str_contains($zone, 'www 3600 IN CNAME example.com.'));
        test_assert_true(str_contains($zone, '@ 3600 IN MX 10 mail.example.com.'));
        test_assert_true(str_contains($zone, '@ 3600 IN TXT "v=spf1 mx -all"'));
    },
    'bind authoritative dns service writes zone files and runs reload command when enabled' => static function (): void {
        test_assert_true(class_exists(BindAuthoritativeDnsService::class), 'BindAuthoritativeDnsService class is missing.');

        $zoneDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'bind-zone-test-' . uniqid('', true);
        $capturedCommand = '';

        try {
            $service = new BindAuthoritativeDnsService([
                'runtime_mode' => 'bind',
                'bind_zone_dir' => $zoneDir,
                'bind_reload_command' => 'rndc reload example.com',
                'nameservers' => ['ns1.example.com', 'ns2.example.com'],
                'default_ttl' => 3600,
            ], null, static function (string $command) use (&$capturedCommand): array {
                $capturedCommand = $command;

                return [
                    'exit_code' => 0,
                    'stdout' => 'reloaded',
                    'stderr' => '',
                ];
            });

            $result = $service->syncZone('example.com', [
                ['type' => 'A', 'host' => '@', 'value' => '203.0.113.10', 'ttl' => 3600, 'priority' => null],
            ]);

            $zoneFile = $zoneDir . DIRECTORY_SEPARATOR . 'example.com.zone';

            test_assert_true($result['enabled'] === true);
            test_assert_same($zoneFile, $result['zone_file']);
            test_assert_true(is_file($zoneFile), 'Expected bind zone file to be written.');
            test_assert_same('/usr/sbin/rndc reload example.com', $capturedCommand);
        } finally {
            $zoneFile = $zoneDir . DIRECTORY_SEPARATOR . 'example.com.zone';
            foreach ([$zoneFile,$zoneFile.'.publication',$zoneFile.'.serial-attempt'] as $fixture) {
                if (is_file($fixture)) { @unlink($fixture); }
            }

            if (is_dir($zoneDir)) {
                @unlink($zoneFile . '.lock');
                @rmdir($zoneDir);
            }
        }
    },
    'a failed authoritative reload restores the former disk contents but does not attempt another reload' => static function (): void {
        $dir = sys_get_temp_dir() . '/sc-dns-keep-' . bin2hex(random_bytes(8));
        mkdir($dir,0700);
        $zone = $dir . '/fixture.invalid.zone';
        $old = (new BindZoneRenderer())->render('fixture.invalid', [['type'=>'A','host'=>'@','value'=>'203.0.113.11']],
            ['ns1.fixture.invalid','ns2.fixture.invalid'], serial: 2026120901);
        $calls = 0;
        file_put_contents($zone,$old);
        chmod($zone,0640);
        try {
            $bind = new BindAuthoritativeDnsService([
                'runtime_mode'=>'bind', 'bind_zone_dir'=>$dir, 'bind_reload_command'=>'rndc reload',
                'nameservers'=>['ns1.fixture.invalid','ns2.fixture.invalid'],
            ], null, static function () use (&$calls,$zone): array {
                $calls++;
                test_assert_true(str_contains((string) file_get_contents($zone), '@ 3600 IN A 203.0.113.10'));
                return ['exit_code'=>1,'stderr'=>'Synthetic could not confirm reload'];
            });
            test_assert_throws(static fn () => $bind->syncZone('fixture.invalid',[
                ['type'=>'A','host'=>'@','value'=>'203.0.113.10','ttl'=>3600,'priority'=>null],
            ]), RuntimeException::class, 'prior disk state was restored; the live zone is unverified');
            test_assert_same(1,$calls);
            test_assert_same($old,file_get_contents($zone));
            clearstatcache(true,$zone);
            test_assert_same(0640,fileperms($zone) & 0777);
            test_assert_same([],glob($dir . '/.zone-stage-*'));
        } finally {
            @unlink($zone);
            if (is_file($zone . '.serial-attempt')) {
                unlink($zone . '.serial-attempt');
            }
            @unlink($zone . '.lock');
            rmdir($dir);
        }
    },
    'failed first reload leaves no unmanaged candidate and does not erase a separate confirmed edit' => static function (): void {
        $dir = sys_get_temp_dir() . '/sc-dns-keep-' . bin2hex(random_bytes(8));
        mkdir($dir,0700);
        $zone = $dir . '/fixture.invalid.zone';
        try {
            test_assert_throws(static fn () => BindZoneFilePublication::publish($zone,'candidate',static function (): void {
                throw new RuntimeException('synthetic reload failure');
            }), RuntimeException::class, 'prior disk state was restored');
            test_assert_same(false,file_exists($zone));

            file_put_contents($zone,'prior');
            test_assert_throws(static fn () => BindZoneFilePublication::publish($zone,'candidate',static function () use ($zone): void {
                file_put_contents($zone,'independent maintenance edit');
                throw new RuntimeException('synthetic ambiguous reload');
            }), RuntimeException::class, 'zone recovery could not be confirmed');
            test_assert_same('independent maintenance edit',file_get_contents($zone));
        } finally {
            @unlink($zone);
            @unlink($zone . '.lock');
            rmdir($dir);
        }
    },
    'DNS publication validates the canonical local directory before creating a lock or calling reload' => static function (): void {
        $root = sys_get_temp_dir() . '/sc-dns-local-' . bin2hex(random_bytes(8));
        $actual = $root . '/colon:directory';
        $alias = $root . '/alias';
        mkdir($root, 0700);
        mkdir($actual, 0700);
        symlink($actual, $alias);
        $prior = $actual . '/fixture.invalid.zone';
        file_put_contents($prior, 'prior');
        try {
            foreach ([$prior, $alias . '/fixture.invalid.zone', $root . '/another.txt'] as $destination) {
                test_assert_throws(static fn () => BindZoneFilePublication::publish($destination,'new',static function (): never {
                    throw new LogicException('Unexpected reload.');
                }), RuntimeException::class, 'not a valid local');
            }
            test_assert_same('prior', file_get_contents($prior));
            test_assert_same(false, file_exists($prior . '.lock'));
            test_assert_same([], glob($actual . '/.zone-stage-*'));
        } finally {
            unlink($prior);
            unlink($alias);
            rmdir($actual);
            rmdir($root);
        }
    },
    'a second publisher cannot replace a candidate while its reload is being confirmed' => static function (): void {
        $dir = sys_get_temp_dir() . '/sc-dns-keep-' . bin2hex(random_bytes(8));
        mkdir($dir,0700);
        $zone = $dir . '/fixture.invalid.zone';
        try {
            $result = BindZoneFilePublication::publish($zone, 'chosen', static function () use ($zone): string {
                test_assert_throws(static fn () => BindZoneFilePublication::publish($zone,'different',static fn (): string => 'wrong'),
                    RuntimeException::class,'busy or unavailable');
                test_assert_same('chosen',file_get_contents($zone));
                return 'confirmed-by-fixture';
            });
            test_assert_same('confirmed-by-fixture',$result);
            test_assert_same('chosen',file_get_contents($zone));
        } finally {
            @unlink($zone);
            @unlink($zone . '.lock');
            rmdir($dir);
        }
    },
    'BIND without a configured reload cannot change existing zone bytes or create a first zone directory' => static function (): void {
        $parent = sys_get_temp_dir() . '/sc-bind-reload-required-' . bin2hex(random_bytes(8));
        mkdir($parent,0700);
        $existing = $parent . '/existing';
        $first = $parent . '/first';
        mkdir($existing,0700);
        $zone = $existing . '/pilot.invalid.zone';
        $prior = 'current saved zone';
        file_put_contents($zone,$prior);
        try {
            foreach ([$existing,$first] as $directory) {
                $service = new BindAuthoritativeDnsService([
                    'runtime_mode'=>'bind','bind_zone_dir'=>$directory,'bind_reload_command'=>" \t ",
                ],null,static function (): never {
                    throw new LogicException('No reload call is permitted without configuration.');
                });
                test_assert_throws(static fn () => $service->syncZone('pilot.invalid',[
                    ['type'=>'A','host'=>'@','value'=>'192.0.2.10'],
                ]),RuntimeException::class,'Configure the BIND reload command');
            }
            test_assert_same($prior,file_get_contents($zone));
            test_assert_same(false,file_exists($zone . '.lock'));
            test_assert_same(false,is_dir($first));
        } finally {
            unlink($zone);
            rmdir($existing);
            rmdir($parent);
        }
    },
    'invalid BIND reload policy fails before fetching records or mutating publication state' => static function (): void {
        $directory = sys_get_temp_dir() . '/sc-bind-reload-policy-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $zone = $directory . '/pilot.invalid.zone';
        $receipt = $zone . '.publication';
        file_put_contents($zone, 'existing bytes');
        file_put_contents($receipt, 'existing receipt');
        try {
            foreach ([
                'arbitrary reload command',
                '/opt/example/rndc reload',
                'rndc reload other.invalid',
                "rndc\nreload",
                'rndc reload -unexpected',
                'rndc reload pilot.invalid extra',
            ] as $configured) {
                $service = new BindAuthoritativeDnsService([
                    'runtime_mode' => 'bind',
                    'bind_zone_dir' => $directory,
                    'bind_reload_command' => $configured,
                ], null, static function (): never {
                    throw new LogicException('Unexpected reload.');
                });
                test_assert_throws(static fn () => $service->syncCurrentZone('pilot.invalid', static function (): never {
                    throw new LogicException('Unexpected record fetch.');
                }), RuntimeException::class);
                test_assert_same('existing bytes', file_get_contents($zone));
                test_assert_same('existing receipt', file_get_contents($receipt));
                test_assert_same(false, file_exists($zone . '.serial-attempt'));
            }
        } finally {
            unlink($receipt);
            unlink($zone);
            rmdir($directory);
        }
    },
    'bind authoritative dns service noops when runtime mode is simulated' => static function (): void {
        test_assert_true(class_exists(BindAuthoritativeDnsService::class), 'BindAuthoritativeDnsService class is missing.');

        $service = new BindAuthoritativeDnsService([
            'runtime_mode' => 'simulated',
            'bind_zone_dir' => '/tmp/ignored',
        ]);

        $result = $service->syncZone('example.com', [
            ['type' => 'A', 'host' => '@', 'value' => '203.0.113.10', 'ttl' => 3600, 'priority' => null],
        ]);

        test_assert_true($result['enabled'] === false);
    },
];
