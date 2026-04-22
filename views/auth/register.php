<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="card table-card">
                <div class="card-body p-4">
                    <h1 class="h3 mb-3">Create your customer account</h1>
                    <form method="post" action="/register">
                        <?= csrf_input() ?>
                        <div class="mb-3">
                            <label class="form-label">Business name</label>
                            <input class="form-control" type="text" name="company_name" value="<?= e(old('company_name')) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Full name</label>
                            <input class="form-control" type="text" name="full_name" value="<?= e(old('full_name')) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input class="form-control" type="email" name="email" value="<?= e(old('email')) ?>" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Password</label>
                            <input class="form-control" type="password" name="password" required>
                            <div class="form-text">Use at least 10 characters.</div>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Create account</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
