<?php
declare(strict_types=1);
namespace App\Services;

final class DashboardInvoiceFilter
{
    public const OPTIONS = [''=>'All invoices', 'needs_payment'=>'Needs payment', 'paid'=>'Paid', 'waived'=>'Payment waived'];

    /**
     * Summarize the full authorized list once. A history filter must not hide
     * a newer, open invoice from its subscription or the account reminder.
     *
     * @psalm-api Used by the customer dashboard.
     * @param array<mixed> $invoices
     * @param array<mixed> $checkoutReview
     * @return array{count:int,review:int,byService:array<int,int>}
     */
    public static function openSummary(array $invoices, array $checkoutReview): array
    {
        $count = $review = 0;
        $byService = [];
        foreach ($invoices as $invoice) {
            if (!is_array($invoice) || !in_array($invoice['status'] ?? null, ['unpaid', 'overdue'], true)) {
                continue;
            }
            ++$count;
            if (self::requiresReview($invoice, $checkoutReview)) {
                ++$review;
            }
            // Use only the existing unambiguous customer and order join.
            $service = CustomerSupportGrants::id($invoice['billed_service_id'] ?? null);
            if ($service !== null) {
                $byService[$service] = ($byService[$service] ?? 0) + 1;
            }
        }
        return compact('count', 'review', 'byService');
    }

    /**
     * @param array<mixed> $invoice
     * @param array<mixed> $checkoutReview
     */
    public static function requiresReview(array $invoice, array $checkoutReview): bool
    {
        $id = CustomerSupportGrants::id($invoice['id'] ?? null);
        return ($id !== null && !empty($checkoutReview[$id])) || InvoicePaymentEvidence::needsReview(
            $invoice['status'] ?? null, $invoice['paid_at'] ?? null, $invoice['saved_payment'] ?? null
        );
    }

    /** @param array<mixed> $invoices
     * @return array{rows:array<mixed>,type:string,search:string,dueFrom:string,dueThrough:string,service:string,notice:string}
     */
    public static function apply(array $invoices, mixed $input, mixed $searchInput = null, mixed $fromInput = null, mixed $throughInput = null, mixed $serviceInput = null): array
    {
        $valid = $input === null || (is_string($input) && array_key_exists($input, self::OPTIONS));
        $type = $valid && is_string($input) ? $input : '';
        $rows = $type === '' ? $invoices : array_values(array_filter($invoices, static function (mixed $invoice) use ($type): bool {
            $status = is_array($invoice) ? ($invoice['status'] ?? null) : null;
            return $type === 'needs_payment' ? in_array($status, ['unpaid', 'overdue'], true) : $status === $type;
        }));
        $search = DashboardServiceSearch::query($searchInput);
        $notices = [];
        $service = self::serviceId($serviceInput);
        if ($service === null) {
            $service = '';
            $notices[] = 'Choose a valid service to filter invoices. No service filter was applied.';
        }
        if ($service !== '') {
            $rows = array_values(array_filter($rows, static fn (mixed $row): bool =>
                is_array($row) && self::serviceId($row['billed_service_id'] ?? null) === $service));
        }
        $dueFrom = self::date($fromInput);
        $dueThrough = self::date($throughInput);
        if ($dueFrom === null || $dueThrough === null || ($dueThrough !== '' && $dueFrom > $dueThrough)) {
            $dueFrom = $dueThrough = '';
            $notices[] = 'Enter valid due dates, with the starting date on or before the ending date. No due-date filter was applied.';
        }
        if (!$valid) {
            $notices[] = 'Choose an invoice status from the list. '
                . ($search === '' && $dueFrom === '' && $dueThrough === '' && $service === '' ? 'Showing all invoices.' : 'No status filter was applied.');
        }
        if ($searchInput !== null && $searchInput !== '' && $search === ''
            && (!is_string($searchInput) || trim($searchInput) !== '')) {
            $notices[] = 'Enter a valid invoice number or billed service name. No search was applied.';
        }
        if ($search !== '') {
            $rows = array_values(array_filter($rows, static fn (mixed $row): bool =>
                is_array($row) && self::matches($row, $search)));
        }
        if ($dueFrom !== '' || $dueThrough !== '') {
            $rows = array_values(array_filter($rows, static function (mixed $row) use ($dueFrom, $dueThrough): bool {
                $saved = is_array($row) ? ($row['due_at'] ?? null) : null;
                if (!is_string($saved) || (strlen($saved) > 10 && !in_array($saved[10], [' ', 'T'], true))) {
                    return false;
                }
                $date = self::date(substr($saved, 0, 10));
                return $date !== null && $date !== ''
                    && ($dueFrom === '' || $date >= $dueFrom) && ($dueThrough === '' || $date <= $dueThrough);
            }));
        }
        return ['rows'=>$rows, 'type'=>$type, 'search'=>$search, 'dueFrom'=>$dueFrom, 'dueThrough'=>$dueThrough,
            'service'=>$service, 'notice'=>implode(' ', $notices)];
    }

    /**
     * Page only the already authorized and filtered history. A valid checkout
     * return can locate its saved invoice, never confirm a payment.
     *
     * @psalm-api Called by the customer dashboard view.
     * @template T of array<mixed>
     * @param list<T> $history
     * @return array{rows:list<T>,page:int,pages:int,first:int,last:int,total:int}
     */
    public static function historyPage(array $history, mixed $requested, mixed $returnedInvoice = null): array
    {
        $size = 10;
        $total = count($history);
        $pages = max(1, intdiv($total + $size - 1, $size));
        $page = is_string($requested) && preg_match('/\A[1-9][0-9]{0,8}\z/D', $requested) === 1
            ? min($pages, (int) $requested) : 1;
        if ($requested === null && is_string($returnedInvoice) && $returnedInvoice !== ''
            && self::serviceId($returnedInvoice) === $returnedInvoice) {
            foreach ($history as $index => $invoice) {
                if (self::serviceId($invoice['id'] ?? null) === $returnedInvoice) {
                    $page = intdiv($index, $size) + 1;
                    break;
                }
            }
        }
        $offset = ($page - 1) * $size;
        $rows = array_slice($history, $offset, $size);
        return ['rows'=>$rows,'page'=>$page,'pages'=>$pages,
            'first'=>$total === 0 ? 0 : $offset + 1,'last'=>$offset + count($rows),'total'=>$total];
    }

    /** @psalm-api Called by the customer dashboard view.
     * @param array<mixed> $rows Already filtered and tenant-authorized invoice records.
     * @return list<string>|null Null means a saved amount was unusable; never show a partial total.
     */
    public static function amountsDue(array $rows): ?array
    {
        $totals = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !in_array($row['status'] ?? null, ['unpaid', 'overdue'], true)) {
                continue;
            }
            $saved = self::storedAmount($row['total_amount'] ?? null, $row['currency'] ?? null);
            if ($saved === null) {
                return null;
            }
            [$cents, $code] = $saved;
            $previous = $totals[$code] ?? 0;
            if ($cents > PHP_INT_MAX - $previous) {
                return null;
            }
            $totals[$code] = $previous + $cents;
        }
        ksort($totals);
        $labels = [];
        foreach ($totals as $code => $cents) {
            $labels[] = self::displayAmount($cents, $code);
        }
        return $labels;
    }

    /** @psalm-api Called by the customer dashboard view. */
    public static function invoiceAmount(mixed $amount, mixed $currency): ?string
    {
        $saved = self::storedAmount($amount, $currency);
        return $saved === null ? null : self::displayAmount($saved[0], $saved[1]);
    }

    /** @return array{int,string}|null */
    private static function storedAmount(mixed $amount, mixed $currency): ?array
    {
        if ((!is_string($amount) && !is_int($amount) && !is_float($amount)) || !is_string($currency)
            || preg_match('/\A[a-zA-Z]{3}\z/D', $currency) !== 1
            || preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/D', (string) $amount, $parts) !== 1) {
            return null;
        }
        // The saved invoice column is DECIMAL(10,2); add integer hundredths, never floating-point values.
        return [(int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0'), strtoupper($currency)];
    }

    private static function displayAmount(int $cents, string $code): string
    {
        return sprintf('%d.%02d %s', intdiv($cents, 100), $cents % 100, $code);
    }

    /** @param array<mixed> $rows Already filtered and tenant-authorized invoice records. */
    public static function downloadCsv(array $rows): string
    {
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new \RuntimeException('Invoice export is unavailable.');
        }
        try {
            /** @param list<string> $cells */
            $write = static function (array $cells) use ($stream): void {
                if (fputcsv($stream, $cells, ',', '"', '', "\r\n") === false) {
                    throw new \RuntimeException('Invoice export is unavailable.');
                }
            };
            $write(['Invoice','Service','Charge type','Status','Total','Currency','Due','Paid']);
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    throw new \RuntimeException('Invoice export is unavailable.');
                }
                $write(array_map(self::csvCell(...), [$row['id'] ?? null, $row['billed_service_name'] ?? null,
                    $row['order_type'] ?? null, $row['status'] ?? null, $row['total_amount'] ?? null,
                    $row['currency'] ?? null, $row['due_at'] ?? null, $row['paid_at'] ?? null]));
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new \RuntimeException('Invoice export is unavailable.');
            }
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    private static function csvCell(mixed $value): string
    {
        if ($value === null) { return ''; }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new \RuntimeException('Invoice export is unavailable.');
        }
        $text = (string) $value;
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new \RuntimeException('Invoice export is unavailable.');
        }
        return preg_match('/\A(?:[\p{Z}\p{Cc}\p{Cf}]*[=+\-@]|[\t\r\n])/u', $text) === 1
            ? "'" . $text : $text;
    }

    private static function serviceId(mixed $input): ?string
    {
        if ($input === null || $input === '') { return ''; }
        if (!is_int($input) && !is_string($input)) { return null; }
        $value = (string) $input;
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1 ? $value : null;
    }

    private static function date(mixed $input): ?string
    {
        if ($input === null || $input === '') { return ''; }
        if (!is_string($input) || preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/D', $input) !== 1) { return null; }
        return checkdate((int)substr($input, 5, 2), (int)substr($input, 8, 2), (int)substr($input, 0, 4)) ? $input : null;
    }

    /** @param array<mixed> $invoice */
    private static function matches(array $invoice, string $search): bool
    {
        if (preg_match('/\A#?([0-9]+)\z/', $search, $number) === 1) {
            $id = $invoice['id'] ?? null;
            return (is_int($id) || is_string($id)) && (string) $id === ltrim($number[1], '0');
        }

        $service = $invoice['billed_service_name'] ?? null;
        return is_string($service) && preg_match('~' . preg_quote($search, '~') . '~iu', $service) === 1;
    }
}
