<?php
$credentialRows = [
    ['stripe-payment-key', 'Stripe payments', 'Payment API key', $stripePaymentsCredential ?? null, 'Use a test key on sc-dev.'],
    ['stripe-webhook-secret', 'Stripe webhooks', 'Webhook signing secret', $stripeWebhookCredential ?? null, 'Use the signing secret for this endpoint.'],
    ['namesilo-key', 'Domain registrar', 'NameSilo API key', $namesiloCredential ?? null, 'Saving a key does not change registrar mode or start the pricing sync.'],
    ['pixabay-key', 'Pixabay', 'Pixabay API key', $pixabayCredential ?? null, 'Used by image search in the website Builder.'],
];
?>
<div class="container py-4">
    <h1 class="h3 mb-2">Platform settings</h1>
    <p class="text-muted">Settings for the whole platform. Changes require your current password.</p>
    <nav aria-label="Platform settings sections" class="d-flex flex-wrap gap-2 mb-4">
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#platform-summary">General</a>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#platform-integrations">Integrations</a>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#platform-domain-prices">Domain pricing</a>
        <?php if ($canManageGrants): ?>
            <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#platform-super-admins">Super Admin access</a>
        <?php endif; ?>
    </nav>

    <section class="card mb-4" aria-labelledby="platform-summary">
        <div class="card-body">
            <h2 class="h5" id="platform-summary">General</h2>
            <dl class="mb-0">
                <dt>Name</dt><dd><?= e($platformName) ?></dd>
                <dt>Environment</dt><dd><?= e($platformEnvironment) ?></dd>
            </dl>
            <details class="mt-3 border rounded px-3">
                <summary class="py-2 fw-semibold" style="min-height:44px">Edit display name</summary>
                <form class="pb-3" method="post" action="/admin/platform-settings/display-name">
                <?= csrf_input() ?>
                <div class="mb-3">
                    <label class="form-label" for="platform-display-name">Display name</label>
                    <input class="form-control" id="platform-display-name" name="display_name" value="<?= e($platformName) ?>" maxlength="80" required>
                    <div class="form-text">Shown in the header and browser title.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="platform-name-password">Your current password</label>
                    <input class="form-control" id="platform-name-password" name="current_password" type="password" autocomplete="current-password" maxlength="1024" required>
                </div>
                <button class="btn btn-primary" type="submit">Save display name</button>
                </form>
            </details>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="platform-integrations">
        <div class="card-body">
            <h2 class="h5" id="platform-integrations">Integrations</h2>
            <p class="text-muted">Stored credentials are hidden. Open an integration to enter a replacement.</p>
            <div class="d-grid gap-2">
                <?php foreach ($credentialRows as [$path, $label, $keyLabel, $state, $help]): ?>
                    <?php if (!empty($state['canReplace'])): ?>
                        <details class="border rounded px-3">
                            <summary class="py-2" style="min-height:44px">
                                <strong><?= e($label) ?></strong>
                                <span class="text-body-secondary small"><?= e($state['label'] ?? 'Not configured') ?></span>
                            </summary>
                            <form class="pt-2 pb-3" method="post" action="/admin/platform-settings/<?= e($path) ?>">
                                <?= csrf_input() ?>
                                <p class="small text-muted" id="<?= e($path) ?>-help"><?= e($help) ?></p>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($path) ?>-replacement">Replacement <?= e($keyLabel) ?></label>
                                    <input class="form-control" id="<?= e($path) ?>-replacement" type="password" name="replacement" autocomplete="new-password" maxlength="256" aria-describedby="<?= e($path) ?>-help" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($path) ?>-password">Your current password</label>
                                    <input class="form-control" id="<?= e($path) ?>-password" type="password" name="current_password" autocomplete="current-password" maxlength="1024" required>
                                </div>
                                <button class="btn btn-primary" type="submit">Save <?= e($label) ?> credential</button>
                            </form>
                        </details>
                    <?php else: ?>
                        <div class="border rounded px-3 py-2">
                            <strong><?= e($label) ?></strong>
                            <span class="text-body-secondary small"><?= e($state['label'] ?? 'Not configured') ?></span>
                            <p class="form-text mb-0">Credential replacement is unavailable.</p>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="platform-domain-prices">
        <div class="card-body">
            <h2 class="h5" id="platform-domain-prices">NameSilo domain pricing</h2>
            <p id="namesilo-markup-help">Set a markup on standard registrar cost estimates. This does not enable price sync, change existing subscriptions, or set a final price for a specific domain.</p>
            <details class="border rounded px-3">
                <summary class="py-2 fw-semibold" style="min-height:44px">Edit markup <span class="fw-normal text-body-secondary"><?= ($namesiloMarkup ?? '') !== '' ? e($namesiloMarkup) . '%' : 'Not set' ?></span></summary>
                <form class="pb-3" method="post" action="/admin/platform-settings/namesilo-markup">
                <?= csrf_input() ?>
                <div class="mb-3">
                    <label class="form-label" for="namesilo-markup">Markup (%)</label>
                    <input class="form-control" type="number" id="namesilo-markup" name="namesilo_markup" min="0" max="100" step="0.01" value="<?= e($namesiloMarkup ?? '') ?>" placeholder="Not set in Platform Settings" aria-describedby="namesilo-markup-help" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="namesilo-markup-password">Current password</label>
                    <input class="form-control" type="password" id="namesilo-markup-password" name="current_password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-primary">Save NameSilo markup</button>
                </form>
            </details>
            <?php if (!empty($namesiloExampleRates)): ?>
                <h3 class="h6 mt-3">Standard .com example</h3>
                <dl class="mb-0">
                    <?php foreach ($namesiloExampleRates as $operation => $rate): ?>
                        <dt><?= e($operation) ?></dt>
                        <dd>NameSilo cost: $<?= e($rate['cost']) ?>. Marked-up estimate: $<?= e($rate['estimate']) ?>. Snapshot: <?= e($rate['fetched_at']) ?>.</dd>
                    <?php endforeach; ?>
                </dl>
            <?php else: ?>
                <p class="text-muted mt-3 mb-0">No current .com estimate is available. Saving the markup does not fetch prices.</p>
            <?php endif; ?>
        </div>
    </section>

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
