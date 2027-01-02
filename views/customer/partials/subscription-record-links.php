<?php
$subscriptionEnd = \App\Support\SavedTimestamp::parse($subscription['current_period_ends_at'] ?? null);
$subscriptionNext = \App\Support\SavedTimestamp::parse($subscription['next_invoice_at'] ?? null);
$subscriptionService = \App\Services\CustomerSupportGrants::id($subscription['service_id'] ?? null);
$openForService = $subscriptionService === null ? 0 : ($openInvoices['byService'][$subscriptionService] ?? 0);
$subscriptionName = $subscription['service_name'] ?? null;
$subscriptionInvoice = \App\Services\CustomerSupportGrants::id($subscription['bound_last_invoice_id'] ?? null);
$subscriptionCanShowSchedule = ($subscription['status'] ?? null) === 'active'
    && ($subscription['service_status'] ?? null) !== 'terminated';
$subscriptionUtc = static fn (DateTimeImmutable $date): DateTimeImmutable => $date->setTimezone(new DateTimeZone('UTC'));
?>
<?php if ($subscriptionService !== null && is_string($subscriptionName) && trim($subscriptionName) !== ''): ?>
    <p class="small mb-1 text-break">Billed service: <strong><?= e($subscriptionName) ?></strong></p>
<?php endif; ?>
<div class="small text-muted">Saved period end:
    <?php if ($subscriptionEnd !== null): ?><time datetime="<?= e($subscriptionUtc($subscriptionEnd)->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($subscriptionUtc($subscriptionEnd)->format('Y-m-d H:i') . ' UTC') ?></time>
    <?php else: ?>Not recorded<?php endif; ?>
</div>
<?php $firstMonth = empty($inCustomerSupport) ? \App\View\FirstHostingMonth::fromSubscription($subscription) : null; ?>
<?php if ($firstMonth !== null): ?>
    <?php require __DIR__ . '/first-hosting-month.php'; ?>
<?php else: ?>
    <div class="small text-muted">Next invoice date on record:
        <?php if ($subscriptionCanShowSchedule && $subscriptionNext !== null): ?><time datetime="<?= e($subscriptionUtc($subscriptionNext)->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($subscriptionUtc($subscriptionNext)->format('Y-m-d H:i') . ' UTC') ?></time>
        <?php else: ?>Not scheduled<?php endif; ?>
    </div>
<?php endif; ?>
<?php if ($subscriptionService !== null || $subscriptionInvoice !== null): ?>
    <div class="d-flex flex-wrap gap-2 mt-2">
        <?php if ($openForService > 0): ?>
            <a class="btn btn-sm btn-outline-primary d-inline-flex align-items-center text-start" style="min-height:44px"
               href="/dashboard?invoice_service=<?= $subscriptionService ?>#invoices">
                <?= $openForService ?> open <?= $openForService === 1 ? 'invoice' : 'invoices' ?> for service #<?= $subscriptionService ?>
            </a>
        <?php endif; ?>
        <?php if ($subscriptionService !== null): ?>
            <a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center text-start" style="min-height:44px" href="/services/<?= $subscriptionService ?>">Open billed service #<?= $subscriptionService ?></a>
        <?php endif; ?>
        <?php if ($subscriptionInvoice !== null): ?>
            <a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center text-start" style="min-height:44px" href="/dashboard?invoice_search=%23<?= $subscriptionInvoice ?>#invoice-<?= $subscriptionInvoice ?>">Review invoice #<?= $subscriptionInvoice ?></a>
        <?php endif; ?>
    </div>
<?php endif; ?>
