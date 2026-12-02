<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/Support/BlogFixture.php';

[$fixture, $real] = blog_fixture();
try {
    $blog = $real->blog();
    for ($n = 1; $n <= 27; $n++) {
        $blog->saveDraft(1, 10, null, [
            'title' => 'Tip ' . $n,
            'slug' => 'tip-' . $n,
            'body' => 'Synthetic draft body',
            'category' => 'Tips & Tools',
        ], 0, 1);
    }
    $blog->saveDraft(1, 10, null, [
        'title' => 'Another topic', 'slug' => 'another-topic', 'category' => 'News',
    ], 0, 1);

    $pdo=$real->db()->pdo();
    $pdo->exec("INSERT INTO website_blog_publication_plans (article_id,article_revision,plan_version,local_time,timezone,planned_at_utc,cancelled) VALUES (27,1,1,'2099-01-02T12:30','UTC','2099-01-02 12:30:00',0),(26,1,1,'2099-01-03T12:30','UTC','2099-01-03 12:30:00',0),(25,1,2,'2099-01-04T12:30','UTC','2099-01-04 12:30:00',1)");
    $blog->saveDraft(1,10,26,['title'=>'Newer planned draft','category'=>'Tips & Tools'],1,1);

    $app = new class($blog) extends App\Application {
        public function __construct(private readonly App\Services\BlogService $fixtureBlog)
        {
            parent::__construct([]);
        }
        public function blog(): App\Services\BlogService
        {
            return $this->fixtureBlog;
        }
        public function auth(): App\Services\AuthService
        {
            return new class extends App\Services\AuthService {
                public function __construct() {}
                public function refreshUser(): ?array
                {
                    return ['id' => 1, 'customer_id' => 1, 'roles' => ['customer']];
                }
            };
        }
        public function render(string $template, array $data = [], int $status = 200): App\Http\Response
        {
            extract($data, EXTR_SKIP);
            ob_start();
            try {
                require dirname(__DIR__, 2) . '/views/' . $template . '.php';
                return new App\Http\Response((string) ob_get_contents(), $status);
            } finally {
                ob_end_clean();
            }
        }
    };

    $requestUrl = $argv[1] ?? '';
    $path = (string) parse_url($requestUrl, PHP_URL_PATH);
    parse_str((string) parse_url($requestUrl, PHP_URL_QUERY), $query);
    $timeRoute=preg_match('~^/services/([1-9][0-9]*)/articles/time-preview$~D',$path,$timeParts)===1;
    if ($timeRoute) { $parts=$timeParts; }
    elseif (!preg_match('~^/services/([1-9][0-9]*)/articles(?:/([1-9][0-9]*)/preview)?$~D', $path, $parts)) {
        exit(2);
    }
    $controller = new App\Controllers\BlogController($app);
    $params = ['id' => $parts[1]];
    if (isset($parts[2])) {
        $params['articleId'] = $parts[2];
    }
    $request = new App\Http\Request('GET', $path, $query, [], '', [], [], $params);
    $changes=(int)$pdo->query('SELECT total_changes()')->fetchColumn();
    $response = $timeRoute ? $controller->timePreview($request) : (isset($parts[2]) ? $controller->preview($request) : $controller->index($request));
    if ((int)$pdo->query('SELECT total_changes()')->fetchColumn()!==$changes) { throw new RuntimeException('Reading plan metadata changed stored data.'); }
    ob_start();
    $response->send();
    $html = (string) ob_get_clean();
    echo json_encode(['status' => http_response_code(), 'html' => $html], JSON_THROW_ON_ERROR);
} finally {
    $fixture->cleanup();
}
