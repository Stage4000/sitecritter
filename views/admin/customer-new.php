<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/customer-new' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$billingEmail, $customerFormNonce, $errors, $name] = $scope('billingEmail', 'customerFormNonce', 'errors', 'name');
}
?><div class="container py-4 site-admin site-customer-directory site-customer-create">
    <link rel="stylesheet" href="/assets/customer-directory.css?v=create-flow-2">
    <header class="site-customer-hero">
        <div class="site-customer-hero-copy">
            <p class="site-module-eyebrow">Administration · Customer accounts</p>
            <h1 id="customer-new-title">Add customer</h1>
            <p>Create an internal customer record for services and billing. No sign-in is created and no email is sent.</p>
            <a class="site-link" href="/admin/customers">Back to customers</a>
        </div>
        <img class="site-customer-guide" src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="192" height="192" alt="">
    </header>

    <div class="site-customer-create-layout">
        <section class="card site-customer-create-card" aria-labelledby="customer-information-heading">
            <div class="card-body">
                <p class="site-module-eyebrow">Account details</p>
                <h2 id="customer-information-heading">Customer information</h2>
                <p class="site-customer-create-intro">Use the name staff will recognize and the billing contact for this record.</p>
                <?php if ($errors !== []): ?>
                    <p class="alert alert-danger" role="alert">Check the fields marked below. Your entered values are still here.</p>
                <?php endif; ?>
                <form method="post" action="/admin/customers" aria-labelledby="customer-information-heading">
                    <?= csrf_input() ?>
                    <input type="hidden" name="customer_form" value="<?= e($customerFormNonce) ?>">
                    <div class="mb-3">
                        <label for="customer-name" class="form-label">Customer or business name</label>
                        <input id="customer-name" class="form-control" name="name" value="<?= e($name) ?>" maxlength="255" required
                            <?php if (isset($errors['name'])): ?>autofocus aria-invalid="true" aria-describedby="customer-name-error"<?php endif; ?>>
                        <?php if (isset($errors['name'])): ?>
                            <p class="text-danger small mt-1" id="customer-name-error"><?= e($errors['name']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="mb-4">
                        <label for="customer-billing-email" class="form-label">Billing email</label>
                        <input id="customer-billing-email" class="form-control" type="email" name="billing_email" value="<?= e($billingEmail) ?>" maxlength="255" required
                            <?php if (isset($errors['billing_email'])): ?><?= isset($errors['name']) ? '' : 'autofocus ' ?>aria-invalid="true" aria-describedby="customer-email-error"<?php endif; ?>>
                        <?php if (isset($errors['billing_email'])): ?>
                            <p class="text-danger small mt-1" id="customer-email-error"><?= e($errors['billing_email']) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="site-customer-create-actions">
                        <button class="btn btn-primary" type="submit">Add customer</button>
                        <a class="btn btn-outline-secondary" href="/admin/customers">Cancel</a>
                    </div>
                </form>
            </div>
        </section>

        <aside class="card site-customer-create-next" aria-labelledby="customer-next-heading">
            <div class="card-body">
                <p class="site-module-eyebrow">After saving</p>
                <h2 id="customer-next-heading">What happens next</h2>
                <ol>
                    <li><span aria-hidden="true">1</span><div><strong>Open the saved account</strong><p>Review its services and billing from the Customer directory.</p></div></li>
                    <li><span aria-hidden="true">2</span><div><strong>Set up services deliberately</strong><p>This form does not order a plan, provision a service, or take payment.</p></div></li>
                    <li><span aria-hidden="true">3</span><div><strong>Arrange sign-in separately</strong><p>The billing email is a contact address, not a new login.</p></div></li>
                </ol>
            </div>
        </aside>
    </div>
</div>
