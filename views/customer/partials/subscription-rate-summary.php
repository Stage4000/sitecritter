<?php
declare(strict_types=1);

$rateGroups = \App\View\SubscriptionRateSummary::groups($subscriptions);
?>
<?php if ($rateGroups !== []): ?>
    <link rel="stylesheet" href="/assets/subscription-rate-summary.css?v=1">
    <section class="sc-rate-summary" aria-labelledby="active-subscription-rates">
        <div class="sc-rate-heading">
            <svg width="32" height="32" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="4" y="6" width="24" height="22" rx="5"/>
                <path d="M10 3v6m12-6v6M4 13h24M10 19h3m-3 4h3m5-4h4m-4 4h4"/>
            </svg>
            <h3 id="active-subscription-rates">Active plan rates</h3>
        </div>
        <?php if ($rateGroups === null): ?>
            <p>We couldn’t verify every active subscription, so there’s no combined total. Review the rates and service status below before relying on an amount.</p>
        <?php else: ?>
            <div class="sc-rate-cycles">
                <?php foreach ($rateGroups as $group): ?>
                    <details>
                        <summary>
                            <span class="sc-rate-value"><strong>$<?= e($group['total']) ?></strong> <?= e($group['cycle']) ?></span>
                            <span class="sc-rate-toggle">
                                <?= count($group['entries']) ?> <?= count($group['entries']) === 1 ? 'service' : 'services' ?>
                                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="m3 6 5 5 5-5"/>
                                </svg>
                            </span>
                        </summary>
                        <ul role="list">
                            <?php foreach ($group['entries'] as $entry): ?>
                                <li>
                                    <div>
                                        <a href="/services/<?= (int) $entry['service'] ?>"><bdi><?= e($entry['name']) ?></bdi></a>
                                        <?php if ($entry['inboxes'] > 0): ?>
                                            <span><?= (int) $entry['inboxes'] ?> <?= $entry['inboxes'] === 1 ? 'inbox' : 'inboxes' ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <strong>$<?= e($entry['total']) ?></strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endforeach; ?>
            </div>
            <p>Saved rates in USD. Open a total to see its services. Check invoices for partial months and amounts due.</p>
        <?php endif; ?>
    </section>
<?php endif; ?>
