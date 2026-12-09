<?php
declare(strict_types=1);

use App\Application;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
use App\Services\BuilderSettingsConflict;
use App\Services\BuilderSettingsSnapshot;
use App\Services\BuilderSettingsSubmission;
use App\Services\BuilderSiteSettings;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

function checkedLanguageBody(CheckedBuilderReleaseHttp $delivery, string $path): string
{
    $response=$delivery->respond(1,10,'site.customer-1.invalid','GET',$path);
    test_assert_same(200,(new ReflectionProperty(Response::class,'status'))->getValue($response));
    return (new ReflectionProperty(Response::class,'body'))->getValue($response);
}

/** @return array{identity:string,version:string,values:array<string,string>} */
function languageDraftVersion(Application $app): array
{
    return BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
}

return [
    'Builder document language accepts only explicit supported choices and safely defaults legacy data to English' => static function ():void {
        $settings=new BuilderSiteSettings();
        test_assert_same('en',$settings->hydrate(null)['content_language']);
        foreach (['', 'fr-ca', 'zz', '../fr', 'fr" lang="x', [['es']], str_repeat('x', 128)] as $bad) {
            test_assert_same(null,BuilderSiteSettings::documentLanguage($bad));
            test_assert_same('en',$settings->hydrate(['content_language'=>$bad])['content_language']);
            $parsed=(new BuilderSettingsSubmission())->read(['website_name'=>'Native language fixture','content_language'=>$bad]);
            test_assert_true(isset($parsed['errors']['content_language']));
            test_assert_true(!isset($parsed['values']['content_language']));
            test_assert_throws(static fn()=>$settings->fromInput(['website_name'=>'Native language fixture','content_language'=>$bad]),RuntimeException::class,'listed website content languages');
        }
        foreach (['en','fr-CA','es-MX','zh-Hant','pt-BR'] as $tag) {
            test_assert_same($tag,BuilderSiteSettings::documentLanguage($tag));
            test_assert_same($tag,(new BuilderSettingsSubmission())->read(['website_name'=>'Native language fixture','content_language'=>$tag])['values']['content_language']);
        }
        test_assert_same('fr-CA',$settings->fromInput(['website_name'=>'Retain selection','footer_text'=>'Updated footer'],['content_language'=>'fr-CA'])['content_language']);
    },
    'Builder language saves only to draft settings and changes checked HTTP language only after explicit selection' => static function ():void {
        $f=new BuilderPublicationFixture();
        try {
            $initial=$f->publish();
            $delivery=new CheckedBuilderReleaseHttp($f->publication);
            $home=checkedLanguageBody($delivery,'/');
            $contact=checkedLanguageBody($delivery,'/contact/');
            test_assert_true(str_contains($home,'<html lang="en">'));
            test_assert_true(str_contains($contact,'<html lang="en">'));
            $before=languageDraftVersion($f->app);
            $result=$f->app->builder()->updateWebsiteSettings(1,10,['website_name'=>$before['values']['website_name'],'content_language'=>'fr-CA'],1,$before['version']);
            test_assert_same('fr-CA',$result['values']['content_language']);
            test_assert_true($before['version']!==$result['version']);
            test_assert_throws(static fn()=>$f->app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Stale name','content_language'=>'es'],1,$before['version']),BuilderSettingsConflict::class);
            test_assert_true(str_contains($f->app->builder()->previewHtml(1,10,$f->source->homePageId),'<html lang="fr-CA">'));
            test_assert_true(str_contains($f->app->builder()->previewHtml(1,10,$f->source->contactPageId),'<html lang="fr-CA">'));
            test_assert_same($home,checkedLanguageBody($delivery,'/'));
            test_assert_same($contact,checkedLanguageBody($delivery,'/contact/'));
            test_assert_throws(static fn()=>$f->publication->publish(1,10,1,$f->revision(),$initial),RuntimeException::class,'Review this release again');
            test_assert_same($initial,$f->publication->context(1,10)['redirect_state']['selected_release_id']);
            test_assert_true($f->publish()!==$initial);
            $new=checkedLanguageBody($delivery,'/');
            test_assert_true(str_contains($new,'<html lang="fr-CA">'));
            test_assert_true(str_contains($new,'Public sample home.'),'Changing language metadata does not translate the authored copy.');
            test_assert_true(str_contains(checkedLanguageBody($delivery,'/contact/'),'<html lang="fr-CA">'));
        } finally { $f->cleanup(); }
    },
    'Legacy Builder generated pages stay byte exact until an explicit repeat publication' => static function ():void {
        $f=new BuilderPublicationFixture();
        try {
            $app=$f->source->application(); $builder=$app->builder();
            $builder->publishWebsite(1,10,1);
            $root=$f->source->root.'/published/index.html';
            $contact=$f->source->root.'/published/contact/index.html';
            $homeBefore=file_get_contents($root);$contactBefore=file_get_contents($contact);
            test_assert_true(is_string($homeBefore)&&str_contains($homeBefore,'<html lang="en">'));
            test_assert_true(is_string($contactBefore)&&str_contains($contactBefore,'<html lang="en">'));
            $snapshot=languageDraftVersion($app);
            $builder->updateWebsiteSettings(1,10,['website_name'=>$snapshot['values']['website_name'],'content_language'=>'es-MX'],1,$snapshot['version']);
            test_assert_same($homeBefore,file_get_contents($root));
            test_assert_same($contactBefore,file_get_contents($contact));
            test_assert_true(str_contains($builder->previewHtml(1,10,$f->source->homePageId),'<html lang="es-MX">'));
            $builder->publishWebsite(1,10,1);
            test_assert_true(str_contains((string)file_get_contents($root),'<html lang="es-MX">'));
            test_assert_true(str_contains((string)file_get_contents($contact),'<html lang="es-MX">'));
        } finally { $f->cleanup(); }
    },
];
