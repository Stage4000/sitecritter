<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/operator-alert' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$actionLabels, $actionPath, $alert, $attemptedAction, $attemptedReason] = $scope('actionLabels', 'actionPath', 'alert', 'attemptedAction', 'attemptedReason');
    [$before, $decision, $decisions, $detailPath, $entry] = $scope('before', 'decision', 'decisions', 'detailPath', 'entry');
    [$filter, $filters, $formFingerprint, $formRevision, $history] = $scope('filter', 'filters', 'formFingerprint', 'formRevision', 'history');
    [$historyHasMore, $notice, $paused, $reasonLabels, $returnPath] = $scope('historyHasMore', 'notice', 'paused', 'reasonLabels', 'returnPath');
    [$secondary, $stripeEvidence, $time, $timeLabel, $value] = $scope('secondary', 'stripeEvidence', 'time', 'timeLabel', 'value');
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
    <header class="site-module-header"><div><p class="site-module-eyebrow">Operations · <?= e($alert['sourceLabel']) ?></p><h1>Alert #<?= (int)$alert['id'] ?></h1><p class="site-module-description">Review the saved record, then deliberately record the next decision.</p></div><a class="btn btn-outline-secondary" href="<?= e($returnPath) ?>">Back to alert queue</a></header>
    <?php if($notice!==''): ?><section class="alert alert-warning" role="alert"><p><?= e($notice) ?></p><?php if($paused): ?><a class="site-link" href="<?= e($detailPath) ?>" target="_blank" rel="noopener noreferrer">Open a fresh alert copy (new tab)</a><?php endif; ?></section><?php endif; ?>
    <section class="card card-body mb-4" aria-labelledby="alert-record-heading">
        <div class="operator-alert-row-heading"><h2 class="h5 mb-0" id="alert-record-heading">Current recorded state</h2><div class="operator-alert-badges"><span class="operator-alert-pill operator-alert-severity-<?= e($alert['severity']) ?>"><?= e(ucfirst($alert['severity'])) ?></span><strong class="operator-alert-pill"><?= e(ucfirst($alert['status'])) ?></strong></div></div>
        <p><?= e($alert['summary']) ?></p>
        <dl class="operator-alert-facts"><dt>Recorded</dt><dd><?= e($timeLabel($alert['createdAt'])) ?></dd><?php if($alert['acknowledgedAt']!==null): ?><dt>First acknowledged</dt><dd><?= e($timeLabel($alert['acknowledgedAt'])) ?></dd><?php endif; ?><?php if($alert['resolutionCode']!==null): ?><dt>Resolution decision</dt><dd><?= e($reasonLabels[$alert['resolutionCode']]??'Recorded decision') ?></dd><?php endif; ?></dl>
        <?php if($alert['jobId']!==null): ?><div class="operator-alert-related"><?php if($alert['jobAvailable']): ?><a class="site-link" href="/admin/jobs/<?= (int)$alert['jobId'] ?>">Open related job #<?= (int)$alert['jobId'] ?></a><?php else: ?><p class="text-muted mb-0">Related job #<?= (int)$alert['jobId'] ?> is no longer available.</p><?php endif; ?></div><?php endif; ?>
    </section>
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
    <?php if($paused): ?>
        <section class="card card-body mb-4" aria-labelledby="retained-alert-decision"><h2 class="h5" id="retained-alert-decision">Your selected decision</h2><dl class="operator-alert-facts"><dt>Action</dt><dd><?= e($actionLabels[$attemptedAction]??'Not retained') ?></dd><?php if($attemptedReason!==null): ?><dt>Reason</dt><dd><?= e($reasonLabels[$attemptedReason]??'Not retained') ?></dd><?php endif; ?></dl><p class="mb-0">This decision is not confirmed saved. Recording another decision is paused in this copy.</p></section>
    <?php else: ?>
        <section class="operator-alert-decisions mb-4" aria-labelledby="alert-decision-heading">
            <h2 class="h5" id="alert-decision-heading">Next decision</h2>
            <?php foreach($decisions as $decision): $secondary=$alert['status']==='open'&&$decision==='resolve'; ?>
                <?php if($secondary): ?><details class="operator-alert-help"<?= $attemptedAction==='resolve'?' open':'' ?>><summary>Resolve this alert instead</summary><?php endif; ?>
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
                        <div><label class="form-label fw-semibold" for="alert-resolution">Resolution decision</label><select id="alert-resolution" class="form-select" name="reason" required><option value="">Choose a reason</option><?php foreach(['fixed','no_action','superseded'] as $value): ?><option value="<?= e($value) ?>"<?= $attemptedReason===$value?' selected':'' ?>><?= e($reasonLabels[$value]) ?></option><?php endforeach; ?></select></div>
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
    <section aria-labelledby="alert-history-heading"><h2 class="h5" id="alert-history-heading">Decision history</h2>
        <?php if($history===[]): ?><div class="site-empty-state"><p class="mb-0">No decisions have been recorded in this workspace yet. The original alert and any prior acknowledgement remain preserved.</p></div>
        <?php else: ?><ol class="operator-alert-history list-unstyled"><?php foreach($history as $entry): ?><li class="card card-body"><p class="mb-1"><strong><?= e(match($entry['action']){'acknowledge'=>'Acknowledged','resolve'=>'Resolved',default=>'Reopened'}) ?></strong><?php if($entry['reason']!==null): ?> · <?= e($reasonLabels[$entry['reason']]??'Recorded decision') ?><?php endif; ?></p><p class="small text-muted mb-0"><?= e($timeLabel($entry['at'])) ?> · <?= $entry['actorId']===null?'Former operator':'Operator #'.(int)$entry['actorId'] ?></p></li><?php endforeach; ?></ol><?php endif; ?>
        <?php if($historyHasMore): ?><p class="small text-muted">Showing the latest 25 decisions. Earlier decisions remain recorded.</p><?php endif; ?>
    </section>
    <details class="operator-alert-help"><summary>What these decisions change</summary><p>Acknowledging records that an operator reviewed this alert. Resolving and reopening update this record and its decision history.</p><p class="mb-0">These controls do not retry jobs, repair services, change provider state or activate error collection.</p></details>
    <script src="/assets/operator-alerts.js" defer></script>
</div>
