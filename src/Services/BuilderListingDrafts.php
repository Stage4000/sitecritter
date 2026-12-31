<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use App\View\BuilderSearchListings;
use DomainException;
use PDO;
use RuntimeException;

/**
 * Update the search text on a saved public draft. Preserve the exact block
 * document and advance the revision so an older full editor cannot clobber it.
 */
final class BuilderListingDrafts
{
    public function __construct(private readonly Application $app) {}

    /**
     * @param array{version:string,seo_title:mixed,seo_description:mixed}|null $change
     * @return array{outcome:string,previous:string,listing:array<string,string>}
     */
    public function listing(int $actor, int $customer, int $service, int $site, int $page, ?array $change): array
    {
        $pdo = $this->app->db()->pdo();
        return BuilderDraftTransaction::run($pdo, function () use ($pdo, $actor, $customer, $service, $site, $page, $change): array {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $lock);
            // PaidAccessActor already locks this author. Keep a current, shared
            // read of staff assignments so authors do not contend for exclusive
            // locks on the same role names before reaching their website.
            $roles = $pdo->prepare("SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id
                WHERE ur.user_id=? AND r.name IN ('support','support_agent')"
                . ($lock === '' ? '' : ' LOCK IN SHARE MODE'));
            $roles->execute([$actor]);
            if ($roles->fetchColumn() !== false) {
                throw new DomainException('Direct customer session required.');
            }
            $roles->closeCursor();

            $website = $pdo->prepare("SELECT w.id, w.theme_json FROM websites w
                JOIN services s ON s.id=w.service_id JOIN customers c ON c.id=s.customer_id
                JOIN plans p ON p.id=s.plan_id
                WHERE w.id=? AND s.id=? AND s.customer_id=? AND c.status='active'
                AND s.status='active' AND s.parent_hold_service_id IS NULL AND s.service_type='website_hosting'
                AND p.builder_enabled<>0 AND w.builder_enrolled=1" . $lock);
            $website->execute([$site, $service, $customer]);
            $saved = $website->fetch(PDO::FETCH_ASSOC);
            $website->closeCursor();
            if (!is_array($saved)) {
                throw new DomainException('Builder unavailable.');
            }
            $theme = (new BuilderSiteSettings())->hydrateStored($saved['theme_json'] ?? null);
            $row = self::page($pdo, $site, $page, $lock);
            $before = self::snapshot($site, $theme, $row);
            $this->app->managedContentPaths()->assertServicePages($service, [['slug' => $before['path']]]);
            $selected = CustomerSupportGrants::id($row['published_revision_id'] ?? null);
            $bindings = (array) $this->app->config('builder.release_bindings', []);
            $before['selected'] = isset($bindings[$service]) && (int) ($row['is_published'] ?? 0) === 1
                ? (string) $selected : '';
            if ($change === null) {
                return ['outcome' => 'read', 'previous' => '', 'listing' => $before];
            }

            $previous = $change['version'];
            if (!hash_equals($before['version'], $previous)) {
                return ['outcome' => 'conflict', 'previous' => $previous, 'listing' => $before];
            }
            $fields = self::values($before, $change);
            if ($before['title'] === $fields['title'] && $before['description'] === $fields['description']) {
                return ['outcome' => 'unchanged', 'previous' => $previous, 'listing' => $before];
            }

            $revision = self::revise($pdo, $site, $page, $before['revision'], $fields);
            $event = $pdo->prepare('INSERT INTO service_events (service_id,event_type,message,created_at) VALUES (?,?,?,NOW())');
            $event->execute([$service, 'page_saved', 'Draft saved for page: ' . $before['name']]);
            $this->app->audit()->log($actor, 'builder.page_saved', 'website_page', $page, [
                'service_id' => $service, 'revision_id' => $revision,
            ]);

            $after = self::snapshot($site, $theme, self::page($pdo, $site, $page, $lock));
            $after['selected'] = $before['selected'];
            if ($after['revision'] !== (string) $revision || $after['title'] !== $fields['title']
                || $after['description'] !== $fields['description']) {
                throw new RuntimeException('Listing update could not be verified.');
            }
            return ['outcome' => 'saved', 'previous' => $previous, 'listing' => $after];
        });
    }

    /** @return array<mixed> */
    private static function page(PDO $pdo, int $site, int $page, string $lock): array
    {
        $query = $pdo->prepare('SELECT p.id,p.website_id,p.title,p.slug,p.seo_title,p.seo_description,p.is_published,p.published_revision_id,
                p.current_revision_id,r.content_json AS current_content_json
            FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=? AND p.id=?' . $lock);
        $query->execute([$site, $page]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new DomainException('Page unavailable.');
        }
        return $row;
    }

    /**
     * @param array<mixed> $theme
     * @param array<mixed> $page
     * @return array<string,string>
     */
    private static function snapshot(int $site, array $theme, array $page): array
    {
        $row = BuilderSearchListings::rows(['id' => $site, 'theme' => $theme, 'pages' => [$page]])[0] ?? null;
        if ($row === null || $row['excluded']) {
            throw new DomainException('Listing unavailable.');
        }
        $inherit = (new BuilderSiteSettings())->pageMetadata(['title' => $row['name']], $theme);
        $data = [
            'page' => (string) $row['page'], 'revision' => (string) $page['current_revision_id'],
            'name' => $row['name'], 'path' => $row['path'],
            'title' => trim((string) ($page['seo_title'] ?? '')),
            'description' => trim((string) ($page['seo_description'] ?? '')),
            'defaultTitle' => (string) $inherit['title'], 'defaultDescription' => (string) $inherit['description'],
        ];
        // A change of effective site defaults matters even if the page did not move.
        $data['version'] = hash('sha256', json_encode([$site, $data], JSON_THROW_ON_ERROR));
        return $data;
    }

    /**
     * @param array<string,string> $before
     * @param array{version:string,seo_title:mixed,seo_description:mixed} $change
     * @return array{title:string,description:string}
     */
    private static function values(array $before, array $change): array
    {
        foreach (['seo_title', 'seo_description'] as $key) {
            $value = $change[$key];
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)
                || ($key === 'seo_title' && strpbrk($value, "\r\n") !== false)) {
                throw new BuilderPageValidationException([$key => 'Enter plain text for the listing.']);
            }
        }
        $input = (new BuilderPageSubmission())->read([
            'title' => $before['name'], 'slug' => $before['path'],
            'seo_title' => $change['seo_title'], 'seo_description' => $change['seo_description'],
        ]);
        if ($input['errors']) {
            throw new BuilderPageValidationException($input['errors']);
        }
        return ['title' => trim($input['values']['seo_title']), 'description' => trim($input['values']['seo_description'])];
    }

    /** @param array{title:string,description:string} $fields */
    private static function revise(PDO $pdo, int $site, int $page, string $old, array $fields): int
    {
        // The site and page are already locked in the same order as a full save.
        $latest = $pdo->prepare('SELECT MAX(revision_number) FROM website_page_revisions WHERE page_id=?');
        $latest->execute([$page]);
        $number = (int) $latest->fetchColumn() + 1;
        $copy = $pdo->prepare('INSERT INTO website_page_revisions (page_id,revision_number,content_json,created_at)
            SELECT page_id,?,content_json,NOW() FROM website_page_revisions WHERE page_id=? AND id=?');
        $copy->execute([$number, $page, $old]);
        $revision = (int) $pdo->lastInsertId();
        if ($copy->rowCount() !== 1 || $revision < 1) {
            throw new RuntimeException('Page revision could not be preserved.');
        }
        $update = $pdo->prepare('UPDATE website_pages SET seo_title=?,seo_description=?,current_revision_id=?,updated_at=NOW()
            WHERE website_id=? AND id=? AND current_revision_id=?');
        $update->execute([$fields['title'], $fields['description'] === '' ? null : $fields['description'], $revision, $site, $page, $old]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException('Listing could not be updated.');
        }
        return $revision;
    }
}
