<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
$_SESSION=['_csrf_token'=>'synthetic-time-preview'];
$context=['service'=>['id'=>10],'website'=>['name'=>'Synthetic Blog'],'canEdit'=>true,
    'workspaceSection'=>'articles','article'=>['id'=>1,'content'=>['title'=>'Saved title']],
    'values'=>['title'=>'Saved title','body'=>'Saved message'],'revision'=>1,'notice'=>'',
    'unsaved'=>false,'assets'=>[],'revisions'=>[],'message'=>null];
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Time preview fixture</title></head><body>';
if (($argv[1]??'') === 'editor') {
    extract($context); require dirname(__DIR__,2).'/views/customer/article-editor.php';
} else {
    $query=json_decode($argv[2]??'{}',true,512,JSON_THROW_ON_ERROR);
    $auth=new class extends App\Services\AuthService {
        public function __construct() {}
        public function refreshUser(): ?array { return ['id'=>1,'customer_id'=>1,'roles'=>['customer']]; }
    };
    require_once dirname(__DIR__) . '/Support/BlogFixture.php';
    [$fixture,$real,$pdo]=blog_fixture();
    $real->blog()->saveDraft(1,10,null,['title'=>'Saved synthetic draft'],0,1);
    $blog=$real->blog();
    $app=new class($auth,$blog) extends App\Application {
        public function __construct(private readonly App\Services\AuthService $identity, private readonly App\Services\BlogService $blogService) {parent::__construct([]);}
        public function auth(): App\Services\AuthService {return $this->identity;}
        public function blog(): App\Services\BlogService {return $this->blogService;}
        public function render(string $template,array $data=[],int $status=200):App\Http\Response {
            extract($data);ob_start();require dirname(__DIR__,2).'/views/'.$template.'.php';
            $body=(string)ob_get_clean();echo $body;return new App\Http\Response('', $status);
        }
    };
    try { (new App\Controllers\BlogController($app,new DateTimeImmutable('2026-01-01T00:00:00Z')))->timePreview(
        new App\Http\Request('GET','/synthetic',$query,[],'',[],[],['id'=>'10'])
    ); } finally { $fixture->cleanup(); }
}
echo '</body></html>';
