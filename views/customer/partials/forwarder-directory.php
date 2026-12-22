<?php if (!$service['mail_forwarders']): ?>
    <p class="text-muted mb-0">No forwarders configured.</p>
<?php else: ?>
    <?php
    $visibleForwarders = $emailDirectory['forwarders'] ?? $service['mail_forwarders'];
    $savedForwarderDestinations = \App\Services\ForwarderMailboxReview::destinations($service);
    $forwarderChangesBlocked = \App\Services\MailboxStatusPolicy::serviceBlocksActivation($service);
    $forwarderServiceId = \App\Services\CustomerSupportGrants::id($service['id'] ?? null);
    ?>
    <?php if (isset($emailDirectory, $service['id'])): ?>
        <?php $emailDirectoryKind = 'forwarder'; require __DIR__ . '/email-directory-search.php'; ?>
    <?php endif; ?>
    <?php if (!$visibleForwarders): ?>
        <p class="text-muted mb-0">No forwarders match this source address. Try another address or show all.</p>
    <?php endif; ?>
    <?php if (count($visibleForwarders) > 1): ?>
        <details class="border rounded p-3 mb-3">
            <summary class="fw-semibold" style="min-height:44px; padding-block:.625rem; cursor:pointer">
                Jump to a forwarder
            </summary>
            <nav aria-label="Forwarder directory">
                <ul class="list-unstyled mb-0">
                    <?php foreach ($visibleForwarders as $directoryForwarder): ?>
                        <li><a class="btn btn-outline-secondary d-inline-block mw-100 text-break my-1" style="min-height:44px"
                               href="#forwarder-address-<?= (int) $directoryForwarder['id'] ?>"><?= e($directoryForwarder['source_address']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>
        </details>
    <?php endif; ?>
    <div class="vstack gap-3">
        <?php foreach ($visibleForwarders as $forwarder): ?>
            <?php $forwarderState = $forwarder['status'] ?? null; ?>
            <div class="border rounded p-3 bg-white" id="forwarder-address-<?= (int) $forwarder['id'] ?>" tabindex="-1">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                    <strong class="text-break"><?= e($forwarder['source_address']) ?></strong>
                    <?php if ($forwarderState === 'active' || $forwarderState === 'paused'): ?>
                        <span class="badge <?= $forwarderState === 'paused' ? 'text-bg-secondary' : 'text-bg-success' ?>"><?= $forwarderState === 'paused' ? 'Paused' : 'Enabled' ?></span>
                    <?php endif; ?>
                </div>
                <div class="small text-muted text-break">Saved destination: <?= e($forwarder['destination_address']) ?></div>
                <?php
                $destinationReview = $forwarderServiceId !== null
                    && \App\Services\CustomerSupportGrants::id($forwarder['service_id'] ?? null) === $forwarderServiceId
                    && is_string($forwarder['destination_address'] ?? null)
                    ? ($savedForwarderDestinations[$forwarder['destination_address']] ?? null) : null;
                ?>
                <?php if ($destinationReview !== null): ?>
                    <p class="small mb-0">Saved inbox status: <?= e($destinationReview['status']) ?>. Delivery has not been checked.</p>
                    <?php
                    $destinationQuery = ['mailbox_reference'=>$destinationReview['id']] + ($emailDirectory['mailboxListQuery'] ?? []);
                    if (!empty($emailDirectory['forwarderQuery'])) $destinationQuery['forwarder_search'] = $emailDirectory['forwarderQuery'];
                    $destinationLink = '/services/' . (int) $forwarderServiceId . '?' . http_build_query($destinationQuery, '', '&', PHP_QUERY_RFC3986)
                        . '#mailbox-address-' . $destinationReview['id'];
                    ?>
                    <a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($destinationLink) ?>"
                       aria-label="<?= e('Review destination inbox for ' . $forwarder['source_address']) ?>">Review destination inbox</a>
                <?php endif; ?>
                <?php if (!empty($canManageForwarders) && isset($service['id']) && ($forwarderState === 'active'
                    || ($forwarderState === 'paused' && !$forwarderChangesBlocked))): ?>
                    <form class="mt-2" method="post" action="/services/<?= (int)$service['id'] ?>/forwarders/<?= (int)$forwarder['id'] ?>/status">
                        <?= csrf_input() ?>
                        <?php if (isset($emailDirectory)) require __DIR__ . '/mailbox-return-fields.php'; ?>
                        <?php $forwarderAction = $forwarderState === 'active' ? 'Pause' : 'Resume'; ?>
                        <button class="btn btn-sm btn-outline-secondary" type="submit" name="forwarder_action" value="<?= strtolower($forwarderAction) ?>"
                                aria-label="<?= e($forwarderAction . ' forwarding for ' . $forwarder['source_address']) ?>" style="min-height:44px"><?= $forwarderAction ?> forwarding</button>
                    </form>
                <?php endif; ?>
                <?php if (!empty($canManageForwarders) && isset($service['id'])
                    && (int)($service['parent_service_id'] ?? 0) > 0 && !$forwarderChangesBlocked
                    && in_array($forwarderState, ['active', 'paused'], true)): ?>
                    <details class="mt-2">
                        <summary class="py-2">Change destination</summary>
                        <form class="vstack gap-2 py-2" method="post" action="/services/<?= (int)$service['id'] ?>/forwarders/<?= (int)$forwarder['id'] ?>/destination">
                            <?= csrf_input() ?>
                            <?php if (isset($emailDirectory)) require __DIR__ . '/mailbox-return-fields.php'; ?>
                            <input type="hidden" name="saved_destination" value="<?= e($forwarder['destination_address']) ?>">
                            <label class="form-label mb-0">New destination inbox
                                <input class="form-control mt-1" type="email" name="destination_address" maxlength="254" required
                                       aria-describedby="forwarder-edit-help-<?= (int)$forwarder['id'] ?>" style="min-height:44px">
                            </label>
                            <p class="small text-muted mb-0" id="forwarder-edit-help-<?= (int)$forwarder['id'] ?>">Use an active inbox on this email service. This does not change the forwarding address or its enabled or paused status.</p>
                            <div><button class="btn btn-sm btn-outline-secondary" type="submit" style="min-height:44px">Save destination</button></div>
                        </form>
                    </details>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
