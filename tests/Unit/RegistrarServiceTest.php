<?php

declare(strict_types=1);

use App\Services\RegistrarService;

return [
    'registrar service defaults to simulated provider when unset' => static function (): void {
        test_assert_true(class_exists(RegistrarService::class), 'RegistrarService class is missing.');

        $service = RegistrarService::fromConfig([]);

        test_assert_same('simulated', $service->provider());
        test_assert_true($service->isConfigured());
    },
    'simulated registrar reports availability and marks reserved patterns unavailable' => static function (): void {
        test_assert_true(class_exists(RegistrarService::class), 'RegistrarService class is missing.');

        $service = RegistrarService::fromConfig(['provider' => 'simulated']);
        $available = $service->search('fresh-example.com');
        $unavailable = $service->search('taken-example.com');

        test_assert_true($available['available'] === true);
        test_assert_true($unavailable['available'] === false);
    },
    'simulated registrar purchase and renewal return active status with expiry dates' => static function (): void {
        test_assert_true(class_exists(RegistrarService::class), 'RegistrarService class is missing.');

        $service = RegistrarService::fromConfig(['provider' => 'simulated']);
        $purchase = $service->purchase('acme-example.com', 1, ['ns1.example.test', 'ns2.example.test']);
        $renew = $service->renew('acme-example.com', 2, $purchase['expires_at']);

        test_assert_same('active', $purchase['status']);
        test_assert_same('sim-reg-v2-' . hash('sha256', 'acme-example.com'), $purchase['provider_reference']);
        test_assert_same('active', $renew['status']);
        test_assert_same('sim-rnw-v2-' . hash('sha256', 'renew|acme-example.com|2'), $renew['provider_reference']);
        test_assert_true(strtotime((string) $renew['expires_at']) > strtotime((string) $purchase['expires_at']));
    },
    'simulated registrar sync marks expired domains' => static function (): void {
        test_assert_true(class_exists(RegistrarService::class), 'RegistrarService class is missing.');

        $service = RegistrarService::fromConfig(['provider' => 'simulated']);
        $sync = $service->sync('acme-example.com', '2001-01-01 00:00:00');

        test_assert_same('expired', $sync['status']);
        test_assert_same('sim-sync-v2-' . hash('sha256', 'sync|acme-example.com'), $sync['provider_reference']);
    },
    'namesilo registrar parses availability response through injected api client' => static function (): void {
        test_assert_true(class_exists(RegistrarService::class), 'RegistrarService class is missing.');

        $captured = [];
        $service = new RegistrarService(
            'namesilo',
            'api-key',
            '',
            static function (string $method, string $url, array $headers, string $body) use (&$captured): array {
                $captured = compact('method', 'url', 'headers', 'body');

                return [
                    'status' => 200,
                    'body' => <<<'XML'
<?xml version="1.0"?>
<namesilo>
  <request><operation>checkRegisterAvailability</operation></request>
  <reply>
    <code>300</code>
    <detail>success</detail>
    <available>
      <domain price="11.99" renew="13.99" premium="0">fresh-example.com</domain>
    </available>
  </reply>
</namesilo>
XML
                ];
            }
        );

        $result = $service->search('fresh-example.com');

        test_assert_same('GET', $captured['method']);
        test_assert_true(str_contains($captured['url'], '/api/checkRegisterAvailability'));
        test_assert_true(str_contains($captured['url'], 'domains=fresh-example.com'));
        test_assert_true($result['available'] === true);
        test_assert_same(11.99, $result['registration_price']);
        test_assert_same(13.99, $result['renewal_price']);
        test_assert_same(false, $result['premium']);
    },
    'namesilo registrar sync parses active status and expiry from getDomainInfo' => static function (): void {
        test_assert_true(class_exists(RegistrarService::class), 'RegistrarService class is missing.');

        $service = new RegistrarService(
            'namesilo',
            'api-key',
            '',
            static function (string $method, string $url, array $headers, string $body): array {
                return [
                    'status' => 200,
                    'body' => <<<'XML'
<?xml version="1.0"?>
<namesilo>
  <request><operation>getDomainInfo</operation></request>
  <reply>
    <code>300</code>
    <detail>success</detail>
    <domain>fresh-example.com</domain>
    <created>2024-01-01</created>
    <expires>2099-12-31</expires>
    <status>Active</status>
    <auto_renew>Yes</auto_renew>
  </reply>
</namesilo>
XML
                ];
            }
        );

        $result = $service->sync('fresh-example.com');

        test_assert_same('active', $result['status']);
        test_assert_same(true, $result['auto_renew']);
        test_assert_true(str_starts_with((string) $result['expires_at'], '2099-12-31'));
        test_assert_same('namesilo-sync-v2-' . hash('sha256', 'fresh-example.com'), $result['provider_reference']);
    },
];
