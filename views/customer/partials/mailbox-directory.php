<p class="small text-muted mb-3">
    <strong><?= count($service['mailboxes']) ?> of <?= (int) $service['email_accounts'] ?> mailbox slots used</strong>.
    Existing mailboxes count toward this limit even when suspended.
</p>
<?php $visibleMailboxes = $emailDirectory['mailboxes'] ?? $service['mailboxes']; ?>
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
