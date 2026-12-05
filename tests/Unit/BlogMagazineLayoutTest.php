<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BlogStructuredBodyFixture.php';

function blog_magazine_seed(Tests\Support\BlogStructuredBodyFixture $f): void
{
    for ($id=1; $id<=3; $id++) {
        $input=array_replace($f->input(),['title'=>'Magazine story '.$id,'slug'=>'magazine-story-'.$id,'asset_id'=>'1','alt_text'=>'Authored cover '.$id]);
        $created=$f->dispatch('POST','/services/10/articles/new',$input);
        test_assert_same(302,$created['status']);test_assert_same('/services/10/articles/'.$id,$created['headers']['Location']);
    }
}

return [
    'Magazine preparation stays private and its explicit fixture selection rolls back to exact original bytes' => static function (): void {
        $f=new Tests\Support\BlogStructuredBodyFixture();
        try {
            blog_magazine_seed($f);
            $original=$f->source->blog->prepare(1,10,1,1,1);
            $f->source->blog->select(1,10,1,1,1,$original['generation'],$original['id']);
            $before=$f->source->blog->selectedDelivery(1,10);$builder=$f->source->builder->selectedDelivery(1,10);
            $f->app->blog()->saveLayout(1,10,0,'magazine',true,1);
            $candidate=$f->source->blog->prepare(1,10,1,2,1);
            test_assert_same($before,$f->source->blog->selectedDelivery(1,10));
            $f->source->blog->select(1,10,1,2,1,$candidate['generation'],$candidate['id']);
            $selected=$f->source->blog->selectedDelivery(1,10);
            test_assert_true(str_contains($selected['files']['blog/index.html'],'class="blog-index blog-index-magazine"'));
            $f->source->blog->rollback(1,10,1,$candidate['generation']+1,$before['id']);
            test_assert_same($before,$f->source->blog->selectedDelivery(1,10));
            test_assert_same($builder,$f->source->builder->selectedDelivery(1,10));
            test_assert_same([], $f->state()['jobs']);
        } finally {$f->close();}
    },
    'Magazine saves through native routes and preview reads preserve content and release state' => static function (): void {
        $f=new Tests\Support\BlogStructuredBodyFixture();
        try {
            blog_magazine_seed($f);
            $path='/services/10/builder/blog-layout';
            $saved=$f->dispatch('POST',$path,['_csrf'=>'structured-blog-token','layout_identity'=>'1:1:10:20','revision'=>'0','layout'=>'magazine','show_details'=>'1']);
            test_assert_same(303,$saved['status']);
            test_assert_same(['layout'=>'magazine','showDetails'=>true,'revision'=>1],$f->app->blog()->workspace(1,10,includeLayout:true)['blogLayout']);
            $before=$f->state();
            $index=$f->dispatch('GET',$path.'/preview');test_assert_same(200,$index['status']);
            test_assert_true(str_contains($index['body'],'blog-index-magazine'));
            test_assert_same(3,substr_count($index['body'],'class="blog-card-photo"'));
            test_assert_true(str_contains($index['body'],'alt="Authored cover 3"'));
            $archive=$f->dispatch('GET',$path.'/preview',[],['topic'=>'Planning']);
            test_assert_same(3,substr_count($archive['body'],'class="blog-card-copy"'));
            $preview=$f->dispatch('GET','/services/10/articles/1/preview');test_assert_same(200,$preview['status']);
            test_assert_true(str_contains($preview['body'],'article-draft-preview blog-article-magazine'));
            test_assert_true(str_contains($preview['body'],'article-preview-intro blog-magazine-intro'));
            test_assert_same($before,$f->state());
            $f->source->actor=2;test_assert_same(404,$f->dispatch('GET',$path.'/preview')['status']);
        } finally {$f->close();}
    },
    'Magazine is frozen in checked releases and later private layout edits never alter selected bytes' => static function (): void {
        $f=new Tests\Support\BlogStructuredBodyFixture();
        try {
            blog_magazine_seed($f);$f->app->blog()->saveLayout(1,10,0,'magazine',true,1);
            $first=$f->source->blog->prepare(1,10,1,1,1);$f->source->blog->select(1,10,1,1,1,$first['generation'],$first['id']);
            $second=$f->source->blog->prepare(1,10,1,2,1);$f->source->blog->select(1,10,1,2,1,$second['generation'],$second['id']);
            $selected=$f->source->blog->selectedDelivery(1,10);test_assert_true($selected!==null);
            $manifest=json_decode($selected['manifestJson'],true,512,JSON_THROW_ON_ERROR);
            test_assert_same('magazine',$manifest['appearance']['layout']['layout']);
            test_assert_same(4,$manifest['format']);
            $index=$selected['files']['blog/index.html'];test_assert_true(str_contains($index,'class="blog-index blog-index-magazine"'));
            test_assert_same(2,substr_count($index,'class="blog-card-copy"'));
            test_assert_same(2,substr_count($index,'class="blog-card-photo"'));
            foreach ($manifest['topics'] as $path=>$topic) test_assert_true(str_contains($selected['files'][ltrim($path,'/').'index.html'],'class="blog-index blog-index-magazine"'));
            $article=$selected['files']['blog/magazine-story-1/index.html'];
            test_assert_true(str_contains($article,'<article class="blog-article-magazine">'));
            test_assert_true(str_contains($article,'class="article-body-structured"'));
            test_assert_true(str_contains($article,'&lt;script&gt;private()&lt;/script&gt;'));
            test_assert_true(!str_contains($article,'<script>'));
            test_assert_true(!str_contains($index,'/uploads/'));
            $f->app->blog()->saveLayout(1,10,1,'reading',false,1);
            test_assert_same($selected,$f->source->blog->selectedDelivery(1,10));
            test_assert_same([], $f->state()['jobs']);
        } finally {$f->close();}
    },
    'Magazine receipts, stale recovery and malformed choices retain the existing revision fence' => static function (): void {
        $f=new Tests\Support\BlogStructuredBodyFixture();
        try {
            $receipt=$f->app->blog()->saveLayout(1,10,0,'magazine',true,1,20);
            test_assert_same(['revision'=>'1','values'=>['layout'=>'magazine','show_details'=>true]],$receipt);
            test_assert_same($receipt,$f->app->blog()->saveLayout(1,10,0,'magazine',true,1,20));
            $stale=$f->dispatch('POST','/services/10/builder/blog-layout',['_csrf'=>'structured-blog-token','layout_identity'=>'1:1:10:20','revision'=>'0','layout'=>'feature']);
            test_assert_same(409,$stale['status']);test_assert_true(str_contains($stale['body'],'Currently saved: Magazine;'));
            test_assert_true(str_contains($stale['body'],'value="feature" checked'));
            test_assert_same(1,(int)$f->pdo->query('SELECT COUNT(*) FROM website_blog_layouts')->fetchColumn());
            foreach (['MAGAZINE','magazine red','https://evil.invalid',['magazine']] as $value) {
                $response=$f->dispatch('POST','/services/10/builder/blog-layout',['_csrf'=>'structured-blog-token','layout_identity'=>'1:1:10:20','revision'=>'1','layout'=>$value]);
                test_assert_same(422,$response['status']);
            }
        } finally {$f->close();}
    },
    'Magazine private covers use only owned safe assets and authored descriptions' => static function (): void {
        $f=new Tests\Support\BlogStructuredBodyFixture();
        try {
            blog_magazine_seed($f);$f->app->blog()->saveLayout(1,10,0,'magazine',false,1);
            foreach ([2,3,null] as $asset) {
                $statement=$f->pdo->prepare('UPDATE website_article_revisions SET content_json=json_set(content_json,\'$.asset_id\',:asset) WHERE article_id=1');
                $statement->bindValue('asset',$asset,$asset===null?PDO::PARAM_NULL:PDO::PARAM_INT);$statement->execute();
                $workspace=$f->app->blog()->workspace(1,10,includeLayout:true);
                test_assert_same(null,$workspace['articles'][2]['photo']);
                $index=$f->dispatch('GET','/services/10/builder/blog-layout/preview');test_assert_same(200,$index['status']);
                test_assert_true(!str_contains($index['body'],'external.test'));test_assert_true(!str_contains($index['body'],'foreign.jpg'));
                test_assert_true(!str_contains($index['body'],'By Fixture author'));
            }
        } finally {$f->close();}
    },
];
