<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Shared design writes lock the same site row, but version only the fields
 * each editor owns. They never update a page revision.
 *
 * @phpstan-import-type MenuLink from BuilderSiteHeader
 * @phpstan-import-type SectionLink from BuilderMenuSections
 * @phpstan-type EditableSite array{id:int|string,service_id:int,name:string,theme_json:mixed,rows:list<array<mixed>>,pages:list<MenuLink>}
 * @phpstan-type Target array{id:string,revision:string,title:string,path:string,hidden:bool}
 * @phpstan-type Snapshot array{identity:string,version:string,name:string,pages:list<MenuLink>,sections?:list<SectionLink>,sectionLimit?:int,design:array<string,mixed>,logoUnavailable?:bool,headerColor?:string,previews?:list<Target>}
 */
final class BuilderSiteDesignEditor
{
    public function __construct(private readonly Application $app) {}

    /** @param 'header'|'footer'|'styles' $part
     *  @return Snapshot
     */
    public function read(int $actor, int $customer, int $service, string $identity, string $part = 'header', bool $includePreviews = false): array
    {
        $site = $this->site($actor, $customer, $service, $identity, '', $part !== 'styles' || $includePreviews);
        $snapshot = $this->snapshot($site, $identity, $part, '');
        if ($includePreviews) {
            // A page revision is checked independently. Styles must not
            // acquire a menu version dependency.
            $snapshot['previews'] = [];
            foreach ($site['rows'] as $row) {
                if (($choice = self::target($row)) !== null) {
                    $snapshot['previews'][] = $choice;
                }
            }
        }
        return $snapshot;
    }

    /** @param array<mixed> $row
     *  @return Target|null
     */
    private static function target(array $row): ?array
    {
        $path = BuilderPageNavigation::href($row['slug'] ?? null);
        if ($path === null || !is_string($row['title'] ?? null)) return null;
        try {
            // Includes legacy and structured pages. A members-only or unreadable
            // revision must never contribute a title, path or preview document.
            BuilderPageHistory::schema($row['current_content_json']);
        } catch (BuilderPageValidationException) {
            return null;
        }
        return [
            'id' => (string) $row['id'], 'revision' => (string) $row['revision_id'],
            'title' => $row['title'], 'path' => $path, 'hidden' => !BuilderPageNavigation::visible($row),
        ];
    }

    /**
     * Read the same site, menu and current revision for both the access checks
     * and the document. Never fall back to an earlier or newer saved page.
     * @return array{site:array<mixed>,page:array<mixed>,schema:array<mixed>,navigation:list<array<mixed>>}|null
     */
    public function preview(
        int $actor, int $customer, int $service, string $identity, string $version,
        BuilderSiteHeader|BuilderFooterEdit|BuilderSiteStyles $edit, int $pageId, int $revision
    ): ?array {
        $site = $this->site($actor, $customer, $service, $identity, '', true);
        $snapshot = $this->snapshot($site, $identity, self::part($edit), '');
        if (!hash_equals($snapshot['version'], $version)) return null;

        $page = null;
        $navigation = [];
        foreach ($site['rows'] as $row) {
            $choice = self::target($row);
            if ($choice === null) continue;
            if (!$choice['hidden']) $navigation[] = $row;
            if ($choice['id'] === (string) $pageId && $choice['revision'] === (string) $revision) $page = $row;
        }
        if ($page === null) return null;
        $schema = BuilderPageHistory::schema($page['current_content_json']);
        unset($site['rows'], $site['pages']);
        $site['theme_json'] = $this->editedTheme($site, $edit);
        return compact('site', 'page', 'schema', 'navigation');
    }

    /** @return 'header'|'footer'|'styles' */
    private static function part(BuilderSiteHeader|BuilderFooterEdit|BuilderSiteStyles $edit): string
    {
        return match (true) {
            $edit instanceof BuilderSiteStyles => 'styles',
            $edit instanceof BuilderFooterEdit => 'footer',
            default => 'header',
        };
    }

    /** @param array<mixed> $site */
    private function editedTheme(array $site, BuilderSiteHeader|BuilderFooterEdit|BuilderSiteStyles $edit): string
    {
        $theme = $this->theme($site);
        if (!$edit instanceof BuilderSiteHeader) {
            $edit->apply($theme);
        } elseif ($edit->layout === 'original') {
            unset($theme->site_header);
        } else {
            $theme->site_header = $edit->values();
        }
        return json_encode($theme, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param callable():void $authorize
     * @param array{id:int,revision:int}|null $review
     * @return array{conflict:bool,snapshot:Snapshot,pageChanged?:true}
     */
    public function save(
        int $actor, int $customer, int $service, string $identity, string $version,
        BuilderSiteHeader|BuilderFooterEdit|BuilderSiteStyles $edit, callable $authorize, ?array $review = null
    ): array {
        $db = $this->app->db()->pdo();
        return BuilderSettingsTransaction::run($db, function () use ($db, $actor, $customer, $service, $identity, $version, $edit, $authorize, $review): array {
            $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $part = self::part($edit);
            $site = $this->site($actor, $customer, $service, $identity, $lock, $part !== 'styles');
            $authorize();
            $before = $this->snapshot($site, $identity, $part, $lock);
            $id = (int) $site['id'];
            $site['theme_json'] = $this->editedTheme($site, $edit);
            $after = $this->snapshot($site, $identity, $part, $lock);
            $unchanged = hash_equals($before['version'], $after['version']);
            if (!hash_equals($before['version'], $version) && !$unchanged) {
                return ['conflict' => true, 'snapshot' => $before];
            }
            // Checking under the same transaction closes the gap between a
            // successful preview and Save. Retrying a committed save is safe.
            if ($review !== null && !$unchanged) {
                $check = $db->prepare('SELECT r.content_json FROM website_pages p
                    JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
                    WHERE p.website_id=? AND p.id=? AND r.id=?' . $lock);
                $check->execute([$id, $review['id'], $review['revision']]);
                try {
                    BuilderPageHistory::schema($check->fetchColumn());
                } catch (BuilderPageValidationException) {
                    return ['conflict' => true, 'snapshot' => $before, 'pageChanged' => true];
                }
            }
            if ($edit instanceof BuilderFooterEdit) {
                $edit->design->checkDestinations($before['pages']);
                if ($edit->design->layout !== 'original'
                    && isset($edit->details['social_links']) !== isset($before['design']['details']['social_links'])) {
                    throw new InvalidArgumentException('Check the saved profiles in Website settings before changing them.');
                }
            } elseif ($edit instanceof BuilderSiteHeader && $edit->layout !== 'original') {
                $requested = array_column($edit->items, 'id');
                $available = array_column($before['pages'], 'id');
                // Every visible page is retained exactly once. Sections are optional
                // and must still be offered by the locked, site-local revisions.
                $sections = array_column($before['sections'] ?? [], 'id');
                if (array_diff($available, $requested) || array_diff($requested, $available, $sections)) {
                    throw new InvalidArgumentException('The site menu has changed. Reopen the header to see the saved pages.');
                }
                if ($after['logoUnavailable'] ?? true) {
                    throw new InvalidArgumentException('Choose an available logo from this website.');
                }
            }
            if ($unchanged) {
                return ['conflict' => false, 'snapshot' => $before];
            }
            $db->prepare('UPDATE websites SET theme_json=?, updated_at=NOW() WHERE id=? AND service_id=?')
                ->execute([$site['theme_json'], $id, $service]);
            $section = $part === 'header' ? 'header and menu' : $part;
            $db->prepare("INSERT INTO service_events (service_id,event_type,message,created_at) VALUES (?,'website_settings_updated',?,NOW())")
                ->execute([$service, "Website {$section} updated."]);
            $this->app->audit()->log($actor, 'builder.website_settings_updated', 'website', $id, [
                'service_id' => $service, 'section' => $part,
            ]);
            return ['conflict' => false, 'snapshot' => $after];
        });
    }

    /** @return EditableSite */
    private function site(int $actor, int $customer, int $service, string $identity, string $lock, bool $withMenu): array
    {
        $db = $this->app->db()->pdo();
        $query = $db->prepare(<<<'SQL'
            SELECT w.id, w.service_id, w.name, w.theme_json
            FROM websites w JOIN services s ON s.id=w.service_id JOIN plans p ON p.id=s.plan_id
            WHERE s.id=? AND s.customer_id=? AND s.service_type='website_hosting'
              AND s.status='active' AND s.parent_hold_service_id IS NULL
              AND p.builder_enabled=1 AND w.builder_enrolled=1
            SQL . $lock);
        $query->execute([$service, $customer]);
        $site = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($site)) {
            throw new BuilderSettingsAccessChanged('Reopen the website to edit the design.');
        }
        $siteId = $site['id'] ?? null;
        if ((!is_int($siteId) && !is_string($siteId))
            || $identity !== $actor . ':' . $customer . ':' . $service . ':' . $siteId) {
            throw new BuilderSettingsAccessChanged('Reopen the website to edit the design.');
        }
        $site = [
            'id' => $siteId, 'service_id' => $service, 'name' => (string) $site['name'],
            'theme_json' => $site['theme_json'] ?? null, 'rows' => [], 'pages' => [],
        ];
        if (!$withMenu) {
            return $site;
        }
        $pages = $db->prepare(<<<'SQL'
            SELECT p.id,p.title,p.slug,p.is_homepage,r.id AS revision_id,r.content_json AS current_content_json
            FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=? ORDER BY p.is_homepage DESC,p.id ASC
            SQL . $lock);
        $pages->execute([$siteId]);
        /** @var list<array<mixed>> $rows */
        $rows = $pages->fetchAll(PDO::FETCH_ASSOC);
        $site['rows'] = $rows;
        $site['pages'] = BuilderSiteHeader::links($rows);
        return $site;
    }

    /** @param array<mixed> $site */
    private function theme(array $site): \stdClass
    {
        /** @var mixed $json */
        $json = $site['theme_json'] ?? null;
        if ($json === null || $json === '') {
            return new \stdClass();
        }
        if (!is_string($json)) {
            throw new RuntimeException('The saved theme could not be read.');
        }
        $theme = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if ($theme === []) {
            return new \stdClass();
        }
        if (!$theme instanceof \stdClass) {
            throw new RuntimeException('The saved theme could not be read.');
        }
        return $theme;
    }

    /** @param EditableSite $site
     *  @return Snapshot
     */
    private function snapshot(array $site, string $identity, string $part, string $lock): array
    {
        $theme = $this->theme($site);
        /** @var mixed $values */
        $values = json_decode(json_encode($theme, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($values)) {
            throw new RuntimeException('The saved design could not be read.');
        }
        $name = $site['name'];
        if ($part === 'styles') {
            $design = BuilderSiteStyles::forEditor($values);
            $version = hash('sha256', json_encode(['styles', $identity, $design], JSON_THROW_ON_ERROR));
            return compact('identity', 'version', 'name', 'design') + ['pages' => []];
        }
        /** @var mixed $raw */
        $raw = $values['site_header'] ?? null;
        $header = BuilderSiteHeader::stored($raw) ?? BuilderSiteHeader::original();
        $pages = $site['pages'];
        if ($part === 'footer') {
            $design = BuilderFooterEdit::forEditor($values, $pages);
            $headerColor = $header->layout === 'original' ? '' : $header->color;
            $fields = array_intersect_key($values, $design['details'] + ['site_footer' => true]);
            $version = hash('sha256', json_encode(['footer', $identity, $name, $pages, $fields], JSON_THROW_ON_ERROR));
            return compact('identity', 'version', 'name', 'pages', 'design', 'headerColor');
        }
        $design = $header->values();
        $logoUnavailable = false;
        if ($header->logo !== '') {
            $asset = $this->app->db()->pdo()->prepare('SELECT website_id, public_path FROM website_assets WHERE website_id=? AND public_path=?' . $lock);
            $asset->execute([$site['id'], $header->logo]);
            $site['assets'] = $asset->fetchAll(PDO::FETCH_ASSOC);
            if (!$header->hasLocalLogo($site)) {
                // Keep the original in the version check, never in a browser image URL.
                $logoUnavailable = true;
                $design['logo'] = '';
                $design['mark'] = 'text';
            }
        }
        $sections = $this->app->builder()->headerSections($site['rows'], $site);
        $destinations = [...$pages, ...$sections];
        $design['items'] = $header->reconcile($destinations);
        if (!in_array($header->action, array_column($destinations, 'id'), true)) {
            $design['action'] = '';
        }
        if ($header->noticePage !== '' && !in_array($header->noticePage, array_column($pages, 'id'), true)) {
            $design['notice'] = $design['noticePage'] = '';
        }
        $version = hash('sha256', json_encode([$identity, $name, $pages, $sections, $raw, $logoUnavailable], JSON_THROW_ON_ERROR));
        $sectionLimit = BuilderSiteHeader::MAX_SECTIONS;
        return compact('identity', 'version', 'name', 'pages', 'sections', 'sectionLimit', 'design', 'logoUnavailable');
    }
}
