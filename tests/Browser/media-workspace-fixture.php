<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/WebsiteMediaFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderProjectPreviewFixture.php';
require_once dirname(__DIR__) . '/Support/BuilderImportCancellationFixture.php';

if (PHP_SAPI === 'cli-server') {
    $root = getenv('SITECRITTER_MEDIA_FIXTURE_ROOT');
    $origin = getenv('SITECRITTER_MEDIA_FIXTURE_ORIGIN');
    if (!is_string($root) || !is_string($origin) || !str_starts_with($origin, 'http://127.0.0.1:')
        || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || ($_SERVER['HTTP_HOST'] ?? '') !== substr($origin, 7)) {
        http_response_code(404); exit;
    }
    $request = App\Http\Request::capture();
    $path = $request->path();
    $readyToken = getenv('SITECRITTER_MEDIA_FIXTURE_READY');
    if (is_string($readyToken) && $request->method() === 'GET' && $path === '/__test_ready/' . $readyToken) {
        header('Content-Type: text/plain');
        echo $readyToken;
        exit;
    }
    // Static assets have no dependency on the fixture database or session.
    $assets = ['builder-import-check.js', 'app.css', 'panel-product.css', 'store-draft-list.css', 'block-studio.css', 'block-studio.js', 'article-draft.js', 'media-picker.js', 'media-library.css', 'forms-settings.js', 'store-draft.js', 'store-product-media.js', 'store-product-save.js'];
    array_push($assets, 'media-photo-queue.css', 'media-photo-queue.js', 'builder-photo-copy.js', 'media-batch-upload.js', 'builder-canvas-media-source.js', 'media-descriptions.css', 'media-descriptions-edit.js');
    array_push($assets, 'media-page-start.css', 'media-photo-page.css', 'media-photo-page.js');
    if ($path === '/assets/scenes/sitecritter-media-scene-v1-640.webp') {
        header('Content-Type: image/webp');
        readfile(dirname(__DIR__, 2) . '/public' . $path);
        return;
    }
    if (str_starts_with($path, '/assets/') && in_array(substr($path, 8), $assets, true)) {
        $body = file_get_contents(dirname(__DIR__, 2) . '/public' . $path);
        if ($body === false || $body === '') { http_response_code(500); exit; }
        header('Content-Type: ' . (str_ends_with($path, '.js') ? 'text/javascript' : 'text/css'));
        header('Content-Length: ' . strlen($body));
        echo $body; exit;
    }
    if ($path === '/favicon.ico') { http_response_code(204); exit; }
    if (preg_match('~\A/uploads/service-(?:10|11|12)/[a-f0-9]+\.(?:png|jpg|gif|webp)\z~D', $path)) {
        $disk = $root . $path;
        if (is_file($disk) && !is_link($disk)) { header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($disk)); readfile($disk); }
        else { http_response_code(404); }
        exit;
    }
    if (str_starts_with($path, '/assets/builder-demos/')) {
        $base = realpath(dirname(__DIR__, 2) . '/public/assets/builder-demos');
        $disk = realpath(dirname(__DIR__, 2) . '/public' . $path);
        if ($base !== false && $disk !== false && str_starts_with($disk, $base . '/') && is_file($disk)) {
            header('Content-Type: image/webp'); readfile($disk);
        } else { http_response_code(404); }
        exit;
    }
    $app = WebsiteMediaFixture::open($root, $origin);
    session_start();
    $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
    $router->dispatch($request, $app)->send();
    exit;
}

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$fixture = new WebsiteMediaFixture(getenv('SITECRITTER_MEDIA_MYSQL') === '1');
if ($fixture->source->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    require_once dirname(__DIR__) . '/Support/MediaDescriptionsFixture.php';
    MediaDescriptionsFixture::installSqliteOperations($fixture->source->db()->pdo());
}
function media_fixture_http(WebsiteMediaFixture $fixture): array
{
    $context = stream_context_create(['http' => ['timeout' => 0.15, 'follow_location' => 0]]);
    for ($bind = 0; $bind < 5; $bind++) {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $number, $reason);
        if ($socket === false) { throw new RuntimeException('Disposable HTTP fixture cannot reserve a port.'); }
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $origin = 'http://' . $address;
        $readyToken = bin2hex(random_bytes(16));
        $environment = array_merge(getenv(), ['SITECRITTER_MEDIA_FIXTURE_ROOT' => $fixture->root,
            'SITECRITTER_MEDIA_FIXTURE_ORIGIN' => $origin, 'SITECRITTER_MEDIA_FIXTURE_READY' => $readyToken]);
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'upload_max_filesize=18M',
            '-d', 'post_max_size=19M', '-d', 'session.save_path=' . $fixture->root . '/sessions', '-S', $address, __FILE__],
            [['pipe','r'], ['file',$fixture->root . '/http-output.log','a'], ['file',$fixture->root . '/http-error.log','a']], $pipes, null, $environment);
        if (!is_resource($process)) { throw new RuntimeException('Disposable HTTP fixture cannot start.'); }
        for ($attempt = 0; $attempt < 100 && proc_get_status($process)['running']; $attempt++) {
            // Another parallel fixture can bind the released port before this child.
            // A TCP connection alone does not establish which fixture is answering.
            if (@file_get_contents($origin . '/__test_ready/' . $readyToken, false, $context) === $readyToken
                && proc_get_status($process)['running']) {
                return [$process,$pipes,$origin];
            }
            usleep(20000);
        }
        fclose($pipes[0]);
        proc_terminate($process);
        proc_close($process);
    }
    throw new RuntimeException('Disposable HTTP fixture did not confirm its own listener.');
}
$servers = [];
$importClaimWorker = null;
try {
    $servers[] = media_fixture_http($fixture);
    if (getenv('SITECRITTER_MEDIA_MYSQL') === '1') { $servers[] = media_fixture_http($fixture); }
    echo json_encode(['ready' => true, 'origin' => $servers[0][2], 'secondaryOrigin' => $servers[1][2] ?? null,
        'page' => $fixture->builder->contactPageId, 'database' => $fixture->source->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)], JSON_THROW_ON_ERROR) . "\n"; flush();
    while (($line = fgets(STDIN)) !== false) {
        $command = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        $pdo = $fixture->source->db()->pdo();
        $result = null;
        switch ($command['op'] ?? '') {
            case 'project-setup':
            case 'project-fixture-archive':
                if (($command['op'] ?? null)==='project-setup') {
                    prepareBuilderProjectPreviewFixture($pdo);
                }
                $page = '{"version":1,"blocks":[{"type":"hero","heading":"Never reflected draft title","image_asset":"media-one","image_alt":""}]}';
                $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=',true);
                $manifest = ['format'=>App\Services\BuilderProjectManifest::FORMAT,'version'=>1,
                    'site'=>['name'=>'Private incoming project name','accent'=>'#336699','footer_text'=>'','seo_title'=>'','seo_description'=>''],
                    'pages'=>[['id'=>'home','title'=>'Private incoming page title','route'=>'/','seo_title'=>'','seo_description'=>'',
                        'file'=>'pages/home.json','bytes'=>strlen($page),'sha256'=>hash('sha256',$page),'asset_refs'=>['media-one'],'route_refs'=>[]]],
                    'assets'=>[['id'=>'media-one','file'=>'media/media-one.png','mime'=>'image/png','bytes'=>strlen($png),'sha256'=>hash('sha256',$png)]],
                    'omitted'=>['protected_pages'=>1,'unavailable_media'=>0,'unresolved_links'=>2]];
                $members = ['pages/home.json'=>$page,'media/media-one.png'=>$png];
                if (($command['pages'] ?? null) === 2) {
                    $reach = '{"version":1,"blocks":[{"type":"hero","heading":"Reach our team","body":"Contact fixture content.","image_asset":"media-one","image_alt":"North entrance","button":{"label":"Back to the homepage","route":"/"}}]}';
                    $home = '{"version":1,"blocks":[{"type":"hero","heading":"Homepage central","body":"Home fixture content.","image_asset":"media-one","image_alt":"","button":{"label":"Visit our contact page","route":"/reach"}}]}';
                    $manifest['pages'][0]['route_refs'] = ['/reach'];
                    $manifest['pages'][0]['bytes'] = strlen($home);
                    $manifest['pages'][0]['sha256'] = hash('sha256',$home);
                    $members['pages/home.json'] = $home;
                    $members['pages/reach.json'] = $reach;
                    array_unshift($manifest['pages'],['id'=>'reach','title'=>'Reach us','route'=>'/reach','seo_title'=>'Reach our team',
                        'seo_description'=>'Synthetic contact information.','file'=>'pages/reach.json','bytes'=>strlen($reach),
                        'sha256'=>hash('sha256',$reach),'asset_refs'=>['media-one'],'route_refs'=>['/']]);
                }
                if (($command['variant'] ?? null)==='unsupported') {
                    $page=str_replace('"image_alt":""','"image_alt":"","caption":"Not included in the supported Save shape"',$page);
                    $members['pages/home.json']=$page;
                    $manifest['pages'][0]['bytes']=strlen($page);
                    $manifest['pages'][0]['sha256']=hash('sha256',$page);
                }
                if (in_array($command['variant'] ?? null,['two-images','oversize'],true)) {
                    if (($command['pages'] ?? null)!==2) { throw new RuntimeException('The two-image fixture requires two pages.'); }
                    $chunk=static fn(string $type,string $data):string=>pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));
                    $second=chr(137).'PNG'.chr(13).chr(10).chr(26).chr(10)
                        .$chunk('IHDR',pack('NNCCCCC',1,1,8,2,0,0,0))
                        .$chunk('IDAT',gzcompress(chr(0).chr(45).chr(75).chr(225))).$chunk('IEND','');
                    if (($command['variant'] ?? null)==='oversize') {
                        $pad=static fn(string $bytes):string=>substr($bytes,0,-12)
                            .$chunk('tEXt',str_repeat('a',2097152-strlen($bytes)-12)).substr($bytes,-12);
                        $png=$pad($png);$second=$pad($second);
                        $members['media/media-one.png']=$png;
                        $manifest['assets'][0]['bytes']=strlen($png);
                        $manifest['assets'][0]['sha256']=hash('sha256',$png);
                    }
                    $reach=json_decode($members['pages/reach.json'],true,16,JSON_THROW_ON_ERROR);
                    $reach['blocks'][]=['type'=>'content','heading'=>'Secondary picture','image_asset'=>'media-two','image_alt'=>'Secondary landmark'];
                    $reach=json_encode($reach,JSON_THROW_ON_ERROR);
                    $members['pages/reach.json']=$reach;
                    $manifest['pages'][0]['asset_refs'][]='media-two';
                    $manifest['pages'][0]['bytes']=strlen($reach);
                    $manifest['pages'][0]['sha256']=hash('sha256',$reach);
                    $members['media/media-two.png']=$second;
                    $manifest['assets'][]=['id'=>'media-two','file'=>'media/media-two.png','mime'=>'image/png','bytes'=>strlen($second),'sha256'=>hash('sha256',$second)];
                }
                $result = base64_encode(App\Services\BuilderProjectDraftPackageWriter::write(json_encode($manifest,JSON_THROW_ON_ERROR),$members)); break;
            case 'project-native-features-package':
                $builder=$fixture->source->builder();
                $builder->saveDraft(1,10,$fixture->builder->homePageId,
                    ['title'=>'Native highlights home','slug'=>'/','is_homepage'=>'1','content_mode'=>'blocks',
                    'block_stack_json'=>json_encode([
                        ['type'=>'content','heading'=>'A day outside','body'=>'Open trail guide.'],
                        ['type'=>'features','heading'=>'Trail highlights','style'=>['layout'=>'split','tone'=>'tint','spacing'=>'roomy','animation'=>'rise'],
                            'items'=>['River crossing','Marked trail','River crossing']],
                        ['type'=>'content','heading'=>'Find the trail','body'=>'Start at the park entrance.'],
                    ],JSON_THROW_ON_ERROR)],7);
                $builder->saveDraft(1,10,$fixture->builder->contactPageId,
                    ['title'=>'Reach our team','slug'=>'/reach','content_mode'=>'blocks',
                    'block_stack_json'=>json_encode([['type'=>'content','heading'=>'Reach our team','body'=>'Native contact.']],JSON_THROW_ON_ERROR)],7);
                $result=base64_encode((new App\Services\BuilderProjectSourcePreview($fixture->source))->captureArchive(1,10,7));
                break;
            case 'project-other-format':
                $path = tempnam($fixture->root,'source-format-');
                $zip = new ZipArchive();
                if (!is_string($path) || $zip->open($path,ZipArchive::OVERWRITE) !== true) { throw new RuntimeException('Fixture ZIP unavailable.'); }
                try {
                    if (($command['kind'] ?? null) === 'html') { $zip->addFromString('index.htm','<h1>Synthetic HTML export</h1>'); }
                    else { $zip->addFromString('backup-placeholder.dat','Synthetic unrecognized vendor backup shape.'); }
                    $zip->close();
                    $raw = file_get_contents($path);
                    if (!is_string($raw)) { throw new RuntimeException('Fixture ZIP unavailable.'); }
                    $result = base64_encode($raw);
                } finally { unlink($path); } break;
            case 'project-native-cards-package':
                $asset = $pdo->query("SELECT public_path FROM website_assets WHERE website_id=20 ORDER BY id DESC LIMIT 1")->fetchColumn();
                if (!is_string($asset)) { throw new RuntimeException('Native owned Cards fixture image is missing.'); }
                $builder=$fixture->source->builder();
                $homepage = ['title'=>'Native source home','slug'=>'/','is_homepage'=>'1','content_mode'=>'blocks'];
                $contact = ['title'=>'Native reach page','slug'=>'/reach','content_mode'=>'blocks'];
                $cards = ['type'=>'cards','heading'=>'Walk highlights','style'=>['tone'=>'light','spacing'=>'normal','animation'=>'rise'],'items'=>[
                    ['heading'=>'West bridge','body'=>'Cross beside the water.','image_url'=>$asset,'image_alt'=>'',
                        'button'=>['label'=>'Open overlook','url'=>'/reach']],
                    ['heading'=>'East gate','body'=>'Continue past the cedar.','image_url'=>$asset,'image_alt'=>'Cedar gate close-up'],
                ]];
                $builder->saveDraft(1,10,$fixture->builder->homePageId,$homepage+['block_stack_json'=>json_encode([$cards,[
                    'type'=>'faq','heading'=>'Trail questions','style'=>['tone'=>'light','spacing'=>'normal','animation'=>'soft-fade'],'entries'=>[
                        ['question'=>'When does the trail open?','answer'=>'The gate opens at dawn.'],
                        ['question'=>'Can I bring a dog?','answer'=>'Yes, please use a leash.'],
                    ],
                ]],JSON_THROW_ON_ERROR)],7);
                $builder->saveDraft(1,10,$fixture->builder->contactPageId,$contact+['block_stack_json'=>json_encode([
                    ['type'=>'hero','heading'=>'Reach our team','body'=>'Native source contact draft.'],
                ],JSON_THROW_ON_ERROR)],7);
                $result = base64_encode((new App\Services\BuilderProjectSourcePreview($fixture->source))->captureArchive(1,10,7));
                break;
            case 'project-native-gallery-package':
                $assets = $pdo->query("SELECT public_path FROM website_assets WHERE website_id=20 ORDER BY id DESC LIMIT 2")
                    ->fetchAll(PDO::FETCH_COLUMN);
                if (count($assets)!==2 || !is_string($assets[0]) || !is_string($assets[1])) {
                    throw new RuntimeException('Two native Gallery fixture pictures are required.');
                }
                $builder=$fixture->source->builder();
                $builder->saveDraft(1,10,$fixture->builder->homePageId,[
                    'title'=>'Trail images','slug'=>'/','is_homepage'=>'1','content_mode'=>'blocks',
                    'block_stack_json'=>json_encode([[
                        'type'=>'gallery','heading'=>'From the trail','style'=>['tone'=>'light','spacing'=>'normal'],
                        'items'=>[$assets[0],$assets[1],$assets[0]],
                        'photo_settings'=>[
                            ['alt'=>'A view across the hills','caption'=>'From the first overlook','focus'=>[15,75]],
                            null,
                            ['alt'=>'','caption'=>'The same view at sunset','focus'=>[80,10]],
                        ],
                    ]],JSON_THROW_ON_ERROR),
                ],7);
                $builder->saveDraft(1,10,$fixture->builder->contactPageId,[
                    'title'=>'Native reach page','slug'=>'/reach','content_mode'=>'blocks',
                    'block_stack_json'=>json_encode([['type'=>'content','heading'=>'Find our trail.','body'=>'Map and public trail directions.']],JSON_THROW_ON_ERROR),
                ],7);
                $result = base64_encode((new App\Services\BuilderProjectSourcePreview($fixture->source))->captureArchive(1,10,7));
                break;
            case 'project-native-facts-package':
                $fixture->source->builder()->saveDraft(1,10,$fixture->builder->homePageId,
                    ['title'=>'Field guide','slug'=>'/','is_homepage'=>'1','content_mode'=>'blocks',
                        'block_stack_json'=>json_encode([['type'=>'facts','heading'=>'Before you go',
                            'style'=>['tone'=>'light','spacing'=>'normal'],'facts'=>[
                                ['value'=>'2 km','label'=>'Loop distance'],['value'=>'Dawn','label'=>'Gate opens'],
                            ],
                        ], [
                            'type'=>'faq','heading'=>'Trail questions','entries'=>[
                                ['question'=>'Where is the gate?','answer'=>'Beside the cedar tree.'],
                            ],
                        ]],JSON_THROW_ON_ERROR)],7);
                $fixture->source->builder()->saveDraft(1,10,$fixture->builder->contactPageId,
                    ['title'=>'Trail hours','slug'=>'/reach','content_mode'=>'blocks',
                        'block_stack_json'=>json_encode([['type'=>'hero','heading'=>'Trail hours','body'=>'Hours follow.']],JSON_THROW_ON_ERROR)],7);
                $result = base64_encode((new App\Services\BuilderProjectSourcePreview($fixture->source))->captureArchive(1,10,7));
                break;
            case 'project-remove-current-placement':
                $page = $pdo->query("SELECT id,title,slug,current_revision_id FROM website_pages WHERE website_id=23 AND slug='/'")->fetch(PDO::FETCH_ASSOC);
                if (!is_array($page)) { throw new RuntimeException('Synthetic imported draft is missing.'); }
                $old = (int) $page['current_revision_id'];
                $revision = $pdo->prepare('SELECT revision_number FROM website_page_revisions WHERE id=?');
                $revision->execute([$old]);
                $number = (int) $revision->fetchColumn();
                $revision->closeCursor();
                $fixture->source->builder()->saveDraft(1,13,(int) $page['id'],
                    ['title'=>$page['title'],'slug'=>$page['slug'],'is_homepage'=>'1','content_mode'=>'blocks',
                    'block_stack_json'=>json_encode([['type'=>'content','heading'=>'Temporary text-only draft','body'=>'Replaced the current placement.']],JSON_THROW_ON_ERROR)],7);
                $result = $number; break;
            case 'project-reexport':
                $mode = $command['mode'] ?? 'good';
                $path = (string) ($command['path'] ?? '');
                $id = basename($path);
                $rows = $pdo->prepare('SELECT sha256 FROM website_builder_project_media WHERE website_id=23 AND id=?');
                $rows->execute([$id]);
                $digest = $rows->fetchColumn();
                $rows->closeCursor();
                if (!is_string($digest)) { throw new RuntimeException('Synthetic private image is missing.'); }
                $primary = $pdo->query("SELECT current_revision_id FROM website_pages WHERE website_id=23 AND slug='/'")->fetchColumn();
                $current = $pdo->prepare('SELECT content_json FROM website_page_revisions WHERE id=?');
                $current->execute([$primary]);
                $schema = $current->fetchColumn();
                $current->closeCursor();
                $literal = is_string($schema) ? json_encode(json_decode($schema,true,48,JSON_THROW_ON_ERROR),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES) : '';
                if (!is_string($schema) || ($mode !== 'no-current-reference' && !str_contains($literal,$path))) { throw new RuntimeException('Synthetic source path is absent.'); }
                $text = $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?');
                $hash = $pdo->prepare('UPDATE website_builder_project_media SET sha256=? WHERE website_id=23 AND id=?');
                $site = $pdo->prepare('UPDATE website_builder_project_media SET website_id=? WHERE website_id=? AND id=?');
                if ($mode === 'corrupt') { $hash->execute([str_repeat('0',64),$id]); }
                if ($mode === 'foreign-path') { $text->execute([str_replace('/services/13/','/services/12/',$literal),$primary]); }
                if ($mode === 'foreign-row') { $site->execute([22,23,$id]); }
                try {
                    $archive = (new App\Services\BuilderProjectSourcePreview($fixture->source))->captureArchive(
                        $mode === 'foreign-owner' ? 2 : 1, 13, $mode === 'foreign-owner' ? 8 : 7);
                } catch (DomainException $error) {
                    $result = ['refused'=>$error->getMessage()];
                    break;
                } finally {
                    if ($mode === 'corrupt') { $hash->execute([$digest,$id]); }
                    if ($mode === 'foreign-path') { $text->execute([$schema,$primary]); }
                    if ($mode === 'foreign-row') { $site->execute([23,22,$id]); }
                }
                $archivePath = tempnam($fixture->root,'project-reexport');
                if ($archivePath === false) { throw new RuntimeException('Synthetic re-export cannot be inspected.'); }
                $zip = new ZipArchive();
                try {
                    if (file_put_contents($archivePath,$archive) !== strlen($archive) || $zip->open($archivePath,ZipArchive::RDONLY) !== true) {
                        throw new RuntimeException('Synthetic re-export is not a readable ZIP.');
                    }
                    try {
                        $read = App\Services\BuilderProjectArchive::inspect($zip,true,true);
                        $projectMedia = [];
                        foreach ($read['draft_media'] ?? [] as $key=>$asset) {
                            $projectMedia[$key] = base64_encode($asset['bytes']);
                        }
                        $result = ['manifest'=>$read['manifest'],'pages'=>$read['editable_pages'],'images'=>$projectMedia,
                            'contains_source_reference'=>str_contains($archive,$path) || str_contains(json_encode($read['editable_pages'],JSON_THROW_ON_ERROR),$id)];
                    } finally { $zip->close(); }
                } finally { unlink($archivePath); }
                break;
            case 'project-checked':
                $pdo->exec("UPDATE services SET billing_status='paid' WHERE id=13");
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    foreach (['customer_id'=>'INTEGER','is_primary'=>'INTEGER','status'=>'TEXT'] as $column=>$type) {
                        if (!in_array($column,array_column($pdo->query('PRAGMA table_info(domains)')->fetchAll(),'name'),true)) {
                            $pdo->exec("ALTER TABLE domains ADD COLUMN $column $type");
                        }
                    }
                    $pdo->exec("INSERT INTO domains (service_id,customer_id,domain_name,is_primary,status)
                        VALUES(13,1,'fresh-project.example.invalid',1,'dns_ready')");
                    $pdo->exec("DROP TABLE website_builder_releases; DROP TABLE website_redirect_drafts;
                        CREATE TABLE website_builder_releases(id TEXT,website_id INTEGER,payload_json TEXT,draft_json TEXT,actor_user_id INTEGER,created_at TEXT,PRIMARY KEY(website_id,id));
                        CREATE TABLE website_redirect_drafts(website_id INTEGER PRIMARY KEY,revision INTEGER,rules_text TEXT,omitted_json TEXT,selected_release_id TEXT);
                        CREATE TABLE website_builder_project_media(website_id INTEGER,id TEXT,mime TEXT,sha256 TEXT,body BLOB,PRIMARY KEY(website_id,id));
                        CREATE TABLE website_builder_project_receipts(website_id INTEGER PRIMARY KEY,authorization_id TEXT,archive_sha256 TEXT,actor_user_id INTEGER,page_id INTEGER,created_at TEXT)");
                } else {
                    $pdo->exec("INSERT INTO domains (service_id,customer_id,domain_name,is_primary,status,created_at,updated_at)
                        VALUES(13,1,'fresh-project.example.invalid',1,'dns_ready',NOW(),NOW())");
                }
                file_put_contents($fixture->root.'/checked-project-fixture','isolated-checked-project');
                if (($command['allowSave'] ?? true) === true) {
                    file_put_contents($fixture->root.'/project-draft-save-pin','13');
                }
                break;
            case 'project-export-pin':
                $pin = $command['service'] ?? 0;
                if (!in_array($pin,[0,10,13],true)) throw new RuntimeException('Unknown project download fixture pin.');
                file_put_contents($fixture->root.'/project-export-pin',(string)$pin); break;

            case 'project-download-fixture-home':
                $page = $pdo->query("SELECT current_revision_id FROM website_pages WHERE website_id=23 AND is_homepage=1")->fetchColumn();
                if (!(int)$page) { throw new RuntimeException('Synthetic download fixture homepage missing.'); }
                if (($command['addForm'] ?? false) === true) {
                    $pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=?')->execute([
                        json_encode(['version'=>2,'sections'=>[
                            ['type'=>'features','heading'=>'Synthetic preceding features','items'=>['One']],
                            ['type'=>'content','heading'=>'Synthetic preceding content'],
                            ['type'=>'form','enabled'=>true,'heading'=>'Synthetic form text must not appear in download recovery'],
                        ]],JSON_THROW_ON_ERROR),
                        (int)$page,
                    ]);
                }
                $draft = $pdo->prepare('SELECT content_json FROM website_page_revisions WHERE id=?');
                $draft->execute([(int)$page]);
                $result = $draft->fetchColumn();
                break;

            case 'project-save-pin':
                $pin = $command['service'] ?? 0;
                if (!in_array($pin,[0,10,13],true)) throw new RuntimeException('Unknown project Save fixture pin.');
                file_put_contents($fixture->root.'/project-draft-save-pin',(string)$pin); break;

            case 'project-hold-target':
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || !$pdo->beginTransaction()
                    || $pdo->query('SELECT id FROM websites WHERE id=23 FOR UPDATE')->fetchColumn()===false) {
                    throw new RuntimeException('Synthetic project lock unavailable.');
                }
                break;
            case 'project-wait-two':
                $end=microtime(true)+8;
                do {
                    $waiting=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST
                        WHERE ID<>CONNECTION_ID() AND DB=DATABASE() AND COMMAND IN ('Query','Execute')
                        AND INFO LIKE '%FOR UPDATE%' AND TIME_MS>=70")->fetchColumn();
                    if ($waiting<2) { usleep(30000); }
                } while ($waiting<2 && microtime(true)<$end);
                $result=$waiting>=2;
                break;
            case 'project-release-target':
                if (!$pdo->commit()) { throw new RuntimeException('Synthetic project lock did not release.'); }
                break;
            case 'project-managed-conflict':
                $flag=$fixture->root.'/checked-project-managed-conflict';
                if (($command['on'] ?? false) === true) { file_put_contents($flag,'fixture managed path enabled'); }
                else { unlink($flag); }
                break;
            case 'project-second-fault':
                if (($command['on'] ?? false) === true) {
                    $pdo->exec($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
                        ? "CREATE TRIGGER project_second_page_fault BEFORE INSERT ON website_pages FOR EACH ROW BEGIN IF NEW.website_id=23 AND NEW.slug='/' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic-project-second-page'; END IF; END"
                        : "CREATE TRIGGER project_second_page_fault BEFORE INSERT ON website_pages WHEN NEW.website_id=23 AND NEW.slug='/' BEGIN SELECT RAISE(ABORT,'synthetic-project-second-page'); END");
                } else { $pdo->exec('DROP TRIGGER project_second_page_fault'); }
                break;
            case 'project-pages':
                $result=$pdo->query('SELECT id,slug,is_homepage,is_published,current_revision_id FROM website_pages WHERE website_id=23 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
                break;
            case 'project-fault':
                if (($command['on'] ?? false) === true) {
                    $pdo->exec($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
                        ? "CREATE TRIGGER checked_project_late_fault BEFORE INSERT ON website_builder_project_receipts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic-project-receipt-failure'"
                        : "CREATE TRIGGER checked_project_late_fault BEFORE INSERT ON website_builder_project_receipts BEGIN SELECT RAISE(ABORT,'synthetic-project-receipt-failure'); END");
                } else { $pdo->exec('DROP TRIGGER checked_project_late_fault'); }
                break;
            case 'project-legacy-publish-attempt':
                $bindingMarker = $fixture->root.'/checked-project-fixture';
                if (!is_file($bindingMarker) || !unlink($bindingMarker)) throw new RuntimeException('Checked project fixture was not running.');
                try {
                    $noBinding = WebsiteMediaFixture::open($fixture->root,$servers[0][2]);
                    try {
                        $noBinding->builder()->publishWebsite(1,13,1);
                        $result = ['published'=>true];
                    } catch (RuntimeException $blocked) {
                        $result = ['published'=>false,'notice'=>$blocked->getMessage()];
                    }
                } finally {
                    file_put_contents($bindingMarker,'isolated-checked-project');
                }
                break;
            case 'gallery-service-state':
                $pdo->exec(match ($command['state'] ?? null) {
                    'pending' => "UPDATE services SET status='pending' WHERE id=10",
                    'held' => "UPDATE services SET status='active', parent_hold_service_id=11 WHERE id=10",
                    'active' => "UPDATE services SET status='active', parent_hold_service_id=NULL WHERE id=10",
                    default => throw new RuntimeException('Unknown fixture website state.'),
                });
                break;
            case 'gallery-checked':
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active';
                        INSERT INTO domains (service_id,customer_id,domain_name,is_primary,status)
                        VALUES(10,1,'gallery.example.invalid',1,'dns_ready')");
                } else {
                    $pdo->exec("INSERT INTO domains (service_id,customer_id,domain_name,is_primary,status,created_at,updated_at)
                        VALUES(10,1,'gallery.example.invalid',1,'dns_ready',NOW(),NOW())");
                }
                $fixture->source->builder()->saveDraft(1, 10, $fixture->builder->contactPageId, [
                    'title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Visit the studio',
                    'hero_body' => 'Drop by the flower studio on Saturday mornings from 9 to noon.',
                ], null);
                file_put_contents($fixture->root . '/gallery-release-fixture', 'isolated-gallery');
                break;
            case 'gallery-public':
            case 'project-public':
                $app=WebsiteMediaFixture::open($fixture->root,$servers[0][2]);
                $http = new App\Hosting\CheckedBuilderReleaseHttp(new App\Services\BuilderRedirectPublication($app));
                $response = $command['op'] === 'gallery-public'
                    ? $http->respond(1, 10, 'gallery.example.invalid', 'GET', (string) $command['path'])
                    : $http->respond(1, 13, 'fresh-project.example.invalid', 'GET', (string) $command['path']);
                $result = ['status'=>(new ReflectionProperty($response,'status'))->getValue($response),
                    'headers'=>(new ReflectionProperty($response,'headers'))->getValue($response),
                    'body'=>base64_encode((new ReflectionProperty($response,'body'))->getValue($response))]; break;
            case 'project-plan-quota':
                $gigabytes = (int) ($command['gib'] ?? 5);
                $pdo->prepare('UPDATE plans SET storage_gb=? WHERE id=1')->execute([$gigabytes]); break;
            case 'project-hide-private-storage':
                $names = !empty($command['hidden'])
                    ? ['website_builder_project_media','held_project_quota_media']
                    : ['held_project_quota_media','website_builder_project_media'];
                $pdo->exec("ALTER TABLE {$names[0]} RENAME TO {$names[1]}"); break;
            case 'project-public-near-quota':
                $used = 1073741824 - (int) $command['remaining'];
                $update = $pdo->prepare("UPDATE website_assets SET size_bytes=? WHERE website_id=23 AND stored_name='quota-fixture.png'");
                $update->execute([$used]);
                if ($update->rowCount() === 0) {
                    $pdo->prepare("INSERT INTO website_assets(website_id,original_name,stored_name,mime_type,size_bytes,public_path,created_at,updated_at)
                        VALUES(23,'Synthetic size reservation.png','quota-fixture.png','image/png',?,'/uploads/service-13/quota-fixture.png',NOW(),NOW())")
                        ->execute([$used]);
                }
                break;
            case 'project-private-usage':
                $result = (int) $pdo->query('SELECT COALESCE(SUM(length(body)),0) FROM website_builder_project_media WHERE website_id=23')->fetchColumn();
                break;
            case 'project-assets':
                $result = ['pictures'=>(int)$pdo->query('SELECT COUNT(*) FROM website_builder_project_media WHERE website_id=23')->fetchColumn(),
                    'receipts'=>(int)$pdo->query('SELECT COUNT(*) FROM website_builder_project_receipts WHERE website_id=23')->fetchColumn()];
                break;
            case 'project-dns-ready':
                $pdo->prepare('UPDATE domains SET status=? WHERE service_id=13 AND is_primary=1')
                    ->execute([($command['ready'] ?? false)===true ? 'dns_ready' : 'pending_dns']);
                break;
            case 'project-history':
                $tables = [
                    'receipt'=>['website_form_submissions','(website_id,page_id,submitted_name,submitted_email,submitted_message,created_at)',
                        "?,NULL,'Private fixture visitor','visitor@example.invalid','Private receipt text',NOW()"],
                    'estimate'=>['website_store_estimates','(website_id,customer_id,revision,title,notes,created_at,updated_at)',
                        "?,1,1,'Private fixture quote','Private quote notes',NOW(),NOW()"],
                    'forum'=>['forum_categories','(website_id,name,name_key,description)',
                        "?,'Private fixture forum','" . str_repeat('f',64) . "','Private forum description'"],
                    'membership'=>['paid_access_member_portals','(website_id,service_id,customer_id,portal_key)',
                        "?,?,1,'private-fixture-member-token-01'"],
                ];
                $kind = (string) ($command['kind'] ?? '');
                if (!isset($tables[$kind])) throw new RuntimeException('Unknown project history fixture.');
                [$table,$columns,$values] = $tables[$kind];
                $other = ($command['other'] ?? false) === true;
                $website = $other ? 20 : 23;
                // Delete only this synthetic fixture's rows via its exact website binding.
                $remove = ($command['remove'] ?? false) === true;
                $sql = $remove ? "DELETE FROM $table WHERE website_id=?" : "INSERT INTO $table $columns VALUES($values)";
                if (($command['read'] ?? false) !== true) {
                    $pdo->prepare($sql)->execute(!$remove && $kind === 'membership' ? [$website,$other ? 10 : 13] : [$website]);
                }
                $result = (int) $pdo->query("SELECT COUNT(*) FROM $table WHERE website_id=".$website)->fetchColumn(); break;
            case 'project-stale':
                $pdo->exec("UPDATE websites SET name='Changed fresh project target' WHERE id=23"); break;
            case 'project-target-state':
                $result = ['target'=>$pdo->query('SELECT id,service_id,name,publish_status,theme_json FROM websites WHERE id=23')->fetch(PDO::FETCH_ASSOC),
                    'pages'=>(int)$pdo->query('SELECT COUNT(*) FROM website_pages WHERE website_id=23')->fetchColumn(),
                    'releases'=>(int)$pdo->query('SELECT COUNT(*) FROM website_builder_releases WHERE website_id=23')->fetchColumn(),
                    'site_state'=>$fixture->state()]; break;
            case 'state': $result = $fixture->state(); break;
            case 'save-photo-layout':
            case 'seed-builder-placements':
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    && !in_array('status',array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(),'name'),true)) {
                    $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active'");
                }
                $q=$pdo->prepare('SELECT public_path FROM website_assets WHERE id=? AND website_id=20');
                $q->execute([(int)$command['id']]);
                $image = $q->fetchColumn();
                $q->closeCursor();
                if (!is_string($image)) { throw new RuntimeException('Synthetic image missing.'); }
                if ($command['op'] === 'save-photo-layout') {
                    $blocks = [
                        ['type'=>'hero', 'heading'=>'Visit the studio'],
                        ['type'=>'gallery', 'heading'=>'Inside the studio', 'items'=>[$image, $image, $image],
                            'photo_settings'=>[null, ['alt'=>'Window seat by the kiln'], ['alt'=>'']]],
                        ['type'=>'content', 'heading'=>'Workshop dates', 'image_url'=>$image, 'draft_only'=>true],
                    ];
                    if (!empty($command['reorder'])) { [$blocks[0], $blocks[1]] = [$blocks[1], $blocks[0]]; }
                    $result = $fixture->source->builder()->saveDraft(1, 10, $fixture->builder->homePageId, [
                        'title'=>'Studio', 'slug'=>'/', 'is_homepage'=>'1', 'content_mode'=>'blocks',
                        'block_stack_json'=>json_encode($blocks, JSON_THROW_ON_ERROR),
                    ], 7);
                    break;
                }
                $protected=!empty($command['protect_contact']);
                $definitions=[
                    $fixture->builder->homePageId=>['version'=>2,'sections'=>[['type'=>'hero','image_url'=>$image],
                        ['type'=>'gallery','items'=>[$image],'draft_only'=>true],['type'=>'cta','body'=>'Text mentions '.$image]]],
                    $fixture->builder->contactPageId=>['version'=>2,'sections'=>[['type'=>'hero','image_url'=>$protected?$image:'']]],
                ];
                if ($protected) {
                    $definitions[$fixture->builder->contactPageId]['page_access']=['mode'=>'members','offer_id'=>9,'offer_revision'=>1,'visitor_copy'=>'Synthetic members only'];
                    $pdo->prepare("UPDATE website_pages SET title='Secret schedule fixture',slug='/secret-schedule-fixture' WHERE id=?")->execute([$fixture->builder->contactPageId]);
                }
                $update=$pdo->prepare('UPDATE website_page_revisions SET content_json=? WHERE id=(SELECT current_revision_id FROM website_pages WHERE id=?)');
                foreach ($definitions as $pageId=>$data) { $update->execute([json_encode($data,JSON_THROW_ON_ERROR),$pageId]); }
                $result = true; break;
            case 'seed':
                $result = $fixture->seed((int) $command['service'], $command['name'] ?? 'Sample image.png', $command['description'] ?? 'A sample image.'); break;
            case 'actor':
                $pdo->exec(match ($command['change']) {
                    'inactive' => 'UPDATE users SET is_active=0 WHERE id=7',
                    'role' => 'DELETE FROM user_roles WHERE user_id=7',
                    'admin' => 'INSERT INTO user_roles(user_id,role_id,created_at) VALUES(7,2,NOW())',
                    'customer' => 'UPDATE users SET customer_id=2 WHERE id=7',
                    'reset' => 'UPDATE users SET is_active=1,customer_id=1 WHERE id=7;DELETE FROM user_roles WHERE user_id=7;INSERT INTO user_roles(user_id,role_id,created_at) VALUES(7,1,NOW())',
                    default => throw new RuntimeException('Unknown fixture actor state.'),
                }); break;
            case 'audit-fault':
                $pdo->exec(!empty($command['enabled'])
                    ? ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                        ? "CREATE TRIGGER media_reject_audit BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic-media-audit-fault'"
                        : "CREATE TRIGGER media_reject_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'synthetic-media-audit-fault'); END")
                    : 'DROP TRIGGER media_reject_audit'); break;
            case 'commit-fault':
                if (!empty($command['enabled'])) { file_put_contents($fixture->root . '/commit-fault', '1'); }
                else { unlink($fixture->root . '/commit-fault'); } break;
            case 'auth-storage-fault': $pdo->exec('ALTER TABLE users RENAME TO held_media_users'); break;
            case 'quota': $pdo->exec('UPDATE plans SET storage_gb=' . (empty($command['full']) ? '5' : '0') . ' WHERE id=1'); break;
            case 'symlink':
                mkdir($fixture->root . '/uploads', 0700, true); mkdir($fixture->root . '/outside', 0700);
                file_put_contents($fixture->root . '/outside/keep.txt', 'Keep existing data');
                symlink($fixture->root . '/outside', $fixture->root . '/uploads/service-10'); break;
            case 'storage-breakdown':
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $pdo->exec('CREATE TABLE website_builder_project_media(website_id INTEGER,id TEXT,mime TEXT,sha256 TEXT,body BLOB,PRIMARY KEY(website_id,id));
                        CREATE TABLE website_builder_project_receipts(website_id INTEGER PRIMARY KEY,authorization_id TEXT,archive_sha256 TEXT,actor_user_id INTEGER,page_id INTEGER,created_at TEXT)');
                }
                $pdo->exec('UPDATE plans SET storage_gb=1 WHERE id=1');
                // All three sites have images, only two share a customer. Simulate large library records without large files.
                foreach ([10 => 335544320, 11 => 73400320, 12 => 83886080] as $host => $bytes) {
                    $asset = $fixture->seed($host, 'Website ' . $host . '.png');
                    $pdo->prepare('UPDATE website_assets SET size_bytes=? WHERE id=?')->execute([$bytes, $asset['id']]);
                }
                foreach ([20 => 32768, 21 => 4096, 22 => 9216] as $siteId => $size) {
                    $body = str_pad('Private project fixture ' . $siteId, $size, chr(0));
                    $insert = $pdo->prepare('INSERT INTO website_builder_project_media(website_id,id,mime,sha256,body) VALUES(?,?,?,?,?)');
                    $insert->bindValue(1, $siteId, PDO::PARAM_INT);
                    $insert->bindValue(2, str_repeat((string) $siteId, 16));
                    $insert->bindValue(3, 'image/png');
                    $insert->bindValue(4, hash('sha256', $body));
                    $insert->bindValue(5, $body, PDO::PARAM_LOB);
                    $insert->execute();
                }
                $pdo->prepare('INSERT INTO website_builder_project_receipts(website_id,authorization_id,archive_sha256,actor_user_id,page_id,created_at)
                    VALUES(20,?,?,7,1,NOW())')->execute([str_repeat('a', 64), str_repeat('b', 64)]);
                break;
            case 'near-quota':
                $pdo->exec('UPDATE plans SET storage_gb=1 WHERE id=1');
                $pdo->exec('UPDATE website_assets SET size_bytes=1073741824-size_bytes WHERE website_id=20'); break;
            case 'unsafe-storage':
                if (!empty($command['enabled'])) {
                    $pdo->exec('RENAME TABLE service_events TO held_media_events');
                    $pdo->exec('CREATE TABLE service_events LIKE held_media_events');
                    $pdo->exec('INSERT INTO service_events SELECT * FROM held_media_events');
                    $pdo->exec('ALTER TABLE service_events ENGINE=MyISAM');
                } else { $pdo->exec('DROP TABLE service_events'); $pdo->exec('RENAME TABLE held_media_events TO service_events'); }
                break;
            case 'remove-image':
                $asset = $pdo->query('SELECT stored_name FROM website_assets WHERE id=' . (int) $command['id'] . ' AND website_id=20')->fetchColumn();
                if (!is_string($asset) || basename($asset) !== $asset) { throw new RuntimeException('Unknown owned fixture image.'); }
                if (!unlink($fixture->root . '/uploads/service-10/' . $asset)) { throw new RuntimeException('Fixture image removal failed.'); }
                break;
            case 'hold-image':
                $pdo->beginTransaction();
                $q = $pdo->prepare('SELECT id FROM website_assets WHERE id=? AND website_id=20 FOR UPDATE');
                $q->execute([(int) $command['id']]);
                if (!$q->fetch()) { throw new RuntimeException('Unknown held fixture image.'); }
                break;
            case 'wait-image':
                $deadline = microtime(true) + 5;
                do {
                    $blocked = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID<>CONNECTION_ID() AND COMMAND IN ('Query','Execute') AND INFO LIKE '%FROM website_assets WHERE id=%FOR UPDATE%' AND TIME_MS>=50")->fetchColumn();
                    if (!$blocked) { usleep(20000); }
                } while (!$blocked && microtime(true) < $deadline);
                if (!$blocked) { throw new RuntimeException('The product save did not reach its held image lock.'); }
                $result = true; break;
            case 'break-held-image':
                $pdo->exec("UPDATE website_assets SET public_path='/uploads/service-10/missing-after-lock.png' WHERE id=" . (int) $command['id'] . ' AND website_id=20');
                $pdo->commit(); break;
            case 'foreign-photo-constraint':
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') { throw new RuntimeException('Native constraint proof requires MariaDB.'); }
                try {
                    $pdo->exec('UPDATE website_store_products SET image_asset_id=' . (int) $command['id'] . ' WHERE id=1 AND website_id=20');
                    $result = false;
                } catch (PDOException $error) {
                    if ($error->getCode() !== '23000') { throw $error; }
                    $result = true;
                }
                break;
            case 'hold-actor':
                $pdo->beginTransaction(); $pdo->query('SELECT id FROM users WHERE id=7 FOR UPDATE')->fetchColumn(); break;
            case 'wait-actor':
                $deadline = microtime(true) + 4;
                do {
                    $rows = $pdo->query('SELECT INFO,COMMAND,TIME_MS FROM information_schema.PROCESSLIST WHERE DB=DATABASE()')->fetchAll(PDO::FETCH_ASSOC);
                    $blocked = array_filter($rows, static fn (array $row): bool => in_array($row['COMMAND'], ['Query','Execute'], true)
                        && (float)$row['TIME_MS'] >= 50 && str_starts_with((string)$row['INFO'], 'SELECT id FROM users WHERE id')
                        && str_contains((string)$row['INFO'], 'FOR UPDATE'));
                    if (!$blocked) { usleep(20000); }
                } while (!$blocked && microtime(true) < $deadline);
                if (!$blocked) { throw new RuntimeException('The real media upload did not reach its held actor lock.'); }
                $result = true; break;
            case 'revoke-held': $pdo->exec('DELETE FROM user_roles WHERE user_id=7'); $pdo->commit(); break;
            case 'enrollment': $pdo->exec('UPDATE websites SET builder_enrolled=' . (!empty($command['enabled']) ? '1' : '0') . ' WHERE service_id=10'); break;
            default:
                if (!is_string($command['op'] ?? null) || !str_starts_with($command['op'], 'import-')) {
                    throw new RuntimeException('Unknown fixture operation.');
                }
                $result = builderImportCancellationFixture($fixture, $fixture->source, $command, $importClaimWorker); break;
        }
        echo json_encode(['result' => $result], JSON_THROW_ON_ERROR) . "\n"; flush();
    }
} finally {
    if ($fixture->source->db()->pdo()->inTransaction()) { $fixture->source->db()->pdo()->rollBack(); }
    if (is_array($importClaimWorker)) {
        [$worker, $pipes] = $importClaimWorker; proc_terminate($worker); fclose($pipes[1]); fclose($pipes[2]); proc_close($worker);
    }
    foreach ($servers as [$process,$pipes]) { fclose($pipes[0]); proc_terminate($process); proc_close($process); }
    foreach (glob($fixture->root . '/uploads/service-*') ?: [] as $directory) { if (is_link($directory)) { unlink($directory); } }
    $fixture->cleanup();
}
