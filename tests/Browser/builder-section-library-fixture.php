<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/BuilderSectionLibraryFixture.php';
// Node can supply stdin as a socket. Building a large page with the keyboard
// may leave it idle beyond PHP's default 60s. Let the 180s test deadline win.
stream_set_timeout(STDIN, 210);
$fixture=new Tests\Support\BuilderSectionLibraryFixture();
try {
    echo json_encode(['ready'=>true,'home'=>$fixture->source->source->homePageId,'contact'=>$fixture->source->source->contactPageId,'photo'=>$fixture->photoUrl],JSON_THROW_ON_ERROR)."\n";flush();
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);
        if(array_key_exists('actor',$input))$fixture->identity->actor=$input['actor'];
        if(isset($input['control']))switch($input['control']){
            case 'external_image':
                $json = $fixture->pdo->query('SELECT r.content_json FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id WHERE p.id=1')->fetchColumn();
                $schema = json_decode((string) $json, true, 32, JSON_THROW_ON_ERROR);
                $schema['sections'][0]['items'][0]['image_url'] = 'https://external.example.test/synthetic.png';
                $fixture->app->builder()->saveDraft(1, 10, 1, [
                    'title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                    'block_stack_json' => json_encode($schema['sections'], JSON_THROW_ON_ERROR),
                ], 1);
                break;
            case 'card_tone':
                $tone=$input['tone']??null;if(!in_array($tone,['light','tint'],true))throw new LogicException('Invalid synthetic card tone.');
                $json=$fixture->pdo->query('SELECT r.content_json FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id WHERE p.id=1')->fetchColumn();$schema=json_decode((string)$json,true,32,JSON_THROW_ON_ERROR);$schema['sections'][0]['style']['tone']=$tone;
                $fixture->app->builder()->saveDraft(1,10,1,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($schema['sections'],JSON_THROW_ON_ERROR)],1);break;
            case 'long_heading':
                $heading=str_repeat('😀',20).str_repeat('界',50).str_repeat('x',50);
                $raw=$fixture->pdo->query('SELECT r.content_json FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id WHERE p.id=1')->fetchColumn();$schema=json_decode((string)$raw,true,32,JSON_THROW_ON_ERROR);$schema['sections'][0]['heading']=$heading;
                $fixture->app->builder()->saveDraft(1,10,1,['title'=>'Home','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($schema['sections'],JSON_THROW_ON_ERROR)],1);break;
            case 'delete_photo':unlink($fixture->photo);break;
            case 'restore_photo':file_put_contents($fixture->photo,$fixture::photoBytes());break;
            case 'support_null':$_SESSION[App\Services\CustomerSupportGrants::SESSION_KEY]=null;break;
            case 'clear_support':unset($_SESSION[App\Services\CustomerSupportGrants::SESSION_KEY]);break;
            case 'revoke_role':$fixture->pdo->exec('DELETE FROM user_roles WHERE user_id=1');break;
            case 'fill_stack':$schema=['version'=>2,'sections'=>array_fill(0,30,['type'=>'content','heading'=>'Existing content','body'=>'Keep this text.'])];$q=$fixture->pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=(SELECT current_revision_id FROM website_pages WHERE id=?)');$q->execute([json_encode($schema,JSON_THROW_ON_ERROR),$fixture->source->source->contactPageId]);break;
            default:throw new LogicException('Unknown isolated library control.');
        }
        if(isset($input['photo'])){$result=['status'=>is_file($fixture->photo)?200:404,'headers'=>['Content-Type'=>'image/png'],'body'=>is_file($fixture->photo)?file_get_contents($fixture->photo):''];}
        elseif(isset($input['public'])){$publication=new App\Services\BuilderRedirectPublication($fixture->app);$response=(new App\Hosting\CheckedBuilderReleaseHttp($publication))->respond(1,10,'site.customer-1.invalid',$input['method']??'GET',$input['path']??'/');$result=['status'=>(new ReflectionProperty(App\Http\Response::class,'status'))->getValue($response),'headers'=>(new ReflectionProperty(App\Http\Response::class,'headers'))->getValue($response),'body'=>(new ReflectionProperty(App\Http\Response::class,'body'))->getValue($response)];}
        else{$url=parse_url($input['path']??'/services/10/builder/sections');parse_str($url['query']??'',$query);$body=$input['form']??[];if(isset($input['formEncoded']))parse_str($input['formEncoded'],$body);$result=$fixture->dispatch($input['method']??'GET',$url['path'],$body,$query,$input['headers']??[]);}
        $result['bodyBase64']=base64_encode((string)$result['body']);unset($result['body']);$result['state']=$fixture->snapshot();echo json_encode($result,JSON_THROW_ON_ERROR)."\n";flush();
    }
    if (stream_get_meta_data(STDIN)['timed_out'] ?? false) {
        throw new RuntimeException('Timed out waiting for the section library browser driver.');
    }
}finally{$fixture->close();}
