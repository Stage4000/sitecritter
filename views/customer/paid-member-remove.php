<?php $pmTitle = 'Review member removal'; $pmDescription = (string) $pm['member']['name'] . ' · Member #' . (int) $pm['member']['id']; ?>
<div class="site-workspace paid-member-workspace">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; ?>
<section class="pm-panel"><h2>Stop this member’s access</h2><p>Removing <?= e((string) $pm['member']['name']) ?> stops their sign-in code and denies protected pages and PDFs, including in an existing member session.</p><p>There is no restore-member action. To invite someone again, add a new member and review their access.</p>
<form method="post" action="<?= e($pmPath) ?>/remove"><?= csrf_input() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="fingerprint" value="<?= e($pm['fingerprint']) ?>"><input type="hidden" name="operation" value="<?= e($pmOperation) ?>"><label class="pm-check"><input type="checkbox" name="confirmed" value="1" required><span>I confirm removing this member’s access.</span></label><div class="pm-actions"><button class="btn btn-danger">Remove member</button><a class="site-link" href="<?= e($pmPath) ?>">Cancel</a></div></form></section>
</div>
