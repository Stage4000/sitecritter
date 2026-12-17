<?php

declare(strict_types=1);

namespace App\Services;

use App\Application;
use DomainException;
use JsonException;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Private eligibility inventory for current saved Builder sources. No raw draft
 * content, membership data, source IDs, files or selected release are returned.
 *
 * @psalm-api Internal first-party project source-preview boundary.
 */
final class BuilderProjectSourcePreview
{
    /** @var int */
    private const MAX_PAGE_ROWS = 100;
    /** @var int */
    private const MAX_SCHEMA_BYTES = 262144;

    public function __construct(private readonly Application $app) {}

    /** Only an explicitly selected pilot website may use the customer download. */
    public function downloadEnabledFor(int $service): bool
    {
        return $service > 0 && $this->app->config('builder_project_export_service', 0) === $service;
    }

    /** @return array{pages:list<array{route:string,title:string}>,protected_pages:int,unavailable_pages:int,eligible_homepage:bool} */
    public function inspect(int $customer, int $service, int $actor): array
    {
        return $this->withCurrent($customer, $service, $actor, static fn (array $snapshot): array => $snapshot['report']);
    }

    /**
     * Build the first-party project from current saved drafts only. No route,
     * download authorization, editable import, or publication is implied.
     */
    public function captureArchive(int $customer, int $service, int $actor): string
    {
        $media = new WebsiteMedia($this->app);
        $privateMedia = new BuilderPrivateProjectMedia($this->app);
        $package = $this->withCurrent($customer, $service, $actor, static function (array $snapshot) use ($media, $privateMedia, $customer, $service, $actor): array|BuilderProjectUnsupportedBlock {
            try {
                return BuilderProjectDraftProjection::project(
                    $snapshot,
                    static function (string $path) use ($media, $privateMedia, $customer, $service, $actor, $snapshot): array {
                        if (!BuilderPrivateProjectMedia::privatePath($path)) {
                            return $media->captureProjectImage($customer, $service, $actor, $snapshot['website'], $path);
                        }
                        try {
                            $id = BuilderPrivateProjectMedia::idAt($path, $service);
                            $image = $privateMedia->read($snapshot['website'], $id, true);
                            return ['status'=>'available','bytes'=>$image['bytes'],'mime'=>$image['mime'],'alt'=>''];
                        } catch (DomainException) {
                            return ['status'=>'unavailable'];
                        }
                    },
                );
            } catch (BuilderProjectUnsupportedBlock $blocker) {
                // Finish the same current-owner transaction before reporting a content refusal.
                return $blocker;
            }
        }, true);
        if ($package instanceof BuilderProjectUnsupportedBlock) {
            throw $package;
        }
        // Only captured, verified bytes survive the owner snapshot; the ZIP
        // stage never reopens site/media files or consults current metadata.
        return BuilderProjectDraftPackageWriter::write($package['manifest'], $package['members']);
    }

    /**
     * @template T
     * @param callable(array{website:int,site:array<string,mixed>,pages:list<array{route:string,title:string,seo_title:mixed,seo_description:mixed,schema:string}>,report:array{pages:list<array{route:string,title:string}>,protected_pages:int,unavailable_pages:int,eligible_homepage:bool}}):T $project
     * @return T
     */
    private function withCurrent(int $customer, int $service, int $actor, callable $project, bool $capture = false): mixed
    {
        if ($customer < 1 || $service < 1 || $actor < 1) {
            throw new DomainException('Builder project source is unavailable.');
        }
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql','sqlite'], true) || $pdo->inTransaction()
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || !$pdo->beginTransaction()) {
            throw new RuntimeException('Builder project source review needs its own transactional read.');
        }
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        try {
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $lock);
            $result = $project($this->readCurrent($pdo, $customer, $service, $driver === 'mysql', $capture));
            PaidAccessActor::requireCurrent($pdo, $actor, $customer, $lock);
            if (!$pdo->commit()) { throw new RuntimeException('Builder project source review could not be confirmed.'); }
            return $result;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    /** @return array{website:int,site:array<string,mixed>,pages:list<array{route:string,title:string,seo_title:mixed,seo_description:mixed,schema:string}>,report:array{pages:list<array{route:string,title:string}>,protected_pages:int,unavailable_pages:int,eligible_homepage:bool}} */
    private function readCurrent(PDO $pdo, int $customer, int $service, bool $mysql, bool $capture): array
    {
        $length = $mysql ? 'OCTET_LENGTH(r.content_json)' : 'LENGTH(CAST(r.content_json AS BLOB))';
        $themeLength = $mysql ? 'OCTET_LENGTH(w.theme_json)' : 'LENGTH(CAST(w.theme_json AS BLOB))';
        $query = $pdo->prepare('SELECT s.service_type,p.builder_enabled,w.id AS website_id,w.builder_enrolled,'
            . ($capture ? ' w.name AS site_name,wp.seo_title,wp.seo_description,'
                 . ' CASE WHEN ' . $themeLength . ' > ' . self::MAX_SCHEMA_BYTES . ' THEN 1 ELSE 0 END AS theme_oversized,'
                 . ' CASE WHEN ' . $themeLength . ' <= ' . self::MAX_SCHEMA_BYTES . ' THEN w.theme_json ELSE NULL END AS theme_json,' : '')
            . ' wp.id AS page_id,wp.title,wp.slug,wp.is_homepage,'
            . ' CASE WHEN ' . $length . ' <= ' . self::MAX_SCHEMA_BYTES . ' THEN r.content_json ELSE NULL END AS current_schema'
            . ' FROM services s JOIN customers c ON c.id=s.customer_id JOIN plans p ON p.id=s.plan_id'
            . ' JOIN websites w ON w.service_id=s.id LEFT JOIN website_pages wp ON wp.website_id=w.id'
            . ' LEFT JOIN website_page_revisions r ON r.id=wp.current_revision_id AND r.page_id=wp.id'
            . " WHERE s.id=:service AND s.customer_id=:customer AND c.status='active'"
            . ' ORDER BY w.id,wp.is_homepage DESC,wp.id LIMIT ' . (self::MAX_PAGE_ROWS + 1) . ($mysql ? ' FOR UPDATE' : ''));
        $query->execute(['service'=>$service,'customer'=>$customer]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !BuilderEnrollmentPolicy::allows(['service_type'=>$row['service_type'] ?? null,
            'builder_enabled'=>$row['builder_enabled'] ?? null,
            'website'=>['builder_enrolled'=>$row['builder_enrolled'] ?? null]])) {
            throw new DomainException('Builder project source is unavailable.');
        }
        $site = filter_var($row['website_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($site === false) { throw new RuntimeException('Builder project source website could not be verified.'); }

        $siteSettings = [];
        if ($capture) {
            $savedTheme = $row['theme_json'] ?? null;
            if (!in_array($row['theme_oversized'] ?? null,[0,'0'],true) || !array_key_exists('theme_json',$row)) {
                throw new DomainException('The saved Builder site settings could not be confirmed.');
            }
            // A SQL NULL is the schema's legitimate unset value, not a
            // damaged settings document. Do not turn an oversized or invalid
            // stored value into unstated defaults.
            $decodedTheme = [];
            if ($savedTheme !== null) {
                if (!is_string($savedTheme) || strlen($savedTheme) > self::MAX_SCHEMA_BYTES || !str_starts_with(ltrim($savedTheme),'{')) {
                    throw new DomainException('The saved Builder site settings could not be confirmed.');
                }
                try { $decodedTheme = json_decode($savedTheme, true, 32, JSON_THROW_ON_ERROR); }
                catch (JsonException) { throw new DomainException('The saved Builder site settings could not be confirmed.'); }
                if (!is_array($decodedTheme)) { throw new DomainException('The saved Builder site settings could not be confirmed.'); }
            }
            $theme = (new BuilderSiteSettings())->hydrate($decodedTheme);
            $siteSettings = ['name'=>$row['site_name'] ?? null,
                'accent'=>BuilderSiteSettings::accentColor($theme['accent'] ?? null) ?? '#0d6efd',
                'footer_text'=>$theme['footer_text'] ?? '',
                'seo_title'=>$theme['default_seo_title'] ?? '',
                'seo_description'=>$theme['default_seo_description'] ?? ''];
        }
        $seen = 0;
        $pages = [];
        $drafts = [];
        $routes = [];
        $protected = 0;
        $unavailable = 0;
        do {
            if (filter_var($row['website_id'] ?? null,FILTER_VALIDATE_INT) !== $site) {
                throw new RuntimeException('Builder project source website is ambiguous.');
            }
            if (($row['page_id'] ?? null) === null) { continue; }
            if (++$seen > self::MAX_PAGE_ROWS) { throw new DomainException('This Builder project source has too many saved pages for review.'); }
            $eligibility = self::policyEligibility($row['current_schema'] ?? null);
            if ($eligibility === 'protected') { ++$protected; continue; }
            if ($eligibility === 'unavailable') { ++$unavailable; continue; }
            $descriptor = self::descriptor($row['slug'] ?? null, $row['title'] ?? null, $row['is_homepage'] ?? null);
            if ($descriptor === null) { ++$unavailable; continue; }
            if (isset($routes[$descriptor['route']])) { throw new DomainException('Builder project source routes are ambiguous.'); }
            $routes[$descriptor['route']] = true;
            $pages[] = $descriptor;
            if ($capture) {
                $schema = $row['current_schema'] ?? null;
                if (!is_string($schema)) { throw new DomainException('A saved Builder draft could not be captured.'); }
                $drafts[] = $descriptor + ['seo_title'=>$row['seo_title'] ?? '', 'seo_description'=>$row['seo_description'] ?? '', 'schema'=>$schema];
            }
        } while (is_array($row = $query->fetch(PDO::FETCH_ASSOC)));
        $query->closeCursor();

        return ['website'=>$site,'site'=>$siteSettings,'pages'=>$drafts,'report'=>[
            'pages'=>$pages,'protected_pages'=>$protected,'unavailable_pages'=>$unavailable,'eligible_homepage'=>isset($routes['/']),
        ]];
    }

    /** @return 'eligible'|'protected'|'unavailable' */
    private static function policyEligibility(mixed $raw): string
    {
        if (!is_string($raw) || $raw === '' || strlen($raw) > self::MAX_SCHEMA_BYTES) { return 'unavailable'; }
        try {
            /** @var mixed $decoded */
            $decoded = json_decode($raw, false, 48, JSON_THROW_ON_ERROR);
            if (!$decoded instanceof stdClass) { return 'unavailable'; }
            $schema = get_object_vars($decoded);
            if (($schema['page_access'] ?? null) instanceof stdClass) {
                $schema['page_access'] = get_object_vars($schema['page_access']);
            }
            if (BuilderPageAccess::policy($schema) !== null) { return 'protected'; }
            if ((array_key_exists('version',$schema) && !in_array($schema['version'],[1,2],true))
                || !is_array($schema['sections'] ?? null) || !array_is_list($schema['sections'])) {
                return 'unavailable';
            }
            return 'eligible';
        } catch (JsonException|RuntimeException) {
            return 'unavailable';
        }
    }

    /** @return array{route:string,title:string}|null */
    private static function descriptor(mixed $route, mixed $title, mixed $homepage): ?array
    {
        if (!is_string($route) || strlen($route) > 190
            || ($route !== '/' && preg_match('~\A/(?:[a-z0-9]+(?:-[a-z0-9]+)*/)*[a-z0-9]+(?:-[a-z0-9]+)*\z~D',$route) !== 1)
            || !in_array($homepage,[0,1,'0','1'],true) || (($route === '/') !== in_array($homepage,[1,'1'],true))
            || !is_string($title) || trim($title) === '' || strlen($title) > 255
            || preg_match('//u',$title) !== 1 || preg_match('/[\x00-\x1f\x7f]/',$title) !== 0) {
            return null;
        }
        return ['route'=>$route,'title'=>$title];
    }
}
