<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/catalog' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$annualDomain, $canConfigureEmail, $displaySections, $emailParent, $emailParents] = $scope('annualDomain', 'canConfigureEmail', 'displaySections', 'emailParent', 'emailParents');
    [$email_parent_services, $email_website_hint, $enrollment, $firstPlanBySection, $freeWebsiteSignup] = $scope('email_parent_services', 'email_website_hint', 'enrollment', 'firstPlanBySection', 'freeWebsiteSignup');
    [$free_website_enrollments, $hasEmailHosting, $hasInboxEstimate, $hostingPlanId, $inboxLimit] = $scope('free_website_enrollments', 'hasEmailHosting', 'hasInboxEstimate', 'hostingPlanId', 'inboxLimit');
    [$inboxUnitCents, $isDomain, $isEmail, $isRawPilot, $label] = $scope('inboxUnitCents', 'isDomain', 'isEmail', 'isRawPilot', 'label');
    [$model, $modelRate, $parentService, $perInbox, $plan] = $scope('model', 'modelRate', 'parentService', 'perInbox', 'plan');
    [$planFragment, $planSectionDescriptions, $planSections, $planType, $plans] = $scope('planFragment', 'planSectionDescriptions', 'planSections', 'planType', 'plans');
    [$plansBySection, $rateReady, $sectionType, $selectedEmailParent, $signupPlan] = $scope('plansBySection', 'rateReady', 'sectionType', 'selectedEmailParent', 'signupPlan');
    [$signupPlanId, $signup_plan_id, $signup_trial_links, $type, $websiteHint] = $scope('signupPlanId', 'signup_plan_id', 'signup_trial_links', 'type', 'websiteHint');
}
?><?php
use App\Services\RecurringPrice;
use App\Services\UsdAmount;

$emailParents = array_values($email_parent_services ?? []);
$hasEmailHosting = $emailParents !== [];
$hasInboxEstimate = false;
$websiteHint = $email_website_hint ?? null;
$selectedEmailParent = null;
if ($websiteHint === null && count($emailParents) === 1) {
    $selectedEmailParent = $emailParents[0];
} elseif (is_string($websiteHint)) {
    foreach ($emailParents as $emailParent) {
        if ((string) $emailParent['id'] === $websiteHint) {
            $selectedEmailParent = $emailParent;
            break;
        }
    }
}
$hostingPlanId = null;
$signupPlanId = $signup_plan_id ?? null;
$signupPlan = null;
$planSections = ['website_hosting' => 'Website hosting', 'email_service' => 'Business email', 'domain_service' => 'Domains'];
$planSectionDescriptions = [
    'website_hosting' => 'Find a home for your website and choose the tools you need to manage it.',
    'email_service' => 'Add business inboxes to an active website hosting service.',
    'domain_service' => 'Manage domain registration and renewal from your website.',
];
$firstPlanBySection = [];
$plansBySection = [];
foreach ($plans as $plan) {
    $planType = $plan['service_type'];
    $plansBySection[$planType][] = $plan;
    if (isset($planSections[$planType])) {
        $firstPlanBySection[$planType] ??= (int) $plan['id'];
    }
    if ($planType === 'website_hosting') {
        $hostingPlanId ??= $plan['id'];
        if ((string) $plan['id'] === $signupPlanId) $signupPlan = $plan;
    }
}
$displaySections = array_keys($planSections);
foreach (array_keys($plansBySection) as $type) {
    if (!isset($planSections[$type])) $displaySections[] = $type;
}
?>
<div class="container site-catalog py-3">
    <div class="site-catalog-hero">
        <div class="site-catalog-heading">
            <p class="site-catalog-kicker">Your SiteCritter workspace</p>
            <h1>Choose a plan</h1>
            <p class="site-catalog-lead">Choose what your site needs next. Review the price and setup details before you create an order.</p>
            <a class="btn btn-outline-secondary" href="/dashboard">Back to dashboard</a>
        </div>
        <img class="site-catalog-guide" src="/assets/scenes/sitecritter-guide-red-v2-1024.webp" width="320" height="213" alt="" decoding="async">
    </div>

    <?php if ($firstPlanBySection !== []): ?>
        <nav class="site-catalog-sections" aria-label="Plan categories">
            <?php foreach ($planSections as $type => $label): ?>
                <?php if (isset($firstPlanBySection[$type])): ?>
                    <a href="#plan-<?= $firstPlanBySection[$type] ?>"><?= e($label) ?><span aria-hidden="true">↓</span></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <aside class="site-billing-note" aria-labelledby="plan-order-note">
            <h2 id="plan-order-note">Before you order</h2>
            <p>Ordering a paid plan creates an invoice. Setup starts after payment. Approved free websites do not create an invoice. Business email needs an active website hosting service.</p>
        </aside>
    <?php endif; ?>

    <?php if ($signupPlanId !== null): ?>
        <div class="site-catalog-choice" role="status">
            <?php if ($signupPlan !== null): ?>
                <strong>Your plan choice: <?= e($signupPlan['product_name']) ?> · <?= e($signupPlan['name']) ?>.</strong>
                Review the current price and details below. Paid plans create an invoice only when you choose Create order.
                <a href="#<?= e('plan-' . $signupPlanId) ?>">Review your plan</a>
            <?php else: ?>
                Your earlier plan choice is no longer available. Choose from the current plans below.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (!$plans): ?>
        <p class="site-catalog-empty">No plans are available right now. You can still manage existing services from your dashboard.</p>
    <?php endif; ?>
    <?php if (($signup_trial_links['recorded'] ?? null) !== null): ?>
        <p><a href="/trials/<?= e((string)$signup_trial_links['recorded']) ?>">View your recorded trial terms and dates</a></p>
    <?php endif; ?>
    <?php foreach ($displaySections as $sectionType): ?>
        <?php if (!isset($plansBySection[$sectionType])) continue; ?>
        <section class="site-catalog-group" aria-labelledby="<?= e('catalog-' . $sectionType) ?>">
            <div class="site-catalog-group-heading">
                <div>
                    <p class="site-catalog-group-kicker">Explore plans</p>
                    <h2 id="<?= e('catalog-' . $sectionType) ?>"><?= e($planSections[$sectionType] ?? 'More services') ?></h2>
                    <p><?= e($planSectionDescriptions[$sectionType] ?? 'Review the available service options for your account.') ?></p>
                </div>
                <span><?= count($plansBySection[$sectionType]) ?> <?= count($plansBySection[$sectionType]) === 1 ? 'option' : 'options' ?></span>
            </div>
            <div class="row g-4">
        <?php foreach ($plansBySection[$sectionType] as $plan): ?>
            <?php
                $isEmail = $plan['service_type'] === 'email_service';
                $isDomain = $plan['service_type'] === 'domain_service';
                $isRawPilot = $plan['service_type'] === 'website_hosting'
                    && in_array($plan['raw_hosting_pilot'] ?? null, [1, '1', true], true);
                $model = $plan['billing_model'] ?? null;
                $perInbox = $isEmail && $model === 'email_per_inbox_month';
                $annualDomain = $isDomain && $model === 'domain_annual';
                $modelRate = $plan['billing_unit_amount'] ?? null;
                $rateReady = $modelRate !== null && is_numeric($modelRate);
                $inboxUnitCents = null;
                $inboxLimit = 0;
                if ($perInbox) {
                    try {
                        $inboxUnitCents = UsdAmount::minorUnits($modelRate, $plan['currency'] ?? null);
                        $inboxLimit = min(
                            RecurringPrice::seats($plan['email_accounts'] ?? null),
                            intdiv(RecurringPrice::MAX_INVOICE_CENTS, $inboxUnitCents)
                        );
                    } catch (RuntimeException) {
                        $inboxUnitCents = null;
                    }
                    $rateReady = $inboxUnitCents !== null && $inboxLimit > 0;
                }
                $canConfigureEmail = $hasEmailHosting && (!$perInbox || $rateReady);
                $planFragment = 'plan-' . (string) $plan['id'];
            ?>
            <div class="col-md-6 col-xl-4 site-catalog-plan" id="<?= e($planFragment) ?>" tabindex="-1"<?= $signupPlan !== null && (string) $plan['id'] === $signupPlanId ? ' data-signup-choice' : '' ?>>
                <div class="card metric-card h-100">
                    <div class="card-body">
                        <?php if ($signupPlan !== null && (string) $plan['id'] === $signupPlanId): ?><p class="site-catalog-choice-label">Your plan choice</p><?php endif; ?>
                        <p class="site-catalog-plan-type"><?= e($planSections[$plan['service_type']] ?? 'Service') ?></p>
                        <p class="site-catalog-plan-product"><?= e($plan['product_name']) ?></p>
                        <h3 class="h4"><?= e($plan['name']) ?></h3>
                        <?php if ($isRawPilot): ?>
                            <p class="site-catalog-choice-label">Private hosting pilot</p>
                            <p>Bring an existing website without converting it to Builder.</p>
                        <?php endif; ?>
                        <?php if (!$isRawPilot && in_array((int)$plan['id'],$signup_trial_links['plans'] ?? [],true)): ?>
                            <p><a href="/trials/<?= e((string)$plan['id']) ?>">Review trial terms</a></p>
                        <?php endif; ?>
                        <?php if ((!$isDomain && !$perInbox) || (($annualDomain || $perInbox) && $rateReady)): ?>
                            <div class="site-catalog-price fw-bold mb-2"><?= format_money($perInbox || $annualDomain ? $modelRate : $plan['price_monthly']) ?><span class="fs-6 text-muted"><?= $perInbox ? ' per inbox / month' : ($annualDomain ? ' / year' : '/mo') ?></span></div>
                        <?php endif; ?>
                        <?php if ($isDomain): ?>
                            <p>Manage domain registration or renewal from your website’s Domains section. Standalone checkout isn’t available here.</p>
                            <a class="btn btn-outline-primary" href="/dashboard#services">Find your website</a>
                        <?php else: ?>
                        <ul class="text-muted">
                            <li><?= e((string) $plan['storage_gb']) ?> GB storage</li>
                            <?php if ($isEmail): ?>
                                <li><?= $perInbox ? 'Choose up to ' . e((string) $inboxLimit) . ' inboxes' : e((string) $plan['email_accounts']) . ' mailbox slots' ?></li>
                                <li>Works with an active website hosting service</li>
                            <?php else: ?>
                                <li><?= $plan['builder_enabled'] ? 'Builder enabled' : 'Hosting only' ?></li>
                                <li>Manage your main domain and HTTPS with this hosting plan</li>
                            <?php endif; ?>
                        </ul>
                        <?php
                        $freeWebsiteSignup = \App\Services\FreeWebsiteSignup::eligible($plan);
                        $enrollment = $freeWebsiteSignup ? ($free_website_enrollments[(int) $plan['id']] ?? null) : null;
                        ?>
                        <?php if ($freeWebsiteSignup && $enrollment === null): ?>
                            <p class="small">Requires approval for your account. Contact SiteCritter support if you are not enrolled. No invoice or renewal charge.</p>
                        <?php elseif ($enrollment !== null && $enrollment['started']): ?>
                            <p class="small">You’ve already started a website with this approval.</p>
                            <?php if ($enrollment['service_id'] !== null): ?>
                                <a class="btn btn-outline-primary w-100" href="/services/<?= (int) $enrollment['service_id'] ?>#website">Open your free website</a>
                            <?php else: ?>
                                <p class="small">The original website is no longer available here. Contact SiteCritter support if you need help.</p>
                            <?php endif; ?>
                        <?php elseif ($enrollment !== null): ?>
                            <p class="small">You can start one free website. No invoice or renewal charge.</p>
                        <?php endif; ?>
                        <?php if (!$freeWebsiteSignup || ($enrollment !== null && !$enrollment['started'])): ?>
                        <form method="post" action="<?= $freeWebsiteSignup ? '/orders/free-website' : '/orders' ?>">
                            <?= csrf_input() ?>
                            <input type="hidden" name="plan_id" value="<?= e((string) $plan['id']) ?>">
                            <?php if (!$freeWebsiteSignup): ?>
                                <input type="hidden" name="purchase_request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
                            <?php endif; ?>
                            <?php if ($isEmail): ?>
                                <?php if ($perInbox && $inboxLimit > 0 && $rateReady): ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($planFragment . '-inboxes') ?>">Number of inboxes</label>
                                        <input class="form-control" type="number" id="<?= e($planFragment . '-inboxes') ?>" name="inbox_quantity" min="1" max="<?= $inboxLimit ?>" step="1" value="1" required aria-describedby="<?= e($planFragment . '-inbox-help') ?>" <?= !$canConfigureEmail ? 'disabled' : '' ?><?= $canConfigureEmail && $inboxUnitCents !== null ? ' data-inbox-unit-cents="' . $inboxUnitCents . '"' : '' ?>>
                                        <p class="form-text" id="<?= e($planFragment . '-inbox-help') ?>">The monthly invoice is the price per inbox times the number you choose.</p>
                                        <?php if ($canConfigureEmail): $hasInboxEstimate = true; ?>
                                            <p class="small mb-0" data-inbox-monthly-estimate role="status" aria-atomic="true" hidden></p>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($perInbox): ?>
                                    <p>This email plan can’t be ordered right now.</p>
                                <?php endif; ?>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($planFragment . '-hosting') ?>">Website hosting service</label>
                                    <select class="form-select" id="<?= e($planFragment . '-hosting') ?>" name="parent_service_id" aria-describedby="<?= e($planFragment . '-help') ?>" <?= $hasEmailHosting ? 'required' : 'disabled' ?>>
                                        <?php if (!$hasEmailHosting): ?>
                                            <option value="">No active hosting services</option>
                                        <?php elseif ($selectedEmailParent === null): ?>
                                            <option value="" selected>Choose a website</option>
                                        <?php endif; ?>
                                        <?php foreach ($emailParents as $parentService): ?>
                                            <option value="<?= e((string) $parentService['id']) ?>"<?= $selectedEmailParent !== null && (string) $selectedEmailParent['id'] === (string) $parentService['id'] ? ' selected' : '' ?>>
                                                <?= e($parentService['name']) ?> / <?= e($parentService['plan_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p id="<?= e($planFragment . '-help') ?>" class="form-text site-catalog-help">
                                        <?php if (!$hasEmailHosting): ?>
                                            Business email needs an active website hosting service.
                                            <?php if ($hostingPlanId !== null): ?>
                                                <a href="#<?= e('plan-' . (string) $hostingPlanId) ?>">View a hosting plan</a>
                                                or <a href="/dashboard#services">check your existing services</a>.
                                            <?php else: ?>
                                                <a href="/dashboard#services">Check your existing services</a>.
                                            <?php endif; ?>
                                        <?php elseif ($websiteHint !== null && $selectedEmailParent !== null): ?>
                                            Initially selected: <?= e((string) $selectedEmailParent['name']) ?>. You can choose a different website.
                                        <?php elseif ($websiteHint !== null): ?>
                                            That website is not available for this email add-on. Choose an active website from the list.
                                        <?php else: ?>
                                            Choose the website that should use this email add-on.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            <?php if (!$freeWebsiteSignup): ?>
                                <p class="site-catalog-order-impact" id="<?= e($planFragment . '-order-help') ?>">
                                    <?php if ($isRawPilot): ?>
                                        Creating the invoice does not charge you or make your site public. Verified payment queues setup. Check your service status for availability.
                                    <?php elseif ($isEmail): ?>
                                        Create order generates an invoice for the number of inboxes you choose. No payment is taken now. Email setup starts after payment is confirmed.
                                    <?php else: ?>
                                        Create order generates an invoice for this plan. No payment is taken now. Website setup starts after payment is confirmed.
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                            <button class="btn btn-primary w-100" type="submit"<?= !$freeWebsiteSignup ? ' aria-describedby="' . e($planFragment . '-order-help') . '"' : '' ?><?= $isEmail && !$canConfigureEmail ? ' disabled' : '' ?>>
                                <?= $isRawPilot ? 'Create raw hosting invoice' : ($freeWebsiteSignup ? 'Start approved free website' : 'Create order') ?>
                            </button>
                        </form>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
<?php if ($hasInboxEstimate): ?>
    <script src="/assets/catalog-inbox-estimate.js" defer></script>
<?php endif; ?>
