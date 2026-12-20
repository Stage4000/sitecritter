<section class="connection-panel connection-target" id="connection-target" tabindex="-1" data-tone="<?= e($connectionGuide['tone'] ?? 'default') ?>" aria-labelledby="connection-target-heading">
    <div class="connection-identity">
        <svg aria-hidden="true" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="40" height="40">
            <circle cx="18" cy="20" r="14"/>
            <ellipse cx="18" cy="20" rx="6" ry="14"/>
            <path d="M5 15h26M5 25h22"/>
            <circle cx="29" cy="28" r="9" fill="currentColor" stroke="var(--dash-surface)" stroke-width="3"/>
            <?php if (($connectionGuide['tone'] ?? null) === 'success'): ?>
                <path d="M25 28l3 3 5-6" stroke="var(--dash-surface)"/>
            <?php elseif (($connectionGuide['tone'] ?? null) === 'attention'): ?>
                <path d="M29 24v4m0 3v.25" stroke="var(--dash-surface)"/>
            <?php elseif (($connectionGuide['tone'] ?? null) === 'notice'): ?>
                <path d="M29 24v4l3 2" stroke="var(--dash-surface)"/>
            <?php else: ?>
                <path d="M25 28h8m-3-3 3 3-3 3" stroke="var(--dash-surface)"/>
            <?php endif; ?>
        </svg>
        <div>
            <h2 id="connection-target-heading">Saved primary domain</h2>
            <?php if ($connectionTarget !== null): ?>
                <p class="connection-host"><?= e($connectionTarget['hostname']) ?></p>
            <?php endif; ?>
        </div>
        <?php if ($connectionGuide !== null && $connectionLatest['completedAt'] !== null): ?>
            <p class="connection-time">Checked <time datetime="<?= e($connectionLatest['completedAt']) ?>"><?= e($connectionTime($connectionLatest['completedAt'])) ?></time></p>
        <?php endif; ?>
    </div>
    <div class="connection-next">
        <?php if ($connectionTarget === null): ?>
            <h3 class="connection-guide-title">Choose a primary domain</h3>
            <p>No single usable primary domain is available.</p>
        <?php elseif ($connectionGuide !== null): ?>
            <h3 class="connection-guide-title"><?= e($connectionGuide['title']) ?></h3>
            <p><?= e($connectionGuide['message']) ?></p>
            <div class="connection-actions">
                <?php if ($connectionGuide['action'] === 'file'): ?>
                    <?php $connectionDownload('btn-outline-primary'); ?>
                    <a class="connection-jump" href="#connection-file-instructions">Check file placement <span aria-hidden="true">↓</span></a>
                <?php elseif ($connectionGuide['action'] === 'address'): ?>
                    <a class="btn btn-outline-primary" href="#connection-file-instructions">Review file address</a>
                <?php elseif ($connectionGuide['action'] === 'hosting'): ?>
                    <a class="btn btn-outline-primary" href="<?= e($connectionBase) ?>">Review hosting setup</a>
                <?php elseif ($connectionGuide['action'] === 'dns'): ?>
                    <a class="btn btn-outline-primary" href="<?= e($connectionBase . '#domains') ?>">Review DNS setup</a>
                <?php elseif ($connectionGuide['action'] === 'https'): ?>
                    <a class="btn btn-outline-primary" href="<?= e($connectionBase . '#ssl') ?>">Review HTTPS setup</a>
                <?php endif; ?>
                <?php if (!$connectionWaiting) { $connectionRun(); } ?>
                <a class="connection-jump" href="#connection-latest">See saved results <span aria-hidden="true">↓</span></a>
            </div>
        <?php elseif ($connectionDownloadFirst): ?>
            <h3 class="connection-guide-title">Upload your verification file</h3>
            <p>Place it beside your website’s home page. Keep the file name and contents exactly as downloaded.</p>
            <div class="connection-actions">
                <?php $connectionDownload('btn-primary'); ?>
                <a class="connection-jump" href="#connection-file-instructions">Upload instructions <span aria-hidden="true">↓</span></a>
            </div>
        <?php elseif ($connectionCanPrepare && $connectionChallenge === null): ?>
            <h3 class="connection-guide-title">Check what visitors can reach</h3>
            <p>Upload a temporary file to test public DNS, HTTPS and the content served at this address. You’ll need access to your site’s files.</p>
        <?php elseif ($connectionNeedsReplacement): ?>
            <h3 class="connection-guide-title">Replace the verification file</h3>
        <?php elseif (!$connectionCanPrepare): ?>
            <h3 class="connection-guide-title">Checks are paused</h3>
        <?php endif; ?>

        <?php if ($connectionWaiting): ?>
            <div class="connection-wait">
                <?php if ($connectionGuide !== null) { $connectionRun(); } ?>
                <div>
                    <p role="status"><?= e($connectionBlocked[$connectionReason]) ?></p>
                    <?php if (is_string($connectionWorkspace['nextCheckAt'])): ?>
                        <?php if ($connectionCurrentChallenge && $connectionWorkspace['nextCheckAt'] >= $connectionChallenge['expiresAt']): ?>
                            <p class="connection-time">The current verification file expires at <time datetime="<?= e($connectionChallenge['expiresAt']) ?>"><?= e($connectionTime($connectionChallenge['expiresAt'])) ?></time>, before or when the wait ends. Prepare and upload a new file before running another check.</p>
                            <p class="connection-time">The wait ends no earlier than <time datetime="<?= e($connectionWorkspace['nextCheckAt']) ?>"><?= e($connectionTime($connectionWorkspace['nextCheckAt'])) ?></time>.</p>
                        <?php else: ?>
                            <p class="connection-time">Earliest retry <time datetime="<?= e($connectionWorkspace['nextCheckAt']) ?>"><?= e($connectionTime($connectionWorkspace['nextCheckAt'])) ?></time>.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <a href="<?= e($connectionPath) ?>">Refresh availability</a>
            </div>
        <?php elseif ($connectionReason !== null && !in_array($connectionReason, ['challenge_required', 'check_in_progress'], true)): ?>
            <p role="status"><?= e($connectionBlocked[$connectionReason] ?? 'A fresh connection state is needed before continuing.') ?></p>
        <?php endif; ?>
        <?php if ($connectionTarget === null): ?>
            <a class="btn btn-outline-primary" href="<?= e($connectionBase . '#primary-domain') ?>">Review this website’s domain setup</a>
        <?php elseif ($connectionNeedsReplacement): ?>
            <a class="btn btn-outline-primary connection-recovery-link" href="#connection-replace">Replace file</a>
        <?php elseif ($connectionChallenge === null): ?>
            <div class="connection-actions">
                <form method="post" action="<?= e($connectionPath) ?>">
                    <?php $connectionReceipt(); ?>
                    <input type="hidden" name="action" value="prepare">
                    <button class="btn btn-primary" type="submit"<?= $connectionCanPrepare ? '' : ' disabled' ?>>Prepare verification file</button>
                </form>
                <a href="<?= e($connectionBase . '#primary-domain') ?>">Review saved domain</a>
            </div>
        <?php endif; ?>
        <?php if ($connectionActive !== null): ?>
            <h3 class="connection-guide-title"><?= $connectionActive['state'] === 'uncertain' ? 'Check outcome not confirmed' : 'Checking this connection' ?></h3>
            <p>Check #<?= (int) $connectionActive['id'] ?> · Started <?= e($connectionTime($connectionActive['requestedAt'])) ?>.</p>
            <p><?= $connectionActive['state'] === 'uncertain' ? 'This attempt has no confirmed outcome. It is not automatically retried. Refresh to review the current state before starting a new explicit check when allowed.' : 'The check has started, but no completed result is available. Refresh to inspect its saved outcome.' ?></p>
            <a class="btn btn-outline-primary" href="<?= e($connectionPath) ?>">Refresh results</a>
        <?php endif; ?>
    </div>
</section>
