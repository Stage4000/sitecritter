<?php

declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Support/BlogStructuredBodyFixture.php';
set_error_handler(static function($level,$message,$file,$line){if(error_reporting()&$level)throw new ErrorException($message,0,$level,$file,$line);return false;});
$f=new Tests\Support\BlogStructuredBodyFixture();
try {
    echo "{\"ready\":true}\n";
    while(($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if(isset($input['peer'])) {
            $current=$f->app->blog()->workspace(1,10,1)['article'];$copy=$current['content'];
            $copy['title']='Peer saved article';$copy['body']['blocks'][1]['text']='Peer saved words must stay';
            $f->app->blog()->saveDraft(1,10,1,$copy,$current['revision'],1);
        }
        if(($input['failAudit']??null)===true)$f->pdo->exec("CREATE TRIGGER IF NOT EXISTS body_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'fixture audit failure'); END");
        if(($input['failAudit']??null)===false)$f->pdo->exec('DROP TRIGGER IF EXISTS body_audit_failure');
        if(($input['missingPhoto']??null)===true && is_file($f->image))unlink($f->image);
        if(($input['missingPhoto']??null)===false)file_put_contents($f->image,Tests\Support\BlogStructuredBodyFixture::photoBytes());
        if(($input['revoke']??null)===true)$f->pdo->exec('DELETE FROM user_roles WHERE user_id=1');
        if(($input['revoke']??null)===false)$f->pdo->exec('INSERT OR IGNORE INTO user_roles VALUES(1,1)');
        if(($input['seed']??false)===true)$f->dispatch('POST','/services/10/articles/new',$f->input());
        if(($input['magazineSeed']??false)===true) {
            for($id=1;$id<=3;$id++) {
                $form=array_replace($f->input(),['title'=>'Magazine story '.$id,'slug'=>'magazine-story-'.$id,'asset_id'=>'1','alt_text'=>'Authored cover '.$id]);
                $created=$f->dispatch('POST','/services/10/articles/new',$form);
                test_assert_same(302,$created['status']);test_assert_same('/services/10/articles/'.$id,$created['headers']['Location']);
            }
        }
        if(($input['chronicleSeed']??false)===true) {
            foreach([
                ['The workshop behind every repair','workshop-repair',true],
                ['A field guide to choosing materials','materials-field-guide',false],
                ['What clients ask before we start','before-we-start',true],
            ] as [$title,$slug,$cover]) {
                $form=array_replace($f->input(),['title'=>$title,'slug'=>$slug,
                    'summary'=>'An original story about the decisions behind our work.',
                    'asset_id'=>$cover?'1':'','alt_text'=>$cover?'A close view of the workshop':'']);
                $created=$f->dispatch('POST','/services/10/articles/new',$form);
                test_assert_same(302,$created['status']);
            }
        }
        if (($input['seedVersionPhotoCases'] ?? false) === true) {
            foreach ([[true,false],[false,true],[true,true],[false,false]] as $index => [$cover,$inline]) {
                $id=$index+1;
                $document=Tests\Support\BlogStructuredBodyFixture::document();
                if (!$inline) {
                    $document['blocks']=array_values(array_filter($document['blocks'], static fn (array $block): bool => $block['type']!=='image'));
                }
                $form=array_replace($f->input($document),['title'=>'Photo recovery case '.$id,'slug'=>'photo-recovery-'.$id,
                    'asset_id'=>$cover?'1':'','alt_text'=>$cover?'Saved cover':'']);
                test_assert_same(302,$f->dispatch('POST','/services/10/articles/new',$form)['status']);
                $current=$f->app->blog()->workspace(1,10,$id)['article'];
                $copy=$current['content'];$copy['title']='Later draft '.$id;
                $f->app->blog()->saveDraft(1,10,$id,$copy,$current['revision'],1);
            }
            $f->pdo->exec('DELETE FROM website_assets WHERE id=1 AND website_id=20');
        }
        $url=parse_url($input['path']??'/services/10/articles/new');parse_str($url['query']??'',$query);$body=$input['form']??[];
        if(isset($input['postData']))parse_str($input['postData'],$body);
        $upload='/uploads/service-10/'.basename($f->image);
        if($url['path']===$upload) {
            $response=['status'=>is_file($f->image)?200:404,'headers'=>['Content-Type'=>'image/png'],'body'=>is_file($f->image)?file_get_contents($f->image):''];
        } else $response=$f->dispatch($input['method']??'GET',$url['path'],$body,$query,$input['headers']??[]);
        $binary=str_starts_with($response['headers']['Content-Type']??'','image/');
        if($binary){$response['binary']=base64_encode($response['body']);$response['body']='';}
        $response['state']=$f->state();
        $response['selected']=$f->source->blog->selectedDelivery(1,10);
        if($response['selected']!==null){$response['selected']['files']=array_map('base64_encode',$response['selected']['files']);$response['selected']['encoding']='base64';}
        echo json_encode($response,JSON_THROW_ON_ERROR),"\n";
    }
} finally {$f->close();restore_error_handler();}
