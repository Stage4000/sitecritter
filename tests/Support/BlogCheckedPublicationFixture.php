<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Services\BlogCheckedPublication;
use App\Services\AuthService;
use App\Services\BuilderRedirectPublication;
use App\Services\ManagedPathRegistry;
use PDO;

require_once __DIR__ . '/BlogFixture.php';

final class BlogCheckedPublicationFixture
{
    public const HOST = 'site.customer-1.invalid';
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=';

    public readonly BuilderSocialLinksFixture $source;
    public Application $app;
    public PDO $pdo;
    public BuilderRedirectPublication $builder;
    public BlogCheckedPublication $blog;
    public readonly string $image;
    public int $actor = 1;

    public function __construct(bool $enrolled = true, bool $managedUploads = false)
    {
        [$this->source, $base, $oldPdo] = \blog_fixture();
        try {
            $config = $base->config();
            $config['name'] = 'SiteCritter';
            $config['paths']['views'] = dirname(__DIR__, 2) . '/views';
            if ($managedUploads) {
                $shared = $this->source->root . '/shared/uploads';
                $managed = $this->source->root . '/releases/managed/public/uploads';
                mkdir($shared, 0700, true);
                mkdir(dirname($managed), 0700, true);
                symlink($shared, $managed);
                $config['paths']['uploads'] = $managed;
            }
            $config['builder']['release_bindings'][10] = ['website_id' => 20, 'customer_id' => 1, 'origin' => 'https://' . self::HOST];
            $registry = $enrolled ? new class implements ManagedPathRegistry {
                public function rootsForService(int $serviceId, int $customerId): array
                {
                    return $serviceId === 10 && $customerId === 1 ? ['/blog'] : [];
                }
            } : null;
            $this->app = new class($config, $registry, $this) extends Application {
                public function __construct(array $config, ?ManagedPathRegistry $registry, private readonly BlogCheckedPublicationFixture $fixture)
                {
                    parent::__construct($config, managedPathRegistry: $registry);
                }

                public function auth(): AuthService
                {
                    return new class($this, $this->fixture->actor) extends AuthService {
                        public function __construct(private readonly Application $app, private readonly int $actor) {}

                        public function user(): ?array
                        {
                            $pdo = $this->app->db()->pdo();
                            $query = $pdo->prepare('SELECT id,customer_id,name FROM users WHERE id=? AND is_active=1');
                            $query->execute([$this->actor]);
                            $user = $query->fetch(PDO::FETCH_ASSOC);
                            if ($user === false) { return null; }
                            $roles = $pdo->prepare('SELECT r.name FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=?');
                            $roles->execute([$this->actor]);
                            return $user + ['roles' => $roles->fetchAll(PDO::FETCH_COLUMN)];
                        }

                        public function refreshUser(): ?array { return $this->user(); }
                        public function refreshRealUser(): ?array { return $this->user(); }
                    };
                }
            };
            $this->pdo = $this->app->db()->pdo();
            if ($this->pdo instanceof \Pdo\Sqlite) {
                $this->pdo->createFunction('NOW', static fn (): string => '2026-11-17 00:00:00');
            } else {
                $this->pdo->sqliteCreateFunction('NOW', static fn (): string => '2026-11-17 00:00:00');
            }
            $this->pdo->exec("ALTER TABLE domains ADD COLUMN customer_id INTEGER;
                ALTER TABLE domains ADD COLUMN status TEXT; ALTER TABLE domains ADD COLUMN is_primary INTEGER;
                INSERT INTO domains VALUES(1,10,'" . self::HOST . "',1,'dns_ready',1);");
            foreach (['048_builder_redirect_releases.sql', '050_blog_checked_releases.sql', '051_blog_scheduled_releases.sql'] as $name) {
                $sql = file_get_contents(dirname(__DIR__, 2) . '/migrations/' . $name);
                $this->pdo->exec(str_replace([' ENGINE=InnoDB', 'KEY idx_blog_schedules_due (status, planned_at_utc, article_id),'], '', $sql));
            }
            $this->builder = new BuilderRedirectPublication($this->app);
            $this->blog = new BlogCheckedPublication($this->app);
            $this->app->builder()->saveDraft(1, 10, $this->source->homePageId,
                ['title' => 'Home', 'slug' => '/', 'is_homepage' => 1, 'hero_heading' => 'Public Builder home', 'hero_body' => 'Original Builder contents.'], 1);
            $this->app->builder()->saveDraft(1, 10, $this->source->contactPageId,
                ['title' => 'Contact', 'slug' => '/contact', 'hero_heading' => 'Public contact', 'hero_body' => 'Original contact contents.'], 1);
            $this->builder->save(1, 10, 1, 0, '/old -> /contact', []);
            $this->publishBuilder();
            $uploads = (string) $this->app->config('paths.uploads');
            mkdir($uploads . '/service-10', 0700, true);
            $this->image = $uploads . '/service-10/photo.png';
            $this->pdo->exec("UPDATE website_assets SET public_path='/uploads/service-10/photo.png' WHERE id=1");
            $this->setImage(base64_decode(self::PNG, true));
        } catch (\Throwable $error) {
            unset($base, $oldPdo);
            $this->close();
            throw $error;
        }
    }

    public function publishBuilder(): string
    {
        $review = $this->builder->review(1, 10);
        if ($review['candidate'] === null) {
            throw new \RuntimeException((string) $review['release_error']);
        }
        return $this->builder->publish(1, 10, 1, (int) $review['redirect_state']['revision'], $review['candidate']['id']);
    }

    public function setImage(string $bytes): void
    {
        file_put_contents($this->image, $bytes);
    }

    public function close(): void
    {
        unset($this->builder, $this->blog, $this->pdo, $this->app);
        gc_collect_cycles();
        $this->source->cleanup();
    }
}
