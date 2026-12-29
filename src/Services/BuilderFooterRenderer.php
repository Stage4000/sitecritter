<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\HtmlText;

/** A static footer for the editor, previews and checked visitor files.
 * @phpstan-import-type PublicDetails from BuilderFooterEdit
 * @psalm-import-type PublicDetails from BuilderFooterEdit
 */
final class BuilderFooterRenderer
{
    /** @param array<mixed> $theme
     *  @param array<mixed> $pages
     */
    public static function html(BuilderSiteFooter $design, string $site, array $theme, array $pages): string
    {
        $details = BuilderFooterEdit::details($theme);
        $brand = HtmlText::escape($details['business_name'] !== '' ? $details['business_name'] : $site);
        $heading = $design->headline === '' ? $brand : HtmlText::escape($design->headline);
        $eyebrow = $design->headline === '' ? '' : '<div class="sf-brand">' . $brand . '</div>';
        $intro = '<div class="sf-copy">' . $eyebrow . '<h2>' . $heading . '</h2>';
        if ($design->summary !== '') {
            $intro .= '<p>' . HtmlText::escape($design->summary) . '</p>';
        }
        $intro .= '</div>';

        // Resolve URLs against this exact render. No path or hidden page title is stored on a link.
        $links = array_column(BuilderSiteHeader::links($pages), null, 'id');
        $action = '';
        if (isset($links[$design->action])) {
            $target = $links[$design->action];
            $label = $design->actionLabel !== '' ? $design->actionLabel : $target['title'];
            $href = self::pageHref($target['path']);
            if ($href !== null) {
                $action = '<a class="sf-action" href="' . $href . '">'
                    . '<span>' . HtmlText::escape($label) . '</span>' . self::icon('arrow') . '</a>';
            }
        }
        $lead = '<div class="sf-lead">' . $intro . $action . '</div>';
        $menu = '';
        foreach ($design->items as $item) {
            if (!isset($links[$item['id']]) || $item['id'] === $design->action) {
                continue;
            }
            $target = $links[$item['id']];
            $label = $item['label'] !== '' ? $item['label'] : $target['title'];
            $href = self::pageHref($target['path']);
            if ($href !== null) {
                $menu .= '<li><a href="' . $href . '">' . HtmlText::escape($label) . '</a></li>';
            }
        }
        $menu = $menu === '' ? '' : '<ul class="sf-pages">' . $menu . '</ul>';
        $contacts = $design->showContact ? self::contacts($details, $design->hours) : '';
        $profiles = '';
        if ($design->showSocial) {
            foreach ($details['social_links'] ?? [] as $link) {
                $href = self::profileHref($link['url']);
                if ($href !== null) {
                    $profiles .= '<li><a href="' . $href . '" rel="noopener noreferrer">'
                        . '<span>' . HtmlText::escape($link['label']) . '</span>' . self::icon('external') . '</a></li>';
                }
            }
        }
        $profiles = $profiles === '' ? '' : '<ul class="sf-profiles">' . $profiles . '</ul>';
        $note = $details['footer_text'] === '' ? '' : '<small>' . HtmlText::escape($details['footer_text']) . '</small>';
        $base = $note . $profiles === '' ? '' : '<div class="sf-base">' . $note . $profiles . '</div>';
        $body = match ($design->layout) {
            'spotlight' => $lead . ($menu . $contacts === '' ? '' : '<div class="sf-strip">' . $menu . $contacts . '</div>'),
            'card' => $lead . $menu . $contacts,
            default => '<div class="sf-grid">' . $lead . $menu . $contacts . '</div>',
        };

        return '<footer class="sc-footer sf-' . $design->layout . ' sf-' . $design->tone . '">'
            . '<div class="shell"><div class="sf-surface">' . $body . $base . '</div></div></footer>';
    }

    /** Validate the encoded root-relative path before using it as a URL.
     * @psalm-taint-escape url_scheme
     */
    private static function pageHref(string $path): ?string
    {
        return preg_match('#\A/(?:(?:[A-Za-z0-9._~-]|%[0-9A-F]{2})+(?:/(?:[A-Za-z0-9._~-]|%[0-9A-F]{2})+)*/?)?\z#D', $path) === 1
            ? HtmlText::escape($path) : null;
    }

    /** Profiles have already passed the public URL and credential checks. Enforce the URL scheme at the sink.
     * @psalm-taint-escape url_scheme
     */
    private static function profileHref(string $url): ?string
    {
        return preg_match('~\Ahttps?://~i', $url) === 1 ? HtmlText::escape($url) : null;
    }

    /** Keep extensions and other non-dialable labels intact as text. */
    public static function phone(string $phone): string
    {
        $dial = str_replace([' ', '(', ')', '-', '.'], '', $phone);
        $label = HtmlText::escape($phone);
        return preg_match('/\A\+?[0-9]{3,15}\z/D', $dial)
            ? '<a href="tel:' . $dial . '">' . $label . '</a>' : '<span>' . $label . '</span>';
    }

    public static function email(string $email): ?string
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $href = str_replace('%40', '@', rawurlencode($email));
        return '<a href="mailto:' . $href . '">' . HtmlText::escape($email) . '</a>';
    }

    /** @param PublicDetails $details */
    private static function contacts(array $details, string $hours): string
    {
        $html = '';
        if ($details['business_phone'] !== '') {
            $html .= '<li>' . self::icon('phone') . self::phone($details['business_phone']) . '</li>';
        }
        $email = self::email($details['business_email']);
        if ($email !== null) {
            $html .= '<li>' . self::icon('email') . $email . '</li>';
        }
        foreach (['place' => $details['business_address'], 'time' => $hours] as $key => $value) {
            if ($value !== '') {
                $html .= '<li>' . self::icon($key) . '<span>' . HtmlText::escape($value) . '</span></li>';
            }
        }
        return $html === '' ? '' : '<ul class="sf-contact">' . $html . '</ul>';
    }

    private static function icon(string $name): string
    {
        $path = match ($name) {
            'phone' => 'M4 3h4l2 6-2.5 2a17 17 0 0 0 5.5 5.5l2-2.5 6 2v4q0 2-3 1C10 19 5 14 3 6q-1-3 1-3Z',
            'email' => 'M3 5h18v14H3z M3 6l9 7 9-7',
            'place' => 'M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0ZM15 10a3 3 0 1 0-6 0 3 3 0 1 0 6 0Z',
            'time' => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM12 6v6l4 2',
            'external' => 'M6 18 18 6M6 6h12v12',
            default => 'M3 12h18m-7-7 7 7-7 7',
        };
        return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"'
            . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $path . '"/></svg>';
    }

    public static function contactStyles(string $accent): string
    {
        // The original footer places links on white, even on tinted pages.
        $footerLink = 1.05 / (BuilderPalette::luminance($accent) + 0.05) >= 4.5 ? 'var(--accent)' : 'var(--ink)';
        return <<<CSS
        .footer-shell { display: flex; flex-wrap: wrap; gap: clamp(1rem, 2.7vw, 2rem); line-height: 1.55; }
        .footer-shell > * { flex: 1 1 11rem; min-width: 0; max-width: 100%; }
        .footer-shell > .business-card { flex: 3 1 20rem; }
        .footer-shell :is(.business-card,.social-card) { background: #fff; padding: clamp(12px, 3vw, 24px); border-radius: 1rem; border: 1px solid #17243520; }
        .business-card-title { color: var(--ink); margin: 0 0 .65rem; font-size: 1.125rem; font-weight: 700; line-height: 1.25; }
        .business-list { list-style: none; margin: 0; padding: 0; min-width: 0; overflow-wrap: anywhere; }
        .business-list li { color: var(--muted); padding-block: .2rem; }
        .business-list li + li { border-top: 1px solid #17243520; }
        .business-list strong { display: block; font-size: .9em; }
        .business-card a { justify-self: start; }
        .business-list a { display: inline-flex; align-items: center; max-width: 100%; min-width: 44px; min-height: 44px; color: {$footerLink}; text-underline-offset: .2em; font-weight: 600; }
        .business-list a:hover { text-decoration-thickness: 2px; }
        .business-list a:focus-visible { outline: 3px solid currentColor; outline-offset: 3px; border-radius: .15rem; }
        .social-card a { width: 100%; justify-content: space-between; gap: .65em; }
        .social-card a::after { content: ""; flex: none; width: .48em; height: .48em; border: solid currentColor; border-width: .13em .13em 0 0; margin-right: .22em; transform: rotate(45deg); }
        @media (min-width: 48rem) {
            .business-card li { display: grid; grid-template-columns: 4.5em minmax(0,1fr); align-items: baseline; gap: .3em; }
        }
        CSS;
    }

    public static function styles(BuilderSiteFooter $design, string $ink): string
    {
        return <<<CSS
        .sc-footer {
            --sf-color:{$design->color}; --sf-ink:{$ink}; --sf-paper:#fff; --sf-type:#171d25;
            --sf-rule:color-mix(in srgb,currentColor 22%,transparent);
            --sf-space:clamp(1.5rem,4vw,3.25rem);
            background:var(--sf-paper); color:var(--sf-type); padding:0; border:0;
        }
        .sc-footer.sf-ink { --sf-paper:#171d25; --sf-type:#fff; }
        .sc-footer.sf-color { --sf-paper:var(--sf-color); --sf-type:var(--sf-ink); }
        .sc-footer .sf-surface { background:var(--sf-paper); padding-block:var(--sf-space); }
        .sc-footer :is(h2,p,ul,li,span,small,div,a) { min-width:0; max-width:100%; overflow-wrap:anywhere; }
        .sc-footer ul { padding:0; margin:0; list-style:none; }
        .sc-footer h2 { font-size:clamp(1.65rem,3vw,2.55rem); line-height:1.12; letter-spacing:-.035em; margin:0; }
        .sc-footer p { margin:1rem 0 0; line-height:1.65; max-width:45ch; }
        .sc-footer :is(p,small,.sf-contact span) { white-space:pre-line; }
        .sc-footer .sf-brand { margin-bottom:1.2rem; font-size:.86rem; letter-spacing:.06em; font-weight:730; }
        .sc-footer .sf-brand::before {
            content:""; display:inline-block; width:.8em; height:.8em; margin-inline-end:.55em;
            border-radius:50% 50% 0 50%; background:var(--sf-color); border:1px solid currentColor;
        }
        .sc-footer a { min-height:44px; display:inline-flex; align-items:center; gap:.4rem;
            color:inherit; text-decoration:none; font-weight:600; line-height:1.4; }
        .sc-footer svg { flex:none; }
        .sc-footer a:is(:hover,:focus-visible) { text-decoration:underline; text-underline-offset:.28em; }
        .sc-footer a:focus-visible { outline:3px solid var(--sf-type); outline-offset:3px; }
        .sc-footer .sf-action { padding:.85rem 1.2rem; border-radius:.7rem; background:var(--sf-color);
            color:var(--sf-ink); gap:1rem; justify-content:space-between; box-shadow:inset 0 0 0 1px var(--sf-rule); }
        .sc-footer.sf-color .sf-action { background:var(--sf-type); color:var(--sf-paper); }
        .sc-footer .sf-lead { display:flex; flex-direction:column; align-items:flex-start; gap:1.5rem; }
        .sc-footer .sf-grid { display:grid; grid-template-columns: minmax(0,1.6fr) minmax(0,.8fr) minmax(0,1fr);
            align-items:start; gap:var(--sf-space); }
        .sc-footer .sf-grid:not(:has(.sf-contact,.sf-pages)) { grid-template-columns:1fr; }
        .sc-footer .sf-grid:has(.sf-lead + :last-child) { grid-template-columns:minmax(0,1.6fr) minmax(0,1fr); }
        .sc-footer .sf-contact li { display:flex; gap:.85rem; align-items:flex-start; line-height:1.5; }
        .sc-footer .sf-contact li svg { margin-top:12px; }
        .sc-footer .sf-contact li span { padding-block:.65rem; }
        .sc-footer .sf-contact li a { text-decoration:underline; text-underline-offset:.22rem; }
        .sc-footer .sf-base, .sc-footer .sf-strip, .sc-footer .sf-profiles {
            display:flex; align-items:center; flex-wrap:wrap; justify-content:space-between; gap:.6rem 1.5rem;
        }
        .sc-footer .sf-base, .sc-footer .sf-strip { margin-top:var(--sf-space); border-top:1px solid var(--sf-rule); padding-top:1.25rem; }
        .sc-footer .sf-base small { font-size:.88rem; line-height:1.5; }
        .sc-footer .sf-profiles { justify-content:start; gap:.25rem 1.25rem; }
        .sc-footer .sf-profiles a { font-size:.9rem; }
        .sc-footer .sf-profiles svg { width:1rem; }
        .sc-footer.sf-spotlight .sf-lead { flex-direction:row; align-items:center; justify-content:space-between; flex-wrap:wrap; }
        .sc-footer.sf-spotlight .sf-copy { flex:1 1 24rem; }
        .sc-footer.sf-spotlight h2 { max-width:18ch; font-size:clamp(2.15rem,5vw,4.5rem); line-height:1.05; }
        .sc-footer.sf-spotlight .sf-action { border-radius:4rem; padding:1.1rem 1.55rem; }
        .sc-footer.sf-spotlight .sf-strip { display:grid; gap:1rem; grid-template-columns:minmax(0,1fr); }
        .sc-footer.sf-spotlight :is(.sf-pages,.sf-contact), .sc-footer.sf-card :is(.sf-pages,.sf-contact) {
            display:flex; gap:.3rem 1.65rem; flex-wrap:wrap;
        }
        .sc-footer.sf-spotlight .sf-strip + .sf-base { margin-top:1.25rem; }
        .sc-footer.sf-card { background:transparent; padding-block:1.5rem; }
        .sc-footer.sf-card .sf-surface { border-radius:clamp(1.3rem,3vw,2.5rem); padding:var(--sf-space); border:1px solid var(--sf-rule); }
        .sc-footer.sf-card .sf-lead { text-align:center; align-items:center; }
        .sc-footer.sf-card h2 { max-width:24ch; margin-inline:auto; text-wrap:balance; }
        .sc-footer.sf-card p { margin-inline:auto; }
        .sc-footer.sf-card .sf-action { border-radius:2rem; }
        .sc-footer.sf-card :is(.sf-pages,.sf-contact,.sf-profiles,.sf-base) { justify-content:center; }
        .sc-footer.sf-card :is(.sf-pages,.sf-contact) { margin-top:1.4rem; }
        @media (max-width:45rem) {
            .sc-footer .shell { padding-inline:1rem; }
            .sc-footer .sf-surface .sf-grid, .sc-footer .sf-surface .sf-grid:has(.sf-lead + :last-child) {
                grid-template-columns:minmax(0,1fr); gap:1.5rem;
            }
            .sc-footer .sf-pages { display:flex; gap:.2rem 1.5rem; flex-wrap:wrap; }
            .sc-footer.sf-card .sf-surface { padding:1.5rem 1.1rem; }
        }
        CSS;
    }
}
