<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require_once dirname(__DIR__).'/Support/MediaDescriptionsFixture.php';
if(PHP_SAPI==='cli-server'){
    $root=getenv('SC_MEDIA_DESCRIPTION_ROOT');$origin=getenv('SC_MEDIA_DESCRIPTION_ORIGIN');
    if(!is_string($root)||!is_string($origin)||!preg_match('~^http://127\.0\.0\.1:[0-9]+$~D',$origin)||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'||($_SERVER['HTTP_HOST']??'')!==substr($origin,7)){http_response_code(404);exit;}
    $app=MediaDescriptionsFixture::open($root,$origin);$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    $assets=['app.css','panel-product.css','media-library.css','media-descriptions.css', 'media-descriptions-edit.js','media-picker.js','block-studio.css','block-studio.js','builder-draft-save.js','article-draft.js','sitecritter-guide-mascot.webp'];
    if(is_string($path)&&((str_starts_with($path,'/assets/')&&in_array(substr($path,8),$assets,true))||$path==='/assets/scenes/sitecritter-media-scene-v1-640.webp')){header('Content-Type: '.(str_ends_with($path,'.css')?'text/css':(str_ends_with($path,'.js')?'text/javascript':'image/webp')));readfile(dirname(__DIR__,2).'/public'.$path);exit;}
    if($path==='/favicon.ico'){http_response_code(204);exit;}
    session_start();$request=App\Http\Request::capture();$router=(static fn()=> (require dirname(__DIR__,2).'/bootstrap/app.php')->router())();$router->dispatch($request,$app)->send();exit;
}
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$fixture=new MediaDescriptionsFixture();$process=null;$pipes=[];
try{
    $socket=stream_socket_server('tcp://127.0.0.1:0',$number,$message);if($socket===false)throw new RuntimeException('Cannot reserve private fixture port.');$address=stream_socket_get_name($socket,false);fclose($socket);$origin='http://'.$address;
    $environment=['PATH'=>(string)getenv('PATH'),'LANG'=>'C.UTF-8','TZ'=>'UTC','SC_MEDIA_DESCRIPTION_ROOT'=>$fixture->root,'SC_MEDIA_DESCRIPTION_ORIGIN'=>$origin];
    $process=proc_open([PHP_BINARY,'-d','display_errors=stderr','-d','log_errors=0','-d','session.save_path='.$fixture->root.'/sessions','-S',$address,__FILE__],[['pipe','r'],['file',$fixture->root.'/description-http-output.log','a'],['file',$fixture->root.'/description-http-error.log','a']],$pipes,null,$environment);
    if(!is_resource($process))throw new RuntimeException('Cannot start private fixture HTTP process.');$ready=false;for($attempt=0;$attempt<100;$attempt++){$connection=@stream_socket_client('tcp://'.$address,$error,$reason,.1);if(is_resource($connection)){fclose($connection);$ready=true;break;}if(!proc_get_status($process)['running'])break;usleep(20000);}if(!$ready)throw new RuntimeException('Private fixture HTTP process did not become ready.');
    echo json_encode(['ready'=>true,'origin'=>$origin,'database'=>'sqlite'],JSON_THROW_ON_ERROR)."\n";flush();
    while(($line=fgets(STDIN))!==false){$command=json_decode($line,true,32,JSON_THROW_ON_ERROR);$result=null;
        switch($command['op']??''){
            case 'seed':$result=$fixture->seed($command['name']??'Workshop.webp',$command['description']??'Original workshop description.',(int)($command['service']??10));break;
            case 'state':$result=$fixture->state();break;
            case 'drift':$id=filter_var($command['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$text=$command['description']??null;if($id===false||!is_string($text)||strlen($text)>1020)throw new LogicException('Invalid synthetic description drift.');$q=$fixture->pdo->prepare('UPDATE website_assets SET alt_text=? WHERE id=? AND website_id=20');$q->execute([$text,$id]);break;
            case 'remove-file':$id=filter_var($command['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$q=$fixture->pdo->prepare('SELECT public_path FROM website_assets WHERE id=? AND website_id=20');$q->execute([$id]);$path=$q->fetchColumn();if(!is_string($path)||!preg_match('~^/uploads/service-10/[a-f0-9]+\.webp$~D',$path))throw new LogicException('Unknown owned fixture image.');unlink($fixture->root.$path);break;
            case 'audit-fault':$fixture->pdo->exec(!empty($command['enabled'])?"CREATE TRIGGER reject_description_audit BEFORE INSERT ON audit_logs WHEN NEW.action='media.descriptions_recorded' BEGIN SELECT RAISE(ABORT,'synthetic');END":'DROP TRIGGER reject_description_audit');break;
            case 'commit-fault':file_put_contents($fixture->root.'/commit-fault','1');break;
            case 'revoke-role':$fixture->pdo->exec('DELETE FROM user_roles WHERE user_id=7');break;
            default:throw new LogicException('Unknown isolated description fixture control.');
        }
        echo json_encode(['result'=>$result],JSON_THROW_ON_ERROR)."\n";flush();
    }
}finally{
    if(is_resource($process)){if(isset($pipes[0])&&is_resource($pipes[0]))fclose($pipes[0]);proc_terminate($process);proc_close($process);}
    $log=$fixture->root.'/description-http-error.log';if(is_file($log)&&preg_match('/PHP (?:Warning|Fatal|Parse|Notice)/',(string)file_get_contents($log)))fwrite(STDERR,(string)file_get_contents($log));$fixture->cleanup();
}
