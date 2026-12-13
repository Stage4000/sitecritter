<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'support/code' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$code, $customerId] = $scope('code', 'customerId');
}
?><section class="container py-4">
    <h1 class="h3">Customer support code</h1>
    <p>Share this one-time code privately with the customer. It expires after 15 minutes and does not grant access by itself.</p>
    <p>The customer must sign in, go to Account, open Read-only support access, and approve the code.</p>
    <p><code class="user-select-all"><?= e($code) ?></code></p>
    <a class="btn btn-outline-secondary" href="/admin/customers/<?= e((string) $customerId) ?>">Back to customer</a>
</section>
