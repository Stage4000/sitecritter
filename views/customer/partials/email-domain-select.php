<?php
$primaryEmailDomains = array_values(array_filter($service['domains'], static fn (array $domain): bool =>
    in_array($domain['is_primary'] ?? null, [1, '1', true], true)));
$primaryEmailDomainId = count($primaryEmailDomains) === 1 ? (int) $primaryEmailDomains[0]['id'] : null;
?>
<label class="form-label" for="<?= e($emailDomainField) ?>">Domain</label>
<select class="form-select" id="<?= e($emailDomainField) ?>" name="domain_id" required>
    <?php if ($primaryEmailDomainId === null): ?>
        <option value="" selected disabled>Choose a domain</option>
    <?php endif; ?>
    <?php foreach ($service['domains'] as $emailDomain): ?>
        <?php $isSavedPrimary = (int) $emailDomain['id'] === $primaryEmailDomainId; ?>
        <option value="<?= (int) $emailDomain['id'] ?>"<?= $isSavedPrimary ? ' selected' : '' ?>><?= e($emailDomain['domain_name']) ?><?= $isSavedPrimary ? ' (primary)' : '' ?></option>
    <?php endforeach; ?>
</select>
<?php $fixedEmailDomain = count($service['domains']) === 1 && $primaryEmailDomainId !== null; ?>
<small class="form-text" data-mail-domain-name aria-hidden="true"<?= $fixedEmailDomain ? '' : ' hidden' ?>>
    <bdi><?= $fixedEmailDomain ? e($primaryEmailDomains[0]['domain_name']) : '' ?></bdi>
</small>
