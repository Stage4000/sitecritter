<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'support/service' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$page, $pages, $service, $serviceId, $switched] = $scope('page', 'pages', 'service', 'serviceId', 'switched');
}
?><section class="container py-4">
    <h1 class="h3"><?= e((string) $service['name']) ?></h1>
    <p class="text-muted">Customer support</p>
    <dl>
        <dt>Service</dt><dd><?= e((string) $service['product_name']) ?></dd>
        <dt>Plan</dt><dd><?= e((string) $service['plan_name']) ?></dd>
        <dt>Status</dt><dd><?= e((string) $service['status']) ?></dd>
    </dl>
    <?php if (!empty($switched)): ?>
        <h2 class="h5">Builder pages</h2>
        <?php if ($pages === []): ?>
            <p>No enrolled Builder drafts are available for this service.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($pages as $page): ?>
                    <li><a href="/support/services/<?= e((string) $serviceId) ?>/pages/<?= e((string) $page['id']) ?>"><?= e((string) $page['title']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
    <a class="btn btn-outline-secondary" href="/dashboard">Back to customer dashboard</a>
</section>
