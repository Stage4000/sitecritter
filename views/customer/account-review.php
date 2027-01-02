<?php
declare(strict_types=1);

use App\Support\SavedTimestamp;

[$review] = $scope('review');
$totals = $review['totals'];
$page = $review['page'];
?>
<div class="site-workspace account-review">
    <link rel="stylesheet" href="/assets/account-review.css?v=2">
    <nav class="review-links" aria-label="Account review">
        <a href="/account">‹ Account settings</a>
        <a href="#review-services">Services</a>
        <a href="#review-billing">Billing (<?= $totals['invoices'] ?> open)</a>
        <a href="#review-keep">Before you leave</a>
    </nav>
    <header>
        <svg class="review-map" viewBox="0 0 172 116" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true" focusable="false">
            <path d="M48 57H93V24H116M93 57V92H116" stroke-dasharray="4 5"/>
            <g fill="var(--dash-surface)">
                <rect x="3" y="31" width="68" height="52" rx="8"/>
                <rect x="116" y="5" width="51" height="38" rx="7"/>
                <circle cx="141.5" cy="89" r="21"/>
            </g>
            <path d="M3 46H71M13 39H14M21 39H22M14 57H50M14 66H34M119 10L141.5 26L164 10M121 89H162"/>
            <ellipse cx="141.5" cy="89" rx="10" ry="21"/>
            <circle cx="93" cy="57" r="4" fill="currentColor"/>
        </svg>
        <p class="review-caption">Account review</p>
        <h1>Services and data</h1>
        <p>Changing one service and closing your account are separate decisions. Check what depends on each website before you make a change.</p>
        <p class="review-note">Records read on <?= e($review['asOf']) ?>. This review leaves your services and billing unchanged.</p>
        <dl>
            <?php foreach (['sites' => 'Website plans', 'domains' => 'Linked domains', 'inboxes' => 'Linked inboxes', 'subscriptions' => 'Subscription records'] as $key => $label): ?>
                <div><dt><?= e($label) ?></dt><dd><?= $totals[$key] ?></dd></div>
            <?php endforeach; ?>
        </dl>
    </header>

    <div class="review-layout">
        <section aria-labelledby="review-services" class="review-services">
            <h2 id="review-services" tabindex="-1">Your services <span><?= $totals['services'] ?></span></h2>
            <?php if ($review['services'] === []): ?>
                <p>No services are recorded. Check invoices and any separate domain arrangements before leaving.</p>
            <?php else: ?>
                <p class="review-note">Includes paused and past services. Check payment records separately from invoice schedules.</p>
            <?php endif; ?>
            <?php foreach ($review['services'] as $service):
                $id = $service['id'];
                $hosting = $service['type'] === 'website_hosting';
                $email = $service['type'] === 'email_service';
                $name = trim($service['name']) ?: 'Service #' . $id;
                $inboxes = $service['inboxes'];
                $forwarders = $service['forwarders'];
                $rules = $forwarders . ' saved forwarding ' . ($forwarders === 1 ? 'rule' : 'rules');
                $rate = $service['rate'];
                $subscription = match ($service['subscription']) {
                    'active' => 'Active subscription',
                    'pending_activation' => 'Subscription awaiting activation',
                    'cancelled' => 'Cancelled subscription',
                    'suspended' => 'Paused subscription',
                    null => 'No linked subscription record',
                    default => 'Check subscription status',
                };
            ?>
                <article aria-labelledby="review-service-<?= $id ?>">
                    <div class="review-caption"><?= $hosting ? 'Website' : ($email ? 'Email' : 'Service') ?> · #<?= $id ?></div>
                    <h3 id="review-service-<?= $id ?>"><a href="/services/<?= $id ?>"><?= e($name) ?><span class="visually-hidden">, service <?= $id ?></span></a></h3>
                    <?php if ($service['notice'] !== null): ?><p class="review-warning"><?= e($service['notice']) ?></p><?php endif; ?>
                    <p><?= e($subscription) ?><?php if ($service['next'] !== null && $service['subscription'] === 'active'): ?> · Saved invoice date <?= e($service['next']) ?> UTC<?php endif; ?></p>
                    <?php if ($hosting): ?>
                        <div class="review-links">
                            <a href="/services/<?= $id ?>#domains"><?= $service['domains'] ?> linked <?= $service['domains'] === 1 ? 'domain' : 'domains' ?><span class="visually-hidden"> for <?= e($name) ?></span></a>
                            <a href="/services/<?= $id ?>#backups">Backup history<span class="visually-hidden"> for <?= e($name) ?></span></a>
                        </div>
                        <?php if ($service['emailServices']): ?>
                            <div class="review-impact">
                                <strong><?= $service['emailServices'] ?> linked email <?= $service['emailServices'] === 1 ? 'service' : 'services' ?></strong>
                                <p><?php if ($inboxes): ?><?= $inboxes ?> <?= $inboxes === 1 ? 'inbox depends' : 'inboxes depend' ?> on this website.<?php else: ?>No inboxes are linked yet.<?php endif; ?></p>
                                <?php if ($forwarders): ?><p><?= e($rules) ?></p><?php endif; ?>
                                <p class="review-note">Check email access and billing before ending hosting.</p>
                                <a href="/services/<?= $id ?>#business-email">Review linked email<span class="visually-hidden"> for website #<?= $id ?></span></a>
                            </div>
                        <?php endif; ?>
                        <p class="review-note"><?php if (!$service['backup']): ?>No completed backup is recorded.<?php elseif ($service['completed'] === null): ?>Backup date unconfirmed. Check the history before relying on it.<?php else: ?>
                            Latest recorded backup · <?= e($service['completed']) ?> UTC<br>
                            <?= e(match ($service['coverage']) {
                                'builder' => 'Builder content and settings only.',
                                'checked' => 'Selected Builder release, redirects and published page revisions only.',
                                'service' => 'Service information only. Website content is excluded.',
                                default => 'Coverage unconfirmed. Check the history before relying on it.',
                            }) ?>
                        <?php endif; ?></p>
                    <?php elseif ($email): ?>
                        <?php if ($service['parent'] === null): ?>
                            <p>Hosting link unconfirmed. Check with support before making changes.</p>
                        <?php else: ?>
                            <a href="/services/<?= $service['parentId'] ?>#business-email">Website #<?= $service['parentId'] ?> · <?= e($service['parent']) ?></a>
                            <div class="review-impact">
                                <?php if ($rate !== null): ?>
                                    <strong>Saved monthly rate · <span>USD <?= e($rate['total']) ?></span></strong>
                                    <p><?= $rate['quantity'] ?> <?= $rate['quantity'] === 1 ? 'inbox' : 'inboxes' ?> × <span>USD <?= e($rate['unit']) ?></span> each</p>
                                <?php elseif ($service['reviewRate']): ?>
                                    <p><strong>Confirm the inbox count and rate with support.</strong> The saved terms don’t match.</p>
                                <?php endif; ?>
                                <p><?= $inboxes ?> linked <?= $inboxes === 1 ? 'inbox' : 'inboxes' ?><?php if ($forwarders): ?> · <?= e($rules) ?><?php endif; ?></p>
                                <p class="review-note">These records also appear under the website.<?php if ($forwarders): ?> Forwarding rules don’t use inbox slots.<?php endif; ?></p>
                            </div>
                        <?php endif; ?>
                        <div class="review-links">
                            <a href="/services/<?= $id ?>#email-setup">Review email service<span class="visually-hidden"> <?= e($name) ?></span></a>
                            <?php if ($forwarders): ?>
                                <a href="/services/<?= $id ?>#forwarders">Review forwarding<span class="visually-hidden"> for service #<?= $id ?></span></a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php if ($review['last'] > 1): ?>
                <nav class="review-links" aria-label="Service pages">
                    <?php if ($page > 1): ?><a href="?page=<?= $page - 1 ?>#review-services">Previous services</a><?php endif; ?>
                    <span>Page <?= $page ?> of <?= $review['last'] ?></span>
                    <?php if ($page < $review['last']): ?><a href="?page=<?= $page + 1 ?>#review-services">Next services</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </section>
        <aside aria-label="Before making a change">
            <section aria-labelledby="review-billing">
                <h2 id="review-billing" tabindex="-1">Billing review</h2>
                <p><?= $totals['orders'] ?> pending <?= $totals['orders'] === 1 ? 'order' : 'orders' ?> · <?= $totals['invoices'] ?> open <?= $totals['invoices'] === 1 ? 'invoice' : 'invoices' ?></p>
                <?php if ($review['invoices'] !== []): ?>
                    <p class="review-note"><?= $totals['invoices'] > 4 ? 'Showing the four earliest due dates. ' : '' ?>An order and its invoice can refer to the same charge. Check payment records before paying again.</p>
                    <ul>
                        <?php foreach ($review['invoices'] as $invoice): ?>
                            <li>
                                <a href="/billing/invoices/<?= (int) $invoice['id'] ?>">Invoice #<?= (int) $invoice['id'] ?></a>
                                <strong><?= e($invoice['currency'] . ' ' . $invoice['total_amount']) ?></strong>
                                <span class="review-note"><?= $invoice['status'] === 'overdue' ? 'Overdue' : 'Unpaid' ?> · <?= e(SavedTimestamp::parse($invoice['due_at'])?->format('j M Y') ?? 'Check due date') ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif ($totals['orders']): ?>
                    <p>Ask support to confirm the pending orders before placing another order.</p>
                <?php endif; ?>
                <div class="review-links">
                    <a href="/dashboard#invoices">All invoices</a>
                    <a href="/dashboard#subscriptions">Subscriptions</a>
                </div>
            </section>
            <section aria-labelledby="review-keep">
                <h2 id="review-keep" tabindex="-1">Before you leave</h2>
                <p><strong>Domain names</strong><br>Check who renews each name and where to transfer it. A linked address alone doesn’t establish ownership.</p>
                <?php if ($totals['domains']): ?><a href="/websites?view=domains">Check linked domains</a><?php endif; ?>
                <p><strong>Copies of your work</strong><br>Keep separate copies of files, databases and mail. A backup record alone can’t confirm that your data can be restored.</p>
                <p><strong>Account closure</strong><br>Tell support which services you want to keep. Ask about transfers, balances and how long copies are kept before requesting closure.</p>
            </section>
        </aside>
    </div>
</div>
