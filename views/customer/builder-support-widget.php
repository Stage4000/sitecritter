<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-support-widget' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$service] = $scope('service');
}
?><section class="card table-card mb-4" id="builder-support-widget" data-endpoint="/services/<?= (int) $service['id'] ?>/builder/support" aria-labelledby="builder-support-title">
    <div class="card-body">
        <h2 class="h5" id="builder-support-title">Support widget</h2>
        <p>Use the same support widget on your published Builder pages. Choose a site from a support workspace you manage. Publishing your website applies this setting.</p>
        <p><a href="/support/settings/" target="_blank" rel="noopener noreferrer">Manage support workspaces and widget sites</a></p>
        <p id="builder-support-status" role="status" aria-live="polite">Loading current widget settings…</p>
        <p id="builder-support-origin"></p>
        <form id="builder-support-form">
            <label class="form-label" for="builder-support-site">Widget site</label>
            <select class="form-select mb-3" id="builder-support-site" disabled><option value="0">Off</option></select>
            <label class="form-label" for="builder-support-password">Confirm your current password</label>
            <input class="form-control mb-2" id="builder-support-password" type="password" autocomplete="current-password" maxlength="1024" required disabled>
            <p class="form-text">Your password clears before submission. It is not stored by this form. An owner can remove a widget even after their support-manager access ends.</p>
            <button class="btn btn-primary" id="builder-support-save" disabled>Save widget setting</button>
            <button class="btn btn-outline-secondary" id="builder-support-reload" type="button">Reload current widget settings</button>
            <button class="btn btn-outline-secondary" id="builder-support-clear" type="button">Clear uncertain retry record</button>
        </form>
        <noscript><p>Enable JavaScript to configure the Builder widget.</p></noscript>
    </div>
</section>
<script type="module" src="/support/builder.js"></script>
