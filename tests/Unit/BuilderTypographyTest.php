<?php
declare(strict_types=1);

use App\Services\BuilderTypography;
use App\Services\BuilderSettingsSnapshot;
use App\Services\BuilderSettingsSubmission;
use App\Services\BuilderSiteSettings;
use App\Services\BuilderReleaseAssets;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Builder typography accepts only fixed tokens and preserves omitted saved choices' => static function(): void {
        $settings = new BuilderSiteSettings();
        test_assert_same('original', $settings->hydrate(null)['font_pair']);
        foreach (array_keys(BuilderTypography::choices()) as $pair) {
            test_assert_same($pair, $settings->fromInput(['font_pair'=>$pair])['font_pair']);
            test_assert_same($pair, $settings->fromInput([], ['font_pair'=>$pair])['font_pair']);
            test_assert_same($pair, $settings->hydrate(json_encode(['font_pair'=>$pair], JSON_THROW_ON_ERROR))['font_pair']);
        }
        foreach (['', 'EDITORIAL', ' editorial ', 'url(https://font.invalid)', '</style><script>x</script>', [], null, 7] as $bad) {
            test_assert_same('original', $settings->hydrate(['font_pair'=>$bad])['font_pair']);
            test_assert_throws(fn()=>$settings->fromInput(['font_pair'=>$bad]), RuntimeException::class);
            $read=(new BuilderSettingsSubmission())->read(['website_name'=>'Synthetic', 'font_pair'=>$bad]);
            test_assert_true(isset($read['errors']['font_pair']));
            test_assert_same('', BuilderTypography::styles($bad));
        }
        test_assert_same('', BuilderTypography::styles('original'));
    },
    'Builder typography is included in scoped versioned public snapshots without theme secrets' => static function(): void {
        $website=['id'=>20,'name'=>'Synthetic','theme_json'=>'{"font_pair":"editorial","smtp_password":"PRIVATE"}'];
        $one=BuilderSettingsSnapshot::forWebsite($website,10);
        test_assert_same('editorial',$one['values']['font_pair']);
        test_assert_same(false,str_contains(json_encode($one,JSON_THROW_ON_ERROR),'PRIVATE'));
        $website['theme_json']='{"font_pair":"modern"}';
        test_assert_true($one['version']!==BuilderSettingsSnapshot::forWebsite($website,10)['version']);
        test_assert_true($one['version']!==BuilderSettingsSnapshot::forWebsite($website,11)['version']);
    },
    'Builder typography native validation retains other fields and omission cannot silently reset a font' => static function(): void {
        with_builder_draft_controller(static function($app): void {
            $post=['_csrf'=>'synthetic-browser-token','website_name'=>'Synthetic Site','font_pair'=>'editorial'];
            test_assert_same(302,builder_draft_request($app,'/services/10/builder/settings',$post)['status']);
            $before=BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
            $bad=builder_draft_request($app,'/services/10/builder/settings',array_replace($post,['font_pair'=>'</option><script>window.fontAttack=true</script>','footer_text'=>'Retain this footer']));
            test_assert_same(422,$bad['status']);
            test_assert_true(str_contains($bad['body'],'settings-font-error'));
            test_assert_true(str_contains($bad['body'],'Retain this footer'));
            test_assert_same(false,str_contains($bad['body'],'window.fontAttack'));
            test_assert_same($before,BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10));
            unset($post['font_pair']);$post['footer_text']='Older form footer';
            test_assert_same(302,builder_draft_request($app,'/services/10/builder/settings',$post)['status']);
            test_assert_same('editorial',BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10)['values']['font_pair']);
        });
    },
    'Builder typography choices are captured in checked pages while original keeps legacy output' => static function(): void {
        $fixture=new BuilderPublicationFixture();
        try {
            $builder=$fixture->app->builder();
            $original=$builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
            $builder->updateWebsiteSettings(1,10,['website_name'=>'Synthetic Site','font_pair'=>'original'],null);
            test_assert_same($original,$builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid',''));
            foreach (['modern','editorial','humanist'] as $pair) {
                $builder->updateWebsiteSettings(1,10,['website_name'=>'Synthetic Site','font_pair'=>$pair],null);
                $candidate=$builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
                BuilderReleaseAssets::verify($candidate);
                test_assert_true($candidate['id']!==$original['id']);
                $manifest=json_decode($candidate['manifestJson'],true,512,JSON_THROW_ON_ERROR);
                test_assert_same(['name','accent','footer_text'],array_keys($manifest['appearance']));
                foreach (['index.html','contact/index.html'] as $file) {
                    test_assert_true(str_contains($candidate['files'][$file],'data-builder-typography="'.$pair.'"'));
                    test_assert_same(['size'=>strlen($candidate['files'][$file]),'sha256'=>hash('sha256',$candidate['files'][$file])],$manifest['files'][$file]);
                }
                $preview=$builder->previewHtml(1,10,$fixture->source->homePageId);
                test_assert_true(str_contains($preview,BuilderTypography::styles($pair)));
                test_assert_same(false,str_contains(BuilderTypography::styles($pair),'url('));
                test_assert_same(false,str_contains(BuilderTypography::styles($pair),'@import'));
                test_assert_same(['.','..'],scandir($fixture->source->root.'/published'));
            }
            test_assert_throws(fn()=>$builder->buildWebsiteRelease(2,10,'https://site.customer-1.invalid',''),RuntimeException::class);
        } finally {$fixture->cleanup();}
    },
    'Builder typography edits never rewrite selected release bytes and rollback restores the earlier font' => static function(): void {
        $fixture=new BuilderPublicationFixture();
        try {
            $builder=$fixture->app->builder();
            $builder->updateWebsiteSettings(1,10,['website_name'=>'Synthetic Site','font_pair'=>'editorial'],null);
            $first=$fixture->publish();$selected=$fixture->publication->selectedDelivery(1,10);
            $builder->updateWebsiteSettings(1,10,['website_name'=>'Synthetic Site','font_pair'=>'humanist'],null);
            test_assert_same($selected,$fixture->publication->selectedDelivery(1,10));
            $second=$fixture->publish();test_assert_true($first!==$second);
            test_assert_true(str_contains($fixture->publication->selectedDelivery(1,10)['artifact']['files']['index.html'],'data-builder-typography="humanist"'));
            $fixture->publication->rollback(1,10,1,$fixture->revision(),$first);
            test_assert_same($selected,$fixture->publication->selectedDelivery(1,10));
            test_assert_same('humanist',$builder->websiteForCustomerService(1,10)['website']['theme']['font_pair']);
        } finally {$fixture->cleanup();}
    },
    'Builder typography late audit failure rolls back font metadata event and audit together' => static function(): void {
        with_builder_draft_controller(static function($app): void {
            $pdo=$app->db()->pdo();
            $before=BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
            $events=(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn();
            $audits=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            $pdo->exec("CREATE TRIGGER reject_font BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'Synthetic font failure'); END");
            test_assert_throws(fn()=>$app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Refused','font_pair'=>'editorial'],null,$before['version']),PDOException::class);
            test_assert_same($before,BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10));
            test_assert_same($events,(int)$pdo->query('SELECT COUNT(*) FROM service_events')->fetchColumn());
            test_assert_same($audits,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_same(false,$pdo->inTransaction());
        });
    },
];
