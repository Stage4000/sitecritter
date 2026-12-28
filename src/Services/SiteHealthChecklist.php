<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\SavedTimestamp;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Read-only interpretation of the already tenant-scoped service detail. No probes or writes.
 * @psalm-api Used by the customer launch checklist.
 */
final class SiteHealthChecklist
{
    private const CUSTOM_COVERAGE = 'SiteCritter backups do not protect this custom website’s files, uploads, or application database.';
    // For read models using services AS s. Keep notes and parent IDs out of limited staff projections.
    public const RECORDED_HOLD_SQL = "(s.service_type = 'website_hosting' AND s.status IN ('active','runtime_ready')
        AND (s.parent_hold_service_id IS NOT NULL OR TRIM(COALESCE(s.suspension_reason, '')) <> ''))";

    private const DELIVERY_HOLD_STATUSES = ['suspending', 'suspended', 'on_hold', 'reactivating'];

    /** @param array<mixed> $service
     * @return list<array<string, string|null>>
     */
    public function checks(
        array $service,
        ?DateTimeImmutable $now = null,
        string|int|null $managedRenewalWindow = null,
        ?BuilderLaunchSelection $builderSelection = null,
    ): array {
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $base = '/services/' . (int) $service['id'];
        $savedDomains = (array) ($service['domains'] ?? []);
        $primaryDomains = $this->primaryDomains($savedDomains);
        $ambiguousPrimary = count($primaryDomains) > 1;
        $domain = count($primaryDomains) === 1 ? $primaryDomains[0] : null;
        $domainId = CustomerSupportGrants::id($domain['id'] ?? null);
        $exactWebsiteRecord = ($service['service_type'] ?? null) === 'website_hosting';
        $domainAnchor = match (true) {
            $savedDomains === [] => '#primary-domain',
            $exactWebsiteRecord && $domainId !== null => '#connected-domain-' . $domainId,
            default => '#domains',
        };
        $checked = $this->time($domain['delegation_checked_at'] ?? null, $now);
        $dnsState = $ambiguousPrimary ? 'pending' : 'unknown';
        $dnsText = match (true) {
            $ambiguousPrimary => 'More than one primary domain is recorded. Review your connected domains before relying on DNS or HTTPS records.',
            $savedDomains === [] => 'No domain is connected yet. Open domain setup to connect a domain you already own or review registration options.',
            default => 'Domains are listed, but no primary domain is on record. Review your connected domains first.',
        };
        if ($domain !== null) {
            $dnsText = 'No usable delegation check time is recorded. Review the domain and run its check when ready.';
            if ($checked !== null) {
                $hasError = DomainDelegationPolicy::savedCheckFailed($domain['delegation_error'] ?? null);
                $stale = $this->stale($checked, $now, 86400);
                $dnsState = match (true) {
                    $stale => 'stale',
                    $hasError => 'pending',
                    default => 'unknown',
                };
                $dnsText = match (true) {
                    $hasError => 'The last delegation check did not confirm the expected nameservers.',
                    in_array($domain['status'] ?? '', ['dns_ready', 'ssl_active', 'active'], true)
                        => 'The last lookup returned the expected nameservers. It did not verify your registrar settings or check every nameserver directly.',
                    default => 'A saved delegation check is available.',
                };
                if ($stale) {
                    $dnsText .= ' The check is over 24 hours old. Review the domain and check again when ready.';
                } elseif ($hasError) {
                    $dnsText .= ' Review the domain instructions before checking again.';
                }
            }
        }
        $dnsSummary = match (true) {
            $savedDomains === [] => 'No connected domain',
            $domain === null => 'Primary domain unclear',
            $checked === null => 'No dated DNS check',
            default => 'Checked ' . $this->age($checked, $now),
        };
        $checks = [$this->check($now, 'Domain and DNS', $dnsState, $dnsText, $dnsSummary,
            $savedDomains === [] ? 'Connect a domain' : 'Review domain setup',
            $base . $domainAnchor, $checked, 'Last delegation check')];

        $certificates = array_values(array_filter((array) ($service['certificates'] ?? []), static fn (mixed $c): bool =>
            $domainId !== null && is_array($c) && CustomerSupportGrants::id($c['domain_id'] ?? null) === $domainId));
        $certificate = $certificates[0] ?? [];
        $mismatchedHostname = $exactWebsiteRecord && $certificate !== []
            && !CertificateEvidence::matchesHostname($certificate['common_name'] ?? null, $domain['domain_name'] ?? null);
        $issuer = CertificateEvidence::issuer($certificate['provider'] ?? null);
        $issued = $issuer === 'issued' ? $this->time($certificate['issued_at'] ?? null, $now) : null;
        $expires = $issuer === 'issued' ? SavedTimestamp::parse($certificate['expires_at'] ?? null) : null;
        $usableDates = CertificateEvidence::hasUsableDateRange($issued, $expires, $now);
        $sslState = 'unknown';
        $needsPrimaryForHttps = $exactWebsiteRecord && $domain === null;
        $sslAction = $needsPrimaryForHttps
            ? ($savedDomains === [] ? 'Set up a domain for HTTPS' : 'Review the primary domain for HTTPS')
            : 'Review SSL details';
        $sslText = match (true) {
            $ambiguousPrimary => 'HTTPS records are not shown here until there is a single primary domain. This does not mean HTTPS is down.',
            $needsPrimaryForHttps => ($savedDomains === []
                ? 'Connect a domain before reviewing saved HTTPS records.'
                : 'Choose one primary domain before reviewing saved HTTPS records.') . ' This does not mean HTTPS is down.',
            default => 'No verified live HTTPS connection is available. Review the certificate for your primary domain.',
        };
        if ($mismatchedHostname) {
            $sslText = 'The saved certificate does not match the current primary domain. Review HTTPS details before sharing this website.';
            $issued = null;
        } elseif (($certificate['status'] ?? '') === 'failed' || !empty($certificate['last_error']) || ($usableDates && $expires !== null && $expires <= $now)) {
            $sslState = 'failed';
            $sslText = 'The certificate record reports a failure or an expired certificate. Review SSL details before relying on HTTPS.';
        } elseif (($certificate['status'] ?? '') === 'pending') {
            $sslState = 'pending';
            $sslText = 'A certificate request is pending. Issuance does not confirm that the public website is serving HTTPS.';
        } elseif (($certificate['status'] ?? '') === 'active' && $issuer === 'simulated') {
            $sslText = 'Only a simulated certificate is on record. This is not evidence of real issuance or live HTTPS.';
        } elseif (($certificate['status'] ?? '') === 'active' && $issuer === 'unknown') {
            $sslText = 'The saved record does not identify a supported certificate issuer. Live HTTPS has not been verified.';
        } elseif ($exactWebsiteRecord && ($certificate['status'] ?? null) === 'active' && !$usableDates) {
            $sslText = 'The saved certificate dates need review. This record does not verify live HTTPS.';
            $issued = null;
        } elseif ($exactWebsiteRecord && ($certificate['status'] ?? null) === 'active'
            && $expires !== null && $usableDates
            && $expires <= $now->setTimezone(new DateTimeZone('UTC'))->modify('+' . CertificateExpiryQueue::REVIEW_WINDOW_DAYS . ' days')) {
            $sslText = 'The saved certificate for your primary domain expires on '
                . $expires->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i') . ' UTC. ';
            $held = $this->deliveryHeld($service);
            // The renewal sweep requires both a prepared hosting service and a ready domain.
            $candidate = $managedRenewalWindow !== null && ($service['service_type'] ?? null) === 'website_hosting'
                && in_array($service['status'] ?? null, ['active', 'runtime_ready'], true) && !$held;
            $domainReady = in_array($domain['status'] ?? null, ['dns_ready', 'ssl_active'], true);
            $managed = $candidate && $domainReady;
            $lastDay = $expires->getTimestamp() - $now->getTimestamp() <= 86400;
            if ($managedRenewalWindow !== null && $managed && !$lastDay) {
                $due = (new CertificateRenewalPolicy())->shouldQueueRenewal($certificate, $now, $managedRenewalWindow);
                $sslState = 'recorded';
                $sslAction = 'View saved certificate';
                $sslText .= $due
                    ? 'The configured automatic renewal window is open. A replacement has not been confirmed on this screen.'
                    : 'The configured automatic renewal window has not opened yet.';
            } else {
                $sslState = 'expiring soon';
                $sslAction = 'Review certificate renewal';
                $sslText .= match (true) {
                    $managed => 'One day or less remains on the saved certificate. Check its renewal or ask support for help.',
                    $held => 'Website delivery is on hold. Review this certificate before relying on automatic renewal.',
                    $candidate && !$domainReady => 'Review the primary domain setup before relying on automatic renewal.',
                    default => 'Review its renewal before sharing the site.',
                };
            }
            $sslText .= ' This does not verify the certificate currently served to visitors.';
        } elseif ($issued !== null) {
            $sslState = $this->stale($issued, $now, 86400) ? 'stale' : 'unknown';
            $sslText = 'Certificate issuance is recorded. A live HTTPS connection has not been verified.';
        }
        $certificateId = CustomerSupportGrants::id($certificate['id'] ?? null);
        $certificateAnchor = match (true) {
            $needsPrimaryForHttps => $domainAnchor,
            $exactWebsiteRecord && !$mismatchedHostname && $certificateId !== null => '#saved-certificate-' . $certificateId,
            default => '#ssl',
        };
        $sslSummary = match (true) {
            $domainId === null => 'Primary domain needed',
            $certificate === [] => 'No saved certificate',
            $mismatchedHostname => 'Different hostname',
            $sslState === 'pending' => 'Request in progress',
            $issuer === 'simulated' => 'Simulation only',
            $issued !== null => 'Issued ' . $this->age($issued, $now),
            default => 'No usable issue date',
        };
        $checks[] = $this->check($now, 'HTTPS', $sslState, $sslText, $sslSummary,
            $sslAction, $base . $certificateAnchor, $issued, 'Certificate issued');

        $website = is_array($service['website'] ?? null) ? $service['website'] : [];
        // Saved content ownership does not depend on the current plan's Builder access.
        $builderOwnsWebsite = $this->builderOwnsWebsite($website);
        $recordedRawHosting = $exactWebsiteRecord && !$builderOwnsWebsite
            && ServiceActivity::hasRawPrepayment($service);
        $preparedRawHosting = $recordedRawHosting && ($service['status'] ?? null) === 'runtime_ready';
        $customHosting = $exactWebsiteRecord && !$builderOwnsWebsite
            && ($website !== [] || ($service['status'] ?? null) === 'active' || $recordedRawHosting);
        if ($this->deliveryHeld($service)) {
            $checks[] = $this->check($now, 'Website delivery', 'on hold',
                'This website is on hold or still returning from a hold. Earlier publication or HTTPS records do not confirm it is available now.',
                'Delivery paused', 'Review website status', $base . '#website');
        } elseif ($preparedRawHosting) {
            $checks[] = $this->check($now, 'Website delivery', 'pending',
                'The saved hosting setup is prepared, but the website is not public yet. SiteCritter still needs to verify public access. You do not need to publish in Builder.',
                'Hosting prepared', 'Review hosting setup', $base . '#website');
        } elseif ($customHosting) {
            $deliveryText = $website === []
                ? 'No Builder publication is on record. A custom site does not need Builder. SiteCritter has not verified public delivery here.'
                : 'This website is managed outside Builder. SiteCritter has not verified public delivery here. Review your hosting setup; you do not need to publish in Builder.';
            $checks[] = $this->check($now, 'Website delivery', 'unknown', $deliveryText,
                'Managed outside Builder', 'Review hosting setup', $base . '#website');
        } else {
            $published = $this->time($website['published_at'] ?? null, $now);
            $status = is_string($website['publish_status'] ?? null) ? $website['publish_status'] : '';
            $publishState = match ($status) {
                'draft', 'publishing', 'queued' => 'pending',
                'failed' => 'failed',
                'unpublished' => 'withdrawn',
                default => 'unknown',
            };
            $publishText = match ($status) {
                'published' => 'A publication is on record. This does not confirm whether visitors see your selected release. Check the saved website details.',
                'draft' => 'This website is saved as a draft. Review its content before choosing whether to publish.',
                'publishing', 'queued' => 'Publication is recorded as pending. Review website details for its outcome.',
                'failed' => 'The saved publication reports a failure. Review website details before trying again.',
                'unpublished' => 'The saved publication was withdrawn. Review website details when you are ready to publish again.',
                default => 'No usable publication record is available. Review website details to understand how this site is hosted.',
            };
            if ($status === 'published' && $published !== null && $this->stale($published, $now, 86400)) {
                $publishState = 'stale';
            }
            $action = 'Review website details';
            $destination = $base . '#website';
            if (BuilderEnrollmentPolicy::allows($service) && in_array($status, ['draft', 'failed', 'unpublished'], true)) {
                $action = 'Review pages in Builder';
                $destination = $base . '/builder#builder-pages';
                if ($status === 'failed') {
                    $publishText = 'The saved publication reports a failure. Open Builder to review the pages and their quality checks before trying again.';
                }
            }
            $publicationTimeLabel = $status === 'unpublished' ? 'Withdrawal recorded' : 'Publication recorded';
            $publicationSummary = match ($status) {
                'draft' => 'Draft in Builder',
                'publishing', 'queued' => 'Waiting for a result',
                'failed' => 'Review the last attempt',
                'unpublished' => $published === null ? 'Withdrawn' : 'Withdrawn ' . $this->age($published, $now),
                'published' => $published === null ? 'Saved publication' : 'Saved ' . $this->age($published, $now),
                default => 'No publication details',
            };
            if ($published !== null && $builderSelection?->matches($service)) {
                $count = $builderSelection->selected;
                $selectionCheck = $this->check($now, 'Builder selection', $publishState === 'stale' ? 'stale' : 'recorded',
                    'Builder recorded your selection. Saving a draft won’t replace it. Check public access separately to see what visitors can reach.',
                    $count . ($count === 1 ? ' page selected' : ' pages selected'),
                    'Review saved pages', $base . '/builder/releases#release-saved-pages', $published, 'Selected');
                $selectionCheck['draft_differences'] = $builderSelection->differences();
                $checks[] = $selectionCheck;
            } else {
                $checks[] = $this->check($now, 'Publish state', $publishState, $publishText, $publicationSummary,
                    $action, $destination, $published, $publicationTimeLabel);
            }
        }

        $backups = (array) ($service['backups'] ?? []);
        /** @var mixed $firstBackup */
        $firstBackup = $backups[0] ?? null;
        $latest = is_array($firstBackup) ? $firstBackup : [];
        $completed = null;
        $completedBackupId = null;
        $metadataRecorded = false;
        $recordedCoverage = null;
        $lastUsableId = null;
        $lastUsableAt = null;
        $latestIsUsable = false;
        $latestCompletedAt = ($latest['status'] ?? null) === 'completed'
            ? BackupRecoveryScope::savedBackupCompletion($latest['created_at'] ?? null, $latest['completed_at'] ?? null, $now)
            : null;
        foreach ($backups as $index => $backup) {
            if (!is_array($backup) || ($backup['status'] ?? '') !== 'completed') { continue; }
            $at = BackupRecoveryScope::savedBackupCompletion($backup['created_at'] ?? null, $backup['completed_at'] ?? null, $now);
            if ($at === null) { continue; }
            $id = CustomerSupportGrants::id($backup['id'] ?? null);
            /** @var mixed $path */
            $path = $backup['storage_path'] ?? null;
            /** @var mixed $summary */
            $summary = $backup['content_summary'] ?? [];
            $coverageOnRecord = BackupRecoveryScope::recordedCoverage($summary);
            /** @var mixed $integrity */
            $integrity = is_array($summary) ? ($summary['integrity'] ?? null) : null;
            /** @var mixed $size */
            $size = $backup['size_bytes'] ?? null;
            // The database count and the digest receipt must describe the same
            // nonempty file. Either alone is only an incomplete saved record.
            $hasMetadata = is_string($path) && trim($path) !== '' && is_array($summary)
                && ($coverageOnRecord === 'checked' || ($coverageOnRecord === 'builder'
                    && ($summary['has_website'] ?? false) === true))
                && BackupSnapshotIntegrity::isVerifiable($integrity) && $integrity['size_bytes'] > 0
                && (is_int($size) || is_string($size)) && (string) $size === (string) $integrity['size_bytes'];
            // A completed newest request owns its own status, scope and link,
            // even when an older request finished later after a retry.
            if ($index === 0 || ($latestCompletedAt === null && ($completed === null || $at > $completed))) {
                $completed = $at;
                $completedBackupId = $id;
                $recordedCoverage = $coverageOnRecord;
                $metadataRecorded = $hasMetadata;
            }
            if ($id !== null && $hasMetadata && empty($backup['last_error'])
                && ($index === 0 || (!$latestIsUsable && ($lastUsableAt === null || $at > $lastUsableAt)))) {
                $latestIsUsable = $index === 0;
                $lastUsableId = $id;
                $lastUsableAt = $at;
            }
        }
        $backupState = match (true) {
            $completed === null, !$metadataRecorded => 'unknown',
            $this->stale($completed, $now, 172800) => 'stale',
            default => 'healthy',
        };
        $backupText = $completed === null ? 'No completed backup with a usable completion time is recorded.' : 'A completed backup is recorded. Its stored files and restore outcome have not been reverified here.';
        if ($completed !== null && !$metadataRecorded) {
            $backupText = 'The completed backup record has incomplete storage, website coverage or checksum details. Review backups before relying on it.';
        }
        $backupReference = $completedBackupId;
        if (($latest['status'] ?? '') === 'failed' || !empty($latest['last_error'])) {
            $backupReference = CustomerSupportGrants::id($latest['id'] ?? null);
            $backupState = 'failed';
            $backupText = 'The latest backup reports a failure. Review backups, including any earlier completed copy.';
        } elseif (in_array($latest['status'] ?? '', ['queued', 'running', 'pending'], true)) {
            $backupReference = CustomerSupportGrants::id($latest['id'] ?? null);
            $backupState = 'pending';
            $backupText = 'The latest backup is pending. Review backups for its outcome; an earlier copy may still be available.';
        } elseif (($latest['status'] ?? '') !== 'completed') {
            $backupReference = CustomerSupportGrants::id($latest['id'] ?? null);
            $backupState = 'unknown';
            $backupText = $backups === []
                ? 'No backup is on record. Review backup options before changing your website.'
                : 'The latest backup outcome is unavailable. Review backups and any earlier completed copy.';
        } elseif ($latestCompletedAt === null) {
            $backupReference = CustomerSupportGrants::id($latest['id'] ?? null);
            $backupState = 'unknown';
            $backupText = 'The latest backup is marked completed, but its completion time is unavailable. Review it before relying on it.';
        } elseif ($backupState === 'stale') {
            $backupText = 'The newest backup request completed over 48 hours ago. Review backup coverage and age.';
        }
        $coverage = match ($recordedCoverage) {
            'checked' => BackupRecoveryScope::CHECKED_DESCRIPTION,
            'service' => BackupRecoveryScope::SERVICE_ONLY_DESCRIPTION,
            'builder' => BackupRecoveryScope::DESCRIPTION . ' Coverage also excludes checked releases and their redirect rules.',
            default => 'Confirm the scope of the selected backup before relying on it.',
        };
        if ($customHosting) {
            $coverage = self::CUSTOM_COVERAGE
                . ' Before relying on a backup, confirm you have a separate copy and a way to restore it. ' . $coverage;
            if (!in_array($backupState, ['failed', 'pending'], true)) {
                $backupState = 'not covered';
                $backupReference = null;
            }
        }
        // Use the existing service-scoped exact lookup so the row remains reachable
        // even if newer backups push it off the first page after this checklist is loaded.
        $backupAction = $exactWebsiteRecord && $backupReference !== null ? [
            'Review backup #' . $backupReference,
            $base . '?backup_reference=' . $backupReference . '#backup-record-' . $backupReference,
        ] : ['Review backups', $base . '#backups'];
        $backupSummary = match (true) {
            $customHosting => 'Separate copy needed',
            $backups === [] => 'No backup on record',
            $completed === null => 'No dated completion',
            $latestCompletedAt === null => 'Earlier completion ' . $this->age($completed, $now),
            default => 'Completed ' . $this->age($completed, $now),
        };
        $backupCheck = $this->check($now, 'Backup record and coverage', $backupState, $backupText . ' ' . $coverage,
            $backupSummary, $backupAction[0], $backupAction[1], $completed,
            $latestCompletedAt !== null ? 'Backup completion' : 'Latest completion');
        // Share only fixed scope text, never backup references or failure details.
        $backupCheck['share_coverage'] = $coverage;
        // A queued or failed backup request does not extend coverage to a custom site.
        if ($customHosting) {
            $backupCheck['coverage_notice'] = self::CUSTOM_COVERAGE . ' Keep a separate copy and confirm you can restore it before launch.';
            $backupCheck['share_coverage'] = $backupCheck['coverage_notice'];
        }
        if ($exactWebsiteRecord && !$customHosting && $lastUsableId !== null && $lastUsableId !== $backupReference
            && in_array($backupState, ['failed', 'pending', 'unknown'], true)) {
            $backupCheck['earlier_copy_label'] = 'Review earlier completed backup #' . $lastUsableId;
            $backupCheck['earlier_copy_url'] = $base . '?backup_reference=' . $lastUsableId . '#backup-record-' . $lastUsableId;
        }
        if ($exactWebsiteRecord && !$customHosting && $lastUsableId !== null) {
            $restore = $this->latestBackupRestore($service, $lastUsableId);
            if ($restore === null) {
                $backupCheck['restore_detail'] = 'No restore request is recorded for backup #' . $lastUsableId . '.';
            } else {
                $outcome = match ($restore['status']) {
                    'queued' => 'is queued',
                    'running' => 'is running',
                    'completed' => 'is recorded as completed',
                    'failed' => 'failed',
                    'cancelled' => 'was withdrawn',
                    default => 'has no usable saved status',
                };
                $backupCheck['restore_detail'] = 'The latest restore request for backup #' . $lastUsableId . ' ' . $outcome . '.';
                $backupCheck['restore_label'] = 'Review restore request #' . $restore['id'];
                $backupCheck['restore_url'] = $base . '?restore_reference=' . $restore['id'] . '#restore-request-' . $restore['id'];
            }
        }
        $checks[] = $backupCheck;
        return $checks;
    }

    /** @param array<mixed> $service
     * @return array{id:int,status:string}|null
     */
    private function latestBackupRestore(array $service, int $backupId): ?array
    {
        $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
        $history = is_array($service['backup_restores'] ?? null) ? $service['backup_restores'] : [];
        $latest = null;
        foreach ($history as $entry) {
            if (!is_array($entry) || $serviceId === null
                || CustomerSupportGrants::id($entry['service_id'] ?? null) !== $serviceId
                || CustomerSupportGrants::id($entry['backup_id'] ?? null) !== $backupId) {
                continue;
            }
            $id = CustomerSupportGrants::id($entry['id'] ?? null);
            if ($id === null || ($latest !== null && $id <= $latest['id'])) {
                continue;
            }
            $latest = ['id' => $id, 'status' => is_string($entry['status'] ?? null) ? $entry['status'] : ''];
        }

        return $latest;
    }

    /**
     * @param array<mixed> $domains
     * @return list<array<mixed>>
     */
    private function primaryDomains(array $domains): array
    {
        return array_values(array_filter($domains, static fn (mixed $domain): bool =>
            is_array($domain) && in_array($domain['is_primary'] ?? null, [1, '1', true], true)));
    }

    /**
     * Hosting status for labels and filters only. Preserve separate draft and tool permissions.
     * @param array<mixed> $service
     * @psalm-api
     */
    public function displayStatus(array $service): string
    {
        $status = (string) ($service['status'] ?? '');
        return in_array($status, ['active', 'runtime_ready'], true) && $this->deliveryHeld($service)
            ? 'on_hold' : $status;
    }

    /** @param array<mixed> $service */
    public function websiteSetupFailed(array $service): bool
    {
        return in_array($service['status'] ?? null, ['failed', 'provisioning_failed', 'activation_failed'], true);
    }

    /**
     * Guide the first connection only. Saved records must remain easy to review during a hold.
     * @param array<mixed> $service
     * @psalm-api Used by the dashboard and website setup views.
     */
    public function deferDomainSetup(array $service, bool $hasSavedDomains): bool
    {
        return !$hasSavedDomains && ($this->websiteSetupFailed($service) || $this->deliveryHeld($service)
            || in_array($service['status'] ?? null, ['pending', 'awaiting_payment', 'queued', 'provisioning'], true));
    }

    /**
     * A lifecycle hold takes precedence over older publication or certificate evidence.
     * @param array<mixed> $service
     * @psalm-api Used by the read-only Site Health template.
     */
    public function deliveryHeld(array $service): bool
    {
        // Match the persisted connection check: SQL TRIM removes ordinary spaces only.
        return ($service['service_type'] ?? null) === 'website_hosting'
            && (in_array($service['status'] ?? null, self::DELIVERY_HOLD_STATUSES, true)
                || !empty($service['recorded_website_hold'])
                || !empty($service['parent_hold_service_id'])
                || (is_string($service['suspension_reason'] ?? null)
                    ? trim($service['suspension_reason'], ' ') !== ''
                    : ($service['suspension_reason'] ?? null) !== null));
    }

    /**
     * One unambiguous, canonical hostname is required both for the check workspace
     * and for any shortcut or result shown here. DNS readiness is a separate step.
     * @param array<mixed> $service
     * @return array{domainId:int,hostname:string,dnsReady:bool}|null
     */
    public function connectionTarget(array $service): ?array
    {
        $primary = $this->primaryDomains((array) ($service['domains'] ?? []));
        if (count($primary) !== 1) {
            return null;
        }
        $domain = $primary[0];
        $id = CustomerSupportGrants::id($domain['id'] ?? null);
        $host = $domain['domain_name'] ?? null;
        if ($id === null || !is_string($host)) {
            return null;
        }
        try {
            // A saved hostname must already be canonical; never normalize an
            // arbitrary URL, a port, a path, or user information into a link.
            if ((new RegistrarDomainPolicy())->assertValidDomain($host) !== $host) {
                return null;
            }
        } catch (\RuntimeException) {
            return null;
        }
        return [
            'domainId' => $id,
            'hostname' => $host,
            'dnsReady' => !DomainDelegationPolicy::savedCheckFailed($domain['delegation_error'] ?? null)
                && in_array($domain['status'] ?? null, ['dns_ready', 'ssl_active', 'active'], true),
        ];
    }

    /** @param array<mixed> $service */
    public function savedPublicAddress(array $service, ?DateTimeImmutable $now = null): ?string
    {
        $website = is_array($service['website'] ?? null) ? $service['website'] : [];
        if (($service['service_type'] ?? null) !== 'website_hosting' || ($service['status'] ?? null) !== 'active'
            || $this->deliveryHeld($service) || ($this->builderOwnsWebsite($website) && ($website['publish_status'] ?? null) !== 'published')) {
            return null;
        }

        $target = $this->connectionTarget($service);
        if ($target === null || !$target['dnsReady']) {
            return null;
        }
        $id = $target['domainId'];
        $host = $target['hostname'];
        $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        foreach ((array) ($service['certificates'] ?? []) as $certificate) {
            if (!is_array($certificate) || CustomerSupportGrants::id($certificate['domain_id'] ?? null) !== $id) {
                continue;
            }
            $issued = SavedTimestamp::parse($certificate['issued_at'] ?? null);
            $expiration = SavedTimestamp::parse($certificate['expires_at'] ?? null);
            if (($certificate['status'] ?? null) === 'active' && empty($certificate['last_error'])
                && ($certificate['common_name'] ?? null) === $host
                && CertificateEvidence::issuer($certificate['provider'] ?? null) === 'issued'
                && $expiration !== null && $expiration > $now
                && CertificateEvidence::hasUsableDateRange($issued, $expiration, $now)) {
                // The first same-domain record is the most recent. This
                // indicates saved evidence, not that public HTTPS is working.
                return 'https://' . $host . '/';
            }
            return null;
        }
        return null;
    }

    /**
     * A recent failure or observed certificate expiry overrides the manual visit shortcut only for the same primary domain.
     * @psalm-api Launch checklist view entry point.
     * @param array<mixed> $service
     * @param array<string,mixed>|null $observation
     */
    public function savedAddressHasRecentFailure(array $service, ?array $observation): bool
    {
        if ($observation === null || ($observation['stale'] ?? null) !== false
            || ($observation['verificationExpired'] ?? false) === true
            || (($observation['dns'] ?? null) !== 'failed' && ($observation['tls'] ?? null) !== 'failed'
                && !(($observation['tls'] ?? null) === 'passed' && ($observation['observedCertificateExpired'] ?? false) === true))) {
            return false;
        }
        return $this->matchesPrimaryDomain($service, $observation);
    }

    /**
     * A domain can change between loading the overview and reading the saved check.
     * Bind all check labels and actions to the same primary record as the overview.
     * @param array<mixed> $service
     * @param array<string,mixed> $observation
     */
    public function matchesPrimaryDomain(array $service, array $observation): bool
    {
        $target = $this->connectionTarget($service);

        return $target !== null && ($observation['domainId'] ?? null) === $target['domainId']
            && ($observation['hostname'] ?? null) === $target['hostname'];
    }

    /**
     * Offer one path forward when no failure, hold or time-sensitive record takes
     * priority. Missing evidence calls for guidance, never an invented failure.
     *
     * @param array<mixed> $service
     * @param array<string,mixed>|null $observation
     * @return array{title:string,description:string,action_label:string,action_url:string}|null
     * @psalm-api Called by the launch checklist view.
     */
    public function suggestedStep(array $service, ?array $observation): ?array
    {
        $serviceId = CustomerSupportGrants::id($service['id'] ?? null);
        if ($serviceId === null || ($service['service_type'] ?? null) !== 'website_hosting' || $this->deliveryHeld($service)) {
            return null;
        }
        $base = '/services/' . $serviceId;
        if (!in_array($service['status'] ?? null, ['runtime_ready', 'active'], true)) {
            return [
                'title' => 'Start with your hosting setup',
                'description' => 'Check the service status before setting up your website address.',
                'action_label' => 'See hosting progress', 'action_url' => $base . '#website',
            ];
        }

        $domains = (array) ($service['domains'] ?? []);
        if ($domains === []) {
            return [
                'title' => 'Start with your website address',
                'description' => 'Connect a domain you own or look for a new one. You can review the options before making a change.',
                'action_label' => 'Open domain setup', 'action_url' => $base . '#primary-domain',
            ];
        }
        $target = $this->connectionTarget($service);
        if ($target === null) {
            return [
                'title' => 'Find your primary address',
                'description' => 'One valid domain must be marked primary to match DNS and HTTPS records to your website.',
                'action_label' => 'See connected domains', 'action_url' => $base . '#domains',
            ];
        }

        if (!$target['dnsReady']) {
            return [
                'title' => 'Check where your domain points',
                'description' => 'Compare your domain’s nameservers with the ones listed for this website.',
                'action_label' => 'See domain instructions', 'action_url' => $base . '#connected-domain-' . $target['domainId'],
            ];
        }
        if ($service['status'] !== 'active') {
            return [
                'title' => 'Your hosting is prepared',
                'description' => 'Check the saved setup details. You can check public access after hosting becomes active.',
                'action_label' => 'View hosting progress', 'action_url' => $base . '#website',
            ];
        }

        $canCheck = ($service['connection_workspace_available'] ?? false) === true && SiteConnectionService::mayOfferCheck($service);
        if ($canCheck) {
            $matched = $observation !== null && $this->matchesPrimaryDomain($service, $observation);
            $reason = match (true) {
                !$matched => 'Review the public DNS, HTTPS and verification file for this address.',
                ($observation['verificationExpired'] ?? false) === true => 'Prepare a new verification file before checking this address again.',
                ($observation['stale'] ?? null) !== false => 'The last check is over 15 minutes old. Get a fresh result before sharing the address.',
                ($observation['tlsExpiryAttention'] ?? false) === true => 'The certificate seen in the saved check needs a new review.',
                ($observation['dns'] ?? null) !== 'passed' => 'Public DNS did not pass in the saved check. Review that result before checking HTTPS or the verification file.',
                ($observation['tls'] ?? null) !== 'passed' => 'HTTPS did not pass in the saved check. Review the HTTPS result before checking the verification file.',
                ($observation['content'] ?? null) !== 'passed' => 'The verification file did not pass in the saved check. Review the file address shown in connection checks and try again when ready.',
                default => null,
            };
            if ($reason !== null) {
                return [
                    'title' => $matched ? 'Refresh the connection check' : 'Check public access',
                    'description' => $reason,
                    'action_label' => 'Open connection checks', 'action_url' => $base . '/connection',
                ];
            }
        }

        if ($this->savedPublicAddress($service) === null) {
            return [
                'title' => 'Review the saved HTTPS details',
                'description' => 'There is no saved HTTPS address to open from here. Review the certificate for your primary domain.',
                'action_label' => 'See certificate details', 'action_url' => $base . '#ssl',
            ];
        }

        return [
            'title' => 'See what visitors see',
            'description' => 'Check that your address opens the right pages and try your menu on a phone.',
            'action_label' => 'See manual checks', 'action_url' => '#site-health-manual-steps',
        ];
    }

    /** @param array<mixed> $website */
    private function builderOwnsWebsite(array $website): bool
    {
        return in_array($website['builder_enrolled'] ?? null, [1, '1', true], true);
    }

    private function time(mixed $value, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $date = SavedTimestamp::parse($value);
        return $date !== null && $date <= $now ? $date : null;
    }

    private function stale(DateTimeImmutable $date, DateTimeImmutable $now, int $seconds): bool
    {
        return $now->getTimestamp() - $date->getTimestamp() > $seconds;
    }

    private function age(DateTimeImmutable $recorded, DateTimeImmutable $now): string
    {
        $seconds = $now->getTimestamp() - $recorded->getTimestamp();
        if ($seconds < 60) {
            return 'less than a minute ago';
        }
        [$count, $unit] = match (true) {
            $seconds < 3600 => [intdiv($seconds, 60), 'minute'],
            $seconds < 86400 => [intdiv($seconds, 3600), 'hour'],
            default => [intdiv($seconds, 86400), 'day'],
        };
        return $count . ' ' . $unit . ($count === 1 ? '' : 's') . ' ago';
    }

    /** @return array<string, string|null> */
    private function check(
        DateTimeImmutable $now,
        string $title,
        string $state,
        string $description,
        string $summary,
        string $action,
        string $url,
        ?DateTimeImmutable $recorded = null,
        string $recordLabel = 'Record time',
    ): array {
        return ['title' => $title, 'state' => $state, 'description' => $description,
            'summary' => $summary,
            // A saved event timestamp does not verify live delivery.
            'verified_at' => '',
            'recorded_at' => $recorded !== null ? $recorded->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') . ' UTC' : '',
            'recorded_age' => $recorded !== null ? $this->age($recorded, $now) : '',
            'record_label' => $recordLabel, 'action_label' => $action, 'action_url' => $url];
    }
}
