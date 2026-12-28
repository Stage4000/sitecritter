<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/registrar-holds' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$hold, $registrarHoldBefore, $registrarHoldNotice, $registrarHolds] = $scope('hold', 'registrarHoldBefore', 'registrarHoldNotice', 'registrarHolds');
    [$registrarHoldSearch, $registrarHoldLookupActive, $registrarHoldReference] = $scope('registrarHoldSearch', 'registrarHoldLookupActive', 'registrarHoldReference');
}
?><?php
$registrarHoldSearch = $registrarHoldSearch ?? '';
$registrarHoldLookupActive = $registrarHoldLookupActive ?? false;
$registrarHoldReference = $registrarHoldReference ?? null;
?><div class="container py-4 site-admin site-exception-queue">
    <header class="site-module-header mb-4">
        <div>
            <p class="site-module-eyebrow">Domain operations</p>
            <h1 id="registrar-hold-title">Registrar holds</h1>
            <p class="site-module-description">Review unresolved registration and renewal records saved by SiteCritter. This list does not confirm that a registration, renewal, or charge happened.</p>
        </div>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/admin/jobs">Back to Jobs</a>
    </header>
    <form class="card card-body mb-4" method="get" action="/admin/registrar-holds" role="search" aria-label="Find a saved registrar hold">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm" style="min-inline-size:min(100%,8rem)">
                <label for="registrar-hold-search" class="form-label fw-semibold">Hold number</label>
                <input type="search" id="registrar-hold-search" name="hold" inputmode="numeric" maxlength="24" class="form-control" style="min-height:44px" value="<?= e($registrarHoldSearch) ?>" aria-describedby="registrar-hold-search-help<?= $registrarHoldLookupActive && $registrarHoldReference === null ? ' registrar-hold-notice' : '' ?>"<?= $registrarHoldLookupActive && $registrarHoldReference === null ? ' aria-invalid="true"' : '' ?>>
            </div>
            <div class="col-auto"><button type="submit" class="btn btn-outline-primary" style="min-height:44px">Find hold</button></div>
            <?php if ($registrarHoldLookupActive): ?><div class="col-auto"><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/registrar-holds">Clear hold lookup</a></div><?php endif; ?>
        </div>
        <p class="small mb-0 mt-2" id="registrar-hold-search-help">Enter the exact hold reference, for example #123. This searches all saved unresolved holds, including older pages, without contacting the registrar.</p>
    </form>
    <div class="card exception-overview mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="exception-count" aria-label="<?= $registrarHoldNotice !== '' ? 'Registrar hold count unavailable' : count($registrarHolds['rows']) . ' registrar holds on this page' ?>"><?= $registrarHoldNotice !== '' ? '—' : count($registrarHolds['rows']) ?></div>
            <div>
                <p class="exception-kicker mb-1"><?= $registrarHoldNotice !== '' ? 'Queue needs review' : ($registrarHoldLookupActive ? 'Unresolved holds matching this reference' : 'Unresolved holds on this page') ?></p>
                <p class="mb-0">Inspect the saved job before taking action. An uncertain outcome must be reconciled before retrying.</p>
            </div>
        </div>
    </div>
    <section class="card table-card" aria-labelledby="registrar-hold-title"><div class="card-body">
                <?php if ($registrarHoldNotice !== ''): ?>
                    <p class="alert alert-warning" role="alert" id="registrar-hold-notice"><?= e($registrarHoldNotice) ?></p>
                <?php elseif ($registrarHolds['rows'] === []): ?>
                    <p class="fw-semibold mb-1"><?= $registrarHoldReference !== null ? 'No unresolved hold matches #' . (int)$registrarHoldReference . '.' : ($registrarHoldBefore === null ? 'No unresolved registrar holds are recorded.' : 'No older unresolved holds are recorded.') ?></p>
                    <p class="text-muted mb-0">This reflects saved records, not a live registrar check.</p>
                <?php else: ?>
                    <ul class="list-unstyled d-grid gap-2" aria-label="Unresolved registrar holds">
                        <?php foreach ($registrarHolds['rows'] as $hold): ?>
                            <li class="exception-record border rounded p-3">
                                <p class="fw-semibold mb-1">Hold #<?= (int)$hold['operationId'] ?>
                                    <?php if ($hold['domain'] !== null): ?> · <span class="text-break"><?= e($hold['domain']) ?></span><?php endif; ?></p>
                                <p class="exception-status mb-1"><?= match ($hold['state']) {
                                    'held'=>'Held before dispatch',
                                    'uncertain'=>'Outcome needs reconciliation',
                                    default=>'Could not verify the original job or site. Keep the hold in place.',
                                } ?></p>
                                <?php if ($hold['jobId'] !== null): ?>
                                    <a class="site-link d-inline-flex align-items-center" style="min-height:44px"
                                        href="/admin/jobs/<?= (int)$hold['jobId'] ?>">Inspect job #<?= (int)$hold['jobId'] ?></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($registrarHoldBefore !== null || $registrarHoldNotice !== '' || $registrarHolds['nextBefore'] !== null): ?>
                    <nav class="d-flex flex-wrap gap-3" aria-label="Registrar hold pages">
                        <?php if ($registrarHoldBefore !== null || $registrarHoldNotice !== ''): ?><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/registrar-holds">Newest holds</a><?php endif; ?>
                        <?php if ($registrarHolds['nextBefore'] !== null): ?><a class="site-link d-inline-flex align-items-center" style="min-height:44px" href="/admin/registrar-holds?before=<?= (int)$registrarHolds['nextBefore'] ?>">Older holds</a><?php endif; ?>
                    </nav>
                <?php endif; ?>
    </div></section>
</div>
<?php require __DIR__ . '/partials/staff-exception-queue-style.php'; ?>
