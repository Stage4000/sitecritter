<?php

declare(strict_types=1);

use App\Services\BindAuthoritativeDnsService;
use App\Services\BindZoneRenderer;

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
            test_assert_same('rndc reload example.com', $capturedCommand);
        } finally {
            $zoneFile = $zoneDir . DIRECTORY_SEPARATOR . 'example.com.zone';
            foreach ([$zoneFile,$zoneFile.'.publication',$zoneFile.'.serial-attempt'] as $fixture) {
                if (is_file($fixture)) { @unlink($fixture); }
            }

            if (is_dir($zoneDir)) {
                @rmdir($zoneDir);
            }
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
