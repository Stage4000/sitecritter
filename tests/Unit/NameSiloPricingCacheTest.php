<?php

declare(strict_types=1);

use App\Services\NameSiloPricingCache;
use App\Services\RegistrarService;

function pricing_registrar(string $rows, int &$calls): RegistrarService
{
    return new RegistrarService('namesilo', 'FIXTURE-KEY', '', static function (string $method, string $url, array $headers, string $body) use ($rows, &$calls): array {
        $calls++;
        test_assert_same('GET', $method);
        test_assert_same('', $body);
        $parts = parse_url($url);
        parse_str($parts['query'], $parameters);
        test_assert_same('www.namesilo.com', $parts['host']);
        test_assert_same('/api/getPrices', $parts['path']);
        test_assert_same(['version' => '1', 'type' => 'xml', 'key' => 'FIXTURE-KEY'], $parameters);
        test_assert_same(['Cache-Control: no-store', 'Pragma: no-cache'], $headers);
        return ['status' => 200, 'body' => '<namesilo><request><operation>getPrices</operation></request><reply><code>300</code><detail>success</detail>' . $rows . '</reply></namesilo>'];
    });
}

function pricing_fixture_dir(callable $test): void
{
    $dir = sys_get_temp_dir() . '/sc-private-pricing-' . bin2hex(random_bytes(8));
    if (!mkdir($dir, 0700)) {
        throw new RuntimeException('Could not create isolated test directory.');
    }
    try {
        $test($dir, new NameSiloPricingCache($dir));
    } finally {
        foreach (glob($dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($dir);
    }
}

return [
    'NameSilo Get Prices fetches account rates and reads distinct integer costs once' => static function (): void {
        $calls = 0;
        $rates = pricing_registrar('<com><registration>10.00</registration><transfer>10.40</transfer><renew>11.95</renew></com><co.uk><registration>8.99</registration><transfer>8.98</transfer><renew>9</renew></co.uk>', $calls)->namesiloPricing();
        test_assert_same(1, $calls);
        test_assert_same(['registration' => 1000, 'renewal' => 1195, 'transfer' => 1040], $rates['com']);
        test_assert_same(['registration' => 899, 'renewal' => 900, 'transfer' => 898], $rates['co.uk']);
    },
    'NameSilo pricing fails closed on duplicate incomplete malformed zero or absent rates' => static function (): void {
        $calls = 0;
        $valid = '<com><registration>10</registration><transfer>10</transfer><renew>12</renew></com>';
        foreach (['', $valid . $valid, '<com><registration>1</registration><transfer>1</transfer></com>', '<com><registration>1</registration><transfer>0</transfer><renew>1</renew></com>', '<com><registration>1.001</registration><transfer>1</transfer><renew>1</renew></com>', '<com><registration>NaN</registration><transfer>1</transfer><renew>1</renew></com>', '<com><registration sign="other">1</registration><transfer>1</transfer><renew>1</renew></com>', '<com><registration><amount>1</amount></registration><transfer>1</transfer><renew>1</renew></com>'] as $rows) {
            test_assert_throws(static fn () => pricing_registrar($rows, $calls)->namesiloPricing(), RuntimeException::class);
        }
        test_assert_throws(static fn () => (new RegistrarService('simulated', '', ''))->namesiloPricing(), RuntimeException::class, 'needs the NameSilo provider');
    },
    'NameSilo price bounds and operation echo use the existing sanitized read boundary' => static function (): void {
        foreach ([
            ['status' => 302, 'body' => '<response/>'],
            ['status' => 200, 'body' => str_repeat('a', 262145)],
            ['status' => 200, 'body' => '<!DOCTYPE namesilo><namesilo/>'],
            ['status' => 200, 'body' => '<namesilo><request><operation>getDomainInfo</operation></request><reply><code>300</code></reply></namesilo>'],
        ] as $response) {
            $registrar = new RegistrarService('namesilo', 'FIXTURE-KEY', '', static fn () => $response);
            test_assert_throws(static fn () => $registrar->namesiloPricing(), RuntimeException::class);
        }
    },
    'NameSilo refresh is weekly and estimates distinguish missing stale and future data' => static function (): void {
        pricing_fixture_dir(static function (string $dir, NameSiloPricingCache $cache): void {
            $now = 1_900_000_000;
            $calls = 0;
            $registrar = pricing_registrar('<com><registration>10.05</registration><transfer>12.40</transfer><renew>11.95</renew></com>', $calls);
            test_assert_same(null, $cache->standardTldEstimate('com', 'registration', 1000, $now));
            test_assert_same('refreshed', $cache->refreshIfDue($registrar, $now));
            $estimate = $cache->standardTldEstimate('com', 'registration', 1000, $now);
            test_assert_same(['scope' => 'standard-tld-estimate', 'currency' => 'USD', 'cost_minor' => 1005, 'estimate_minor' => 1106, 'fetched_at' => $now], $estimate);
            test_assert_same(null, $cache->standardTldEstimate('net', 'registration', 1000, $now));
            test_assert_same(null, $cache->standardTldEstimate('com', 'registration', 1000, $now + NameSiloPricingCache::MAX_AGE_SECONDS));
            test_assert_throws(static fn () => $cache->standardTldEstimate('com', 'registration', 1000, $now - 1), RuntimeException::class, 'timestamp');
            test_assert_same('not-due', $cache->refreshIfDue($registrar, $now + NameSiloPricingCache::REFRESH_SECONDS - 1));
            test_assert_same(1, $calls);
            test_assert_same('refreshed', $cache->refreshIfDue($registrar, $now + NameSiloPricingCache::REFRESH_SECONDS));
            test_assert_same(2, $calls);
            $path = $dir . '/namesilo-standard-costs.json';
            test_assert_same(0600, fileperms($path) & 0777);
            test_assert_true(!str_contains((string) file_get_contents($path), 'FIXTURE-KEY'));
        });
    },
    'NameSilo failed refresh preserves the previous snapshot and contending refresh sends no call' => static function (): void {
        pricing_fixture_dir(static function (string $dir, NameSiloPricingCache $cache): void {
            $now = 1_900_000_000;
            $calls = 0;
            $good = pricing_registrar('<com><registration>10</registration><transfer>10</transfer><renew>12</renew></com>', $calls);
            $cache->refreshIfDue($good, $now);
            $path = $dir . '/namesilo-standard-costs.json';
            $before = file_get_contents($path);
            $due = $now + NameSiloPricingCache::REFRESH_SECONDS;
            $bad = pricing_registrar('<com/>', $calls);
            test_assert_throws(static fn () => $cache->refreshIfDue($bad, $due), RuntimeException::class);
            test_assert_same($before, file_get_contents($path));
            $lock = fopen($path . '.lock', 'c');
            test_assert_true(flock($lock, LOCK_EX));
            try {
                test_assert_same('busy', $cache->refreshIfDue($good, $due));
                test_assert_same(2, $calls);
            } finally {
                fclose($lock);
            }
            test_assert_same($before, file_get_contents($path));
        });
    },
    'A corrupt local pricing cache can only be replaced by a fully validated refresh' => static function (): void {
        pricing_fixture_dir(static function (string $dir, NameSiloPricingCache $cache): void {
            $now = 1_900_000_000;
            $path = $dir . '/namesilo-standard-costs.json';
            $broken = '{"version":1';
            file_put_contents($path,$broken);
            $calls = 0;
            test_assert_throws(static fn () => $cache->standardTldEstimate('com','renewal',0,$now),RuntimeException::class);
            $invalid = pricing_registrar('<com/>',$calls);
            test_assert_throws(static fn () => $cache->refreshIfDue($invalid,$now),RuntimeException::class);
            test_assert_same(1,$calls);
            test_assert_same($broken,file_get_contents($path));
            $fresh = pricing_registrar('<com><registration>10</registration><renew>12</renew><transfer>8</transfer></com>',$calls);
            test_assert_same('refreshed',$cache->refreshIfDue($fresh,$now));
            test_assert_same(2,$calls);
            test_assert_same(1200,($cache->standardTldEstimate('com','renewal',0,$now))['estimate_minor'] ?? null);
            test_assert_same('not-due',$cache->refreshIfDue($fresh,$now+1));
            test_assert_same(2,$calls);
        });
    },
    'A future or newer-format snapshot and an unsafe file are not repaired by writing over them' => static function (): void {
        pricing_fixture_dir(static function (string $dir, NameSiloPricingCache $cache): void {
            $now = 1_900_000_000;
            $calls = 0;
            $fresh = pricing_registrar('<com><registration>10</registration><renew>12</renew><transfer>8</transfer></com>',$calls);
            $path = $dir . '/namesilo-standard-costs.json';
            foreach ([['version'=>2],['version'=>1,'fetched_at'=>$now+1]] as $fields) {
                $bytes=json_encode($fields,JSON_THROW_ON_ERROR);
                file_put_contents($path,$bytes);
                test_assert_throws(static fn () => $cache->refreshIfDue($fresh,$now),RuntimeException::class);
                test_assert_same($bytes,file_get_contents($path));
            }
            unlink($path);
            file_put_contents($dir.'/sentinel','not a cache');
            symlink($dir.'/sentinel',$path);
            test_assert_throws(static fn () => $cache->refreshIfDue($fresh,$now),RuntimeException::class,'Unsafe');
            test_assert_same('not a cache',file_get_contents($dir.'/sentinel'));
            test_assert_same(0,$calls);
        });
    },
    'NameSilo percentage policy is explicit exact bounded and never guesses a margin' => static function (): void {
        test_assert_same(0, NameSiloPricingCache::markupBasisPoints('0'));
        test_assert_same(1525, NameSiloPricingCache::markupBasisPoints('15.25'));
        test_assert_same(10000, NameSiloPricingCache::markupBasisPoints('100.00'));
        foreach ([null, '', '-1', '101', '100.01', '2.301', ' 2', '1e2'] as $bad) {
            test_assert_throws(static fn () => NameSiloPricingCache::markupBasisPoints($bad), RuntimeException::class);
        }
    },
];
