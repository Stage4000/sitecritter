<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DateTimeImmutable;
use JsonException;
use PDO;
use RuntimeException;

/** A same-site backup of one published release and its exact public source revisions. */
/**
 * @psalm-type VerifiedReleaseSource = array{page_id:int,revision_id:int,slug:string,title:string,
 *     seo_title:?string,seo_description:?string,is_homepage:0|1,page_created_at:string,
 *     revision_number:int,content_json:string,revision_created_at:string,...}
 * @psalm-type VerifiedReleaseSnapshot = array{website_id:int,service_id:int,customer_id:int,origin:string,
 *     id:string,payload_json:string,draft_json:string,actor_user_id:int,created_at:string,source:list<VerifiedReleaseSource>,...}
 */
final class CheckedBuilderReleaseBackup
{
    public const SCOPE = 'checked_builder_release';
    private const VERSION = 2;
    private const MAX_PAYLOAD_BYTES = 18 * 1024 * 1024;
    private const MAX_SOURCE_BYTES = 6 * 1024 * 1024;

    public function __construct(private readonly Application $app) {}

    /**
     * Read the current site and primary address only. The worker must still
     * verify the archive, its original destination and the current selection.
     */
    public function canRequestRepair(int $serviceId): bool
    {
        try {
            (new BuilderRedirectPublication($this->app))->verifyBackupDestination($this->siteContext($serviceId));
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    /** @return array<mixed>|null */
    public function capture(int $serviceId): ?array
    {
        $bindings = $this->app->config('builder.release_bindings', []);
        if (!is_array($bindings) || !isset($bindings[$serviceId])) {
            return null;
        }

        $pdo = $this->app->db()->pdo();
        return BuilderSettingsTransaction::run($pdo, function () use ($pdo, $serviceId): ?array {
            $context = $this->siteContext($serviceId);
            $websiteId = (int) $context['website']['id'];
            $publication = new BuilderRedirectPublication($this->app);
            $origin = $publication->verifyBackupDestination($context);
            $lock = $this->rowLock($pdo);

            $selection = $pdo->prepare('SELECT selected_release_id FROM website_redirect_drafts WHERE website_id = :site' . $lock);
            $selection->execute(['site' => $websiteId]);
            /** @var mixed $id */
            $id = $selection->fetchColumn();
            if ($id === false || $id === null) {
                return null;
            }
            if (!is_string($id)) {
                throw new RuntimeException('The selected release identity could not be verified.');
            }

            $release = $pdo->prepare('SELECT id, payload_json, draft_json, actor_user_id, created_at
                FROM website_builder_releases WHERE website_id = :site AND id = :id' . $lock);
            $release->execute(['site' => $websiteId, 'id' => $id]);
            $saved = $release->fetch(PDO::FETCH_ASSOC);
            if ($saved === false || $context['website']['publish_status'] !== 'published') {
                throw new RuntimeException('The selected release and its source could not be captured.');
            }

            // Draft revisions and submitted messages are outside this snapshot.
            $query = $pdo->prepare('SELECT p.id AS page_id, p.title, p.seo_title, p.seo_description,
                    p.created_at AS page_created_at, r.id AS revision_id, r.revision_number, r.content_json,
                    r.created_at AS revision_created_at
                FROM website_pages p JOIN website_page_revisions r ON r.id = p.published_revision_id AND r.page_id = p.id
                WHERE p.website_id = :site AND p.is_published = 1 ORDER BY p.id' . $lock);
            $query->execute(['site' => $websiteId]);
            $source = $query->fetchAll(PDO::FETCH_ASSOC);
            $artifact = $this->artifact($saved['id'], $saved['payload_json']);
            $inventory = $this->releaseInventory($artifact, $origin);
            $pages = $inventory['pages'];
            $sources = [];
            foreach ($source as $row) {
                $pageId = (int) $row['page_id'];
                $slug = $pages[$pageId]['path'] ?? '';
                $sources[] = [
                    'page_id' => $pageId,
                    'revision_id' => (int) $row['revision_id'],
                    'slug' => $slug,
                    'title' => $row['title'],
                    'seo_title' => $row['seo_title'],
                    'seo_description' => $row['seo_description'],
                    'is_homepage' => (int) ($slug === '/'),
                    'page_created_at' => $row['page_created_at'],
                    'revision_number' => (int) $row['revision_number'],
                    'content_json' => $row['content_json'],
                    'revision_created_at' => $row['revision_created_at'],
                ];
            }

            $entry = [
                'website_id' => $websiteId,
                'service_id' => $serviceId,
                'customer_id' => (int) $context['service']['customer_id'],
                'origin' => $origin,
                'id' => $saved['id'],
                'payload_json' => $saved['payload_json'],
                'draft_json' => $saved['draft_json'],
                'actor_user_id' => (int) $saved['actor_user_id'],
                'created_at' => $saved['created_at'],
                'source' => $sources,
            ];
            $publication->verifyBackupDestination($context, $artifact);
            $verified = array_replace($entry, $this->verifyEntry($serviceId, $entry, $pages, $inventory['redirects']));

            // The legacy reader ignores version numbers. Leave its website field absent.
            return ['version' => self::VERSION, 'scope' => self::SCOPE, 'checked_release' => $verified];
        }, releaseCapture: true);
    }

    /**
     * The worker must authenticate the snapshot bytes against the stored backup checksum before calling.
     * Live binding and managed paths are read again inside the caller's repair transaction.
     *
     * @param array<mixed> $snapshot
     * @return VerifiedReleaseSnapshot
     */
    public function validate(int $serviceId, array $snapshot): array
    {
        $entry = $snapshot['checked_release'] ?? null;
        if (($snapshot['version'] ?? null) !== self::VERSION || ($snapshot['scope'] ?? null) !== self::SCOPE
            || array_key_exists('website', $snapshot) || !is_array($entry) || ($entry['service_id'] ?? null) !== $serviceId) {
            throw new RuntimeException('The checked release backup format or service identity is invalid.');
        }

        if (!is_string($entry['id'] ?? null) || !is_string($entry['payload_json'] ?? null)) {
            throw new RuntimeException('The checked release backup artifact is invalid.');
        }
        $id = $entry['id'];
        $payload = $entry['payload_json'];
        $artifact = $this->artifact($id, $payload);
        $context = $this->siteContext($serviceId);
        $origin = (new BuilderRedirectPublication($this->app))->verifyBackupDestination($context, $artifact);
        if (($entry['website_id'] ?? null) !== (int) $context['website']['id']
            || ($entry['customer_id'] ?? null) !== (int) $context['service']['customer_id']
            || ($entry['origin'] ?? null) !== $origin) {
            throw new RuntimeException('The checked release backup belongs to a different website or origin.');
        }
        $inventory = $this->releaseInventory($artifact, $origin);
        $verified = $this->verifyEntry($serviceId, $entry, $inventory['pages'], $inventory['redirects']);
        // Normalize only the known identity keys after comparing them with the live
        // owned destination; keep the original validated artifact and source bytes.
        return array_replace($entry, [
            'id' => $id,
            'payload_json' => $payload,
            'website_id' => (int) $context['website']['id'],
            'service_id' => $serviceId,
            'customer_id' => (int) $context['service']['customer_id'],
            'origin' => $origin,
            'actor_user_id' => $verified['actor_user_id'],
            'created_at' => $verified['created_at'],
            'draft_json' => $verified['draft_json'],
            'source' => $verified['source'],
        ]);
    }

    /** @return array{service:array<mixed>,website:array<mixed>} */
    private function siteContext(int $serviceId): array
    {
        $pdo = $this->app->db()->pdo();
        $query = $pdo->prepare('SELECT s.id, s.customer_id, s.status, s.billing_status, s.parent_hold_service_id,
                s.service_type, pl.builder_enabled, w.id AS website_id, w.builder_enrolled, w.publish_status
            FROM services s JOIN plans pl ON pl.id = s.plan_id JOIN websites w ON w.service_id = s.id
            WHERE s.id = :service' . $this->rowLock($pdo));
        $query->execute(['service' => $serviceId]);
        $service = $query->fetch(PDO::FETCH_ASSOC);
        if ($service === false) {
            throw new RuntimeException('The website for this checked release backup is unavailable.');
        }
        $website = ['id' => $service['website_id'], 'builder_enrolled' => $service['builder_enrolled'],
            'publish_status' => $service['publish_status']];
        $service['website'] = $website;
        if (!BuilderEnrollmentPolicy::allows($service)) {
            throw new RuntimeException('Builder enrollment for this checked release backup could not be verified.');
        }
        return ['service' => $service, 'website' => $website];
    }

    private function rowLock(PDO $pdo): string
    {
        return $pdo->inTransaction() && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    }

    /** @return array{id:string,manifestJson:string,files:array<string,string>} */
    private function artifact(mixed $id, mixed $payload): array
    {
        if (!is_string($id) || !is_string($payload) || strlen($payload) > self::MAX_PAYLOAD_BYTES) {
            throw new RuntimeException('The checked release backup artifact is invalid.');
        }
        return BuilderRedirectPublication::decodeReleasePayload($id, $payload);
    }

    /**
     * @param array{id:string,manifestJson:string,files:array<string,string>} $artifact
     * @return array{pages:array<int,array{path:string,revision_id:int}>,redirects:list<mixed>}
     */
    private function releaseInventory(array $artifact, string $origin): array
    {
        /** @var mixed $manifest */
        $manifest = json_decode($artifact['manifestJson'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || !is_array($manifest['pages'] ?? null) || !array_is_list($manifest['pages'])
            || !is_array($manifest['redirects'] ?? null) || !array_is_list($manifest['redirects'])) {
            throw new RuntimeException('The checked release backup has invalid page or redirect metadata.');
        }
        $pages = [];
        $revisions = [];
        $documents = [];
        foreach ($manifest['pages'] as $page) {
            if (!is_array($page) || !is_string($page['path'] ?? null)
                || !is_int($page['page_id'] ?? null) || $page['page_id'] < 1
                || !is_int($page['revision_id'] ?? null) || $page['revision_id'] < 1) {
                throw new RuntimeException('The checked release backup has invalid page or revision bindings.');
            }
            $path = $page['path'];
            $pageId = $page['page_id'];
            $revisionId = $page['revision_id'];
            $directory = $path === '/' ? '/' : $path . '/';
            $document = ltrim($directory, '/') . 'index.html';
            if (isset($pages[$pageId]) || isset($revisions[$revisionId])
                || ($page['canonical'] ?? null) !== $origin . $directory || !isset($artifact['files'][$document])) {
                throw new RuntimeException('The checked release backup has invalid page or revision bindings.');
            }
            $pages[$pageId] = ['path' => $path, 'revision_id' => $revisionId];
            $revisions[$revisionId] = true;
            $documents[$document] = true;
        }
        if (!isset($documents['index.html'], $artifact['files']['sitemap.xml'])) {
            throw new RuntimeException('The checked release backup is missing its homepage or sitemap.');
        }
        foreach (array_keys($artifact['files']) as $path) {
            if (str_ends_with($path, 'index.html') && !isset($documents[$path])) {
                throw new RuntimeException('The checked release backup contains an unbound page file.');
            }
        }
        return ['pages'=>$pages, 'redirects'=>$manifest['redirects']];
    }

    /**
     * @param array<mixed> $entry
     * @param array<int,array{path:string,revision_id:int}> $pages
     * @param list<mixed> $manifestRedirects
     * @return array{actor_user_id:int,created_at:string,draft_json:string,source:list<VerifiedReleaseSource>}
     */
    private function verifyEntry(int $serviceId, array $entry, array $pages, array $manifestRedirects): array
    {
        $actor = $entry['actor_user_id'] ?? null;
        $source = $entry['source'] ?? null;
        $created = $entry['created_at'] ?? null;
        if (!is_int($actor) || $actor < 1 || !is_string($created) || !$this->isTimestamp($created)
            || !is_array($source) || !array_is_list($source) || count($source) !== count($pages)) {
            throw new RuntimeException('The checked release backup metadata or source inventory is invalid.');
        }
        $draft = $this->verifyDraft($serviceId, $entry, $pages, $manifestRedirects);

        $total = 0;
        $verified = [];
        foreach ($source as $row) {
            if (!is_array($row) || !is_int($row['page_id'] ?? null) || !isset($pages[$row['page_id']])) {
                throw new RuntimeException('The checked release backup has an unbound source page.');
            }
            $page = $pages[$row['page_id']];
            unset($pages[$row['page_id']]);
            $safe = $this->verifySource($row['page_id'], $row, $page);
            $verified[] = $safe;
            $total += strlen($safe['content_json']);
            if ($total > self::MAX_SOURCE_BYTES) {
                throw new RuntimeException('The checked release backup source exceeds its size bound.');
            }
        }
        return ['actor_user_id'=>$actor, 'created_at'=>$created, 'draft_json'=>$draft, 'source'=>$verified];
    }

    /** @param array<mixed> $row
     * @param array{path:string,revision_id:int} $page
     * @return VerifiedReleaseSource
     */
    private function verifySource(int $pageId, array $row, array $page): array
    {
        $title = $row['title'] ?? null;
        $revision = $row['revision_number'] ?? null;
        $content = $row['content_json'] ?? null;
        $pageCreated = $row['page_created_at'] ?? null;
        $revisionCreated = $row['revision_created_at'] ?? null;
        if (($row['revision_id'] ?? null) !== $page['revision_id'] || ($row['slug'] ?? null) !== $page['path']
            || ($row['is_homepage'] ?? null) !== (int) ($page['path'] === '/')
            || !is_string($title) || trim($title) === '' || !mb_check_encoding($title, 'UTF-8') || mb_strlen($title) > 255
            || !array_key_exists('seo_title', $row) || !$this->nullableText($row['seo_title'], 255)
            || !array_key_exists('seo_description', $row) || !$this->nullableText($row['seo_description'], 65535)
            || !is_string($pageCreated) || !$this->isTimestamp($pageCreated)
            || !is_string($revisionCreated) || !$this->isTimestamp($revisionCreated)
            || !is_int($revision) || $revision < 1 || $revision > 4294967295
            || !is_string($content) || strlen($content) > self::MAX_SOURCE_BYTES) {
            throw new RuntimeException('The checked release backup source revision metadata is invalid.');
        }
        $schema = BuilderPageAccess::publicSchema($content);
        if (!is_array($schema['sections'] ?? null) || !array_is_list($schema['sections'])) {
            throw new RuntimeException('The checked release backup has an invalid public source revision.');
        }
        return array_replace($row, [
            'page_id'=>$pageId, 'revision_id'=>$page['revision_id'], 'slug'=>$page['path'], 'title'=>$title,
            'seo_title'=>is_string($row['seo_title']) ? $row['seo_title'] : null,
            'seo_description'=>is_string($row['seo_description']) ? $row['seo_description'] : null,
            'is_homepage'=>$page['path']==='/' ? 1 : 0, 'page_created_at'=>$pageCreated,
            'revision_number'=>$revision, 'content_json'=>$content, 'revision_created_at'=>$revisionCreated,
        ]);
    }

    /**
     * @param array<mixed> $entry
     * @param array<int,array{path:string,revision_id:int}> $pages
     * @param list<mixed> $manifestRedirects
     */
    private function verifyDraft(int $serviceId, array $entry, array $pages, array $manifestRedirects): string
    {
        $raw = $entry['draft_json'] ?? null;
        if (!is_string($raw) || strlen($raw) > 64 * 1024) {
            throw new RuntimeException('The checked release backup redirect draft is invalid.');
        }
        try {
            /** @var mixed $draft */
            $draft = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('The checked release backup redirect draft is invalid.', 0, $error);
        }
        if (!is_array($draft)) {
            throw new RuntimeException('The checked release backup redirect draft is invalid.');
        }
        $rules = $draft['rules'] ?? null;
        $omitted = $draft['omitted'] ?? null;
        if (!is_string($rules) || strlen($rules) > 8192 || !is_array($omitted) || !array_is_list($omitted) || count($omitted) > 100) {
            throw new RuntimeException('The checked release backup redirect draft is invalid.');
        }
        $seen = [];
        foreach ($omitted as $pageId) {
            if (!is_int($pageId) || $pageId < 1 || isset($pages[$pageId]) || isset($seen[$pageId])) {
                throw new RuntimeException('The checked release backup has invalid omitted page metadata.');
            }
            $seen[$pageId] = true;
        }

        $eligible = array_fill_keys(array_column($pages, 'path'), true);
        $occupied = $eligible;
        foreach (array_keys($eligible) as $path) {
            while (($separator = strrpos($path, '/')) !== false && $separator > 0) {
                $path = substr($path, 0, $separator);
                $occupied[$path] = true;
            }
        }
        [$redirects, $errors] = (new BuilderLinkReview($this->app->managedContentPaths()))
            ->previewRedirects($serviceId, $occupied, $eligible, $rules);
        ksort($redirects, SORT_STRING);
        $immutable = array_values(array_map(static fn (array $rule): array => [
            'from' => $rule['from'], 'to' => $rule['final'] === '/' ? '/' : $rule['final'] . '/',
        ], $redirects));
        if ($errors !== [] || $immutable !== $manifestRedirects) {
            throw new RuntimeException('The checked release backup draft no longer matches its immutable redirects.');
        }
        return $raw;
    }

    private function nullableText(mixed $value, int $limit): bool
    {
        return $value === null || (is_string($value) && mb_check_encoding($value, 'UTF-8') && mb_strlen($value) <= $limit);
    }

    private function isTimestamp(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value)) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        return $date !== false && $date->format('Y-m-d H:i:s') === $value;
    }
}
