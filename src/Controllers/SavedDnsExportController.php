<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Application;
use App\Http\Request;
use App\Http\Response;
use App\Services\CustomerSupportGrants;
use App\Services\PlatformSuperAdmin;
use App\Services\SavedDnsRecordFilter;
use App\Services\SavedDnsRecordExport;
use App\Services\SavedDnsExportException;
use PDO;
use RuntimeException;

/**
 * Routes the private saved DNS download for a directly authenticated owner.
 *
 * @psalm-api
 */
final class SavedDnsExportController
{
    private const LIMIT = 1000;
    private const HEADERS = ['Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff', 'Referrer-Policy'=>'no-referrer'];

    public function __construct(private readonly Application $app) {}

    public function download(Request $request): Response
    {
        $auth=$this->app->auth();
        if (!PlatformSuperAdmin::isDirectSession() || $auth->inCustomerSupport()) {
            return $this->message('Sign in directly as the website customer to download saved DNS.',403);
        }
        try {
            $user=$auth->refreshRealUser();
            if ($user===null) { return new Response('',302,self::HEADERS + ['Location'=>'/login']); }
            $roles=(array)($user['roles']??[]);
            if (!in_array('customer',$roles,true) || array_intersect(['admin','support','support_agent'],$roles)!==[]) {
                return $this->message('Saved DNS records are unavailable.',404);
            }
            $customer=CustomerSupportGrants::id($user['customer_id']??null);
            $service=CustomerSupportGrants::id($request->route('id'));
            if ($customer===null || $service===null) { return $this->message('Saved DNS records are unavailable.',404); }
            $format = self::format($request->input('dns_format', 'csv'));
            if ($format === null) {
                return $this->message('Choose CSV or JSON for the saved DNS download.',422);
            }
            $pdo=$this->app->db()->pdo();
            $scope=$pdo->prepare("SELECT id FROM services
                WHERE id=:service AND customer_id=:customer AND service_type='website_hosting'");
            $identity=['service'=>$service,'customer'=>$customer];
            $scope->execute($identity);
            if ($scope->fetchColumn()===false) { return $this->message('Saved DNS records are unavailable.',404); }

            // Repeat ownership and current domain binding in the actual data read.
            $records=$pdo->prepare("SELECT z.zone_name,r.type,r.host,r.value,r.ttl,r.priority
                FROM services s JOIN dns_zones z ON z.service_id=s.id AND z.customer_id=s.customer_id
                JOIN domains d ON d.id=z.domain_id AND d.service_id=s.id AND d.customer_id=s.customer_id
                JOIN dns_records r ON r.zone_id=z.id
                WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting'
                ORDER BY z.zone_name,r.type,r.host,r.id LIMIT " . (self::LIMIT+1));
            $records->execute($identity);
            $rows=$records->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)>self::LIMIT) {
                return $this->message('There are more than 1,000 saved records. No partial file was created.',413);
            }
            $shown=SavedDnsRecordFilter::apply($rows,$request->input('dns_type'),$request->input('dns_host'),$request->input('dns_zone'));
            if ($shown['notice']!=='') {
                return $this->message('These filters are no longer valid. Review the saved DNS list before downloading.',422);
            }
            if ($format === 'json') {
                try {
                    $body = SavedDnsRecordExport::json($service, [
                        'records'=>$shown['records'], 'type'=>$shown['type'], 'host'=>$shown['host'], 'zone'=>$shown['zone'], 'notice'=>$shown['notice'],
                    ]);
                } catch (SavedDnsExportException $error) {
                    return $this->message($error->customerMessage(),422);
                }
                return new Response($body,200,self::HEADERS + [
                    'Content-Type'=>'application/json; charset=utf-8',
                    'Content-Disposition'=>'attachment; filename="sitecritter-saved-dns-records.json"',
                ]);
            }
            return new Response(self::csv($shown['records']),200,self::HEADERS + [
                'Content-Type'=>'text/csv; charset=utf-8','Content-Disposition'=>'attachment; filename="sitecritter-saved-dns-records.csv"',
            ]);
        } catch (\Throwable) {
            return $this->message('Saved DNS could not be downloaded. No partial file was created.',503);
        }
    }

    private static function format(mixed $value): ?string
    {
        return is_string($value) && in_array($value, ['csv','json'], true) ? $value : null;
    }

    /** @param array<mixed> $rows */
    private static function csv(array $rows): string
    {
        $stream=fopen('php://temp','w+b');
        if ($stream===false) { throw new RuntimeException('Could not prepare the DNS download.'); }
        try {
            if (fputcsv($stream,['Zone','Type','Host','Value','TTL seconds','Priority'],',','"','',"\r\n")===false) {
                throw new RuntimeException('Could not write the DNS download.');
            }
            foreach (array_keys($rows) as $index) {
                if (!is_array($rows[$index])) { throw new RuntimeException('Invalid saved DNS row.'); }
                $row=$rows[$index];
                $cells=[];
                foreach (['zone_name','type','host','value','ttl','priority'] as $field) {
                    if (isset($row[$field]) && !is_string($row[$field]) && !is_int($row[$field])) {
                        throw new RuntimeException('Invalid saved DNS text.');
                    }
                    $value=(string)($row[$field]??'');
                    if (preg_match('//u',$value)!==1) { throw new RuntimeException('Invalid saved DNS text.'); }
                    $cells[]=preg_match('/\A(?:[\p{Z}\p{Cc}\p{Cf}]*[=+\-@＝＋－＠]|[\t\r\n])/u',$value)===1 ? "'".$value : $value;
                }
                if (fputcsv($stream,$cells,',','"','',"\r\n")===false) {
                    throw new RuntimeException('Could not write the DNS download.');
                }
            }
            rewind($stream);
            $body=stream_get_contents($stream);
            if ($body===false) { throw new RuntimeException('Could not read the DNS download.'); }
            return $body;
        } finally { fclose($stream); }
    }

    private function message(string $text,int $status): Response
    {
        return new Response($text,$status,self::HEADERS + ['Content-Type'=>'text/plain; charset=utf-8']);
    }
}
