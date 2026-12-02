<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';
return [
    'Draft plan summaries stay page-bounded site-owned and read-only with stale and cancelled metadata' => static function (): void {
        [$f,$app,$db]=blog_fixture();try{
            $one=$app->blog()->saveDraft(1,10,null,['title'=>'Planned'],0,1);
            $two=$app->blog()->saveDraft(1,10,null,['title'=>'Cancelled'],0,1);
            $none=$app->blog()->saveDraft(1,10,null,['title'=>'No plan'],0,1);
            $time=['localTime'=>'2099-01-02T12:30','timezone'=>'UTC','checkedUtc'=>'2099-01-02T12:30:00Z'];
            $app->blog()->savePublicationPlan(1,10,$one,1,0,$time,1);
            $app->blog()->savePublicationPlan(1,10,$two,1,0,$time,1);
            $app->blog()->cancelPublicationPlan(1,10,$two,1,1);
            $app->blog()->saveDraft(1,10,$one,['title'=>'Newer planned draft'],1,1);
            $db->exec("INSERT INTO services (id,customer_id,plan_id,name,service_type,status,billing_status) VALUES (11,2,1,'Other','website_hosting','active','paid'); INSERT INTO websites (id,service_id,name,theme_json,site_path,publish_status,builder_enrolled) VALUES (21,11,'Other','{}','/synthetic-unused','draft',1)");
            $foreign=$app->blog()->saveDraft(2,11,null,['title'=>'Foreign plan'],0,2);
            $app->blog()->savePublicationPlan(2,11,$foreign,1,0,$time,2);
            $changes=(int)$db->query('SELECT total_changes()')->fetchColumn();
            $plans=$app->blog()->publicationPlansForDrafts(1,10,[$one,$two,$none,$foreign]);
            test_assert_same([$one,$two],array_keys($plans));
            test_assert_same(['articleRevision'=>1,'currentRevision'=>2,'localTime'=>'2099-01-02T12:30','timezone'=>'UTC','utc'=>'2099-01-02T12:30:00Z','cancelled'=>false],$plans[$one]);
            test_assert_same(true,$plans[$two]['cancelled']);
            test_assert_same([], $app->blog()->publicationPlansForDrafts(1,10,[$none]));
            test_assert_same([], $app->blog()->publicationPlansForDrafts(1,10,[]));
            test_assert_same($changes,(int)$db->query('SELECT total_changes()')->fetchColumn());
            test_assert_throws(fn()=>$app->blog()->publicationPlansForDrafts(2,10,[$one]),DomainException::class);
            foreach([[0],['1'],array_fill(0,26,$one)] as $ids)test_assert_throws(fn()=>$app->blog()->publicationPlansForDrafts(1,10,$ids),DomainException::class);
        }finally{$f->cleanup();}
    },
];
