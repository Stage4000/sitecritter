<?php
$certificateDomains = $isWebsiteService ? array_column($service['domains'], null, 'id') : [];
?>
<div class="vstack gap-3" aria-label="Saved certificate records">
    <?php if (!$service['certificates']): ?>
        <p class="text-muted mb-0"><?= $parentId > 0 ? 'No HTTPS certificates are listed for the linked website yet.' : 'No certificates requested yet.' ?></p>
    <?php endif; ?>
    <?php foreach ($service['certificates'] as $certificate): ?>
        <?php
        $certificateId = (int) ($certificate['id'] ?? 0);
        $certificateDomainId = (int) ($certificate['domain_id'] ?? 0);
        $certificateDomain = $certificateDomains[$certificateDomainId] ?? null;
        $certificateStatus = (string) $certificate['status'];
        $recordedFailure = $certificateStatus === 'failed' || !empty($certificate['last_error']);
        ?>
        <div class="border rounded p-3 bg-white">
            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                <div>
                    <h3 class="h6 text-break mb-0"><?= e($certificate['common_name']) ?></h3>
                    <div class="small text-muted text-break">Provider: <?= e($certificate['provider']) ?></div>
                </div>
                <span class="<?= e(status_class($certificateStatus)) ?>"><?= e(ucfirst($certificateStatus)) ?></span>
            </div>
            <?php if (!empty($certificate['issued_at'])): ?>
                <div class="small text-muted">Issued: <?= e((string) $certificate['issued_at']) ?></div>
            <?php endif; ?>
            <?php if (!empty($certificate['expires_at'])): ?>
                <div class="small text-muted">Expires: <?= e((string) $certificate['expires_at']) ?></div>
            <?php endif; ?>
            <?php if ($recordedFailure): ?>
                <p class="small text-danger mb-1"><?= $certificateStatus === 'failed'
                    ? 'This certificate request did not complete.'
                    : 'The last certificate update did not complete. This record does not verify live HTTPS.' ?></p>
                <p class="small mb-1">If you contact support, include this domain<?= $certificateId > 0 ? ' and certificate #' . $certificateId : '' ?>.</p>
                <?php if ($certificateDomainId > 0 && $certificateDomain !== null): ?>
                    <a class="btn btn-outline-secondary d-inline-block mw-100 text-break mt-1" style="min-height:44px"
                       href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= $certificateDomainId ?>">Review DNS for <?= e($certificateDomain['domain_name']) ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
