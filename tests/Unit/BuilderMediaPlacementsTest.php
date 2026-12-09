<?php
declare(strict_types=1);

use App\Services\BuilderMediaPlacements;

require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';

function media_placement_fixture(bool $mysql=false): WebsiteMediaFixture
{
    $fixture=new WebsiteMediaFixture($mysql);
    $pdo=$fixture->source->db()->pdo();
    if (!$mysql && !in_array('status',array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(),'name'),true)) {
        $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active'");
    }
    return $fixture;
}

/** @param array<string,mixed> $schema */
function media_placement_write_revision(PDO $pdo,int $page,array $schema): int
{
    $next=$pdo->prepare('SELECT COALESCE(MAX(revision_number),0)+1 FROM website_page_revisions WHERE page_id=?');
    $next->execute([$page]);
    $pdo->prepare('INSERT INTO website_page_revisions (page_id,revision_number,content_json,created_at) VALUES (?,?,?,NOW())')
        ->execute([$page,(int)$next->fetchColumn(),json_encode($schema,JSON_THROW_ON_ERROR)]);
    $revision=(int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE website_pages SET current_revision_id=? WHERE id=?')->execute([$revision,$page]);
    return $revision;
}

return [
    'Media placements name only eligible current Builder pages and count exact structured native fields' => static function ():void {
        $fixture=media_placement_fixture(getenv('SITECRITTER_BUILDER_MEDIA_USAGE_MYSQL')==='1');
        try {
            $app=$fixture->source;$pdo=$app->db()->pdo();
            $image=$fixture->seed(10,'Shared image.png','Synthetic default');
            $unused=$fixture->seed(10,'Unused on saved pages.png');
            $sameOwnerOtherSite=$fixture->seed(11,'Other owned site.png');
            $foreign=$fixture->seed(12,'Foreign stored image.png');
            $path=$image['public_path'];$abs=rtrim((string)$app->config('url'),'/').$path;
            $home=$fixture->builder->homePageId;$contact=$fixture->builder->contactPageId;
            $beforeP=$pdo->query('SELECT current_revision_id FROM website_pages WHERE id='.$contact)->fetchColumn();
            $pdo->prepare('UPDATE website_pages SET published_revision_id=? WHERE id=?')->execute([$beforeP,$contact]);
            media_placement_write_revision($pdo,$home,['version'=>2,'sections'=>[
                ['type'=>'hero','image_url'=>$path,'heading'=>'Hero'],
                ['type'=>'gallery','items'=>[$path,$sameOwnerOtherSite['public_path']], 'draft_only'=>true],
                ['type'=>'content','image_url'=>$abs,'body'=>'A real native absolute alias'],
                ['type'=>'cards','items'=>[['image_url'=>ltrim($path,'/'),'body'=>'Relative placement']]],
                ['type'=>'testimonials','quotes'=>[['image_url'=>'https://elsewhere.invalid'.$path,'quote'=>'Unrelated literal']]],
                ['type'=>'cta','body'=>'Mention '.$path.' in text only','button'=>['url'=>$path]],
            ]]);
            media_placement_write_revision($pdo,$contact,['version'=>2,'sections'=>[['type'=>'hero','image_url'=>$path]],
                'page_access'=>['mode'=>'members','offer_id'=>27,'offer_revision'=>1,'visitor_copy'=>'Private warning']]);
            $pdo->prepare("UPDATE website_pages SET title='Private member schedule',slug='/private-member-schedule' WHERE id=?")->execute([$contact]);
            $unreadable=$app->builder()->createPage(1,10,['title'=>'Malformed private draft name','slug'=>'/malformed-private'],null);
            $pdo->prepare('UPDATE website_pages SET current_revision_id=? WHERE id=?')->execute([$beforeP,$unreadable]);
            $before=$fixture->state();
            $report=(new BuilderMediaPlacements($app))->inspect(1,10,7,$image['id']);
            test_assert_same(['image_id'=>$image['id'],'image_name'=>'Shared image.png','pages'=>[
                ['id'=>$home,'title'=>'Home','route'=>'/','uses'=>4]],
                'excluded'=>1,'unavailable'=>1,'truncated'=>false],$report);
            foreach (['private-member','Private member','malformed-private','Malformed private','Private warning',$path] as $excluded) {
                test_assert_true(!str_contains(json_encode($report,JSON_THROW_ON_ERROR),$excluded));
            }
            $service=new BuilderMediaPlacements($app);
            $notFound=$service->inspect(1,10,7,$unused['id']);
            test_assert_same([],$notFound['pages']);test_assert_same(1,$notFound['excluded']);test_assert_same(1,$notFound['unavailable']);
            foreach ([$sameOwnerOtherSite,$foreign] as $elsewhere) {
                test_assert_throws(static fn()=>$service->inspect(1,10,7,$elsewhere['id']),DomainException::class);
            }
            test_assert_throws(static fn()=>$service->inspect(2,10,8,$image['id']),DomainException::class);
            test_assert_throws(static fn()=>$service->inspect(1,10,9,$image['id']),DomainException::class);
            test_assert_same($before,$fixture->state());
        } finally { $fixture->cleanup(); }
    },
    'Media placements distinguish complete absence from a capped inspection and refuse stale ownership' => static function ():void {
        $fixture=media_placement_fixture();
        try {
            $app=$fixture->source;$pdo=$app->db()->pdo();
            $image=$fixture->seed(10,'Unused photo.png');
            $service=new BuilderMediaPlacements($app);
            test_assert_same(['image_id'=>$image['id'],'image_name'=>'Unused photo.png','pages'=>[],'excluded'=>0,'unavailable'=>0,'truncated'=>false],
                $service->inspect(1,10,7,$image['id']));
            $page=$pdo->prepare("INSERT INTO website_pages (website_id,title,slug,is_homepage,is_published,created_at,updated_at) VALUES (20,'Synthetic bounded page',?,0,0,NOW(),NOW())");
            for ($index=0;$index<101;++$index) {
                $page->execute(['/archive-'.$index]);
                media_placement_write_revision($pdo,(int)$pdo->lastInsertId(),['version'=>2,'sections'=>[['type'=>'content','body'=>'Not an image']]]);
            }
            $capped=$service->inspect(1,10,7,$image['id']);
            test_assert_same([], $capped['pages']);test_assert_same(true,$capped['truncated']);
            $pdo->exec('UPDATE users SET is_active=0 WHERE id=7');
            test_assert_throws(static fn()=>$service->inspect(1,10,7,$image['id']),DomainException::class);
            test_assert_true(!$pdo->inTransaction());
        } finally { $fixture->cleanup(); }
    },
];
