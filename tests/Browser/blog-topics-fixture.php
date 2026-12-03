<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/BlogTopicFixture.php';

$f = new Tests\Support\BlogTopicFixture();
$ids = [];
try {
    if (!in_array('--empty',$argv,true)) {
        $ids['garden']=$f->planned('Garden & Guide','2030-04-10T09:00','America/New_York','Garden');
        $ids['workshop']=$f->planned('Workshop how-to','2030-04-11T09:00','UTC','Workshop');
        $ids['unclassified']=$f->draft('Unclassified notes','');
        $ids['lower']=$f->draft('Lowercase garden','garden');
        $f->approval($ids['garden']);
    }
    echo json_encode(['ready'=>true,'ids'=>$ids,'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
    while (($line=fgets(STDIN)) !== false) {
        $input=json_decode($line,true,64,JSON_THROW_ON_ERROR);
        if (isset($input['control'])) {
            switch ($input['control']) {
                case 'peer':
                    $f->app->blog()->saveDraft(1,10,$ids['garden'],['title'=>'Peer saved garden','body'=>'Peer saved text','category'=>'Garden'],1,1);
                    break;
                case 'fail-audit':
                    $f->pdo->exec("CREATE TRIGGER topic_browser_fail BEFORE INSERT ON audit_logs WHEN NEW.action='blog.draft_topics_organized' BEGIN SELECT RAISE(ABORT,'PRIVATE-TOPIC-ERROR'); END");
                    break;
                case 'foreign': $f->actor=2; break;
                case 'signed-out': $f->actor=null; break;
                case 'revoked': $f->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20'); break;
                case 'busy':
                    $content=$f->app->blog()->workspace(1,10,$ids['garden'])['article']['content'];
                    $insert=$f->pdo->prepare('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(?,1,?,NOW())');
                    $f->pdo->beginTransaction();
                    for ($n=1;$n<=53;$n++) {
                        $f->pdo->exec('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(20,1,NOW(),NOW())');
                        $content['title']='Bulk article '.$n;$content['category']=sprintf('Topic %03d',$n);
                        $insert->execute([(int)$f->pdo->lastInsertId(),json_encode($content,JSON_THROW_ON_ERROR)]);
                    }
                    $f->pdo->commit();
                    break;
                default: throw new RuntimeException('Unknown synthetic topic control');
            }
            echo json_encode(['controlled'=>true,'ids'=>$ids,'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
            continue;
        }
        parse_str($input['body']??'',$form);
        $response=$f->request($input['method']??'GET',$input['url'],$form,['HTTP_ACCEPT'=>$input['accept']??'']);
        echo json_encode(['response'=>$response,'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
    }
} finally { $f->close(); }
