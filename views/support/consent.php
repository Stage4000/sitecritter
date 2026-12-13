<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'support/consent' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$canRevoke, $grant, $grants, $now] = $scope('canRevoke', 'grant', 'grants', 'now');
}
?><section class="container py-4">
    <h1 class="h3">Read-only support access</h1>
    <p>A SiteCritter support administrator can request a code for your account. Only that administrator can use your approval.</p>
    <p>They can see your dashboard and basic service details for up to 10 minutes. They cannot see payment, account, or mailbox details or make changes.</p>
    <form method="post" action="/account/support/grant" class="card card-body mb-4">
        <?= csrf_input() ?>
        <label class="form-label" for="support-code">Support code from your administrator</label>
        <input class="form-control mb-3" name="support_code" id="support-code" maxlength="40" autocomplete="off" spellcheck="false" required>
        <label class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="confirm_read_only" value="yes" required>
            I approve read-only support access for this administrator.
        </label>
        <div><button class="btn btn-primary" type="submit">Grant read-only access</button></div>
    </form>
    <h2 class="h5">Your recent approvals</h2>
    <?php if ($grants === []): ?><p>No support access has been granted.</p><?php endif; ?>
    <ul class="list-group">
        <?php foreach ($grants as $grant): ?>
            <?php $canRevoke = $grant['revoked_at'] === null && $grant['ended_at'] === null && (int) $grant['expires_at'] > $now; ?>
            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                <div>
                    <strong><?= e((string) $grant['admin_name']) ?></strong>
                    <?php if ($grant['revoked_at'] !== null): ?>Revoked
                    <?php elseif ($grant['ended_at'] !== null): ?>Ended
                    <?php elseif (!$canRevoke): ?>Expired
                    <?php elseif ($grant['opened_at'] !== null): ?>Opened
                    <?php else: ?>Waiting to be used
                    <?php endif; ?>
                </div>
                <?php if ($canRevoke): ?>
                    <form method="post" action="/account/support/<?= e((string) $grant['id']) ?>/revoke" class="m-0">
                        <?= csrf_input() ?>
                        <button class="btn btn-sm btn-outline-danger" type="submit">Revoke access</button>
                    </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <a class="btn btn-outline-secondary mt-3" href="/account">Back to account</a>
</section>
