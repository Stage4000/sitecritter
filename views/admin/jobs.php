<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <p class="mb-2"><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/registrar-holds">Registrar holds</a></p>
            <h1 class="h4 mb-3">Jobs</h1>
            <p class="text-muted">Search for a job by its number, or show the 50 most recent jobs in a status.</p>
            <?php if (!empty($jobNotice)): ?><p class="alert alert-warning" role="alert"><?= e($jobNotice) ?></p><?php endif; ?>
            <form method="get" action="/admin/jobs" class="row g-3 mb-4 align-items-end" aria-label="Find background jobs">
                <div class="col-12 col-sm">
                    <label class="form-label" for="job-reference">Job number</label>
                    <input id="job-reference" class="form-control py-2" name="job" maxlength="24" placeholder="125" value="<?= e((string) ($jobReference ?? '')) ?>">
                </div>
                <div class="col-12 col-sm">
                    <label class="form-label" for="job-status">Status</label>
                    <select id="job-status" class="form-select py-2" name="job_status">
                        <option value="">Any status</option>
                        <?php foreach (($jobStatuses ?? []) as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= ($jobStatus ?? '') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-auto d-flex flex-wrap gap-2">
                    <button class="btn btn-primary py-2" type="submit">Find jobs</button>
                    <?php if (!empty($jobReference) || !empty($jobStatus) || !empty($jobNotice)): ?>
                        <a class="btn btn-outline-secondary py-2" href="/admin/jobs">Clear filters</a>
                    <?php endif; ?>
                </div>
            </form>
            <?php if (is_array($scheduledSweeps ?? null)): ?>
                <details class="border rounded p-3 mb-4">
                    <summary class="fw-semibold py-2">Scheduled maintenance</summary>
                    <p class="text-muted small mt-2">These are the last saved scheduled jobs. They do not confirm the scheduler is running or that DNS, billing, or other services changed. Manually queued jobs are not included.</p>
                    <ul class="list-unstyled mb-0">
                        <?php foreach ($scheduledSweeps as $sweep): ?>
                            <li class="border-top py-2">
                                <strong><?= e($sweep['label']) ?></strong>
                                <span class="badge text-bg-light border"><?= e($sweep['status']) ?></span>
                                <?php if ($sweep['updated'] !== null): ?><span class="small">Updated <?= e($sweep['updated']) ?></span><?php endif; ?>
                                <?php if ($sweep['note'] !== null): ?><p class="small mb-0"><?= e($sweep['note']) ?></p><?php endif; ?>
                                <?php if ($sweep['id'] !== null): ?><a class="d-inline-flex align-items-center py-2" href="/admin/jobs/<?= (int) $sweep['id'] ?>">Inspect sweep #<?= (int) $sweep['id'] ?></a><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Jobs table">
                <table class="table align-middle mb-0">
                    <thead><tr><th>ID</th><th>Type</th><th>Status</th><th>Attempts</th><th>Worker</th><th>Updated</th></tr></thead>
                    <tbody>
                        <?php if ($jobs === []): ?><tr><td colspan="6" class="text-muted"><?= !empty($jobNotice) ? 'Correct the filter to see results.' : (!empty($jobReference) || !empty($jobStatus) ? 'No jobs match these filters.' : 'No background job records.') ?></td></tr><?php endif; ?>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td><a class="d-inline-flex align-items-center py-2 text-nowrap" href="/admin/jobs/<?= (int) $job['id'] ?>">Job #<?= (int) $job['id'] ?></a></td>
                                <td><?= e($job['type']) ?></td>
                                <td><span class="<?= e(status_class($job['status'])) ?>"><?= e($job['status']) ?></span></td>
                                <td><?= e((string) $job['attempts']) ?>/<?= e((string) $job['max_attempts']) ?></td>
                                <td><?= e((string) $job['reserved_by']) ?: 'Unassigned' ?></td>
                                <td class="small"><?= e((string) ($job['updated_at'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
