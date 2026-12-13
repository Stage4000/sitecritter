<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/operator-alerts' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$alerts, $before, $category, $default, $detailSuffix] = $scope('alerts', 'before', 'category', 'default', 'detailSuffix');
    [$entry, $filterSuffix, $filters, $filtersActive, $key] = $scope('entry', 'filterSuffix', 'filters', 'filtersActive', 'key');
    [$label, $nextBefore, $pattern, $patterns, $query] = $scope('label', 'nextBefore', 'pattern', 'patterns', 'query');
    [$queueStateLink, $recordedTime, $requestFailurePage, $requestFailurePageOlder, $requestFailureSummary] = $scope('queueStateLink', 'recordedTime', 'requestFailurePage', 'requestFailurePageOlder', 'requestFailureSummary');
    [$requestReferenceLookup, $requestReferenceValue, $requestReferencesEnabled, $row, $saved] = $scope('requestReferenceLookup', 'requestReferenceValue', 'requestReferencesEnabled', 'row', 'saved');
    [$state, $time, $value] = $scope('state', 'time', 'value');
}
?><?php if (isset($requestReferenceLookup)): ?>
<div class="container py-4 site-admin operator-alerts">
    <link rel="stylesheet" href="/assets/operator-alerts.css">
    <header class="site-module-header">
        <div><p class="site-module-eyebrow">Operations</p><h1>Look up an error reference</h1>
        <p class="site-module-description">Find the time and category saved for a SiteCritter error. This does not show what the person entered or repair the error.</p></div>
        <a class="btn btn-outline-secondary" href="/admin/alerts">Back to operator alerts</a>
    </header>
    <form method="get" action="/admin/alerts" class="site-filter-toolbar">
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
                                    <tr><th scope="row"><time datetime="<?= e($row['date']) ?>"><?= e($row['date']) ?></time></th>
                                        <td><?= (int) $row['application'] ?></td><td><?= (int) $row['database'] ?></td><td><?= (int) $row['type'] ?></td></tr>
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
        <section class="card card-body mt-3" aria-labelledby="saved-error-references">
            <h2 class="h5" id="saved-error-references">Saved error references</h2>
            <p>These are saved SiteCritter request errors in the current private log, newest saved first. They do not include worker jobs or customer websites. A missing record does not mean every request succeeded.</p>
            <?php if ($requestFailurePage['status'] === 'available'): ?>
                <?php if ($requestFailurePage['records'] === []): ?>
                    <p><?= $requestFailurePageOlder ? 'No older saved references remain in this log.' : 'No errors are in the current saved log.' ?></p>
                <?php else: ?>
                    <ol class="list-unstyled mb-2" aria-label="Saved request error references">
                        <?php foreach ($requestFailurePage['records'] as $saved): ?>
                            <li class="border-top py-3">
                                <a class="d-inline-block py-2 font-monospace text-break" style="min-height:44px" href="/admin/alerts?request_ref=<?= e($saved['reference']) ?>">Reference <?= e($saved['reference']) ?></a>
                                <span class="d-block small text-muted"><time datetime="<?= e($saved['time']) ?>"><?= e(str_replace(['T','Z'], [' ', ' UTC'], $saved['time'])) ?></time> · <?= e(match ($saved['category']) {'database'=>'Database error','type'=>'Application type error',default=>'Application error'}) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
                <?php if ($requestFailurePage['nextBefore'] !== null): ?>
                    <nav aria-label="Saved error reference pages"><a class="btn btn-outline-secondary" href="/admin/alerts?request_ref=&amp;browse_error_refs=1&amp;before_ref=<?= e($requestFailurePage['nextBefore']) ?>">Older saved references</a></nav>
                <?php elseif ($requestFailurePageOlder): ?>
                    <p class="small mb-2">You have reached the oldest saved references in this log.</p>
                <?php endif; ?>
            <?php elseif ($requestFailurePage['status'] === 'stale'): ?>
                <p>The saved log changed, so that older page is no longer available. Start again from the latest references.</p>
            <?php elseif ($requestFailurePage['status'] === 'invalid'): ?>
                <p>That page link is invalid. Start again from the latest references.</p>
            <?php else: ?>
                <p>The saved error log is unavailable. Try again shortly. No saved records were changed.</p>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="/admin/alerts?request_ref=&amp;browse_error_refs=1">Latest references</a><a class="btn btn-outline-secondary" href="/admin/alerts?request_ref=">Back to saved error counts</a></div>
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
$queueStateLink = static function (string $state) use ($filters): string {
    $query=$filters; $query['state']=$state;
    foreach (['state'=>'unresolved','severity'=>'all','source'=>'all','number'=>'','since'=>'all'] as $key=>$default) { if($query[$key]===$default) { unset($query[$key]); } }
    return '/admin/alerts'.($query===[]?'':'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986));
};
$recordedTime = static function (?string $value): string {
    $time=\App\Support\SavedTimestamp::parse($value);
    return $time===null?'Time unavailable':$time->format('M j, Y · H:i').' UTC';
};
?>
<div class="container py-4 site-admin operator-alerts">
    <link rel="stylesheet" href="/assets/operator-alerts.css">
    <header class="site-module-header"><div><p class="site-module-eyebrow">Operations</p><h1>Operator alerts</h1><p class="site-module-description">Review recorded failures and keep a clear history of operator decisions.</p></div><a class="btn btn-outline-secondary" href="/admin">Back to overview</a></header>
    <?php if (!empty($requestReferencesEnabled)): ?><p><a href="/admin/alerts?request_ref=">Look up an error reference</a></p><?php endif; ?>
    <nav class="site-module-tabs" aria-label="Alert queue views">
        <a href="<?= e($queueStateLink('unresolved')) ?>"<?= in_array($filters['state'],['unresolved','open','acknowledged'],true)?' aria-current="page"':'' ?>>Unresolved</a>
        <a href="<?= e($queueStateLink('resolved')) ?>"<?= $filters['state']==='resolved'?' aria-current="page"':'' ?>>Resolved</a>
        <a href="<?= e($queueStateLink('all')) ?>"<?= $filters['state']==='all'?' aria-current="page"':'' ?>>All alerts</a>
    </nav>
    <details class="operator-alert-filters"<?= $filtersActive?' open':'' ?>>
        <summary>Filter recorded alerts</summary>
        <form method="get" action="/admin/alerts" class="site-filter-toolbar">
            <div class="site-filter-field"><label for="alert-state">Review state</label><select id="alert-state" name="state" class="form-select"><?php foreach(['unresolved'=>'Open and acknowledged','open'=>'Open','acknowledged'=>'Acknowledged','resolved'=>'Resolved','all'=>'All states'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= $filters['state']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
            <div class="site-filter-field"><label for="alert-severity">Severity</label><select id="alert-severity" name="severity" class="form-select"><?php foreach(['all'=>'All severities','critical'=>'Critical','error'=>'Error','warning'=>'Warning','info'=>'Information'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= $filters['severity']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
            <div class="site-filter-field"><label for="alert-source">Recorded source</label><select id="alert-source" name="source" class="form-select"><?php foreach(['all'=>'All recorded sources','job_queue'=>'Job queue','other'=>'Other recorded sources'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= $filters['source']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
            <div class="site-filter-field"><label for="alert-number">Alert or job number</label><input id="alert-number" name="number" class="form-control" type="text" inputmode="numeric" pattern="[1-9][0-9]*" value="<?= e($filters['number']) ?>" placeholder="Any number"></div>
            <div class="site-filter-field"><label for="alert-since">Recorded in</label><select id="alert-since" name="since" class="form-select"><?php foreach(['all'=>'Any time','7d'=>'Last 7 days','30d'=>'Last 30 days'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= $filters['since']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
            <div class="operator-alert-filter-actions"><button class="btn btn-outline-primary" type="submit">Apply filters</button><?php if($filtersActive): ?><a class="site-link" href="/admin/alerts">Clear filters</a><?php endif; ?></div>
        </form>
    </details>
    <?php if (($patterns ?? []) !== []): ?>
        <section class="card card-body mb-3" aria-labelledby="operator-alert-patterns">
            <h2 class="h5" id="operator-alert-patterns">Recurring job alerts on this page</h2>
            <p class="small text-muted">Records share a job type and severity, not necessarily the same cause. Counts include only this filtered page.</p>
            <ul class="list-unstyled mb-0">
                <?php foreach ($patterns as $pattern): ?>
                    <li class="border-top py-2">
                        <strong><?= e($pattern['label']) ?></strong> · <?= e(ucfirst($pattern['severity'])) ?> · <?= (int)$pattern['count'] ?> alerts
                        <p class="small mb-1">First recorded: <?= e($recordedTime($pattern['first'])) ?> · Last recorded: <?= e($recordedTime($pattern['last'])) ?></p>
                        <a class="site-link" href="/admin/alerts/<?= (int)$pattern['highestAlertId'] ?><?= e($detailSuffix) ?>">Review alert #<?= (int)$pattern['highestAlertId'] ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
    <div class="operator-alert-list-heading"><h2 class="h5"><?= $filters['state']==='unresolved'?'Open and acknowledged alerts':match($filters['state']){'open'=>'Open alerts','acknowledged'=>'Acknowledged alerts','resolved'=>'Resolved alerts',default=>'Recorded alerts'} ?></h2><p class="text-muted small">Newest records first · <?= count($alerts) ?> on this page</p></div>
    <?php if($alerts===[]): ?>
        <section class="site-empty-state"><h3 class="h5"><?= $before!==null?'No older matching alerts':'No matching recorded alerts' ?></h3><p>This view has no matching records. It does not establish whether new errors are being captured.</p><a class="site-link" href="<?= e($before!==null?'/admin/alerts'.$filterSuffix:$queueStateLink('all')) ?>"><?= $before!==null?'Newest matching alerts':'View all recorded alerts' ?></a></section>
    <?php else: ?>
        <ol class="operator-alert-list list-unstyled" aria-label="Recorded alerts">
            <?php foreach($alerts as $entry): ?>
                <li class="card card-body">
                    <div class="operator-alert-row-heading"><h3 class="h5 mb-0"><a href="/admin/alerts/<?= (int)$entry['id'] ?><?= e($detailSuffix) ?>">Alert #<?= (int)$entry['id'] ?></a></h3><div class="operator-alert-badges"><span class="operator-alert-pill operator-alert-severity-<?= e($entry['severity']) ?>"><?= e(ucfirst($entry['severity'])) ?></span><span class="operator-alert-pill"><?= e(ucfirst($entry['status'])) ?></span></div></div>
                    <p class="mb-2"><?= e($entry['summary']) ?></p>
                    <p class="small text-muted mb-0"><?= e($entry['sourceLabel']) ?> · <?= e($recordedTime($entry['createdAt'])) ?><?php if($entry['jobId']!==null): ?> · Job #<?= (int)$entry['jobId'] ?><?php endif; ?></p>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
    <?php if($before!==null||$nextBefore!==null): ?><nav class="operator-alert-pages" aria-label="Alert pages">
        <?php if($before!==null): ?><a class="site-link" href="/admin/alerts<?= e($filterSuffix) ?>">Newest matching alerts</a><?php endif; ?>
        <?php if($nextBefore!==null): ?><a class="site-link" href="/admin/alerts<?= e($filterSuffix.($filterSuffix===''?'?':'&').'before='.(int)$nextBefore) ?>">Older alerts</a><?php endif; ?>
    </nav><?php endif; ?>
    <details class="operator-alert-help"><summary>About this queue</summary><p>These are saved operator alerts. Acknowledging records a review; resolving records an operator decision. Neither action repairs a service, retries a job or confirms a provider outcome.</p><p class="mb-0">Original diagnostics and arbitrary context are withheld here. The related job is a separate authorized administration record.</p></details>
</div>
