<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/operator-alert' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$actionPath, $alert, $attemptedAction, $attemptedReason] = $scope('actionPath', 'alert', 'attemptedAction', 'attemptedReason');
    [$before, $detailPath, $filters, $formFingerprint, $formRevision] = $scope('before', 'detailPath', 'filters', 'formFingerprint', 'formRevision');
    [$history, $historyHasMore, $navigation, $notice, $paused] = $scope('history', 'historyHasMore', 'navigation', 'notice', 'paused');
    [$returnPath, $stripeEvidence] = $scope('returnPath', 'stripeEvidence');
}
?><?php
$actionLabels=['acknowledge'=>'Acknowledge alert','resolve'=>'Resolve alert','reopen'=>'Reopen alert'];
$reasonLabels=['fixed'=>'Reported fixed','no_action'=>'No action needed','superseded'=>'Superseded','needs_review'=>'Needs another review'];
$timeLabel=static function(?string $value):string {
    $time=\App\Support\SavedTimestamp::parse($value);
    return $time===null?'Time unavailable':$time->format('M j, Y · H:i').' UTC';
};
$decisions=$alert['status']==='resolved'?['reopen']:($alert['status']==='acknowledged'?['resolve']:['acknowledge','resolve']);
?>
<div class="container py-4 site-admin operator-alerts" data-operator-alert data-retained-decision="<?= $attemptedAction!==null?'true':'false' ?>">
    <link rel="stylesheet" href="/assets/operator-alerts.css">
    <header class="operator-alert-header">
        <div>
            <p class="site-module-eyebrow">Operations · <?= e($alert['jobLabel'] ?? $alert['sourceLabel']) ?></p>
            <h1>Alert #<?= (int)$alert['id'] ?></h1>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e($returnPath) ?>">Back to alert queue</a>
    </header>
    <?php if (isset($navigation)): ?>
        <nav class="operator-alert-navigation" aria-label="Matching alerts">
            <div>
                <?php if ($navigation['position'] !== null): ?>
                    <strong><?= (int)$navigation['position'] ?> of <?= (int)$navigation['count'] ?> on this page</strong>
                    <a class="site-link" href="<?= e($returnPath) ?>#alert-<?= (int)$alert['id'] ?>">Show in queue</a>
                <?php else: ?>
                    <strong>Outside the current results</strong>
                    <a class="site-link" href="<?= e($returnPath) ?>#alert-results">Return to results</a>
                <?php endif; ?>
            </div>
            <?php if ($navigation['newer'] !== null || $navigation['older'] !== null): ?>
                <div>
                    <?php foreach (['newer'=>'Newer', 'older'=>'Older'] as $direction => $label):
                        $neighbor = $navigation[$direction];
                        if ($neighbor === null) { continue; }
                    ?>
                        <a class="btn btn-outline-secondary" href="/admin/alerts/<?= (int)$neighbor['id'] ?><?= e(\App\Services\OperatorAlertFilters::suffix($filters, $neighbor['before'])) ?>">
                            <?php if ($direction === 'newer'): ?><span aria-hidden="true">←</span><?php endif; ?>
                            <?= e($label) ?> #<?= (int)$neighbor['id'] ?>
                            <?php if ($direction === 'older'): ?><span aria-hidden="true">→</span><?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php if($notice!==''): ?><section class="alert alert-warning" role="alert"><p><?= e($notice) ?></p><?php if($paused): ?><a class="site-link" href="<?= e($detailPath) ?>" target="_blank" rel="noopener noreferrer">Open a fresh alert copy (new tab)</a><?php endif; ?></section><?php endif; ?>
    <div class="operator-alert-review">
        <div>
            <section class="operator-alert-record" aria-labelledby="alert-record-heading">
                <h2 class="h5" id="alert-record-heading">Current recorded state</h2>
                <div class="operator-alert-badges">
                    <span class="operator-alert-pill operator-alert-severity-<?= e($alert['severity']) ?>"><?= e(ucfirst($alert['severity'])) ?></span>
                    <strong class="operator-alert-pill operator-alert-state-<?= e($alert['status']) ?>"><?= e(ucfirst($alert['status'])) ?></strong>
                </div>
                <p><?= e($alert['summary']) ?></p>
                <dl class="operator-alert-facts">
                    <dt>Recorded</dt><dd><?= e($timeLabel($alert['createdAt'])) ?></dd>
                    <?php if ($alert['acknowledgedAt'] !== null): ?>
                        <dt>First acknowledged</dt><dd><?= e($timeLabel($alert['acknowledgedAt'])) ?></dd>
                    <?php endif; ?>
                    <?php if ($alert['resolutionCode'] !== null): ?>
                        <dt>Resolution decision</dt><dd><?= e($reasonLabels[$alert['resolutionCode']] ?? 'Recorded decision') ?></dd>
                    <?php endif; ?>
                </dl>
                <?php if ($alert['jobId'] !== null): ?>
                    <div class="operator-alert-related">
                        <?php if ($alert['jobAvailable']): ?>
                            <a class="site-link" href="/admin/jobs/<?= (int)$alert['jobId'] ?>">Open related job #<?= (int)$alert['jobId'] ?></a>
                        <?php else: ?>
                            <p class="text-muted mb-0">Related job #<?= (int)$alert['jobId'] ?> is no longer available.</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>
            <?php if (!empty($alert['isCollectionReview'])): ?>
                <section class="card card-body mb-4" aria-labelledby="collection-review-heading">
                    <h2 class="h5" id="collection-review-heading">Match the invoice</h2>
                    <p>Open the collection events and look in Event details for <strong>Operator alert ID #<?= (int) $alert['id'] ?></strong>.
                        Check that invoice against the payment records before requesting another payment or suspending service.</p>
                    <p>Resolving this alert records your review. It does not change the balance or service access.</p>
                    <a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/audit?q=billing.collection_review&amp;entity=invoice#audit-results">Review collection events</a>
                </section>
            <?php endif; ?>
            <?php if (($alert['isStripeReconciliation'] ?? false) === true): ?>
                <section class="card card-body mb-4" aria-labelledby="stripe-evidence-heading">
                    <h2 class="h5" id="stripe-evidence-heading">Saved Stripe reconciliation evidence</h2>
                    <?php if (!isset($stripeEvidence)): ?>
                        <p class="mb-0">No single matching payment audit record could be verified here. Check the audit log before recording a decision.</p>
                    <?php else: ?>
                        <dl class="operator-alert-facts">
                            <dt>Invoice</dt><dd>#<?= (int) $stripeEvidence['invoiceId'] ?></dd>
                            <dt>Audit record</dt><dd>#<?= (int) $stripeEvidence['auditId'] ?> · <?= e($timeLabel($stripeEvidence['recordedAt'])) ?></dd>
                            <dt>Original Checkout session</dt><dd class="text-break"><code><?= e($stripeEvidence['settled']) ?></code></dd>
                            <dt>Additional Checkout session</dt><dd class="text-break"><code><?= e($stripeEvidence['additional']) ?></code></dd>
                            <dt>Recorded additional amount</dt><dd><?= e((string) $stripeEvidence['amountMinor']) ?> <?= e($stripeEvidence['currency']) ?> minor units</dd>
                        </dl>
                        <p class="mb-0">This is a saved record, not a live Stripe check. It does not confirm a refund or authorize moving money.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
        <?php if($paused): ?>
            <section class="card card-body mb-4" aria-labelledby="retained-alert-decision">
                <h2 class="h5" id="retained-alert-decision">Your selected decision</h2>
                <dl class="operator-alert-facts">
                    <dt>Action</dt><dd><?= e($actionLabels[$attemptedAction] ?? 'Not retained') ?></dd>
                    <?php if ($attemptedReason !== null): ?>
                        <dt>Reason</dt><dd><?= e($reasonLabels[$attemptedReason] ?? 'Not retained') ?></dd>
                    <?php endif; ?>
                </dl>
                <p class="mb-0">This decision is not confirmed saved. Recording another decision is paused in this copy.</p>
            </section>
        <?php else: ?>
            <section class="operator-alert-decisions mb-4" aria-labelledby="alert-decision-heading">
                <h2 class="h5" id="alert-decision-heading">Next decision</h2>
                <?php foreach ($decisions as $decision):
                    $secondary = $alert['status'] === 'open' && $decision === 'resolve';
                ?>
                    <?php if ($secondary): ?>
                        <details class="operator-alert-help"<?= $attemptedAction === 'resolve' ? ' open' : '' ?>>
                            <summary>Resolve this alert instead</summary>
                    <?php endif; ?>
                    <form method="post" action="<?= e($actionPath) ?>" class="card card-body d-grid gap-3 mb-3" data-alert-decision>
                        <?= csrf_input() ?>
                        <input type="hidden" name="action" value="<?= e($decision) ?>">
                        <input type="hidden" name="expected_revision" value="<?= (int)$formRevision ?>">
                        <input type="hidden" name="fingerprint" value="<?= e($formFingerprint) ?>">
                        <?php foreach($filters as $filter=>$value): ?><input type="hidden" name="<?= e($filter) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
                        <?php if($before!==null): ?><input type="hidden" name="before" value="<?= (int)$before ?>"><?php endif; ?>
                        <?php if($decision==='acknowledge'): ?>
                            <p class="mb-0">Mark this alert as reviewed. The related job and service remain unchanged.</p>
                        <?php elseif($decision==='resolve'): ?>
                            <div>
                                <label class="form-label fw-semibold" for="alert-resolution">Resolution decision</label>
                                <select id="alert-resolution" class="form-select" name="reason" required>
                                    <option value="">Choose a reason</option>
                                    <?php foreach (['fixed','no_action','superseded'] as $value): ?>
                                        <option value="<?= e($value) ?>"<?= $attemptedReason === $value ? ' selected' : '' ?>><?= e($reasonLabels[$value]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <label class="operator-alert-confirm"><input type="checkbox" name="confirm" value="1" required><span>I have reviewed this record and want to resolve the alert. This does not confirm service health or a provider outcome.</span></label>
                        <?php else: ?>
                            <input type="hidden" name="reason" value="needs_review">
                            <p class="mb-0">Return this alert to the unresolved queue while preserving its prior decisions.</p>
                            <label class="operator-alert-confirm"><input type="checkbox" name="confirm" value="1" required><span>This alert needs another review.</span></label>
                        <?php endif; ?>
                        <div><button class="btn <?= $secondary?'btn-outline-primary':'btn-primary' ?>" type="submit"><?= e($actionLabels[$decision]) ?></button></div>
                    </form>
                    <?php if($secondary): ?></details><?php endif; ?>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </div>
    <section class="operator-alert-receipts" aria-labelledby="alert-history-heading">
        <h2 class="h5" id="alert-history-heading">Decision history</h2>
        <?php if ($history === []): ?>
            <p class="text-muted">No decisions recorded here yet. Earlier acknowledgements stay with the original alert.</p>
        <?php else: ?>
            <ol class="operator-alert-history list-unstyled">
                <?php foreach ($history as $entry): ?>
                    <li>
                        <div>
                            <strong><?= e(match ($entry['action']) {'acknowledge'=>'Acknowledged', 'resolve'=>'Resolved', default=>'Reopened'}) ?></strong>
                            <?php if ($entry['reason'] !== null): ?> · <?= e($reasonLabels[$entry['reason']] ?? 'Recorded decision') ?><?php endif; ?>
                        </div>
                        <div class="small text-muted"><?= e($timeLabel($entry['at'])) ?> · <?= $entry['actorId'] === null ? 'Former operator' : 'Operator #'.(int)$entry['actorId'] ?></div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
        <?php if ($historyHasMore): ?><p class="small text-muted">Showing the latest 25 decisions. Earlier decisions remain recorded.</p><?php endif; ?>
    </section>
    <details class="operator-alert-help">
        <summary>What these decisions change</summary>
        <p>Acknowledging records that an operator reviewed this alert. Resolving and reopening update this record and its decision history.</p>
        <p class="mb-0">These controls do not retry jobs, repair services, change provider state or activate error collection.</p>
    </details>
    <script src="/assets/operator-alerts.js" defer></script>
</div>
