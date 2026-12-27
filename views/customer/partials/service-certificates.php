<?php
$certificateDomains = $isWebsiteService ? array_column($service['domains'], null, 'id') : [];
$certificateNow ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
?>
<div class="vstack gap-3" aria-label="Saved certificate records">
    <?php if (!$service['certificates']): ?>
        <p class="text-muted mb-0"><?= $parentId > 0 ? 'No HTTPS certificates are listed for the linked website yet.' : 'No certificates requested yet.' ?></p>
    <?php endif; ?>
    <?php foreach ($service['certificates'] as $certificate): ?>
        <?php
        $certificateId = \App\Services\CustomerSupportGrants::id($certificate['id'] ?? null) ?? 0;
        $certificateDomainId = (int) ($certificate['domain_id'] ?? 0);
        $certificateDomain = $certificateDomains[$certificateDomainId] ?? null;
        $linkedHostname = $certificateDomain['domain_name'] ?? null;
        $savedHostname = $certificate['common_name'] ?? null;
        $hostnameAvailable = is_string($savedHostname) && $savedHostname !== '';
        $hostnameMismatch = is_string($linkedHostname) && $linkedHostname !== ''
            && !\App\Services\CertificateEvidence::matchesHostname($savedHostname, $linkedHostname);
        $certificateStatus = (string) $certificate['status'];
        $provider = $certificate['provider'] ?? null;
        $issuer = \App\Services\CertificateEvidence::issuer($provider);
        $unverifiedActive = $certificateStatus === 'active' && $issuer !== 'issued';
        $rawExpiry = $certificateStatus === 'active' && !$unverifiedActive ? ($certificate['expires_at'] ?? null) : null;
        $expiry = \App\Support\SavedTimestamp::parse($rawExpiry);
        $issued = \App\Support\SavedTimestamp::parse($certificate['issued_at'] ?? null);
        $usableDates = \App\Services\CertificateEvidence::hasUsableDateRange($issued, $expiry, $certificateNow);
        $expired = $usableDates && $expiry !== null && $expiry <= $certificateNow;
        $datesNeedReview = $certificateStatus === 'active' && !$unverifiedActive && $expiry !== null && !$usableDates;
        $expiryUnknown = $certificateStatus === 'active' && $expiry === null;
        $statusLabel = match (true) {
            $hostnameMismatch => $hostnameAvailable ? 'Different hostname' : 'Hostname unavailable',
            $unverifiedActive && $issuer === 'simulated' => 'Simulation only',
            $unverifiedActive => 'Issuer unverified',
            $expired => 'Expired on record',
            $expiryUnknown => 'Expiry unknown',
            $datesNeedReview => 'Dates need review',
            $certificateStatus === 'active' => 'Recorded active',
            default => ucfirst($certificateStatus),
        };
        $statusStyle = $hostnameMismatch ? 'pending'
            : ($expired ? 'failed' : (($expiryUnknown || $unverifiedActive || $datesNeedReview) ? 'pending' : $certificateStatus));
        $recordedFailure = $certificateStatus === 'failed' || !empty($certificate['last_error']);
        // Match the staff near-term saved-record review window without claiming
        // that a renewal job is queued or that the public endpoint serves this record.
        $remainingSeconds = $expiry === null ? 0 : $expiry->getTimestamp() - $certificateNow->getTimestamp();
        $expiresSoon = $certificateStatus === 'active' && !$unverifiedActive && $usableDates
            && \App\Services\CertificateEvidence::matchesHostname($savedHostname, $linkedHostname)
            && $remainingSeconds > 0
            && $remainingSeconds <= \App\Services\CertificateExpiryQueue::NEAR_TERM_WINDOW_DAYS * 86400;
        ?>
        <div class="border rounded p-3 bg-white"<?= $certificateId > 0 && $isWebsiteService ? ' id="saved-certificate-' . $certificateId . '" tabindex="-1"' : '' ?>>
            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                <div>
                    <h3 class="h6 text-break mb-0"><?= e($hostnameAvailable ? $savedHostname : 'Unnamed certificate') ?></h3>
                    <div class="small text-muted text-break">Provider: <?= e(is_string($provider) && $provider !== '' ? $provider : 'Not recorded') ?></div>
                </div>
                <span class="<?= e(status_class($statusStyle)) ?>"><?= e($statusLabel) ?></span>
            </div>
            <?php if ($certificateStatus === 'active' && !$hostnameMismatch && !$unverifiedActive && !$datesNeedReview && $issued !== null && $issued <= $certificateNow): ?>
                <div class="small text-muted">Issued: <?= e((string) $certificate['issued_at']) ?></div>
            <?php endif; ?>
            <?php if ($hostnameMismatch): ?>
                <p class="small mb-1"><?= $hostnameAvailable ? 'The saved certificate name differs from the connected domain.' : 'No certificate hostname is saved.' ?>
                    This record is not evidence for the current domain.</p>
                <a class="btn btn-outline-secondary d-inline-block mw-100 text-break mt-1" style="min-height:44px"
                   href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= $certificateDomainId ?>">Review current domain</a>
            <?php elseif ($unverifiedActive): ?>
                <p class="small mb-1">This saved record does not establish real issuance or verify live HTTPS.</p>
            <?php elseif ($expiryUnknown): ?>
                <p class="small mb-1">No usable expiration date is saved. This record does not verify live HTTPS.</p>
            <?php elseif ($datesNeedReview): ?>
                <p class="small mb-1">The saved certificate dates need review. This record does not verify live HTTPS.</p>
            <?php elseif (is_string($rawExpiry) && $rawExpiry !== ''): ?>
                <div class="small text-muted"><?= $expired ? 'Recorded expiry:' : 'Expires:' ?> <?= e($rawExpiry) ?></div>
            <?php endif; ?>
            <?php if ($expiresSoon): ?>
                <section class="alert alert-warning mt-2 mb-2 p-3" aria-label="Recorded expiry review">
                    <strong><?= $remainingSeconds < 86400 ? 'Less than 24 hours until the saved expiry'
                        : 'Within ' . (int) ceil($remainingSeconds / 86400) . ' ' . ($remainingSeconds === 86400 ? 'day' : 'days') . ' of the saved expiry' ?></strong>
                    <p class="small mb-0 mt-1">This is based on the saved certificate dates. It does not verify live HTTPS or confirm that renewal is scheduled.</p>
                </section>
            <?php endif; ?>
            <?php if (!$hostnameMismatch && $expired): ?>
                <p class="small mb-1">The saved certificate has expired. This does not tell you which certificate your website serves now. Check the public site and stop if your browser shows a security warning.</p>
            <?php endif; ?>
            <?php if (!$hostnameMismatch && $recordedFailure): ?>
                <p class="small text-danger mb-1"><?= $certificateStatus === 'failed'
                    ? 'This certificate request did not complete.'
                    : 'The last certificate update did not complete. This record does not verify live HTTPS.' ?></p>
            <?php endif; ?>
            <?php if (!$hostnameMismatch && ($expired || $recordedFailure || $expiresSoon)): ?>
                <p class="small mb-1">If you contact support, include this domain<?= $certificateId > 0 ? ' and certificate #' . $certificateId : '' ?>.</p>
                <?php if ($certificateDomainId > 0 && $certificateDomain !== null): ?>
                    <a class="btn btn-outline-secondary d-inline-block mw-100 text-break mt-1" style="min-height:44px"
                       href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= $certificateDomainId ?>">Review DNS for <?= e($certificateDomain['domain_name']) ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
