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
        $known = array_fill_keys(array_merge($textFields,array_keys($linkLabels),['type','style','button','image_asset','image_alt','image_focus'],...array_values($linkLabels)),true);
        foreach ($page['blocks'] as $rawBlock) {
            if (!$rawBlock instanceof stdClass) { throw new DomainException('Each editable Builder block must be an object.'); }
            $source = get_object_vars($rawBlock);
            if (($source['type'] ?? null) === 'features') {
                $blocks[] = BuilderProjectFeaturesBlock::normalize($source,true);
                continue;
            }
            if (($source['type'] ?? null) === 'facts') {
                $blocks[] = self::factsBlock($source);
                continue;
            }
            $isCards = ($source['type'] ?? null) === 'cards';
            $isGallery = ($source['type'] ?? null) === 'gallery';
            $fields = match ($source['type'] ?? null) {
                'cards' => ['type'=>true,'heading'=>true,'style'=>true,'items'=>true],
                'gallery' => ['type'=>true,'heading'=>true,'style'=>true,'items'=>true,'photo_settings'=>true],
                'faq' => ['type'=>true,'heading'=>true,'style'=>true,'entries'=>true],
                default => $known,
            };
            if (array_diff_key($source,$fields) !== [] || !in_array($source['type'] ?? null,['hero','content','image','cards','faq','gallery'],true)) {
                throw new DomainException('This editable Builder project contains unsupported fields or blocks.');
            }
            $block = ['type'=>$source['type']];
            foreach ($textFields as $field) {
                if (array_key_exists($field,$source)) { $block[$field] = self::text($source[$field]); }
            }
            if (array_key_exists('style',$source)) {
                if (!$source['style'] instanceof stdClass) { throw new DomainException('Invalid editable Builder styles.'); }
                $style = get_object_vars($source['style']);
                if (array_diff_key($style,self::PROJECT_STYLES) !== []) {
                    throw new DomainException('Invalid editable Builder styles.');
                }
                foreach ($style as $key=>$value) {
                    if (!is_string($value) || preg_match('/\A[a-z][a-z0-9-]{0,40}\z/D',$value) !== 1
                        || ($key === 'animation' && !in_array($value, ['soft-fade','rise'], true))) {
                        throw new DomainException('Invalid editable Builder styles.');
                    }
                    $block['style'][$key] = $value;
                }
                self::requireStylePreserved($style, $source['type']);
            }
            $hasImage = array_key_exists('image_asset',$source);
            if ($hasImage !== array_key_exists('image_alt',$source)) {
                throw new DomainException('An editable Builder image placement needs its explicit text alternative.');
            }
            if (array_key_exists('image_focus', $source)) {
                if (!$hasImage) { throw new DomainException('An image focus point requires a picture.'); }
                $block['image_focus'] = BuilderImageSettings::focus($source['image_focus']);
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
                if (array_key_exists('photo_settings', $source)) {
                    $block['photo_settings'] = self::photoSettings($source['photo_settings'], count($items));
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
                    if (array_diff_key($item,['heading'=>true,'body'=>true,'image_asset'=>true,'image_alt'=>true,'image_focus'=>true,'button'=>true]) !== []) {
                        throw new DomainException('An editable card has unsupported fields.');
                    }
                    $card = ['heading'=>self::text($item['heading'] ?? null),'body'=>self::text($item['body'] ?? null)];
                    $hasImage = array_key_exists('image_asset',$item);
                    if ($hasImage !== array_key_exists('image_alt',$item)) {
                        throw new DomainException('An editable card image placement needs its explicit text alternative.');
                    }
                    if (array_key_exists('image_focus', $item)) {
                        if (!$hasImage) { throw new DomainException('A card focus point requires a picture.'); }
                        $card['image_focus'] = BuilderImageSettings::focus($item['image_focus']);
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
            if ($source['type'] === 'faq') {
                $entries = $source['entries'] ?? null;
                if (!is_array($entries) || !array_is_list($entries)) {
                    throw new DomainException('An editable FAQ needs an ordered list of entries.');
                }
                $block['entries'] = self::faqEntries(array_map(static fn (mixed $entry): mixed =>
                    $entry instanceof stdClass ? get_object_vars($entry) : null, $entries));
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

    /** @return list<array{question:string,answer:string}> */
    public static function faqEntries(mixed $entries): array
    {
        if (!is_array($entries) || !array_is_list($entries) || count($entries) > 8) {
            throw new DomainException('An editable FAQ needs an ordered list of up to eight entries.');
        }
        $result = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || array_diff_key($entry,['question'=>true,'answer'=>true]) !== []) {
                throw new DomainException('An editable FAQ entry has fields that cannot be preserved.');
            }
            $question = self::text($entry['question'] ?? null);
            $answer = self::text($entry['answer'] ?? null);
            if (mb_strlen($question,'UTF-8') > 240 || mb_strlen($answer,'UTF-8') > 6000
                || trim($question) !== $question || trim($answer) !== $answer) {
                throw new DomainException('An editable FAQ entry exceeds the native editor limits or would lose text.');
            }
            $result[] = ['question'=>$question,'answer'=>$answer];
        }
        return $result;
    }

    /** @return list<array{alt?:string,caption?:string,focus?:array{int,int}}|null> */
    public static function photoSettings(mixed $raw, int $count): array
    {
        $photos = BuilderImageSettings::gallery($raw, $count);
        if (!is_array($raw) || array_filter($photos) === []) {
            throw new DomainException('An editable Gallery needs at least one photo setting when specified.');
        }
        foreach ($photos as $index => $photo) {
            $source = (array) $raw[$index];
            foreach (['alt', 'caption'] as $key) {
                if (array_key_exists($key, $source) && self::text($source[$key]) !== ($photo[$key] ?? null)) {
                    throw new DomainException('An editable Gallery contains text that cannot be preserved.');
                }
            }
        }
        return $photos;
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

    public const PROJECT_STYLES = [
        'layout'=>true, 'tone'=>true, 'spacing'=>true, 'animation'=>true,
        'space_top'=>true, 'space_bottom'=>true,
    ];

    /** @param array<mixed> $style */
    public static function requireStylePreserved(array $style, mixed $type): void
    {
        if (!is_string($type)) { throw new DomainException('The editable Builder block type is invalid.'); }
        if ($style === []) { return; }
        $native = BuilderBlockStack::options($style, $type);
        foreach ($style as $key=>$value) {
            if (!is_string($value) || ($native[$key] ?? null) !== $value) {
                throw new DomainException('An editable Builder style would change in the native editor.');
            }
        }
    }

    /** @param array<array-key,mixed> $source
     * @return array<string,mixed>
     */
    private static function factsBlock(array $source): array
    {
        if (array_diff_key($source,['type'=>true,'heading'=>true,'style'=>true,'facts'=>true]) !== []) {
            throw new DomainException('An editable Quick Facts block contains unsupported fields.');
        }
        $items = $source['facts'] ?? null;
        if (!is_array($items) || !array_is_list($items)) {
            throw new DomainException('An editable Quick Facts block needs an ordered list of facts.');
        }
        $block = ['type'=>'facts','facts'=>self::facts(array_map(static fn(mixed $item): mixed =>
            $item instanceof stdClass ? get_object_vars($item) : null, $items))];
        if (array_key_exists('heading',$source)) {
            $heading = self::text($source['heading']);
            if (mb_strlen($heading,'UTF-8') > 300 || trim($heading) !== $heading) {
                throw new DomainException('An editable Quick Facts heading would lose text in the native editor.');
            }
            $block['heading'] = $heading;
        }
        if (array_key_exists('style',$source)) {
            if (!$source['style'] instanceof stdClass) { throw new DomainException('Invalid editable Builder styles.'); }
            $style = get_object_vars($source['style']);
            $nativeStyles = BuilderBlockStack::options($style, 'facts');
            foreach ($style as $key=>$value) {
                if (!is_string($value) || ($nativeStyles[$key] ?? null) !== $value) {
                    throw new DomainException('A Quick Facts style would change in the native editor.');
                }
                $block['style'][$key] = $value;
            }
        }
        return $block;
    }

    /** @return list<array{value:string,label:string}> */
    public static function facts(mixed $facts): array
    {
        if (!is_array($facts) || !array_is_list($facts) || count($facts) > 6) {
            throw new DomainException('An editable Quick Facts block needs up to six ordered facts.');
        }
        $result = [];
        foreach ($facts as $item) {
            if (!is_array($item) || array_diff_key($item,['value'=>true,'label'=>true]) !== []) {
                throw new DomainException('An editable quick fact contains unsupported fields.');
            }
            $value = self::text($item['value'] ?? null);
            $label = self::text($item['label'] ?? null);
            if (mb_strlen($value,'UTF-8') > 120 || mb_strlen($label,'UTF-8') > 240
                || trim($value) !== $value || trim($label) !== $label) {
                throw new DomainException('An editable quick fact would lose text in the native editor.');
            }
            $result[] = ['value'=>$value,'label'=>$label];
        }
        return $result;
    }
}
