<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use stdClass;

/** Validates the same ordered, text-only Features block at both archive boundaries. */
final class BuilderProjectFeaturesBlock
{
    /**
     * @param array<mixed> $source
     * @return array<string,mixed>
     */
    public static function normalize(array $source, bool $fromArchive): array
    {
        if (($source['type'] ?? null) !== 'features'
            || array_diff_key($source, ['type'=>true,'heading'=>true,'style'=>true,'items'=>true]) !== []) {
            throw new DomainException('This Features block contains unsupported fields.');
        }
        $items = $source['items'] ?? null;
        if (!is_array($items) || !array_is_list($items) || count($items) > 12) {
            throw new DomainException('A Features block needs an ordered list of up to twelve items.');
        }
        $heading = BuilderProjectDraftPage::text($source['heading'] ?? '');
        if (strlen($heading) > 300 || trim($heading) !== $heading) {
            throw new DomainException('A Features block heading cannot be preserved exactly.');
        }
        $block = ['type'=>'features','heading'=>$heading,'items'=>[]];
        /** @var mixed $item */
        foreach ($items as $item) {
            $text = BuilderProjectDraftPage::text($item);
            if ($text === '' || strlen($text) > 500 || trim($text) !== $text || str_contains($text,"\r") || str_contains($text,"\n")) {
                throw new DomainException('A Features block item cannot be preserved exactly.');
            }
            $block['items'][] = $text;
        }
        if (array_key_exists('style',$source)) {
            /** @var mixed $input */
            $input = $source['style'];
            if ($fromArchive ? !$input instanceof stdClass : !is_array($input)) {
                throw new DomainException('This Features block uses unsupported style settings.');
            }
            $style = $input instanceof stdClass ? get_object_vars($input) : $input;
            if (!is_array($style) || array_diff_key($style, ['layout'=>true,'tone'=>true,'spacing'=>true,'animation'=>true]) !== []) {
                throw new DomainException('This Features block uses unsupported style settings.');
            }
            $normalized = BuilderBlockStack::options($style,'features');
            foreach ($style as $key=>$value) {
                if (!is_string($key) || !is_string($value) || ($normalized[$key] ?? null) !== $value) {
                    throw new DomainException('This Features block uses unsupported style settings.');
                }
            }
            if ($style !== []) { $block['style'] = $style; }
        }
        return $block;
    }
}
