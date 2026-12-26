<?php if (is_array($offsiteCopyReview ?? null)): ?>
    <section class="border rounded p-3 mb-3" aria-labelledby="offsite-copy-review-title">
        <h3 class="h6 mb-2" id="offsite-copy-review-title">Offsite backup copies</h3>
        <p class="small text-muted">These are saved copy records. They do not prove that remote files are still available or that a restore will work.</p>
        <?php if (!$offsiteCopyReview['available']): ?>
            <p class="small mb-0">Offsite copy records are unavailable. Check platform storage before relying on these backups.</p>
        <?php else: ?>
            <?php $latestOffsite = $offsiteCopyReview['latest']; ?>
            <?php if ($latestOffsite !== null): ?>
                <p class="small mb-2">
                    <strong>Latest completed backup:</strong>
                    <?php if (isset($offsiteVisibleBackupIds[$latestOffsite['backup_id']])): ?>
                        <a href="#saved-backup-<?= (int) $latestOffsite['backup_id'] ?>">#<?= (int) $latestOffsite['backup_id'] ?></a>
                    <?php else: ?>
                        #<?= (int) $latestOffsite['backup_id'] ?>
                    <?php endif; ?>
                    <span class="d-inline-block"><?= e($latestOffsite['label']) ?><?= $latestOffsite['copy_id'] !== null ? ' (#' . (int) $latestOffsite['copy_id'] . ')' : '' ?>.</span>
                    <?php if ($latestOffsite['completed_at'] !== null): ?>
                        <span class="d-inline-block"><?= e($latestOffsite['completed_at']) ?></span>
                    <?php endif; ?>
                </p>
            <?php else: ?>
                <p class="small mb-2">No completed backup is recorded for this service.</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($offsiteCopyReview['available'] && $offsiteCopyReview['rows'] === []): ?>
            <p class="small mb-0">No offsite copy is recorded for this service.</p>
        <?php elseif ($offsiteCopyReview['available']): ?>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Offsite backup copy records">
                <table role="table" aria-labelledby="offsite-copy-review-title" class="table table-sm align-middle mb-0 offsite-copy-table">
                    <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Copy</th><th role="columnheader" scope="col">Backup</th><th role="columnheader" scope="col">Saved status</th><th role="columnheader" scope="col">Recorded</th></tr></thead>
                    <tbody role="rowgroup">
                        <?php foreach ($offsiteCopyReview['rows'] as $copy): ?>
                            <tr role="row">
                                <th role="rowheader" scope="row"><span class="record-label" aria-hidden="true">Copy</span>#<?= (int) $copy['id'] ?></th>
                                <td role="cell">
                                    <span class="record-label" aria-hidden="true">Backup</span>
                                    <?php if (isset($offsiteVisibleBackupIds[$copy['backup_id']])): ?>
                                        <a href="#saved-backup-<?= (int) $copy['backup_id'] ?>" aria-label="Review backup #<?= (int) $copy['backup_id'] ?>">#<?= (int) $copy['backup_id'] ?></a>
                                    <?php else: ?>
                                        #<?= (int) $copy['backup_id'] ?>
                                    <?php endif; ?>
                                </td>
                                <td role="cell">
                                    <span class="record-label" aria-hidden="true">Saved status</span>
                                    <div>
                                        <strong><?= e($copy['label']) ?></strong>
                                        <?php if ($copy['attention']): ?>
                                            <p class="small mb-0">Check the destination for this copy before attempting another transfer.</p>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td role="cell"><span class="record-label" aria-hidden="true">Recorded</span><?= e($copy['completed_at'] ?? $copy['recorded_at'] ?? 'Time not recorded') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($offsiteCopyReview['has_more']): ?>
                <p class="small text-muted mb-0 mt-2">Showing up to 20 records, with copies needing attention first.</p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
