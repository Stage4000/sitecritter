<?php

declare(strict_types=1);

use App\Services\InvoiceChargeReview;

return [
    'Charge comparisons keep credits, exact cents and historical totals separate' => static function (): void {
        test_assert_same(null, InvoiceChargeReview::difference('10.00', []));
        test_assert_same(null, InvoiceChargeReview::difference('10.00', ['12.35', '-2.35']));
        test_assert_same(null, InvoiceChargeReview::difference('1', array_fill(0, 100, '0.01')));
        test_assert_same(['state'=>'unavailable'], InvoiceChargeReview::difference('1.01', array_fill(0, 101, '0.01')));
        test_assert_same(['state'=>'different', 'sum'=>'89.99', 'difference'=>'0.01', 'direction'=>'less'],
            InvoiceChargeReview::difference('90.00', ['100.00', '-10.01']));
        test_assert_same(['state'=>'different', 'sum'=>'100000000.00', 'difference'=>'0.01', 'direction'=>'more'],
            InvoiceChargeReview::difference('99999999.99', ['99999999.99', '0.01']));
        foreach (['1e0', 'USD 1', '1.001', '', '1.00 ',"1.00\n"] as $invalid) {
            test_assert_same(['state'=>'unavailable'], InvoiceChargeReview::difference('1.00', [$invalid]));
        }
    },
    'Invoice review covers each open batch without replacing payment warnings or reading another customer' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE invoices (id INTEGER PRIMARY KEY, customer_id INTEGER, order_id INTEGER,
                        status TEXT, stripe_checkout_exposure INTEGER, total_amount TEXT);
            CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER);
            CREATE TABLE invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, amount TEXT);
            CREATE TABLE invoice_stripe_checkout_attempts(invoice_id INTEGER, customer_id INTEGER, session_id TEXT, started_epoch INTEGER);
            INSERT INTO orders VALUES (1,1), (2,2)");
        $insert = $pdo->prepare("INSERT INTO invoices VALUES (?,1,1,'overdue',0,'12.00')");
        for ($id = 1; $id <= 135; $id++) {
            $insert->execute([$id]);
        }
        $pdo->exec("UPDATE invoices SET stripe_checkout_exposure=1 WHERE id=2;
            UPDATE invoices SET status='paid' WHERE id=3;
            UPDATE invoices SET customer_id=2, order_id=2 WHERE id=4;
            INSERT INTO invoice_items (invoice_id,amount) VALUES
                (1,'12.01'),(2,'11.00'),(3,'11.00'),(4,'11.00'),(5,'11.00'),
                (70,'12.00'),(131,'12.00'),(131,'-0.01'),(135,'invalid')");
        $rows = $pdo->query('SELECT * FROM invoices ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $rows[4]['saved_payment'] = 1;
        $reviews = InvoiceChargeReview::forDashboard($pdo, 1, $rows);
        ksort($reviews);
        $check = InvoiceChargeReview::CHECK_CHARGES;
        test_assert_same([1=>$check, 2=>true, 131=>$check, 135=>$check], $reviews);
        test_assert_same([4=>$check], InvoiceChargeReview::forDashboard($pdo, 2, $rows));
        $pdo->exec('DROP TABLE invoice_items');
        test_assert_same([1=>$check], InvoiceChargeReview::forDashboard($pdo, 1, [$rows[0]]));
    },
];
