<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/signup-trial' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$accepted, $event, $history, $identity, $planId] = $scope('accepted', 'event', 'history', 'identity', 'planId');
    [$progress, $record, $terms] = $scope('progress', 'record', 'terms');
}
?><div class="container py-3 text-break site-trial-page site-workspace" style="max-width:52rem">
    <?php require __DIR__ . '/partials/trial-terms-style.php'; ?>
    <?php if (isset($accepted)): ?>
        <header class="site-trial-heading">
            <p class="site-catalog-kicker">Your plan · <?= e(['pending' => 'Requested', 'active' => 'Active', 'canceled' => 'Canceled', 'converted' => 'Invoiced'][$record['status']] ?? 'Check status') ?></p>
            <h1>Your recorded trial</h1>
            <p><?= e($accepted['product_name']) ?> · <?= e($accepted['plan_name']) ?></p>
        </header>
        <dl class="site-trial-terms-summary" aria-label="Accepted terms">
            <dt>Trial starts</dt><dd><time datetime="<?= e(str_replace(' ','T',$accepted['trial_starts_at']).'Z') ?>"><?= e($accepted['trial_starts_at']) ?> UTC</time></dd>
            <dt><?= $record['status']==='canceled' ? 'Original trial end' : 'Trial end' ?></dt><dd><time datetime="<?= e(str_replace(' ','T',$accepted['trial_ends_at']).'Z') ?>"><?= e($accepted['trial_ends_at']) ?> UTC</time></dd>
            <dt>Accepted monthly price after the trial</dt><dd>$<?= e($accepted['paid_amount']) ?> USD per month</dd>
        </dl>
        <?php if ($record['status'] === 'pending'): ?>
            <p role="status">Your trial request is recorded. Website setup has not started.</p>
        <?php elseif ($record['status'] === 'canceled'): ?>
            <p role="status">This trial was canceled. No invoice will be created from this trial.</p>
            <?php if ($record['canceled_at'] !== null): ?><p>Canceled <time datetime="<?= e(str_replace(' ','T',$record['canceled_at']).'Z') ?>"><?= e($record['canceled_at']) ?> UTC</time>.</p><?php endif; ?>
        <?php elseif ($record['status'] === 'converted'): ?>
            <p role="status">Your trial ended and an invoice was created. Check your dashboard for payment status. The paid service period starts only after payment.</p>
            <p><a class="btn btn-primary" href="/dashboard#invoices">Review invoices and payment status</a></p>
        <?php else: ?>
            <p role="status">Your trial is active. If it is still active when it ends, an unpaid invoice will be created automatically. The paid service period starts only after payment. You will not be charged automatically.</p>
        <?php endif; ?>
        <?php if (isset($progress)): ?>
            <section aria-labelledby="trial-setup-heading" class="trial-card">
                <h2 id="trial-setup-heading" class="h4"><?= e($progress['label']) ?></h2>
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
                <a href="/trials/<?= e((string)$planId) ?>" class="btn btn-outline-secondary mt-3">Refresh recorded status</a>
            </section>
        <?php endif; ?>
        <?php if (in_array($record['status'],['pending','active'],true)): ?>
            <form method="post" action="/trials/<?= e((string)$planId) ?>/cancel" class="trial-card" aria-labelledby="trial-cancel-heading">
                <h2 id="trial-cancel-heading" class="h5">End your trial</h2>
                <?= csrf_input() ?>
                <input type="hidden" name="trial_identity" value="<?= e($identity) ?>">
                <input type="hidden" name="terms_sha256" value="<?= e($accepted['terms_sha256']) ?>">
                <p>Cancel this trial to stop the automatic invoice at trial end. A canceled trial cannot be restarted.</p>
                <div class="form-check my-3">
                    <input class="form-check-input" type="checkbox" id="cancel-trial" name="cancel_trial" value="1" required>
                    <label class="form-check-label" for="cancel-trial">I want to cancel this trial and stop the automatic invoice at trial end.</label>
                </div>
                <button type="submit" class="btn btn-outline-danger">Cancel trial and paid conversion</button>
            </form>
        <?php endif; ?>
        <?php if (isset($history) && $history['events'] !== []): ?>
            <section aria-labelledby="trial-history-heading" class="trial-card">
                <h2 id="trial-history-heading" class="h4">Recorded trial activity</h2>
                <ol class="ps-4">
                    <?php foreach ($history['events'] as $event): ?>
                        <li class="mb-2"><?= e($event['label']) ?> · <time datetime="<?= e(str_replace(' ','T',$event['at']).'Z') ?>"><?= e($event['at']) ?> UTC</time></li>
                    <?php endforeach; ?>
                </ol>
                <?php if ($history['next'] !== null): ?>
                    <a href="/trials/<?= e((string)$planId) ?>?before_event=<?= e((string)$history['next']) ?>">Earlier recorded activity</a>
                <?php endif; ?>
                <p class="small text-muted">Activity describes recorded changes. Use the current setup status above for what to do next.</p>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <header class="site-trial-heading">
            <p class="site-catalog-kicker">Before you start</p>
            <h1>Review your trial terms</h1>
            <h2 class="h4"><?= e($terms['product_name']) ?> · <?= e($terms['plan_name']) ?></h2>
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
                    <p>If the trial is still active when it ends, an unpaid invoice is created automatically at <strong>$<?= e($terms['paid_amount']) ?> USD per month.</strong></p>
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
