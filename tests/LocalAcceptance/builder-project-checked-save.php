<?php

declare(strict_types=1);

use App\Hosting\CheckedBuilderReleaseHttp;
use App\Services\BuilderPrivateProjectMedia;
use App\Services\BuilderProjectDraftPackageWriter;
use App\Services\BuilderProjectDraftSave;
use App\Services\BuilderProjectManifest;
use App\Services\BuilderProjectPreviewTarget;
use Tests\Support\BuilderPublicationFixture;

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/BuilderPublicationFixture.php';

$f = new BuilderPublicationFixture(10);
try {
    $f->publication->context(1,10);
    $pdo=$f->app->db()->pdo();
    $pdo->exec("DELETE FROM website_page_revisions; DELETE FROM website_pages;
        ALTER TABLE website_assets ADD COLUMN size_bytes INTEGER NOT NULL DEFAULT 0;
        CREATE TABLE IF NOT EXISTS website_articles(id INTEGER,website_id INTEGER);
        CREATE TABLE IF NOT EXISTS website_store_products(id INTEGER,website_id INTEGER);
        CREATE TABLE IF NOT EXISTS website_store_estimates(id INTEGER,website_id INTEGER);
        CREATE TABLE IF NOT EXISTS forum_categories(id INTEGER,website_id INTEGER);
        CREATE TABLE IF NOT EXISTS paid_access_member_portals(website_id INTEGER);

        CREATE TABLE website_builder_project_media(website_id INTEGER,id TEXT,mime TEXT,sha256 TEXT,body BLOB,PRIMARY KEY(website_id,id));
        CREATE TABLE website_builder_project_receipts(website_id INTEGER PRIMARY KEY,authorization_id TEXT,archive_sha256 TEXT,actor_user_id INTEGER,page_id INTEGER,created_at TEXT);");
    $public=new CheckedBuilderReleaseHttp($f->publication);
    $host='site.customer-1.invalid';
    $status=static fn(App\Http\Response $response):int=>(new ReflectionProperty($response,'status'))->getValue($response);
    $responseBody=static fn(App\Http\Response $response):string=>(new ReflectionProperty($response,'body'))->getValue($response);
    $image=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=',true);
    test_assert_true(is_string($image));
    $imageDigest=hash('sha256',$image);
    $publishedImage='/media/'.$imageDigest.'.png';
    $body='{"version":1,"blocks":[{"type":"hero","heading":"Imported editable proof","body":"Project text stays a draft.","image_asset":"photo","image_alt":""}]}';
    $manifest=['format'=>BuilderProjectManifest::FORMAT,'version'=>1,'site'=>['name'=>'Safe project','accent'=>'#345789','footer_text'=>'','seo_title'=>'','seo_description'=>''],
        'pages'=>[['id'=>'home','route'=>'/','title'=>'Imported project home','seo_title'=>'Imported project title','seo_description'=>'Imported description',
            'file'=>'pages/home.json','bytes'=>strlen($body),'sha256'=>hash('sha256',$body),'asset_refs'=>['photo'],'route_refs'=>[]]],
        'assets'=>[['id'=>'photo','file'=>'media/photo.png','mime'=>'image/png','bytes'=>strlen($image),'sha256'=>$imageDigest]],
        'omitted'=>['protected_pages'=>0,'unavailable_media'=>0,'unresolved_links'=>0]];
    $bytes=BuilderProjectDraftPackageWriter::write(json_encode($manifest,JSON_THROW_ON_ERROR),['pages/home.json'=>$body,'media/photo.png'=>$image]);
    $path=$f->source->root.'/fixture.sitecritter';
    file_put_contents($path,$bytes);
    $archive=new ZipArchive();
    test_assert_same(true,$archive->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS));
    $digest=hash('sha256',$bytes);
    $inspect=new BuilderProjectPreviewTarget($f->app);
    $current=$inspect->current(1,10,1);
    test_assert_true($current['checked']); test_assert_true($current['available']);
    $save=new BuilderProjectDraftSave($f->app);
    $receipt=str_repeat('6',64);
    $counts=static fn():array=>array_map(static fn(string $table):int=>(int)$pdo->query("SELECT count(*) FROM $table")->fetchColumn(),
        ['website_pages','website_page_revisions','website_builder_project_media','website_builder_project_receipts','website_builder_releases']);
    $before=$counts();
    $unsupportedBody=str_replace('"heading":"Imported editable proof"','"heading":"Imported editable proof","caption":"A promised setting"',$body);
    $unsupported=$manifest;
    $unsupported['pages'][0]['bytes']=strlen($unsupportedBody);
    $unsupported['pages'][0]['sha256']=hash('sha256',$unsupportedBody);
    $unsupportedBytes=BuilderProjectDraftPackageWriter::write(json_encode($unsupported,JSON_THROW_ON_ERROR),['pages/home.json'=>$unsupportedBody,'media/photo.png'=>$image]);
    $unsupportedPath=$f->source->root.'/unsupported-fixture.sitecritter';
    file_put_contents($unsupportedPath,$unsupportedBytes);
    $unsupportedArchive=new ZipArchive();
    test_assert_same(true,$unsupportedArchive->open($unsupportedPath,ZipArchive::RDONLY|ZipArchive::CHECKCONS));
    try {
        test_assert_throws(static fn()=>$save->save(1,10,1,$current['fingerprint'],$receipt,hash('sha256',$unsupportedBytes),$unsupportedArchive),
            DomainException::class,'cannot yet preserve');
    } finally { $unsupportedArchive->close(); }
    test_assert_same($before,$counts());

    $pdo->exec("CREATE TRIGGER held_project_late_error BEFORE INSERT ON website_builder_project_receipts
        BEGIN SELECT RAISE(ABORT,'synthetic late project receipt error'); END");
    test_assert_throws(static fn()=>$save->save(1,10,1,$current['fingerprint'],$receipt,$digest,$archive),PDOException::class);
    test_assert_same($before,$counts());
    $pdo->exec('DROP TRIGGER held_project_late_error');
    $pdo->exec("UPDATE websites SET name='Changed owner site before Save' WHERE id=20");
    test_assert_throws(static fn()=>$save->save(1,10,1,$current['fingerprint'],$receipt,$digest,$archive),DomainException::class,'target changed');
    test_assert_same($before,$counts());
    $current=$inspect->current(1,10,1);
    $page=$save->save(1,10,1,$current['fingerprint'],$receipt,$digest,$archive);
    test_assert_true($page>0);
    test_assert_same([1,1,1,1,0],$counts());
    test_assert_same($page,$save->save(1,10,1,$current['fingerprint'],$receipt,$digest,$archive));
    test_assert_throws(static fn()=>$save->save(1,10,1,$current['fingerprint'],str_repeat('7',64),$digest,$archive),DomainException::class,'already has');
    test_assert_same([1,1,1,1,0],$counts());
    test_assert_same(404,$status($public->respond(1,10,$host,'GET','/')));
    test_assert_same(404,$status($public->respond(1,10,$host,'GET',$publishedImage)));
    $privateId=(string)$pdo->query('SELECT id FROM website_builder_project_media WHERE website_id=20')->fetchColumn();
    $privatePath=BuilderPrivateProjectMedia::route(10,$privateId);
    test_assert_same($image,(new BuilderPrivateProjectMedia($f->app))->read(20,$privateId)['bytes']);
    test_assert_throws(static fn()=>(new BuilderPrivateProjectMedia($f->app))->read(21,$privateId),DomainException::class);
    test_assert_same(404,$status($public->respond(1,10,$host,'GET',$privatePath)));
    $draft=$f->app->builder()->previewHtml(1,10,$page);
    test_assert_true(str_contains($draft,$privatePath));
    test_assert_true(str_contains($draft,'Imported editable proof'));
    $f->app->builder()->saveDraft(1,10,$page,['slug'=>'/','title'=>'Updated imported title','is_homepage'=>'1','content_mode'=>'blocks',
        'block_stack_json'=>json_encode([['type'=>'hero','heading'=>'Updated after native editor save','body'=>'Edited draft.',
            'image_url'=>$privatePath,'image_alt'=>'']],JSON_THROW_ON_ERROR)],1);
    $resaved=$f->app->builder()->previewHtml(1,10,$page);
    test_assert_true(str_contains($resaved,$privatePath));
    test_assert_true(str_contains($resaved,'Updated after native editor save'));
    test_assert_true(!is_dir($f->source->root.'/uploads'));
    $f->publish();
    $selected=$public->respond(1,10,$host,'GET','/');
    test_assert_same(200,$status($selected));
    test_assert_true(str_contains($responseBody($selected),$publishedImage));
    test_assert_true(!str_contains($responseBody($selected),$privatePath));
    $delivered=$public->respond(1,10,$host,'GET',$publishedImage);
    test_assert_same(200,$status($delivered));
    test_assert_same($image,$responseBody($delivered));
    test_assert_same(404,$status($public->respond(1,10,$host,'GET',$privatePath)));
    $archive->close();
    echo "PASS late rollback, stale target and replay, private draft, and exact image from checked release\n";
} finally { $f->cleanup(); }
