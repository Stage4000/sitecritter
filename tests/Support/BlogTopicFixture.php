<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Controllers\BlogController;
use App\Controllers\BlogTopicsController;
use App\Http\Request;
use App\Http\Response;
use App\Services\AuthService;
use App\Services\BlogPublicationTimePreview;
use DateTimeImmutable;
use PDO;

require_once __DIR__ . '/BlogFixture.php';

/** Disposable actual controllers, immutable drafts, plans and authority tables. */
final class BlogTopicFixture
{
    public readonly BuilderSocialLinksFixture $source;
    public Application $app;
    public PDO $pdo;
    public ?int $actor = 1;
    public DateTimeImmutable $clock;

    public function __construct()
    {
        [$this->source, $base, $pdo] = \blog_fixture();
        $this->clock = new DateTimeImmutable('2030-04-01T12:00:00Z');
        $this->pdo = $pdo;
        $sql = file_get_contents(dirname(__DIR__,2) . '/migrations/051_blog_scheduled_releases.sql');
        $pdo->exec(str_replace([' ENGINE=InnoDB', 'KEY idx_blog_schedules_due (status, planned_at_utc, article_id),'], '', $sql));
        $config = $base->config();
        $config['name'] = 'Synthetic topic organization';
        $config['paths']['views'] = dirname(__DIR__,2) . '/views';
        $this->app = new class($config, $base, $this) extends Application {
            public function __construct(array $config, private readonly Application $source, private readonly BlogTopicFixture $fixture)
            {
                parent::__construct($config);
            }
            public function db(): \App\Database\Database { return $this->source->db(); }
            public function auth(): AuthService
            {
                return new class($this->fixture) extends AuthService {
                    public function __construct(private readonly BlogTopicFixture $fixture) {}
                    public function user(): ?array { return $this->refreshUser(); }
                    public function refreshUser(): ?array
                    {
                        if ($this->fixture->actor === null) return null;
                        $pdo = $this->fixture->pdo;
                        $row = $pdo->prepare('SELECT id,customer_id,name FROM users WHERE id=? AND is_active=1');
                        $row->execute([$this->fixture->actor]);
                        $user = $row->fetch(PDO::FETCH_ASSOC);
                        if ($user === false) return null;
                        $roles = $pdo->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?');
                        $roles->execute([$this->fixture->actor]);
                        return $user + ['roles'=>$roles->fetchAll(PDO::FETCH_COLUMN)];
                    }
                };
            }
            public function resolve(string $class): object
            {
                return match ($class) {
                    BlogTopicsController::class => new BlogTopicsController($this),
                    BlogController::class => new BlogController($this, $this->fixture->clock),
                    default => parent::resolve($class),
                };
            }
        };
        $router = $this->app->router();
        $router->get('/services/{id}/articles/topics', [BlogTopicsController::class,'index']);
        $router->post('/services/{id}/articles/topics/review', [BlogTopicsController::class,'review']);
        $router->post('/services/{id}/articles/topics/confirm', [BlogTopicsController::class,'confirm']);
        $router->get('/services/{id}/articles/time-preview', [BlogController::class,'timePreview']);
        $router->post('/services/{id}/articles/{articleId}/publication-plan', [BlogController::class,'savePublicationPlan']);
        $router->get('/services/{id}/articles/new', [BlogController::class,'create']);
        $router->post('/services/{id}/articles/new', [BlogController::class,'saveNew']);
        $router->get('/services/{id}/articles/{articleId}/preview', [BlogController::class,'preview']);
        $router->get('/services/{id}/articles/{articleId}', [BlogController::class,'edit']);
        $router->post('/services/{id}/articles/{articleId}', [BlogController::class,'save']);
        $router->get('/services/{id}/articles', [BlogController::class,'index']);
        $_SESSION = ['_csrf_token'=>'synthetic-topic-csrf'];
        file_put_contents($this->source->root . '/published/synthetic-live.html', 'Unchanged public fixture bytes');
    }

    /** @param array<mixed> $extra */
    public function draft(string $title, string $topic = 'Workshop', array $extra = []): int
    {
        return $this->app->blog()->saveDraft(1,10,null,$extra + ['title'=>$title, 'body'=>'Saved text for '.$title, 'category'=>$topic],0,1);
    }

    public function planned(string $title, string $local, string $zone = 'UTC', string $topic = 'Workshop'): int
    {
        $article = $this->draft($title,$topic);
        $check = (new BlogPublicationTimePreview())->check($local,$zone,$this->clock);
        $this->app->blog()->savePublicationPlan(1,10,$article,1,0,
            ['localTime'=>$local, 'timezone'=>$zone, 'checkedUtc'=>$check['instants'][0]['utc']],1,$this->clock);
        return $article;
    }

    public function approval(int $article, string $status = 'scheduled'): array
    {
        $plan = $this->pdo->query('SELECT * FROM website_blog_publication_plans WHERE article_id=' . $article)->fetch(PDO::FETCH_ASSOC);
        $approval = str_pad((string)$article,32,'a');
        $this->pdo->prepare('INSERT INTO website_blog_scheduled_releases VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$article,$approval,20,10,1,1,$plan['article_revision'],$plan['plan_version'],0,str_repeat('b',64),$plan['planned_at_utc'],$status,null]);
        return $this->pdo->query('SELECT * FROM website_blog_scheduled_releases WHERE article_id=' . $article)->fetch(PDO::FETCH_ASSOC);
    }

    /** @param array<mixed> $form
     * @param array<mixed> $headers
     * @return array{status:int,headers:array<mixed>,body:string} */
    public function request(string $method, string $url, array $form = [], array $headers = []): array
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $_SERVER['REQUEST_URI'] = $url;
        $response = $this->app->router()->dispatch(new Request($method,$path,$query,$form,'',$headers),$this->app);
        return ['status'=>(new \ReflectionProperty(Response::class,'status'))->getValue($response),
            'headers'=>(new \ReflectionProperty(Response::class,'headers'))->getValue($response),
            'body'=>(new \ReflectionProperty(Response::class,'body'))->getValue($response)];
    }

    /**
     * @return array<mixed> */
    public function state(): array
    {
        $state = [];
        foreach (['website_articles','website_article_revisions','website_blog_publication_plans','website_blog_scheduled_releases','audit_logs'] as $table) {
            $state[$table] = $this->pdo->query('SELECT * FROM ' . $table)->fetchAll(PDO::FETCH_ASSOC);
        }
        $state['published_sha256'] = hash_file('sha256',$this->source->root . '/published/synthetic-live.html');
        return $state;
    }

    public function close(): void
    {
        unset($this->app,$this->pdo);
        gc_collect_cycles();
        $this->source->cleanup();
    }
}
