<?php
$sectionBase=$basePath;
$sectionBack='/services/'.(int)$service['id'].'/builder';
?>
<link rel="stylesheet" href="/assets/builder-sections.css?v=3">
<header class="site-module-header">
    <div>
        <p class="site-module-eyebrow">Builder · <?= e($website['name']) ?></p>
        <h1><?= e($sectionTitle??'My sections') ?></h1>
        <?php if (($sectionDescription ?? null) !== ''): ?>
            <p class="site-module-description"><?= e($sectionDescription ?? 'Save once. Add independent copies to drafts on this site.') ?></p>
        <?php endif; ?>
    </div>
    <?php if(!empty($sectionPrimary)): ?><a class="btn btn-primary" href="<?= e($sectionPrimary['href']) ?>"><?= e($sectionPrimary['label']) ?></a><?php endif; ?>
</header>
<?php
$isolatedSiteNavigationSection = 'builder';
require __DIR__ . '/site-navigation-isolated.php';
unset($isolatedSiteNavigationSection);
?>
<nav class="section-library-nav" aria-label="My sections workspace">
    <a href="<?= e($sectionBack) ?>"><span aria-hidden="true">←</span> Back to Builder pages</a>
    <?php if (($sectionCurrent ?? '') !== 'library'): ?><a href="<?= e($sectionBase) ?>">My sections</a><?php endif; ?>
</nav>
<?php if(!empty($notice)): ?><div class="alert alert-warning" role="alert"><?= e($notice) ?></div><?php endif; ?>
<?php if(!empty($errors)): ?><div class="alert alert-warning" role="alert"><?php foreach((array)$errors as $sectionError): ?><p><?= e((string)$sectionError) ?></p><?php endforeach; ?></div><?php endif; ?>
