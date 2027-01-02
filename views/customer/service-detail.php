<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/service-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$app, $builderSelection, $publicSupportContact, $directSetupRecovery] = $scope('app', 'builderSelection', 'publicSupportContact', 'directSetupRecovery');
    [$activeCertificateRecords, $activity, $activityBase, $activityCategoryInput, $activityLink] = $scope('activeCertificateRecords', 'activity', 'activityBase', 'activityCategoryInput', 'activityLink');
    [$activityPageInput, $amount, $authUser, $backLabel, $backPath] = $scope('activityPageInput', 'amount', 'authUser', 'backLabel', 'backPath');
    [$backup, $backupByRestore, $backupCount, $backupHistory, $backupHistoryPath] = $scope('backup', 'backupByRestore', 'backupCount', 'backupHistory', 'backupHistoryPath');
    [$backupId, $backupLink, $backupLookup, $backupPageInput, $backupReference] = $scope('backupId', 'backupLink', 'backupLookup', 'backupPageInput', 'backupReference');
    [$backupReferenceInput, $backupSearchActive, $backupStatusInput, $backupsWithRestoreRequests, $badgeClass] = $scope('backupReferenceInput', 'backupSearchActive', 'backupStatusInput', 'backupsWithRestoreRequests', 'badgeClass');
    [$canCheckConnection, $canEdit, $canManageForwarders, $canOpenConnection, $canOpenConnectionCheck] = $scope('canCheckConnection', 'canEdit', 'canManageForwarders', 'canOpenConnection', 'canOpenConnectionCheck');
    [$certificate, $certificateDomain, $certificateDomainId, $certificateDomains, $certificateId] = $scope('certificate', 'certificateDomain', 'certificateDomainId', 'certificateDomains', 'certificateId');
    [$certificateNow, $certificateRequests, $certificateStatus, $check, $checkEligible] = $scope('certificateNow', 'certificateRequests', 'certificateStatus', 'check', 'checkEligible');
    [$child, $childService, $completedReference, $connectedDomains, $connection] = $scope('child', 'childService', 'completedReference', 'connectedDomains', 'connection');
    [$connectionChecks, $connectionHeld, $connectionRecordId, $connectionRecordUrl, $connectionUrl] = $scope('connectionChecks', 'connectionHeld', 'connectionRecordId', 'connectionRecordUrl', 'connectionUrl');
    [$copySettings, $datesNeedReview, $description, $destinationLink, $destinationQuery] = $scope('copySettings', 'datesNeedReview', 'description', 'destinationLink', 'destinationQuery');
    [$destinationReview, $directoryAnchor, $directoryFiltered, $directoryForwarder, $directoryKey] = $scope('destinationReview', 'directoryAnchor', 'directoryFiltered', 'directoryForwarder', 'directoryKey');
    [$directoryLabel, $directoryMailbox, $directoryParam, $directoryPath, $directoryQuery] = $scope('directoryLabel', 'directoryMailbox', 'directoryParam', 'directoryPath', 'directoryQuery');
    [$directoryTotal, $dnsExportQuery, $dnsRecordFilter, $dnsSummary, $domain] = $scope('directoryTotal', 'dnsExportQuery', 'dnsRecordFilter', 'dnsSummary', 'domain');
    [$canRecheckDelegation, $domainDelegationFailed, $delegationCheckedAt, $delegationNow] = $scope('canRecheckDelegation', 'domainDelegationFailed', 'delegationCheckedAt', 'delegationNow');
    [$domainSearch, $domain_check_feedback, $duration, $emailActive, $emailDirectory] = $scope('domainSearch', 'domain_check_feedback', 'duration', 'emailActive', 'emailDirectory');
    [$emailDirectoryFilters, $emailDirectoryKind, $emailDomain, $emailDomainField, $emailHeld] = $scope('emailDirectoryFilters', 'emailDirectoryKind', 'emailDomain', 'emailDomainField', 'emailHeld');
    [$entry, $event, $expired, $expiry, $expiryUnknown] = $scope('entry', 'event', 'expired', 'expiry', 'expiryUnknown');
    [$failedConnectionChecks, $failure, $forwarder, $forwarderAction, $forwarderChangesBlocked] = $scope('failedConnectionChecks', 'failure', 'forwarder', 'forwarderAction', 'forwarderChangesBlocked');
    [$forwarderServiceId, $forwarderState, $hasLookup, $hasSavedWebsiteDomains, $healthCheckIndex] = $scope('forwarderServiceId', 'forwarderState', 'hasLookup', 'hasSavedWebsiteDomains', 'healthCheckIndex');
    [$healthChecks, $healthPolicy, $healthSetup, $highest, $historyFiltered] = $scope('healthChecks', 'healthPolicy', 'healthSetup', 'highest', 'historyFiltered');
    [$hostname, $httpsSummary, $id, $inboxAddress, $isEmailService] = $scope('hostname', 'httpsSummary', 'id', 'inboxAddress', 'isEmailService');
    [$isMailboxDirectory, $isSavedPrimary, $isWebsiteService, $issued, $issuer] = $scope('isMailboxDirectory', 'isSavedPrimary', 'isWebsiteService', 'issued', 'issuer');
    [$kind, $label, $latestBackupEntry, $latestCompletedEntry, $latestRestore] = $scope('kind', 'label', 'latestBackupEntry', 'latestCompletedEntry', 'latestRestore');
    [$latestRestoreBackup, $latestRestoreReference, $linkedEmailServices, $linkedForwarding, $localForwarderOptions] = $scope('latestRestoreBackup', 'latestRestoreReference', 'linkedEmailServices', 'linkedForwarding', 'localForwarderOptions');
    [$lookupReference, $mailNotice, $mailNoticeTarget, $mailSetupMailbox, $mailZone] = $scope('lookupReference', 'mailNotice', 'mailNoticeTarget', 'mailSetupMailbox', 'mailZone');
    [$mail_action_feedback, $mailbox, $mailboxBlockReason, $mailboxDomain, $mailboxDomains] = $scope('mail_action_feedback', 'mailbox', 'mailboxBlockReason', 'mailboxDomain', 'mailboxDomains');
    [$mailboxFilters, $mailboxId, $mailboxPageLink, $mailboxState, $mailboxStatusPolicy] = $scope('mailboxFilters', 'mailboxId', 'mailboxPageLink', 'mailboxState', 'mailboxStatusPolicy');
    [$mailboxTarget, $managedRenewalWindow, $manualBackupPending, $manualCoverage, $manualIncludesBuilder] = $scope('mailboxTarget', 'managedRenewalWindow', 'manualBackupPending', 'manualCoverage', 'manualIncludesBuilder');
    [$manual_backup_pending, $match, $message, $nameserver, $newest] = $scope('manual_backup_pending', 'match', 'message', 'nameserver', 'newest');
    [$newestCountByKind, $note, $notice, $number, $observedCertificateExpired] = $scope('newestCountByKind', 'note', 'notice', 'number', 'observedCertificateExpired');
    [$offset, $onboarding, $otherDirectoryFilter, $otherDirectoryParam, $otherDirectoryQuery] = $scope('offset', 'onboarding', 'otherDirectoryFilter', 'otherDirectoryParam', 'otherDirectoryQuery');
    [$page, $pageCount, $pageInput, $pageUrl, $pages] = $scope('page', 'pageCount', 'pageInput', 'pageUrl', 'pages');
    [$params, $parent, $parentId, $parseReference, $pendingRawInvoice] = $scope('params', 'parent', 'parentId', 'parseReference', 'pendingRawInvoice');
    [$perPage, $periodNote, $position, $primaryCertificateIssuer, $primaryCertificateState] = $scope('perPage', 'periodNote', 'position', 'primaryCertificateIssuer', 'primaryCertificateState');
    [$primaryDelegationFailed, $primaryEmailDomainId, $primaryEmailDomains, $primaryTlsDomain, $provider] = $scope('primaryDelegationFailed', 'primaryEmailDomainId', 'primaryEmailDomains', 'primaryTlsDomain', 'provider');
    [$query, $rank, $rawCurrentCoverage, $rawExpiry, $rawPaidCoverage] = $scope('query', 'rank', 'rawCurrentCoverage', 'rawExpiry', 'rawPaidCoverage');
    [$rawPaidPosition, $readinessDetail, $readinessTitle, $recentReference, $record] = $scope('rawPaidPosition', 'readinessDetail', 'readinessTitle', 'recentReference', 'record');
    [$recordId, $recordedFailure, $recordedPageCounts, $reference, $registrarRecordReview] = $scope('recordId', 'recordedFailure', 'recordedPageCounts', 'reference', 'registrarRecordReview');
    [$renewalNotices, $requestedPage, $resolvedRegistrarStatus, $restore, $restoreId] = $scope('renewalNotices', 'requestedPage', 'resolvedRegistrarStatus', 'restore', 'restoreId');
    [$restoreLookup, $restoreOutsideHistory, $restoreReference, $restoreReferenceInput, $restoreSearchActive] = $scope('restoreLookup', 'restoreOutsideHistory', 'restoreReference', 'restoreReferenceInput', 'restoreSearchActive');
    [$restoreStatusLabel, $restoreTarget, $restoresByBackup, $retained, $returnKey] = $scope('restoreStatusLabel', 'restoreTarget', 'restoresByBackup', 'retained', 'returnKey');
    [$returnValue, $reviewFirst, $reviewPriority, $savedAddressBlocked, $savedConnectionObservation] = $scope('returnValue', 'reviewFirst', 'reviewPriority', 'savedAddressBlocked', 'savedConnectionObservation');
    [$savedDnsCount, $savedDnsFilter, $savedForwarderDestinations, $savedMailDnsGuide, $savedMailboxStorage] = $scope('savedDnsCount', 'savedDnsFilter', 'savedForwarderDestinations', 'savedMailDnsGuide', 'savedMailboxStorage');
    [$savedPublicAddress, $savedRegistrarExpiry, $savedStatusFilter, $savedWebsiteDomains, $section] = $scope('savedPublicAddress', 'savedRegistrarExpiry', 'savedStatusFilter', 'savedWebsiteDomains', 'section');
    [$sectionLinks, $selectedBackup, $service, $serviceActivity, $serviceNextStep] = $scope('sectionLinks', 'selectedBackup', 'service', 'serviceActivity', 'serviceNextStep');
    [$settingName, $settingValue, $setupAction, $setupCopy, $setupInvoiceUrl] = $scope('settingName', 'settingValue', 'setupAction', 'setupCopy', 'setupInvoiceUrl');
    [$setupMailbox, $setupMailboxId, $setupStage, $setupStatus, $setupSteps] = $scope('setupMailbox', 'setupMailboxId', 'setupStage', 'setupStatus', 'setupSteps');
    [$setupTitle, $setupUrl, $showSavedBackupDownloads, $showSavedEmailInventory, $showServiceInvoices] = $scope('setupTitle', 'setupUrl', 'showSavedBackupDownloads', 'showSavedEmailInventory', 'showServiceInvoices');
    [$siteContentTools, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('siteContentTools', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $state, $status] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'state', 'status');
    [$statusInput, $statusLabel, $statusOptions, $statusRows, $statusStyle] = $scope('statusInput', 'statusLabel', 'statusOptions', 'statusRows', 'statusStyle');
    [$step, $storageClear, $storageOpen, $storagePath, $storageReview] = $scope('step', 'storageClear', 'storageOpen', 'storagePath', 'storageReview');
    [$storageSample, $storageUrl, $storageWarning, $submission, $success] = $scope('storageSample', 'storageUrl', 'storageWarning', 'submission', 'success');
    [$tlsTarget, $tool, $type, $uncoveredBackup, $unverifiedActive] = $scope('tlsTarget', 'tool', 'type', 'uncoveredBackup', 'unverifiedActive');
    [$usableDates, $usedMiB, $validBackupStatus, $value, $verificationExpired] = $scope('usableDates', 'usedMiB', 'validBackupStatus', 'value', 'verificationExpired');
    [$visibleBackupReferences, $visibleForwarders, $visibleHistoryIds, $visibleMailboxIds, $visibleMailboxes] = $scope('visibleBackupReferences', 'visibleForwarders', 'visibleHistoryIds', 'visibleMailboxIds', 'visibleMailboxes');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection, $year, $zone] = $scope('workspaceProductsIndex', 'workspaceSection', 'year', 'zone');
}
$directSiteVisit = \App\View\SiteNavigationView::isDirectVisit($authUser ?? null);
?><div class="container site-service-overview py-4">
    <?php
        [$backPath, $backLabel] = match ($service['service_type']) {
            'website_hosting' => ['/dashboard#websites', 'Back to websites'],
            'email_service' => ['/dashboard#email', 'Back to email services'],
            default => ['/dashboard', 'Back to dashboard'],
        };
        $isEmailService = $service['service_type'] === 'email_service';
        $emailDirectory = $emailDirectoryFilters ?? \App\Services\EmailDirectorySearch::apply($service, null, null);
        $isWebsiteService = $service['service_type'] === 'website_hosting';
        $savedWebsiteDomains = $isWebsiteService ? array_filter($service['domains'], 'is_array') : [];
        $hasSavedWebsiteDomains = $savedWebsiteDomains !== [];
        $tlsTarget = \App\Services\PrimarySslRequest::primaryRequestTarget($savedWebsiteDomains);
        $primaryTlsDomain = $tlsTarget['domain'];
        $primaryDelegationFailed = \App\Services\DomainDelegationPolicy::savedCheckFailed($primaryTlsDomain['delegation_error'] ?? null);
        $certificateRequests = [];
        $activeCertificateRecords = [];
        if ($isWebsiteService) {
            foreach ($service['certificates'] as $certificate) {
                $certificateDomainId = (int) ($certificate['domain_id'] ?? 0);
                if ($certificateDomainId > 0 && $certificate['status'] === 'active') {
                    $certificateRequests[$certificateDomainId] = 'active';
                    $activeCertificateRecords[$certificateDomainId] ??= $certificate;
                } elseif ($certificateDomainId > 0 && $certificate['status'] === 'pending') {
                    $certificateRequests[$certificateDomainId] ??= 'pending';
                }
            }
        }
        $reviewInboxCount = $isEmailService && (!empty($service['mailbox_allowance_unconfirmed'])
            || !empty($service['mailboxes_incomplete']));
        $emailHeld = $isEmailService && !empty($service['parent_hold_service_id']);
        $emailActive = $isEmailService && !$emailHeld && $service['status'] === 'active';
        $parent = $service['parent_service'] ?? null;
        $parentId = $isEmailService && is_array($parent)
            && (int) ($parent['customer_id'] ?? 0) > 0
            && (int) ($parent['customer_id'] ?? 0) === (int) ($service['customer_id'] ?? 0)
            && ($parent['service_type'] ?? '') === 'website_hosting'
            ? (int) ($parent['id'] ?? 0) : 0;
        $linkedEmailServices = array_values(array_filter($service['child_services'] ?? [], static fn (array $child): bool =>
            ($child['service_type'] ?? null) === 'email_service'
            && (int) ($child['customer_id'] ?? 0) > 0
            && (int) $child['customer_id'] === (int) ($service['customer_id'] ?? 0)
            && (int) ($child['parent_service_id'] ?? 0) === (int) $service['id']
            && (int) ($child['id'] ?? 0) > 0));
        $sectionLinks = $isEmailService
            ? ['business-email' => 'Mailboxes', 'forwarders' => 'Forwarders', 'dns-records' => 'DNS records', 'ssl' => 'SSL certificates']
            : ['website' => 'Website setup', 'primary-domain' => 'Connect a domain', 'domains' => 'Connected domains',
                'dns-records' => 'DNS records', 'ssl' => 'SSL certificates', 'backups' => 'Backups'];
        if ($isWebsiteService) {
            $sectionLinks = ['site-health' => 'Launch checklist'] + $sectionLinks + ['business-email' => 'Linked email'];
        }
        $mail_action_feedback ??= null;
        $mailNoticeTarget = $mail_action_feedback['mailbox_id'] ?? null;
        $visibleMailboxIds = array_map('intval', array_column($emailDirectory['mailboxes'], 'id'));
        if ((!$reviewInboxCount && (int) $service['email_accounts'] < 1) || !in_array($mailNoticeTarget, $visibleMailboxIds, true)) {
            $mailNoticeTarget = null;
        }
        $mailNotice = static function (string $section, ?int $mailboxId = null) use ($service, $mail_action_feedback, $mailNoticeTarget): void {
            if ($service['service_type'] !== 'email_service' || ($mail_action_feedback['section'] ?? null) !== $section
                || $mailNoticeTarget !== $mailboxId) {
                return;
            }
            $success = ($mail_action_feedback['type'] ?? null) === 'success';
            ?>
            <div class="alert alert-<?= $success ? 'success' : 'danger' ?>" role="<?= $success ? 'status' : 'alert' ?>">
                <strong><?= $success ? 'Success' : 'Could not save' ?>:</strong> <?= e((string) $mail_action_feedback['message']) ?>
            </div>
            <?php
        };
    ?>
    <?php if ($isWebsiteService): ?>
        <?php
            $siteHealth = new \App\Services\SiteHealthChecklist();
            $websiteHeld = $siteHealth->deliveryHeld($service);
            $websiteSetupFailed = $siteHealth->websiteSetupFailed($service);
            $deferDomainSetup = $siteHealth->deferDomainSetup($service, $hasSavedWebsiteDomains);
            $primaryId = \App\Services\CustomerSupportGrants::id($primaryTlsDomain['id'] ?? null);
            $primaryDomainPath = '/services/' . (int) $service['id'] . ($primaryId !== null ? '#connected-domain-' . $primaryId : '#domains');
            require __DIR__ . '/partials/website-overview-style.php';
        ?>
        <header class="site-launch-header">
            <div>
                <p class="site-dashboard-kicker"><?= e($service['product_name']) ?></p>
                <h1><?= e($service['name']) ?></h1>
                <?php if ($primaryId !== null && !empty($primaryTlsDomain['domain_name'])): ?>
                    <a class="site-launch-domain" href="<?= e($primaryDomainPath) ?>">
                        <svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg>
                        <span><span class="visually-hidden">Primary domain details for </span><?= e($primaryTlsDomain['domain_name']) ?></span>
                    </a>
                <?php endif; ?>
            </div>
            <div class="site-launch-links">
                <a href="<?= e($backPath) ?>"><span aria-hidden="true">←</span> <?= e($backLabel) ?></a>
                <?php if (!empty($showServiceInvoices) && ($websiteHeld || $service['status'] !== 'awaiting_payment')): ?>
                    <a href="/dashboard?invoice_service=<?= (int) $service['id'] ?>#invoices">View service invoices</a>
                <?php endif; ?>
            </div>
        </header>
    <?php else: ?>
        <header class="site-service-header d-flex flex-wrap gap-3 justify-content-between align-items-center mb-4">
            <div>
                <p class="text-muted small mb-1"><?= e($service['product_name']) ?></p>
                <h1 class="h3 mb-1"><?= e($service['name']) ?></h1>
                <p class="text-muted mb-0"><?= $service['service_type'] === 'email_service' ? 'Manage mailboxes and forwarding for this email service.' : 'Manage your website, domains, backups and connected email.' ?></p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if (!empty($showServiceInvoices)): ?>
                    <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                       href="/dashboard?invoice_service=<?= (int) $service['id'] ?>#invoices">View service invoices</a>
                <?php endif; ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($backPath) ?>"><?= e($backLabel) ?></a>
            </div>
        </header>
        <?php if (($service['status'] ?? '') === 'runtime_ready'): ?>
            <?php [$readinessTitle, $readinessDetail] = match ($service['service_type'] ?? null) {
                'email_service' => ['Your email service is not active yet.', 'This service has a prepared status, but mail delivery has not been confirmed. Review email setup below.'],
                default => ['This service is not active yet.', 'Review its saved setup status before relying on it.'],
            }; ?>
            <div class="alert alert-warning" role="status"><strong><?= e($readinessTitle) ?></strong> <?= e($readinessDetail) ?></div>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($isEmailService && ($reviewInboxCount || (int) $service['email_accounts'] > 0)): ?>
        <?php $sectionLinks['mail-connection'] = 'Connect a mail app'; ?>
    <?php endif; ?>
    <?php if (!$isWebsiteService): ?>
        <nav class="site-service-jump d-flex flex-wrap gap-2 mb-4" aria-label="Service sections">
            <?php foreach ($sectionLinks as $section => $label): ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" href="#<?= e($section) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <?php if ($isWebsiteService): ?>
        <?php
            $canEdit = \App\Services\BuilderEnrollmentPolicy::allows($service);
            $workspaceSection = 'overview';
            $workspaceHasSiteRecord = is_array($service['website'] ?? null);
            require __DIR__ . '/partials/site-navigation.php';
            require __DIR__ . '/partials/website-overview.php';
        ?>
    <?php endif; ?>

    <?php
        $status = $isWebsiteService ? $siteHealth->displayStatus($service) : $service['status'];
        $statusLabel = match (true) {
            $isWebsiteService && $status === 'runtime_ready' => 'Hosting prepared',
            $isWebsiteService && $status === 'active' => 'Hosting active',
            default => ucfirst(str_replace('_', ' ', (string) $status)),
        };
    ?>
    <dl class="site-service-summary mb-4" aria-label="Service summary">
        <div><dt>Status</dt><dd><span class="<?= e(status_class($status)) ?>"><?= e($statusLabel) ?></span></dd></div>
        <div><dt>Billing</dt><dd><span class="<?= e(status_class($service['billing_status'])) ?>"><?= e(ucfirst(str_replace('_', ' ', (string) $service['billing_status']))) ?></span></dd></div>
        <div><dt>Storage allowance</dt><dd>
            <?php if ($reviewInboxCount): ?>
                Needs review
            <?php elseif ($isEmailService && ($service['purchased_mailbox_slots'] ?? null) !== null): ?>
                <?= number_format(\App\Services\MailboxSeatReservation::PURCHASED_QUOTA_MB) ?> MB per inbox
            <?php else: ?>
                <?= e((string) $service['storage_gb']) ?> GB
            <?php endif; ?>
        </dd></div>
        <div>
            <dt>Included mailboxes<?= $isWebsiteService ? ' on the hosting plan' : '' ?></dt>
            <dd>
                <?php if ($reviewInboxCount): ?>
                    <a class="d-inline-flex align-items-center" style="min-height:44px" href="#inbox-plan-review">Check inbox count</a>
                <?php else: ?>
                    <?= e((string) $service['email_accounts']) ?>
                <?php endif; ?>
                <?php if ($directSiteVisit && $isWebsiteService && $linkedEmailServices !== []): ?>
                    <a class="d-flex align-items-center small" style="min-height:44px" href="#business-email"><?= count($linkedEmailServices) === 1
                        ? '1 linked email service' : count($linkedEmailServices) . ' linked email services' ?></a>
                <?php endif; ?>
            </dd>
        </div>
    </dl>

    <?php if (isset($pendingRawInvoice) && !empty($showServiceInvoices)): ?>
        <section class="card card-body mb-4" aria-labelledby="raw-paid-awaiting-coverage">
            <?php if (($service['builder_prepaid_marker_count'] ?? 0) === 1): ?>
                <h2 id="raw-paid-awaiting-coverage" class="h5 mb-2">Paid · Your first month hasn’t started</h2>
                <p class="mb-2">Your first month starts when you can edit your website in Builder. You can publish later. There’s nothing more to pay for setup.</p>
                <?php if (!empty($websiteSetupFailed)): ?>
                    <p class="mb-2">Setup stopped before Builder was ready. Ask support to check this invoice before trying again.</p>
                <?php endif; ?>
            <?php else: ?>
                <h2 id="raw-paid-awaiting-coverage" class="h5 mb-2">First hosting period hasn’t started</h2>
                <p class="mb-2">Your upfront invoice is paid. The first hosting period starts once SiteCritter confirms public access. There’s no new payment due for this invoice.</p>
            <?php endif; ?>
            <div><a class="site-link d-inline-flex align-items-center" style="min-height:44px"
               href="/billing/invoices/<?= (int) $pendingRawInvoice ?>">View paid invoice #<?= (int) $pendingRawInvoice ?></a></div>
        </section>
    <?php endif; ?>

    <?php if (isset($rawPaidCoverage) && !empty($showServiceInvoices)): ?>
        <section class="card card-body mb-4" aria-labelledby="raw-paid-coverage">
            <h2 id="raw-paid-coverage" class="h5 mb-2">Latest paid hosting period</h2>
            <p class="mb-2"><?= e($rawPaidCoverage['label']) ?></p>
            <?php $periodNote = match ($rawPaidPosition ?? null) {
                'upcoming' => 'This paid period has not started yet.',
                'current' => 'The date now falls within this paid period.',
                'ended' => isset($rawPaidCoverage['waiver'])
                    ? 'This paid period was followed by a partial month at no charge.'
                    : 'This recorded paid period has ended.',
                default => null,
            }; ?>
            <?php if ($periodNote !== null): ?><p class="mb-2"><?= e($periodNote) ?></p><?php endif; ?>
            <dl class="mb-2">
                <dt>Coverage starts</dt><dd><?= e($rawPaidCoverage['startsAt']) ?></dd>
                <dt>Coverage ends (exclusive)</dt><dd><?= e($rawPaidCoverage['endsAt']) ?></dd>
            </dl>
            <p class="small text-muted mb-2">These dates come from the paid invoice. They do not confirm that your site is online or predict your next charge.</p>
            <div><a class="site-link d-inline-flex align-items-center" style="min-height:44px"
               href="/billing/invoices/<?= (int) $rawPaidCoverage['invoiceId'] ?>">View invoice #<?= (int) $rawPaidCoverage['invoiceId'] ?></a></div>
            <?php if (isset($rawPaidCoverage['waiver'])): ?>
                <?php $waiver = $rawPaidCoverage['waiver']; require __DIR__ . '/partials/hosting-bridge-waiver.php'; ?>
            <?php elseif (($service['status'] ?? null) === 'active' && in_array($service['billing_status'] ?? null, ['paid', 'current'], true)): ?>
                <?php $firstMonth = \App\View\FirstHostingMonth::fromReceipt($rawPaidCoverage); ?>
                <?php if ($firstMonth !== null) { require __DIR__ . '/partials/first-hosting-month.php'; } ?>
            <?php endif; ?>
            <?php if (isset($rawCurrentCoverage) && ($rawPaidPosition ?? null) === 'upcoming'): ?>
                <h3 class="h6 mt-3 mb-2">Current recorded paid period</h3>
                <dl class="mb-2">
                    <dt>Coverage starts</dt><dd><?= e($rawCurrentCoverage['startsAt']) ?></dd>
                    <dt>Coverage ends (exclusive)</dt><dd><?= e($rawCurrentCoverage['endsAt']) ?></dd>
                </dl>
                <div><a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                    href="/billing/invoices/<?= (int) $rawCurrentCoverage['invoiceId'] ?>">View current-period invoice #<?= (int) $rawCurrentCoverage['invoiceId'] ?></a></div>
            <?php elseif (($rawPaidPosition ?? null) === 'upcoming'): ?>
                <p class="small mt-3 mb-2">No paid period covering today could be verified from the saved invoices. This doesn’t mean a payment is due.</p>
                <div><a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                    href="/dashboard#invoices">Review invoice history</a></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($isWebsiteService && $websiteHeld): ?>
        <div class="site-launch-hold mb-4" id="service-hold" tabindex="-1">
            <strong>This service has a hold on record.</strong>
            <?php if (!empty($service['suspended_at'])): ?>
                <span>Started <?= e((string) $service['suspended_at']) ?>.</span>
            <?php endif; ?>
            Contact SiteCritter support with service #<?= (int) $service['id'] ?> for help.
        </div>
    <?php elseif (!$isWebsiteService && (!empty($service['suspension_reason']) || in_array($service['status'] ?? null, ['suspended', 'suspending'], true))): ?>
        <div class="container px-0 mb-4" id="service-hold" tabindex="-1">
            <div class="alert alert-warning mb-0">
                <div class="fw-semibold">Service hold</div>
                <div>This service has a hold on record. Contact SiteCritter support if you need help with next steps.</div>
                <?php if (!empty($service['suspended_at'])): ?>
                    <div class="small mt-1">Started <?= e((string) $service['suspended_at']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($parentId > 0): ?>
        <div class="container px-0 mb-4">
            <div class="alert alert-info mb-0">
                <div class="fw-semibold">Parent hosting service</div>
                <div>Manage this email service’s connected domains on <a href="/services/<?= $parentId ?>#domains"><?= e((string) $parent['name']) ?></a>.</div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isWebsiteService && is_array($onboarding['next_step'] ?? null)): ?>
        <?php $serviceNextStep = $onboarding['next_step']; ?>
        <aside class="site-service-next mb-4" aria-labelledby="service-next-step-heading">
            <div class="site-service-next-copy">
                <p class="site-dashboard-kicker"><?= !empty($serviceNextStep['optional']) ? 'Optional setup' : 'Next step' ?></p>
                <h2 class="h5" id="service-next-step-heading"><?= e((string) $serviceNextStep['title']) ?></h2>
                <p><?= e((string) $serviceNextStep['description']) ?></p>
            </div>
            <?php if (!empty($serviceNextStep['action_url']) && !empty($serviceNextStep['action_label'])): ?>
                <a class="btn btn-primary" href="<?= e((string) $serviceNextStep['action_url']) ?>"><?= e((string) $serviceNextStep['action_label']) ?></a>
            <?php endif; ?>
        </aside>
    <?php endif; ?>

    <?php if ($service['service_type'] === 'website_hosting'): ?>
        <?php require __DIR__ . '/partials/site-health.php'; ?>
        <?php require __DIR__ . '/partials/site-health-review.php'; ?>
    <?php else: ?>
    <details class="site-service-guidance mb-4">
        <summary>Review email setup <span class="d-block small text-muted fw-normal"><?= e((string) $onboarding['completed']) ?> of <?= e((string) $onboarding['total']) ?> required steps complete</span></summary>
    <div class="card table-card mb-4" id="email-setup" tabindex="-1">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h5 mb-1" id="email-setup-heading">Launch checklist</h2>
                    <div class="small text-muted"><?= e((string) $onboarding['completed']) ?> of <?= e((string) $onboarding['total']) ?> required steps complete</div>
                </div>
                <span class="small text-muted"><?= e((string) $onboarding['status_label']) ?></span>
            </div>
            <div class="progress mb-3" role="progressbar" aria-labelledby="email-setup-heading" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string) $onboarding['progress']) ?>" aria-valuetext="<?= e((string) $onboarding['completed']) ?> of <?= e((string) $onboarding['total']) ?> required setup steps complete">
                <div class="progress-bar" style="width: <?= e((string) $onboarding['progress']) ?>%;"><?= e((string) $onboarding['progress']) ?>%</div>
            </div>
            <div class="vstack gap-3">
                <?php foreach ($onboarding['steps'] as $step): ?>
                    <?php
                    $badgeClass = match ($step['status']) {
                        'complete' => 'text-bg-success',
                        'action' => 'text-bg-primary',
                        'blocked' => 'text-bg-danger',
                        default => 'text-bg-secondary',
                    };
                    ?>
                    <div class="border rounded p-3 bg-white">
                        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                            <div class="fw-semibold"><?= e((string) $step['title']) ?></div>
                            <span class="badge <?= e($badgeClass) ?>"><?= e((string) ucfirst($step['status'])) ?></span>
                        </div>
                        <div class="small text-muted"><?= e((string) $step['description']) ?></div>
                        <?php if (!empty($step['action_url']) && !empty($step['action_label'])): ?>
                            <a class="site-link small d-inline-flex align-items-center mt-2" style="min-height:44px" href="<?= e((string) $step['action_url']) ?>"><?= e((string) $step['action_label']) ?></a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    </details>

    <?php endif; ?>

    <?php if ($isWebsiteService && !empty($siteNavigationGroupLinks['content'])): ?>
        <?php require __DIR__ . '/partials/site-content-hub.php'; ?>
    <?php endif; ?>

    <div class="site-service-tasks">
            <?php if (!$isWebsiteService && !$isEmailService): ?>
            <div class="card table-card mb-4" id="website" tabindex="-1">
                <div class="card-body">
                    <h2 class="h5 mb-3">Website</h2>
                    <?php if ($service['website']): ?>
                        <p class="mb-0">This website is not enrolled in the builder. Existing custom or legacy website files remain under your current workflow and are not converted automatically.</p>
                    <?php else: ?>
                        <p class="text-muted mb-0">This service does not have a website to manage.</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="card table-card mb-4" id="primary-domain" tabindex="-1">
                <div class="card-body">
                    <h2 class="h5 mb-3">Primary domain</h2>
                    <?php if ($service['service_type'] === 'website_hosting'): ?>
                        <?php if ($hasSavedWebsiteDomains): ?>
                            <div class="site-launch-links mb-2">
                                <?php if ($primaryId !== null && !empty($primaryTlsDomain['domain_name'])): ?>
                                    <strong><?= e($primaryTlsDomain['domain_name']) ?></strong>
                                    <a href="<?= e($primaryDomainPath) ?>">Review domain settings</a>
                                <?php else: ?>
                                    <span><?= $tlsTarget['ambiguous'] ? 'More than one primary domain is saved.' : 'No single primary domain is confirmed.' ?></span>
                                    <a href="<?= e($primaryDomainPath) ?>">Review connected domains</a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!$directSiteVisit): ?>
                            <p class="mb-2">You can review saved domains here. The customer must sign in directly to connect, register or update a domain.</p>
                        <?php elseif ($deferDomainSetup): ?>
                            <p>Keep your current nameservers. No domain is connected to this service. <a href="#website">Review website setup</a> before changing DNS.</p>
                            <details class="site-service-advanced">
                                <summary class="fw-semibold py-2 mb-2" style="min-height:44px">Show domain tools</summary>
                        <?php endif; ?>
                        <?php if ($directSiteVisit): ?>
                        <form class="site-launch-domain-form" method="post" action="/services/<?= e((string) $service['id']) ?>/domains">
                            <?= csrf_input() ?>
                            <label class="form-label" for="attach-domain-name">Domain name</label>
                            <div class="site-launch-domain-entry">
                                <input class="form-control" id="attach-domain-name" type="text" name="domain_name" placeholder="example.com" aria-describedby="attach-domain-help" required>
                                <button class="btn btn-outline-primary" type="submit">Attach existing domain</button>
                            </div>
                            <p class="form-text" id="attach-domain-help"><?= $hasSavedWebsiteDomains
                                ? 'Attaching a different domain you own makes it primary. Your existing domains stay listed on this service.'
                                : 'Use a domain you already own at another registrar.' ?></p>
                        </form>
                        <?php $registrarUnavailable = array_key_exists('registrationReview', $service)
                            && $service['registrationReview'] === null && empty($service['registrationSimulation']); ?>
                        <details class="site-service-registration border rounded p-3 bg-white" id="domain-registration">
                            <summary class="fw-semibold">Request a new domain<span class="d-block small text-muted fw-normal">Check a name for this website. A search doesn’t reserve it.</span></summary>
                            <div class="mt-3">
                            <p class="small" id="registration-scope">
                                <?php if (!empty($service['registrationSimulation'])): ?>
                                    This is a simulation. Searches and registration requests use sample results. No real domain will be purchased.
                                <?php else: ?>
                                    Registration is paused for review. A request won’t buy the domain. Check existing requests in Domains before submitting again.
                                <?php endif; ?>
                            </p>
                            <?php if (!empty($service['registrationReview']['items'])): ?>
                                <p><a href="#domain-requests">Review open requests first</a></p>
                            <?php endif; ?>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/search" class="mb-3">
                                <?= csrf_input() ?>
                                <label class="form-label" for="check-domain-name">Domain to check</label>
                                <div class="input-group">
                                    <input class="form-control" id="check-domain-name" type="text" name="domain_name" placeholder="example.com" required>
                                    <button class="btn btn-outline-secondary" type="submit">Search</button>
                                </div>
                            </form>
                            <?php if ($registrarUnavailable): ?>
                                <p class="mb-0">Registration requests are paused until previous requests can be checked. <a href="#domain-requests">See how to get help</a></p>
                            <?php else: ?>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/register">
                                <?= csrf_input() ?>
                                <div class="site-service-fields">
                                    <div class="col-md-8">
                                        <label class="form-label" for="register-domain-name">Domain to register</label>
                                        <input class="form-control" id="register-domain-name" type="text" name="domain_name" placeholder="example.com" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="registration-years">Years to register</label>
                                        <select class="form-select" id="registration-years" name="registration_years">
                                            <?php for ($year = 1; $year <= 5; $year++): ?>
                                                <option value="<?= e((string) $year) ?>"><?= e((string) $year) ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <button class="btn btn-primary w-100 mt-3" type="submit" aria-describedby="registration-scope"><?= !empty($service['registrationSimulation']) ? 'Simulate registration' : 'Request registration review' ?></button>
                            </form>
                            <?php endif; ?>
                            </div>
                        </details>
                        <?php endif; ?>
                        <?php if ($directSiteVisit && $deferDomainSetup): ?>
                            </details>
                        <?php elseif ($directSiteVisit): ?>
                        <?php if (!empty($service['dns_nameservers'])): ?>
                            <?php require __DIR__ . '/partials/domain-delegation.php'; ?>
                        <?php endif; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted mb-0">Primary domains are attached on the parent website hosting service. This email add-on consumes that same domain authority.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card table-card" id="domains" tabindex="-1">
                <div class="card-body px-2 px-sm-3">
                    <h2 class="h5 mb-3">Domains</h2>
                    <?php if ($directSiteVisit && $isWebsiteService && array_key_exists('testRegistrations', $service)): ?>
                        <section class="mb-3" aria-labelledby="test-link-heading">
                            <h3 class="h6" id="test-link-heading">Standalone registrations</h3>
                            <?php if ($service['testRegistrations'] === null): ?>
                                <p class="mb-1">We couldn’t check registration links. Review your saved domains before making changes.</p>
                            <?php elseif ($service['testRegistrations']): ?>
                                <p class="mb-1">Test links for setup only. Your primary address, DNS and renewal terms stay separate.</p>
                                <?php foreach ($service['testRegistrations'] as $registration): ?>
                                    <a class="d-flex align-items-center text-break" style="min-height:44px"
                                       href="/domains/<?= (int) $registration['service'] ?>#website-link">Review <?= e($registration['domain']) ?></a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <a class="d-inline-flex align-items-center" style="min-height:44px" href="/domains#ds-saved">Choose a saved registration</a>
                        </section>
                    <?php endif; ?>
                    <?php if ($directSiteVisit && $isWebsiteService && array_key_exists('registrationReview', $service)): ?>
                        <a class="d-inline-flex align-items-center mb-2" style="min-height:44px" href="/websites?view=domains">Domain dates across websites</a>
                        <?php require __DIR__ . '/partials/domain-request-status.php'; ?>
                    <?php endif; ?>
                    <?php if ($hasSavedWebsiteDomains && $primaryTlsDomain === null): ?>
                        <section class="alert alert-warning mb-3" aria-labelledby="primary-domain-review-heading">
                            <h3 class="h6" id="primary-domain-review-heading">Review the primary domain</h3>
                            <p class="mb-1"><?= $tlsTarget['ambiguous'] ? 'More than one connected domain is marked primary.' : 'Domains are connected, but none is marked primary.' ?></p>
                            <p class="mb-0">Ask support to confirm the primary domain for service #<?= (int) $service['id'] ?>. Include the domain you want visitors to use. Don’t attach it again or change your registrar settings just to fix this label.</p>
                        </section>
                    <?php endif; ?>
                    <?php
                        $domainSearch ??= '';
                        $connectedDomains ??= $service['domains'];
                        $renewalNotices = $isWebsiteService
                            ? \App\Services\DomainRenewalNotice::fromSavedDomains($service['domains'])
                            : [];
                    ?>
                    <?php if ($renewalNotices !== []): ?>
                        <section class="alert alert-warning mb-3" aria-labelledby="domain-renewal-heading">
                            <h3 class="h6 mb-2" id="domain-renewal-heading">Domain dates to review</h3>
                            <p class="small mb-2">These saved registrar dates are within 30 days or have passed. They don’t confirm live registration, renewal, or DNS status.</p>
                            <ul class="mb-0 ps-3">
                                <?php foreach ($renewalNotices as $notice): ?>
                                    <li class="small">
                                        <a class="alert-link d-inline-flex align-items-center text-break" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= $notice['id'] ?>"><?= e($notice['name']) ?></a>:
                                        <?= $notice['past'] ? 'Saved date passed' : 'Saved expiry' ?>
                                        <time datetime="<?= e($notice['date']) ?>"><?= e($notice['date']) ?></time>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endif; ?>

                    <?php if (!empty($registrarRecordReview)): ?>
                        <section class="alert alert-warning mb-3" aria-labelledby="domain-expiry-review-heading">
                            <h3 class="h6 mb-2" id="domain-expiry-review-heading">Registrar records to check</h3>
                            <p class="small mb-2">These saved records can’t confirm when a domain expires. Before renewing, open the domain details and verify its registrar record. Your website’s DNS result is separate.</p>
                            <ul class="mb-0 ps-3">
                                <?php foreach ($registrarRecordReview as $entry): ?>
                                    <li class="small">
                                        <a class="alert-link d-inline-flex align-items-center text-break" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= (int) $entry['id'] ?>"><?= e($entry['name']) ?></a>:
                                        <?php if ($entry['refreshFailed']): ?>Last registrar update did not complete.<?php endif; ?>
                                        <?php if ($entry['date'] === null): ?>No usable expiry date on record.
                                        <?php else: ?>Previous saved expiry: <time datetime="<?= e($entry['date']) ?>"><?= e($entry['date']) ?></time>.<?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                    <?php endif; ?>

                    <?php if ($isWebsiteService && count($service['domains']) > 1): ?>
                        <form method="get" action="/services/<?= (int) $service['id'] ?>#domains" role="search" aria-label="Find connected domain" class="mb-3">
                            <label class="form-label" for="connected-domain-search">Find connected domain</label>
                            <div class="d-flex flex-wrap gap-2">
                                <input class="form-control flex-grow-1" style="min-width: min(12rem, 100%); max-width: 100%; width: auto" id="connected-domain-search" type="search" name="domain_search" value="<?= e($domainSearch) ?>" maxlength="120" placeholder="Search by domain name">
                                <button class="btn btn-outline-primary" type="submit">Find</button>
                                <?php if ($domainSearch !== ''): ?>
                                    <a class="btn btn-outline-secondary" href="/services/<?= (int) $service['id'] ?>#domains">Show all</a>
                                <?php endif; ?>
                            </div>
                        </form>
                        <?php if ($domainSearch !== ''): ?>
                            <p class="small text-muted" role="status">Showing <?= count($connectedDomains) ?> of <?= count($service['domains']) ?> saved connected domains. This does not run a live DNS check.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="vstack gap-3">
                        <?php if (!$service['domains']): ?>
                            <p class="text-muted mb-0">No domains attached yet.</p>
                        <?php elseif (!$connectedDomains): ?>
                            <p class="text-muted mb-0">No connected domains match this name. Try another name or show all.</p>
                        <?php endif; ?>
                        <?php $delegationNow = new DateTimeImmutable('now', new DateTimeZone('UTC')); ?>
                        <?php foreach ($connectedDomains as $domain):
                            $delegationCheckedAt = \App\Support\SavedTimestamp::parse($domain['delegation_checked_at'] ?? null)?->setTimezone(new DateTimeZone('UTC'));
                            $domainDelegationFailed = \App\Services\DomainDelegationPolicy::savedCheckFailed($domain['delegation_error'] ?? null);
                            // The previous DNS-ready status survives a failed recheck.
                            $needsDelegationReview = $isWebsiteService && $domain['status'] === 'dns_ready' && $domainDelegationFailed;
                            $canRecheckDelegation = $isWebsiteService && ($domain['status'] === 'pending_dns' || $needsDelegationReview);
                            $domainStatusLabel = $needsDelegationReview ? 'DNS needs review'
                                : match ($domain['status']) {
                                    'dns_ready' => 'DNS ready on record',
                                    'pending_dns' => 'DNS pending',
                                    default => $domain['status'],
                                };
                        ?>
                            <section class="border rounded p-3 bg-white" id="connected-domain-<?= (int) $domain['id'] ?>" aria-labelledby="connected-domain-heading-<?= (int) $domain['id'] ?>" tabindex="-1">
                                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                                    <div>
                                        <h3 class="h6 fw-semibold text-break mb-1" id="connected-domain-heading-<?= (int) $domain['id'] ?>"><?= e($domain['domain_name']) ?></h3>
                                        <div class="small text-muted"><?= (int) $domain['is_primary'] === 1 ? 'Primary domain' : 'Additional domain' ?></div>
                                    </div>
                                    <span class="<?= e(status_class($needsDelegationReview ? 'pending' : $domain['status'])) ?>"><?= e($domainStatusLabel) ?></span>
                                </div>
                                <div class="small text-muted">DNS target: <code><?= e((string) $domain['dns_target']) ?></code></div>
                                <?php if ($isWebsiteService): ?>
                                    <div class="small mt-2">Last recorded DNS check:
                                        <?php if ($delegationCheckedAt !== null && $delegationCheckedAt <= $delegationNow): ?>
                                            <time datetime="<?= e($delegationCheckedAt->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($delegationCheckedAt->format('Y-m-d H:i:s')) ?> UTC</time>
                                        <?php else: ?>
                                            <strong>No usable check time recorded</strong>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (($domain_check_feedback['domain_id'] ?? null) === (int) $domain['id']): ?>
                                        <p class="alert alert-<?= e($domain_check_feedback['type']) ?> mt-2 mb-2" role="status"><?= e($domain_check_feedback['message']) ?></p>
                                    <?php endif; ?>
                                    <?php if ($canRecheckDelegation): ?>
                                        <?php if ($domain['status'] === 'dns_ready' && $domainDelegationFailed): ?>
                                            <p class="small mb-2">The last DNS check did not confirm the expected nameservers. Review them, then run another check before requesting a certificate.</p>
                                        <?php endif; ?>
                                        <?php if (!empty($service['dns_nameservers'])): ?>
                                            <p class="small text-muted mb-2">Compare your registrar’s nameservers with the ones SiteCritter lists for this website. After correcting them, run another check. A queued check is not a result.</p>
                                            <a class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center mb-2" style="min-height:44px" href="#site-dns-nameservers">Compare expected nameservers</a>
                                        <?php else: ?>
                                            <p class="small text-muted mb-2">No expected nameservers are listed here. If you’re unsure what to enter, contact support before changing them at your registrar.</p>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (!empty($domain['registrar_provider'])): ?>
                                    <div class="small text-muted mt-1">Registrar: <?= e((string) $domain['registrar_provider']) ?> / status <?= e((string) ($domain['registrar_status'] ?? 'pending')) ?></div>
                                <?php endif; ?>
                                <?php
                                $savedRegistrarExpiry = \App\Services\DomainRenewalNotice::savedDate($domain['expires_at'] ?? null);
                                $resolvedRegistrarStatus = \App\Services\DomainRenewalNotice::hasResolvedStatus($domain['registrar_status'] ?? null);
                                ?>
                                <?php if (!empty($domain['registrar_provider']) && $savedRegistrarExpiry !== null): ?>
                                    <div class="small text-muted mt-1"><?= $resolvedRegistrarStatus && empty($domain['registrar_last_error']) ? 'Saved registrar expiry' : 'Previous saved registrar expiry' ?>:
                                        <time datetime="<?= e($savedRegistrarExpiry) ?>"><?= e($savedRegistrarExpiry) ?></time>
                                    </div>
                                    <?php if (!$resolvedRegistrarStatus && empty($domain['registrar_last_error'])): ?>
                                        <p class="small mb-1">The saved registrar status doesn’t confirm this expiry date. Ask support to check before trying to renew.</p>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (!empty($domain['delegation_error'])): ?>
                                    <div class="small text-muted mt-2"><?= e((string) $domain['delegation_error']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($domain['registrar_last_error'])): ?>
                                    <p class="small text-danger mt-2 mb-1">The last registrar update did not complete. This is separate from the saved DNS result.</p>
                                    <p class="small mb-1">Before repeating a registration or renewal, contact SiteCritter support with this domain name so they can confirm the outcome.</p>
                                <?php endif; ?>
                                <?php if ($directSiteVisit): ?>
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    <?php if ($canRecheckDelegation): ?>
                                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/<?= e((string) $domain['id']) ?>/verify" class="m-0">
                                            <?= csrf_input() ?>
                                            <button class="btn btn-outline-primary btn-sm d-inline-flex align-items-center" style="min-height:44px" type="submit">Run delegation check</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($isWebsiteService && $domain['status'] === 'dns_ready' && !isset($certificateRequests[(int) $domain['id']])
                                        && !$domainDelegationFailed): ?>
                                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/ssl/request" class="m-0">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="domain_id" value="<?= e((string) $domain['id']) ?>">
                                            <button class="btn btn-primary btn-sm" type="submit">Request SSL</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($service['service_type'] === 'website_hosting' && !empty($domain['registrar_provider'])): ?>
                                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/<?= e((string) $domain['id']) ?>/sync" class="m-0">
                                            <?= csrf_input() ?>
                                            <button class="btn btn-outline-secondary btn-sm" type="submit">Sync registrar</button>
                                        </form>
                                        <?php if (!empty($registrarUnavailable) && $domain['registrar_provider'] === 'namesilo'): ?>
                                            <p class="small mb-0">Renewal requests are paused. <a href="#domain-requests">Check with support</a> before trying again.</p>
                                        <?php elseif (in_array($domain['domain_name'], array_column($service['registrationReview']['items'] ?? [], 'name'), true)): ?>
                                            <p class="small mb-0"><a href="#domain-requests">Review the open request</a> before requesting another term.</p>
                                        <?php elseif (\App\Services\DomainRenewalNotice::hasUsableRenewalRecord($domain)): ?>
                                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/<?= e((string) $domain['id']) ?>/renew" class="m-0">
                                                <?= csrf_input() ?>
                                                <div class="d-flex flex-wrap gap-2">
                                                    <select class="form-select form-select-sm" name="years" style="width:auto" aria-label="Years to renew <?= e($domain['domain_name']) ?>">
                                                        <option value="1">1y</option>
                                                        <option value="2">2y</option>
                                                        <option value="3">3y</option>
                                                    </select>
                                                    <button class="btn btn-outline-secondary btn-sm" type="submit" aria-describedby="renewal-scope-<?= (int) $domain['id'] ?>">Renew</button>
                                                </div>
                                                <p class="small mb-0 mt-1" id="renewal-scope-<?= (int) $domain['id'] ?>">
                                                    <?= $domain['registrar_provider'] === 'simulated'
                                                        ? 'Simulation only. This won’t extend a real registration.'
                                                        : 'Queues a review only. Check open requests before renewing. A request does not extend the term.' ?>
                                                </p>
                                            </form>
                                        <?php else: ?>
                                            <p class="small mb-0">Renewal requests are paused until the saved registrar status and expiry are confirmed.</p>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                    <?php endif; ?>
                            </section>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <?php if ($isEmailService) { require __DIR__ . '/partials/mailbox-action-style.php'; } ?>
            <div class="card table-card mt-4" id="business-email" tabindex="-1">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0"><?= $isEmailService ? 'Mailboxes' : 'Linked email services' ?></h2>
                    </div>
                    <?php $mailNotice('business-email'); ?>
                    <?php if ($service['service_type'] !== 'email_service'): ?>
                        <?php if ($linkedEmailServices === []): ?>
                            <?php if ($isWebsiteService && $service['status'] === 'active' && empty($service['parent_hold_service_id'])): ?>
                                <?php if ((int) $service['email_accounts'] > 0): ?>
                                    <p>No email service is linked yet. Your hosting plan lists mailboxes. Check your existing terms with support before ordering email separately.</p>
                                <?php else: ?>
                                    <p class="text-muted">No business email is linked to this website yet. Choose a plan with this website preselected.</p>
                                <?php endif; ?>
                                <a class="btn btn-outline-primary d-inline-flex align-items-center" href="/catalog?website=<?= (int) $service['id'] ?>">Add business email for this website</a>
                            <?php else: ?>
                                <p class="text-muted mb-0">Business email can be added after this website hosting service is active.</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="small text-muted">Each email service has its own mailbox limit. Open a service to check its slots and storage.</p>
                            <div class="vstack gap-3">
                                <?php foreach ($linkedEmailServices as $childService): ?>
                                    <div class="border rounded p-3 bg-white">
                                        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold"><a href="/services/<?= e((string) $childService['id']) ?>"><?= e($childService['name']) ?></a></div>
                                                <div class="small text-muted"><?= e($childService['product_name']) ?> / <?= e($childService['plan_name']) ?></div>
                                            </div>
                                            <span class="<?= e(status_class($childService['status'])) ?>"><?= e($childService['status']) ?></span>
                                        </div>
                                        <?php if ($directSiteVisit && isset($childService['mailbox_count'])): ?>
                                            <p class="small mt-2 mb-0">
                                                <?= (int) $childService['mailbox_count'] === 1 ? '1 saved mailbox' : (int) $childService['mailbox_count'] . ' saved mailboxes' ?>
                                                <?php if ($childService['status'] === 'active' && empty($childService['parent_hold_service_id']) && isset($childService['active_mailbox_count'])): ?>
                                                    · <?= (int) $childService['active_mailbox_count'] ?> marked active
                                                <?php endif; ?>
                                            </p>
                                        <?php endif; ?>
                                        <div class="d-flex flex-wrap gap-2 mt-2" role="group" aria-label="<?= e('Email actions for ' . $childService['name']) ?>">
                                            <a class="btn btn-outline-primary d-inline-flex align-items-center" href="/services/<?= (int) $childService['id'] ?>#business-email">Manage mailboxes</a>
                                            <a class="btn btn-outline-secondary d-inline-flex align-items-center" href="/services/<?= (int) $childService['id'] ?>#forwarders">Manage forwarders</a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php elseif (!$reviewInboxCount && (int) $service['email_accounts'] < 1): ?>
                        <p class="text-muted mb-0">This email add-on does not currently include mailbox capacity.</p>
                    <?php else: ?>
                        <p class="small text-muted">This add-on uses the parent hosting service's primary domain and DNS authority.</p>
                        <?php if ($parentId > 0): ?>
                            <p><a href="/services/<?= $parentId ?>#business-email">View linked email on the hosting site</a></p>
                        <?php endif; ?>
                        <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Mailbox shortcuts">
                            <?php if ($service['mailboxes']): ?>
                                <a class="btn btn-outline-primary d-inline-flex align-items-center" href="#saved-mailboxes"><?= $directSiteVisit ? 'Manage saved mailboxes' : 'Review saved mailboxes' ?></a>
                            <?php endif; ?>
                            <?php if ($directSiteVisit && $emailActive && !$reviewInboxCount && count($service['mailboxes']) < (int) $service['email_accounts'] && $service['domains']): ?>
                                <a class="btn btn-outline-<?= $service['mailboxes'] ? 'secondary' : 'primary' ?> d-inline-flex align-items-center" href="#mailbox-create-heading"><?= $service['mailboxes'] ? 'Add a mailbox' : 'Set up your first mailbox' ?></a>
                            <?php endif; ?>
                            <a class="btn btn-outline-secondary d-inline-flex align-items-center" href="#mail-connection">Mail app settings</a>
                        </div>
                        <?php if (!$reviewInboxCount && empty($service['forwarders_incomplete']) && !empty($showSavedEmailInventory)): ?>
                            <details class="mb-3">
                                <summary class="d-inline-flex align-items-center" style="min-height:44px">Download saved email inventory</summary>
                                <p class="small text-muted">The file lists saved mailbox addresses, quotas and forwarder destinations. It does not include messages or passwords. Keep it private.</p>
                                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                                   href="/services/<?= (int) $service['id'] ?>?download_email_inventory=1">Download email inventory (JSON)</a>
                            </details>
                        <?php endif; ?>
                        <?php require __DIR__ . '/partials/mailbox-directory.php'; ?>
                        <?php if (!$directSiteVisit): ?>
                            <p>The customer must sign in directly to create mailboxes, change access or set automatic replies.</p>
                        <?php elseif (!$emailActive): ?>
                            <p class="text-muted mb-3"><?= $emailHeld ? 'Mailbox creation is paused while linked hosting is on hold.' : 'This email service must be active before you can create mailboxes.' ?> <a href="#email-setup">Review setup and billing steps</a>.</p>
                        <?php elseif ($reviewInboxCount): ?>
                            <?php if ($service['mailboxes']): ?>
                                <p class="text-muted mb-3">You can still manage your saved mailboxes below.</p>
                            <?php endif; ?>
                        <?php elseif (count($service['mailboxes']) >= (int) $service['email_accounts']): ?>
                            <p class="text-muted mb-3">All mailbox slots are in use. You can still manage your existing mailboxes below.</p>
                        <?php elseif (!$service['domains']): ?>
                            <p class="text-muted mb-3">Attach a primary domain before creating mailboxes.
                                <?php if ($parentId > 0): ?>
                                    <a href="/services/<?= $parentId ?>#primary-domain">Connect a domain on the hosting service</a>.
                                <?php endif; ?>
                            </p>
                        <?php else: ?>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes" class="border rounded p-3 bg-white mb-4">
                                <?= csrf_input() ?>
                                <h3 class="h6 mb-2" id="mailbox-create-heading" tabindex="-1">Create a mailbox</h3>
                                <details class="mb-3">
                                    <summary class="fw-semibold py-2">Help choosing an email address</summary>
                                    <p class="small mb-2">Enter the part before <strong>@</strong> as the mailbox name, then choose the domain. The display name is optional. Use a unique password for this mailbox, not your SiteCritter password.</p>
                                    <p class="small mb-0">After you submit, wait until the mailbox is active before trying to connect a mail app. If you only want to send incoming messages to an existing address, <a href="#forwarders">set up a forwarder instead</a>.</p>
                                </details>
                                <div class="site-service-fields">
                                    <div class="col-md-4">
                                        <label class="form-label" for="new-mailbox-name">Mailbox name</label>
                                        <input class="form-control" id="new-mailbox-name" type="text" name="local_part" maxlength="64" aria-describedby="email-mailbox-name-format" placeholder="info" required>
                                        <small class="form-text" id="email-mailbox-name-format">Start and end with an English letter or number. Use single periods, underscores or hyphens between them.</small>
                                    </div>
                                    <div class="col-md-4">
                                        <?php $emailDomainField = 'new-mailbox-domain'; require __DIR__ . '/partials/email-domain-select.php'; ?>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="new-mailbox-display-name">Display name</label>
                                        <input class="form-control" id="new-mailbox-display-name" type="text" name="display_name" placeholder="Front Desk">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="new-mailbox-password">Password</label>
                                        <input class="form-control" id="new-mailbox-password" type="password" name="password" autocomplete="new-password" aria-describedby="new-mailbox-password-hint" required>
                                        <small id="new-mailbox-password-hint" class="form-text">Use 10 to 72 bytes. Some characters use more than one byte.</small>
                                    </div>
                                    <?php if (($service['purchased_mailbox_slots'] ?? null) !== null): ?>
                                        <div class="col-md-4">
                                            <p class="mb-0"><strong>Storage per inbox</strong><br><?= \App\Services\MailboxSeatReservation::PURCHASED_QUOTA_MB ?> MB (fixed)</p>
                                        </div>
                                    <?php else: ?>
                                        <div class="col-md-4">
                                            <label class="form-label" for="new-mailbox-quota">Quota (MB)</label>
                                            <input class="form-control" id="new-mailbox-quota" type="number" min="256" step="256" name="quota_mb" value="1024">
                                        </div>
                                    <?php endif; ?>
                                    <div class="col-md-4 d-flex align-items-end">
                                        <button class="btn btn-primary w-100" type="submit">Create mailbox</button>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>

                        <section class="border rounded p-3 bg-white mb-4" id="mail-connection" tabindex="-1" aria-labelledby="mail-connection-heading">
                            <h3 class="h6 mb-2" id="mail-connection-heading">Connect a mail app</h3>
                            <p class="small mb-2">Once your mailbox is active, use its full email address and mailbox password in your mail app. These saved settings do not verify sign-in or delivery.</p>
                            <?php foreach (($service['mail_settings']['connection_lines'] ?? \App\Services\MailAppSetupNote::connectionLines($service['mail_settings'])) as $settingName => $settingValue): ?>
                                <div class="small text-muted"><?= e($settingName) ?>: <code><?= e($settingValue) ?></code></div>
                            <?php endforeach; ?>
                            <?php require __DIR__ . '/partials/mail-settings-copy.php'; ?>
                            <script src="/assets/mail-settings-copy.js" defer></script>
                            <?php require __DIR__ . '/partials/mail-connection-guide.php'; ?>
                        </section>

                        <?php $savedMailDnsGuide = \App\Services\SavedMailDnsGuide::summarize($service['domains'] ?? [], $service['dns_records'] ?? []); ?>
                        <?php if ($savedMailDnsGuide !== []): ?>
                        <details class="border rounded p-3 bg-white mb-4" id="saved-mail-dns-checklist">
                            <summary class="site-link d-inline-flex align-items-center" style="min-height:44px">Saved email DNS checklist</summary>
                            <p class="small mb-2 mt-2">This checks only what is saved in SiteCritter. It does not check live DNS, sign-in, or mail delivery.</p>
                            <?php foreach ($savedMailDnsGuide as $mailZone): ?>
                                <section class="mt-3">
                                    <h3 class="h6 text-break"><?= e($mailZone['domain']) ?></h3>
                                    <dl class="row g-2 mb-0">
                                        <?php foreach ($mailZone['entries'] as $label=>$state): ?>
                                            <div class="col-12 col-sm-6">
                                                <dt><?= e($label) ?></dt><dd class="mb-0"><span><?= e($state) ?></span><?php if ($label === 'MX' && str_starts_with($state, 'Review')): ?>
                                                    <br><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int)($parentId > 0 ? $parentId : $service['id']) ?>?dns_type=MX&amp;dns_zone=<?= e(rawurlencode($mailZone['domain'])) ?>#dns-records">Review saved MX records</a>
                                                <?php elseif ($label === 'SPF' && str_starts_with($state, 'Review')): ?>
                                                    <br><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int)($parentId > 0 ? $parentId : $service['id']) ?>?dns_type=TXT&amp;dns_zone=<?= e(rawurlencode($mailZone['domain'])) ?>#dns-records">Review saved TXT records for SPF</a>
                                                <?php elseif ($label === 'DKIM' && str_starts_with($state, 'Review')): ?>
                                                    <br><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int)($parentId > 0 ? $parentId : $service['id']) ?>?dns_host=._domainkey&amp;dns_zone=<?= e(rawurlencode($mailZone['domain'])) ?>#dns-records">Review saved DKIM records</a>
                                                <?php elseif ($label === 'DMARC' && str_starts_with($state, 'Review')): ?>
                                                    <br><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int)($parentId > 0 ? $parentId : $service['id']) ?>?dns_type=TXT&amp;dns_host=_dmarc&amp;dns_zone=<?= e(rawurlencode($mailZone['domain'])) ?>#dns-records">Review saved DMARC records</a>
                                                <?php endif; ?></dd>
                                            </div>
                                        <?php endforeach; ?>
                                    </dl>
                                </section>
                            <?php endforeach; ?>
                            <a class="site-link d-inline-flex align-items-center mt-2" style="min-height:44px" href="/services/<?= (int)($parentId > 0 ? $parentId : $service['id']) ?>#dns-records">Review all saved DNS records</a>
                        </details>
                        <?php endif; ?>

                        <div class="vstack gap-3">
                            <h3 class="h6 mb-0" id="saved-mailboxes" tabindex="-1">Saved mailboxes</h3>
                            <?php if (!empty($emailDirectory['exactMailbox']) && $emailDirectory['mailboxes'] !== [] && $emailDirectory['mailboxListQuery'] !== []):
                                $mailboxReturnQuery = $emailDirectory['mailboxListQuery'];
                                if ($emailDirectory['forwarderQuery'] !== '') $mailboxReturnQuery['forwarder_search'] = $emailDirectory['forwarderQuery'];
                                $mailboxReturnUrl = '/services/' . (int)$service['id'] . '?'
                                    . http_build_query($mailboxReturnQuery, '', '&', PHP_QUERY_RFC3986) . '#saved-mailboxes';
                                ?>
                                <p class="mb-0"><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="<?= e($mailboxReturnUrl) ?>">Back to filtered mailboxes</a></p>
                            <?php endif; ?>
                            <?php if ($emailDirectory['mailboxes'] !== []): ?>
                                <p class="small text-muted mb-0">Active is a saved mailbox status. It does not confirm sign-in or mail delivery.</p>
                            <?php endif; ?>
                            <?php if (!empty($emailDirectory['exactMailbox']) && !$emailDirectory['mailboxes']): ?>
                                <p class="text-muted mb-0">No saved mailbox matches that reference on this email service.</p>
                            <?php elseif (!$service['mailboxes']): ?>
                                <p class="text-muted mb-0"><?= !empty($service['mailboxes_incomplete'])
                                    ? 'No mailboxes can be shown until the domain links are confirmed.'
                                    : 'No mailboxes created yet.' ?></p>
                            <?php elseif (!$emailDirectory['mailboxes'] && !empty($emailDirectory['storageReview'])): ?>
                                <p class="text-muted mb-0">No matching mailbox has a recent saved storage warning. Missing or older measurements are not counted.</p>
                            <?php elseif (!$emailDirectory['mailboxes']): ?>
                                <p class="text-muted mb-0">No mailboxes match these filters. Try another address or status, or show all.</p>
                            <?php endif; ?>
                            <?php if ($emailDirectory['mailboxPages'] > 1): ?>
                                <?php
                                $mailboxFilters = array_filter(['mailbox_search'=>$emailDirectory['mailboxQuery'],
                                    'mailbox_state'=>$emailDirectory['mailboxState'], 'mailbox_domain'=>$emailDirectory['mailboxDomain'],
                                    'forwarder_search'=>$emailDirectory['forwarderQuery'],
                                    'mailbox_storage'=>!empty($emailDirectory['storageReview']) ? 'review' : ''], static fn (string $value): bool => $value !== '');
                                $mailboxPageLink = static fn (int $page): string => '/services/' . (int)$service['id'] . '?'
                                    . http_build_query($mailboxFilters + ['mailbox_page'=>$page], '', '&', PHP_QUERY_RFC3986) . '#saved-mailboxes';
                                ?>
                                <nav class="d-flex align-items-center flex-wrap gap-2" aria-label="Mailbox pages">
                                    <?php if ($emailDirectory['mailboxPage'] > 1): ?>
                                        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                                           href="<?= e($mailboxPageLink($emailDirectory['mailboxPage'] - 1)) ?>">Previous mailboxes</a>
                                    <?php endif; ?>
                                    <span class="small text-muted">Page <?= $emailDirectory['mailboxPage'] ?> of <?= $emailDirectory['mailboxPages'] ?></span>
                                    <?php if ($emailDirectory['mailboxPage'] < $emailDirectory['mailboxPages']): ?>
                                        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                                           href="<?= e($mailboxPageLink($emailDirectory['mailboxPage'] + 1)) ?>">Next mailboxes</a>
                                    <?php endif; ?>
                                </nav>
                            <?php endif; ?>
                            <?php
                            $mailboxStatusPolicy = new \App\Services\MailboxStatusPolicy();
                            $webmailAvailability = $directSiteVisit && isset($app, $authUser)
                                && \App\Controllers\SiteConnectionController::canOfferWorkspace($authUser)
                                ? \App\Services\WebmailAccess::directory($app, $service, $emailDirectory['mailboxes'])
                                : [];
                            ?>
                            <?php foreach ($emailDirectory['mailboxes'] as $mailbox): ?>
                                <?php
                                $mailboxTarget = $mailbox['status'] === 'suspended' ? 'active' : 'suspended';
                                $mailboxBlockReason = $mailboxStatusPolicy->recordedBlockReason($service, $mailbox, $mailboxTarget);
                                ?>
                                <section class="site-mailbox border rounded p-3 bg-white" aria-labelledby="mailbox-address-<?= (int) $mailbox['id'] ?>">
                                    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                                        <div>
                                            <h3 class="h6 mb-1 text-break" tabindex="-1" style="scroll-margin-top:1rem" id="mailbox-address-<?= (int) $mailbox['id'] ?>"><?= e($mailbox['email_address']) ?></h3>
                                            <div class="small text-muted"><?= e((string) ($mailbox['display_name'] ?: 'No display name')) ?></div>
                                        </div>
                                        <span class="<?= e(status_class($mailbox['status'])) ?>"><?= e($mailbox['status']) ?></span>
                                    </div>
                                    <?php if (!empty($webmailAvailability[$mailbox['id']])): ?>
                                        <a class="btn btn-outline-primary d-inline-flex align-items-center mb-2" style="min-height:44px"
                                           href="/services/<?= (int) $service['id'] ?>/mailboxes/<?= (int) $mailbox['id'] ?>/webmail">
                                            Open webmail<span class="visually-hidden"> for <?= e($mailbox['email_address']) ?></span>
                                        </a>
                                    <?php elseif (isset($webmailAvailability[$mailbox['id']])): ?>
                                        <p class="small mb-2">Webmail is unavailable for this address. Check the website and domain status, then refresh mailbox settings.</p>
                                    <?php endif; ?>
                                    <?php $mailNotice('business-email', (int) $mailbox['id']); ?>
                                    <div class="small text-muted mb-3">Quota <?= e((string) $mailbox['quota_mb']) ?> MB<?php if ($mailbox['provisioned_at']): ?> / provisioned <?= e((string) $mailbox['provisioned_at']) ?><?php endif; ?></div>
                                    <?php if (\App\Services\EmailDirectorySearch::savedServiceHold($mailbox)): ?>
                                        <p class="small mb-1"><strong>Email service hold on record.</strong> The mailbox status above is saved separately. This is not a live sign-in check.</p>
                                    <?php endif; ?>

                                    <?php if (isset($savedMailboxStorage)):
                                        $storageSample = $savedMailboxStorage[(int)$mailbox['id']] ?? null;
                                    ?>
                                        <?php if ($storageSample === null): ?>
                                            <p class="small text-muted">Storage use: no verified measurement saved.</p>
                                        <?php else:
                                            $storageWarning = $storageSample['capacityWarning'] ?? null;
                                            $usedMiB = $storageSample['usedBytes'] / 1048576;
                                            $limitMiB = intdiv($storageSample['limitBytes'], 1048576);
                                            $limitLabel = number_format($limitMiB) . ' MiB';
                                            $amount = $storageSample['usedBytes'] === 0 ? '0 MiB' : ($usedMiB < 0.1 ? 'less than 0.1 MiB' : number_format($usedMiB, 1) . ' MiB');
                                            $roundedUpToLimit = $storageSample['usedBytes'] < $storageSample['limitBytes']
                                                && round($usedMiB, 1) >= $limitMiB;
                                            $usageLabel = $roundedUpToLimit ? 'just under the ' . $limitLabel . ' limit' : $amount . ' of ' . $limitLabel;
                                        ?>
                                            <p class="small">Recorded storage use: <strong><?= e($usageLabel) ?></strong>
                                                · <time datetime="<?= e($storageSample['observedAt']) ?>"><?= e($storageSample['observedAt']) ?></time>.
                                                <?= $storageSample['stale'] ? 'This measurement is more than 24 hours old.' : 'This is not a live reading.' ?>
                                            </p>
                                            <?php if ($storageWarning !== null): ?>
                                                <div class="alert alert-warning small" aria-label="Recorded mailbox capacity">
                                                    <p class="mb-1"><strong><?= $storageWarning === 'reached'
                                                        ? 'At or above the mailbox limit when measured'
                                                        : 'Near the mailbox limit when measured' ?></strong></p>
                                                    <p class="mb-0">Check current storage in your mail app. If the mailbox is still close to full, free up space or ask SiteCritter support about more storage. This measurement does not confirm a delivery problem.</p>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($mailbox['status'] === 'failed' || !empty($mailbox['last_error'])): ?>
                                        <p class="small text-danger mb-1"><?= $mailbox['status'] === 'failed'
                                            ? 'Mailbox setup did not complete.'
                                            : 'The last mailbox update did not complete.' ?></p>
                                        <p class="small mb-3">If you contact SiteCritter support, include this mailbox address. Never share its password.</p>
                                    <?php endif; ?>
                                    <?php if ($emailActive && empty($service['parent_hold_service_id'])
                                        && $mailbox['status'] === 'active' && empty($mailbox['service_hold'])
                                        && !empty($mailbox['provisioned_at']) && !empty($mailbox['mailbox_path'])): ?>
                                        <div class="mb-3">
                                            <?php
                                            $mailSetupMailbox = $mailbox;
                                            require __DIR__ . '/partials/mail-settings-copy.php';
                                            unset($mailSetupMailbox);
                                            ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($directSiteVisit): ?>
                                    <div class="site-mailbox-tools">
                                        <details class="site-mailbox-action">
                                            <summary aria-label="Change password for <?= e($mailbox['email_address']) ?>">Change password</summary>
                                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes/<?= e((string) $mailbox['id']) ?>/password">
                                                <?= csrf_input() ?>
                                                <?php require __DIR__ . '/partials/mailbox-return-fields.php'; ?>
                                                <label class="form-label" for="mailbox-password-<?= (int) $mailbox['id'] ?>">New password</label>
                                                <input class="form-control" id="mailbox-password-<?= (int) $mailbox['id'] ?>" type="password" name="password" autocomplete="new-password" aria-describedby="mailbox-address-<?= (int) $mailbox['id'] ?> mailbox-password-hint-<?= (int) $mailbox['id'] ?>" required>
                                                <small id="mailbox-password-hint-<?= (int) $mailbox['id'] ?>" class="form-text d-block mb-3">Use 10 to 72 bytes. Some characters use more than one byte.</small>
                                                <button class="btn btn-outline-primary btn-sm w-100" type="submit" aria-label="<?= e('Update password for ' . $mailbox['email_address']) ?>">Update password</button>
                                            </form>
                                        </details>
                                        <div>
                                            <?php if ($mailboxBlockReason === null): ?>
                                                <details class="site-mailbox-action">
                                                    <summary aria-label="<?= e(($mailboxTarget === 'active' ? 'Reactivate' : 'Suspend') . ' ' . $mailbox['email_address']) ?>"><?= $mailboxTarget === 'active' ? 'Reactivate' : 'Suspend' ?> mailbox</summary>
                                                <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes/<?= e((string) $mailbox['id']) ?>/status">
                                                    <?= csrf_input() ?>
                                                <?php require __DIR__ . '/partials/mailbox-return-fields.php'; ?>
                                                    <input type="hidden" name="status" value="<?= e($mailboxTarget) ?>">
                                                    <div class="small text-muted mb-3">Temporarily disable or restore mailbox access.</div>
                                                    <button class="btn btn-outline-secondary btn-sm w-100" type="submit" aria-label="<?= e(($mailboxTarget === 'active' ? 'Reactivate mailbox ' : 'Suspend mailbox ') . $mailbox['email_address']) ?>"><?= $mailboxTarget === 'active' ? 'Reactivate mailbox' : 'Suspend mailbox' ?></button>
                                                </form>
                                                </details>
                                            <?php else: ?>
                                                <div class="border rounded p-3 h-100">
                                                    <h4 class="h6">Mailbox access</h4>
                                                    <p class="small mb-0"><?= e($mailbox['status'] === 'failed'
                                                        ? 'Access changes are unavailable until setup succeeds.'
                                                        : $mailboxBlockReason) ?></p>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <details class="site-mailbox-action">
                                            <summary aria-label="Automatic reply for <?= e($mailbox['email_address']) ?>">Automatic reply</summary>
                                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes/<?= e((string) $mailbox['id']) ?>/responder">
                                                <?= csrf_input() ?>
                                                <?php require __DIR__ . '/partials/mailbox-return-fields.php'; ?>
                                                <div class="form-check mb-2">
                                                    <input class="form-check-input" type="checkbox" name="responder_enabled" id="responder_<?= e((string) $mailbox['id']) ?>" aria-describedby="mailbox-address-<?= (int) $mailbox['id'] ?>" value="1" <?= (int) $mailbox['responder_enabled'] === 1 ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="responder_<?= e((string) $mailbox['id']) ?>">Enable automatic reply</label>
                                                </div>
                                                <label class="form-label small" for="mail-subject-<?= (int) $mailbox['id'] ?>">Reply subject</label>
                                                <input class="form-control form-control-sm mb-2" id="mail-subject-<?= (int) $mailbox['id'] ?>" type="text" name="responder_subject" aria-describedby="mailbox-address-<?= (int) $mailbox['id'] ?>" value="<?= e((string) ($mailbox['responder_subject'] ?? '')) ?>">
                                                <label class="form-label small" for="mail-message-<?= (int) $mailbox['id'] ?>">Reply message</label>
                                                <textarea class="form-control form-control-sm mb-3" id="mail-message-<?= (int) $mailbox['id'] ?>" name="responder_message" aria-describedby="mailbox-address-<?= (int) $mailbox['id'] ?>" rows="3"><?= e((string) ($mailbox['responder_message'] ?? '')) ?></textarea>
                                                <button class="btn btn-outline-primary btn-sm w-100" type="submit" aria-label="<?= e('Save automatic reply for ' . $mailbox['email_address']) ?>">Save automatic reply</button>
                                            </form>
                                        </details>
                                    </div>
                                    <?php endif; ?>
                                </section>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($service['service_type'] === 'email_service'): ?>
            <div class="card table-card mt-4" id="forwarders" tabindex="-1">
                <div class="card-body">
                    <h2 class="h5 mb-3">Forwarders</h2>
                    <?php if ($directSiteVisit): ?>
                    <?php $mailNotice('forwarders'); ?>
                    <?php $linkedForwarding = (int) ($service['parent_service_id'] ?? $parentId) > 0;
                    $localForwarderOptions = $linkedForwarding ? \App\Services\WebsiteForwarderDestination::savedOptions($service) : []; ?>
                    <?php if (!$emailActive): ?>
                        <p class="text-muted mb-3"><?= $emailHeld ? 'Forwarder creation is paused while linked hosting is on hold.' : 'This email service must be active before you can create a forwarder.' ?> <a href="#email-setup">Review setup and billing steps</a>.</p>
                    <?php elseif (!$service['domains']): ?>
                        <p class="text-muted mb-0">Attach a domain before creating forwarders.
                            <?php if ($parentId > 0): ?>
                                <a href="/services/<?= $parentId ?>#primary-domain">Connect a domain on the hosting service</a>.
                            <?php endif; ?>
                        </p>
                    <?php elseif ($linkedForwarding && $localForwarderOptions === []): ?>
                        <p class="text-muted mb-3">Create and activate an inbox on this email service before adding a forwarder. <a href="#saved-mailboxes">Review saved mailboxes</a>.</p>
                    <?php else: ?>
                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/forwarders" class="border rounded p-3 bg-white mb-4">
                            <?= csrf_input() ?>
                            <div class="site-service-fields">
                                <div class="col-md-4">
                                    <label class="form-label" for="new-forwarder-name">Forwarder name</label>
                                    <input class="form-control" id="new-forwarder-name" type="text" name="source_local_part" maxlength="64" aria-describedby="email-forwarder-name-format" placeholder="sales" required>
                                    <small class="form-text" id="email-forwarder-name-format">Start and end with an English letter or number. Use single periods, underscores or hyphens between them.</small>
                                </div>
                                <div class="col-md-4">
                                    <?php $emailDomainField = 'new-forwarder-domain'; require __DIR__ . '/partials/email-domain-select.php'; ?>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="new-forwarder-destination">Destination</label>
                                    <?php if ($linkedForwarding): ?>
                                        <select class="form-select" id="new-forwarder-destination" name="destination_address" aria-describedby="new-forwarder-destination-help" required>
                                            <option value="">Select an active inbox</option>
                                            <?php foreach ($localForwarderOptions as $inboxAddress): ?>
                                                <option value="<?= e($inboxAddress) ?>"><?= e($inboxAddress) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small class="form-text" id="new-forwarder-destination-help">Choose an existing inbox on this email service. This does not use another inbox slot or verify delivery.</small>
                                    <?php else: ?>
                                        <input class="form-control" id="new-forwarder-destination" type="email" name="destination_address" placeholder="owner@example.com" required>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <button class="btn btn-primary btn-sm mt-3" type="submit">Create forwarder</button>
                        </form>
                    <?php endif; ?>
                    <p class="small text-muted mb-3">Pausing keeps the saved destination but stops routing new messages. It does not recall mail already sent.</p>
                    <?php else: ?>
                        <p>The customer must sign in directly to manage forwarding.</p>
                    <?php endif; ?>
                    <?php $canManageForwarders = $directSiteVisit; require __DIR__ . '/partials/forwarder-directory.php'; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($directSiteVisit && \App\Services\BuilderEnrollmentPolicy::allows($service)): ?>
                <div class="card table-card mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Recent inbox messages</h2>
                        <div class="vstack gap-3">
                            <?php if (empty($service['website']['recent_submissions'])): ?>
                                <p class="text-muted mb-0">Your inbox is empty.</p>
                            <?php endif; ?>
                            <?php foreach (($service['website']['recent_submissions'] ?? []) as $submission): ?>
                                <a class="border rounded p-3 bg-white d-block text-break" href="/services/<?= (int) $service['id'] ?>/forms/<?= (int) $submission['id'] ?>">
                                    <strong class="d-block"><?= e($submission['submitted_name']) ?></strong>
                                    <span class="small text-muted"><?= e((string) $submission['created_at']) ?> · <?= e($submission['page_title']) ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        <details class="site-service-guidance site-service-task site-saved-dns-task">
            <?php
            $savedDnsCount = count($service['dns_records'] ?? []);
            $dnsSummary = !$isWebsiteService ? ($parentId > 0 ? 'Managed on the linked website' : 'Linked website unavailable')
                : ($savedDnsCount === 0 ? 'No saved records' : $savedDnsCount . ($savedDnsCount === 1 ? ' saved record' : ' saved records'));
            ?>
            <summary class="site-task-summary">
                <span class="site-task-summary-heading"><strong>DNS records</strong><span class="site-task-evidence"><?= e($dnsSummary) ?></span></span>
                <span class="d-block small text-muted fw-normal">See where your domain, website and email are directed.</span>
            </summary>
            <div class="card table-card mt-4" id="dns-records" tabindex="-1">
                <div class="card-body">
                    <h2 class="h5 mb-3">DNS records</h2>
                    <?php if ($parentId > 0): ?>
                        <p class="small text-muted">These DNS records come from the linked hosting service. Open it to review the domain’s DNS and setup options.</p>
                        <?php
                        $linkedDnsQuery = '';
                        if (is_array($dnsRecordFilter ?? null) && ($dnsRecordFilter['notice'] ?? null) === '') {
                            $linkedDnsQuery = http_build_query(array_filter([
                                'dns_type' => $dnsRecordFilter['type'] ?? null,
                                'dns_host' => $dnsRecordFilter['host'] ?? null,
                                'dns_zone' => $dnsRecordFilter['zone'] ?? null,
                            ], static fn (mixed $value): bool => is_string($value) && $value !== ''), '', '&', PHP_QUERY_RFC3986);
                        }
                        ?>
                        <a class="btn btn-outline-secondary d-inline-flex align-items-center mb-3" style="min-height:44px" href="<?= e('/services/' . $parentId . ($linkedDnsQuery !== '' ? '?' . $linkedDnsQuery : '') . '#dns-records') ?>">View DNS records on the hosting service</a>
                    <?php endif; ?>
                    <?php if ($isWebsiteService): ?>
                        <details class="site-service-advanced site-dns-help mb-3">
                            <summary>What DNS settings do</summary>
                            <p>DNS points your domain to your website and directs email to the right mail server. The list below shows saved settings, not a live connection test.</p>
                            <p class="mb-0">Start by connecting a domain that you own. After its DNS is verified, review HTTPS to make sure a certificate is on record.</p>
                        </details>
                    <?php endif; ?>
                    <?php require __DIR__ . '/partials/saved-dns-records.php'; ?>
                    <?php if ($isWebsiteService): ?>
                        <p class="small mb-0 mt-3"><a class="site-task-secondary" href="#ssl">Continue to HTTPS and certificates</a></p>
                    <?php endif; ?>
                </div>
            </div>

        </details>

        <details class="site-service-guidance site-service-task">
            <?php
            $primaryCertificateState = $primaryTlsDomain === null ? null : ($certificateRequests[(int) $primaryTlsDomain['id']] ?? null);
            $primaryCertificateRecord = $primaryTlsDomain === null ? null : ($activeCertificateRecords[(int) $primaryTlsDomain['id']] ?? null);
            $primaryCertificateIssuer = \App\Services\CertificateEvidence::issuer($primaryCertificateRecord['provider'] ?? null);
            $certificateNow = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $primaryCertificateExpiry = \App\Support\SavedTimestamp::parse($primaryCertificateRecord['expires_at'] ?? null);
            $primaryCertificateDatesUsable = \App\Services\CertificateEvidence::hasUsableDateRange(
                \App\Support\SavedTimestamp::parse($primaryCertificateRecord['issued_at'] ?? null), $primaryCertificateExpiry, $certificateNow);
            $primaryCertificateHostname = $primaryCertificateRecord['common_name'] ?? null;
            $primaryCertificateNotice = match (true) {
                $primaryCertificateRecord === null => null,
                !is_string($primaryCertificateHostname) || $primaryCertificateHostname === ''
                    => ['Certificate hostname unavailable', 'This certificate record has no saved hostname. It does not verify live HTTPS for the primary domain.'],
                !\App\Services\CertificateEvidence::matchesHostname($primaryCertificateHostname, $primaryTlsDomain['domain_name'] ?? null)
                    => ['Certificate hostname differs', 'The saved certificate does not match the current primary domain. It does not verify live HTTPS.'],
                $primaryCertificateIssuer !== 'issued' => null,
                !$primaryCertificateDatesUsable
                    => ['Certificate dates need review', 'The saved certificate dates are missing or inconsistent. This record does not verify live HTTPS.'],
                $primaryCertificateExpiry !== null && $primaryCertificateExpiry <= $certificateNow
                    => ['Saved certificate expired', 'The saved certificate has expired. This does not tell you which certificate visitors receive now.'],
                default => null,
            };
            $primaryCertificateReference = \App\Services\CustomerSupportGrants::id($primaryCertificateRecord['id'] ?? null);
            $httpsSummary = !$isWebsiteService ? ($parentId > 0 ? 'Managed on the linked website' : 'Linked website unavailable')
                : match (true) {
                    $tlsTarget['ambiguous'] => 'Primary domains need review',
                    $primaryTlsDomain === null => 'Primary domain needed',
                    $primaryDelegationFailed => 'DNS verification needed',
                    $primaryCertificateNotice !== null => $primaryCertificateNotice[0],
                    $primaryCertificateState === 'active' && $primaryCertificateIssuer === 'simulated' => 'Simulation only',
                    $primaryCertificateState === 'active' && $primaryCertificateIssuer === 'unknown' => 'Issuer unverified',
                    $primaryCertificateState === 'active' => 'Certificate on record',
                    $primaryCertificateState === 'pending' => 'Certificate request pending',
                    !in_array($primaryTlsDomain['status'], ['dns_ready', 'ssl_active'], true) => 'DNS verification needed',
                    default => 'No active certificate on record',
                };
            ?>
            <summary class="site-task-summary">
                <span class="site-task-summary-heading"><strong>HTTPS and certificates</strong><span class="site-task-evidence"><?= e($httpsSummary) ?></span></span>
                <span class="d-block small text-muted fw-normal">Review saved certificate evidence and find your next step.</span>
            </summary>
            <div class="card table-card mt-4" id="ssl" tabindex="-1">
                <div class="card-body">
                    <h2 class="h5 mb-3">SSL certificates</h2>
                    <?php if ($isWebsiteService): ?>
                        <div class="mb-3">
                            <?php if ($hasSavedWebsiteDomains && $primaryTlsDomain === null): ?>
                                <p class="small text-muted mb-2"><?= $tlsTarget['ambiguous'] ? 'More than one domain is marked primary.' : 'Domains are connected, but none is marked primary.' ?> Review this before requesting a certificate for the primary domain.</p>
                                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>#domains">Review connected domains</a>
                            <?php elseif ($primaryTlsDomain === null): ?>
                                <p class="small text-muted mb-2">Connect a primary domain before requesting a certificate.</p>
                                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#primary-domain">Connect a domain</a>
                            <?php else: ?>
                                <p class="small mb-2">Primary domain: <strong class="text-break"><?= e($primaryTlsDomain['domain_name']) ?></strong></p>
                                <?php if ($primaryDelegationFailed): ?>
                                    <p class="small text-muted mb-2">The latest check did not confirm the expected nameservers. Check DNS before requesting a certificate.</p>
                                    <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= (int) $primaryTlsDomain['id'] ?>">Review this domain’s DNS</a>
                                <?php elseif ($primaryCertificateNotice !== null): ?>
                                    <p class="small text-muted mb-2"><?= e($primaryCertificateNotice[1]) ?></p>
                                    <?php if ($primaryCertificateReference !== null): ?>
                                        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="#saved-certificate-<?= $primaryCertificateReference ?>">Review saved certificate</a>
                                    <?php endif; ?>
                                <?php elseif ($primaryCertificateState === 'active' && $primaryCertificateIssuer !== 'issued'): ?>
                                    <p class="small text-muted mb-2"><?= $primaryCertificateIssuer === 'simulated'
                                        ? 'Only a simulated certificate is on record. It does not secure this site.'
                                        : 'The saved record does not identify a supported certificate issuer.' ?></p>
                                    <p class="small text-muted mb-0">Contact SiteCritter support with this domain before relying on HTTPS.</p>
                                <?php elseif ($primaryCertificateState === 'active'): ?>
                                    <p class="small text-muted mb-0">A certificate is listed as active for this domain.</p>
                                <?php elseif ($primaryCertificateState === 'pending'): ?>
                                    <p class="small text-muted mb-0">A certificate request is already pending for this domain.</p>
                                <?php elseif (!in_array($primaryTlsDomain['status'], ['dns_ready', 'ssl_active'], true)): ?>
                                    <p class="small text-muted mb-2">Verify this domain’s DNS before requesting a certificate.</p>
                                    <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>#connected-domain-<?= (int) $primaryTlsDomain['id'] ?>">Review this domain’s DNS</a>
                                <?php elseif (!$directSiteVisit): ?>
                                    <p class="mb-0">The customer must sign in directly to request a certificate.</p>
                                <?php else: ?>
                                    <form method="post" action="/services/<?= e((string) $service['id']) ?>/ssl/request" class="m-0">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="domain_id" value="<?= (int) $primaryTlsDomain['id'] ?>">
                                        <input type="hidden" name="certificate_scope" value="primary">
                                        <button class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" type="submit">Request for primary domain</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($parentId > 0): ?>
                        <p class="small text-muted">These certificates come from the linked hosting service. Open it to review website HTTPS or request a certificate.</p>
                        <a class="btn btn-outline-secondary d-inline-flex align-items-center mb-3" style="min-height:44px" href="/services/<?= $parentId ?>#ssl">View HTTPS certificates on the hosting service</a>
                    <?php elseif ($isEmailService): ?>
                        <p class="small text-muted">Website HTTPS is managed on a website hosting service. No linked hosting service is available from this page.</p>
                    <?php endif; ?>
                    <?php require __DIR__ . '/partials/service-certificates.php'; ?>
                </div>
            </div>

        </details>

            <?php require __DIR__ . '/partials/service-backups.php'; ?>

            <?php require __DIR__ . '/partials/service-activity.php'; ?>
    </div>
</div>
<script data-service-guidance>
(() => {
    // A native menu may shorten the domain. Mirror its current choice as
    // wrapping text, including when the browser restores a saved form.
    for (const label of document.querySelectorAll('[data-mail-domain-name]')) {
        const select = label.previousElementSibling;
        const name = label.querySelector('bdi');
        if (!(select instanceof HTMLSelectElement) || !name) continue;
        const update = () => {
            name.textContent = select.value ? select.selectedOptions[0].textContent : '';
            label.hidden = !select.value;
        };
        select.addEventListener('change', update);
        window.addEventListener('pageshow', update);
        update();
    }
    const revealLinkedGuidance = () => {
        let id;
        try { id = decodeURIComponent(window.location.hash.slice(1)); }
        catch { return; }
        if (!id) return;
        const target = document.getElementById(id);
        if (!target?.closest('.site-service-overview')) return;
        let opened = false;
        for (let parent = target.parentElement; parent; parent = parent.parentElement) {
            if (parent.tagName === 'DETAILS' && !parent.open) {
                parent.open = true;
                opened = true;
            }
        }
        if (opened) target.scrollIntoView({ block: 'start' });
    };
    window.addEventListener('hashchange', revealLinkedGuidance);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', revealLinkedGuidance, { once: true });
    else revealLinkedGuidance();
})();
</script>
