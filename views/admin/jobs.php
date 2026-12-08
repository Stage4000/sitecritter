<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <p class="mb-2"><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/registrar-holds">Registrar holds</a></p>
            <h1 class="h4 mb-3">Jobs</h1>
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
        </div>
    </div>
</div>
