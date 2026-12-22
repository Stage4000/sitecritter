<?php

declare(strict_types=1);

use Tests\Support\SiteConnectionFixture;

require_once dirname(__DIR__) . '/Support/SiteConnectionFixture.php';

function connection_owner_xpath(string $html): DOMXPath
{
    $document = new DOMDocument();
    @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($document);
}
/** @return array<string,string> */
function connection_owner_form(string $html, string $action): array
{
    $xpath = connection_owner_xpath($html);
    $forms = $xpath->query('//form[input[@name="action" and @value="' . $action . '"]]');
    test_assert_same(1, $forms->length);
    $fields = [];
    foreach ($xpath->query('.//input[@type="hidden"]', $forms->item(0)) as $input) {
        $fields[$input->getAttribute('name')] = $input->getAttribute('value');
    }
    return $fields;
}
/** @return array{int,array<mixed>,string} */
function connection_owner_prepare(SiteConnectionFixture $fixture): array
{
    [$status, , $html] = $fixture->dispatch('GET', '/services/10/connection');
    test_assert_same(200, $status);
    [$status, $headers] = $fixture->dispatch('POST', '/services/10/connection', connection_owner_form($html, 'prepare'));
    test_assert_same(303, $status);
    test_assert_same('/services/10/connection', $headers['Location']);
    return $fixture->dispatch('GET', $headers['Location']);
}

return [
    'saved connection summary is an owner-only download with no new check or verification proof' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $query = ['summary' => '1'];
            $path = '/services/10/connection';
            [$status] = $fixture->dispatch('GET', $path, [], $query);
            test_assert_same(404, $status);
            $fixture->prepare();
            $fixture->check();
            $fixture->advance(901);
            $count = (int) $fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn();
            [$status, $headers, $body] = $fixture->dispatch('GET', $path, [], $query);
            test_assert_same(200, $status);
            test_assert_same('attachment; filename="sitecritter-connection-summary.txt"', $headers['Content-Disposition']);
            test_assert_same('nosniff', $headers['X-Content-Type-Options']);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_true(str_contains($body, 'Website: example.com'));
            test_assert_true(str_contains($body, 'Public DNS: Passed'));
            test_assert_true(str_contains($body, 'over 15 minutes old'));
            test_assert_true(!preg_match('/[a-f0-9]{32}|sitecritter-connection-[a-f0-9]/', $body));
            test_assert_same((string) strlen($body), $headers['Content-Length']);
            test_assert_same($count, (int) $fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn());
            $fixture->actor = 2;
            [$status, , $foreign] = $fixture->dispatch('GET', $path, [], $query);
            test_assert_same(404, $status);
            test_assert_true(!str_contains($foreign, 'example.com'));
            $fixture->actor = 1;
            $fixture->pdo->exec("UPDATE domains SET domain_name='example.net' WHERE service_id=10 AND is_primary=1");
            [$status, , $formerTarget] = $fixture->dispatch('GET', $path, [], $query);
            test_assert_same(404, $status);
            test_assert_true(!str_contains($formerTarget, 'example.com'));
        } finally { $fixture->close(); }
    },
    'exact saved connection report and download keep the observed expiry bound to that older check' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $path = '/services/10/connection';
            $fixture->prepare();
            $fixture->observer->mode('passed');
            $fixture->observer->result['tlsExpiresAt'] = '2030-05-10T12:34:56Z';
            $older = (string) $fixture->check()['id'];
            $fixture->advance(61);
            $fixture->observer->result['tlsExpiresAt'] = '2030-06-10T12:34:56Z';
            $fixture->check();
            $fixture->advance(901);
            [$status, , $text] = $fixture->dispatch('GET', $path, [], ['summary_check'=>$older]);
            test_assert_same(200,$status);
            test_assert_true(str_contains($text,'Certificate expiry at this check: 2030-05-10 12:34:56 UTC'));
            test_assert_true(!str_contains($text,'2030-06-10'));
            [$status, $headers, $html] = $fixture->dispatch('GET', $path, [], ['review_check'=>$older]);
            test_assert_same(200,$status);
            test_assert_true(str_contains($headers['Cache-Control'],'no-store'));
            test_assert_true(str_contains($html,'datetime="2030-05-10T12:34:56Z"'));
            test_assert_true(str_contains($html,'does not verify which certificate the site serves now'));
            test_assert_true(!str_contains($html,'2030-06-10'));
            $fixture->actor = 2;
            [$status, , $foreign] = $fixture->dispatch('GET', $path, [], ['review_check'=>$older]);
            test_assert_same(404,$status);
            test_assert_true(!str_contains($foreign,'2030-05-10'));
            test_assert_same(2,$fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'Recorded address scope and changes never claim HTTPS coverage of every address' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $path = '/services/10/connection';
            $fixture->prepare();
            $fixture->observer->mode('passed');
            $fixture->observer->result['addressCount'] = 2;
            $older = (string) $fixture->check()['id'];
            $fixture->advance(61);
            $fixture->observer->result['addressCount'] = 3;
            $fixture->check();
            [$status, , $workspace] = $fixture->dispatch('GET', $path);
            test_assert_same(200, $status);
            test_assert_true(str_contains($workspace, 'Public DNS address count:</strong> 2 to 3'));
            test_assert_true(str_contains($workspace, 'Public DNS returned 3 addresses.'));
            test_assert_true(!str_contains($workspace, 'No result changed.'));
            foreach (['review_check', 'summary_check'] as $view) {
                [$status, $headers, $body] = $fixture->dispatch('GET', $path, [], [$view=>$older]);
                test_assert_same(200, $status);
                test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
                test_assert_true(str_contains($body, 'Public DNS returned 2 addresses.'));
                test_assert_true(str_contains($body, 'This check selected one address for HTTPS; the others were not checked.'));
                test_assert_true(!str_contains($body, 'Public DNS returned 3 addresses.'));
            }
            foreach ([0, 1, 9, '3', null] as $unknown) {
                test_assert_same(null, App\Services\SiteConnectionSummary::addressCoverage([
                    'dns'=>['state'=>'passed'], 'addressCount'=>$unknown]));
            }
            test_assert_same(null, App\Services\SiteConnectionSummary::addressCoverage([
                'dns'=>['state'=>'unavailable'], 'addressCount'=>3]));
            $fixture->actor = 2;
            [$status, , $hidden] = $fixture->dispatch('GET', $path, [], ['review_check'=>$older]);
            test_assert_same(404, $status);
            test_assert_true(!str_contains($hidden, 'Public DNS returned'));
            test_assert_same(2, $fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'Earlier saved check shows when its observed certificate has expired without borrowing replacement evidence' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $path='/services/10/connection';
            $fixture->prepare();
            $fixture->observer->mode('passed');
            $fixture->observer->result['tlsExpiresAt']='2030-04-10T10:02:00Z';
            $older=(string)$fixture->check()['id'];
            $fixture->advance(61);
            $fixture->observer->result['tlsExpiresAt']='2030-08-15T00:00:00Z';
            $newer=(string)$fixture->check()['id'];
            [$before,,$first]=$fixture->dispatch('GET',$path,[],['summary_check'=>$older]);
            test_assert_same(200,$before);
            test_assert_true(!str_contains($first,'has since expired'));
            $fixture->advance(59);
            foreach (['review_check','summary_check'] as $kind) {
                [$status,$headers,$body]=$fixture->dispatch('GET',$path,[],[$kind=>$older]);
                test_assert_same(200,$status);
                test_assert_true(str_contains($headers['Cache-Control'],'no-store'));
                test_assert_true(str_contains($body,'The observed certificate has since expired.'));
                test_assert_true(str_contains($body,'Passed at check time; observed certificate has expired'));
                test_assert_true(!str_contains($body,'2030-08-15'));
                test_assert_true(str_contains($body,'Review HTTPS details for this website.'));
                if ($kind==='review_check') { test_assert_true(str_contains($body,'href="/services/10#ssl"')); }
            }
            [$status,,$replacement]=$fixture->dispatch('GET',$path,[],['summary_check'=>$newer]);
            test_assert_same(200,$status);
            test_assert_true(!str_contains($replacement,'has since expired'));
            test_assert_same(2,$fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'saved connection guidance follows exact failure codes and never echoes private diagnostic data' => static function (): void {
        $summary = App\Services\SiteConnectionSummary::class;
        $source = [
            'hostname'=>'example.com',
            'matchesCurrentTarget'=>true,
            'dns'=>['state'=>'failed','reason'=>'no_addresses'],
            'tls'=>['state'=>'not_checked','reason'=>'dns_not_passed'],
            'content'=>['state'=>'not_checked','reason'=>'dns_not_passed'],
        ];
        $result = $summary::details($source)['steps'];
        test_assert_true(str_contains($result[0]['next'], 'Add a public address record'));
        test_assert_same(['#domains','#domains','#domains'], array_column($result, 'anchor'));
        test_assert_same(['Needs attention','Not checked','Not checked'], array_column($result, 'status'));
        $source['dns'] = ['state'=>'passed','reason'=>'public_addresses'];
        $source['tls'] = ['state'=>'failed','reason'=>'tls_verification_failed'];
        $source['content'] = ['state'=>'not_checked','reason'=>'tls_not_verified'];
        $result = $summary::details($source)['steps'];
        test_assert_same(null, $result[0]['next']);
        test_assert_same('#ssl', $result[2]['anchor']);
        test_assert_true(str_contains($result[1]['next'], 'certificate for this exact hostname'));
        $source['tls'] = ['state'=>'passed','reason'=>'verified'];
        foreach (['http_status'=>'without a redirect', 'challenge_mismatch'=>'without changing its contents',
            'response_limit'=>'not a full web page'] as $reason=>$message) {
            $source['content'] = ['state'=>'failed','reason'=>$reason];
            test_assert_true(str_contains($summary::text($source), $message));
        }
        $source['content'] = ['state'=>'failed','reason'=>'https://hidden.example.invalid/PRIVATE-SAVED-DIAGNOSTICS'];
        test_assert_true(!str_contains($summary::text($source), 'hidden.example.invalid'));
        test_assert_true(str_contains($summary::text($source), 'Review the current file instructions'));
        $source['content'] = ['state'=>'unavailable','reason'=>'challenge_mismatch'];
        test_assert_true(!str_contains($summary::text($source), 'replace the uploaded copy'));
    },
    'Earlier verification reports preserve what failed without telling owners to replace the current file' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $path = '/services/10/connection';
            $fixture->prepare();
            $fixture->observer->mode('mismatch');
            $id = (string) $fixture->check()['id'];
            foreach (['review_check', 'summary_check'] as $kind) {
                [$status, , $body] = $fixture->dispatch('GET', $path, [], [$kind => $id]);
                test_assert_same(200, $status);
                test_assert_true(str_contains($body, 'replace the uploaded copy'));
            }
            $fixture->pdo->exec("UPDATE domains SET domain_name='example.edu' WHERE service_id=10 AND is_primary=1");
            foreach (['review_check', 'summary_check'] as $kind) {
                [$status, , $body] = $fixture->dispatch('GET', $path, [], [$kind => $id]);
                test_assert_same(200, $status);
                test_assert_true(str_contains($body, 'Needs attention'));
                test_assert_true(str_contains($body, 'earlier target or verification file'));
                test_assert_true(!str_contains($body, 'replace the uploaded copy'));
                test_assert_true(str_contains($body, 'Open the current website connection before changing anything.'));
                test_assert_true(!str_contains($body, 'example.edu'));
            }
            test_assert_same(1, $fixture->observer->calls);
        } finally { $fixture->close(); }
    },
    'connection report omits inconsistent, missing or noncanonical certificate expiry' => static function (): void {
        $source = ['completedAt'=>'2026-12-08T02:00:00Z','tls'=>['state'=>'passed']];
        foreach ([null,'2026-12-08T02:00:00Z','2027-02-30T00:00:00Z','2027-01-10T12:34:56+00:00'] as $expiry) {
            test_assert_same(null,App\Services\SiteConnectionSummary::details($source + ['tlsExpiresAt'=>$expiry])['certificateExpiry']);
        }
        $source['tls']['state'] = 'failed';
        test_assert_same(null,App\Services\SiteConnectionSummary::details($source + ['tlsExpiresAt'=>'2027-01-10T12:34:56Z'])['certificateExpiry']);
    },
    'history summary selects one completed check and never falls back to current or foreign results' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $path = '/services/10/connection';
            $fixture->prepare();
            $fixture->check();
            $prior = (string) $fixture->pdo->query("SELECT MAX(id) FROM site_connection_operations WHERE operation='check'")->fetchColumn();
            $prepare = (string) $fixture->pdo->query("SELECT MAX(id) FROM site_connection_operations WHERE operation='prepare'")->fetchColumn();
            $fixture->advance(901);
            $fixture->pdo->exec("UPDATE domains SET domain_name='example.edu' WHERE service_id=10 AND is_primary=1");
            $count = (int) $fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn();
            [$status, $headers, $body] = $fixture->dispatch('GET', $path, [], ['summary_check' => $prior]);
            test_assert_same(200, $status);
            test_assert_same('attachment; filename="sitecritter-connection-summary.txt"', $headers['Content-Disposition']);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_true(str_contains($body, 'Website: example.com') && str_contains($body, 'earlier target or verification file'));
            test_assert_true(str_contains($body, 'over 15 minutes old') && !str_contains($body, 'example.edu'));
            test_assert_true(!preg_match('/[a-f0-9]{32}|PRIVATE_/', $body));
            [$status] = $fixture->dispatch('GET', $path, [], ['summary_check' => $prepare]);
            test_assert_same(404, $status);
            [$status] = $fixture->dispatch('GET', '/services/11/connection', [], ['summary_check' => $prior]);
            test_assert_same(404, $status);
            foreach ([[$prior], '0', '01', str_repeat('9', 30)] as $invalid) {
                [$status] = $fixture->dispatch('GET', $path, [], ['summary_check' => $invalid, 'summary' => '1']);
                test_assert_same(422, $status);
            }
            $fixture->actor = 2;
            [$status, , $body] = $fixture->dispatch('GET', $path, [], ['summary_check' => $prior]);
            test_assert_same(404, $status);
            test_assert_true(!str_contains($body, 'example.com'));
            test_assert_same($count, (int) $fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn());
        } finally { $fixture->close(); }
    },
    'saved check review shows the exact authorized older result without fallback or observation' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $path = '/services/10/connection';
            $fixture->prepare();
            $fixture->observer->mode('mismatch');
            $fixture->check();
            $prior = (string) $fixture->pdo->query("SELECT MAX(id) FROM site_connection_operations WHERE operation='check'")->fetchColumn();
            $fixture->advance(61);
            $fixture->observer->mode('passed');
            $fixture->check();
            $count = (int) $fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn();
            $fixture->advance(901);
            $fixture->pdo->exec("UPDATE domains SET domain_name='example.edu' WHERE service_id=10 AND is_primary=1");
            [$status, $headers, $body] = $fixture->dispatch('GET', $path, [], ['review_check' => $prior]);
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_same('no-referrer', $headers['Referrer-Policy']);
            test_assert_true(str_contains($body, 'Saved connection check #' . $prior));
            test_assert_true(str_contains($body, 'example.com') && !str_contains($body, 'example.edu'));
            foreach (['Needs attention', 'earlier target or verification file', 'over 15 minutes old', '/services/10#site-health'] as $expected) {
                test_assert_true(str_contains($body, $expected));
            }
            test_assert_true(!str_contains($body, 'Download verification file'));
            test_assert_true(!preg_match('/[a-f0-9]{32}|PRIVATE_/', $body));
            foreach ([['99999', 404], ['0', 422], ['01', 422], [[$prior], 422]] as [$id, $expected]) {
                [$status, , $body] = $fixture->dispatch('GET', $path, [], ['review_check' => $id, 'summary' => '1']);
                test_assert_same($expected, $status);
                test_assert_true(!str_contains($body, 'example.com'));
            }
            [$status] = $fixture->dispatch('GET', '/services/11/connection', [], ['review_check' => $prior]);
            test_assert_same(404, $status);
            $fixture->actor = 2;
            [$status, , $body] = $fixture->dispatch('GET', $path, [], ['review_check' => $prior]);
            test_assert_same(404, $status);
            test_assert_true(!str_contains($body, 'example.com'));
            test_assert_same(2, $fixture->observer->calls);
            test_assert_same($count, (int) $fixture->pdo->query('SELECT COUNT(*) FROM site_connection_operations')->fetchColumn());
        } finally { $fixture->close(); }
    },
    'connection workspace GET action query does not create a challenge and custom sites need no Builder row' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            test_assert_same(null, $fixture->service()->workspace(1, 10, 1)['challenge']);
            [$status, $headers, $html] = $fixture->dispatch('GET', '/services/10/connection', [], ['action' => 'prepare', 'request_key' => str_repeat('a', 32)]);
            test_assert_same(200, $status);
            test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            test_assert_true(str_contains($html, 'example.com'));
            test_assert_same(1, connection_owner_xpath($html)->query('//button[contains(.,"Prepare verification file")]')->length);
            test_assert_same(null, $fixture->service()->workspace(1, 10, 1)['website']);
            test_assert_same(null, $fixture->service()->workspace(1, 10, 1)['challenge']);
        } finally { $fixture->close(); }
    },
    'connection challenge downloads exact attachment bytes with correct HEAD and never includes proof in the workspace' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            [$status, , $html] = connection_owner_prepare($fixture);
            test_assert_same(200, $status);
            $link = connection_owner_xpath($html)->query('//a[contains(.,"Download verification file")]')->item(0)->getAttribute('href');
            [$status, $headers, $bytes] = $fixture->dispatch('GET', $link);
            test_assert_same(200, $status);
            test_assert_true(str_starts_with($headers['Content-Disposition'], 'attachment; filename="sitecritter-connection-'));
            test_assert_same('nosniff', $headers['X-Content-Type-Options']);
            test_assert_true(str_ends_with($bytes, "\n"));
            test_assert_true(!str_contains($html, trim($bytes)));
            [$status, $headHeaders, $body] = $fixture->dispatch('HEAD', $link);
            test_assert_same(200, $status); test_assert_same('', $body);
            test_assert_same((string) strlen($bytes), $headHeaders['Content-Length']);
            test_assert_same($headers['Content-Length'], $headHeaders['Content-Length']);
            $fixture->now = $fixture->now->modify('+3601 seconds');
            [$status, $expiredHeaders, $expiredBody] = $fixture->dispatch('GET', $link);
            test_assert_same(409, $status);
            [$status, $expiredHeadHeaders, $expiredHeadBody] = $fixture->dispatch('HEAD', $link);
            test_assert_same(409, $status); test_assert_same('', $expiredHeadBody);
            test_assert_same((string) strlen($expiredBody), $expiredHeaders['Content-Length']);
            test_assert_same($expiredHeaders['Content-Length'], $expiredHeadHeaders['Content-Length']);
            $fixture->actor = null;
            [$status, $deniedHeaders, $deniedBody] = $fixture->dispatch('GET', $link);
            test_assert_same(403, $status);
            [$status, $deniedHeadHeaders, $deniedHeadBody] = $fixture->dispatch('HEAD', $link);
            test_assert_same(403, $status); test_assert_same('', $deniedHeadBody);
            test_assert_same((string) strlen($deniedBody), $deniedHeadHeaders['Content-Length']);
            test_assert_same($deniedHeaders['Content-Length'], $deniedHeadHeaders['Content-Length']);
        } finally { $fixture->close(); }
    },
    'connection mutations require body-only CSRF and fresh current customer identity' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            [, , $html] = $fixture->dispatch('GET', '/services/10/connection');
            $fields = connection_owner_form($html, 'prepare');
            $query = $fields; unset($fields['_csrf']);
            [$status] = $fixture->dispatch('POST', '/services/10/connection', $fields, $query);
            test_assert_same(403, $status);
            test_assert_same(null, $fixture->service()->workspace(1, 10, 1)['challenge']);
            $fixture->actor = null;
            [$status, $headers] = $fixture->dispatch('GET', '/services/10/connection');
            test_assert_same(403, $status); test_assert_true(str_contains($headers['Cache-Control'], 'no-store'));
            $fixture->actor = 2;
            [$status] = $fixture->dispatch('GET', '/services/10/connection'); test_assert_same(404, $status);
        } finally { $fixture->close(); }
    },
    'connection replacement invalidates stale controls and offers an explicit refresh without a blind retry' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            [, , $html] = connection_owner_prepare($fixture);
            $check = connection_owner_form($html, 'check');
            $oldLink = connection_owner_xpath($html)->query('//a[contains(.,"Download verification file")]')->item(0)->getAttribute('href');
            $replacement = connection_owner_form($html, 'reset') + ['confirm_reset' => '1'];
            [$status] = $fixture->dispatch('POST', '/services/10/connection', $replacement); test_assert_same(303, $status);
            [$status, , $conflict] = $fixture->dispatch('POST', '/services/10/connection', $check);
            test_assert_same(409, $status);
            test_assert_true(str_contains($conflict, 'Refresh current connection state'));
            test_assert_same(1, connection_owner_xpath($conflict)->query('//button[contains(.,"Run check") and @disabled]')->length);
            [$status] = $fixture->dispatch('GET', $oldLink); test_assert_same(409, $status);
            [$status, , $fresh] = $fixture->dispatch('GET', '/services/10/connection'); test_assert_same(200, $status);
            test_assert_same(1, connection_owner_xpath($fresh)->query('//button[contains(.,"Run check") and not(@disabled)]')->length);
        } finally { $fixture->close(); }
    },
    'connection HTTP failure guidance distinguishes redirects missing files denied access and server errors without remote diagnostics' => static function (): void {
        $prior = $GLOBALS['_SESSION'] ?? null;
        try {
            $_SESSION = ['_csrf_token' => 'site-connection-presentation'];
            foreach ([302 => 'Redirects are not followed', 404 => 'verification file was not found', 403 => 'denied public access', 503 => 'returned a server error'] as $httpStatus => $expected) {
                $connectionWorkspace = [
                    'service' => ['id' => 10, 'name' => 'Custom website', 'status' => 'active'], 'website' => null,
                    'revision' => 0, 'targetBinding' => str_repeat('a', 64), 'target' => ['domainId' => 30, 'hostname' => 'example.com', 'httpsUrl' => 'https://example.com/'],
                    'canPrepare' => true, 'canCheck' => false, 'blockedReason' => 'challenge_required', 'nextCheckAt' => null,
                    'challenge' => null, 'activeCheck' => null, 'history' => [], 'nextBefore' => null,
                    'latest' => ['id' => 1, 'hostname' => 'example.com', 'state' => 'failed', 'requestedAt' => '2026-12-03 12:00:00', 'completedAt' => '2026-12-03 12:00:01', 'matchesCurrentTarget' => true, 'isStale' => false,
                        'dns' => ['state' => 'passed', 'reason' => 'public_addresses', 'observedAt' => '2026-12-03 12:00:01'],
                        'tls' => ['state' => 'passed', 'reason' => 'verified', 'observedAt' => '2026-12-03 12:00:01'],
                        'content' => ['state' => 'failed', 'reason' => 'http_status', 'observedAt' => '2026-12-03 12:00:01'], 'addressCount' => 1, 'httpStatus' => $httpStatus],
                ];
                $connectionNotice = null; $connectionPaused = false;
                ob_start(); require dirname(__DIR__, 2) . '/views/customer/site-connection.php'; $html = ob_get_clean();
                test_assert_true(str_contains($html, $expected));
                test_assert_same(1, connection_owner_xpath($html)->query('//section[@aria-label="HTTPS connection"]//p[contains(.,"Passed")]')->length);
                test_assert_same(1, connection_owner_xpath($html)->query('//section[@aria-label="Verification file"]//p[contains(.,"Needs attention")]')->length);
            }
        } finally { if ($prior === null) { unset($_SESSION); } else { $_SESSION = $prior; } }
    },
    'connection history pages twenty owned observations and keeps native disclosure open across older and newest navigation' => static function (): void {
        $fixture = new SiteConnectionFixture();
        try {
            $fixture->prepare();
            for ($index = 0; $index < 23; ++$index) {
                $workspace = $fixture->workspace();
                if ($workspace['challenge']['state'] === 'expired') {
                    $fixture->service()->prepare(1, 10, 1, $workspace['revision'], $workspace['targetBinding'], bin2hex(random_bytes(16)), true, true);
                }
                $fixture->check(); $fixture->advance(361);
            }
            [$status, , $html] = $fixture->dispatch('GET', '/services/10/connection');
            test_assert_same(200, $status); $xpath = connection_owner_xpath($html);
            test_assert_same(20, $xpath->query('//section[@id="connection-history"]/details/details')->length);
            $older = $xpath->query('//a[contains(.,"Older checks")]')->item(0)->getAttribute('href');
            $parts = parse_url($older); parse_str($parts['query'], $query);
            [$status, , $html] = $fixture->dispatch('GET', $parts['path'], [], $query);
            test_assert_same(200, $status); $xpath = connection_owner_xpath($html);
            test_assert_same(3, $xpath->query('//section[@id="connection-history"]/details/details')->length);
            test_assert_same(1, $xpath->query('//section[@id="connection-history"]/details[@open]')->length);
            $newest = $xpath->query('//a[contains(.,"Newest checks")]')->item(0)->getAttribute('href');
            $parts = parse_url($newest); parse_str($parts['query'], $query);
            [$status, , $html] = $fixture->dispatch('GET', $parts['path'], [], $query);
            test_assert_same(200, $status); $xpath = connection_owner_xpath($html);
            test_assert_same(20, $xpath->query('//section[@id="connection-history"]/details/details')->length);
            test_assert_same(1, $xpath->query('//section[@id="connection-history"]/details[@open]')->length);
        } finally { $fixture->close(); }
    },
];
