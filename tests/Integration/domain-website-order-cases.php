<?php

declare(strict_types=1);

use App\Application;
use Tests\Support\AnnualDomainFixture;

require_once dirname(__DIR__) . '/Support/AnnualDomainFixture.php';

function paired_browser(AnnualDomainFixture $test, PDO $pdo): void
{
    $test->addWebsitePlan();
    echo "{\"ready\":true}\n";
    while (($input = fgets(STDIN)) !== false) {
        $request = json_decode($input, true, flags: JSON_THROW_ON_ERROR);
        if (($request['newAccount'] ?? false) === true) {
            $_SESSION = [];
            $test->app->auth()->refreshUser();
            echo json_encode(['ready'=>true]) . PHP_EOL;
            continue;
        }
        if (isset($request['fail'])) {
            paired_failure($pdo, $request['fail']);
            echo "{\"ready\":true}\n";
            continue;
        }
        $result = $test->visit($request['path'], $request['form']);
        foreach (['payments','websites','dns_records','dns_zones','mailboxes'] as $name) {
            test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM $name")->fetchColumn(), $name);
        }
        test_assert_same(0, (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE type <> 'notification.deliver'")->fetchColumn());
        echo json_encode($result, JSON_THROW_ON_ERROR) . "\n";
    }
}

function paired_failure(PDO $db, string $line): void
{
    $db->exec('DROP TRIGGER IF EXISTS fail_paired_fixture');
    if ($line === 'none') {
        return;
    }
    $table = match ($line) {
        'website' => 'invoices', 'domain' => 'domain_registration_terms', 'review' => 'domain_website_orders',
    };
    $db->exec("CREATE TRIGGER fail_paired_fixture BEFORE INSERT ON $table FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic order interruption'");
}

function test_domain_and_website(PDO $server, string $dsn, string $user, string $pass, array $options): void
{
    $schema = 'sc_paired_test_' . bin2hex(random_bytes(8));
    $server->exec("CREATE DATABASE $schema");
    try {
        $dsn .= ';dbname=' . $schema;
        $db = new PDO($dsn, $user, $pass, $options);
        foreach (glob(dirname(__DIR__,2) . '/migrations/*.sql') ?: [] as $migration) {
            $db->exec((string) file_get_contents($migration));
        }
        $fixture = new AnnualDomainFixture(compact('dsn', 'user', 'pass', 'options'));
        $held = $fixture->app;
        $fixture->addWebsitePlan();
        $visit = $fixture->visit(...);
        $path = '/domains/website';
        $owner = $fixture->register('Springfield');
        $csrf = ['_csrf'=>csrf_token()];
        $read = static function (string $field, array $result): string {
            test_assert_true((bool) preg_match('/name="' . $field . '" value="([a-f0-9]{32})"/', $result['html'], $match), $field);
            return $match[1];
        };
        $review = static function (string $name) use ($visit, $path, $csrf, $read): array {
            $result = $visit($path.'/review', $csrf + ['name'=>$name, 'website'=>'101']);
            test_assert_same(200, $result['status'], 'Review order');
            foreach (['$18.99','$22.49','$12.50','$31.49','Under $0.50','8 GB'] as $needle) {
                test_assert_true(str_contains($result['html'], $needle), $needle);
            }
            return $csrf + ['review'=>$read('review',$result),'renewal'=>'manual','accept'=>'yes'];
        };
        $counts = static function () use ($db): array {
            $counts = [];
            foreach (['domain_website_orders','domain_registration_terms','domains','orders','order_items','services',
                      'invoices','subscriptions','customer_order_receipts','jobs','notifications','audit_logs'] as $table) {
                $counts[$table] = (int) $db->query("SELECT COUNT(*) FROM $table")->fetchColumn();
            }
            return $counts;
        };
        $before = $counts();
        test_assert_same(404, $visit($path, [], new Application(array_replace($held->config(), ['env'=>'production'])))['status']);
        test_assert_same(403, $visit($path.'/review', ['name'=>'newstudio.com','website'=>'101'])['status']);
        test_assert_true(!str_contains($visit('/domains', [], $held)['html'], 'Domain and website orders'));
        test_assert_same(422, $visit($path.'/review', $csrf+['name'=>'newstudio.com','website'=>'101'], $held)['status']);
        test_assert_same(422, $visit($path.'/review', $csrf+['name'=>'newstudio.com','website'=>'102'])['status']);
        test_assert_true(str_contains($visit('/domains')['html'], 'Domain and website orders'));
        test_assert_true(!str_contains($visit($path)['html'], 'Existing sites'));
        $form = $review('newstudio.com');
        test_assert_same(422, $visit($path.'/order', ['accept'=>'no']+$form)['status']);
        test_assert_same(422, $visit($path.'/order', ['renewal'=>[]]+$form)['status']);
        $db->exec('UPDATE plans SET storage_gb=4 WHERE id=101');
        test_assert_same(409, $visit($path.'/order',$form)['status']);
        $db->exec('UPDATE plans SET storage_gb=8 WHERE id=101;UPDATE annual_domain_offers SET renewal_amount=41 WHERE plan_id=94');
        test_assert_same(409, $visit($path.'/order',$form)['status']);
        $db->exec('UPDATE annual_domain_offers SET renewal_amount=22.49 WHERE plan_id=94');
        paired_failure($db, 'review');
        test_assert_same(503, $visit($path.'/order',$form)['status']);
        test_assert_same($before, $counts());
        echo "[PASS] Held runtime, no consent, changed allowance, changed annual renewal and interrupted acceptance create neither item\n";

        foreach (['domain','website'] as $line) {
            $form = ['renewal'=>$line==='domain'?'automatic':'manual'] + $review('fixture'.$line.'.com');
            $otherTab = $review('Fixture'.$line.'.com');
            paired_failure($db, $line);
            $before = $counts();
            $result = $visit($path.'/order', $form + ['monthly_amount'=>'1.00','registration'=>'0.01','website'=>'102']);
            test_assert_same(303,$result['status']);
            $receipt = $result['headers']['Location'];
            $page = $visit($receipt);
            test_assert_same(200,$page['status']);
            test_assert_same('private, no-store',$page['headers']['Cache-Control']);
            test_assert_true(!str_contains($page['html'],'Synthetic order interruption'));
            test_assert_same(1,substr_count($page['html'],'name="retry"'));
            test_assert_true(str_contains($page['html'],'name="line" value="'.$line.'"'));
            $partial = $counts();
            test_assert_same($before['orders']+1, $partial['orders']);
            test_assert_same($before['invoices']+(int)($line==='domain'),$partial['invoices']);
            test_assert_same($before['domains']+(int)($line==='website'),$partial['domains']);
            paired_failure($db, 'none');
            test_assert_same($receipt,$visit($path.'/order',$form)['headers']['Location']);
            test_assert_same(409, $visit($path.'/order', $otherTab)['status']);
            test_assert_same($partial,$counts());
            $retry = $csrf+['retry'=>$read('retry',$page),'line'=>$line,'confirm'=>'yes'];
            $change = $line==='domain'?'UPDATE annual_domain_offers SET renewal_amount=45 WHERE plan_id=94':'UPDATE plans SET price_monthly=39 WHERE id=101';
            $restore = $line==='domain'?'UPDATE annual_domain_offers SET renewal_amount=22.49 WHERE plan_id=94':'UPDATE plans SET price_monthly=12.50 WHERE id=101';
            $rename = $db->prepare('UPDATE customers SET name=? WHERE id=?');
            $rename->execute(['Different registrant', $owner['customer_id']]);
            test_assert_same(409, $visit($receipt.'/retry', $retry)['status']);
            test_assert_same($partial, $counts());
            $rename->execute(['Springfield', $owner['customer_id']]);
            $db->exec($change);
            test_assert_same(409,$visit($receipt.'/retry',$retry)['status']);
            test_assert_same($partial,$counts());
            $db->exec($restore);
            test_assert_same(303,$visit($receipt.'/retry',$retry)['status']);
            $after = $counts();
            foreach (['invoices','notifications','domains','subscriptions','domain_website_orders','customer_order_receipts'] as $table) {
                test_assert_same($before[$table]+1,$after[$table],$table);
            }
            test_assert_same($before['orders']+2,$after['orders']);
            test_assert_same($before['services']+2,$after['services']);
            test_assert_true(str_contains($visit($receipt)['html'],'Both items recorded'));
            test_assert_same(303,$visit($receipt.'/retry',$retry)['status']);
            test_assert_same(303,$visit($path.'/order',$form)['status']);
            test_assert_same($after,$counts());
            test_assert_same('12.50', $db->query('SELECT total_amount FROM invoices ORDER BY id DESC LIMIT 1')->fetchColumn());
            test_assert_same($form['renewal'],$db->query('SELECT renewal_choice FROM domain_registration_terms ORDER BY service_id DESC LIMIT 1')->fetchColumn());
            echo "[PASS] Interrupted $line preserves the other line. A changed rate holds retry and exact replay creates no duplicates\n";
        }
        // Fill the first page with additional independent orders. An owner
        // must be able to reach an old receipt even after the plan retires.
        for ($i = 0; $i < 10; ++$i) {
            $new = $review('studio'.$i.'.com');
            test_assert_same(303, $visit($path.'/order', $new)['status']);
        }
        $db->exec('UPDATE plans SET is_active=0 WHERE id IN (101,60)');
        $history = $visit($path, [], $held);
        test_assert_same(200, $history['status']);
        test_assert_true(str_contains($history['html'], 'No Builder plans are available'));
        test_assert_same(10, substr_count($history['html'], 'Order #'));
        test_assert_true(!str_contains($history['html'], 'fixturewebsite.com'));
        test_assert_true((bool) preg_match('~/domains/website[?]before=[1-9][0-9]*~', $history['html'], $older));
        $second = $visit($older[0], [], $held);
        test_assert_same(2, substr_count($second['html'], 'Order #'));
        test_assert_true(str_contains($second['html'], 'fixturewebsite.com'));
        test_assert_true(str_contains($visit($receipt, [], $held)['html'], 'Both items recorded'));
        test_assert_same(303, $visit($path.'/order', $new, $held)['status']);
        echo "[PASS] Retired plans and unavailable hosting preserve both pages of receipts and replay\n";

        $before = $counts();
        $_SESSION['customer_support_session'] = ['actor_id'=>13];
        test_assert_same(403,$visit($receipt)['status']);
        unset($_SESSION['customer_support_session']);
        $fixture->register('Neighbour');
        test_assert_same(404,$visit($receipt)['status']);
        test_assert_same(404,$visit($receipt.'/retry',['_csrf'=>csrf_token()]+$retry)['status']);
        test_assert_same(409,$visit($path.'/order',['_csrf'=>csrf_token()]+$form)['status']);
        test_assert_true(!str_contains($visit($path)['html'], 'fixturewebsite.com'));
        test_assert_true(!str_contains($visit($older[0])['html'], 'fixturewebsite.com'));
        foreach (['payments','websites','dns_records','dns_zones','mailboxes'] as $table) {
            test_assert_same(0, (int) $db->query("SELECT COUNT(*) FROM $table")->fetchColumn(), $table);
        }
        test_assert_same(0,(int) $db->query("SELECT COUNT(*) FROM jobs WHERE type <> 'notification.deliver'")->fetchColumn());
        test_assert_same($before['orders'],$counts()['orders']);
        echo "[PASS] Receipts and retry controls stay with the direct customer. No money, DNS, hosting or email delivery\n";
    } finally {
        $server->exec("DROP DATABASE $schema");
    }
}
