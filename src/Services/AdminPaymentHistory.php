<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use PDO;
use RuntimeException;

final class AdminPaymentHistory
{
    public function __construct(private readonly Application $app)
    {
    }

    /**
     * @return array{available:bool,rows:list<array{month:string,label:string,amount_cents:int,payment_count:int}>}|null
     */
    public function recent(): ?array
    {
        if ((new PlatformSuperAdmin($this->app))->currentAccess() === null) {
            return null;
        }

        try {
            $pdo = $this->app->db()->pdo();
            // Settlement writes paid_at using the database clock. Interpret it as a
            // calendar label, without assigning it a time zone or converting it.
            $clock = $pdo->query('SELECT CURRENT_TIMESTAMP');
            if (!$clock instanceof \PDOStatement) {
                throw new RuntimeException('Billing calendar is unavailable.');
            }
            $now = $clock->fetchColumn();
            if (!is_string($now) || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/D', $now)) {
                throw new RuntimeException('Billing calendar is unavailable.');
            }
            $first = new DateTimeImmutable(substr($now, 0, 7) . '-01', new \DateTimeZone('UTC'));
            $occurred = $pdo->prepare("SELECT SUBSTR(p.paid_at, 1, 7) AS paid_month,
                    COUNT(*) AS payment_count, SUM(ROUND(p.amount * 100, 0)) AS amount_cents
                FROM payments p
                INNER JOIN invoices i ON i.id = p.invoice_id
                WHERE p.paid_at >= :first_paid_at AND p.paid_at <= :last_paid_at
                    AND p.gateway = 'stripe' AND p.amount > 0 AND UPPER(i.currency) = 'USD'
                    AND i.status = 'paid' AND i.paid_at IS NOT NULL AND p.amount = i.total_amount
                    AND (SELECT COUNT(*) FROM payments evidence WHERE evidence.invoice_id = i.id) = 1
                    AND SUBSTR(p.reference, 1, 8) = 'cs_live_' AND LENGTH(p.reference) > 8
                    AND EXISTS (SELECT 1 FROM audit_logs a
                        WHERE a.entity_id = i.id AND a.entity_type = 'invoice' AND a.action = 'billing.invoice_paid')
                GROUP BY SUBSTR(p.paid_at, 1, 7)");
            $occurred->execute(['first_paid_at' => $first->modify('-5 months')->format('Y-m-d H:i:s'), 'last_paid_at' => $now]);
            $ledger = [];
            foreach ($occurred->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $rawCents = $row['amount_cents'];
                // MariaDB returns an exact decimal sum, SQLite fixture returns an integer-valued float.
                if (is_float($rawCents) && ($rawCents < 1 || $rawCents > 9007199254740991 || floor($rawCents) !== $rawCents)) {
                    throw new RuntimeException('Billing aggregate is invalid.');
                }
                $cents = filter_var($rawCents, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $count = filter_var($row['payment_count'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($cents === false || $count === false) {
                    throw new RuntimeException('Billing aggregate is invalid.');
                }
                $ledger[$row['paid_month']] = [$cents, $count];
            }
            $rows = [];
            for ($i = 0; $i < 6; $i++) {
                $month = $first->modify('-' . $i . ' months');
                [$cents, $count] = $ledger[$month->format('Y-m')] ?? [0, 0];
                $rows[] = [
                    'month' => $month->format('Y-m'), 'label' => $month->format('M Y'),
                    'amount_cents' => $cents, 'payment_count' => $count,
                ];
            }
            return ['available' => true, 'rows' => $rows];
        } catch (RuntimeException) {
            // A missing ledger or read failure must not imply zero payments or break the dashboard.
            return ['available' => false, 'rows' => []];
        }
    }
}
