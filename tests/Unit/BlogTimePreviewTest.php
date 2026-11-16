<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BlogFixture.php';

return [
    'Article time preview reads the owned workspace and retains recoverable input without any writes' => static function (): void {
        [$fixture, $real, $pdo] = blog_fixture();
        try {
            $auth = new class extends App\Services\AuthService {
                public ?array $fresh = ['id'=>1,'customer_id'=>1,'roles'=>['customer']];
                public function __construct() {}
                public function refreshUser(): ?array { return $this->fresh; }
            };
            $app = new class($auth, $real->blog()) extends App\Application {
                public array $captured = [];
                public function __construct(private readonly App\Services\AuthService $identity, private readonly App\Services\BlogService $blogService) { parent::__construct([]); }
                public function auth(): App\Services\AuthService { return $this->identity; }
                public function blog(): App\Services\BlogService { return $this->blogService; }
                public function render(string $template, array $data=[], int $status=200): App\Http\Response {
                    $this->captured = [$template,$data,$status]; return new App\Http\Response('', $status);
                }
                public function redirect(string $url, int $status=302): App\Http\Response {
                    $this->captured = ['redirect',$url,$status]; return new App\Http\Response('', $status);
                }
            };
            $id = $real->blog()->saveDraft(1,10,null,['title'=>'Saved synthetic draft'],0,1);
            $controller = new App\Controllers\BlogController($app, new DateTimeImmutable('2026-01-01T00:00:00Z'));
            $request = static fn(array $query, string $service='10') => new App\Http\Request('GET','/synthetic',$query,[],'',[],[],['id'=>$service]);
            $before = $pdo->query('SELECT total_changes()')->fetchColumn();
            foreach ([
                ['2099-12-01T17:00','UTC',200,'unique'],
                ['2026-03-08T02:30','America/New_York',200,'nonexistent'],
                ['2026-11-01T01:30','America/New_York',200,'ambiguous'],
                ['2026-02-30T12:00','UTC',422,null],
                ['2026-12-01T17:00','EST',422,null],
                ['2099-12-01T17:00','Asia/Kathmandu',200,'unique'],
            ] as [$time,$zone,$status,$state]) {
                $controller->timePreview($request(['article'=>(string)$id,'check'=>'1','local_time'=>$time,'timezone'=>$zone]));
                test_assert_same('customer/article-time-preview',$app->captured[0]);
                test_assert_same($status,$app->captured[2]);
                test_assert_same($time,$app->captured[1]['localTime']);
                test_assert_same($zone,$app->captured[1]['timezone']);
                test_assert_same($state,$app->captured[1]['timeResult']['status']??null);
                test_assert_same($id,$app->captured[1]['article']['id']);
            }
            $controller->timePreview($request(['article'=>(string)$id]));
            test_assert_same(null,$app->captured[1]['timeResult']);
            test_assert_same('',$app->captured[1]['localTime']);
            $controller->timePreview($request(['check'=>'1','local_time'=>['bad'],'timezone'=>['bad']]));
            test_assert_same(422,$app->captured[2]);
            test_assert_same(null,$app->captured[1]['article']);
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());

            $auth->fresh=['id'=>2,'customer_id'=>2,'roles'=>['customer']];
            $controller->timePreview($request(['article'=>(string)$id]));
            test_assert_same(404,$app->captured[2]);
            $auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['member']];
            $controller->timePreview($request([]));test_assert_same(404,$app->captured[2]);
            $auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['admin']];
            $controller->timePreview($request([]));test_assert_same('/admin',$app->captured[1]);
            $auth->fresh=null;
            $controller->timePreview($request([]));test_assert_same('/login',$app->captured[1]);
            $auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
            $controller->timePreview($request(['article'=>'999']));
            test_assert_same(404,$app->captured[2]);
            $pdo->exec('UPDATE services SET customer_id=2 WHERE id=10');
            $before=$pdo->query('SELECT total_changes()')->fetchColumn();
            $controller->timePreview($request([]));test_assert_same(404,$app->captured[2]);
            test_assert_same($before,$pdo->query('SELECT total_changes()')->fetchColumn());
        } finally { $fixture->cleanup(); }
    },
    'Time preview template escapes errors and keeps preview controls separate from saving' => static function (): void {
        $service=['id'=>10];$website=['name'=>'Synthetic <script>site</script>'];$article=['id'=>3];
        $canEdit=true;$workspaceSection='articles';$workspaceArticleIndex=false;
        $localTime='"><script>time</script>';$timezone='<script>zone</script>';
        $timezones=['UTC','Europe/London'];$timeResult=null;$notice='<script>error</script>';
        ob_start();
        try { require dirname(__DIR__,2).'/views/customer/article-time-preview.php'; $html=(string)ob_get_contents(); }
        finally { ob_end_clean(); }
        test_assert_true(!str_contains($html,'<script>'));
        test_assert_true(str_contains($html,'&lt;script&gt;zone&lt;/script&gt;'));
        test_assert_true(str_contains($html,'nothing is scheduled or published'));
        test_assert_true(str_contains($html,'method="get"'));
        test_assert_true(!str_contains($html,'method="post"') && !str_contains($html,'Save draft'));
        test_assert_true(str_contains($html,'/articles/time-preview?article=3'));
        $routes=file_get_contents(dirname(__DIR__,2).'/bootstrap/app.php');
        test_assert_true(strpos($routes,"articles/time-preview") < strpos($routes,"articles/{articleId}'"));
    },
];
