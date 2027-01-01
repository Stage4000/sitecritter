<?php
/** @var \App\View\FirstHostingMonth $firstMonth */
$billingTime = static fn (DateTimeImmutable $date): string => $date->format(
    $date->format('u') !== '000000' ? 'M j, Y · H:i:s.u' : ($date->format('s') === '00' ? 'M j, Y · H:i' : 'M j, Y · H:i:s')
) . ' UTC';
$billingStamp = static fn (DateTimeImmutable $date): string => $date->format(
    $date->format('u') === '000000' ? 'Y-m-d\TH:i:s\Z' : 'Y-m-d\TH:i:s.u\Z'
);
?>
<details class="border rounded-3 my-2 small" style="padding-inline:min(.9rem,4%);background:var(--dash-surface,var(--bs-body-bg));overflow-wrap:anywhere">
    <summary class="py-2 fw-semibold" style="min-height:44px;align-content:center">
        <?php if ($firstMonth->hasPartialMonth()): ?>
            Est. <?= format_money($firstMonth->freePartialMonth() ? 0 : $firstMonth->partialCents / 100) ?> for the partial month
        <?php else: ?>
            No partial month
        <?php endif; ?>
    </summary>
    <ol class="list-unstyled border-start mb-2" style="padding-inline-start:min(1rem,5%)">
        <?php if ($firstMonth->hasPartialMonth()): ?>
            <li class="mb-3">
                <strong>Partial month</strong>
                <time class="d-block" datetime="<?= $billingStamp($firstMonth->partialStart) ?>"><?= $billingTime($firstMonth->partialStart) ?></time>
                <?php if ($firstMonth->freePartialMonth()): ?>
                    Your share of <?= format_money($firstMonth->partialCents / 100) ?> is below $0.50. It’s free and nothing carries over.
                <?php else: ?>
                    The amount covers only the time left in this calendar month.
                <?php endif; ?>
            </li>
        <?php endif; ?>
        <li>
            <strong>Regular months</strong>
            <time class="d-block" datetime="<?= $billingStamp($firstMonth->regularStart) ?>"><?= $billingTime($firstMonth->regularStart) ?></time>
            <?= format_money($firstMonth->monthlyCents / 100) ?> on the first of each month.
        </li>
    </ol>
    <p class="mb-3 text-muted">Based on your saved rate in USD. Check your invoices for any balance due.</p>
</details>
