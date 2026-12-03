<?php
declare(strict_types=1);
namespace App\Services;

final class DashboardInvoiceFilter
{
    public const OPTIONS = [''=>'All invoices', 'needs_payment'=>'Needs payment', 'paid'=>'Paid', 'waived'=>'Payment waived'];

    /** @param array<mixed> $invoices
     * @return array{rows:array<mixed>,type:string,search:string,notice:string}
     */
    public static function apply(array $invoices, mixed $input, mixed $searchInput = null): array
    {
        $valid = $input === null || (is_string($input) && array_key_exists($input, self::OPTIONS));
        $type = $valid && is_string($input) ? $input : '';
        $rows = $type === '' ? $invoices : array_values(array_filter($invoices, static function (mixed $invoice) use ($type): bool {
            $status = is_array($invoice) ? ($invoice['status'] ?? null) : null;
            return $type === 'needs_payment' ? in_array($status, ['unpaid', 'overdue'], true) : $status === $type;
        }));
        $search = DashboardServiceSearch::query($searchInput);
        $notices = [];
        if (!$valid) {
            $notices[] = 'Choose an invoice status from the list. '
                . ($search === '' ? 'Showing all invoices.' : 'No status filter was applied.');
        }
        if ($searchInput !== null && $searchInput !== '' && $search === ''
            && (!is_string($searchInput) || trim($searchInput) !== '')) {
            $notices[] = 'Enter a valid invoice number or billed service name. No search was applied.';
        }
        if ($search !== '') {
            $rows = array_values(array_filter($rows, static fn (mixed $row): bool =>
                is_array($row) && self::matches($row, $search)));
        }
        return ['rows'=>$rows, 'type'=>$type, 'search'=>$search, 'notice'=>implode(' ', $notices)];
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
