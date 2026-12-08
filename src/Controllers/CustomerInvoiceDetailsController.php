<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\PlatformSuperAdmin;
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
            $query = $this->app->db()->pdo()->prepare('SELECT i.status, i.total_amount, i.currency, i.due_at, i.paid_at,
                    item.id AS item_id, item.description, item.amount
                FROM invoices i
                INNER JOIN orders o ON o.id = i.order_id AND o.customer_id = i.customer_id
                LEFT JOIN invoice_items item ON item.invoice_id = i.id
                WHERE i.id = :invoice AND i.customer_id = :customer
                ORDER BY item.id ASC LIMIT ' . (self::ITEM_LIMIT + 1));
            $query->bindValue('invoice', $invoice, PDO::PARAM_INT);
            $query->bindValue('customer', $customer, PDO::PARAM_INT);
            $query->execute();
            /** @var list<array{status:string,total_amount:string|int|float,currency:string,due_at:string,paid_at:?string,item_id:int|string|null,description:?string,amount:string|int|float|null}> $records */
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
                'invoiceNumber'=>$invoice,
                'invoiceStatus'=>$header['status'],
                'invoiceTotal'=>(string) $header['total_amount'],
                'currency'=>$header['currency'],
                'dueAt'=>$header['due_at'],
                'paidAt'=>$header['paid_at'] ?? '',
                'lines'=>$lines,
                'linesLimited'=>$limited,
            ])->withHeaders(self::HEADERS);
        } catch (Throwable) {
            return new Response('Invoice details are temporarily unavailable. Return to the dashboard and try again.', 503, self::HEADERS);
        }
    }
}
