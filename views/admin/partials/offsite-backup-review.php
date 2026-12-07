<?php if (is_array($offsiteCopyReview ?? null)): ?>
    <section class="border rounded p-3 mb-3" aria-labelledby="offsite-copy-review-title">
        <h3 class="h6 mb-2" id="offsite-copy-review-title">Offsite backup copies</h3>
        <p class="small text-muted">These are saved copy records. They do not prove that remote files are still available or that a restore will work.</p>
        <?php if (!$offsiteCopyReview['available']): ?>
            <p class="small mb-0">Offsite copy records are unavailable. Check platform storage before relying on these backups.</p>
        <?php elseif ($offsiteCopyReview['rows'] === []): ?>
            <p class="small mb-0">No offsite copy is recorded for this service.</p>
        <?php else: ?>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Offsite backup copy records">
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th scope="col">Copy</th><th scope="col">Backup</th><th scope="col">Saved status</th><th scope="col">Recorded</th></tr></thead>
                    <tbody>
                        <?php foreach ($offsiteCopyReview['rows'] as $copy): ?>
                            <tr>
                                <th scope="row">#<?= (int) $copy['id'] ?></th>
                                <td>
                                    <?php if (isset($offsiteVisibleBackupIds[$copy['backup_id']])): ?>
                                        <a href="#saved-backup-<?= (int) $copy['backup_id'] ?>" aria-label="Review backup #<?= (int) $copy['backup_id'] ?>">#<?= (int) $copy['backup_id'] ?></a>
                                    <?php else: ?>
                                        #<?= (int) $copy['backup_id'] ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= e($copy['label']) ?></strong>
                                    <?php if ($copy['attention']): ?>
                                        <p class="small mb-0">Check the destination for this copy before attempting another transfer.</p>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($copy['completed_at'] ?? $copy['recorded_at'] ?? 'Time not recorded') ?></td>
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
