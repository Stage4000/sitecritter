<div class="container py-4 site-admin">
    <div class="row justify-content-center">
        <section class="col-lg-7" aria-labelledby="customer-new-title">
            <div class="card table-card">
                <div class="card-body p-4">
                    <h1 class="h3" id="customer-new-title">Add customer</h1>
                    <p class="text-muted">Create a customer record for services and billing. This does not create a sign-in or send an email.</p>
                    <?php if ($errors !== []): ?>
                        <p class="alert alert-danger" role="alert">Check the fields marked below.</p>
                    <?php endif; ?>
                    <form method="post" action="/admin/customers">
                        <?= csrf_input() ?>
                        <input type="hidden" name="customer_form" value="<?= e($customerFormNonce) ?>">
                        <div class="mb-3">
                            <label for="customer-name" class="form-label">Customer or business name</label>
                            <input id="customer-name" class="form-control" name="name" value="<?= e($name) ?>" maxlength="255" required
                                <?php if (isset($errors['name'])): ?>aria-invalid="true" aria-describedby="customer-name-error"<?php endif; ?>>
                            <?php if (isset($errors['name'])): ?>
                                <p class="text-danger small mt-1" id="customer-name-error"><?= e($errors['name']) ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="mb-4">
                            <label for="customer-billing-email" class="form-label">Billing email</label>
                            <input id="customer-billing-email" class="form-control" type="email" name="billing_email" value="<?= e($billingEmail) ?>" maxlength="255" required
                                <?php if (isset($errors['billing_email'])): ?>aria-invalid="true" aria-describedby="customer-email-error"<?php endif; ?>>
                            <?php if (isset($errors['billing_email'])): ?>
                                <p class="text-danger small mt-1" id="customer-email-error"><?= e($errors['billing_email']) ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-primary" type="submit">Add customer</button>
                            <a class="btn btn-outline-secondary" href="/admin/customers">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </div>
</div>
