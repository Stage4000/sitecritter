<?php
if (!isset($homepageStep['homepage_service_id'], $homepageStep['action_url']) || !is_array($homepageStep['homepages'] ?? null)) {
    return;
}
$firstPageService = (int) $homepageStep['homepage_service_id'];
?>
<link rel="stylesheet" href="/assets/first-homepage.css">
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
                <select class="form-select" id="first-homepage-choice" name="template_page_id" aria-describedby="first-homepage-hint">
                    <option value="">Blank page</option>
                    <?php foreach ($homepageStep['homepages'] as $homepageChoice): ?>
                        <option value="<?= (int) $homepageChoice['id'] ?>"><?= e((string) $homepageChoice['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit">Open editor <span aria-hidden="true">→</span></button>
            <?php if ($homepageStep['homepages'] !== []): ?>
                <button class="first-homepage-preview" type="button" aria-haspopup="dialog" hidden>Preview template</button>
            <?php endif; ?>
        </form>
        <a class="first-homepage-domain" href="<?= e((string) $homepageStep['action_url']) ?>">Connect your domain first</a>
    </div>
</section>
<?php
// The dashboard includes this viewer alongside its one-page designs.
if (!empty($isWebsiteService) && $homepageStep['homepages'] !== []) {
    require __DIR__ . '/builder-quick-preview.php';
}
?>
