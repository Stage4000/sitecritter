<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOStatement;

/** Explicit owner approval selects immutable public products, separate from private catalog drafts. */
final class StoreCatalogPublicationService
{
    private const PAGE_SIZE = 25;
    private const MAX_REVISION = 4294967295;

    public function __construct(private readonly Application $app)
    {
    }

    /** @param array<mixed>|null $selectedIds
     * @return array<mixed>
     */
    public function workspace(int $customer, int $service, int $actor, string $search = '', ?int $before = null, ?array $selectedIds = null): array
    {
        $site = $this->owned($customer, $service, $actor, '', true);
        $search = ForumWorkspaceRules::text($search, 120, 'Search product names with up to 120 characters.', false, false);
        if ($before !== null && $before < 1) { throw new StoreCatalogPublicationValidation('Choose a valid product page.'); }
        $publication = $this->publicationRow((int) $site['id'], $customer, $service);
        $metadata = $publication === null ? null : $this->ownerPublication($site, $publication);
        if (!$this->canPrepare($site)) {
            if ($publication === null) { throw new DomainException('Store catalog publication is unavailable for this website.', 404); }
            return $this->context($site, $service) + ['publication' => $metadata, 'candidates' => [], 'nextBefore' => null,
                'before' => $before, 'search' => $search, 'selection' => []];
        }
        $ids = $selectedIds === null ? ($metadata['productIds'] ?? []) : $this->ids($selectedIds);
        $selection = $this->selection($site, $ids, $publication);
        $params = ['website' => (int) $site['id']];
        $where = 'p.website_id=:website AND p.available=1';
        if ($before !== null) { $where .= ' AND p.id < :before'; $params['before'] = $before; }
        if ($search !== '') {
            $where .= " AND LOWER(p.name) LIKE LOWER(:search) ESCAPE '!'";
            $params['search'] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        $rows = $this->query('SELECT p.id,p.name,p.revision,p.available,p.image_asset_id,
            (SELECT COUNT(*) FROM website_store_variants v WHERE v.website_id=p.website_id AND v.product_id=p.id AND v.available=1) AS option_count
            FROM website_store_products p WHERE ' . $where . ' ORDER BY p.id DESC LIMIT ' . (self::PAGE_SIZE + 1), $params)->fetchAll(PDO::FETCH_ASSOC);
        $hasOlder = count($rows) > self::PAGE_SIZE;
        $candidates = array_map($this->candidate(...), array_slice($rows, 0, self::PAGE_SIZE));
        $emptyDraftState = null;
        if ($candidates === [] && $search === '' && $before === null) {
            $hasSavedDraft = $this->query('SELECT 1 FROM website_store_products WHERE website_id=:website LIMIT 1',
                ['website' => (int) $site['id']])->fetchColumn() !== false;
            $emptyDraftState = $hasSavedDraft ? 'none_available' : 'no_drafts';
        }
        return $this->context($site, $service) + ['publication' => $metadata, 'candidates' => $candidates,
            'emptyDraftState' => $emptyDraftState, 'nextBefore' => $hasOlder ? $candidates[self::PAGE_SIZE - 1]['id'] : null,
            'before' => $before, 'search' => $search, 'selection' => $selection];
    }

    /** Explicit POST preparation can create private metadata, but never public content.
     * @psalm-api Called by the Store Catalog publication controller.
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    public function review(int $customer, int $service, int $actor, array $ids, int $expectedRevision): array
    {
        $ids = $this->ids($ids, true);
        $this->revision($expectedRevision);
        return StoreCatalogPublicationTransaction::run($this->app->db()->pdo(), function (string $lock) use ($customer, $service, $actor, $ids, $expectedRevision): array {
            $site = $this->owned($customer, $service, $actor, $lock);
            $row = $this->publicationRow((int) $site['id'], $customer, $service, $lock);
            $this->expect($row, $expectedRevision);
            // Validate the complete selection before creating even a private key.
            $review = $this->source($site, $customer, $service, $actor, $ids, $expectedRevision, $lock);
            if ($row === null) {
                $now = gmdate('Y-m-d H:i:s');
                $this->query('INSERT INTO store_catalog_publications
                    (website_id,service_id,customer_id,public_key,revision,state,last_operation,last_expected_revision,last_actor_user_id,created_at,updated_at)
                    VALUES (:website,:service,:customer,:key,0,\'private\',\'prepare\',0,:actor,:created,:updated)',
                    ['website' => (int) $site['id'], 'service' => $service, 'customer' => $customer, 'key' => bin2hex(random_bytes(16)),
                        'actor' => $actor, 'created' => $now, 'updated' => $now]);
                $row = $this->requiredRow((int) $site['id'], $customer, $service, $lock);
                $this->app->audit()->log($actor, 'store.catalog_prepared', 'website', (int) $site['id'], ['revision' => 0]);
            }
            $dto = $this->reviewDto($site, $service, $row, $review, $ids, $expectedRevision);
            if (($row['state'] ?? null) === 'published') {
                $changes = $this->comparePublishedCatalog($row, $review['snapshot']);
                $dto['publishedPriceChanges'] = $changes['prices'] ?? null;
                $dto['publishedMembershipChanges'] = $changes['membership'] ?? null;
                $dto['publishedOptionChanges'] = $changes['options'] ?? null;
                $dto['publishedNameChanges'] = $changes['names'] ?? null;
            }
            return $dto;
        });
    }

    /** Private preview GET: it requires existing prepared metadata and never changes a record.
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    public function reviewRead(int $customer, int $service, int $actor, array $ids, int $expectedRevision): array
    {
        $ids = $this->ids($ids, true);
        $this->revision($expectedRevision);
        $site = $this->owned($customer, $service, $actor);
        $row = $this->publicationRow((int) $site['id'], $customer, $service);
        if ($row === null) { throw new DomainException('Review this selection before opening its private preview.', 404); }
        $this->expect($row, $expectedRevision);
        return $this->reviewDto($site, $service, $row,
            $this->source($site, $customer, $service, $actor, $ids, $expectedRevision), $ids, $expectedRevision);
    }

    /** @param array<mixed> $ids
     * @return array<mixed>
     */
    public function publish(int $customer, int $service, int $actor, array $ids, int $expectedRevision, string $fingerprint, bool $confirmed): array
    {
        $ids = $this->ids($ids, true);
        $this->revision($expectedRevision);
        if (!$confirmed) { throw new StoreCatalogPublicationValidation('Confirm that the reviewed products may be read publicly.'); }
        if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) { throw new StoreCatalogPublicationConflict('Review this selection again before publishing.'); }
        return StoreCatalogPublicationTransaction::run($this->app->db()->pdo(), function (string $lock) use ($customer, $service, $actor, $ids, $expectedRevision, $fingerprint): array {
            $site = $this->owned($customer, $service, $actor, $lock);
            if (!$this->canPublish($site)) { throw new DomainException('Publishing is unavailable while this website is inactive or held.', 404); }
            $row = $this->publicationRow((int) $site['id'], $customer, $service, $lock);
            if ($row === null) { throw new StoreCatalogPublicationConflict('Review this selection before publishing.'); }
            try { $source = $this->source($site, $customer, $service, $actor, $ids, $expectedRevision, $lock); }
            catch (InvalidArgumentException $error) { throw new StoreCatalogPublicationConflict('The selected Store catalog products changed. Review them again.', 0, $error); }
            if (!hash_equals($source['fingerprint'], $fingerprint)) { throw new StoreCatalogPublicationConflict('The selected Store catalog products changed. Review them again.'); }
            if ($this->replay($row, 'publish', $expectedRevision, $actor) && $row['last_fingerprint'] === $fingerprint
                && $row['state'] === 'published' && $this->metadata($row)['productIds'] === $ids
                && is_string($row['snapshot_sha256']) && hash_equals($row['snapshot_sha256'], hash('sha256', $source['json']))
                && $this->mediaMatches((int) $site['id'], $source['media'])) {
                return $this->metadata($row);
            }
            $this->expect($row, $expectedRevision);
            $now = gmdate('Y-m-d H:i:s');
            $sha = hash('sha256', $source['json']);
            $this->changed($this->query('UPDATE store_catalog_publications SET revision=revision+1,state=\'published\',snapshot_json=:snapshot,
                snapshot_sha256=:sha,last_operation=\'publish\',last_expected_revision=:expected,last_fingerprint=:fingerprint,
                last_actor_user_id=:actor,updated_at=:updated,published_at=:published,withdrawn_at=NULL
                WHERE website_id=:website AND service_id=:service AND customer_id=:customer AND revision=:revision',
                ['snapshot' => $source['json'], 'sha' => $sha, 'expected' => $expectedRevision, 'fingerprint' => $fingerprint,
                    'actor' => $actor, 'updated' => $now, 'published' => $now, 'website' => (int) $site['id'], 'service' => $service,
                    'customer' => $customer, 'revision' => $expectedRevision]));
            $this->query('DELETE FROM store_catalog_publication_media WHERE website_id=:website', ['website' => (int) $site['id']]);
            foreach ($source['media'] as $image) {
                $this->query('INSERT INTO store_catalog_publication_media (website_id,sha256,extension,mime,byte_count,content)
                    VALUES (:website,:sha,:extension,:mime,:size,:content)', ['website' => (int) $site['id'], 'sha' => $image['sha256'],
                        'extension' => $image['extension'], 'mime' => $image['mime'], 'size' => strlen($image['bytes']), 'content' => $image['bytes']]);
            }
            $this->app->audit()->log($actor, 'store.catalog_published', 'website', (int) $site['id'],
                ['revision' => $expectedRevision + 1, 'previous_revision' => $expectedRevision, 'selected_count' => count($ids), 'snapshot_sha256' => $sha]);
            return $this->metadata($this->requiredRow((int) $site['id'], $customer, $service, $lock));
        });
    }

    /** Withdrawal remains available to the current owner even after hosting or Builder eligibility is removed.
     * @return array<mixed>
     */
    public function withdraw(int $customer, int $service, int $actor, int $expectedRevision, bool $confirmed): array
    {
        $this->revision($expectedRevision);
        if (!$confirmed) { throw new StoreCatalogPublicationValidation('Confirm that public Store catalog reading should be withdrawn.'); }
        return StoreCatalogPublicationTransaction::run($this->app->db()->pdo(), function (string $lock) use ($customer, $service, $actor, $expectedRevision): array {
            $site = $this->owned($customer, $service, $actor, $lock, true);
            $row = $this->requiredRow((int) $site['id'], $customer, $service, $lock);
            if ($this->replay($row, 'withdraw', $expectedRevision, $actor) && $row['state'] === 'withdrawn'
                && $row['snapshot_json'] === null && $row['snapshot_sha256'] === null
                && (int) $this->query('SELECT COUNT(*) FROM store_catalog_publication_media WHERE website_id=:website', ['website' => (int) $site['id']])->fetchColumn() === 0) { return $this->metadata($row); }
            $this->expect($row, $expectedRevision);
            if ($row['state'] !== 'published') { throw new StoreCatalogPublicationConflict('There is no current public Store catalog selection to withdraw.'); }
            $now = gmdate('Y-m-d H:i:s');
            $this->changed($this->query('UPDATE store_catalog_publications SET revision=revision+1,state=\'withdrawn\',snapshot_json=NULL,
                snapshot_sha256=NULL,last_operation=\'withdraw\',last_expected_revision=:expected,last_fingerprint=NULL,
                last_actor_user_id=:actor,updated_at=:updated,published_at=NULL,withdrawn_at=:withdrawn
                WHERE website_id=:website AND service_id=:service AND customer_id=:customer AND revision=:revision',
                ['expected' => $expectedRevision, 'actor' => $actor, 'updated' => $now, 'withdrawn' => $now,
                    'website' => (int) $site['id'], 'service' => $service, 'customer' => $customer, 'revision' => $expectedRevision]));
            $this->query('DELETE FROM store_catalog_publication_media WHERE website_id=:website', ['website' => (int) $site['id']]);
            $this->app->audit()->log($actor, 'store.catalog_withdrawn', 'website', (int) $site['id'],
                ['revision' => $expectedRevision + 1, 'previous_revision' => $expectedRevision]);
            return $this->metadata($this->requiredRow((int) $site['id'], $customer, $service, $lock));
        });
    }

    /**
     * Use only the approved visitor copy. A private price, name or photo change
     * must never appear in the button picker before the next publication.
     * @return array{url:string,revision:int,products:list<array{id:string,name:string,price:string,photo:?string}>}|null
     */
    public function approvedCatalogForBuilder(int $customer, int $service, int $actor): ?array
    {
        $site = $this->owned($customer, $service, $actor, '', true);
        if (!$this->canPublish($site)) { return null; }
        // Metadata-only first: private/draft keys are never returned to the Builder.
        $key = $this->query('SELECT public_key FROM store_catalog_publications
            WHERE website_id=:website AND service_id=:service AND customer_id=:customer AND state=\'published\'',
            ['website'=>(int)$site['id'],'service'=>$service,'customer'=>$customer])->fetchColumn();
        if (!is_string($key)) { return null; }
        /**
         * publicCatalog verifies the snapshot through StoreCatalogPublicationSnapshot::decode()
         * and normalizes its revision through metadata(). Only these fields leave the service.
         * @var array{
         *     publication:array{revision:int},
         *     snapshot:array{products:list<array{
         *         id:int, name:string, price:string, photo:null|array{sha256:string, extension:string}
         *     }>}
         * }|null $catalog
         */
        $catalog = $this->publicCatalog($key);
        if ($catalog === null) { return null; }
        $products = [];
        foreach ($catalog['snapshot']['products'] as $product) {
            $photo = $product['photo'];
            $products[] = [
                'id' => (string) $product['id'],
                'name' => $product['name'],
                'price' => $product['price'],
                'photo' => $photo === null ? null : StoreCatalogUrls::mediaPath($key, $photo['sha256'], $photo['extension']),
            ];
        }
        return [
            'url' => StoreCatalogUrls::publicUrl($this->app->config('url'), $key),
            'revision' => $catalog['publication']['revision'],
            'products' => $products,
        ];
    }

    /**
     * Return only the current website's public link and approved product IDs.
     * A null product list is a confirmed withdrawal; null overall is inconclusive.
     * @return array{url:string,products:list<string>|null}|null
     */
    public function linkReviewCatalog(int $customer, int $service, int $actor): ?array
    {
        $site = $this->owned($customer, $service, $actor, '', true);
        if (!$this->canPublish($site)) { return null; }
        $row = $this->query('SELECT public_key,state,last_operation FROM store_catalog_publications
            WHERE website_id=:website AND service_id=:service AND customer_id=:customer',
            ['website' => (int) $site['id'], 'service' => $service, 'customer' => $customer])->fetch(PDO::FETCH_ASSOC);
        if ($row === false || !is_string($row['public_key'])) { return null; }
        if ($row['state'] === 'withdrawn' && $row['last_operation'] === 'withdraw') {
            return ['url' => StoreCatalogUrls::publicUrl($this->app->config('url'), $row['public_key']), 'products' => null];
        }
        if ($row['state'] !== 'published') { return null; }
        $approved = $this->approvedCatalogForBuilder($customer, $service, $actor);
        if ($approved === null || $approved['url'] !== StoreCatalogUrls::publicUrl($this->app->config('url'), $row['public_key'])) {
            return null;
        }
        return ['url' => $approved['url'], 'products' => array_column($approved['products'], 'id')];
    }

    /** @return array<mixed>|null */
    public function publicCatalog(string $key): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) { return null; }
        $row = $this->query('SELECT publication.* FROM store_catalog_publications publication
            INNER JOIN websites w ON w.id=publication.website_id AND w.service_id=publication.service_id
            INNER JOIN services s ON s.id=w.service_id AND s.customer_id=publication.customer_id
            INNER JOIN plans plan ON plan.id=s.plan_id
            WHERE publication.public_key=:key AND publication.state=\'published\' AND ' . PaidAccessWebsite::ELIGIBLE,
            ['key' => $key])->fetch(PDO::FETCH_ASSOC);
        if ($row === false || !self::hasPublishReceipt($row)) { return null; }
        $snapshot = StoreCatalogPublicationSnapshot::decode($row['snapshot_json'], $row['snapshot_sha256']);
        if ($snapshot === null) { return null; }
        try { return ['publication' => $this->metadata($row), 'snapshot' => $snapshot]; }
        catch (StoreCatalogPublicationConflict) { return null; }
    }

    /** @param array<mixed> $row */
    private static function hasPublishReceipt(array $row): bool
    {
        if ((int) $row['revision'] < 1 || $row['last_operation'] !== 'publish'
            || (int) $row['last_expected_revision'] !== (int) $row['revision'] - 1
            || !is_string($row['last_fingerprint']) || preg_match('/^[a-f0-9]{64}$/D', $row['last_fingerprint']) !== 1
            || !is_string($row['published_at']) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $row['published_at']) !== 1
            || $row['withdrawn_at'] !== null) { return false; }
        $published = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $row['published_at'], new \DateTimeZone('UTC'));
        return $published !== false && $published->format('Y-m-d H:i:s') === $row['published_at'];
    }

    /**
     * Match the visitor checks using the owner’s existing read. A saved key
     * alone can also belong to a private review or a withdrawn publication.
     * @param array<mixed> $site
     * @param array<mixed> $row
     * @return array{key:string,revision:int,state:'private'|'published'|'withdrawn',publishedAt:?string,productIds:list<int>,canVisit:bool}
     */
    private function ownerPublication(array $site, array $row): array
    {
        $metadata = $this->metadata($row);
        return $metadata + ['canVisit' => $this->canPublish($site)
            && $metadata['state'] === 'published'
            && $metadata['productIds'] !== []
            && self::hasPublishReceipt($row)];
    }

    /** @return array{bytes:string,mime:string}|null */
    public function publicMedia(string $key, string $sha256, string $extension): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1 || StoreCatalogPublicationMedia::mime($extension) === null) { return null; }
        $catalog = $this->publicCatalog($key);
        /** @var mixed $snapshot */
        $snapshot = $catalog['snapshot'] ?? null;
        /** @var mixed $publication */
        $publication = $catalog['publication'] ?? null;
        if (!is_array($snapshot) || !is_array($publication) || !is_int($publication['revision'] ?? null)
            || !$this->references($snapshot, $sha256, $extension)) { return null; }
        $row = $this->query('SELECT m.content,m.mime,m.byte_count FROM store_catalog_publication_media m
            INNER JOIN store_catalog_publications publication ON publication.website_id=m.website_id
            INNER JOIN websites w ON w.id=publication.website_id AND w.service_id=publication.service_id
            INNER JOIN services s ON s.id=w.service_id AND s.customer_id=publication.customer_id
            INNER JOIN plans plan ON plan.id=s.plan_id WHERE publication.public_key=:key AND publication.revision=:revision
            AND publication.state=\'published\' AND ' . PaidAccessWebsite::ELIGIBLE . '
            AND m.sha256=:sha AND m.extension=:extension AND m.byte_count BETWEEN 1 AND ' . StoreCatalogPublicationMedia::MAX_BYTES . '
            AND LENGTH(m.content)=m.byte_count',
            ['key' => $key, 'revision' => $publication['revision'], 'sha' => $sha256, 'extension' => $extension])->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $this->image($row, $sha256, $extension);
    }

    /** @param array<mixed> $ids
     * @return array{bytes:string,mime:string}|null
     */
    public function reviewMedia(int $customer, int $service, int $actor, array $ids, int $expectedRevision, string $fingerprint, string $sha256, string $extension): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1 || StoreCatalogPublicationMedia::mime($extension) === null) { return null; }
        $ids = $this->ids($ids, true); $this->revision($expectedRevision);
        $site = $this->owned($customer, $service, $actor);
        $row = $this->publicationRow((int) $site['id'], $customer, $service);
        if ($row === null) { throw new DomainException('Review this selection before previewing its photos.', 404); }
        $this->expect($row, $expectedRevision);
        $source = $this->source($site, $customer, $service, $actor, $ids, $expectedRevision);
        if (!hash_equals($source['fingerprint'], $fingerprint)) { throw new StoreCatalogPublicationConflict('The selected products or photos changed. Review the catalog again.'); }
        $image = $source['media'][$sha256 . '.' . $extension] ?? null;
        return $image === null ? null : ['bytes' => $image['bytes'], 'mime' => $image['mime']];
    }

    /** @param array<mixed> $snapshot */
    private function references(array $snapshot, string $sha, string $extension): bool
    {
        /** @var mixed $products */
        $products = $snapshot['products'] ?? null;
        if (!is_array($products) || !array_is_list($products)) { return false; }
        foreach ($products as $product) {
            if (!is_array($product)) { return false; }
            /** @var mixed $photo */
            $photo = $product['photo'] ?? null;
            if (is_array($photo) && ($photo['sha256'] ?? null) === $sha && ($photo['extension'] ?? null) === $extension) { return true; }
        }
        return false;
    }

    /** @param array<mixed> $row
     * @return array{bytes:string,mime:string}|null
     */
    private function image(array $row, string $sha, string $extension): ?array
    {
        $mime = StoreCatalogPublicationMedia::mime($extension);
        if ($mime === null || !is_string($row['content'] ?? null)
            || strlen($row['content']) !== self::storedMediaSize($row['byte_count'] ?? null)
            || ($row['mime'] ?? null) !== $mime
            || !StoreCatalogPublicationMedia::valid($row['content'], $extension, $sha)) { return null; }
        return ['bytes' => $row['content'], 'mime' => $mime];
    }

    private static function storedMediaSize(mixed $size): ?int
    {
        if (!is_int($size) && (!is_string($size) || preg_match('/^[1-9][0-9]{0,6}$/D', $size) !== 1)) { return null; }
        $size = (int) $size;
        return $size >= 1 && $size <= StoreCatalogPublicationMedia::MAX_BYTES ? $size : null;
    }

    /** @param array<string,array{sha256:string,extension:string,mime:string,bytes:string}> $expected */
    private function mediaMatches(int $website, array $expected): bool
    {
        $rows = $this->query('SELECT sha256,extension,byte_count,LENGTH(content) AS actual_size FROM store_catalog_publication_media
            WHERE website_id=:website LIMIT 51', ['website' => $website])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== count($expected)) { return false; }
        $total = 0;
        foreach ($rows as $row) {
            $sha = $row['sha256'] ?? null;
            $extension = $row['extension'] ?? null;
            $size = self::storedMediaSize($row['byte_count'] ?? null);
            if (!is_string($sha) || preg_match('/^[a-f0-9]{64}$/D', $sha) !== 1
                || !is_string($extension) || StoreCatalogPublicationMedia::mime($extension) === null
                || $size === null || $size !== self::storedMediaSize($row['actual_size'] ?? null)) { return false; }
            $key = $sha . '.' . $extension;
            $total += $size;
            if (!isset($expected[$key]) || $total > StoreCatalogPublicationMedia::MAX_TOTAL_BYTES) { return false; }
            $stored = $this->query('SELECT content,mime,byte_count FROM store_catalog_publication_media
                WHERE website_id=:website AND sha256=:sha AND extension=:extension',
                ['website' => $website, 'sha' => $sha, 'extension' => $extension])->fetch(PDO::FETCH_ASSOC);
            $image = $stored === false ? null : $this->image($stored, $sha, $extension);
            if ($image === null || !hash_equals($expected[$key]['bytes'], $image['bytes'])) { return false; }
        }
        return true;
    }

    /** @return array<mixed> */
    private function owned(int $customer, int $service, int $actor, string $lock = '', bool $withdraw = false): array
    {
        if (!PlatformSuperAdmin::isDirectSession() || $this->app->auth()->inCustomerSupport()) { throw new DomainException('Use the website owner’s direct customer session.', 403); }
        if ($customer < 1 || $service < 1 || $actor < 1) { throw new DomainException('Store catalog publication is unavailable.', 404); }
        try { PaidAccessActor::requireCurrent($this->app->db()->pdo(), $actor, $customer, $lock); }
        catch (DomainException $error) { throw new DomainException('Store catalog publication is unavailable for this account.', 403, $error); }
        $roles = $this->query('SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:actor'
            . ($lock === '' ? '' : ' LOCK IN SHARE MODE'), ['actor' => $actor])->fetchAll(PDO::FETCH_COLUMN);
        if (array_intersect($roles, ['admin', 'support', 'support_agent']) !== []) { throw new DomainException('Use the website owner’s current customer account.', 403); }
        $scope = $withdraw ? '' : ' AND plan.builder_enabled<>0 AND w.builder_enrolled=1';
        $site = $this->query('SELECT w.id,w.name,w.theme_json,w.builder_enrolled,s.status,s.parent_hold_service_id,plan.builder_enabled
            FROM websites w INNER JOIN services s ON s.id=w.service_id INNER JOIN plans plan ON plan.id=s.plan_id
            WHERE s.id=:service AND s.customer_id=:customer AND s.service_type=\'website_hosting\'' . $scope . $lock,
            ['service' => $service, 'customer' => $customer])->fetch(PDO::FETCH_ASSOC);
        if ($site === false) { throw new DomainException('Store catalog publication is unavailable for this website.', 404); }
        return $site;
    }

    /** @param array<mixed> $site */
    private function canPublish(array $site): bool
    {
        return $site['status'] === 'active' && $site['parent_hold_service_id'] === null
            && (int) $site['builder_enabled'] !== 0 && (int) $site['builder_enrolled'] === 1;
    }

    /** @param array<mixed> $site */
    private function canPrepare(array $site): bool
    {
        return (int) $site['builder_enabled'] !== 0 && (int) $site['builder_enrolled'] === 1;
    }

    /** @param array<mixed> $site
     * @return array<mixed>
     */
    private function context(array $site, int $service): array
    {
        return ['service' => ['id' => $service], 'website' => ['id' => (int) $site['id'], 'name' => (string) $site['name']],
            'canEdit' => true, 'canPrepare' => $this->canPrepare($site), 'canPublish' => $this->canPublish($site),
            'publicationPausedReason' => !$this->canPrepare($site)
                ? 'Builder access is no longer enabled. You can still withdraw the existing public Store catalog selection.'
                : ($this->canPublish($site) ? null : 'Public reading is paused while this website is inactive or held. You can still review privately or withdraw an existing publication.')];
    }

    /** @return array<mixed>|null */
    private function publicationRow(int $website, int $customer, int $service, string $lock = ''): ?array
    {
        $row = $this->query('SELECT * FROM store_catalog_publications WHERE website_id=:website' . $lock, ['website' => $website])->fetch(PDO::FETCH_ASSOC);
        if ($row === false) { return null; }
        if ((int) $row['customer_id'] !== $customer || (int) $row['service_id'] !== $service) {
            throw new DomainException('This publication does not belong to the current website account.', 404);
        }
        return $row;
    }

    /** @return array<mixed> */
    private function requiredRow(int $website, int $customer, int $service, string $lock): array
    {
        return $this->publicationRow($website, $customer, $service, $lock)
            ?? throw new StoreCatalogPublicationConflict('Review this Store catalog selection before changing its publication.');
    }

    /** @param array<mixed> $row
     * @return array{key:string,revision:int,state:'private'|'published'|'withdrawn',publishedAt:?string,productIds:list<int>}
     */
    private function metadata(array $row): array
    {
        $state = match ($row['state'] ?? null) {
            'private' => 'private', 'published' => 'published', 'withdrawn' => 'withdrawn', default => null,
        };
        if (!is_string($row['public_key']) || preg_match('/^[a-f0-9]{32}$/D', $row['public_key']) !== 1
            || $state === null
            || (!is_int($row['revision']) && (!is_string($row['revision']) || preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $row['revision']) !== 1))
            || (int) $row['revision'] < 0 || (int) $row['revision'] > self::MAX_REVISION) {
            throw new StoreCatalogPublicationConflict('The stored Store catalog publication could not be verified.');
        }
        $snapshot = $state === 'published' ? StoreCatalogPublicationSnapshot::decode($row['snapshot_json'], $row['snapshot_sha256']) : null;
        return ['key' => $row['public_key'], 'revision' => (int) $row['revision'], 'state' => $state,
            'publishedAt' => $state === 'published' && is_string($row['published_at']) ? $row['published_at'] : null,
            'productIds' => array_keys(self::approvedProductSummaries($snapshot))];
    }

    /** @param array<mixed>|null $row */
    private function expect(?array $row, int $expected): void
    {
        if (($row === null ? 0 : $this->metadata($row)['revision']) !== $expected) {
            throw new StoreCatalogPublicationConflict('The Store catalog publication changed. Open its current workspace and review again.');
        }
    }

    /** @param array<mixed> $row */
    private function replay(array $row, string $operation, int $expected, int $actor): bool
    {
        return $this->metadata($row)['revision'] === $expected + 1 && $row['last_operation'] === $operation
            && (int) $row['last_expected_revision'] === $expected && (int) $row['last_actor_user_id'] === $actor;
    }

    private function revision(int $revision): void
    {
        if ($revision < 0 || $revision >= self::MAX_REVISION) { throw new StoreCatalogPublicationConflict('Open the current Store catalog publication before continuing.'); }
    }

    /** @param array<mixed> $values
     * @return list<int>
     */
    private function ids(array $values, bool $required = false): array
    {
        if (!array_is_list($values) || count($values) > StoreCatalogPublicationSnapshot::MAX_PRODUCTS || ($required && $values === [])) {
            throw new StoreCatalogPublicationValidation('Choose between 1 and 50 products for public reading.');
        }
        $ids = [];
        foreach (array_keys($values) as $key) {
            $id = self::selectedProductId($values[$key]);
            if (isset($ids[$id])) { throw new StoreCatalogPublicationValidation('Choose each product only once.'); }
            $ids[$id] = $id;
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private static function selectedProductId(mixed $raw): int
    {
        $id = (is_int($raw) || (is_string($raw) && preg_match('/^[1-9][0-9]*$/D', $raw) === 1))
            ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
        if ($id === false) {
            throw new StoreCatalogPublicationValidation('Choose saved products from this website.');
        }
        return $id;
    }

    /** @param array<mixed> $row
     * @return array<mixed>
     */
    private function candidate(array $row): array
    {
        $eligible = (int) $row['available'] === 1 && (int) $row['option_count'] <= StoreCatalogPublicationSnapshot::MAX_OPTIONS_PER_PRODUCT;
        return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'revision' => (int) $row['revision'],
            'photo' => $row['image_asset_id'] !== null, 'optionCount' => (int) $row['option_count'], 'eligible' => $eligible,
            'issue' => $eligible ? null : ((int) $row['available'] !== 1 ? 'This saved product is unavailable. Remove it or update its private draft before reviewing.' : 'This product has more than 100 available options. Reduce its option set before reviewing.')];
    }

    /** @param array<mixed> $site
     * @param list<int> $ids
     * @return list<array<mixed>>
     */
    private function sourceRows(array $site, array $ids, string $lock = ''): array
    {
        if ($ids === []) { return []; }
        $params = ['website' => (int) $site['id']]; $placeholders = [];
        foreach ($ids as $i => $id) { $placeholders[] = ':product' . $i; $params['product' . $i] = $id; }
        return array_values($this->query('SELECT p.id,p.name,p.description,p.price_usd,p.revision,p.available,p.image_asset_id,p.image_alt_text,
            (SELECT COUNT(*) FROM website_store_variants v WHERE v.website_id=p.website_id AND v.product_id=p.id AND v.available=1) AS option_count
            FROM website_store_products p WHERE p.website_id=:website AND p.id IN (' . implode(',', $placeholders) . ') ORDER BY p.id' . $lock,
            $params)->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Shape only the saved, verified snapshot values needed by the private selection.
     * @param array<mixed>|null $snapshot
     * @return array<int,array{name:string,photo:bool,optionCount:int}>
     */
    private static function approvedProductSummaries(?array $snapshot): array
    {
        $products = $snapshot['products'] ?? null;
        if (!is_array($products)) {
            return [];
        }
        $summaries = [];
        foreach (array_keys($products) as $key) {
            $row = $products[$key];
            if (!is_array($row) || !is_int($row['id'] ?? null)
                || !is_string($row['name'] ?? null) || !is_array($row['options'] ?? null)) {
                throw new StoreCatalogPublicationConflict('The stored Store catalog publication could not be verified.');
            }
            $summaries[$row['id']] = ['name' => $row['name'], 'photo' => ($row['photo'] ?? null) !== null,
                'optionCount' => count($row['options'])];
        }
        return $summaries;
    }

    /** @param array<mixed> $site
     * @param list<int> $ids
     * @param array<mixed>|null $publication
     * @return list<array<mixed>>
     */
    private function selection(array $site, array $ids, ?array $publication): array
    {
        $rows = [];
        foreach ($this->sourceRows($site, $ids) as $row) { $rows[(int) $row['id']] = $row; }
        $approved = $publication === null ? null : StoreCatalogPublicationSnapshot::decode($publication['snapshot_json'], $publication['snapshot_sha256']);
        $old = self::approvedProductSummaries($approved);
        $result = [];
        foreach ($ids as $id) {
            if (isset($rows[$id])) { $result[] = $this->candidate($rows[$id]); }
            elseif (isset($old[$id])) {
                $result[] = ['id' => $id, 'name' => $old[$id]['name'], 'revision' => 0, 'photo' => $old[$id]['photo'],
                    'optionCount' => $old[$id]['optionCount'], 'eligible' => false,
                    'issue' => 'This saved product no longer exists. Remove it before reviewing a replacement, or withdraw the current catalog.'];
            } else { throw new DomainException('A selected product is not available on this website.', 404); }
        }
        return $result;
    }

    /** @param array<mixed> $site
     * @param list<int> $ids
     * @return array{snapshot:array<mixed>,json:string,fingerprint:string,media:array<string,array{sha256:string,extension:string,mime:string,bytes:string}>}
     */
    private function source(array $site, int $customer, int $service, int $actor, array $ids, int $revision, string $lock = ''): array
    {
        $rows = $this->sourceRows($site, $ids, $lock);
        if (array_map('intval', array_column($rows, 'id')) !== $ids) { throw new DomainException('A selected product is not available on this website.', 404); }
        $products = []; $versions = []; $media = []; $mediaBytes = 0; $optionTotal = 0;
        $mediaReader = new StoreCatalogPublicationMedia($this->app);
        foreach ($rows as $row) {
            if ((int) $row['available'] !== 1) { throw new StoreCatalogPublicationValidation('Choose available saved products before reviewing a public catalog.'); }
            $id = (int) $row['id'];
            $options = $this->query('SELECT id,name,revision FROM website_store_variants WHERE website_id=:website AND product_id=:product
                AND available=1 ORDER BY id LIMIT ' . (StoreCatalogPublicationSnapshot::MAX_OPTIONS_PER_PRODUCT + 1) . $lock,
                ['website' => (int) $site['id'], 'product' => $id])->fetchAll(PDO::FETCH_ASSOC);
            if (count($options) > StoreCatalogPublicationSnapshot::MAX_OPTIONS_PER_PRODUCT) { throw new StoreCatalogPublicationValidation('A selected product has more than 100 available options. No partial catalog was prepared.'); }
            $optionTotal += count($options);
            if ($optionTotal > StoreCatalogPublicationSnapshot::MAX_OPTIONS) { throw new StoreCatalogPublicationValidation('Choose products with at most 500 available options in total.'); }
            if (!is_string($row['price_usd'])) { throw new StoreCatalogPublicationValidation('The saved USD price could not be verified exactly.'); }
            try { $price = UsdAmount::decimal($row['price_usd'], 'USD'); }
            catch (\RuntimeException $error) { throw new StoreCatalogPublicationValidation('The saved USD price could not be verified exactly.', 0, $error); }
            $optionValues = []; $optionVersions = [];
            foreach ($options as $option) {
                $optionValues[] = ['id' => (int) $option['id'], 'name' => (string) $option['name']];
                $optionVersions[] = ['id' => (int) $option['id'], 'revision' => $this->sourceRevision($option['revision'])];
            }
            $photo = null; $photoBinding = null;
            if ($row['image_asset_id'] !== null) {
                $asset = filter_var($row['image_asset_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($asset === false) { throw new StoreCatalogPublicationValidation('The saved product photo binding could not be verified.'); }
                $path = $this->query('SELECT public_path FROM website_assets WHERE id=:asset AND website_id=:website' . $lock,
                    ['asset' => $asset, 'website' => (int) $site['id']])->fetchColumn();
                if (!is_string($path)) { throw new StoreCatalogPublicationValidation('Choose a photo owned by this website before reviewing.'); }
                $image = $mediaReader->snapshot($asset, (int) $site['id'], $service, $lock);
                $key = $image['sha256'] . '.' . $image['extension'];
                if (!isset($media[$key])) { $mediaBytes += strlen($image['bytes']); $media[$key] = $image; }
                if ($mediaBytes > StoreCatalogPublicationMedia::MAX_TOTAL_BYTES) { throw new StoreCatalogPublicationValidation('Choose photos with at most 16 MiB of distinct image bytes in total.'); }
                $photo = ['sha256' => $image['sha256'], 'extension' => $image['extension'], 'alt' => (string) $row['image_alt_text']];
                $photoBinding = ['asset' => $asset, 'pathSha256' => hash('sha256', $path), 'sha256' => $image['sha256']];
            }
            $products[] = ['id' => $id, 'name' => (string) $row['name'], 'description' => (string) $row['description'],
                'currency' => 'USD', 'price' => $price, 'options' => $optionValues, 'photo' => $photo];
            $versions[] = ['id' => $id, 'revision' => $this->sourceRevision($row['revision']), 'options' => $optionVersions, 'photo' => $photoBinding];
        }
        $snapshot = ['schema' => 1, 'site' => ['name' => (string) $site['name'], 'accent' => ForumWorkspaceRules::themeAccent($site['theme_json'])], 'products' => $products];
        $json = StoreCatalogPublicationSnapshot::encode($snapshot);
        $binding = json_encode(['customer' => $customer, 'service' => $service, 'website' => (int) $site['id'], 'actor' => $actor,
            'expectedRevision' => $revision, 'versions' => $versions, 'snapshotSha256' => hash('sha256', $json)], JSON_THROW_ON_ERROR);
        return ['snapshot' => $snapshot, 'json' => $json, 'fingerprint' => hash('sha256', $binding), 'media' => $media];
    }

    /** @param array<mixed> $site
     * @param array<mixed>|null $row
     * @param array{snapshot:array<mixed>,json:string,fingerprint:string,media:array<string,array{sha256:string,extension:string,mime:string,bytes:string}>} $source
     * @param list<int> $ids
     * @return array<mixed>
     */
    private function reviewDto(array $site, int $service, ?array $row, array $source, array $ids, int $revision): array
    {
        return $this->context($site, $service) + ['publication' => $row === null ? null : $this->ownerPublication($site, $row), 'ids' => $ids,
            'expectedRevision' => $revision, 'fingerprint' => $source['fingerprint'], 'snapshot' => $source['snapshot']];
    }

    /**
     * Both sources are the exact saved/reviewed catalog contents, not the mutable
     * product list. Null means the previous public snapshot could not be verified.
     * @param array<mixed> $publication
     * @param array<mixed> $proposed
     * @return array{
     *     prices:list<array{id:int,name:string,published:string,proposed:string}>,
     *     membership:array{added:list<array{id:int,name:string}>,removed:list<string>},
     *     names:list<array{id:int,previous:string,current:string}>,
     *     options:list<array{id:int,name:string,renamed:list<array{previous:string,current:string}>,added:list<string>,removed:list<string>}>
     * }|null
     */
    private function comparePublishedCatalog(array $publication, array $proposed): ?array
    {
        $published = StoreCatalogPublicationSnapshot::decode($publication['snapshot_json'] ?? null, $publication['snapshot_sha256'] ?? null);
        if ($published === null) {
            return null;
        }
        /** @var list<array{id:int,name:string,price:string,options:list<array{id:int,name:string}>}> $oldProducts */
        $oldProducts = $published['products'];
        /** @var list<array{id:int,name:string,price:string,options:list<array{id:int,name:string}>}> $newProducts */
        $newProducts = $proposed['products'];
        $previous = array_column($oldProducts, null, 'id');
        $proposedIds = array_fill_keys(array_column($newProducts, 'id'), true);
        $prices = $added = $removed = $options = $names = [];
        foreach ($newProducts as $product) {
            $old = $previous[$product['id']] ?? null;
            if ($old === null) {
                $added[] = ['id'=>$product['id'], 'name'=>$product['name']];
                continue;
            }
            if ($old['name'] !== $product['name']) {
                $names[] = ['id'=>$product['id'], 'previous'=>$old['name'], 'current'=>$product['name']];
            }
            if ($old['price'] !== $product['price']) {
                $prices[] = ['id'=>$product['id'], 'name'=>$product['name'], 'published'=>$old['price'], 'proposed'=>$product['price']];
            }
            $optionChanges = $this->comparePublishedOptions($old['options'], $product['options']);
            if ($optionChanges !== null) {
                $options[] = ['id'=>$product['id'], 'name'=>$product['name']] + $optionChanges;
            }
        }
        foreach ($oldProducts as $product) {
            if (!isset($proposedIds[$product['id']])) {
                $removed[] = $product['name'];
            }
        }
        return ['prices'=>$prices, 'membership'=>['added'=>$added, 'removed'=>$removed], 'options'=>$options, 'names'=>$names];
    }

    /**
     * @param list<array{id:int,name:string}> $published
     * @param list<array{id:int,name:string}> $proposed
     * @return array{renamed:list<array{previous:string,current:string}>,added:list<string>,removed:list<string>}|null
     */
    private function comparePublishedOptions(array $published, array $proposed): ?array
    {
        $previousNames = array_column($published, 'name', 'id');
        $currentNames = array_column($proposed, 'name', 'id');
        $renamed = $added = $removed = [];
        foreach ($currentNames as $id => $name) {
            if (!isset($previousNames[$id])) {
                $added[] = $name;
            } elseif ($previousNames[$id] !== $name) {
                $renamed[] = ['previous'=>$previousNames[$id], 'current'=>$name];
            }
        }
        foreach ($previousNames as $id => $name) {
            if (!isset($currentNames[$id])) {
                $removed[] = $name;
            }
        }
        return $renamed === [] && $added === [] && $removed === []
            ? null : ['renamed'=>$renamed, 'added'=>$added, 'removed'=>$removed];
    }

    private function changed(PDOStatement $statement): void
    {
        if ($statement->rowCount() !== 1) { throw new StoreCatalogPublicationConflict('The Store catalog publication changed. Review it again.'); }
    }

    private function sourceRevision(mixed $value): int
    {
        $revision = (is_int($value) || is_string($value))
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => PHP_INT_MAX]]) : false;
        if ($revision === false) { throw new StoreCatalogPublicationConflict('The saved Store catalog versions could not be verified. Reopen the workspace.'); }
        return $revision;
    }

    /** @param array<string,int|string|null> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->app->db()->prepare($sql);
        foreach ($params as $name => $value) { $statement->bindValue($name, $value, $value === null ? PDO::PARAM_NULL : ($name === 'content' ? PDO::PARAM_LOB : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR))); }
        $statement->execute();
        return $statement;
    }
}
