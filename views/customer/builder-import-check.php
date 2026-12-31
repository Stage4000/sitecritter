<?php

declare(strict_types=1);

/** @var \App\View\ViewScope $scope */
[$report, $serviceId] = $scope('report', 'serviceId');
?>
<div class="container site-workspace">
    <section class="card table-card mx-auto" style="max-width:42rem">
        <div class="card-body">
            <p class="text-body-secondary">Site import check</p>
            <h1 class="h3"><?= e($report['heading']) ?></h1>
            <?php if ($report['paths']): ?>
                <ul class="list-group list-group-flush mb-3">
                    <?php foreach ($report['paths'] as $path): ?>
                        <li class="list-group-item text-break" dir="auto"><?= e($path) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <p><?= e($report['note']) ?></p>
            <p>Nothing was queued or changed. Select the file again in Builder if you decide to import.</p>
            <a class="btn btn-primary" href="/services/<?= (int) $serviceId ?>/builder?imports=check#builder-import">Back to site import</a>
        </div>
    </section>
</div>
