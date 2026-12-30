<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\HtmlText;

/** Render the same script-free site menu in the canvas, saved preview and checked release. */
final class BuilderHeaderRenderer
{
    public static function menuLabel(string $language): string
    {
        return match (explode('-', $language)[0]) {
            'es' => 'Menú', 'de' => 'Menü', 'pt' => 'Menu', 'ja' => 'メニュー', 'ko' => '메뉴',
            'zh' => $language === 'zh-Hant' ? '選單' : '菜单', 'sv' => 'Meny', 'tr' => 'Menü',
            'vi' => 'Trình đơn', default => 'Menu',
        };
    }

    public static function disclosure(string $label, string $links): string
    {
        return '<details><summary aria-controls="sc-site-links">' . HtmlText::escape($label) . '</summary></details>'
            . '<div class="links" id="sc-site-links">' . $links . '</div>';
    }

    /** @param array<mixed> $pages
     *  @param list<array{id:string,title:string,path:string,...}> $sections */
    public static function html(BuilderSiteHeader $design, string $site, array $pages, string $path, string $language, string $logoUrl, array $sections = []): string
    {
        $brand = $design->brand !== '' ? $design->brand : $site;
        $name = HtmlText::escape($brand);
        $logo = match ($design->mark) {
            'initials' => '<span class="sc-monogram" aria-hidden="true">' . HtmlText::escape(self::initials($brand)) . '</span>',
            'logo' => '<img src="' . HtmlText::escape($logoUrl) . '" alt="">',
            'logo-only' => '<img class="sc-wordmark" src="' . HtmlText::escape($logoUrl) . '" alt="' . $name . '">',
            default => '',
        };
        if ($design->mark !== 'logo-only') {
            $logo .= '<span>' . $name . '</span>';
        }
        $links = [...BuilderSiteHeader::links($pages), ...$sections];
        $byId = array_column($links, null, 'id');
        $label = self::menuLabel($language);
        $roots = [];
        $children = [];
        $action = '';
        $length = 0;
        foreach ($design->reconcile($links) as $item) {
            $link = $byId[$item['id']];
            $text = $item['label'] !== '' ? $item['label'] : $link['title'];
            $title = HtmlText::escape($text);
            $url = self::escapedMenuHref($link['path'], $path);
            if ($url === null) {
                continue;
            }
            $current = rtrim($link['path'], '/') === rtrim($path, '/') && $path !== '' ? ' aria-current="page"' : '';
            $anchor = '<a href="' . $url . '"' . $current . '>' . $title . '</a>';
            if (!isset($item['parent'], $roots[$item['parent']])) {
                $length += mb_strlen($text, 'UTF-8');
            }
            if ($link['id'] === $design->action) {
                $action = '<a class="sc-action" href="' . $url . '"' . $current . '>' . $title . '</a>';
            } elseif (isset($item['parent'], $roots[$item['parent']])) {
                $children[$item['parent']][] = $anchor;
            } else {
                $roots[$item['id']] = [$title, $anchor];
            }
        }

        $menu = '';
        $number = 0;
        foreach ($roots as $id => [$title, $anchor]) {
            if (!isset($children[$id])) {
                $menu .= $anchor;
                continue;
            }
            // Only output ordinals are public. No database keys, second copy of
            // the links, hover requirement or script in the published page.
            $list = 'sc-submenu-' . ++$number;
            $menu .= '<div class="sc-branch"><div class="sc-parent">' . $anchor
                . '<details name="sc-submenus"><summary aria-label="' . $label . ' · ' . $title
                . '" aria-controls="' . $list . '"></summary></details></div>'
                . '<div class="sc-submenu" id="' . $list . '" role="group" aria-label="' . $title . '">'
                . implode('', $children[$id]) . '</div></div>';
        }

        $announcement = '';
        if ($design->notice !== '') {
            $text = HtmlText::escape($design->notice);
            if ($design->noticePage === '') {
                $announcement = '<div class="sc-notice">' . $text . '</div>';
            } elseif (isset($byId[$design->noticePage])) {
                $href = self::escapedMenuHref($byId[$design->noticePage]['path']);
                if ($href !== null) {
                    $announcement = '<a class="sc-notice" href="' . $href . '">' . $text . '</a>';
                }
            }
        }
        $classes = 'sc-header sc-' . $design->layout . ' sc-' . $design->tone;
        $navigation = '';
        if ($links !== []) {
            // A native disclosure controls the adjacent list at phone widths.
            // The same list stays reachable on desktop, even after closing it
            // on a phone, without JavaScript or a second copy of the links.
            $classes .= count($roots) + (int) ($action !== '') > 6 || $length > 64 ? ' sc-many' : '';
            $navigation = self::disclosure($label, $menu . $action);
        }
        return <<<HTML
    <header class="{$classes}">
        {$announcement}
        <div class="shell">
            <nav>
                <a class="brand" href="/">{$logo}</a>
                {$navigation}
            </nav>
        </div>
    </header>
HTML;
    }

    /**
     * BuilderPageNavigation emits only encoded, root-relative page paths.
     * Enforce that format here before placing paths in URL attributes.
     * @psalm-taint-escape url_scheme
     */
    private static function escapedMenuHref(string $path, string $current = ''): ?string
    {
        $fragment = '';
        $separator = strpos($path, '#');
        if ($separator !== false) {
            $name = substr($path, $separator + 1);
            $path = substr($path, 0, $separator);
            if (!BuilderMenuSections::validFragment($name)) return null;
            $fragment = '#' . $name;
        }
        if (!preg_match('#\A/(?:(?:[A-Za-z0-9._~-]|%[0-9A-F]{2})+(?:/(?:[A-Za-z0-9._~-]|%[0-9A-F]{2})+)*/?)?\z#D', $path)) return null;
        // Preserve the current document, including a visitor's unfinished form.
        if ($fragment !== '' && $current !== '' && rtrim($current, '/') === rtrim($path, '/')) return $fragment;
        return HtmlText::escape($path . $fragment);
    }

    private static function initials(string $brand): string
    {
        $split = preg_split('/\s+/u', $brand, -1, PREG_SPLIT_NO_EMPTY);
        $words = $split === false ? [] : $split;
        $letters = mb_substr($words[0] ?? '', 0, 1);
        if (count($words) > 1) {
            $letters .= mb_substr($words[count($words) - 1], 0, 1);
        }
        return mb_substr(mb_strtoupper($letters), 0, 2);
    }

    public static function styles(BuilderSiteHeader $design, string $contrast): string
    {
        // Both variables are validated hex colors, independent of page accent.
        $base = '.sc-header { --sc-accent:' . $design->color . '; --sc-contrast:' . $contrast . '; }' . <<<'CSS'
        .sc-header {
            --sc-bar:#fff; --sc-ink:#191c21; --sc-button:var(--sc-accent); --sc-on-button:var(--sc-contrast);
            background:var(--sc-bar); color:var(--sc-ink); border:0;
        }
        .sc-header.sc-ink { --sc-bar:#171a21; --sc-ink:#fff; --sc-button:#fff; --sc-on-button:#171a21; }
        .sc-header.sc-color {
            --sc-bar:var(--sc-accent); --sc-ink:var(--sc-contrast);
            --sc-button:var(--sc-contrast); --sc-on-button:var(--sc-accent);
        }
        .sc-header .sc-notice {
            display:block; background:var(--sc-button); color:var(--sc-on-button); padding:.65rem 1.1rem;
            text-align:center; font-size:.92rem; font-weight:600; line-height:1.45; overflow-wrap:anywhere;
            text-underline-offset:.2em;
        }
        .sc-header a.sc-notice { min-height:44px; }
        .sc-header a.sc-notice::after { content:""; display:inline-block; width:.48em; height:.48em;
            border-top:2px solid; border-right:2px solid; transform:rotate(45deg); margin-left:.65em; }
        .sc-header a.sc-notice:focus-visible { outline:3px solid currentColor; outline-offset:-5px; }
        .sc-header nav {
            display:flex; align-items:center; flex-wrap:wrap; justify-content:space-between;
            padding:1.1rem 0; gap:.8rem 2rem; color:inherit; overflow-wrap:anywhere;
        }
        .sc-header nav :is(.brand,.links a,summary) {
            display:flex; align-items:center; min-height:44px; min-width:0; max-width:100%;
            color:inherit; text-decoration:none; line-height:1.25;
        }
        .sc-header nav :is(a,summary):focus-visible { outline:3px solid var(--sc-ink); outline-offset:4px; }
        .sc-header .brand { gap:.56em; font-size:1.375rem; font-weight:750; letter-spacing:-.04em; }
        .sc-header .brand img { display:block; width:2.2em; max-width:35%; height:2.2em; object-fit:contain; }
        .sc-header .brand .sc-wordmark { width:auto; max-width:min(11em,100%); height:2.4em; object-position:left; }
        .sc-header .sc-monogram {
            flex:none; display:grid; place-items:center; width:2.75em; aspect-ratio:1; border-radius:32% 32% 7% 32%;
            background:var(--sc-accent); color:var(--sc-contrast); font:bold .67em/1 system-ui,sans-serif; letter-spacing:-.04em;
        }
        .sc-header.sc-color .sc-monogram { background:var(--sc-button); color:var(--sc-on-button); }
        .sc-header nav .links { align-items:center; gap:.4rem 1.6rem; min-width:0; max-width:100%; }
        .sc-header nav .links a { font-weight:600; font-size:.94rem; }
        .sc-header nav .links a:is([aria-current],:hover) {
            text-decoration:underline; text-underline-offset:.38em; text-decoration-thickness:2px;
        }
        .sc-header nav .links .sc-action {
            background:var(--sc-button); color:var(--sc-on-button); border-radius:.6rem; padding:.75em 1.35em; gap:1em;
        }
        .sc-header .sc-action::after {
            content:""; display:block; flex:none; width:.56em; height:.56em;
            border-top:2px solid; border-right:2px solid; transform:rotate(45deg);
        }
        .sc-header.sc-studio { border-bottom:1px solid color-mix(in srgb,var(--sc-ink) 14%,transparent); }
        .sc-header.sc-journal nav { justify-content:center; padding:1.45rem 0 .65rem; }
        .sc-header.sc-journal .brand { width:100%; justify-content:center; font-size:clamp(1.55rem,3vw,2.15rem); }
        .sc-header.sc-journal .sc-monogram { border-radius:50%; font-size:.53em; }
        .sc-header.sc-journal .brand::before,.sc-header.sc-journal .brand::after {
            flex:1; content:""; border-top:1px solid; opacity:.34;
        }
        .sc-header.sc-journal nav .links a { letter-spacing:.08em; font-size:.8rem; text-transform:uppercase; }
        .sc-header.sc-journal .links .sc-action { border-radius:0; }
        .sc-header.sc-island { background:#fff; }
        .sc-header.sc-island > .shell { padding-block:clamp(.8rem,2.4vw,1.75rem); }
        .sc-header.sc-island nav {
            background:var(--sc-bar); color:var(--sc-ink); padding:.7rem .9rem .7rem 1.35rem; border-radius:2rem;
            box-shadow:0 0 0 1px #1118271c,0 6px 24px #11182710;
        }
        .sc-header.sc-island :is(.sc-monogram,.links .sc-action) { border-radius:2rem; }
        .sc-header details { display:none; }
        .sc-header summary {
            user-select:none; gap:.62em; font-size:.925rem; font-weight:600; cursor:pointer; list-style:none;
        }
        .sc-header summary::-webkit-details-marker { display:none; }
        .sc-header summary::after {
            content:""; display:block; flex:none; width:1.05em; height:.5em; border-block:2px solid;
        }
        .sc-header details[open] summary::after { height:0; border-bottom:0; }
        @media (max-width:48rem) {
            .sc-header .shell { padding-inline:1rem; }
            .sc-header nav,.sc-header.sc-journal nav { justify-content:space-between; gap:.5rem; padding:.8rem 0; }
            .sc-header.sc-island nav { padding:.7rem 1rem; border-radius:1.35rem; }
            .sc-header nav .brand,.sc-header.sc-journal nav .brand {
                flex:1 1 8rem; font-size:1.2rem; width:auto; justify-content:flex-start;
            }
            .sc-header.sc-journal nav .brand::before,.sc-header.sc-journal nav .brand::after { display:none; }
            .sc-header details { display:block; margin-inline-start:auto; max-width:100%; }
            .sc-header details:not([open]) + .links { display:none; }
            .sc-header nav .links { width:100%; flex-direction:column; align-items:stretch; gap:.25rem; }
            .sc-header nav .links a { padding:.65rem 0; }
            .sc-header nav .links .sc-action { justify-content:space-between; }
        }
        /* Keep the main action one press away on sites with a directory.
           It stays last in the same focus order when the directory expands. */
        .sc-header.sc-many nav { justify-content:space-between; gap:.7rem 1rem; }
        .sc-header.sc-many nav > details { display:block; margin-inline-start:auto; max-width:100%; }
        .sc-header.sc-many nav > details:not([open]) + .links { display:contents; }
        .sc-header.sc-many nav > details:not([open]) + .links > :not(.sc-action) { display:none; }
        .sc-header.sc-many nav > details[open] + .links {
            width:100%; display:grid; align-items:start; justify-items:stretch; gap:.35rem .9rem;
            grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));
            border-top:1px solid color-mix(in srgb,var(--sc-ink) 22%,transparent); padding-top:.7rem;
        }
        .sc-header.sc-many nav .links > a { justify-content:space-between; }
        .sc-header.sc-many nav .links > a:not(.sc-action),.sc-header.sc-many nav .sc-parent {
            padding:.4rem .55rem; border-radius:.5rem;
        }
        .sc-header.sc-many nav .links > a:not(.sc-action):is(:hover,:focus-visible,[aria-current]),
        .sc-header.sc-many nav .sc-parent:focus-within {
            background:color-mix(in srgb,var(--sc-ink) 7%,transparent);
        }
        @media (max-width:40rem) {
            .sc-header.sc-many nav > details[open] + .links { grid-template-columns:minmax(0,1fr); }
            .sc-header.sc-many nav .links > .sc-action { width:100%; }
        }
        CSS;
        return array_column($design->items, 'parent') === [] ? $base : $base . "\n" . self::submenus();
    }

    private static function submenus(): string
    {
        return <<<'CSS'
        /* Keep all links in the flow. Without :has, present a flat list. */
        .sc-header nav :is(.sc-branch,.sc-parent,.sc-submenu) { display:contents; }
        .sc-header nav .sc-parent details { display:none; }
        @supports selector(:has(*)) {
            .sc-header nav .sc-parent {
                display:flex; align-items:center; max-width:100%; min-width:0; gap:.6rem;
            }
            .sc-header nav .sc-parent details { display:block; flex:none; margin-inline-start:auto; }
            .sc-header nav .sc-parent summary {
                width:44px; justify-content:center; border-radius:50%; color:inherit;
            }
            .sc-header nav .sc-parent summary::after {
                width:.56em; height:.56em; border:solid currentColor; border-width:0 2px 2px 0;
                transform:translateY(-.12em) rotate(45deg);
            }
            .sc-header nav .sc-parent details[open] summary::after {
                transform:translateY(.12em) rotate(225deg);
            }
            .sc-header nav .sc-parent summary:hover,
            .sc-header nav .sc-parent:has(+ .sc-submenu [aria-current]) summary {
                background:color-mix(in srgb,currentColor 10%,transparent);
            }
            .sc-header nav .sc-parent details[open] summary {
                color:var(--sc-on-button); background:var(--sc-button);
            }
            .sc-header nav .sc-parent:has(details:not([open])) + .sc-submenu { display:none; }
            .sc-header nav .sc-submenu {
                order:1; flex:1 0 100%; min-width:0; display:grid; contain:inline-size;
                grid-template-columns:repeat(auto-fit,minmax(min(100%,10.5rem),1fr));
                gap:.3rem; padding:.55rem; margin-block:.45rem;
                border-radius:1rem; background:color-mix(in srgb,var(--sc-ink) 5%,transparent);
                border:1px solid color-mix(in srgb,var(--sc-ink) 13%,transparent);
            }
            .sc-header nav .sc-submenu a {
                justify-content:space-between; gap:.75rem; padding:.65rem .85rem;
                border-radius:.65rem; text-align:start;
            }
            .sc-header nav .sc-submenu a:is(:hover,:focus-visible,[aria-current]) {
                background:var(--sc-bar); box-shadow:0 1px 5px #12111a14;
            }
            .sc-header nav .sc-submenu a::after {
                content:""; flex:none; width:.48em; height:.48em;
                border:solid currentColor; border-width:2px 2px 0 0; transform:rotate(45deg);
            }
            .sc-header.sc-many nav .sc-branch { display:block; min-width:0; }
            .sc-header.sc-many nav .sc-parent { padding-block:0; }
            .sc-header.sc-many nav .sc-submenu {
                contain:none; grid-template-columns:minmax(0,1fr); padding:.35rem; margin:0;
            }
            .sc-header.sc-journal nav .links { justify-content:center; }
            .sc-header.sc-journal nav :is(.sc-submenu,.sc-submenu a) { border-radius:0; }
            @media (max-width:48rem) {
                .sc-header nav .sc-parent { justify-content:space-between; }
                .sc-header nav .sc-submenu {
                    order:0; flex:none; contain:none; grid-template-columns:minmax(0,1fr);
                    margin:0 0 .3rem; padding:.35rem; border-radius:.75rem;
                }
                .sc-header nav .sc-submenu a { padding:.65rem .7rem; }
            }
        }
        CSS;
    }
}
