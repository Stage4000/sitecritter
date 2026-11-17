<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** Selects verified Blog generations only for a trusted reserved root and checked Builder site. */
final class BlogCheckedPublication
{
    private const MAX_BYTES = 6291456;
    private const MAX_ENVELOPE = 16777216;
    private const MAX_HTML = 524288;
    private const MAX_FILES = 1 + 3 * BlogReleaseRenderer::MAX_ARTICLES;

    public function __construct(private readonly Application $app) {}

    public function available(int $customer, int $service): bool
    {
        if (!BuilderService::usesCheckedReleases($this->app, $service)) {
            return false;
        }
        try {
            $this->binding($customer, $service);
            return true;
        } catch (RuntimeException|\DomainException|\JsonException) {
            return false;
        }
    }

    /** @return array<mixed> */
    public function ownerReview(int $customer, int $service, int $actor, int $article, int $revision, ?string $target): array
    {
        return $this->write($customer, $service, $actor, function (array $binding, array $head) use ($article, $revision, $target): array {
            $history = $this->query('SELECT id,created_at FROM website_blog_checked_releases
                WHERE website_id=:site ORDER BY created_at DESC,id DESC LIMIT 12', ['site' => $binding['websiteId']])->fetchAll(PDO::FETCH_ASSOC);
            $review = ['generation' => $head['generation'], 'current' => $head['release'], 'currentState' => null, 'currentLayout' => null,
                'history' => $history, 'candidate' => null, 'blocked' => null];
            if ($head['release'] !== null) {
                try {
                    $current = $this->load($binding, $head['release']);
                    $this->requireBuilderGeneration($binding, $current);
                    $review['currentLayout'] = $current['snapshot']['publication']['layout'] ?? null;
                    $review['currentState'] = 'verified';
                } catch (BlogConflict) {
                    $review['currentState'] = 'builder-changed';
                } catch (RuntimeException|\DomainException|\JsonException) {
                    $review['currentState'] = 'unverified';
                }
            }
            try {
                if ($target === null) {
                    $release = $this->candidate($binding, $head['release'], $article, $revision);
                } else {
                    if ($target === $head['release']) {
                        throw new BlogConflict('This release is already selected.');
                    }
                    $release = $this->load($binding, $target);
                    $this->requireBuilderGeneration($binding, $release);
                }
                $manifest = json_decode($release['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
                $selected = $release['snapshot']['selected'];
                $theme = $manifest['appearance']['theme'] ?? [];
                $review['candidate'] = ['id' => $release['id'], 'origin' => $manifest['origin'],
                    'layout' => $manifest['appearance']['layout'] ?? null,
                    'topics' => $manifest['topics'] ?? [],
                    'websiteAppearance' => ($theme['source'] ?? null) === 'builder' ? [
                        'name' => $release['snapshot']['website']['name'], 'accent' => $theme['accent'], 'footer_text' => $theme['footer_text'],
                    ] : null,
                    'article' => ['title' => $selected['content']['title'], 'revision' => $selected['revision'],
                        'summary' => $selected['content']['summary'], 'body' => $selected['content']['body']],
                    'articles' => array_map(static fn (array $entry): array => [
                        'title' => $entry['content']['title'], 'revision' => $entry['revision'],
                        'path' => '/blog/' . $entry['content']['slug'] . '/', 'photo' => $entry['media']['path'] ?? null,
                    ], [$selected, ...$release['snapshot']['published']])];
            } catch (BlogConflict|\DomainException $error) {
                $review['blocked'] = $error->getMessage();
            } catch (RuntimeException|\JsonException) {
                $review['blocked'] = 'This release could not be verified. Check the saved draft and its photo, or choose a different previous release.';
            }
            return $review;
        });
    }

    /** @return array{id:string,generation:int} */
    public function prepare(int $customer, int $service, int $actor, int $article, int $revision): array
    {
        return $this->write($customer, $service, $actor, function (array $binding, array $head) use ($article, $revision): array {
            $release = $this->candidate($binding, $head['release'], $article, $revision);
            return ['id' => $release['id'], 'generation' => $head['generation']];
        });
    }

    public function select(int $customer, int $service, int $actor, int $article, int $revision, int $generation, string $expected): string
    {
        return $this->write($customer, $service, $actor, function (array $binding, array $head) use ($actor, $article, $revision, $generation, $expected): string {
            $this->requireGeneration($head['generation'], $generation);
            $release = $this->candidate($binding, $head['release'], $article, $revision);
            if (!hash_equals($release['id'], $expected)) {
                throw new BlogConflict('The prepared Blog release changed. Check its current contents before selecting it.');
            }
            $known = $this->row('SELECT id FROM website_blog_checked_releases WHERE website_id=:site AND id=:id',
                ['site' => $binding['websiteId'], 'id' => $release['id']]);
            if ($known === null) {
                $payload = json_encode(['manifest' => $release['manifestJson'], 'snapshot' => $release['snapshot'],
                    'files' => array_map('base64_encode', $release['files'])], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                if (strlen($payload) > self::MAX_ENVELOPE) {
                    throw new RuntimeException('The checked Blog release exceeds its storage limit.');
                }
                $this->execute('INSERT INTO website_blog_checked_releases (website_id,id,payload_json,actor_user_id,created_at)
                    VALUES (:site,:id,:payload,:actor,NOW())', ['site' => $binding['websiteId'], 'id' => $release['id'], 'payload' => $payload, 'actor' => $actor]);
            } else {
                $this->load($binding, $release['id']);
            }
            $this->setHead($binding['websiteId'], $release['id'], $generation);
            $this->app->audit()->log($actor, 'blog.checked_release_selected', 'website', $binding['websiteId'],
                ['release_id' => $release['id'], 'article_id' => $article, 'article_revision' => $revision]);
            return $release['id'];
        });
    }

    public function rollback(int $customer, int $service, int $actor, int $generation, string $target): void
    {
        $this->write($customer, $service, $actor, function (array $binding, array $head) use ($actor, $generation, $target): void {
            $this->requireGeneration($head['generation'], $generation);
            $release = $this->load($binding, $target);
            $this->requireBuilderGeneration($binding, $release);
            $this->setHead($binding['websiteId'], $target, $generation);
            $this->app->audit()->log($actor, 'blog.checked_release_rolled_back', 'website', $binding['websiteId'], ['release_id' => $target]);
        });
    }

    /** Consume with trusted service/customer identity from admission. This method does not admit a request.
     * @return array{id:string,manifestJson:string,files:array<string,string>}|null
     */
    public function selectedDelivery(int $customer, int $service): ?array
    {
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) {
            throw new RuntimeException('A verified Blog delivery read could not begin.');
        }
        try {
            $binding = $this->binding($customer, $service);
            $head = $this->head($binding['websiteId']);
            $delivery = null;
            if ($head['release'] !== null) {
                $release = $this->load($binding, $head['release']);
                $this->requireBuilderGeneration($binding, $release);
                $delivery = ['id' => $release['id'], 'manifestJson' => $release['manifestJson'], 'files' => $release['files']];
            }
            if (!$pdo->commit()) {
                throw new RuntimeException('A verified Blog delivery read could not finish.');
            }
            return $delivery;
        } finally {
            $this->rollBackReadIfActive($pdo);
        }
    }

    private function rollBackReadIfActive(PDO $pdo): void
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    /** @template T
     * @param callable(array{websiteId:int,serviceId:int,customerId:int,name:string,origin:string,builderReleaseId:string,builderAppearance:array{name:string,accent:string,footer_text:string}|null},array{release:?string,generation:int}): T $operation
     * @return T
     */
    private function write(int $customer, int $service, int $actor, callable $operation): mixed
    {
        return BlogTransaction::run($this->app->db()->pdo(), $actor, $customer, function () use ($customer, $service, $operation): mixed {
            $binding = $this->binding($customer, $service, true);
            return $operation($binding, $this->head($binding['websiteId'], true));
        }, withLayout: true, withRelease: true);
    }

    /** @return array{websiteId:int,serviceId:int,customerId:int,name:string,origin:string,builderReleaseId:string,builderAppearance:array{name:string,accent:string,footer_text:string}|null} */
    private function binding(int $customer, int $service, bool $write = false): array
    {
        $site = $this->row('SELECT w.id,w.name FROM websites w JOIN services s ON s.id=w.service_id
            WHERE s.id=:service AND s.customer_id=:customer' . ($write ? $this->lock() : ''), ['service' => $service, 'customer' => $customer]);
        if ($site === null) {
            throw new \DomainException('This Blog website is unavailable.');
        }
        $website = (int) $site['id'];
        if ($write) {
            // Checked Builder also locks website then page rows before deciding a release.
            $this->query('SELECT id FROM website_pages WHERE website_id=:site ORDER BY id' . $this->lock(), ['site' => $website])->closeCursor();
            $this->query('SELECT id FROM domains WHERE service_id=:service AND is_primary=1' . $this->lock(), ['service' => $service])->closeCursor();
        }
        $paths = $this->app->managedContentPaths();
        $paths->requireReservedRoot($service, '/blog');
        $review = $paths->reviewProposedSubtree($website, $service, $customer, '/blog');
        if ($review === null || $review['collision'] !== null || $review['uncheckablePageId'] !== null) {
            throw new \DomainException('Stored Builder addresses conflict with the Blog reservation.');
        }
        $delivery = (new BuilderRedirectPublication($this->app))->selectedDelivery($customer, $service);
        if ($delivery === null) {
            throw new \DomainException('This Blog requires a verified selected Builder release.');
        }
        $builder = $delivery['artifact'];
        $manifest = json_decode($builder['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_string($manifest['site']['origin'] ?? null) || !isset($builder['files']['index.html'])
            || !in_array('/', array_column($manifest['pages'], 'path'), true)) {
            throw new RuntimeException('The checked Builder home and origin could not be verified.');
        }
        foreach (array_keys($builder['files']) as $file) {
            if ($file === 'blog' || str_starts_with($file, 'blog/')) {
                throw new RuntimeException('A Builder artifact occupies the reserved Blog path.');
            }
        }
        $appearance = BuilderReleaseAssets::approvedAppearance($manifest);
        return ['websiteId' => $website, 'serviceId' => $service, 'customerId' => $customer,
            'name' => $appearance['name'] ?? (string) $site['name'], 'origin' => $manifest['site']['origin'],
            'builderReleaseId' => $builder['id'], 'builderAppearance' => $appearance];
    }

    /**
     * @param array<mixed> $binding
     * @return array<mixed>
     */
    private function candidate(array $binding, ?string $previous, int $article, int $revision): array
    {
        $source = $this->row('SELECT r.content_json FROM website_articles a JOIN website_article_revisions r
            ON r.article_id=a.id AND r.revision=a.revision WHERE a.website_id=:site AND a.id=:id AND r.revision=:revision' . $this->lock(),
            ['site' => $binding['websiteId'], 'id' => $article, 'revision' => $revision]);
        if ($source === null) {
            throw new BlogConflict('Choose the current saved article revision on this website.');
        }
        $content = json_decode((string) $source['content_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($content)) {
            throw new RuntimeException('The saved Blog article could not be read.');
        }
        $selected = ['id' => $article, 'revision' => $revision, 'website_id' => $binding['websiteId'], 'content' => $content, 'media' => null];
        $media = [];
        if (($content['asset_id'] ?? null) !== null) {
            if (!is_int($content['asset_id'])) {
                throw new RuntimeException('The article photo identity is invalid.');
            }
            $image = (new BlogReleaseMedia($this->app))->snapshot($content['asset_id'], $binding['websiteId'], $binding['serviceId'], $this->lock());
            $selected['media'] = $image['binding'];
            $media[ltrim($image['binding']['path'], '/')] = $image['bytes'];
        }
        $published = [];
        if ($previous !== null) {
            $old = $this->load($binding, $previous);
            foreach ([$old['snapshot']['selected'], ...$old['snapshot']['published']] as $record) {
                if ($record['id'] !== $article) {
                    $published[$record['id']] = $record;
                    if ($record['media'] !== null) {
                        $file = ltrim($record['media']['path'], '/');
                        $media[$file] = $old['files'][$file];
                    }
                }
            }
        }
        ksort($published, SORT_NUMERIC);
        $appearance = $binding['builderAppearance'];
        $theme = $appearance === null ? ['accent' => '#124a83', 'footer_text' => ''] : [
            'source' => 'builder', 'accent' => $appearance['accent'], 'footer_text' => $appearance['footer_text'],
        ];
        return $this->assemble($binding, ['website' => ['id' => $binding['websiteId'], 'service_id' => $binding['serviceId'], 'name' => $binding['name']],
            'publication' => [
                'layout' => $this->app->blog()->savedLayoutForRelease($binding['customerId'], $binding['serviceId']),
                'theme' => $theme,
                'navigation' => [['path' => '/', 'label' => 'Home']],
            ],
            'selected' => $selected, 'published' => array_values($published)], $media);
    }

    /**
     * @param array<mixed> $binding
     * @param array<mixed> $snapshot
     * @param array<string,string> $media
     * @return array<mixed>
     */
    private function assemble(array $binding, array $snapshot, array $media): array
    {
        $artifact = (new BlogReleaseRenderer())->render($snapshot, [
            'customerId' => $binding['customerId'], 'origin' => $binding['origin'], 'builderReleaseId' => $binding['builderReleaseId'],
        ]);
        $requiredMedia = [];
        foreach ([$snapshot['selected'], ...$snapshot['published']] as $article) {
            if ($article['media'] === null) {
                continue;
            }
            $path = ltrim($article['media']['path'], '/');
            $bytes = $media[$path] ?? null;
            if ($bytes === null || !hash_equals($article['media']['sha256'], hash('sha256', $bytes))
                || !BlogReleaseMedia::validImage($bytes, pathinfo($path, PATHINFO_EXTENSION))) {
                throw new RuntimeException('The immutable Blog image bytes could not be verified.');
            }
            $requiredMedia[$path] = $bytes;
        }
        $files = $artifact['files'] + $requiredMedia;
        ksort($files, SORT_STRING);
        if (array_sum(array_map('strlen', $files)) > self::MAX_BYTES) {
            throw new RuntimeException('The checked Blog release exceeds the six-megabyte limit.');
        }
        $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        $manifest['snapshot_sha256'] = self::snapshotHash($snapshot);
        $manifest['files'] = array_map(static fn (string $bytes): array => ['sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)], $files);
        $json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        return ['id' => hash('sha256', $json), 'manifestJson' => $json, 'files' => $files, 'snapshot' => $snapshot,
            'builderReleaseId' => $binding['builderReleaseId']];
    }

    /**
     * @param array<mixed> $binding
     * @return array<mixed>
     */
    private function load(array $binding, string $id): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $id)) {
            throw new RuntimeException('The Blog release identity is invalid.');
        }
        $row = $this->row('SELECT payload_json FROM website_blog_checked_releases WHERE website_id=:site AND id=:id
            AND LENGTH(payload_json)<=:limit', ['site' => $binding['websiteId'], 'id' => $id, 'limit' => self::MAX_ENVELOPE]);
        if ($row === null) {
            throw new RuntimeException('The checked Blog release is unavailable.');
        }
        $data = json_decode((string) $row['payload_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_string($data['manifest'] ?? null) || !hash_equals($id, hash('sha256', $data['manifest']))
            || !is_array($data['snapshot'] ?? null) || !is_array($data['files'] ?? null) || count($data['files']) > self::MAX_FILES) {
            throw new RuntimeException('The checked Blog release envelope is invalid.');
        }
        $manifest = json_decode($data['manifest'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest)
            || !in_array($manifest['format'] ?? null, [BlogReleaseRenderer::CHECKED_FORMAT, BlogReleaseRenderer::TOPIC_ARCHIVE_FORMAT], true)
            || ($manifest['website_id'] ?? null) !== $binding['websiteId'] || ($manifest['service_id'] ?? null) !== $binding['serviceId']
            || ($manifest['customer_id'] ?? null) !== $binding['customerId'] || ($manifest['origin'] ?? null) !== $binding['origin']
            || !is_string($manifest['builder_release_id'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $manifest['builder_release_id'])
            || !is_string($manifest['snapshot_sha256'] ?? null)
            || !hash_equals($manifest['snapshot_sha256'], self::snapshotHash($data['snapshot']))) {
            throw new RuntimeException('The checked Blog release no longer belongs to this site and origin.');
        }
        $paths = $this->approvedPaths($manifest, $data['snapshot']);
        $files = $this->approvedFiles($paths, $manifest['files'] ?? null, $data['files']);
        // The approved manifest authorizes these exact bytes. Current templates are used only to build a new candidate.
        return ['id' => $id, 'manifestJson' => $data['manifest'], 'files' => $files, 'snapshot' => $data['snapshot'],
            'builderReleaseId' => $manifest['builder_release_id']];
    }

    /**
     * @param array<mixed> $manifest
     * @param array<mixed> $snapshot
     * @return array<string,?string> File path to the bound media digest, or null for HTML.
     */
    private function approvedPaths(array $manifest, array $snapshot): array
    {
        $selected = $snapshot['selected'] ?? null;
        $published = $snapshot['published'] ?? null;
        $website = $snapshot['website'] ?? null;
        $appearance = $snapshot['publication'] ?? null;
        if (!is_array($website) || ($website['id'] ?? null) !== $manifest['website_id']
            || ($website['service_id'] ?? null) !== $manifest['service_id'] || !is_string($website['name'] ?? null)
            || !is_array($selected) || !is_array($published) || !array_is_list($published)
            || count($published) >= BlogReleaseRenderer::MAX_ARTICLES
            || !is_array($appearance) || $appearance !== ($manifest['appearance'] ?? null)
            || ($selected['id'] ?? null) !== ($manifest['selected_article_id'] ?? null)
            || ($selected['revision'] ?? null) !== ($manifest['selected_revision'] ?? null)) {
            throw new RuntimeException('The approved Blog snapshot metadata does not match its manifest.');
        }
        $layout = BlogReleaseRenderer::approvedLayout($appearance);
        $paths = ['blog/index.html' => null];
        $articles = [];
        $snapshots = [$selected, ...$published];
        foreach ($snapshots as $article) {
            if (!is_array($article) || !is_int($article['id'] ?? null) || $article['id'] < 1
                || isset($articles[$article['id']]) || !is_int($article['revision'] ?? null) || $article['revision'] < 1
                || ($article['website_id'] ?? null) !== $manifest['website_id'] || !is_array($article['content'] ?? null)
                || !array_key_exists('media', $article)) {
                throw new RuntimeException('An approved Blog article binding is invalid.');
            }
            $slug = $article['content']['slug'] ?? null;
            if (!is_string($slug) || strlen($slug) > 150 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)
                || in_array($slug, ['index', 'manifest', 'media'], true) || array_key_exists('blog/' . $slug . '/index.html', $paths)) {
                throw new RuntimeException('An approved Blog article path is invalid.');
            }
            $paths['blog/' . $slug . '/index.html'] = null;
            $asset = $article['content']['asset_id'] ?? null;
            $media = $article['media'];
            $digest = null;
            if ($asset !== null || $media !== null) {
                if (!is_int($asset) || $asset < 1 || !is_array($media) || ($media['asset_id'] ?? null) !== $asset
                    || ($media['website_id'] ?? null) !== $manifest['website_id'] || ($media['service_id'] ?? null) !== $manifest['service_id']
                    || !is_string($media['path'] ?? null) || !preg_match('~^/blog/media/([a-f0-9]{64})\.(?:png|jpg|gif|webp)$~D', $media['path'], $match)
                    || ($media['sha256'] ?? null) !== $match[1]) {
                    throw new RuntimeException('An approved Blog media binding is invalid.');
                }
                $digest = $match[1];
                $paths[substr($media['path'], 1)] = $digest;
            }
            $articles[$article['id']] = ['article_id' => $article['id'], 'revision' => $article['revision'], 'media_sha256' => $digest];
        }
        ksort($articles, SORT_NUMERIC);
        if (array_values($articles) !== ($manifest['articles'] ?? null)) {
            throw new RuntimeException('The approved Blog article inventory does not match its manifest.');
        }
        if ($manifest['format'] === BlogReleaseRenderer::TOPIC_ARCHIVE_FORMAT) {
            if ($layout === null) {
                throw new RuntimeException('The approved Blog layout is missing.');
            }
            $topics = $layout['showDetails'] ? (new BlogReleaseRenderer())->topicInventory($snapshots) : [];
            if ($topics !== ($manifest['topics'] ?? null)) {
                throw new RuntimeException('The approved Blog topic inventory does not match its manifest.');
            }
            foreach (array_keys($topics) as $path) {
                $paths[ltrim($path, '/') . 'index.html'] = null;
            }
        } elseif (array_key_exists('topics', $manifest)) {
            throw new RuntimeException('The earlier Blog release format does not include topic archives.');
        }
        return $paths;
    }

    /**
     * @param array<string,?string> $paths
     * @param array<mixed> $encoded
     * @return array<string,string>
     */
    private function approvedFiles(array $paths, mixed $inventory, array $encoded): array
    {
        if (!is_array($inventory) || count($paths) !== count($inventory) || count($paths) !== count($encoded)) {
            throw new RuntimeException('The approved Blog file inventory is invalid.');
        }
        $files = [];
        $total = 0;
        foreach ($inventory as $path => $metadata) {
            if (!is_string($path) || !array_key_exists($path, $paths) || !is_array($metadata)
                || count($metadata) !== 2 || !is_int($metadata['size'] ?? null) || !is_string($metadata['sha256'] ?? null)
                || !is_string($encoded[$path] ?? null)) {
                throw new RuntimeException('An approved Blog file path or metadata entry is invalid.');
            }
            $bytes = base64_decode($encoded[$path], true);
            if ($bytes === false || $bytes === '' || strlen($bytes) !== $metadata['size'] || !hash_equals(hash('sha256', $bytes), $metadata['sha256'])) {
                throw new RuntimeException('An approved Blog file does not match its pinned digest.');
            }
            $digest = $paths[$path];
            if ($digest === null ? (strlen($bytes) > self::MAX_HTML || preg_match('//u', $bytes) !== 1)
                : (!hash_equals($digest, $metadata['sha256']) || !BlogReleaseMedia::validImage($bytes, pathinfo($path, PATHINFO_EXTENSION)))) {
                throw new RuntimeException('An approved Blog file is outside its format or size limits.');
            }
            $total += strlen($bytes);
            if ($total > self::MAX_BYTES) {
                throw new RuntimeException('The approved Blog release exceeds the six-megabyte limit.');
            }
            $files[$path] = $bytes;
        }
        return $files;
    }

    /** @param array<mixed> $snapshot */
    private static function snapshotHash(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array<mixed> $binding
     * @param array<mixed> $release
     */
    private function requireBuilderGeneration(array $binding, array $release): void
    {
        if ($binding['builderReleaseId'] !== $release['builderReleaseId']) {
            throw new BlogConflict('The selected Builder release changed. Prepare and confirm the Blog release again.');
        }
    }

    /** @return array{release:?string,generation:int} */
    private function head(int $site, bool $lock = false): array
    {
        $row = $this->row('SELECT release_id,generation FROM website_blog_release_heads WHERE website_id=:site' . ($lock ? $this->lock() : ''), ['site' => $site]);
        return ['release' => $row === null ? null : (string) $row['release_id'], 'generation' => (int) ($row['generation'] ?? 0)];
    }

    private function requireGeneration(int $current, int $expected): void
    {
        if ($expected !== $current || $expected >= PHP_INT_MAX - 1) {
            throw new BlogConflict('The selected Blog release changed. Review the current generation before continuing.');
        }
    }

    private function setHead(int $site, string $id, int $expected): void
    {
        $values = ['site' => $site, 'id' => $id, 'generation' => $expected + 1];
        if ($expected === 0) {
            $this->execute('INSERT INTO website_blog_release_heads (website_id,release_id,generation) VALUES (:site,:id,:generation)', $values);
        } else {
            $this->execute('UPDATE website_blog_release_heads SET release_id=:id,generation=:generation WHERE website_id=:site', $values);
        }
    }

    private function lock(): string
    {
        return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    /**
     * @param array<string, int|string> $params
     * @return array<mixed>|null
     */
    private function row(string $sql, array $params): ?array
    {
        $row = $this->query($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** @param array<string, int|string> $params */
    private function query(string $sql, array $params): \PDOStatement
    {
        $statement = $this->app->db()->pdo()->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement;
    }

    /** @param array<string, int|string> $params */
    private function execute(string $sql, array $params): void
    {
        $this->query($sql, $params)->closeCursor();
    }
}
