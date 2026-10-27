<?php
declare(strict_types=1);
// Pure candidate source only: no Application, database, native services or writes.
$source=dirname(__DIR__,2).'/src/Hosting/';
foreach (['RuntimeTarget.php','ApacheSiteConfig.php','ApacheRenderTarget.php','ApacheAdmissionConfig.php','ApacheFrontendCandidate.php'] as $name) { require_once $source.$name; }
if (count($argv)!==2||!is_dir($argv[1])||realpath($argv[1])!==$argv[1]||is_link($argv[1])) { fwrite(STDERR,"Owned fixture directory required.\n");exit(64); }
$root=$argv[1];$hosts=[1=>'site.customer-one.invalid',2=>'site.customer-two.invalid',3=>'held.customer-three.invalid'];
$panel='panel.control.invalid';$renderer=new App\Hosting\ApacheFrontendCandidate();
$profile=['version'=>1,'generation'=>7,'panel_host'=>$panel,'panel_public'=>$root.'/panel/public','panel_socket'=>'/run/sitecritter-panel/control.sock'];
$row=static fn(int $id): array=>['domain_name'=>$hosts[$id],'service_id'=>$id,'customer_id'=>$id+1,'status'=>'dns_ready','is_primary'=>1];
$admission=static fn(int $id): array=>['service_id'=>$id,'customer_id'=>$id+1,'mode'=>'admission','public_path'=>$root.'/sites/service-'.$id.'/public','data_path'=>$root.'/sites/service-'.$id.'/data'];
$held=static fn(int $id,string $mode='held'): array=>['service_id'=>$id,'customer_id'=>$id+1,'mode'=>$mode,'hosts'=>[$hosts[$id]]];
$stages=[];
$stages['full']=$renderer->render($profile,[$row(1),$row(2),$row(3)],[$admission(1),$admission(2),$held(3)]);
$profile['generation']++;
$stages['held']=$renderer->render($profile,[$row(1),$row(2),$row(3)],[$held(1),$admission(2),$held(3,'retired')]);
$profile['generation']++;
$stages['retired']=$renderer->render($profile,[],[$held(1,'retired'),$held(2,'retired'),$held(3,'retired')]);
$profile['generation']++;
$stages['empty']=$renderer->render($profile,[],[]);
$profile['generation']++;
$rebound=$admission(4);$domain=$row(1);$domain['service_id']=4;$domain['customer_id']=5;
$stages['rebound']=$renderer->render($profile,[$domain],[$rebound]);
$target=App\Hosting\RuntimeTarget::fromService(['id'=>1,'customer_id'=>2,'service_type'=>'website_hosting'],$root.'/sites');
$positive=(new App\Hosting\ApacheAdmissionConfig())->render($target,[$row(1)],$panel,'active',true);
echo json_encode(['version'=>1,'scope'=>'disabled-multivhost-source-fixture','panel'=>$panel,'hosts'=>$hosts,'stages'=>$stages,'positive_control'=>$positive],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
