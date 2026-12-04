<?php
// Use the same visibility and route definitions as the website navigation.
$siteContentTools = [
    'messages' => ['Form inbox', 'Read submissions sent through your website forms.'],
    'articles' => ['Blog', 'Write articles, revisit drafts and review publication.'],
    'products' => ['Store', 'Manage products, variants and catalog details.'],
    'forum' => ['Forum', 'Manage discussion categories, threads and replies.'],
    'paid-access' => ['Paid access', 'Manage offers and review access settings.'],
];
?>
<section class="site-content-hub" aria-labelledby="site-content-hub-heading">
    <h2 class="h5 mb-1" id="site-content-hub-heading" tabindex="-1">Manage website content</h2>
    <p class="site-content-hub-intro mb-3">Open a workspace to manage its content without opening the page editor.</p>
    <ul class="site-content-hub-tools">
        <?php foreach ($siteContentTools as $tool => [$label, $description]): ?>
            <?php if (!isset($siteNavigationGroupLinks['content'][$tool])) { continue; } ?>
            <li>
                <a href="<?= e($siteNavigationBase . $siteNavigationItems[$tool][0]) ?>" aria-labelledby="site-content-<?= e($tool) ?>-label" aria-describedby="site-content-<?= e($tool) ?>-description">
                    <strong id="site-content-<?= e($tool) ?>-label"><?= e($label) ?></strong>
                    <span id="site-content-<?= e($tool) ?>-description"><?= e($description) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if (isset($siteNavigationGroupLinks['design']['builder'])): ?>
        <p class="site-content-hub-design mb-0">Changing the layout or placing content on a page? <a href="<?= e($siteNavigationBase . $siteNavigationItems['builder'][0]) ?>">Open Builder</a>.</p>
    <?php endif; ?>
</section>
