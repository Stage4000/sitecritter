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
function inspect_actual_builder_project_zip(array $files, ?callable $configure = null): array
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
        try { return BuilderProjectArchive::inspect($zip); }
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
