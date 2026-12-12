<link rel="stylesheet" href="/assets/media-descriptions.css?v=filter-defaults-1">
<header class="site-module-header"><div><p class="site-module-eyebrow">Media · <?= e($website['name']) ?></p><h1><?= e($descriptionTitle??'Review image descriptions') ?></h1><p class="site-module-description">Correct default descriptions for existing images, with an explicit review before saving.</p></div></header>
<?php
$isolatedSiteNavigationSection = 'media';
require __DIR__ . '/site-navigation-isolated.php';
unset($isolatedSiteNavigationSection);
?>
<nav class="description-actions" aria-label="Image description workspace"><a class="description-link" href="<?= e('/services/'.(int)$service['id'].'/media') ?>">Back to Media</a><a class="description-link" href="<?= e($basePath) ?>" target="_blank" rel="noopener noreferrer">Compare fresh images in another tab</a></nav>
<?php if(!empty($notice)): ?><section role="alert" class="alert alert-warning"><h2 class="h5">Keep your entries</h2><p><?= e($notice) ?></p></section><?php endif; ?>
