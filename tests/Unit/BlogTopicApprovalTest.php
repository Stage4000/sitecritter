<?php
declare(strict_types=1);

use Tests\Support\BlogCheckedPublicationFixture;
require_once dirname(__DIR__).'/Support/BlogCheckedPublicationFixture.php';

/** @return array{int,array<mixed>,array<mixed>} */
function topic_approved_fixture(BlogCheckedPublicationFixture $f): array
{
    $now=new DateTimeImmutable('2030-04-10T10:00:00Z');
    $old=$f->app->blog()->saveDraft(1,10,null,['title'=>'Already selected','body'=>'Public selected body'],0,1);
    $selected=$f->blog->prepare(1,10,1,$old,1);
    $f->blog->select(1,10,1,$old,1,$selected['generation'],$selected['id']);
    $article=$f->app->blog()->saveDraft(1,10,null,['title'=>'Future approved article','body'=>'Approved future body'],0,1);
    $f->app->blog()->savePublicationPlan(1,10,$article,1,0,
        ['localTime'=>'2030-04-10T06:05','timezone'=>'America/New_York','checkedUtc'=>'2030-04-10T10:05:00Z'],1,$now);
    $release=$f->blog->prepare(1,10,1,$article,1);
    $f->blog->schedule(1,10,1,$article,1,$release['generation'],$release['id'],['version'=>1,'utc'=>'2030-04-10T10:05:00Z'],$now);
    $record=$f->pdo->query('SELECT * FROM website_blog_scheduled_releases WHERE article_id='.$article)->fetch(PDO::FETCH_ASSOC);
    return [$article,$selected,$record];
}

return [
    'an unchanged captured approved worker can publish as the negative-control baseline' => static function (): void {
        $f=new BlogCheckedPublicationFixture();
        try {
            [$article,,$captured]=topic_approved_fixture($f);
            $worker=new ReflectionMethod($f->blog,'publishScheduled');
            test_assert_same(true,$worker->invoke($f->blog,$captured,'2030-04-10 10:05:00'));
            test_assert_same('selected',$f->pdo->query('SELECT status FROM website_blog_scheduled_releases WHERE article_id='.$article)->fetchColumn());
            $selected=$f->blog->selectedDelivery(1,10);
            test_assert_true($selected!==null&&str_contains($selected['files']['blog/future-approved-article/index.html'],'Approved future body'));
        } finally {$f->close();}
    },
    'a committed topic change cancels the plan and holds the approval and a previously captured worker cannot publish old bytes' => static function (): void {
        $f=new BlogCheckedPublicationFixture();
        try {
            [$article,$selected,$captured]=topic_approved_fixture($f);
            $before=$f->blog->selectedDelivery(1,10);
            $blog=$f->app->blog();
            $review=$blog->reviewTopicChanges(1,10,[$article],'New topic');
            test_assert_same(['changed'=>1,'plansCancelled'=>1,'approvalsHeld'=>1],$blog->confirmTopicChanges(1,10,1,20,[$article],'New topic',$review['hash']));
            test_assert_same('needs_review',$f->pdo->query('SELECT status FROM website_blog_scheduled_releases WHERE article_id='.$article)->fetchColumn());
            $worker=new ReflectionMethod($f->blog,'publishScheduled');
            test_assert_same(false,$worker->invoke($f->blog,$captured,'2030-04-10 10:05:00'));
            test_assert_same(['selected'=>0,'review'=>0],$f->blog->publishDueSchedules(new DateTimeImmutable('2030-04-10T10:05:00Z')));
            // Independently exercise the plan-version guard even if a delayed queue revives the old status.
            $f->pdo->exec("UPDATE website_blog_scheduled_releases SET status='scheduled' WHERE article_id=".$article);
            test_assert_throws(fn()=>$worker->invoke($f->blog,$captured,'2030-04-10 10:05:00'),App\Services\BlogConflict::class);
            test_assert_same(['selected'=>0,'review'=>1],$f->blog->publishDueSchedules(new DateTimeImmutable('2030-04-10T10:05:00Z')));
            test_assert_same($before,$f->blog->selectedDelivery(1,10));
            test_assert_same($selected['id'],$f->pdo->query('SELECT release_id FROM website_blog_release_heads')->fetchColumn());
            test_assert_same(1,(int)$f->pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='blog.checked_release_selected'")->fetchColumn());
            test_assert_same(1,(int)$f->pdo->query('SELECT cancelled FROM website_blog_publication_plans WHERE article_id='.$article)->fetchColumn());
            test_assert_same(2,$f->app->blog()->workspace(1,10,$article)['article']['revision']);
        } finally {$f->close();}
    },
    'a failed final topic audit keeps the original approval valid and no draft or private plan partly changes' => static function (): void {
        $f=new BlogCheckedPublicationFixture();
        try {
            [$article,,$captured]=topic_approved_fixture($f);
            $blog=$f->app->blog();
            $review=$blog->reviewTopicChanges(1,10,[$article],'New topic');
            $f->pdo->exec("CREATE TRIGGER reject_topic_batch BEFORE INSERT ON audit_logs WHEN NEW.action='blog.draft_topics_organized' BEGIN SELECT RAISE(ABORT,'synthetic final audit failure'); END");
            test_assert_throws(fn()=>$blog->confirmTopicChanges(1,10,1,20,[$article],'New topic',$review['hash']),RuntimeException::class);
            test_assert_same('scheduled',$f->pdo->query('SELECT status FROM website_blog_scheduled_releases WHERE article_id='.$article)->fetchColumn());
            test_assert_same(1,(int)$f->pdo->query('SELECT plan_version FROM website_blog_publication_plans WHERE article_id='.$article)->fetchColumn());
            $f->pdo->exec('DROP TRIGGER reject_topic_batch');
            $worker=new ReflectionMethod($f->blog,'publishScheduled');
            test_assert_same(true,$worker->invoke($f->blog,$captured,'2030-04-10 10:05:00'));
        } finally {$f->close();}
    },
];
