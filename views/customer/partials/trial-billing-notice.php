<?php if (!isset($trial)): ?>
    <p class="small mb-2"><strong>Trial subscription</strong><br>
        We couldn’t confirm the trial terms here. Check with support about automatic invoicing and cancellation.
        <?php if (isset($publicSupportContact)): ?>
            <a class="site-link d-inline-flex align-items-center py-2" style="min-height:44px"
                href="<?= e($publicSupportContact['href']) ?>">Email SiteCritter support</a>
        <?php endif; ?>
    </p>
<?php else: ?>
    <div class="site-trial-billing rounded-3 p-3 my-2 small text-break" style="background:var(--dash-surface);color:var(--dash-ink)">
        <?php if ($trial->state === 'canceled'): ?>
            <strong class="fs-6">Trial canceled</strong>
            <p class="mb-1">Automatic invoicing for this trial has stopped. Website access is tracked separately.</p>
        <?php else: ?>
            <strong class="fs-6"><?= e(match ($trial->state) {
                'active' => 'Active trial',
                'pending' => 'Trial setup pending',
                'ended' => 'Trial period ended',
                default => 'Check trial status',
            }) ?></strong>
            <div class="d-flex flex-wrap column-gap-4 row-gap-2 my-2">
                <div>
                    <span class="d-block text-muted">Trial end</span>
                    <time class="fw-medium" datetime="<?= e($trial->end->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($trial->end->format('j M Y · H:i:s')) ?> UTC</time>
                </div>
                <div>
                    <span class="d-block text-muted">Accepted rate after trial</span>
                    <span class="fw-medium">$<?= e($trial->amount) ?> USD per month</span>
                </div>
            </div>
            <?php if ($trial->state === 'ended'): ?>
                <p class="mb-1">Check invoices before canceling. Cancellation cannot reverse an invoice already created.</p>
            <?php else: ?>
                <p class="mb-1">If the trial is active at the end, an unpaid invoice is created automatically. There’s no automatic charge.</p>
            <?php endif; ?>
        <?php endif; ?>
        <a class="site-link d-inline-flex align-items-center fw-semibold py-2" style="min-height:44px;color:var(--dash-action)"
            href="/trials/<?= $trial->planId ?>#trial-overview"><?= $trial->state === 'canceled' ? 'Review canceled trial' : 'Review terms and cancellation' ?></a>
    </div>
<?php endif; ?>
