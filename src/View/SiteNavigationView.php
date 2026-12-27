<?php

declare(strict_types=1);

namespace App\View;

final class SiteNavigationView
{
    /** @param array<mixed>|null $actor */
    public static function isDirectVisit(?array $actor): bool
    {
        return !isset($actor['support_mode']) && \App\Services\PlatformSuperAdmin::isDirectSession();
    }

    /** Help sessions can follow overview fragments, the Builder and statistics. The router enforces access.
     * @param array<mixed>|null $actor
     */
    public static function offersPath(?array $actor, string $path): bool
    {
        return $path === '' || str_starts_with($path, '#')
            || in_array($path, ['/builder', '/statistics'], true) || self::isDirectVisit($actor);
    }

    /** @param array<mixed>|null $actor */
    public static function switchLink(int $id, ?string $type, ?array $actor, string $section): string
    {
        $roles = (array) ($actor['roles'] ?? []);
        if ($id < 1 || ($type !== null && $type !== 'website_hosting')
            || !in_array('customer', $roles, true) || in_array('admin', $roles, true)
            || !self::isDirectVisit($actor)) {
            return '';
        }
        $tool = \App\Services\WebsiteDirectory::tool($section);
        $href = '/services/' . $id . '/switch-website' . ($tool === 'overview' ? '' : '?tool=' . $tool . '&from_tool=' . $tool);
        return '<a class="site-link" href="' . self::escape($href) . '">Switch website</a>' . PHP_EOL;
    }

    /** @param array<mixed>|null $authUser */
    public static function render(
        int $serviceId,
        ?string $serviceType,
        ?array $authUser,
        ?string $workspaceSection,
        bool $canEdit,
        bool $workspaceBuilderEditor,
        bool $workspaceArticleIndex,
        bool $workspaceForumEditor,
        bool $workspaceProductsIndex,
        bool $workspaceOfferIndex,
        ?bool $workspaceHasSiteRecord,
        bool $hasMessage,
    ): string {
        ob_start();
        try {
$siteNavigationBase = '/services/' . (string) $serviceId;
$siteNavigationSection = $workspaceSection ?? 'messages';
$siteNavigationItems = [
    'overview' => ['', 'Overview', false, false],
    'health' => ['#site-health', 'Launch checklist', false, false],
    'connect-domain' => ['#primary-domain', 'Connect domain', false, false],
    'domains' => ['#domains', 'Domains', false, false],
    'dns-records' => ['#dns-records', 'DNS records', false, false],
    'ssl' => ['#ssl', 'HTTPS', false, false],
    'backups' => ['#backups', 'Backups', false, false],
    'business-email' => ['#business-email', 'Business email', false, false],
    'media' => ['/media', 'Media', true, false],
    'builder' => ['/builder', 'Edit website', true, $workspaceBuilderEditor],
    'messages' => ['/forms', 'Messages', false, $hasMessage],
    'statistics' => ['/statistics', 'Statistics', false, false],
    'redirects' => ['/builder/releases', 'Publish & redirects', true, false],
    'email' => ['/forms/email-settings', 'Email alerts', false, false],
    'articles' => ['/articles', 'Articles', true, !$workspaceArticleIndex],
    'forum' => ['/forum', 'Forum', true, $workspaceForumEditor],
    'products' => ['/store/products', 'Products', true, !$workspaceProductsIndex],
    'paid-access' => ['/paid-access', 'Paid access', true, !$workspaceOfferIndex],
];
$siteNavigationGroups = [
    'overview' => ['label' => 'Overview', 'sections' => ['overview', 'health', 'statistics']],
    'content' => ['label' => 'Website content', 'sections' => ['messages', 'articles', 'forum', 'products', 'paid-access']],
    'hosting' => ['label' => 'Hosting', 'sections' => ['connect-domain', 'domains', 'dns-records', 'ssl', 'backups', 'business-email']],
    'design' => ['label' => 'Design and settings', 'sections' => ['builder', 'media', 'redirects', 'email']],
];
$siteNavigationGroupLinks = [];
$siteNavigationCurrent = '';
foreach ($siteNavigationItems as $siteNavSection => [$siteNavPath, $siteNavLabel, $siteNavRequiresBuilder, $siteNavDescendant]) {
    if (!self::offersPath($authUser ?? null, $siteNavPath)) { continue; }
    if (in_array($siteNavSection, ['health', 'connect-domain', 'domains', 'dns-records', 'ssl', 'backups', 'business-email'], true)
        && ($serviceType ?? '') !== 'website_hosting') {
        continue;
    }
    // Content modules can pass a minimal hosting context without service_type.
    // Preserve their existing Statistics link; exclude explicitly non-hosting services.
    if ($siteNavSection === 'statistics' && $serviceType !== null && $serviceType !== 'website_hosting') {
        continue;
    }
    if (isset($workspaceHasSiteRecord) && !$workspaceHasSiteRecord
        && !in_array($siteNavSection, ['overview', 'health', 'statistics', 'connect-domain', 'domains', 'dns-records', 'ssl', 'backups', 'business-email'], true)) {
        continue;
    }
    $siteNavOwnerModule = in_array($siteNavSection, ['media', 'statistics', 'redirects', 'articles', 'forum', 'paid-access'], true);
    if ($siteNavOwnerModule && isset($authUser) && (!in_array('customer', (array) ($authUser['roles'] ?? []), true) || in_array('admin', (array) ($authUser['roles'] ?? []), true))) {
        continue;
    }
    if ($siteNavRequiresBuilder && !$canEdit) {
        continue;
    }
    $siteNavCurrentAttribute = '';
    if ($siteNavigationSection === $siteNavSection) {
        $siteNavigationCurrent = $siteNavLabel;
        $siteNavCurrentAttribute = $siteNavDescendant ? ' aria-current="location"' : ' aria-current="page"';
    }
    foreach ($siteNavigationGroups as $siteNavGroupKey => $siteNavGroup) {
        if (in_array($siteNavSection, $siteNavGroup['sections'], true)) {
            $siteNavigationGroupLinks[$siteNavGroupKey][$siteNavSection] = '<a class="site-link" href="' . self::escape($siteNavigationBase . $siteNavPath) . '"' . $siteNavCurrentAttribute . '>' . self::escape($siteNavLabel) . '</a>' . PHP_EOL;
            break;
        }
    }
}
$siteNavigationLinks = '';
foreach ($siteNavigationGroups as $siteNavGroupKey => $siteNavGroup) {
    if (!isset($siteNavigationGroupLinks[$siteNavGroupKey])) { continue; }
    $siteNavGroupMarkup = '';
    foreach ($siteNavGroup['sections'] as $siteNavSection) {
        $siteNavGroupMarkup .= $siteNavigationGroupLinks[$siteNavGroupKey][$siteNavSection] ?? '';
        if ($siteNavSection === 'overview') {
            $siteNavGroupMarkup .= self::switchLink($serviceId, $serviceType, $authUser, $siteNavigationSection);
        }
    }
    $siteNavigationLinks .= '<div class="site-navigation-group" data-site-navigation-group="' . self::escape($siteNavGroupKey) . '" role="group" aria-label="' . self::escape($siteNavGroup['label']) . '">'
        . '<span class="site-navigation-group-title" aria-hidden="true">' . self::escape($siteNavGroup['label']) . '</span>'
        . '<div class="site-navigation-group-links">' . $siteNavGroupMarkup . '</div></div>' . PHP_EOL;
}
?>
<style>
:is(.site-workspace, .site-navigation) {
    --site-link-ink: var(--dash-action, #124a83);
    --site-link-paper: var(--dash-surface, #fff);
    --site-link-current: var(--dash-next, #eaf3fc);
}

.site-workspace.site-messages { color: var(--dash-ink, var(--bs-body-color, #182230)); }
.site-workspace { max-width: 960px; margin: 0 auto; padding: 24px 16px; color: var(--bs-body-color, #182230); font-size: 1.125rem; line-height: 1.6; overflow-wrap: anywhere; }
.site-workspace a:not(.btn) { color: var(--site-link-ink, #124a83); text-decoration: underline; }
.site-workspace a:focus-visible { outline: 3px solid var(--site-link-ink, #124a83); outline-offset: 3px; }
.site-navigation { display: block; min-width: 0; margin: 16px 0 24px; }
.site-navigation .site-navigation-links { display: flex; flex-direction: column; gap: 1.25rem; min-width: 0; }
.site-navigation .site-navigation-group { min-width: 0; }
.site-navigation .site-navigation-group-title { display: block; margin: 0 12px 6px; color: var(--dash-muted, #63758a); font-size: .75rem; font-weight: 700; line-height: 1.4; letter-spacing: .065em; text-transform: uppercase; }
.site-navigation .site-navigation-group-links { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.site-navigation-compact { display: none; }
.site-workspace .site-link { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border: 1px solid var(--dash-muted, #63758a); border-radius: 6px; }
.site-navigation .site-link { display: flex; align-items: center; min-height: 44px; padding: 8px 12px; border: 1px solid transparent; border-radius: 8px; background: transparent; color: var(--site-link-ink, #124a83); font-size: 1rem; font-weight: 500; line-height: 1.4; text-decoration: none; overflow-wrap: anywhere; }
.site-navigation .site-link:hover { background: var(--dash-subtle, #f3f5f7); text-decoration: underline; }
.site-navigation .site-link:focus-visible { outline: 3px solid var(--site-link-ink, #124a83); outline-offset: 3px; }
.site-workspace .site-link[aria-current] { background: var(--site-link-current, #eaf3fc); border-color: var(--site-link-ink, #124a83); font-weight: 650; }
.site-navigation .site-link[aria-current] { background: var(--site-link-current, #eaf3fc); border-color: transparent; font-weight: 700; }
@media (max-width: 767.98px) {
    .site-navigation .site-navigation-wide { display: none; }
    .site-navigation-compact { display: block; width: 100%; min-width: 0; }
    .site-navigation-compact summary { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 12px; list-style: none; min-height: 48px; padding: 10px 14px; border: 1px solid var(--dash-muted, #63758a); border-radius: 10px; background: var(--site-link-paper, #fff); color: var(--site-link-ink, #124a83); cursor: pointer; }
    .site-navigation-compact summary::-webkit-details-marker { display: none; }
    .site-navigation-compact summary:focus-visible { outline: 3px solid var(--site-link-ink, #124a83); outline-offset: 3px; }
    .site-navigation-current { display: inline-flex; align-items: center; column-gap: 12px; }
    .site-navigation-current::after { content: ''; display: inline-block; width: 7px; height: 7px; border: solid currentColor; border-width: 0 2px 2px 0; transform: rotate(45deg); }
    .site-navigation-compact[open] .site-navigation-current::after { transform: rotate(225deg); }
    /* Keep at most two groups across, but give larger text a full row. */
    .site-navigation-compact .site-navigation-links { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, max(9rem, (100% - 8px) / 2)), 1fr)); gap: 16px 8px; padding: 16px 0 8px; }
    .site-navigation-compact .site-navigation-group-title { margin-inline: 12px; }
    .site-navigation-compact .site-link { overflow-wrap: anywhere; }
}
@media (max-width: 359.98px) {
    .site-navigation-compact .site-navigation-links { grid-template-columns: minmax(0, 1fr); }
}
.site-workspace .message-card { display: block; padding: 16px; margin: 12px 0; border: 1px solid var(--dash-muted, #63758a); border-radius: 1rem; color: var(--dash-ink, #182230); background: var(--dash-surface, #fff); overflow-wrap: anywhere; }
.site-workspace .message-card span { display: block; color: var(--bs-secondary-color, #344054); }
.site-workspace .message-body { white-space: pre-wrap; overflow-wrap: anywhere; padding: 16px; color: var(--dash-ink, #182230); background: var(--dash-subtle, #f3f5f7); border-radius: 8px; }
.site-workspace .email-retry-button { font: inherit; min-height: 48px; padding: 10px 16px; background: var(--dash-action, #124a83); color: var(--dash-on-action, #fff); border: 2px solid var(--site-link-ink, #124a83); border-radius: 6px; cursor: pointer; }
.site-workspace .email-retry-button:focus-visible { outline: 3px solid var(--bs-emphasis-color, #182230); outline-offset: 4px; }
.site-workspace dt { font-weight: 700; margin-top: 12px; }.site-workspace dd { margin-left: 0; overflow-wrap: anywhere; }
</style>
<nav class="site-navigation" aria-label="Website navigation">
    <div class="site-navigation-links site-navigation-wide"><?= $siteNavigationLinks ?></div>
    <details class="site-navigation-compact">
        <summary>
            <span>Website menu</span>
            <span class="site-navigation-current"><strong><?= self::escape($siteNavigationCurrent) ?></strong></span>
        </summary>
        <div class="site-navigation-links"><?= $siteNavigationLinks ?></div>
    </details>
</nav>
<script data-workspace-navigation>
(() => {
    // Module-specific guards keep their richer validation/recovery behaviour.
    // This fallback covers secondary editing forms without changing their fields.
    if (window.siteWorkspaceNavigation) return;
    window.siteWorkspaceNavigation = true;
    const start = () => {
        // Both layouts contain the same native links. CSS can hide the
        // focused branch at several workspace-specific breakpoints. Restore
        // focus only for that loss, after the browser has finished blurring.
        for (const nav of document.querySelectorAll('.site-navigation')) {
            const wide = nav.querySelector('.site-navigation-wide');
            const compact = nav.querySelector('.site-navigation-compact');
            if (!wide || !compact) continue;
            nav.addEventListener('focusout', event => {
                if (event.relatedTarget) return;
                const from = wide.contains(event.target) ? wide : compact.contains(event.target) ? compact : null;
                if (!from || from.getClientRects().length) return;
                const to = from === wide ? compact : wide;
                if (!to.getClientRects().length) return;
                const links = [...to.querySelectorAll('a[href]')];
                const index = [...from.querySelectorAll('a[href]')].indexOf(event.target);
                let target;
                if (index >= 0) {
                    target = links[index];
                    if (!target || target.getAttribute('href') !== event.target.getAttribute('href')) return;
                } else if (from === compact && event.target === compact.querySelector('summary')) {
                    target = wide.querySelector('a[aria-current]') || links[0];
                }
                if (!target) return;
                requestAnimationFrame(() => {
                    if (document.activeElement !== document.body || !document.hasFocus()
                        || from.getClientRects().length || !to.getClientRects().length) return;
                    if (to === compact) compact.open = true;
                    if (target.getClientRects().length) target.focus();
                });
            });
        }
        const guarded = '[data-article-draft], [data-store-draft], [data-paid-offer-draft], [data-forms-settings], [data-forum-editor], [data-forum-thread], [data-forum-reply], [data-forum-decision]';
        const forms = [...document.forms].filter(form => form.dataset?.inlineActive !== 'true' && form.method.toLowerCase() === 'post'
            && form.closest('.site-workspace, .publication-workspace')
            && !form.closest(guarded)
            && !['builder-editor-form', 'builder-site-settings'].includes(form.id));
        // Recovery views can retain edits outside a form when saving is paused.
        const retainedRegions = [...document.querySelectorAll('[data-workspace-unsaved="true"]')];
        const retainedForms = new Set(retainedRegions.map(region => forms.find(form => region.contains(form))).filter(Boolean));
        const orphanedEdits = retainedRegions.some(region => !forms.some(form => region.contains(form)));
        const submitting = new Map();
        const changed = form => retainedForms.has(form) || [...form.elements].some(field => {
            if (!field.name || field.disabled || field.readOnly || ['hidden', 'submit', 'button', 'reset'].includes(field.type)) return false;
            if (['checkbox', 'radio'].includes(field.type)) return field.checked !== field.defaultChecked;
            if (field.tagName === 'SELECT') {
                const defaults = [...field.options].some(option => option.defaultSelected);
                return [...field.options].some((option, index) => option.selected !== (option.defaultSelected || (!defaults && !field.multiple && index === 0)));
            }
            return field.value !== field.defaultValue;
        });
        for (const form of forms) {
            form.addEventListener('input', () => submitting.delete(form));
            form.addEventListener('change', () => submitting.delete(form));
            // A canceled/invalid submit must never release the leave warning.
            form.addEventListener('submit', event => {
                submitting.set(form, event);
            });
        }
        window.addEventListener('pageshow', () => submitting.clear());
        window.addEventListener('beforeunload', event => {
            const dirty = orphanedEdits || forms.some(form => (!submitting.has(form) || submitting.get(form).defaultPrevented) && changed(form));
            submitting.clear();
            if (dirty) { event.preventDefault(); event.returnValue = ''; }
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
})();
</script>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private static function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
