<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\PlatformSuperAdmin;
use App\Services\RawHostingCoverageSummary;
use PDO;
use Throwable;

final class CustomerInvoiceDetailsController
{
    private const HEADERS = [
        'Cache-Control'=>'private, no-store, max-age=0',
        'Referrer-Policy'=>'no-referrer',
        'X-Robots-Tag'=>'noindex, nofollow',
        'X-Content-Type-Options'=>'nosniff',
    ];
    private const ITEM_LIMIT = 100;

    public function __construct(private readonly Application $app) {}

    /** Registered customer route.
     * @psalm-api
     */
    public function details(Request $request): Response
    {
        $auth = $this->app->auth();
        $actor = $auth->refreshUser();
        if ($actor === null) {
            return $this->app->redirect('/login')->withHeaders(self::HEADERS);
        }
        if ($auth->inCustomerSupport() || !PlatformSuperAdmin::isDirectSession() || $auth->hasRole('admin') || !$auth->hasRole('customer')) {
            return new Response('Invoice details require a direct customer session.', 403, self::HEADERS);
        }
        $customer = CustomerSupportGrants::id($actor['customer_id'] ?? null);
        $invoice = CustomerSupportGrants::id($request->route('id'));
        if ($customer === null || $invoice === null) {
            return new Response('Invoice not found.', 404, self::HEADERS);
        }
        try {
            // Keep ownership, invoice metadata, and recorded invoice lines in one
            // statement. Do not infer charges from current plans or service names.
            $query = $this->app->db()->pdo()->prepare('SELECT i.status, i.total_amount, i.currency, i.due_at, i.paid_at, o.order_type,
                    item.id AS item_id, item.description, item.amount
                FROM invoices i
                INNER JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id
                LEFT JOIN invoice_items item ON item.invoice_id = i.id
                WHERE i.id = :invoice AND i.customer_id = :customer
                ORDER BY item.id ASC LIMIT ' . (self::ITEM_LIMIT + 1));
            $query->bindValue('invoice', $invoice, PDO::PARAM_INT);
            $query->bindValue('customer', $customer, PDO::PARAM_INT);
            $query->execute();
            /** @var list<array{status:string,total_amount:string|int|float,currency:string,due_at:string,paid_at:?string,order_type:string,item_id:int|string|null,description:?string,amount:string|int|float|null}> $records */
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
            if ($records === []) {
                return new Response('Invoice not found.', 404, self::HEADERS);
            }
            $limited = count($records) > self::ITEM_LIMIT;
            $lines = [];
            if (!$limited) {
                foreach ($records as $record) {
                    if ($record['item_id'] === null) {
                        continue;
                    }
                    $lines[] = ['description'=>$record['description'] ?? '', 'amount'=>(string) $record['amount']];
                }
            }
            $header = $records[0];
            return $this->app->render('customer/invoice-details', [
                'hostingCoverage'=>$header['status'] === 'paid'
                    ? RawHostingCoverageSummary::forInvoice($this->app->db()->pdo(), $customer, $invoice) : null,
                'invoiceNumber'=>$invoice,
                'invoiceStatus'=>$header['status'],
                'invoiceTotal'=>(string) $header['total_amount'],
                'currency'=>$header['currency'],
                'dueAt'=>$header['due_at'],
                'paidAt'=>$header['paid_at'] ?? '',
                'lines'=>$lines,
                'linesLimited'=>$limited,
                'recordedDifference'=>self::recordedDifference((string) $header['total_amount'], $lines),
                'renewalService'=>$header['status'] === 'paid' && $header['order_type'] === 'renewal'
                    ? $this->paidRenewalService($invoice, $customer) : null,
            ])->withHeaders(self::HEADERS);
        } catch (Throwable) {
            return new Response('Invoice details are temporarily unavailable. Return to the dashboard and try again.', 503, self::HEADERS);
        }
    }

    /**
     * Compare only the exact saved decimal values. A difference is not a tax,
     * discount or new amount due: the recorded invoice total remains authoritative.
     *
     * @param list<array{description:string,amount:string}> $lines
     * @return array{state:'different',sum:string,difference:string,direction:'less'|'more'}|array{state:'unavailable'}|null
     */
    private static function recordedDifference(string $total, array $lines): ?array
    {
        if ($lines === []) { return null; }
        $recorded = self::minorUnits($total);
        if ($recorded === null) { return ['state'=>'unavailable']; }
        $sum = 0;
        foreach ($lines as $line) {
            $amount = self::minorUnits($line['amount']);
            if ($amount === null) { return ['state'=>'unavailable']; }
            $sum += $amount;
        }
        if ($sum === $recorded) { return null; }
        return ['state'=>'different','sum'=>self::decimal($sum),'difference'=>self::decimal(abs($sum - $recorded)),
            'direction'=>$sum < $recorded ? 'less' : 'more'];
    }

    private static function minorUnits(string $value): ?int
    {
        if (preg_match('/\A(-?)([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/D', $value, $parts) !== 1) { return null; }
        $amount = (int)$parts[2] * 100 + (int)str_pad($parts[3] ?? '', 2, '0');
        return $parts[1] === '-' ? -$amount : $amount;
    }

    private static function decimal(int $minor): string
    {
        $absolute = abs($minor);
        return ($minor < 0 ? '-' : '') . sprintf('%d.%02d', intdiv($absolute, 100), $absolute % 100);
    }

    /** @return array{id:int,status:string,billing:string}|null */
    private function paidRenewalService(int $invoice, int $customer): ?array
    {
        try {
            // Never pick a service from a mixed invoice. The subscription must
            // identify this exact paid renewal as its latest recorded invoice.
            $query = $this->app->db()->pdo()->prepare("SELECT s.id,s.status,s.billing_status
                FROM invoices i
                JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id AND o.order_type='renewal'
                JOIN services s ON s.id=(SELECT CASE WHEN COUNT(*)=1 THEN MIN(item.service_id) ELSE NULL END
                    FROM order_items item WHERE item.order_id=o.id) AND s.customer_id=i.customer_id
                JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=i.customer_id AND sub.last_invoice_id=i.id
                WHERE i.id=? AND i.customer_id=? AND i.status='paid'
                LIMIT 2");
            $query->execute([$invoice, $customer]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) { return null; }
            $row = $rows[0];
            $id = CustomerSupportGrants::id($row['id'] ?? null);
            if ($id === null || !is_string($row['status'] ?? null) || !is_string($row['billing_status'] ?? null)) { return null; }
            return ['id'=>$id,'status'=>$row['status'],'billing'=>$row['billing_status']];
        } catch (Throwable) {
            // A service lookup failure must not hide the recorded paid receipt.
            return null;
        }
    }
}
