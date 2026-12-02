<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Support/BlogFixture.php';
return [
    'Saved version comparison projects current and historical content without changing either revision' => static function (): void {
        [$fixture,$app,$pdo]=blog_fixture();
        try {
            $id=$app->blog()->saveDraft(1,10,null,['title'=>'Old <title>','body'=>"First line\nOld body",'asset_id'=>1],0,1);
            $app->blog()->saveDraft(1,10,$id,['title'=>'Current title','body'=>'Current body','category'=>'0'],1,1);
            $changes=(int)$pdo->query('SELECT total_changes()')->fetchColumn();
            $context=$app->blog()->version(1,10,$id,1);
            test_assert_same('Old <title>',$context['article']['content']['title']);
            test_assert_same('Current title',$context['currentArticleContent']['title']);
            test_assert_same('0',$context['currentArticleContent']['category']);
            test_assert_same(null,$context['currentArticleContent']['asset_id']);
            test_assert_same(1,$context['article']['content']['asset_id']);
            test_assert_same(2,$context['currentRevision']);
            test_assert_same(1,$context['sourceRevision']);
            test_assert_same($changes,(int)$pdo->query('SELECT total_changes()')->fetchColumn());
            $current=$app->blog()->version(1,10,$id,2);
            test_assert_same($current['article']['content'],$current['currentArticleContent']);
            test_assert_throws(fn()=>$app->blog()->version(2,10,$id,1),DomainException::class);
        } finally {$fixture->cleanup();}
    },
];
