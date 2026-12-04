<p class="pm-caption"><?= $pmResource['kind'] === 'page' ? 'Private page' : 'Standalone PDF' ?><?php if ($pmResource['kind'] === 'page'): ?> · Publication <?= (int) $pmResource['generation'] ?> · Saved revision <?= (int) $pmResource['publicationRevision'] ?><?php endif; ?></p>
<h3><?= e((string) $pmResource['title']) ?></h3>
<?php if ($pmResource['attachment'] !== null): ?><p>Includes PDF: <?= e((string) $pmResource['attachment']['label']) ?> <span class="text-body-secondary">(through this page)</span></p><?php endif; ?>
<?php if (isset($pmResource['grant']) && $pmResource['grant'] !== null): ?>
    <p class="pm-caption"><?php if ($pmResource['state'] === 'active'): ?><?= $pmResource['grant']['expiresAt'] === null ? 'Until removed' : 'Ends ' . e(gmdate('M j, Y H:i', (int) $pmResource['grant']['expiresAt'])) . ' UTC' ?><?php else: ?><?= e(match ($pmResource['state']) { 'expired' => 'Access expired', 'revoked' => 'Access removed', 'historical' => 'Previous publication — access does not carry forward', 'member_removed' => 'Member removed', default => 'No current access' }) ?><?php endif; ?></p>
<?php endif; ?>
