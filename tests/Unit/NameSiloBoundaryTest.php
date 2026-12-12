<?php

declare(strict_types=1);

use App\Services\RegistrarService;

/** Fixture-only transport: no socket, DNS, environment key or registrar call. */
function namesilo_fixture(string $reply, string $operation = 'checkRegisterAvailability', ?Closure $transform = null): RegistrarService
{
    return new RegistrarService('namesilo', 'FIXTURE-SECRET', '', static function (string $method, string $url, array $headers, string $body) use ($reply, $operation, $transform): array {
        test_assert_same('GET', $method);test_assert_same('', $body);
        test_assert_same(['Cache-Control: no-store', 'Pragma: no-cache'], $headers);
        $parts = parse_url($url);parse_str($parts['query'], $query);
        test_assert_same('www.namesilo.com', $parts['host']);test_assert_same('/api/' . $operation, $parts['path']);
        test_assert_same('1', $query['version']);test_assert_same('xml', $query['type']);test_assert_same('FIXTURE-SECRET', $query['key']);
        $response = ['status' => 200, 'body' => '<namesilo><request><operation>' . $operation . '</operation></request><reply><code>300</code>' . $reply . '</reply></namesilo>'];
        return $transform === null ? $response : $transform($response);
    });
}

return [
    'NameSilo rejects repeated terminal root dots in requests before any transport call' => static function (): void {
        $calls = 0;$s = new RegistrarService('namesilo', 'FIXTURE', '', static function () use (&$calls): array { $calls++;return []; });
        foreach (['example.com..', 'EXAMPLE.COM...', ' example.com.. '] as $domain) {
            test_assert_throws(static fn () => $s->search($domain), RuntimeException::class, 'valid ASCII domain');
            test_assert_throws(static fn () => $s->sync($domain), RuntimeException::class, 'valid ASCII domain');
        }
        test_assert_same(0, $calls);
    },
    'NameSilo malformed response domains cannot become valid availability or domain snapshots by trimming empty labels' => static function (): void {
        foreach (['example.com..', 'EXAMPLE.COM...', ' example.com.. '] as $domain) {
            foreach (['available', 'unavailable'] as $category) {
                test_assert_throws(static fn () => namesilo_fixture('<' . $category . '><domain price="12.34" premium="0">' . $domain . '</domain></' . $category . '>')->search('example.com'), RuntimeException::class, 'valid ASCII domain');
            }
            test_assert_throws(static fn () => namesilo_fixture('<domain>' . $domain . '</domain><expires>2099-12-31</expires><status>Active</status><auto_renew>No</auto_renew>', 'getDomainInfo')->sync('example.com'), RuntimeException::class, 'valid ASCII domain');
        }
    },
    'NameSilo still accepts one absolute root dot and case normalization in observed domain identity' => static function (): void {
        $r = namesilo_fixture('<available><domain price="12.34" premium="0">EXAMPLE.COM.</domain></available>')->search(' EXAMPLE.COM. ');
        test_assert_same('example.com', $r['domain_name']);test_assert_same(true, $r['available']);
        $r = namesilo_fixture('<domain>EXAMPLE.COM.</domain><expires>2099-12-31</expires><status>Active</status><auto_renew>No</auto_renew>', 'getDomainInfo')->sync(' EXAMPLE.COM. ');
        test_assert_same('active', $r['status']);test_assert_same('2099-12-31 00:00:00', $r['expires_at']);
    },
    'NameSilo search binds a single exact normalized domain with snapshot pricing only' => static function (): void {
        $r = namesilo_fixture('<available><domain price="12.34" renew="15.99" premium="1">example.com</domain></available>')->search('EXAMPLE.com.');
        test_assert_same('example.com', $r['domain_name']);test_assert_same(true, $r['available']);test_assert_same(true, $r['premium']);
        test_assert_same(12.34, $r['registration_price']);test_assert_same('availability-snapshot-not-reservation', $r['quote_scope']);
    },
    'NameSilo availability never invents renewal pricing from registration price' => static function (): void {
        $r = namesilo_fixture('<available><domain price="12.34" premium="0">example.com</domain></available>')->search('example.com');
        test_assert_same(null, $r['renewal_price']);
    },
    'NameSilo exact unavailable domain is a negative observation' => static function (): void {
        $r = namesilo_fixture('<unavailable><domain>example.com</domain></unavailable>')->search('example.com');test_assert_same(false, $r['available']);
    },
    'NameSilo rejects missing foreign duplicate conflicting or invalid domain observations' => static function (): void {
        foreach (['', '<available><domain price="1" premium="0">foreign.com</domain></available>', '<available><domain price="1" premium="0">example.com</domain><domain price="1" premium="0">example.com</domain></available>', '<available><domain price="1" premium="0">example.com</domain></available><unavailable><domain>example.com</domain></unavailable>', '<invalid><domain>example.com</domain></invalid>', '<available>yes</available>'] as $xml) {
            test_assert_throws(static fn () => namesilo_fixture($xml)->search('example.com'), RuntimeException::class);
        }
    },
    'NameSilo rejects malformed price and unknown premium without promoting a quote' => static function (): void {
        foreach (['', '-1', 'NaN', 'INF', '1e3', '12.345', '9999999999', '1,00'] as $price) {
            test_assert_throws(static fn () => namesilo_fixture('<available><domain price="' . $price . '" premium="0">example.com</domain></available>')->search('example.com'), RuntimeException::class);
        }
        test_assert_throws(static fn () => namesilo_fixture('<available><domain price="12">example.com</domain></available>')->search('example.com'), RuntimeException::class);
    },
    'NameSilo rejects invalid domains before invoking transport' => static function (): void {
        $calls = 0;$s = new RegistrarService('namesilo', 'FIXTURE', '', static function () use (&$calls): array { $calls++;return []; });
        foreach (['https://example.com', 'bad-.com', '-bad.com', 'a..com', 'example.com/path', 'x.com&key=bad', str_repeat('a', 64) . '.com'] as $domain) {
            test_assert_throws(static fn () => $s->search($domain), RuntimeException::class);
        }
        test_assert_same(0, $calls);
    },
    'NameSilo rejects arbitrary endpoint substitutions before dispatch' => static function (): void {
        foreach (['http://www.namesilo.com/api', 'https://www.namesilo.com.evil.invalid/api', 'https://user:pass@www.namesilo.com/api', 'https://www.namesilo.com:444/api', 'https://www.namesilo.com/api?key=leak', 'https://sandbox.invalid/api'] as $endpoint) {
            $calls = 0;$s = new RegistrarService('namesilo', 'FIXTURE', '', static function () use (&$calls): array { $calls++;return []; }, $endpoint);
            test_assert_throws(static fn () => $s->search('example.com'), RuntimeException::class, 'endpoint');test_assert_same(0, $calls);
        }
    },
    'NameSilo transport exceptions are sanitized and have no secret-bearing previous exception' => static function (): void {
        $calls = 0;$s = new RegistrarService('namesilo', 'FIXTURE-SECRET', '', static function (string $method, string $url) use (&$calls): array { $calls++;throw new RuntimeException($url); });
        try { $s->search('example.com');throw new LogicException('Expected failure'); }
        catch (RuntimeException $e) { test_assert_same(null, $e->getPrevious());test_assert_true(!str_contains((string) $e, 'FIXTURE-SECRET')); }
        test_assert_same(1, $calls);
    },
    'NameSilo rejects redirects oversized bodies and invalid typed transport responses' => static function (): void {
        foreach ([['status' => 302, 'body' => 'key=FIXTURE-SECRET'], ['status' => 200, 'body' => str_repeat('x', 65537)], ['status' => '200', 'body' => 'x'], ['status' => 200], ['status' => 200, 'body' => []]] as $response) {
            test_assert_throws(static fn () => namesilo_fixture('', transform: static fn () => $response)->search('example.com'), RuntimeException::class);
        }
    },
    'NameSilo XML envelope code and operation are mandatory and do not leak provider detail' => static function (): void {
        foreach (['<namesilo><reply><code>300</code></reply></namesilo>', '<namesilo><request><operation>getDomainInfo</operation></request><reply><code>300</code></reply></namesilo>', '<other><request><operation>checkRegisterAvailability</operation></request><reply><code>300</code></reply></other>', '<namesilo><request><operation>checkRegisterAvailability</operation></request><reply><code>300</code><code>300</code></reply></namesilo>', '<namesilo><request><operation>checkRegisterAvailability</operation></request><reply><detail>FIXTURE-SECRET</detail></reply></namesilo>'] as $body) {
            test_assert_throws(static fn () => namesilo_fixture('', transform: static fn () => ['status' => 200, 'body' => $body])->search('example.com'), RuntimeException::class);
        }
    },
    'NameSilo rejects XML entities invalid XML and warnings without including raw XML' => static function (): void {
        foreach (['<!DOCTYPE namesilo [<!ENTITY secret SYSTEM "file:///DO-NOT-READ">]><namesilo>&secret;</namesilo>', '<namesilo>FIXTURE-SECRET<'] as $body) {
            try { namesilo_fixture('', transform: static fn () => ['status' => 200, 'body' => $body])->search('example.com');throw new LogicException('Expected failure'); }
            catch (RuntimeException $e) { test_assert_same(null, $e->getPrevious());test_assert_true(!str_contains((string) $e, 'FIXTURE-SECRET')); }
        }
    },
    'NameSilo successful sync requires observed identity dates status and auto-renew flag' => static function (): void {
        $r = namesilo_fixture('<domain>example.com</domain><created>2024-01-01</created><expires>2099-12-31</expires><status>Active</status><auto_renew>No</auto_renew>', 'getDomainInfo')->sync('example.com', '2088-01-01');
        test_assert_same('2099-12-31 00:00:00', $r['expires_at']);test_assert_same(false, $r['auto_renew']);test_assert_same('active', $r['status']);
    },
    'NameSilo sync never manufactures missing expiry or accepts rolled-over dates and foreign domains' => static function (): void {
        foreach (['', '<domain>foreign.com</domain><expires>2099-12-31</expires><status>Active</status><auto_renew>Yes</auto_renew>', '<domain>example.com</domain><status>Active</status><auto_renew>Yes</auto_renew>', '<domain>example.com</domain><expires>2099-02-31</expires><status>Active</status><auto_renew>Yes</auto_renew>', '<domain>example.com</domain><expires>tomorrow</expires><status>Active</status><auto_renew>Yes</auto_renew>', '<domain>example.com</domain><expires>2099-12-31</expires><status>mystery</status><auto_renew>Yes</auto_renew>', '<domain>example.com</domain><expires>2099-12-31</expires><status>Active</status><auto_renew>unknown</auto_renew>'] as $xml) {
            test_assert_throws(static fn () => namesilo_fixture($xml, 'getDomainInfo')->sync('example.com', '2088-01-01'), RuntimeException::class);
        }
    },
    'NameSilo expired observed domain remains expired independently of prior local expiry' => static function (): void {
        $r = namesilo_fixture('<domain>example.com</domain><expires>2001-01-01</expires><status>Active</status><auto_renew>Yes</auto_renew>', 'getDomainInfo')->sync('example.com', '2099-01-01');test_assert_same('expired', $r['status']);
    },
    'NameSilo rejects duplicate category containers and optional snapshot fields' => static function (): void {
        test_assert_throws(static fn () => namesilo_fixture('<available><domain price="1" premium="0">example.com</domain></available><available><domain price="2" premium="0">foreign.com</domain></available>')->search('example.com'), RuntimeException::class);
        test_assert_throws(static fn () => namesilo_fixture('<available><domain price="1" premium="0">example.com</domain></available><unavailable>foreign.com</unavailable>')->search('example.com'), RuntimeException::class);
        test_assert_throws(static fn () => namesilo_fixture('<domain>example.com</domain><expires>2099-12-31</expires><status>Active</status><auto_renew>Yes</auto_renew><created>2020-01-01</created><created>2021-01-01</created>', 'getDomainInfo')->sync('example.com'), RuntimeException::class);
    },
    'Custom queued domain sync cannot replace NameSilo observations with simulated provider state' => static function (): void {
        foreach ([['namesilo', 'simulated'], ['simulated', 'namesilo']] as [$stored, $configured]) {
            $app = new App\Application(['db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '', 'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
                'registrar' => ['provider' => $configured, 'api_key' => 'FIXTURE-ONLY']]);
            $pdo = $app->db()->pdo();$pdo->exec('CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER); INSERT INTO services VALUES(10,1); CREATE TABLE domains(id INTEGER PRIMARY KEY,service_id INTEGER,customer_id INTEGER,domain_name TEXT,registrar_provider TEXT,registrar_domain_id TEXT,registrar_status TEXT,registrar_auto_renew INTEGER,registered_at TEXT,expires_at TEXT,registrar_last_synced_at TEXT,registrar_last_error TEXT); CREATE TABLE domain_registrar_events(id INTEGER PRIMARY KEY,domain_id INTEGER)');
            $q = $pdo->prepare("INSERT INTO domains(id,service_id,customer_id,domain_name,registrar_provider,expires_at) VALUES(1,10,1,'example.com',:provider,'2099-01-01')");$q->execute(['provider' => $stored]);
            $before = $pdo->query('SELECT * FROM domains')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_throws(static fn () => $app->domains()->handleDomainSync(['payload' => ['service_id' => 10, 'domain_id' => 1]]), RuntimeException::class, 'provider mismatch');
            test_assert_same($before, $pdo->query('SELECT * FROM domains')->fetchAll(PDO::FETCH_ASSOC));
        }
    },
    'NameSilo paid requests including fallback-success codes cannot dispatch or be blindly retried' => static function (): void {
        $calls = 0;$s = new RegistrarService('namesilo', 'FIXTURE', '', static function () use (&$calls): array { $calls++;return ['status' => 200, 'body' => '<reply><code>301</code></reply>']; });
        for ($attempt = 0; $attempt < 3; $attempt++) {
            test_assert_throws(static fn () => $s->purchase('example.com', 1), RuntimeException::class, 'No request was sent');
            test_assert_throws(static fn () => $s->renew('example.com', 1), RuntimeException::class, 'No request was sent');
        }
        test_assert_same(0, $calls);
    },
];
