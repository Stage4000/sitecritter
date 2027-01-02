<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Durable fence for one payable provider session per invoice.
 *
 * @psalm-api Entry point for the authorized checkout route.
 */
final class StripeCheckoutAttempt
{
    // Stay inside Stripe's minimum 24-hour retention. An unresolved older
    // request needs reconciliation, not a second provider charge opportunity.
    public const SAFE_RETRY_SECONDS = 23 * 3600;

    /**
     * @param array<string,mixed> $validated Invoice and order used for the provider amount, before locking.
     * @return array{key:string,started:int,session:?string}
     */
    public static function reserve(PDO $pdo, int $invoice, int $customer, string $fingerprint, int $now,
        array $validated, ?string $verifiedExpired = null): array
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($pdo->inTransaction() || (!$mysql && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite') || !$pdo->beginTransaction()) {
            throw new RuntimeException('Checkout requires a committed invoice reservation.');
        }
        try {
            if (!$mysql) {
                $reserve = $pdo->prepare('UPDATE invoices SET id=id WHERE id=? AND customer_id=?');
                $reserve->execute([$invoice,$customer]);
            }
            $locked = $pdo->prepare('SELECT order_id,status,paid_at,stripe_checkout_exposure,total_amount,currency FROM invoices WHERE id=? AND customer_id=?'
                . ($mysql ? ' FOR UPDATE' : ''));
            $locked->execute([$invoice,$customer]);
            $row = $locked->fetchAll(PDO::FETCH_ASSOC)[0] ?? null;
            if ($row === null || !in_array($row['status'] ?? null,['unpaid','overdue'],true)) {
                throw new RuntimeException('Invoice is not awaiting payment.');
            }
            // Settlement locks invoice then order. An order can have the only
            // paid marker, including when a previously exposed session is reopened.
            $order = $pdo->prepare('SELECT CASE WHEN ' . InvoicePaymentEvidence::ORDER_PAID_SQL . '
                THEN 1 ELSE 0 END AS payment_recorded, o.total_amount, o.currency FROM orders o WHERE o.id=? AND o.customer_id=?'
                . ($mysql ? ' FOR UPDATE' : ''));
            $order->execute([$row['order_id'], $customer]);
            $savedOrder = $order->fetch(PDO::FETCH_ASSOC);
            if ($savedOrder === false) {
                throw new RuntimeException('Invoice not found.');
            }
            $orderPaid = match ($savedOrder['payment_recorded']) {
                0, '0' => false,
                1, '1' => true,
                default => throw new RuntimeException('Invoice not found.'),
            };
            // Read payments after the locks. A consistent-read subquery in the
            // locking statement could see a snapshot taken while waiting.
            $payment = $pdo->prepare('SELECT EXISTS(SELECT 1 FROM payments WHERE invoice_id=?)');
            $payment->execute([$invoice]);
            if ($orderPaid || InvoicePaymentEvidence::needsReview($row['status'], $row['paid_at'], $payment->fetchColumn())) {
                throw new RuntimeException('Payment information is already recorded. Check with support before paying again.');
            }
            // Balanced lines alone cannot confirm the earlier amount if the invoice
            // and its order were both edited while this request waited for the lock.
            if ($row['order_id'] !== $validated['order_id']
                || $row['total_amount'] !== $validated['total_amount'] || $row['currency'] !== $validated['currency']
                || $savedOrder['total_amount'] !== $validated['order_total_amount']
                || $savedOrder['currency'] !== $validated['order_currency']) {
                throw new RuntimeException('Invoice terms changed. Review the saved invoice before paying.');
            }
            InvoiceChargeReview::assertPayable($pdo, $invoice, (string) $row['total_amount']);
            $current = self::find($pdo,$invoice,$customer,$fingerprint);
            if ($current === null) {
                if (in_array($row['stripe_checkout_exposure'] ?? null,[1,'1',true],true)) {
                    throw new RuntimeException('An earlier checkout must be reconciled before another can be opened.');
                }
                $current = ['key'=>bin2hex(random_bytes(16)),'started'=>$now,'session'=>null];
                $insert = $pdo->prepare('INSERT INTO invoice_stripe_checkout_attempts
                    (invoice_id,customer_id,attempt_key,fingerprint,started_epoch) VALUES (?,?,?,?,?)');
                $insert->execute([$invoice,$customer,$current['key'],$fingerprint,$now]);
            } elseif ($verifiedExpired !== null && $current['session'] === $verifiedExpired) {
                $current = ['key'=>bin2hex(random_bytes(16)),'started'=>$now,'session'=>null];
                $rotate = $pdo->prepare('UPDATE invoice_stripe_checkout_attempts
                    SET attempt_key=?,started_epoch=?,session_id=NULL WHERE invoice_id=? AND customer_id=?');
                $rotate->execute([$current['key'],$now,$invoice,$customer]);
            }
            $expose = $pdo->prepare('UPDATE invoices SET stripe_checkout_exposure=1 WHERE id=? AND customer_id=?');
            $expose->execute([$invoice,$customer]);
            if (!$pdo->commit()) {
                throw new RuntimeException('Checkout reservation could not be confirmed.');
            }
            return $current;
        } catch (Throwable $error) {
            self::rollBackIfOpen($pdo);
            throw $error;
        }
    }

    public static function attach(PDO $pdo, int $invoice, int $customer, string $fingerprint, string $key, string $session): bool
    {
        // Compare the complete saved attempt before writing, not just on
        // the reconciliation read after the provider response is attached.
        $update = $pdo->prepare('UPDATE invoice_stripe_checkout_attempts SET session_id=?
            WHERE invoice_id=? AND customer_id=? AND attempt_key=? AND fingerprint=? AND session_id IS NULL');
        $update->execute([$session,$invoice,$customer,$key,$fingerprint]);
        $current = self::find($pdo,$invoice,$customer,$fingerprint);
        if ($current === null || $current['key'] !== $key || $current['session'] !== $session) {
            throw new RuntimeException('Checkout could not be reconciled with its saved attempt.');
        }
        return $update->rowCount() === 1;
    }

    /** @return array{key:string,started:int,session:?string}|null */
    private static function find(PDO $pdo, int $invoice, int $customer, string $fingerprint): ?array
    {
        $q = $pdo->prepare('SELECT attempt_key,fingerprint,started_epoch,session_id
            FROM invoice_stripe_checkout_attempts WHERE invoice_id=? AND customer_id=?');
        $q->execute([$invoice,$customer]);
        $row = $q->fetchAll(PDO::FETCH_ASSOC)[0] ?? null;
        if ($row === null) { return null; }
        $started = CustomerSupportGrants::id($row['started_epoch'] ?? null);
        if (!is_string($row['fingerprint'] ?? null) || !hash_equals($fingerprint,$row['fingerprint'])
            || !is_string($row['attempt_key'] ?? null) || preg_match('/\A[a-f0-9]{32}\z/D',$row['attempt_key']) !== 1
            || $started === null || (($row['session_id'] ?? null) !== null && !is_string($row['session_id']))) {
            throw new RuntimeException('The saved checkout attempt must be reconciled before retrying.');
        }
        return ['key'=>$row['attempt_key'],'started'=>$started,'session'=>$row['session_id'] ?? null];
    }

    private static function rollBackIfOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}
