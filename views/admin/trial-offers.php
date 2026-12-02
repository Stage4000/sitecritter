<div class="container py-4 site-admin">
<h1>Website trial offers</h1>
<p><a href="/admin/products">Back to products and plans</a></p>
<p class="alert alert-info"><strong>Preparatory configuration.</strong> Saving an offer here does not enroll a customer or activate trial signup. Trial enrollment and automatic paid billing require their separate integrated workflow and clearly accepted terms.</p>
<p>Offers start disabled. Choose 1–90 days for an existing paid USD monthly website plan. Prices shown below come from the current catalog.</p>
<?php if ($offers === []): ?><p>No website plans are available. Create a paid website plan in the catalog first.</p><?php endif; ?>
<?php foreach ($offers as $offer): ?>
<section class="card card-body mb-3" aria-labelledby="trial-plan-<?= (int) $offer['id'] ?>">
<h2 id="trial-plan-<?= (int) $offer['id'] ?>" class="h5"><?= e($offer['product_name']) ?> / <?= e($offer['name']) ?></h2>
<p><?= e((string) $offer['price_monthly']) ?> <?= e((string) $offer['currency']) ?> per month · <?= $offer['enabled'] ? 'Offer enabled in configuration' : 'Offer disabled' ?> · Revision <?= (int) $offer['revision'] ?></p>
<?php if (!$offer['eligible']): ?><p class="text-danger">This plan is not an active paid USD monthly website plan. Its offer cannot be enabled. An existing offer can still be disabled.</p><?php endif; ?>
<?php if ($offer['eligible'] || $offer['revision'] > 0): ?>
<form method="post" action="/admin/trial-offers/<?= (int) $offer['id'] ?>">
<?= csrf_input() ?><input type="hidden" name="revision" value="<?= (int) $offer['revision'] ?>">
<label class="form-label" for="trial-days-<?= (int) $offer['id'] ?>">Trial length in days</label>
<input class="form-control mb-2" style="max-width:12rem" id="trial-days-<?= (int) $offer['id'] ?>" name="trial_days" type="number" min="1" max="90" step="1" value="<?= (int) $offer['trial_days'] ?>" required>
<label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enabled" value="1" <?= $offer['enabled'] ? 'checked' : '' ?>><span class="form-check-label">Enable this offer in configuration</span></label>
<button class="btn btn-outline-primary" type="submit">Save trial offer</button>
</form>
<?php endif; ?>
</section>
<?php endforeach; ?>
</div>
