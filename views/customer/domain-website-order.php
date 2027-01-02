<?php
declare(strict_types=1);

[$order] = $scope('order');
$review = $order['review'] ?? null;
$record = $order['record'] ?? null;
$home = isset($order['sites']);
?>
<link rel="stylesheet" href="/assets/domain-order.css?v=paired-checkout-1">
<link rel="stylesheet" href="/assets/domain-website-order.css?v=pair-1">
<div class="container site-workspace domain-shop paired-order">
    <div class="ds-nav">
        <a href="<?= $home ? '/domains' : '/domains/website' ?>">
            <span aria-hidden="true">←</span> <?= $home ? 'All domains' : 'Domain and website orders' ?>
        </a>
        <span class="ds-test">Test checkout</span>
    </div>
    <?php if (isset($order['error'])): ?>
        <div role="alert" class="alert alert-warning"><?= e($order['error']) ?></div>
    <?php endif; ?>
    <?php if ($home): ?>
        <section class="pair-intro">
            <div>
                <p class="ds-label">Domain + Builder</p>
                <h1>Start with a name and a website</h1>
                <p>Review the annual registration and monthly plan together. Keep their renewals separate.</p>
            </div>
            <svg viewBox="0 0 264 147" fill="none" aria-hidden="true">
                <path stroke="#ff9297" stroke-dasharray="5 6" stroke-width="2" d="M16 26h206v109H16z"/>
                <g transform="rotate(6 165 70)">
                    <rect x="83" y="12" width="164" height="117" rx="10" fill="#ffb6b0"/>
                    <rect x="75" y="6" width="164" height="117" rx="10" fill="#fff"/>
                    <path stroke="#dad7df" stroke-width="2" d="M75 26h164"/>
                    <path stroke="#a42139" stroke-width="5" stroke-linecap="round" d="M88 16h1m9 0h1m9 0h1"/>
                    <rect x="86" y="37" width="142" height="53" rx="4" fill="#352539"/>
                    <path d="m126 90 35-41 23 23 14-16 30 34z" fill="#ec5055"/>
                    <circle cx="208" cy="49" r="7" fill="#ffcd93"/>
                    <path stroke="#453747" stroke-width="4" stroke-linecap="round" d="M141 101h82m-82 10h46"/>
                </g>
                <g transform="rotate(-12 62 89)">
                    <circle cx="62" cy="89" r="47" fill="#be243e" stroke="#ffafb3" stroke-width="2"/>
                    <g stroke="white" stroke-width="2.6">
                        <circle cx="62" cy="89" r="34"/>
                        <ellipse cx="62" cy="89" rx="15" ry="34"/>
                        <path d="M28 89h68M32 73h60M32 105h60"/>
                    </g>
                </g>
            </svg>
        </section>
        <?php if ($order['sites'] !== []): ?>
            <form method="post" action="/domains/website/review" class="pair-choose">
                <?= csrf_input() ?>
                <label for="pair-name">Domain name</label>
                <input class="form-control" id="pair-name" type="text" name="name" maxlength="128" required
                       autocapitalize="none" spellcheck="false" value="<?= e($order['name'] ?? '') ?>" placeholder="yourstudio.com">
                <fieldset>
                    <legend>Choose your Builder plan</legend>
                    <?php foreach ($order['sites'] as $plan): ?>
                        <label class="pair-option">
                            <input type="radio" name="website" required value="<?= (int) $plan['plan'] ?>"
                                <?= ($order['selected'] ?? null) === $plan['plan'] ? 'checked' : '' ?>>
                            <span><strong><?= e($plan['product']) ?> · <?= e($plan['name']) ?></strong>
                                <small><?= (int) $plan['storage'] ?> GB storage</small></span>
                            <strong><?= e(format_money($plan['amount'])) ?> / month</strong>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="ds-note">Simulation only. No live registration, payment or website setup.</p>
                <button class="btn btn-primary">Review both items</button>
            </form>
        <?php else: ?>
            <p class="ds-note">No Builder plans are available for a new order. Your saved orders are still here.</p>
        <?php endif; ?>
        <section id="orders" class="ds-section" aria-labelledby="pair-history">
            <h2 id="pair-history"><?= $order['older'] ? 'Earlier orders' : 'Recent orders' ?></h2>
            <?php if ($order['older']): ?>
                <a class="pair-history" href="/domains/website#orders">Back to recent orders</a>
            <?php elseif (!$order['recent']): ?><p class="ds-note">Your first combined order will appear here.</p><?php endif; ?>
            <?php foreach ($order['recent'] as $item): ?>
                <a class="pair-history" href="/domains/website/<?= (int) $item['id'] ?>">
                    <bdi><?= e($item['domain_name']) ?></bdi><span>Order #<?= (int) $item['id'] ?> →</span>
                </a>
            <?php endforeach; ?>
            <?php if ($order['next'] !== null): ?>
                <a class="pair-history" href="/domains/website?before=<?= (int) $order['next'] ?>#orders">View earlier orders</a>
            <?php endif; ?>
        </section>
    <?php elseif ($review !== null || $record !== null): ?>
        <?php
        $terms = $review['terms'] ?? null;
        $site = $review['site'] ?? null;
        $registration = $terms['registration'] ?? $record['registration_amount'];
        $renewal = $terms['renewal'] ?? $record['renewal_amount'];
        $monthly = $site['amount'] ?? $record['monthly_amount'];
        $initial = \App\Services\UsdAmount::minorUnits($registration) + \App\Services\UsdAmount::minorUnits($monthly);
        $domainReady = isset($record['domain_service']);
        $invoiceReady = isset($record['invoice_id']);
        ?>
        <p class="ds-label"><?= $review ? 'Review your order' : 'Order #' . (int) $record['id'] ?></p>
        <h1><bdi><?= e($terms['domain'] ?? $record['domain_name']) ?></bdi></h1>
        <?php if ($record): ?>
            <p class="ds-note">Confirmed <?= e($record['accepted_at']) ?> UTC</p>
        <?php endif; ?>
        <p class="ds-note"><?= $review
            ? 'Confirm both items. If one fails, the other stays on your account.'
            : 'Simulation only. No public registration, payment or website activation.' ?></p>
        <div class="pair-layout">
            <div class="pair-lines">
                <section>
                    <h2>Domain registration</h2>
                    <dl class="ds-facts">
                        <div><dt>First year</dt><dd><?= e(format_money($registration)) ?> USD</dd></div>
                        <div><dt>Next annual renewal</dt><dd><?= e(format_money($renewal)) ?> USD</dd></div>
                    </dl>
                    <?php if ($review): ?>
                        <p class="ds-note">Registrant · <bdi><?= e($terms['account']) ?></bdi> · <bdi><?= e($terms['contact']) ?></bdi></p>
                    <?php else: ?>
                        <p class="ds-note">Choice at order · <?= $record['renewal_choice'] === 'automatic' ? 'Automatic' : 'Manual' ?> for this name only</p>
                        <?php if ($domainReady): ?>
                            <p class="pair-state">Registration simulated</p>
                            <a href="/domains/<?= (int) $record['domain_service'] ?>">View domain and current renewal choice</a>
                        <?php else: ?>
                            <p class="pair-state is-held">Registration needs attention</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
                <section>
                    <h2>Builder hosting</h2>
                    <p class="ds-note"><bdi><?= e($site['product'] ?? $record['website_product']) ?> · <?= e($site['name'] ?? $record['website_plan']) ?></bdi>
                        · <?= (int) ($site['storage'] ?? $record['storage_gb']) ?> GB</p>
                    <dl class="ds-facts">
                        <div><dt>First full month</dt><dd><?= e(format_money($monthly)) ?> USD</dd></div>
                    </dl>
                    <?php if ($review): ?>
                        <p class="ds-note">The prepaid month starts when Builder is ready to edit. If the same date is missing next month, we use its last day.</p>
                        <p class="ds-note">We prorate the gap to the first by actual month length in UTC and round once. Under $0.50 is free with no carryover. At $0.50 or more, the exact prorate is due.</p>
                        <p class="ds-note">Then <?= e(format_money($monthly)) ?> is due on the first of each month.</p>
                    <?php elseif ($invoiceReady): ?>
                        <p class="pair-state">Hosting invoice created</p>
                        <a href="/billing/invoices/<?= (int) $record['invoice_id'] ?>">Review invoice #<?= (int) $record['invoice_id'] ?></a>
                    <?php else: ?>
                        <p class="pair-state is-held">Hosting needs attention</p>
                    <?php endif; ?>
                </section>
            </div>
            <section class="ds-summary">
                <h2>Initial amounts</h2>
                <p class="pair-price">$<?= intdiv($initial, 100) ?>.<?= sprintf('%02d', $initial % 100) ?> USD</p>
                <p class="ds-note">One year of registration plus one month of hosting. Each has its own record. Future renewals are separate.</p>
                <?php if ($review): ?>
                    <form method="post" action="/domains/website/order">
                        <?= csrf_input() ?>
                        <input type="hidden" name="review" value="<?= e($order['key']) ?>">
                        <fieldset>
                            <legend>Renew this domain</legend>
                            <?php foreach (['manual'=>'Manually', 'automatic'=>'Automatically'] as $value=>$label): ?>
                                <label class="pair-option">
                                    <input type="radio" name="renewal" value="<?= e($value) ?>" required
                                        <?= ($order['choice'] ?? '') === $value ? 'checked' : '' ?>>
                                    <span><?= e($label) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                        <p class="ds-note">This choice applies only to this domain. Hosting and email payment preferences stay unchanged.</p>
                        <label class="ds-accept">
                            <input type="checkbox" required name="accept" value="yes">
                            <span>I confirm the contact, name, both prices and renewal terms.</span>
                        </label>
                        <button class="btn btn-primary">Place test order</button>
                        <p class="ds-note">Review valid for 15 minutes. No live registration or charge.</p>
                    </form>
                <?php elseif ($domainReady && $invoiceReady): ?>
                    <p class="pair-state">Both items recorded</p>
                    <p class="ds-note">Hosting setup hasn’t been verified. A separate website link is required once a site is available.</p>
                <?php else: ?>
                    <p class="ds-note">These are the original prices, not a balance due. Retry only the missing item at its saved price. Leave the other item in place.</p>
                    <?php foreach (['domain'=>'registration','website'=>'hosting'] as $line=>$label): ?>
                        <?php if ($line === 'domain' ? $domainReady : $invoiceReady) { continue; } ?>
                        <form method="post" action="/domains/website/<?= (int) $record['id'] ?>/retry">
                            <?= csrf_input() ?>
                            <input type="hidden" name="retry" value="<?= e($order['key']) ?>">
                            <input type="hidden" name="line" value="<?= e($line) ?>">
                            <button class="btn btn-primary" name="confirm" value="yes">Retry <?= e($label) ?> only</button>
                        </form>
                    <?php endforeach; ?>
                    <p class="ds-note">If the price, contact or availability has changed, ask support to check this order before ordering again.</p>
                <?php endif; ?>
            </section>
        </div>
    <?php else: ?>
        <h1>Check your saved orders</h1>
        <a href="/domains/website">Open domain and website orders</a>
    <?php endif; ?>
</div>
