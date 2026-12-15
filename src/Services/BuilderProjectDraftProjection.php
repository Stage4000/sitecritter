<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;

/** Fixed, editable text-and-image draft subset; not a project importer. */
final class BuilderProjectDraftProjection
{
    public static function canPrepare(bool $eligibleHomepage, int $unavailablePages, int $pageCount): bool
    {
        return $eligibleHomepage && $unavailablePages === 0 && $pageCount <= BuilderProjectManifest::MAX_PAGES;
    }

    /**
     * @param array{website:int,site:array<string,mixed>,pages:list<array{route:string,title:string,seo_title:mixed,seo_description:mixed,schema:string}>,report:array{pages:list<array{route:string,title:string}>,protected_pages:int,unavailable_pages:int,eligible_homepage:bool}} $snapshot
     * @param callable(string):(array{status:'available',bytes:string,mime:string,alt:string}|array{status:'unsupported'|'unavailable'}) $readImage
     * @return array{manifest:string,members:array<string,string>}
     */
    public static function project(array $snapshot, callable $readImage): array
    {
        if (!self::canPrepare($snapshot['report']['eligible_homepage'], $snapshot['report']['unavailable_pages'],
            count($snapshot['pages']))) {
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
            // Features have no archive dependencies. Keep their exact positions
            // while the remaining projections resolve media and page links.
            $features = [];
            /** @var mixed $source */
            foreach ($saved['sections'] as $position=>$source) {
                if (is_array($source) && ($source['type'] ?? null) === 'features') {
                    $features[$position] = BuilderProjectFeaturesBlock::normalize($source,false);
                    unset($saved['sections'][$position]);
                }
            }
            $sections = $imageRefs = $routeRefs = [];
            /**
             * @param array<array-key,mixed> $source
             * @param array<string,mixed> $result
             * @return array<string,mixed>
             */
            $projectImage = static function (array $source,array $result) use ($readImage,&$seenPaths,&$seenDigests,&$assets,&$members,&$total,&$imageRefs): array {
            $path = $source['image_url'] ?? '';
            if (array_key_exists('image_focus', $source)) {
                if ($path === '') { throw new DomainException('A saved focus point has no picture.'); }
                $result['image_focus'] = BuilderImageSettings::focus($source['image_focus']);
            }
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
                $result['image_asset'] = $placement['asset'];
                $result['image_alt'] = BuilderProjectDraftPage::text(is_string($source['image_alt'] ?? null) ? $source['image_alt'] : $placement['alt']);
            }
                return $result;
            };
            foreach ($saved['sections'] as $section) {
                if (is_array($section) && ($section['type'] ?? null) === 'facts') {
                    $sections[] = self::projectFacts($section);
                    continue;
                }
                if (!is_array($section) || !in_array($section['type'] ?? null, ['hero','content','image','cards','faq','gallery'], true)) {
                    throw new DomainException('A saved page contains a block that this editable project format does not support yet.');
                }
                $block = ['type'=>$section['type']];
                $textFields = ['eyebrow','heading','subheading','body','caption'];
                $linkLabels = ['cta_url'=>['cta_label'],'button_url'=>['button_label','button_text'],'link_url'=>[]];
                $recognized = array_fill_keys(array_merge($textFields,array_keys($linkLabels),['type','style','button','image_url','image_alt','image_focus'],...array_values($linkLabels)),true);
                if (in_array($section['type'], ['cards','gallery'], true)) {
                    $recognized = ['type'=>true,'heading'=>true,'style'=>true,'items'=>true];
                    if ($section['type'] === 'gallery') { $recognized['photo_settings'] = true; }
                } elseif ($section['type'] === 'faq') {
                    $recognized = ['type'=>true,'heading'=>true,'style'=>true,'entries'=>true];
                    $block['entries'] = BuilderProjectDraftPage::faqEntries($section['entries'] ?? null);
                }
                /** @var mixed $value */
                foreach ($section as $field=>$value) {
                    if (!is_string($field) || preg_match('/\A[a-z][a-z0-9_]*\z/D',$field) !== 1) {
                        throw new DomainException('A saved project block has a malformed field name; no partial archive was built.');
                    }
                    if (!isset($recognized[$field]) && !in_array($value,[null,'',[]],true)) {
                        throw new DomainException('A saved project block contains unsupported content; no partial archive was built.');
                    }
                }
                foreach ($textFields as $field) {
                    if (array_key_exists($field,$section)) { $block[$field] = BuilderProjectDraftPage::text($section[$field]); }
                }
                $style = $section['style'] ?? [];
                if (!is_array($style) || array_diff_key($style,['layout'=>true,'tone'=>true,'spacing'=>true,'animation'=>true]) !== []) {
                    throw new DomainException('A saved project block uses unsupported style settings.');
                }
                foreach ($style as $key=>$value) {
                    if (!is_string($value) || preg_match('/\\A[a-z][a-z0-9-]{0,40}\\z/D',$value) !== 1
                        || ($key === 'animation' && !in_array($value, ['soft-fade','rise'], true))) {
                        throw new DomainException('A saved project block uses unsupported style settings.');
                    }
                    $block['style'][$key] = $value;
                }
                BuilderProjectDraftPage::requireStylePreserved($style, $section['type']);
                $button = $section['button'] ?? null;
                if ($button !== null) {
                    if (!is_array($button) || array_diff_key($button,['label'=>true,'url'=>true]) !== []) {
                        throw new DomainException('A saved project button uses unsupported settings.');
                    }
                    $label = BuilderProjectDraftPage::text($button['label'] ?? '');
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
                        if (array_key_exists($label,$section)) { $block[$label] = BuilderProjectDraftPage::text($section[$label]); }
                    }
                }
                $block = $projectImage($section,$block);
                if ($section['type'] === 'gallery') {
                    $items = $section['items'] ?? null;
                    if (!is_array($items) || !array_is_list($items) || count($items) > BuilderBlockStack::MAX_ITEMS) {
                        throw new DomainException('A saved Gallery needs an ordered list of up to twelve pictures.');
                    }
                    $block['items'] = [];
                    foreach ($items as $path) {
                        if (!is_string($path) || $path === '') {
                            throw new DomainException('A saved Gallery contains an invalid picture; no partial archive was built.');
                        }
                        $image = $projectImage(['image_url'=>$path],[]);
                        if (!is_string($image['image_asset'] ?? null)) {
                            throw new DomainException('A saved Gallery picture could not be verified.');
                        }
                        $block['items'][] = $image['image_asset'];
                    }
                    if (array_key_exists('photo_settings', $section)) {
                        $block['photo_settings'] = BuilderProjectDraftPage::photoSettings($section['photo_settings'], count($items));
                    }
                }
                if ($section['type'] === 'cards') {
                    $items = $section['items'] ?? null;
                    if (!is_array($items) || !array_is_list($items) || count($items) > 6) {
                        throw new DomainException('A saved Cards block needs an ordered list of up to six cards.');
                    }
                    $block['items'] = [];
                    foreach ($items as $item) {
                        if (!is_array($item) || array_diff_key($item,['heading'=>true,'body'=>true,'image_url'=>true,'image_alt'=>true,'image_focus'=>true,'button'=>true]) !== []) {
                            throw new DomainException('A saved card contains fields that cannot be preserved.');
                        }
                        $card = ['heading'=>BuilderProjectDraftPage::text($item['heading'] ?? ''),'body'=>BuilderProjectDraftPage::text($item['body'] ?? '')];
                        $card = $projectImage($item,$card);
                        if (!isset($card['image_asset']) && ($item['image_alt'] ?? '') !== '') {
                            throw new DomainException('A saved card has image text but no verified picture; no partial card was exported.');
                        }

                        $action = $item['button'] ?? null;
                        if ($action !== null) {
                            if (!is_array($action) || array_diff_key($action,['label'=>true,'url'=>true]) !== []) {
                                throw new DomainException('A saved card action contains fields that cannot be preserved.');
                            }
                            $label = BuilderProjectDraftPage::text($action['label'] ?? '');
                            /** @var mixed $url */
                            $url = $action['url'] ?? '';
                            if ($label !== '' || $url !== '') {
                                $route = self::linkRoute($url,$routes,$unresolved);
                                if ($route === null || $label === '') {
                                    throw new DomainException('A saved card action must link to an included page with its full label; no partial card was exported.');
                                }
                                $routeRefs[$route] = true;
                                $card['button'] = ['label'=>$label,'route'=>$route];
                            }
                        }
                        $block['items'][] = $card;
                    }
                }
                $sections[] = $block;
            }
            foreach ($features as $position=>$feature) {
                array_splice($sections,$position,0,[$feature]);
            }
            $bytes = json_encode(['version'=>1,'blocks'=>$sections], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            self::countBytes($total, strlen($bytes));
            $file = 'pages/' . $pageId . '.json';
            $members[$file] = $bytes;
            $pageRecords[] = ['id'=>$pageId,'title'=>BuilderProjectDraftPage::text($page['title']),'route'=>$page['route'],
                'seo_title'=>BuilderProjectDraftPage::text($page['seo_title']),'seo_description'=>BuilderProjectDraftPage::text($page['seo_description']),
                'file'=>$file,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),
                'asset_refs'=>array_keys($imageRefs),'route_refs'=>array_keys($routeRefs)];
        }
        $manifest = json_encode(['format'=>BuilderProjectManifest::FORMAT,'version'=>BuilderProjectManifest::VERSION,
            'site'=>array_map(BuilderProjectDraftPage::text(...),$snapshot['site']),'pages'=>$pageRecords,'assets'=>$assets,
            'omitted'=>['protected_pages'=>$snapshot['report']['protected_pages'],'unavailable_media'=>0,'unresolved_links'=>$unresolved]],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::countBytes($total, strlen($manifest));
        return ['manifest'=>$manifest,'members'=>$members];
    }

    /** @param array<array-key,mixed> $section
     * @return array<string,mixed>
     */
    private static function projectFacts(array $section): array
    {
        if (array_diff_key($section,['type'=>true,'heading'=>true,'style'=>true,'facts'=>true]) !== []) {
            throw new DomainException('A saved Quick Facts block contains fields that cannot be preserved.');
        }
        $section['facts'] = BuilderProjectDraftPage::facts($section['facts'] ?? null);
        if (($section['style'] ?? null) === []) { unset($section['style']); }
        // The same verified style, heading and ordered fact shape is used by export and import.
        $blocks = BuilderProjectDraftPage::inspect(json_encode(['version'=>1,'blocks'=>[$section]],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),[],[]);
        return $blocks[0] ?? throw new DomainException('The saved Quick Facts block could not be prepared.');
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

    private static function countBytes(int &$bytes, int $more): void
    {
        $bytes += $more;
        if ($bytes > BuilderProjectManifest::MAX_DECLARED_BYTES) {
            throw new DomainException('This Builder project exceeds its total size limit; no partial archive was built.');
        }
    }
}
