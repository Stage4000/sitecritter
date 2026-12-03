<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/BlogPlannerFixture.php';

$f=new Tests\Support\BlogPlannerFixture();
$ids=[];
try {
    if (!in_array('--empty',$argv,true)) {
        $ids['garden']=$f->planned('Garden & Guide','2030-04-10T09:00','America/New_York','Garden');
        $ids['workshop']=$f->planned('Workshop how-to','2030-04-11T09:00');
        $ids['unplanned']=$f->draft('Unplanned & notes','Garden');
        $ids['stale']=$f->planned('Stale plan','2030-04-12T09:00');
        $f->app->blog()->saveDraft(1,10,$ids['stale'],['title'=>'Newer saved draft','body'=>'Current version','category'=>'Workshop'],1,1);
        $ids['cancelled']=$f->planned('Cancelled plan','2030-04-13T09:00');
        $f->app->blog()->cancelPublicationPlan(1,10,$ids['cancelled'],1,1);
        $ids['past']=$f->planned('Past plan','2030-04-02T09:00');
        $f->approval($ids['garden']);
    }
    $f->clock=new DateTimeImmutable('2030-04-05T12:00:00Z');
    echo json_encode(['ready'=>true,'ids'=>$ids,'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,64,JSON_THROW_ON_ERROR);
        if(isset($input['control'])){
            switch($input['control']){
                case 'peer':$f->app->blog()->saveDraft(1,10,$ids['garden'],['title'=>'Peer current garden','body'=>'Saved by another tab','category'=>'Garden'],1,1);break;
                case 'fail-audit':$f->pdo->exec("CREATE TRIGGER planner_browser_failure BEFORE INSERT ON audit_logs WHEN NEW.action='blog.publication_plans_shifted' BEGIN SELECT RAISE(ABORT,'PRIVATE-PLANNER-ERROR'); END");break;
                case 'signed-out':$f->actor=null;break;
                case 'foreign':$f->actor=2;break;
                case 'revoked':$f->pdo->exec('UPDATE websites SET builder_enrolled=0');break;
                case 'dst':
                    $f->clock=new DateTimeImmutable('2030-01-01T00:00:00Z');
                    $ids['gap']=$f->planned('Clock gap plan','2030-03-03T02:30','America/New_York');
                    $ids['fold']=$f->planned('Clock fold plan','2030-10-27T01:30','America/New_York');
                    break;
                case 'busy':
                    $template=$f->app->blog()->workspace(1,10,$ids['garden'])['article']['content'];
                    $revision=$f->pdo->prepare('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(?,1,?,NOW())');
                    $plan=$f->pdo->prepare("INSERT INTO website_blog_publication_plans VALUES(?,1,1,'2030-04-20T09:00','UTC','2030-04-20 09:00:00',0)");
                    $f->pdo->beginTransaction();
                    for($n=1;$n<=101;$n++){
                        $f->pdo->exec('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(20,1,NOW(),NOW())');
                        $id=(int)$f->pdo->lastInsertId();$template['title']='Bulk plan '.$n;$template['slug']='bulk-'.$n;
                        $revision->execute([$id,json_encode($template,JSON_THROW_ON_ERROR)]);$plan->execute([$id]);
                    }
                    $f->pdo->commit();break;
                default:throw new RuntimeException('Unknown synthetic control');
            }
            echo json_encode(['controlled'=>true,'ids'=>$ids,'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
            continue;
        }
        parse_str($input['body']??'',$form);
        $response=$f->request($input['method']??'GET',$input['url'],$form,['HTTP_ACCEPT'=>$input['accept']??'']);
        echo json_encode(['response'=>$response,'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
    }
}finally{$f->close();}
