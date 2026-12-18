<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
test_assert_true(in_array('sqlite', PDO::getAvailableDrivers(), true), 'PDO SQLite is required by the isolated HTTP fixture.');

$root = sys_get_temp_dir() . '/sc-platform-http-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
mkdir($root . '/public', 0700);
mkdir($root . '/storage/platform-diagnostics', 0700, true);
file_put_contents($root . '/.platform-http-fixture', 'synthetic fixture');
$file = $root . '/storage/platform-diagnostics/requests.jsonl';
touch($file);
chmod($file, 0600);
$child = null;
$pipes = [];
try {
    $child = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-S', '127.0.0.1:0', '-t', $root . '/public',
            dirname(__DIR__) . '/Fixtures/PlatformFailureHttp.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $root . '/output.log', 'w'], 2 => ['file', $root . '/startup.log', 'w']],
        $pipes, null, array_merge(getenv(), ['SC_PLATFORM_HTTP_FIXTURE' => $root])
    );
    test_assert_true(is_resource($child));
    fclose($pipes[0]);
    $port = 0;
    for ($attempt = 0; $attempt < 50; ++$attempt) {
        $startup = (string) file_get_contents($root . '/startup.log');
        if (preg_match('~Development Server \(http://127\.0\.0\.1:([1-9][0-9]{0,4})\) started~', $startup, $match) === 1) {
            $port = (int) $match[1];
            break;
        }
        test_assert_true(proc_get_status($child)['running'], 'Loopback fixture server exited before binding.');
        usleep(40000);
    }
    test_assert_true($port > 0 && $port <= 65535, 'The fixture must bind its own ephemeral loopback port.');

    $request = static function (string $method, string $path, array $extra = []) use ($port): array {
        $options = [
            'method' => $method, 'timeout' => 3, 'ignore_errors' => true,
            'follow_location' => 0, 'max_redirects' => 0,
            'header' => array_merge(['Connection: close', 'Cookie: fixture=SYNTHETIC_PRIVATE_COOKIE'], $extra),
        ];
        if ($method === 'POST') {
            $options['header'][] = 'Content-Type: application/x-www-form-urlencoded';
            $options['content'] = 'content=SYNTHETIC_PRIVATE_FORM';
        }
        $stream = fopen('http://127.0.0.1:' . $port . $path, 'rb', false, stream_context_create(['http' => $options]));
        test_assert_true(is_resource($stream), 'Loopback HTTP fixture did not respond.');
        try {
            $rawHeaders = stream_get_meta_data($stream)['wrapper_data'] ?? [];
            $body = stream_get_contents($stream, 262145);
            test_assert_true(is_string($body) && strlen($body) <= 262144);
        } finally {
            fclose($stream);
        }
        test_assert_true(preg_match('/^HTTP\/1\.[01] ([1-5][0-9]{2})\b/', (string) ($rawHeaders[0] ?? ''), $code) === 1);
        $headers = [];
        foreach ($rawHeaders as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)] = trim($value);
            }
        }
        return [(int) $code[1], $headers, $body];
    };

    [$code,$headers,$body] = $request('POST','/fixture/failure?query=SYNTHETIC_PRIVATE_QUERY');
    test_assert_same(500,$code);
    test_assert_same('no-store',$headers['cache-control']??null);
    test_assert_same('text/plain; charset=UTF-8',$headers['content-type']??null);
    test_assert_true(!isset($headers['location']));
    $reference = $headers['x-sitecritter-error-ref'] ?? '';
    test_assert_true(preg_match('/\A[a-f0-9]{24}\z/D',$reference)===1);
    test_assert_same("SiteCritter could not complete this request.\nReference: " . $reference . "\n",$body);
    $snapshot = (string) file_get_contents($file);
    $row = json_decode(trim($snapshot),true,8,JSON_THROW_ON_ERROR);
    test_assert_same(['version','reference','time','source','category'],array_keys($row));
    test_assert_same($reference,$row['reference']);
    test_assert_same('database',$row['category']);
    test_assert_true(!str_contains($snapshot,'SYNTHETIC_PRIVATE'));
    echo "[PASS] A real HTTP route exception returns only an opaque reference and writes one redacted event.\n";

    [$code,$headers,$body] = $request('GET','/admin/alerts?request_ref='.$reference);
    test_assert_same(200,$code);
    test_assert_same('private, no-store, max-age=0',$headers['cache-control']??null);
    test_assert_true(str_contains($body,'Saved error reference') && str_contains($body,$reference) && str_contains($body,'Database error'));
    test_assert_true(!str_contains($body,'SYNTHETIC_PRIVATE'));
    [$code,$headers,$body] = $request('GET','/admin/alerts?request_ref='.$reference,['X-SC-Fixture-Role: ordinary']);
    test_assert_same(403,$code);
    test_assert_same('private, no-store, max-age=0',$headers['cache-control']??null);
    test_assert_true(!str_contains($body,$reference));
    test_assert_same($snapshot,file_get_contents($file));
    echo "[PASS] The direct owner can open the saved reference over HTTP; ordinary staff cannot.\n";

    [$code,$headers,$body] = $request('HEAD','/fixture/failure');
    test_assert_same(500,$code);
    test_assert_true(isset($headers['x-sitecritter-error-ref']) && $headers['x-sitecritter-error-ref'] !== $reference);
    test_assert_same('',$body);
    $snapshot = (string) file_get_contents($file);
    test_assert_same(2,substr_count($snapshot,"\n"));

    $lock = fopen($file,'r+b');
    test_assert_true(is_resource($lock) && flock($lock,LOCK_EX|LOCK_NB));
    try {
        [$code,$headers,$body] = $request('POST','/fixture/failure');
        test_assert_same(500,$code);
        test_assert_same("SiteCritter could not complete this request.\n",$body);
        test_assert_true(!isset($headers['x-sitecritter-error-ref']));
        [$code,,$body] = $request('GET','/fixture/healthy');
        test_assert_same(200,$code);
        test_assert_same('ordinary response',$body);
        test_assert_same($snapshot,file_get_contents($file));
    } finally {
        fclose($lock);
    }
    echo "[PASS] HEAD sends no body, and journal contention neither changes stored data nor breaks healthy HTTP.\n";

    // Fill only this disposable fixture with valid retained records, keeping
    // the opaque reference created by the first actual HTTP request.
    $capacity = 65536;
    $full = $snapshot;
    for ($i = 1; strlen($full) < $capacity - 160; ++$i) {
        $full .= json_encode(['version'=>1,'reference'=>sprintf('%024x', $i),
            'time'=>'2026-12-07T08:00:00Z','source'=>'platform_request','category'=>'application'],
            JSON_THROW_ON_ERROR) . "\n";
    }
    $full = substr($full, 0, -1) . str_repeat(' ', $capacity - strlen($full)) . "\n";
    test_assert_same($capacity, file_put_contents($file, $full));
    [$code,$headers,$body] = $request('POST','/fixture/failure?query=SYNTHETIC_PRIVATE_QUERY');
    test_assert_same(500,$code);
    test_assert_same('no-store',$headers['cache-control']??null);
    test_assert_true(!isset($headers['location']) && !isset($headers['x-sitecritter-error-ref']));
    test_assert_same("SiteCritter could not complete this request.\n",$body);
    [$code,,$body] = $request('GET','/fixture/healthy');
    test_assert_same(200,$code);
    test_assert_same('ordinary response',$body);
    [$code,$headers,$body] = $request('GET','/admin/alerts?request_ref=');
    test_assert_same(200,$code);
    test_assert_same('private, no-store, max-age=0',$headers['cache-control']??null);
    test_assert_true(str_contains($body,'No new error records fit.') && str_contains($body,'All retained'));
    test_assert_true(!str_contains($body,'SYNTHETIC_PRIVATE') && !str_contains($body,$reference));
    [$code,$headers,$body] = $request('GET','/admin/alerts?request_ref='.$reference);
    test_assert_same(200,$code);
    test_assert_same('private, no-store, max-age=0',$headers['cache-control']??null);
    test_assert_true(str_contains($body,'Saved error reference') && str_contains($body,$reference));
    [$code,$headers,$body] = $request('GET','/admin/alerts?request_ref='.$reference,['X-SC-Fixture-Role: ordinary']);
    test_assert_same(403,$code);
    test_assert_true(!str_contains($body,$reference));
    test_assert_same($full,file_get_contents($file));
    echo "[PASS] A full private log cannot claim a new reference; old evidence, healthy HTTP and access boundaries stay intact.\n";
} finally {
    if (is_resource($child)) {
        proc_terminate($child);
        proc_close($child);
    }
    foreach ([$file,$root.'/.platform-http-fixture',$root.'/output.log',$root.'/startup.log'] as $target) {
        if (is_file($target)) { unlink($target); }
    }
    rmdir($root . '/storage/platform-diagnostics');
    rmdir($root . '/storage');
    rmdir($root . '/public');
    rmdir($root);
}
