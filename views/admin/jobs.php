<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/jobs' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$job, $jobNotice, $jobReference, $jobStatus, $jobStatuses] = $scope('job', 'jobNotice', 'jobReference', 'jobStatus', 'jobStatuses');
    [$jobs, $label, $scheduledSweeps, $sweep, $value] = $scope('jobs', 'label', 'scheduledSweeps', 'sweep', 'value');
}

$filterSet = !empty($jobReference) || !empty($jobStatus);
$jobCount = count($jobs);
$failedCount = count(array_keys(array_column($jobs, 'status'), 'failed', true));
?><div class="container site-admin site-job-directory"
       data-job-queue="<?= e(($jobStatus ?? '') ?: 'all') ?>"
       data-job-reference="<?= e((string) ($jobReference ?? '')) ?>">
    <link rel="stylesheet" href="/assets/job-directory.css?v=maintenance-review-1">
    <script src="/assets/job-directory.js" defer></script>
    <section class="site-job-search card" aria-labelledby="job-queue-heading">
        <header class="site-job-hero">
            <div>
                <p class="site-module-eyebrow">Operations</p>
                <h1 id="job-queue-heading">Jobs</h1>
            </div>
            <a class="btn btn-outline-secondary" href="/admin/registrar-holds">Registrar holds</a>
            <img src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" width="192" height="160" class="site-job-guide" alt="">
        </header>
        <?php if (!empty($jobNotice)): ?><p class="alert alert-warning" role="alert"><?= e($jobNotice) ?></p><?php endif; ?>
        <form method="get" action="/admin/jobs" class="site-job-search-form" aria-label="Find background jobs">
            <div>
                <label class="form-label" for="job-reference">Job number</label>
                <input id="job-reference" class="form-control" name="job" maxlength="24" placeholder="e.g. 125" inputmode="numeric" value="<?= e((string) ($jobReference ?? '')) ?>">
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
                <?php if ($filterSet || !empty($jobNotice)): ?>
                    <a class="btn btn-outline-secondary" href="/admin/jobs">Clear filters</a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <?php if (is_array($scheduledSweeps ?? null)):
        $reviewCount = count(array_keys(array_column($scheduledSweeps, 'review'), true, true));
        $missingLabels = [];
        $recordedSweeps = [];
        foreach ($scheduledSweeps as $sweep) {
            if ($sweep['status'] === 'Not recorded') {
                $missingLabels[] = $sweep['label'];
            } else {
                $recordedSweeps[] = $sweep;
            }
        }
    ?>
        <div class="site-job-maintenance card">
            <p id="job-maintenance-summary">
                <?php if ($reviewCount > 0): ?><strong><?= $reviewCount ?> to review</strong><?php endif; ?>
                <span><?= count($recordedSweeps) ?> of <?= count($scheduledSweeps) ?> tasks with a queue record</span>
            </p>
            <details class="site-job-sweeps">
                <summary aria-describedby="job-maintenance-summary">Scheduled maintenance</summary>
                <div class="site-job-sweeps-body">
                    <?php if ($recordedSweeps !== []): ?>
                        <ul>
                            <?php foreach ($recordedSweeps as $sweep): ?>
                                <li<?= !empty($sweep['review']) ? ' class="needs-review"' : '' ?>>
                                    <div class="site-job-sweep-heading">
                                        <strong><?= e($sweep['label']) ?></strong>
                                        <span class="<?= e(status_class(strtolower($sweep['status']))) ?>"><?= e($sweep['status']) ?></span>
                                    </div>
                                    <?php if ($sweep['updated'] !== null): ?><span class="site-job-sweep-time">Updated <?= e($sweep['updated']) ?></span><?php endif; ?>
                                    <?php if ($sweep['note'] !== null): ?><p><?= e($sweep['note']) ?></p><?php endif; ?>
                                    <?php if ($sweep['id'] !== null): ?><a href="/admin/jobs/<?= (int) $sweep['id'] ?>">Inspect sweep #<?= (int) $sweep['id'] ?></a><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($missingLabels !== []): ?>
                        <div class="site-job-missing-sweeps">
                            <h2>Not recorded</h2>
                            <p><?= e(implode(' · ', $missingLabels)) ?></p>
                            <p>The last 50 jobs for each of these tasks contain no scheduled entry.</p>
                        </div>
                    <?php endif; ?>
                    <p>These are the last saved scheduled jobs. They do not confirm the scheduler is running or that DNS, billing, or other services changed. Manually queued jobs are not included.</p>
                </div>
            </details>
        </div>
    <?php elseif (!$filterSet && empty($jobNotice)): ?>
        <section class="site-job-maintenance card" aria-labelledby="job-maintenance-unavailable">
            <h2 id="job-maintenance-unavailable">Scheduled maintenance unavailable</h2>
            <p>We couldn’t read the scheduled jobs. You can still search jobs or <a href="/admin/jobs">check again</a>.</p>
        </section>
    <?php endif; ?>

    <section class="site-job-results card" aria-labelledby="site-job-results-title">
        <div class="site-job-results-heading">
            <div>
                <h2 id="site-job-results-title" tabindex="-1"><?= $filterSet ? 'Search results' : 'Recent jobs' ?></h2>
                <p data-job-count role="status">
                    <?= $jobCount === 50 ? 'Latest 50 records' : $jobCount . ($jobCount === 1 ? ' record' : ' records') ?>
                    <?php if ($failedCount > 0 && !$filterSet): ?> · <?= $failedCount ?> failed<?php endif; ?>
                </p>
            </div>
            <?php if ($failedCount > 0 && empty($jobStatus) && empty($jobReference)): ?>
                <a class="site-job-failures" href="/admin/jobs?job_status=failed">Failed jobs</a>
            <?php endif; ?>
            <div class="site-job-type-filter" hidden>
                <label for="job-type">Filter these jobs by task</label>
                <select id="job-type" class="form-select" aria-controls="job-results">
                    <option value="">All tasks</option>
                </select>
            </div>
        </div>
        <p class="site-job-return" hidden>
            That job is no longer in these results.
            <a href="/admin/jobs" data-job-lookup>Find it by number</a>
        </p>
        <div class="table-responsive site-job-table-region" tabindex="0" role="region" aria-label="Jobs table">
            <table class="table align-middle mb-0" role="table">
                <thead role="rowgroup">
                    <tr role="row">
                        <?php foreach (['Job number', 'Task', 'Status', 'Attempts', 'Worker', 'Updated'] as $label): ?>
                            <th role="columnheader" scope="col"><?= e($label) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody id="job-results" role="rowgroup">
                    <?php if ($jobs === []): ?>
                        <tr role="row">
                            <td role="cell" colspan="6" class="site-job-empty">
                                <?php if (!empty($jobNotice)): ?>
                                    Correct the filter to see results.
                                <?php elseif ($filterSet): ?>
                                    No jobs match these filters.
                                    <?php if (!empty($jobReference) && !empty($jobStatus)): ?>
                                        <a href="/admin/jobs?job=<?= (int) $jobReference ?>">Find #<?= (int) $jobReference ?> in any status</a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    No background job records.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                    <?php foreach ($jobs as $job):
                        $task = \App\Services\JobPresentation::label($job['type']);
                        $id = (int) $job['id'];
                    ?>
                        <tr role="row" data-job-row="<?= $id ?>" data-task="<?= e($job['type']) ?>">
                            <td role="cell" data-label="Job"><a id="job-<?= $id ?>" href="/admin/jobs/<?= $id ?>">Job #<?= $id ?></a></td>
                            <td role="cell" data-label="Task">
                                <strong><?= e($task ?? $job['type']) ?></strong>
                                <?php if ($task !== null): ?><small><?= e($job['type']) ?></small><?php endif; ?>
                            </td>
                            <td role="cell" data-label="Status"><span class="<?= e(status_class($job['status'])) ?>"><?= e(ucfirst($job['status'])) ?></span></td>
                            <td role="cell" data-label="Attempts">
                                <?= e((string) $job['attempts']) ?> / <?= e((string) $job['max_attempts']) ?>
                                <?php if (\App\Services\JobPresentation::atAttemptLimit($job['status'], (int) $job['attempts'], (int) $job['max_attempts'])): ?>
                                    <small class="site-job-limit">Attempt limit reached</small>
                                <?php endif; ?>
                            </td>
                            <td role="cell" data-label="Worker"><?= e((string) $job['reserved_by']) ?: 'Unassigned' ?></td>
                            <td role="cell" data-label="Updated"><?= e((string) ($job['updated_at'] ?? '')) ?: 'Not recorded' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="site-job-footnote">Job records reflect saved work. They do not confirm that a website or provider is live.</p>
    </section>
</div>
