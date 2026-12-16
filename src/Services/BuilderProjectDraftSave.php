<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

final class BuilderProjectDraftSave
{
    public function __construct(private readonly Application $app) {}

    /** @var int Imported member budget; leaves room for generated release content. */
    private const MAX_PREPARED_BYTES = 4194304;

    /**
     * @param array<string,mixed> $manifest
     * @param list<array{route:string,title:string,blocks:list<array<string,mixed>>}> $pages
     */
    public function assertPrepared(array $manifest, array $pages, int $service): int
    {
        $assetRows = $manifest['assets'] ?? null;
        $pageRows = $manifest['pages'] ?? null;
        if (!is_array($assetRows) || !is_array($pageRows) || count($pages) < 1 || count($pages) > 2 || count($assetRows) > 2) {
            throw new DomainException('Draft Save supports a homepage, one additional page, and at most two distinct images.');
        }
        $total = 0;
        foreach (array_merge($pageRows,$assetRows) as $row) {
            if (!is_array($row) || !is_int($row['bytes'] ?? null)) {
                throw new DomainException('The prepared project member sizes could not be confirmed.');
            }
            $total += $row['bytes'];
        }
        if ($total > self::MAX_PREPARED_BYTES) {
            throw new DomainException('This package is readable, but its page and image members exceed the 4 MiB draft preparation limit. Nothing was saved.');
        }
        $placeholder = [];
        $imageBytes = 0;
        foreach ($assetRows as $row) {
            if (!is_array($row) || !is_string($row['id'] ?? null) || !is_int($row['bytes'] ?? null)) { throw new DomainException('A project picture could not be matched.'); }
            $imageBytes += $row['bytes'];
            $placeholder[$row['id']] = BuilderPrivateProjectMedia::route($service,substr(hash('sha256',$row['id']),0,32));
        }
        foreach ($pages as $page) { $this->normalizedSections($page['blocks'],$placeholder); }
        return $imageBytes;
    }


    /** This rollout pin does not grant ownership or checked-release authority. */
    public function enabledFor(int $service): bool
    {
        return $service > 0 && $this->app->config('builder_project_draft_save_service', 0) === $service;
    }

    public function save(int $customer, int $service, int $actor, string $target, string $receipt, string $digest, ZipArchive $archive): int
    {
        if (!$this->enabledFor($service)) {
            throw new DomainException('Draft Save is not enabled for this website.');
        }
        foreach ([$target,$receipt,$digest] as $hash) {
            if (preg_match('/\A[a-f0-9]{64}\z/D',$hash) !== 1) { throw new DomainException('Project Save could not be authorized.'); }
        }
        $project = BuilderProjectArchive::inspect($archive,true,true);
        $pages = $project['editable_pages'] ?? [];
        $imageBytes = $this->assertPrepared($project['manifest'],$pages,$service);
        $inventory = $project['manifest']['pages'] ?? null;
        if (!is_array($inventory) || count($pages) < 1 || count($pages) > 2 || count($inventory) !== count($pages)) {
            throw new DomainException('The first draft import needs a homepage and at most one additional editable page.');
        }
        $data = [];
        $hasHome = false;
        foreach ($pages as $index=>$page) {
            $metadata = $inventory[$index] ?? null;
            if (!is_array($metadata) || ($metadata['route'] ?? null) !== $page['route'] || !is_string($metadata['seo_title'] ?? null)
                || !is_string($metadata['seo_description'] ?? null) || isset($data[$page['route']])) {
                throw new DomainException('The project pages do not match their verified route and search metadata.');
            }
            $data[$page['route']] = ['page'=>$page,'seo_title'=>$metadata['seo_title'],'seo_description'=>$metadata['seo_description']];
            if ($page['route'] === '/') { $hasHome = true; }
        }
        if (!$hasHome) { throw new DomainException('The first draft import needs an editable homepage.'); }
        $assets = $project['draft_media'] ?? [];
        $pdo = $this->app->db()->pdo();
        if ($pdo->inTransaction() || !$pdo->beginTransaction()) { throw new RuntimeException('Project Save cannot start a private transaction.'); }
        try {
            $fresh = (new BuilderProjectPreviewTarget($this->app))->inTransaction($pdo,$customer,$service,$actor);
            if (!$fresh['checked']) { throw new DomainException('Imported drafts require an approved checked-release website.'); }
            $this->verifyTransactionalStorage($pdo);
            $website = $fresh['website'];
            $previous = $pdo->prepare('SELECT authorization_id,archive_sha256,actor_user_id,page_id FROM website_builder_project_receipts WHERE website_id=?');
            $previous->execute([$website]);
            $saved = $previous->fetch(PDO::FETCH_ASSOC);
            if (is_array($saved)) {
                if (($saved['authorization_id'] ?? null) !== $receipt || ($saved['archive_sha256'] ?? null) !== $digest
                    || (int) ($saved['actor_user_id'] ?? 0) !== $actor) {
                    throw new DomainException('This target already has a saved project draft.');
                }
                $pageId = (int) ($saved['page_id'] ?? 0);
                $check = $pdo->prepare('SELECT id FROM website_pages WHERE id=? AND website_id=?');
                $check->execute([$pageId,$website]);
                if ($pageId < 1 || $check->fetchColumn() === false || !$pdo->commit()) {
                    throw new RuntimeException('The existing project draft could not be confirmed.');
                }
                return $pageId;
            }
            if ($fresh['available']) {
                WebsiteImageStorageAllowance::assertRoom($pdo,$website,$fresh['storageGb'],$imageBytes,true);
            }
            if (!$fresh['available'] || !hash_equals($fresh['fingerprint'],$target)) {
                throw new DomainException('The target changed. Reopen the project preview; no existing draft will be overwritten.');
            }
            try {
                $this->app->managedContentPaths()->assertServicePages($service,array_map(static fn (string $route):array=>['slug'=>$route],array_keys($data)));
            } catch (RuntimeException) {
                throw new DomainException('A project page address conflicts with managed content. Nothing was saved.');
            }
            $mediaMap = [];
            foreach ($assets as $sourceId=>$source) {
                $id = bin2hex(random_bytes(16));
                $asset = $pdo->prepare('INSERT INTO website_builder_project_media (website_id,id,mime,sha256,body) VALUES (?,?,?,?,?)');
                $asset->bindValue(1,$website,PDO::PARAM_INT);
                $asset->bindValue(2,$id,PDO::PARAM_STR);
                $asset->bindValue(3,$source['mime'],PDO::PARAM_STR);
                $asset->bindValue(4,$source['sha256'],PDO::PARAM_STR);
                $asset->bindValue(5,$source['bytes'],PDO::PARAM_LOB);
                $asset->execute();
                $mediaMap[$sourceId] = BuilderPrivateProjectMedia::route($service,$id);
            }
            $pageId = 0;
            foreach ($data as $route=>$draft) {
                $id = $this->insertDraftPage($pdo,$website,$route,$draft['page']['title'],$draft['seo_title'],$draft['seo_description'],
                    $draft['page']['blocks'],$mediaMap);
                if ($route === '/') { $pageId = $id; }
            }
            if ($pageId < 1) { throw new RuntimeException('The homepage draft could not be recorded.'); }

            // Use the genuine checked snapshot and its six-megabyte cap. This
            // is only a read/verification of the new uncommitted draft, not
            // selecting a release, activating a hostname, or writing to disk.
            $selection = (new BuilderRedirectPublication($this->app))->review($customer,$service);
            if (!is_array($selection['candidate'] ?? null)) {
                throw new DomainException('The checked website could not verify this draft within its release limits. Nothing was saved.');
            }
            $pdo->prepare('INSERT INTO website_builder_project_receipts (website_id,authorization_id,archive_sha256,actor_user_id,page_id,created_at)
                VALUES (?,?,?,?,?,NOW())')->execute([$website,$receipt,$digest,$actor,$pageId]);
            if (!$pdo->commit()) { throw new RuntimeException('Project Save could not be confirmed.'); }
            return $pageId;
        } catch (Throwable $error) {
            self::rollbackOpen($pdo);
            throw $error;
        }
    }

    /**
     * @param list<array<string,mixed>> $blocks
     * @param array<string,string> $mediaMap
     */
    private function insertDraftPage(PDO $pdo,int $website,string $route,string $title,string $seoTitle,string $seoDescription,array $blocks,array $mediaMap): int
    {
        $normalized = $this->normalizedSections($blocks,$mediaMap);
        $schema = json_encode(['version'=>2,'theme'=>[],'sections'=>$normalized],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $page = $pdo->prepare('INSERT INTO website_pages (website_id,title,slug,seo_title,seo_description,is_homepage,is_published,created_at,updated_at)
            VALUES(?,?,?,?,?,?,0,NOW(),NOW())');
        $page->execute([$website,$title,$route,$seoTitle,$seoDescription,$route === '/' ? 1 : 0]);
        $pageId = (int)$pdo->lastInsertId();
        $revision = $pdo->prepare('INSERT INTO website_page_revisions(page_id,revision_number,content_json,created_at) VALUES(?,1,?,NOW())');
        $revision->execute([$pageId,$schema]);
        $revisionId = (int)$pdo->lastInsertId();
        if ($pageId < 1 || $revisionId < 1) { throw new RuntimeException('The project draft could not be recorded.'); }
        $pdo->prepare('UPDATE website_pages SET current_revision_id=? WHERE id=? AND website_id=?')->execute([$revisionId,$pageId,$website]);
        return $pageId;
    }

    /**
     * @param list<array<string,mixed>> $blocks
     * @param array<string,string> $mediaMap
     * @return list<array<string,mixed>>
     */
    private function normalizedSections(array $blocks,array $mediaMap): array
    {
        $sections = [];
        foreach ($blocks as $block) { $sections[] = self::section($block,$mediaMap); }
        try {
            $normalized = BuilderBlockStack::parse(json_encode($sections,JSON_THROW_ON_ERROR),[],
                (string) $this->app->config('url'),array_values($mediaMap));
        } catch (BuilderPageValidationException) {
            throw new DomainException('A project block is outside the first editable draft Save limits. Nothing was saved.');
        }
        foreach ($sections as $index=>$section) {
            if (!self::containsPreparedFields($normalized[$index] ?? null,$section)) {
                throw new DomainException('A project block would lose saved text, item order or layout. Nothing was saved.');
            }
        }
        return $normalized;
    }

    private static function containsPreparedFields(mixed $actual,mixed $expected): bool
    {
        if (!is_array($expected)) { return $actual === $expected; }
        if (!is_array($actual) || (array_is_list($expected) && (!array_is_list($actual) || count($actual)!==count($expected)))) {
            return false;
        }
        /** @var mixed $value */
        foreach ($expected as $key=>$value) {
            if (!array_key_exists($key,$actual) || !self::containsPreparedFields($actual[$key],$value)) { return false; }
        }
        return true;
    }

    private function verifyTransactionalStorage(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') { return; }
        $engine = $pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('websites','website_pages','website_page_revisions','website_builder_project_media','website_builder_project_receipts')");
        $engines = $engine === false ? [] : $engine->fetchAll(PDO::FETCH_COLUMN);
        if (count($engines) !== 5 || array_diff($engines,['InnoDB']) !== []) {
            throw new RuntimeException('Private project draft storage could not be verified as transactional.');
        }
    }

    /**
     * @param array<string,mixed> $block
     * @param array<string,string> $media
     * @return array<string,mixed>
     */
    private static function section(array $block,array $media): array
    {
        if (($block['type'] ?? null) === 'features') {
            return BuilderProjectFeaturesBlock::normalize($block,false);
        }
        $type = $block['type'] ?? null;
        if ($type === 'facts') {
            return self::factsSection($block);
        }
        if (!in_array($type,['hero','content','cards','faq','gallery'],true)) {
            throw new DomainException('This preview-valid package contains a block not yet supported by draft Save. Nothing was saved.');
        }
        $fields = ['type','heading','body','style','image_asset','image_alt','image_focus'];
        if ($type === 'hero') { $fields = array_merge($fields,['subheading','button']); }
        if ($type === 'cards' || $type === 'gallery') { $fields = ['type','heading','style','items']; }
        if ($type === 'gallery') { $fields[] = 'photo_settings'; }
        if ($type === 'faq') { $fields = ['type','heading','style','entries']; }
        if (array_diff_key($block,array_fill_keys($fields,true)) !== []) {
            throw new DomainException('This preview-valid package has settings that draft Save cannot yet preserve. Nothing was saved.');
        }
        $section = array_intersect_key($block,array_fill_keys(['type','heading','subheading','body','style'],true));
        if ($type === 'gallery') {
            $items = $block['items'] ?? null;
            if (!is_array($items) || !array_is_list($items) || count($items) > BuilderBlockStack::MAX_ITEMS) {
                throw new DomainException('The ordered Gallery pictures could not be prepared.');
            }
            $section['items'] = [];
            /** @var mixed $id */
            foreach ($items as $id) {
                $path = is_string($id) ? ($media[$id] ?? null) : null;
                if ($path === null) { throw new DomainException('A project Gallery picture could not be matched.'); }
                $section['items'][] = $path;
            }
            if (array_key_exists('photo_settings', $block)) {
                $section['photo_settings'] = BuilderProjectDraftPage::photoSettings($block['photo_settings'], count($items));
            }
            return $section;
        }
        if ($type === 'cards') {
            $items = $block['items'] ?? null;
            if (!is_array($items) || !array_is_list($items) || count($items)>6) {
                throw new DomainException('The ordered cards could not be prepared.');
            }
            $section['items'] = [];
            foreach ($items as $item) {
                if (!is_array($item) || array_diff_key($item,['heading'=>true,'body'=>true,'image_asset'=>true,'image_alt'=>true,'image_focus'=>true,'button'=>true]) !== []
                    || !is_string($item['heading'] ?? null) || !is_string($item['body'] ?? null)) {
                    throw new DomainException('A preview-valid card has settings that draft Save cannot preserve.');
                }
                $section['items'][] = self::placement($item,['heading'=>$item['heading'],'body'=>$item['body']],$media);
            }
            return $section;
        }
        if ($type === 'faq') {
            $section['entries'] = BuilderProjectDraftPage::faqEntries($block['entries'] ?? null);
            return $section;
        }
        return self::placement($block,$section,$media);
    }

    /**
     * @param array<array-key,mixed> $block
     * @param array<string,mixed> $section
     * @param array<string,string> $media
     * @return array<string,mixed>
     */
    private static function placement(array $block,array $section,array $media): array
    {
        if (is_string($block['image_asset'] ?? null)) {
            $image = $media[$block['image_asset']] ?? null;
            if (!is_string($image) || !is_string($block['image_alt'] ?? null)) { throw new DomainException('A project picture could not be matched.'); }
            $section['image_url'] = $image;
            $section['image_alt'] = $block['image_alt'];
        }
        if (array_key_exists('image_focus', $block)) {
            if (!isset($section['image_url'])) { throw new DomainException('A project focus point has no picture.'); }
            $section['image_focus'] = BuilderImageSettings::focus($block['image_focus']);
        }
        if (isset($block['button']) && is_array($block['button'])) {
            $section['button'] = ['label'=>$block['button']['label'] ?? '', 'url'=>$block['button']['route'] ?? ''];
        }
        return $section;
    }
    private static function rollbackOpen(PDO $pdo): void
    {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }

    /** @param array<string,mixed> $block
     * @return array<string,mixed>
     */
    private static function factsSection(array $block): array
    {
        $section = array_intersect_key($block,['type'=>true,'heading'=>true,'style'=>true,'facts'=>true]);
        if (count($section) !== count($block)) {
            throw new DomainException('A preview-valid Quick Facts block has settings that draft Save cannot preserve.');
        }
        $section['facts'] = BuilderProjectDraftPage::facts($block['facts'] ?? null);
        return $section;
    }
}
