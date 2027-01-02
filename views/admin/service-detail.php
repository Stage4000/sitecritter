<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/service-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$app, $authUser, $backup, $certificate, $certificateFailure] = $scope('app', 'authUser', 'backup', 'certificate', 'certificateFailure');
    [$certificateId, $certificateIssuer, $certificateName, $certificateNow, $certificateState] = $scope('certificateId', 'certificateIssuer', 'certificateName', 'certificateNow', 'certificateState');
    [$certificateStyle, $checkedReleaseBinding, $copy, $domain, $duration] = $scope('certificateStyle', 'checkedReleaseBinding', 'copy', 'domain', 'duration');
    [$event, $expires, $format, $forwarder, $fullAdminPanel] = $scope('event', 'expires', 'format', 'forwarder', 'fullAdminPanel');
    [$initialWaiverInvoice, $invoiceCustomer, $issued, $issuedWindow, $job] = $scope('initialWaiverInvoice', 'invoiceCustomer', 'issued', 'issuedWindow', 'job');
    [$jobId, $latestOffsite, $legacyBackupRestoreBlocked, $legacyRestore, $localBackupVerification] = $scope('jobId', 'latestOffsite', 'legacyBackupRestoreBlocked', 'legacyRestore', 'localBackupVerification');
    [$mailbox, $nextCheck, $offsiteCopyReview, $offsiteVisibleBackupIds, $page] = $scope('mailbox', 'nextCheck', 'offsiteCopyReview', 'offsiteVisibleBackupIds', 'page');
    [$record, $releaseId, $restore, $selectedCheckedRelease, $service] = $scope('record', 'releaseId', 'restore', 'selectedCheckedRelease', 'service');
    [$settingName, $settingValue, $step, $stepLabel, $stepServiceId] = $scope('settingName', 'settingValue', 'step', 'stepLabel', 'stepServiceId');
    [$stepStatus, $submission, $summary] = $scope('stepStatus', 'submission', 'summary');
}
    $fullAdminPanel = \App\Services\AdminSupportPolicy::fullPanel($app, $authUser);
    $invoiceCustomer = \App\Services\CustomerSupportGrants::id($service['customer_id'] ?? null);
    $recordId = \App\Services\CustomerSupportGrants::id($service['id'] ?? null);
    $invoiceUrl = \App\Services\AdminServiceReview::invoices($service);
    $serviceSteps = array_values($service['provisioning_steps'] ?? []);
    $failedSteps = [];
    foreach ($serviceSteps as $index => $step) {
        if (($step['status'] ?? null) === 'failed' && $recordId !== null
            && \App\Services\CustomerSupportGrants::id($step['service_id'] ?? null) === $recordId) {
            $failedSteps[] = $index;
        }
    }
    // Keep the newest records and anything needing attention in the initial view.
    // Preserve the original keys so jump links still point to the right failed step.
    $recordGroups = static function (array $records, ?callable $routine = null, int $initial = 2): array {
        $visible = $more = [];
        foreach ($records as $key => $record) {
            if (count($visible) < $initial || ($routine !== null && !$routine($record))) {
                $visible[$key] = $record;
            } else {
                $more[$key] = $record;
            }
        }
        return $more ? [$visible, $more] : [$visible];
    };
    $moreRecords = static function (string $label, int $remaining, int $total): void {
        ?>
        <summary>
            <span class="record-show">View more <?= e($label) ?></span><span class="record-hide">Show fewer <?= e($label) ?></span>
            <span><span class="record-show"><?= $total - $remaining ?> of </span><?= $total ?> shown</span>
        </summary>
        <?php
    };
    $failureNumber = 0;
?>
<div class="container py-4 site-admin staff-service-record" data-service-record="<?= (int) $recordId ?>">
<?php require __DIR__ . '/partials/service-record-style.php'; ?>
    <script src="/assets/service-review.js" defer></script>
    <header class="service-record-heading" id="service-readiness" tabindex="-1">
        <div>
            <p class="service-record-id">
                Service #<?= (int) $recordId ?>
                <?php if (!empty($service['updated_at'])): ?><span>Updated <?= e((string) $service['updated_at']) ?></span><?php endif; ?>
            </p>
            <h1><?= e($service['name']) ?></h1>
            <p class="text-muted mb-0"><?= e($service['product_name']) ?> · <?= e($service['plan_name']) ?></p>
        </div>
        <a class="btn btn-outline-secondary" data-service-back href="/admin/services">Back to services</a>
        <?php if (($service['status'] ?? '') === 'runtime_ready'): ?>
            <p class="alert alert-warning mb-0" role="status"><?= ($service['service_type'] ?? null) === 'website_hosting'
                ? 'Runtime ready. Public delivery is held pending frontend acceptance.'
                : 'Service has a prepared status. Verify its delivery state before treating it as active.' ?></p>
        <?php endif; ?>
    </header>
    <dl class="service-record-state">
        <div>
            <dt>Customer<?= $invoiceCustomer !== null ? ' #' . $invoiceCustomer : '' ?></dt>
            <dd><?php if ($invoiceCustomer !== null): ?>
                <a href="/admin/customers/<?= $invoiceCustomer ?>"><?= e($service['customer_name']) ?></a>
            <?php else: ?>
                <?= e($service['customer_name']) ?>
            <?php endif; ?></dd>
        </div>
        <div><dt>Status</dt><dd><span class="<?= e(status_class($service['status'])) ?>"><?= e(ucfirst(str_replace('_', ' ', $service['status']))) ?></span></dd></div>
        <div><dt>Billing</dt><dd><span class="<?= e(status_class($service['billing_status'])) ?>"><?= e(\App\Services\AdminServiceBilling::label($service['billing_status'])) ?></span></dd></div>
        <div><dt>Builder in plan</dt><dd><?= (int) $service['builder_enabled'] === 1 ? 'Included' : 'Not included' ?></dd></div>
    </dl>
    <nav class="service-record-jumps" aria-label="Service sections" id="service-sections" tabindex="-1">
        <?php if ($failedSteps): ?>
            <a href="#service-step-<?= $failedSteps[0] ?>" class="service-failures"><?= count($failedSteps) === 1 ? '1 failed step' : count($failedSteps) . ' failed steps' ?></a>
        <?php endif; ?>
        <a href="#provisioning-steps">Setup</a>
        <a href="#service-events">Events</a>
        <a href="#service-website">Website</a>
        <a href="#service-domains">Domains</a>
        <a href="#service-dns">DNS</a>
        <a href="#service-certificates">Certificates</a>
        <a href="#saved-backups">Backups</a>
        <a href="#service-restores">Restores</a>
        <a href="#service-email">Email</a>
        <?php if (!empty($service['mail_forwarders'])): ?><a href="#service-forwarders">Forwarders</a><?php endif; ?>
        <?php if (!empty($service['website']['recent_submissions'])): ?><a href="#service-forms">Forms</a><?php endif; ?>
        <?php if (!empty($service['website']['import_jobs'])): ?><a href="#service-imports">Imports</a><?php endif; ?>
    </nav>

    <?php if (!empty($initialWaiverInvoice)): ?>
        <section class="card table-card mb-4" aria-labelledby="initial-waiver-title">
            <div class="card-body">
                <h2 class="h5" id="initial-waiver-title">Waive initial invoice</h2>
                <p>Waiving invoice #<?= (int) $initialWaiverInvoice['id'] ?> queues setup without collecting this payment. Future renewals are not waived.</p>
                <dl class="row gx-0 gy-3 mb-3 text-break" id="waiver-amounts">
                    <div class="col-12 col-md-6 border-start border-3 border-danger-subtle ps-2 pe-md-2">
                        <dt class="small text-muted">One-time waiver</dt>
                        <dd class="fs-5 fw-semibold mb-0"><?= format_money($initialWaiverInvoice['total_amount']) ?> USD</dd>
                    </div>
                    <div class="col-12 col-md-6 border-start border-3 ps-2">
                        <dt class="small text-muted">Saved renewal</dt>
                        <dd class="fs-5 fw-semibold mb-0">
                            <?= format_money($initialWaiverInvoice['renewal_amount']) ?> USD
                            <?= $initialWaiverInvoice['interval_count'] === 1
                                ? 'per ' . e($initialWaiverInvoice['interval'])
                                : 'every ' . (int) $initialWaiverInvoice['interval_count'] . ' ' . e($initialWaiverInvoice['interval']) . 's' ?>
                            <?php if ($initialWaiverInvoice['renewal_quantity'] > 1): ?>
                                <span class="d-block small fw-normal"><?= (int) $initialWaiverInvoice['renewal_quantity'] ?> inboxes at <?= format_money($initialWaiverInvoice['renewal_unit']) ?> USD each</span>
                            <?php endif; ?>
                        </dd>
                    </div>
                </dl>
                <?php if ($fullAdminPanel): ?>
                <form method="post" action="/admin/services/<?= (int) $service['id'] ?>/waive-initial-invoice">
                    <?= csrf_input() ?>
                    <input type="hidden" name="invoice_id" value="<?= (int) $initialWaiverInvoice['id'] ?>">
                    <input type="hidden" name="waiver_review" value="<?= e($initialWaiverInvoice['review']) ?>">
                    <label class="form-label" for="initial-waiver-reason">Reason for the waiver</label>
                    <input class="form-control mb-3" id="initial-waiver-reason" name="reason" maxlength="280" required>
                    <label class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="confirm_waiver" value="1" aria-describedby="waiver-amounts" required>
                        <span class="form-check-label">I reviewed the renewal and agree to waive only this invoice.</span>
                    </label>
                    <button class="btn btn-outline-danger" type="submit">Waive this invoice</button>
                </form>
                <?php else: ?>
                    <p class="mb-0">Your current staff access can review this invoice but cannot waive it. A platform owner or authorized administrator must make that decision.</p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="card table-card mb-4 service-operations">
        <div class="card-body">
            <div class="row gy-4 gx-0 gx-lg-3 align-items-center">
                <div class="col-lg-7">
                    <h2 class="h5 mb-2">Service operations</h2>
                    <?php if ($invoiceUrl !== null): ?>
                        <a class="site-link" href="<?= e($invoiceUrl) ?>">Review invoices for this service</a>
                    <?php endif; ?>
                    <?php if ($service['suspension_reason']): ?>
                        <div class="small text-muted mb-2">Suspension reason: <?= e($service['suspension_reason']) ?></div>
                    <?php endif; ?>
                    <?php if ($service['suspended_at']): ?>
                        <div class="small text-muted">Suspended at <?= e((string) $service['suspended_at']) ?></div>
                    <?php endif; ?>
                </div>
                <?php if ($fullAdminPanel): ?>
                <div class="col-lg-5">
                    <?php if (!in_array($service['status'], ['suspended', 'suspending'], true)): ?>
                        <form method="post" action="/admin/services/<?= e((string) $service['id']) ?>/suspend">
                            <?= csrf_input() ?>
                            <label class="form-label" for="staff-service-suspend-reason">Suspension reason</label>
                            <input class="form-control mb-2" id="staff-service-suspend-reason" type="text" name="reason" placeholder="Manual non-payment hold">
                            <button class="btn btn-outline-danger w-100" type="submit">Queue suspension</button>
                        </form>
                    <?php else: ?>
                        <form method="post" action="/admin/services/<?= e((string) $service['id']) ?>/reactivate">
                            <?= csrf_input() ?>
                            <button class="btn btn-outline-success w-100" type="submit">Queue reactivation</button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="service-record-sections">
        <div class="service-record-group">
            <div class="card table-card mb-4">
                <div class="card-body">
                    <h2 class="h5 mb-2" id="service-website" tabindex="-1">Saved website records</h2>
                    <p class="small text-muted">These are saved platform records, not a live delivery check.</p>
                    <?php if ($service['website']): ?>
                        <p class="mb-2"><strong>Recorded publish state:</strong> <?= e($service['website']['publish_status']) ?></p>
                        <p class="mb-3"><strong>Site path:</strong> <code><?= e($service['website']['site_path']) ?></code></p>
                        <div class="vstack gap-3">
                            <?php $groups = $recordGroups($service['website']['pages'], static fn ($page) => (int) ($page['is_homepage'] ?? 0) !== 1, 4); ?>
                            <?php foreach ($groups as $extra => $rows): ?>
                                <?php if ($extra): ?>
                                    <details class="service-more">
                                        <?php $moreRecords('pages', count($rows), count($groups[0]) + count($rows)); ?>
                                <?php endif; ?>
                                <div class="table-responsive" tabindex="0" role="region" aria-label="<?= $extra ? 'Additional website pages table' : 'Website pages table' ?>">
                                    <table role="table" <?= $extra ? 'aria-label="Additional saved website pages"' : 'aria-labelledby="service-website"' ?> class="table align-middle mb-0">
                                        <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Page</th><th role="columnheader" scope="col">Slug</th><th role="columnheader" scope="col">Homepage</th></tr></thead>
                                        <tbody role="rowgroup">
                                            <?php if (!$rows): ?>
                                                <tr role="row"><td role="cell" colspan="3" class="text-muted">No saved pages yet.</td></tr>
                                            <?php endif; ?>
                                            <?php foreach ($rows as $page): ?>
                                                <tr role="row">
                                                    <td role="cell"><span class="record-label" aria-hidden="true">Page</span><?= e($page['title']) ?></td>
                                                    <td role="cell"><span class="record-label" aria-hidden="true">Slug</span><code><?= e($page['slug']) ?></code></td>
                                                    <td role="cell"><span class="record-label" aria-hidden="true">Homepage</span><?= (int) $page['is_homepage'] === 1 ? 'Yes' : 'No' ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php if ($extra): ?></details><?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted mb-0">No saved website record is attached. This does not determine whether an existing custom site is served by this hosting service.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-domains" tabindex="-1">Domains</h2>
                    <div class="vstack gap-3">
                        <?php if (!$service['domains']): ?>
                            <p class="text-muted mb-0">No domains attached.</p>
                        <?php endif; ?>
                        <?php foreach ($service['domains'] as $domain): ?>
                            <div id="domain-<?= (int) ($domain['id'] ?? 0) ?>" tabindex="-1" class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="fw-semibold"><?= e($domain['domain_name']) ?></div>
                                        <div class="small text-muted">DNS target: <code><?= e((string) $domain['dns_target']) ?></code></div>
                                        <?php if (!empty($domain['registrar_provider'])): ?>
                                            <div class="small text-muted">Registrar: <?= e((string) $domain['registrar_provider']) ?> / <?= e((string) ($domain['registrar_status'] ?? 'pending')) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($domain['expires_at'])): ?>
                                            <div class="small text-muted">Registrar expiry: <?= e((string) $domain['expires_at']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($domain['registrar_last_error'])): ?>
                                            <div class="small text-danger mt-1">The last registrar update could not confirm this information.</div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="<?= e(status_class($domain['status'])) ?>"><?= e($domain['status']) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="service-record-group">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-events" tabindex="-1">Service events</h2>
                    <?php if (!$service['events']): ?><p class="text-muted mb-0">No service events recorded.</p><?php endif; ?>
                    <div class="vstack gap-3">
                        <?php $groups = $recordGroups($service['events'], static fn ($event) => in_array($event['event_type'] ?? null, [
                            'page_created', 'page_saved', 'page_draft_restored', 'website_published',
                            'website_settings_updated', 'template_applied', 'email_service_provisioned',
                        ], true)); ?>
                        <?php foreach ($groups as $extra => $rows): ?>
                            <?php if ($extra): ?>
                                <details class="service-more">
                                    <?php $moreRecords('events', count($rows), count($groups[0]) + count($rows)); ?>
                                    <div class="vstack gap-3">
                            <?php endif; ?>
                            <?php foreach ($rows as $event): ?>
                                <div class="border rounded p-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="fw-semibold"><?= e(ucfirst(str_replace('_', ' ', $event['event_type']))) ?></div>
                                            <div class="small text-muted"><?= e(\App\Services\BackupActivityCopy::display((string) $event['event_type'], (string) $event['message'])) ?></div>
                                        </div>
                                        <div class="small text-muted"><?= e((string) $event['created_at']) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($extra): ?></div></details><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="provisioning-steps" tabindex="-1">Provisioning steps</h2>
                    <div class="service-setup-context">
                        <div>
                            <a href="#service-readiness">Service #<?= (int) $recordId ?> · <?= e($service['name']) ?></a>
                            <p><?= e($service['customer_name']) ?> · <?= e(ucfirst(str_replace('_', ' ', $service['status']))) ?></p>
                        </div>
                        <a data-service-back href="/admin/services">Back to services</a>
                    </div>
                    <div class="vstack gap-3">
                        <?php if (empty($service['provisioning_steps'])): ?>
                            <p class="text-muted mb-0">No provisioning step telemetry recorded yet.</p>
                        <?php endif; ?>
                        <?php $groups = $recordGroups($serviceSteps, static fn ($step) => ($step['status'] ?? null) === 'completed'); ?>
                        <?php foreach ($groups as $extra => $rows): ?>
                            <?php if ($extra): ?>
                                <details class="service-more">
                                    <?php $moreRecords('steps', count($rows), count($groups[0]) + count($rows)); ?>
                                    <div class="vstack gap-3">
                            <?php endif; ?>
                            <?php foreach ($rows as $index => $step): ?>
                                <?php
                                // Never render persisted worker messages, arbitrary step keys or provider context.
                                [$stepLabel, $nextCheck, $stepStatus] = \App\Services\ProvisioningStepPresentation::describe(
                                    $step['step_key'] ?? null, $step['status'] ?? null
                                );
                                $jobId = \App\Services\CustomerSupportGrants::id($step['job_id'] ?? null);
                                $stepServiceId = \App\Services\CustomerSupportGrants::id($step['service_id'] ?? null);
                                if ($stepServiceId !== \App\Services\CustomerSupportGrants::id($service['id'] ?? null)) {
                                    $jobId = null;
                                }
                                $linkedFailure = ($failedSteps[$failureNumber] ?? null) === $index;
                                ?>
                                <div class="border rounded p-3 bg-white"<?= $linkedFailure ? ' id="service-step-' . $index . '" tabindex="-1"' : '' ?>>
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                        <div>
                                            <div class="fw-semibold"><?= e($stepLabel) ?></div>
                                            <?php if ($stepStatus === 'Failed'): ?>
                                                <p class="small text-muted mb-1"><?= e($nextCheck) ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <span class="<?= e(status_class(strtolower($stepStatus))) ?>"><?= e($stepStatus) ?></span>
                                    </div>
                                    <?php if ($jobId !== null && $stepServiceId !== null): ?>
                                        <?php if ($fullAdminPanel): ?>
                                            <a class="btn btn-outline-secondary mb-2" href="/admin/jobs/<?= $jobId ?>#provisioning-step-timeline">Review provisioning job #<?= $jobId ?></a>
                                        <?php else: ?>
                                            <p class="small mb-1">Provisioning job reference: #<?= $jobId ?></p>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <div class="small text-muted">
                                        Started <?= e((string) $step['started_at']) ?>
                                        <?php if (!empty($step['completed_at'])): ?>
                                            / completed <?= e((string) $step['completed_at']) ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($linkedFailure): ?>
                                        <?php $failureNumber++; ?>
                                        <div class="service-step-return">
                                            <span>Failure <?= $failureNumber ?> of <?= count($failedSteps) ?></span>
                                            <?php if (isset($failedSteps[$failureNumber])): ?>
                                                <a href="#service-step-<?= $failedSteps[$failureNumber] ?>">Next failed step</a>
                                            <?php else: ?>
                                                <a href="#service-sections">Back to service sections</a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($extra): ?></div></details><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-dns" tabindex="-1">DNS records</h2>
                    <div class="vstack gap-3">
                        <?php $groups = $recordGroups($service['dns_records'], null, 4); ?>
                        <?php foreach ($groups as $extra => $rows): ?>
                            <?php if ($extra): ?>
                                <details class="service-more">
                                    <?php $moreRecords('DNS records', count($rows), count($groups[0]) + count($rows)); ?>
                            <?php endif; ?>
                            <div class="table-responsive" tabindex="0" role="region" aria-label="<?= $extra ? 'Additional DNS records table' : 'DNS records table' ?>">
                                <table role="table" <?= $extra ? 'aria-label="Additional DNS records"' : 'aria-labelledby="service-dns"' ?> class="table align-middle mb-0">
                                    <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Zone</th><th role="columnheader" scope="col">Type</th><th role="columnheader" scope="col">Host</th><th role="columnheader" scope="col">Value</th></tr></thead>
                                    <tbody role="rowgroup">
                                        <?php if (!$rows): ?>
                                            <tr role="row"><td role="cell" colspan="4" class="text-muted">No DNS records generated yet.</td></tr>
                                        <?php endif; ?>
                                        <?php foreach ($rows as $record): ?>
                                            <tr role="row">
                                                <td role="cell"><span class="record-label" aria-hidden="true">Zone</span><?= e($record['zone_name']) ?></td>
                                                <td role="cell"><span class="record-label" aria-hidden="true">Type</span><?= e($record['type']) ?></td>
                                                <td role="cell"><span class="record-label" aria-hidden="true">Host</span><code><?= e($record['host']) ?></code></td>
                                                <td role="cell"><span class="record-label" aria-hidden="true">Value</span><code><?= e($record['value']) ?></code></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php if ($extra): ?></details><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-certificates" tabindex="-1">SSL certificates</h2>
                    <p class="small text-muted">These are saved certificate records, not a check of live HTTPS.</p>
                    <?php $certificateNow = new DateTimeImmutable('now', new DateTimeZone('UTC')); ?>
                    <div class="vstack gap-3">
                        <?php if (!$service['certificates']): ?>
                            <p class="text-muted mb-0">No certificates requested.</p>
                        <?php endif; ?>
                        <?php foreach ($service['certificates'] as $certificate): ?>
                            <?php
                            $certificateId = \App\Services\CustomerSupportGrants::id($certificate['id'] ?? null);
                            $certificateName = $certificate['common_name'] ?? null;
                            $certificateName = is_string($certificateName) && filter_var($certificateName, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
                                ? $certificateName : 'Hostname unavailable';
                            $certificateIssuer = \App\Services\CertificateEvidence::issuer($certificate['provider'] ?? null);
                            $issued = \App\Support\SavedTimestamp::parse($certificate['issued_at'] ?? null);
                            $expires = \App\Support\SavedTimestamp::parse($certificate['expires_at'] ?? null);
                            $issuedWindow = $certificateIssuer === 'issued' && $issued !== null && $expires !== null && $expires > $issued;
                            $certificateState = match ($certificate['status'] ?? null) {
                                'pending' => 'Pending', 'failed' => 'Failed', 'expired' => 'Expired on record',
                                'active' => match (true) {
                                    $certificateIssuer === 'simulated' => 'Simulation only',
                                    $certificateIssuer !== 'issued' => 'Issuer unverified',
                                    !$issuedWindow => 'Expiry unknown',
                                    $expires <= $certificateNow => 'Expired on record',
                                    default => 'Recorded active',
                                },
                                default => 'Status unavailable',
                            };
                            $certificateStyle = match ($certificateState) {'Recorded active'=>'active','Failed','Expired on record'=>'failed',default=>'pending'};
                            $certificateFailure = \App\Services\CertificateEvidence::staffFailure($certificate['status'] ?? null, $certificate['last_error'] ?? null);
                            ?>
                            <div<?= $certificateId !== null ? ' id="certificate-' . $certificateId . '" tabindex="-1"' : '' ?> class="border rounded p-3 bg-white">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <div class="fw-semibold text-break"><?= e($certificateName) ?></div>
                                        <div class="small text-muted"><?= $certificateId === null ? 'Certificate reference unavailable' : 'Certificate #' . $certificateId ?></div>
                                    </div>
                                    <span class="<?= e(status_class($certificateStyle)) ?>"><?= e($certificateState) ?></span>
                                </div>
                                <?php if ($issuedWindow): ?>
                                    <p class="small mb-2">Saved issuance: <?= e($issued->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i') . ' UTC') ?>.
                                        Saved expiry: <?= e($expires->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i') . ' UTC') ?>.</p>
                                <?php endif; ?>
                                <?php if ($certificateFailure !== null): ?>
                                    <p class="small mb-1"><strong><?= $certificateState === 'Failed' ? 'Certificate request needs review.' : 'Latest certificate update needs review.' ?></strong> <?= e($certificateFailure['reason']) ?></p>
                                    <p class="small mb-0"><?= e($certificateFailure['next']) ?> Saved records do not verify live HTTPS.</p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="saved-backups" tabindex="-1">Backups</h2>
                    <?php if (isset($localBackupVerification)): ?>
                        <section class="border rounded p-3 mb-3" aria-labelledby="local-backup-verification">
                            <h3 class="h6" id="local-backup-verification" tabindex="-1">Local check for backup #<?= (int) $localBackupVerification['reference'] ?></h3>
                            <p class="mb-1"><?= e(match ($localBackupVerification['status']) {
                                'matched' => 'The local file matches the saved size and checksum.',
                                'unverified' => 'The local file could not be verified. It may be missing, changed, or lack usable verification details.',
                                default => 'No completed backup with that reference is available for this service.',
                            }) ?></p>
                            <p class="small text-muted mb-0">Read-only check. This does not test a restore, verify a remote copy, or change the website.</p>
                        </section>
                    <?php endif; ?>
                    <?php if (empty($legacyBackupRestoreBlocked)): ?>
                        <p class="small text-muted"><?= e(\App\Services\BackupRecoveryScope::DESCRIPTION) ?></p>
                    <?php endif; ?>
                    <?php
                    $offsiteVisibleBackupIds = array_fill_keys(array_column($service['backups'], 'id'), true);
                    require __DIR__ . '/partials/offsite-backup-review.php';
                    ?>
                    <?php $restorePending = array_intersect(['queued', 'running'], array_column($service['backup_restores'] ?? [], 'status')) !== []; ?>
                    <?php if (!empty($legacyBackupRestoreBlocked)): ?>
                        <?php if ($restorePending): ?>
                            <p class="small">A restore is queued or running for this service. <a class="site-link" href="#service-restores">Check restore history</a> before requesting another repair.</p>
                        <?php elseif (!empty($checkedReleaseBinding)): ?>
                            <p class="small">Use a checked release backup to repair saved release data for this website. Repair leaves drafts and the current selection unchanged. Only the owner can select the repaired release.</p>
                        <?php else: ?>
                            <div class="border-start border-warning border-3 ps-3 mb-3">
                                <h3 class="h6 mb-1">Release repair unavailable</h3>
                                <p class="small mb-0">Check that the service is active and the original website, owner and primary address still match the configured destination. Leave the current selection in place until these checks pass.</p>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <div class="vstack gap-3">
                        <?php if (!$service['backups']): ?>
                            <p class="text-muted mb-0">No backups created.</p>
                        <?php endif; ?>
                        <?php foreach ($service['backups'] as $backup): ?>
                            <?php
                            $summary = $backup['content_summary'] ?? [];
                            $format = $summary['version'] ?? 1;
                            $releaseId = \App\Services\BackupRecoveryScope::checkedReleaseId($summary);
                            $legacyRestore = $format === 1 && empty($legacyBackupRestoreBlocked);
                            ?>
                            <div class="border rounded p-3 bg-white" id="saved-backup-<?= (int) $backup['id'] ?>" tabindex="-1">
                                <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e(ucfirst((string) $backup['backup_type'])) ?> backup #<?= (int) $backup['id'] ?></div>
                                        <div class="small text-muted"><?= e((string) $backup['created_at']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($backup['status'])) ?>"><?= e($backup['status']) ?></span>
                                </div>
                                <?php if (!empty($backup['content_summary'])): ?>
                                    <div class="small text-muted mb-2">
                                        <?= $format === 2 ? 'Checked release backup' : (!empty($summary['has_website']) ? 'Website snapshot' : 'Metadata-only snapshot') ?>
                                        <?php if (isset($backup['content_summary']['page_count'])): ?>
                                            / <?= e((string) $backup['content_summary']['page_count']) ?> <?= (string) $backup['content_summary']['page_count'] === '1' ? 'page' : 'pages' ?>
                                        <?php endif; ?>
                                        <?php if (!empty($backup['content_summary']['publish_status'])): ?>
                                            / <?= e((string) $backup['content_summary']['publish_status']) ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($backup['storage_path']): ?>
                                    <details class="small text-muted">
                                        <summary class="py-2" style="min-height:44px">Local storage path</summary>
                                        <code class="text-break"><?= e($backup['storage_path']) ?></code>
                                    </details>
                                <?php endif; ?>
                                <?php if ($backup['last_error']): ?>
                                    <div class="small text-danger"><?= e($backup['last_error']) ?></div>
                                <?php endif; ?>
                                <?php if (isset($offsiteCopyReview) && $backup['status'] === 'completed'): ?>
                                    <p class="mb-2 mt-2"><a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                                        href="/admin/services/<?= (int) $service['id'] ?>?verify_saved_backup=<?= (int) $backup['id'] ?>#local-backup-verification"
                                        aria-label="Verify local file for backup #<?= (int) $backup['id'] ?>">Verify local backup file</a></p>
                                <?php endif; ?>
                                <?php if ($legacyRestore && $backup['status'] === 'completed' && !\App\Services\BackupSnapshotIntegrity::isVerifiable($summary['integrity'] ?? null)): ?>
                                    <p class="small text-warning mt-2 mb-0">Verification metadata unavailable. Create a new backup before restoring.</p>
                                <?php endif; ?>
                                <?php if ($fullAdminPanel && $legacyRestore && $backup['status'] === 'completed' && !empty($summary['has_website']) && \App\Services\BackupSnapshotIntegrity::isVerifiable($summary['integrity'] ?? null)): ?>
                                    <form class="mt-3" method="post" action="/admin/services/<?= e((string) $service['id']) ?>/backups/<?= e((string) $backup['id']) ?>/restore">
                                        <?= csrf_input() ?>
                                        <button class="btn btn-outline-primary btn-sm" type="submit">Restore builder content and settings</button>
                                    </form>
                                <?php elseif ($fullAdminPanel && !$restorePending && $format === 2 && $backup['status'] === 'completed'): ?>
                                    <?php if ($releaseId === null || !is_string($backup['storage_path']) || trim($backup['storage_path']) === ''): ?>
                                        <p class="small text-warning-emphasis mt-2 mb-0">This backup is missing the file location or verification details needed for repair.</p>
                                    <?php elseif (empty($checkedReleaseBinding)): ?>
                                        <p class="small mt-2 mb-0">Repair unavailable for this destination.</p>
                                    <?php elseif ($releaseId === ($selectedCheckedRelease ?? null)): ?>
                                        <p class="small mt-2 mb-0">The owner must withdraw this release or select another one before repair.</p>
                                    <?php else: ?>
                                        <form class="mt-3" method="post" action="/admin/services/<?= e((string) $service['id']) ?>/backups/<?= e((string) $backup['id']) ?>/restore">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="recovery_scope" value="<?= e(\App\Services\CheckedBuilderReleaseBackup::SCOPE) ?>">
                                            <button class="btn btn-outline-primary btn-sm" style="min-height:44px" type="submit">Repair saved release data<span class="visually-hidden"> from backup #<?= (int) $backup['id'] ?></span></button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4 restore-history-card">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-restores" tabindex="-1">Restore history</h2>
                    <div class="vstack gap-3">
                        <?php if (empty($service['backup_restores'])): ?>
                            <p class="text-muted mb-0">No restore activity recorded.</p>
                        <?php endif; ?>
                        <?php
                        // Older recorded routine outcomes can be collapsed; warnings and
                        // unconfirmed or incomplete records must always remain in sight.
                        $groups = $recordGroups(($service['backup_restores'] ?? []), static function ($restore): bool {
                            if (!empty($restore['last_error'])) { return false; }
                            return match ($restore['status'] ?? null) {
                                'completed' => \App\Services\BackupRecoveryScope::savedExecutionTime($restore) !== null,
                                'cancelled' => \App\Services\BackupRecoveryScope::savedRestoreTimes($restore)['outcome'] !== null,
                                default => false,
                            };
                        });
                        ?>
                        <?php foreach ($groups as $extra => $rows): ?>
                            <?php if ($extra): ?>
                                <details class="service-more">
                                    <?php $moreRecords('restores', count($rows), count($groups[0]) + count($rows)); ?>
                                    <div class="vstack gap-3">
                            <?php endif; ?>
                            <?php foreach ($rows as $restore): ?>
                                <div class="border rounded p-3 bg-white restore-history-record">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <div class="fw-semibold">Restore from backup #<?= e((string) $restore['backup_id']) ?></div>
                                            <div class="small text-muted">
                                                Requested <?= e((string) $restore['created_at']) ?>
                                                <?php if ($restore['requested_by_name']): ?>
                                                    by <?= e((string) $restore['requested_by_name']) ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <span class="<?= e(status_class($restore['status'])) ?>"><?= e($restore['status']) ?></span>
                                    </div>
                                    <?php require __DIR__ . '/partials/restore-execution-status.php'; ?>
                                    <?php if ($restore['started_at']): ?>
                                        <div class="small text-muted">Started <?= e((string) $restore['started_at']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($restore['completed_at']): ?>
                                        <div class="small text-muted"><?= $restore['status'] === 'cancelled' ? 'Withdrawn' : 'Completed' ?> <?= e((string) $restore['completed_at']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($restore['notes']): ?>
                                        <div class="small text-muted mt-2"><?= e((string) $restore['notes']) ?></div>
                                    <?php endif; ?>
                                    <?php if ($restore['last_error']): ?>
                                        <div class="small text-danger mt-2"><?= e((string) $restore['last_error']) ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($extra): ?></div></details><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-forms" tabindex="-1">Recent form submissions</h2>
                    <div class="vstack gap-3">
                        <?php if (empty($service['website']) || empty($service['website']['recent_submissions'])): ?>
                            <p class="text-muted mb-0">No form submissions recorded.</p>
                        <?php endif; ?>
                        <?php $groups = $recordGroups(($service['website']['recent_submissions'] ?? [])); ?>
                        <?php foreach ($groups as $extra => $rows): ?>
                            <?php if ($extra): ?>
                                <details class="service-more">
                                    <?php $moreRecords('submissions', count($rows), count($groups[0]) + count($rows)); ?>
                                    <div class="vstack gap-3">
                            <?php endif; ?>
                            <?php foreach ($rows as $submission): ?>
                                <div class="border rounded p-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <div class="fw-semibold"><?= e($submission['submitted_name']) ?></div>
                                            <div class="small text-muted"><?= e($submission['submitted_email']) ?><?php if ($submission['submitted_phone']): ?> / <?= e($submission['submitted_phone']) ?><?php endif; ?></div>
                                        </div>
                                        <div class="small text-muted"><?= e((string) $submission['created_at']) ?></div>
                                    </div>
                                    <div class="small text-muted mb-2">Page <?= e($submission['page_title']) ?></div>
                                    <?php if (isset($submission['choice_question'], $submission['choice_answer'])): ?>
                                        <dl class="small mb-2 text-break">
                                            <dt dir="auto"><?= e($submission['choice_question']) ?></dt>
                                            <dd dir="auto"><?= e($submission['choice_answer']) ?></dd>
                                        </dl>
                                    <?php endif; ?>
                                    <div class="small"><?= nl2br(e($submission['submitted_message'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($extra): ?></div></details><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-email" tabindex="-1">Business email</h2>
                    <div class="small text-muted mb-3"><?= e((string) count($service['mailboxes'])) ?> / <?= e((string) $service['email_accounts']) ?> mailboxes used</div>
                    <?php if (isset($service['mail_settings']['imap_port'], $service['mail_settings']['smtp_port'])): ?>
                        <dl class="small text-muted mb-3">
                            <?php foreach (($service['mail_settings']['connection_lines'] ?? \App\Services\MailAppSetupNote::connectionLines($service['mail_settings'])) as $settingName => $settingValue): ?>
                                <dt><?= e($settingName) ?></dt><dd class="mb-1"><code><?= e($settingValue) ?></code></dd>
                            <?php endforeach; ?>
                        </dl>
                    <?php else: ?>
                    <div class="small text-muted mb-3">IMAP/SMTP host <code><?= e($service['mail_settings']['hostname']) ?></code> using <?= e($service['mail_settings']['security']) ?></div>
                    <?php endif; ?>
                    <div class="vstack gap-3">
                        <?php if (!$service['mailboxes']): ?>
                            <p class="text-muted mb-0">No mailboxes provisioned.</p>
                        <?php endif; ?>
                        <?php foreach ($service['mailboxes'] as $mailbox): ?>
                            <div class="border rounded p-3 bg-white" id="staff-mailbox-<?= (int) $mailbox['id'] ?>" tabindex="-1">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($mailbox['email_address']) ?></div>
                                        <div class="small text-muted"><?= e((string) ($mailbox['display_name'] ?: 'No display name')) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($mailbox['status'])) ?>"><?= e($mailbox['status']) ?></span>
                                </div>
                                <div class="small text-muted">Quota <?= e((string) $mailbox['quota_mb']) ?> MB<?php if ($mailbox['provisioned_at']): ?> / provisioned <?= e((string) $mailbox['provisioned_at']) ?><?php endif; ?></div>
                                <?php if ((int) $mailbox['responder_enabled'] === 1): ?>
                                    <div class="small text-muted mt-2">Autoresponder: <?= e((string) $mailbox['responder_subject']) ?></div>
                                <?php endif; ?>
                                <?php if (($mailbox['status'] ?? null) === 'failed' || !empty($mailbox['last_error'])): ?>
                                    <p class="small text-danger mt-2 mb-1">Mailbox needs review.</p>
                                    <a class="small d-inline-flex align-items-center" style="min-height:44px" href="/admin/jobs?job_status=failed">Review failed jobs</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-forwarders" tabindex="-1">Forwarders</h2>
                    <div class="vstack gap-3">
                        <?php if (!$service['mail_forwarders']): ?>
                            <p class="text-muted mb-0">No forwarders configured.</p>
                        <?php endif; ?>
                        <?php $groups = $recordGroups($service['mail_forwarders']); ?>
                        <?php foreach ($groups as $extra => $rows): ?>
                            <?php if ($extra): ?>
                                <details class="service-more">
                                    <?php $moreRecords('forwarders', count($rows), count($groups[0]) + count($rows)); ?>
                                    <div class="vstack gap-3">
                            <?php endif; ?>
                            <?php foreach ($rows as $forwarder): ?>
                                <div class="border rounded p-3 bg-white">
                                    <div class="fw-semibold"><?= e($forwarder['source_address']) ?></div>
                                    <div class="small text-muted">Destination <?= e($forwarder['destination_address']) ?></div>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($extra): ?></div></details><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3" id="service-imports" tabindex="-1">Import jobs</h2>
                    <div class="vstack gap-3">
                        <?php if (empty($service['website']) || empty($service['website']['import_jobs'])): ?>
                            <p class="text-muted mb-0">No import jobs recorded.</p>
                        <?php endif; ?>
                        <?php $groups = $recordGroups(($service['website']['import_jobs'] ?? []), static fn ($job) =>
                            ($job['status'] ?? null) === 'completed' && empty($job['last_error'])
                            && empty($job['report']['unsupported_or_missing'])); ?>
                        <?php foreach ($groups as $extra => $rows): ?>
                            <?php if ($extra): ?>
                                <details class="service-more">
                                    <?php $moreRecords('imports', count($rows), count($groups[0]) + count($rows)); ?>
                                    <div class="vstack gap-3">
                            <?php endif; ?>
                            <?php foreach ($rows as $job): ?>
                                <div class="border rounded p-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <div class="fw-semibold"><?= e($job['original_filename']) ?></div>
                                            <div class="small text-muted">Stage <?= e($job['stage']) ?></div>
                                        </div>
                                        <span class="<?= e(status_class($job['status'])) ?>"><?= e($job['status']) ?></span>
                                    </div>
                                    <div class="small text-muted mb-2">Imported pages <?= e((string) $job['imported_pages']) ?></div>
                                    <?php if (!empty($job['report']['unsupported_or_missing'])): ?>
                                        <div class="small text-muted mb-2">Unsupported: <?= e(implode('; ', $job['report']['unsupported_or_missing'])) ?></div>
                                    <?php endif; ?>
                                    <?php if ($job['last_error']): ?>
                                        <div class="small text-danger"><?= e($job['last_error']) ?></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <?php if ($extra): ?></div></details><?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
