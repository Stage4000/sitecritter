<?php
if (!isset($homepageStep['homepage_service_id'], $homepageStep['action_url']) || !is_array($homepageStep['homepages'] ?? null)) {
    return;
}
$firstPageService = (int) $homepageStep['homepage_service_id'];
?>
<link rel="stylesheet" href="/assets/first-homepage.css?v=complete-sites-1">
<section class="first-homepage" aria-labelledby="first-homepage-title">
    <div class="first-homepage-intro">
        <p class="site-dashboard-kicker"><?= e((string) ($homepageStep['service_name'] ?? 'Website Builder')) ?></p>
        <h2 id="first-homepage-title">Design your homepage</h2>
        <p id="first-homepage-hint">Start before connecting a domain. Your draft stays private until you publish.</p>
    </div>
    <div class="first-homepage-art" aria-hidden="true">
        <img src="/assets/scenes/sitecritter-builder-red-v2-512.webp"
             srcset="/assets/scenes/sitecritter-builder-red-v2-512.webp 512w, /assets/scenes/sitecritter-builder-red-v2-1024.webp 1024w"
             sizes="(min-width: 64rem) 20rem, 8rem" alt="" width="1536" height="1024" decoding="async">
    </div>
    <div class="first-homepage-actions">
        <?php $setupServiceId = $firstPageService; require __DIR__ . '/homepage-setup-shortcut.php'; ?>
        <form action="/services/<?= $firstPageService ?>/builder/pages/create#design" method="get">
            <?php if ($homepageStep['homepages'] !== []): ?>
                <label for="first-homepage-choice">Starting design</label>
                <select class="form-select" id="first-homepage-choice" name="template_page_id" aria-describedby="first-homepage-hint first-homepage-scope">
                    <option value="">Blank page</option>
                    <?php foreach ($homepageStep['homepages'] as $homepageChoice): ?>
                        <option value="<?= (int) $homepageChoice['id'] ?>"
                                <?php if ((int) ($homepageChoice['page_count'] ?? 0) > 1 && (int) ($homepageChoice['template_id'] ?? 0) > 0): ?>
                                    data-set-id="<?= (int) $homepageChoice['template_id'] ?>" data-pages="<?= (int) $homepageChoice['page_count'] ?>" data-outline="<?= e((string) $homepageChoice['outline']) ?>"
                                <?php endif; ?>><?= e((string) $homepageChoice['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p id="first-homepage-scope">Start with one page. Add any linked pages or update the links before publishing.</p>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit">Open editor <span aria-hidden="true">→</span></button>
            <?php if ($homepageStep['homepages'] !== []): ?>
                <button class="first-homepage-preview" type="button" aria-haspopup="dialog" hidden>Preview template</button>
            <?php endif; ?>
        </form>
        <?php if (array_filter($homepageStep['homepages'], static fn ($choice) => (int) ($choice['page_count'] ?? 0) > 1)): ?>
            <div class="first-homepage-set">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                    <rect x="7" y="3" width="14" height="14" rx="2"/><path d="M3 7v12a2 2 0 0 0 2 2h12M7 8h14m-9 0v9"/>
                </svg>
                <span><strong>Full site design</strong><span data-set-outline aria-live="polite">Start with a coordinated set of pages.</span></span>
                <a href="/services/<?= $firstPageService ?>/builder#builder-starters">Browse full designs</a>
            </div>
        <?php endif; ?>
        <a class="first-homepage-domain" href="<?= e((string) $homepageStep['action_url']) ?>">Connect your domain first</a>
    </div>
</section>
<?php
// The dashboard includes this viewer alongside its one-page designs.
if (!empty($isWebsiteService) && $homepageStep['homepages'] !== []) {
    require __DIR__ . '/builder-quick-preview.php';
}
?>
