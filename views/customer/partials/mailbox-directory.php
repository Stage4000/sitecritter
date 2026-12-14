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
    $storageUrl = static fn (array $params): string => $storagePath
        . ($params === [] ? '' : '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)) . '#saved-mailboxes';
    ?>
    <section class="border rounded p-3 mb-3" aria-labelledby="mailbox-storage-review-heading">
        <h3 class="h6" id="mailbox-storage-review-heading">Mailbox storage to review</h3>
        <p class="small mb-1"><?= (int) $emailDirectory['storageWarnings'] ?> <?= (int) $emailDirectory['storageWarnings'] === 1 ? 'mailbox has' : 'mailboxes have' ?> a recent saved storage warning. Unmeasured and older readings are not counted. This is not a live delivery check.</p>
        <?php if (empty($emailDirectory['storageReview'])): ?>
            <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
               href="<?= e($storageUrl($storageOpen)) ?>"><?= $hasMailboxFilters ? 'Show storage warnings in these results' : 'Show mailboxes with storage warnings' ?></a>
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
