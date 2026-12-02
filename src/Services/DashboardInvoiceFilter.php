<?php
declare(strict_types=1);
namespace App\Services;

final class DashboardInvoiceFilter
{
    public const OPTIONS = [''=>'All invoices', 'needs_payment'=>'Needs payment', 'paid'=>'Paid', 'waived'=>'Payment waived'];

    /** @param array<mixed> $invoices
     * @return array{rows:array<mixed>,type:string,notice:string}
     */
    public static function apply(array $invoices, mixed $input): array
    {
        $valid = $input === null || (is_string($input) && array_key_exists($input, self::OPTIONS));
        $type = $valid && is_string($input) ? $input : '';
        $rows = $type === '' ? $invoices : array_values(array_filter($invoices, static function (mixed $invoice) use ($type): bool {
            $status = is_array($invoice) ? ($invoice['status'] ?? null) : null;
            return $type === 'needs_payment' ? in_array($status, ['unpaid', 'overdue'], true) : $status === $type;
        }));
        return ['rows'=>$rows, 'type'=>$type, 'notice'=>$valid ? '' : 'Choose an invoice status from the list. Showing all invoices.'];
    }
}
