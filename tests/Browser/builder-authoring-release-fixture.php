<?php
declare(strict_types=1);
use App\Application;
use App\Hosting\CheckedBuilderReleaseHttp;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BuilderRedirectPublication;
use Tests\Support\BuilderPublicationFixture;
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/BuilderSectionLibraryFixture.php';
$fixture=new BuilderPublicationFixture();
try {
    $root=$fixture->source->root;$shared=$root.'/shared/uploads';$managed=$root.'/releases/current/public/uploads';
    mkdir($shared.'/service-10',0700,true);mkdir(dirname($managed),0700,true);symlink($shared,$managed);
    $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAKAAAABkCAIAAACO1KzYAAABJUlEQVR4nO3RUUlFARQF0ZvEYEbwywxGMsErYBUzmEI2zFkwAQbW8/b+qXDP/ED/GuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4gOMBjgc4HuB4z8fr+3K/P1/tAO8NAAMGDBgw4IvNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBgw4KPNAQADBgwYMOCjzQEAAwYMGDDgo80BAAMGDBjwWeA/ewuZpkQRwmUAAAAASUVORK5CYII=',true);$photo=$shared.'/service-10/sample.png';file_put_contents($photo,$png);
    $config=$fixture->app->config();$config['paths']['uploads']=$managed;
    $config['forms_delivery'] = ['enabled' => false];
    $pdo=$fixture->app->db()->pdo();
    Tests\Support\BuilderSectionLibraryFixture::createSectionTables($pdo);
    $pdo->exec("ALTER TABLE website_assets ADD COLUMN original_name TEXT;ALTER TABLE website_assets ADD COLUMN size_bytes INTEGER;ALTER TABLE website_assets ADD COLUMN created_at TEXT;INSERT INTO website_assets(id,website_id,public_path,stored_name,alt_text) VALUES(1,20,'/uploads/service-10/sample.png','sample.png','Private library metadata');INSERT INTO users VALUES(2,'Other owner',2,1),(3,'Admin',1,1);INSERT INTO user_roles VALUES(2,1),(3,2);UPDATE website_assets SET original_name='Synthetic sample.png',size_bytes=350,created_at='2026-12-04 00:00:00' WHERE id=1");
    $auth=new class($pdo) extends AuthService {
        public ?int $actor=1;
        public function __construct(private PDO $pdo){}
        public function user():?array{return $this->refreshUser();}
        public function refreshUser():?array {
            if($this->actor===null)return null;$q=$this->pdo->prepare('SELECT * FROM users WHERE id=? AND is_active=1');$q->execute([$this->actor]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)return null;
            $q=$this->pdo->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?');$q->execute([$this->actor]);$row['roles']=$q->fetchAll(PDO::FETCH_COLUMN);return $row;
        }
        public function refreshRealUser():?array{return $this->refreshUser();}
        public function hasRole(string $role):bool{return in_array($role,$this->user()['roles']??[],true);}
    };
    $app=new class($config,$fixture->app,$auth) extends Application {
        public function __construct(array $config,private Application $source,private AuthService $identity){parent::__construct($config);}
        public string $destination = 'bound';
        public function config(?string $key = null, mixed $default = null): mixed
        {
            if ($key === 'builder.release_bindings' && $this->destination !== 'bound') {
                return $this->destination === 'missing' ? [] : [
                    10 => ['customer_id' => 2, 'website_id' => 20, 'origin' => 'https://other-owner.invalid'],
                ];
            }
            return parent::config($key, $default);
        }
        public function db():App\Database\Database{return $this->source->db();}
        public function auth():AuthService{return $this->identity;}
    };
    $router=$app->router();
    $router->get('/websites', [App\Controllers\CustomerController::class, 'websites']);
    if ($app->formDelivery()->platformEnabled()) throw new RuntimeException('Test delivery must stay off.');
    $pdo->exec('ALTER TABLE website_form_submissions ADD COLUMN submitted_name TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_email TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_phone TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN submitted_message TEXT;
        ALTER TABLE website_form_submissions ADD COLUMN created_at TEXT;');
    $router->post('/forms/submit/{websiteId}/{pageId}', [App\Controllers\PublicFormController::class, 'submit']);
    $router->get('/services/{id}/forms', [App\Controllers\SiteWorkspaceController::class, 'messages']);
    $router->get('/services/{id}/forms/email-settings', [App\Controllers\SiteWorkspaceController::class, 'emailSettings']);
    $router->get('/services/{id}/forms/{submissionId}', [App\Controllers\SiteWorkspaceController::class, 'message']);
    $router->get('/services/{id}/media/picker', [App\Controllers\MediaController::class, 'picker']);
    $router->get('/services/{id}/builder/sections', [App\Controllers\BuilderSectionsController::class, 'index']);
    $router->get('/services/{id}/builder/sections/capture', [App\Controllers\BuilderSectionsController::class, 'capture']);
    $router->get('/services/{id}/builder/sections/receipts/{operationKey}', [App\Controllers\BuilderSectionsController::class, 'receipt']);
    $router->post('/services/{id}/builder/sections/capture', [App\Controllers\BuilderSectionsController::class, 'capture']);
    $router->get('/services/{id}/builder/sections/{sectionId}', [App\Controllers\BuilderSectionsController::class, 'detail']);
    $router->get('/services/{id}/builder/sections/{sectionId}/preview', [App\Controllers\BuilderSectionsController::class, 'preview']);
    $router->post('/services/{id}/builder/sections/{sectionId}', [App\Controllers\BuilderSectionsController::class, 'detail']);
    $router->get('/services/{id}/builder/sections/examples/{layout}', [App\Controllers\BuilderSectionsController::class, 'example']);
    $router->post('/services/{id}/builder', [App\Controllers\BuilderController::class, 'reviewLinks']);
    $router->post('/services/{id}/builder/canvas', [App\Controllers\BuilderSectionsController::class, 'canvas']);
    $router->get('/services/{id}/builder/releases/preview', [App\Controllers\BuilderSectionsController::class, 'releasePreview']);
    $router->post('/services/{id}/builder/header', [App\Controllers\BuilderSectionsController::class, 'header']);
    $router->post('/services/{id}/builder/footer', [App\Controllers\BuilderSectionsController::class, 'footer']);
    $router->post('/services/{id}/builder/styles', [App\Controllers\BuilderSectionsController::class, 'styles']);
    $router->post('/services/{id}/builder', [App\Controllers\BuilderController::class, 'reviewLinks']);
    $router->post('/services/{id}/builder/settings', [App\Controllers\BuilderController::class, 'updateSettings']);
    $router->post('/services/{id}/builder/find', [App\Controllers\BuilderSectionsController::class, 'findText']);
    $router->post('/services/{id}/builder/pages/{pageId}/history', [App\Controllers\BuilderSectionsController::class, 'history']);
    $router->get('/services/{id}/builder/templates/{templateId}/add', [App\Controllers\BuilderStarterPagesController::class, 'choose']);
    $router->post('/services/{id}/builder/templates/{templateId}/add', [App\Controllers\BuilderStarterPagesController::class, 'choose']);
    $router->post('/services/{id}/builder/templates/apply', [App\Controllers\BuilderController::class, 'applyTemplate']);
    $router->get('/templates/{id}/preview', static fn (Request $request, Application $app) =>
        (new App\Controllers\TemplatePreviewController($app))->show($request));
    foreach([['GET','/services/{id}/media',App\Controllers\MediaController::class,'index'],['GET','/services/{id}/media/{assetId}/image',App\Controllers\MediaController::class,'image'],['GET','/services/{id}/builder',App\Controllers\BuilderController::class,'index'],['GET','/services/{id}/builder/content-export',App\Controllers\BuilderController::class,'downloadContent'],['GET','/services/{id}/builder/pages/create',App\Controllers\BuilderController::class,'createPage'],['POST','/services/{id}/builder/pages',App\Controllers\BuilderController::class,'storePage'],['POST','/services/{id}/builder/homepage',App\Controllers\BuilderHomepageController::class,'store'],['GET','/services/{id}/builder/pages/{pageId}',App\Controllers\BuilderController::class,'editPage'],['POST','/services/{id}/builder/pages/{pageId}',App\Controllers\BuilderController::class,'updatePage'],['GET','/services/{id}/builder/pages/{pageId}/preview',App\Controllers\BuilderController::class,'previewPage'],['GET','/services/{id}/builder/releases',App\Controllers\BuilderPublicationController::class,'show'],['POST','/services/{id}/builder/releases',App\Controllers\BuilderPublicationController::class,'update']] as [$method,$path,$controller,$action]){$router->{strtolower($method)}($path,[$controller,$action]);}
    $publication=new BuilderRedirectPublication($app);$delivery=new CheckedBuilderReleaseHttp($publication);
    $read=static function(Response $response):array {
        return ['status'=>(new ReflectionProperty(Response::class,'status'))->getValue($response),'headers'=>(new ReflectionProperty(Response::class,'headers'))->getValue($response),'body'=>(new ReflectionProperty(Response::class,'body'))->getValue($response)];
    };
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);$_SESSION['_csrf_token']='authoring-release-token';
        if(array_key_exists('actor',$input))$auth->actor=$input['actor'];
        if(isset($input['control'])){
            switch($input['control']){
                case 'installed_page_sets':
                    require_once dirname(__DIR__).'/Support/BuilderStarterSchema.php';
                    Tests\Support\BuilderStarterSchema::prepare($pdo);
                    App\Installer\BuilderStarterLibrary::install($app);
                    break;
                // Opt-in real catalog for expanded native Site-tools contrast checks.
                // Default publication/authoring fixtures retain their original empty catalog.
                case 'template_catalog':
                    $pdo->exec('DROP TABLE template_pages; DROP TABLE templates;
                        CREATE TABLE templates(id INTEGER PRIMARY KEY,name TEXT,category TEXT,description TEXT,theme_json TEXT,is_active INTEGER,created_at TEXT,updated_at TEXT);
                        CREATE TABLE template_pages(id INTEGER PRIMARY KEY,template_id INTEGER,title TEXT,slug TEXT,seo_title TEXT,seo_description TEXT,is_homepage INTEGER,sort_order INTEGER,content_json TEXT,created_at TEXT,updated_at TEXT);');
                    $app->templates()->seedDefaults();
                    break;
                case 'large_design':
                    // A boundary fixture for the form transport. Never part of the design catalog.
                    $more = $pdo->prepare("INSERT INTO template_pages(template_id,title,slug,seo_title,seo_description,is_homepage,sort_order,content_json)
                        SELECT p.template_id, ?, ?, ?, p.seo_description, 0, ?, p.content_json
                        FROM template_pages p JOIN templates t ON t.id=p.template_id
                        WHERE t.name='Restaurant and Cafe Launch' AND p.slug='/menu'");
                    for ($i = 4; $i <= 100; ++$i) {
                        $more->execute(["Evening $i", "/evening-$i", "Evening $i", $i]);
                    }
                    break;
                case 'saved_destinations':
                    for ($i = 1; $i <= 51; $i++) {
                        $app->builder()->createPage(1, 10, [
                            'title' => match ($i) {
                                1 => str_repeat('Longtitle', 23),
                                48, 49 => 'Café & 茶 <Terrace>',
                                default => "Workshop $i",
                            },
                            'slug' => "/p$i",
                        ], 1);
                    }
                    break;
                case 'empty_pages':$pdo->exec('DELETE FROM website_page_revisions;DELETE FROM website_pages');break;
                case 'missing_destination':$app->destination='missing';break;
                case 'foreign_destination':$app->destination='foreign';break;
                case 'restore_destination':$app->destination='bound';break;
                case 'pending_primary':$pdo->exec("UPDATE domains SET status='pending' WHERE service_id=10");break;
                case 'changed_primary':$pdo->exec("UPDATE domains SET status='ssl_active', domain_name='new-site.invalid' WHERE service_id=10");break;
                case 'restore_primary':$pdo->exec("UPDATE domains SET status='ssl_active', domain_name='site.customer-1.invalid' WHERE service_id=10");break;
                case 'remove_domain':$pdo->exec('DELETE FROM domains WHERE service_id=10');break;
                case 'restore_photo':file_put_contents($photo,$png);break;
                case 'delete_photo':if(is_file($photo))unlink($photo);break;
                case 'replace_photo':file_put_contents($photo,$png.'changed bounded image bytes');break;
                case 'hold':$pdo->exec('UPDATE services SET parent_hold_service_id=99 WHERE id=10');break;
                case 'unhold':$pdo->exec('UPDATE services SET parent_hold_service_id=NULL WHERE id=10');break;
                case 'revoke_role':$pdo->exec('DELETE FROM user_roles WHERE user_id=1');break;
                case 'restore_role':$pdo->exec('INSERT INTO user_roles VALUES(1,1)');break;
                default:throw new LogicException('Unknown isolated fixture control.');
            }
        }
        if(isset($input['public'])){
            $response=$delivery->respond(1,10,'site.customer-1.invalid',$input['method']??'GET',$input['path']??'/');
        } elseif (($input['path'] ?? null) === '/dashboard' && ($input['method'] ?? 'GET') === 'GET' && $auth->actor === 1) {
            $_SERVER['REQUEST_URI'] = '/dashboard';
            $service = $app->services()->forCustomer(1, 10);
            $service['dashboard_domains'] = array_column($service['domains'], 'domain_name');
            $service['onboarding'] = $app->onboarding()->serviceChecklist($service);
            $step = $app->onboarding()->dashboardSummary([$service]);
            if (isset($step['homepage_service_id'])) {
                $step['homepages'] = $app->templates()->homepageChoices();
            }
            $response = $app->render('customer/dashboard', [
                'services' => [$service], 'invoices' => [], 'subscriptions' => [], 'notifications' => [],
                'dashboard_onboarding' => $step,
            ]);
        }elseif(isset($input['photo'])){
            $response=is_file($photo)?new Response((string)file_get_contents($photo),200,['Content-Type'=>'image/png']):new Response('',404);
        }else{
            $path=$input['path']??'/services/10/builder/releases';$_SERVER['REQUEST_URI']=$path;
            $response=$router->dispatch(new Request($input['method']??'GET',$path,$input['query']??[],$input['form']??[],'',$input['headers']??[]),$app);
        }
        $result=$read($response);$result['bodyBase64']=base64_encode($result['body']);unset($result['body']);
        $context=$publication->context(1,10);$result['revision']=(int)$context['redirect_state']['revision'];$result['selectedId']=$context['redirect_state']['selected_release_id'];
        $result['audits']=(int)$pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();$result['releaseCount']=(int)$pdo->query('SELECT COUNT(*) FROM website_builder_releases')->fetchColumn();
        $result['pages']=$context['website']['pages'];$result['managedUploads']=is_link($managed)&&realpath($managed)===$shared;
        echo json_encode($result,JSON_THROW_ON_ERROR)."\n";flush();
    }
}finally{$fixture->cleanup();}
