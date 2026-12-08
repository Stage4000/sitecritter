<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use InvalidArgumentException;
use PDO;
use PDOStatement;

/** Explicit owner approval selects immutable public opening messages, never mutable private discussions. */
final class ForumPublicationService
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
        $search = ForumWorkspaceRules::text($search, 120, 'Search opening-message titles with up to 120 characters.', false, false);
        if ($before !== null && $before < 1) { throw new InvalidArgumentException('Choose a valid opening-message page.'); }
        $publication = $this->publicationRow((int) $site['id'], $customer, $service);
        $metadata = $publication === null ? null : $this->metadata($publication);
        if (!$this->canPrepare($site)) {
            if ($publication === null) { throw new DomainException('Forum publication is unavailable for this website.', 404); }
            return $this->context($site, $service) + ['publication' => $metadata, 'candidates' => [], 'nextBefore' => null,
                'before' => $before, 'search' => $search, 'selection' => []];
        }
        $ids = $selectedIds === null ? ($metadata['threadIds'] ?? []) : $this->ids($selectedIds);
        $selection = $this->selection($site, $ids, $publication);
        $params = ['website' => (int) $site['id']];
        $where = 'c.website_id=:website AND c.is_archived=0';
        if ($before !== null) { $where .= ' AND t.id < :before'; $params['before'] = $before; }
        if ($search !== '') {
            $where .= " AND LOWER(t.title) LIKE LOWER(:search) ESCAPE '!'";
            $params['search'] = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        $rows = $this->query('SELECT t.id,t.title,t.revision,t.is_locked,c.id AS category_id,c.name AS category_name
            FROM forum_threads t INNER JOIN forum_categories c ON c.id=t.category_id WHERE ' . $where
            . ' ORDER BY t.id DESC LIMIT ' . (self::PAGE_SIZE + 1), $params)->fetchAll(PDO::FETCH_ASSOC);
        $hasOlder = count($rows) > self::PAGE_SIZE;
        $candidates = array_map($this->candidate(...), array_slice($rows, 0, self::PAGE_SIZE));
        return $this->context($site, $service) + ['publication' => $metadata, 'candidates' => $candidates,
            'nextBefore' => $hasOlder ? $candidates[self::PAGE_SIZE - 1]['id'] : null,
            'before' => $before, 'search' => $search, 'selection' => $selection];
    }

    /** Explicit POST preparation can create private metadata, but never public content.
     * @param array<mixed> $ids
     * @return array<mixed>
     */
    public function review(int $customer, int $service, int $actor, array $ids, int $expectedRevision): array
    {
        $ids = $this->ids($ids, true);
        $this->revision($expectedRevision);
        return ForumPublicationTransaction::run($this->app->db()->pdo(), function (string $lock) use ($customer, $service, $actor, $ids, $expectedRevision): array {
            $site = $this->owned($customer, $service, $actor, $lock);
            $row = $this->publicationRow((int) $site['id'], $customer, $service, $lock);
            $this->expect($row, $expectedRevision);
            // Validate the complete selection before creating even a private key.
            $review = $this->source($site, $customer, $service, $actor, $ids, $expectedRevision, $lock);
            if ($row === null) {
                $now = gmdate('Y-m-d H:i:s');
                $this->query('INSERT INTO forum_publications
                    (website_id,service_id,customer_id,public_key,revision,state,last_operation,last_expected_revision,last_actor_user_id,created_at,updated_at)
                    VALUES (:website,:service,:customer,:key,0,\'private\',\'prepare\',0,:actor,:created,:updated)',
                    ['website' => (int) $site['id'], 'service' => $service, 'customer' => $customer, 'key' => bin2hex(random_bytes(16)),
                        'actor' => $actor, 'created' => $now, 'updated' => $now]);
                $row = $this->requiredRow((int) $site['id'], $customer, $service, $lock);
                $this->app->audit()->log($actor, 'forum.publication_prepared', 'website', (int) $site['id'], ['revision' => 0]);
            }
            return $this->reviewDto($site, $service, $row, $review, $ids, $expectedRevision);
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
        if (!$confirmed) { throw new InvalidArgumentException('Confirm that the reviewed opening messages may be read publicly.'); }
        if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) { throw new ForumPublicationConflict('Review this selection again before publishing.'); }
        return ForumPublicationTransaction::run($this->app->db()->pdo(), function (string $lock) use ($customer, $service, $actor, $ids, $expectedRevision, $fingerprint): array {
            $site = $this->owned($customer, $service, $actor, $lock);
            if (!$this->canPublish($site)) { throw new DomainException('Publishing is unavailable while this website is inactive or held.', 404); }
            $row = $this->publicationRow((int) $site['id'], $customer, $service, $lock);
            if ($row === null) { throw new ForumPublicationConflict('Review this selection before publishing.'); }
            try { $source = $this->source($site, $customer, $service, $actor, $ids, $expectedRevision, $lock); }
            catch (InvalidArgumentException $error) { throw new ForumPublicationConflict('The selected Forum messages changed. Review them again.', 0, $error); }
            if (!hash_equals($source['fingerprint'], $fingerprint)) { throw new ForumPublicationConflict('The selected Forum messages changed. Review them again.'); }
            if ($this->replay($row, 'publish', $expectedRevision, $actor) && $row['last_fingerprint'] === $fingerprint
                && $row['state'] === 'published' && $this->metadata($row)['threadIds'] === $ids
                && is_string($row['snapshot_sha256']) && hash_equals($row['snapshot_sha256'], hash('sha256', $source['json']))) {
                return $this->metadata($row);
            }
            $this->expect($row, $expectedRevision);
            $now = gmdate('Y-m-d H:i:s');
            $sha = hash('sha256', $source['json']);
            $this->changed($this->query('UPDATE forum_publications SET revision=revision+1,state=\'published\',snapshot_json=:snapshot,
                snapshot_sha256=:sha,last_operation=\'publish\',last_expected_revision=:expected,last_fingerprint=:fingerprint,
                last_actor_user_id=:actor,updated_at=:updated,published_at=:published,withdrawn_at=NULL
                WHERE website_id=:website AND service_id=:service AND customer_id=:customer AND revision=:revision',
                ['snapshot' => $source['json'], 'sha' => $sha, 'expected' => $expectedRevision, 'fingerprint' => $fingerprint,
                    'actor' => $actor, 'updated' => $now, 'published' => $now, 'website' => (int) $site['id'], 'service' => $service,
                    'customer' => $customer, 'revision' => $expectedRevision]));
            $this->app->audit()->log($actor, 'forum.publication_published', 'website', (int) $site['id'],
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
        if (!$confirmed) { throw new InvalidArgumentException('Confirm that public Forum reading should be withdrawn.'); }
        return ForumPublicationTransaction::run($this->app->db()->pdo(), function (string $lock) use ($customer, $service, $actor, $expectedRevision): array {
            $site = $this->owned($customer, $service, $actor, $lock, true);
            $row = $this->requiredRow((int) $site['id'], $customer, $service, $lock);
            if ($this->replay($row, 'withdraw', $expectedRevision, $actor) && $row['state'] === 'withdrawn'
                && $row['snapshot_json'] === null && $row['snapshot_sha256'] === null) { return $this->metadata($row); }
            $this->expect($row, $expectedRevision);
            if ($row['state'] !== 'published') { throw new ForumPublicationConflict('There is no current public Forum selection to withdraw.'); }
            $now = gmdate('Y-m-d H:i:s');
            $this->changed($this->query('UPDATE forum_publications SET revision=revision+1,state=\'withdrawn\',snapshot_json=NULL,
                snapshot_sha256=NULL,last_operation=\'withdraw\',last_expected_revision=:expected,last_fingerprint=NULL,
                last_actor_user_id=:actor,updated_at=:updated,published_at=NULL,withdrawn_at=:withdrawn
                WHERE website_id=:website AND service_id=:service AND customer_id=:customer AND revision=:revision',
                ['expected' => $expectedRevision, 'actor' => $actor, 'updated' => $now, 'withdrawn' => $now,
                    'website' => (int) $site['id'], 'service' => $service, 'customer' => $customer, 'revision' => $expectedRevision]));
            $this->app->audit()->log($actor, 'forum.publication_withdrawn', 'website', (int) $site['id'],
                ['revision' => $expectedRevision + 1, 'previous_revision' => $expectedRevision]);
            return $this->metadata($this->requiredRow((int) $site['id'], $customer, $service, $lock));
        });
    }

    /** @return array<mixed>|null */
    public function publicReading(string $key): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) { return null; }
        $row = $this->query('SELECT publication.* FROM forum_publications publication
            INNER JOIN websites w ON w.id=publication.website_id AND w.service_id=publication.service_id
            INNER JOIN services s ON s.id=w.service_id AND s.customer_id=publication.customer_id
            INNER JOIN plans plan ON plan.id=s.plan_id
            WHERE publication.public_key=:key AND publication.state=\'published\' AND ' . PaidAccessWebsite::ELIGIBLE,
            ['key' => $key])->fetch(PDO::FETCH_ASSOC);
        if ($row === false || (int) $row['revision'] < 1 || $row['last_operation'] !== 'publish'
            || (int) $row['last_expected_revision'] !== (int) $row['revision'] - 1
            || !is_string($row['last_fingerprint']) || preg_match('/^[a-f0-9]{64}$/D', $row['last_fingerprint']) !== 1
            || !is_string($row['published_at']) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $row['published_at']) !== 1
            || $row['withdrawn_at'] !== null) { return null; }
        $published = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $row['published_at'], new \DateTimeZone('UTC'));
        if ($published === false || $published->format('Y-m-d H:i:s') !== $row['published_at']) { return null; }
        $snapshot = ForumPublicationSnapshot::decode($row['snapshot_json'], $row['snapshot_sha256']);
        if ($snapshot === null) { return null; }
        try { return ['publication' => $this->metadata($row), 'snapshot' => $snapshot]; }
        catch (ForumPublicationConflict) { return null; }
    }

    /** @return array<mixed> */
    private function owned(int $customer, int $service, int $actor, string $lock = '', bool $withdraw = false): array
    {
        if ($customer < 1 || $service < 1 || $actor < 1) { throw new DomainException('Forum publication is unavailable.', 404); }
        try { PaidAccessActor::requireCurrent($this->app->db()->pdo(), $actor, $customer, $lock); }
        catch (DomainException $error) { throw new DomainException('Forum publication is unavailable for this account.', 404, $error); }
        $scope = $withdraw ? '' : ' AND plan.builder_enabled<>0 AND w.builder_enrolled=1';
        $site = $this->query('SELECT w.id,w.name,w.theme_json,w.builder_enrolled,s.status,s.parent_hold_service_id,plan.builder_enabled
            FROM websites w INNER JOIN services s ON s.id=w.service_id INNER JOIN plans plan ON plan.id=s.plan_id
            WHERE s.id=:service AND s.customer_id=:customer AND s.service_type=\'website_hosting\'' . $scope . $lock,
            ['service' => $service, 'customer' => $customer])->fetch(PDO::FETCH_ASSOC);
        if ($site === false) { throw new DomainException('Forum publication is unavailable for this website.', 404); }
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
                ? 'Builder access is no longer enabled. You can still withdraw the existing public Forum selection.'
                : ($this->canPublish($site) ? null : 'Public reading is paused while this website is inactive or held. You can still review privately or withdraw an existing publication.')];
    }

    /** @return array<mixed>|null */
    private function publicationRow(int $website, int $customer, int $service, string $lock = ''): ?array
    {
        $row = $this->query('SELECT * FROM forum_publications WHERE website_id=:website' . $lock, ['website' => $website])->fetch(PDO::FETCH_ASSOC);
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
            ?? throw new ForumPublicationConflict('Review this Forum selection before changing its publication.');
    }

    /** @param array<mixed> $row
     * @return array<mixed>
     */
    private function metadata(array $row): array
    {
        if (!is_string($row['public_key']) || preg_match('/^[a-f0-9]{32}$/D', $row['public_key']) !== 1
            || !in_array($row['state'], ['private', 'published', 'withdrawn'], true)
            || (!is_int($row['revision']) && (!is_string($row['revision']) || preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $row['revision']) !== 1))
            || (int) $row['revision'] < 0 || (int) $row['revision'] > self::MAX_REVISION) {
            throw new ForumPublicationConflict('The stored Forum publication could not be verified.');
        }
        $snapshot = $row['state'] === 'published' ? ForumPublicationSnapshot::decode($row['snapshot_json'], $row['snapshot_sha256']) : null;
        return ['key' => $row['public_key'], 'revision' => (int) $row['revision'], 'state' => $row['state'],
            'publishedAt' => $row['state'] === 'published' && is_string($row['published_at']) ? $row['published_at'] : null,
            'threadIds' => $snapshot === null ? [] : array_column($snapshot['threads'], 'id')];
    }

    /** @param array<mixed>|null $row */
    private function expect(?array $row, int $expected): void
    {
        if (($row === null ? 0 : $this->metadata($row)['revision']) !== $expected) {
            throw new ForumPublicationConflict('The Forum publication changed. Open its current workspace and review again.');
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
        if ($revision < 0 || $revision >= self::MAX_REVISION) { throw new ForumPublicationConflict('Open the current Forum publication before continuing.'); }
    }

    /** @param array<mixed> $values
     * @return list<int>
     */
    private function ids(array $values, bool $required = false): array
    {
        if (!array_is_list($values) || count($values) > ForumPublicationSnapshot::MAX_THREADS || ($required && $values === [])) {
            throw new InvalidArgumentException('Choose between 1 and 50 opening messages for public reading.');
        }
        $ids = [];
        foreach ($values as $value) {
            $id = (is_int($value) || (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value)))
                ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($id === false) { throw new InvalidArgumentException('Choose saved opening messages from this website.'); }
            if (isset($ids[$id])) { throw new InvalidArgumentException('Choose each opening message only once.'); }
            $ids[$id] = $id;
        }
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    /** @param array<mixed> $row
     * @return array<mixed>
     */
    private function candidate(array $row): array
    {
        return ['id' => (int) $row['id'], 'title' => (string) $row['title'], 'revision' => (int) $row['revision'],
            'locked' => (bool) $row['is_locked'], 'categoryId' => (int) $row['category_id'], 'categoryName' => (string) $row['category_name']];
    }

    /** @param array<mixed> $site
     * @param list<int> $ids
     * @return list<array<mixed>>
     */
    private function sourceRows(array $site, array $ids, string $lock = ''): array
    {
        if ($ids === []) { return []; }
        $params = ['website' => (int) $site['id']];
        $placeholders = [];
        foreach ($ids as $i => $id) { $placeholders[] = ':thread' . $i; $params['thread' . $i] = $id; }
        return array_values($this->query('SELECT t.id,t.title,t.body_text,t.revision,t.is_locked,c.id AS category_id,c.name AS category_name,
            c.description,c.revision AS category_revision,c.is_archived FROM forum_threads t
            INNER JOIN forum_categories c ON c.id=t.category_id WHERE c.website_id=:website AND t.id IN ('
            . implode(',', $placeholders) . ') ORDER BY t.id' . $lock, $params)->fetchAll(PDO::FETCH_ASSOC));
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
        $approved = $publication === null ? null : ForumPublicationSnapshot::decode($publication['snapshot_json'], $publication['snapshot_sha256']);
        $old = [];
        foreach ($approved['threads'] ?? [] as $thread) { $old[$thread['id']] = $thread; }
        $result = [];
        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $row = $rows[$id];
                $active = !(bool) $row['is_archived'];
                $result[] = $this->candidate($row) + ['eligible' => $active, 'issue' => $active ? null : 'This category is archived. Remove its opening message or restore the category before reviewing.'];
            } elseif (isset($old[$id])) {
                // A removed formerly approved message is still visible as a selection issue, so withdrawal stays clear.
                $result[] = ['id' => $id, 'title' => $old[$id]['title'], 'categoryId' => $old[$id]['categoryId'],
                    'categoryName' => '', 'revision' => 0, 'locked' => false, 'eligible' => false,
                    'issue' => 'This saved opening message is no longer available. Remove it before reviewing a new selection.'];
            } else {
                throw new DomainException('A selected opening message is not available on this website.', 404);
            }
        }
        return $result;
    }

    /** @param array<mixed> $site
     * @param list<int> $ids
     * @return array{snapshot:array<mixed>,json:string,fingerprint:string}
     */
    private function source(array $site, int $customer, int $service, int $actor, array $ids, int $revision, string $lock = ''): array
    {
        $rows = $this->sourceRows($site, $ids, $lock);
        if (array_column($rows, 'id') !== $ids && array_map('intval', array_column($rows, 'id')) !== $ids) {
            throw new DomainException('A selected opening message is not available on this website.', 404);
        }
        $categories = [];
        $threads = [];
        $versions = [];
        foreach ($rows as $row) {
            if ((bool) $row['is_archived']) { throw new InvalidArgumentException('Choose opening messages in active categories before reviewing publication.'); }
            $category = (int) $row['category_id'];
            $categories[$category] = ['id' => $category, 'name' => (string) $row['category_name'], 'description' => (string) $row['description']];
            $threads[] = ['id' => (int) $row['id'], 'categoryId' => $category, 'title' => (string) $row['title'], 'body' => (string) $row['body_text']];
            $versions[] = ['thread' => (int) $row['id'], 'revision' => $this->sourceRevision($row['revision']),
                'category' => $category, 'categoryRevision' => $this->sourceRevision($row['category_revision'])];
        }
        ksort($categories, SORT_NUMERIC);
        $storedTheme = is_string($site['theme_json']) ? json_decode($site['theme_json'], true) : null;
        $savedTheme = (new BuilderSiteSettings())->hydrate(is_array($storedTheme) ? $storedTheme : null);
        $fontPair = BuilderTypography::normalize($savedTheme['font_pair'] ?? null);
        $publicSite = ['name' => (string) $site['name'], 'accent' => ForumWorkspaceRules::themeAccent($site['theme_json'])];
        if ($fontPair !== 'original') { $publicSite['fontPair'] = $fontPair; }
        $snapshot = ['schema' => $fontPair === 'original' ? 1 : 2, 'site' => $publicSite,
            'categories' => array_values($categories), 'threads' => $threads];
        $json = ForumPublicationSnapshot::encode($snapshot);
        $binding = json_encode(['customer' => $customer, 'service' => $service, 'website' => (int) $site['id'], 'actor' => $actor,
            'expectedRevision' => $revision, 'versions' => $versions, 'snapshotSha256' => hash('sha256', $json)], JSON_THROW_ON_ERROR);
        return ['snapshot' => $snapshot, 'json' => $json, 'fingerprint' => hash('sha256', $binding)];
    }

    /** @param array<mixed> $site
     * @param array<mixed>|null $row
     * @param array{snapshot:array<mixed>,json:string,fingerprint:string} $source
     * @param list<int> $ids
     * @return array<mixed>
     */
    private function reviewDto(array $site, int $service, ?array $row, array $source, array $ids, int $revision): array
    {
        return $this->context($site, $service) + ['publication' => $row === null ? null : $this->metadata($row), 'ids' => $ids,
            'expectedRevision' => $revision, 'fingerprint' => $source['fingerprint'], 'snapshot' => $source['snapshot']];
    }

    private function changed(PDOStatement $statement): void
    {
        if ($statement->rowCount() !== 1) { throw new ForumPublicationConflict('The Forum publication changed. Review it again.'); }
    }

    private function sourceRevision(mixed $value): int
    {
        $revision = (is_int($value) || is_string($value))
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_REVISION]]) : false;
        if ($revision === false) { throw new ForumPublicationConflict('The saved Forum versions could not be verified. Reopen the workspace.'); }
        return $revision;
    }

    /** @param array<string,int|string|null> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->app->db()->prepare($sql);
        foreach ($params as $name => $value) { $statement->bindValue($name, $value, $value === null ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR)); }
        $statement->execute();
        return $statement;
    }
}
