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
    $id = $blog->saveDraft(1,10,null,['title'=>'Original saved title','body'=>'Original saved body','summary'=>'Old summary'],0,1);
    $blog->saveDraft(1,10,$id,['title'=>'Current saved title','body'=>"Current saved body\n\n第二段 <literal>",'summary'=>'Saved summary'],1,1);
    $db = $real->db()->pdo();
    $changes = $db->query('SELECT total_changes()')->fetchColumn();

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
    if (!preg_match('~^/services/([1-9][0-9]*)/articles/([1-9][0-9]*)(?:(/download)|/versions/([1-9][0-9]*)(/download)?)?$~D', $path, $parts)) exit(2);
    $controller = new App\Controllers\BlogController($app);
    $params = ['id'=>$parts[1], 'articleId'=>$parts[2]];
    if (!empty($parts[4])) $params['version'] = $parts[4];
    $request = new App\Http\Request('GET', $path, $query, [], '', [], [], $params);
    $response = !empty($parts[3]) || !empty($parts[5]) ? $controller->download($request)
        : (!empty($parts[4]) ? $controller->version($request) : $controller->edit($request));
    test_assert_same($changes,$db->query('SELECT total_changes()')->fetchColumn());
    $headers = (new ReflectionProperty(App\Http\Response::class,'headers'))->getValue($response);
    ob_start();
    $response->send();
    $html = (string) ob_get_clean();
    echo json_encode(['status' => http_response_code(), 'html' => $html, 'headers'=>$headers], JSON_THROW_ON_ERROR);
} finally {
    $fixture->cleanup();
}
