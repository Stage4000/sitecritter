<?php

declare(strict_types=1);

use App\Services\StripeCheckoutAttempt;
use App\Services\StripeCheckoutReview;

function checkout_review_fixture(): PDO
{
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE TABLE orders(id INTEGER PRIMARY KEY, customer_id INTEGER);
        CREATE TABLE invoices(id INTEGER PRIMARY KEY, customer_id INTEGER, order_id INTEGER, status TEXT, stripe_checkout_exposure INTEGER);
        CREATE TABLE invoice_stripe_checkout_attempts(invoice_id INTEGER PRIMARY KEY,customer_id INTEGER,started_epoch INTEGER,
            session_id TEXT,attempt_key TEXT DEFAULT 'never-read',fingerprint TEXT DEFAULT 'never-read');
        INSERT INTO orders VALUES(11,1),(22,2);
        INSERT INTO invoices VALUES
            (101,1,11,'unpaid',1),(102,1,11,'unpaid',1),(103,1,11,'overdue',1),
            (104,1,11,'paid',1),(105,1,11,'unpaid',1),(106,1,11,'unpaid',0),
            (107,1,11,'unpaid',1),(108,2,22,'unpaid',1),(109,1,22,'unpaid',1),(110,1,11,'unpaid',1);");
    $records = $pdo->prepare('INSERT INTO invoice_stripe_checkout_attempts(invoice_id,customer_id,started_epoch,session_id) VALUES (?,?,?,?)');
    $start = 300000 - StripeCheckoutAttempt::SAFE_RETRY_SECONDS;
    foreach ([
        [101,1,$start,null],[102,1,$start+1,null],[104,1,$start,null],[105,1,$start,'cs_fixture_kept'],
        [106,1,$start,null],[107,1,300001,null],[108,2,$start,null],[109,1,$start,null],[110,2,$start,'cs_other_owner'],
    ] as $record) { $records->execute($record); }
    return $pdo;
}

return [
    'Checkout review identifies only owned unsettled invoices that cannot safely retry on saved evidence' => static function (): void {
        $pdo = checkout_review_fixture();
        $writes = $pdo->query('SELECT total_changes()')->fetchColumn();
        $pdo->exec('PRAGMA query_only=ON');
        $selected = $pdo->query('SELECT id,status FROM invoices')->fetchAll(PDO::FETCH_ASSOC);
        test_assert_same([110=>true,107=>true,103=>true,101=>true], StripeCheckoutReview::forInvoices($pdo,1,$selected,300000));
        test_assert_same([108=>true], StripeCheckoutReview::forInvoices($pdo,2,$selected,300000));
        test_assert_same([], StripeCheckoutReview::forInvoices($pdo,3,$selected,300000));
        test_assert_same([], StripeCheckoutReview::forInvoices($pdo,0,$selected,300000));
        test_assert_same($writes,$pdo->query('SELECT total_changes()')->fetchColumn());
    },
    'The optional checkout review hint leaves invoice rows usable if attempt storage is unavailable' => static function (): void {
        $pdo = checkout_review_fixture();
        $pdo->exec('DROP TABLE invoice_stripe_checkout_attempts');
        test_assert_same([], StripeCheckoutReview::display($pdo,1,[['id'=>101,'status'=>'unpaid']]));
        test_assert_same(9,(int)$pdo->query('SELECT COUNT(*) FROM invoices WHERE customer_id=1')->fetchColumn());
    },
    'Exact selected rows retain review evidence for older invoices across multiple batches' => static function (): void {
        $pdo = checkout_review_fixture();
        $insert = $pdo->prepare("INSERT INTO invoices VALUES(?,1,11,'unpaid',1)");
        $selected = [];
        for ($id = 1000; $id < 1300; ++$id) {
            $insert->execute([$id]);
            if ($id < 1130) { $selected[] = ['id'=>$id,'status'=>'unpaid']; }
        }
        $selected[] = ['id'=>'101','status'=>'unpaid'];
        $selected[] = ['id'=>101,'status'=>'unpaid'];
        $selected[] = ['id'=>108,'status'=>'unpaid'];
        $selected[] = ['id'=>109,'status'=>'unpaid'];
        $selected[] = ['id'=>104,'status'=>'unpaid'];
        $selected[] = ['id'=>'0103','status'=>'overdue'];
        $selected[] = ['id'=>103,'status'=>'paid'];
        $pdo->exec('PRAGMA query_only=ON');
        $writeCount = $pdo->query('SELECT total_changes()')->fetchColumn();
        $result = StripeCheckoutReview::forInvoices($pdo,1,$selected,300000);
        test_assert_same(131,count($result));
        test_assert_true(isset($result[101],$result[1000],$result[1129]));
        foreach ([103,104,108,109,1130,1299] as $excluded) { test_assert_true(!isset($result[$excluded])); }
        test_assert_same([],StripeCheckoutReview::forInvoices($pdo,1,[],300000));
        test_assert_same($writeCount,$pdo->query('SELECT total_changes()')->fetchColumn());
    },
    'Staff see the exact customer invoice that needs review without a provider credential or payment control' => static function (): void {
        $checkoutReview = StripeCheckoutReview::forInvoices(checkout_review_fixture(),1,[
            ['id'=>101,'status'=>'unpaid'], ['id'=>102,'status'=>'unpaid'],
        ],300000);
        $invoice = ['order_type'=>'renewal','status'=>'unpaid','total_amount'=>'19.00','currency'=>'USD','due_at'=>'2026-12-01'];
        $customer = ['id'=>1,'name'=>'Synthetic customer','billing_email'=>'owner@example.invalid',
            'services'=>[],'domains'=>[],'subscriptions'=>[],'invoices'=>[['id'=>101]+$invoice,['id'=>102]+$invoice]];
        ob_start();
        try {
            require dirname(__DIR__,2).'/views/admin/customer-detail.php';
            $html = (string)ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($dom);
        $blocked = $xpath->evaluate('string(//tr[td[1]="#101"])');
        $available = $xpath->evaluate('string(//tr[td[1]="#102"])');
        test_assert_true(is_string($blocked) && str_contains($blocked,'Checkout needs review.'));
        test_assert_true(is_string($available) && str_contains($available,'unpaid') && !str_contains($available,'Checkout needs review.'));
        test_assert_same(0.0,$xpath->evaluate('count(//*[@id="customer-invoices"]//form)'));
        foreach (['never-read','cs_fixture_kept','cs_other_owner','#108'] as $hidden) {
            test_assert_true(!str_contains($html,$hidden));
        }
    },
];
