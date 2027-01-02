<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/operator-alerts' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$alerts, $before, $detailSuffix, $filterSuffix, $filters] = $scope('alerts', 'before', 'detailSuffix', 'filterSuffix', 'filters');
    [$nextBefore, $patterns, $requestCaptureCoverage] = $scope('nextBefore', 'patterns', 'requestCaptureCoverage');
    [$requestFailurePage, $requestFailurePageOlder, $requestFailureSummary] = $scope('requestFailurePage', 'requestFailurePageOlder', 'requestFailureSummary');
    [$requestReferenceLookup, $requestReferenceValue] = $scope('requestReferenceLookup', 'requestReferenceValue');
    [$requestFailureCategory, $requestFailureDay] = $scope('requestFailureCategory', 'requestFailureDay');
    [$requestFailureReturnBefore, $requestReferenceReturnUrl] = $scope('requestFailureReturnBefore', 'requestReferenceReturnUrl');
    [$referenceReturnFields, $webRequest] = $scope('referenceReturnFields', 'webRequest');
}
?><?php if (isset($requestReferenceLookup)): ?>
<?php // The private journal has already validated the canonical UTC format. ?>
<?php $referenceViewNowUtc = gmdate('Y-m-d\TH:i:s\Z'); ?>
<div class="container py-4 site-admin operator-alerts">
    <link rel="stylesheet" href="/assets/operator-alerts.css">
    <header class="site-module-header">
        <div><p class="site-module-eyebrow">Operations</p><h1>Look up an error reference</h1>
        <p class="site-module-description">Find the time and category saved for a SiteCritter error. This does not show what the person entered or repair the error.</p></div>
        <?php if (isset($requestReferenceReturnUrl)): ?>
            <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($requestReferenceReturnUrl) ?>">Back to saved references</a>
        <?php else: ?>
            <a class="btn btn-outline-secondary" href="/admin/alerts">Back to operator alerts</a>
        <?php endif; ?>
    </header>
    <form method="get" action="/admin/alerts" class="site-filter-toolbar">
        <?php if (($requestFailurePage['status'] ?? '') === 'available'): ?>
            <input type="hidden" name="return_before" value="<?= e($requestFailureReturnBefore ?? '') ?>">
            <?php if (!empty($requestFailureCategory)): ?><input type="hidden" name="return_category" value="<?= e($requestFailureCategory) ?>"><?php endif; ?>
            <?php if (!empty($requestFailureDay)): ?><input type="hidden" name="return_day" value="<?= e($requestFailureDay) ?>"><?php endif; ?>
        <?php else: ?>
            <?php foreach (($referenceReturnFields ?? []) as $name => $value): ?>
                <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
            <?php endforeach; ?>
        <?php endif; ?>
        <div class="site-filter-field">
            <label for="request-error-reference">Error reference</label>
            <input id="request-error-reference" class="form-control font-monospace" name="request_ref" type="text" maxlength="24" pattern="[A-Fa-f0-9]{24}" required autocomplete="off" autocapitalize="none" spellcheck="false" aria-describedby="reference-help" value="<?= e($requestReferenceValue) ?>">
            <div id="reference-help" class="form-text">Enter the 24-character reference shown on the error page.</div>
        </div>
        <div class="operator-alert-filter-actions"><button class="btn btn-primary" type="submit">Find reference</button></div>
    </form>
    <?php if (isset($requestFailureSummary)): ?>
        <section class="card card-body mt-3" aria-labelledby="request-capture-summary">
            <h2 class="h5" id="request-capture-summary">Saved platform errors</h2>
            <?php if ($requestFailureSummary['status'] === 'available'): ?>
                <p><a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                    href="/admin/alerts?request_ref=&amp;download_error_summary=1">Download saved error counts (.json)</a></p>
                <p><a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px"
                    href="/admin/alerts?request_ref=&amp;browse_error_refs=1">Browse saved error references</a></p>
                <p class="small text-muted">The download contains aggregate counts only, with no error references or request details. It uses the latest readable saved log when you download it.</p>
            <?php endif; ?>
            <?php if ($requestFailureSummary['status'] === 'unavailable'): ?>
                <p class="mb-0">The saved error log is unavailable. Try again shortly. If this continues, have an operator check private log storage.</p>
            <?php elseif ($requestFailureSummary['latest'] === null && $requestFailureSummary['futureCount'] === 0): ?>
                <p class="mb-0">No errors are in the current saved log. This does not mean every request succeeded.</p>
            <?php else: ?>
                <p>These counts cover only errors kept in the current SiteCritter request log, not worker jobs or customer websites. The last 24 hours show only retained records, not all requests in that period.</p>
                <dl class="mb-2" aria-label="Saved platform error counts by category">
                    <?php foreach (['application'=>'Application errors', 'database'=>'Database errors', 'type'=>'Application type errors'] as $category => $label): ?>
                        <div class="border-top py-2">
                            <dt><?= e($label) ?></dt>
                            <dd class="mb-0 d-flex flex-wrap column-gap-3">
                                <span>Last 24 hours: <strong><?= (int) $requestFailureSummary['recentCounts'][$category] ?></strong></span>
                                <span>All retained: <strong><?= (int) $requestFailureSummary['counts'][$category] ?></strong></span>
                                <?php if ($requestFailureSummary['counts'][$category] > 0): ?>
                                    <a class="d-inline-flex align-items-center" style="min-height:44px"
                                       href="/admin/alerts?request_ref=&amp;browse_error_refs=1&amp;error_category=<?= e($category) ?>"><?= e(match ($category) {
                                            'database' => 'Browse database error references',
                                            'type' => 'Browse application type error references',
                                            default => 'Browse application error references',
                                        }) ?></a>
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
                <?php if ($requestFailureSummary['latest'] !== null): ?>
                    <p class="mb-2"><strong>Latest saved error:</strong>
                        <time datetime="<?= e($requestFailureSummary['latest']) ?>"><?= e(str_replace(['T','Z'], [' ', ' UTC'], $requestFailureSummary['latest'])) ?></time>
                    </p>
                <?php endif; ?>
                <?php if ($requestFailureSummary['futureCount'] > 0): ?>
                    <p class="mb-2"><strong><?= (int) $requestFailureSummary['futureCount'] ?> saved <?= $requestFailureSummary['futureCount'] === 1 ? 'record has' : 'records have' ?> a future timestamp.</strong>
                        Ask an operator to check the server clock. These records count toward retained storage but are excluded from the latest error and recent counts.</p>
                <?php endif; ?>
                <?php if (!empty($requestFailureSummary['dailyCounts'])): ?>
                    <details class="mb-2">
                        <summary class="py-2" style="min-height:44px">See saved errors by UTC day</summary>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <caption>Today so far and the previous six UTC days. Zero means none retained in this log, not that every request succeeded.</caption>
                                <thead><tr><th scope="col">UTC date</th><th scope="col">Application</th><th scope="col">Database</th><th scope="col">Type</th></tr></thead>
                                <tbody>
                                <?php foreach ($requestFailureSummary['dailyCounts'] as $row): ?>
                                    <tr><th scope="row">
                                        <?php if ($row['application'] + $row['database'] + $row['type'] > 0): ?>
                                            <a class="d-inline-flex align-items-center" style="min-height:44px" href="/admin/alerts?request_ref=&amp;browse_error_refs=1&amp;error_day=<?= e($row['date']) ?>" aria-label="<?= e('Browse saved errors for ' . $row['date'] . ' UTC') ?>"><time datetime="<?= e($row['date']) ?>"><?= e($row['date']) ?></time></a>
                                        <?php else: ?><time datetime="<?= e($row['date']) ?>"><?= e($row['date']) ?></time><?php endif; ?>
                                    </th>
                                        <?php foreach (['application' => 'application errors', 'database' => 'database errors', 'type' => 'application type errors'] as $dayCategory => $dayCategoryLabel): ?>
                                            <?php $dayCategoryCount = (int) $row[$dayCategory]; ?>
                                            <td>
                                                <?php if ($dayCategoryCount > 0): ?>
                                                    <a class="d-inline-flex align-items-center justify-content-center" style="min-height:44px;min-width:44px"
                                                       href="/admin/alerts?request_ref=&amp;browse_error_refs=1&amp;error_day=<?= e($row['date']) ?>&amp;error_category=<?= e($dayCategory) ?>"
                                                       aria-label="<?= e('Browse saved ' . $dayCategoryLabel . ' for ' . $row['date'] . ' UTC (' . $dayCategoryCount . ')') ?>"><?= $dayCategoryCount ?></a>
                                                <?php else: ?>0<?php endif; ?>
                                            </td>
                                        <?php endforeach; ?></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endif; ?>
                <?php if ($requestFailureSummary['capacityState'] === 'full'): ?>
                    <p class="mb-0"><strong>The private error log is full.</strong> No new error records fit. Ask an operator to rotate it using the approved retention procedure. Earlier saved errors are still shown.</p>
                <?php elseif ($requestFailureSummary['capacityState'] === 'limited'): ?>
                    <p class="mb-0"><strong>Some new error records no longer fit.</strong> Ask an operator to rotate the private error log using the approved retention procedure.</p>
                <?php elseif ($requestFailureSummary['nearCapacity']): ?>
                    <p class="mb-0">The private error log is nearly full. Ask an operator to rotate it using the approved retention procedure. New errors may not be saved once it fills.</p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if (isset($requestFailurePage)): ?>
        <section class="card card-body mt-3 operator-error-references" aria-labelledby="saved-error-references">
            <style>
                .operator-error-references { container: saved-error-references / inline-size; }
                .operator-error-applied-category { display: none; }
                /* A native select cannot wrap its selected option. At enlarged
                   text sizes, retain the full applied category in the results. */
                @container saved-error-references (max-width: 13.1rem) {
                    .operator-error-applied-category { display: block; }
                }
            </style>
            <h2 class="h5" id="saved-error-references">Saved error references</h2>
            <p>These are saved SiteCritter request errors in the current private log, newest saved first. They do not include worker jobs or customer websites. A missing record does not mean every request succeeded.</p>
            <?php $category = $requestFailureCategory ?? ''; $errorDay = $requestFailureDay ?? ''; $categoryLabels = ['application'=>'Application errors','database'=>'Database errors','type'=>'Application type errors']; ?>
            <?php if ($errorDay !== ''): ?><p>Saved UTC day: <?= e($errorDay) ?></p><?php endif; ?>
            <form method="get" action="/admin/alerts" class="d-flex flex-wrap align-items-end gap-2 mb-3" aria-label="Saved error category">
                <input type="hidden" name="request_ref" value="">
                <input type="hidden" name="browse_error_refs" value="1">
                <?php if ($errorDay !== ''): ?><input type="hidden" name="error_day" value="<?= e($errorDay) ?>"><?php endif; ?>
                <div><label class="form-label" for="saved-error-category">Error category</label>
                    <select id="saved-error-category" name="error_category" class="form-select" style="min-height:44px">
                        <option value="">All categories</option>
                        <?php foreach ($categoryLabels as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $category === $key ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Filter saved errors</button>
            </form>
            <?php if (isset($categoryLabels[$category]) && $requestFailurePage['status'] !== 'invalid'): ?>
                <p class="operator-error-applied-category small mb-2">Applied category: <strong><?= e($categoryLabels[$category]) ?></strong></p>
            <?php endif; ?>
            <?php if ($requestFailurePage['status'] === 'available'): ?>
                <?php if ($requestFailurePage['records'] === []): ?>
                    <p><?= $errorDay !== '' ? 'No saved references match this UTC day and category on this page.'
                        : ($category !== '' ? 'No saved references in this category on this page.'
                        : ($requestFailurePageOlder ? 'No older saved references remain in this log.' : 'No errors are in the current saved log.')) ?></p>
                <?php else: ?>
                    <ol class="list-unstyled mb-2" aria-label="Saved request error references">
                        <?php foreach ($requestFailurePage['records'] as $saved): ?>
                            <li class="border-top py-3">
                                <a class="d-inline-block py-2 font-monospace text-break" style="min-height:44px" id="saved-error-<?= e($saved['reference']) ?>" href="/admin/alerts?request_ref=<?= e($saved['reference']) ?>&amp;return_before=<?= e($requestFailureReturnBefore ?? '') ?><?= $category !== '' ? '&amp;return_category=' . e($category) : '' ?><?= $errorDay !== '' ? '&amp;return_day=' . e($errorDay) : '' ?>">Reference <?= e($saved['reference']) ?></a>
                                <span class="d-block small text-muted"><time datetime="<?= e($saved['time']) ?>"><?= e(str_replace(['T','Z'], [' ', ' UTC'], $saved['time'])) ?></time> · <?= e(match ($saved['category']) {'database'=>'Database error','type'=>'Application type error',default=>'Application error'}) ?></span>
                                <?php if (strcmp($saved['time'], $referenceViewNowUtc) > 0): ?>
                                    <span class="d-block small fw-semibold">Future timestamp</span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
                <?php if ($requestFailurePage['nextBefore'] !== null): ?>
                    <nav aria-label="Saved error reference pages"><a class="btn btn-outline-secondary" href="/admin/alerts?request_ref=&amp;browse_error_refs=1&amp;before_ref=<?= e($requestFailurePage['nextBefore']) ?><?= $category !== '' ? '&amp;error_category=' . e($category) : '' ?><?= $errorDay !== '' ? '&amp;error_day=' . e($errorDay) : '' ?>">Older saved references</a></nav>
                <?php elseif ($requestFailurePageOlder): ?>
                    <?php if ($category !== '' || $errorDay !== ''): ?>
                        <p class="small mb-2">There are no older saved references matching these filters.</p>
                        <p><a class="btn btn-outline-secondary" style="min-height:44px" href="/admin/alerts?request_ref=&amp;browse_error_refs=1">Show all saved references</a></p>
                    <?php else: ?>
                        <p class="small mb-2">You have reached the oldest saved references in this log.</p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php elseif ($requestFailurePage['status'] === 'stale'): ?>
                <p>The saved log changed, so that older page is no longer available. Start again from the latest references.</p>
            <?php elseif ($requestFailurePage['status'] === 'invalid'): ?>
                <p>That page link is invalid. Start again from the latest references.</p>
            <?php else: ?>
                <p>The saved error log is unavailable. Try again shortly. No saved records were changed.</p>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="/admin/alerts?request_ref=&amp;browse_error_refs=1<?= $category !== '' ? '&amp;error_category=' . e($category) : '' ?><?= $errorDay !== '' ? '&amp;error_day=' . e($errorDay) : '' ?>">Latest references</a>
                <?php if ($errorDay !== ''): ?><a class="btn btn-outline-secondary" href="/admin/alerts?request_ref=&amp;browse_error_refs=1<?= $category !== '' ? '&amp;error_category=' . e($category) : '' ?>">Show all saved dates</a><?php endif; ?>
                <a class="btn btn-outline-secondary" href="/admin/alerts?request_ref=">Back to saved error counts</a></div>
        </section>
    <?php endif; ?>
    <?php if ($requestReferenceLookup['status'] === 'found' && $requestReferenceLookup['record'] !== null): ?>
        <?php $saved = $requestReferenceLookup['record']; ?>
        <section class="card card-body mt-3" aria-labelledby="recorded-request-error">
            <h2 class="h5" id="recorded-request-error">Saved error reference</h2>
            <dl class="mb-0">
                <dt>Reference</dt><dd class="text-break font-monospace"><?= e($saved['reference']) ?></dd>
                <dt>Recorded in UTC</dt><dd><time datetime="<?= e($saved['time']) ?>"><?= e(str_replace(['T','Z'], [' ', ' UTC'], $saved['time'])) ?></time></dd>
                <dt>Category</dt><dd><?= e(match ($saved['category']) {'database'=>'Database error','type'=>'Application type error',default=>'Application error'}) ?></dd>
            </dl>
            <?php if (strcmp($saved['time'], $referenceViewNowUtc) > 0): ?>
                <p class="mt-2 mb-0">This timestamp is ahead of the server clock. The record is retained but excluded from recent counts.</p>
            <?php endif; ?>
        </section>
    <?php elseif ($requestReferenceLookup['status'] !== 'start'): ?>
        <section class="site-empty-state mt-3" aria-live="polite">
            <?php if ($requestReferenceLookup['status'] === 'missing'): ?>
                <h2 class="h5">Reference not found</h2><p>Check the code. The error may not be in the current saved log.</p>
            <?php elseif ($requestReferenceLookup['status'] === 'invalid'): ?>
                <h2 class="h5">Check the reference</h2><p>Use all 24 characters, using letters A–F and digits only.</p>
            <?php else: ?>
                <h2 class="h5">Saved references are unavailable</h2><p>Try again shortly. No saved records were changed.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php return; endif; ?>
<?php
$queueLink = static fn (array $changes): string =>
    '/admin/alerts' . \App\Services\OperatorAlertFilters::suffix(array_replace($filters, $changes));
$recordedTime = static function (?string $value): string {
    $time = \App\Support\SavedTimestamp::parse($value);
    return $time === null ? 'Time unavailable' : $time->format('M j, Y · H:i') . ' UTC';
};
$states = ['unresolved'=>'Open and acknowledged', 'open'=>'Open', 'acknowledged'=>'Acknowledged', 'resolved'=>'Resolved', 'all'=>'All states'];
$severities = ['all'=>'All severities', 'critical'=>'Critical', 'error'=>'Error', 'warning'=>'Warning', 'info'=>'Information'];
$sources = ['all'=>'All recorded sources', 'job_queue'=>'Job queue', 'other'=>'Other recorded sources'];
$jobType = \App\Services\OperatorAlertPatterns::jobType($filters['source']);
if ($jobType !== null) {
    $sources[$filters['source']] = \App\Services\OperatorAlertPatterns::label($jobType);
}
$periods = ['all'=>'Any time', '7d'=>'Last 7 days', '30d'=>'Last 30 days'];
$scopeLabels = [];
foreach (['state'=>$states, 'severity'=>$severities, 'source'=>$sources, 'since'=>$periods] as $field => $choices) {
    if ($filters[$field] !== \App\Services\OperatorAlertFilters::DEFAULTS[$field]) {
        $scopeLabels[] = $choices[$filters[$field]];
    }
}
if ($filters['number'] !== '') { $scopeLabels[] = '#' . $filters['number']; }
$currentTab = in_array($filters['state'], ['open','acknowledged'], true) ? 'unresolved' : $filters['state'];
?>
<div class="container py-4 site-admin operator-alerts operator-alert-queue">
    <link rel="stylesheet" href="/assets/operator-alerts.css">
    <header class="operator-alert-header">
        <div>
            <p class="site-module-eyebrow">Operations</p>
            <h1>Operator alerts</h1>
        </div>
        <div class="operator-alert-actions">
            <?php if (isset($requestCaptureCoverage) && $requestCaptureCoverage !== 'off'): ?>
                <a class="btn btn-outline-primary" href="/admin/alerts?request_ref=">Look up an error reference</a>
            <?php endif; ?>
            <a class="site-link" href="/admin">Back to overview</a>
        </div>
    </header>
    <?php if (in_array($requestCaptureCoverage ?? null, ['near_capacity', 'limited', 'full'], true)): ?>
        <aside class="alert alert-warning" role="note" aria-label="Request error capture warning">
            <p class="mb-2">
                <?php if ($requestCaptureCoverage === 'full'): ?>
                    <strong>The private error log is full.</strong> No new error records fit.
                <?php elseif ($requestCaptureCoverage === 'limited'): ?>
                    <strong>Some new error records no longer fit.</strong> Recent counts may be incomplete.
                <?php else: ?>
                    <strong>The private error log is nearly full.</strong> New errors may not be saved once it fills.
                <?php endif; ?>
            </p>
            <a class="alert-link" href="/admin/alerts?request_ref=">See saved error counts</a>
        </aside>
    <?php endif; ?>
    <?php if (isset($requestCaptureCoverage)): ?>
        <details class="mb-3">
            <summary class="py-3">Error source coverage</summary>
            <div class="card card-body mt-2">
                <p>A quiet alert queue does not mean every service is healthy.</p>
                <dl class="mb-0">
                    <dt>SiteCritter requests</dt>
                    <dd>
                        <?php if ($requestCaptureCoverage === 'off'): ?>
                            <strong>Capture is off.</strong> New request failures are not saved here.
                        <?php elseif ($requestCaptureCoverage === 'unavailable'): ?>
                            <strong>Saved error log unavailable.</strong> No reliable count can be shown.
                        <?php elseif ($requestCaptureCoverage === 'empty'): ?>
                            <strong>No errors in the current saved log.</strong> This does not prove every request succeeded.
                        <?php else: ?>
                            <strong>Current log contains saved errors.</strong> The log covers only retained failures that escaped SiteCritter request handling.
                        <?php endif; ?>
                    </dd>
                    <dt>Background jobs</dt>
                    <dd><a href="/admin/jobs?job_status=failed">View failed jobs</a>.
                        This list shows jobs marked failed, not every failed attempt or a live worker check. A failure the worker could not save may not appear.</dd>
                    <dt>Hosted client sites</dt>
                    <dd class="mb-0"><strong>Runtime coverage not verified here.</strong>
                        Request and job records do not establish whether a client site had an error.</dd>
                </dl>
            </div>
        </details>
    <?php endif; ?>
    <?php if (isset($webRequest)): ?>
        <details class="card mb-3">
            <summary class="px-3 py-3 fw-semibold">Check the web release</summary>
            <div class="px-3 pb-3">
                <?php if ($webRequest['receipt'] === null): ?>
                    <p class="mb-0">The serving release couldn’t be identified. Reload the queue. If this continues, pause the rollout and check which release handles web requests.</p>
                <?php else: ?>
                    <p id="web-request-instructions" class="mb-2">Use this code in the private audit within five minutes. Reload after a switch or rollback.</p>
                    <label for="web-request-receipt" class="form-label fw-semibold">Web request code</label>
                    <div class="d-flex flex-wrap gap-2">
                        <input type="text" id="web-request-receipt" class="form-control font-monospace user-select-all"
                               style="min-width:0;flex:1 1 24rem;min-height:44px" aria-describedby="web-request-instructions web-request-time"
                               dir="ltr" autocomplete="off" value="<?= e($webRequest['receipt']) ?>" readonly>
                        <button type="button" class="btn btn-outline-primary" style="min-height:44px" id="web-request-copy" hidden>Copy code</button>
                    </div>
                    <span id="web-request-feedback" role="status" class="small"></span>
                    <script defer src="/assets/web-request-copy.js"></script>
                    <p id="web-request-time" class="small text-muted mt-2 mb-0">Observed
                        <time datetime="<?= e($webRequest['observed']) ?>"><?= e(str_replace(['T', 'Z'], [' ', ' UTC'], $webRequest['observed'])) ?></time>.
                        One request only.</p>
                <?php endif; ?>
            </div>
        </details>
    <?php endif; ?>
    <nav class="site-module-tabs" aria-label="Alert queue views">
        <?php foreach (['unresolved'=>'Unresolved', 'resolved'=>'Resolved', 'all'=>'All alerts'] as $state => $label): ?>
            <a href="<?= e($queueLink(['state'=>$state])) ?>"<?= $currentTab === $state ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="operator-alert-toolbar">
        <details class="operator-alert-filters">
            <summary>Filter alerts</summary>
            <form method="get" action="/admin/alerts" class="operator-alert-fields">
                <?php foreach ([
                    'state'=>['Review state', $states], 'severity'=>['Severity', $severities],
                    'source'=>['Recorded source', $sources], 'since'=>['Recorded in', $periods],
                ] as $field => [$caption, $choices]): ?>
                    <div>
                        <label for="alert-<?= e($field) ?>"><?= e($caption) ?></label>
                        <select id="alert-<?= e($field) ?>" name="<?= e($field) ?>" class="form-select">
                            <?php foreach ($choices as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= $filters[$field] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
                <div>
                    <label for="alert-number">Alert or job number</label>
                    <input id="alert-number" name="number" class="form-control" type="text" inputmode="numeric" pattern="[1-9][0-9]*" value="<?= e($filters['number']) ?>" placeholder="Any number">
                </div>
                <div class="operator-alert-filter-actions">
                    <button class="btn btn-primary" type="submit">Apply filters</button>
                </div>
            </form>
        </details>
        <a class="site-link operator-alert-skip" href="#alert-results">Jump to results</a>
    </div>
    <?php if ($scopeLabels !== []): ?>
        <div class="operator-alert-scope">
            <span>Showing <?= e(implode(' · ', $scopeLabels)) ?></span>
            <a class="site-link" href="/admin/alerts">Clear filters</a>
        </div>
    <?php endif; ?>
    <?php if (($patterns ?? []) !== []): ?>
        <section class="operator-alert-patterns" aria-labelledby="operator-alert-patterns">
            <h2 class="h5" id="operator-alert-patterns">Recurring job alerts on this page</h2>
            <p class="small text-muted">Same job type and severity, not necessarily the same cause. Counts cover this page only.</p>
            <ul class="list-unstyled mb-0">
                <?php foreach ($patterns as $pattern):
                    $first = $recordedTime($pattern['first']);
                    $last = $recordedTime($pattern['last']);
                ?>
                    <li>
                        <div>
                            <div class="operator-alert-pattern-name">
                                <strong><?= e($pattern['label']) ?></strong>
                                <span><?= e(ucfirst($pattern['severity'])) ?> · <?= (int)$pattern['count'] ?> alerts</span>
                            </div>
                            <div class="operator-alert-times">
                                <?php if ($first === $last): ?>
                                    <span><?= e($first) ?></span>
                                <?php else: ?>
                                    <span>First recorded: <?= e($first) ?></span>
                                    <span>Last recorded: <?= e($last) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="operator-alert-actions">
                            <?php if (isset($severities[$pattern['severity']]) &&
                                ($filters['source'] !== $pattern['source'] || $filters['severity'] !== $pattern['severity'])): ?>
                                <a class="btn btn-outline-primary" href="<?= e($queueLink(['source'=>$pattern['source'], 'severity'=>$pattern['severity']])) ?>#alert-results">View matches<span class="visually-hidden"> for <?= e($pattern['label']) ?> · <?= e($pattern['severity']) ?></span></a>
                            <?php endif; ?>
                            <a class="site-link" href="/admin/alerts/<?= (int)$pattern['highestAlertId'] ?><?= e($detailSuffix) ?>">Review alert #<?= (int)$pattern['highestAlertId'] ?></a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <div class="operator-alert-list-heading" id="alert-results" tabindex="-1">
        <h2 class="h5"><?= $filters['state'] === 'all' ? 'Recorded' : e($states[$filters['state']]) ?> alerts</h2>
        <p class="text-muted small"><?= count($alerts) ?> on this page · Newest first</p>
    </div>
    <?php if ($alerts === []): ?>
        <section class="site-empty-state">
            <h3 class="h5"><?= $before !== null ? 'No older matching alerts' : 'No matching recorded alerts' ?></h3>
            <p>This view has no matching records. It does not establish whether new errors are being captured.</p>
            <a class="site-link" href="<?= e($before !== null ? '/admin/alerts'.$filterSuffix : '/admin/alerts?state=all') ?>"><?= $before !== null ? 'Newest matching alerts' : 'View all recorded alerts' ?></a>
        </section>
    <?php else: ?>
        <ol class="operator-alert-list list-unstyled" aria-label="Recorded alerts">
            <?php foreach ($alerts as $entry):
                $id = (int)$entry['id'];
                $title = $entry['isStripeReconciliation'] ? 'Stripe payment reconciliation' : ($entry['jobLabel'] ?? $entry['sourceLabel']);
            ?>
                <li>
                    <div class="operator-alert-title">
                        <h3 class="mb-0"><a href="/admin/alerts/<?= $id ?><?= e($detailSuffix) ?>" id="alert-<?= $id ?>" aria-describedby="alert-kind-<?= $id ?> alert-flags-<?= $id ?>">Alert #<?= $id ?></a></h3>
                        <span id="alert-kind-<?= $id ?>"><?= e($title) ?></span>
                    </div>
                    <div class="operator-alert-meta">
                        <span><?= e($recordedTime($entry['createdAt'])) ?></span>
                        <?php if ($entry['jobId'] !== null): ?><span>Job #<?= (int)$entry['jobId'] ?></span><?php endif; ?>
                    </div>
                    <div class="operator-alert-badges" id="alert-flags-<?= $id ?>">
                        <span class="operator-alert-pill operator-alert-severity-<?= e($entry['severity']) ?>"><?= e(ucfirst($entry['severity'])) ?></span>
                        <span class="operator-alert-pill operator-alert-state-<?= e($entry['status']) ?>"><?= e(ucfirst($entry['status'])) ?></span>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if ($before !== null || $nextBefore !== null): ?>
        <nav class="operator-alert-pages" aria-label="Alert pages">
            <?php if ($before !== null): ?><a class="site-link" href="/admin/alerts<?= e($filterSuffix) ?>">Newest matching alerts</a><?php endif; ?>
            <?php if ($nextBefore !== null): ?><a class="site-link" href="/admin/alerts<?= e(\App\Services\OperatorAlertFilters::suffix($filters, $nextBefore)) ?>">Older alerts</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <details class="operator-alert-help">
        <summary>About this queue</summary>
        <p>Acknowledging records a review. Resolving records an operator decision. Neither action repairs a service, retries a job or confirms a provider outcome.</p>
        <p class="mb-0">Original diagnostics and arbitrary context are withheld. Related jobs have separate administration records.</p>
    </details>
</div>
