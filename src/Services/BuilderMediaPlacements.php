<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use App\View\BuilderPageVersion;
use DomainException;
use JsonException;
use PDO;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Private bounded report on one exact managed image in the current saved Builder draft.
 * This cannot prove that an image is safe to remove from other content or live releases.
 *
 * @psalm-api Private read-only boundary used by the authenticated Media route.
 * @psalm-type PhotoUse = array{item:?string,description:'default'|'custom'|'blank'|'unknown'}
 * @psalm-type BlockUse = array{position:int,label:string,uses:int,draft_only:bool,photos:list<PhotoUse>}
 * @psalm-type PageUse = array{id:int,title:string,route:string,version:string,revision:?int,uses:int,blocks:list<BlockUse>,more_blocks:int}
 * @phpstan-type PhotoUse array{item:?string,description:'default'|'custom'|'blank'|'unknown'}
 * @phpstan-type BlockUse array{position:int,label:string,uses:int,draft_only:bool,photos:list<PhotoUse>}
 * @phpstan-type PageUse array{id:int,title:string,route:string,version:string,revision:?int,uses:int,blocks:list<BlockUse>,more_blocks:int}
 */
final class BuilderMediaPlacements
{
    /** @var int */
    private const MAX_PAGES = 100;
    /** @var int */
    private const MAX_SCHEMA_BYTES = 262144;
    /** @var int */
    private const MAX_VISIBLE_BLOCK_USES = 8;

    public function __construct(private readonly Application $app) {}

    /** @return array{image_id:int,image_name:string,header_logo:?bool,pages:list<PageUse>,excluded:int,unavailable:int,truncated:bool} */
    public function inspect(int $customer, int $service, int $actor, int $asset): array
    {
        $pdo = $this->app->db()->pdo();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver,['mysql','sqlite'],true) || $pdo->inTransaction()
            || $pdo->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || !$pdo->beginTransaction()) {
            throw new RuntimeException('Image placement inspection requires its own transactional read.');
        }
        $lock = $driver === 'mysql' ? ' FOR UPDATE' : '';
        try {
            PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock);
            $image = self::ownedImage($pdo,$customer,$service,$asset,$lock);
            $report = self::inspectCurrent($pdo,$image['site'],$image['path'],rtrim((string)$this->app->config('url'),'/'),$driver === 'mysql');
            PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock);
            if (!$pdo->commit()) { throw new RuntimeException('Image placement inspection could not be confirmed.'); }
            return ['image_id'=>$asset,'image_name'=>$image['name'],'header_logo'=>$image['header_logo']] + $report;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        }
    }

    /** @return array{site:int,path:string,name:string,header_logo:?bool} */
    private static function ownedImage(PDO $pdo, int $customer, int $service, int $asset, string $lock): array
    {
        $length = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'OCTET_LENGTH(w.theme_json)' : 'LENGTH(CAST(w.theme_json AS BLOB))';
        $query = $pdo->prepare('SELECT a.original_name,a.public_path,a.stored_name,w.id AS website_id'
            . ", CASE WHEN " . $length . " > " . self::MAX_SCHEMA_BYTES . " THEN NULL ELSE COALESCE(w.theme_json,'{}') END AS theme"
            . ' FROM websites w JOIN services s ON s.id=w.service_id JOIN customers c ON c.id=s.customer_id'
            . ' JOIN plans p ON p.id=s.plan_id JOIN website_assets a ON a.website_id=w.id'
            . " WHERE a.id=:asset AND s.id=:service AND s.customer_id=:customer AND c.status='active'"
            . " AND s.service_type='website_hosting' AND p.builder_enabled<>0 AND w.builder_enrolled=1" . $lock);
        $query->execute(['asset'=>$asset,'service'=>$service,'customer'=>$customer]);
        $image = $query->fetch(PDO::FETCH_ASSOC);
        $query->closeCursor();
        if (!is_array($image) || !is_string($image['public_path'] ?? null) || !is_string($image['stored_name'] ?? null)
            || preg_match('~\A/uploads/service-' . $service . '/([A-Za-z0-9_-]{1,160}\.(?i:png|jpe?g|gif|webp))\z~D',$image['public_path'],$pathParts) !== 1
            || ($pathParts[1] ?? null) !== $image['stored_name']) {
            throw new DomainException('Image placement report unavailable.');
        }
        $site = filter_var($image['website_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($site === false) { throw new DomainException('Image placement report unavailable.'); }
        $duplicate = $pdo->prepare('SELECT id FROM website_assets WHERE website_id=? AND public_path=? AND id<>? LIMIT 1' . $lock);
        $duplicate->execute([$site,$image['public_path'],$asset]);
        if ($duplicate->fetchColumn() !== false) { throw new DomainException('Image placement report unavailable.'); }
        $duplicate->closeCursor();
        $name = is_string($image['original_name'] ?? null) ? $image['original_name'] : '';
        return ['site'=>$site,'path'=>$image['public_path'],'name'=>trim($name) !== '' && strlen($name) <= 255 ? $name : 'Website image',
            'header_logo'=>self::headerLogo($image['theme'], $image['public_path'])];
    }

    // A logo is one site-wide placement. Do not count it once per page or expose private page labels.
    private static function headerLogo(mixed $theme, string $path): ?bool
    {
        $settings = is_string($theme) ? json_decode($theme, true, 16) : null;
        if (!is_array($settings)) { return null; }
        if (!array_key_exists('site_header', $settings)) { return false; }
        $header = BuilderSiteHeader::stored($settings['site_header']);
        return $header === null ? null : $header->layout !== 'original' && $header->logo === $path;
    }

    /** @return array{pages:list<PageUse>,excluded:int,unavailable:int,truncated:bool} */
    private static function inspectCurrent(PDO $pdo, int $site, string $path, string $origin, bool $mysql): array
    {
        $length = $mysql ? 'OCTET_LENGTH(r.content_json)' : 'LENGTH(CAST(r.content_json AS BLOB))';
        $query = $pdo->prepare('SELECT p.id,p.title,p.slug,p.is_published,p.current_revision_id,p.published_revision_id,'
            . ' CASE WHEN ' . $length . ' <= ' . self::MAX_SCHEMA_BYTES . ' THEN r.content_json ELSE NULL END AS schema_json'
            . ' FROM website_pages p LEFT JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id'
            . ' WHERE p.website_id=? ORDER BY p.is_homepage DESC,p.id LIMIT ' . (self::MAX_PAGES+1) . ($mysql ? ' FOR UPDATE' : ''));
        $query->execute([$site]);
        $aliases = [$path,ltrim($path,'/')];
        if ($origin !== '') { $aliases[] = $origin . $path; }
        $pages = [];
        $excluded = $unavailable = $seen = 0;
        $truncated = false;
        while (is_array($row=$query->fetch(PDO::FETCH_ASSOC))) {
            if (++$seen > self::MAX_PAGES) { $truncated=true;break; }
            $placement = self::placements($row['schema_json'] ?? null,$aliases);
            if ($placement === 'protected') { ++$excluded;continue; }
            $id=filter_var($row['id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($placement === null || $id === false || !is_string($row['title'] ?? null) || !is_string($row['slug'] ?? null)) {
                ++$unavailable;continue;
            }
            if ($placement['uses'] > 0) {
                $pages[] = [
                    'id' => $id,
                    'title' => $row['title'],
                    'route' => $row['slug'],
                    'version' => BuilderPageVersion::fromPage($row)->value,
                    'revision' => $placement['can_target'] ? BuilderPageVersion::revision($row['current_revision_id']) : null,
                    'uses' => $placement['uses'],
                    'blocks' => $placement['blocks'],
                    'more_blocks' => $placement['more_blocks'],
                ];
            }
        }
        $query->closeCursor();
        return ['pages'=>$pages,'excluded'=>$excluded,'unavailable'=>$unavailable,'truncated'=>$truncated];
    }

    /**
     * @param list<string> $aliases
     * @return array{can_target:bool,uses:int,blocks:list<BlockUse>,more_blocks:int}|'protected'|null
     */
    private static function placements(mixed $raw, array $aliases): array|string|null
    {
        if (!is_string($raw) || $raw === '' || strlen($raw) > self::MAX_SCHEMA_BYTES) { return null; }
        try {
            /** @var mixed $decoded */
            $decoded = json_decode($raw,false,48,JSON_THROW_ON_ERROR);
            if (!$decoded instanceof stdClass) { return null; }
            $schema=get_object_vars($decoded);
            if (($schema['page_access'] ?? null) instanceof stdClass) {
                $schema['page_access']=get_object_vars($schema['page_access']);
            }
            if (BuilderPageAccess::policy($schema)!==null) { return 'protected'; }
        } catch (JsonException|RuntimeException) { return null; }
        if ((array_key_exists('version',$schema) && !in_array($schema['version'],[1,2],true))
            || !is_array($schema['sections'] ?? null) || !array_is_list($schema['sections'])) { return null; }
        $stack = ($schema['version'] ?? null) === BuilderBlockStack::VERSION;
        $sections = $schema['sections'];
        $uses = $more = 0;
        $blocks = [];
        foreach ($sections as $index => $section) {
            if (!$section instanceof stdClass) { return null; }
            $photos = self::matchingPhotos($section, $aliases, $stack);
            if ($photos === null) { return null; }
            if ($photos === []) { continue; }
            $uses += count($photos);
            if (count($blocks) >= self::MAX_VISIBLE_BLOCK_USES) { ++$more; continue; }
            $blocks[] = [
                'position' => $index + 1,
                'label' => match ($section->type) {
                    'hero' => 'Hero', 'content' => 'Text', 'cards' => 'Service cards', 'gallery' => 'Gallery',
                    'testimonials' => 'Testimonials', default => 'Image block',
                },
                'uses' => count($photos),
                'draft_only' => ($section->draft_only ?? null) === true,
                'photos' => array_slice($photos, 0, BuilderBlockStack::MAX_ITEMS),
            ];
        }
        // Classic pages rebuild their stack from form fields. Only a known, ordered
        // block stack can use a position as an address in the visual editor.
        return [
            'can_target' => $stack && count($sections) <= BuilderBlockStack::MAX_BLOCKS,
            'uses' => $uses, 'blocks' => $blocks, 'more_blocks' => $more,
        ];
    }

    /**
     * Keep item numbers from the original list, including siblings without a photo.
     * Never copy draft descriptions, captions or paths into the report.
     *
     * @param list<string> $aliases
     * @return list<PhotoUse>|null
     */
    private static function matchingPhotos(stdClass $section, array $aliases, bool $stack): ?array
    {
        $type = $section->type ?? null;
        if (!is_string($type)) { return null; }
        if ($type === 'hero' || $type === 'content') {
            if (!isset($section->image_url)) { return []; }
            if (!is_string($section->image_url)) { return null; }
            if (!in_array($section->image_url, $aliases, true)) { return []; }
            // The classic hero renderer always uses the library alternative.
            $description = $type === 'hero' && !$stack ? null : ($section->image_alt ?? null);
            return [self::photo(null, $description)];
        }
        if (!in_array($type, ['cards', 'testimonials', 'gallery'], true)) {
            return in_array($type, ['features', 'form', 'cta', 'faq', 'facts', 'process', 'pricing'], true) ? [] : null;
        }
        $key = $type === 'testimonials' ? 'quotes' : 'items';
        if (!isset($section->{$key})) { return []; }
        $items = $section->{$key};
        if (!is_array($items) || !array_is_list($items)) { return null; }
        $settings = [];
        if ($type === 'gallery' && isset($section->photo_settings)) {
            try {
                $settings = BuilderImageSettings::gallery($section->photo_settings, count($items));
            } catch (DomainException) {
                // We can still locate the image, but cannot pair it with a description.
                $settings = null;
            }
        }
        $matches = [];
        foreach ($items as $index => $item) {
            if ($type === 'gallery') {
                if (!is_string($item)) { return null; }
                if (!in_array($item, $aliases, true)) { continue; }
                $label = 'Photo ' . ($index + 1);
                $matches[] = $settings === null
                    ? ['item' => $label, 'description' => 'unknown']
                    : self::photo($label, $settings[$index]['alt'] ?? null);
            } else {
                if (!$item instanceof stdClass) { return null; }
                if (!isset($item->image_url)) { continue; }
                if (!is_string($item->image_url)) { return null; }
                if (in_array($item->image_url, $aliases, true)) {
                    $label = ($type === 'cards' ? 'Card ' : 'Quote ') . ($index + 1);
                    $matches[] = self::photo($label, $item->image_alt ?? null);
                }
            }
        }
        return $matches;
    }

    /** @return PhotoUse */
    private static function photo(?string $item, mixed $description): array
    {
        // An explicit empty string opts out of the default, even if that default
        // changes later. A decorative photo may intentionally have no text.
        return ['item' => $item, 'description' => match (true) {
            $description === null => 'default',
            !is_string($description) => 'unknown',
            trim($description) === '' => 'blank',
            default => 'custom',
        }];
    }
}
