<?php
$isMailboxDirectory = $emailDirectoryKind === 'mailbox';
$directoryQuery = $emailDirectory[$isMailboxDirectory ? 'mailboxQuery' : 'forwarderQuery'];
$otherDirectoryQuery = $emailDirectory[$isMailboxDirectory ? 'forwarderQuery' : 'mailboxQuery'];
$directoryKey = $isMailboxDirectory ? 'mailboxes' : 'forwarders';
$directoryTotal = count($service[$isMailboxDirectory ? 'mailboxes' : 'mail_forwarders']);
$directoryLabel = $isMailboxDirectory ? 'Find a mailbox' : 'Find a forwarder';
$directoryPath = '/services/' . (int) $service['id'];
$directoryAnchor = $isMailboxDirectory ? '#business-email' : '#forwarders';
$directoryParam = $isMailboxDirectory ? 'mailbox_search' : 'forwarder_search';
$otherDirectoryParam = $isMailboxDirectory ? 'forwarder_search' : 'mailbox_search';
?>
<?php if ($directoryTotal > 1 || $directoryQuery !== ''): ?>
    <form method="get" action="<?= e($directoryPath . $directoryAnchor) ?>" role="search" aria-label="<?= e($directoryLabel) ?>" class="mb-3">
        <?php if ($otherDirectoryQuery !== ''): ?>
            <input type="hidden" name="<?= e($otherDirectoryParam) ?>" value="<?= e($otherDirectoryQuery) ?>">
        <?php endif; ?>
        <label class="form-label" for="<?= e($directoryParam) ?>"><?= e($directoryLabel) ?></label>
        <div class="d-flex flex-wrap gap-2">
            <input class="form-control" style="flex:1 1 12rem; min-width:0; min-height:44px" id="<?= e($directoryParam) ?>" type="search"
                   name="<?= e($directoryParam) ?>" value="<?= e($directoryQuery) ?>" maxlength="120"
                   placeholder="<?= $isMailboxDirectory ? 'Email address or display name' : 'Source email address' ?>">
            <button class="btn btn-outline-primary" style="min-height:44px" type="submit">Find</button>
            <?php if ($directoryQuery !== ''): ?>
                <?php $otherDirectoryFilter = $otherDirectoryQuery === '' ? '' : '?' . http_build_query([$otherDirectoryParam => $otherDirectoryQuery]); ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                   href="<?= e($directoryPath . $otherDirectoryFilter . $directoryAnchor) ?>">Show all <?= e($directoryKey) ?></a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($directoryQuery !== ''): ?>
        <p class="small text-muted" role="status">Showing <?= count($emailDirectory[$directoryKey]) ?> of <?= $directoryTotal ?> saved <?= e($directoryKey) ?>.</p>
    <?php endif; ?>
<?php endif; ?>
