<?php foreach (['mailbox_search' => $emailDirectory['mailboxQuery'], 'forwarder_search' => $emailDirectory['forwarderQuery'], 'mailbox_state' => $emailDirectory['mailboxState'] ?? '', 'mailbox_domain' => $emailDirectory['mailboxDomain'] ?? ''] as $returnKey => $returnValue): ?>
    <?php if ($returnValue !== ''): ?><input type="hidden" name="<?= e($returnKey) ?>" value="<?= e($returnValue) ?>"><?php endif; ?>
<?php endforeach; ?>
