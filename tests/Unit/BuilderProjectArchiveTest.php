<?php

declare(strict_types=1);

use App\Services\BuilderProjectArchive;
use App\Services\BuilderProjectManifest;

function builder_project_zip_fixture(): array
{
    $page = '{"version":2,"sections":[]}';
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', true);
    test_assert_true(is_string($png));
    $manifest = ['format'=>BuilderProjectManifest::FORMAT,'version'=>BuilderProjectManifest::VERSION,
        'site'=>['name'=>'Synthetic project','accent'=>'#336699','footer_text'=>'','seo_title'=>'','seo_description'=>''],
        'pages'=>[['id'=>'home','route'=>'/','title'=>'Home','seo_title'=>'','seo_description'=>'','file'=>'pages/home.json',
            'bytes'=>strlen($page),'sha256'=>hash('sha256',$page),'asset_refs'=>['photo','omitted-photo'],'route_refs'=>['/omitted-page']]],
        'assets'=>[['id'=>'photo','file'=>'media/photo.png','mime'=>'image/png','bytes'=>strlen($png),'sha256'=>hash('sha256',$png)]],
        'omitted'=>['protected_pages'=>1,'unavailable_media'=>1,'unresolved_links'=>1]];
    return [$manifest,['media/photo.png'=>$png,'pages/home.json'=>$page]];
}

/** @param array<string,string> $files */
function inspect_actual_builder_project_zip(array $files, ?callable $configure = null, bool $editable = false): array
{
    $path = tempnam(sys_get_temp_dir(), 'sc-project-zip-');
    test_assert_true(is_string($path));
    $zip = new ZipArchive();
    try {
        test_assert_same(true,$zip->open($path,ZipArchive::OVERWRITE));
        foreach ($files as $name=>$body) { test_assert_same(true,$zip->addFromString($name,$body)); }
        if ($configure !== null) { $configure($zip); }
        test_assert_same(true,$zip->close());
        test_assert_same(true,$zip->open($path,ZipArchive::RDONLY | ZipArchive::CHECKCONS));
        try { return BuilderProjectArchive::inspect($zip, $editable); }
        finally { $zip->close(); }
    } finally { unlink($path); }
}

function builder_project_zip_with_manifest(array $manifest, array $files): array
{
    $files['project.json']=json_encode($manifest,JSON_THROW_ON_ERROR);
    return $files;
}

/** A genuine 1x1 RGB PNG; changing the red sample produces a distinct image and digest. */
function builder_project_fixture_png(int $sample): string
{
    $chunk = static fn (string $type,string $body):string => pack('N',strlen($body)) . $type . $body . pack('N',crc32($type.$body));
    $compressed = gzcompress(chr(0) . chr($sample) . chr(0) . chr(0));
    if ($compressed === false) { throw new RuntimeException('Unable to encode the synthetic PNG.'); }
    return pack('C*',0x89,80,78,71,13,10,26,10) . $chunk('IHDR',pack('NNCCCCC',1,1,8,2,0,0,0)) . $chunk('IDAT',$compressed) . $chunk('IEND','');
}

/** Seven pages, exact distinct image count, and three semantic appearances sharing one verified binary. */
function builder_project_large_album(int $images): array
{
    [$manifest] = builder_project_zip_fixture();
    $manifest['pages']=[];
    $manifest['assets']=[];
    $manifest['omitted']=['protected_pages'=>1,'unavailable_media'=>0,'unresolved_links'=>0];
    $files = [];
    $placements = array_fill(0,7,[]);
    for ($index=1;$index<=$images;++$index) {
        $id = 'image-' . $index;
        $bytes=builder_project_fixture_png($index);
        $member='media/'.$id.'.png';
        $files[$member]=$bytes;
        $manifest['assets'][]=['id'=>$id,'file'=>$member,'mime'=>'image/png','bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
        $placements[($index-1)%7][]=['asset_id'=>$id,'image_alt'=>'Synthetic album view '.$index];
    }
    // Shape is a projected source fixture, not part of archive parser's schema claims.
    foreach (['','North trail after the rain','South trail in afternoon light'] as $index=>$alt) {
        $placements[$index][]=['asset_id'=>'image-1','image_alt'=>$alt];
    }
    foreach ($placements as $index=>$items) {
        $id=$index===0?'home':'gallery-'.$index;
        $route=$index===0?'/':'/galleries/'.$id;
        $member='pages/'.$id.'.json';
        $data=json_encode(['version'=>1,'image_placements'=>$items],JSON_THROW_ON_ERROR);
        $files[$member]=$data;
        $manifest['pages'][]=['id'=>$id,'route'=>$route,'title'=>'Gallery '.$index,'seo_title'=>'','seo_description'=>'','file'=>$member,
            'bytes'=>strlen($data),'sha256'=>hash('sha256',$data),'asset_refs'=>array_values(array_unique(array_column($items,'asset_id'))),
            'route_refs'=>[]];
    }
    return [$manifest,$files];
}


return [
    'Native editable dry-run validates the declared archive members and keeps typed page data' => static function ():void {
        [$manifest,$members] = builder_project_zip_fixture();
        $blocks = [
            ['type'=>'hero','heading'=>'Trail entrance','style'=>['layout'=>'stacked','spacing'=>'normal'],
                'image_asset'=>'photo','image_alt'=>'','button'=>['label'=>'Home','route'=>'/']],
            ['type'=>'content','body'=>'Trail entrance after the gate.','image_asset'=>'photo','image_alt'=>'Wooden gate'],
        ];
        $body = json_encode(['version'=>1,'blocks'=>$blocks],JSON_THROW_ON_ERROR);
        $manifest['pages'][0]['asset_refs'] = ['photo'];
        $manifest['pages'][0]['route_refs'] = ['/'];
        $manifest['pages'][0]['bytes'] = strlen($body);
        $manifest['pages'][0]['sha256'] = hash('sha256',$body);
        $members['pages/home.json'] = $body;
        $result = inspect_actual_builder_project_zip(builder_project_zip_with_manifest($manifest,$members),null,true);
        test_assert_same([['route'=>'/','title'=>'Home','blocks'=>$blocks]],$result['editable_pages']);
        test_assert_same(3,$result['verified_entries']);
    },
    'Editable dry-run follows declared page order and refuses a late invalid page without returning a partial preview' => static function ():void {
        [$manifest,$members] = builder_project_zip_fixture();
        $home = json_encode(['version'=>1,'blocks'=>[
            ['type'=>'hero','heading'=>'Index','image_asset'=>'photo','image_alt'=>'','button'=>['label'=>'Visit us','route'=>'/reach']],
        ]],JSON_THROW_ON_ERROR);
        $reach = ['version'=>1,'blocks'=>[
            ['type'=>'hero','heading'=>'Reach','image_asset'=>'photo','image_alt'=>'Gate by the path','button'=>['label'=>'Back','route'=>'/']],
        ]];
        $manifest['pages'][0]['asset_refs'] = ['photo'];
        $manifest['pages'][0]['route_refs'] = ['/reach'];
        $manifest['pages'][0]['bytes'] = strlen($home);
        $manifest['pages'][0]['sha256'] = hash('sha256',$home);
        $twoPages = static function (array $second) use ($manifest,$members,$home): array {
            $content=json_encode($second,JSON_THROW_ON_ERROR);
            $manifest['pages'][]=['id'=>'reach','route'=>'/reach','title'=>'Reach','seo_title'=>'','seo_description'=>'',
                'file'=>'pages/reach.json','bytes'=>strlen($content),'sha256'=>hash('sha256',$content),
                'asset_refs'=>['photo'],'route_refs'=>['/']];
            // Physical ZIP order is intentionally different from the manifest's page order.
            return builder_project_zip_with_manifest($manifest,[
                'pages/reach.json'=>$content,'media/photo.png'=>$members['media/photo.png'],'pages/home.json'=>$home,
            ]);
        };
        $valid=inspect_actual_builder_project_zip($twoPages($reach),null,true);
        test_assert_same(4,$valid['verified_entries']);
        test_assert_same(['/','/reach'],array_column($valid['editable_pages'],'route'));
        test_assert_same('', $valid['editable_pages'][0]['blocks'][0]['image_alt']);
        test_assert_same('Gate by the path', $valid['editable_pages'][1]['blocks'][0]['image_alt']);
        $reach['blocks'][0]['button']['route']='/private-not-declared';
        $incorrect=$twoPages($reach);
        $physical=inspect_actual_builder_project_zip($incorrect);
        test_assert_same(4,$physical['verified_entries']);
        test_assert_true(!array_key_exists('editable_pages',$physical));
        test_assert_throws(static fn()=>inspect_actual_builder_project_zip($incorrect,null,true),DomainException::class,'undeclared image or link');
    },
    'Editable dry-run rejects semantic changes even when the archive hashes are correct' => static function ():void {
        [$fixture,$members] = builder_project_zip_fixture();
        $fixture['pages'][0]['asset_refs'] = ['photo'];
        $fixture['pages'][0]['route_refs'] = [];
        foreach ([
            ['{"version":1,"blocks":[{"type":"content","page_access":{}}]}','unsupported'],
            ['{"version":1,"blocks":[{"type":"content","body":"first","b\\u006fdy":"second"}]}','repeats'],
            ['{"version":1,"blocks":[{"type":"hero","image_asset":"photo"}]}','explicit text alternative'],
            ['{"version":1,"blocks":[{"type":"hero","image_asset":"wrong","image_alt":""}]}','undeclared'],
            ['{"version":1,"blocks":[{"type":"content","link_url_route":"/undisclosed"}]}','undeclared'],
            ['{"version":1,"blocks":[{"type":"hero","cta_label":"Orphaned private label"}]}','verified link'],
            ['{"version":1,"blocks":[{"type":"content","style":{"custom":"unstructured"}}]}','styles'],
            ['{"version":1,"blocks":[{"type":"content","body":"<b>not plain text</b>"}]}','no code or markup'],
            ['{"version":1,"blocks":[{"type":"content","heading":"No image on this page"}]}','declared reference inventory'],
        ] as [$body,$reason]) {
            $fixture['pages'][0]['bytes'] = strlen($body);
            $fixture['pages'][0]['sha256'] = hash('sha256',$body);
            $members['pages/home.json'] = $body;
            $archive = builder_project_zip_with_manifest($fixture,$members);
            test_assert_same(3,inspect_actual_builder_project_zip($archive)['verified_entries']);
            test_assert_throws(static fn()=>inspect_actual_builder_project_zip($archive,null,true),DomainException::class,$reason);
        }
        [$unresolved,$members] = builder_project_zip_fixture();
        test_assert_throws(static fn()=>inspect_actual_builder_project_zip(builder_project_zip_with_manifest($unresolved,$members),null,true),
            DomainException::class,'unresolved page or image references');
    },
    'Native Builder project ZIP verifies exact member bytes and reports only declared missing references' => static function (): void {
        [$manifest,$files] = builder_project_zip_fixture();
        $files = builder_project_zip_with_manifest($manifest,$files);
        $checked = inspect_actual_builder_project_zip($files,static function (ZipArchive $zip): void {
            test_assert_true($zip->setCompressionName('pages/home.json',ZipArchive::CM_DEFLATE));
            test_assert_true($zip->setCompressionName('media/photo.png',ZipArchive::CM_STORE));
        });
        test_assert_same(3,$checked['verified_entries']);
        test_assert_same(hash('sha256',$files['project.json']),$checked['manifest_sha256']);
        test_assert_same([['page'=>'/','id'=>'omitted-photo']],$checked['manifest']['missing_assets']);
        test_assert_same([['page'=>'/','route'=>'/omitted-page']],$checked['manifest']['missing_routes']);
        test_assert_true(!array_key_exists('written_draft',$checked));
    },
    'Seven real Builder album pages keep one shared binary at 64 distinct images and refuse the actual 65th member' => static function (): void {
        [$manifest,$files] = builder_project_large_album(BuilderProjectManifest::MAX_ASSETS);
        $archive=builder_project_zip_with_manifest($manifest,$files);
        $result=inspect_actual_builder_project_zip($archive);
        test_assert_same(1+7+64,$result['verified_entries']);
        test_assert_same([], $result['manifest']['missing_assets']);
        test_assert_same(64,count(array_unique(array_column($manifest['assets'],'sha256'))));
        foreach (['pages/home.json'=>'','pages/gallery-1.json'=>'North trail after the rain','pages/gallery-2.json'=>'South trail in afternoon light'] as $member=>$alt) {
            $content=json_decode($files[$member],true,512,JSON_THROW_ON_ERROR);
            test_assert_same(['asset_id'=>'image-1','image_alt'=>$alt],$content['image_placements'][count($content['image_placements'])-1]);
        }
        test_assert_same([['id'=>'image-1','file'=>'media/image-1.png','mime'=>'image/png','bytes'=>strlen($files['media/image-1.png']),
            'sha256'=>hash('sha256',$files['media/image-1.png'])]],array_values(array_filter($manifest['assets'],
            static fn(array $asset):bool=>$asset['id']==='image-1')));

        [$over,$actual] = builder_project_large_album(BuilderProjectManifest::MAX_ASSETS+1);
        test_assert_true(isset($actual['media/image-65.png']));
        test_assert_same(65,count(array_unique(array_column($over['assets'],'sha256'))));
        test_assert_throws(static fn()=>inspect_actual_builder_project_zip(builder_project_zip_with_manifest($over,$actual)),
            DomainException::class,'exceeds its size limit');
    },
    'Editable Gallery members preserve duplicate placements and reject undeclared entries' => static function (): void {
        $page = ['version'=>1,'blocks'=>[['type'=>'gallery','heading'=>'Garden pictures','items'=>['second','first','second']]]];
        $result = App\Services\BuilderProjectDraftPage::inspect(json_encode($page,JSON_THROW_ON_ERROR),['first','second'],[]);
        test_assert_same($page['blocks'],$result);
        foreach ([['second','unlisted'],array_fill(0,13,'first'),[['image_asset'=>'first']]] as $bad) {
            $page['blocks'][0]['items'] = $bad;
            test_assert_throws(static fn()=>App\Services\BuilderProjectDraftPage::inspect(json_encode($page,JSON_THROW_ON_ERROR),['first','second'],[]),
                DomainException::class);
        }
    },
    'Native project ZIP rejects extra unsafe or missing physical members' => static function (): void {
        [$manifest,$files] = builder_project_zip_fixture();
        $valid = builder_project_zip_with_manifest($manifest,$files);
        foreach (['index.html','runtime.js','pages/../home.json','pages/HOME.json','pages/%68ome.json','media/photo.svg','pages/'] as $name) {
            test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid+[$name=>'not an admitted member']),
                DomainException::class,'unsupported or duplicate member name');
        }
        $extra = $valid + ['pages/undisclosed.json'=>'{}'];
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($extra),DomainException::class,'missing or undeclared');
        unset($valid['media/photo.png']);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid),DomainException::class,'missing or undeclared');
        unset($valid['project.json']);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid),DomainException::class,'project.json');
    },
    'Native project ZIP checks declared count and digest before using member data' => static function (): void {
        [$manifest,$files] = builder_project_zip_fixture();
        $size = $manifest; ++$size['pages'][0]['bytes'];
        test_assert_throws(static fn () => inspect_actual_builder_project_zip(builder_project_zip_with_manifest($size,$files)),
            DomainException::class,'byte count');
        $changed = $files;
        $changed['pages/home.json'] = str_replace('"version":2','"version":1',$changed['pages/home.json']);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip(builder_project_zip_with_manifest($manifest,$changed)),
            DomainException::class,'digest');
        $changed['pages/home.json'] = '[]';
        $manifest['pages'][0]['bytes'] = strlen($changed['pages/home.json']);
        $manifest['pages'][0]['sha256'] = hash('sha256',$changed['pages/home.json']);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip(builder_project_zip_with_manifest($manifest,$changed)),
            DomainException::class,'not a JSON object');

        [$manifest,$files] = builder_project_zip_fixture();
        $files['media/photo.png'] = 'These bytes are not an image.';
        $manifest['assets'][0]['bytes'] = strlen($files['media/photo.png']);
        $manifest['assets'][0]['sha256'] = hash('sha256',$files['media/photo.png']);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip(builder_project_zip_with_manifest($manifest,$files)),
            DomainException::class,'image does not match');
    },
    'Native project ZIP refuses links comments encryption and decompressed limit violations' => static function (): void {
        [$manifest,$files] = builder_project_zip_fixture();
        $valid = builder_project_zip_with_manifest($manifest,$files);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid,static function (ZipArchive $zip): void {
            test_assert_true($zip->setExternalAttributesName('pages/home.json',ZipArchive::OPSYS_UNIX,0120777 << 16));
        }),DomainException::class,'special');
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid,static function (ZipArchive $zip): void {
            test_assert_true($zip->setArchiveComment('No metadata comment in project format'));
        }),DomainException::class,'archive comment');
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid,static function (ZipArchive $zip): void {
            test_assert_true($zip->setCommentName('media/photo.png','opaque entry comment'));
        }),DomainException::class,'commented');
        if (ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256,true)) {
            test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid,static function (ZipArchive $zip): void {
                test_assert_true($zip->setEncryptionName('pages/home.json',ZipArchive::EM_AES_256,'synthetic-test-only'));
            }),DomainException::class,'encrypted');
        }
        $valid['project.json'] = str_repeat(' ',BuilderProjectManifest::MAX_MANIFEST_BYTES+1);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid),DomainException::class,'out of bounds');
        $valid = builder_project_zip_with_manifest($manifest,$files);
        $valid['pages/home.json'] = str_repeat(' ',BuilderProjectManifest::MAX_PAGE_BYTES+1);
        test_assert_throws(static fn () => inspect_actual_builder_project_zip($valid),DomainException::class,'out of bounds');
    },
];
