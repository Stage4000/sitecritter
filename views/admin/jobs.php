<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/jobs' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$job, $jobNotice, $jobReference, $jobStatus, $jobStatuses] = $scope('job', 'jobNotice', 'jobReference', 'jobStatus', 'jobStatuses');
    [$jobs, $label, $scheduledSweeps, $sweep, $value] = $scope('jobs', 'label', 'scheduledSweeps', 'sweep', 'value');
}
?><div class="container py-4 site-admin site-job-directory">
    <link rel="stylesheet" href="/assets/job-directory.css">
    <header class="site-job-hero">
        <div class="site-job-hero-copy">
            <p class="site-module-eyebrow">Operations · Saved work</p>
            <h1>Jobs</h1>
            <p>Find a job by its number or review recent work by status. A saved job record does not confirm that a website or provider is live.</p>
            <a class="btn btn-outline-secondary" href="/admin/registrar-holds">Registrar holds</a>
        </div>
        <img src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" width="192" height="160" class="site-job-guide" alt="">
    </header>

    <section class="site-job-search card" aria-label="Find background jobs">
        <?php if (!empty($jobNotice)): ?><p class="alert alert-warning" role="alert"><?= e($jobNotice) ?></p><?php endif; ?>
        <form method="get" action="/admin/jobs" class="site-job-search-form" aria-label="Find background jobs">
            <div>
                <label class="form-label" for="job-reference">Job number</label>
                <input id="job-reference" class="form-control" name="job" maxlength="24" placeholder="125" value="<?= e((string) ($jobReference ?? '')) ?>">
            </div>
            <div>
                <label class="form-label" for="job-status">Status</label>
                <select id="job-status" class="form-select" name="job_status">
                    <option value="">Any status</option>
                    <?php foreach (($jobStatuses ?? []) as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= ($jobStatus ?? '') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="site-job-search-actions">
                <button class="btn btn-primary" type="submit">Find jobs</button>
                <?php if (!empty($jobReference) || !empty($jobStatus) || !empty($jobNotice)): ?>
                    <a class="btn btn-outline-secondary" href="/admin/jobs">Clear filters</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <?php if (is_array($scheduledSweeps ?? null)): ?>
        <details class="site-job-sweeps card">
            <summary>Scheduled maintenance</summary>
            <div class="site-job-sweeps-body">
                <p>These are the last saved scheduled jobs. They do not confirm the scheduler is running or that DNS, billing, or other services changed. Manually queued jobs are not included.</p>
                <ul>
                    <?php foreach ($scheduledSweeps as $sweep): ?>
                        <li>
                            <div class="site-job-sweep-heading">
                                <strong><?= e($sweep['label']) ?></strong>
                                <span class="badge text-bg-light border"><?= e($sweep['status']) ?></span>
                            </div>
                            <?php if ($sweep['updated'] !== null): ?><span class="site-job-sweep-time">Updated <?= e($sweep['updated']) ?></span><?php endif; ?>
                            <?php if ($sweep['note'] !== null): ?><p><?= e($sweep['note']) ?></p><?php endif; ?>
                            <?php if ($sweep['id'] !== null): ?><a href="/admin/jobs/<?= (int) $sweep['id'] ?>">Inspect sweep #<?= (int) $sweep['id'] ?></a><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </details>
    <?php endif; ?>

    <section class="site-job-results card" aria-labelledby="site-job-results-title">
        <div class="site-job-results-heading">
            <div>
                <p class="site-module-eyebrow">Recorded activity</p>
                <h2 id="site-job-results-title">Recent jobs</h2>
            </div>
            <p><?= count($jobs) ?> <?= count($jobs) === 1 ? 'record' : 'records' ?> shown</p>
        </div>
        <div class="table-responsive site-job-table-region" tabindex="0" role="region" aria-label="Jobs table">
            <table class="table align-middle mb-0" role="table">
                <thead role="rowgroup"><tr role="row"><th role="columnheader">ID</th><th role="columnheader">Type</th><th role="columnheader">Status</th><th role="columnheader">Attempts</th><th role="columnheader">Worker</th><th role="columnheader">Updated</th></tr></thead>
                <tbody role="rowgroup">
                    <?php if ($jobs === []): ?><tr role="row"><td role="cell" colspan="6" class="site-job-empty"><?= !empty($jobNotice) ? 'Correct the filter to see results.' : (!empty($jobReference) || !empty($jobStatus) ? 'No jobs match these filters.' : 'No background job records.') ?></td></tr><?php endif; ?>
                    <?php foreach ($jobs as $job): ?>
                        <tr role="row">
                            <td role="cell" data-label="Job"><a class="text-nowrap" href="/admin/jobs/<?= (int) $job['id'] ?>">Job #<?= (int) $job['id'] ?></a></td>
                            <td role="cell" data-label="Type"><?= e($job['type']) ?></td>
                            <td role="cell" data-label="Status"><span class="<?= e(status_class($job['status'])) ?>"><?= e($job['status']) ?></span></td>
                            <td role="cell" data-label="Attempts"><?= e((string) $job['attempts']) ?>/<?= e((string) $job['max_attempts']) ?></td>
                            <td role="cell" data-label="Worker"><?= e((string) $job['reserved_by']) ?: 'Unassigned' ?></td>
                            <td role="cell" data-label="Updated"><?= e((string) ($job['updated_at'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
