<?php
if ($waitingSites === [] && !$reviewUnavailable) {
    return;
}

$queueTypes = [
    'messages' => ['message', 'messages', '/forms?review=needs', 'M3 5h18v14H3z M3 6l9 7 9-7'],
    'reports' => ['forum report', 'forum reports', '/forum/reports?state=open', 'M5 21V4c5-4 9 4 15 0v11c-6 4-10-4-15 0'],
    'approvals' => ['blog approval', 'blog approvals', '/articles?view=approvals&state=needs_review', 'M14 2H5v20h14V7z M14 2v6h5 M8 12h8 M8 16h5'],
];
$totals = [];
foreach ($waitingSites as $waiting) {
    foreach ($waiting['counts'] as $kind => $amount) {
        $totals[$kind] = ($totals[$kind] ?? 0) + $amount;
    }
}
$queueCount = array_sum($totals);
$canFilterQueues = count($waitingSites) > 1 && count($totals) > 1;
?>
<link rel="stylesheet" href="/assets/dashboard-work-queues.css?v=recovery-1">
<section class="work-queues" data-work-queues aria-labelledby="needs-review">
    <div class="work-queues-head">
        <h2 id="needs-review" tabindex="-1">Needs review</h2>
        <?php if ($waitingSites !== []): ?>
            <span class="work-queues-count" role="status" aria-atomic="true" data-work-count>
                <?= $queueCount ?> <?= $queueCount === 1 ? 'item' : 'items' ?> on
                <?= count($waitingSites) ?> <?= count($waitingSites) === 1 ? 'website' : 'websites' ?>
            </span>
        <?php endif; ?>
        <?php if ($serviceParams !== []): ?>
            <a class="site-link" href="<?= e('/dashboard' . ($invoiceParams ? '?' . http_build_query($invoiceParams, '', '&', PHP_QUERY_RFC3986) : '') . '#needs-review') ?>">Show all websites</a>
        <?php endif; ?>
    </div>
    <?php if ($reviewUnavailable): ?>
        <div class="work-queues-recovery">
            <p><strong>Some counts are unavailable.</strong>
                <?= $waitingSites === [] ? 'We couldn’t confirm whether anything needs your attention.' : 'Only items we could check are counted.' ?>
                Choose a website to check directly or try again here.
            </p>
            <div class="work-queues-actions">
                <?php foreach (['messages' => 'messages', 'reports' => 'forum', 'approvals' => 'articles'] as $kind => $tool): ?>
                    <?php if (in_array($kind, $workQueues['unavailable'] ?? [], true)): ?>
                        <a href="/websites?tool=<?= e($tool) ?>">Check <?= e($queueTypes[$kind][1]) ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <form action="/dashboard#needs-review" method="get">
                    <?php foreach ($serviceParams + $invoiceParams as $name => $value): ?>
                        <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
                    <?php endforeach; ?>
                    <button type="submit">Check again</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($waitingSites === []): ?>
        </section>
        <?php return; ?>
    <?php endif; ?>
    <?php if ($canFilterQueues || count($waitingSites) > 4): ?>
        <div class="work-queues-tools" data-work-tools hidden>
            <?php if ($canFilterQueues): ?>
                <div role="group" aria-label="Filter by task">
                    <button type="button" data-work-kind="" aria-pressed="true">All</button>
                    <?php foreach ($queueTypes as $kind => $type): ?>
                        <?php if (isset($totals[$kind])): ?>
                            <button type="button" data-work-kind="<?= e($kind) ?>" aria-pressed="false"><?= e(ucfirst($type[1])) ?></button>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (count($waitingSites) > 4): ?>
                <label>
                    <span class="visually-hidden">Find a website needing review</span>
                    <input type="search" data-work-search placeholder="Find a site" maxlength="120" autocomplete="off">
                </label>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <ul class="work-queues-list" role="list" id="review-websites">
        <?php foreach ($waitingSites as $waiting): ?>
            <li data-work-site>
                <div class="work-queues-site">
                    <?php if (count($waitingSites) > 1): ?>
                        <span class="work-queues-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($waiting['name'], 0, 1))) ?></span>
                    <?php endif; ?>
                    <h3><bdi><?= e($waiting['name']) ?></bdi></h3>
                    <span class="work-queues-address"><bdi><?= e($waiting['address'] ?? 'Service #' . $waiting['service']) ?></bdi></span>
                </div>
                <div class="work-queues-actions">
                    <?php foreach ($waiting['counts'] as $kind => $amount): ?>
                        <?php [$singular, $plural, $destination, $path] = $queueTypes[$kind]; ?>
                        <a data-work-link="<?= e($kind) ?>" data-amount="<?= (int) $amount ?>"
                           href="/services/<?= (int) $waiting['service'] ?><?= e($destination) ?>">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.7" aria-hidden="true"><path d="<?= e($path) ?>"/></svg>
                            <span><?= (int) $amount ?> <?= e($amount === 1 ? $singular : $plural) ?><span class="visually-hidden"> for <?= e($waiting['name']) ?>, service <?= (int) $waiting['service'] ?></span></span>
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.5" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
                        </a>
                    <?php endforeach; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <button class="work-queues-more" type="button" data-work-more aria-controls="review-websites" hidden></button>
    <button class="work-queues-reset" type="button" data-work-reset hidden>Clear filters</button>
</section>
<?php if ($canFilterQueues || count($waitingSites) > 4): ?>
    <script src="/assets/dashboard-work-queues.js" defer></script>
<?php endif; ?>
