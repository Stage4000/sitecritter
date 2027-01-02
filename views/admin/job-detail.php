<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/job-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$attempt, $id, $job, $key, $label] = $scope('attempt', 'id', 'job', 'key', 'label');
    [$registrarIntent, $restoreWithdrawal, $step, $stepStatus] = $scope('registrarIntent', 'restoreWithdrawal', 'step', 'stepStatus');
}

$id = (int) $job['id'];
$task = \App\Services\JobPresentation::label($job['type']);
$attempts = $job['attempts_log'] ?? [];
$steps = $job['provisioning_steps'] ?? [];
$failedSteps = count(array_keys(array_column($steps, 'status'), 'Failed', true));
$failedAttempts = count(array_intersect(array_column($attempts, 'status'), ['failed', 'requeued']));
?><div class="container site-admin site-job-detail" data-job-record="<?= $id ?>">
    <link rel="stylesheet" href="/assets/job-directory.css?v=inspection-20261214">
    <script src="/assets/job-directory.js" defer></script>
    <header class="job-record-heading">
        <div>
            <div class="job-record-title">
                <h1 id="job-heading" tabindex="-1">Job #<?= $id ?></h1>
                <span class="<?= e(status_class($job['status'])) ?>"><?= e(ucfirst($job['status'])) ?></span>
            </div>
            <p><?php if ($task !== null): ?><?= e($task) ?> · <?php endif; ?><?= e($job['type']) ?></p>
        </div>
        <a class="btn btn-outline-secondary" href="/admin/jobs#job-<?= $id ?>" data-job-back>Back to jobs</a>
    </header>

    <?php if ($job['status'] === 'failed' && empty($registrarIntent)):
        $target = \App\Services\JobPresentation::failureTarget((int) $job['attempts'], $attempts[0] ?? null, $steps[0] ?? null);
    ?>
        <section class="job-next-check" aria-labelledby="job-check-title">
            <?php if ($target === 'step'): ?>
                <div>
                    <p class="site-module-eyebrow">Latest saved step failed</p>
                    <h2 id="job-check-title"><?= e($steps[0]['label']) ?></h2>
                    <p><?= e($steps[0]['next_check']) ?></p>
                </div>
                <a class="btn btn-outline-secondary" href="#job-step-1">See failed step</a>
            <?php elseif ($target === 'attempt'): ?>
                <div>
                    <h2 id="job-check-title">Attempt <?= e((string) $attempts[0]['attempt_number']) ?> failed</h2>
                    <p><?= e($attempts[0]['diagnostic'] ?? 'No further details were recorded for this attempt.') ?></p>
                </div>
                <a class="btn btn-outline-secondary" href="#job-attempt-1">See failed attempt</a>
            <?php else: ?>
                <div>
                    <h2 id="job-check-title">Check the recorded history</h2>
                    <p>The job failed. Compare its saved history with recent alerts before taking action.</p>
                </div>
                <a class="btn btn-outline-secondary" href="/admin#admin-operator-alerts">Review recent alerts</a>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <dl class="job-record-facts">
        <div>
            <dt>Attempts</dt>
            <dd><?= e((string) $job['attempts']) ?> of <?= e((string) $job['max_attempts']) ?></dd>
        </div>
        <div>
            <dt>Worker</dt>
            <dd><?= e((string) $job['reserved_by']) ?: 'Unassigned' ?></dd>
        </div>
        <div>
            <dt>Updated</dt>
            <dd><?= e((string) $job['updated_at']) ?: 'Not recorded' ?></dd>
        </div>
    </dl>
    <nav aria-label="Job record" class="job-record-nav">
        <a href="#job-attempt-log">Attempts (<?= count($attempts) ?>)</a>
        <a href="#provisioning-step-timeline">Setup steps (<?= count($steps) ?>)</a>
        <a href="#job-references">Saved references</a>
    </nav>

    <?php if (isset($job['lifecycle_review'])): ?>
        <section class="card job-history-panel" aria-labelledby="lifecycle-review-heading">
            <h2 id="lifecycle-review-heading">Lifecycle recovery</h2>
            <?php if (!is_array($job['lifecycle_review'])): ?>
                <p>Unable to confirm the service and attempt. Keep this job isolated for operator review.</p>
            <?php else: ?>
                <p>Service #<?= (int) $job['lifecycle_review']['service_id'] ?> · <?= e($job['lifecycle_review']['service_status']) ?>
                    · Attempt #<?= (int) $job['lifecycle_review']['attempt_id'] ?>
                    · <?= (int) $job['lifecycle_review']['remaining'] ?> retries remaining</p>
                <?php if ($job['lifecycle_review']['held']): ?>
                    <p>Held for reconciliation. The external result is unknown. Check the provider or runtime records.</p>
                <?php else: ?>
                    <p>A running attempt may still be active. Verify the worker has stopped and check for external changes.</p>
                <?php endif; ?>
                <?php if (!$job['lifecycle_review']['current'] || !$job['lifecycle_review']['remaining']): ?>
                    <p>This request conflicts with current service intent or has no attempts left. Do not retry it.</p>
                <?php else: ?>
                    <p>The current request matches. An operator can review it with <code>recover-lifecycle-job.php --review</code>.
                        Keep it on hold until a safe retry is confirmed.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!empty($restoreWithdrawal)): ?>
        <section class="card mb-4" aria-labelledby="withdraw-restore-heading">
            <div class="card-body">
                <h2 class="h5" id="withdraw-restore-heading">Withdraw unstarted restore</h2>
                <p>Restore #<?= (int) $restoreWithdrawal['restoreId'] ?> from backup #<?= (int) $restoreWithdrawal['backupId'] ?>
                    has not started for <a href="/admin/services/<?= (int) $restoreWithdrawal['serviceId'] ?>">service #<?= (int) $restoreWithdrawal['serviceId'] ?></a>.
                    Withdrawing it keeps the backup and the current website unchanged.</p>
                <form method="post" action="/admin/jobs/<?= (int) $job['id'] ?>/withdraw-backup-restore">
                    <?= csrf_input() ?>
                    <input type="hidden" name="receipt" value="<?= e($restoreWithdrawal['receipt']) ?>">
                    <div class="form-check mb-3">
                        <input class="form-check-input" id="confirm-restore-withdrawal" name="confirm" type="checkbox" value="withdraw" required>
                        <label class="form-check-label" for="confirm-restore-withdrawal">Withdraw this exact queued request.</label>
                    </div>
                    <button class="btn btn-outline-danger" type="submit">Withdraw restore</button>
                </form>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($registrarIntent)): ?>
        <section class="card mb-4" aria-labelledby="registrar-intent-heading">
            <div class="card-body">
                <h2 id="registrar-intent-heading" class="h5">Registrar intent</h2>
                <p>Paid registrar dispatch is disabled. This record does not confirm a registration, renewal, payment, or provider outcome.</p>
                <?php if ($registrarIntent['availability'] === 'available'): ?>
                    <dl>
                        <?php foreach (['operation_id' => 'Operation', 'job_id' => 'Job', 'service_id' => 'Service', 'customer_id' => 'Customer', 'domain_name' => 'Domain', 'revision' => 'Revision', 'state' => 'Intent state'] as $key => $label): ?>
                            <dt><?= e($label) ?></dt><dd><?= e((string) $registrarIntent[$key]) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                    <?php if ($registrarIntent['state'] === 'uncertain'): ?>
                        <p>Reconciliation is required before any further action. Do not retry a paid operation based on this job status.</p>
                    <?php elseif ($registrarIntent['state'] === 'cancelled'): ?>
                        <p>This local intent is cancelled; cancellation does not establish a refund or a provider outcome.</p>
                    <?php else: ?>
                        <p>This intent is held for review. No paid dispatch is enabled by this page.</p>
                    <?php endif; ?>
                    <?php if (in_array($registrarIntent['state'], ['held', 'uncertain'], true)): ?>
                        <form method="post" action="/admin/jobs/<?= e((string) $job['id']) ?>/registrar-review" class="border-top pt-3">
                            <?= csrf_input() ?>
                            <input type="hidden" name="operation_id" value="<?= e((string) $registrarIntent['operation_id']) ?>">
                            <input type="hidden" name="revision" value="<?= e((string) $registrarIntent['revision']) ?>">
                            <h3 class="h6">Record a local review</h3>
                            <div class="mb-3">
                                <label class="form-label" for="registrar-review-action">Review action</label>
                                <select id="registrar-review-action" name="action" class="form-select" required aria-describedby="registrar-review-action-help">
                                    <option value="" selected disabled>Choose an action</option>
                                    <option value="quarantine">Quarantine for reconciliation</option>
                                    <?php if ($registrarIntent['state'] === 'held'): ?>
                                        <option value="cancel-unexecuted">Cancel unexecuted local intent</option>
                                    <?php endif; ?>
                                </select>
                                <div class="form-text" id="registrar-review-action-help">
                                    Quarantine retains the domain hold. A permitted cancellation releases the local hold and blocks replay of this intent.
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="registrar-review-evidence">Evidence SHA-256 reference</label>
                                <input id="registrar-review-evidence" name="evidence_sha256" class="form-control font-monospace" required
                                    minlength="64" maxlength="64" pattern="[0-9a-f]{64}" autocomplete="off" spellcheck="false" aria-describedby="registrar-review-evidence-help">
                                <div class="form-text" id="registrar-review-evidence-help">Enter the 64 lowercase hex characters from the SHA-256 digest. Keep the evidence itself in your incident records.</div>
                            </div>
                            <button class="btn btn-outline-primary" type="submit">Record review</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <p>Registrar intent details are unavailable or unverified (<?= e((string) $registrarIntent['availability']) ?>). Reconciliation is required; absence of a verified record does not establish a provider outcome.</p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="job-history">
        <section class="card job-history-panel" aria-labelledby="job-attempt-log">
            <h2 id="job-attempt-log" tabindex="-1">Attempt log</h2>
            <p class="job-context">Up to 50 latest attempts. Private error details are withheld.</p>
            <?php if ($attempts === []): ?>
                <p>No attempts have been recorded.</p>
            <?php else: ?>
                <?php if ($failedAttempts > 0 && $failedAttempts < count($attempts)): ?>
                    <label class="job-history-filter form-check-label">
                        <input class="form-check-input" type="checkbox" aria-controls="job-attempts">
                        Only failures and requeues (<?= $failedAttempts ?>)
                    </label>
                <?php endif; ?>
                <ol class="job-history-list" id="job-attempts">
                    <?php foreach ($attempts as $position => $attempt):
                        $elapsed = \App\Services\JobPresentation::elapsed($attempt['started_at'], $attempt['finished_at'] ?? null);
                    ?>
                        <li id="job-attempt-<?= $position + 1 ?>" tabindex="-1"<?php if (in_array($attempt['status'], ['failed', 'requeued'], true)): ?> data-issue<?php endif; ?>>
                            <div class="job-history-title">
                                <h3>Attempt <?= e((string) $attempt['attempt_number']) ?></h3>
                                <span class="<?= e(status_class($attempt['status'])) ?>"><?= e(ucfirst($attempt['status'])) ?></span>
                            </div>
                            <p>
                                <?= e((string) $attempt['worker_name']) ?: 'Unassigned' ?>
                                <?php if ($elapsed !== null): ?> · Duration <?= e($elapsed) ?><?php endif; ?>
                            </p>
                            <?php if (!empty($attempt['diagnostic'])): ?>
                                <p class="job-note"><?= e($attempt['diagnostic']) ?></p>
                            <?php endif; ?>
                            <p class="job-time">
                                <?= !empty($attempt['started_at']) ? 'Started ' . e((string) $attempt['started_at']) : 'Start time unavailable' ?>
                                <?php if (!empty($attempt['finished_at'])): ?>
                                    <span>Finished <?= e((string) $attempt['finished_at']) ?></span>
                                <?php endif; ?>
                            </p>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>

        <section class="card job-history-panel" aria-labelledby="provisioning-step-timeline">
            <h2 id="provisioning-step-timeline" tabindex="-1">Provisioning step timeline</h2>
            <p class="job-context">Up to 50 recent steps. Saved setup steps are not confirmation that the service is live.</p>
            <?php if ($steps === []): ?>
                <p>No saved provisioning steps match this job and its service.</p>
            <?php else: ?>
                <?php if ($failedSteps > 0 && $failedSteps < count($steps)): ?>
                    <label class="job-history-filter form-check-label">
                        <input class="form-check-input" type="checkbox" aria-controls="job-steps">
                        Only failed steps (<?= $failedSteps ?>)
                    </label>
                <?php endif; ?>
                <ol class="job-history-list" id="job-steps">
                    <?php foreach ($steps as $position => $step):
                        $stepStatus = $step['status'];
                        $elapsed = \App\Services\JobPresentation::elapsed($step['started_at'], $step['completed_at'] ?? null);
                    ?>
                        <li id="job-step-<?= $position + 1 ?>" tabindex="-1"<?php if ($stepStatus === 'Failed'): ?> data-issue<?php endif; ?>>
                            <div class="job-history-title">
                                <h3><?= e($step['label']) ?></h3>
                                <span class="<?= e(status_class(strtolower($stepStatus))) ?>"><?= e($stepStatus) ?></span>
                            </div>
                            <?php if ($stepStatus === 'Failed'): ?>
                                <p class="job-note"><?= e($step['next_check']) ?></p>
                            <?php endif; ?>
                            <?php if ($elapsed !== null): ?><p>Duration <?= e($elapsed) ?></p><?php endif; ?>
                            <p class="job-time">
                                <?= !empty($step['started_at']) ? 'Started ' . e((string) $step['started_at']) : 'Start time unavailable' ?>
                                <?php if (!empty($step['completed_at'])): ?>
                                    <span>Finished <?= e((string) $step['completed_at']) ?></span>
                                <?php endif; ?>
                            </p>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    </div>

    <section class="card job-history-panel job-references" aria-labelledby="job-references">
        <h2 id="job-references" tabindex="-1">Saved job references</h2>
        <p class="job-context">These numbers are saved with the job. They don’t confirm a current service binding or an operation outcome. Private job inputs are withheld.</p>
        <?php if (empty($job['saved_references'])): ?>
            <p>No supported references were saved.</p>
        <?php else: ?>
            <dl class="job-record-facts">
                <?php foreach ($job['saved_references'] as $label => $id): ?>
                    <div><dt><?= e($label) ?></dt><dd>#<?= (int) $id ?></dd></div>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </section>
    <a href="#job-heading" class="job-back-top">Back to job summary</a>
</div>
