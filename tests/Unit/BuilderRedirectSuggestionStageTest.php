<?php
declare(strict_types=1);

use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

function stagedRedirectChoice(BuilderPublicationFixture $fixture,string $line): string
{
    $tokens=$fixture->publication->context(1,10)['suggestion_tokens'];
    $token=array_search($line,$tokens,true);
    test_assert_true(is_string($token));
    return $token;
}

/** @return array{int,array<string,string>,string} */
function stagedRedirectPublic(BuilderPublicationFixture $fixture,string $path): array
{
    $response=(new CheckedBuilderReleaseHttp($fixture->publication))->respond(1,10,'site.customer-1.invalid','GET',$path);
    return [(new ReflectionProperty(Response::class,'status'))->getValue($response),
        (new ReflectionProperty(Response::class,'headers'))->getValue($response),
        (new ReflectionProperty(Response::class,'body'))->getValue($response)];
}

return [
    'Staging one exact redirect preserves the owner text and existing public bytes through the separate save barrier' => static function ():void {
        $f=new BuilderPublicationFixture();
        try {
            $selected=$f->publish();$rev=$f->revision();
            $legacy=stagedRedirectPublic($f,'/contact/');
            $sitemap=stagedRedirectPublic($f,'/sitemap.xml');
            test_assert_same(200,$legacy[0]);
            $f->rename('/reach');
            $choice=stagedRedirectChoice($f,'/contact -> /reach');
            $current=$f->publication->context(1,10)['redirect_state'];
            $pdo=$f->app->db()->pdo();
            $audits=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
            $releases=(int)$pdo->query('SELECT COUNT(*) FROM website_builder_releases')->fetchColumn();
            $old='  /earlier -> /  ' . chr(13) . chr(10) . chr(13) . chr(10);
            $result=$f->publication->stageSuggestion(1,10,$rev,$choice,$old,[]);
            test_assert_same(['rules'=>$old.'/contact -> /reach','changed'=>true],$result);
            test_assert_same(['rules'=>$result['rules'],'changed'=>false],$f->publication->stageSuggestion(1,10,$rev,$choice,$result['rules'],[]));
            $differentSpacing=$old.'  /contact   ->    /reach/  ';
            test_assert_same(['rules'=>$differentSpacing,'changed'=>false],$f->publication->stageSuggestion(1,10,$rev,$choice,$differentSpacing,[]));
            test_assert_throws(static fn()=>$f->publication->stageSuggestion(1,10,$rev,$choice,$old.'/contact -> /',[]),RuntimeException::class,'different destination');
            test_assert_throws(static fn()=>$f->publication->stageSuggestion(1,10,$rev,$choice,$old,[$f->source->contactPageId]),RuntimeException::class,'saved Builder page available to everyone');
            test_assert_throws(static fn()=>$f->publication->stageSuggestion(1,10,$rev,str_repeat('a',64),$old,[]),RuntimeException::class,'changed');
            test_assert_throws(static fn()=>$f->publication->stageSuggestion(1,10,$rev,$choice,str_repeat('x',8193),[]),RuntimeException::class,'within 8 KiB');
            test_assert_same($current,$f->publication->context(1,10)['redirect_state']);
            test_assert_same($audits,(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn());
            test_assert_same($releases,(int)$pdo->query('SELECT COUNT(*) FROM website_builder_releases')->fetchColumn());
            test_assert_same($legacy,stagedRedirectPublic($f,'/contact/'));
            test_assert_same($sitemap,stagedRedirectPublic($f,'/sitemap.xml'));
            test_assert_true(!str_contains(json_encode($f->publication->review(1,10)['report'],JSON_THROW_ON_ERROR),'A proposed redirect is being used.'));
            $f->publication->save(1,10,1,$rev,$result['rules'],[]);
            test_assert_same($result['rules'],$f->publication->context(1,10)['redirect_state']['rules_text']);
            test_assert_same($selected,$f->publication->context(1,10)['redirect_state']['selected_release_id']);
            test_assert_same($legacy,stagedRedirectPublic($f,'/contact/'));
            test_assert_same(404,stagedRedirectPublic($f,'/reach/')[0]);
            test_assert_true($f->publish()!==$selected);
            $moved=stagedRedirectPublic($f,'/contact/');
            test_assert_same(308,$moved[0]);
            test_assert_same('https://site.customer-1.invalid/reach/',$moved[1]['Location']);
            test_assert_same(200,stagedRedirectPublic($f,'/reach/')[0]);
        } finally { $f->cleanup(); }
    },
    'Staging refuses the same suggestion if either its actual selected release or current page revision changed' => static function ():void {
        $f=new BuilderPublicationFixture();
        try {
            $older=$f->publish();
            $f->app->builder()->saveDraft(1,10,$f->source->homePageId,['title'=>'New home copy','slug'=>'/','is_homepage'=>1,'hero_heading'=>'New home copy','hero_body'=>'A different checked release with the same contact path.'],null);
            $newer=$f->publish();test_assert_true($newer!==$older);
            $f->rename('/reach');
            $selectedChoice=stagedRedirectChoice($f,'/contact -> /reach');
            $f->publication->rollback(1,10,1,$f->revision(),$older);
            test_assert_same($older,$f->publication->context(1,10)['redirect_state']['selected_release_id']);
            $freshRelease=stagedRedirectChoice($f,'/contact -> /reach');
            test_assert_true($freshRelease!==$selectedChoice);
            test_assert_throws(static fn()=>$f->publication->stageSuggestion(1,10,$f->revision(),$selectedChoice,'',[]),RuntimeException::class,'changed');
            $f->rename('/reach'); // The address is identical, but the current saved revision is a new one.
            $freshPage=stagedRedirectChoice($f,'/contact -> /reach');
            test_assert_true($freshPage!==$freshRelease);
            test_assert_throws(static fn()=>$f->publication->stageSuggestion(1,10,$f->revision(),$freshRelease,'',[]),RuntimeException::class,'changed');
            test_assert_same(['rules'=>'/contact -> /reach','changed'=>true],
                $f->publication->stageSuggestion(1,10,$f->revision(),$freshPage,'',[]));
            test_assert_same('',$f->publication->context(1,10)['redirect_state']['rules_text']);
        } finally { $f->cleanup(); }
    },
    'Staging a previously selected homepage cannot redirect the occupied root' => static function ():void {
        $f=new BuilderPublicationFixture();
        try {
            $initial=$f->publish();
            $f->app->builder()->saveDraft(1,10,$f->source->homePageId,['title'=>'Former home','slug'=>'/former-home','hero_heading'=>'Former home','hero_body'=>'Replaced in the draft only.'],null);
            $f->app->builder()->saveDraft(1,10,$f->source->contactPageId,['title'=>'New home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'New home','hero_body'=>'An occupied root cannot become a redirect.'],null);
            $choice=stagedRedirectChoice($f,'/ -> /former-home');
            test_assert_throws(static fn()=>$f->publication->stageSuggestion(1,10,$f->revision(),$choice,'/still-existing -> /',[]),
                RuntimeException::class,'starting address is already used');
            test_assert_same('',$f->publication->context(1,10)['redirect_state']['rules_text']);
            test_assert_same($initial,$f->publication->context(1,10)['redirect_state']['selected_release_id']);
            test_assert_same(200,stagedRedirectPublic($f,'/')[0]);
        } finally { $f->cleanup(); }
    },
];
