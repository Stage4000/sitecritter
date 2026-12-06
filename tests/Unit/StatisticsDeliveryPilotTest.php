<?php

declare(strict_types=1);

use App\Services\StatisticsAggregate;
use App\Services\StatisticsPeriod;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

/**
 * Two disposable file-backed HTTP origins. The observer is the test client, not
 * a site hook: neither origin loads analytics, opens a collector or waits on a report.
 */
final class StatisticsDeliveryPilot
{
    /** @var list<resource> */
    private array $servers = [];

    /** @var list<array{origin:string,identity:array{customer:int,service:int,website:int},pages:array<string,int>}> */
    private array $sites = [];

    /** @var array<int,list<array<string,mixed>>> */
    private array $observations = [];

    public function add(string $docroot, string $router, array $identity, array $pages): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('Could not reserve a loopback origin.');
        }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        if (!is_string($address)) {
            throw new RuntimeException('Loopback address unavailable.');
        }
        // Discard development-server access logs. The test never stores request metadata.
        $server = proc_open([PHP_BINARY, '-S', $address, '-t', $docroot, $router], [
            0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'a'], 2 => ['file', '/dev/null', 'a'],
        ], $pipes);
        if (!is_resource($server)) {
            throw new RuntimeException('Could not start synthetic origin.');
        }
        $this->servers[] = $server;
        for ($i = 0; $i < 100; $i++) {
            $ready = @stream_socket_client('tcp://' . $address, $errno, $err, 0.05);
            if (is_resource($ready)) {
                fclose($ready);
                $this->sites[] = ['origin'=>'http://' . $address, 'identity'=>$identity, 'pages'=>$pages];
                return array_key_last($this->sites);
            }
            usleep(10_000);
        }
        throw new RuntimeException('Synthetic origin did not start.');
    }

    /** Metadata arguments are trusted test job inputs, never HTTP parameters or headers. */
    public function request(int $site, string $target, string $at, string $id, string $dayToken,
        string $method = 'GET', bool $bot = false, bool $internal = false, bool $observe = false): array
    {
        $binding = $this->sites[$site];
        $body = file_get_contents($binding['origin'] . $target, false, stream_context_create(['http'=>[
            'timeout'=>1, 'method'=>$method, 'ignore_errors'=>true, 'follow_location'=>0,
            'header'=>"Referer: https://fixture.invalid/never-retain-referrer\r\nCookie: private=never-retain-cookie\r\n",
        ]]));
        if ($body === false) {
            throw new RuntimeException('Synthetic delivery failed.');
        }
        $status = (int) (explode(' ', $http_response_header[0] ?? '')[1] ?? 0);
        $path = explode('?', $target, 2)[0];
        $page = $binding['pages'][$path] ?? null;
        // The page response has already arrived. Observe only admitted page
        // views, and cap buffered evidence. No raw path, query, cookie or referrer.
        if ($observe && $method === 'GET' && $status === 200 && $page !== null
            && count($this->observations[$site] ?? []) < 20) {
            $this->observations[$site][] = ['identity'=>$binding['identity'], 'id'=>$id,
                'visitorDay'=>$dayToken, 'at'=>$at, 'page'=>$page, 'bot'=>$bot, 'internal'=>$internal];
        }
        return [$status, $body];
    }

    public function source(int $site, StatisticsPeriod $period): array
    {
        return ['identity'=>$this->sites[$site]['identity'], 'timezone'=>$period->timezone,
            'updated'=>'2026-11-06T00:00:00Z', 'completeDates'=>array_merge($period->dates(), $period->dates(true)),
            'events'=>$this->observations[$site] ?? []];
    }

    public function stop(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
    }
}

return [
    'Statistics reconciles bounded loopback custom and checked Builder traffic without coupling HTTP to collection' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        $pilot = new StatisticsDeliveryPilot();
        $root = sys_get_temp_dir() . '/sc-statistics-pilot-' . bin2hex(random_bytes(8));
        try {
            $fixture->publication->save(1, 10, 1, $fixture->revision(), '', []);
            $fixture->publish();
            $release = $fixture->publication->selected(1, 10);
            $home = $release['files']['index.html'];
            $contact = $release['files']['contact/index.html'];
            if (!mkdir($root . '/contact', 0700, true)) {
                throw new RuntimeException('Could not stage the checked release.');
            }
            file_put_contents($root . '/index.html', $home);
            file_put_contents($root . '/contact/index.html', $contact);
            // Exists on the fixture origin but not in the approved page map.
            file_put_contents($root . '/hidden-pilot.html', 'Synthetic restricted fixture');
            $customRoot = dirname(__DIR__) . '/Fixtures/CustomSiteMigration/source/public';
            $customHome = file_get_contents($customRoot . '/index.html');
            $custom = ['customer'=>2,'service'=>12,'website'=>22]; // Pilot-only synthetic binding.
            $builder = ['customer'=>1,'service'=>10,'website'=>20];
            // The CLI server's parent-index fallback differs across PHP
            // profiles. Declare the pilot's missing-file behavior explicitly.
            $router = $root . '-router.php';
            file_put_contents($router, <<<'ROUTER'
<?php
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!is_string($path) || preg_match('~^/(?:[a-zA-Z0-9_-]+/)*(?:[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+)?$~D', $path) !== 1
    || !is_file($_SERVER['DOCUMENT_ROOT'] . (str_ends_with($path, '/') ? $path . 'index.html' : $path))) {
    http_response_code(404);
    return true;
}
return false;
ROUTER
            );
            $a = $pilot->add($customRoot, $router, $custom, ['/'=>101]);
            $b = $pilot->add($root, $router, $builder, ['/'=>201,'/contact/'=>202]);
            $now = new DateTimeImmutable('2026-11-06T00:30:00Z');
            $period = new StatisticsPeriod(['period'=>'custom','start'=>'2026-11-04','end'=>'2026-11-05'], $now);
            $at = '2026-11-04T12:00:00Z';
            test_assert_same([200, $customHome], $pilot->request($a, '/', $at, 'disabled', 'none'));
            test_assert_same([], $pilot->source($a, $period)['events']);

            foreach ([
                [$a, '/?email=never-retain-query', $at, 'event-1', 'sample-day-a'],
                [$a, '/', $at, 'event-1', 'sample-day-a'], // Retried event.
                [$a, '/', $at, 'event-2', 'sample-day-a'],
                [$a, '/', '2026-11-05T12:00:00Z', 'event-3', 'sample-day-b'],
                [$b, '/', $at, 'event-1', 'sample-day-a'], // Same ID in another site is independent.
                [$b, '/contact/', $at, 'event-2', 'sample-day-a'],
                [$b, '/contact/', $at, 'event-3', 'sample-day-c'],
                [$b, '/contact/', '2026-11-03T12:00:00Z', 'previous-1', 'previous-day-a'],
            ] as [$site, $target, $time, $id, $token]) {
                [$status, $body] = $pilot->request($site, $target, $time, $id, $token, observe:true);
                test_assert_same(200, $status);
                test_assert_same($site === $a ? $customHome : ($target === '/contact/' ? $contact : $home), $body);
            }
            $pilot->request($b, '/contact/', $at, 'bot', 'bot-day', bot:true, observe:true);
            $pilot->request($b, '/contact/', $at, 'internal', 'staff-day', internal:true, observe:true);
            test_assert_same(200, $pilot->request($b, '/hidden-pilot.html', $at, 'hidden', 'hidden-day', observe:true)[0]);
            test_assert_same(404, $pilot->request($b, '/not-a-page.html', $at, 'missing', 'missing-day', observe:true)[0]);
            test_assert_same(200, $pilot->request($b, '/contact/', $at, 'head', 'head-day', method:'HEAD', observe:true)[0]);

            $sourceA = $pilot->source($a, $period);
            $sourceB = $pilot->source($b, $period);
            $reports = [StatisticsAggregate::build($custom, [101], $period, $sourceA, $now),
                StatisticsAggregate::build($builder, [201,202], $period, $sourceB, $now)];
            test_assert_same([3,3], array_column($reports,'views'));
            test_assert_same([2,2], array_column($reports,'visitors'));
            test_assert_same([0,1], array_column($reports,'previousViews'));
            test_assert_same([['page'=>101,'views'=>3]], $reports[0]['pages']);
            test_assert_same([['page'=>202,'views'=>2],['page'=>201,'views'=>1]], $reports[1]['pages']);
            $encoded = json_encode([$sourceA,$sourceB,$reports], JSON_THROW_ON_ERROR);
            test_assert_same(0, preg_match('/never-retain|hidden-pilot|contact\/|127\.0\.0\.1/', $encoded));

            // A failing/poisoned consumer is handled after delivery, and
            // cannot interrupt the next origin response or leak cross-site data.
            $sourceB['events'][] = $sourceA['events'][0];
            try {
                StatisticsAggregate::build($builder, [201,202], $period, $sourceB, $now);
                throw new RuntimeException('Cross-site record accepted.');
            } catch (DomainException $expected) {
                test_assert_same('Cross-site event refused.', $expected->getMessage());
            }
            test_assert_same([200,$contact], $pilot->request($b, '/contact/', $at, 'after', 'after-day'));
            test_assert_same([200,$customHome], $pilot->request($a, '/', $at, 'after', 'after-day'));

            for ($i = 0; $i < 24; $i++) {
                test_assert_same(200, $pilot->request($a, '/', $at, 'burst-' . $i, 'burst-day', observe:true)[0]);
            }
            test_assert_same(20, count($pilot->source($a,$period)['events']));
        } finally {
            $pilot->stop();
            $fixture->cleanup();
            if (isset($router) && is_file($router)) { unlink($router); }
            foreach (['contact/index.html','index.html','hidden-pilot.html'] as $file) {
                if (is_file($root . '/' . $file)) { unlink($root . '/' . $file); }
            }
            if (is_dir($root . '/contact')) { rmdir($root . '/contact'); }
            if (is_dir($root)) { rmdir($root); }
        }
    },
];
