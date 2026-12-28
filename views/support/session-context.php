<?php
// Only the admitted identity is available here. Never use page data to identify the account.
if (($template ?? null) === 'support/session-context' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser] = $scope('authUser');
}
$switched = ($authUser['support_mode'] ?? '') === 'admin_switch';
$workspaceOnly = ($authUser['id'] ?? null) === null;
$endsAt = $authUser['support_ends_at'] ?? null;
?>
<style>
    /* WebKit can retain the desktop links' width after the mobile menu closes. */
    .site-sidebar-menu:not([open]) > .site-sidebar-links { display: none; }
    #sitecritter-app-main:has(> .support-context) .site-product-bar :is(nav, .site-product-bar-caption) {
        color: var(--dash-muted, var(--bs-secondary-color, #635d66));
    }
    .support-context { padding-block-start: .75rem; overflow-wrap: anywhere; }
    .support-context > div {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: .3rem 1rem;
        padding: .7rem 1rem;
        border: 1px solid var(--dash-edge, var(--bs-border-color, #d8d3da));
        border-inline-start: .25rem solid var(--dash-action, #b42332);
        border-radius: .8rem;
        background: var(--dash-surface, var(--bs-body-bg, #fff));
        color: var(--dash-ink, var(--bs-body-color, #242126));
        font-size: .925rem;
    }
    .support-context p { margin: 0; min-inline-size: 0; }
    .support-context .support-identity { flex: 1 1 18rem; }
    .support-context .support-mode { display: flex; align-items: center; gap: .45rem; font-weight: 650; }
    .support-context svg { flex: none; }
    .support-context time { font-variant-numeric: tabular-nums; }
</style>
<aside class="container support-context" aria-label="Current support session">
    <div>
        <p class="support-mode">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M12 2 3.5 5v6c0 5 4.5 9 8.5 11 4-2 8.5-6 8.5-11V5Z"/>
                <circle cx="12" cy="9" r="2.2"/><path d="M8 16c.8-4 7.2-4 8 0"/>
            </svg>
            <?= $switched ? 'Admin access' : 'Read-only support' ?>
        </p>
        <p class="support-identity">
            <strong><bdi><?= e((string) $authUser['customer_name']) ?></bdi></strong>
            · Account #<?= (int) $authUser['customer_id'] ?>
            <?php if ($workspaceOnly): ?>
                · Workspace only
            <?php else: ?>
                · <?= $switched ? 'Acting as' : 'Authorized by' ?> <bdi><?= e((string) $authUser['name']) ?></bdi>
            <?php endif; ?>
        </p>
        <?php if (is_int($endsAt)): ?>
            <p>Ends by <time datetime="<?= gmdate('Y-m-d\TH:i:s\Z', $endsAt) ?>"><?= gmdate('H:i:s', $endsAt) ?> UTC</time></p>
        <?php endif; ?>
    </div>
</aside>
