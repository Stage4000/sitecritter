<?php

declare(strict_types=1);

use App\Services\BuilderProjectManifest;

function builder_project_manifest_page(string $id, string $route, array $assets = [], array $links = []): array
{
    return ['id'=>$id,'route'=>$route,'title'=>'Page ' . $id,'seo_title'=>'','seo_description'=>'',
        'file'=>'pages/'.$id.'.json','bytes'=>100,'sha256'=>str_repeat('a',64),'asset_refs'=>$assets,'route_refs'=>$links];
}

function builder_project_manifest_asset(string $id): array
{
    return ['id'=>$id,'file'=>'media/'.$id.'.png','mime'=>'image/png','bytes'=>25,'sha256'=>str_repeat('b',64)];
}

function builder_project_manifest_fixture(): array
{
    return ['format'=>BuilderProjectManifest::FORMAT,'version'=>1,
        'site'=>['name'=>'Synthetic project','accent'=>'#D0CAFE','footer_text'=>"Text says {\"quoted\":\"brace\"}\nNext line.",
            'seo_title'=>'','seo_description'=>''],
        'pages'=>[builder_project_manifest_page('services','/services',['photo-z','not-included'],['/','/missing']),
            builder_project_manifest_page('entry','/',['photo-a'],['/services','/untouched'])],
        'assets'=>[builder_project_manifest_asset('photo-z'),builder_project_manifest_asset('photo-a')],
        'omitted'=>['protected_pages'=>1,'unavailable_media'=>1,'unresolved_links'=>2]];
}

function inspect_builder_project_test_manifest(array $manifest): array
{
    return BuilderProjectManifest::inspect(json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
}

return [
    'Builder project manifest preserves authored ordering and reports exact unresolved references' => static function (): void {
        $source = builder_project_manifest_fixture();
        $result = inspect_builder_project_test_manifest($source);
        test_assert_same(['/services','/'],array_column($result['pages'],'route'));
        test_assert_same(['photo-z','photo-a'],array_column($result['assets'],'id'));
        test_assert_same($source['site']['footer_text'],$result['site']['footer_text']);
        test_assert_same('#d0cafe',$result['site']['accent']);
        test_assert_same([['page'=>'/services','id'=>'not-included']],$result['missing_assets']);
        test_assert_same([['page'=>'/services','route'=>'/missing'],['page'=>'/','route'=>'/untouched']],$result['missing_routes']);
        test_assert_same($source['omitted'],$result['omitted']);
        test_assert_true(!array_key_exists('imported',$result));
    },
    'Builder project manifest rejects unknown formats versions and private source fields' => static function (): void {
        foreach ([['version'=>2],['version'=>'1'],['format'=>'sitecritter-builder-content'],['customer_id'=>42]] as $changes) {
            $source = array_replace(builder_project_manifest_fixture(), $changes);
            test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class);
        }
        foreach (['page_access'=>['mode'=>'members'],'source_page_id'=>9,'published_html'=>'<h1>Not an inventory field</h1>'] as $key=>$payload) {
            $source = builder_project_manifest_fixture();
            $source['pages'][0][$key] = $payload;
            test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class);
        }
        $source = builder_project_manifest_fixture();
        $source['omitted']['protected_pages'] = -1;
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class);
        $source = builder_project_manifest_fixture();
        $source['assets'] = (object) [];
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'list');
        $source['assets'] = [];
        test_assert_same([], inspect_builder_project_test_manifest($source)['assets']);
        $source['pages'][0]['route_refs'] = (object) [];
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'list');
    },
    'Builder project manifest rejects decoded duplicate fields and canonical path collisions' => static function (): void {
        $source = builder_project_manifest_fixture();
        $clean = json_encode($source, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $duplicateKey = str_replace('"version":1','"version":1,"\u0076ersion":1',$clean);
        test_assert_throws(static fn () => BuilderProjectManifest::inspect($duplicateKey),DomainException::class,'repeats an object field');
        $source['pages'][1]['route'] = '/services';
        $paths = json_encode($source, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $index = strrpos($paths, '"route":"/services"');
        test_assert_true(is_int($index));
        $paths = substr_replace($paths,'"route":"\u002fservices"',$index,strlen('"route":"/services"'));
        test_assert_throws(static fn () => BuilderProjectManifest::inspect($paths),DomainException::class,'duplicate');
        $source = builder_project_manifest_fixture();
        $source['assets'][1] = $source['assets'][0];
        $paths = json_encode($source, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $index = strrpos($paths, '"file":"media/photo-z.png"');
        test_assert_true(is_int($index));
        $paths = substr_replace($paths,'"file":"media/\u0070hoto-z.png"',$index,strlen('"file":"media/photo-z.png"'));
        test_assert_throws(static fn () => BuilderProjectManifest::inspect($paths),DomainException::class,'duplicate');
    },
    'Builder project manifest accepts only canonical local route and member labels' => static function (): void {
        foreach (['/Services','/services/','//outside.example','/safe/../services','/%73ervices','/services?x=1','/services#hero'] as $route) {
            $source = builder_project_manifest_fixture(); $source['pages'][0]['route'] = $route;
            test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'canonical');
        }
        foreach (['pages/services.html','pages/../services.json','pages/SERVICES.json','pages%2fservices.json'] as $path) {
            $source = builder_project_manifest_fixture(); $source['pages'][0]['file'] = $path;
            test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'member');
        }
        $source = builder_project_manifest_fixture();
        $source['pages'][1]['route'] = '/not-root';
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'homepage');
        $source = builder_project_manifest_fixture();
        $source['assets'][0]['mime'] = 'image/svg+xml';
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'image types');
        $source = builder_project_manifest_fixture();
        $source['assets'][0]['file'] = 'media/photo-z.jpg';
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'type');
        $source = builder_project_manifest_fixture();
        $source['assets'][0]['id'] = '142';
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'package-local ID');
    },
    'Builder project manifest bounds declared sizes and rejects ambiguous reference inventory' => static function (): void {
        test_assert_throws(static fn () => BuilderProjectManifest::inspect(str_repeat(' ',BuilderProjectManifest::MAX_MANIFEST_BYTES+1)),
            DomainException::class,'byte limit');
        $source = builder_project_manifest_fixture();
        $source['pages'][0]['bytes'] = BuilderProjectManifest::MAX_PAGE_BYTES + 1;
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'out of bounds');
        $source = builder_project_manifest_fixture();
        $source['assets'][0]['bytes'] = BuilderProjectManifest::MAX_ASSET_BYTES + 1;
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'out of bounds');
        $source = builder_project_manifest_fixture();
        $source['pages'][0]['asset_refs'] = [];
        $source['assets'] = [];
        for ($i = 0; $i < 9; ++$i) {
            $id = 'photo-' . $i;
            $source['pages'][0]['asset_refs'][] = $id;
            $source['assets'][] = array_replace(builder_project_manifest_asset($id),['bytes'=>BuilderProjectManifest::MAX_ASSET_BYTES]);
        }
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'total byte limit');
        $source = builder_project_manifest_fixture();
        for ($i = 2; $i <= BuilderProjectManifest::MAX_PAGES; ++$i) {
            $source['pages'][] = builder_project_manifest_page('extra-'.$i,'/extra-'.$i);
        }
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'size limit');
        $source = builder_project_manifest_fixture();
        $source['pages'][0]['asset_refs'][] = 'photo-z';
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'repeats');
        $source = builder_project_manifest_fixture();
        $source['assets'][] = builder_project_manifest_asset('unreferenced-private-photo');
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'only images referenced');
        $source = builder_project_manifest_fixture();
        $source['pages'][0]['sha256'] = 'not-a-digest';
        test_assert_throws(static fn () => inspect_builder_project_test_manifest($source),DomainException::class,'digest');
    },
];
