<?php
declare(strict_types=1);

[$id, $plan, $extension, $amount, $proposal, $error, $status] = $scope(
    'id', 'plan', 'extension', 'amount', 'proposal', 'error', 'status'
);
$path = '/admin/products/' . (int) $id . '/renewal';
$retry = in_array($status, [409, 503], true);
$review = !$retry && isset($proposal);
?>
<link rel="stylesheet" href="/assets/admin-domain-rate.css?v=annual-1">
<div class="container site-admin rate-editor">
    <a class="rate-back" href="/admin/products#edit-product-<?= (int) $id ?>">
        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m9 4-6 6 6 6M3 10h14"/></svg>
        Products and plans
    </a>
    <header>
        <p class="rate-label">Domain service · Plan #<?= (int) $id ?></p>
        <h1><?= $review ? 'Review annual prices' : 'Annual domain pricing' ?></h1>
        <?php if ($plan !== null): ?>
            <p class="rate-subtitle"><?= e($plan['product']) ?> <span aria-hidden="true">/</span> <?= e($plan['name']) ?></p>
        <?php endif; ?>
    </header>
    <?php if ($error !== null): ?>
        <div class="alert alert-danger" id="rate-error" role="alert" tabindex="-1" autofocus>
            <p class="mb-0"><?= e($error) ?></p>
            <?php if ($retry): ?><a class="alert-link" href="<?= e($path) ?>">Open latest prices</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($plan !== null && !$retry): ?>
    <div class="rate-pair">
        <section class="rate-summary" aria-labelledby="rate-summary-heading">
            <div class="rate-symbol" aria-hidden="true">
                <svg width="34" height="34" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.6">
                    <circle cx="16" cy="16" r="13"/><ellipse cx="16" cy="16" rx="6" ry="13"/>
                    <path d="M3 16h26M5 9q11 4 22 0M5 23q11-4 22 0"/>
                </svg>
            </div>
            <h2 id="rate-summary-heading"><?= $review ? 'Proposed prices' : 'Saved prices' ?></h2>
            <dl>
                <div><dt>Extension</dt><dd><?= isset($plan['suffix']) || $review ? '.' . e($proposal['suffix'] ?? $plan['suffix']) : 'Unassigned' ?></dd></div>
                <div><dt>First year</dt><dd><?= e(format_money($plan['registration'])) ?> USD</dd></div>
                <div><dt>Annual renewal</dt><dd><?= isset($plan['renewal']) || $review ? e(format_money($proposal['renewal'] ?? $plan['renewal'])) . ' USD' : 'Not set' ?></dd></div>
            </dl>
            <?php if ($review && $plan['renewal'] !== null): ?>
                <p>Previous renewal price <strong><?= e(format_money($plan['renewal'])) ?> USD</strong></p>
            <?php endif; ?>
            <a class="rate-history" href="/admin/audit?q=catalog.product_renewal_saved#audit-results">All renewal price changes</a>
        </section>

        <form class="rate-form" action="<?= e($path) ?>" method="post" aria-labelledby="rate-form-heading"<?= $error !== null ? ' aria-describedby="rate-error"' : '' ?>>
            <?= csrf_input() ?>
            <input type="hidden" name="version" value="<?= e($plan['version']) ?>">
            <?php if ($review): ?>
                <h2 id="rate-form-heading">Confirm the change</h2>
                <input type="hidden" name="extension" value="<?= e($proposal['suffix']) ?>">
                <input type="hidden" name="amount" value="<?= e($proposal['renewal']) ?>">
                <input type="hidden" name="review" value="<?= e($proposal['review']) ?>">
                <?php if ($plan['suffix'] === null): ?>
                    <p>Assigning <strong>.<?= e($proposal['suffix']) ?></strong> links it to this plan. You can’t reassign it here.</p>
                <?php endif; ?>
                <label class="rate-confirm">
                    <input class="form-check-input" type="checkbox" name="confirm" value="yes" required>
                    <span>I reviewed .<?= e($proposal['suffix']) ?> at <strong><?= e(format_money($plan['registration'])) ?> USD</strong> for the first year and <strong><?= e(format_money($proposal['renewal'])) ?> USD</strong> per renewal year.</span>
                </label>
                <div class="rate-buttons">
                    <button type="submit" name="intent" value="save" class="btn btn-primary">Save renewal price</button>
                    <button type="submit" name="intent" value="edit" formnovalidate class="btn btn-outline-secondary">Change details</button>
                </div>
            <?php else: ?>
                <h2 id="rate-form-heading"><?= $plan['suffix'] === null ? 'Set up renewal pricing' : 'Edit renewal price' ?></h2>
                <?php if ($plan['suffix'] === null): ?>
                    <label for="rate-extension">Domain extension</label>
                    <input id="rate-extension" class="form-control" name="extension" required maxlength="64" autocomplete="off" autocapitalize="none" spellcheck="false"
                           aria-describedby="rate-extension-hint" value="<?= e($extension) ?>">
                    <p id="rate-extension-hint">Enter one extension, such as .com. Each extension belongs to one plan.</p>
                <?php else: ?>
                    <input type="hidden" name="extension" value="<?= e($plan['suffix']) ?>">
                <?php endif; ?>
                <label for="rate-amount">Annual renewal price (USD)</label>
                <input id="rate-amount" class="form-control" inputmode="decimal" autocomplete="off" required name="amount" maxlength="24"
                       aria-describedby="rate-amount-hint" value="<?= e($amount) ?>">
                <p id="rate-amount-hint">Enter the full price for one renewal year. The first-year rate stays the same.</p>
                <button type="submit" name="intent" value="review" class="btn btn-primary">Review prices</button>
            <?php endif; ?>
            <p class="rate-impact">New quotes only. Existing terms and renewal choices stay the same. Saving won’t enable live sales, charge anyone or contact a registrar.</p>
        </form>
    </div>
    <?php endif; ?>
</div>
