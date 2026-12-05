<?php

declare(strict_types=1);

use App\Services\ForumThreadConflict;
use App\Services\ForumThreadVersions;
use App\Services\ForumReplyService;
use App\Services\ForumWritePermissionChanged;
use Tests\Support\ForumPublicationFixture;

require_once dirname(__DIR__).'/Support/ForumWorkspaceFixture.php';
require_once dirname(__DIR__).'/Support/ForumPublicationFixture.php';

function forum_versions_case(callable $work, ?PDO $pdo=null):void
{
    $session=$_SESSION??[];
    try {
        $_SESSION=['_csrf_token'=>'version-test'];
        $auth=forum_fixture_auth();$app=forum_fixture($auth,$pdo);$pdo=$app->db()->pdo();forum_reply_fixture_schema($pdo);
        $app->forumCategories()->save(1,10,1,null,null,'General','');
        $app->forumCategories()->save(1,10,1,null,null,'Destination','');
        $app->forumThreads()->create(1,10,1,1,1,'Original <opening>',"Original message & evidence\nSecond line",str_repeat('a',32));
        $work($app,$pdo,new ForumThreadVersions($app),forum_fixture_dispatch($app),$auth);
    } finally {$_SESSION=$session;}
}
function forum_versions_rows(PDO $pdo):array
{
    $result=[];
    foreach(['forum_threads','forum_thread_versions','audit_logs','forum_thread_reports','forum_report_decisions','forum_thread_replies','forum_reply_decisions'] as $table) {
        $result[$table]=$pdo->query('SELECT * FROM '.$table.' ORDER BY 1,2')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $result;
}
function forum_versions_fingerprint(string $html):string
{
    preg_match('/name="fingerprint" value="([a-f0-9]{64})"/',$html,$match);
    test_assert_true(isset($match[1]),'Restore review must carry the exact reviewed fingerprint.');return $match[1];
}
trait ForumVersionFaults
{
    public bool $failBegin=false;public string $failCommit='';public bool $failRollback=false;
    public function beginTransaction():bool {return $this->failBegin?false:parent::beginTransaction();}
    public function commit():bool {
        if($this->failCommit==='before') {return false;}
        $saved=parent::commit();if($this->failCommit==='after') {throw new RuntimeException('Unknown outcome.');}return $saved;
    }
    public function rollBack():bool {return $this->failRollback?false:parent::rollBack();}
}
if(class_exists('Pdo\\Sqlite')) {class ForumVersionFaultPdo extends Pdo\Sqlite {use ForumVersionFaults;}}
else {class ForumVersionFaultPdo extends PDO {use ForumVersionFaults;}}

return [
    'Opening versions route previews authored history and explicitly restores without changing replies or reports'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model,$send):void {
            (new ForumReplyService($app))->add(1,10,1,1,1,1,'Retained reply',str_repeat('b',32));
            $app->forumReports()->flag(1,10,1,1,1,1,'Opening needs review',str_repeat('c',32));
            $app->forumThreads()->save(1,10,1,1,1,1,'Replacement','Replacement message');
            $before=forum_versions_rows($pdo);
            [$status,$headers,$html]=$send('GET','/services/10/forum/threads/1',[],['view'=>'versions','version'=>'1']);
            test_assert_same(200,$status);test_assert_same('private, no-store',$headers['Cache-Control']);
            test_assert_true(str_contains($html,'Original &lt;opening&gt;'));test_assert_true(str_contains($html,'Original message &amp; evidence'));
            test_assert_true(!str_contains($html,'name="fingerprint"'));test_assert_same($before,forum_versions_rows($pdo));
            $input=['_csrf'=>'version-test','action'=>'review-version','source_revision'=>'1','thread_revision'=>'2','category_revision'=>'1'];
            [$status,,$html]=$send('POST','/services/10/forum/threads/1',$input);test_assert_same(200,$status);
            $input['action']='restore-version';$input['fingerprint']=forum_versions_fingerprint($html);
            test_assert_same(422,$send('POST','/services/10/forum/threads/1',$input)[0]);test_assert_same($before,forum_versions_rows($pdo));
            $input['confirm_restore']='1';[$status,$headers]=$send('POST','/services/10/forum/threads/1',$input);
            test_assert_same(303,$status);test_assert_same('/services/10/forum/threads/1?view=versions&version=3',$headers['Location']);
            $after=forum_versions_rows($pdo);test_assert_same('Original <opening>',$after['forum_threads'][0]['title']);
            test_assert_same("Original message & evidence\nSecond line",$after['forum_threads'][0]['body_text']);
            test_assert_same(3,$after['forum_threads'][0]['revision']);
            test_assert_same(1,$after['forum_thread_reports'][0]['thread_revision']);
            [$reportStatus,,$reportHtml]=$send('GET','/services/10/forum/reports/1');
            test_assert_same(200,$reportStatus);test_assert_true(str_contains($reportHtml,'Opening needs review'));
            test_assert_true(str_contains($reportHtml,'The thread has changed since this report was saved.'));
            foreach(['forum_thread_reports','forum_report_decisions','forum_thread_replies','forum_reply_decisions'] as $table) {test_assert_same($before[$table],$after[$table]);}
            test_assert_same($before['forum_thread_versions'],array_slice($after['forum_thread_versions'],0,2));
            test_assert_same('restored',$after['forum_thread_versions'][2]['mutation']);test_assert_same(1,$after['forum_thread_versions'][2]['source_revision']);
            test_assert_true(!str_contains(json_encode($after['audit_logs']),'Original message'));
            test_assert_same(409,$send('POST','/services/10/forum/threads/1',$input)[0]);test_assert_same($after,forum_versions_rows($pdo));
        });
    },
    'Opening version numbers survive lock move and category changes without restoring moderation state'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model):void {
            $app->forumThreads()->save(1,10,1,1,1,1,'Changed','Changed');
            $app->forumThreads()->setLocked(1,10,1,1,2,1,true);
            $app->forumThreads()->move(1,10,1,1,3,1,2,1);
            $review=$model->reviewRestore(1,10,1,1,1,4,1);
            $model->restore(1,10,1,1,1,4,1,$review['restoreFingerprint'],true);
            $thread=$app->forumThreads()->workspace(1,10,threadId:1)['thread'];
            test_assert_same(2,$app->forumThreads()->workspace(1,10,threadId:1)['category']['id']);test_assert_same(true,$thread['locked']);test_assert_same(5,$thread['revision']);
            test_assert_same(['created','edited','locked','moved','restored'],array_column(forum_versions_rows($pdo)['forum_thread_versions'],'mutation'));
            $app->forumCategories()->setArchived(1,10,1,2,1,true);
            test_assert_same(5,count($model->workspace(1,10,1,1)['versions']));
            test_assert_throws(fn()=>$model->reviewRestore(1,10,1,1,1,5,2),ForumThreadConflict::class);
            $app->forumThreads()->move(1,10,1,1,5,2,1,1);
            test_assert_same(6,$model->workspace(1,10,1,1)['currentVersion']['revision']);
        });
    },
    'Existing opening history begins with an honest current baseline only when a write succeeds'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model,$send):void {
            $pdo->exec("INSERT INTO forum_threads(id,category_id,create_key,title,body_text,revision) VALUES(50,1,'legacy','Legacy current','Legacy only known message',7)");
            $before=forum_versions_rows($pdo);$pdo->exec('PRAGMA query_only=ON');
            try {test_assert_same([],$model->workspace(1,10,1,50)['versions']);test_assert_same(200,$send('GET','/services/10/forum/threads/50',[],['view'=>'versions'])[0]);}
            finally {$pdo->exec('PRAGMA query_only=OFF');}
            test_assert_same($before,forum_versions_rows($pdo));
            test_assert_throws(fn()=>$app->forumThreads()->save(1,10,1,50,6,1,'Stale','Stale'),ForumThreadConflict::class);
            test_assert_same($before,forum_versions_rows($pdo));
            $app->forumThreads()->save(1,10,1,50,7,1,'New message','New saved message');
            $versions=$model->workspace(1,10,1,50)['versions'];test_assert_same([8,7],array_column($versions,'revision'));
            test_assert_same(['edited','baseline'],array_column($versions,'mutation'));
            test_assert_same(null,$pdo->query('SELECT actor_user_id FROM forum_thread_versions WHERE thread_id=50 AND revision=7')->fetchColumn());
            test_assert_throws(fn()=>$model->workspace(1,10,1,50,6),DomainException::class);
        });
    },
    'Version history is bounded read-only and never adopts another customer history after a transfer'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model):void {
            for($revision=1;$revision<30;$revision++) {$app->forumThreads()->save(1,10,1,1,$revision,1,'Message '.$revision,'Body '.$revision);}
            $before=forum_versions_rows($pdo);$page=$model->workspace(1,10,1,1);test_assert_count(25,$page['versions']);test_assert_same(6,$page['nextBefore']);
            test_assert_same([5,4,3,2,1],array_column($model->workspace(1,10,1,1,null,6)['versions'],'revision'));test_assert_same($before,forum_versions_rows($pdo));
            $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
            test_assert_same([],$model->workspace(2,10,2,1)['versions']);test_assert_throws(fn()=>$model->workspace(2,10,2,1,1),DomainException::class);
            $app->forumThreads()->save(2,10,2,1,30,1,'New owner','New owner message');
            test_assert_same([31,30],array_column($model->workspace(2,10,2,1)['versions'],'revision'));
            test_assert_throws(fn()=>$model->workspace(1,10,1,1),DomainException::class);
            test_assert_same(30,(int)$pdo->query('SELECT COUNT(*) FROM forum_thread_versions WHERE customer_id=1')->fetchColumn());
        });
    },
    'Stale review category drift and corrupted saved bytes refuse restoration without side effects'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model):void {
            $app->forumThreads()->save(1,10,1,1,1,1,'Second','Second');$review=$model->reviewRestore(1,10,1,1,1,2,1);
            $app->forumThreads()->save(1,10,1,1,2,1,'Peer edit','Peer message');$before=forum_versions_rows($pdo);
            test_assert_throws(fn()=>$model->restore(1,10,1,1,1,2,1,$review['restoreFingerprint'],true),ForumThreadConflict::class);test_assert_same($before,forum_versions_rows($pdo));
            $review=$model->reviewRestore(1,10,1,1,1,3,1);$app->forumCategories()->save(1,10,1,1,1,'Renamed','');$before=forum_versions_rows($pdo);
            test_assert_throws(fn()=>$model->restore(1,10,1,1,1,3,1,$review['restoreFingerprint'],true),ForumThreadConflict::class);test_assert_same($before,forum_versions_rows($pdo));
            $review=$model->reviewRestore(1,10,1,1,1,3,2);$pdo->exec("UPDATE forum_thread_versions SET body_text='Altered bytes' WHERE revision=1");$before=forum_versions_rows($pdo);
            test_assert_throws(fn()=>$model->restore(1,10,1,1,1,3,2,$review['restoreFingerprint'],true),RuntimeException::class);test_assert_same($before,forum_versions_rows($pdo));
        });
    },
    'Version and metadata-audit failures roll back both opening content and immutable history'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model):void {
            $app->forumThreads()->save(1,10,1,1,1,1,'Second','Second');$review=$model->reviewRestore(1,10,1,1,1,2,1);
            foreach(['forum_thread_versions','audit_logs'] as $table) {
                $before=forum_versions_rows($pdo);$pdo->exec('CREATE TRIGGER version_failure BEFORE INSERT ON '.$table." BEGIN SELECT RAISE(ABORT,'fixture failure'); END");
                test_assert_throws(fn()=>$model->restore(1,10,1,1,1,2,1,$review['restoreFingerprint'],true),PDOException::class);
                test_assert_same($before,forum_versions_rows($pdo));$pdo->exec('DROP TRIGGER version_failure');
            }
            $pdo->beginTransaction();test_assert_throws(fn()=>$app->forumThreads()->save(1,10,1,1,2,1,'Nested','Nested'),RuntimeException::class);test_assert_true($pdo->inTransaction());$pdo->rollBack();
            $pdo->exec('DROP TABLE forum_thread_versions');$before=$pdo->query('SELECT * FROM forum_threads')->fetchAll(PDO::FETCH_ASSOC);
            test_assert_throws(fn()=>$app->forumThreads()->save(1,10,1,1,2,1,'No history','No history'),PDOException::class);test_assert_same($before,$pdo->query('SELECT * FROM forum_threads')->fetchAll(PDO::FETCH_ASSOC));
        });
    },
    'Current actor tenant and enrollment fences protect history and restore even with a cached browser identity'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model,$send,$auth):void {
            $app->forumThreads()->save(1,10,1,1,1,1,'Second','Second');$review=$model->reviewRestore(1,10,1,1,1,2,1);
            foreach(["UPDATE users SET is_active=0 WHERE id=1"=>"UPDATE users SET is_active=1 WHERE id=1","DELETE FROM user_roles WHERE user_id=1"=>"INSERT INTO user_roles VALUES(1,1)","UPDATE websites SET builder_enrolled=0 WHERE id=20"=>"UPDATE websites SET builder_enrolled=1 WHERE id=20"] as $change=>$undo) {
                $pdo->exec($change);$before=forum_versions_rows($pdo);
                test_assert_throws(fn()=>$model->workspace(1,10,1,1,1),DomainException::class);
                test_assert_throws(fn()=>$model->restore(1,10,1,1,1,2,1,$review['restoreFingerprint'],true),str_contains($change,'builder_enrolled')?ForumThreadConflict::class:DomainException::class);
                test_assert_same($before,forum_versions_rows($pdo));$pdo->exec($undo);
            }
            test_assert_same(404,$send('GET','/services/11/forum/threads/1',[],['view'=>'versions','version'=>'1'])[0]);
            foreach([['version'=>['1']],['version'=>'01'],['before'=>'0']] as $query) {test_assert_same(404,$send('GET','/services/10/forum/threads/1',[],['view'=>'versions']+$query)[0]);}
            $auth->identity=null;test_assert_same(302,$send('GET','/services/10/forum/threads/1',[],['view'=>'versions'])[0]);
        });
    },
    'Version restoration requires body-only action revisions and CSRF with no query mutation fallback'=>static function():void {
        forum_versions_case(static function($app,$pdo,$model,$send):void {
            $app->forumThreads()->save(1,10,1,1,1,1,'Second','Second');$review=$model->reviewRestore(1,10,1,1,1,2,1);$before=forum_versions_rows($pdo);
            $input=['_csrf'=>'version-test','action'=>'restore-version','source_revision'=>'1','thread_revision'=>'2','category_revision'=>'1','fingerprint'=>$review['restoreFingerprint'],'confirm_restore'=>'1'];
            test_assert_same(422,$send('POST','/services/10/forum/threads/1',[],$input)[0]);
            unset($input['_csrf']);test_assert_same(403,$send('POST','/services/10/forum/threads/1',$input,['_csrf'=>'version-test'])[0]);test_assert_same($before,forum_versions_rows($pdo));
        });
    },
    'Transaction failures never claim restoration and uncertain commit is not repeated'=>static function():void {
        foreach(['begin','before','after','rollback'] as $fault) {
            $pdo=new ForumVersionFaultPdo('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
            forum_versions_case(static function($app,$pdo,$model)use($fault):void {
                $app->forumThreads()->save(1,10,1,1,1,1,'Second','Second');$review=$model->reviewRestore(1,10,1,1,1,2,1);$before=forum_versions_rows($pdo);
                $pdo->failBegin=$fault==='begin';$pdo->failCommit=$fault==='after'?'after':($fault==='begin'?'':'before');$pdo->failRollback=$fault==='rollback';
                test_assert_throws(fn()=>$model->restore(1,10,1,1,1,2,1,$review['restoreFingerprint'],true),RuntimeException::class);
                $pdo->failBegin=false;$pdo->failCommit='';$pdo->failRollback=false;
                if($pdo->inTransaction()) {$pdo->rollBack();}
                if($fault==='after') {
                    $saved=forum_versions_rows($pdo);test_assert_same(3,$saved['forum_threads'][0]['revision']);
                    test_assert_throws(fn()=>$model->restore(1,10,1,1,1,2,1,$review['restoreFingerprint'],true),ForumThreadConflict::class);test_assert_same($saved,forum_versions_rows($pdo));
                } else {test_assert_same($before,forum_versions_rows($pdo));}
            },$pdo);
        }
    },
    'Restoring private opening versions leaves the approved public Forum snapshot byte-identical'=>static function():void {
        $fixture=new ForumPublicationFixture();
        try {
            $published=$fixture->publish();$public=$fixture->service()->publicReading($published['key']);$stored=$fixture->rows('forum_publications');
            $fixture->app->forumThreads()->save(1,10,1,100,1,1,'Private replacement','Private replacement message');
            $model=new ForumThreadVersions($fixture->app);$review=$model->reviewRestore(1,10,1,100,1,2,1);$model->restore(1,10,1,100,1,2,1,$review['restoreFingerprint'],true);
            test_assert_same($stored,$fixture->rows('forum_publications'));test_assert_same($public,$fixture->service()->publicReading($published['key']));
            test_assert_same(3,$model->workspace(1,10,1,100)['currentVersion']['revision']);
        } finally {$fixture->close();}
    },
];
