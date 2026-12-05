<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
$fixture = new Tests\Support\BuilderSocialLinksFixture();
try {
    $overrides = [];
    if (($argv[1] ?? '') === 'font-catalog') {
        $dir = $fixture->root . '/fonts';
        $id = 'atkinson-hyperlegible';
        mkdir($dir . '/' . $id, 0700, true);
        $font = 'wOF2' . pack('NNnnNN', 65536, 52, 1, 0, 32, 3) . str_repeat("\0", 24) . 'test';
        $sha = hash('sha256', $font);
        $file = $sha . '.woff2';
        $notice = "Synthetic browser fixture; no font is drawn.\n";
        file_put_contents($dir . '/' . $id . '/' . $file, $font);
        file_put_contents($dir . '/' . $id . '/OFL.txt', $notice);
        file_put_contents($dir . '/' . $id . '/manifest.json', json_encode([
            'version'=>2, 'family_id'=>$id, 'source_commit'=>str_repeat('a', 40),
            'license'=>'OFL.txt', 'license_sha256'=>hash('sha256', $notice),
            'transform'=>['format'=>'woff2', 'fonttools'=>'4.62.1', 'brotli'=>'1.2.0', 'subset'=>false],
            'faces'=>[['file'=>$file, 'format'=>'woff2', 'sha256'=>$sha, 'source_sha256'=>str_repeat('a', 64),
                'bytes'=>strlen($font), 'css_style'=>'normal', 'weight_min'=>400, 'weight_max'=>400]],
        ], JSON_THROW_ON_ERROR));
        // Corrupt/absent package deliberately left in the inventory. Browse must not open
        // font files, and save must not accept the stale availability claim.
        file_put_contents($dir . '/installed-fonts-v1.json', json_encode([
            'version'=>1, 'families'=>[$id, 'noto-sans'],
        ], JSON_THROW_ON_ERROR));
        $overrides = ['builder_google_fonts_root'=>$dir, 'builder_google_fonts_website'=>20,
            'builder'=>['release_bindings'=>[10=>['website_id'=>20, 'customer_id'=>1, 'origin'=>'https://sample.example.test']]]];
    }
    $app = builder_draft_controller_application($fixture, $overrides); $pdo = $app->db()->pdo();
    $_SESSION = ['_csrf_token'=>'synthetic-browser-token'];
    echo json_encode(['ready'=>true],JSON_THROW_ON_ERROR)."\n";
    while (($line=fgets(STDIN))!==false) {
        $input=json_decode($line,true,16,JSON_THROW_ON_ERROR);
        if (isset($input['control'])) {
            if ($input['control']==='page-preview') {
                echo json_encode(['html'=>$app->builder()->previewHtml(1,10,$fixture->homePageId)],JSON_THROW_ON_ERROR)."\n";continue;
            }
            if ($input['control']==='peer') {
                $current=App\Services\BuilderSettingsSnapshot::forWebsite($app->builder()->websiteForCustomerService(1,10)['website'],10);
                $app->builder()->updateWebsiteSettings(1,10,['website_name'=>'Peer site','footer_text'=>'Peer footer'],null,$current['version']);
            } elseif ($input['control']==='signed-out') $app->signedIn=null;
            elseif ($input['control']==='changed-user') $app->signedIn=['id'=>8,'customer_id'=>1,'name'=>'Other user','roles'=>['customer']];
            elseif ($input['control']==='plan-revoked') $pdo->exec('UPDATE plans SET builder_enabled=0 WHERE id=1');
            elseif ($input['control']==='fail-audit') $pdo->exec("CREATE TRIGGER reject_settings BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT,'PRIVATE-DB-DETAIL'); END");
            elseif ($input['control']==='audit-restored') $pdo->exec('DROP TRIGGER reject_settings');
            else throw new RuntimeException('Unknown fixture control');
            echo json_encode(['controlled'=>true],JSON_THROW_ON_ERROR)."\n";continue;
        }
        $_SERVER['REQUEST_URI']=$input['path'];
        $response=$app->router()->dispatch(new App\Http\Request($input['method']??'GET',$input['path'],[],$input['form']??[],'',$input['headers']??[]),$app);
        $out=builder_draft_response($response);$out['state']=['name'=>$pdo->query('SELECT name FROM websites WHERE id=20')->fetchColumn(),
            'events'=>(int)$pdo->query("SELECT COUNT(*) FROM service_events WHERE event_type='website_settings_updated'")->fetchColumn(),
            'audits'=>(int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action='builder.website_settings_updated'")->fetchColumn(),
            'published'=>scandir($fixture->root.'/published'),'session'=>$_SESSION];
        echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
    }
} finally { $fixture->cleanup(); }
