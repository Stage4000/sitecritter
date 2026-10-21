<div class="container">
    <h1 class="h3">Your account</h1>
    <p>Update your personal and business names. The business name is shared across your customer account.</p>
    <dl>
        <dt>Sign-in email</dt><dd><?= e($profile['email']) ?></dd>
        <dt>Billing email</dt><dd><?= e($profile['billing_email']) ?></dd>
    </dl>
    <?php if ($message !== ''): ?>
        <div class="alert alert-warning" role="alert"><?= e($message) ?></div>
        <p>Currently saved: <?= e($profile['full_name']) ?> · <?= e($profile['company_name']) ?>.</p>
    <?php endif; ?>
    <?php if (isset($errors['form'])): ?>
        <p class="text-danger" role="alert"><?= e($errors['form']) ?></p>
        <p>Currently saved: <?= e($profile['full_name']) ?> · <?= e($profile['company_name']) ?>.</p>
    <?php endif; ?>
    <form id="account-profile" method="post" action="/account" data-unsaved="<?= $unsaved ? 'true' : 'false' ?>">
        <?= csrf_input() ?>
        <input type="hidden" name="profile_identity" value="<?= e($profile['user_id'] . ':' . $profile['customer_id']) ?>">
        <input type="hidden" name="profile_version" value="<?= e($form_version) ?>">
        <?php foreach (['full_name' => 'Full name', 'company_name' => 'Business name'] as $field => $label): ?>
            <div class="mb-3">
                <label class="form-label" for="profile-<?= e($field) ?>"><?= e($label) ?></label>
                <input class="form-control" id="profile-<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($values[$field]) ?>" maxlength="255" required<?= isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="error-' . e($field) . '"' : '' ?>>
                <?php if (isset($errors[$field])): ?><p class="text-danger" id="error-<?= e($field) ?>" role="alert"><?= e($errors[$field]) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <p id="profile-save-status" role="status"><?= $unsaved ? 'Unsaved account edits. Save before leaving this page.' : 'No unsaved account edits.' ?></p>
        <button type="submit" class="btn btn-primary">Save account</button>
        <a href="/account" class="btn btn-outline-secondary">Reload saved names</a>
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
