<?php if (($service['status'] ?? '') === 'runtime_ready'): ?>
<div class="alert alert-warning">Runtime ready. Public delivery is held pending frontend acceptance.</div>
<?php endif; ?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <p class="text-muted small mb-1"><?= e($service['product_name']) ?></p>
            <h1 class="h3 mb-1"><?= e($service['name']) ?></h1>
            <p class="text-muted mb-0">Service lifecycle, website output, and connected domains in one place.</p>
        </div>
        <div class="d-flex gap-2">
            <?php if (!empty($service['website']) || isset($website)): ?>
                <a class="btn btn-outline-primary" style="min-height:44px" href="/services/<?= e((string)$service['id']) ?>/forms">Messages</a>
            <?php endif; ?>
            <?php if (\App\Services\BuilderEnrollmentPolicy::allows($service)): ?>
                <a class="btn btn-primary" href="/services/<?= e((string) $service['id']) ?>/builder">Open builder</a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="/dashboard">Back to dashboard</a>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Status</div><div class="<?= e(status_class($service['status'])) ?> mt-2"><?= e($service['status']) ?></div></div></div></div>
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Billing</div><div class="<?= e(status_class($service['billing_status'])) ?> mt-2"><?= e($service['billing_status']) ?></div></div></div></div>
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Storage</div><div class="h4 mt-2 mb-0"><?= e((string) $service['storage_gb']) ?> GB</div></div></div></div>
        <div class="col-md-3"><div class="card metric-card h-100"><div class="card-body"><div class="text-muted small">Email accounts</div><div class="h4 mt-2 mb-0"><?= e((string) $service['email_accounts']) ?></div></div></div></div>
    </div>

    <?php if ($service['suspension_reason']): ?>
        <div class="container px-0 mb-4">
            <div class="alert alert-warning mb-0">
                <div class="fw-semibold">Service hold</div>
                <div><?= e($service['suspension_reason']) ?></div>
                <?php if ($service['suspended_at']): ?>
                    <div class="small mt-1">Started <?= e((string) $service['suspended_at']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($service['service_type'] === 'email_service' && $service['parent_service']): ?>
        <div class="container px-0 mb-4">
            <div class="alert alert-info mb-0">
                <div class="fw-semibold">Parent hosting service</div>
                <div>Business email inherits domain and SSL authority from <a href="/services/<?= e((string) $service['parent_service']['id']) ?>"><?= e($service['parent_service']['name']) ?></a>.</div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card table-card mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h5 mb-1">Launch checklist</h2>
                    <div class="small text-muted"><?= e((string) $onboarding['completed']) ?> of <?= e((string) $onboarding['total']) ?> steps complete</div>
                </div>
                <span class="small text-muted"><?= e((string) $onboarding['status_label']) ?></span>
            </div>
            <div class="progress mb-3" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= e((string) $onboarding['progress']) ?>">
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
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div class="fw-semibold"><?= e((string) $step['title']) ?></div>
                            <span class="badge <?= e($badgeClass) ?>"><?= e((string) ucfirst($step['status'])) ?></span>
                        </div>
                        <div class="small text-muted"><?= e((string) $step['description']) ?></div>
                        <?php if (!empty($step['action_url']) && !empty($step['action_label'])): ?>
                            <a class="small d-inline-block mt-2" href="<?= e((string) $step['action_url']) ?>"><?= e((string) $step['action_label']) ?></a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card table-card mb-4" id="website">
                <div class="card-body">
                    <h2 class="h5 mb-3">Website</h2>
                    <?php if (\App\Services\BuilderEnrollmentPolicy::allows($service)): ?>
                        <p class="mb-2"><strong>Publish status:</strong> <?= e($service['website']['publish_status']) ?></p>
                        <p class="mb-3"><strong>Site path:</strong> <code><?= e($service['website']['site_path']) ?></code></p>
                        <p class="mb-3"><a href="/services/<?= e((string) $service['id']) ?>/builder">Manage pages and publish settings</a></p>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Page</th><th>Slug</th><th>Homepage</th><th>Updated</th></tr></thead>
                                <tbody>
                                    <?php foreach ($service['website']['pages'] as $page): ?>
                                        <tr>
                                            <td><?= e($page['title']) ?></td>
                                            <td><code><?= e($page['slug']) ?></code></td>
                                            <td><?= (int) $page['is_homepage'] === 1 ? 'Yes' : 'No' ?></td>
                                            <td><?= e((string) $page['updated_at']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php elseif ($service['website']): ?>
                        <p class="mb-3">This website is not enrolled in the builder. Existing custom or legacy website files remain under your current workflow and are not converted automatically.</p>
                        <?php if ($service['service_type'] === 'website_hosting' && !empty($service['builder_enabled'])): ?>
                            <p class="small text-muted">Only an empty website directory can be enrolled here. If you already have website files or old builder content, contact support to plan a backed-up migration instead. Enrollment lets the builder manage future published output.</p>
                            <?php if ($service['status'] === 'active'): ?>
                                <form method="post" action="/services/<?= e((string) $service['id']) ?>/enroll-builder">
                                    <?= csrf_input() ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" name="confirm_builder_enrollment" value="1" id="confirm-builder-enrollment" required>
                                        <label class="form-check-label" for="confirm-builder-enrollment">I want to enroll this empty website and let the builder manage its published output.</label>
                                    </div>
                                    <button class="btn btn-outline-primary" type="submit">Enable website builder</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="mb-0">This plan hosts your custom website. The website builder is not required.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted mb-0">No website record exists yet. Pay the invoice and run the worker to provision it.</p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (\App\Services\BuilderEnrollmentPolicy::allows($service)): ?>
                <div class="card table-card mb-4">
                    <div class="card-body">
                        <h2 class="h5 mb-3">Recent form submissions</h2>
                        <div class="vstack gap-3">
                            <?php if (empty($service['website']['recent_submissions'])): ?>
                                <p class="text-muted mb-0">No submissions received yet.</p>
                            <?php endif; ?>
                            <?php foreach (($service['website']['recent_submissions'] ?? []) as $submission): ?>
                                <div class="border rounded p-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <div class="fw-semibold"><?= e($submission['submitted_name']) ?></div>
                                            <div class="small text-muted"><?= e($submission['submitted_email']) ?><?php if ($submission['submitted_phone']): ?> / <?= e($submission['submitted_phone']) ?><?php endif; ?></div>
                                        </div>
                                        <div class="small text-muted"><?= e((string) $submission['created_at']) ?></div>
                                    </div>
                                    <div class="small text-muted mb-2">From page <?= e($submission['page_title']) ?></div>
                                    <div class="small"><?= nl2br(e($submission['submitted_message'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card table-card mb-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">Backups</h2>
                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/backups" class="m-0">
                            <?= csrf_input() ?>
                            <button class="btn btn-primary btn-sm" type="submit">Back up builder content and settings</button>
                        </form>
                    </div>
                    <div class="vstack gap-3">
                        <?php if (!$service['backups']): ?>
                            <p class="text-muted mb-0">No backups yet.</p>
                        <?php endif; ?>
                        <p class="small text-muted"><?= e(\App\Services\BackupRecoveryScope::DESCRIPTION) ?></p>
                        <?php foreach ($service['backups'] as $backup): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($backup['backup_type']) ?> backup</div>
                                        <div class="small text-muted"><?= e((string) $backup['created_at']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($backup['status'])) ?>"><?= e($backup['status']) ?></span>
                                </div>
                                <?php if ($backup['storage_path']): ?>
                                    <div class="small text-muted">Stored at <code><?= e($backup['storage_path']) ?></code></div>
                                <?php endif; ?>
                                <?php if ($backup['size_bytes']): ?>
                                    <div class="small text-muted">Size <?= e((string) $backup['size_bytes']) ?> bytes</div>
                                <?php endif; ?>
                                <?php if ($backup['last_error']): ?>
                                    <div class="small text-danger"><?= e($backup['last_error']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Lifecycle history</h2>
                    <div class="vstack gap-3">
                        <?php foreach ($service['events'] as $event): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="fw-semibold"><?= e($event['event_type']) ?></div>
                                        <div class="text-muted small"><?= e($event['message']) ?></div>
                                    </div>
                                    <div class="small text-muted"><?= e((string) $event['created_at']) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card table-card mb-4" id="primary-domain">
                <div class="card-body">
                    <h2 class="h5 mb-3">Primary domain</h2>
                    <?php if ($service['service_type'] === 'website_hosting'): ?>
                        <div class="border rounded p-3 bg-white mb-3">
                            <div class="fw-semibold mb-2">Attach an existing domain</div>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains">
                                <?= csrf_input() ?>
                                <div class="mb-3">
                                    <label class="form-label">Domain name</label>
                                    <input class="form-control" type="text" name="domain_name" placeholder="example.com" required>
                                    <div class="form-text">Use this when you already own the domain with an external registrar.</div>
                                </div>
                                <button class="btn btn-outline-primary w-100" type="submit">Attach existing domain</button>
                            </form>
                        </div>
                        <div class="border rounded p-3 bg-white">
                            <div class="fw-semibold mb-2">Register through platform registrar</div>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/search" class="mb-3">
                                <?= csrf_input() ?>
                                <label class="form-label">Check availability</label>
                                <div class="input-group">
                                    <input class="form-control" type="text" name="domain_name" placeholder="example.com" required>
                                    <button class="btn btn-outline-secondary" type="submit">Search</button>
                                </div>
                            </form>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/register">
                                <?= csrf_input() ?>
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label class="form-label">Domain to register</label>
                                        <input class="form-control" type="text" name="domain_name" placeholder="example.com" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Years</label>
                                        <select class="form-select" name="registration_years">
                                            <?php for ($year = 1; $year <= 5; $year++): ?>
                                                <option value="<?= e((string) $year) ?>"><?= e((string) $year) ?></option>
                                            <?php endfor; ?>
                                        </select>
                                    </div>
                                </div>
                                <button class="btn btn-primary w-100 mt-3" type="submit">Queue domain registration</button>
                            </form>
                        </div>

                        <?php if (!empty($service['dns_nameservers'])): ?>
                            <div class="border rounded p-3 bg-white mt-3">
                                <div class="fw-semibold mb-2">Delegation instructions</div>
                                <p class="small text-muted mb-2">Update your registrar to use the platform's authoritative nameservers:</p>
                                <ul class="small mb-3">
                                    <?php foreach ($service['dns_nameservers'] as $nameserver): ?>
                                        <li><code><?= e((string) $nameserver) ?></code></li>
                                    <?php endforeach; ?>
                                </ul>
                                <div class="small text-muted">Once delegation propagates, run the delegation check below. The platform will mark the domain DNS-ready and unlock SSL issuance automatically.</div>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="text-muted mb-0">Primary domains are attached on the parent website hosting service. This email add-on consumes that same domain authority.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card table-card" id="domains">
                <div class="card-body">
                    <h2 class="h5 mb-3">Domains</h2>
                    <div class="vstack gap-3">
                        <?php if (!$service['domains']): ?>
                            <p class="text-muted mb-0">No domains attached yet.</p>
                        <?php endif; ?>
                        <?php foreach ($service['domains'] as $domain): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($domain['domain_name']) ?></div>
                                        <div class="small text-muted"><?= (int) $domain['is_primary'] === 1 ? 'Primary domain' : 'Additional domain' ?></div>
                                    </div>
                                    <span class="<?= e(status_class($domain['status'])) ?>"><?= e($domain['status']) ?></span>
                                </div>
                                <div class="small text-muted">DNS target: <code><?= e((string) $domain['dns_target']) ?></code></div>
                                <?php if (!empty($domain['registrar_provider'])): ?>
                                    <div class="small text-muted mt-1">Registrar: <?= e((string) $domain['registrar_provider']) ?> / status <?= e((string) ($domain['registrar_status'] ?? 'pending')) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($domain['expires_at'])): ?>
                                    <div class="small text-muted mt-1">Registrar expiry: <?= e((string) $domain['expires_at']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($domain['delegation_error'])): ?>
                                    <div class="small text-muted mt-2"><?= e((string) $domain['delegation_error']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($domain['registrar_last_error'])): ?>
                                    <div class="small text-danger mt-2"><?= e((string) $domain['registrar_last_error']) ?></div>
                                <?php endif; ?>
                                <div class="d-flex gap-2 mt-3">
                                    <?php if ($service['service_type'] === 'website_hosting' && $domain['status'] === 'pending_dns'): ?>
                                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/<?= e((string) $domain['id']) ?>/verify" class="m-0">
                                            <?= csrf_input() ?>
                                            <button class="btn btn-outline-primary btn-sm" type="submit">Run delegation check</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($service['service_type'] === 'website_hosting' && $domain['status'] === 'dns_ready'): ?>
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
                                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/domains/<?= e((string) $domain['id']) ?>/renew" class="m-0 d-flex gap-2">
                                            <?= csrf_input() ?>
                                            <select class="form-select form-select-sm" name="years">
                                                <option value="1">1y</option>
                                                <option value="2">2y</option>
                                                <option value="3">3y</option>
                                            </select>
                                            <button class="btn btn-outline-success btn-sm" type="submit">Renew</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4" id="ssl">
                <div class="card-body">
                    <h2 class="h5 mb-3">DNS records</h2>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Zone</th><th>Type</th><th>Host</th><th>Value</th></tr></thead>
                            <tbody>
                                <?php if (!$service['dns_records']): ?>
                                    <tr><td colspan="4" class="text-muted">No DNS records generated yet.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($service['dns_records'] as $record): ?>
                                    <tr>
                                        <td><?= e($record['zone_name']) ?></td>
                                        <td><?= e($record['type']) ?></td>
                                        <td><code><?= e($record['host']) ?></code></td>
                                        <td><code><?= e($record['value']) ?></code></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4" id="business-email">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">SSL certificates</h2>
                        <?php if ($service['service_type'] === 'website_hosting'): ?>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/ssl/request" class="m-0">
                                <?= csrf_input() ?>
                                <button class="btn btn-outline-primary btn-sm" type="submit">Request for primary domain</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($service['service_type'] === 'email_service'): ?>
                        <p class="small text-muted">SSL is issued and renewed from the parent hosting service because domain authority stays with hosting.</p>
                    <?php endif; ?>
                    <div class="vstack gap-3">
                        <?php if (!$service['certificates']): ?>
                            <p class="text-muted mb-0">No certificates requested yet.</p>
                        <?php endif; ?>
                        <?php foreach ($service['certificates'] as $certificate): ?>
                            <div class="border rounded p-3 bg-white">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($certificate['common_name']) ?></div>
                                        <div class="small text-muted"><?= e($certificate['provider']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($certificate['status'])) ?>"><?= e($certificate['status']) ?></span>
                                </div>
                                <?php if ($certificate['issued_at']): ?>
                                    <div class="small text-muted">Issued <?= e((string) $certificate['issued_at']) ?>, expires <?= e((string) $certificate['expires_at']) ?></div>
                                <?php endif; ?>
                                <?php if ($certificate['last_error']): ?>
                                    <div class="small text-danger"><?= e($certificate['last_error']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">Business email</h2>
                        <?php if ($service['service_type'] === 'email_service'): ?>
                            <span class="small text-muted"><?= e((string) count($service['mailboxes'])) ?> / <?= e((string) $service['email_accounts']) ?> mailboxes used</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($service['service_type'] !== 'email_service'): ?>
                        <?php if (empty($service['child_services'])): ?>
                            <p class="text-muted mb-0">Business email is ordered as a separate add-on once this hosting service is active.</p>
                        <?php else: ?>
                            <div class="vstack gap-3">
                                <?php foreach ($service['child_services'] as $childService): ?>
                                    <div class="border rounded p-3 bg-white">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <div class="fw-semibold"><a href="/services/<?= e((string) $childService['id']) ?>"><?= e($childService['name']) ?></a></div>
                                                <div class="small text-muted"><?= e($childService['product_name']) ?> / <?= e($childService['plan_name']) ?></div>
                                            </div>
                                            <span class="<?= e(status_class($childService['status'])) ?>"><?= e($childService['status']) ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php elseif ((int) $service['email_accounts'] < 1): ?>
                        <p class="text-muted mb-0">This email add-on does not currently include mailbox capacity.</p>
                    <?php else: ?>
                        <p class="small text-muted">This add-on uses the parent hosting service's primary domain and DNS authority.</p>
                        <?php if (!$service['domains']): ?>
                            <p class="text-muted mb-3">Attach a primary domain before creating mailboxes.</p>
                        <?php else: ?>
                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes" class="border rounded p-3 bg-white mb-4">
                                <?= csrf_input() ?>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Mailbox name</label>
                                        <input class="form-control" type="text" name="local_part" placeholder="info" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Domain</label>
                                        <select class="form-select" name="domain_id">
                                            <?php foreach ($service['domains'] as $domain): ?>
                                                <option value="<?= e((string) $domain['id']) ?>"><?= e($domain['domain_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Display name</label>
                                        <input class="form-control" type="text" name="display_name" placeholder="Front Desk">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Password</label>
                                        <input class="form-control" type="password" name="password" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Quota (MB)</label>
                                        <input class="form-control" type="number" min="256" step="256" name="quota_mb" value="1024">
                                    </div>
                                    <div class="col-md-4 d-flex align-items-end">
                                        <button class="btn btn-primary w-100" type="submit">Create mailbox</button>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>

                        <div class="border rounded p-3 bg-white mb-4">
                            <div class="fw-semibold mb-2">Mail app settings</div>
                            <div class="small text-muted">Incoming IMAP: <code><?= e($service['mail_settings']['hostname']) ?>:<?= e((string) $service['mail_settings']['imap_port']) ?></code></div>
                            <div class="small text-muted">POP: <code><?= e($service['mail_settings']['hostname']) ?>:<?= e((string) $service['mail_settings']['pop_port']) ?></code></div>
                            <div class="small text-muted">Outgoing SMTP: <code><?= e($service['mail_settings']['hostname']) ?>:<?= e((string) $service['mail_settings']['smtp_port']) ?></code></div>
                            <div class="small text-muted">Security: <?= e($service['mail_settings']['security']) ?></div>
                        </div>

                        <div class="vstack gap-3">
                            <?php if (!$service['mailboxes']): ?>
                                <p class="text-muted mb-0">No mailboxes created yet.</p>
                            <?php endif; ?>
                            <?php foreach ($service['mailboxes'] as $mailbox): ?>
                                <div class="border rounded p-3 bg-white">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <div>
                                            <div class="fw-semibold"><?= e($mailbox['email_address']) ?></div>
                                            <div class="small text-muted"><?= e((string) ($mailbox['display_name'] ?: 'No display name')) ?></div>
                                        </div>
                                        <span class="<?= e(status_class($mailbox['status'])) ?>"><?= e($mailbox['status']) ?></span>
                                    </div>
                                    <div class="small text-muted mb-3">Quota <?= e((string) $mailbox['quota_mb']) ?> MB<?php if ($mailbox['provisioned_at']): ?> / provisioned <?= e((string) $mailbox['provisioned_at']) ?><?php endif; ?></div>
                                    <?php if ($mailbox['last_error']): ?>
                                        <div class="small text-danger mb-3"><?= e($mailbox['last_error']) ?></div>
                                    <?php endif; ?>
                                    <div class="row g-3">
                                        <div class="col-lg-4">
                                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes/<?= e((string) $mailbox['id']) ?>/password" class="border rounded p-3 h-100">
                                                <?= csrf_input() ?>
                                                <label class="form-label">New password</label>
                                                <input class="form-control mb-3" type="password" name="password" required>
                                                <button class="btn btn-outline-primary btn-sm w-100" type="submit">Update password</button>
                                            </form>
                                        </div>
                                        <div class="col-lg-4">
                                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes/<?= e((string) $mailbox['id']) ?>/status" class="border rounded p-3 h-100">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="status" value="<?= $mailbox['status'] === 'suspended' ? 'active' : 'suspended' ?>">
                                                <div class="small text-muted mb-3">Temporarily disable or restore mailbox access.</div>
                                                <button class="btn btn-outline-secondary btn-sm w-100" type="submit"><?= $mailbox['status'] === 'suspended' ? 'Reactivate mailbox' : 'Suspend mailbox' ?></button>
                                            </form>
                                        </div>
                                        <div class="col-lg-4">
                                            <form method="post" action="/services/<?= e((string) $service['id']) ?>/mailboxes/<?= e((string) $mailbox['id']) ?>/responder" class="border rounded p-3 h-100">
                                                <?= csrf_input() ?>
                                                <div class="form-check mb-2">
                                                    <input class="form-check-input" type="checkbox" name="responder_enabled" id="responder_<?= e((string) $mailbox['id']) ?>" value="1" <?= (int) $mailbox['responder_enabled'] === 1 ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="responder_<?= e((string) $mailbox['id']) ?>">Enable autoresponder</label>
                                                </div>
                                                <input class="form-control form-control-sm mb-2" type="text" name="responder_subject" placeholder="Subject" value="<?= e((string) ($mailbox['responder_subject'] ?? '')) ?>">
                                                <textarea class="form-control form-control-sm mb-3" name="responder_message" rows="3" placeholder="Message"><?= e((string) ($mailbox['responder_message'] ?? '')) ?></textarea>
                                                <button class="btn btn-outline-primary btn-sm w-100" type="submit">Save autoresponder</button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($service['service_type'] === 'email_service'): ?>
            <div class="card table-card mt-4" id="forwarders">
                <div class="card-body">
                    <h2 class="h5 mb-3">Forwarders</h2>
                    <?php if (!$service['domains']): ?>
                        <p class="text-muted mb-0">Attach a domain before creating forwarders.</p>
                    <?php else: ?>
                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/forwarders" class="border rounded p-3 bg-white mb-4">
                            <?= csrf_input() ?>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Forwarder name</label>
                                    <input class="form-control" type="text" name="source_local_part" placeholder="sales" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Domain</label>
                                    <select class="form-select" name="domain_id">
                                        <?php foreach ($service['domains'] as $domain): ?>
                                            <option value="<?= e((string) $domain['id']) ?>"><?= e($domain['domain_name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Destination</label>
                                    <input class="form-control" type="email" name="destination_address" placeholder="owner@gmail.com" required>
                                </div>
                            </div>
                            <button class="btn btn-primary btn-sm mt-3" type="submit">Create forwarder</button>
                        </form>
                        <div class="vstack gap-3">
                            <?php if (!$service['mail_forwarders']): ?>
                                <p class="text-muted mb-0">No forwarders configured.</p>
                            <?php endif; ?>
                            <?php foreach ($service['mail_forwarders'] as $forwarder): ?>
                                <div class="border rounded p-3 bg-white">
                                    <div class="fw-semibold"><?= e($forwarder['source_address']) ?></div>
                                    <div class="small text-muted">Forwards to <?= e($forwarder['destination_address']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
