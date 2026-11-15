            <?php $manualBackupPending = !empty($manual_backup_pending); ?>
            <div class="card table-card mb-4" id="backups">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">Backups</h2>
                        <form method="post" action="/services/<?= e((string) $service['id']) ?>/backups" class="m-0">
                            <?= csrf_input() ?>
                            <button class="btn btn-primary btn-sm" style="min-height:44px" type="submit"<?= $manualBackupPending ? ' disabled aria-describedby="backup-request-status"' : '' ?>>Back up builder content and settings</button>
                        </form>
                    </div>
                    <?php if ($manualBackupPending): ?><p id="backup-request-status" role="status">A manual backup is queued or running. No new request is needed. Refresh this page to check its status.</p><?php endif; ?>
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

