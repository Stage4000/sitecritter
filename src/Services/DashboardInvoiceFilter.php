<?php
declare(strict_types=1);
namespace App\Services;

final class DashboardInvoiceFilter
{
    public const OPTIONS = [''=>'All invoices', 'needs_payment'=>'Needs payment', 'paid'=>'Paid', 'waived'=>'Payment waived'];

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
