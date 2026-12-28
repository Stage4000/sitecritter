<style>
/* The saved DNS disclosure shares space with the service navigation even on
   desktop. Reclaim nested gutters only when that actual space is constrained. */
.site-service-tasks:has(> .site-saved-dns-task) { container: service-task-column / inline-size; }
@container service-task-column (max-width: 14rem) {
    .site-service-tasks > .site-saved-dns-task { padding-inline: .3rem; }
    .site-service-tasks > .site-saved-dns-task > summary { padding-inline: .45rem; }
    .site-saved-dns-task #dns-records > .card-body { padding-inline: .25rem; }
    .site-product-panel .site-saved-dns-task .site-dns-help { padding-inline: .25rem; }
    .site-saved-dns-task [data-dns-copy-list] > li.p-3 { padding-inline: .25rem !important; }
    .site-saved-dns-task [aria-label="Filter saved DNS records"] label { flex-basis: 100%; }
    .site-saved-dns-task [aria-label="Filter saved DNS records"] :is(input, select) { width: 100% !important; }
    .site-saved-dns-task [aria-label="Filter saved DNS records"] select {
        padding-inline: .35rem 1.25rem;
        background-position: right .35rem center;
    }
    .site-product-panel .site-saved-dns-task .btn { padding-inline: .25rem; }
    .site-saved-dns-task :is(.site-link, .site-task-secondary) { max-inline-size: 100%; }
}
</style>
<?php $savedDnsFilter = $dnsRecordFilter ?? \App\Services\SavedDnsRecordFilter::apply($service['dns_records'], null); ?>
<?php if (!$service['dns_records']): ?>
    <p class="text-muted mb-0"><?= $parentId > 0 ? 'No DNS records are listed for the linked website yet.' : 'No DNS records generated yet.' ?></p>
<?php else: ?>
    <p class="small text-muted">These are saved records. They don’t confirm what is currently published by your DNS provider.</p>
    <?php if ($savedDnsFilter['notice'] !== ''): ?><p class="alert alert-warning" role="alert"><?= e($savedDnsFilter['notice']) ?></p><?php endif; ?>
    <form method="get" action="/services/<?= (int) $service['id'] ?>#dns-records" class="mb-3" aria-label="Filter saved DNS records">
        <label class="form-label" for="saved-dns-type">DNS record type</label>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select class="form-select w-auto" id="saved-dns-type" name="dns_type">
                <option value="">All saved types</option>
                <?php foreach ($savedDnsFilter['types'] as $type): ?><option value="<?= e($type) ?>"<?= $savedDnsFilter['type'] === $type ? ' selected' : '' ?>><?= e($type) ?></option><?php endforeach; ?>
            </select>
            <label class="form-label mb-0" for="saved-dns-host">Host contains</label>
            <input class="form-control w-auto flex-grow-1" id="saved-dns-host" type="search" name="dns_host" maxlength="120" value="<?= e($savedDnsFilter['host']) ?>" placeholder="e.g. selector._domainkey">
            <?php if (count($savedDnsFilter['zones']) > 1 || $savedDnsFilter['zone'] !== ''): ?>
                <label class="form-label mb-0" for="saved-dns-zone">DNS zone</label>
                <select class="form-select w-auto mw-100" id="saved-dns-zone" name="dns_zone">
                    <option value="">All saved zones</option>
                    <?php foreach ($savedDnsFilter['zones'] as $zone): ?><option value="<?= e($zone) ?>"<?= $savedDnsFilter['zone'] === $zone ? ' selected' : '' ?>><?= e($zone) ?></option><?php endforeach; ?>
                </select>
            <?php endif; ?>
            <button class="btn btn-outline-secondary" type="submit">Filter records</button>
            <?php if ($savedDnsFilter['type'] !== '' || $savedDnsFilter['host'] !== '' || $savedDnsFilter['zone'] !== '' || $savedDnsFilter['notice'] !== ''): ?><a class="site-link" href="/services/<?= (int) $service['id'] ?>#dns-records">Show all saved records</a><?php endif; ?>
        </div>
    </form>
    <?php if (($service['service_type'] ?? '') === 'website_hosting' && $savedDnsFilter['records'] !== [] && $savedDnsFilter['notice'] === ''
        && \App\Services\PlatformSuperAdmin::isDirectSession()): ?>
        <?php $dnsExportQuery = http_build_query(['download_dns'=>'1','dns_type'=>$savedDnsFilter['type'] !== '' ? $savedDnsFilter['type'] : null,'dns_host'=>$savedDnsFilter['host'] !== '' ? $savedDnsFilter['host'] : null,'dns_zone'=>$savedDnsFilter['zone'] !== '' ? $savedDnsFilter['zone'] : null], '', '&', PHP_QUERY_RFC3986); ?>
        <p class="mb-2">
            <a class="site-link d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e('/services/' . (int)$service['id'] . '?' . $dnsExportQuery) ?>">Download shown DNS records (.csv)</a>
            <?php if (count($savedDnsFilter['records']) <= \App\Services\SavedDnsRecordExport::MAX_RECORDS): ?>
                <a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                   href="<?= e('/services/' . (int)$service['id'] . '?' . $dnsExportQuery . '&dns_format=json') ?>">Download shown DNS records (.json)</a>
            <?php endif; ?>
            <span class="small text-muted d-block">For review or migration planning, not a live-zone backup or an import file. Spreadsheet-safe CSV fields may start with an apostrophe; JSON keeps the original values.</span>
        </p>
    <?php endif; ?>
    <p class="small text-muted">Showing <?= count($savedDnsFilter['records']) ?> of <?= count($service['dns_records']) ?> saved records.
        <?php if ($savedDnsFilter['zone'] !== '' && $savedDnsFilter['notice'] === ''): ?>
            <span class="d-block text-break">Applied zone: <?= e($savedDnsFilter['zone']) ?></span>
        <?php endif; ?>
    </p>
    <?php if (!$savedDnsFilter['records']): ?>
        <p class="small text-muted" role="status">No saved DNS records match these filters.</p>
        <?php if ($savedDnsFilter['host'] !== '' && $savedDnsFilter['notice'] === ''
            && ($savedDnsFilter['type'] !== '' || $savedDnsFilter['zone'] !== '')): ?>
            <?php $dnsWithoutHost = http_build_query(array_filter([
                'dns_type' => $savedDnsFilter['type'], 'dns_zone' => $savedDnsFilter['zone'],
            ], static fn (string $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986); ?>
            <p class="small"><a class="site-link" href="<?= e('/services/' . (int) $service['id'] . '?' . $dnsWithoutHost . '#dns-records') ?>">Clear host search</a>
                to keep your other filters.</p>
        <?php endif; ?>
    <?php endif; ?>
    <p class="small text-muted text-break" role="status" data-dns-copy-status hidden></p>
    <ul class="vstack gap-3 list-unstyled mb-0" aria-label="Saved DNS records" role="list" data-dns-copy-list>
        <?php
        $recordNumber = 0;
        foreach ($savedDnsFilter['records'] as $record):
            $recordNumber++;
            $copyContext = $record['type'] . ' ' . $record['host'] . ' in zone ' . $record['zone_name']
                . ' (shown record ' . $recordNumber . ' of ' . count($savedDnsFilter['records']) . ')';
        ?>
            <li class="border rounded p-3 bg-body text-body" data-dns-record-context="<?= e($copyContext) ?>">
                <p class="small text-muted mb-2">Shown record <?= $recordNumber ?> of <?= count($savedDnsFilter['records']) ?></p>
                <dl class="row g-2 mb-0">
                    <div class="col-12 col-sm-8">
                        <dt>Zone</dt>
                        <dd class="mb-0 text-break"><?= e($record['zone_name']) ?></dd>
                    </div>
                    <div class="col-12 col-sm-4">
                        <dt>Type</dt>
                        <dd class="mb-0 text-break"><?= e($record['type']) ?></dd>
                    </div>
                    <div class="col-12">
                        <dt>Host</dt>
                        <dd class="mb-0" data-dns-copy-field>
                            <code class="text-break" style="white-space:pre-wrap" tabindex="-1"><?= e($record['host']) ?></code>
                            <button class="btn btn-outline-secondary btn-sm mw-100 text-break ms-2" type="button" style="min-height:44px"
                                    data-dns-copy="host" data-dns-value="<?= e(json_encode($record['host'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>"
                                    aria-label="Copy DNS host for <?= e($copyContext) ?>" hidden>Copy host</button>
                        </dd>
                    </div>
                    <div class="col-12">
                        <dt>Value</dt>
                        <dd class="mb-0" data-dns-copy-field>
                            <code class="text-break" style="white-space:pre-wrap" tabindex="-1"><?= e($record['value']) ?></code>
                            <button class="btn btn-outline-secondary btn-sm mw-100 text-break ms-2" type="button" style="min-height:44px"
                                    data-dns-copy="value" data-dns-value="<?= e(json_encode($record['value'], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)) ?>"
                                    aria-label="Copy DNS value for <?= e($copyContext) ?>" hidden>Copy value</button>
                        </dd>
                    </div>
                    <?php if (isset($record['ttl'])): ?>
                        <div class="col-12 col-sm-6">
                            <dt>TTL</dt>
                            <dd class="mb-0"><?= e((string) $record['ttl']) ?> seconds</dd>
                        </div>
                    <?php endif; ?>
                    <?php if (isset($record['priority'])): ?>
                        <div class="col-12 col-sm-6">
                            <dt>Priority</dt>
                            <dd class="mb-0"><?= e((string) $record['priority']) ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($savedDnsFilter['records'] !== []): ?><script src="/assets/saved-dns-copy.js" defer></script><?php endif; ?>
<?php endif; ?>
