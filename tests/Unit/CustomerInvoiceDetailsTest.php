<?php
declare(strict_types=1);

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;

return [
    'Private invoice details show exact recorded lines, currency and status without serving other owners' => static function (): void {
        $beforeSession = $_SESSION ?? [];
        $_SESSION = [];
        try {
            $app = new class(['db'=>['dsn'=>'sqlite::memory:', 'user'=>'', 'pass'=>'',
                'options'=>[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]], 'paths'=>['views'=>dirname(__DIR__, 2).'/views']]) extends Application {
                public ?array $actor = ['id'=>7, 'customer_id'=>1, 'roles'=>['customer']];
                public bool $support = false;
                public function auth(): AuthService
                {
                    return new class($this->actor, $this->support) extends AuthService {
                        public function __construct(private readonly ?array $fixtureActor, private readonly bool $support) {}
                        public function refreshUser(): ?array { return $this->fixtureActor; }
                        public function user(): ?array { return $this->fixtureActor; }
                        public function hasRole(string $role): bool { return in_array($role, $this->fixtureActor['roles'] ?? [], true); }
                        public function inCustomerSupport(): bool { return $this->support; }
                    };
                }
                public function render(string $template, array $data = [], int $status = 200): Response
                {
                    return new Response($this->view()->renderStandalone($template, $data), $status);
                }
            };
            $pdo = $app->db()->pdo();
            $pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY,customer_id INTEGER,order_type TEXT);
                CREATE TABLE invoices (id INTEGER PRIMARY KEY,customer_id INTEGER,order_id INTEGER,status TEXT,total_amount TEXT,currency TEXT,due_at TEXT,paid_at TEXT);
                CREATE TABLE invoice_items (id INTEGER PRIMARY KEY,invoice_id INTEGER,description TEXT,amount TEXT);
                CREATE TABLE payments (invoice_id INTEGER);
                CREATE TABLE order_items (id INTEGER PRIMARY KEY,order_id INTEGER,service_id INTEGER);
                CREATE TABLE services (id INTEGER PRIMARY KEY,customer_id INTEGER,status TEXT,billing_status TEXT,
                    parent_hold_service_id INTEGER,suspension_reason TEXT);
                CREATE TABLE subscriptions (id INTEGER PRIMARY KEY,customer_id INTEGER,service_id INTEGER,last_invoice_id INTEGER);
                INSERT INTO orders VALUES (101,1,'initial'),(102,2,'renewal'),(103,1,'initial'),(104,1,'initial'),
                    (105,1,'renewal'),(106,1,'renewal'),(107,1,'renewal'),(108,1,'renewal'),(109,1,'renewal');
                INSERT INTO order_items VALUES(1,105,17),(2,106,18),(3,107,19),(4,108,17),(5,108,20),(6,109,20);
                INSERT INTO services(id,customer_id,status,billing_status) VALUES(17,1,'reactivating','current'),(18,2,'active','current'),
                    (19,1,'suspended','current'),(20,1,'active','current');
                INSERT INTO subscriptions VALUES(1,1,17,206),(2,2,18,207),(3,1,19,123),(4,1,20,210);
                INSERT INTO invoices VALUES
                  (201,1,101,'unpaid','37.19','CAD','2026-12-10',NULL),
                  (202,2,102,'paid','10.00','USD','2026-12-10','2026-12-02'),
                  (203,1,102,'paid','10.00','USD','2026-12-10','2026-12-02'),
                  (204,1,103,'waived','8.00','USD','2026-12-10',NULL),
                  (205,1,104,'paid','39.00','USD','2026-12-10','2026-12-02'),
                  (206,1,105,'paid','39.00','USD','2026-12-10','2026-12-02'),
                  (207,1,106,'paid','39.00','USD','2026-12-10','2026-12-02'),
                  (208,1,107,'paid','39.00','USD','2026-12-10','2026-12-02'),
                  (209,1,108,'paid','39.00','USD','2026-12-10','2026-12-02'),
                  (210,1,109,'overdue','39.00','USD','2026-12-10',NULL);
                INSERT INTO invoice_items VALUES
                  (1,201,'Website hosting <North>','25.00'),(2,201,'Email hosting (2 inboxes)','12.19'),
                  (3,202,'Private invoice line','10.00'),(4,203,'Inconsistent invoice record','10.00')");
            $pdo->exec("ALTER TABLE orders ADD COLUMN status TEXT; ALTER TABLE orders ADD COLUMN paid_at TEXT");
            for ($i=0; $i<101; $i++) {
                $pdo->exec("INSERT INTO invoice_items(invoice_id,description,amount) VALUES (205,'Do not show a partial breakdown','0.01')");
            }
            $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
            $send = static function (string $path) use ($router, $app): array {
                $reply = $router->dispatch(new Request('GET', $path, [], [], '', []), $app);
                return array_map(static fn(string $field): mixed => (new ReflectionProperty(Response::class, $field))->getValue($reply),
                    ['status','headers','body']);
            };
            $snapshot = $pdo->query('SELECT * FROM invoice_items')->fetchAll(PDO::FETCH_ASSOC);
            [$status,$headers,$body] = $send('/billing/invoices/201');
            test_assert_same(200, $status);
            test_assert_same('private, no-store, max-age=0', $headers['Cache-Control']);
            test_assert_same('noindex, nofollow', $headers['X-Robots-Tag']);
            foreach (['Invoice #201','37.19 CAD','Website hosting &lt;North&gt;','Email hosting (2 inboxes)','12.19 CAD','Unpaid','invoice_search=%23201#invoice-201'] as $expected) {
                test_assert_true(str_contains($body, $expected));
            }
            test_assert_true(str_contains($body,'class="site-invoice-imprint">SiteCritter</div>'));
            // The initial fixture deliberately lacks subscription pricing columns.
            // A failed read must keep the invoice accessible and route a price check to support.
            test_assert_true(str_contains($body, 'We couldn’t confirm your monthly price.'));
            test_assert_true(!str_contains($body, 'available payment options'));
            $pdo->exec("CREATE TABLE platform_public_settings(singleton INTEGER PRIMARY KEY,display_name TEXT);
                INSERT INTO platform_public_settings VALUES(1,'North & Field <Studio>')");
            [,,$branded] = $send('/billing/invoices/201');
            test_assert_true(str_contains($branded,'class="site-invoice-imprint">North &amp; Field &lt;Studio&gt;</div>'));
            test_assert_true(!str_contains($branded,'North & Field <Studio>'));
            $pdo->exec('DROP TABLE platform_public_settings');
            test_assert_true(!str_contains($body, 'Saved charges add up to'));
            foreach ([
                ['12.18','37.18 CAD','0.01 CAD less'],
                ['12.20','37.20 CAD','0.01 CAD more'],
                ['-2.15','22.85 CAD','14.34 CAD less'],
            ] as [$amount,$sum,$difference]) {
                $pdo->prepare('UPDATE invoice_items SET amount=? WHERE id=2')->execute([$amount]);
                [,,$changed]=$send('/billing/invoices/201');
                test_assert_true(str_contains($changed,'Saved charges add up to '.$sum.'.'));
                test_assert_true(str_contains($changed,$difference.' than the saved invoice total'));
                test_assert_true(str_contains($changed,'Invoice total</dt><dd>37.19 CAD'));
                test_assert_true(!str_contains($changed, 'available payment options'));
                test_assert_true(!str_contains($changed,'<form'));
            }
            $pdo->exec("UPDATE invoice_items SET amount='12.191' WHERE id=2");
            [,,$unavailable]=$send('/billing/invoices/201');
            test_assert_true(str_contains($unavailable,'Some saved amounts could not be compared.'));
            test_assert_true(str_contains($unavailable,'Could you send a complete breakdown of the invoice total?'));
            test_assert_true(!str_contains($unavailable, 'available payment options'));
            test_assert_true(!str_contains($unavailable,'Saved charges add up to'));
            $pdo->exec("UPDATE invoice_items SET amount='12.19' WHERE id=2");
            test_assert_true(!str_contains($body, 'Private invoice line'));
            test_assert_true(!str_contains($body, '<form'));
            foreach (['202','203','bad','9999'] as $id) {
                [$notFound,, $hidden] = $send('/billing/invoices/'.$id);
                test_assert_same(404, $notFound);
                test_assert_same('Invoice not found.', $hidden);
            }
            [,,$waived] = $send('/billing/invoices/204');
            test_assert_true(str_contains($waived, 'No payment was collected'));
            test_assert_true(str_contains($waived, 'No item breakdown is recorded'));
            [,,$bounded] = $send('/billing/invoices/205');
            test_assert_true(str_contains($bounded, 'more saved charges'));
            test_assert_true(!str_contains($bounded, 'Do not show a partial breakdown'));
            test_assert_same($snapshot, $pdo->query('SELECT * FROM invoice_items')->fetchAll(PDO::FETCH_ASSOC));
            [,,$renewed] = $send('/billing/invoices/206');
            test_assert_true(str_contains($renewed, 'Service after renewal'));
            test_assert_true(str_contains($renewed, 'Restoration is in progress'));
            test_assert_true(str_contains($renewed, 'href="/services/17"'));
            test_assert_true(str_contains($renewed, 'href="/dashboard?invoice_service=17#invoices"'));
            test_assert_true(!str_contains($renewed, '<form'));
            foreach (['201','205','207','208','209','210'] as $id) {
                [$validInvoice,,$without] = $send('/billing/invoices/'.$id);
                test_assert_same(200, $validInvoice);
                test_assert_true(!str_contains($without, 'Service after renewal'), 'Unbound invoice '.$id.' must not expose a service.');
                test_assert_true(!str_contains($without, 'invoice_service='), 'Unbound invoice '.$id.' must not link to a service filter.');
            }
            $pdo->exec("UPDATE orders SET status='pending';
                ALTER TABLE services ADD COLUMN service_type TEXT DEFAULT 'website_hosting';
                UPDATE subscriptions SET last_invoice_id=123 WHERE service_id=20");
            [,,$openRenewal] = $send('/billing/invoices/210');
            foreach (['Service on this invoice','Payment has not been recorded','href="/services/20"'] as $expected) {
                test_assert_true(str_contains($openRenewal,$expected));
            }
            test_assert_true(!str_contains($openRenewal,'<form'));
            test_assert_true(str_contains($openRenewal, 'datetime="2026-12-17"'));
            test_assert_true(str_contains($openRenewal, 'linked inboxes'));
            $pdo->exec("UPDATE orders SET status='overdue' WHERE id=109");
            [,,$lateRenewal] = $send('/billing/invoices/210');
            test_assert_true(str_contains($lateRenewal, 'Earliest suspension'));
            $pdo->exec("UPDATE orders SET paid_at='2026-12-09' WHERE id=109");
            [,,$inconsistent] = $send('/billing/invoices/210');
            test_assert_true(!str_contains($inconsistent, 'Service on this invoice'));
            test_assert_true(!str_contains($inconsistent, 'Earliest suspension'));
            test_assert_true(str_contains($inconsistent, 'Check with support before paying again.'));
            $pdo->exec("UPDATE orders SET paid_at=NULL,status='paid' WHERE id=109");
            [,,$orderPaid] = $send('/billing/invoices/210');
            test_assert_true(str_contains($orderPaid, 'Check with support before paying again.'));
            test_assert_true(!str_contains($orderPaid, 'available payment options'));
            $pdo->exec("UPDATE orders SET status='overdue' WHERE id=109");
            $pdo->exec("UPDATE orders SET paid_at=NULL WHERE id=109; UPDATE invoices SET status='unpaid' WHERE id=210");
            [,,$outOfStep] = $send('/billing/invoices/210');
            test_assert_true(!str_contains($outOfStep, 'Earliest suspension'));
            $pdo->exec("UPDATE orders SET status='pending' WHERE id=109; UPDATE invoices SET status='overdue' WHERE id=210");
            $pdo->exec("UPDATE services SET parent_hold_service_id=900,suspension_reason='PRIVATE_HOLD_NOTE' WHERE id=20");
            [,,$openHeld] = $send('/billing/invoices/210');
            test_assert_true(str_contains($openHeld, 'A service hold is recorded. Review the service’s current status before paying.'));
            test_assert_true(str_contains($openHeld, 'Payment has not been recorded'));
            test_assert_true(str_contains($openHeld, 'href="/dashboard?invoice_service=20#invoices"'));
            test_assert_true(!str_contains($openHeld, 'available payment options'));
            test_assert_true(!str_contains($openHeld, 'PRIVATE_HOLD_NOTE') && !str_contains($openHeld, 'services/900'));
            test_assert_true(!str_contains($openHeld, '<form'));
            test_assert_true(!str_contains($openHeld, 'Earliest suspension'));
            $pdo->exec('UPDATE services SET parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=20');
            $pdo->exec("UPDATE invoices SET status='unpaid' WHERE id IN (207,210);
                UPDATE services SET status='suspended' WHERE id=20");
            [,,$unpaidRenewal] = $send('/billing/invoices/210');
            test_assert_true(str_contains($unpaidRenewal,'Review the service’s current status before paying.'));
            test_assert_true(!str_contains($unpaidRenewal,'available payment options'));
            foreach (['201','207','208','209'] as $id) {
                [,,$unknown] = $send('/billing/invoices/'.$id);
                test_assert_true(!str_contains($unknown,'Service on this invoice'));
            }
            $pdo->exec('UPDATE subscriptions SET last_invoice_id=300 WHERE service_id=20');
            [,,$supersededOpen] = $send('/billing/invoices/210');
            test_assert_true(!str_contains($supersededOpen,'Service on this invoice'));
            $pdo->exec('UPDATE subscriptions SET last_invoice_id=123 WHERE service_id=20');
            $pdo->exec("INSERT INTO orders VALUES(110,1,'renewal','pending',NULL);
                INSERT INTO order_items VALUES(7,110,20);
                INSERT INTO invoices VALUES(211,1,110,'overdue','39.00','USD','2026-12-10',NULL)");
            [,,$ambiguousOpen] = $send('/billing/invoices/210');
            test_assert_true(!str_contains($ambiguousOpen,'Service on this invoice'));
            $pdo->exec("UPDATE services SET status='active' WHERE id=17");
            [,,$active] = $send('/billing/invoices/206');
            test_assert_true(str_contains($active, 'This is not a live availability check.'));
            foreach (["parent_hold_service_id=900", "suspension_reason='PRIVATE_HOLD_NOTE'", "status='on_hold'"] as $hold) {
                $pdo->exec("UPDATE services SET status='active',parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=17");
                $pdo->exec("UPDATE services SET $hold WHERE id=17");
                [,,$paidHeld] = $send('/billing/invoices/206');
                test_assert_true(str_contains($paidHeld, 'The invoice is paid, but a service hold is still recorded.'));
                test_assert_true(str_contains($paidHeld, 'href="/services/17"'));
                test_assert_true(!str_contains($paidHeld, 'active and up to date'));
                test_assert_true(!str_contains($paidHeld, 'PRIVATE_HOLD_NOTE') && !str_contains($paidHeld, 'services/900'));
                test_assert_true(!str_contains($paidHeld, '<form'));
            }
            $pdo->exec("UPDATE services SET status='suspended',parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=17");
            [,,$held] = $send('/billing/invoices/206');
            test_assert_true(str_contains($held, 'still has a suspension recorded'));
            $pdo->exec('UPDATE subscriptions SET last_invoice_id=123 WHERE service_id=17');
            [,,$superseded] = $send('/billing/invoices/206');
            test_assert_true(!str_contains($superseded, 'Service after renewal'));
            $pdo->exec("ALTER TABLE services ADD COLUMN parent_service_id INTEGER;
                UPDATE services SET service_type='email_service',status='queued',parent_service_id=19 WHERE id=17;
                UPDATE orders SET status='paid',paid_at='2026-12-02' WHERE id=104;
                INSERT INTO order_items VALUES(8,104,17)");
            [,,$initial]=$send('/billing/invoices/205');
            test_assert_true(str_contains($initial,'Service after first payment'));
            test_assert_true(str_contains($initial,'access is not confirmed yet'));
            test_assert_true(str_contains($initial,'href="/dashboard?invoice_service=17#invoices"'));
            test_assert_true(str_contains($initial,'href="/services/17"')&&!str_contains($initial,'<form'));
            foreach (["parent_hold_service_id=900", "suspension_reason='PRIVATE_HOLD_NOTE'", "status='on_hold'"] as $hold) {
                $pdo->exec("UPDATE services SET status='active',parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=17");
                $pdo->exec("UPDATE services SET $hold WHERE id=17");
                [,,$heldInitial]=$send('/billing/invoices/205');
                test_assert_true(str_contains($heldInitial, 'service access may be unavailable'), 'An initial paid invoice must reflect a saved hold.');
                test_assert_true(!str_contains($heldInitial, 'service is marked active'));
                test_assert_true(!str_contains($heldInitial, 'PRIVATE_HOLD_NOTE'));
                test_assert_true(str_contains($heldInitial, 'href="/services/17"'));
            }
            $pdo->exec("UPDATE services SET status='activation_failed',parent_hold_service_id=NULL,suspension_reason=NULL WHERE id=17");
            [,,$failedInitial]=$send('/billing/invoices/205');
            test_assert_true(str_contains($failedInitial, 'Payment is recorded. Setup needs attention.'));
            test_assert_true(!str_contains($failedInitial, '<form'));
            $pdo->exec("UPDATE services SET status='queued' WHERE id=17");
            $pdo->exec('UPDATE services SET parent_service_id=18 WHERE id=17');
            [,,$foreignParent]=$send('/billing/invoices/205');
            test_assert_true(!str_contains($foreignParent,'Service after first payment'));
            test_assert_true(!str_contains($foreignParent,'invoice_service='));
            $pdo->exec('UPDATE services SET parent_service_id=19 WHERE id=17');
            foreach ([["INSERT INTO order_items VALUES(9,104,20)","DELETE FROM order_items WHERE id=9"],
                ["UPDATE orders SET paid_at=NULL WHERE id=104","UPDATE orders SET paid_at='2026-12-02' WHERE id=104"],
                ["UPDATE invoices SET paid_at=NULL WHERE id=205","UPDATE invoices SET paid_at='2026-12-02' WHERE id=205"],
                ["INSERT INTO invoices VALUES(212,1,104,'paid','39.00','USD','2026-12-10','2026-12-02')",
                 "DELETE FROM invoices WHERE id=212"]] as [$invalidate,$reverse]) {
                $pdo->exec($invalidate);
                [$stillVisible,,$unknownService]=$send('/billing/invoices/205');
                test_assert_same(200,$stillVisible);
                test_assert_true(!str_contains($unknownService,'Service after first payment'));
                test_assert_true(!str_contains($unknownService,'invoice_service='));
                $pdo->exec($reverse);
            }
            $pdo->exec("UPDATE services SET status='active' WHERE id=17");
            [,,$activeInitial]=$send('/billing/invoices/205');
            test_assert_true(str_contains($activeInitial,'This is not a live availability check.'));
            $pdo->exec(<<<'SQL'
                ALTER TABLE orders ADD COLUMN currency TEXT DEFAULT 'USD';
                ALTER TABLE orders ADD COLUMN total_amount TEXT DEFAULT '39.00';
                ALTER TABLE order_items ADD COLUMN quantity INTEGER DEFAULT 1;
                ALTER TABLE order_items ADD COLUMN unit_amount TEXT DEFAULT '39.00';
                ALTER TABLE order_items ADD COLUMN total_amount TEXT DEFAULT '39.00';
                ALTER TABLE services ADD COLUMN purchased_mailbox_slots INTEGER;
                ALTER TABLE subscriptions ADD COLUMN billing_model TEXT;
                ALTER TABLE subscriptions ADD COLUMN current_amount TEXT;
                ALTER TABLE subscriptions ADD COLUMN billing_unit_amount TEXT;
                ALTER TABLE subscriptions ADD COLUMN billing_quantity INTEGER;
                ALTER TABLE subscriptions ADD COLUMN currency TEXT DEFAULT 'USD';
                ALTER TABLE subscriptions ADD COLUMN billing_interval TEXT DEFAULT 'month';
                ALTER TABLE subscriptions ADD COLUMN interval_count INTEGER DEFAULT 1;
                ALTER TABLE subscriptions ADD COLUMN activated_at TEXT DEFAULT '2026-11-20 15:00:00';
                ALTER TABLE subscriptions ADD COLUMN current_period_ends_at TEXT DEFAULT '2026-12-20 15:00:00';
                ALTER TABLE subscriptions ADD COLUMN next_invoice_at TEXT DEFAULT '2026-12-20 15:00:00';
                CREATE TABLE raw_hosting_invoice_coverage (id INTEGER PRIMARY KEY,subscription_id INTEGER,invoice_id INTEGER,
                    period_kind TEXT,starts_at_utc TEXT,ends_at_utc TEXT,amount_cents INTEGER,currency TEXT);
                CREATE TABLE service_events (service_id INTEGER,event_type TEXT);
                INSERT INTO service_events VALUES (20,'raw_hosting_prepaid');
                INSERT INTO raw_hosting_invoice_coverage VALUES
                    (1,4,210,'bridge','2026-12-20 15:00:00.000000','2027-01-01 00:00:00.000000',3900,'USD');
                UPDATE invoices SET status='paid' WHERE id=211;
                SQL);
            $coverageBefore = $pdo->query('SELECT * FROM raw_hosting_invoice_coverage')->fetchAll(PDO::FETCH_ASSOC);
            [$quotedStatus,$quotedHeaders,$quoted]=$send('/billing/invoices/210');
            test_assert_same(200,$quotedStatus);
            test_assert_same('private, no-store, max-age=0',$quotedHeaders['Cache-Control']);
            foreach (['Proposed hosting period','Prorated renewal','2026-12-20 15:00:00 UTC','2027-01-01 00:00:00 UTC',
                'not a record of payment','Unpaid'] as $expected) {
                test_assert_true(str_contains($quoted,$expected), $expected);
            }
            test_assert_true(!str_contains($quoted,'Paid hosting period')&&!str_contains($quoted,'<form'));
            test_assert_same($coverageBefore, $pdo->query('SELECT * FROM raw_hosting_invoice_coverage')->fetchAll(PDO::FETCH_ASSOC));
            foreach ([
                ["INSERT INTO payments VALUES(210)", "DELETE FROM payments WHERE invoice_id=210", 'payment row'],
                ["UPDATE invoices SET paid_at='2026-12-11 12:30:00' WHERE id=210",
                    "UPDATE invoices SET paid_at=NULL WHERE id=210", 'recorded payment date'],
            ] as [$conflict,$restore,$label]) {
                $pdo->exec($conflict);
                $savedPayments=$pdo->query('SELECT * FROM payments')->fetchAll(PDO::FETCH_ASSOC);
                foreach (['unpaid','overdue'] as $statusText) {
                    $change=$pdo->prepare('UPDATE invoices SET status=? WHERE id=210');
                    $change->execute([$statusText]);
                    [$status,$headers,$uncertain]=$send('/billing/invoices/210');
                    test_assert_same(200,$status);
                    test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
                    test_assert_true(str_contains($uncertain,'Check with support before paying again.'),$label);
                    test_assert_true(str_contains($uncertain,'39.00 USD'),$label);
                    foreach (['Payment has not been recorded','available payment options','Proposed hosting period',
                        'Paid hosting period','Service on this invoice','invoice_service=','12:30:00','<form'] as $notShown) {
                        test_assert_true(!str_contains($uncertain,$notShown),$notShown);
                    }
                }
                $pdo->exec($restore);
                $pdo->exec("UPDATE invoices SET status='unpaid' WHERE id=210");
                if ($label === 'payment row') {
                    test_assert_same([['invoice_id'=>210]],$savedPayments);
                }
            }
            $pdo->exec("INSERT INTO payments VALUES(210)");
            [,,$ordinary]=$send('/billing/invoices/201');
            test_assert_true(str_contains($ordinary,'available payment options'));
            test_assert_true(!str_contains($ordinary,'before paying again'));
            $pdo->exec("DELETE FROM payments WHERE invoice_id=210");

            foreach ([
                ["UPDATE raw_hosting_invoice_coverage SET amount_cents=3899", "UPDATE raw_hosting_invoice_coverage SET amount_cents=3900"],
                ["UPDATE raw_hosting_invoice_coverage SET ends_at_utc='2027-02-30 00:00:00'", "UPDATE raw_hosting_invoice_coverage SET ends_at_utc='2027-01-01 00:00:00.000000'"],
                ["UPDATE subscriptions SET next_invoice_at='2026-12-22 15:00:00' WHERE id=4", "UPDATE subscriptions SET next_invoice_at='2026-12-20 15:00:00' WHERE id=4"],
                ["UPDATE invoices SET status='overdue' WHERE id=211", "UPDATE invoices SET status='paid' WHERE id=211"],
                ["INSERT INTO payments VALUES(210)", "DELETE FROM payments WHERE invoice_id=210"],
                ["UPDATE raw_hosting_invoice_coverage SET subscription_id=2", "UPDATE raw_hosting_invoice_coverage SET subscription_id=4"],
            ] as [$invalidate,$reverse]) {
                $pdo->exec($invalidate);
                [$visible,,$withoutQuote]=$send('/billing/invoices/210');
                test_assert_same(200,$visible);
                test_assert_true(!str_contains($withoutQuote,'Proposed hosting period'));
                $pdo->exec($reverse);
            }
            $pdo->exec("UPDATE raw_hosting_invoice_coverage SET period_kind='monthly',ends_at_utc='2027-01-20 15:00:00'; UPDATE invoices SET status='overdue' WHERE id=210");
            [,,$monthly]=$send('/billing/invoices/210');
            test_assert_true(str_contains($monthly,'Monthly renewal') && str_contains($monthly,'Overdue'));
            $pdo->exec("UPDATE orders SET status='overdue' WHERE id=109");
            [,,$afterSweep] = $send('/billing/invoices/210');
            test_assert_true(str_contains($afterSweep, 'Monthly renewal') && str_contains($afterSweep, 'Open service #20'));
            $pdo->exec("UPDATE orders SET status='pending' WHERE id=109");

            $pdo->exec("ALTER TABLE invoices ADD COLUMN stripe_checkout_exposure INTEGER DEFAULT 0;
                CREATE TABLE invoice_stripe_checkout_attempts(invoice_id INTEGER PRIMARY KEY, customer_id INTEGER,
                    session_id TEXT, started_epoch INTEGER);
                UPDATE invoices SET stripe_checkout_exposure=1 WHERE id=210");
            $attempt = $pdo->prepare('INSERT INTO invoice_stripe_checkout_attempts VALUES (210, ?, ?, ?)');
            foreach ([
                [1, null, 1, true],
                [1, null, time() + 3600, true],
                [1, '', time(), true],
                [2, 'PRIVATE_OTHER_CUSTOMER', time(), true],
                [1, null, time(), false],
                [1, 'PRIVATE_ATTACHED_SESSION', time(), false],
            ] as [$owner, $session, $time, $review]) {
                $attempt->execute([$owner, $session, $time]);
                $saved = $pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetchAll(PDO::FETCH_ASSOC);
                [$status,,$detail] = $send('/billing/invoices/210');
                test_assert_same(200, $status);
                test_assert_same($review, str_contains($detail, 'couldn’t confirm an earlier checkout'));
                test_assert_same(!$review, str_contains($detail, 'Monthly renewal'));
                test_assert_true(!str_contains($detail, 'PRIVATE_') && !str_contains($detail, '<form'));
                test_assert_same($saved, $pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetchAll(PDO::FETCH_ASSOC));
                $pdo->exec('DELETE FROM invoice_stripe_checkout_attempts');
            }
            [,,$missing] = $send('/billing/invoices/210');
            test_assert_true(str_contains($missing, 'Please check the earlier checkout before I try again.'));
            test_assert_true(!str_contains($missing, 'available payment options'));
            test_assert_true(!str_contains($missing, 'Payment has not been recorded'));
            test_assert_true(!str_contains($send('/billing/invoices/201')[2], 'earlier checkout'));
            $pdo->exec('INSERT INTO payments VALUES(210)');
            [,,$recorded] = $send('/billing/invoices/210');
            test_assert_true(str_contains($recorded, 'payment information is already recorded'));
            test_assert_true(!str_contains($recorded, 'earlier checkout'));
            $pdo->exec('DELETE FROM payments WHERE invoice_id=210');
            $app->actor = ['id'=>8,'customer_id'=>2,'roles'=>['customer']];
            test_assert_same(404,$send('/billing/invoices/210')[0]);
            $app->actor = ['id'=>7,'customer_id'=>1,'roles'=>['customer']];
            $app->support = true;
            test_assert_same(403, $send('/billing/invoices/201')[0]);
            $app->support = false;
            $_SESSION['admin_customer_preview'] = true;
            test_assert_same(403, $send('/billing/invoices/201')[0]);
            $_SESSION = [];
            $app->actor = ['id'=>7,'customer_id'=>1,'roles'=>['member']];
            test_assert_same(403, $send('/billing/invoices/201')[0]);
            $app->actor = null;
            test_assert_same(302, $send('/billing/invoices/201')[0]);
        } finally {
            $_SESSION = $beforeSession;
        }
    },
];
