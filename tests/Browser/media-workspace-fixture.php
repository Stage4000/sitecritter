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
    $app = WebsiteMediaFixture::open($root, $origin);
    $request = App\Http\Request::capture();
    $path = $request->path();
    $assets = ['app.css', 'panel-product.css', 'block-studio.css', 'block-studio.js', 'article-draft.js', 'media-picker.js', 'media-library.css', 'forms-settings.js', 'store-draft.js', 'store-product-media.js', 'store-product-save.js'];
    if ($path === '/assets/scenes/sitecritter-media-scene-v1-640.webp') {
        header('Content-Type: image/webp');
        readfile(dirname(__DIR__, 2) . '/public' . $path);
        return;
    }
    if (str_starts_with($path, '/assets/') && in_array(substr($path, 8), $assets, true)) {
        header('Content-Type: ' . (str_ends_with($path, '.js') ? 'text/javascript' : 'text/css'));
        readfile(dirname(__DIR__, 2) . '/public' . $path); exit;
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
    session_start();
    $router = (static fn () => (require dirname(__DIR__, 2) . '/bootstrap/app.php')->router())();
    $router->dispatch($request, $app)->send();
    exit;
}

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$fixture = new WebsiteMediaFixture(getenv('SITECRITTER_MEDIA_MYSQL') === '1');
function media_fixture_http(WebsiteMediaFixture $fixture): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $number, $reason);
    if ($socket === false) { throw new RuntimeException('Disposable HTTP fixture cannot reserve a port.'); }
    $address = stream_socket_get_name($socket, false); fclose($socket);
    $origin = 'http://' . $address;
    $environment = array_merge(getenv(), ['SITECRITTER_MEDIA_FIXTURE_ROOT' => $fixture->root, 'SITECRITTER_MEDIA_FIXTURE_ORIGIN' => $origin]);
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'upload_max_filesize=3M',
        '-d', 'post_max_size=4M', '-d', 'session.save_path=' . $fixture->root . '/sessions', '-S', $address, __FILE__],
        [['pipe','r'], ['file',$fixture->root . '/http-output.log','a'], ['file',$fixture->root . '/http-error.log','a']], $pipes, null, $environment);
    if (!is_resource($process)) { throw new RuntimeException('Disposable HTTP fixture cannot start.'); }
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $connection = @stream_socket_client('tcp://' . $address, $error, $message, 0.1);
        if (is_resource($connection)) { fclose($connection); return [$process,$pipes,$origin]; }
        if (!proc_get_status($process)['running']) { break; }
        usleep(20000);
    }
    fclose($pipes[0]); proc_terminate($process); proc_close($process);
    throw new RuntimeException('Disposable HTTP fixture stopped.');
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
                prepareBuilderProjectPreviewFixture($pdo);
                $page = '{"version":1,"blocks":[{"type":"hero","heading":"Never reflected draft title","image_asset":"media-one","image_alt":""}]}';
                $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=',true);
                $manifest = ['format'=>App\Services\BuilderProjectManifest::FORMAT,'version'=>1,
                    'site'=>['name'=>'Private incoming project name','accent'=>'#336699','footer_text'=>'','seo_title'=>'','seo_description'=>''],
                    'pages'=>[['id'=>'home','title'=>'Private incoming page title','route'=>'/','seo_title'=>'','seo_description'=>'',
                        'file'=>'pages/home.json','bytes'=>strlen($page),'sha256'=>hash('sha256',$page),'asset_refs'=>['media-one'],'route_refs'=>[]]],
                    'assets'=>[['id'=>'media-one','file'=>'media/media-one.png','mime'=>'image/png','bytes'=>strlen($png),'sha256'=>hash('sha256',$png)]],
                    'omitted'=>['protected_pages'=>1,'unavailable_media'=>0,'unresolved_links'=>2]];
                $result = base64_encode(App\Services\BuilderProjectDraftPackageWriter::write(json_encode($manifest,JSON_THROW_ON_ERROR),[
                    'pages/home.json'=>$page,'media/media-one.png'=>$png,
                ])); break;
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
            case 'seed-builder-placements':
                if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                    && !in_array('status',array_column($pdo->query('PRAGMA table_info(customers)')->fetchAll(),'name'),true)) {
                    $pdo->exec("ALTER TABLE customers ADD COLUMN status TEXT NOT NULL DEFAULT 'active'");
                }
                $q=$pdo->prepare('SELECT public_path FROM website_assets WHERE id=? AND website_id=20');
                $q->execute([(int)$command['id']]);$image=$q->fetchColumn();
                if (!is_string($image)) { throw new RuntimeException('Synthetic image missing.'); }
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
