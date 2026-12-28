<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/signup-trial' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$unavailable, $responseStatus] = $scope('unavailable', 'responseStatus');
    [$accepted, $event, $history, $identity, $planId] = $scope('accepted', 'event', 'history', 'identity', 'planId');
    [$progress, $record, $terms, $trialInvoiceId] = $scope('progress', 'record', 'terms', 'trialInvoiceId');
}
?><div class="container py-3 text-break site-trial-page site-workspace" style="max-width:52rem">
    <?php require __DIR__ . '/partials/trial-terms-style.php'; ?>
    <?php if ($unavailable ?? false): ?>
        <header class="site-trial-heading mb-3">
            <div class="trial-title">
                <p class="site-catalog-kicker">Website trial</p>
                <h1 class="h3 mb-0">This trial is unavailable</h1>
            </div>
            <p class="trial-rate">
                <?php if ($responseStatus === 409): ?>
                    This request didn’t start a trial or schedule a payment.
                <?php endif; ?>
                Check your plans to see what’s available for your account.
            </p>
        </header>
    <?php elseif (isset($accepted)): ?>
        <?php
        $showCancellation = in_array($record['status'], ['pending', 'active'], true);
        $showHistory = isset($history) && $history['events'] !== [];
        // The recorded period can end before cancellation or conversion is recorded.
        $trialEnded = $showCancellation && ($progress['state'] ?? null) === 'ended';
        $trialStatus = $trialEnded ? 'Ended' : ([
            'pending' => 'Requested', 'active' => 'Active', 'canceled' => 'Canceled',
            'converted' => isset($trialInvoiceId) ? 'Invoiced' : 'Conversion recorded',
        ][$record['status']] ?? 'Check status');
        ?>
        <header class="site-trial-heading">
            <div class="trial-title">
                <p class="site-catalog-kicker">Your plan · <?= e($trialStatus) ?></p>
                <h1 id="trial-overview" tabindex="-1">Your recorded trial</h1>
                <p class="trial-plan"><?= e($accepted['product_name']) ?> · <?= e($accepted['plan_name']) ?></p>
            </div>
            <dl class="site-trial-terms-summary" aria-label="Accepted terms">
                <div>
                    <dt>Trial start</dt>
                    <dd><time datetime="<?= e(str_replace(' ', 'T', $accepted['trial_starts_at']).'Z') ?>"><?= e($accepted['trial_starts_at']) ?> UTC</time></dd>
                </div>
                <div>
                    <dt><?= $record['status'] === 'canceled' ? 'Original trial end' : 'Trial end' ?></dt>
                    <dd><time datetime="<?= e(str_replace(' ', 'T', $accepted['trial_ends_at']).'Z') ?>"><?= e($accepted['trial_ends_at']) ?> UTC</time></dd>
                </div>
                <div>
                    <dt>Accepted price after trial</dt>
                    <dd>$<?= e($accepted['paid_amount']) ?> USD per month</dd>
                </div>
            </dl>
            <?php if (isset($progress) || $showCancellation || $showHistory): ?>
                <nav aria-label="Trial sections" class="trial-sections">
                    <?php if (isset($progress)): ?><a href="#trial-setup-heading">Status</a><?php endif; ?>
                    <?php if ($showCancellation): ?><a href="#trial-cancel-heading">Cancellation</a><?php endif; ?>
                    <?php if ($showHistory): ?><a href="#trial-history-heading">Activity</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </header>
        <?php if ($trialEnded): ?>
            <p role="status">Your trial period has ended. You will not be charged automatically. The paid service period starts only after payment.</p>
        <?php elseif ($record['status'] === 'pending'): ?>
            <p role="status">Your trial request is recorded. Website setup has not started.</p>
        <?php elseif ($record['status'] === 'canceled'): ?>
            <p role="status">This trial was canceled. No invoice will be created from this trial.</p>
            <?php if ($record['canceled_at'] !== null): ?><p>Canceled <time datetime="<?= e(str_replace(' ','T',$record['canceled_at']).'Z') ?>"><?= e($record['canceled_at']) ?> UTC</time>.</p><?php endif; ?>
        <?php elseif ($record['status'] === 'converted'): ?>
            <?php if (isset($trialInvoiceId)): ?>
                <p role="status">Your trial ended and an invoice was created. The paid service period starts only after payment.</p>
                <p><a class="btn btn-primary" href="/billing/invoices/<?= (int)$trialInvoiceId ?>">Review trial invoice #<?= (int)$trialInvoiceId ?></a></p>
            <?php else: ?>
                <p role="status">Your trial conversion is recorded. The linked invoice could not be verified. Check your dashboard or contact support before trying to pay.</p>
                <p><a class="btn btn-primary" href="/dashboard#invoices">Review invoices and payment status</a></p>
            <?php endif; ?>
        <?php elseif ($record['status'] === 'active'): ?>
            <p role="status">Your trial is active. If it is still active when it ends, an unpaid invoice will be created automatically. The paid service period starts only after payment. You will not be charged automatically.</p>
        <?php else: ?>
            <p role="status">Check your dashboard for the current status of this trial.</p>
        <?php endif; ?>
        <?php if (isset($progress)): ?>
            <section aria-labelledby="trial-setup-heading" class="trial-card">
                <h2 id="trial-setup-heading" tabindex="-1" class="h4"><?= e($progress['label']) ?></h2>
                <p><?= e($progress['detail']) ?></p>
                <?php if ($progress['queued_at'] !== null): ?>
                    <p>Requested <time datetime="<?= e(str_replace(' ','T',$progress['queued_at']).'Z') ?>"><?= e($progress['queued_at']) ?> UTC</time>.</p>
                <?php endif; ?>
                <?php if ($progress['can_request_setup']): ?>
                    <form method="post" action="/trials/<?= e((string)$planId) ?>/setup">
                        <?= csrf_input() ?>
                        <input type="hidden" name="trial_identity" value="<?= e($identity) ?>">
                        <input type="hidden" name="terms_sha256" value="<?= e($accepted['terms_sha256']) ?>">
                        <div class="form-check my-3">
                            <input class="form-check-input" type="checkbox" id="request-trial-setup" name="request_setup" value="1" required>
                            <label class="form-check-label" for="request-trial-setup">Start website setup under my recorded trial terms and dates.</label>
                        </div>
                        <button type="submit" class="btn btn-primary">Request website setup</button>
                    </form>
                <?php endif; ?>
                <div class="trial-actions mt-3">
                    <?php if ($trialEnded): ?><a href="/dashboard" class="btn btn-primary">Open dashboard</a><?php endif; ?>
                    <a href="/trials/<?= e((string)$planId) ?>" class="btn btn-outline-secondary">Refresh recorded status</a>
                </div>
            </section>
        <?php endif; ?>
        <?php if ($showCancellation): ?>
            <form method="post" action="/trials/<?= e((string)$planId) ?>/cancel" class="trial-card" aria-labelledby="trial-cancel-heading">
                <h2 id="trial-cancel-heading" tabindex="-1" class="h5">Trial cancellation</h2>
                <?= csrf_input() ?>
                <input type="hidden" name="trial_identity" value="<?= e($identity) ?>">
                <input type="hidden" name="terms_sha256" value="<?= e($accepted['terms_sha256']) ?>">
                <p><?= $trialEnded
                    ? 'Cancellation can stop the automatic invoice only if the trial has not already converted.'
                    : 'Cancel this trial to stop the automatic invoice at trial end.' ?> <strong>A canceled trial cannot be restarted.</strong></p>
                <div class="form-check my-3">
                    <input class="form-check-input" type="checkbox" id="cancel-trial" name="cancel_trial" value="1" required>
                    <label class="form-check-label" for="cancel-trial">I want to cancel this trial and stop the automatic invoice at trial end.</label>
                </div>
                <div class="trial-actions">
                    <button type="submit" class="btn btn-outline-danger">Cancel trial and paid conversion</button>
                    <a class="site-link" href="#trial-overview">Back to overview</a>
                </div>
            </form>
        <?php endif; ?>
        <?php if ($showHistory): ?>
            <section aria-labelledby="trial-history-heading" class="trial-card">
                <div class="trial-actions">
                    <h2 id="trial-history-heading" tabindex="-1" class="h4 mb-0">Recorded trial activity</h2>
                    <a class="site-link" href="/trials/<?= e((string)$planId) ?>#trial-history-heading">Latest activity</a>
                </div>
                <p class="small text-muted">Newest first. Check the current status above for what to do next.</p>
                <ol class="trial-events" role="list">
                    <?php foreach ($history['events'] as $event): ?>
                        <li>
                            <span><?= e($event['label']) ?></span>
                            <time datetime="<?= e(str_replace(' ', 'T', $event['at']).'Z') ?>"><?= e($event['at']) ?> UTC</time>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <nav class="trial-actions" aria-label="Activity navigation">
                    <?php if ($history['next'] !== null): ?>
                        <a class="btn btn-outline-secondary" href="/trials/<?= e((string)$planId) ?>?before_event=<?= e((string)$history['next']) ?>#trial-history-heading">Earlier recorded activity</a>
                    <?php endif; ?>
                    <a class="site-link" href="#trial-overview">Back to overview</a>
                </nav>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <header class="site-trial-heading">
            <div class="trial-title">
                <p class="site-catalog-kicker">Before you start · <?= e((string)$terms['trial_days']) ?>-day trial</p>
                <h1>Review your trial terms</h1>
                <p class="trial-plan"><?= e($terms['product_name']) ?> · <?= e($terms['plan_name']) ?></p>
            </div>
            <p class="trial-rate">If your trial is active when it ends, an invoice is created for <strong>$<?= e($terms['paid_amount']) ?> USD per month</strong>. No automatic charge.</p>
        </header>
        <section class="trial-card" aria-labelledby="trial-charge-heading">
            <h2 id="trial-charge-heading">What happens at trial end</h2>
            <ol class="trial-stages" role="list">
                <li>
                    <h3>When you confirm</h3>
                    <p>Your <?= e((string)$terms['trial_days']) ?>-day trial begins when you confirm. The exact start and end dates will be recorded and shown on this page.</p>
                </li>
                <li>
                    <h3>At the end of the trial</h3>
                    <p>If the trial is still active when it ends, an unpaid invoice is created automatically at <strong>$<?= e($terms['paid_amount']) ?> USD per month.</strong> Cancel before the trial ends to stop this invoice.</p>
                </li>
                <li>
                    <h3>Payment</h3>
                    <p>You will not be charged automatically. The paid service period starts only after you pay through the invoice’s checkout.</p>
                </li>
            </ol>
        </section>
        <form method="post" action="/trials/<?= e((string)$planId) ?>" class="trial-card" aria-labelledby="trial-confirm-heading">
            <h2 id="trial-confirm-heading">Confirm your plan</h2>
            <p>One signup trial per customer account, before its first service.</p>
            <?= csrf_input() ?>
            <input type="hidden" name="trial_identity" value="<?= e($identity) ?>">
            <input type="hidden" name="terms_sha256" value="<?= e($terms['terms_sha256']) ?>">
            <div class="form-check my-3">
                <input class="form-check-input" id="accept-paid-conversion" name="accept_paid_conversion" value="1" type="checkbox" required>
                <label class="form-check-label" for="accept-paid-conversion">I accept the <?= e((string)$terms['trial_days']) ?>-day trial and the automatic unpaid invoice at $<?= e($terms['paid_amount']) ?> USD per month if the trial is still active when it ends. The paid service period starts only after payment.</label>
            </div>
            <button class="btn btn-primary" type="submit">Accept terms and request trial</button>
        </form>
    <?php endif; ?>
    <nav aria-label="Trial navigation" class="d-flex flex-wrap gap-2 mt-3">
        <a class="btn btn-outline-secondary" href="/catalog">Back to plans</a>
        <a class="site-link d-inline-flex align-items-center px-2" href="/dashboard">Dashboard</a>
    </nav>
</div>
