<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-public-store-link' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$approvedStoreUrl, $storePublicationPath] = $scope('approvedStoreUrl', 'storePublicationPath');
}
?><section class="panel-page" aria-labelledby="builder-store-link-heading">
    <div class="card table-card">
        <div class="card-body p-4">
            <h1 class="h3 mb-3" id="builder-store-link-heading">Link to your published Store catalog</h1>
            <?php if ($approvedStoreUrl !== null): ?>
                <p>Copy the address below and paste it into a button or text link in your open Builder tab. Save and publish your website separately when you're ready.</p>
                <label class="form-label fw-semibold" for="builder-approved-store-address">Published catalog address</label>
                <input class="form-control mb-3" style="min-height:44px" id="builder-approved-store-address" type="text" inputmode="url" readonly value="<?= e($approvedStoreUrl) ?>" aria-describedby="builder-approved-store-help">
                <p class="text-muted small" id="builder-approved-store-help">This is the visitor address. Draft products and later private edits aren't included.</p>
                <p><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($approvedStoreUrl) ?>" target="_blank" rel="noopener noreferrer">Open visitor catalog (new tab)</a></p>
            <?php else: ?>
                <p>No published catalog link is available for this website. Review your Store publication. A private preview, a withdrawn catalog or a paused website doesn't have a shareable link here.</p>
            <?php endif; ?>
            <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($storePublicationPath) ?>">Manage Store publication</a>
            <p class="text-muted small mb-0 mt-3">Opening this page doesn't change your Store or Builder draft.</p>
        </div>
    </div>
</section>
