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
 * @phpstan-type Snapshot array{identity:string,version:string,name:string,pages:list<MenuLink>,design:array<string,mixed>,logoUnavailable?:bool,headerColor?:string}
 */
final class BuilderSiteDesignEditor
{
    public function __construct(private readonly Application $app) {}

    /** @param 'header'|'footer'|'styles' $part
     *  @return Snapshot
     */
    public function read(int $actor, int $customer, int $service, string $identity, string $part = 'header'): array
    {
        $site = $this->site($actor, $customer, $service, $identity, '', $part !== 'styles');
        return $this->snapshot($site, $identity, $part, '');
    }

    /**
     * @param callable():void $authorize
     * @return array{conflict:bool,snapshot:Snapshot}
     */
    public function save(
        int $actor, int $customer, int $service, string $identity, string $version,
        BuilderSiteHeader|BuilderFooterEdit|BuilderSiteStyles $edit, callable $authorize
    ): array {
        $db = $this->app->db()->pdo();
        return BuilderSettingsTransaction::run($db, function () use ($db, $actor, $customer, $service, $identity, $version, $edit, $authorize): array {
            $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $part = match (true) {
                $edit instanceof BuilderSiteStyles => 'styles',
                $edit instanceof BuilderFooterEdit => 'footer',
                default => 'header',
            };
            $site = $this->site($actor, $customer, $service, $identity, $lock, $part !== 'styles');
            $authorize();
            $before = $this->snapshot($site, $identity, $part, $lock);
            $id = (int) $site['id'];
            $theme = $this->theme($site);
            if (!$edit instanceof BuilderSiteHeader) {
                $edit->apply($theme);
            } elseif ($edit->layout === 'original') {
                unset($theme->site_header);
            } else {
                $theme->site_header = $edit->values();
            }
            $site['theme_json'] = json_encode($theme, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $after = $this->snapshot($site, $identity, $part, $lock);
            if (!hash_equals($before['version'], $version) && $before['version'] !== $after['version']) {
                return ['conflict' => true, 'snapshot' => $before];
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
                sort($requested, SORT_STRING);
                sort($available, SORT_STRING);
                if ($requested !== $available) {
                    throw new InvalidArgumentException('The site menu has changed. Reopen the header to see the saved pages.');
                }
                if ($after['logoUnavailable'] ?? true) {
                    throw new InvalidArgumentException('Choose an available logo from this website.');
                }
            }
            if ($before['version'] === $after['version']) {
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

    /** @return array<mixed> */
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
        if (!is_array($site) || $identity !== $actor . ':' . $customer . ':' . $service . ':' . $site['id']) {
            throw new BuilderSettingsAccessChanged('Reopen the website to edit the design.');
        }
        if (!$withMenu) {
            return $site;
        }
        $pages = $db->prepare(<<<'SQL'
            SELECT p.id,p.title,p.slug,p.is_homepage,r.content_json AS current_content_json
            FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=? ORDER BY p.is_homepage DESC,p.id ASC
            SQL . $lock);
        $pages->execute([$site['id']]);
        $site['pages'] = BuilderSiteHeader::links($pages->fetchAll(PDO::FETCH_ASSOC));
        return $site;
    }

    /** @param array<mixed> $site */
    private function theme(array $site): \stdClass
    {
        $json = $site['theme_json'] ?? null;
        if ($json === null || $json === '') {
            return new \stdClass();
        }
        $theme = json_decode((string) $json, false, 512, JSON_THROW_ON_ERROR);
        if ($theme === []) {
            return new \stdClass();
        }
        if (!$theme instanceof \stdClass) {
            throw new RuntimeException('The saved theme could not be read.');
        }
        return $theme;
    }

    /** @param array<mixed> $site
     *  @return Snapshot
     */
    private function snapshot(array $site, string $identity, string $part, string $lock): array
    {
        $theme = $this->theme($site);
        $values = json_decode(json_encode($theme, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        $name = (string) $site['name'];
        if ($part === 'styles') {
            $design = BuilderSiteStyles::forEditor($values);
            $version = hash('sha256', json_encode(['styles', $identity, $design], JSON_THROW_ON_ERROR));
            return compact('identity', 'version', 'name', 'design') + ['pages' => []];
        }
        $raw = $values['site_header'] ?? null;
        $header = BuilderSiteHeader::stored($raw) ?? BuilderSiteHeader::original();
        /** @var list<MenuLink> $pages */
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
        $design['items'] = $header->reconcile($pages);
        if (!in_array($header->action, array_column($pages, 'id'), true)) {
            $design['action'] = '';
        }
        if ($header->noticePage !== '' && !in_array($header->noticePage, array_column($pages, 'id'), true)) {
            $design['notice'] = $design['noticePage'] = '';
        }
        $version = hash('sha256', json_encode([$identity, $name, $pages, $raw, $logoUnavailable], JSON_THROW_ON_ERROR));
        return compact('identity', 'version', 'name', 'pages', 'design', 'logoUnavailable');
    }
}
