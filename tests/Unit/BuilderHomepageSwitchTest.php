<?php
declare(strict_types=1);

use App\Application;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
use App\Services\BuilderHomepageDrafts;
use App\Services\ManagedPathRegistry;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';

/** @return list<array<string,mixed>> */
function savedHomepageSnapshot(Application $app): array
{
    return $app->db()->pdo()->query('SELECT p.id,p.title,p.slug,p.is_homepage,p.seo_title,p.seo_description,p.is_published,
        p.current_revision_id,p.published_revision_id,r.content_json AS body
        FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id ORDER BY p.id')->fetchAll();
}

/** @return array{int,string} */
function reviewedHomepageResponse(Response $response): array
{
    return [(new ReflectionProperty(Response::class,'status'))->getValue($response),(new ReflectionProperty(Response::class,'body'))->getValue($response)];
}

/** @param array<string,mixed> $home @param array<string,mixed> $other */
function switchSyntheticHomepage(Application $app, array $home, array $other, string $oldAddress, int $actor=1, int $customer=1): void
{
    (new BuilderHomepageDrafts($app))->switchDraftHomepage($customer,10,$actor,(int)$home['id'],(int)$home['current_revision_id'],
        (int)$other['id'],(int)$other['current_revision_id'],$oldAddress);
}

return [
    'Homepage switch modifies only saved identities and keeps exact checked public HTTP, asset selection and link report' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $pdo = $fixture->app->db()->pdo();
            $pdo->exec("UPDATE website_pages SET seo_title='Synthetic retained SEO title', seo_description='Synthetic retained SEO description' WHERE slug='/contact'");
            $fixture->app->builder()->saveDraft(1,10,$fixture->source->homePageId,[
                'title'=>'Home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Home',
                'hero_body'=>'Public sample home.','button_label'=>'Old contact link','button_url'=>'/contact',
            ],null);
            $selected = $fixture->publish();
            $delivery = new CheckedBuilderReleaseHttp($fixture->publication);
            $serve = static fn (string $route): array => reviewedHomepageResponse($delivery->respond(1,10,'site.customer-1.invalid','GET',$route));
            [$home,$other]=savedHomepageSnapshot($fixture->app);
            $beforeRoot=$serve('/'); $beforeContact=$serve('/contact/'); $beforeSitemap=$serve('/sitemap.xml');
            test_assert_same(200,$beforeRoot[0]);test_assert_same(200,$beforeContact[0]);test_assert_same(200,$beforeSitemap[0]);
            test_assert_true(str_contains($beforeRoot[1],'Public sample home.'));
            test_assert_true(str_contains($beforeContact[1],'Contact our sample team.'));
            switchSyntheticHomepage($fixture->app,$home,$other,'/former/home');
            [$afterHome,$afterOther]=savedHomepageSnapshot($fixture->app);
            foreach ([[$home,$afterHome],[$other,$afterOther]] as [$old,$new]) {
                foreach (['id','title','seo_title','seo_description','body','is_published','published_revision_id'] as $key) {
                    test_assert_same($old[$key],$new[$key],$key . ' must not be changed.');
                }
                test_assert_true($old['current_revision_id'] !== $new['current_revision_id']);
            }
            test_assert_same('/former/home',$afterHome['slug']);test_assert_same(0,(int)$afterHome['is_homepage']);
            test_assert_same('/',$afterOther['slug']);test_assert_same(1,(int)$afterOther['is_homepage']);
            test_assert_same($beforeRoot,$serve('/'));test_assert_same($beforeContact,$serve('/contact/'));test_assert_same($beforeSitemap,$serve('/sitemap.xml'));
            test_assert_same(404,$serve('/former/home/')[0]);
            $context=$fixture->publication->context(1,10);
            test_assert_same($selected,$context['redirect_state']['selected_release_id']);
            test_assert_same('', $context['redirect_state']['rules_text']);
            $report=$fixture->publication->review(1,10);
            test_assert_true(str_contains(json_encode($report['report'],JSON_THROW_ON_ERROR),'/contact'));
            test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.homepage_draft_switched' AND actor_user_id=1")->fetchColumn());
            test_assert_throws(static fn()=>switchSyntheticHomepage($fixture->app,$home,$other,'/another'),DomainException::class,'saved homepage changed');
            test_assert_same([$afterHome,$afterOther],savedHomepageSnapshot($fixture->app));
        } finally { $fixture->cleanup(); }
    },
    'Homepage switch keeps actual legacy published files unchanged and refuses stale, reserved, protected, unauthorized and occupied attempts' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $app=$fixture->source->application();
            $app->builder()->publishWebsite(1,10,1);
            $root=$fixture->source->root.'/published';
            $rootFile=$root.'/index.html';
            $contactFile=$root.'/contact/index.html';
            $legacyRoot=file_get_contents($rootFile);
            $legacyContact=file_get_contents($contactFile);
            test_assert_true(is_string($legacyRoot));test_assert_true(is_string($legacyContact));
            [$home,$other]=savedHomepageSnapshot($app);
            $pdo=$app->db()->pdo();
            test_assert_throws(static fn()=>switchSyntheticHomepage($app,$home,$other,'/contact'),DomainException::class,'already uses');
            $registry = new class implements ManagedPathRegistry {
                public function rootsForService(int $serviceId,int $customerId): array { return $serviceId===10&&$customerId===1?['/blog']:[]; }
            };
            $managedApp = new Application($app->config(),null,$registry);
            $managedApp->db()->pdo()->sqliteCreateFunction('NOW',static fn (): string=>'2026-01-01 00:00:00');
            test_assert_throws(static fn()=>switchSyntheticHomepage($managedApp,$home,$other,'/blog/archived-home'),RuntimeException::class,'managed content');
            $savedRevisionCount=(int)$pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn();
            $pdo->exec("CREATE TRIGGER reject_synthetic_home_switch BEFORE INSERT ON service_events
                WHEN NEW.event_type='builder_homepage_draft_switched' BEGIN SELECT RAISE(ABORT,'synthetic receipt failure'); END");
            test_assert_throws(static fn()=>switchSyntheticHomepage($app,$home,$other,'/formerly-home'),PDOException::class,'synthetic receipt failure');
            test_assert_same([$home,$other],savedHomepageSnapshot($app));
            test_assert_same($savedRevisionCount,(int)$pdo->query('SELECT COUNT(*) FROM website_page_revisions')->fetchColumn());
            $pdo->exec('DROP TRIGGER reject_synthetic_home_switch');
            test_assert_throws(static fn()=>switchSyntheticHomepage($app,$home,$other,'/former',1,2),DomainException::class,'permissions changed');
            $pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
            test_assert_throws(static fn()=>switchSyntheticHomepage($app,$home,$other,'/former'),DomainException::class,'permissions changed');
            $pdo->exec('UPDATE users SET is_active=1 WHERE id=1');
            $wrongVersion=$other;$wrongVersion['current_revision_id']=1;
            test_assert_throws(static fn()=>switchSyntheticHomepage($app,$home,$wrongVersion,'/former'),DomainException::class,'A saved page changed');
            $pdo->exec("UPDATE website_pages SET is_homepage=1 WHERE slug='/contact'");
            test_assert_throws(static fn()=>switchSyntheticHomepage($app,$home,$other,'/former'),DomainException::class,'exactly one');
            $pdo->exec("UPDATE website_pages SET is_homepage=0 WHERE slug='/contact'");
            $chosenRevision=(int)$other['current_revision_id'];
            $restricted=json_decode($other['body'],true,512,JSON_THROW_ON_ERROR);
            $restricted['page_access']=['mode'=>'members','offer_id'=>77,'offer_revision'=>1,'visitor_copy'=>'Synthetic private fixtures'];
            $update=$pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
            $update->execute([json_encode($restricted,JSON_THROW_ON_ERROR),$chosenRevision]);
            test_assert_throws(static fn()=>switchSyntheticHomepage($app,$home,$other,'/former'),DomainException::class,'Everyone');
            $update->execute([$other['body'],$chosenRevision]);
            test_assert_same([$home,$other],savedHomepageSnapshot($app));
            test_assert_same($legacyRoot,file_get_contents($rootFile));test_assert_same($legacyContact,file_get_contents($contactFile));
            switchSyntheticHomepage($app,$home,$other,'/former');
            test_assert_same($legacyRoot,file_get_contents($rootFile));test_assert_same($legacyContact,file_get_contents($contactFile));
            test_assert_true(!is_file($root.'/former/index.html'));
        } finally { $fixture->cleanup(); }
    },
    'Competing native MariaDB homepage requests from the same reviewed snapshot have exactly one winner' => static function (): void {
        if (getenv('SITECRITTER_HOMEPAGE_MYSQL') !== '1') { return; }
        $fixture=new WebsiteMediaFixture(true);
        $pdo=$fixture->source->db()->pdo();
        $processes=[];
        try {
            $source=array_values(array_filter(savedHomepageSnapshot($fixture->source),
                static fn (array $page):bool=>in_array((int)$page['id'],[$fixture->builder->homePageId,$fixture->builder->contactPageId],true)));
            [$home,$other]=$source;
            $pdo->beginTransaction();
            $pdo->query('SELECT id FROM users WHERE id=7 FOR UPDATE')->closeCursor();
            $code=<<<'PHP'
                require 'tests/bootstrap.php';
                require 'tests/Support/WebsiteMediaFixture.php';
                $app=WebsiteMediaFixture::open($argv[1],'https://platform.example.test');
                echo "ready\n";flush();
                try {
                    (new App\Services\BuilderHomepageDrafts($app))->switchDraftHomepage(1,10,7,(int)$argv[2],(int)$argv[3],(int)$argv[4],(int)$argv[5],$argv[6]);
                    echo "saved\n";
                } catch (DomainException $e) {
                    echo $e->getMessage(),"\n";
                }
                PHP;
            foreach (['/older-home-a','/older-home-b'] as $address) {
                $process=proc_open([PHP_BINARY,'-r',$code,$fixture->root,(string)$home['id'],(string)$home['current_revision_id'],
                    (string)$other['id'],(string)$other['current_revision_id'],$address],
                    [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2));
                test_assert_true(is_resource($process));
                $processes[]=[$process,$pipes];
                fclose($pipes[0]);
                stream_set_timeout($pipes[1],10);
                test_assert_same("ready\n",fgets($pipes[1]));
            }
            $pdo->commit();
            $outcomes=[];
            foreach ($processes as [$process,$pipes]) {
                $outcomes[]=trim((string)fgets($pipes[1]));
                test_assert_same('',stream_get_contents($pipes[2]));
                fclose($pipes[1]);fclose($pipes[2]);
                test_assert_same(0,proc_close($process));
            }
            $processes=[];
            sort($outcomes);
            test_assert_same(['The saved homepage changed. Reopen Builder to review the latest pages.','saved'],$outcomes);
            $after=array_values(array_filter(savedHomepageSnapshot($fixture->source),
                static fn (array $page):bool=>in_array((int)$page['id'],[$fixture->builder->homePageId,$fixture->builder->contactPageId],true)));
            test_assert_true(in_array($after[0]['slug'],['/older-home-a','/older-home-b'],true));
            test_assert_same('/',$after[1]['slug']);
            test_assert_same($home['body'],$after[0]['body']);
            test_assert_same($other['body'],$after[1]['body']);
            test_assert_same(1,(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.homepage_draft_switched'")->fetchColumn());
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            foreach ($processes as [$p,$pipes]) {
                if (is_resource($p)) { proc_terminate($p); }
                foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
                if (is_resource($p)) { proc_close($p); }
            }
            $fixture->cleanup();
        }
    },
];
