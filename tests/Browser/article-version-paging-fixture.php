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
    $article = $blog->saveDraft(1,10,null,['title'=>'Saved version 1','body'=>'Body 1'],0,1);
    $db = $real->db()->pdo();
    $content = $blog->workspace(1,10,$article)['article']['content'];
    // Seed immutable synthetic history in one transaction; PHP unit coverage
    // separately creates all 103 revisions through the real save service.
    $insert = $db->prepare('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(?,?,?,NOW())');
    $db->beginTransaction();
    for ($n = 2; $n <= 53; $n++) {
        $content['title'] = 'Saved version '.$n;$content['body'] = 'Body '.$n;$content['slug'] = 'saved-version-'.$n;
        $insert->execute([$article,$n,json_encode($content,JSON_THROW_ON_ERROR)]);
    }
    $db->exec('UPDATE website_articles SET revision=53 WHERE id='.(int)$article);
    $db->commit();
    $db->exec("INSERT INTO services(id,customer_id,plan_id,name,service_type,status,billing_status) VALUES(11,1,1,'Other site','website_hosting','active','paid');
        INSERT INTO websites(id,service_id,name,theme_json,builder_enrolled,publish_status) VALUES(21,11,'Other site','{}',1,'draft')");
    $blog->saveDraft(1,11,null,['title'=>'Other website secret'],0,1);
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
    if (!preg_match('~^/services/([1-9][0-9]*)/articles/([1-9][0-9]*)(?:/versions/([1-9][0-9]*))?$~D', $path, $parts)) {
        exit(2);
    }
    $controller = new App\Controllers\BlogController($app);
    $params = ['id' => $parts[1]];
    if (isset($parts[2])) {
        $params['articleId'] = $parts[2];
    }
    $request = new App\Http\Request('GET', $path, $query, [], '', [], [], $params);
    if (isset($parts[3])) {
        $params['version'] = $parts[3];
        $request = new App\Http\Request('GET', $path, $query, [], '', [], [], $params);
    }
    $response = isset($parts[3]) ? $controller->version($request) : $controller->edit($request);
    test_assert_same($changes, $db->query('SELECT total_changes()')->fetchColumn());
    ob_start();
    $response->send();
    $html = (string) ob_get_clean();
    echo json_encode(['status' => http_response_code(), 'html' => $html], JSON_THROW_ON_ERROR);
} finally {
    $fixture->cleanup();
}
