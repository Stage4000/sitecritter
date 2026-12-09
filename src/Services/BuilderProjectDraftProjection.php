<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Fixed, editable text-and-image draft subset; not a project importer. */
final class BuilderProjectDraftProjection
{
    /**
     * @param array{website:int,site:array<string,mixed>,pages:list<array{route:string,title:string,seo_title:mixed,seo_description:mixed,schema:string}>,report:array{pages:list<array{route:string,title:string}>,protected_pages:int,unavailable_pages:int,eligible_homepage:bool}} $snapshot
     * @param callable(string):(array{status:'available',bytes:string,mime:string,alt:string}|array{status:'unsupported'|'unavailable'}) $readImage
     * @return array{manifest:string,members:array<string,string>}
     */
    public static function project(array $snapshot, callable $readImage): array
    {
        if (!$snapshot['report']['eligible_homepage'] || $snapshot['report']['unavailable_pages'] > 0
            || count($snapshot['pages']) > BuilderProjectManifest::MAX_PAGES) {
            throw new DomainException('The project needs an eligible saved homepage, readable drafts and no more than 32 pages.');
        }
        $routes = array_fill_keys(array_column($snapshot['pages'], 'route'), true);
        $pageRecords = $assets = $members = $seenPaths = $seenDigests = [];
        $unresolved = $total = 0;
        foreach ($snapshot['pages'] as $index => $page) {
            $pageId = 'page-' . ($index + 1);
            /** @var mixed $saved */
            $saved = json_decode($page['schema'], true, 48, JSON_THROW_ON_ERROR);
            if (!is_array($saved) || !is_array($saved['sections'] ?? null) || !array_is_list($saved['sections'])
                || count($saved['sections']) > 64) {
                throw new DomainException('A saved Builder page has unsupported or oversized structured content.');
            }
            $sections = $imageRefs = $routeRefs = [];
            foreach ($saved['sections'] as $section) {
                if (!is_array($section) || !in_array($section['type'] ?? null, ['hero','content','image'], true)) {
                    throw new DomainException('A saved page contains a block that this editable project format does not support yet.');
                }
                $block = ['type'=>$section['type']];
                $textFields = ['eyebrow','heading','subheading','body','caption'];
                $linkLabels = ['cta_url'=>['cta_label'],'button_url'=>['button_label','button_text'],'link_url'=>[]];
                foreach (array_keys($section) as $field) {
                    if (!is_string($field) || preg_match('/\A[a-z][a-z0-9_]*\z/D',$field) !== 1) {
                        throw new DomainException('A saved project block has a malformed field name; no partial archive was built.');
                    }
                    if (!in_array($field,$textFields,true) && !isset($linkLabels[$field])
                        && !in_array($field,['type','style','button','image_url','image_alt','cta_label','button_label','button_text'],true)
                        && !in_array($section[$field],[null,'',[]],true)) {
                        throw new DomainException('A saved project block contains unsupported content; no partial archive was built.');
                    }
                }
                foreach ($textFields as $field) {
                    if (array_key_exists($field,$section)) { $block[$field] = self::plainText($section[$field]); }
                }
                $style = $section['style'] ?? [];
                if (!is_array($style) || array_diff_key($style,['layout'=>true,'tone'=>true,'spacing'=>true]) !== []) {
                    throw new DomainException('A saved project block uses unsupported style settings.');
                }
                foreach ($style as $key=>$value) {
                    if (!is_string($value) || preg_match('/\\A[a-z][a-z0-9-]{0,40}\\z/D',$value) !== 1) {
                        throw new DomainException('A saved project block uses unsupported style settings.');
                    }
                    $block['style'][$key] = $value;
                }
                $button = $section['button'] ?? null;
                if ($button !== null) {
                    if (!is_array($button) || array_diff_key($button,['label'=>true,'url'=>true]) !== []) {
                        throw new DomainException('A saved project button uses unsupported settings.');
                    }
                    $label = self::plainText($button['label'] ?? '');
                    $route = self::linkRoute($button['url'] ?? '',$routes,$unresolved);
                    if ($route !== null) {
                        $routeRefs[$route] = true;
                        $block['button'] = ['label'=>$label,'route'=>$route];
                    }
                }
                foreach ($linkLabels as $field=>$labels) {
                    $route = self::linkRoute($section[$field] ?? '',$routes,$unresolved);
                    if ($route === null) { continue; }
                    $routeRefs[$route] = true;
                    $block[$field . '_route'] = $route;
                    foreach ($labels as $label) {
                        if (array_key_exists($label,$section)) { $block[$label] = self::plainText($section[$label]); }
                    }
                }
                $path = $section['image_url'] ?? '';
                if ($path !== '') {
                    if (!is_string($path)) { throw new DomainException('A saved Builder image reference is invalid.'); }
                    if (!isset($seenPaths[$path])) {
                        $image = $readImage($path);
                        if ($image['status'] !== 'available') {
                            throw new DomainException('A saved Builder picture is unavailable or is not an eligible native upload.');
                        }
                        $binary = $image['bytes'];
                        $digest = hash('sha256', $binary);
                        $extent = match ($image['mime']) {
                            'image/png'=>'png', 'image/jpeg'=>'jpg', 'image/gif'=>'gif', 'image/webp'=>'webp',
                            default=>throw new DomainException('A saved Builder picture type is unsupported.'),
                        };
                        if (!isset($seenDigests[$digest])) {
                            if (count($assets) >= BuilderProjectManifest::MAX_ASSETS) {
                                throw new DomainException('More than 64 distinct images are used; no partial Builder project was built.');
                            }
                            $asset = 'image-' . (count($assets) + 1);
                            $file = 'media/' . $asset . '.' . $extent;
                            $size = strlen($binary);
                            if ($size < 1 || $size > BuilderProjectManifest::MAX_ASSET_BYTES) {
                                throw new DomainException('A Builder project picture exceeds its per-image size limit.');
                            }
                            self::countBytes($total, $size);
                            $seenDigests[$digest] = $asset;
                            $assets[] = ['id'=>$asset,'file'=>$file,'mime'=>$image['mime'],'bytes'=>$size,'sha256'=>$digest];
                            $members[$file] = $binary;
                        }
                        $seenPaths[$path] = ['asset'=>$seenDigests[$digest], 'alt'=>$image['alt']];
                    }
                    $placement = $seenPaths[$path];
                    $imageRefs[$placement['asset']] = true;
                    $block['image_asset'] = $placement['asset'];
                    $block['image_alt'] = self::plainText(is_string($section['image_alt'] ?? null) ? $section['image_alt'] : $placement['alt']);
                }
                $sections[] = $block;
            }
            $bytes = json_encode(['version'=>1,'blocks'=>$sections], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            self::countBytes($total, strlen($bytes));
            $file = 'pages/' . $pageId . '.json';
            $members[$file] = $bytes;
            $pageRecords[] = ['id'=>$pageId,'title'=>self::plainText($page['title']),'route'=>$page['route'],
                'seo_title'=>self::plainText($page['seo_title']),'seo_description'=>self::plainText($page['seo_description']),
                'file'=>$file,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),
                'asset_refs'=>array_keys($imageRefs),'route_refs'=>array_keys($routeRefs)];
        }
        $manifest = json_encode(['format'=>BuilderProjectManifest::FORMAT,'version'=>BuilderProjectManifest::VERSION,
            'site'=>array_map(self::plainText(...),$snapshot['site']),'pages'=>$pageRecords,'assets'=>$assets,
            'omitted'=>['protected_pages'=>$snapshot['report']['protected_pages'],'unavailable_media'=>0,'unresolved_links'=>$unresolved]],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::countBytes($total, strlen($manifest));
        return ['manifest'=>$manifest,'members'=>$members];
    }

    /** @param array<string,true> $routes */
    private static function linkRoute(mixed $url, array $routes, int &$unresolved): ?string
    {
        if ($url === '') { return null; }
        if (!is_string($url)) { throw new DomainException('A saved Builder link is invalid.'); }
        $canonical = str_starts_with($url,'/') && !str_starts_with($url,'//')
            && !str_contains($url,'?') && !str_contains($url,'#')
            ? BuilderLinkReview::pagePath($url) : null;
        if ($canonical !== null && isset($routes[$canonical])) { return $canonical; }
        ++$unresolved;
        return null;
    }

    private static function plainText(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 65536 || !mb_check_encoding($value,'UTF-8')
            || preg_match('/[\x00-\x08\x0b-\x0c\x0e-\x1f\x7f]/D',$value) !== 0
            || preg_match('~<\s*/?\s*[a-z][^>]*>~iD',$value) !== 0) {
            throw new DomainException('A saved Builder text field is unsupported or oversized; no code or markup was packaged.');
        }
        return $value;
    }

    private static function countBytes(int &$bytes, int $more): void
    {
        $bytes += $more;
        if ($bytes > BuilderProjectManifest::MAX_DECLARED_BYTES) {
            throw new DomainException('This Builder project exceeds its total size limit; no partial archive was built.');
        }
    }
}
