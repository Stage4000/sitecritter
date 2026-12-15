<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use stdClass;

/** Presentation belongs to one use of an image, never to the uploaded file. */
final class BuilderImageSettings
{
    /** @return array{int,int} */
    public static function focus(mixed $point): array
    {
        if (!is_array($point) || !array_is_list($point) || count($point) !== 2
            || !is_int($point[0]) || $point[0] < 0 || $point[0] > 100
            || !is_int($point[1]) || $point[1] < 0 || $point[1] > 100) {
            throw new DomainException('Choose a point inside the photo.');
        }
        return [$point[0], $point[1]];
    }

    public static function attribute(mixed $point): string
    {
        if ($point === null) {
            return '';
        }
        try {
            [$x, $y] = self::focus($point);
        } catch (DomainException) {
            // Never interpolate unverified stored data into a style attribute.
            return '';
        }
        return ' style="object-position:' . $x . '% ' . $y . '%"';
    }

    /**
     * The parallel list keeps the existing ordered URL list intact. A null
     * position inherits library text and the layout's default crop. An explicit
     * empty alt marks that particular occurrence as decorative.
     *
     * @return list<array{alt?:string,caption?:string,focus?:array{int,int}}|null>
     */
    public static function gallery(mixed $raw, int $count): array
    {
        if (!is_array($raw) || !array_is_list($raw) || count($raw) !== $count || $count > BuilderBlockStack::MAX_ITEMS) {
            throw new DomainException('Match the photo settings to the images in this gallery.');
        }
        $result = [];
        foreach ($raw as $entry) {
            if ($entry === null) {
                $result[] = null;
                continue;
            }
            if ($entry instanceof stdClass) {
                $entry = get_object_vars($entry);
            }
            if (!is_array($entry) || $entry === [] || array_diff_key($entry, ['alt'=>true, 'caption'=>true, 'focus'=>true]) !== []) {
                throw new DomainException('Choose a description, caption or focus point for each photo.');
            }
            $photo = [];
            if (array_key_exists('alt', $entry)) {
                $photo['alt'] = self::text($entry['alt']);
            }
            if (array_key_exists('caption', $entry)) {
                $caption = self::text($entry['caption']);
                if ($caption !== '') {
                    $photo['caption'] = $caption;
                }
            }
            if (array_key_exists('focus', $entry)) {
                $photo['focus'] = self::focus($entry['focus']);
            }
            $result[] = $photo ?: null;
        }
        return $result;
    }

    private static function text(mixed $text): string
    {
        if (!is_string($text) || strlen($text) > 400 || preg_match('/[\x00-\x1f\x7f]/', $text) !== 0) {
            throw new DomainException('Use a shorter, single-line photo description or caption.');
        }
        return trim($text);
    }
}
