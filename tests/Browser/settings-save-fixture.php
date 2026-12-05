<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BuilderDraftControllerFixture.php';
$fixture = new Tests\Support\BuilderSocialLinksFixture();
try {
    $app = builder_draft_controller_application($fixture); $pdo = $app->db()->pdo();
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
