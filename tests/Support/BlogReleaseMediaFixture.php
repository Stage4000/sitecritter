<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application;
use App\Services\BlogReleaseMedia;
use PDO;

/** Only disposable owned assets and local files; no environment config or customer data. */
final class BlogReleaseMediaFixture
{
    public const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1kAAAAASUVORK5CYII=';

    public readonly string $root;
    public readonly string $uploads;
    public readonly string $configured;
    public readonly string $leaf;
    public readonly Application $app;
    public readonly PDO $pdo;

    public function __construct(bool $managed = false)
    {
        $this->root = sys_get_temp_dir() . '/sitecritter-blog-media-' . bin2hex(random_bytes(10));
        $this->uploads = $this->root . '/shared/uploads';
        mkdir($this->uploads . '/service-10', 0700, true);
        $this->configured = $managed ? $this->root . '/release/public/uploads' : $this->uploads;
        if ($managed) {
            mkdir(dirname($this->configured), 0700, true);
            symlink($this->uploads, $this->configured);
        }
        $this->leaf = $this->uploads . '/service-10/photo.png';
        file_put_contents($this->leaf, self::bytes());
        $this->app = new Application([
            'db' => ['dsn' => 'sqlite::memory:', 'user' => '', 'pass' => '',
                'options' => [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]],
            'paths' => ['uploads' => $this->configured],
        ]);
        $this->pdo = $this->app->db()->pdo();
        $this->pdo->exec("CREATE TABLE website_assets (id INTEGER PRIMARY KEY,website_id INTEGER,public_path TEXT);
            INSERT INTO website_assets VALUES (1,20,'/uploads/service-10/photo.png'),(2,21,'/uploads/service-10/photo.png')");
    }

    public static function bytes(): string
    {
        return base64_decode(self::PNG, true);
    }

    public function snapshot(int $asset = 1, int $website = 20, int $service = 10): array
    {
        return (new BlogReleaseMedia($this->app))->snapshot($asset, $website, $service, '');
    }

    public function path(string $path): void
    {
        $statement = $this->pdo->prepare('UPDATE website_assets SET public_path=? WHERE id=1');
        $statement->execute([$path]);
    }

    public function close(): void
    {
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root,
            \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) { rmdir($item->getPathname()); }
            else { unlink($item->getPathname()); }
        }
        rmdir($this->root);
    }
}
