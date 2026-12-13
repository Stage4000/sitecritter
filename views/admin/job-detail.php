<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/job-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$attempt, $id, $job, $key, $label] = $scope('attempt', 'id', 'job', 'key', 'label');
    [$registrarIntent, $restoreWithdrawal, $step, $stepStatus] = $scope('registrarIntent', 'restoreWithdrawal', 'step', 'stepStatus');
}
?><div class="container py-4 site-admin">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Job #<?= e((string) $job['id']) ?></h1>
            <p class="text-muted mb-0"><?= e($job['type']) ?></p>
        </div>
        <a class="btn btn-outline-secondary" href="/admin/jobs">Back to jobs</a>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Status</div><div class="<?= e(status_class($job['status'])) ?> mt-2"><?= e($job['status']) ?></div></div></div></div>
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Attempts</div><div class="h4 mt-2 mb-0"><?= e((string) $job['attempts']) ?>/<?= e((string) $job['max_attempts']) ?></div></div></div></div>
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Worker</div><div class="h6 mt-2 mb-0"><?= e((string) $job['reserved_by']) ?: 'Unassigned' ?></div></div></div></div>
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Updated</div><div class="h6 mt-2 mb-0"><?= e((string) $job['updated_at']) ?></div></div></div></div>
    </div>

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

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Saved job references</h2>
                    <p class="small text-muted">These numbers are saved with the job. They don’t confirm a current service binding or an operation outcome. Private job inputs are withheld.</p>
                    <?php if (empty($job['saved_references'])): ?>
                        <p class="mb-0">No supported references were saved.</p>
                    <?php else: ?>
                        <dl class="mb-0">
                            <?php foreach ($job['saved_references'] as $label => $id): ?>
                                <dt><?= e($label) ?></dt><dd>#<?= (int) $id ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-1">Attempt log</h2>
                    <p class="small text-muted">Up to 50 latest attempts. Private error details are withheld.</p>
                    <div class="vstack gap-3">
                        <?php foreach ($job['attempts_log'] as $attempt): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold">Attempt <?= e((string) $attempt['attempt_number']) ?></div>
                                        <div class="small text-muted"><?= e((string) $attempt['worker_name']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($attempt['status'])) ?>"><?= e($attempt['status']) ?></span>
                                </div>
                                <div class="small text-muted mb-2">Started <?= e((string) $attempt['started_at']) ?><?php if ($attempt['finished_at']): ?>, finished <?= e((string) $attempt['finished_at']) ?><?php endif; ?></div>
                                <?php if (!empty($attempt['diagnostic'])): ?>
                                    <div class="small text-danger"><?= e($attempt['diagnostic']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-2" id="provisioning-step-timeline">Provisioning step timeline</h2>
                    <p class="small text-muted">Saved setup steps are not confirmation that the service is live.</p>
                    <div class="vstack gap-3">
                        <?php if (empty($job['provisioning_steps'])): ?>
                            <p class="text-muted mb-0">No saved provisioning steps match this job and its service.</p>
                        <?php endif; ?>
                        <?php foreach (($job['provisioning_steps'] ?? []) as $step): ?>
                            <?php $stepStatus = $step['status']; ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($step['label']) ?></div>
                                        <?php if ($stepStatus === 'Failed'): ?>
                                            <p class="small text-muted mb-1"><?= e($step['next_check']) ?></p>
                                        <?php endif; ?>
                                    </div>
                                    <span class="<?= e(status_class(strtolower($stepStatus))) ?>"><?= e($stepStatus) ?></span>
                                </div>
                                <div class="small text-muted">
                                    Started <?= e((string) $step['started_at']) ?>
                                    <?php if (!empty($step['completed_at'])): ?>
                                        / completed <?= e((string) $step['completed_at']) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
