<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/trial-offers' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$filters, $first, $invoiceLabels, $key, $label] = $scope('filters', 'first', 'invoiceLabels', 'key', 'label');
    [$next, $offer, $offers, $record, $records] = $scope('next', 'offer', 'offers', 'record', 'records');
    [$serviceLabels, $trialLabels, $trialMonitor] = $scope('serviceLabels', 'trialLabels', 'trialMonitor');
}
require __DIR__ . '/partials/trial-record-style.php';
?>
<?php if (($trialMonitor ?? false) === true): ?>
<?php
$trialLabels = ['pending' => 'Pending', 'active' => 'Active record', 'converted' => 'Converted', 'canceled' => 'Canceled'];
$serviceLabels = ['trial_pending' => 'Setup not requested', 'queued' => 'Setup queued', 'provisioning' => 'Setup in progress',
    'runtime_ready' => 'Runtime prepared; public delivery held', 'active' => 'Service marked active', 'failed' => 'Setup failed',
    'suspended' => 'Suspended', 'suspending' => 'Suspension in progress'];
$invoiceLabels = ['unpaid' => 'Needs payment', 'overdue' => 'Overdue', 'paid' => 'Paid', 'waived' => 'Payment waived', 'void' => 'Voided'];
?>
<div class="container py-4 site-admin text-break staff-trials">
    <header class="trial-admin-heading">
    <p>Website plans</p>
    <h1>Recorded website trials</h1>
    <nav aria-label="Trial management">
        <a href="/admin/trial-offers">Configure trial offers</a>
        <a href="/admin/customers">Customers</a>
    </nav>
    </header>
    <p>Review accepted terms and recorded setup or billing state. Times are UTC. A record or completed setup does not confirm website availability or payment.</p>
    <form method="get" action="/admin/trial-offers" class="card card-body trial-record-filters" role="search" aria-label="Find trial records">
        <input type="hidden" name="view" value="enrollments">
        <div>
        <label class="form-label" for="trial-customer-search">Customer name or billing email</label>
        <input class="form-control" id="trial-customer-search" name="q" value="<?= e($filters['q']) ?>" maxlength="120" autocomplete="off">
        </div>
        <div>
        <label class="form-label" for="trial-record-state">Trial records</label>
        <select class="form-select" id="trial-record-state" name="state">
            <?php foreach (\App\Services\AdminTrialEnrollments::STATES as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $filters['state'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-primary" type="submit">Filter trial records</button>
            <a class="btn btn-outline-secondary" href="/admin/trial-offers?view=enrollments">Clear filters</a>
        </div>
    </form>
    <div class="trial-results-heading">
        <span><?= count($records) ?> <?= count($records) === 1 ? 'record' : 'records' ?> on this page</span>
        <?php if ($filters['state'] !== 'attention'): ?>
            <a href="/admin/trial-offers?view=enrollments&amp;state=attention&amp;q=<?= e(rawurlencode($filters['q'])) ?>">Show records needing attention</a>
        <?php endif; ?>
    </div>
    <?php if ($filters['state'] === 'attention'): ?><p>Shows missing services and subscriptions, failed setup, billing differences and conversion invoices that need review.</p><?php endif; ?>
    <?php if ($records === []): ?><p role="status">No trial records match these filters.</p><?php endif; ?>
    <div aria-label="Recorded trial results">
    <?php foreach ($records as $record): ?>
        <section class="card card-body mb-3" aria-labelledby="trial-record-<?= $record['customer_id'] ?>">
            <h2 class="h4" id="trial-record-<?= $record['customer_id'] ?>"><?= e($record['customer_name']) ?></h2>
            <p class="trial-record-owner"><?= e($record['billing_email']) ?> <strong><?= e($trialLabels[$record['state']] ?? 'Unrecognized trial state') ?></strong></p>
            <?php if ($record['ended']): ?><p class="text-danger">Trial period ended. Check the recorded billing state; this observation does not issue an invoice.</p><?php endif; ?>
            <?php if ($record['terms'] !== null): ?>
                <p><?= e($record['terms']['product_name']) ?> / <?= e($record['terms']['plan_name']) ?><br>
                    Accepted <?= e((string)$record['terms']['trial_days']) ?>-day trial, then $<?= e($record['terms']['paid_amount']) ?> USD per month.</p>
            <?php else: ?><p class="text-danger">Accepted terms need review. A verified price or plan cannot be shown from this record.</p><?php endif; ?>
            <?php if (($record['subscription_rate_matches'] ?? null) === false): ?><p class="text-danger">Subscription rate differs from the recorded accepted terms.</p><?php endif; ?>
            <dl class="trial-record-facts">
                <dt>Terms accepted</dt><dd><?= e($record['accepted_at']) ?> UTC</dd>
                <dt>Recorded trial end</dt><dd><?= e($record['ends_at']) ?> UTC</dd>
                <dt>Website service</dt><dd><?php if ($record['service_id'] === null): ?>Service missing or ownership changed<?php else: ?>
                    <a class="d-inline-flex align-items-center" style="min-height:44px" href="/admin/services/<?= (int) $record['service_id'] ?>"
                       aria-label="Review saved website service #<?= (int) $record['service_id'] ?>">#<?= (int) $record['service_id'] ?></a>
                    · <?= e($serviceLabels[$record['service_state']] ?? 'State needs review') ?>
                <?php endif; ?></dd>
                <dt>Subscription</dt><dd><?= e(['trialing' => 'Trialing', 'pending_activation' => 'Awaiting paid activation', 'active' => 'Active', 'canceled' => 'Canceled', 'suspended' => 'Suspended'][$record['subscription_state']] ?? 'Missing or unrecognized subscription') ?></dd>
                <dt>Service billing</dt><dd><?= e(['trialing' => 'Trialing', 'trial_canceled' => 'Trial canceled', 'paid' => 'Paid', 'current' => 'Current', 'unpaid' => 'Unpaid'][$record['billing_state']] ?? 'Missing or unrecognized billing state') ?></dd>
                <?php if ($record['state'] === 'converted'): ?>
                    <dt>Conversion invoice</dt><dd><?php if ($record['invoice_id'] === null): ?>Original invoice unavailable; conversion remains recorded<?php elseif ($record['invoice_linkable'] ?? false): ?>
                        <a class="d-inline-flex align-items-center" style="min-height:44px" href="/admin/customers/<?= (int) $record['customer_id'] ?>#invoice-<?= (int) $record['invoice_id'] ?>"
                           aria-label="Review recorded conversion invoice #<?= (int) $record['invoice_id'] ?>">#<?= (int) $record['invoice_id'] ?></a>
                        · <?= e($invoiceLabels[$record['invoice_state']] ?? 'Payment state needs review') ?>
                    <?php else: ?>
                        <div class="trial-invoice-review">
                            <strong>Check the original invoice</strong>
                            <p>Saved reference <?= '#'.e((string)$record['invoice_id']).' · '.e($invoiceLabels[$record['invoice_state']] ?? 'Payment state needs review') ?></p>
                            <p>We could not match this invoice to the website’s trial conversion. Review the customer record before collecting payment. Do not issue a replacement.</p>
                        </div>
                    <?php endif; ?></dd>
                    <?php if ($record['converted_at'] !== null): ?><dt>Conversion recorded</dt><dd><?= e($record['converted_at']) ?> UTC</dd><?php endif; ?>
                <?php endif; ?>
                <?php if ($record['canceled_at'] !== null): ?><dt>Canceled</dt><dd><?= e($record['canceled_at']) ?> UTC</dd><?php endif; ?>
            </dl>
            <a href="/admin/customers/<?= $record['customer_id'] ?>">Open <?= e($record['customer_name']) ?> customer details</a>
        </section>
    <?php endforeach; ?>
    </div>
    <nav aria-label="Trial record pages">
        <?php if ($filters['before'] !== null): ?><a class="btn btn-outline-secondary me-2" href="<?= e($first) ?>">First matching records</a><?php endif; ?>
        <?php if ($next !== null): ?><a class="btn btn-outline-primary" href="<?= e($next) ?>">Earlier matching records</a><?php endif; ?>
    </nav>
</div>

<?php else: ?>
<div class="container py-4 site-admin staff-trials">
<header class="trial-admin-heading">
    <p>Website plans</p>
    <h1>Website trial offers</h1>
    <nav aria-label="Trial management">
        <a href="/admin/products">Back to products and plans</a>
        <a href="/admin/trial-offers?view=enrollments">Review recorded customer trials</a>
    </nav>
</header>
<p class="trial-offer-note">Saving an offer here does not enroll a customer or activate trial signup. Customers must request a trial with clearly accepted terms before it can convert to paid billing.</p>
<p>Offers start disabled. Choose 1–90 days for an existing paid USD monthly website plan. Prices shown below come from the current catalog.</p>
<?php if ($offers === []): ?><p>No website plans are available. Create a paid website plan in the catalog first.</p><?php endif; ?>
<?php foreach ($offers as $offer): ?>
<section class="card card-body mb-3" aria-labelledby="trial-plan-<?= (int) $offer['id'] ?>">
<h2 id="trial-plan-<?= (int) $offer['id'] ?>" class="h5"><?= e($offer['product_name']) ?> / <?= e($offer['name']) ?></h2>
<p class="trial-record-owner">
    <span><?= e((string) $offer['price_monthly']) ?> <?= e((string) $offer['currency']) ?> per month<?php if ($offer['revision'] > 0): ?>
        · Revision <?= (int) $offer['revision'] ?><?php endif; ?></span>
    <strong><?= $offer['enabled'] ? 'Offer enabled in configuration' : 'Offer disabled' ?></strong>
</p>
<?php if (!$offer['eligible']): ?><p class="text-danger">This plan is not an active paid USD monthly website plan. Its offer cannot be enabled. An existing offer can still be disabled.</p><?php endif; ?>
<?php if ($offer['eligible'] || ($offer['enabled'] && $offer['revision'] > 0)): ?>
<form method="post" action="/admin/trial-offers/<?= (int) $offer['id'] ?>" class="trial-offer-controls" aria-labelledby="trial-plan-<?= (int) $offer['id'] ?>">
<?= csrf_input() ?><input type="hidden" name="revision" value="<?= (int) $offer['revision'] ?>">
<?php if ($offer['eligible']): ?>
<div>
<label class="form-label" for="trial-days-<?= (int) $offer['id'] ?>">Trial length in days</label>
<input class="form-control" id="trial-days-<?= (int) $offer['id'] ?>" name="trial_days" type="number" min="1" max="90" step="1" value="<?= (int) $offer['trial_days'] ?>" required>
</div>
<label class="form-check"><input class="form-check-input" type="checkbox" name="enabled" value="1" <?= $offer['enabled'] ? 'checked' : '' ?>><span class="form-check-label">Enable this offer in configuration</span></label>
<button class="btn btn-outline-primary" type="submit">Save trial offer</button>
<?php else: ?>
<input type="hidden" name="trial_days" value="<?= (int) $offer['trial_days'] ?>">
<button class="btn btn-outline-danger" type="submit">Disable this offer</button>
<?php endif; ?>
</form>
<?php endif; ?>
</section>
<?php endforeach; ?>
</div>

<?php endif; ?>
