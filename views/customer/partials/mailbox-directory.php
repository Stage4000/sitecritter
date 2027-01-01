<style>
#business-email:has(.site-mailbox, .site-mailbox-storage-review) { container: mailbox-panel / inline-size; }
/* Three nested gutters need space for full words at enlarged text. */
@container mailbox-panel (max-width: 13rem) {
    #business-email > .card-body { padding-inline: 8px; }
    .site-mailbox.p-3, .site-mailbox-storage-review.p-3 { padding-inline: 8px !important; }
    .site-mailbox .alert[aria-label="Recorded mailbox capacity"], .site-mailbox-storage-review .btn { padding-inline: 8px; }
}
</style>
<p class="small text-muted mb-3">
    <strong><?= count($service['mailboxes']) ?> of <?= (int) $service['email_accounts'] ?> mailbox slots used</strong>.
    Existing mailboxes count toward this limit even when suspended.
</p>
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
