<?php
$siteNavigationBase = '/services/' . (string) $service['id'];
$siteNavigationSection = $workspaceSection ?? 'messages';
$siteNavigationItems = [
    'overview' => ['', 'Overview', false, false],
    'health' => ['#site-health', 'Launch checklist', false, false],
    'media' => ['/media', 'Media', true, false],
    'builder' => ['/builder', 'Edit website', true, !empty($workspaceBuilderEditor)],
    'messages' => ['/forms', 'Messages', false, ($message ?? null) !== null],
    'statistics' => ['/statistics', 'Statistics', false, false],
    'redirects' => ['/builder/releases', 'Redirects', true, false],
    'email' => ['/forms/email-settings', 'Email alerts', false, false],
    'articles' => ['/articles', 'Articles', true, empty($workspaceArticleIndex)],
    'forum' => ['/forum', 'Forum', true, !empty($workspaceForumEditor)],
    'products' => ['/store/products', 'Products', true, empty($workspaceProductsIndex)],
    'paid-access' => ['/paid-access', 'Paid access', true, empty($workspaceOfferIndex)],
];
$siteNavigationLinks = '';
$siteNavigationCurrent = '';
foreach ($siteNavigationItems as $section => [$path, $label, $requiresBuilder, $descendant]) {
    if ($section === 'media' && isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY])) { continue; }
    if ($section === 'health' && ($service['service_type'] ?? '') !== 'website_hosting') {
        continue;
    }
    $ownerModule = in_array($section, ['media', 'statistics', 'redirects', 'articles', 'forum', 'paid-access'], true);
    if ($ownerModule && isset($authUser) && (!in_array('customer', (array) ($authUser['roles'] ?? []), true) || in_array('admin', (array) ($authUser['roles'] ?? []), true))) {
        continue;
    }
    if ($requiresBuilder && !$canEdit) {
        continue;
    }
    $current = '';
    if ($siteNavigationSection === $section) {
        $siteNavigationCurrent = $label;
        $current = $descendant ? ' aria-current="location"' : ' aria-current="page"';
    }
    $siteNavigationLinks .= '<a class="site-link" href="' . e($siteNavigationBase . $path) . '"' . $current . '>' . e($label) . '</a>' . PHP_EOL;
}
?>
<style>
:is(.site-workspace, .site-navigation) {
    --site-link-ink: #124a83;
    --site-link-paper: #fff;
    --site-link-current: #eaf3fc;
}

.site-workspace.site-messages { color: #182230; }
.site-workspace { max-width: 960px; margin: 0 auto; padding: 24px 16px; color: var(--bs-body-color, #182230); font-size: 1.125rem; line-height: 1.6; overflow-wrap: anywhere; }
.site-workspace a:not(.btn) { color: var(--site-link-ink, #124a83); text-decoration: underline; }
.site-workspace a:focus-visible { outline: 3px solid var(--site-link-ink, #124a83); outline-offset: 3px; }
.site-navigation, .site-workspace nav { display: flex; flex-wrap: wrap; gap: 8px; margin: 16px 0 24px; }
.site-navigation-links { display: flex; flex-wrap: wrap; gap: 8px; }
.site-navigation-compact { display: none; }
.site-navigation .site-link, .site-workspace .site-link { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 14px; border: 1px solid #63758a; border-radius: 6px; }
.site-navigation .site-link { color: var(--site-link-ink, #124a83); background: var(--site-link-paper, #fff); text-decoration: none; }
.site-navigation .site-link:hover { text-decoration: underline; }
.site-navigation .site-link:focus-visible { outline: 3px solid var(--site-link-ink, #124a83); outline-offset: 3px; }
.site-navigation .site-link[aria-current] { background: var(--site-link-current, #eaf3fc); border-color: var(--site-link-ink, #124a83); font-weight: 650; }
@media (max-width: 767.98px) {
    .site-navigation-wide { display: none; }
    .site-navigation-compact { display: block; width: 100%; min-width: 0; }
    .site-navigation-compact summary { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 12px; list-style: none; min-height: 44px; padding: 8px 14px; border: 1px solid #63758a; border-radius: 6px; background: var(--site-link-paper, #fff); color: var(--site-link-ink, #124a83); cursor: pointer; }
    .site-navigation-compact summary::-webkit-details-marker { display: none; }
    .site-navigation-compact summary:focus-visible { outline: 3px solid var(--site-link-ink, #124a83); outline-offset: 3px; }
    .site-navigation-current { display: inline-flex; align-items: center; column-gap: 12px; }
    .site-navigation-current::after { content: ''; display: inline-block; width: 7px; height: 7px; border: solid currentColor; border-width: 0 2px 2px 0; transform: rotate(45deg); }
    .site-navigation-compact[open] .site-navigation-current::after { transform: rotate(225deg); }
    .site-navigation-compact .site-navigation-links { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); padding-top: 8px; }
    .site-navigation-compact .site-link { overflow-wrap: anywhere; }
}
.site-workspace .message-card { display: block; padding: 16px; margin: 12px 0; border: 1px solid #63758a; border-radius: 8px; overflow-wrap: anywhere; }
.site-workspace .message-card span { display: block; color: var(--bs-secondary-color, #344054); }
.site-workspace .message-body { white-space: pre-wrap; overflow-wrap: anywhere; padding: 16px; background: #f3f5f7; border-radius: 8px; }
.site-workspace .email-retry-button { font: inherit; min-height: 48px; padding: 10px 16px; background: #124a83; color: #fff; border: 2px solid var(--site-link-ink, #124a83); border-radius: 6px; cursor: pointer; }
.site-workspace .email-retry-button:focus-visible { outline: 3px solid var(--bs-emphasis-color, #182230); outline-offset: 4px; }
.site-workspace dt { font-weight: 700; margin-top: 12px; }.site-workspace dd { margin-left: 0; overflow-wrap: anywhere; }
@media (prefers-color-scheme: dark) {
:root:not([data-bs-theme]) :is(.site-workspace, .site-navigation) { --site-link-ink: #a6dbff; --site-link-paper: #203844; --site-link-current: #294450; }
:root:not([data-bs-theme]) .site-workspace.site-messages{
        color: #e9f3f9;
        background: #172735;
        border-radius: .75rem;
    }
:root:not([data-bs-theme]) .site-messages .message-card,
:root:not([data-bs-theme]) .site-messages .message-body{
        color: #eef8ff;
        background: #21384a;
        border-color: #7898ae;
    }
:root:not([data-bs-theme]) .site-messages .message-card span{ color: #c8e0ed; }
:root:not([data-bs-theme]) .site-messages .site-link,
:root:not([data-bs-theme]) .site-messages .site-navigation-compact summary,
:root:not([data-bs-theme]) .site-messages .email-retry-button,
:root:not([data-bs-theme]) .site-messages .btn-outline-primary{
        color: #d6eeff;
        background: #20394c;
        border-color: #7898ae;
    }
:root:not([data-bs-theme]) .site-messages .site-link[aria-current]{ color: #eaf8ff; background: #375670 !important; }
:root:not([data-bs-theme]) .site-workspace.site-messages :is(a, button, summary):focus-visible{ outline: 3px solid #b5e5ff; outline-offset: 3px; }
:root:not([data-bs-theme]) .site-messages :is(.email-retry-button, .btn-outline-primary):hover{ color: #fff; background: #36516b; }
}

:root[data-bs-theme="dark"] :is(.site-workspace, .site-navigation) { --site-link-ink: #a6dbff; --site-link-paper: #203844; --site-link-current: #294450; }
:root[data-bs-theme="dark"] .site-workspace.site-messages{
        color: #e9f3f9;
        background: #172735;
        border-radius: .75rem;
    }
:root[data-bs-theme="dark"] .site-messages .message-card,
:root[data-bs-theme="dark"] .site-messages .message-body{
        color: #eef8ff;
        background: #21384a;
        border-color: #7898ae;
    }
:root[data-bs-theme="dark"] .site-messages .message-card span{ color: #c8e0ed; }
:root[data-bs-theme="dark"] .site-messages .site-link,
:root[data-bs-theme="dark"] .site-messages .site-navigation-compact summary,
:root[data-bs-theme="dark"] .site-messages .email-retry-button,
:root[data-bs-theme="dark"] .site-messages .btn-outline-primary{
        color: #d6eeff;
        background: #20394c;
        border-color: #7898ae;
    }
:root[data-bs-theme="dark"] .site-messages .site-link[aria-current]{ color: #eaf8ff; background: #375670 !important; }
:root[data-bs-theme="dark"] .site-workspace.site-messages :is(a, button, summary):focus-visible{ outline: 3px solid #b5e5ff; outline-offset: 3px; }
:root[data-bs-theme="dark"] .site-messages :is(.email-retry-button, .btn-outline-primary):hover{ color: #fff; background: #36516b; }

</style>
<nav class="site-navigation" aria-label="Website navigation">
    <div class="site-navigation-links site-navigation-wide"><?= $siteNavigationLinks ?></div>
    <details class="site-navigation-compact">
        <summary>
            <span>Website menu</span>
            <span class="site-navigation-current"><strong><?= e($siteNavigationCurrent) ?></strong></span>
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
