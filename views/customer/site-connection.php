<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/site-connection' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$addressChange, $addressCoverage, $authUser, $canEdit, $change] = $scope('addressChange', 'addressCoverage', 'authUser', 'canEdit', 'change');
    [$comparison, $comparisonSelected, $connectionActive, $connectionAttemptStates, $connectionBase] = $scope('comparison', 'comparisonSelected', 'connectionActive', 'connectionAttemptStates', 'connectionBase');
    [$connectionBlocked, $connectionCanCheck, $connectionCanPrepare, $connectionChallenge, $connectionCurrentChallenge] = $scope('connectionBlocked', 'connectionCanCheck', 'connectionCanPrepare', 'connectionChallenge', 'connectionCurrentChallenge');
    [$connectionHistoryOpen, $connectionLatest, $connectionNotice, $connectionPath, $connectionPaused] = $scope('connectionHistoryOpen', 'connectionLatest', 'connectionNotice', 'connectionPath', 'connectionPaused');
    [$connectionReasons, $connectionReceipt, $connectionService, $connectionShowObservation, $connectionStates] = $scope('connectionReasons', 'connectionReceipt', 'connectionService', 'connectionShowObservation', 'connectionStates');
    [$connectionTarget, $connectionTime, $connectionWorkspace, $currentHistory, $detail] = $scope('connectionTarget', 'connectionTime', 'connectionWorkspace', 'currentHistory', 'detail');
    [$expiryChange, $historyEntry, $historyFilterSuffix, $httpStatus, $kind] = $scope('expiryChange', 'historyEntry', 'historyFilterSuffix', 'httpStatus', 'kind');
    [$connectionHistoryBefore] = $scope('connectionHistoryBefore');
    [$label, $message, $observation, $part, $partDescription] = $scope('label', 'message', 'observation', 'part', 'partDescription');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $step, $title] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'step', 'title');
    [$unfinished, $value, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('unfinished', 'value', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$connectionService = $connectionWorkspace['service'];
$connectionBase = '/services/' . (int) $connectionService['id'];
$connectionPath = $connectionBase . '/connection';
$connectionTarget = $connectionWorkspace['target'];
$connectionChallenge = $connectionWorkspace['challenge'];
$connectionActive = $connectionWorkspace['activeCheck'];
$connectionLatest = $connectionWorkspace['latest'];
$connectionTime = static fn (string $value): string => str_replace(['T', 'Z'], [' ', ' UTC'], $value);
$connectionReceipt = static function () use ($connectionWorkspace): void { ?>
    <?= csrf_input() ?>
    <input type="hidden" name="expected_revision" value="<?= (int) $connectionWorkspace['revision'] ?>">
    <input type="hidden" name="target_binding" value="<?= e($connectionWorkspace['targetBinding']) ?>">
    <input type="hidden" name="request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
<?php };
$connectionReasons = [
    'public_addresses' => 'Public DNS addresses were found. One address was selected for this check.',
    'no_addresses' => 'No public website address was found for this hostname.',
    'unsafe_address' => 'The hostname includes an address this checker cannot safely contact.',
    'too_many_addresses' => 'This hostname returned more addresses than this bounded check supports.',
    'dns_unavailable' => 'DNS could not be checked. No current DNS result is available.',
    'dns_timeout' => 'DNS did not answer within the check’s time limit.',
    'dns_error' => 'DNS could not be read. This does not mean the website is offline.',
    'verified' => 'An HTTPS connection verified this hostname and its certificate trust.',
    'tls_verification_failed' => 'The HTTPS certificate or hostname could not be verified.',
    'peer_mismatch' => 'The HTTPS connection did not match the address selected for this check.',
    'https_unavailable' => 'An HTTPS observation is unavailable.',
    'https_timeout' => 'The HTTPS request exceeded the check’s time limit.',
    'https_failed' => 'The HTTPS request could not be completed.',
    'matched' => 'The website returned the exact current verification file over HTTPS.',
    'http_status' => 'The website did not return a successful response for the verification file.',
    'challenge_mismatch' => 'The response did not match the current verification file. Check the filename and replace its contents using the latest download.',
    'response_limit' => 'The verification response exceeded this check’s size limit.',
    'dns_not_passed' => 'This step was not checked because public DNS was not confirmed.',
    'tls_not_verified' => 'The verification file was not checked because HTTPS was not verified.',
    'observer_unavailable' => 'The observation could not be completed. No passing result is inferred.',
];
$connectionStates = ['passed' => 'Passed', 'failed' => 'Needs attention', 'unavailable' => 'Unavailable', 'not_checked' => 'Not checked'];
$connectionBlocked = [
    'missing_domain' => 'Connect a primary domain before preparing a verification file.',
    'ambiguous_domain' => 'More than one primary domain is recorded. Review the domain setup before continuing.',
    'invalid_domain' => 'The saved primary domain cannot be used for this check. Review its setup.',
    'service_inactive' => 'This hosting service is inactive. You can still read saved checks and download their summaries.',
    'service_held' => 'This hosting service is on hold. You can still read saved checks and download their summaries.',
    'challenge_required' => 'Prepare a verification file to check the content served by this website.',
    'challenge_expired' => 'This file has expired. Create a new file, upload it, then check again.',
    'target_changed' => 'The site address changed. Create and upload a new file for this domain.',
    'check_in_progress' => 'A check is in progress. Refresh this page to inspect its result.',
    'cooldown' => 'Please wait before running another check.',
    'rate_limit' => 'This account has reached its hourly check limit. Refresh when the waiting period ends.',
];
$connectionCanPrepare = !$connectionPaused && $connectionWorkspace['canPrepare'];
$connectionCanCheck = !$connectionPaused && $connectionWorkspace['canCheck'];
$connectionCurrentChallenge = $connectionChallenge !== null && $connectionChallenge['state'] === 'active';
// All actions are limited to the current workspace. An older result never
// supersedes a changed domain, expired file, or check still in progress.
$connectionReason = $connectionWorkspace['blockedReason'];
$connectionWaiting = in_array($connectionReason, ['cooldown', 'rate_limit'], true);
$connectionNeedsReplacement = $connectionCanPrepare && $connectionChallenge !== null
    && in_array($connectionReason, ['challenge_expired', 'target_changed'], true);
$connectionReady = $connectionTarget !== null && $connectionCanPrepare && $connectionCurrentChallenge && $connectionActive === null;
$connectionGuide = $connectionReady && $connectionLatest !== null
    ? \App\View\SiteConnectionGuidance::forObservation($connectionLatest, ($connectionWorkspace['openAddress'] ?? null) !== null)
    : null;
$connectionDownloadFirst = $connectionReady && $connectionLatest === null;
$connectionDownloadInHeader = $connectionDownloadFirst || ($connectionGuide['action'] ?? null) === 'file';
$connectionDownload = static function (string $style) use ($connectionChallenge, $connectionPath): void { ?>
    <a class="btn <?= e($style) ?>" href="<?= e($connectionPath . '/challenge/' . $connectionChallenge['id']) ?>" download>Download verification file</a>
<?php };
$connectionRun = static function () use ($connectionChallenge, $connectionPath, $connectionCanCheck, $connectionReceipt): void { ?>
    <form method="post" action="<?= e($connectionPath) ?>">
        <?php $connectionReceipt(); ?>
        <input type="hidden" name="action" value="check">
        <input type="hidden" name="challenge_id" value="<?= e($connectionChallenge['id']) ?>">
        <button class="btn btn-primary" type="submit"<?= $connectionCanCheck ? '' : ' disabled' ?>>Run check</button>
    </form>
<?php };

$connectionAttemptStates = ['passed' => 'Observation recorded', 'failed' => 'Observation needs attention', 'unavailable' => 'Observation unavailable', 'checking' => 'Checking', 'uncertain' => 'Outcome not confirmed', 'superseded' => 'Superseded'];
$connectionShowObservation = static function (array $observation, bool $detail = true) use ($connectionReasons, $connectionStates, $connectionBase, $connectionTime, $connectionTarget): void { ?>
    <?php $unfinished = in_array($observation['state'], ['checking', 'uncertain', 'superseded'], true); ?>
    <?php if ($unfinished): ?><p class="connection-notice"><?= e(match ($observation['state']) { 'checking' => 'This check started, but no completed observation is recorded.', 'uncertain' => 'This attempt has no confirmed outcome. It is not automatically retried.', default => 'This attempt was superseded. It does not establish a completed observation.' }) ?></p><?php endif; ?>
    <p class="connection-observation-context">For <strong><?= e($observation['hostname']) ?></strong> · Requested <?= e($connectionTime($observation['requestedAt'])) ?><?php if ($observation['completedAt'] !== null): ?> · Finished <?= e($connectionTime($observation['completedAt'])) ?><?php endif; ?></p>
    <?php if (!$observation['matchesCurrentTarget']): ?><p class="connection-notice">This check belongs to an earlier target or verification file. It is not a current result.</p><?php endif; ?>
    <?php if ($observation['isStale']): ?><p class="connection-notice">This observation is over 15 minutes old. Its original result is retained; run a fresh check when available.</p><?php endif; ?>
    <div class="connection-results"<?= $observation['isStale'] || !$observation['matchesCurrentTarget'] ? ' data-historical' : '' ?>>
        <?php foreach (['dns' => 'Public DNS', 'tls' => 'HTTPS connection', 'content' => 'Verification file'] as $kind => $title):
            $part = $observation[$kind];
            $partDescription = $unfinished ? 'No confirmed observation is recorded for this step.' : ($connectionReasons[$part['reason']] ?? 'No usable observation is available for this step.');
            if (!$unfinished && !$observation['matchesCurrentTarget'] && $kind === 'content') {
                $partDescription = match ($part['reason']) {
                    'matched' => 'The response matched the verification file used at the time of this HTTPS check.',
                    'challenge_mismatch' => 'The response did not match the verification file used at the time of this HTTPS check.',
                    default => $partDescription,
                };
            }
            $httpStatus = $observation['httpStatus'];
            if (!$unfinished && $kind === 'content' && $part['reason'] === 'http_status' && is_int($httpStatus)) {
                if (!$observation['matchesCurrentTarget']) {
                    $partDescription = match (true) {
                        $httpStatus >= 300 && $httpStatus < 400 => 'The website redirected the verification file request at the time of this check. Redirects were not followed.',
                        in_array($httpStatus, [404, 410], true) => 'The verification file used for this check was not found at the time of this check.',
                        in_array($httpStatus, [401, 403], true) => 'The website denied public access to the verification file at the time of this check.',
                        $httpStatus >= 500 => 'The website returned a server error for the verification file at the time of this check.',
                        default => $partDescription,
                    };
                } else {
                    $partDescription = match (true) {
                        $httpStatus >= 300 && $httpStatus < 400 => 'The website redirected the verification file request. Redirects are not followed. Serve the file directly at the exact saved primary-domain address, or review which domain should be primary.',
                        in_array($httpStatus, [404, 410], true) => 'The verification file was not found. Upload the current file at the website’s top level with its exact downloaded name.',
                        in_array($httpStatus, [401, 403], true) => 'The website denied public access to the verification file. Make this file publicly readable without exposing private website content.',
                        $httpStatus >= 500 => 'The website returned a server error for the verification file. Review the website’s hosting setup before checking again.',
                        default => $partDescription,
                    };
                }
            }
        ?>
            <section class="connection-result" aria-label="<?= e($title) ?>">
                <h3><?= e($title) ?></h3>
                <p class="connection-state connection-state-<?= e($part['state']) ?>"><?= e($unfinished ? 'No confirmed result' : ($connectionStates[$part['state']] ?? 'Unavailable')) ?></p>
                <p><?= e($partDescription) ?></p>
                <?php if ($kind === 'tls' && !$unfinished && $part['state'] === 'passed' && is_string($observation['tlsExpiresAt'] ?? null)): ?>
                    <?php if (!empty($observation['observedCertificateExpired'])): ?>
                        <p class="connection-notice">The certificate seen at this check expired on <time datetime="<?= e($observation['tlsExpiresAt']) ?>"><?= e($connectionTime($observation['tlsExpiresAt'])) ?></time>. A new check can show which certificate the site serves now.</p>
                    <?php else: ?>
                        <p>Certificate presented at this check expires <time datetime="<?= e($observation['tlsExpiresAt']) ?>"><?= e($connectionTime($observation['tlsExpiresAt'])) ?></time>. This is a saved observation, not the certificate currently served.</p>
                    <?php endif; ?>
                <?php endif; ?>
                <p class="connection-time"><?= $part['observedAt'] !== null ? 'Observed ' . e($connectionTime($part['observedAt'])) : 'No observation time recorded' ?></p>
                <?php if ($detail): ?><a href="<?= e($kind === 'dns' ? $connectionBase . '#domains' : ($kind === 'tls' ? $connectionBase . '#ssl' : ($connectionTarget !== null ? '#connection-file-instructions' : $connectionBase . '#primary-domain'))) ?>"><?= e($kind === 'dns' ? 'Review this domain’s setup' : ($kind === 'tls' ? 'Review this website’s HTTPS details' : 'Review verification file instructions')) ?></a><?php endif; ?>
                <?php if ($detail && !$unfinished && $observation['matchesCurrentTarget'] && $kind === 'content' && $part['reason'] === 'http_status' && is_int($httpStatus) && $httpStatus >= 300 && $httpStatus < 400): ?><a href="<?= e($connectionBase . '#domains') ?>">Review the primary domain</a><?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php };

$currentHistory = !empty($connectionWorkspace['currentHistory']);
$historyContext = (($connectionHistoryBefore ?? null) !== null ? ['before'=>$connectionHistoryBefore] : [])
    + ['history'=>1] + ($currentHistory ? ['history_scope'=>'current'] : []);
?>
<link rel="stylesheet" href="/assets/site-connection.css">
<div class="site-workspace site-connection">
    <header class="site-module-header">
        <div><p class="site-module-eyebrow"><?= e($connectionWorkspace['website']['name'] ?? $connectionService['name']) ?></p><h1>Website connection</h1></div>
        <a class="btn btn-outline-primary d-inline-flex align-items-center" href="<?= e($connectionBase . '#site-health') ?>">Back to launch checklist</a>
    </header>
    <?php (static function (array $connectionWorkspace): void {
        $service = $connectionWorkspace['service'] + ['service_type' => 'website_hosting'];
        $website = $connectionWorkspace['website']; $canEdit = false; $workspaceHasSiteRecord = $website !== null; $workspaceSection = 'health';
        require __DIR__ . '/partials/site-navigation.php';
    })($connectionWorkspace); ?>
    <?php if ($connectionNotice !== null): ?><div class="connection-notice" role="alert"><p><?= e($connectionNotice) ?></p><a href="<?= e($connectionPath) ?>">Refresh current connection state</a></div><?php endif; ?>
    <?php require __DIR__ . '/partials/site-connection-target.php'; ?>
    <?php if ($connectionLatest !== null): ?>
        <section class="connection-panel" id="connection-latest" tabindex="-1" aria-labelledby="connection-latest-heading">
            <h2 id="connection-latest-heading">Latest recorded check</h2>
            <?php if (($connectionWorkspace['openAddress'] ?? null) !== null): ?>
                <div class="connection-visit">
                    <a class="btn btn-outline-primary" href="<?= e($connectionWorkspace['openAddress']) ?>" target="_blank" rel="noopener noreferrer">Open checked website (new tab)</a>
                    <p class="connection-muted">This visits the site in your browser. It does not run another check or prove overall launch readiness.</p>
                </div>
            <?php endif; ?>
            <?php $connectionShowObservation($connectionLatest); ?>
            <?php if (($addressCoverage = \App\Services\SiteConnectionSummary::addressCoverage($connectionLatest)) !== null): ?>
                <p><?= e($addressCoverage) ?></p>
            <?php endif; ?>
            <?php $comparison = $connectionWorkspace['comparison'] ?? null; ?>
            <?php if ($comparison !== null): ?>
                <?php $comparisonSelected = !empty($connectionWorkspace['comparisonSelected']); ?>
                <section class="connection-notice" id="connection-comparison" tabindex="-1" aria-labelledby="connection-comparison-heading">
                    <h3 id="connection-comparison-heading"><?= $comparisonSelected ? 'Compare these saved checks' : 'What changed since the previous check?' ?></h3>
                    <p><?php if ($comparisonSelected): ?>Saved check #<?= (int) $connectionLatest['id'] ?> is compared with check #<?php else: ?>Compared with saved check #<?php endif; ?><?= (int) $comparison['previousId'] ?> at <?= e($connectionTime($comparison['previousAt'])) ?> for the same website and verification file. These are saved observations, not a live status.</p>
                    <?php if ($comparisonSelected): ?>
                        <p><a class="btn btn-outline-primary" href="<?= e($connectionPath . '?' . http_build_query($historyContext) . '#connection-history') ?>">Back to these saved checks</a></p>
                        <p><a class="btn btn-outline-primary" href="<?= e($connectionPath . '?' . http_build_query($historyContext) . '#connection-comparison') ?>">Return to the previous-check comparison</a></p>
                    <?php endif; ?>
                    <?php $expiryChange = $comparison['certificateExpiryChange'] ?? null; $addressChange = $comparison['addressCountChange'] ?? null; ?>
                    <?php $verificationResponseChange = $comparison['verificationHttpStatusChange'] ?? null; ?>
                    <?php if ($comparison['changes'] === [] && $expiryChange === null && $addressChange === null && $verificationResponseChange === null): ?>
                        <p>No result changed.</p>
                    <?php else: ?>
                        <ul>
                            <?php foreach (['dns'=>'Public DNS', 'tls'=>'HTTPS connection', 'content'=>'Verification file'] as $step => $label): ?>
                                <?php if (isset($comparison['changes'][$step])): $change = $comparison['changes'][$step]; ?>
                                    <li><strong><?= e($label) ?>:</strong> <?= e($connectionStates[$change['from']]) ?> to <?= e($connectionStates[$change['to']]) ?></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if ($addressChange !== null): ?>
                                <li><strong>Public DNS address count:</strong> <?= (int) $addressChange['from'] ?> to <?= (int) $addressChange['to'] ?></li>
                            <?php endif; ?>
                            <?php if ($verificationResponseChange !== null): ?>
                                <li><strong>Verification file HTTP response:</strong> <?= (int) $verificationResponseChange['from'] ?> to <?= (int) $verificationResponseChange['to'] ?>. Both checks still need attention.</li>
                            <?php endif; ?>
                            <?php if ($expiryChange !== null): ?>
                                <li><strong>Observed HTTPS certificate expiry:</strong>
                                    <time datetime="<?= e($expiryChange['from']) ?>"><?= e($connectionTime($expiryChange['from'])) ?></time>
                                    to <time datetime="<?= e($expiryChange['to']) ?>"><?= e($connectionTime($expiryChange['to'])) ?></time>.
                                    The dates alone do not confirm renewal or what is served now.</li>
                            <?php endif; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($connectionLatest['completedAt'] !== null): ?>
                <p class="connection-muted">Need help? Share a summary of the saved results with someone you trust. It does not include your verification file.</p>
                <div class="connection-actions">
                    <a class="btn btn-outline-primary" href="<?= e($connectionPath . '?summary_check=' . (int) $connectionLatest['id']) ?>">Download connection summary</a>
                    <a href="<?= e($connectionPath . '?' . http_build_query(['review_check'=>(int) $connectionLatest['id']]
                        + (!empty($connectionHistoryOpen) ? $historyContext : []))) ?>">Read saved report</a>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if ($connectionTarget !== null): ?>
    <section class="connection-panel" id="connection-file-instructions" tabindex="-1" aria-labelledby="connection-file-heading">
        <div class="connection-file-header">
            <h2 id="connection-file-heading"><?= $connectionCurrentChallenge ? 'Check this website' : 'Verification file instructions' ?></h2>
            <?php if ($connectionCurrentChallenge && $connectionCanPrepare && !$connectionDownloadInHeader) { $connectionDownload('btn-outline-primary'); } ?>
        </div>
        <?php if ($connectionChallenge === null): ?>
            <ol class="connection-overview" role="list">
                <li><h3>Prepare the file</h3><p>Download the unique text file that identifies your site for this check.</p></li>
                <li><h3>Upload to your site</h3><p>Use your hosting tools to put the file beside your home page. Builder is not required.</p></li>
                <li><h3>Run a check</h3><p>Return here to see whether the file is publicly reachable over HTTPS at the time of the check.</p></li>
            </ol>
        <?php else: ?>
            <p class="connection-time">Prepared <?= e($connectionTime($connectionChallenge['createdAt'])) ?> · Expires <?= e($connectionTime($connectionChallenge['expiresAt'])) ?>.</p>
            <?php if ($connectionCurrentChallenge): ?>
                <?php if ($connectionCanPrepare): ?>
                    <p>Use your hosting tools to upload the downloaded file beside your home page. Keep its exact name and contents. Builder is not required.</p>
                <?php else: ?>
                    <p>Refresh this workspace when checks resume to see whether the file is still available to download.</p>
                <?php endif; ?>
                <dl class="connection-file-values">
                    <div>
                        <dt>Filename</dt>
                        <dd>
                            <code id="connection-file-name" tabindex="0"><?= e($connectionChallenge['filename']) ?></code>
                            <button type="button" class="btn btn-outline-primary" data-connection-copy="connection-file-name" hidden>Copy filename</button>
                            <span class="connection-copy-feedback" role="status"></span>
                        </dd>
                    </div>
                    <div>
                        <dt>Expected address</dt>
                        <dd>
                            <code id="connection-file-address" tabindex="0"><?= e($connectionChallenge['expectedUrl']) ?></code>
                            <button type="button" class="btn btn-outline-primary" data-connection-copy="connection-file-address" hidden>Copy address</button>
                            <span class="connection-copy-feedback" role="status"></span>
                        </dd>
                    </div>
                </dl>
                <div class="connection-run">
                    <div>
                        <h3>After uploading</h3>
                        <p>Run a read-only check. It can take about 10 seconds. It does not change DNS, certificates, mail, publication or backups.</p>
                    </div>
                    <?php if ($connectionGuide === null): ?>
                        <?php $connectionRun(); ?>
                    <?php else: ?>
                        <a href="#connection-target" class="btn btn-outline-primary">Back to check controls</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <details class="connection-disclosure" id="connection-replace"<?= $connectionCurrentChallenge ? '' : ' open' ?>>
                <summary>Replace file</summary>
                <p>A new file replaces the old one for future checks. It does not remove the old file from your site.</p>
                <form method="post" action="<?= e($connectionPath) ?>">
                    <?php $connectionReceipt(); ?><input type="hidden" name="action" value="reset">
                    <label class="connection-confirm"><input type="checkbox" name="confirm_reset" value="1" required><span>I will upload the new file before checking again.</span></label>
                    <button class="btn btn-outline-primary" type="submit"<?= $connectionCanPrepare ? '' : ' disabled' ?>>Create new file</button>
                </form>
            </details>
        <?php endif; ?>
        <p class="connection-address connection-muted"><strong>Exact HTTPS address</strong> <code><?= e($connectionTarget['httpsUrl']) ?></code></p>
        <p class="connection-muted">Opening this page does not contact the site. SiteCritter does not upload or change files on your website.</p>
    </section>
    <?php endif; ?>
    <section id="connection-history" tabindex="-1" aria-labelledby="connection-history-heading">
    <details class="connection-panel connection-disclosure"<?= !empty($connectionHistoryOpen) ? ' open' : '' ?>><summary id="connection-history-heading">Previous checks<?= $connectionWorkspace['history'] !== [] ? ' (' . count($connectionWorkspace['history']) . ' shown)' : '' ?></summary>
        <nav class="connection-secondary-links" aria-label="Connection history scope">
            <a href="<?= e($connectionPath . '?history=1#connection-history') ?>"<?= !$currentHistory ? ' aria-current="page"' : '' ?>>All saved checks</a>
            <a href="<?= e($connectionPath . '?history=1&history_scope=current#connection-history') ?>"<?= $currentHistory ? ' aria-current="page"' : '' ?>>Current verification file</a>
        </nav>
        <?php if ($connectionWorkspace['history'] === []): ?>
            <?php if ($currentHistory && $connectionChallenge === null): ?>
                <p>No verification file is recorded for this website. Use All saved checks to look for earlier observations.</p>
            <?php elseif ($currentHistory && ($connectionChallenge['state'] ?? null) === 'target_changed'): ?>
                <p>There is no verification file for the current website address. Use All saved checks to look for saved observations from earlier addresses.</p>
            <?php elseif (isset($historyContext['before'])): ?>
                <p>No older checks are on this page. Use Newest checks to return to the start of this list.</p>
            <?php else: ?>
                <p><?= $currentHistory ? 'No checks are on this page for the current verification file and website address. Older files and website addresses are listed under All saved checks.' : 'No check history is recorded.' ?></p>
            <?php endif; ?>
        <?php endif; ?>
        <?php foreach ($connectionWorkspace['history'] as $historyEntry): ?>
            <details class="connection-history-entry">
                <summary>Check #<?= (int) $historyEntry['id'] ?> · <?= e($connectionAttemptStates[$historyEntry['state']] ?? 'Outcome unavailable') ?> · <?= e($historyEntry['hostname']) ?> · <?= e($connectionTime($historyEntry['requestedAt'])) ?></summary>
                <?php $connectionShowObservation($historyEntry); ?>
                <?php if ($connectionWorkspace['canPrepare'] && $connectionActive === null && $connectionLatest !== null
                    && $connectionLatest['completedAt'] !== null
                    && $historyEntry['matchesCurrentTarget'] && $historyEntry['completedAt'] !== null
                    && (int) $historyEntry['id'] < (int) $connectionLatest['id']
                    && in_array($historyEntry['state'], ['passed', 'failed', 'unavailable'], true)): ?>
                    <p><a class="btn btn-outline-primary" href="<?= e($connectionPath . '?' . http_build_query(['compare_check'=>(int) $historyEntry['id']] + $historyContext) . '#connection-comparison') ?>"
                        aria-label="Compare saved check #<?= (int) $historyEntry['id'] ?> with the latest result">Compare with latest result</a></p>
                <?php endif; ?>
                <?php if ($historyEntry['completedAt'] !== null && in_array($historyEntry['state'], ['passed', 'failed', 'unavailable'], true)): ?>
                    <div class="connection-actions">
                        <a class="btn btn-outline-primary" href="<?= e($connectionPath . '?summary_check=' . (int) $historyEntry['id']) ?>">Download summary for check #<?= (int) $historyEntry['id'] ?></a>
                        <a href="<?= e($connectionPath . '?' . http_build_query(['review_check'=>(int) $historyEntry['id']] + $historyContext)) ?>">Read saved check #<?= (int) $historyEntry['id'] ?></a>
                    </div>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
        <?php $historyFilterSuffix = $currentHistory ? '&history_scope=current' : ''; ?>
        <nav aria-label="Connection check history pages"><a href="<?= e($connectionPath . '?history=1' . $historyFilterSuffix . '#connection-history') ?>">Newest checks</a><?php if ($connectionWorkspace['nextBefore'] !== null): ?><a href="<?= e($connectionPath . '?before=' . (int) $connectionWorkspace['nextBefore'] . '&history=1' . $historyFilterSuffix . '#connection-history') ?>">Older checks</a><?php endif; ?></nav>
    </details>
    </section>
    <details class="connection-panel connection-disclosure">
        <summary>What this check can tell you</summary>
        <p>SiteCritter looks up the domain in public DNS, checks its HTTPS certificate and compares the uploaded file with the original. A match confirms one public address at the time of the check.</p>
        <p>This check cannot confirm that every address, page or feature works, that hosted sites are isolated from one another, or that backups can be restored. It leaves your saved DNS and certificate records unchanged.</p>
        <div class="connection-secondary-links">
            <a href="<?= e($connectionBase . '#domains') ?>">Saved domain and DNS information</a>
            <a href="<?= e($connectionBase . '#ssl') ?>">Saved HTTPS information</a>
            <a href="<?= e($connectionBase . '#backups') ?>">Backup coverage and recovery activity</a>
        </div>
    </details>
    <p><a href="<?= e($connectionBase) ?>">Back to website overview</a></p>
</div>
<?php if ($connectionCurrentChallenge && $connectionCanPrepare): ?>
<script>
(() => {
    const panel = document.getElementById('connection-file-instructions');
    if (!panel) return;

    panel.querySelectorAll('[data-connection-copy]').forEach(button => {
        const code = document.getElementById(button.dataset.connectionCopy);
        const status = button.parentElement.querySelector('.connection-copy-feedback');
        if (!status || !code || !panel.contains(code)) return;

        button.hidden = false;
        button.addEventListener('click', async () => {
            panel.querySelectorAll('.connection-copy-feedback').forEach(feedback => { feedback.textContent = ''; });
            const label = code.id === 'connection-file-name' ? 'Filename' : 'Address';
            try {
                await navigator.clipboard.writeText(code.textContent);
                status.textContent = label + ' copied.';
            } catch {
                // A denied clipboard still leaves the exact public text available.
                const selection = window.getSelection();
                if (selection) {
                    code.focus();
                    const range = document.createRange();
                    range.selectNodeContents(code);
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                status.textContent = 'Copy was unavailable. Use your device’s Copy command on the ' + label.toLowerCase() + '.';
            }
        });
    });
})();
</script>
<?php endif; ?>
