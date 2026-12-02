<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';

return [
    'saved version pages reach all immutable revisions without overlaps or writes' => static function (): void {
        [$fixture,$app,$db]=blog_fixture();
        try {
            $blog=$app->blog();$id=null;
            for($n=1;$n<=103;$n++) $id=$blog->saveDraft(1,10,$id,['title'=>'Saved version '.$n,'body'=>'Body '.$n],$n-1,1);
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            $first=$blog->workspace(1,10,$id);
            test_assert_same(range(103,54),array_map('intval',array_column($first['revisions'],'revision')));
            test_assert_same(54,$first['nextVersionBefore']);
            $second=$blog->savedVersions(1,10,$id,54);
            $last=$blog->savedVersions(1,10,$id,$second['nextVersionBefore']);
            test_assert_same(range(53,4),array_map('intval',array_column($second['revisions'],'revision')));
            test_assert_same([3,2,1],array_map('intval',array_column($last['revisions'],'revision')));
            test_assert_same(null,$last['nextVersionBefore']);
            test_assert_same(4,$last['versionsBefore']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            $blog->saveDraft(1,10,$id,['title'=>'Concurrent new version'],103,1);
            test_assert_same($second,$blog->savedVersions(1,10,$id,54));
            test_assert_same('Body 1',$blog->version(1,10,$id,1)['article']['content']['body']);
            test_assert_same(104,$blog->workspace(1,10,$id)['article']['revision']);
        }finally{$fixture->cleanup();}
    },
    'version history authorizes the exact website and rejects invalid pages' => static function (): void {
        [$fixture,$app,$db]=blog_fixture();
        try {
            $blog=$app->blog();$own=$blog->saveDraft(1,10,null,['title'=>'Owned'],0,1);
            $db->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status) VALUES(11,1,1,'Other site','website_hosting','active','paid');
                INSERT INTO websites(id,service_id,name,theme_json,builder_enrolled,publish_status) VALUES(21,11,'Other site','{}',1,'draft')");
            $foreign=$blog->saveDraft(1,11,null,['title'=>'Other website private version'],0,1);
            $before=$db->query('SELECT total_changes()')->fetchColumn();
            foreach([0,-1]as$cursor) test_assert_throws(fn()=>$blog->savedVersions(1,10,$own,$cursor),DomainException::class);
            foreach([$foreign,999]as$id) test_assert_throws(fn()=>$blog->savedVersions(1,10,$id,50),DomainException::class);
            test_assert_throws(fn()=>$blog->savedVersions(2,10,$own,50),DomainException::class);
            test_assert_same([], $blog->savedVersions(1,10,$own,1)['revisions']);
            test_assert_same(null,$blog->savedVersions(1,10,$own,1)['nextVersionBefore']);
            test_assert_same($before,$db->query('SELECT total_changes()')->fetchColumn());
            $db->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20');
            test_assert_throws(fn()=>$blog->savedVersions(1,10,$own,50),DomainException::class);
        }finally{$fixture->cleanup();}
    },
    'exactly fifty versions do not advertise an empty older page' => static function (): void {
        [$fixture,$app]=blog_fixture();
        try {
            $id=null;
            for($n=1;$n<=50;$n++)$id=$app->blog()->saveDraft(1,10,$id,['title'=>'Version '.$n],$n-1,1);
            $history=$app->blog()->workspace(1,10,$id);
            test_assert_count(50,$history['revisions']);
            test_assert_same(null,$history['nextVersionBefore']);
            test_assert_same(null,$history['versionsBefore']);
        }finally{$fixture->cleanup();}
    },
];
