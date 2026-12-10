<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use JsonException;
use stdClass;

/**
 * Validates only the declared inventory in project.json. It grants no account,
 * media, archive-member, draft-write or publish authority.
 *
 * @psalm-api Versioned format boundary for the native Builder package workflow.
 * @psalm-type ProjectPage = array{id:string,route:string,title:string,seo_title:string,seo_description:string,file:string,bytes:int,sha256:string,asset_refs:list<string>,route_refs:list<string>}
 * @psalm-type ProjectAsset = array{id:string,file:string,mime:string,bytes:int,sha256:string}
 */
final class BuilderProjectManifest
{
    /** @var string */
    public const FORMAT = 'sitecritter.builder.project';
    /** @var int */
    public const VERSION = 1;
    /** @var int */
    public const MAX_MANIFEST_BYTES = 131072;
    /** @var int */
    public const MAX_PAGE_BYTES = 262144;
    /** @var int */
    public const MAX_ASSET_BYTES = 2097152;
    /** @var int */
    public const MAX_DECLARED_BYTES = 16777216;
    /** @var int */
    public const MAX_PAGES = 32;
    /** @var int */
    public const MAX_ASSETS = 64;

    /** @var array<string,string> */
    private const IMAGE_EXTENSIONS = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];

    /**
     * @return array{site:array{name:string,accent:string,footer_text:string,seo_title:string,seo_description:string},pages:list<ProjectPage>,assets:list<ProjectAsset>,omitted:array{protected_pages:int,unavailable_media:int,unresolved_links:int},missing_assets:list<array{page:string,id:string}>,missing_routes:list<array{page:string,route:string}>}
     */
    public static function inspect(string $json): array
    {
        if ($json === '' || strlen($json) > self::MAX_MANIFEST_BYTES) {
            throw new DomainException('The Builder project manifest exceeds its byte limit or is empty.');
        }
        try {
            $manifest = self::record(json_decode($json, false, 16, JSON_THROW_ON_ERROR),
                ['format','version','site','pages','assets','omitted']);
            self::assertUniqueObjectKeys($json);
        } catch (JsonException) {
            throw new DomainException('The Builder project manifest is not valid JSON.');
        }
        if (($manifest['format'] ?? null) !== self::FORMAT || ($manifest['version'] ?? null) !== self::VERSION) {
            throw new DomainException('This Builder project format or version is not supported.');
        }
        $site = self::site($manifest['site'] ?? null);
        $omissions = self::record($manifest['omitted'] ?? null, ['protected_pages','unavailable_media','unresolved_links']);
        $omitted = ['protected_pages'=>self::integer($omissions['protected_pages'] ?? null, 0, 10000),
            'unavailable_media'=>self::integer($omissions['unavailable_media'] ?? null, 0, 10000),
            'unresolved_links'=>self::integer($omissions['unresolved_links'] ?? null, 0, 10000)];

        $pages = [];
        $pageIds = [];
        $routes = [];
        $members = ['project.json'=>true];
        $declaredBytes = strlen($json);
        $pageList = self::items($manifest['pages'] ?? null, 1, self::MAX_PAGES);
        foreach (array_keys($pageList) as $index) {
            $page = self::page($pageList[$index]);
            if (isset($pageIds[$page['id']]) || isset($routes[$page['route']]) || isset($members[$page['file']])) {
                throw new DomainException('Builder project pages have duplicate IDs, routes, or member paths.');
            }
            $pageIds[$page['id']] = $routes[$page['route']] = $members[$page['file']] = true;
            $pages[] = $page;
            $declaredBytes += $page['bytes'];
        }
        if (!isset($routes['/'])) {
            throw new DomainException('A Builder project needs one homepage at /.');
        }

        $assets = [];
        $assetIds = [];
        $assetList = self::items($manifest['assets'] ?? null, 0, self::MAX_ASSETS);
        foreach (array_keys($assetList) as $index) {
            $asset = self::asset($assetList[$index]);
            if (isset($assetIds[$asset['id']]) || isset($members[$asset['file']])) {
                throw new DomainException('Builder project images have duplicate IDs or member paths.');
            }
            $assetIds[$asset['id']] = $members[$asset['file']] = true;
            $assets[] = $asset;
            $declaredBytes += $asset['bytes'];
        }
        if ($declaredBytes > self::MAX_DECLARED_BYTES) {
            throw new DomainException('The declared Builder project content exceeds its total byte limit.');
        }

        $usedAssets = [];
        $missingAssets = [];
        $missingRoutes = [];
        foreach ($pages as $page) {
            foreach ($page['asset_refs'] as $id) {
                $usedAssets[$id] = true;
                if (!isset($assetIds[$id])) { $missingAssets[] = ['page'=>$page['route'],'id'=>$id]; }
            }
            foreach ($page['route_refs'] as $route) {
                if (!isset($routes[$route])) { $missingRoutes[] = ['page'=>$page['route'],'route'=>$route]; }
            }
        }
        if (array_diff_key($assetIds, $usedAssets) !== []) {
            throw new DomainException('Include only images referenced by the included Builder project pages.');
        }

        return ['site'=>$site,'pages'=>$pages,'assets'=>$assets,'omitted'=>$omitted,
            'missing_assets'=>$missingAssets,'missing_routes'=>$missingRoutes];
    }

    /** @return array{name:string,accent:string,footer_text:string,seo_title:string,seo_description:string} */
    private static function site(mixed $raw): array
    {
        $record = self::record($raw, ['name','accent','footer_text','seo_title','seo_description']);
        $accent = self::text($record['accent'] ?? null, 7, true);
        if (preg_match('/\A#[a-fA-F0-9]{6}\z/D', $accent) !== 1) {
            throw new DomainException('The Builder project site accent is not valid.');
        }
        return ['name'=>self::text($record['name'] ?? null, 200, true), 'accent'=>strtolower($accent),
            'footer_text'=>self::text($record['footer_text'] ?? null, 500, false, true),
            'seo_title'=>self::text($record['seo_title'] ?? null, 200),
            'seo_description'=>self::text($record['seo_description'] ?? null, 500)];
    }

    /** @return ProjectPage */
    private static function page(mixed $raw): array
    {
        $record = self::record($raw, ['id','route','title','seo_title','seo_description','file','bytes','sha256','asset_refs','route_refs']);
        $id = self::id($record['id'] ?? null);
        $file = 'pages/' . $id . '.json';
        if (($record['file'] ?? null) !== $file) {
            throw new DomainException('A Builder project page member does not match its package-local ID.');
        }
        $assetRefs = [];
        $routeRefs = [];
        $rawAssets = self::items($record['asset_refs'] ?? null, 0, self::MAX_ASSETS);
        $rawRoutes = self::items($record['route_refs'] ?? null, 0, self::MAX_ASSETS);
        foreach (array_keys($rawAssets) as $index) { $assetRefs[] = self::id($rawAssets[$index]); }
        foreach (array_keys($rawRoutes) as $index) { $routeRefs[] = self::route($rawRoutes[$index]); }
        if (count($assetRefs) !== count(array_unique($assetRefs)) || count($routeRefs) !== count(array_unique($routeRefs))) {
            throw new DomainException('A Builder project page repeats a declared reference.');
        }
        return ['id'=>$id,'route'=>self::route($record['route'] ?? null),
            'title'=>self::text($record['title'] ?? null, 200, true),
            'seo_title'=>self::text($record['seo_title'] ?? null, 200),
            'seo_description'=>self::text($record['seo_description'] ?? null, 500),'file'=>$file,
            'bytes'=>self::integer($record['bytes'] ?? null, 1, self::MAX_PAGE_BYTES),
            'sha256'=>self::digest($record['sha256'] ?? null),'asset_refs'=>$assetRefs,'route_refs'=>$routeRefs];
    }

    /** @return ProjectAsset */
    private static function asset(mixed $raw): array
    {
        $record = self::record($raw, ['id','file','mime','bytes','sha256']);
        $id = self::id($record['id'] ?? null);
        $mime = self::text($record['mime'] ?? null, 20, true);
        if (!isset(self::IMAGE_EXTENSIONS[$mime])) {
            throw new DomainException('Only supported image types are declared in a Builder project.');
        }
        $file = 'media/' . $id . '.' . self::IMAGE_EXTENSIONS[$mime];
        if (($record['file'] ?? null) !== $file) {
            throw new DomainException('A Builder project image member does not match its package-local ID and type.');
        }
        return ['id'=>$id,'file'=>$file,'mime'=>$mime,
            'bytes'=>self::integer($record['bytes'] ?? null, 1, self::MAX_ASSET_BYTES),'sha256'=>self::digest($record['sha256'] ?? null)];
    }

    /** The input is already valid JSON. Preserve object identity even for escaped or repeated keys. */
    public static function assertUniqueObjectKeys(string $json): void
    {
        $objects = [];
        $length = strlen($json);
        for ($i = 0; $i < $length; ++$i) {
            if ($json[$i] === '{') { $objects[] = []; continue; }
            if ($json[$i] === '}') { array_pop($objects); continue; }
            if ($json[$i] !== '"') { continue; }
            $start = $i++;
            while ($i < $length && $json[$i] !== '"') {
                $i += $json[$i] === '\\' ? 2 : 1;
            }
            $next = $i + 1;
            while ($next < $length && in_array($json[$next], [' ', "\t", "\r", "\n"], true)) { ++$next; }
            if ($next >= $length || $json[$next] !== ':') { continue; }
            /** @var mixed $key */
            $key = json_decode(substr($json, $start, $i - $start + 1), true, 2, JSON_THROW_ON_ERROR);
            $scope = count($objects) - 1;
            if (!is_string($key) || !isset($objects[$scope]) || isset($objects[$scope][$key])) {
                throw new DomainException('A Builder project JSON record repeats an object field.');
            }
            $objects[$scope][$key] = true;
        }
    }

    /** @param list<string> $keys
     * @return array<mixed>
     */
    private static function record(mixed $raw, array $keys): array
    {
        if (!$raw instanceof stdClass) {
            throw new DomainException('A Builder project record must be a JSON object.');
        }
        $fields = get_object_vars($raw);
        if (count($fields) !== count($keys) || array_diff($keys, array_keys($fields)) !== []) {
            throw new DomainException('The Builder project manifest has missing or unsupported fields.');
        }
        return $fields;
    }

    /** @return list<mixed> */
    private static function items(mixed $raw, int $min, int $max): array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) < $min || count($raw) > $max) {
            throw new DomainException('A Builder project list is not valid or exceeds its size limit.');
        }
        return $raw;
    }

    private static function text(mixed $raw, int $max, bool $required = false, bool $allowLineBreaks = false): string
    {
        $controls = $allowLineBreaks ? '/[\x00-\x09\x0b\x0c\x0e-\x1f\x7f]/' : '/[\x00-\x1f\x7f]/';
        if (!is_string($raw) || strlen($raw) > $max || preg_match('//u', $raw) !== 1
            || preg_match($controls, $raw) !== 0 || ($required && trim($raw) === '')) {
            throw new DomainException('A Builder project text field is missing, invalid, or too long.');
        }
        return $raw;
    }

    private static function integer(mixed $raw, int $min, int $max): int
    {
        if (!is_int($raw) || $raw < $min || $raw > $max) {
            throw new DomainException('A Builder project byte count or omission count is out of bounds.');
        }
        return $raw;
    }

    private static function id(mixed $raw): string
    {
        if (!is_string($raw) || strlen($raw) > 48 || preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/D', $raw) !== 1) {
            throw new DomainException('This Builder project has an invalid package-local ID.');
        }
        return $raw;
    }

    private static function route(mixed $raw): string
    {
        if (!is_string($raw) || strlen($raw) > 190
            || ($raw !== '/' && preg_match('~\A/(?:[a-z0-9]+(?:-[a-z0-9]+)*/)*[a-z0-9]+(?:-[a-z0-9]+)*\z~D', $raw) !== 1)) {
            throw new DomainException('A Builder project page route is not a canonical local path.');
        }
        return $raw;
    }

    private static function digest(mixed $raw): string
    {
        if (!is_string($raw) || preg_match('/\A[a-f0-9]{64}\z/D', $raw) !== 1) {
            throw new DomainException('The Builder project has an invalid member digest.');
        }
        return $raw;
    }
}
