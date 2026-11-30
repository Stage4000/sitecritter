<?php
declare(strict_types=1);
use App\Hosting\ApacheAdmissionConfig;
use App\Hosting\ApacheFrontendCandidate;
use App\Hosting\ApacheRenderTarget;
use App\Hosting\ApacheSiteConfig;

// Pure values only: no realpath, temporary directories, Apache or native imports.
$fixture=static fn(): array=>[
    ['version'=>1,'generation'=>7,'panel_host'=>'panel.control.invalid','panel_public'=>'/panel/app/public','panel_socket'=>'/run/sitecritter-panel/control.sock'],
    [
        ['domain_name'=>'site.customer.invalid','service_id'=>1,'customer_id'=>2,'status'=>'dns_ready','is_primary'=>1],
        ['domain_name'=>'alias.customer.invalid','service_id'=>1,'customer_id'=>2,'status'=>'dns_ready','is_primary'=>0],
        ['domain_name'=>'site.other.invalid','service_id'=>3,'customer_id'=>4,'status'=>'dns_ready','is_primary'=>1],
    ],
    [
        ['service_id'=>1,'customer_id'=>2,'mode'=>'admission','public_path'=>'/tenants/service-1/public','data_path'=>'/tenants/service-1/data'],
        ['service_id'=>3,'customer_id'=>4,'mode'=>'admission','public_path'=>'/tenants/service-3/public','data_path'=>'/tenants/service-3/data'],
    ],
];
$render=static fn(array $f): array=>(new ApacheFrontendCandidate())->render(...$f);
$reject=static function(array $f) use($render): void { test_assert_throws(static fn()=>$render($f),RuntimeException::class); };

return [
    'POSIX tenant ancestry reaches the root on every source-rendering host' => static function() use($fixture,$render,$reject): void {
        $f=$fixture();
        foreach ($f[2] as &$route) {
            $base='/service-'.$route['service_id'];
            $route['public_path']=$base.'/public';
            $route['data_path']=$base.'/data';
        }
        unset($route);
        $candidate=$render($f);
        test_assert_same(false,$candidate['activation_allowed']);
        test_assert_true(str_contains($candidate['fragments']['100-service-1.conf'],'/service-1/public'));
        $f[0]['panel_public']='/public';
        $reject($f);
    },
    'Frontend candidate is ordered deterministic disabled source, never a verified profile' => static function() use($fixture,$render): void {
        $f=$fixture(); $a=$render($f); $f[1]=array_reverse($f[1]); $f[2]=array_reverse($f[2]); $b=$render($f);
        test_assert_same($a,$b);
        test_assert_same(false,$a['activation_allowed']);test_assert_same('unverified-disabled-http-fragments',$a['verification']);
        test_assert_same(['000-deny.conf','010-panel.conf','100-service-1.conf','100-service-3.conf'],array_keys($a['fragments']));
        test_assert_same(hash('sha256',json_encode($a['fragments'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),$a['sha256']);
        $text=implode('',$a['fragments']);
        test_assert_same(false,str_contains($text,"\r"));
        foreach (['Listen ','LoadModule ','Include ','SSLCertificate','<VirtualHost *:443>','AllowOverride All','ServerAlias www.'] as $bad) { test_assert_same(false,str_contains($text,$bad)); }
    },
    'Default denial and last tenant removal never promote the panel or expose tenant paths' => static function() use($fixture,$render): void {
        $f=$fixture(); $f[1]=[]; $f[2]=[]; $a=$render($f);$default=$a['fragments']['000-deny.conf'];
        test_assert_same(['000-deny.conf','010-panel.conf'],array_keys($a['fragments']));
        foreach (['DocumentRoot','Proxy','DirectoryIndex','Redirect','panel.control.invalid','/panel/','/tenants/'] as $bad) { test_assert_same(false,str_contains($default,$bad)); }
        test_assert_true(str_contains($default,'Require all denied'));test_assert_true(str_contains($default,'<Location "/">'));
    },
    'Panel exact host and fixed control plane PHP stay distinct from tenant plumbing' => static function() use($fixture,$render): void {
        $a=$render($fixture());$p=$a['fragments']['010-panel.conf'];$t=$a['fragments']['100-service-1.conf'];
        test_assert_same(2,substr_count($p,"Require expr \"tolower(req('Host')) in { 'panel.control.invalid', 'panel.control.invalid:80' }\""));
        test_assert_same(2,substr_count($p,'<RequireAll>'));test_assert_same(2,substr_count($p,"<RequireAll>\n            Require all denied"));
        test_assert_true(str_contains($p,'unix:/run/sitecritter-panel/control.sock|fcgi://localhost/panel/app/public/index.php'));
        test_assert_true(str_contains($p,'RewriteRule ^ index.php [L,QSA]'));test_assert_true(str_contains($p,'AllowOverride None'));
        foreach (['SiteCritterAdmission','SITECRITTER_FRONTEND_GENERATION','/run/sitecritter-fpm/','/tenants/','ServerAlias'] as $bad) { test_assert_same(false,str_contains($p,$bad)); }
        foreach (['/panel/app','/run/sitecritter-panel/','panel.control.invalid:80'] as $bad) { test_assert_same(false,str_contains($t,$bad)); }
    },
    'Admission candidate reuses provider checks with immutable generation stripped before PHP and denial at every branch' => static function() use($fixture,$render): void {
        $text=$render($fixture())['fragments']['100-service-1.conf'];
        test_assert_same(2,substr_count($text,'Require SiteCritterAdmission_1_2'));
        test_assert_true(str_contains($text,'SITECRITTER_SERVICE_ID=1 SITECRITTER_CUSTOMER_ID=2 SITECRITTER_FRONTEND_GENERATION=7'));
        test_assert_true(str_contains($text,'ProxyFCGISetEnvIf true !SITECRITTER_FRONTEND_GENERATION'));
        test_assert_true(strpos($text,'AuthnzFcgiDefineProvider')<strpos($text,'<VirtualHost'));
        test_assert_true(str_contains($text,'fcgi://127.0.0.1:991/'));
        // These blocks must remain flat: authentication belongs outside them.
        test_assert_same(2,substr_count($text,'<RequireAll>'));
        preg_match_all('~<RequireAll>(.*?)</RequireAll>~s',$text,$blocks);
        test_assert_same(2,count($blocks[1]));
        foreach ($blocks[1] as $block) {
            test_assert_true(str_contains($block,'Require all denied'));
            foreach (['<RequireAll>','<IfModule','AuthType','AuthName','AuthnzFcgiCheckAuthnProvider'] as $bad) { test_assert_same(false,str_contains($block,$bad)); }
        }
        foreach (['!proxy_module','!proxy_fcgi_module','php_module','php7_module','php8_module','!authnz_fcgi_module','!setenvif_module','!authn_core_module'] as $module) { test_assert_true(str_contains($text,'<IfModule '.$module.'>')); }
    },
    'Generation changes are deterministic source labels and cannot remove any denial latch' => static function() use($fixture,$render): void {
        $f=$fixture();$a=$render($f);$f[0]['generation']=8;$b=$render($f);
        test_assert_true($a['sha256']!==$b['sha256']);test_assert_same(false,$b['activation_allowed']);
        test_assert_same($a['fragments']['000-deny.conf'],$b['fragments']['000-deny.conf']);
        test_assert_same($a['fragments']['010-panel.conf'],$b['fragments']['010-panel.conf']);
        $t=$b['fragments']['100-service-1.conf'];test_assert_true(str_contains($t,'SITECRITTER_FRONTEND_GENERATION=8'));
        test_assert_same(substr_count($a['fragments']['100-service-1.conf'],'Require all denied'),substr_count($t,'Require all denied'));
    },
    'Pure lower level entry points cannot emit an enabled content branch' => static function() use($fixture): void {
        [$p,$inventory]=$fixture();$target=new ApacheRenderTarget(1,2,'/tenants/service-1/public','/tenants/service-1/data');
        foreach ([(new ApacheSiteConfig())->renderCandidate($target,$inventory,$p['panel_host'],'active'),
            (new ApacheAdmissionConfig())->renderCandidate($target,$inventory,$p['panel_host'],7)] as $text) {
            test_assert_same(2,substr_count($text,'Require expr '));test_assert_same(2,substr_count($text,'Require expr "false && ('));
        }
        foreach ([true,0,-1,'7',7.0,null] as $generation) { test_assert_throws(static fn()=>(new ApacheAdmissionConfig())->renderCandidate($target,$inventory,$p['panel_host'],$generation),RuntimeException::class); }
    },
    'Held and retired historical host tombstones need no healthy paths or current domains' => static function() use($fixture,$render): void {
        $f=$fixture();$f[1]=[];$f[2]=[['service_id'=>1,'customer_id'=>2,'mode'=>'held','hosts'=>['b.customer.invalid','a.customer.invalid']]];
        $held=$render($f);$f[2][0]['mode']='retired';test_assert_same($held,$render($f));
        $text=$held['fragments']['100-service-1.conf'];test_assert_true(strpos($text,'a.customer.invalid')<strpos($text,'b.customer.invalid'));
        foreach (['DocumentRoot','Proxy','SetHandler','Require expr','Redirect','DirectoryIndex','/tenants/'] as $bad) { test_assert_same(false,str_contains($text,$bad)); }
        test_assert_same(2,substr_count($text,'Require all denied'));
    },
    'Strict candidate schemas and integer identities reject coercion unknown data and unsupported TLS' => static function() use($fixture,$reject): void {
        foreach ([true,false,0,-1,'7',7.0,null,[],PHP_INT_MAX+1.0] as $bad) {
            foreach (['generation','version'] as $key) { $f=$fixture();$f[0][$key]=$bad;$reject($f); }
            foreach (['service_id','customer_id'] as $key) { $f=$fixture();$f[1][0][$key]=$bad;$reject($f);$f=$fixture();$f[2][0][$key]=$bad;$reject($f); }
        }
        foreach ([['version',2],['tls',true],['accepted',true],['renderer_bundle_sha256',str_repeat('a',64)],['generation',false]] as [$key,$value]) { $f=$fixture();$f[0][$key]=$value;$reject($f); }
        foreach ([0,1,2] as $part) { $f=$fixture();if ($part===0) { unset($f[0]['panel_host']); } else { $f[$part][0]['unexpected']=true; }$reject($f); }
        $f=$fixture();$f[1]=['row'=>$f[1][0]];$reject($f);$f=$fixture();$f[2]=['route'=>$f[2][0]];$reject($f);
    },
    'Malformed noncanonical hostnames and cross origin conflicts always refuse' => static function() use($fixture,$reject): void {
        foreach (['PANEL.control.invalid','panel.control.invalid.','127.0.0.1','[::1]','*.control.invalid','panel.control.invalid:80',"x.invalid\nRequire all granted",'x','-x.invalid',str_repeat('x',64).'.invalid'] as $bad) {
            $f=$fixture();$f[0]['panel_host']=$bad;$reject($f);$f=$fixture();$f[1][0]['domain_name']=$bad;$reject($f);
        }
        foreach (['panel.control.invalid','site.control.invalid','site.other.invalid','a.other.invalid'] as $bad) { $f=$fixture();$f[1][0]['domain_name']=$bad;$reject($f); }
        $f=$fixture();$f[1][]=$f[1][0];$reject($f);
    },
    'Inventory must bind exactly every live route and retain existing primary DNS ownership rules' => static function() use($fixture,$reject): void {
        $f=$fixture();array_pop($f[2]);$reject($f);$f=$fixture();$f[2][]=$f[2][0];$reject($f);
        foreach ([['customer_id',9],['status','pending'],['is_primary',true],['is_primary','1'],['is_primary',0]] as [$key,$value]) { $f=$fixture();$f[1][0][$key]=$value;$reject($f); }
        $f=$fixture();$f[1][1]['is_primary']=1;$reject($f);
        $f=$fixture();$f[1]=array_values(array_filter($f[1],static fn($r)=>$r['service_id']!==1));$reject($f);
        $f=$fixture();$f[2][0]=['service_id'=>1,'customer_id'=>2,'mode'=>'held','hosts'=>['alias.customer.invalid']];$reject($f);
    },
    'Path syntax service rebinding and panel tenant root socket separation refuse' => static function() use($fixture,$reject): void {
        foreach (['/tmp/../panel/public','/tmp//panel/public','relative/public','/panel/app/public/','/panel/app/./public',"/panel/\"x/public",'/panel/$ENV/public',"/panel/x\n/public"] as $bad) {
            $f=$fixture();$f[0]['panel_public']=$bad;$reject($f);$f=$fixture();$f[2][0]['public_path']=$bad;$reject($f);
        }
        foreach (['/run/sitecritter-fpm/scsite_1.sock','/run/sitecritter-panel/a/b.sock','/tmp/panel.sock','/run/sitecritter-panel/x.sock/','/run/sitecritter-panel/../x.sock'] as $bad) { $f=$fixture();$f[0]['panel_socket']=$bad;$reject($f); }
        foreach ([['public_path','/tenants/service-9/public'],['data_path','/tenants/service-1/public'],['data_path','/else/service-1/data']] as [$key,$value]) { $f=$fixture();$f[2][0][$key]=$value;$reject($f); }
        $f=$fixture();$f[0]['panel_public']='/tenants/public';$reject($f);
        $f=$fixture();$f[0]['panel_public']='/public';$reject($f);
        $f=$fixture();$f[0]['panel_public']='/tenants/service-1/data/panel/public';$reject($f);
        foreach ([true,'1',1.0,null,0,-1] as $bad) { test_assert_throws(static fn()=>new ApacheRenderTarget($bad,2,'/tenants/service-1/public','/tenants/service-1/data'),RuntimeException::class); }
    },
    'Nested tenant roots refuse regardless of route order or intervening lexical siblings' => static function() use($fixture,$reject): void {
        $f=$fixture();$f[2][1]['public_path']='/tenants/service-1/public/service-3/public';$f[2][1]['data_path']='/tenants/service-1/public/service-3/data';
        $reject($f);$f[2]=array_reverse($f[2]);$reject($f);
        $f[1][]=['domain_name'=>'site.third.invalid','service_id'=>5,'customer_id'=>6,'status'=>'dns_ready','is_primary'=>1];
        $f[2][]=['service_id'=>5,'customer_id'=>6,'mode'=>'admission','public_path'=>'/tenants/service-1-other/service-5/public','data_path'=>'/tenants/service-1-other/service-5/data'];$reject($f);
    },
    'Historical names cannot rebind overlap panel duplicate or hide worker paths' => static function() use($fixture,$reject): void {
        foreach ([['site.other.invalid'],['site.control.invalid'],['x.customer.invalid','x.customer.invalid'],[],['SITE.customer.invalid']] as $hosts) { $f=$fixture();$f[2][0]=['service_id'=>1,'customer_id'=>2,'mode'=>'held','hosts'=>$hosts];$reject($f); }
        $f=$fixture();$f[2][0]=['service_id'=>1,'customer_id'=>2,'mode'=>'held','hosts'=>['site.customer.invalid','alias.customer.invalid'],'public_path'=>'/tenants/service-1/public'];$reject($f);
        $f=$fixture();$f[2][0]['mode']='active';$reject($f);
    },
    'Pure identities reject coercion even from a weak PHP callsite' => static function(): void {
        foreach (['true',"'1'",'1.0'] as $bad) {
            test_assert_throws(static fn()=>eval('declare(strict_types=0); return new \\App\\Hosting\\ApacheRenderTarget('.$bad.',2,"/tenants/service-1/public","/tenants/service-1/data");'),RuntimeException::class);
        }
    },
    'Default placeholder is outside accepted panel tenant and tombstone grammar' => static function() use($fixture,$render,$reject): void {
        $f=$fixture();test_assert_true(str_contains($render($f)['fragments']['000-deny.conf'],'ServerName localhost'));
        $f[0]['panel_host']='localhost';$reject($f);
        $f=$fixture();$f[1][0]['domain_name']='localhost';$reject($f);
        $f=$fixture();$f[1]=[];$f[2]=[['service_id'=>1,'customer_id'=>2,'mode'=>'held','hosts'=>['localhost']]];$reject($f);
        // The formerly colliding dotted placeholder is now an ordinary explicit host.
        $f=$fixture();$f[0]['panel_host']='unmatched.invalid';
        test_assert_same(1,substr_count(implode('',$render($f)['fragments']),'ServerName unmatched.invalid'));
    },
    'Candidate limits bound inventory route count and historical sets' => static function() use($fixture,$reject): void {
        $f=$fixture();$f[1][0]['status']=str_repeat('x',65);$reject($f);
        $f=$fixture();$f[1]=array_fill(0,10001,$f[1][0]);$reject($f);
        $f=$fixture();$f[2]=array_fill(0,10001,$f[2][0]);$reject($f);
        $f=$fixture();$f[1]=[];$f[2]=[['service_id'=>1,'customer_id'=>2,'mode'=>'retired','hosts'=>array_map(static fn($i)=>'h'.$i.'.customer.invalid',range(1,101))]];$reject($f);
    },
];
