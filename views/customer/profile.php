<div class="container">
    <h1 class="h3 mb-4">Your account</h1>
    <section class="card mb-4" aria-labelledby="profile-email-heading">
        <div class="card-body">
            <h2 class="h5" id="profile-email-heading">Email addresses</h2>
            <p class="small text-body-secondary">These addresses can’t be edited on this page.</p>
            <dl class="row mb-0">
                <dt class="col-sm-4">Sign-in email</dt>
                <dd class="col-sm-8 text-break"><?= e($profile['email']) ?></dd>
                <dt class="col-sm-4">Billing email</dt>
                <dd class="col-sm-8 mb-0 text-break"><?= e($profile['billing_email']) ?></dd>
            </dl>
        </div>
    </section>
    <?php if ($message !== ''): ?>
        <div class="alert alert-warning" role="alert"><?= e($message) ?></div>
        <p>Currently saved: <?= e($profile['full_name']) ?> · <?= e($profile['company_name']) ?>.</p>
    <?php endif; ?>
    <?php if (isset($errors['form'])): ?>
        <p class="text-danger" role="alert"><?= e($errors['form']) ?></p>
        <p>Currently saved: <?= e($profile['full_name']) ?> · <?= e($profile['company_name']) ?>.</p>
    <?php endif; ?>
    <form class="card" id="account-profile" method="post" action="/account" aria-labelledby="profile-names-heading" data-unsaved="<?= $unsaved ? 'true' : 'false' ?>">
        <div class="card-body">
            <h2 class="h5" id="profile-names-heading">Edit your names</h2>
            <p class="small text-body-secondary">The business name is shared across your customer account.</p>
            <?= csrf_input() ?>
            <input type="hidden" name="profile_identity" value="<?= e($profile['user_id'] . ':' . $profile['customer_id']) ?>">
            <input type="hidden" name="profile_version" value="<?= e($form_version) ?>">
            <?php foreach (['full_name' => ['Full name', 'name'], 'company_name' => ['Business name', 'organization']] as $field => [$label, $autocomplete]): ?>
                <div class="mb-3">
                    <label class="form-label" for="profile-<?= e($field) ?>"><?= e($label) ?></label>
                    <input class="form-control" id="profile-<?= e($field) ?>" name="<?= e($field) ?>" autocomplete="<?= e($autocomplete) ?>" value="<?= e($values[$field]) ?>" maxlength="255" required<?= isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="error-' . e($field) . '"' : '' ?>>
                    <?php if (isset($errors[$field])): ?><p class="text-danger" id="error-<?= e($field) ?>" role="alert"><?= e($errors[$field]) ?></p><?php endif; ?>
                </div>
            <?php endforeach; ?>
            <p id="profile-save-status" role="status"><?= $unsaved ? 'Unsaved account edits. Save before leaving this page.' : 'No unsaved account edits.' ?></p>
            <div class="d-grid d-sm-flex gap-2">
                <button type="submit" class="btn btn-primary" style="min-height:44px">Save names</button>
                <a href="/account" class="btn btn-outline-secondary d-inline-flex align-items-center justify-content-center" style="min-height:44px">Reload saved names</a>
            </div>
        </div>
    </form>
</div>
<script>
(() => {
    const form = document.getElementById('account-profile');
    if (!form) return;
    let dirty = form.dataset.unsaved === 'true';
    let submitting = false;
    const markDirty = () => {
        dirty = true;
        document.getElementById('profile-save-status').textContent = 'Unsaved account edits. Save before leaving this page.';
    };
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.addEventListener('submit', () => { submitting = true; });
    window.addEventListener('pageshow', () => { submitting = false; });
    window.addEventListener('beforeunload', event => {
        if (dirty && !submitting) { event.preventDefault(); event.returnValue = ''; }
    });
})();
</script>
