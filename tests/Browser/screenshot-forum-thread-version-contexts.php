<?php

declare(strict_types=1);
require_once dirname(__DIR__).'/Support/ForumWorkspaceFixture.php';

/** Actual routed synthetic screens; query modes reuse the existing thread route.
 * @return array{routes:array<string,array{html:string,view:string,role:string}>,states:array<string,array{html:string,view:string,role:string}>}
 */
function screenshot_forum_thread_version_screens():array
{
    $previous=$_SESSION??[];
    try {
        $_SESSION=['_csrf_token'=>'version-screenshot'];$app=forum_fixture(forum_fixture_auth());
        $app->forumCategories()->save(1,10,1,null,null,'Workshop questions','');
        $app->forumThreads()->create(1,10,1,1,1,'Earlier opening','Earlier saved message for review.',str_repeat('7',32));
        $app->forumThreads()->save(1,10,1,1,1,1,'Current opening','Current saved message for comparison.');
        $send=forum_fixture_dispatch($app);$path='/services/10/forum/threads/1';
        $screen=static function(array $response,string $view,int $status=200):array {
            if($response[0]!==$status) {throw new RuntimeException('Synthetic saved-version screen failed.');}
            return ['html'=>$response[2],'view'=>'customer/'.$view,'role'=>'customer'];
        };
        $list=$screen($send('GET',$path,[],['view'=>'versions']),'forum-thread-versions');
        $detail=$screen($send('GET',$path,[],['view'=>'versions','version'=>'1']),'forum-thread-version');
        $form=['_csrf'=>'version-screenshot','action'=>'review-version','source_revision'=>'1','thread_revision'=>'2','category_revision'=>'1'];
        $review=$screen($send('POST',$path,$form),'forum-thread-version');
        $model=new App\Services\ForumThreadVersions($app);$prepared=$model->reviewRestore(1,10,1,1,1,2,1);
        $form['action']='restore-version';$form['fingerprint']=$prepared['restoreFingerprint'];$form['confirm_restore']='1';
        $app->db()->pdo()->exec("CREATE TRIGGER reject_version BEFORE INSERT ON forum_thread_versions BEGIN SELECT RAISE(ABORT,'fixture version failure'); END");
        $unknown=$screen($send('POST',$path,$form),'forum-thread-version',503);
        $app->db()->pdo()->exec('DROP TRIGGER reject_version');$app->forumThreads()->save(1,10,1,1,2,1,'Newer opening','A newer saved message.');
        $stale=$screen($send('POST',$path,$form),'forum-thread-version',409);
        $unavailable=$screen($send('GET','/services/11/forum/threads/1',[],['view'=>'versions','version'=>'1']),'forum-unavailable',404);
        return ['routes'=>[], 'states'=>['opening-versions'=>$list,'opening-version'=>$detail,'opening-restore-review'=>$review,
            'opening-restore-stale'=>$stale,'opening-restore-unknown'=>$unknown,'opening-history-unavailable'=>$unavailable]];
    } finally {$_SESSION=$previous;}
}
