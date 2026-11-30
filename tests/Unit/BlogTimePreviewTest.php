<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/Support/BlogFixture.php';

return [
    'Article time checks are read-only and plan saves bind the exact reviewed time and draft' => static function (): void {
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

            $_SESSION['_csrf_token'] = 'synthetic-plan';
            $write = static fn (array $body) => new App\Http\Request(
                'POST', '/synthetic', [], $body, '', [], [], ['id' => '10', 'articleId' => (string) $id]
            );
            $save = ['_csrf' => 'synthetic-plan', 'action' => 'save', 'article_revision' => '1', 'plan_version' => '0',
                'local_time' => '2026-12-01T17:00', 'timezone' => 'Asia/Kathmandu', 'checked_utc' => '2026-12-01T11:15:00Z'];
            foreach ([['_csrf' => 'wrong'], ['checked_utc' => '2026-12-01T17:00:00Z'],
                ['local_time' => '2025-12-01T17:00', 'checked_utc' => '2025-12-01T11:15:00Z'],
                ['local_time' => '2026-11-01T01:30', 'timezone' => 'America/New_York', 'checked_utc' => '2026-11-01T05:30:00Z']] as $invalid) {
                $controller->savePublicationPlan($write($invalid + $save));
                test_assert_same(422, $app->captured[2]);
                test_assert_same($before, $pdo->query('SELECT total_changes()')->fetchColumn());
            }
            $controller->savePublicationPlan($write($save));
            test_assert_same(['redirect', '/services/10/articles/time-preview?article=' . $id, 303], $app->captured);
            $controller->timePreview($request(['article' => (string) $id]));
            test_assert_same(['articleRevision' => 1, 'version' => 1, 'localTime' => '2026-12-01T17:00',
                'timezone' => 'Asia/Kathmandu', 'utc' => '2026-12-01T11:15:00Z', 'cancelled' => false], $app->captured[1]['publicationPlan']);
            test_assert_same(false, $app->captured[1]['planElapsed']);
            $readOnly = $pdo->query('SELECT total_changes()')->fetchColumn();
            $controller->savePublicationPlan($write($save));
            test_assert_same(409, $app->captured[2]);
            test_assert_same(null, $app->captured[1]['timeResult']);
            test_assert_same($readOnly, $pdo->query('SELECT total_changes()')->fetchColumn());
            $real->blog()->saveDraft(1, 10, $id, ['title' => 'New saved revision'], 1, 1);
            $later = new App\Controllers\BlogController($app, new DateTimeImmutable('2027-01-01T00:00:00Z'));
            $later->timePreview($request(['article' => (string) $id]));
            test_assert_same(true, $app->captured[1]['planElapsed']);
            test_assert_same(2, $app->captured[1]['article']['revision']);
            test_assert_same(1, $app->captured[1]['publicationPlan']['articleRevision']);
            $controller->savePublicationPlan($write(['plan_version' => '1'] + $save));
            test_assert_same(409, $app->captured[2]);
            $controller->savePublicationPlan($write(['action' => 'cancel', 'plan_version' => '1'] + $save));
            test_assert_same(303, $app->captured[2]);
            $controller->timePreview($request(['article' => (string) $id]));
            test_assert_same(true, $app->captured[1]['publicationPlan']['cancelled']);
            test_assert_same(2, $app->captured[1]['publicationPlan']['version']);
            test_assert_same('2026-12-01T11:15:00Z', $app->captured[1]['publicationPlan']['utc']);
            $controller->savePublicationPlan($write(['article_revision' => '2', 'plan_version' => '2',
                'local_time' => '2026-12-02T17:00', 'checked_utc' => '2026-12-02T11:15:00Z'] + $save));
            test_assert_same(303, $app->captured[2]);
            $controller->timePreview($request(['article' => (string) $id]));
            test_assert_same(3, $app->captured[1]['publicationPlan']['version']);
            test_assert_same(2, $app->captured[1]['publicationPlan']['articleRevision']);
            test_assert_same('2026-12-02T11:15:00Z', $app->captured[1]['publicationPlan']['utc']);
            test_assert_same(false, $app->captured[1]['publicationPlan']['cancelled']);
            test_assert_same('draft', $pdo->query('SELECT publish_status FROM websites WHERE id=20')->fetchColumn());
            $firstPlanAudit = json_decode($pdo->query("SELECT context_json FROM audit_logs WHERE action='blog.publication_plan_saved' ORDER BY id LIMIT 1")->fetchColumn(), true);
            test_assert_same(['article_revision' => 1, 'plan_version' => 1, 'local_time' => '2026-12-01T17:00',
                'timezone' => 'Asia/Kathmandu', 'planned_at_utc' => '2026-12-01T11:15:00Z'], $firstPlanAudit);

            $auth->fresh=['id'=>1,'customer_id'=>1,'roles'=>['customer']];
            $pdo->exec('UPDATE users SET is_active=0 WHERE id=1');
            $readOnly = $pdo->query('SELECT total_changes()')->fetchColumn();
            $controller->savePublicationPlan($write(['action' => 'cancel', 'plan_version' => '3'] + $save));
            test_assert_same(422, $app->captured[2]);
            test_assert_same($readOnly, $pdo->query('SELECT total_changes()')->fetchColumn());
            $pdo->exec('UPDATE users SET is_active=1 WHERE id=1');

            $auth->fresh=['id'=>2,'customer_id'=>2,'roles'=>['customer']];
            $controller->timePreview($request(['article'=>(string)$id]));
            test_assert_same(404,$app->captured[2]);
            $controller->savePublicationPlan($write(['action' => 'cancel', 'plan_version' => '3'] + $save));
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
        test_assert_true(str_contains($routes, "post('/services/{id}/articles/{articleId}/publication-plan'"));
    },
    'Time planning controls identify the saved and current versions and never say the article is scheduled' => static function (): void {
        $_SESSION['_csrf_token'] = 'synthetic-plan';
        $service = ['id' => 10]; $website = ['name' => 'Synthetic site'];
        $article = ['id' => 3, 'revision' => 5, 'content' => ['title' => '<script>Private</script>']];
        $canEdit = true; $workspaceSection = 'articles'; $workspaceArticleIndex = false;
        $localTime = '2028-08-01T18:00'; $timezone = 'UTC'; $timezones = ['UTC']; $notice = '';
        $publicationPlan = ['articleRevision' => 4, 'version' => 2, 'localTime' => '2026-06-01T10:00',
            'timezone' => 'UTC', 'utc' => '2026-06-01T10:00:00Z', 'cancelled' => false];
        $planElapsed = true; $planActionsAllowed = true;
        $timeResult = ['status' => 'unique', 'relativeToNow' => 'future', 'instants' => [['utc' => '2028-08-01T18:00:00Z']]];
        ob_start();
        try { require dirname(__DIR__, 2) . '/views/customer/article-time-preview.php'; $html = (string) ob_get_contents(); }
        finally { ob_end_clean(); }
        foreach (['article version 4', 'Review saved article version 5', 'The planned time has passed',
            'A newer article version is saved', 'Cancel saved plan', 'Replace planned time', 'does not schedule or publish',
            '/articles/3/publication-plan', 'name="checked_utc" value="2028-08-01T18:00:00Z"'] as $text) {
            test_assert_true(str_contains($html, $text), $text);
        }
        test_assert_true(!str_contains($html, '<script>Private</script>'));
    },
];
