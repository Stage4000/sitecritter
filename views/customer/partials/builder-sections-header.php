<?php
$sectionBase=$basePath;
$sectionBack='/services/'.(int)$service['id'].'/builder';
?>
<link rel="stylesheet" href="/assets/builder-sections.css?v=1">
<header class="site-module-header">
    <div><p class="site-module-eyebrow">Builder · <?= e($website['name']) ?></p><h1><?= e($sectionTitle??'My sections') ?></h1><p class="site-module-description"><?= e($sectionDescription??'Keep useful sections here, then add independent copies to this site’s drafts.') ?></p></div>
    <?php if(!empty($sectionPrimary)): ?><a class="btn btn-primary" href="<?= e($sectionPrimary['href']) ?>"><?= e($sectionPrimary['label']) ?></a><?php endif; ?>
</header>
<?php (static function(array $context):void { extract($context,EXTR_SKIP);$workspaceSection='builder';require __DIR__.'/site-navigation.php'; })(get_defined_vars()); ?>
<nav class="section-library-nav" aria-label="My sections workspace"><a href="<?= e($sectionBack) ?>">Back to Builder pages</a><a href="<?= e($sectionBase) ?>"<?= ($sectionCurrent??'')==='library'?' aria-current="page"':'' ?>>My sections</a></nav>
<?php if(!empty($notice)): ?><div class="alert alert-warning" role="alert"><?= e($notice) ?></div><?php endif; ?>
<?php if(!empty($errors)): ?><div class="alert alert-warning" role="alert"><?php foreach((array)$errors as $sectionError): ?><p><?= e((string)$sectionError) ?></p><?php endforeach; ?></div><?php endif; ?>
