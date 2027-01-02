<?php

declare(strict_types=1);

use App\Services\MailboxSeatReservation;

return [
    'legacy mailbox allocation checks the current plan and all saved seats inside the owned service transaction' => static function (): void {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("CREATE TABLE plans(id INTEGER PRIMARY KEY,email_accounts INTEGER,billing_model TEXT,billing_unit_amount TEXT);
            CREATE TABLE subscriptions(service_id INTEGER UNIQUE, customer_id INTEGER, billing_model TEXT,
                billing_unit_amount TEXT, billing_quantity INTEGER, billing_interval TEXT, interval_count INTEGER,
                current_amount TEXT, currency TEXT);
            CREATE TABLE services(id INTEGER PRIMARY KEY,customer_id INTEGER,service_type TEXT,status TEXT,
                plan_id INTEGER,purchased_mailbox_slots INTEGER);
            CREATE TABLE mailboxes(id INTEGER PRIMARY KEY,service_id INTEGER,status TEXT);
            INSERT INTO plans(id,email_accounts) VALUES(1,2);
            INSERT INTO services VALUES(21,7,'email_service','active',1,NULL),(22,8,'email_service','active',1,NULL);
            INSERT INTO mailboxes VALUES(81,21,'suspended'),(82,22,'active');");
        test_assert_throws(static fn () => MailboxSeatReservation::requireAvailable($pdo,7,21), RuntimeException::class,'transactional');
        $pdo->beginTransaction();
        try {
            test_assert_same(false, MailboxSeatReservation::requireAvailable($pdo,7,21));
            test_assert_throws(static fn () => MailboxSeatReservation::requireAvailable($pdo,8,21), RuntimeException::class,'active');
            $pdo->exec("UPDATE plans SET billing_model='email_per_inbox_month',billing_unit_amount='1.00'");
            test_assert_throws(static fn () => MailboxSeatReservation::requireAvailable($pdo,7,21), RuntimeException::class,'inbox count');
            $pdo->exec('UPDATE plans SET billing_model=NULL,billing_unit_amount=NULL,email_accounts=1 WHERE id=1');
            test_assert_throws(static fn () => MailboxSeatReservation::requireAvailable($pdo,7,21), RuntimeException::class,'mailbox limit');
            $pdo->exec('UPDATE plans SET email_accounts=2 WHERE id=1');
            $pdo->exec("UPDATE services SET status='suspended' WHERE id=21");
            test_assert_throws(static fn () => MailboxSeatReservation::requireAvailable($pdo,7,21), RuntimeException::class,'active');
            $pdo->exec("UPDATE services SET status='active',purchased_mailbox_slots=5 WHERE id=21");
            test_assert_throws(static fn () => MailboxSeatReservation::requireAvailable($pdo,7,21), RuntimeException::class,'transactional row locks');
            MailboxSeatReservation::requireAvailable($pdo,8,22);
        } finally {
            $pdo->rollBack();
        }
    },
];
