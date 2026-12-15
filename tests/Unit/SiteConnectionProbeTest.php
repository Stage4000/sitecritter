<?php

declare(strict_types=1);

use App\Services\SiteConnectionAddress;
use App\Services\SiteConnectionHttps;
use App\Services\SiteConnectionObservation;
use App\Services\SiteConnectionProbe;
use App\Services\SiteConnectionResolver;

/** Fixed child process fixtures do not make DNS or HTTPS requests. */
function site_connection_child(string $code, callable $test): void
{
    $path = tempnam(sys_get_temp_dir(), 'sc-resolver-');
    try { file_put_contents($path, '<?php ' . $code); $test(new SiteConnectionResolver($path, PHP_BINARY)); }
    finally { unlink($path); }
}

return [
    'Connection address policy conservatively denies special private mapped tunnel and metadata endpoints' => static function (): void {
        foreach (['0.0.0.0','0.255.255.255','10.0.0.1','100.64.0.0','100.127.255.255','127.0.0.1',
            '169.254.169.254','168.63.129.16','172.16.0.0','172.31.255.255','192.0.0.9','192.0.2.1','192.88.99.1',
            '192.168.1.1','198.18.0.1','198.19.255.255','198.51.100.1','203.0.113.1','224.0.0.1','239.255.255.255',
            '240.0.0.1','255.255.255.255','::','::1','::ffff:8.8.8.8','::ffff:127.0.0.1','64:ff9b::808:808',
            '100::1','fc00::1','fe80::1','ff02::1','2001::1','2001:1ff:ffff::1','2001:db8::1','2002:808:808::1',
            '3fff::1','3fff:fff:ffff::1','8.8.8.8%eth0','2130706433','0177.0.0.1','127.1','0x7f000001','invalid'] as $address) {
            test_assert_true(!SiteConnectionAddress::isPublic($address), $address);
        }
        foreach (['1.1.1.1','8.8.8.8','93.184.216.34','100.63.255.255','100.128.0.0','172.15.255.255','172.32.0.0',
            '168.63.129.15','168.63.129.17','2001:4860:4860::8888','2606:4700:4700::1111','2001:200::1','3ffe::1'] as $address) {
            test_assert_true(SiteConnectionAddress::isPublic($address), $address);
        }
    },
    'Connection hostname admission accepts canonical DNS names only and never URL port credentials or controls' => static function (): void {
        foreach (['https://example.com','example.com/','example.com:443','user@example.com','EXAMPLE.com','example.com.',
            '127.0.0.1','localhost','a..example.com','a.example.com' . "\n",'é.example.com','-bad.example.com'] as $name) {
            test_assert_true(!SiteConnectionAddress::hostname($name), $name);
            test_assert_throws(fn () => (new SiteConnectionProbe())->observe($name,str_repeat('a',32),'expected'),InvalidArgumentException::class);
        }
        foreach (['example.com','xn--bcher-kva.example','site-1.example.invalid'] as $name) { test_assert_true(SiteConnectionAddress::hostname($name)); }
    },
    'Connection observation validator rejects private prose unknown keys and inconsistent green claims' => static function (): void {
        $green = ['dns'=>['state'=>'passed','reason'=>'public_addresses'],'tls'=>['state'=>'passed','reason'=>'verified'],
            'content'=>['state'=>'passed','reason'=>'matched'],'addressCount'=>1,'httpStatus'=>200];
        test_assert_same($green,SiteConnectionObservation::validate($green));
        $unavailable = SiteConnectionObservation::unavailable(); $permuted = array_reverse($unavailable,true);
        foreach (['dns','tls','content'] as $part) { $permuted[$part] = array_reverse($permuted[$part],true); }
        test_assert_same($unavailable,SiteConnectionObservation::validate($permuted));
        foreach (['raw','reason','extra','dns','tls','count','status','mismatch','wrong-state'] as $fault) {
            $bad=$green;
            if($fault==='raw'){$bad['body']='private-proof';}elseif($fault==='reason'){$bad['content']['reason']='private-error';}
            elseif($fault==='extra'){$bad['tls']['certificate']='private-cert';}elseif($fault==='dns'){$bad['dns']=['state'=>'failed','reason'=>'unsafe_address'];}
            elseif($fault==='tls'){$bad['tls']=['state'=>'failed','reason'=>'tls_verification_failed'];}elseif($fault==='count'){$bad['addressCount']=0;}
            elseif($fault==='status'){$bad['httpStatus']=302;}elseif($fault==='mismatch'){$bad['content']=['state'=>'failed','reason'=>'http_status'];}
            else{$bad['tls']['state']='healthy';}
            test_assert_throws(fn()=>SiteConnectionObservation::validate($bad),InvalidArgumentException::class,'observation');
        }
    },
    'Only a verified hostname observation can carry a canonical certificate expiration timestamp' => static function (): void {
        $green = ['dns'=>['state'=>'passed','reason'=>'public_addresses'],'tls'=>['state'=>'passed','reason'=>'verified'],
            'content'=>['state'=>'failed','reason'=>'challenge_mismatch'],'addressCount'=>1,'httpStatus'=>200];
        $expiry = '2027-01-01T12:34:56Z';
        test_assert_same($green + ['tlsExpiresAt'=>$expiry], SiteConnectionObservation::validate($green + ['tlsExpiresAt'=>$expiry]));
        foreach ([null,'2027-02-31T12:34:56Z','2027-01-01T12:34:56+00:00','private cert',true] as $invalid) {
            test_assert_throws(fn()=>SiteConnectionObservation::validate($green + ['tlsExpiresAt'=>$invalid]),InvalidArgumentException::class);
        }
        $failed = $green;
        $failed['tls'] = ['state'=>'failed','reason'=>'tls_verification_failed'];
        $failed['content'] = ['state'=>'not_checked','reason'=>'tls_not_verified'];
        $failed['httpStatus'] = null;
        test_assert_same($failed,SiteConnectionObservation::validate($failed));
        test_assert_throws(fn()=>SiteConnectionObservation::validate($failed + ['tlsExpiresAt'=>$expiry]),InvalidArgumentException::class);
    },
    'Connection resolver bounds child output and validates every answer before deterministic public address selection' => static function (): void {
        foreach ([
            [['ok'=>true,'addresses'=>['8.8.8.8','1.1.1.1','8.8.8.8']], 'passed','public_addresses',['1.1.1.1','8.8.8.8']],
            [['ok'=>true,'addresses'=>['2001:4860:4860::8888','8.8.8.8']], 'passed','public_addresses',['8.8.8.8','2001:4860:4860::8888']],
            [['ok'=>true,'addresses'=>[]],'failed','no_addresses',[]],
            [['ok'=>true,'addresses'=>['8.8.8.8','127.0.0.1']],'failed','unsafe_address',[]],
            [['ok'=>true,'addresses'=>['168.63.129.16']],'failed','unsafe_address',[]],
            [['ok'=>true,'addresses'=>['8.8.8.8','invalid']],'unavailable','dns_error',[]],
            [['ok'=>true,'addresses'=>array_map(fn($n)=>'93.184.216.'.$n,range(1,9))],'failed','too_many_addresses',[]],
            [['ok'=>false,'addresses'=>[]],'unavailable','dns_error',[]],
        ] as [$json,$state,$reason,$addresses]) {
            site_connection_child('echo '.var_export(json_encode($json,JSON_THROW_ON_ERROR),true).';',static function($resolver)use($state,$reason,$addresses):void{
                test_assert_same(['state'=>$state,'reason'=>$reason,'addresses'=>$addresses],$resolver->resolve('site.example.invalid'));
            });
        }
        foreach (['echo str_repeat("x",5000);','fwrite(STDERR,str_repeat("x",1100));','echo "not JSON";','exit(3);'] as $code) {
            site_connection_child($code,static fn($resolver)=>test_assert_same('dns_error',$resolver->resolve('site.example.invalid')['reason']));
        }
    },
    'Connection resolver kills a blocked child within the hard DNS deadline without replaying lookup' => static function (): void {
        site_connection_child('sleep(30);',static function($resolver):void{
            $start=microtime(true);test_assert_same('dns_timeout',$resolver->resolve('site.example.invalid')['reason']);
            test_assert_true(microtime(true)-$start<3.8,'DNS wall deadline exceeded');
        });
    },
    'Connection probe returns bounded non-green DNS failures and refuses malformed challenge inputs before transport' => static function (): void {
        site_connection_child('echo \'{"ok":true,"addresses":["127.0.0.1"]}\';',static function($resolver):void{
            $result=(new SiteConnectionProbe($resolver))->observe('site.example.invalid',str_repeat('a',32),"proof\n");
            test_assert_same(['state'=>'failed','reason'=>'unsafe_address'],$result['dns']);
            test_assert_same(['state'=>'not_checked','reason'=>'dns_not_passed'],$result['tls']);
            test_assert_same(0,$result['addressCount']); test_assert_same(null,$result['httpStatus']);
        });
        foreach ([['bad','proof'],[str_repeat('a',32),''],[str_repeat('A',32),'proof'],[str_repeat('a',32),str_repeat('x',513)]] as [$id,$bytes]) {
            test_assert_throws(fn()=>(new SiteConnectionProbe())->observe('site.example.invalid',$id,$bytes),InvalidArgumentException::class);
        }
        test_assert_same('https_unavailable',(new SiteConnectionHttps())->request('site.example.invalid','127.0.0.1',str_repeat('a',32),'proof')['tls']['reason']);
    },
    'HTTPS peer comparison uses the verified canonical address and HTTPS port' => static function (): void {
        $check = new ReflectionMethod(SiteConnectionHttps::class, 'matchesPeer');
        test_assert_same(true, $check->invoke(null, '2606:4700:4700:0:0:0:0:1111', 443, '2606:4700:4700::1111'));
        test_assert_same(true, $check->invoke(null, '93.184.216.34', 443, '93.184.216.34'));
        test_assert_same(false, $check->invoke(null, '93.184.216.34', 80, '93.184.216.34'));
        test_assert_same(false, $check->invoke(null, '93.184.216.35', 443, '93.184.216.34'));
    },
];
