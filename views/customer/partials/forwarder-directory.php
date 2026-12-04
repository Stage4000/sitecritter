<?php if (!$service['mail_forwarders']): ?>
    <p class="text-muted mb-0">No forwarders configured.</p>
<?php else: ?>
    <?php $visibleForwarders = $emailDirectory['forwarders'] ?? $service['mail_forwarders']; ?>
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
            <div class="border rounded p-3 bg-white" id="forwarder-address-<?= (int) $forwarder['id'] ?>" tabindex="-1">
                <div class="fw-semibold text-break"><?= e($forwarder['source_address']) ?></div>
                <div class="small text-muted text-break">Forwards to <?= e($forwarder['destination_address']) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
