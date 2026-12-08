<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <h1 class="h4 mb-3">Jobs</h1>
            <nav aria-label="Job views" class="d-flex flex-wrap gap-2 mb-3">
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                    href="/admin/jobs"<?= isset($registrarHolds) ? '' : ' aria-current="page"' ?>>Recent jobs</a>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                    href="/admin/jobs?view=registrar-holds"<?= isset($registrarHolds) ? ' aria-current="page"' : '' ?>>Registrar holds</a>
            </nav>
            <?php if (isset($registrarHolds)): ?>
                <section aria-labelledby="registrar-hold-title">
                    <h2 class="h5" id="registrar-hold-title">Registrar holds</h2>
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
                            <?php if ($registrarHoldBefore !== null || $registrarHoldNotice !== ''): ?><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/jobs?view=registrar-holds">Newest holds</a><?php endif; ?>
                            <?php if ($registrarHolds['nextBefore'] !== null): ?><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/jobs?view=registrar-holds&amp;before=<?= (int)$registrarHolds['nextBefore'] ?>">Older holds</a><?php endif; ?>
                        </nav>
                    <?php endif; ?>
                </section>
            <?php else: ?>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Jobs table">
                <table class="table align-middle mb-0">
                    <thead><tr><th>ID</th><th>Type</th><th>Status</th><th>Attempts</th><th>Worker</th><th>Error</th></tr></thead>
                    <tbody>
                        <?php if ($jobs === []): ?><tr><td colspan="6" class="text-muted">No background job records.</td></tr><?php endif; ?>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td><?= e((string) $job['id']) ?></td>
                                <td><?= e($job['type']) ?></td>
                                <td><span class="<?= e(status_class($job['status'])) ?>"><?= e($job['status']) ?></span></td>
                                <td><?= e((string) $job['attempts']) ?>/<?= e((string) $job['max_attempts']) ?></td>
                                <td><a href="/admin/jobs/<?= e((string) $job['id']) ?>"><?= e((string) $job['reserved_by']) ?: 'Open' ?></a></td>
                                <td class="text-danger small"><?= e((string) $job['last_error']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
