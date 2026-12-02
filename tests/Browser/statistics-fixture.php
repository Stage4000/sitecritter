<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Support/BuilderSocialLinksFixture.php';
require dirname(__DIR__).'/Support/StatisticsFixture.php';
$fixture=new Tests\Support\BuilderSocialLinksFixture();
try {
    $real=$fixture->application();
    $mode=$argv[2] ?? 'unavailable';
    $auth=new class extends App\Services\AuthService {
        public function __construct() {}
        public function refreshUser():?array {return ['id'=>1,'customer_id'=>1,'roles'=>['customer']];}
    };
    $app=new class($auth,$real->db(),$mode) extends App\Application {
        public function __construct(private App\Services\AuthService $fake,private App\Database\Database $database,private string $mode) {parent::__construct([]);}
        public function auth():App\Services\AuthService{return $this->fake;}
        public function db():App\Database\Database{return $this->database;}
        public function render(string $template,array $data=[],int $status=200):App\Http\Response {
            if ($template === 'customer/statistics' && in_array($this->mode,['ready','empty','partial','stale','tiny-change','zero-baseline'],true)) {
                $f=statistics_fixture(in_array($this->mode,['tiny-change','zero-baseline'],true) ? 'ready' : $this->mode);$data['period']=$f['period'];$data['report']=$f['report'];$data['syntheticPreview']=true;
                if ($this->mode === 'tiny-change') {
                    $data['report'] = array_replace($data['report'], ['visitors'=>10001,'previousVisitors'=>10000,'views'=>990,'previousViews'=>1000]);
                }
                if ($this->mode === 'zero-baseline') {
                    $data['report'] = array_replace($data['report'], ['visitors'=>2,'previousVisitors'=>0,'views'=>4,'previousViews'=>4]);
                }
            }
            $html=(new App\View\View(dirname(__DIR__,2).'/views',$this))->renderStandalone($template,['responseStatus'=>$status]+$data);
            $bootstrap = getenv('FORMS_BOOTSTRAP_CSS');
            if (!$bootstrap || !is_readable($bootstrap)) { throw new RuntimeException('Real Bootstrap fixture stylesheet is required.'); }
            $styles = file_get_contents($bootstrap) . "\n" . file_get_contents(dirname(__DIR__,2).'/public/assets/app.css');
            $html='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Statistics synthetic fixture</title><style>'.$styles.'</style></head><body><main id="sitecritter-app-main">'.$html.'</main></body></html>';
            echo json_encode(['html'=>$html,'status'=>$status],JSON_THROW_ON_ERROR);
            return new App\Http\Response('');
        }
    };
    if ($mode === 'error') { $real->db()->pdo()->exec('DROP TABLE websites'); }
    parse_str((string)parse_url($argv[1] ?? '',PHP_URL_QUERY),$query);
    $path=(string)parse_url($argv[1] ?? '/services/10/statistics',PHP_URL_PATH);
    $id=explode('/',$path)[2] ?? '';
    $request=new App\Http\Request('GET',$path,$query,[],'',[],[],['id'=>$id]);
    (new App\Controllers\StatisticsController($app))->index($request);
} finally { $fixture->cleanup(); }
