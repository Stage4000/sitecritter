<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/Fixtures/PaidMemberWorkspace.php';

/** Actual routed screens, with positive effects confined to a disposable SQLite fixture. */
function screenshot_paid_member_screens(): array
{
    $directory=sys_get_temp_dir().'/sc-paid-screens-'.bin2hex(random_bytes(8));mkdir($directory,0700);file_put_contents($directory.'/.paid-member-workspace','synthetic');
    $session=$_SESSION??[];$requestUri=$_SERVER['REQUEST_URI']??null;
    $_SESSION=['_paid_fixture_owner'=>1,'_csrf_token'=>'paid-member-screens'];
    $routes=[];$states=[];$base='/services/10/paid-access/members';
    $hidden=static function(string$html,string$name):string{preg_match('/name="'.preg_quote($name,'/').'" value="([^"]*)"/',$html,$match);return html_entity_decode($match[1]??'',ENT_QUOTES,'UTF-8');};
    try{
        paid_member_browser_seed($directory);$app=paid_member_browser_app($directory,'https://panel.example.test');
        $send=static fn(string$method,string$path,array$body=[]):array=>paid_member_browser_dispatch($app,$method,$path,$body);
        $screen=static function(array$response,string$view):array{if($response['status']!==200){throw new RuntimeException('Paid member screenshot route failed: '.$response['status']);}return['view'=>'customer/'.$view,'role'=>'customer','html'=>$response['body']];};
        $index=$send('GET',$base);$routes['/services/{id}/paid-access/members']=$screen($index,'paid-members-index');
        $create=$send('POST',$base,['_csrf'=>'paid-member-screens','action'=>'create','name'=>'Morgan Green','site_token'=>$hidden($index['body'],'site_token'),'operation'=>str_repeat('a',32)]);
        if($create['status']!==303){throw new RuntimeException('Paid member screenshot creation failed.');}$path=$create['headers']['Location'];
        $states['members-populated']=$screen($send('GET',$base),'paid-members-index');
        $routes['/services/{id}/paid-access/members/{memberId}']=$screen($send('GET',$path),'paid-member-detail');
        $routes['/services/{id}/paid-access/members/{memberId}/access']=$screen($send('GET',$path.'/access'),'paid-member-choices');
        $changes=[['kind'=>'page','id'=>100,'generation'=>1,'action'=>'grant','days'=>7,'revision'=>null],['kind'=>'pdf','id'=>101,'generation'=>0,'action'=>'grant','days'=>0,'revision'=>null]];
        $review=$send('POST',$path.'/access',['_csrf'=>'paid-member-screens','action'=>'review','changes'=>$changes]);$states['member-access-review']=$screen($review,'paid-member-review');
        $saved=$send('POST',$path.'/access',['_csrf'=>'paid-member-screens','action'=>'confirm','changes'=>$changes,'fingerprint'=>$hidden($review['body'],'fingerprint'),'operation'=>str_repeat('b',32),'confirmed'=>'1']);
        if($saved['status']!==303){throw new RuntimeException('Paid member screenshot access failed.');}
        $states['member-access-saved']=$screen($send('GET',$path),'paid-member-detail');
        $codeReview=$send('GET',$path.'/code');$routes['/services/{id}/paid-access/members/{memberId}/code']=$screen($codeReview,'paid-member-code');
        $code=$send('POST',$path.'/code',['_csrf'=>'paid-member-screens','action'=>'issue_code','fingerprint'=>$hidden($codeReview['body'],'fingerprint'),'operation'=>str_repeat('c',32)]);$states['member-code-shown']=$screen($code,'paid-member-code');
        $states['member-code-replacement']=$screen($send('GET',$path.'/code'),'paid-member-code');
        $remove=$send('GET',$path.'/remove');$routes['/services/{id}/paid-access/members/{memberId}/remove']=$screen($remove,'paid-member-remove');
        $app->db()->pdo()->exec("CREATE TRIGGER paid_screen_fail BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(FAIL,'synthetic');END");
        $unknown=$send('POST',$path.'/remove',['_csrf'=>'paid-member-screens','action'=>'remove','fingerprint'=>$hidden($remove['body'],'fingerprint'),'operation'=>str_repeat('d',32),'confirmed'=>'1']);
        if($unknown['status']!==503){throw new RuntimeException('Paid member screenshot recovery failed.');}$states['member-unknown']=['view'=>'customer/paid-member-recovery','role'=>'customer','html'=>$unknown['body']];
        $app->db()->pdo()->exec('DROP TRIGGER paid_screen_fail');
        $removed=$send('POST',$path.'/remove',['_csrf'=>'paid-member-screens','action'=>'remove','fingerprint'=>$hidden($remove['body'],'fingerprint'),'operation'=>str_repeat('d',32),'confirmed'=>'1']);
        if($removed['status']!==303){throw new RuntimeException('Paid member screenshot removal failed.');}$states['member-removed']=$screen($send('GET',$path),'paid-member-detail');
        $denied=$send('GET','/services/11/paid-access/members');if($denied['status']!==404){throw new RuntimeException('Paid member screenshot denial failed.');}$states['members-unavailable']=['view'=>'customer/paid-members-unavailable','role'=>'customer','html'=>$denied['body']];
        return ['routes'=>$routes,'states'=>$states];
    }finally{foreach(glob($directory.'/*')?:[]as$file){unlink($file);}unlink($directory.'/.paid-member-workspace');rmdir($directory);$_SESSION=$session;if($requestUri===null){unset($_SERVER['REQUEST_URI']);}else{$_SERVER['REQUEST_URI']=$requestUri;}}
}
