<?php
declare(strict_types=1);

use App\Services\BuilderProjectArchive;
use App\Services\BuilderProjectManifest;
use App\Services\BuilderProjectSourcePreview;
use App\Services\WebsiteMedia;

require_once dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/WebsiteMediaFixture.php';

$fixture=new WebsiteMediaFixture(getenv('SITECRITTER_PROJECT_PLACEMENT_MYSQL')==='1');
try {
    $app=$fixture->source;
    $pdo=$app->db()->pdo();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite') {
        $columns=array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(),'name');
        if (!in_array('status',$columns,true)) { $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active'"); }
    }
    $home=$fixture->builder->homePageId;
    $excluded=$fixture->builder->contactPageId;
    $name=str_repeat('a',40).'.png';
    $nativePath='/uploads/service-10/'.$name;
    $directory=$fixture->root.'/uploads/service-10';
    if (!is_dir($directory)) { test_assert_true(mkdir($directory,0700,true)); }
    $binary=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=',true);
    test_assert_true(is_string($binary));
    file_put_contents($fixture->root.$nativePath,$binary);
    $pdo->prepare("INSERT INTO website_assets(website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at) VALUES(20,'private-source-filename.png',?,'image/png',?,?,?,NOW(),NOW())")
        ->execute([$name,strlen($binary),$nativePath,'Trail entrance from the street']);
    $pdo->prepare("UPDATE website_pages SET slug='/private-schedule',title='Private member schedule' WHERE id=?")->execute([$excluded]);
    $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=(SELECT current_revision_id FROM website_pages WHERE id=?)')
        ->execute(['{"version":2,"sections":[{"type":"content","body":"private class times never belong in a package"}],"page_access":{"mode":"members","offer_id":27,"offer_revision":1,"visitor_copy":"Members only"}}',$excluded]);
    $cardBlock=['type'=>'cards','heading'=>'Trail highlights','items'=>[
        ['heading'=>'West bridge','body'=>'First in order.','image_url'=>$nativePath,'image_alt'=>'','button'=>['label'=>'Go to the trail homepage','url'=>'/']],
        ['heading'=>'East gate','body'=>'Second in order.','image_url'=>$nativePath,'image_alt'=>'Cedar gate in daylight'],
    ]];
    $cardInput=['title'=>'Cards homepage','slug'=>'/','is_homepage'=>'1','content_mode'=>'blocks'];
    $app->builder()->saveDraft(1,10,$home,$cardInput+['block_stack_json'=>json_encode([$cardBlock],JSON_THROW_ON_ERROR)],7);
    $cardsPath=$fixture->root.'/cards-source-proof.sitecritter';
    file_put_contents($cardsPath,(new BuilderProjectSourcePreview($app))->captureArchive(1,10,7));
    $cardsArchive = new ZipArchive();
    test_assert_same(true,$cardsArchive->open($cardsPath,ZipArchive::RDONLY|ZipArchive::CHECKCONS));
    try {
        $cardsReport=BuilderProjectArchive::inspect($cardsArchive,true);
        $items=$cardsReport['editable_pages'][0]['blocks'][0]['items'];
        test_assert_same(['West bridge','East gate'],array_column($items,'heading'));
        test_assert_same(['First in order.','Second in order.'],array_column($items,'body'));
        test_assert_same(['','Cedar gate in daylight'],array_column($items,'image_alt'));
        test_assert_same(['image-1','image-1'],array_column($items,'image_asset'));
        test_assert_same(['label'=>'Go to the trail homepage','route'=>'/'],$items[0]['button']);
        test_assert_same(1,count($cardsReport['manifest']['assets']));
        test_assert_same($binary,$cardsArchive->getFromName('media/image-1.png'));
    } finally { $cardsArchive->close(); }
    $cardBlock['items'][0]['button']['url']='https://not-fetched.example.invalid/';
    $app->builder()->saveDraft(1,10,$home,$cardInput+['block_stack_json'=>json_encode([$cardBlock],JSON_THROW_ON_ERROR)],7);
    test_assert_throws(static fn()=>(new BuilderProjectSourcePreview($app))->captureArchive(1,10,7),DomainException::class,'no partial card was exported');

    $blocks=[
        ['type'=>'hero','heading'=>'Decorative photo','body'=>'Welcome to the trail.','image_url'=>$nativePath,'image_alt'=>''],
        ['type'=>'content','heading'=>'Library fallback','body'=>'Look out for the wooden gate.','image_url'=>$nativePath],
        ['type'=>'hero','heading'=>'Photo in context','body'=>'Accessible daylight route.','image_url'=>$nativePath,'image_alt'=>'Wooden gate beside the north trail'],
    ];
    $app->builder()->saveDraft(1,10,$home,['title'=>'Synthetic homepage','slug'=>'/','is_homepage'=>'1',
        'content_mode'=>'blocks','block_stack_json'=>json_encode($blocks,JSON_THROW_ON_ERROR)],7);
    $readPreview=static function () use ($app,$home,$nativePath):array {
        $html=$app->builder()->previewHtml(1,10,$home);
        $dom=new DOMDocument();
        test_assert_true($dom->loadHTML($html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING));
        $alt=[];
        foreach ($dom->getElementsByTagName('img') as $image) {
            if (str_ends_with($image->getAttribute('src'),$nativePath)) { $alt[]=$image->getAttribute('alt'); }
        }
        return $alt;
    };
    $before=$fixture->state();
    $eligible=(new BuilderProjectSourcePreview($app))->inspect(1,10,7);
    test_assert_same(['pages'=>[['route'=>'/','title'=>'Synthetic homepage']],'protected_pages'=>1,'unavailable_pages'=>0,'eligible_homepage'=>true],$eligible);
    $alternatives=$readPreview();
    test_assert_same(['','Trail entrance from the street','Wooden gate beside the north trail'],$alternatives);
    $owned=(new WebsiteMedia($app))->originalProjectImage(1,10,7,$nativePath);
    test_assert_same(['status'=>'available','bytes'=>$binary,'mime'=>'image/png'],$owned);
    test_assert_same($before,$fixture->state());

    $capture = new BuilderProjectSourcePreview($app);
    $archiveBytes = $capture->captureArchive(1,10,7);
    test_assert_same($archiveBytes,$capture->captureArchive(1,10,7),'Stable eligible snapshots produce the same archive.');
    test_assert_throws(static fn()=>$capture->captureArchive(2,10,7),DomainException::class);
    test_assert_same($before,$fixture->state());
    // Test the real customer route against the same fenced source fixture.
    $oldSession = $_SESSION ?? [];
    $download = static function (App\Application $destination, int $service, mixed $csrf = 'synthetic-project-csrf',
        string $method = 'POST', array $query = [], string $action = 'project-download'): array {
        $router = (static fn () => (require dirname(__DIR__, 2).'/bootstrap/app.php')->router())();
        $body = $csrf === null ? [] : ['_csrf'=>$csrf];
        $response = $router->dispatch(new App\Http\Request($method, '/services/'.$service.'/builder/'.$action,
            $query, $body, '', []), $destination);
        return array_map(static fn (string $field): mixed => (new ReflectionProperty(App\Http\Response::class, $field))->getValue($response),
            ['status','headers','body']);
    };
    $review = static fn (App\Application $portal, int $service): array =>
        $download($portal,$service,null,'GET',[],'project-source-review');
    try {
        $_SESSION = ['auth_user_id'=>7,'_csrf_token'=>'synthetic-project-csrf'];
        $unconfigured = $fixture->application('https://panel.example.invalid');
        test_assert_same(404,$download($unconfigured,10)[0]);
        test_assert_same(404,$review($unconfigured,10)[0]);
        file_put_contents($fixture->root.'/project-export-pin','10');
        $portal = $fixture->application('https://panel.example.invalid');
        test_assert_same(404,$download($portal,11)[0]);
        test_assert_same(404,$review($portal,11)[0]);
        test_assert_same(403,$download($portal,10,'wrong')[0]);
        test_assert_same(403,$download($portal,10,null,'POST',['_csrf'=>'synthetic-project-csrf'])[0]);
        test_assert_true($download($portal,10,null,'GET')[0] !== 200);
        foreach ([[],['auth_user_id'=>8],['auth_user_id'=>9],['auth_user_id'=>7,'admin_customer_preview'=>true],
            ['auth_user_id'=>7,App\Services\CustomerSupportGrants::SESSION_KEY=>['customer_id'=>1]]] as $session) {
            $_SESSION = $session + ['_csrf_token'=>'synthetic-project-csrf'];
            [$denied,$deniedHeaders] = $download($portal,10);
            test_assert_true(in_array($denied,[403,404],true), 'Unexpected denied status ' . $denied . ' for fixture case ' . json_encode($session));
            test_assert_true(!isset($deniedHeaders['Content-Disposition']));
            $_SESSION = $session + ['_csrf_token'=>'synthetic-project-csrf'];
            test_assert_true(in_array($review($portal,10)[0],[403,404],true),json_encode($session,JSON_THROW_ON_ERROR));
        }
        $_SESSION = ['auth_user_id'=>7,'_csrf_token'=>'synthetic-project-csrf'];
        [$reviewCode,$reviewHeaders,$reviewHtml] = $review($portal,10);
        test_assert_same(200,$reviewCode);
        test_assert_same('private, no-store',$reviewHeaders['Cache-Control']);
        test_assert_same('no-referrer',$reviewHeaders['Referrer-Policy']);
        test_assert_true(!isset($reviewHeaders['Content-Disposition']));
        test_assert_true(str_contains($reviewHtml,'Protected drafts excluded</dt><dd>1</dd>'));
        test_assert_true(str_contains($reviewHtml,'Synthetic homepage'));
        foreach (['private-schedule','Private member schedule','private class times','offer_id'] as $privateMarker) {
            test_assert_true(!str_contains($reviewHtml,$privateMarker));
        }
        test_assert_same($before,$fixture->state());
        [$code,$headers,$delivered] = $download($portal,10);
        test_assert_same(200,$code);
        test_assert_same('application/zip',$headers['Content-Type']);
        test_assert_same('attachment; filename="sitecritter-project.sitecritter"',$headers['Content-Disposition']);
        test_assert_same('private, no-store',$headers['Cache-Control']);
        test_assert_same('no-referrer',$headers['Referrer-Policy']);
        test_assert_same((string)strlen($archiveBytes),$headers['Content-Length']);
        test_assert_same($archiveBytes,$delivered);
        $current = $pdo->prepare('SELECT current_revision_id FROM website_pages WHERE id=?');
        $current->execute([$home]);
        $revision = (int) $current->fetchColumn();
        $saved = $pdo->prepare('SELECT content_json FROM website_page_revisions WHERE id=?');
        $saved->execute([$revision]);
        $original = $saved->fetchColumn();
        $change = $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
        $change->execute(['{"version":2,"sections":{}}',$revision]);
        try {
            [$blockedCode,,$blockedHtml] = $review($portal,10);
            test_assert_same(200,$blockedCode);
            test_assert_true(str_contains($blockedHtml,'Drafts that could not be checked</dt><dd>1</dd>'));
            test_assert_true(!str_contains($blockedHtml,'Download SiteCritter project</button>'));
        } finally { $change->execute([$original,$revision]); }

    } finally { $_SESSION = $oldSession; }
    $path=tempnam($fixture->root,'project-proof-');
    test_assert_true(is_string($path));
    file_put_contents($path,$archiveBytes);
    $archive=new ZipArchive();
    test_assert_same(true,$archive->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS));
    try {
        $verified=BuilderProjectArchive::inspect($archive,true);
        test_assert_same(3,$verified['verified_entries']);
        $manifest=(string)$archive->getFromName('project.json');
        $page=(string)$archive->getFromName('pages/page-1.json');
        foreach ([$nativePath,$name,'private-source-filename','private-schedule','Private member schedule','private class times','offer_id'] as $omitted) {
            test_assert_true(!str_contains($manifest.$page,$omitted));
        }
        $inventory=BuilderProjectManifest::inspect($manifest);
        test_assert_same(['protected_pages'=>1,'unavailable_media'=>0,'unresolved_links'=>0],$inventory['omitted']);
        $projected=json_decode($page,true,512,JSON_THROW_ON_ERROR);
        test_assert_same($alternatives,array_column($projected['blocks'],'image_alt'));
        test_assert_same($alternatives,array_column($verified['editable_pages'][0]['blocks'],'image_alt'));
        test_assert_same(['image-1'],array_values(array_unique(array_column($projected['blocks'],'image_asset'))));
        test_assert_same(hash('sha256',$owned['bytes']),hash('sha256',(string)$archive->getFromName('media/image-1.png')));
    } finally { $archive->close(); }

    // A deliberate synthetic concurrent metadata edit demonstrates why a production
    // projection must capture source page, alt defaults and binary digests together.
    $pdo->prepare('UPDATE website_assets SET alt_text=? WHERE public_path=?')->execute(['New library label',$nativePath]);
    test_assert_same(['','New library label','Wooden gate beside the north trail'],$readPreview());
    test_assert_same($owned,(new WebsiteMedia($app))->originalProjectImage(1,10,7,$nativePath));
    test_assert_true($archiveBytes!==$capture->captureArchive(1,10,7),'An effective alt change creates a new coherent snapshot even with stable image bytes.');
    $revisionSql='SELECT current_revision_id FROM website_pages WHERE id=?';
    $revisionQuery=$pdo->prepare($revisionSql);
    $revisionQuery->execute([$home]);
    $currentRevision=(int)$revisionQuery->fetchColumn();
    $mutate=$pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
    $normal=$pdo->prepare('SELECT content_json FROM website_page_revisions WHERE id=?');
    $normal->execute([$currentRevision]);
    $saved=(string)$normal->fetchColumn();
    foreach ([
        ['sections'=>[['type'=>'custom_html','body'=>'<form>never serialize</form>']]],
        ['sections'=>[['type'=>'content','body'=>'<script>never serialize</script>']]],
        ['sections'=>[['type'=>'hero','heading'=>'Unsafe supported block','form_fields'=>[['to'=>'private@example.invalid']]]]],
    ] as $case=>$unsupported) {
        $mutate->execute([json_encode(['version'=>2]+$unsupported,JSON_THROW_ON_ERROR),$currentRevision]);
        test_assert_throws(static fn()=>$capture->captureArchive(1,10,7),DomainException::class,$case===0 ? 'does not support yet' : 'unsupported');
    }
    $mutate->execute([json_encode(['version'=>2,'sections'=>[
        ['type'=>'hero','heading'=>'Public trail','button'=>['label'=>'Schedule','url'=>'/private-schedule/']],
        ['type'=>'content','heading'=>'Hours','cta_label'=>'Protected label itself','cta_url'=>'https://not-fetched.example.invalid/'],
        ['type'=>'content','heading'=>'Home','link_url'=>'/'],
    ]],JSON_THROW_ON_ERROR),$currentRevision]);
    file_put_contents($path,$capture->captureArchive(1,10,7));
    test_assert_same(true,$archive->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS));
    try {
        $manifest=(string)$archive->getFromName('project.json');
        $projected=(string)$archive->getFromName('pages/page-1.json');
        test_assert_same(2,BuilderProjectManifest::inspect($manifest)['omitted']['unresolved_links']);
        foreach (['/private-schedule','not-fetched.example.invalid','Protected label itself'] as $blocked) {
            test_assert_true(!str_contains($manifest.$projected,$blocked));
        }
        test_assert_same('/',json_decode($projected,true,512,JSON_THROW_ON_ERROR)['blocks'][2]['link_url_route']);
    } finally { $archive->close(); }
    $mutate->execute([$saved,$currentRevision]);
    unlink($fixture->root.$nativePath);
    test_assert_throws(static fn()=>$capture->captureArchive(1,10,7),DomainException::class,'unavailable');
    $chunk=static fn(string $type,string $data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
    $first=$second=[];
    $insert=$pdo->prepare("INSERT INTO website_assets(website_id,original_name,stored_name,mime_type,size_bytes,public_path,alt_text,created_at,updated_at) VALUES(20,'generated.png',?,'image/png',?,?,?,NOW(),NOW())");
    for($i=1;$i<=65;++$i){
        $filename=str_pad(dechex($i),40,'0',STR_PAD_LEFT).'.png';
        $source='/uploads/service-10/'.$filename;
        $png=chr(137).'PNG'.chr(13).chr(10).chr(26).chr(10)
            .$chunk('IHDR',pack('NNCCCCC',1,1,8,2,0,0,0))
            .$chunk('IDAT',gzcompress(chr(0).chr($i).chr(75).chr(255-$i)))
            .$chunk('IEND','');
        file_put_contents($fixture->root.$source,$png);
        $insert->execute([$filename,strlen($png),$source,'Fixture photo '.$i]);
        $entry=['type'=>'image','heading'=>'Picture '.$i,'image_url'=>$source];
        if($i<=32){$first[]=$entry;}else{$second[]=$entry;}
    }
    $revSecond=$pdo->prepare('SELECT current_revision_id FROM website_pages WHERE id=?');
    $revSecond->execute([$excluded]);
    $secondId=(int)$revSecond->fetchColumn();
    $pdo->prepare("UPDATE website_pages SET title='Synthetic gallery',slug='/synthetic-gallery' WHERE id=?")->execute([$excluded]);
    $mutate->execute([json_encode(['version'=>2,'sections'=>$first],JSON_THROW_ON_ERROR),$currentRevision]);
    $mutate->execute([json_encode(['version'=>2,'sections'=>array_slice($second,0,32)],JSON_THROW_ON_ERROR),$secondId]);
    file_put_contents($path,$capture->captureArchive(1,10,7));
    test_assert_same(true,$archive->open($path,ZipArchive::RDONLY|ZipArchive::CHECKCONS));
    try {
        $checked=BuilderProjectArchive::inspect($archive,true);
        test_assert_same(67,$checked['verified_entries']);
        test_assert_same(2,count($checked['editable_pages']));
    } finally { $archive->close(); }
    $mutate->execute([json_encode(['version'=>2,'sections'=>$second],JSON_THROW_ON_ERROR),$secondId]);
    test_assert_throws(static fn()=>$capture->captureArchive(1,10,7),DomainException::class,'More than 64 distinct images');
    echo "PASS owner-scoped archive bytes; placement alt, protected/unsupported/foreign refusal; 64 exact native images and explicit 65th refusal\n";
} finally { $fixture->cleanup(); }
