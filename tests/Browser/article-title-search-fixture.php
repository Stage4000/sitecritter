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
            'title' => $n === 1 ? '100%_! <saved title>' : 'Tip ' . $n,
            'slug' => 'tip-' . $n,
            'body' => 'Synthetic draft body',
            'summary' => $n === 3 ? 'Pollinator planting checklist' : '',
            'category' => 'Tips & Tools',
        ], 0, 1);
    }
    $blog->saveDraft(1, 10, null, [
        'title' => 'Another topic', 'slug' => 'another-topic', 'category' => 'News', 'summary' => 'Pollinator planting checklist',
    ], 0, 1);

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
    if (!preg_match('~^/services/([1-9][0-9]*)/articles(?:/([1-9][0-9]*)(/preview)?)?$~D', $path, $parts)) {
        exit(2);
    }
    $controller = new App\Controllers\BlogController($app);
    $params = ['id' => $parts[1]];
    if (isset($parts[2])) {
        $params['articleId'] = $parts[2];
    }
    $request = new App\Http\Request('GET', $path, $query, [], '', [], [], $params);
    $response = isset($parts[2]) ? (isset($parts[3]) ? $controller->preview($request) : $controller->edit($request)) : $controller->index($request);
    ob_start();
    $response->send();
    $html = (string) ob_get_clean();
    echo json_encode(['status' => http_response_code(), 'html' => $html], JSON_THROW_ON_ERROR);
} finally {
    $fixture->cleanup();
}
