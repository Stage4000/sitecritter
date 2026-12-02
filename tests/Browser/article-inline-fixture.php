<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/BlogDraftInlineFixture.php';
[$fixture,$app,$pdo]=blog_inline_fixture();
try {
    $state=static fn():array=>[
        'article'=>$pdo->query('SELECT * FROM website_articles WHERE id=1')->fetch(PDO::FETCH_ASSOC),
        'content'=>json_decode($pdo->query('SELECT content_json FROM website_article_revisions WHERE article_id=1 ORDER BY revision DESC LIMIT 1')->fetchColumn(),true),
        'revisions'=>(int)$pdo->query('SELECT COUNT(*) FROM website_article_revisions')->fetchColumn(),
        'audits'=>(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.draft_saved'")->fetchColumn(),
        'plans'=>$pdo->query('SELECT * FROM website_blog_publication_plans')->fetchAll(PDO::FETCH_ASSOC),
        'published'=>hash_file('sha256',$fixture->root.'/published/synthetic-live.html'),
        'session'=>$_SESSION,
    ];
    echo json_encode(['ready'=>true,'state'=>$state()],JSON_THROW_ON_ERROR)."\n";
    while (($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if (isset($input['control'])) {
            switch ($input['control']) {
                case 'peer': $app->blog()->saveDraft(1,10,1,['title'=>'Peer saved article','body'=>'Peer body'],(int)$pdo->query('SELECT revision FROM website_articles WHERE id=1')->fetchColumn(),1);break;
                case 'signed-out': $app->identity->current=null;break;
                case 'admin': $app->identity->current=['id'=>1,'customer_id'=>1,'roles'=>['admin']];break;
                case 'other-customer': $app->identity->current=['id'=>2,'customer_id'=>2,'roles'=>['customer']];break;
                case 'revoked': $pdo->exec('UPDATE websites SET builder_enrolled=0');break;
                case 'moved': $pdo->exec('UPDATE services SET customer_id=2');break;
                case 'fail-audit': $pdo->exec("CREATE TRIGGER reject_inline_article BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'PRIVATE-DB-DETAIL'); END");break;
                default: throw new RuntimeException('Unknown fixture control');
            }
            echo json_encode(['controlled'=>true,'state'=>$state()],JSON_THROW_ON_ERROR)."\n";continue;
        }
        $_SERVER['REQUEST_URI']=$input['path'];
        $response=$app->router()->dispatch(new App\Http\Request($input['method']??'GET',$input['path'],[],$input['form']??[],'',$input['headers']??[]),$app);
        echo json_encode(blog_inline_response($response)+['state'=>$state()],JSON_THROW_ON_ERROR)."\n";
    }
} finally {$fixture->cleanup();}
