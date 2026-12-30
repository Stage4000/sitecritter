<?php
declare(strict_types=1);
use App\Application;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderRedirectPublication;
use Tests\Support\BuilderPublicationFixture;
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/BuilderPublicationFixture.php';
$fixture = new BuilderPublicationFixture();
try {
    $service = in_array('--apache', $argv, true) ? 1 : 10;
    $config = $fixture->app->config();
    if ($service === 1) {
        $fixture->app->db()->pdo()->exec('UPDATE services SET id=1 WHERE id=10; UPDATE websites SET service_id=1 WHERE id=20; UPDATE domains SET service_id=1 WHERE service_id=10');
        $config['builder']['release_bindings'][1] = $config['builder']['release_bindings'][10]; unset($config['builder']['release_bindings'][10]);
        $upload=$fixture->source->root.'/uploads/service-1';mkdir($upload,0700,true);
        file_put_contents($upload.'/sample.png',base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII='));
        $fixture->app->db()->pdo()->exec("INSERT INTO website_assets(id,website_id,public_path,stored_name,alt_text) VALUES(1,20,'/uploads/service-1/sample.png','sample.png','Synthetic sample image')");
        $fixture->app->builder()->saveDraft(1,1,$fixture->source->homePageId,['title'=>'Release fixture home','slug'=>'/','is_homepage'=>1,'hero_heading'=>'Release fixture home','hero_body'=>'Welcome to this sample site.','hero_image_url'=>'/uploads/service-1/sample.png'],null);
        $fixture->app->builder()->saveDraft(1,1,$fixture->source->contactPageId,['title'=>'Previous contact destination','slug'=>'/contact','hero_heading'=>'Previous contact destination','hero_body'=>'Find the sample office at this address.'],null);
        $fixture->app->builder()->createPage(1,1,['title'=>'Previous about copy','slug'=>'/about','hero_heading'=>'Previous about copy','hero_body'=>'This is the original revision of the About page.'],null);
    }
    $auth = new class extends AuthService {
        public ?int $customer = 1;
        public function __construct() {}
        public function user(): ?array {return $this->customer === null ? null : ['id'=>1,'customer_id'=>$this->customer,'name'=>'Sample owner','roles'=>['customer']];}
        public function refreshUser(): ?array {return $this->user();}
        public function hasRole(string $role): bool {return $role==='customer';}
    };
    $app = new class($config,$fixture->app,$auth) extends Application {
        public function __construct(array $config,private Application $source,private AuthService $identity){parent::__construct($config);}
        public function db(): App\Database\Database {return $this->source->db();}
        public function auth(): AuthService {return $this->identity;}
    };
    $router=$app->router();
    $router->get('/services/{id}/builder',[App\Controllers\BuilderController::class,'index']);
    $router->get('/services/{id}/builder/releases',[App\Controllers\BuilderPublicationController::class,'show']);
    $router->get('/services/{id}/builder/releases/preview',[App\Controllers\BuilderSectionsController::class,'releasePreview']);
    $router->post('/services/{id}/builder/releases',[App\Controllers\BuilderPublicationController::class,'update']);
    $router->get('/services/{id}/builder/pages/{pageId}',[App\Controllers\BuilderController::class,'editPage']);
    $router->post('/services/{id}/builder/pages/{pageId}',[App\Controllers\BuilderController::class,'updatePage']);
    $router->get('/services/{id}/builder/pages/{pageId}/preview',[App\Controllers\BuilderController::class,'previewPage']);
    $body=new ReflectionProperty(Response::class,'body');$status=new ReflectionProperty(Response::class,'status');$headers=new ReflectionProperty(Response::class,'headers');
    $publication = new BuilderRedirectPublication($app);
    $public = new CheckedBuilderReleaseHttp($publication);
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);$_SESSION['_csrf_token']='publication-fixture-token';
        if (isset($input['admittedRequest'])) {
            $request = $input['admittedRequest'];
            $response = $public->respond(1, $service, $request['host'], $request['method'], $request['target']);
            echo json_encode(['status' => $status->getValue($response), 'headers' => $headers->getValue($response),
                'body' => base64_encode($body->getValue($response))], JSON_THROW_ON_ERROR) . "\n";
            flush();
            continue;
        }
        $auth->customer=array_key_exists('customer',$input)?$input['customer']:1;
        if ($service === 10 && ($input['fixtureMovedDestination'] ?? false) === true) {
            $app->db()->pdo()->exec("UPDATE websites SET name='Tide House' WHERE id=20");
            $room = ['title'=>'Guest suites', 'slug'=>'/rooms', 'hero_heading'=>'Sleep by the sea', 'hero_body'=>'Four rooms on the north shore.'];
            $app->builder()->saveDraft(1, 10, $fixture->source->contactPageId, $room, null);
            $app->builder()->saveDraft(1, 10, $fixture->source->homePageId, [
                'title'=>'Home', 'slug'=>'/', 'is_homepage'=>1, 'hero_heading'=>'Tide House', 'hero_body'=>'Stay a little longer.',
                'button_label'=>'Explore our rooms', 'button_url'=>'/rooms',
            ], null);
            $app->builder()->createPage(1, 10, [
                'title'=>'Weekend guide', 'slug'=>'/guide', 'hero_heading'=>'Two days by the water', 'hero_body'=>'A walking guide for guests.',
                'button_label'=>'Plan your stay', 'button_url'=>'/rooms',
            ], null);
            $fixture->publish();
            $target = ($input['fixtureLongMove'] ?? false) === true ? '/' . str_repeat('s', 190) : '/suites';
            $app->builder()->saveDraft(1, 10, $fixture->source->contactPageId, ['slug'=>$target] + $room, null);
            $app->builder()->createPage(1, 10, [
                'title'=>'Terrace dining', 'slug'=>'/terrace', 'hero_heading'=>'Breakfast outside', 'hero_body'=>'Our morning menu.',
            ], null);
        }
        if ($service === 10 && ($input['fixtureAppointmentLink'] ?? false) === true) {
            $app->builder()->saveDraft(1, 10, $fixture->source->homePageId, [
                'title' => 'Studio', 'slug' => '/', 'is_homepage' => 1, 'content_mode' => 'blocks',
                'block_stack_json' => json_encode([
                    ['type' => 'content', 'heading' => 'Portrait sessions', 'body' => 'Visit the studio on the north side.'],
                    ['type' => 'cta', 'heading' => 'Plan your visit', 'body' => 'Tell us what you have in mind.',
                        'button' => ['label' => 'Request a sitting', 'url' => '/contact']],
                ], JSON_THROW_ON_ERROR),
            ], null);
        }
        if ($service === 10 && ($input['fixtureVisualPages'] ?? false) === true) {
            foreach (['Study 10', 'Study 2', 'Visit', 'Prices', 'Bookings'] as $i => $name) {
                $app->builder()->createPage(1, 10, [
                    'title'=>$name, 'slug'=>'/work-' . $i, 'hero_heading'=>$name, 'hero_body'=>'A studio visit by appointment.',
                    'hide_from_navigation'=>$i === 1 ? '1' : '0',
                ], null);
            }
            $app->db()->pdo()->exec("UPDATE website_pages SET updated_at='2030-11-02 18:00:00' WHERE website_id=20 AND slug='/work-3'");
        }
        if ($service === 10 && ($input['fixtureProtectedDrafts'] ?? false) === true) {
            $access = ['mode'=>'members', 'offer_id'=>1, 'offer_revision'=>2, 'visitor_copy'=>'Subscription prompt'];
            $replace = $app->db()->pdo()->prepare('UPDATE website_page_revisions SET content_json=?
                WHERE id=(SELECT current_revision_id FROM website_pages WHERE website_id=20 AND id=?)');
            foreach (['Members'=>['page_access'=>$access], 'Incomplete'=>['sections'=>[['type'=>'missing']]]] as $name => $fields) {
                $id = $app->builder()->createPage(1, 10, ['title'=>$name, 'slug'=>'/' . strtolower($name)], null);
                $schema = $fields + ['version'=>2, 'sections'=>[['type'=>'hero', 'heading'=>'Private contents']]];
                $replace->execute([json_encode($schema, JSON_THROW_ON_ERROR), $id]);
            }
        }
        if ($service === 10 && ($input['selectInitialFixtureRelease'] ?? false) === true) {
            $fixture->publish();
        }
        if ($service === 10 && ($input['saveNewContactSlug'] ?? false) === true) {
            $fixture->rename();
        }
        if ($service === 10 && in_array($input['fixtureHomepageMarker'] ?? null, ['duplicate','normal'], true)) {
            $flag = $input['fixtureHomepageMarker'] === 'duplicate' ? 1 : 0;
            $app->db()->pdo()->prepare('UPDATE website_pages SET is_homepage=? WHERE id=? AND website_id=20')
                ->execute([$flag,$fixture->source->contactPageId]);
        }
        if ($service === 1 && !empty($input['changeUpload'])) { file_put_contents($fixture->source->root.'/uploads/service-1/sample.png', 'changed-upload-bytes', FILE_APPEND); }
        if(isset($input['active'])){$app->db()->pdo()->exec('UPDATE users SET is_active=' . ($input['active']?1:0));}
        if (($input['removeSyntheticContactDraft'] ?? false) === true && $service === 10) {
            $remove=$app->db()->pdo()->prepare('DELETE FROM website_pages WHERE website_id=20 AND id=?');
            $remove->execute([$fixture->source->contactPageId]);
        }
        $response=$router->dispatch(new Request($input['method']??'GET',$input['path']??'/services/10/builder/releases',$input['query']??[], $input['form']??[], '', []),$app);
        $delivery = $publication->selectedDelivery(1, $service);
        $selected = $delivery['artifact'] ?? null;
        if ($selected !== null) {
            foreach ($selected['files'] as $file => $bytes) {
                if (!mb_check_encoding($bytes, 'UTF-8')) { $selected['files'][$file] = ['base64' => base64_encode($bytes)]; }
            }
        }
        echo json_encode(['status'=>$status->getValue($response),'body'=>$body->getValue($response),'location'=>$headers->getValue($response)['Location']??null,
            'csp'=>$headers->getValue($response)['Content-Security-Policy']??null,
            'selected'=>$selected,'redirects'=>$delivery === null ? null : (object) $delivery['redirects'],
            'revision'=>(int)$publication->context(1,$service)['redirect_state']['revision'],
            'pages'=>$app->builder()->websiteForCustomerService(1,$service)['website']['pages'],
            'audits'=>(int)$app->db()->pdo()->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()],JSON_THROW_ON_ERROR) . "\n";flush();
    }
} finally { $fixture->cleanup(); }
