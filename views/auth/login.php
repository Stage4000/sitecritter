<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-5">
            <div class="card table-card">
                <div class="card-body p-4">
                    <h1 class="h3 mb-3">Sign in</h1>
                    <form method="post" action="/login">
                        <?= csrf_input() ?>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input class="form-control" type="email" name="email" value="<?= e(old('email')) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input class="form-control" type="password" name="password" required>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Sign in</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
