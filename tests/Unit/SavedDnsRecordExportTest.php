<?php

declare(strict_types=1);

use App\Application;
use App\Controllers\CustomerController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\SavedDnsRecordExport;
use App\Services\SavedDnsRecordFilter;
use App\Services\ServiceQueryService;

return [
    'DNS snapshot preserves exact shown records and refuses invalid, oversized and partial output' => static function (): void {
        $txt = ['zone_name'=>'mail.example.test','type'=>'TXT','host'=>'default._domainkey',
            'value'=>"v=DKIM1;  p=\"EXACT\"\r\nsecond line",'ttl'=>'3600','internal_trace'=>'PRIVATE'];
        $mx = ['zone_name'=>'mail.example.test','type'=>'MX','host'=>'@','value'=>'mx.example.test.','priority'=>'0'];
        $data = json_decode(SavedDnsRecordExport::json(10, SavedDnsRecordFilter::apply([$txt,$mx], 'txt', '_domainkey')),
            true,512,JSON_THROW_ON_ERROR);
        test_assert_same(false, $data['verified_live']);
        test_assert_same(10, $data['service_id']);
        test_assert_same(['type'=>'TXT','host'=>'_domainkey'], $data['filter']);
        test_assert_same([array_diff_key($txt, ['internal_trace'=>true,'ttl'=>true]) + ['ttl'=>3600,'priority'=>null]], $data['records']);
        $zero = json_decode(SavedDnsRecordExport::json(10,SavedDnsRecordFilter::apply([$mx],'MX')),true,512,JSON_THROW_ON_ERROR);
        test_assert_same(0, $zero['records'][0]['priority']);
        foreach ([
            SavedDnsRecordFilter::apply([$mx], ['MX']),
            SavedDnsRecordFilter::apply([$mx], 'TXT'),
            SavedDnsRecordFilter::apply(array_fill(0,251,$mx), 'MX'),
            SavedDnsRecordFilter::apply(array_fill(0,40,array_replace($txt,['value'=>str_repeat('a',8192)])), 'TXT'),
            SavedDnsRecordFilter::apply([array_replace($mx,['ttl'=>'-1'])], 'MX'),
            SavedDnsRecordFilter::apply([array_replace($txt,['value'=>"invalid\xC3\x28"])], 'TXT'),
        ] as $filter) {
            test_assert_throws(fn()=>SavedDnsRecordExport::json(10,$filter),DomainException::class);
        }
    },
    'customer DNS attachment enforces direct session, owned service, exact filters and private cache' => static function (): void {
        $auth = new class extends AuthService {
            public array $identity = ['id'=>7,'customer_id'=>1,'roles'=>['customer']];
            public function __construct() {}
            public function user(): ?array { return $this->identity; }
            public function refreshUser(): ?array { return $this->user(); }
            public function hasRole(string $role): bool { return in_array($role,$this->identity['roles'],true); }
        };
        $services = new class extends ServiceQueryService {
            public array $calls = [];
            public function __construct() {}
            public function forCustomer(int $customerId,int $serviceId): ?array {
                $this->calls[] = [$customerId,$serviceId];
                if ($customerId !== 1 || $serviceId !== 10) return null;
                return ['id'=>10,'service_type'=>'website_hosting','dns_records'=>[
                    ['zone_name'=>'one.example.test','type'=>'TXT','host'=>'_dmarc','value'=>'v=DMARC1; p=none','ttl'=>60,'private_note'=>'NOT FOR DOWNLOAD'],
                    ['zone_name'=>'one.example.test','type'=>'MX','host'=>'@','value'=>'mx.one.example.test.','priority'=>0],
                ]];
            }
        };
        $app = new class($auth,$services) extends Application {
            public function __construct(private AuthService $identity,private ServiceQueryService $owned) { parent::__construct([]); }
            public function auth(): AuthService { return $this->identity; }
            public function services(): ServiceQueryService { return $this->owned; }
        };
        $controller=new CustomerController($app);
        $request=static fn (int $id,array $query=[]): Request =>
            new Request('GET','/services/'.$id,$query+['download_dns_records'=>'1'],[],'',[],[],['id'=>(string)$id]);
        $read=static fn (Response $response,string $name): mixed => (new ReflectionProperty(Response::class,$name))->getValue($response);
        $session=$_SESSION??[];
        try {
            $_SESSION=[];
            $response=$controller->serviceDetail($request(10,['dns_type'=>'TXT','dns_host'=>'_dmarc']));
            test_assert_same(200,$read($response,'status'));
            $headers=$read($response,'headers');
            test_assert_same('application/json; charset=utf-8',$headers['Content-Type']);
            test_assert_same('attachment; filename="sitecritter-dns-10.json"',$headers['Content-Disposition']);
            test_assert_same('private, no-store, max-age=0',$headers['Cache-Control']);
            $body=$read($response,'body');
            test_assert_true(!str_contains($body,'NOT FOR DOWNLOAD')&&!str_contains($body,'mx.one.example.test.'));
            test_assert_same(404,$read($controller->serviceDetail($request(11)),'status'));
            test_assert_same(404,$read($controller->serviceDetail($request(10,['dns_host'=>'nothing matches'])),'status'));
            test_assert_same(422,$read($controller->serviceDetail($request(10,['dns_type'=>['TXT']])),'status'));
            $before=count($services->calls);
            $_SESSION=['customer_support_session'=>['customer_id'=>1]];
            test_assert_same(403,$read($controller->serviceDetail($request(10)),'status'));
            test_assert_same($before,count($services->calls));
            $_SESSION=[];
            $auth->identity['customer_id']=2;
            test_assert_same(404,$read($controller->serviceDetail($request(10)),'status'));
        } finally { $_SESSION=$session; }
    },
];
