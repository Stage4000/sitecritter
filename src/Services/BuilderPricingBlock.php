<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\HtmlText;

/** Presentation only: authored prices and links never create a checkout or subscription. */
final class BuilderPricingBlock
{
    /** @param array<mixed> $section
     * @param callable(string):string $safeUrl */
    public static function render(array $section, callable $safeUrl, bool $canvas = false): string
    {
        $cards = '';
        $visible = 0;
        foreach (array_slice(is_array($section['plans'] ?? null) ? $section['plans'] : [], 0, 6) as $position => $plan) {
            if (!is_array($plan)) continue;
            $heading = self::text($plan['heading'] ?? null);
            $price = self::text($plan['price'] ?? null);
            if ($heading === '' || $price === '') continue;
            ++$visible;
            $body = self::text($plan['body'] ?? null);
            $unit = self::text($plan['unit'] ?? null);
            $badge = self::text($plan['badge'] ?? null);
            $featured = ($plan['featured'] ?? false) === true;
            if ($featured && $badge === '') $badge = 'Featured';
            $planStyles = ['type'=>'pricing-plan', 'text_styles'=>$plan['text_styles'] ?? null];
            $features = '';
            foreach (array_slice(is_array($plan['features'] ?? null) ? $plan['features'] : [], 0, 12) as $feature) {
                $text = self::text($feature);
                if ($text !== '') $features .= '<li' . BuilderTextTypography::attribute($planStyles, 'features') . '>' . HtmlText::escape($text) . '</li>';
            }
            $button = is_array($plan['button'] ?? null) ? $plan['button'] : [];
            $label = self::text($button['label'] ?? null);
            $url = $safeUrl(self::text($button['url'] ?? null));
            $action = $label === '' || $url === '' ? '' : '<a class="builder-price-action" href="' . e($url) . '"' . BuilderTextTypography::attribute($planStyles, 'button') . '>' . e($label) . '</a>';
            $marker = $canvas ? ' data-canvas-entry="' . $position . '"' : '';
            $cards .= '<article class="builder-price-card' . ($featured ? ' builder-price-card--featured' : '') . '"' . $marker . '>'
                . ($badge === '' ? '' : '<p class="builder-price-badge"' . BuilderTextTypography::attribute($planStyles, 'badge') . '>' . HtmlText::escape($badge) . '</p>')
                . '<h3' . BuilderTextTypography::attribute($planStyles, 'heading') . '>' . HtmlText::escape($heading) . '</h3><p class="builder-price-value"' . BuilderTextTypography::attribute($planStyles, 'price') . '>' . HtmlText::escape($price) . '</p>'
                . ($unit === '' ? '' : '<p class="builder-price-unit"' . BuilderTextTypography::attribute($planStyles, 'unit') . '>' . HtmlText::escape($unit) . '</p>')
                . ($body === '' ? '' : '<div class="content-copy"' . BuilderTextTypography::attribute($planStyles, 'body') . '>' . nl2br(HtmlText::escape($body)) . '</div>')
                . ($features === '' ? '' : '<ul class="builder-price-features">' . $features . '</ul>')
                . $action . '</article>';
        }
        if ($cards === '') return '';
        // Keep split cards, specialist compositions and single offers byte-stable.
        $style = is_array($section['style'] ?? null) ? $section['style'] : [];
        $rows = $visible > 1 && ($style['layout'] ?? 'stacked') === 'stacked' ? ' data-price-rows=""' : '';
        $heading = self::text($section['heading'] ?? null);
        $body = self::text($section['body'] ?? null);
        return '<section class="builder-pricing"><div class="shell">'
            . ($heading === '' ? '' : '<h2' . BuilderTextTypography::attribute($section, 'heading') . '>' . HtmlText::escape($heading) . '</h2>')
            . ($body === '' ? '' : '<div class="content-copy"' . BuilderTextTypography::attribute($section, 'body') . '>' . nl2br(HtmlText::escape($body)) . '</div>')
            . '<div class="builder-pricing-list"' . $rows . '>' . $cards . '</div></div></section>';
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    public static function rowStyles(): string
    {
        return <<<'CSS'

        [data-price-rows] { container: offers / inline-size; gap: .875rem; }
        [data-price-rows] .builder-price-card {
            min-inline-size: 0;
            padding: clamp(1rem, 3vw, 1.75rem);
            border-color: color-mix(in srgb, currentColor 32%, transparent);
        }
        [data-price-rows] .builder-price-card--featured {
            border: 2px solid currentColor;
            background: color-mix(in srgb, currentColor 4%, transparent);
        }
        [data-price-rows] .builder-price-badge {
            border-radius: 2rem;
            padding: .3em .85em;
            line-height: 1.4;
            margin-bottom: .75rem;
        }
        [data-price-rows] .builder-price-card--featured .builder-price-badge {
            background: var(--builder-ink);
            color: var(--bg);
            border-color: transparent;
        }
        [data-tone="dark"] [data-price-rows] .builder-price-card--featured .builder-price-badge { color: var(--ink); }
        [data-price-rows] .builder-price-value { font-variant-numeric: tabular-nums; }
        [data-price-rows] .builder-price-unit { color: var(--muted); }
        [data-price-rows] .builder-price-features { margin-block: .9rem; }
        [data-price-rows] .builder-price-action { margin-block-start: .75rem; }
        @container offers (min-width: 42rem) {
            [data-price-rows] .builder-price-card {
                display: grid;
                grid-template-columns: minmax(0, 3fr) minmax(0, 2fr);
                grid-template-areas: "heading price" "detail unit" "features action";
                align-items: start;
                column-gap: 2rem;
            }
            [data-price-rows] .builder-price-card:has(> .builder-price-badge) {
                grid-template-areas: "badge price" "heading price" "detail unit" "features action";
            }
            [data-price-rows] .builder-price-card > * { min-inline-size: 0; }
            [data-price-rows] .builder-price-badge { grid-area: badge; justify-self: start; }
            [data-price-rows] h3 { grid-area: heading; align-self: center; margin: 0; }
            [data-price-rows] .builder-price-value { grid-area: price; align-self: center; margin: 0; text-align: end; }
            [data-price-rows] .builder-price-unit { grid-area: unit; margin: .35rem 0 0; text-align: end; }
            [data-price-rows] .content-copy { grid-area: detail; margin-top: .35rem; }
            [data-price-rows] .builder-price-features {
                grid-area: features;
                display: flex;
                flex-wrap: wrap;
                gap: .5rem 2rem;
                margin-bottom: 0;
            }
            [data-price-rows] .builder-price-features li { min-width: 0; margin: 0; }
            [data-price-rows] .builder-price-action { grid-area: action; justify-self: end; align-self: end; }
        }
        @media (forced-colors: active) {
            [data-price-rows] .builder-price-card { border-color: CanvasText; }
        }
CSS;
    }

    public static function styles(): string
    {
        return <<<'CSS'

        .builder-pricing-list { display:grid; grid-template-columns:minmax(0,1fr); gap:1.25rem; margin-top:1.5rem; }
        .builder-price-card { display:flex; flex-direction:column; min-width:0; border:1px solid currentColor; border-radius:1rem; padding:clamp(1.25rem,3vw,2rem); overflow-wrap:anywhere; }
        .builder-price-card--featured { border-width:3px; }
        .builder-price-card h3 { font-size:1.25rem; line-height:1.35; margin:0 0 .75rem; }
        .builder-price-card .builder-price-value { font-size:clamp(1.8rem,5vw,2.75rem); line-height:1.15; font-weight:750; margin:.25rem 0; }
        .builder-price-card .builder-price-unit { margin:0 0 1rem; }
        .builder-price-card .builder-price-badge { align-self:flex-start; border:1px solid currentColor; border-radius:.5rem; padding:.3rem .65rem; font-size:.9rem; line-height:1.4; font-weight:700; margin:0 0 1rem; max-width:100%; }
        .builder-price-features { padding-inline-start:1.25rem; margin:1.25rem 0; }
        .builder-price-features li+li { margin-top:.65rem; }
        .builder-price-action { display:inline-flex; align-items:center; justify-content:center; min-height:44px; max-width:100%; padding:.75rem 1rem; margin-top:auto; border:1px solid currentColor; border-radius:.75rem; font-weight:700; text-decoration:none; text-align:center; background:var(--accent); color:var(--accent-text); }
        .builder-price-action:focus-visible { outline:3px solid var(--builder-ink); outline-offset:3px; }
        .builder-price-action:hover { text-decoration:underline; }
        @media(min-width:48rem) { .builder-pricing[data-layout="split"] .builder-pricing-list { grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr)); } }
CSS;
    }
}
