<?php foreach (['mailbox_search' => $emailDirectory['mailboxQuery'], 'forwarder_search' => $emailDirectory['forwarderQuery'], 'mailbox_state' => $emailDirectory['mailboxState'] ?? '', 'mailbox_domain' => $emailDirectory['mailboxDomain'] ?? '', 'mailbox_page' => $emailDirectory['mailboxPage'] > 1 ? (string)$emailDirectory['mailboxPage'] : ''] as $returnKey => $returnValue): ?>
    <?php if ($returnValue !== ''): ?><input type="hidden" name="<?= e($returnKey) ?>" value="<?= e($returnValue) ?>"><?php endif; ?>
<?php endforeach; ?>
