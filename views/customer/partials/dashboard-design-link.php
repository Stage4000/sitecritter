<?php
// Only the first-homepage recommendation has an eligible Builder target.
$designServiceId = $homepageStep['homepage_service_id'] ?? null;
if (!is_int($designServiceId) || $designServiceId < 1 || !is_array($homepageStep['homepages'] ?? null)) {
    return;
}
$startingDesigns = \App\Services\BuilderPageDesigns::directory();
if ($startingDesigns === []) {
    return;
}
?>
<a class="dashboard-design-link" href="/services/<?= $designServiceId ?>/builder#builder-designs">
    <span class="dashboard-design-stills" aria-hidden="true">
        <?php foreach (array_slice(array_keys($startingDesigns), 0, 3) as $startingKey): ?>
            <img src="/assets/builder-demos/start-<?= e($startingKey) ?>.webp" alt="" width="800" height="500" decoding="async">
        <?php endforeach; ?>
    </span>
    <span class="dashboard-design-copy">
        <strong>Browse <?= count($startingDesigns) ?> one-page designs</strong>
        <span>Preview a layout with your site name, then edit any section.</span>
    </span>
</a>
