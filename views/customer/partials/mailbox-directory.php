<style>
#business-email:has(.site-mailbox, .site-mailbox-storage-review) { container: mailbox-panel / inline-size; }
/* Three nested gutters need space for full words at enlarged text. */
@container mailbox-panel (max-width: 13rem) {
    #business-email > .card-body { padding-inline: 8px; }
    .site-mailbox.p-3, .site-mailbox-storage-review.p-3 { padding-inline: 8px !important; }
    .site-mailbox .alert[aria-label="Recorded mailbox capacity"], .site-mailbox-storage-review .btn { padding-inline: 8px; }
}
.site-inbox-allowance {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
    gap: .75rem 1.5rem;
    padding: clamp(.65rem, 3%, 1.1rem);
    background: var(--dash-canvas);
    border: 1px solid var(--dash-edge);
    border-radius: .85rem;
    overflow-wrap: anywhere;
}
.site-inbox-allowance strong { display: block; font-variant-numeric: tabular-nums; }
.site-inbox-allowance meter {
    display: block;
    width: 100%;
    height: .9rem;
    margin-block: .35rem;
}
</style>
<?php
// Use the complete saved inventory, independent of search results and pagination.
$inboxesUsed = count($service['mailboxes']);
$inboxLimit = (int) $service['email_accounts'];
?>
<?php if ($directSiteVisit): ?>
    <section class="site-inbox-allowance mb-3" aria-label="Inbox capacity">
        <div>
            <strong><?= $inboxesUsed ?> of <?= $inboxLimit ?> mailbox slots used</strong>
            <?php if ($inboxesUsed <= $inboxLimit): ?>
                <meter min="0" max="<?= $inboxLimit ?>" value="<?= $inboxesUsed ?>" aria-label="Mailbox slots used"></meter>
            <?php else: ?>
                <p class="mb-1">More mailboxes are saved than the current limit. Check your terms with support.</p>
            <?php endif; ?>
            <span class="small text-muted">Suspended mailboxes still use a slot.</span>
        </div>
        <?php if (is_array($service['mail_forwarders'] ?? null)): ?>
            <div>
                <strong><?= count($service['mail_forwarders']) === 1 ? '1 saved forwarder' : count($service['mail_forwarders']) . ' saved forwarders' ?></strong>
                <span class="small text-muted">A forwarder routes mail to another address without using a mailbox slot.</span>
            </div>
        <?php endif; ?>
    </section>
<?php else: ?>
    <p class="small text-muted mb-3">
        <strong><?= $inboxesUsed ?> of <?= $inboxLimit ?> mailbox slots used</strong>.
        Existing mailboxes count toward this limit even when suspended.
    </p>
<?php endif; ?>
<?php $visibleMailboxes = $emailDirectory['mailboxes'] ?? $service['mailboxes']; ?>
<?php if (($emailDirectory['storageWarnings'] ?? 0) > 0 || !empty($emailDirectory['storageReview'])): ?>
    <?php
    $storagePath = '/services/' . (int) $service['id'];
    $storageClear = array_filter(['mailbox_search'=>$emailDirectory['mailboxQuery'], 'mailbox_state'=>$emailDirectory['mailboxState'],
        'mailbox_domain'=>$emailDirectory['mailboxDomain'], 'forwarder_search'=>$emailDirectory['forwarderQuery']],
        static fn (string $value): bool => $value !== '');
    $storageAll = ['mailbox_storage'=>'review'] + array_intersect_key($storageClear, ['forwarder_search'=>true]);
    $storageOpen = ['mailbox_storage'=>'review'] + $storageClear;
    $hasMailboxFilters = $storageOpen !== $storageAll;
    $matchingWarnings = (int) ($emailDirectory['storageWarningsInResults'] ?? 0);
    $storageUrl = static fn (array $params): string => $storagePath
        . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)) . '#saved-mailboxes';
    ?>
    <section class="site-mailbox-storage-review border rounded p-3 mb-3" aria-labelledby="mailbox-storage-review-heading">
        <h3 class="h6" id="mailbox-storage-review-heading">Mailbox storage to review</h3>
        <p class="small mb-1"><?= (int) $emailDirectory['storageWarnings'] ?> <?= (int) $emailDirectory['storageWarnings'] === 1 ? 'mailbox has' : 'mailboxes have' ?> a recent saved storage warning. Unmeasured and older readings are not counted. This is not a live delivery check.</p>
        <?php if ($hasMailboxFilters): ?>
            <p class="small mb-2"><?= $matchingWarnings === 0 ? 'No storage warnings match your mailbox filters.'
                : $matchingWarnings . ($matchingWarnings === 1 ? ' warning matches' : ' warnings match') . ' your mailbox filters.' ?></p>
        <?php endif; ?>
        <?php if (empty($emailDirectory['storageReview'])): ?>
            <?php if (!$hasMailboxFilters || $matchingWarnings > 0): ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                   href="<?= e($storageUrl($storageOpen)) ?>"><?= $hasMailboxFilters ? 'Show storage warnings in these results' : 'Show mailboxes with storage warnings' ?></a>
            <?php endif; ?>
            <?php if ($hasMailboxFilters && $matchingWarnings < $emailDirectory['storageWarnings']): ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                   href="<?= e($storageUrl($storageAll)) ?>">Show all storage warnings</a>
            <?php endif; ?>
        <?php else: ?>
            <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e($storageUrl($storageClear)) ?>">Clear storage review filter</a>
            <?php if ($hasMailboxFilters): ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                   href="<?= e($storageUrl($storageAll)) ?>">Show all storage warnings</a>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if (isset($emailDirectory, $service['id'])): ?>
    <?php $emailDirectoryKind = 'mailbox'; require __DIR__ . '/email-directory-search.php'; ?>
<?php endif; ?>
<?php if (count($visibleMailboxes) > 1): ?>
    <details class="border rounded p-3 mb-3">
        <summary class="fw-semibold" style="min-height:44px; padding-block:.625rem; cursor:pointer">
            Jump to a mailbox
        </summary>
        <nav aria-label="Mailbox directory">
            <ul class="list-unstyled mb-0">
                <?php foreach ($visibleMailboxes as $directoryMailbox): ?>
                    <li><a class="btn btn-outline-secondary d-inline-block mw-100 text-break my-1" style="min-height:44px"
                           href="#mailbox-address-<?= (int) $directoryMailbox['id'] ?>"><?= e($directoryMailbox['email_address']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </details>
<?php endif; ?>
