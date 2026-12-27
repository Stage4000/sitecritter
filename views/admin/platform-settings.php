<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/platform-settings' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$canManageGrants, $credentialRows, $field, $fieldId, $help] = $scope('canManageGrants', 'credentialRows', 'field', 'fieldId', 'help');
    [$label, $namesiloCredential, $namesiloExampleRates, $namesiloMarkup, $operation] = $scope('label', 'namesiloCredential', 'namesiloExampleRates', 'namesiloMarkup', 'operation');
    [$pixabayCredential, $platformEnvironment, $platformName, $rate, $state] = $scope('pixabayCredential', 'platformEnvironment', 'platformName', 'rate', 'state');
    [$stripePaymentsCredential, $stripeWebhookCredential] = $scope('stripePaymentsCredential', 'stripeWebhookCredential');
}
?><?php
$credentialRows = [
    ['stripe_payment_key', 'Stripe payment key', $stripePaymentsCredential ?? null, 'Use a test key on sc-dev.'],
    ['stripe_webhook_secret', 'Stripe webhook signing secret', $stripeWebhookCredential ?? null, 'Use the signing secret for this endpoint.'],
    ['namesilo_key', 'NameSilo API key', $namesiloCredential ?? null, 'Saving a key does not start the registrar or weekly sync.'],
    ['pixabay_key', 'Pixabay API key', $pixabayCredential ?? null, 'Used by image search in the website Builder.'],
];
?>
<div class="container py-4 site-admin">
    <h1 class="h3 mb-2">Platform settings</h1>
    <p class="text-muted mb-4">Update the settings below, then confirm once to save. These settings apply to the whole platform.</p>

    <form method="post" action="/admin/platform-settings/save" aria-label="Platform settings" class="card mb-4">
        <?= csrf_input() ?>
        <div class="card-body p-3 p-md-4">
            <fieldset class="mb-4 pb-4 border-bottom">
                <legend class="h5 mb-3">General</legend>
                <div class="mb-2">
                    <label class="form-label" for="platform-display-name">Display name</label>
                    <input class="form-control" id="platform-display-name" name="display_name" value="<?= e($platformName) ?>" maxlength="80" required>
                    <div class="form-text">Shown in the header and browser title.</div>
                </div>
                <?php if ($platformEnvironment !== ''): ?>
                    <p class="small text-muted mb-0">Environment: <?= e($platformEnvironment) ?></p>
                <?php endif; ?>
            </fieldset>

            <fieldset class="mb-4 pb-4 border-bottom" aria-describedby="platform-secrets-help">
                <legend class="h5 mb-2">Integrations</legend>
                <p id="platform-secrets-help" class="small text-muted">Leave a key field blank to keep the saved value. Stored credentials are never displayed.</p>
                <div class="row g-3">
                    <?php foreach ($credentialRows as [$field, $label, $state, $help]): ?>
                        <?php $fieldId = 'platform-' . str_replace('_', '-', $field); ?>
                        <div class="col-12 col-lg-6">
                            <?php if (!empty($state['canReplace'])): ?>
                                <label class="form-label mb-1" for="<?= e($fieldId) ?>"><?= e($label) ?></label>
                                <div class="small text-muted mb-1"><?= e($state['label'] ?? 'Not configured') ?></div>
                                <input class="form-control" id="<?= e($fieldId) ?>" name="<?= e($field) ?>" type="password" autocomplete="new-password" maxlength="256" aria-describedby="<?= e($fieldId) ?>-help">
                                <div class="form-text" id="<?= e($fieldId) ?>-help"><?= e($help) ?></div>
                            <?php else: ?>
                                <div class="fw-semibold"><?= e($label) ?></div>
                                <div class="small text-muted"><?= e($state['label'] ?? 'Not configured') ?></div>
                                <div class="form-text">Credential replacement is unavailable.</div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <fieldset class="mb-4 pb-4 border-bottom">
                <legend class="h5 mb-3">Domain pricing</legend>
                <label class="form-label" for="namesilo-markup">NameSilo markup (%)</label>
                <input class="form-control" type="number" id="namesilo-markup" name="namesilo_markup" min="0" max="100" step="0.01" value="<?= e($namesiloMarkup ?? '') ?>" placeholder="Not set" aria-describedby="namesilo-markup-help">
                <p class="form-text mb-0" id="namesilo-markup-help">Applies to standard domain price estimates. It does not change existing subscriptions or start the pricing sync.</p>
                <?php if (!empty($namesiloExampleRates)): ?>
                    <details class="mt-3" data-markup-preview data-saved-markup="<?= e($namesiloMarkup) ?>">
                        <summary class="fw-semibold py-2">Standard .com example from the latest price sync</summary>
                        <p class="fw-semibold mb-1">Saved markup: <?= e($namesiloMarkup) ?>%</p>
                        <p class="small text-muted mb-3">Saved estimates use the last loaded standard .com costs and saved markup. They do not change until settings are saved and this page reloads. These are examples, not live quotes or existing subscription prices.</p>
                        <p class="small fw-semibold" data-markup-draft-note role="status" hidden></p>
                        <dl class="d-flex flex-wrap gap-2 mb-0">
                            <?php foreach ($namesiloExampleRates as $operation => $rate): ?>
                                <div class="border rounded bg-body p-3 flex-grow-1" style="min-width:min(100%,13rem)" data-markup-rate data-cost="<?= e($rate['cost']) ?>">
                                    <dt class="mb-2"><?= e($operation) ?></dt>
                                    <dd class="small mb-1">Cached cost: $<?= e($rate['cost']) ?></dd>
                                    <dd class="mb-1">Saved estimate: <strong data-markup-saved-estimate>$<?= e($rate['estimate']) ?></strong></dd>
                                    <dd class="mb-1" data-markup-draft-row hidden>Draft estimate: <strong data-markup-draft-estimate></strong></dd>
                                    <dd class="small text-muted mb-0">Updated <?= e($rate['fetched_at']) ?></dd>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                    </details>
                    <script src="/assets/platform-markup-preview.js" defer></script>
                <?php endif; ?>
            </fieldset>

            <div class="mb-3">
                <label class="form-label" for="platform-save-password">Your current password</label>
                <input class="form-control" id="platform-save-password" name="current_password" type="password" autocomplete="current-password" maxlength="1024" required aria-describedby="platform-save-help">
                <div class="form-text" id="platform-save-help">Confirm once for all the changes in this form.</div>
            </div>
            <button class="btn btn-primary d-inline-flex align-items-center" style="min-height:44px" type="submit">Save settings</button>
        </div>
    </form>

    <?php if ($canManageGrants): ?>
        <section class="card mb-4" aria-labelledby="platform-super-admins">
            <div class="card-body">
                <h2 class="h5" id="platform-super-admins">Manage Super admins</h2>
                <p>Only the original owner can grant or revoke access. An existing active administrator is required for a grant. The original owner cannot be changed here.</p>
                <p>Find an account ID in <a href="/admin/staff">Admin staff</a>.</p>
                <details class="border rounded px-3">
                    <summary class="py-2 fw-semibold" style="min-height:44px">Grant or revoke access</summary>
                    <form class="pb-3" method="post" action="/admin/platform-settings/super-admins">
                    <?= csrf_input() ?>
                    <div class="mb-3">
                        <label class="form-label" for="super-admin-user-id">Staff account ID</label>
                        <input class="form-control" id="super-admin-user-id" name="user_id" type="text" inputmode="numeric" pattern="[1-9][0-9]*" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="super-admin-owner-password">Your current password</label>
                        <input class="form-control" id="super-admin-owner-password" name="owner_password" type="password" autocomplete="current-password" maxlength="1024" required>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-primary" type="submit" name="decision" value="grant">Grant Super admin</button>
                        <button class="btn btn-outline-danger" type="submit" name="decision" value="revoke">Revoke Super admin</button>
                    </div>
                    </form>
                </details>
            </div>
        </section>
    <?php endif; ?>
</div>
