<?php
$withDomain = isset($designTarget);
$designServiceId = $designTarget['id'] ?? $homepageStep['homepage_service_id'] ?? null;
if (!is_int($designServiceId) || $designServiceId < 1 || (!$withDomain && !is_array($homepageStep['homepages'] ?? null))) {
    return;
}
$startingDesigns = \App\Services\BuilderPageDesigns::directory();
if ($startingDesigns === []) {
    return;
}
$designBuilder = '/services/' . $designServiceId . '/builder';
$designCreate = $designBuilder . '/pages/create';
?>
<?php if ($withDomain): ?>
    <link rel="stylesheet" href="/assets/first-homepage.css">
<?php endif; ?>
<section class="dashboard-designs<?= $withDomain ? '' : ' dashboard-designs-side' ?>" aria-labelledby="dashboard-design-title">
    <div class="dashboard-design-intro">
        <?php if ($withDomain): ?>
            <p class="site-dashboard-kicker"><?= e($designTarget['name']) ?></p>
            <h2 id="dashboard-design-title">Start your homepage</h2>
            <p>Preview a design with your site name. Edit it in Builder and keep it private until you publish.</p>
            <?php $setupServiceId = $designServiceId; require __DIR__ . '/homepage-setup-shortcut.php'; ?>
        <?php else: ?>
            <h2 id="dashboard-design-title">Preview a design</h2>
            <p>See a full page with your site name before you start editing.</p>
        <?php endif; ?>
    </div>
    <?php
        $dashboardDesignPath = $designCreate;
        require dirname(__DIR__, 2) . '/public/partials/kept-design.php';
        unset($dashboardDesignPath);
    ?>
    <div class="dashboard-design-stills">
        <?php foreach (array_slice($startingDesigns, 0, 3, true) as $startingKey => $startingDesign): ?>
            <?php $designPath = $designCreate . '?design=' . rawurlencode($startingKey); ?>
            <div data-page-design="<?= e($startingKey) ?>">
                <a class="design-preview" href="<?= e($designPath) ?>&amp;design_preview=1" target="_blank" rel="noopener"
                   aria-label="Preview <?= e($startingDesign['title']) ?> (new tab)">
                    <img src="/assets/builder-demos/start-<?= e($startingKey) ?>.webp" alt="" width="800" height="500" decoding="async">
                    <h3><?= e($startingDesign['title']) ?></h3>
                </a>
                <a hidden data-use-design href="<?= e($designPath) ?>#design">Use design</a>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="dashboard-design-actions">
        <a class="dashboard-design-link" href="<?= $designBuilder ?>#builder-designs">
            Browse <?= count($startingDesigns) ?> one-page designs <span aria-hidden="true">→</span>
        </a>
        <?php if ($withDomain): ?>
            <a href="<?= $designCreate ?>#design">Start blank</a>
        <?php endif; ?>
    </div>
    <template data-more-designs>
        <?php foreach (array_slice($startingDesigns, 3, null, true) as $startingKey => $startingDesign): ?>
            <?php $designPath = $designCreate . '?design=' . rawurlencode($startingKey); ?>
            <a href="<?= e($designPath) ?>#design" data-preview="<?= e($designPath) ?>&amp;design_preview=1"><?= e($startingDesign['title']) ?></a>
        <?php endforeach; ?>
    </template>
    <?php require __DIR__ . '/builder-quick-preview.php'; ?>
    <?php require dirname(__DIR__, 2) . '/public/partials/design-layout.php'; ?>
</section>
