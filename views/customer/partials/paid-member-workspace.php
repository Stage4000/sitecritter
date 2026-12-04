<?php
$pmTitle = $pmTitle ?? 'Members';
$pmDescription = $pmDescription ?? '';
?>
<link rel="stylesheet" href="/assets/paid-member-workspace.css?v=1">
<header class="site-module-header">
    <div><p class="site-module-eyebrow text-body-secondary mb-1">Paid access · <?= e((string) $pm['website']['name']) ?></p><h1><?= e($pmTitle) ?></h1>
    <?php if ($pmDescription !== ''): ?><p class="site-module-description text-body-secondary mb-0"><?= e($pmDescription) ?></p><?php endif; ?></div>
</header>
<?php (static function (array $pmNavigationContext): void { extract($pmNavigationContext, EXTR_SKIP); require __DIR__ . '/site-navigation.php'; })(get_defined_vars()); ?>
<nav class="site-module-tabs" aria-label="Paid access navigation">
    <a href="<?= e($pmBase) ?>/members" aria-current="page">Members</a>
    <a href="<?= e($pmBase) ?>/private-pages">Private pages</a>
    <a href="<?= e($pmBase) ?>/member-downloads">PDF library</a>
    <a href="<?= e($pmBase) ?>">Offer drafts</a>
</nav>
<?php if (isset($pm['member'])): ?><a class="site-link mb-2" href="<?= e($pmBackToMember ? $pmPath : $pmBase . '/members') ?>"><?= $pmBackToMember ? 'Member details' : 'All members' ?></a><?php endif; ?>
<?php if (!empty($notice)): ?><div class="alert alert-warning" role="alert"><?= e($notice) ?></div><?php endif; ?>
