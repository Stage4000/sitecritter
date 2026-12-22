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
$mailboxState = $emailDirectory['mailboxState'] ?? '';
$mailboxDomain = $emailDirectory['mailboxDomain'] ?? '';
$mailboxDomains = $emailDirectory['mailboxDomains'] ?? [];
$storageReview = !empty($emailDirectory['storageReview']);
$directoryFiltered = $directoryQuery !== '' || ($isMailboxDirectory && ($mailboxState !== '' || $mailboxDomain !== '' || $storageReview || !empty($emailDirectory['exactMailbox'])));
$otherDirectoryParam = $isMailboxDirectory ? 'forwarder_search' : 'mailbox_search';
// Keep only the exact mailbox already resolved within this email service.
$selectedMailboxReference = !$isMailboxDirectory && !empty($emailDirectory['exactMailbox']) && count($emailDirectory['mailboxes']) === 1
    ? \App\Services\CustomerSupportGrants::id($emailDirectory['mailboxes'][0]['id'] ?? null) : null;
?>
<?php if ($directoryTotal > 1 || $directoryFiltered): ?>
    <form method="get" action="<?= e($directoryPath . $directoryAnchor) ?>" role="search" aria-label="<?= e($directoryLabel) ?>" class="mb-3">
        <?php if ($otherDirectoryQuery !== ''): ?>
            <input type="hidden" name="<?= e($otherDirectoryParam) ?>" value="<?= e($otherDirectoryQuery) ?>">
        <?php endif; ?>
        <?php if ($storageReview): ?>
            <input type="hidden" name="mailbox_storage" value="review">
        <?php endif; ?>
        <?php if (!$isMailboxDirectory && $mailboxState !== ''): ?>
            <input type="hidden" name="mailbox_state" value="<?= e($mailboxState) ?>">
        <?php endif; ?>
        <?php if (!$isMailboxDirectory && $mailboxDomain !== ''): ?>
            <input type="hidden" name="mailbox_domain" value="<?= e($mailboxDomain) ?>">
        <?php endif; ?>
        <?php if (!$isMailboxDirectory && $emailDirectory['mailboxPage'] > 1): ?>
            <input type="hidden" name="mailbox_page" value="<?= $emailDirectory['mailboxPage'] ?>">
        <?php endif; ?>
        <?php if ($selectedMailboxReference !== null): ?>
            <input type="hidden" name="mailbox_reference" value="<?= $selectedMailboxReference ?>">
            <?php foreach (($emailDirectory['mailboxListQuery'] ?? []) as $key => $value): ?>
                <input type="hidden" name="<?= e($key) ?>" value="<?= e((string)$value) ?>">
            <?php endforeach; ?>
        <?php endif; ?>
        <label class="form-label" for="<?= e($directoryParam) ?>"><?= e($directoryLabel) ?></label>
        <div class="d-flex flex-wrap gap-2">
            <input class="form-control" style="flex:1 1 12rem; min-width:0; min-height:44px" id="<?= e($directoryParam) ?>" type="search"
                   name="<?= e($directoryParam) ?>" value="<?= e($directoryQuery) ?>" maxlength="120"
                   placeholder="<?= $isMailboxDirectory ? 'Email address or display name' : 'Source email address' ?>">
            <?php if ($isMailboxDirectory): ?>
                <select class="form-select" style="flex:1 1 11rem; min-width:0; min-height:44px" name="mailbox_state" aria-label="Mailbox status">
                    <option value="">All mailbox statuses</option>
                    <?php foreach (\App\Services\EmailDirectorySearch::MAILBOX_STATES as $state => $label): ?>
                        <option value="<?= e($state) ?>" <?= $mailboxState === $state ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <?php if ($isMailboxDirectory && (count($mailboxDomains) > 1 || $mailboxDomain !== '')): ?>
                <select class="form-select" style="flex:1 1 11rem; min-width:0; min-height:44px" name="mailbox_domain" aria-label="Mailbox domain">
                    <option value="">All mailbox domains</option>
                    <?php if ($mailboxDomain !== '' && !in_array($mailboxDomain, $mailboxDomains, true)): ?>
                        <option value="<?= e($mailboxDomain) ?>" selected>No saved mailbox uses this domain</option>
                    <?php endif; ?>
                    <?php foreach ($mailboxDomains as $domain): ?>
                        <option value="<?= e($domain) ?>" <?= $mailboxDomain === $domain ? 'selected' : '' ?>><?= e($domain) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <button class="btn btn-outline-primary" style="min-height:44px" type="submit">Find</button>
            <?php if ($directoryFiltered): ?>
                <?php
                $retained = $otherDirectoryQuery === '' ? [] : [$otherDirectoryParam => $otherDirectoryQuery];
                if (!$isMailboxDirectory && $mailboxState !== '') $retained['mailbox_state'] = $mailboxState;
                if (!$isMailboxDirectory && $storageReview) $retained['mailbox_storage'] = 'review';
                if (!$isMailboxDirectory && $mailboxDomain !== '') $retained['mailbox_domain'] = $mailboxDomain;
                if (!$isMailboxDirectory && $emailDirectory['mailboxPage'] > 1) $retained['mailbox_page'] = $emailDirectory['mailboxPage'];
                if ($selectedMailboxReference !== null) {
                    $retained['mailbox_reference'] = $selectedMailboxReference;
                    $retained += $emailDirectory['mailboxListQuery'] ?? [];
                }
                $otherDirectoryFilter = $retained === [] ? '' : '?' . http_build_query($retained, '', '&', PHP_QUERY_RFC3986);
                ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                   href="<?= e($directoryPath . $otherDirectoryFilter . $directoryAnchor) ?>">Show all <?= e($directoryKey) ?></a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($directoryFiltered): ?>
        <p class="small text-muted" role="status">Showing <?= $isMailboxDirectory ? $emailDirectory['mailboxMatches'] : count($emailDirectory[$directoryKey]) ?> of <?= $directoryTotal ?> saved <?= e($directoryKey) ?>.</p>
    <?php endif; ?>
<?php endif; ?>
