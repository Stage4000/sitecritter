<?php
declare(strict_types=1);

use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Response;
use App\Services\BuilderReleaseAssets;
use App\Services\BuilderReleaseFontFiles as Fonts;
use Tests\Support\BuilderPublicationFixture;

require_once dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';

return [
    'Checked font paths are content addressed and font and notice inventories fail closed' => static function (): void {
        $face = 'wOF2' . pack('NNnnNN',65536,52,1,0,32,3) . str_repeat("\0", 24) . "abcd";
        $notice = "Synthetic test font notice\n";
        $path = 'fonts/' . hash('sha256',$face) . '.woff2';
        $license = 'fonts/' . hash('sha256',$notice) . '.txt';
        test_assert_same('font/woff2',Fonts::contentType($path));
        test_assert_same('text/plain; charset=UTF-8',Fonts::contentType($license));
        test_assert_true(Fonts::isValid($path,$face));
        test_assert_true(Fonts::isValid($license,$notice));
        foreach ([$path.'/index.html','/../'.$path,str_replace('.woff2','.php',$path),'/'.$path] as $bad) {
            test_assert_same(null,Fonts::contentType($bad));
        }
        test_assert_same(false,Fonts::isValid($path,$face.'tampered'));
        $notFont = str_repeat('x',52);
        test_assert_same(false,Fonts::isValid('fonts/'.hash('sha256',$notFont).'.woff2',$notFont));
        $notNotice = "not a text file\0";
        test_assert_same(false,Fonts::isValid('fonts/'.hash('sha256',$notNotice).'.txt',$notNotice));
    },
    'Checked delivery serves only the selected site’s exact font and license assets' => static function (): void {
        $fixture = new BuilderPublicationFixture();
        try {
            $first = $fixture->publish();
            $artifact = $fixture->publication->selected(1,10);
            // Structural byte fixture for the transport contract; browser decoding is tested at ingestion.
            $face = 'wOF2' . pack('NNnnNN',65536,52,1,0,32,3) . str_repeat("\0", 24) . "abcd";
            $notice = "Synthetic test font notice\n";
            $path = 'fonts/' . hash('sha256',$face) . '.woff2';
            $license = 'fonts/' . hash('sha256',$notice) . '.txt';
            $manifest = json_decode($artifact['manifestJson'],true,512,JSON_THROW_ON_ERROR);
            $add = static function (array $files) use ($artifact,$manifest): array {
                $files += $artifact['files'];
                ksort($files,SORT_STRING);
                $manifest['files'] = array_map(static fn ($bytes) => ['size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)],$files);
                $json = json_encode($manifest,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
                return ['id'=>hash('sha256',$json),'manifestJson'=>$json,'files'=>$files];
            };
            test_assert_throws(fn()=>BuilderReleaseAssets::verify($add([$path=>$face])),RuntimeException::class,'notice');
            $second = $add([$path=>$face,$license=>$notice]);
            BuilderReleaseAssets::verify($second);
            $encoded = $second;
            $encoded['files'] = array_map('base64_encode',$second['files']);
            $pdo = $fixture->app->db()->pdo();
            $q = $pdo->prepare('INSERT INTO website_builder_releases (id,website_id,payload_json,draft_json,actor_user_id,created_at)
                VALUES (:id,20,:payload,:draft,1,NOW())');
            $q->execute(['id'=>$second['id'],'payload'=>json_encode($encoded,JSON_THROW_ON_ERROR),'draft'=>'{"rules":"","omitted":[]}']);
            $fixture->publication->rollback(1,10,1,$fixture->revision(),$second['id']);
            $handler = new CheckedBuilderReleaseHttp($fixture->publication);
            $request = static function (string $file, string $method='GET', string $host='site.customer-1.invalid') use ($handler): array {
                $r = $handler->respond(1,10,$host,$method,'/'.$file);
                return array_map(static fn ($p)=>(new ReflectionProperty(Response::class,$p))->getValue($r),['status','headers','body']);
            };
            [$status,$headers,$body]=$request($path);
            test_assert_same(200,$status);
            test_assert_same('font/woff2',$headers['Content-Type']);
            test_assert_same('nosniff',$headers['X-Content-Type-Options']);
            test_assert_same($face,$body);
            test_assert_same([200,$headers,''],$request($path,'HEAD'));
            test_assert_same($notice,$request($license)[2]);
            test_assert_same(404,$request($path,'GET','other-site.invalid')[0]);
            $fixture->publication->rollback(1,10,1,$fixture->revision(),$first);
            test_assert_same(404,$request($path)[0]);
            test_assert_same(404,$request($license)[0]);
        } finally {
            $fixture->cleanup();
        }
    },
];
