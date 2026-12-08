<?php $pmTitle = 'Members'; $pmDescription = 'Choose who can read your published private pages and download private PDFs.'; ?>
<div class="site-workspace paid-member-workspace">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; ?>
<?php if ($pm['members'] !== [] || $pm['search'] !== '' || $pm['state'] !== 'active'): ?>
<details class="pm-panel"<?= $pm['search'] !== '' || $pm['state'] !== 'active' ? ' open' : '' ?>><summary>Find members</summary>
<form method="get" action="<?= e($pmBase) ?>/members" class="pm-controls">
<div><label class="form-label" for="pm-search">Member name</label><input class="form-control" id="pm-search" name="q" maxlength="80" value="<?= e($pm['search']) ?>"></div>
<div><label class="form-label" for="pm-state">Members shown</label><select class="form-select" id="pm-state" name="state"><?php foreach (['active' => 'Active', 'no-access' => 'Active without access', 'removed' => 'Removed', 'all' => 'All members'] as $pmState => $pmLabel): ?><option value="<?= e($pmState) ?>"<?= $pm['state'] === $pmState ? ' selected' : '' ?>><?= e($pmLabel) ?></option><?php endforeach; ?></select></div>
<button class="btn btn-outline-primary">Find members</button></form></details>
<?php endif; ?>
<?php if ($pm['state'] === 'no-access'): ?>
<p class="pm-caption">Only active members with no current page or download grants are shown. Review each member before making a change.</p>
<?php endif; ?>
<?php if ($pm['members'] === []): ?><section class="pm-panel site-empty-state" aria-labelledby="pm-empty"><h2 id="pm-empty"><?= $pm['search'] !== '' || $pm['state'] !== 'active' ? 'No matching members' : 'Add your first member' ?></h2><p>Add a name, choose access, then share a one-time sign-in code. You stay in control of each member’s access.</p></section>
<?php else: ?><ul class="pm-list" aria-label="Members"><?php foreach ($pm['members'] as $pmMember): ?><li class="pm-row"><div class="pm-heading"><div><h2><a class="site-link" href="<?= e($pmBase) ?>/members/<?= (int) $pmMember['id'] ?>"><?= e((string) $pmMember['name']) ?></a></h2><p class="pm-caption mb-0">Member #<?= (int) $pmMember['id'] ?> · <?= $pmMember['removedAt'] === null ? (int) $pmMember['currentAccessCount'] . ' current access items' : 'Removed' ?></p></div><a class="btn btn-outline-primary" href="<?= e($pmBase) ?>/members/<?= (int) $pmMember['id'] ?>">Manage access<span class="visually-hidden"> for <?= e((string) $pmMember['name']) ?> #<?= (int) $pmMember['id'] ?></span></a></div></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($pm['nextBefore'] !== null): ?><a class="site-link mt-3" href="<?= e($pmBase . '/members?' . http_build_query(['q' => $pm['search'], 'state' => $pm['state'], 'before' => $pm['nextBefore']])) ?>">Older members</a><?php endif; ?>
<section class="pm-panel" aria-labelledby="pm-add"><h2 id="pm-add">Add a member</h2><p class="pm-caption">Use a name you recognize. This does not create an email account or send an invitation.</p>
<form method="post" action="<?= e($pmBase) ?>/members"><input type="hidden" name="action" value="create"><?= csrf_input() ?><input type="hidden" name="site_token" value="<?= e($submitted['site_token'] ?? $pm['siteToken']) ?>"><input type="hidden" name="operation" value="<?= e($submitted['operation'] ?? $pmOperation) ?>">
<label class="form-label" for="pm-name">Member name</label><input class="form-control" id="pm-name" name="name" maxlength="120" required value="<?= e($submitted['name'] ?? '') ?>"><div class="pm-actions"><button class="btn btn-primary">Add member</button></div></form></section>
</div>
