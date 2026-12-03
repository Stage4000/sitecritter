<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/BlogDraftInlineFixture.php';
[$fixture,$app,$pdo]=blog_inline_fixture();
try{
    $app->blog()->saveDraft(1,10,1,['title'=>'Reusable guide','slug'=>'reusable-guide','body'=>'Reusable saved body',
        'summary'=>'Reusable summary','category'=>'Workshop','author_name'=>'Saved author','asset_id'=>'1','alt_text'=>'Saved photo'],1,1);
    $app->router()->get('/services/{id}/articles/{articleId}/versions/{version}',[App\Controllers\BlogController::class,'version']);
    $state=static fn():array=>['articles'=>$pdo->query('SELECT * FROM website_articles')->fetchAll(PDO::FETCH_ASSOC),
        'revisions'=>$pdo->query('SELECT * FROM website_article_revisions')->fetchAll(PDO::FETCH_ASSOC),
        'plans'=>$pdo->query('SELECT * FROM website_blog_publication_plans')->fetchAll(PDO::FETCH_ASSOC),
        'public'=>hash_file('sha256',$fixture->root.'/published/synthetic-live.html')];
    echo json_encode(['ready'=>true,'state'=>$state()],JSON_THROW_ON_ERROR)."\n";
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if(isset($input['control'])){
            if($input['control']==='missing-photo')$pdo->exec('DELETE FROM website_assets WHERE id=1');
            elseif($input['control']==='peer')$app->blog()->saveDraft(1,10,1,['title'=>'Peer current article','body'=>'Peer later saved text'],2,1);
            else throw new RuntimeException('Unknown synthetic control');
            echo json_encode(['state'=>$state()],JSON_THROW_ON_ERROR)."\n";continue;
        }
        parse_str((string)parse_url($input['url'],PHP_URL_QUERY),$query);parse_str($input['body']??'',$form);
        $path=(string)parse_url($input['url'],PHP_URL_PATH);$_SERVER['REQUEST_URI']=$input['url'];
        $response=$app->router()->dispatch(new App\Http\Request($input['method'],$path,$query,$form,'',['HTTP_ACCEPT'=>$input['accept']??'']),$app);
        echo json_encode(['response'=>blog_inline_response($response),'state'=>$state()],JSON_THROW_ON_ERROR)."\n";
    }
}finally{$fixture->cleanup();}
