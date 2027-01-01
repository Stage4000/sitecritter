<?php
declare(strict_types=1);

[$order] = $scope('order');
$review = $order['review'] ?? null;
$link = $order['link'] ?? null;
$decision = $order['decision'] ?? null;
$record = $order['record'] ?? null;
$offers = $order['offers'] ?? null;
$problem = $order['problem'] ?? null;
$choice = $order['choice'] ?? '';
$index = isset($order['records']);
?>
<link rel="stylesheet" href="/assets/domain-order.css?v=domain-receipts-2">
<div class="container site-workspace domain-shop">
    <div class="ds-nav">
        <a href="<?= $index ? '/catalog' : '/domains' ?>">
            <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M17 10H3m7-7-7 7 7 7"/></svg>
            <?= $index ? 'Plans' : 'All domains' ?>
        </a>
        <span class="ds-test">Test checkout</span>
    </div>
    <?php if ($problem !== null): ?>
        <div class="alert site-notice site-notice--warning" role="alert" id="ds-error"><?= e($problem) ?></div>
    <?php endif; ?>

    <?php if ($review !== null): ?>
        <p class="ds-label">Review registration</p>
        <h1><?= e($review['domain']) ?></h1>
        <p class="ds-note">One year, without hosting. This test won’t register a live address or charge you.</p>
        <form method="post" action="/domains/order" class="ds-review">
            <?= csrf_input() ?>
            <input type="hidden" name="review" value="<?= e($order['key']) ?>">
            <div>
                <section class="ds-contact" aria-labelledby="ds-owner">
                    <h2 id="ds-owner">Registration contact</h2>
                    <strong><?= e($review['account']) ?></strong>
                    <span><?= e($review['contact']) ?></span>
                    <a href="/account">Review account details</a>
                </section>
                <fieldset aria-describedby="ds-choice">
                    <legend>How would you like to renew?</legend>
                    <p id="ds-choice" class="ds-note">This choice applies to this domain only. Hosting and email settings stay the same.</p>
                    <label class="ds-option">
                        <input type="radio" name="renewal" value="manual" required<?= $choice === 'manual' ? ' checked' : '' ?>>
                        <span><strong>Renew manually</strong>Decide whether to renew before the term ends.</span>
                    </label>
                    <label class="ds-option">
                        <input type="radio" name="renewal" value="automatic" required<?= $choice === 'automatic' ? ' checked' : '' ?>>
                        <span><strong>Automatic renewal</strong>Record this preference at <?= e(format_money($review['renewal'])) ?> USD for one more year. No automatic charge will run in this test.</span>
                    </label>
                </fieldset>
            </div>
            <section class="ds-summary" aria-labelledby="ds-total">
                <h2 id="ds-total">Your order</h2>
                <dl class="ds-facts">
                    <div><dt>Registration · 1 year</dt><dd><?= e(format_money($review['registration'])) ?> USD</dd></div>
                    <div><dt>Renewal · next year</dt><dd><?= e(format_money($review['renewal'])) ?> USD</dd></div>
                    <div class="ds-total"><dt>First year total</dt><dd><?= e(format_money($review['registration'])) ?> USD</dd></div>
                </dl>
                <p class="ds-note">Renewal is separate. This test never reserves the name. Review expires in 15 minutes.</p>
                <label class="ds-accept">
                    <input type="checkbox" required name="accept" value="yes">
                    <span>I confirm the contact, domain spelling, prices and renewal choice.</span>
                </label>
                <button class="btn btn-primary" type="submit">Place test order</button>
                <a href="/domains">Choose a different name</a>
            </section>
        </form>
    <?php elseif ($record !== null): ?>
        <p class="ds-label">Test order #<?= (int) $record['order_id'] ?></p>
        <h1><?= e($record['domain_name']) ?></h1>
        <p class="ds-note">Registration simulated. No charge was made. The name hasn’t been registered publicly and no verification email was sent.</p>
        <div class="ds-review">
            <section aria-labelledby="ds-term">
                <h2 id="ds-term">Domain details</h2>
                <dl class="ds-facts">
                    <div><dt>Registered</dt><dd><?= e(substr($record['registered_at'], 0, 10)) ?></dd></div>
                    <div><dt>Expires</dt><dd><?= e(substr($record['expires_at'], 0, 10)) ?></dd></div>
                    <div><dt>Website</dt><dd><a href="#website-link"><?= $link === null ? 'Check link' : ($link['linked'] ? 'Review saved link' : 'No hosting linked') ?></a></dd></div>
                    <div><dt>DNS authority</dt><dd><?= $record['dns_authority'] === 'unassigned' ? 'Not delegated' : 'Check settings' ?></dd></div>
                </dl>
                <p class="ds-note">A website and business email are separate purchases. This order does not create either service.</p>
            </section>
            <section class="ds-summary" aria-labelledby="ds-terms">
                <h2 id="ds-terms">Saved terms</h2>
                <dl class="ds-facts">
                    <div><dt>First year</dt><dd><?= e(format_money($record['registration_amount'])) ?> USD</dd></div>
                    <div><dt>Renewal per year</dt><dd><?= e(format_money($record['renewal_amount'])) ?> USD</dd></div>
                    <div><dt>Renewal at checkout</dt><dd><?= $record['renewal_choice'] === 'automatic' ? 'Automatic' : 'Manual' ?></dd></div>
                </dl>
                <p class="ds-note">Test only. No renewal or payment is scheduled. <a href="#renewal">Review current choice</a></p>
                <a class="btn btn-primary" href="/domains">View saved domains</a>
            </section>
        </div>
        <?php require __DIR__ . '/partials/domain-renewal-choice.php'; ?>
        <?php require __DIR__ . '/partials/domain-website-link.php'; ?>
    <?php elseif ($offers !== null): ?>
        <?php if ($offers === []): ?>
            <section class="ds-summary" aria-labelledby="ds-find">
                <h1 id="ds-find">Your domain registrations</h1>
                <?php if (isset($order['retryPrices'])): ?>
                    <p class="ds-note" role="status">We couldn’t load prices for new registrations. You can still review saved domains and renewal settings.</p>
                    <a href="<?= e($order['retryPrices']) ?>">Try loading prices again</a>
                <?php else: ?>
                    <p class="ds-note">New orders are unavailable. You can still open your saved terms.</p>
                <?php endif; ?>
                <p class="ds-note">Simulation only. No live registration or payment.</p>
            </section>
        <?php else: ?>
            <section class="ds-hero" aria-labelledby="ds-find">
                <svg class="ds-orbit" viewBox="0 0 300 275" fill="none" stroke="currentColor" aria-hidden="true">
                    <g transform="rotate(-24 154 132)">
                        <circle cx="154" cy="132" r="102" stroke-width="2.5"/>
                        <ellipse cx="154" cy="132" rx="57" ry="102" stroke-width="2"/>
                        <path d="M52 132h204M66 81q88 31 176 0M66 183q88-31 176 0M154 30v204" stroke-width="2"/>
                        <ellipse cx="154" cy="132" rx="150" ry="26" stroke-width="2.5" stroke="#ffb7b2"/>
                        <circle cx="23" cy="145" r="8" fill="#fff" stroke="none"/>
                    </g>
                    <path d="m169 137 88 30-34 13 23 32-19 13-23-34-21 26z" fill="#ff565c" stroke="#fff" stroke-width="3" stroke-linejoin="round"/>
                    <path d="M51 6v32M35 22h32M241 15v20M231 25h20" stroke="#fff" stroke-width="3"/>
                </svg>
                <h1 id="ds-find">Find your domain</h1>
                <p>Check a name and compare annual prices. No website required.</p>
                <form method="post" action="/domains/search" role="search" aria-label="Domain availability">
                    <?= csrf_input() ?>
                    <label for="ds-name">Domain name</label>
                    <div class="ds-query">
                        <input class="form-control" id="ds-name" name="name" placeholder="studio.com" required maxlength="128"
                            value="<?= e($order['name'] ?? '') ?>" autocapitalize="none" spellcheck="false"
                            aria-describedby="ds-test<?= $problem !== null ? ' ds-error' : '' ?>">
                        <button type="submit" class="btn btn-primary">Check name</button>
                    </div>
                </form>
                <p id="ds-test">Simulation only. No live availability, registration or payment.</p>
            </section>
            <section aria-labelledby="ds-prices" class="ds-section">
                <h2 id="ds-prices">Annual prices</h2>
                <ul class="ds-prices">
                    <?php foreach ($offers as $offer): ?>
                        <li><strong>.<?= e($offer['suffix']) ?></strong>
                            <span><?= e(format_money($offer['registration'])) ?> USD first year</span>
                            <span><?= e(format_money($offer['renewal'])) ?> USD renewal</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
        <?php if ($index): ?>
            <section class="ds-section" aria-labelledby="ds-saved">
                <h2 id="ds-saved">Saved domains</h2>
                <?php if (!$order['records']): ?>
                    <p class="ds-note"><?= !empty($order['older']) ? 'No earlier registrations.' : 'No saved registrations for this account.' ?></p>
                <?php endif; ?>
                <?php foreach ($order['records'] as $item): ?>
                    <a class="ds-domain" href="/domains/<?= (int) $item['service_id'] ?>">
                        <span class="ds-receipt">
                            <strong><?= e($item['domain_name']) ?></strong>
                            <?php if ($item['currency'] === 'USD' && (int) $item['term_years'] === 1): ?>
                                <span>At checkout · <?= e(format_money($item['registration_amount'])) ?> USD first year · <?= e(format_money($item['renewal_amount'])) ?> USD renewal</span>
                            <?php endif; ?>
                        </span>
                        <span><?= match ($item['expiry_window']) { 'past' => 'Term ended', 'soon' => 'Expires soon ·', default => 'Expires' } ?> <?= e(substr($item['expires_at'], 0, 10)) ?></span>
                        <span>View terms <span aria-hidden="true">→</span></span>
                    </a>
                <?php endforeach; ?>
                <?php if ($order['next'] !== null): ?><a href="/domains?before=<?= (int) $order['next'] ?>#ds-saved">Older registrations</a><?php endif; ?>
                <?php if (!empty($order['older'])): ?><a href="/domains#ds-saved">Newest registrations</a><?php endif; ?>
            </section>
        <?php endif; ?>
    <?php else: ?>
        <h1>Review your domains</h1>
        <?php if (isset($order['renewalReturn'])): ?>
            <a class="btn btn-primary" href="/domains/<?= (int) $order['renewalReturn'] ?>#renewal">Review saved renewal choice</a>
        <?php elseif (isset($order['returnTo'])): ?>
            <a class="btn btn-primary" href="/domains/<?= (int) $order['returnTo'] ?>#website-link">Review saved website link</a>
        <?php else: ?>
            <a class="btn btn-primary" href="/domains">Check saved domains</a>
        <?php endif; ?>
    <?php endif; ?>
</div>
