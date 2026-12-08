<div class="container py-4 site-admin">
    <div class="card table-card"><div class="card-body">
        <p><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/jobs">Back to Jobs</a></p>
            <section aria-labelledby="registrar-hold-title">
                <h1 class="h4" id="registrar-hold-title">Registrar holds</h1>
                <p>Review unresolved registration and renewal records saved by SiteCritter. This list does not confirm that a registration, renewal, or charge happened.</p>
                <?php if ($registrarHoldNotice !== ''): ?>
                    <p class="alert alert-warning" role="alert"><?= e($registrarHoldNotice) ?></p>
                <?php elseif ($registrarHolds['rows'] === []): ?>
                    <p><?= $registrarHoldBefore === null ? 'No unresolved registrar holds are recorded.' : 'No older unresolved holds are recorded.' ?></p>
                <?php else: ?>
                    <ul class="list-unstyled d-grid gap-2" aria-label="Unresolved registrar holds">
                        <?php foreach ($registrarHolds['rows'] as $hold): ?>
                            <li class="border rounded p-3">
                                <p class="fw-semibold mb-1">Hold #<?= (int)$hold['operationId'] ?>
                                    <?php if ($hold['domain'] !== null): ?> · <span class="text-break"><?= e($hold['domain']) ?></span><?php endif; ?></p>
                                <p class="mb-1"><?= match ($hold['state']) {
                                    'held'=>'Held before dispatch',
                                    'uncertain'=>'Outcome needs reconciliation',
                                    default=>'Could not verify the original job or site. Keep the hold in place.',
                                } ?></p>
                                <?php if ($hold['jobId'] !== null): ?>
                                    <a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                                        href="/admin/jobs/<?= (int)$hold['jobId'] ?>">Inspect job #<?= (int)$hold['jobId'] ?></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($registrarHoldBefore !== null || $registrarHoldNotice !== '' || $registrarHolds['nextBefore'] !== null): ?>
                    <nav class="d-flex flex-wrap gap-3" aria-label="Registrar hold pages">
                        <?php if ($registrarHoldBefore !== null || $registrarHoldNotice !== ''): ?><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/registrar-holds">Newest holds</a><?php endif; ?>
                        <?php if ($registrarHolds['nextBefore'] !== null): ?><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/registrar-holds?before=<?= (int)$registrarHolds['nextBefore'] ?>">Older holds</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </section>
    </div></div>
</div>
