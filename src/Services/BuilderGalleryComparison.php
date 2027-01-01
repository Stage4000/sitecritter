<?php

declare(strict_types=1);

namespace App\Services;

/** Freeze both halves of the enhancement into the same checked page.
 *  A missing asset leaves a normal gallery with its original captions.
 */
final class BuilderGalleryComparison
{
    public static function layoutStyles(string $sections): string
    {
        $css = '';
        if (str_contains($sections, 'data-layout="section-gallery-comparison-workboard"')) {
            $css .= BuilderSectionStyles\MediaSourceReading::comparison();
        }
        if (str_contains($sections, 'data-layout="section-gallery-whole-image-reader"')) {
            $css .= BuilderSectionStyles\ServiceDecisionPages::comparison();
        }
        return $css;
    }

    /** @return array{css:string,script:string} */
    public static function assets(): array
    {
        $base = dirname(__DIR__, 2) . '/public/assets/builder-gallery-comparison.';
        $style = is_readable($base . 'css') ? file_get_contents($base . 'css') : false;
        $code = is_readable($base . 'js') ? file_get_contents($base . 'js') : false;
        if ($style === false || trim($style) === '' || $code === false || trim($code) === ''
            || stripos($style, '</style') !== false || stripos($code, '</script') !== false) {
            return ['css' => '', 'script' => ''];
        }
        return [
            'css' => "\n" . $style,
            'script' => '<script type="module">' . $code . "\nconnectPhotoComparisons(document);\n</script>",
        ];
    }
}
