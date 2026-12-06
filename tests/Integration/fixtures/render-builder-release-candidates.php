<?php
declare(strict_types=1);
use App\Application;
use App\Services\BuilderRedirectPublication;
use Tests\Support\BuilderPublicationFixture;
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/Support/BuilderPublicationFixture.php';
$fixture = new BuilderPublicationFixture();
try {
    $pdo=$fixture->app->db()->pdo();
    $pdo->exec('UPDATE services SET id=1 WHERE id=10; UPDATE websites SET service_id=1 WHERE id=20; UPDATE domains SET service_id=1 WHERE service_id=10');
    $config=$fixture->app->config();$config['builder']['release_bindings'][1]=$config['builder']['release_bindings'][10];unset($config['builder']['release_bindings'][10]);
    $app=new Application($config);$pdo=$app->db()->pdo();
    if($pdo instanceof Pdo\Sqlite){$pdo->createFunction('NOW',static fn():string=>'2026-11-17 00:00:00');}else{$pdo->sqliteCreateFunction('NOW',static fn():string=>'2026-11-17 00:00:00');}
    $builder=$app->builder();$publication=new BuilderRedirectPublication($app);
    $builder->saveDraft(1,1,$fixture->source->homePageId,['title'=>'Release fixture home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Release fixture home','hero_body'=>'Welcome to this sample site.'],null);
    $builder->saveDraft(1,1,$fixture->source->contactPageId,['title'=>'Previous contact destination','slug'=>'/contact','hero_heading'=>'Previous contact destination','hero_body'=>'Find the sample office at this address.'],null);
    $about=$builder->createPage(1,1,['title'=>'Previous about copy','slug'=>'/about','hero_heading'=>'Previous about copy','hero_body'=>'This is the original revision of the About page.'],null);
    $publication->save(1,1,1,0,'/old -> /contact',[]);
    test_assert_same(null,$publication->selected(1,1));
    $first=$publication->publish(1,1,1,1,$publication->review(1,1)['candidate']['id']);
    $previous=$publication->selectedDelivery(1,1);
    $builder->saveDraft(1,1,$about,['title'=>'Next about destination','slug'=>'/about-us','hero_heading'=>'Next about destination','hero_body'=>'This revision uses the updated About page.'],null);
    $publication->save(1,1,1,2,"/old -> /about-us\n/earlier -> /old\n/about -> /about-us",[]);
    test_assert_same($previous,$publication->selectedDelivery(1,1));
    test_assert_throws(fn()=>$publication->publish(1,1,1,3,$first),RuntimeException::class,'changed');
    test_assert_same($previous,$publication->selectedDelivery(1,1));
    $publication->publish(1,1,1,3,$publication->review(1,1)['candidate']['id']);
    $next=$publication->selectedDelivery(1,1);
    $publication->rollback(1,1,1,4,$first);
    test_assert_same($previous,$publication->selectedDelivery(1,1));
    test_assert_same([],glob($fixture->source->root.'/published/*'));
    $payload=json_encode(['previous'=>$previous,'next'=>$next],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
} finally {$fixture->cleanup();}
fwrite(STDOUT,$payload."\n");
