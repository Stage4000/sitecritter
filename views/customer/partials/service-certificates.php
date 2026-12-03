<?php
$certificateDomains = $isWebsiteService ? array_column($service['domains'], null, 'id') : [];
$certificateNow = new DateTimeImmutable('now', new DateTimeZone('UTC'));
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
        $rawExpiry = $certificate['expires_at'] ?? null;
        $expiry = null;
        if ($certificateStatus === 'active' && is_string($rawExpiry)
            && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})?$/D', $rawExpiry) === 1) {
            try {
                $parsedExpiry = new DateTimeImmutable($rawExpiry, new DateTimeZone('UTC'));
                if (DateTimeImmutable::getLastErrors() === false) {
                    $expiry = $parsedExpiry;
                }
            } catch (Exception) {
                // An unusable timestamp cannot establish expiry.
            }
        }
        $expired = $expiry !== null && $expiry <= $certificateNow;
        $expiryUnknown = $certificateStatus === 'active' && $expiry === null;
        $statusLabel = match (true) {
            $expired => 'Expired on record',
            $expiryUnknown => 'Expiry unknown',
            $certificateStatus === 'active' => 'Recorded active',
            default => ucfirst($certificateStatus),
        };
        $statusStyle = $expired ? 'failed' : ($expiryUnknown ? 'pending' : $certificateStatus);
        $recordedFailure = $certificateStatus === 'failed' || !empty($certificate['last_error']);
        ?>
        <div class="border rounded p-3 bg-white">
            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                <div>
                    <h3 class="h6 text-break mb-0"><?= e($certificate['common_name']) ?></h3>
                    <div class="small text-muted text-break">Provider: <?= e($certificate['provider']) ?></div>
                </div>
                <span class="<?= e(status_class($statusStyle)) ?>"><?= e($statusLabel) ?></span>
            </div>
            <?php if (!empty($certificate['issued_at'])): ?>
                <div class="small text-muted">Issued: <?= e((string) $certificate['issued_at']) ?></div>
            <?php endif; ?>
            <?php if ($expiryUnknown): ?>
                <p class="small mb-1">No usable expiration date is saved. This record does not verify live HTTPS.</p>
            <?php elseif (is_string($rawExpiry) && $rawExpiry !== ''): ?>
                <div class="small text-muted"><?= $expired ? 'Recorded expiry:' : 'Expires:' ?> <?= e($rawExpiry) ?></div>
            <?php endif; ?>
            <?php if ($expired): ?>
                <p class="small mb-1">The saved certificate has expired. This does not tell you which certificate your website serves now. Check the public site and stop if your browser shows a security warning.</p>
            <?php endif; ?>
            <?php if ($recordedFailure): ?>
                <p class="small text-danger mb-1"><?= $certificateStatus === 'failed'
                    ? 'This certificate request did not complete.'
                    : 'The last certificate update did not complete. This record does not verify live HTTPS.' ?></p>
            <?php endif; ?>
            <?php if ($expired || $recordedFailure): ?>
                <p class="small mb-1">If you contact support, include this domain<?= $certificateId > 0 ? ' and certificate #' . $certificateId : '' ?>.</p>
                <?php if ($certificateDomainId > 0 && $certificateDomain !== null): ?>
                    <a class="btn btn-outline-secondary d-inline-block mw-100 text-break mt-1" style="min-height:44px"
                       href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= $certificateDomainId ?>">Review DNS for <?= e($certificateDomain['domain_name']) ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
