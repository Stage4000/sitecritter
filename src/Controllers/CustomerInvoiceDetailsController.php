<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\InvoicePaymentEvidence;
use App\Services\SubscriptionCheckoutTerms;
use App\Services\PlatformSuperAdmin;
use App\Services\RawHostingCoverageSummary;
use App\Services\RenewalGraceWindow;
use App\Services\StripeCheckoutReview;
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

    // A paid invoice is not proof of service access. Keep the private reason and
    // parent ID out of both initial and renewal invoice records.
    private const SERVICE_DISPLAY_STATUS = "CASE
        WHEN s.status IN ('terminated','suspended','suspending') THEN s.status
        WHEN s.parent_hold_service_id IS NOT NULL OR NULLIF(TRIM(s.suspension_reason),'') IS NOT NULL THEN 'on_hold'
        ELSE s.status END AS status";

    public function __construct(private readonly Application $app) {}

    /** Keep the original text response unless the client explicitly prefers HTML. */
    private static function prefersHtml(mixed $accept): bool
    {
        return is_string($accept) && preg_match('~^\s*text/html\s*(?:,|$)~i', $accept) === 1;
    }

    /** No invoice, account, query string, or layout queries on the recovery page. */
    private function problem(Request $request, int $status, string $message): Response
    {
        $headers = self::HEADERS + ['Vary' => 'Accept'];
        if (self::prefersHtml($request->header('Accept'))) {
            try {
                $html = $this->app->view()->renderStandalone('errors/invoice-access', ['status' => $status]);
                return new Response($html, $status, $headers + [
                    'Content-Type' => 'text/html; charset=utf-8',
                    'Content-Security-Policy' => "default-src 'none'; style-src 'self'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
                ]);
            } catch (Throwable) {
                // The original failure may be a rendering fault. Preserve the denial even then.
            }
        }

        return new Response($message, $status, $headers + ['Content-Type' => 'text/plain; charset=utf-8']);
    }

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
            return $this->problem($request, 403, 'Invoice details require a direct customer session.');
        }
        $customer = CustomerSupportGrants::id($actor['customer_id'] ?? null);
        $invoice = CustomerSupportGrants::id($request->route('id'));
        if ($customer === null || $invoice === null) {
            return $this->problem($request, 404, 'Invoice not found.');
        }
        try {
            // Keep ownership, invoice metadata, and recorded invoice lines in one
            // statement. Do not infer charges from current plans or service names.
            $query = $this->app->db()->pdo()->prepare('SELECT i.status, i.total_amount, i.currency, i.due_at, i.paid_at, i.order_id, o.order_type,
                    ' . InvoicePaymentEvidence::SAVED_PAYMENT_SQL . ' AS saved_payment,
                    item.id AS item_id, item.description, item.amount
                FROM invoices i
                INNER JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id
                LEFT JOIN invoice_items item ON item.invoice_id = i.id
                WHERE i.id = :invoice AND i.customer_id = :customer
                ORDER BY item.id ASC LIMIT ' . (self::ITEM_LIMIT + 1));
            $query->bindValue('invoice', $invoice, PDO::PARAM_INT);
            $query->bindValue('customer', $customer, PDO::PARAM_INT);
            $query->execute();
            /** @var list<array{status:string,total_amount:string|int|float,currency:string,due_at:string,paid_at:?string,order_id:string|int,order_type:string,saved_payment:int|string,item_id:int|string|null,description:?string,amount:string|int|float|null}> $records */
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
            if ($records === []) {
                return $this->problem($request, 404, 'Invoice not found.');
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
            $paymentNeedsReview = InvoicePaymentEvidence::needsReview($header['status'], $header['paid_at'], $header['saved_payment']);
            // Carry the same review hold as the dashboard. An interrupted
            // checkout is neither a saved payment nor evidence of nonpayment.
            $checkoutNeedsReview = !$paymentNeedsReview && in_array($header['status'], ['unpaid', 'overdue'], true)
                && isset(StripeCheckoutReview::display($this->app->db()->pdo(), $customer, [
                    ['id' => $invoice, 'status' => $header['status']],
                ])[$invoice]);
            $linkedRenewal = !$paymentNeedsReview && !$checkoutNeedsReview
                && $header['order_type'] === 'renewal' && in_array($header['status'], ['paid','unpaid','overdue'], true)
                ? $this->latestRenewalService($invoice, $customer, $header['status'], $header['due_at']) : null;
            $window = isset($linkedRenewal['accessType'])
                ? RenewalGraceWindow::describe($header['due_at'], max(0, (int) $this->app->config('billing.suspension_grace_days', 7)))
                : null;
            return $this->app->render('customer/invoice-details', [
                'hostingCoverage'=>$header['status'] === 'paid'
                    ? RawHostingCoverageSummary::forInvoice($this->app->db()->pdo(), $customer, $invoice) : null,
                'quotedHostingCoverage'=>$linkedRenewal !== null && in_array($header['status'], ['unpaid','overdue'], true)
                    ? RawHostingCoverageSummary::openRenewalForInvoice($this->app->db()->pdo(), $customer, $invoice, $linkedRenewal['id']) : null,
                'invoiceBrand'=>(new PlatformSuperAdmin($this->app))->configuredDisplayName() ?? 'SiteCritter',
                'renewalWindow'=>$window,
                'invoiceNumber'=>$invoice,
                'invoiceStatus'=>$header['status'],
                'invoiceTotal'=>(string) $header['total_amount'],
                'currency'=>$header['currency'],
                'dueAt'=>$header['due_at'],
                'paidAt'=>$header['paid_at'] ?? '',
                'paymentNeedsReview'=>$paymentNeedsReview,
                'checkoutNeedsReview'=>$checkoutNeedsReview,
                'renewalInvoice'=>$header['order_type'] === 'renewal',
                'termsNeedReview'=>!$paymentNeedsReview && !$checkoutNeedsReview
                    && in_array($header['order_type'], ['initial','renewal'], true)
                    && in_array($header['status'], ['unpaid','overdue'], true)
                    && SubscriptionCheckoutTerms::invoiceNeedsReview($this->app->db()->pdo(), $customer, (int) $header['order_id']),
                'lines'=>$lines,
                'linesLimited'=>$limited,
                'recordedDifference'=>self::recordedDifference((string) $header['total_amount'], $lines),
                'initialService'=>$header['order_type'] === 'initial' && $header['status'] === 'paid'
                    ? $this->initialPaidService($invoice, $customer) : null,
                'renewalService'=>$header['status'] === 'paid' ? $linkedRenewal : null,
                'openRenewalService'=>in_array($header['status'], ['unpaid','overdue'], true) ? $linkedRenewal : null,
            ])->withHeaders(self::HEADERS);
        } catch (Throwable) {
            return $this->problem($request, 503, 'Invoice details are temporarily unavailable. Return to the dashboard and try again.');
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

    /** @return array{id:int,status:string}|null */
    private function initialPaidService(int $invoice, int $customer): ?array
    {
        try {
            // Follow the invoice's only saved order item, not a current plan,
            // another invoice/owner, a renewal, or a malformed linked email service.
            $query = $this->app->db()->pdo()->prepare("SELECT s.id," . self::SERVICE_DISPLAY_STATUS . "
                FROM invoices i
                JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id
                JOIN services s ON s.id=(SELECT CASE WHEN COUNT(*)=1 THEN MIN(item.service_id) ELSE NULL END
                    FROM order_items item WHERE item.order_id=o.id) AND s.customer_id=i.customer_id
                LEFT JOIN services parent ON parent.id=s.parent_service_id AND parent.customer_id=s.customer_id
                    AND parent.service_type='website_hosting'
                WHERE i.id=? AND i.customer_id=? AND i.status='paid' AND i.paid_at IS NOT NULL
                  AND o.order_type='initial' AND o.status='paid' AND o.paid_at IS NOT NULL
                  AND s.service_type IN ('website_hosting','email_service')
                  AND (s.parent_service_id IS NULL OR (s.service_type='email_service' AND parent.id IS NOT NULL))
                  AND (SELECT COUNT(*) FROM invoices linked_invoice
                      WHERE linked_invoice.order_id=o.id AND linked_invoice.customer_id=i.customer_id)=1");
            $query->execute([$invoice, $customer]);
            $row = $query->fetch(PDO::FETCH_ASSOC);
            $id = is_array($row) ? CustomerSupportGrants::id($row['id'] ?? null) : null;
            return $id !== null && is_array($row) && is_string($row['status'] ?? null)
                ? ['id'=>$id,'status'=>$row['status']] : null;
        } catch (Throwable) {
            // Optional navigation must not obscure the exact saved invoice.
            return null;
        }
    }

    /** @return array{id:int,status:string,billing:string,accessType?:string}|null */
    private function latestRenewalService(int $invoice, int $customer, string $status, string $dueAt): ?array
    {
        try {
            // Paid renewals must be the last settled invoice. New renewals may
            // not be recorded there until settlement, so require one open invoice.
            $settlement = $status === 'paid'
                ? ' AND sub.last_invoice_id=i.id'
                : " AND i.paid_at IS NULL AND o.paid_at IS NULL
                    AND (o.status='pending' OR (i.status='overdue' AND o.status='overdue'))
                    AND NOT EXISTS(SELECT 1 FROM payments p WHERE p.invoice_id=i.id)
                    AND (sub.last_invoice_id IS NULL OR i.id>=sub.last_invoice_id)
                    AND NOT EXISTS(SELECT 1 FROM invoices other
                        JOIN orders other_order ON other_order.id=other.order_id AND other_order.customer_id=other.customer_id
                        JOIN order_items other_item ON other_item.order_id=other_order.id AND other_item.service_id=s.id
                        WHERE other.customer_id=i.customer_id AND other.id<>i.id AND other.status IN ('unpaid','overdue'))";
            // Collection marks both records overdue in the same transaction.
            // Keep access guidance separate from the exact invoice and its link.
            $access = $status === 'paid' ? 'NULL' : "CASE
                WHEN s.parent_hold_service_id IS NULL AND (s.suspension_reason IS NULL OR s.suspension_reason='')
                    AND (s.status='active' OR (s.status='runtime_ready' AND s.service_type='website_hosting'))
                THEN s.service_type END";
            $query = $this->app->db()->pdo()->prepare("SELECT s.id,s.billing_status,i.due_at,$access AS access_type," . self::SERVICE_DISPLAY_STATUS . "
                FROM invoices i
                JOIN orders o ON o.id=i.order_id AND o.customer_id=i.customer_id AND o.order_type='renewal'
                JOIN services s ON s.id=(SELECT CASE WHEN COUNT(*)=1 THEN MIN(item.service_id) ELSE NULL END
                    FROM order_items item WHERE item.order_id=o.id) AND s.customer_id=i.customer_id
                JOIN subscriptions sub ON sub.service_id=s.id AND sub.customer_id=i.customer_id
                WHERE i.id=? AND i.customer_id=? AND i.status=?" . $settlement . " LIMIT 2");
            $query->execute([$invoice, $customer, $status]);
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1) { return null; }
            $row = $rows[0];
            $id = CustomerSupportGrants::id($row['id'] ?? null);
            if ($id === null || !is_string($row['status'] ?? null) || !is_string($row['billing_status'] ?? null)) { return null; }
            $service = ['id'=>$id,'status'=>$row['status'],'billing'=>$row['billing_status']];
            if ($row['due_at'] === $dueAt && in_array($row['access_type'], ['website_hosting','email_service'], true)) {
                $service['accessType'] = $row['access_type'];
            }
            return $service;
        } catch (Throwable) {
            // A service lookup failure must not hide the recorded invoice.
            return null;
        }
    }
}
