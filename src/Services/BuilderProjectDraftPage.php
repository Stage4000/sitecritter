<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use JsonException;
use stdClass;

/** Verify the same inert, editable v1 page format emitted by the native project writer. */
final class BuilderProjectDraftPage
{
    /**
     * @param list<string> $declaredAssets
     * @param list<string> $declaredRoutes
     * @return list<array<string,mixed>>
     */
    public static function inspect(string $json, array $declaredAssets, array $declaredRoutes): array
    {
        if ($json === '' || strlen($json) > BuilderProjectManifest::MAX_PAGE_BYTES) {
            throw new DomainException('The editable Builder project page exceeds its size limit.');
        }
        try {
            $raw = json_decode($json,false,48,JSON_THROW_ON_ERROR);
            BuilderProjectManifest::assertUniqueObjectKeys($json);
        } catch (JsonException) {
            throw new DomainException('The editable Builder project page is not valid JSON.');
        }
        if (!$raw instanceof stdClass) { throw new DomainException('The editable Builder page needs a JSON object.'); }
        $page = get_object_vars($raw);
        if (array_diff_key($page,['version'=>true,'blocks'=>true]) !== [] || ($page['version'] ?? null) !== 1
            || !is_array($page['blocks'] ?? null) || !array_is_list($page['blocks']) || count($page['blocks']) > 64) {
            throw new DomainException('This editable Builder page version or block list is not supported.');
        }
        $assets = $routes = $blocks = [];
        $textFields = ['eyebrow','heading','subheading','body','caption'];
        $linkLabels = ['cta_url_route'=>['cta_label'],'button_url_route'=>['button_label','button_text'],'link_url_route'=>[]];
        $known = array_fill_keys(array_merge($textFields,array_keys($linkLabels),['type','style','button','image_asset','image_alt'],...array_values($linkLabels)),true);
        foreach ($page['blocks'] as $rawBlock) {
            if (!$rawBlock instanceof stdClass) { throw new DomainException('Each editable Builder block must be an object.'); }
            $source = get_object_vars($rawBlock);
            $isCards = ($source['type'] ?? null) === 'cards';
            $isGallery = ($source['type'] ?? null) === 'gallery';
            $fields = $isCards || $isGallery ? ['type'=>true,'heading'=>true,'style'=>true,'items'=>true] : $known;
            if (array_diff_key($source,$fields) !== [] || !in_array($source['type'] ?? null,['hero','content','image','cards','gallery'],true)) {
                throw new DomainException('This editable Builder project contains unsupported fields or blocks.');
            }
            $block = ['type'=>$source['type']];
            foreach ($textFields as $field) {
                if (array_key_exists($field,$source)) { $block[$field] = self::text($source[$field]); }
            }
            if (array_key_exists('style',$source)) {
                if (!$source['style'] instanceof stdClass) { throw new DomainException('Invalid editable Builder styles.'); }
                $style = get_object_vars($source['style']);
                if (array_diff_key($style,['layout'=>true,'tone'=>true,'spacing'=>true]) !== []) {
                    throw new DomainException('Invalid editable Builder styles.');
                }
                foreach ($style as $key=>$value) {
                    if (!is_string($value) || preg_match('/\A[a-z][a-z0-9-]{0,40}\z/D',$value) !== 1) {
                        throw new DomainException('Invalid editable Builder styles.');
                    }
                    $block['style'][$key] = $value;
                }
            }
            $hasImage = array_key_exists('image_asset',$source);
            if ($hasImage !== array_key_exists('image_alt',$source)) {
                throw new DomainException('An editable Builder image placement needs its explicit text alternative.');
            }
            if ($hasImage) {
                $asset = self::reference($source['image_asset'] ?? null,$declaredAssets);
                $assets[$asset] = true;
                $block['image_asset'] = $asset;
                $block['image_alt'] = self::text($source['image_alt'] ?? null);
            }
            foreach ($linkLabels as $field=>$labels) {
                if (!array_key_exists($field,$source)) {
                    foreach ($labels as $labelField) {
                        if (array_key_exists($labelField,$source)) { throw new DomainException('An editable Builder label needs its verified link.'); }
                    }
                    continue;
                }
                $route = self::reference($source[$field],$declaredRoutes);
                $routes[$route] = true;
                $block[$field] = $route;
                foreach ($labels as $labelField) {
                    if (array_key_exists($labelField,$source)) { $block[$labelField] = self::text($source[$labelField]); }
                }
            }
            if (array_key_exists('button',$source)) {
                if (!$source['button'] instanceof stdClass) { throw new DomainException('Invalid editable Builder button.'); }
                $button = get_object_vars($source['button']);
                if (array_diff_key($button,['label'=>true,'route'=>true]) !== []) {
                    throw new DomainException('Invalid editable Builder button.');
                }
                $route = self::reference($button['route'] ?? null,$declaredRoutes);
                $routes[$route] = true;
                $block['button'] = ['label'=>self::text($button['label'] ?? null),'route'=>$route];
            }
            if ($isGallery) {
                $items = $source['items'] ?? null;
                if (!is_array($items) || !array_is_list($items) || count($items) > BuilderBlockStack::MAX_ITEMS) {
                    throw new DomainException('An editable Gallery needs an ordered list of up to twelve pictures.');
                }
                $block['items'] = [];
                /** @var mixed $entry */
                foreach ($items as $entry) {
                    $picture = self::reference($entry,$declaredAssets);
                    $assets[$picture] = true;
                    $block['items'][] = $picture;
                }
            }
            if ($isCards) {
                $items = $source['items'] ?? null;
                if (!is_array($items) || !array_is_list($items) || count($items) > 6) {
                    throw new DomainException('An editable Cards block needs an ordered list of up to six cards.');
                }
                $block['items'] = [];
                foreach ($items as $rawItem) {
                    if (!$rawItem instanceof stdClass) { throw new DomainException('Each editable card must be an object.'); }
                    $item = get_object_vars($rawItem);
                    if (array_diff_key($item,['heading'=>true,'body'=>true,'image_asset'=>true,'image_alt'=>true,'button'=>true]) !== []) {
                        throw new DomainException('An editable card has unsupported fields.');
                    }
                    $card = ['heading'=>self::text($item['heading'] ?? null),'body'=>self::text($item['body'] ?? null)];
                    $hasImage = array_key_exists('image_asset',$item);
                    if ($hasImage !== array_key_exists('image_alt',$item)) {
                        throw new DomainException('An editable card image placement needs its explicit text alternative.');
                    }
                    if ($hasImage) {
                        $asset = self::reference($item['image_asset'] ?? null,$declaredAssets);
                        $assets[$asset] = true;
                        $card['image_asset']=$asset;
                        $card['image_alt']=self::text($item['image_alt'] ?? null);
                    }
                    if (array_key_exists('button',$item)) {
                        if (!$item['button'] instanceof stdClass) { throw new DomainException('Invalid editable card action.'); }
                        $action = get_object_vars($item['button']);
                        if (array_diff_key($action,['label'=>true,'route'=>true]) !== []) { throw new DomainException('Invalid editable card action.'); }
                        $route=self::reference($action['route'] ?? null,$declaredRoutes);
                        $label=self::text($action['label'] ?? null);
                        if (trim($label)==='') { throw new DomainException('An editable card action needs a label.'); }
                        $routes[$route]=true;
                        $card['button']=['label'=>$label,'route'=>$route];
                    }
                    $block['items'][]=$card;
                }
            }
            $blocks[] = $block;
        }
        if (array_diff($declaredAssets,array_keys($assets)) !== [] || array_diff($declaredRoutes,array_keys($routes)) !== []) {
            throw new DomainException('The editable Builder page does not match its declared reference inventory.');
        }
        return $blocks;
    }

    /** @param list<string> $allowed */
    private static function reference(mixed $reference, array $allowed): string
    {
        if (!is_string($reference) || !in_array($reference,$allowed,true)) {
            throw new DomainException('An editable Builder page has an undeclared image or link reference.');
        }
        return $reference;
    }

    public static function text(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 65536 || !mb_check_encoding($value,'UTF-8')
            || preg_match('/[\x00-\x08\x0b-\x0c\x0e-\x1f\x7f]/D',$value) !== 0
            || preg_match('~<\s*(?:[!?]|/?\s*[a-z][^>]*>)~iD',$value) !== 0) {
            throw new DomainException('A saved Builder text field is unsupported or oversized; no code or markup was packaged.');
        }
        return $value;
    }
}
