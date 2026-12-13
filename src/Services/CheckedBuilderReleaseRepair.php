<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

final class CheckedBuilderReleaseRepair
{
    public function __construct(private readonly Application $app) {}

    /**
     * Stage missing rows from a verified same-site backup inside the restore worker's transaction.
     * The caller authorizes the restore, verifies the stored backup digest and commits its audit
     * with these inserts. The owner can select the staged release through the existing rollback.
     *
     * @param array<mixed> $snapshot
     */
    public function repair(int $serviceId, array $snapshot): void
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!$pdo->inTransaction() || !in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Checked release repair requires the restore transaction.');
        }
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        $siteLock = $pdo->prepare('SELECT w.id FROM websites w JOIN services s ON s.id = w.service_id
            JOIN plans p ON p.id = s.plan_id WHERE s.id = :service AND s.service_type = \'website_hosting\'' . $lock);
        $siteLock->execute(['service' => $serviceId]);
        $site = self::lockedWebsiteId($siteLock->fetchColumn());
        $domainLock = $pdo->prepare('SELECT id FROM domains WHERE service_id = :service AND is_primary = 1' . $lock);
        $domainLock->execute(['service' => $serviceId]);
        $domainLock->fetchAll(PDO::FETCH_COLUMN);
        $selectionLock = $pdo->prepare('SELECT selected_release_id FROM website_redirect_drafts WHERE website_id = :website' . $lock);
        $selectionLock->execute(['website' => $site]);
        $selected = self::selectedReleaseId($selectionLock->fetchColumn());
        $pageLock = $pdo->prepare('SELECT id FROM website_pages WHERE website_id = :website ORDER BY id' . $lock);
        $pageLock->execute(['website' => $site]);
        $pageLock->fetchAll(PDO::FETCH_COLUMN);

        $release = (new CheckedBuilderReleaseBackup($this->app))->validate($serviceId, $snapshot);
        if ($release['website_id'] !== $site) {
            throw new RuntimeException('The checked release backup belongs to a different website.');
        }
        if (is_string($selected) && strtolower($selected) === $release['id']) {
            throw new RuntimeException('Select a different release or withdraw before repairing this checked release.');
        }
        $artifactRow = $pdo->prepare('SELECT payload_json, draft_json, actor_user_id, created_at FROM website_builder_releases
            WHERE website_id = :website AND id = :id' . $lock);
        $artifactRow->execute(['website' => $site, 'id' => $release['id']]);
        $artifact = $artifactRow->fetch(PDO::FETCH_ASSOC);
        if ($artifact !== false && ($artifact['payload_json'] !== $release['payload_json'] || $artifact['draft_json'] !== $release['draft_json']
            || (int) $artifact['actor_user_id'] !== $release['actor_user_id'] || $artifact['created_at'] !== $release['created_at'])) {
            throw new RuntimeException('An existing checked release conflicts with the backup.');
        }

        $pageById = $pdo->prepare('SELECT website_id, created_at FROM website_pages WHERE id = :id' . $lock);
        $pageOccupant = $pdo->prepare('SELECT id FROM website_pages WHERE website_id = :website AND id <> :id
            AND (slug IN (:slug, :directory_slug) OR (is_homepage = 1 AND is_homepage = :home))' . $lock);
        $revisionById = $pdo->prepare('SELECT page_id, revision_number, content_json, created_at FROM website_page_revisions
            WHERE id = :id' . $lock);
        $revisionOccupant = $pdo->prepare('SELECT id FROM website_page_revisions WHERE page_id = :page
            AND revision_number = :number AND id <> :id' . $lock);
        // An already linked, missing revision must not silently regain editor or form authority.
        $revisionLinks = $pdo->prepare('SELECT id FROM website_pages
            WHERE current_revision_id = :current_id OR published_revision_id = :published_id' . $lock);
        $orphanRevisions = $pdo->prepare('SELECT id FROM website_page_revisions WHERE page_id = :page' . $lock);
        $orphanReceipts = $pdo->prepare('SELECT id FROM website_form_submissions WHERE page_id = :page' . $lock);
        $missingPages = [];
        $missingRevisions = [];
        foreach ($release['source'] as $source) {
            $pageById->execute(['id' => $source['page_id']]);
            $page = $pageById->fetch(PDO::FETCH_ASSOC);
            if ($page !== false && ((int) $page['website_id'] !== $site || $page['created_at'] !== $source['page_created_at'])) {
                throw new RuntimeException('A Builder page identifier conflicts with the backup.');
            }
            $pageOccupant->execute(['website' => $site, 'id' => $source['page_id'], 'slug' => $source['slug'],
                'directory_slug' => $source['slug'] === '/' ? '/' : $source['slug'] . '/', 'home' => $source['is_homepage']]);
            if ($pageOccupant->fetchColumn() !== false) {
                throw new RuntimeException('A Builder page address or homepage conflicts with the backup.');
            }
            $revisionById->execute(['id' => $source['revision_id']]);
            $revision = $revisionById->fetch(PDO::FETCH_ASSOC);
            if ($revision !== false && ((int) $revision['page_id'] !== $source['page_id'] || (int) $revision['revision_number'] !== $source['revision_number']
                || $revision['content_json'] !== $source['content_json'] || $revision['created_at'] !== $source['revision_created_at'])) {
                throw new RuntimeException('A Builder revision identifier conflicts with the backup.');
            }
            $revisionOccupant->execute(['page' => $source['page_id'], 'number' => $source['revision_number'], 'id' => $source['revision_id']]);
            if ($revisionOccupant->fetchColumn() !== false) {
                throw new RuntimeException('A Builder revision number conflicts with the backup.');
            }
            if ($page === false) {
                foreach ([$orphanRevisions, $orphanReceipts] as $dependents) {
                    $dependents->execute(['page' => $source['page_id']]);
                    if ($dependents->fetchColumn() !== false) {
                        throw new RuntimeException('A missing Builder page still has linked revisions or receipts.');
                    }
                }
                $missingPages[] = $source;
            }
            if ($revision === false) {
                $revisionLinks->execute(['current_id' => $source['revision_id'], 'published_id' => $source['revision_id']]);
                if ($revisionLinks->fetchColumn() !== false) {
                    throw new RuntimeException('A missing Builder revision is still linked by a live page.');
                }
                $missingRevisions[] = $source;
            }
        }

        $insertPage = $pdo->prepare('INSERT INTO website_pages
            (id, website_id, title, slug, seo_title, seo_description, is_homepage, current_revision_id, published_revision_id, is_published, created_at, updated_at)
            VALUES (:id, :website, :title, :slug, :seo_title, :seo_description, :home, NULL, NULL, 0, :created_at, NOW())');
        foreach ($missingPages as $source) {
            $insertPage->execute(['id' => $source['page_id'], 'website' => $site, 'title' => $source['title'], 'slug' => $source['slug'],
                'seo_title' => $source['seo_title'], 'seo_description' => $source['seo_description'], 'home' => $source['is_homepage'],
                'created_at' => $source['page_created_at']]);
        }
        $insertRevision = $pdo->prepare('INSERT INTO website_page_revisions (id, page_id, revision_number, content_json, created_at)
            VALUES (:id, :page, :number, :content, :created_at)');
        foreach ($missingRevisions as $source) {
            $insertRevision->execute(['id' => $source['revision_id'], 'page' => $source['page_id'],
                'number' => $source['revision_number'], 'content' => $source['content_json'], 'created_at' => $source['revision_created_at']]);
        }
        if ($artifact === false) {
            $insertArtifact = $pdo->prepare('INSERT INTO website_builder_releases (id, website_id, payload_json, draft_json, actor_user_id, created_at)
                VALUES (:id, :website, :payload, :draft, :actor, :created_at)');
            $insertArtifact->execute(['id' => $release['id'], 'website' => $site, 'payload' => $release['payload_json'],
                'draft' => $release['draft_json'], 'actor' => $release['actor_user_id'], 'created_at' => $release['created_at']]);
        }
    }

    private static function lockedWebsiteId(mixed $id): int
    {
        if ((!is_int($id) && !is_string($id)) || (int) $id < 1) {
            throw new RuntimeException('Checked release repair website is unavailable.');
        }
        return (int) $id;
    }

    private static function selectedReleaseId(mixed $id): ?string
    {
        return is_string($id) ? $id : null;
    }
}
