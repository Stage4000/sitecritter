<div class="container py-4">
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card table-card">
                <div class="card-body">
                    <h1 class="h4 mb-3">Create product and plan</h1>
                    <form method="post" action="/admin/products">
                        <?= csrf_input() ?>
                        <div class="mb-3">
                            <label class="form-label">Product name</label>
                            <input class="form-control" type="text" name="product_name" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea class="form-control" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Service type</label>
                            <select class="form-select" name="service_type">
                                <option value="website_hosting">Website hosting</option>
                                <option value="email_service">Email service</option>
                                <option value="domain_service">Domain service</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Plan name</label>
                            <input class="form-control" type="text" name="plan_name" required>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Monthly price (USD)</label>
                                <input class="form-control" type="number" step="0.01" min="0" max="99999999.99" name="price_monthly" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Storage (GB)</label>
                                <input class="form-control" type="number" min="1" name="storage_gb" value="10" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email accounts</label>
                            <input class="form-control" type="number" min="0" name="email_accounts" value="1" required>
                        </div>
                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" name="builder_enabled" id="builder_enabled" value="1" checked>
                            <label class="form-check-label" for="builder_enabled">Enable website builder</label>
                        </div>
                        <button class="btn btn-primary w-100" type="submit">Create product</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Existing plans</h2>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Product</th><th>Plan</th><th>Price</th><th>Service type</th></tr></thead>
                            <tbody>
                                <?php foreach ($plans as $plan): ?>
                                    <tr>
                                        <td><?= e($plan['product_name']) ?></td>
                                        <td><?= e($plan['name']) ?></td>
                                        <td><?= format_money($plan['price_monthly']) ?></td>
                                        <td><?= e($plan['service_type']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
