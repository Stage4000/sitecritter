            <?php
            // The manual snapshot includes Builder data only when a Builder website is saved.
            $manualIncludesBuilder = is_array($service['website'] ?? null);
            $manualCheckedRelease = ($builderSelection ?? null) instanceof \App\Services\BuilderLaunchSelection
                && $builderSelection->matches($service);
            $manualCoverage = match (true) {
                $manualCheckedRelease => \App\Services\BackupRecoveryScope::CHECKED_DESCRIPTION,
                $manualIncludesBuilder => \App\Services\BackupRecoveryScope::DESCRIPTION,
                default => \App\Services\BackupRecoveryScope::SERVICE_ONLY_DESCRIPTION,
            };
            $manualLabel = match (true) {
                $manualCheckedRelease => 'Back up selected release',
                $manualIncludesBuilder => 'Back up builder content and settings',
                default => 'Back up service information',
            };
            $manualBackupPending = !empty($manual_backup_pending);
            // The service query returns backup history newest first.
            $latestBackupEntry = $service['backups'][0] ?? null;
            $latestCompletedEntry = null;
            $backupReference = static fn (mixed $id): int|false => is_int($id) || is_string($id)
                ? filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            $latestRecordedCompletion = null;
            $newestCompletedWithoutTime = null;
            $recordedPageCounts = [];
            $newestCountByKind = [];
            $clock = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            foreach ($service['backups'] as $entry) {
                if (($entry['status'] ?? null) !== 'completed') {
                    continue;
                }
                $newestCompletedWithoutTime ??= $entry;
                $date = \App\Services\BackupRecoveryScope::savedBackupCompletion(
                    $entry['created_at'] ?? null, $entry['completed_at'] ?? null, $clock
                );
                $value = $date?->format('Y-m-d H:i:s');
                if ($value !== null && ($latestRecordedCompletion === null || strcmp($value, $latestRecordedCompletion) > 0)) {
                    $latestRecordedCompletion = $value;
                    $latestCompletedEntry = $entry;
                }
                $recordId = $backupReference($entry['id'] ?? null);
                if ($recordId === false) { continue; }
                $pages = \App\Services\BackupRecoveryScope::savedBuilderPageCount($entry['content_summary'] ?? null);
                if ($pages === null) { continue; }
                $recordedPageCounts[$recordId] = $pages;
                $kind = $pages['kind'];
                // Keep undated counts visible on their own record, but do not rank them by request order.
                if ($value !== null && (!isset($newestCountByKind[$kind]) || strcmp($value, $newestCountByKind[$kind]['completed']) > 0)) {
                    $newestCountByKind[$kind] = ['id'=>$recordId,'count'=>$pages['count'],'completed'=>$value];
                }
            }
            $latestCompletedEntry ??= $newestCompletedWithoutTime;
            $visibleBackupReferences = [];
            foreach ($service['backups'] as $entry) {
                $id = $backupReference($entry['id'] ?? null);
                if ($id !== false) {
                    $visibleBackupReferences[$id] = $entry;
                }
            }
            $restoreStatusLabel = static fn (mixed $status): string => match ($status) {
                'queued' => 'Queued', 'running' => 'Running',
                'completed' => 'Completed', 'failed' => 'Failed', 'cancelled' => 'Withdrawn',
                default => 'Status unavailable',
            };
            // Scope the search to the already authorized service history, never a global reference.
            $hasLookup = static fn (mixed $value): bool => $value !== null && (!is_string($value) || trim($value) !== '');
            $parseReference = static fn (mixed $value): int|false => is_string($value) && strlen($value) <= 32
                && preg_match('/^#?([0-9]{1,19})$/D', trim($value), $match) === 1
                ? $backupReference(ltrim($match[1], '0')) : false;
            $restoreLookup = $restoreReferenceInput ?? null;
            $restoreSearchActive = $hasLookup($restoreLookup);
            $restoreTarget = $parseReference($restoreLookup);
            $restoresByBackup = [];
            $backupByRestore = [];
            $latestRestore = null;
            $latestRestoreReference = false;
            foreach (($service['backup_restores'] ?? []) as $restore) {
                $backupId = $backupReference($restore['backup_id'] ?? null);
                if ($backupId === false || !isset($visibleBackupReferences[$backupId])) {
                    continue;
                }
                $restoreId = $backupReference($restore['id'] ?? null);
                // Keep the requested item first without disturbing the order
                // of its siblings or the independent latest activity shortcut.
                if ($restoreTarget !== false && $restoreId === $restoreTarget && isset($restoresByBackup[$backupId])) {
                    array_unshift($restoresByBackup[$backupId], $restore);
                } else {
                    $restoresByBackup[$backupId][] = $restore;
                }
                if ($restoreId !== false) $backupByRestore[$restoreId] = $backupId;
                if ($restoreId !== false && ($latestRestoreReference === false || $restoreId > $latestRestoreReference)) {
                    $latestRestore = $restore;
                    $latestRestoreReference = $restoreId;
                }
            }
            $backupLookup = $backupReferenceInput ?? null;
            $backupSearchActive = !$restoreSearchActive && $hasLookup($backupLookup);
            $lookupReference = $backupSearchActive ? $parseReference($backupLookup) : false;
            $selectedBackup = $restoreSearchActive && $restoreTarget !== false
                ? ($backupByRestore[$restoreTarget] ?? false) : $lookupReference;
            $historyFiltered = $backupSearchActive || $restoreSearchActive;
            $showBackupLookup = count($service['backups']) > 1 || $backupSearchActive;
            $showRestoreLookup = $backupByRestore !== [] || $restoreSearchActive;
            $statusOptions = [''=>'All statuses','completed'=>'Completed','failed'=>'Failed','pending'=>'Queued or running','restore-request'=>'Has a saved restore request'];
            $statusInput = $backupStatusInput ?? '';
            $validBackupStatus = is_string($statusInput) && array_key_exists($statusInput, $statusOptions);
            // Exact lookups still use all records; retain a valid status for navigation.
            $savedStatusFilter = $validBackupStatus ? $statusInput : '';
            $backupsWithRestoreRequests = array_fill_keys(array_values($backupByRestore), true);
            $statusRows = $savedStatusFilter === '' ? $service['backups'] : array_values(array_filter(
                $service['backups'],
                static fn (array $entry): bool => match ($savedStatusFilter) {
                    'pending' => in_array($entry['status'] ?? null, ['queued','running'], true),
                    'restore-request' => isset($backupsWithRestoreRequests[$backupReference($entry['id'] ?? null)]),
                    default => ($entry['status'] ?? null) === $savedStatusFilter,
                }
            ));
            $perPage = 10;
            $backupCount = count($statusRows);
            $pageCount = max(1, (int) ceil($backupCount / $perPage));
            $pageInput = $backupPageInput ?? null;
            $requestedPage = is_string($pageInput) && preg_match('/^[1-9][0-9]{0,8}$/D', $pageInput) === 1 ? (int) $pageInput : 1;
            $page = min($pageCount, $requestedPage);
            $offset = ($page - 1) * $perPage;
            $lookupScope = ($savedStatusFilter === '' ? [] : ['backup_status' => $savedStatusFilter])
                + ($page > 1 ? ['backup_page' => (string) $page] : []);
            $backupHistory = $historyFiltered
                ? array_values(array_filter($service['backups'], static fn (array $entry): bool =>
                    $selectedBackup !== false && $backupReference($entry['id'] ?? null) === $selectedBackup))
                : array_slice($statusRows, $offset, $perPage);
            $backupHistoryPath = '/services/' . (int) $service['id'];
            $pageUrl = static function (int $number) use ($backupHistoryPath, $savedStatusFilter): string {
                $query = ($savedStatusFilter !== '' ? ['backup_status'=>$savedStatusFilter] : [])
                    + ($number > 1 ? ['backup_page'=>$number] : []);
                return $backupHistoryPath . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
            };
            $visibleHistoryIds = array_map(static fn (array $entry): int|false => $backupReference($entry['id'] ?? null), $backupHistory);
            $backupLink = static function (int $id) use ($visibleHistoryIds, $statusRows, $backupReference, $perPage, $pageUrl, $savedStatusFilter, $page): string {
                if (in_array($id, $visibleHistoryIds, true)) {
                    return '#backup-record-' . $id;
                }
                foreach (array_values($statusRows) as $position => $entry) {
                    if ($backupReference($entry['id'] ?? null) === $id) {
                        return $pageUrl(intdiv($position, $perPage) + 1) . '#backup-record-' . $id;
                    }
                }

                return $savedStatusFilter !== '' ? $pageUrl($page) . '&backup_reference=' . $id . '#backup-record-' . $id
                    : $pageUrl(1) . '#backup-history';
            };
            $latestRestoreTimes = $latestRestore === null ? null
                : \App\Services\BackupRecoveryScope::savedRestoreTimes($latestRestore, $clock);
            $latestRestoreBackup = $latestRestoreReference !== false ? $backupByRestore[$latestRestoreReference] : false;
            // Match the repair to its own backup, even when a newer backup is on the first page.
            $repairedBackup = $latestRestoreBackup === false ? null : ($visibleBackupReferences[$latestRestoreBackup] ?? null);
            $repairedRelease = null;
            if (($latestRestore['status'] ?? null) === 'completed' && ($latestRestoreTimes['outcome'] ?? null) !== null
                && ($repairedBackup['status'] ?? null) === 'completed'
                && $backupReference($latestRestore['service_id'] ?? null) === (int) $service['id']
                && $backupReference($repairedBackup['service_id'] ?? null) === (int) $service['id']
                && ($service['connection_workspace_available'] ?? false) === true
                && ($service['status'] ?? null) === 'active' && ($websiteHeld ?? true) === false
                && \App\Services\BuilderEnrollmentPolicy::allows($service)) {
                $repairedRelease = \App\Services\BackupRecoveryScope::checkedReleaseId($repairedBackup['content_summary'] ?? null);
            }
            $restoreOutsideHistory = $latestRestoreBackup !== false && !in_array($latestRestoreBackup, $visibleHistoryIds, true);
            $recentReference = $backupReference($latestBackupEntry['id'] ?? null);
            $completedReference = $backupReference($latestCompletedEntry['id'] ?? null);
            $latestBackupTimes = $latestBackupEntry === null ? null
                : \App\Services\BackupRecoveryScope::savedBackupTimes($latestBackupEntry, $clock);
            $latestCompletedTimes = $latestCompletedEntry === null ? null
                : \App\Services\BackupRecoveryScope::savedBackupTimes($latestCompletedEntry, $clock);
            ?>
            <div class="card table-card mb-4 site-backup-panel" id="backups" tabindex="-1">
                <div class="card-body">
                    <div class="d-flex flex-column flex-sm-row flex-sm-wrap justify-content-between align-items-stretch align-items-sm-center gap-2 mb-3">
                        <h2 class="h5 mb-0">Backups</h2>
                        <?php if (\App\View\SiteNavigationView::isDirectVisit($authUser ?? null)): ?>
                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/backups" class="m-0 d-grid d-sm-block">
                            <?= csrf_input() ?>
                            <button class="btn btn-primary btn-sm" style="min-height:44px" type="submit" aria-describedby="backup-request-coverage<?= $manualBackupPending ? ' backup-request-status' : '' ?>"<?= $manualBackupPending ? ' disabled' : '' ?>><?= e($manualLabel) ?></button>
                        </form>
                        <?php else: ?>
                        <span class="small site-backup-muted">The customer must sign in directly to request a backup.</span>
                    <?php endif; ?>
                    </div>
                    <p id="backup-request-coverage" class="small site-backup-muted mb-3"><strong>What a new backup includes:</strong> <?= e($manualCoverage) ?>
                        <?php if ($manualCheckedRelease): ?>
                            The selection is read when the backup runs. Check the completed backup before changing releases.
                        <?php endif; ?>
                    </p>
                    <?php if ($manualBackupPending): ?><p id="backup-request-status" role="status">A manual backup is queued or running. No new request is needed. Refresh this page to check its status.</p><?php endif; ?>
                    <?php if ($latestBackupEntry !== null): ?>
                        <section class="site-backup-record rounded p-3 mb-3" aria-labelledby="backup-summary-heading">
                            <h3 class="h6 mb-2" id="backup-summary-heading">Backup activity</h3>
                            <dl class="row g-2 mb-0">
                                <div class="col-12 col-sm-6">
                                    <dt>Latest entry</dt>
                                    <dd class="mb-0">
                                        <span class="<?= e(status_class($latestBackupEntry['status'])) ?>"><?= e($latestBackupEntry['status']) ?></span>
                                        <div class="small site-backup-muted text-break"><?= e(($latestBackupTimes['recorded'] ?? null) === null
                                            ? 'Record time unavailable.' : 'Recorded ' . $latestBackupTimes['recorded']) ?></div>
                                        <?php if ($latestBackupEntry['status'] === 'failed'): ?>
                                            <p class="small site-backup-muted mb-1" data-backup-failure-guidance>
                                                This attempt failed and is not a completed backup.
                                                <?php if ($latestCompletedEntry !== null): ?>
                                                    Check the last completed entry and its recorded coverage before asking for recovery help.
                                                <?php else: ?>
                                                    This history has no completed backup to review. Contact support for help.
                                                <?php endif; ?>
                                            </p>
                                            <div class="small site-backup-muted">Use the backup reference below when asking for help.</div>
                                        <?php endif; ?>
                                        <?php if ($recentReference !== false): ?>
                                            <a class="site-link site-backup-jump" href="<?= e($backupLink($recentReference)) ?>">View latest backup (#<?= $recentReference ?>)</a>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <dt>Last recorded backup completion</dt>
                                    <dd class="small site-backup-muted text-break mb-0">
                                        <?php if ($latestCompletedEntry === null): ?>
                                            No completed backup is recorded.
                                        <?php elseif (($latestCompletedTimes['completed'] ?? null) !== null): ?>
                                            Completed <?= e($latestCompletedTimes['completed']) ?>
                                        <?php elseif (($latestCompletedTimes['recorded'] ?? null) !== null): ?>
                                            Recorded <?= e($latestCompletedTimes['recorded']) ?>; completion time not recorded.
                                        <?php else: ?>
                                            Record and completion times unavailable.
                                        <?php endif; ?>
                                        <?php if ($latestCompletedEntry !== null): ?>
                                            <div class="mt-1" data-backup-completion-coverage><strong>Recorded coverage:</strong>
                                                <?= e(\App\Services\BackupRecoveryScope::savedCoverageLabel($latestCompletedEntry['content_summary'] ?? null)) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($completedReference !== false && $completedReference !== $recentReference): ?>
                                            <a class="site-link site-backup-jump" href="<?= e($backupLink($completedReference)) ?>">View last completed backup (#<?= $completedReference ?>)</a>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                                <?php if ($latestRestore !== null && $latestRestoreReference !== false): ?>
                                    <div class="col-12 border-top pt-2 mt-2">
                                        <dt>Latest restore request</dt>
                                        <dd class="mb-0">
                                            <span class="<?= e(status_class((string) ($latestRestore['status'] ?? ''))) ?>"><?= e($restoreStatusLabel($latestRestore['status'] ?? null)) ?></span>
                                            <?php if (($latestRestoreTimes['requested'] ?? null) !== null): ?>
                                                <div class="small site-backup-muted text-break">Requested <?= e($latestRestoreTimes['requested']) ?></div>
                                            <?php endif; ?>
                                            <div class="small site-backup-muted">
                                                <?= e(match ($latestRestore['status'] ?? null) {
                                                    'queued', 'running' => 'Refresh this page for the saved status. No new request is needed.',
                                                    'failed' => \App\Services\BackupRecoveryScope::savedFailureExplanation($latestRestore),
                                                    'completed' => 'This is the saved restore result. It does not verify your live website.',
                                                    'cancelled' => \App\Services\BackupRecoveryScope::savedWithdrawalExplanation($latestRestore)
                                                        . ' If you still need recovery, contact support with this request and backup reference.',
                                                    default => 'Contact support if you need help confirming this result.',
                                                }) ?>
                                            </div>
                                            <a class="site-link site-backup-jump" href="#restore-request-<?= $latestRestoreReference ?>">View restore request #<?= $latestRestoreReference ?></a>
                                            <?php if ($repairedRelease !== null): ?>
                                                <div class="mt-2 border-top pt-2">
                                                    <strong>Review the repaired release</strong>
                                                    <p class="small mb-0">Repair leaves your drafts and current selection in place. Look for <code class="text-break"><?= e(substr($repairedRelease, 0, 12)) ?></code> in the release list. Changing the selection requires your approval.</p>
                                                    <a class="site-link site-backup-jump" href="/services/<?= (int) $service['id'] ?>/builder/releases#release-history">Review previous releases</a>
                                                </div>
                                            <?php endif; ?>
                                        </dd>
                                    </div>
                                <?php endif; ?>
                            </dl>
                            <p class="small site-backup-muted mb-0 mt-2">A completed entry does not verify that a restore will work.</p>
                        </section>
                    <?php endif; ?>
                    <details class="site-backup-record rounded px-3 mb-3">
                        <summary class="fw-semibold py-2" style="min-height:44px;cursor:pointer">Help: read your backup status</summary>
                        <div class="d-flex flex-column flex-sm-row align-items-start gap-2 mt-2">
                            <img class="site-guide-scene flex-shrink-0" src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" srcset="/assets/scenes/sitecritter-workshop-red-v2-512.webp 512w, /assets/scenes/sitecritter-workshop-red-v2-1024.webp 1024w, /assets/scenes/sitecritter-workshop-red-v2-1536.webp 1536w" sizes="180px" width="1536" height="1024" alt="" loading="lazy" decoding="async">
                            <ol class="small mb-3 ps-3">
                                <li>After requesting a backup, check this page again. Queued or running means the backup is not finished yet.</li>
                                <li>Find the entry marked <strong>completed</strong>. Keep its backup reference if you need help recovering content.</li>
                                <li>A completed backup does not restore your site or verify that a restore will work. This page does not perform restores.</li>
                                <li>If a backup fails or you need a restore, contact support with the backup reference. Do not send passwords or private files.</li>
                            </ol>
                        </div>
                    </details>
                    <div class="vstack gap-3" id="backup-history" tabindex="-1">
                        <?php if (!$historyFiltered && ($service['backups'] !== [] || !$validBackupStatus)): ?>
                            <form method="get" aria-label="Filter backup history" action="<?= e($backupHistoryPath) ?>#backup-history">
                                <label for="backup-status" class="form-label">Backup status</label>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <select name="backup_status" id="backup-status" class="form-select w-auto" style="min-height:44px">
                                        <?php foreach ($statusOptions as $value => $label): ?>
                                            <option value="<?= e($value) ?>"<?= $savedStatusFilter === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-outline-primary" style="min-height:44px">Filter backups</button>
                                    <?php if ($savedStatusFilter !== ''): ?><a class="site-link site-backup-jump" href="<?= e($backupHistoryPath) ?>#backup-history">Clear backup status</a><?php endif; ?>
                                </div>
                            </form>
                            <?php if (!$validBackupStatus): ?><p class="small site-backup-muted mb-0" role="status">That backup status isn’t available. Showing all statuses.</p><?php endif; ?>
                            <?php if ($savedStatusFilter !== ''): ?><p class="small site-backup-muted mb-0" role="status"><?= $backupCount ?> of <?= count($service['backups']) ?> saved backups <?= $savedStatusFilter === 'restore-request' ? 'have a saved restore request' : 'match this status' ?>.</p><?php endif; ?>
                        <?php endif; ?>
                        <?php if ($showBackupLookup || $showRestoreLookup): ?>
                            <div class="site-backup-lookups">
                                <?php if ($showBackupLookup): ?>
                                    <form method="get" role="search" aria-label="Find a saved backup" action="<?= e($backupHistoryPath) ?>#backup-history">
                                        <?php foreach ($lookupScope as $key => $value): ?>
                                            <input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">
                                        <?php endforeach; ?>
                                        <label for="lookup-backup-reference" class="form-label fw-semibold">Find by backup reference</label>
                                        <div class="site-backup-fields">
                                            <input type="search" name="backup_reference" id="lookup-backup-reference" class="form-control"<?= $backupSearchActive ? ' aria-describedby="backup-lookup-status"' : '' ?>
                                                   maxlength="21" placeholder="e.g. #41" value="<?= e($lookupReference === false ? '' : (string) $lookupReference) ?>">
                                            <button type="submit" class="btn btn-outline-primary">Find backup</button>
                                            <?php if ($backupSearchActive): ?><a class="site-link site-backup-jump" href="<?= e($backupHistoryPath) ?>#backup-history">Show all backups</a><?php endif; ?>
                                        </div>
                                    </form>
                                <?php endif; ?>
                                <?php if ($showRestoreLookup): ?>
                                    <form method="get" role="search" aria-label="Find a restore request" action="<?= e($backupHistoryPath) ?>#backup-history">
                                        <?php foreach ($lookupScope as $key => $value): ?>
                                            <input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">
                                        <?php endforeach; ?>
                                        <label for="lookup-restore-reference" class="form-label fw-semibold">Find by restore request number</label>
                                        <div class="site-backup-fields">
                                            <input type="search" name="restore_reference" id="lookup-restore-reference" class="form-control"<?= $restoreSearchActive ? ' aria-describedby="backup-lookup-status"' : '' ?>
                                                   maxlength="21" placeholder="e.g. #7" value="<?= e($restoreTarget === false ? '' : (string) $restoreTarget) ?>">
                                            <button type="submit" class="btn btn-outline-primary">Find request</button>
                                            <?php if ($restoreSearchActive): ?><a class="site-link site-backup-jump" href="<?= e($backupHistoryPath) ?>#backup-history">Show all backups</a><?php endif; ?>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($historyFiltered): ?>
                            <div class="site-backup-result">
                                <p class="small fw-semibold mb-0" id="backup-lookup-status" role="status"><?= e(match (true) {
                                    $restoreSearchActive && $restoreTarget === false => 'Enter a restore request number, with or without #.',
                                    $restoreSearchActive && $selectedBackup === false => 'No saved restore request with that number on this service.',
                                    $restoreSearchActive => 'Showing restore request #' . $restoreTarget . ' on backup #' . $selectedBackup . '.',
                                    $lookupReference === false => 'Enter a backup reference as a number, with or without #.',
                                    $backupHistory === [] => 'No saved backup with that reference on this service.',
                                    default => 'Showing backup #' . $lookupReference . ' for this service.',
                                }) ?></p>
                                <?php if ($backupHistory !== []): ?>
                                    <?php if ($restoreSearchActive): ?>
                                        <a class="site-link site-backup-jump small" href="#restore-request-<?= $restoreTarget ?>">Jump to matching request</a>
                                    <?php else: ?>
                                        <a class="site-link site-backup-jump small" href="#backup-record-<?= $lookupReference ?>">Jump to matching backup</a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        <?php elseif (!$service['backups']): ?>
                            <p class="site-backup-muted mb-0">No backups yet.</p>
                        <?php elseif ($backupHistory === []): ?>
                            <p class="site-backup-muted mb-0"><?= $savedStatusFilter === 'restore-request' ? 'No saved backups have a restore request.' : 'No saved backups match this status.' ?></p>
                        <?php endif; ?>
                        <?php if ($historyFiltered && $lookupScope !== []): ?>
                            <p class="mb-0"><a class="site-link site-backup-jump" href="<?= e($pageUrl($page)) ?>#backup-history"><?= $savedStatusFilter !== '' ? 'Back to filtered backup history' : 'Back to backup history' ?></a></p>
                        <?php endif; ?>
                        <?php if (!$historyFiltered && $pageCount > 1): ?>
                            <nav class="d-flex flex-wrap align-items-center gap-3" aria-label="Backup history pages">
                                <p class="small mb-0" role="status">Showing backups <?= $offset + 1 ?>–<?= min($offset + $perPage, $backupCount) ?> of <?= $backupCount ?>. Page <?= $page ?> of <?= $pageCount ?>.</p>
                                <?php if ($page > 1): ?><a class="site-link site-backup-jump" href="<?= e($pageUrl($page - 1)) ?>#backup-history">Newer backups</a><?php endif; ?>
                                <?php if ($page < $pageCount): ?><a class="site-link site-backup-jump" href="<?= e($pageUrl($page + 1)) ?>#backup-history">Older backups</a><?php endif; ?>
                            </nav>
                        <?php endif; ?>
                        <?php foreach ($backupHistory as $backup): ?>
                            <?php
                            $reference = $backupReference($backup['id'] ?? null);
                            $matchedBackup = $lookupReference !== false && $reference === $lookupReference;
                            $backupTimes = \App\Services\BackupRecoveryScope::savedBackupTimes($backup, $clock);
                            ?>
                            <div class="rounded p-3 site-backup-record<?= $matchedBackup ? ' site-backup-match' : '' ?>"<?= $reference === false ? '' : ' id="backup-record-' . $reference . '" tabindex="-1"' ?>>
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e(ucfirst($backup['backup_type'])) ?> backup</div>
                                        <div class="small site-backup-muted text-break"><?= e($backupTimes['recorded'] === null
                                            ? 'Record time unavailable.' : 'Recorded: ' . $backupTimes['recorded']) ?></div>
                                        <?php if (($backup['status'] ?? null) === 'completed'): ?>
                                            <div class="small site-backup-muted text-break"><?= e($backupTimes['completed'] === null
                                                ? 'Completion time unavailable.' : 'Completed: ' . $backupTimes['completed']) ?></div>
                                        <?php endif; ?>
                                        <?php if ($reference !== false): ?>
                                            <div class="small site-backup-muted">Backup reference #<?= $reference ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="<?= e(status_class($backup['status'])) ?>"><?= e($backup['status']) ?></span>
                                </div>
                                <?php if ($matchedBackup): ?>
                                    <a class="site-link site-backup-jump small" href="#lookup-backup-reference"><span aria-hidden="true">↑</span> Back to backup search</a>
                                <?php endif; ?>
                                <?php if (($backup['status'] ?? '') === 'completed'): ?>
                                    <div class="small site-backup-muted">Recorded coverage: <?= e(\App\Services\BackupRecoveryScope::savedCoverageLabel($backup['content_summary'] ?? null)) ?></div>
                                    <?php if ($reference !== false && isset($recordedPageCounts[$reference])): ?>
                                        <?php $pages = $recordedPageCounts[$reference]; $newest = $newestCountByKind[$pages['kind']] ?? null; ?>
                                        <p class="small site-backup-muted mb-1">
                                            <?= $pages['kind'] === 'checked' ? 'Recorded published page revisions:' : 'Recorded Builder pages:' ?> <?= $pages['count'] ?>.
                                            <?php if ($newest !== null && $newest['id'] !== $reference): ?>
                                                Latest dated comparable count: <?= $newest['count'] ?> (<a class="site-link site-backup-jump" href="<?= e($backupLink($newest['id'])) ?>">backup #<?= $newest['id'] ?></a>).
                                            <?php endif; ?>
                                        </p>
                                        <p class="small site-backup-muted mb-1">These counts don’t identify individual pages or verify the backup files.</p>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($reference !== false && !empty($restoresByBackup[$reference])): ?>
                                    <div class="mt-2">
                                        <div class="fw-semibold small">Recovery activity for this backup</div>
                                        <ul class="small mb-0 ps-3">
                                            <?php foreach ($restoresByBackup[$reference] as $restore): ?>
                                                <?php
                                                    $restoreReference = $backupReference($restore['id'] ?? null);
                                                    $matchedRestore = $restoreTarget !== false && $restoreReference === $restoreTarget;
                                                ?>
                                                <li<?php if ($restoreReference !== false): ?> class="site-backup-restore-target<?= $matchedRestore ? ' site-backup-match' : '' ?>" id="restore-request-<?= $restoreReference ?>" tabindex="-1"<?php endif; ?>>
                                                    <?php if ($matchedRestore): ?><strong class="d-block">Matching request</strong><?php endif; ?>
                                                    <?= e($restoreStatusLabel($restore['status'] ?? null)) ?>
                                                    <?php if ($restoreReference !== false): ?>(request #<?= $restoreReference ?>)<?php endif; ?>
                                                    <?php $restoreTimes = \App\Services\BackupRecoveryScope::savedRestoreTimes($restore, $clock); ?>
                                                    <?php if ($restoreTimes['requested'] !== null): ?>
                                                        <span class="d-block">Requested: <?= e($restoreTimes['requested']) ?></span>
                                                    <?php endif; ?>
                                                    <?php if ($restoreTimes['outcome'] !== null): ?>
                                                        <span class="d-block">Outcome recorded: <?= e($restoreTimes['outcome']) ?></span>
                                                    <?php elseif ($restoreTimes['terminal']): ?>
                                                        <span class="d-block">Outcome time unavailable.</span>
                                                    <?php endif; ?>
                                                    <?php if (($failure = \App\Services\BackupRecoveryScope::savedFailureExplanation($restore)) !== null): ?><?= e($failure) ?><?php endif; ?>
                                                    <?php if (($duration = \App\Services\BackupRecoveryScope::savedExecutionTime($restore)) !== null): ?>
                                                        <span class="d-block">Recorded execution time: <?= e($duration) ?>. This does not measure website downtime.</span>
                                                    <?php endif; ?>
                                                    <?php if (($note = \App\Services\BackupRecoveryScope::savedWithdrawalExplanation($restore)) !== null): ?>
                                                        <?= e($note) ?>
                                                    <?php endif; ?>
                                                    <?php if ($matchedRestore): ?>
                                                        <div><a class="site-link site-backup-jump" href="#lookup-restore-reference"><span aria-hidden="true">↑</span> Back to request search</a></div>
                                                    <?php endif; ?>
                                                    <?php if ($restoreReference !== false && !empty($showSavedBackupDownloads)): ?>
                                                        <a class="site-link site-backup-jump" download href="<?= e($backupHistoryPath . '?download_restore_note=' . $restoreReference) ?>">Download restore request #<?= $restoreReference ?> summary</a>
                                                    <?php endif; ?>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>
                                <?php if ($backup['size_bytes']): ?>
                                    <div class="small site-backup-muted">Size <?= e((string) $backup['size_bytes']) ?> bytes</div>
                                <?php endif; ?>
                                <?php if ($backup['last_error']): ?>
                                    <div class="small site-backup-error">This backup failed. Contact support with its backup reference.</div>
                                <?php endif; ?>
                                <?php if ($reference !== false && !empty($showSavedBackupDownloads)): ?>
                                    <a class="site-link site-backup-jump" download href="<?= e($backupHistoryPath . '?download_backup_note=' . $reference) ?>">Download backup #<?= $reference ?> summary</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($restoreOutsideHistory): ?>
                            <section class="site-backup-record site-backup-restore-target rounded p-3"
                                     id="restore-request-<?= $latestRestoreReference ?>" tabindex="-1"
                                     aria-labelledby="outside-restore-heading">
                                <p class="small fw-semibold site-backup-muted mb-1">Other activity on this service</p>
                                <h3 class="h6 mb-2" id="outside-restore-heading">Restore request #<?= $latestRestoreReference ?></h3>
                                <p class="small site-backup-muted mb-2">This request is on backup #<?= $latestRestoreBackup ?>, outside the current <?= $historyFiltered || $savedStatusFilter !== '' ? 'filter' : 'page' ?>.</p>
                                <p class="small mb-2">
                                    Status: <?= e($restoreStatusLabel($latestRestore['status'] ?? null)) ?>
                                    <?php if (($latestRestoreTimes['requested'] ?? null) !== null): ?> · Requested <?= e($latestRestoreTimes['requested']) ?><?php endif; ?>
                                </p>
                                <?php if (($latestRestoreTimes['outcome'] ?? null) !== null): ?>
                                    <p class="small site-backup-muted mb-2">Outcome recorded: <?= e($latestRestoreTimes['outcome']) ?></p>
                                <?php elseif ($latestRestoreTimes['terminal'] ?? false): ?>
                                    <p class="small site-backup-muted mb-2">Outcome time unavailable.</p>
                                <?php endif; ?>
                                <?php if (($duration = \App\Services\BackupRecoveryScope::savedExecutionTime($latestRestore, $clock)) !== null): ?>
                                    <p class="small site-backup-muted mb-2">Recorded execution time: <?= e($duration) ?>. This does not measure website downtime.</p>
                                <?php endif; ?>
                                <?php if (($failure = \App\Services\BackupRecoveryScope::savedFailureExplanation($latestRestore)) !== null): ?>
                                    <p class="small site-backup-muted mb-2"><?= e($failure) ?></p>
                                <?php endif; ?>
                                <?php if (($note = \App\Services\BackupRecoveryScope::savedWithdrawalExplanation($latestRestore)) !== null): ?>
                                    <p class="small mb-2"><?= e($note) ?></p>
                                <?php endif; ?>
                                <div class="d-flex flex-wrap column-gap-3">
                                    <a class="site-link site-backup-jump" href="<?= e($backupHistoryPath . '?' . http_build_query($lookupScope + ['backup_reference' => $latestRestoreBackup], '', '&', PHP_QUERY_RFC3986) . '#backup-record-' . $latestRestoreBackup) ?>">Show backup #<?= $latestRestoreBackup ?></a>
                                    <?php if (!empty($showSavedBackupDownloads)): ?>
                                        <a class="site-link site-backup-jump" download href="<?= e($backupHistoryPath . '?download_restore_note=' . $latestRestoreReference) ?>">Download restore request #<?= $latestRestoreReference ?> summary</a>
                                    <?php endif; ?>
                                </div>
                            </section>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
<style>
.site-backup-panel.card {
    --backup-panel: var(--dash-surface, #fff);
    --backup-record: var(--dash-subtle, #f0edf1);
    --backup-edge: var(--dash-edge, #d8d3da);
    --backup-ink: var(--dash-ink, #242126);
    --backup-muted: var(--dash-muted, #635d66);
    --backup-error: #9d2538;
    color: var(--backup-ink);
    background: var(--backup-panel);
    border-color: var(--backup-edge);
}
.site-backup-panel .site-backup-record { background: var(--backup-record); border: 1px solid var(--backup-edge); }
/* A long native option must not widen the page; keep its full label in
   the native choice list and the saved-filter summary. */
.site-backup-panel #backup-status { min-inline-size: 0; max-inline-size: 100%; }
/* The panel is nested in the service workspace. Leave useful word
   widths at enlarged text sizes without changing ordinary card spacing. */
.site-backup-panel { container: backup-panel / inline-size; }
#backups > .card-body { padding-inline: 1rem; }
@container backup-panel (max-width: 9.5rem) {
    #backups > .card-body { padding-inline: 8px; }
    .site-backup-panel .site-backup-record { padding-inline: 8px !important; }
}

.site-backup-panel .site-backup-muted { color: var(--backup-muted); }
.site-backup-panel .site-backup-error { color: var(--backup-error); }
.site-backup-panel .site-backup-jump { display: inline-block; min-height: 44px; max-width: 100%; padding-block: .5rem; overflow-wrap: anywhere; }
.site-backup-lookups {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr));
    gap: 1rem;
}
.site-backup-lookups form { min-width: 0; }
.site-backup-fields { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.site-backup-fields .form-control {
    flex: 1 1 6.5rem;
    min-width: min(100%, 6.5rem);
    min-height: 44px;
    background: var(--backup-panel);
    color: var(--backup-ink);
    border-color: var(--backup-muted);
    scroll-margin-block-start: 4rem;
}
.site-backup-fields .form-control::placeholder { color: var(--backup-muted); }
.site-backup-fields .btn { min-height: 44px; }
.site-backup-result {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0 1rem;
    padding: .625rem 1rem;
    background: var(--backup-record);
    border-radius: .5rem;
}
.site-backup-panel .site-backup-match {
    border-inline-start: 4px solid var(--dash-action, var(--backup-error));
    background: var(--backup-panel);
}
.site-backup-panel li.site-backup-match { list-style: none; margin-inline-start: -1rem; padding: .75rem; border-radius: .375rem; }
.site-backup-panel :is(.site-backup-jump, .site-backup-fields input, .site-backup-fields button):focus-visible {
    outline: 2px solid var(--backup-ink);
    outline-offset: 2px;
    box-shadow: none;
}
.site-backup-panel :is(.site-backup-record[id], .site-backup-restore-target) { scroll-margin-top: 1rem; }
.site-backup-panel :is(.site-backup-record, .site-backup-restore-target):target { outline: 2px solid var(--backup-ink); outline-offset: 2px; }
@media (prefers-color-scheme: dark) {
:root:not([data-bs-theme]) .site-backup-panel.card{
        --backup-panel: var(--dash-surface, #242227);
        --backup-record: var(--dash-subtle, #302b33);
        --backup-edge: var(--dash-edge, #655c68);
        --backup-ink: var(--dash-ink, #f6f3f5);
        --backup-muted: var(--dash-muted, #c6bec8);
        --backup-error: #ffbdc6;
    }
}

:root[data-bs-theme="dark"] .site-backup-panel.card{
        --backup-panel: var(--dash-surface, #242227);
        --backup-record: var(--dash-subtle, #302b33);
        --backup-edge: var(--dash-edge, #655c68);
        --backup-ink: var(--dash-ink, #f6f3f5);
        --backup-muted: var(--dash-muted, #c6bec8);
        --backup-error: #ffbdc6;
    }

</style>
