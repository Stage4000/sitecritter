<link rel="stylesheet" href="/assets/store-estimates.css?v=1">
<div class="site-workspace store-estimates<?= !empty($estimateCopyView) ? ' store-estimate-copy' : '' ?>"<?= !empty($paused) ? ' data-workspace-unsaved="true"' : '' ?>>
    <p class="text-muted mb-1"><?= e($website['name']) ?></p>
    <h1><?= e($estimateHeading) ?></h1>
    <?php (static function (array $service, ?array $authUser, bool $canEdit, string $workspaceSection): void { require __DIR__ . '/site-navigation.php'; })($service, $authUser ?? null, $canEdit, $workspaceSection); ?>
    <p class="estimate-private"><strong>Private estimate — not an order.</strong> No stock is reserved and no payment is taken.</p>
    <p>Item totals only. Tax, delivery and a final checkout total are not calculated here.</p>
    <?php if (($notice ?? '') !== ''): ?><p class="alert alert-warning" role="alert" id="estimate-notice"><?= e($notice) ?></p><?php endif; ?>
