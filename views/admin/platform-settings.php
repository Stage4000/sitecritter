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

    <section class="card mb-4" aria-labelledby="platform-domain-prices">
        <div class="card-body">
            <h2 class="h5" id="platform-domain-prices">NameSilo domain pricing</h2>
            <p id="namesilo-markup-help">Set a markup on standard registrar cost estimates. This does not enable price sync, change existing subscriptions, or set a final price for a specific domain.</p>
            <form method="post" action="/admin/platform-settings/namesilo-markup">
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

    <section class="card mb-4" aria-labelledby="platform-integrations">
        <div class="card-body">
            <h2 class="h5" id="platform-integrations">Integrations</h2>
            <p>Credential values are never displayed. Credential changes currently require the server’s deployment tooling.</p>
            <dl class="mb-0">
                <?php foreach ($integrations as $name => $configured): ?>
                    <dt><?= e($name) ?></dt><dd><?= $configured ? 'Configured · hidden' : 'Not configured' ?></dd>
                <?php endforeach; ?>
            </dl>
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
