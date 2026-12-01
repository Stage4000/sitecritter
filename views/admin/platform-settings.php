<div class="container py-4">
    <h1 class="h3 mb-3">Platform settings</h1>
    <p class="text-muted">These settings apply to the whole platform, not just one customer.</p>

    <section class="card mb-4" aria-labelledby="platform-summary">
        <div class="card-body">
            <h2 class="h5" id="platform-summary">Platform configuration</h2>
            <dl class="mb-0">
                <dt>Name</dt><dd><?= e($platformName) ?></dd>
                <dt>Environment</dt><dd><?= e($platformEnvironment) ?></dd>
            </dl>
            <form class="mt-3" method="post" action="/admin/platform-settings/display-name">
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
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="platform-integrations">
        <div class="card-body">
            <h2 class="h5" id="platform-integrations">Integrations</h2>
            <p>Credential values are never displayed. Other credentials are managed through deployment tooling.</p>
            <dl class="mb-0">
                <dt>Stripe payments</dt><dd><?= e($stripePaymentsCredential['label'] ?? 'Not configured') ?></dd>
                <dt>Stripe webhook secret</dt><dd><?= e($stripeWebhookCredential['label'] ?? 'Not configured') ?></dd>
                <dt>Pixabay</dt><dd><?= e($pixabayCredential['label'] ?? 'Not configured') ?></dd>
                <dt>NameSilo</dt><dd><?= e($namesiloCredential['label'] ?? 'Not configured') ?></dd>
            </dl>
            <?php if (!empty($pixabayCredential['canReplace'])): ?>
                <form class="mt-3" method="post" action="/admin/platform-settings/pixabay-key">
                    <?= csrf_input() ?>
                    <div class="mb-3">
                        <label class="form-label" for="pixabay-replacement">Replacement Pixabay API key</label>
                        <input class="form-control" id="pixabay-replacement" type="password" name="replacement" autocomplete="new-password" maxlength="256" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="pixabay-current-password">Your current password</label>
                        <input class="form-control" id="pixabay-current-password" type="password" name="current_password" autocomplete="current-password" maxlength="1024" required>
                    </div>
                    <button class="btn btn-primary" type="submit">Replace Pixabay key</button>
                </form>
            <?php else: ?>
                <p class="form-text mb-0">Replacing the key requires the operator-managed encryption service to be available.</p>
            <?php endif; ?>
            <?php if (!empty($namesiloCredential['canReplace'])): ?>
                <form class="mt-4" method="post" action="/admin/platform-settings/namesilo-key">
                    <?= csrf_input() ?>
                    <div class="mb-3">
                        <label class="form-label" for="namesilo-replacement">Replacement NameSilo API key</label>
                        <input class="form-control" id="namesilo-replacement" type="password" name="replacement" autocomplete="new-password" maxlength="256" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="namesilo-current-password">Your current password</label>
                        <input class="form-control" id="namesilo-current-password" type="password" name="current_password" autocomplete="current-password" maxlength="1024" required>
                    </div>
                    <button class="btn btn-primary" type="submit">Replace NameSilo key</button>
                </form>
            <?php endif; ?>
            <?php foreach ([
                ['stripe-payment-key', 'Stripe payment key', $stripePaymentsCredential ?? null],
                ['stripe-webhook-secret', 'Stripe webhook secret', $stripeWebhookCredential ?? null],
            ] as [$fieldPath, $fieldLabel, $fieldState]): ?>
                <?php if (!empty($fieldState['canReplace'])): ?>
                    <form class="mt-4" method="post" action="/admin/platform-settings/<?= e($fieldPath) ?>">
                        <?= csrf_input() ?>
                        <div class="mb-3">
                            <label class="form-label" for="<?= e($fieldPath) ?>-replacement">Replacement <?= e($fieldLabel) ?></label>
                            <input class="form-control" id="<?= e($fieldPath) ?>-replacement" type="password" name="replacement" autocomplete="new-password" maxlength="256" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="<?= e($fieldPath) ?>-password">Your current password</label>
                            <input class="form-control" id="<?= e($fieldPath) ?>-password" type="password" name="current_password" autocomplete="current-password" maxlength="1024" required>
                        </div>
                        <button class="btn btn-primary" type="submit">Replace <?= e($fieldLabel) ?></button>
                    </form>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($canManageGrants): ?>
        <section class="card mb-4" aria-labelledby="platform-super-admins">
            <div class="card-body">
                <h2 class="h5" id="platform-super-admins">Manage Super admins</h2>
                <p>Only the original owner can grant or revoke access. An existing active administrator is required for a grant. The original owner cannot be changed here.</p>
                <p>Find an account ID in <a href="/admin/staff">Admin staff</a>.</p>
                <form method="post" action="/admin/platform-settings/super-admins">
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
            </div>
        </section>
    <?php endif; ?>
</div>
