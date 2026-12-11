<?php

declare(strict_types=1);

use App\Services\StripeCheckoutAttempt;

function assertCheckoutAttachFollowsExactFingerprint(PDO $pdo): void
{
    $fingerprint = str_repeat('a', 64);
    $key = str_repeat('b', 32);
    $nextKey = str_repeat('d', 32);
    $statement = $pdo->prepare('INSERT INTO invoice_stripe_checkout_attempts
        (invoice_id, customer_id, attempt_key, fingerprint, started_epoch) VALUES (1, 4, ?, ?, 1)');
    $statement->execute([$key, $fingerprint]);

    $snapshot = static fn (): array => $pdo->query('SELECT * FROM invoice_stripe_checkout_attempts')->fetchAll(PDO::FETCH_ASSOC);
    $before = $snapshot();
    foreach ([[4, $key, str_repeat('c', 64)], [4, $key, strtoupper($fingerprint)], [4, $nextKey, $fingerprint], [7, $key, $fingerprint]]
        as [$customer, $attempt, $request]) {
        test_assert_throws(static fn () => StripeCheckoutAttempt::attach($pdo, 1, $customer, $request, $attempt, 'cs_test_unrelated'),
            RuntimeException::class, 'reconciled');
        test_assert_same($before, $snapshot(), 'Rejected provider response cannot mutate the attempt.');
    }

    test_assert_same(true, StripeCheckoutAttempt::attach($pdo, 1, 4, $fingerprint, $key, 'cs_test_exact'));
    test_assert_same(false, StripeCheckoutAttempt::attach($pdo, 1, 4, $fingerprint, $key, 'cs_test_exact'));
    test_assert_throws(static fn () => StripeCheckoutAttempt::attach($pdo, 1, 4, $fingerprint, $key, 'cs_test_other'),
        RuntimeException::class, 'reconciled');
    test_assert_same('cs_test_exact', $snapshot()[0]['session_id']);
}

return [
    'Checkout attaches only an exact saved fingerprint and does not poison a later valid retry' => static function (): void {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE invoice_stripe_checkout_attempts (
            invoice_id INTEGER PRIMARY KEY, customer_id INTEGER NOT NULL, attempt_key TEXT NOT NULL UNIQUE,
            fingerprint TEXT NOT NULL, started_epoch INTEGER NOT NULL, session_id TEXT NULL UNIQUE
        )');
        assertCheckoutAttachFollowsExactFingerprint($pdo);
    },
];
