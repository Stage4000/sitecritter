<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/ForumWorkspaceFixture.php';

function forum_lock_seed(App\Application $app, int $count = 60): void
{
    $db=$app->db()->pdo();
    $db->exec("INSERT INTO forum_categories(id,website_id,name,name_key,description,is_archived) VALUES(1,20,'Questions','questions','',0),(2,20,'Past','past','',1),(3,21,'Foreign','foreign','',0)");
    $insert=$db->prepare('INSERT INTO forum_threads(id,category_id,create_key,title,body_text,is_locked) VALUES(?,?,?,?,?,?)');
    for($id=1;$id<=$count;$id++)$insert->execute([$id,1,str_pad(dechex($id),32,'0',STR_PAD_LEFT),'Count topic '.$id,'Private body '.$id,$id%2]);
    $insert->execute([101,2,str_repeat('a',32),'Archived category topic','Archived body',1]);
    $insert->execute([102,3,str_repeat('b',32),'Foreign topic','Foreign body',1]);
}

return [
    'Forum lock filters combine with title and category before bounded paging' => static function():void {
        $app=forum_fixture(forum_fixture_auth());forum_lock_seed($app);$store=$app->forumThreads();
        $locked=$store->workspace(1,10,1,null,null,'Count','locked');
        test_assert_same(range(59,11,-2),array_column($locked['threads'],'id'));test_assert_same(11,$locked['nextBefore']);
        $older=$store->workspace(1,10,1,null,11,'Count','locked');test_assert_same([9,7,5,3,1],array_column($older['threads'],'id'));
        test_assert_same(null,$older['nextBefore']);
        $unlocked=$store->workspace(1,10,1,null,null,'Count','unlocked');test_assert_same(range(60,12,-2),array_column($unlocked['threads'],'id'));
        test_assert_same([],array_intersect(array_column($locked['threads'],'id'),array_column($unlocked['threads'],'id')));
        test_assert_same([101],array_column($store->workspace(1,10,2,null,null,'','locked')['threads'],'id'));
        test_assert_throws(fn()=>$store->workspace(1,10,1,null,null,'','unknown'),DomainException::class);
        test_assert_throws(fn()=>$store->workspace(2,10,1,null,null,'','locked'),DomainException::class);
    },
    'Forum title wildcards stay literal when lock triage is active' => static function():void {
        $app=forum_fixture(forum_fixture_auth());forum_lock_seed($app,2);
        $app->db()->pdo()->exec("UPDATE forum_threads SET title='Literal %_! topic' WHERE id=1");
        test_assert_same([1],array_column($app->forumThreads()->workspace(1,10,null,null,null,'%_!','locked')['threads'],'id'));
        test_assert_same([], $app->forumThreads()->workspace(1,10,null,null,null,'%_!','unlocked')['threads']);
    },
    'Native Forum filter results retain title lock category paging and read-only state' => static function():void {
        $app=forum_fixture(forum_fixture_auth());forum_lock_seed($app);$db=$app->db()->pdo();$send=forum_fixture_dispatch($app);
        $before=$db->query('SELECT * FROM forum_threads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        [$status,,$body]=$send('GET','/services/10/forum/threads',[],['category'=>'1','q'=>'Count','lock'=>'locked']);
        test_assert_same(200,$status);test_assert_same(25,substr_count($body,'data-forum-component="thread-v1"'));
        test_assert_true(str_contains($body,'value="locked" selected'));test_assert_true(str_contains($body,'value="Count"'));
        test_assert_true(str_contains($body,'before=11&amp;lock=locked'));test_assert_true(!str_contains($body,'>Count topic 60<'));
        test_assert_true(str_contains($body,'/threads?category=2&amp;q=Count&amp;lock=locked'));
        test_assert_true(str_contains($body,'/threads?category=1&amp;q=Count">Clear lock filter'));
        test_assert_true(str_contains($body,'/threads?category=1&amp;lock=locked">Clear search'));
        test_assert_same($before,$db->query('SELECT * FROM forum_threads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));
    },
    'Forum thread and category links preserve triage context while previews retain sample anchors' => static function():void {
        $thread=['id'=>7,'title'=>'Safe <topic>','locked'=>true,'category'=>['id'=>3,'name'=>'Ideas','archived'=>false]];
        $renderer=new App\Services\ForumThreadRenderer();
        $html=$renderer->render(10,$thread,titleSearch:'Count & plan',cursor:40,fromAllThreads:true,lockFilter:'locked');
        test_assert_true(str_contains($html,'from=all&amp;q=Count%20%26%20plan&amp;before=40&amp;lock=locked'));
        test_assert_true(str_contains($html,'category=3&amp;q=Count%20%26%20plan&amp;lock=locked'));
        test_assert_true(str_contains($html,'Safe &lt;topic&gt;'));
        $preview=$renderer->render(10,$thread,preview:true,lockFilter:'locked');
        test_assert_true(str_contains($preview,'href="#sample-thread"'));test_assert_true(!str_contains($preview,'lock='));
    },
    'Opening a filtered Forum thread returns to the exact results even when only lock state was selected' => static function():void {
        $app=forum_fixture(forum_fixture_auth());forum_lock_seed($app);$send=forum_fixture_dispatch($app);
        foreach([['from'=>'all','lock'=>'locked'],['from'=>'category','q'=>'Count','lock'=>'locked','before'=>'40']] as $query) {
            [$status,,$body]=$send('GET','/services/10/forum/threads/7',[],$query);test_assert_same(200,$status);
            $expected=$query['from']==='all'?'/services/10/forum/threads?lock=locked':'/services/10/forum/threads?category=1&amp;q=Count&amp;lock=locked&amp;before=40';
            test_assert_true(str_contains($body,'href="'.$expected.'">Back to thread results'));
        }
        [$status,,$body]=$send('GET','/services/10/forum/threads/7',[],['from'=>'all','lock'=>'https://evil.invalid']);
        test_assert_same(200,$status);test_assert_true(!str_contains($body,'evil.invalid'));test_assert_true(!str_contains($body,'Back to thread results'));
    },
    'Invalid Forum lock filters show recovery without exposing broad results or false empty states' => static function():void {
        $app=forum_fixture(forum_fixture_auth());forum_lock_seed($app);$send=forum_fixture_dispatch($app);
        foreach(['unknown',['locked'],'LOCKED','0'] as $bad) {
            [$status,,$body]=$send('GET','/services/10/forum/threads',[],['lock'=>$bad,'q'=>'Count','before'=>'not-an-id']);
            test_assert_same(422,$status);test_assert_true(str_contains($body,'No thread results are shown'));
            test_assert_true(!str_contains($body,'data-forum-component="thread-v1"'));test_assert_true(!str_contains($body,'No threads yet'));
            test_assert_true(!str_contains($body,'Older threads'));test_assert_true(str_contains($body,'value="Count"'));
            test_assert_true(str_contains($body,'/threads?q=Count">Clear lock filter'));
        }
        [$status,,$body]=$send('GET','/services/10/forum/threads',[],['lock'=>'locked','q'=>['bad']]);
        test_assert_same(422,$status);test_assert_true(!str_contains($body,'data-forum-component="thread-v1"'));
        test_assert_true(str_contains($body,'/threads?lock=locked">Clear search'));
    },
    'Empty lock-filter results stay distinct from a new private Forum and do not offer misleading creation' => static function():void {
        $app=forum_fixture(forum_fixture_auth());forum_lock_seed($app,1);$send=forum_fixture_dispatch($app);
        [$status,,$body]=$send('GET','/services/10/forum/threads',[],['category'=>'1','lock'=>'unlocked']);
        test_assert_same(200,$status);test_assert_true(str_contains($body,'No matching threads'));
        test_assert_true(!str_contains($body,'Start a thread to add the first private discussion'));
        [$status,,$body]=$send('GET','/services/10/forum/threads',[],['category'=>'1','lock'=>'locked','before'=>'1']);
        test_assert_same(200,$status);test_assert_true(str_contains($body,'No older matches'));
        test_assert_true(str_contains($body,'/threads?category=1&amp;lock=locked">Newest threads'));
    },
    'Forum lock triage remains owned and never chooses the editor source or a write action' => static function():void {
        $auth=forum_fixture_auth();$app=forum_fixture($auth);forum_lock_seed($app,1);$send=forum_fixture_dispatch($app);
        foreach([['/services/11/forum/threads',['category'=>'1']],['/services/12/forum/threads',[]],['/services/14/forum/threads',[]]] as [$path,$query]) {
            test_assert_same(404,$send('GET',$path,[],['lock'=>'locked']+$query)[0]);
        }
        $auth->identity=['id'=>1,'customer_id'=>1,'roles'=>['member'],'name'=>'Fixture owner'];test_assert_same(404,$send('GET','/services/10/forum/threads',[],['lock'=>'locked'])[0]);
        $auth->identity=null;test_assert_same(302,$send('GET','/services/10/forum/threads',[],['lock'=>'locked'])[0]);
    },
    'Private Forum follow-up composes with lock and search, with its own revision and an atomic audit' => static function (): void {
        $app=forum_fixture(forum_fixture_auth());
        forum_lock_seed($app);$db=$app->db()->pdo();$service=$app->forumThreads();
        $prior=$service->workspace(1,10,threadId:59)['thread'];
        test_assert_same(false,$prior['followupComplete']);
        test_assert_throws(fn()=>$service->setFollowup(2,10,2,59,1,1,0,true),App\Services\ForumThreadConflict::class);
        test_assert_throws(fn()=>$service->setFollowup(1,10,3,59,1,1,0,true),App\Services\ForumWritePermissionChanged::class);
        test_assert_throws(fn()=>$service->setFollowup(1,10,1,101,1,1,0,true),App\Services\ForumThreadConflict::class);
        $service->setFollowup(1,10,1,59,1,1,0,true);
        $done=$service->workspace(1,10,threadId:59)['thread'];
        test_assert_true($done['followupComplete']);
        test_assert_same(1,$done['followupRevision']);
        test_assert_same($prior['revision'],$done['revision']);
        test_assert_same($prior['locked'],$done['locked']);
        test_assert_same($prior['body'],$done['body']);
        test_assert_throws(fn()=>$service->setFollowup(1,10,1,59,1,1,0,false),App\Services\ForumThreadConflict::class);
        $db->exec('UPDATE forum_threads SET followup_completed_at=CURRENT_TIMESTAMP WHERE category_id=1 AND id%2=1');
        $view=$service->workspace(1,10,1,null,null,'Count','locked','done');
        test_assert_same(range(59,11,-2),array_column($view['threads'],'id'));
        test_assert_same([9,7,5,3,1],array_column($service->workspace(1,10,1,null,11,'Count','locked','done')['threads'],'id'));
        test_assert_same([], $service->workspace(1,10,1,null,null,'Count','unlocked','done')['threads']);
        $db->exec("CREATE TRIGGER reject_followup BEFORE INSERT ON audit_logs WHEN NEW.action='forum.thread_followup_reopened'
            BEGIN SELECT RAISE(ABORT,'fixture audit error'); END");
        test_assert_throws(fn()=>$service->setFollowup(1,10,1,59,1,1,1,false),PDOException::class);
        test_assert_true($service->workspace(1,10,threadId:59)['thread']['followupComplete']);
        $db->exec('DROP TRIGGER reject_followup');
        $service->setFollowup(1,10,1,59,1,1,1,false);
        test_assert_same([59],array_column($service->workspace(1,10,1,null,null,'Count','locked','needs')['threads'],'id'));
        test_assert_same(2,(int)$db->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'forum.thread_followup_%'")->fetchColumn());
        $send=forum_fixture_dispatch($app);
        [$status,,$body]=$send('GET','/services/10/forum/threads',[],['follow_up'=>['done']]);
        test_assert_same(422,$status);
        test_assert_true(!str_contains($body,'Private body') && !str_contains($body,'data-forum-component="thread-v1"'));
    },
];
