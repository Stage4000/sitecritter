<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
$_SESSION=['_csrf_token'=>'synthetic-time-preview'];
$context=['service'=>['id'=>10],'website'=>['name'=>'Synthetic Blog'],'canEdit'=>true,
    'workspaceSection'=>'articles','article'=>['id'=>1,'content'=>['title'=>'Saved title']],
    'values'=>['title'=>'Saved title','body'=>'Saved message'],'revision'=>1,'notice'=>'',
    'unsaved'=>false,'assets'=>[],'revisions'=>[],'message'=>null];
$head = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Time preview fixture</title></head><body>';
if (($argv[1]??'') === 'editor') {
    echo $head;
    extract($context); require dirname(__DIR__,2).'/views/customer/article-editor.php';
    echo '</body></html>';
    exit;
}

require_once dirname(__DIR__) . '/Support/BlogFixture.php';
[$fixture, $real, $pdo] = blog_fixture();
try {
    $real->blog()->saveDraft(1, 10, null, ['title' => 'Saved synthetic draft'], 0, 1);
    $auth=new class extends App\Services\AuthService {
        public function __construct() {}
        public function refreshUser(): ?array { return ['id'=>1,'customer_id'=>1,'roles'=>['customer']]; }
    };
    $app=new class($auth, $real->blog(), $head) extends App\Application {
        public function __construct(private readonly App\Services\AuthService $identity, private readonly App\Services\BlogService $blogService, private readonly string $head) {parent::__construct([]);}
        public function auth(): App\Services\AuthService {return $this->identity;}
        public function blog(): App\Services\BlogService {return $this->blogService;}
        public function render(string $template,array $data=[],int $status=200):App\Http\Response {
            extract($data, EXTR_SKIP);
            ob_start();
            try {
                require dirname(__DIR__,2).'/views/'.$template.'.php';
                return new App\Http\Response($this->head . ob_get_contents() . '</body></html>', $status);
            } finally {
                ob_end_clean();
            }
        }
    };
    $controller = new App\Controllers\BlogController($app, new DateTimeImmutable('2026-01-01T00:00:00Z'));
    if (($argv[1] ?? '') === 'plan-journey') {
        $router = $app->router();
        $router->get('/services/{id}/articles/time-preview', [$controller, 'timePreview']);
        $router->get('/services/{id}/articles/{articleId}/preview', [$controller, 'preview']);
        $router->post('/services/{id}/articles/{articleId}/publication-plan', [$controller, 'savePublicationPlan']);
        $body = new ReflectionProperty(App\Http\Response::class, 'body');
        $status = new ReflectionProperty(App\Http\Response::class, 'status');
        $headers = new ReflectionProperty(App\Http\Response::class, 'headers');
        while (($line = fgets(STDIN)) !== false) {
            $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $response = $router->dispatch(new App\Http\Request($input['method'], $input['path'], $input['query'], $input['form'], '', []), $app);
            echo json_encode(['body' => $body->getValue($response), 'status' => $status->getValue($response),
                'location' => $headers->getValue($response)['Location'] ?? null], JSON_THROW_ON_ERROR), "\n";
        }
    } else {
        $query = json_decode($argv[2] ?? '{}', true, 512, JSON_THROW_ON_ERROR);
        $controller->timePreview(new App\Http\Request('GET', '/synthetic', $query, [], '', [], [], ['id' => '10']))->send();
    }
} finally {
    unset($controller, $router, $app, $real, $pdo);
    gc_collect_cycles();
    $fixture->cleanup();
}
