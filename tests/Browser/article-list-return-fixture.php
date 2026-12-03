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
            'summary' => $n === 2 ? 'Quick & useful <draft> overview' : '',
            'category' => 'Tips & Tools',
        ], 0, 1);
    }
    $blog->saveDraft(1, 10, null, [
        'title' => 'Another topic', 'slug' => 'another-topic', 'category' => 'News',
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

    $controller = new App\Controllers\BlogController($app);
    $render = static function (string $requestUrl) use ($controller): array {
        $path = (string) parse_url($requestUrl, PHP_URL_PATH);
        parse_str((string) parse_url($requestUrl, PHP_URL_QUERY), $query);
        if (!preg_match('~^/services/([1-9][0-9]*)/articles(?:/([1-9][0-9]*)/preview)?$~D', $path, $parts)) {
            throw new InvalidArgumentException('Unsupported article fixture URL.');
        }
        $params = ['id' => $parts[1]];
        if (isset($parts[2])) {
            $params['articleId'] = $parts[2];
        }
        $request = new App\Http\Request('GET', $path, $query, [], '', [], [], $params);
        $response = isset($parts[2]) ? $controller->preview($request) : $controller->index($request);
        // Each line represents a separate HTTP response; CLI headers cannot be reset after stdout.
        return [
            'status' => (new ReflectionProperty(App\Http\Response::class, 'status'))->getValue($response),
            'html' => (new ReflectionProperty(App\Http\Response::class, 'body'))->getValue($response),
        ];
    };

    if (($argv[1] ?? '') === '--stdio') {
        while (($line = fgets(STDIN)) !== false) {
            $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($input) || !is_string($input['url'] ?? null)) {
                throw new InvalidArgumentException('Article fixture requests need a URL.');
            }
            echo json_encode($render($input['url']), JSON_THROW_ON_ERROR) . PHP_EOL;
            flush();
        }
    } else {
        try {
            $result = $render($argv[1] ?? '');
        } catch (InvalidArgumentException) {
            exit(2);
        }
        echo json_encode($result, JSON_THROW_ON_ERROR);
    }
} finally {
    $fixture->cleanup();
}
