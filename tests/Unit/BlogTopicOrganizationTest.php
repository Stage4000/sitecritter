<?php
declare(strict_types=1);

use App\Services\BlogConflict;
use App\Services\BlogTopicDirectory;
use App\Services\BlogTopicQuery;
use Tests\Support\BlogTopicFixture;
require_once dirname(__DIR__).'/Support/BlogTopicFixture.php';

return [
    'topic directory counts current exact labels and unclassified drafts only within its owned website' => static function (): void {
        $f = new BlogTopicFixture();
        try {
            $upper = $f->draft('Uppercase', 'Garden');
            $f->draft('Lowercase', 'garden');
            $f->draft('Accented', 'Gárden');
            $f->draft('Unclassified', '');
            $f->app->blog()->saveDraft(1,10,$upper,['title'=>'Current upper', 'category'=>'Garden'],1,1);
            $before = $f->state();
            $directory = new BlogTopicDirectory($f->app);
            $all = $directory->overview(1,10,BlogTopicQuery::fromInput([]));
            test_assert_same(4, $all['articleCount']);
            test_assert_same(3, $all['topicCount']);
            test_assert_same(1, $all['unclassifiedCount']);
            test_assert_same([1,1,1], array_column($all['topics'],'count'));
            $one = $directory->overview(1,10,BlogTopicQuery::fromInput(['topic'=>'Garden']));
            test_assert_same([$upper], array_column($one['articles'],'id'));
            $empty = $directory->overview(1,10,BlogTopicQuery::fromInput(['unclassified'=>'1']));
            test_assert_same(['Unclassified'], array_column($empty['articles'],'title'));
            test_assert_same($before, $f->state());
            test_assert_throws(fn()=>$directory->overview(2,10,BlogTopicQuery::fromInput([])), DomainException::class);
        } finally { $f->close(); }
    },
    'topic directory and article pages stay independently bounded with literal title searches' => static function (): void {
        $f = new BlogTopicFixture();
        try {
            $sample = $f->draft('Literal %_! title','Topic 000');
            $json = $f->pdo->query('SELECT content_json FROM website_article_revisions')->fetchColumn();
            $insert = $f->pdo->prepare('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(?,1,?,NOW())');
            $f->pdo->beginTransaction();
            for ($n=1; $n<=52; $n++) {
                $f->pdo->exec('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(20,1,NOW(),NOW())');
                $content=json_decode($json,true); $content['title']='Another article '.$n; $content['category']=sprintf('Topic %03d',$n);
                $insert->execute([(int)$f->pdo->lastInsertId(),json_encode($content,JSON_THROW_ON_ERROR)]);
            }
            $f->pdo->commit();
            $directory = new BlogTopicDirectory($f->app);
            $first = $directory->overview(1,10,BlogTopicQuery::fromInput([]));
            test_assert_count(50,$first['topics']); test_assert_count(25,$first['articles']);
            $next = $directory->overview(1,10,BlogTopicQuery::fromInput(['topic_after'=>$first['nextTopicAfter'],'before'=>(string)$first['nextBefore']]));
            test_assert_count(3,$next['topics']); test_assert_count(25,$next['articles']);
            test_assert_same([],array_intersect(array_column($first['topics'],'label'),array_column($next['topics'],'label')));
            test_assert_same([],array_intersect(array_column($first['articles'],'id'),array_column($next['articles'],'id')));
            $literal=$directory->overview(1,10,BlogTopicQuery::fromInput(['q'=>'%_!']));
            test_assert_same([$sample],array_column($literal['articles'],'id'));
            test_assert_same(53,$literal['topicCount']);
        } finally { $f->close(); }
    },
    'reviewed topic changes append immutable versions and atomically revoke active plans and pending approvals' => static function (): void {
        $f = new BlogTopicFixture();
        try {
            $a = $f->planned('First draft','2030-04-10T09:00','America/New_York','Garden');
            $b = $f->draft('Second draft','garden',['summary'=>'Keep summary','body'=>"Keep\nbody",'seo_title'=>'Keep SEO','seo_description'=>'Keep description','author_name'=>'Keep author','asset_id'=>'1','alt_text'=>'Keep alternative text']);
            $f->approval($a);
            $old = $f->state();
            $review = $f->app->blog()->reviewTopicChanges(1,10,[$b,$a],'Café');
            test_assert_same($old,$f->state());
            $reverse = $f->app->blog()->reviewTopicChanges(1,10,[$a,$b],'Café');
            test_assert_same($review['hash'],$reverse['hash']);
            $result=$f->app->blog()->confirmTopicChanges(1,10,1,20,[$a,$b],'Café',$review['hash']);
            test_assert_same(['changed'=>2,'plansCancelled'=>1,'approvalsHeld'=>1],$result);
            foreach ([$a,$b] as $id) {
                $revisions=$f->pdo->query('SELECT revision,content_json FROM website_article_revisions WHERE article_id='.$id.' ORDER BY revision')->fetchAll(PDO::FETCH_KEY_PAIR);
                test_assert_count(2,$revisions);
                $before=json_decode($revisions[1],true); $after=json_decode($revisions[2],true);
                $before['category']='Café'; test_assert_same($before,$after);
            }
            $plan=$f->pdo->query('SELECT * FROM website_blog_publication_plans')->fetch(PDO::FETCH_ASSOC);
            test_assert_same(1,$plan['cancelled']); test_assert_same(2,$plan['plan_version']);
            test_assert_same('2030-04-10T09:00',$plan['local_time']); test_assert_same('America/New_York',$plan['timezone']);
            test_assert_same('needs_review',$f->pdo->query('SELECT status FROM website_blog_scheduled_releases')->fetchColumn());
            test_assert_same($old['published_sha256'],$f->state()['published_sha256']);
            test_assert_same(1,(int)$f->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.draft_topics_organized'")->fetchColumn());
            test_assert_throws(fn()=>$f->app->blog()->confirmTopicChanges(1,10,1,20,[$a,$b],'Café',$review['hash']),BlogConflict::class);
            $clear=$f->app->blog()->reviewTopicChanges(1,10,[$a,$b],'');
            test_assert_same(['changed'=>2,'plansCancelled'=>0,'approvalsHeld'=>0],$f->app->blog()->confirmTopicChanges(1,10,1,20,[$a,$b],'',$clear['hash']));
        } finally { $f->close(); }
    },
    'topic review refuses no-ops foreign selections and unavailable photos without a partial revision' => static function (): void {
        $f = new BlogTopicFixture();
        try {
            $a=$f->draft('Already there','Garden'); $b=$f->draft('Has photo','Workshop',['asset_id'=>'1']);
            $old=$f->state();
            test_assert_throws(fn()=>$f->app->blog()->reviewTopicChanges(1,10,[$a,$b],'Garden'),DomainException::class);
            test_assert_throws(fn()=>$f->app->blog()->reviewTopicChanges(1,10,[$a,9999],'New'),DomainException::class);
            test_assert_throws(fn()=>$f->app->blog()->reviewTopicChanges(2,10,[$a],'New'),DomainException::class);
            test_assert_same($old,$f->state());
            $review=$f->app->blog()->reviewTopicChanges(1,10,[$b],'New');
            $f->pdo->exec('DELETE FROM website_assets WHERE id=1'); $old=$f->state();
            test_assert_throws(fn()=>$f->app->blog()->confirmTopicChanges(1,10,1,20,[$b],'New',$review['hash']),BlogConflict::class);
            test_assert_same($old,$f->state());
        } finally { $f->close(); }
    },
    'topic confirmation detects draft plan and approval changes after the exact review' => static function (): void {
        foreach (['draft','plan','approval','source-bytes'] as $change) {
            $f=new BlogTopicFixture();
            try {
                $a=$f->planned('Reviewed draft','2030-04-10T09:00'); $f->approval($a);
                $review=$f->app->blog()->reviewTopicChanges(1,10,[$a],'New');
                match($change) {
                    'draft'=>$f->app->blog()->saveDraft(1,10,$a,['title'=>'Peer revision','category'=>'Other'],1,1),
                    'plan'=>$f->app->blog()->cancelPublicationPlan(1,10,$a,1,1),
                    'approval'=>$f->pdo->exec("UPDATE website_blog_scheduled_releases SET approval_id='different-approval'"),
                    'source-bytes'=>$f->pdo->exec("UPDATE website_article_revisions SET content_json=REPLACE(content_json,'Saved text','Peer text')"),
                };
                $old=$f->state();
                test_assert_throws(fn()=>$f->app->blog()->confirmTopicChanges(1,10,1,20,[$a],'New',$review['hash']),BlogConflict::class);
                test_assert_same($old,$f->state());
            } finally { $f->close(); }
        }
    },
    'late article and final audit failures roll back all topic versions plans and approvals' => static function (): void {
        foreach (['article','audit'] as $failure) {
            $f=new BlogTopicFixture();
            try {
                $a=$f->planned('First write','2030-04-10T09:00');$b=$f->planned('Second write','2030-04-11T09:00');$f->approval($a);
                $review=$f->app->blog()->reviewTopicChanges(1,10,[$a,$b],'New');
                $sql=$failure==='article'
                    ? 'CREATE TRIGGER fail_topic BEFORE INSERT ON website_article_revisions WHEN NEW.article_id='.$b.' AND NEW.revision=2 BEGIN SELECT RAISE(ABORT,\'synthetic failure\'); END'
                    : "CREATE TRIGGER fail_topic BEFORE INSERT ON audit_logs WHEN NEW.action='blog.draft_topics_organized' BEGIN SELECT RAISE(ABORT,'synthetic failure'); END";
                $f->pdo->exec($sql);$old=$f->state();
                test_assert_throws(fn()=>$f->app->blog()->confirmTopicChanges(1,10,1,20,[$a,$b],'New',$review['hash']),RuntimeException::class);
                test_assert_same($old,$f->state());
            } finally { $f->close(); }
        }
    },
    'topic writes recheck current actor and enrollment and refuse caller-owned transactions' => static function (): void {
        foreach (['actor','role','site','customer','website','nested'] as $change) {
            $f=new BlogTopicFixture();
            try {
                $a=$f->draft('Private draft');$review=$f->app->blog()->reviewTopicChanges(1,10,[$a],'New');
                match($change) {
                    'actor'=>$f->pdo->exec('UPDATE users SET is_active=0 WHERE id=1'),
                    'role'=>$f->pdo->exec('DELETE FROM user_roles WHERE user_id=1'),
                    'site'=>$f->pdo->exec('UPDATE websites SET builder_enrolled=0 WHERE id=20'),
                    'customer'=>$f->pdo->exec('UPDATE services SET customer_id=2 WHERE id=10'),
                    'website'=>null,
                    'nested'=>$f->pdo->beginTransaction(),
                };
                $old=$f->state();
                test_assert_throws(fn()=>$f->app->blog()->confirmTopicChanges(1,10,1,$change==='website'?21:20,[$a],'New',$review['hash']),$change==='nested'?RuntimeException::class:DomainException::class);
                test_assert_same($old,$f->state());
                if($f->pdo->inTransaction())$f->pdo->rollBack();
            } finally { $f->close(); }
        }
    },
];
