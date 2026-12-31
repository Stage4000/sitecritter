<?php
// A mailbox shortcut never implies that sign-in or delivery has been tested.
$inboxLinks = $webmailShortcuts[$serviceId] ?? [];
$mailServiceName = (string) ($service['name'] ?? $service['product_name']);
?>
<?php if ($inboxLinks): ?>
    <link rel="stylesheet" href="/assets/dashboard-mailboxes.css?v=1">
    <section class="dash-inboxes" aria-labelledby="dashboard-webmail-<?= $serviceId ?>">
        <header>
            <h5 id="dashboard-webmail-<?= $serviceId ?>">Webmail<span class="visually-hidden"> for <?= e($mailServiceName) ?></span></h5>
            <span>Read only</span>
        </header>
        <p>Sign in separately with each mailbox password.<?php if (count($inboxLinks) >= 3): ?> See Saved mailboxes for the full list.<?php endif; ?></p>
        <ul class="list-unstyled mb-0">
            <?php foreach ($inboxLinks as $inboxId => $inboxAddress): ?>
                <?php [$inboxName, $inboxDomain] = explode('@', $inboxAddress, 2); ?>
                <li>
                    <a href="<?= e($serviceBase) ?>/mailboxes/<?= (int) $inboxId ?>/webmail"
                       aria-label="Open webmail for <?= e($inboxAddress) ?>">
                        <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"
                             fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <rect x="2" y="5" width="20" height="14" rx="3"/>
                            <path d="m3 7 9 6 9-6"/>
                        </svg>
                        <bdi dir="ltr"><strong><?= e($inboxName) ?></strong><span>@<?= e($inboxDomain) ?></span></bdi>
                        <svg width="18" height="18" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"
                             fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <path d="M5 12h14m-6-6 6 6-6 6"/>
                        </svg>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
<nav class="site-dashboard-content-shortcuts" aria-label="Email shortcuts for <?= e($mailServiceName) ?>">
    <a href="<?= e($serviceBase . '#saved-mailboxes') ?>">Saved mailboxes</a>
    <a href="<?= e($serviceBase . '#mail-connection') ?>">Connect a mail app</a>
</nav>
