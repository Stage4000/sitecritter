<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/catalog' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$catalog_read_failed, $domainOffers, $domainPricesUnavailable] = $scope('catalog_read_failed', 'domainOffers', 'domainPricesUnavailable');
    [$annualDomain, $canConfigureEmail, $displaySections, $emailParent, $emailParents] = $scope('annualDomain', 'canConfigureEmail', 'displaySections', 'emailParent', 'emailParents');
    [$email_parent_services, $email_website_hint, $enrollment, $firstPlanBySection, $freeWebsiteSignup] = $scope('email_parent_services', 'email_website_hint', 'enrollment', 'firstPlanBySection', 'freeWebsiteSignup');
    [$free_website_enrollments, $hasEmailHosting, $hasInboxEstimate, $hostingPlanId, $inboxLimit] = $scope('free_website_enrollments', 'hasEmailHosting', 'hasInboxEstimate', 'hostingPlanId', 'inboxLimit');
    [$inboxUnitCents, $isDomain, $isEmail, $isRawPilot, $label] = $scope('inboxUnitCents', 'isDomain', 'isEmail', 'isRawPilot', 'label');
    [$model, $modelRate, $parentService, $perInbox, $plan] = $scope('model', 'modelRate', 'parentService', 'perInbox', 'plan');
    [$planFragment, $planSectionDescriptions, $planSections, $planType, $plans] = $scope('planFragment', 'planSectionDescriptions', 'planSections', 'planType', 'plans');
    [$plansBySection, $rateReady, $sectionType, $selectedEmailParent, $signupPlan] = $scope('plansBySection', 'rateReady', 'sectionType', 'selectedEmailParent', 'signupPlan');
    [$signupPlanId, $signup_plan_id, $signup_trial_links, $type, $websiteHint] = $scope('signupPlanId', 'signup_plan_id', 'signup_trial_links', 'type', 'websiteHint');
    [$website_plans_from_dashboard, $website_plans_only, $websitePlansOnly] = $scope('website_plans_from_dashboard', 'website_plans_only', 'websitePlansOnly');
}

use App\Services\FreeWebsiteSignup;
use App\Services\MailboxSeatReservation;
use App\Services\PublicPlanComparison;
use App\Services\RecurringPrice;
use App\Services\UsdAmount;

$websitePlansOnly = ($website_plans_only ?? false) === true;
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
$signupPlanId = $signup_plan_id ?? null;
$signupPlan = null;
$planSections = ['website_hosting' => 'Website hosting', 'email_service' => 'Business email', 'domain_service' => 'Domains'];
$planSectionDescriptions = [
    'website_hosting' => 'Compare storage and check which plans include Visual Builder.',
    'email_service' => 'Add inboxes to an active hosting service.',
    'domain_service' => !empty($domainPricesUnavailable)
        ? 'We couldn’t load registration and renewal prices. Your saved domains are unchanged.'
        : (!empty($domainOffers)
            ? 'Try a domain without buying hosting. This is a simulation. No payment or live registration.'
            : 'Standalone ordering is unavailable. Check your website’s domain tools for existing registrations.'),
];
$firstPlanBySection = [];
$plansBySection = [];
foreach ($plans as $plan) {
    $planType = $plan['service_type'];
    if ($planType === 'website_hosting' && (string) $plan['id'] === $signupPlanId) {
        $signupPlan = $plan;
    } else {
        $plansBySection[$planType][] = $plan;
    }
}
// The choice is a navigation hint. Move the current catalog row, including its own
// form, so visual, reading and keyboard order agree even without JavaScript.
if ($signupPlan !== null) {
    $plansBySection['website_hosting'] ??= [];
    array_unshift($plansBySection['website_hosting'], $signupPlan);
}
$displaySections = array_keys($planSections);
foreach (array_keys($plansBySection) as $type) {
    if (isset($planSections[$type])) {
        $firstPlanBySection[$type] = (int) $plansBySection[$type][0]['id'];
    } else {
        $displaySections[] = $type;
    }
}
$hostingPlanId = $firstPlanBySection['website_hosting'] ?? null;
$hasWebsiteComparison = count($plansBySection['website_hosting'] ?? []) > 1;
// The same projection as the public pricing page, from this account's
// already filtered catalog. Private and approval plans never enter estimates.
$budgetOffers = PublicPlanComparison::fromPlans(array_filter(
    $plans, static fn (array $offer): bool => isset($offer['currency'])
));
$budgetCents = array_column($budgetOffers['websites'], 'cents', 'id');
$hasBudget = count($budgetCents) > 1 || ($budgetCents !== [] && $budgetOffers['email'] !== []);
?>
<style>
.site-catalog { overflow-wrap: anywhere; container-type: inline-size; }
.site-catalog .site-catalog-hero {
    padding: .7rem clamp(1rem, 2.4vw, 2rem) 1rem;
    grid-template-columns: minmax(0, 1fr) min(23%, 13rem);
    gap: .6rem;
    background: linear-gradient(125deg, var(--dash-surface) 65%, var(--dash-next) 65%);
    border-radius: 1rem;
}
.site-catalog .site-catalog-guide { inline-size: 100%; }
.site-catalog .site-catalog-hero::before { inset-inline-start: 68%; }
.site-catalog .site-catalog-kicker { display: inline-flex; align-items: center; gap: .4rem; min-height: 44px; }
.site-catalog .site-catalog-heading .btn-primary {
    color: var(--dash-on-action);
    border-color: var(--dash-action);
}
.site-catalog .site-catalog-heading h1 { margin: 0 0 .35rem; font-size: clamp(1.65rem, 3.3vw, 2.25rem); }
@container (max-width: 12rem) {
    .site-catalog .site-catalog-heading h1 { font-size: 1.125rem; line-height: 1.2; }
}
.site-catalog .site-catalog-lead { margin: 0; font-size: 1rem; max-inline-size: 58ch; }
.site-catalog .site-catalog-lead a { font-weight: 650; }
.site-catalog .site-billing-note {
    grid-template-columns: auto 1fr;
    padding: .85rem 1.1rem;
    gap: .4rem 1.2rem;
    font-size: .9rem;
    background: var(--dash-surface);
}
.site-catalog .site-billing-note h2 { margin: 0; font-size: .95rem; }
.site-catalog .site-catalog-group { margin-block: 1.6rem 2.5rem; }
.site-catalog .site-catalog-group-heading {
    flex-direction: row;
    align-items: start;
    gap: .45rem;
    margin: 0 0 1rem;
    padding: 0;
    border: 0;
}
.site-catalog .site-catalog-group-heading h2 { font-size: 1.4rem; font-weight: 700; color: var(--dash-ink); }
.site-catalog .site-catalog-group-heading > span { padding-top: .25rem; }
.site-catalog .catalog-grid { display: grid; gap: 1.25rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); }
.site-catalog .site-catalog-plan { container-type: inline-size; }
.site-catalog .site-catalog-plan .card { display: grid; grid-template-rows: 1fr auto; }
.site-catalog :is(.catalog-summary, .catalog-checkout) { padding: 1.35rem; min-width: 0; }
.site-catalog .catalog-summary { position: relative; }
.site-catalog .catalog-summary::before {
    content: "";
    position: absolute;
    inset: .7rem .7rem auto auto;
    width: 2.5rem;
    height: .75rem;
    background: repeating-linear-gradient(115deg, transparent 0 4px, var(--dash-edge) 4px 6px);
}
.site-catalog [data-signup-choice] .catalog-summary::before { display: none; }
.site-catalog .site-catalog-choice-label { color: var(--dash-action); margin-bottom: .35rem; }
.site-catalog .catalog-selected {
    float: inline-end;
    margin-inline-start: .5rem;
    max-width: 100%;
    padding: .2rem .6rem;
    border-radius: .5rem;
    background: var(--dash-next);
}
.site-catalog .domain-rates {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
    gap: 1rem;
    margin: 1.25rem 0 0;
    overflow-wrap: anywhere;
}
.site-catalog .domain-rates > div { border-block-start: 1px solid var(--dash-edge); padding-top: .8rem; }
.site-catalog .domain-rates dt { font-size: .95rem; font-weight: 550; color: var(--dash-muted); }
.site-catalog .domain-rates dd { margin: .2rem 0 0; font-size: 1.4rem; line-height: 1.3; font-weight: 700; font-variant-numeric: tabular-nums; }
.site-catalog .domain-action { display: inline-flex; justify-content: center; align-items: center; min-height: 44px; overflow-wrap: anywhere; }
.site-catalog .catalog-summary h3 { font-size: 1.3rem; font-weight: 680; margin-bottom: .5rem; }
.site-catalog .catalog-summary ul { color: var(--dash-muted); margin-bottom: 0; }
.site-catalog .catalog-summary li:last-child { margin-bottom: 0; }
.site-catalog .catalog-summary a { display: inline-flex; min-height: 44px; align-items: center; margin-top: .5rem; }
.site-catalog .catalog-checkout { background: var(--dash-canvas); border-block-start: 1px solid var(--dash-edge); }
.site-catalog .catalog-checkout > p:last-child { margin-bottom: 0; }
.site-catalog .catalog-checkout .form-label { font-size: .92rem; font-weight: 650; }
.site-catalog .catalog-checkout :is(input, select, button) { min-height: 44px; min-width: 0; max-width: 100%; }
.site-catalog :is(.budget-fields, .catalog-checkout) select { max-inline-size: 100%; overflow: clip; text-overflow: ellipsis; }
.site-catalog .catalog-checkout .btn { font-weight: 650; border-radius: .6rem; }
.site-catalog .catalog-checkout .btn:disabled { color: var(--dash-muted); background: var(--dash-subtle); border-color: var(--dash-edge); opacity: 1; }
.site-catalog .catalog-checkout [role="status"] { color: var(--dash-ink); font-weight: 700; }
.site-catalog [data-inbox-selected-parent] { color: var(--dash-ink); overflow-wrap: anywhere; }
.site-catalog .catalog-checkout summary { min-height: 44px; padding-block: .6rem; color: var(--dash-action); font-weight: 650; }
.site-catalog .catalog-checkout summary:focus-visible { outline: 3px solid var(--dash-action); outline-offset: 2px; }
.site-catalog .site-catalog-order-impact { padding: 0; background: none; margin: 0 0 1rem; border: 0; }
@container (min-width: 40rem) {
    .site-catalog-plan > .card.h-100 { grid-template-columns: repeat(2, minmax(0, 1fr)); grid-template-rows: auto; }
    .site-catalog .catalog-checkout { display: grid; align-content: center; border-block: 0; border-inline-start: 1px solid var(--dash-edge); }
}
@container (max-width: 22rem) {
    .site-catalog :is(.catalog-summary, .catalog-checkout) { padding: 1rem; }
    .site-catalog .catalog-summary::before { display: none; }
    .site-catalog .catalog-selected { float: none; margin-inline-start: 0; width: fit-content; }
}
@media (max-width: 36rem) {
    .site-catalog .site-billing-note { grid-template-columns: minmax(0, 1fr); }
    .site-catalog .site-catalog-hero { padding: .5rem .9rem .9rem; }
    .site-catalog .site-catalog-group-heading > span { display: none; }
    .site-catalog .site-catalog-sections { gap: .4rem; }
    .site-catalog .site-catalog-sections a { padding-inline: .55rem; font-size: .85rem; }
    .site-catalog .site-catalog-sections span { display: none; }
}
@container (max-width: 21rem) {
    .site-catalog .site-catalog-sections a { flex: 1 1 0; justify-content: center; text-align: center; padding-inline: .25rem; }
}
/* Give zoomed text the full line before breaking words beside decorative artwork. */
@container (max-width: 16rem) {
    .site-catalog .site-catalog-hero { grid-template-columns: minmax(0, 1fr); }
    .site-catalog :is(.site-catalog-guide, .site-catalog-kicker span) { display: none; }
    .site-catalog .site-catalog-sections { flex-direction: column; }
    .site-catalog :is(.site-catalog-hero, .site-billing-note, .catalog-summary, .catalog-checkout) { padding-inline: .5rem; }
}
<?php if ($hasWebsiteComparison) { readfile(dirname(__DIR__, 2) . '/public/assets/catalog-comparison.css'); } ?>
<?php if ($hasBudget) { readfile(dirname(__DIR__, 2) . '/public/assets/catalog-budget.css'); } ?>
</style>
<div class="container site-catalog py-3">
    <div class="site-catalog-hero">
        <div class="site-catalog-heading">
            <?php if ($websitePlansOnly): ?>
                <?php if (($website_plans_from_dashboard ?? false) === true): ?>
                    <a class="site-catalog-kicker" href="/dashboard#websites"><span aria-hidden="true">←</span> Back to Dashboard websites</a>
                <?php else: ?>
                    <a class="site-catalog-kicker" href="/websites"><span aria-hidden="true">←</span> Back to Websites</a>
                <?php endif; ?>
            <?php else: ?>
                <a class="site-catalog-kicker" href="/dashboard"><span aria-hidden="true">←</span> Back to dashboard</a>
            <?php endif; ?>
            <?php if (!empty($catalog_read_failed)): ?>
                <h1>We couldn’t load plans</h1>
                <p class="site-catalog-lead">Try again to check current prices and availability. You can still manage your services from the dashboard.</p>
                <!-- A relative link to this document repeats the GET with the original plan and website hints. -->
                <a class="btn btn-primary mt-3" href="">Try again</a>
            <?php else: ?>
                <h1><?= $websitePlansOnly ? ($plans ? 'Choose a website plan' : 'Website plans') : ($plans ? 'Choose a plan' : 'Plan availability') ?></h1>
                <?php if ($signupPlanId !== null): ?>
                    <p class="site-catalog-lead" role="status">
                        <?php if ($signupPlan !== null): ?>
                            <a href="#<?= e('plan-' . $signupPlanId) ?>">Review <?= e($signupPlan['name']) ?></a> before placing an order.
                        <?php else: ?>
                            Your earlier plan choice is no longer available.<?php if ($hostingPlanId !== null): ?> Choose from the current plans below.<?php endif; ?>
                        <?php endif; ?>
                    </p>
                <?php elseif ($plans): ?>
                    <p class="site-catalog-lead catalog-intro">Review what’s included and how you’ll be billed.</p>
                <?php endif; ?>
                <?php if ($websitePlansOnly): ?><a class="btn btn-outline-secondary" href="/catalog">View all plans</a><?php endif; ?>
            <?php endif; ?>
        </div>
        <img class="site-catalog-guide" src="/assets/scenes/sitecritter-guide-red-v2-1024.webp" width="320" height="213" alt="" decoding="async">
    </div>

    <?php if (!empty($catalog_read_failed)): ?>
</div>
    <?php return; endif; ?>

    <?php if (count($firstPlanBySection) > 1): ?>
        <nav class="site-catalog-sections" aria-label="Plan categories">
            <?php foreach ($planSections as $type => $label): ?>
                <?php if (isset($firstPlanBySection[$type])): ?>
                    <a href="#plan-<?= $firstPlanBySection[$type] ?>"><?= e($label) ?><span aria-hidden="true">↓</span></a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <?php if (isset($firstPlanBySection['website_hosting']) || isset($firstPlanBySection['email_service'])): ?>
        <aside class="site-billing-note" aria-labelledby="plan-order-note">
            <h2 id="plan-order-note">Before you order</h2>
            <p>Ordering a paid plan creates an invoice. Setup starts after payment.<?php if (array_filter($plans, [FreeWebsiteSignup::class, 'eligible'])): ?> Approved free websites do not create an invoice.<?php endif; ?></p>
        </aside>
    <?php endif; ?>

    <?php if (!$plans): ?>
        <p class="site-catalog-empty"><?= $websitePlansOnly
            ? 'No website plans are available right now. You can still manage the websites you already have.'
            : 'No plans are available right now. You can still manage existing services from your dashboard.' ?></p>
    <?php endif; ?>
    <?php if (($signup_trial_links['recorded'] ?? null) !== null): ?>
        <p><a href="/trials/<?= e((string)$signup_trial_links['recorded']) ?>">View your recorded trial terms and dates</a></p>
    <?php endif; ?>
    <?php foreach ($displaySections as $sectionType): ?>
        <?php
            if (!isset($plansBySection[$sectionType])) continue;
            $compareWebsites = $sectionType === 'website_hosting' && $hasWebsiteComparison;
        ?>
        <section class="site-catalog-group" aria-labelledby="<?= e('catalog-' . $sectionType) ?>">
            <div class="site-catalog-group-heading">
                <div>
                    <h2 id="<?= e('catalog-' . $sectionType) ?>"><?= e($planSections[$sectionType] ?? 'More services') ?></h2>
                    <?php if ($sectionType !== 'website_hosting' || $compareWebsites): ?>
                        <p><?= e($planSectionDescriptions[$sectionType] ?? 'Review the available service options for your account.') ?></p>
                    <?php endif; ?>
                </div>
                <span><?= count($plansBySection[$sectionType]) ?> <?= count($plansBySection[$sectionType]) === 1 ? 'option' : 'options' ?></span>
                <?php if ($sectionType === 'website_hosting' && $hasBudget): ?>
                    <button class="budget-trigger" type="button" aria-expanded="false" aria-controls="catalog-budget" hidden>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                            <rect x="4" y="2" width="16" height="20" rx="3"/><path d="M8 7h8m-8 5h.4m3.4 0h.4m3.4 0h.4m-8 5h.4m3.4 0h.4m3.4 0h.4"/>
                        </svg>
                        <span>Estimate costs</span>
                    </button>
                <?php endif; ?>
            </div>
            <?php if ($sectionType === 'website_hosting' && $hasBudget) require __DIR__ . '/partials/catalog-budget.php'; ?>
            <?php if ($sectionType === 'domain_service' && !empty($domainPricesUnavailable)): ?>
                <a class="btn btn-outline-primary domain-action mb-3" href="/catalog#catalog-domain_service">Check domain prices again</a>
            <?php endif; ?>
            <div class="catalog-grid<?= $compareWebsites ? ' catalog-compare' : '' ?>">
        <?php foreach ($plansBySection[$sectionType] as $plan): ?>
            <?php
                $isEmail = $plan['service_type'] === 'email_service';
                $isDomain = $plan['service_type'] === 'domain_service';
                $isRawPilot = $plan['service_type'] === 'website_hosting'
                    && in_array($plan['raw_hosting_pilot'] ?? null, [1, '1', true], true);
                $model = $plan['billing_model'] ?? null;
                $perInbox = $isEmail && $model === 'email_per_inbox_month';
                $annualDomain = $isDomain && $model === 'domain_annual';
                // Keep both amounts from the same offer read. A plan may have changed since the catalog loaded.
                $domainOffer = $annualDomain && empty($domainPricesUnavailable) ? ($domainOffers[$plan['id']] ?? null) : null;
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
                $freeWebsiteSignup = FreeWebsiteSignup::eligible($plan);
                $enrollment = $freeWebsiteSignup ? ($free_website_enrollments[(int) $plan['id']] ?? null) : null;
                $chosen = $signupPlan !== null && (string) $plan['id'] === $signupPlanId;
                $budgetRate = $hasBudget && $sectionType === 'website_hosting' ? ($budgetCents[$plan['id']] ?? null) : null;
                $displayPrice = $freeWebsiteSignup ? 'Free' : null;
                $priceUnit = '';
                if ($annualDomain && $domainOffer === null && empty($domainPricesUnavailable)) {
                    try {
                        $reference = RecurringPrice::line($modelRate, $plan['currency'] ?? 'USD', 1);
                        $displayPrice = format_money($reference['unit']);
                        $priceUnit = ' / year';
                    } catch (RuntimeException) {
                        // Do not promote a missing or unsupported rate into a dollar price.
                    }
                } elseif ($perInbox && $rateReady) {
                    $displayPrice = format_money($modelRate);
                    $priceUnit = ' per inbox / month';
                } elseif (!$isDomain && !$perInbox && !$freeWebsiteSignup) {
                    $displayPrice = format_money($plan['price_monthly']);
                    $priceUnit = ' / month';
                }
            ?>
            <article class="site-catalog-plan" id="<?= e($planFragment) ?>" tabindex="-1" aria-labelledby="<?= e($planFragment . '-name') ?>"<?= $chosen ? ' data-signup-choice' : '' ?><?= $budgetRate !== null ? ' data-budget-cents="' . (int) $budgetRate . '"' : '' ?>>
                <div class="card h-100">
                    <div class="catalog-summary">
                        <?php if ($chosen): ?>
                            <p class="site-catalog-choice-label catalog-selected"><?= $compareWebsites ? 'Your earlier choice' : 'Your plan choice' ?></p>
                            <?php if ($budgetRate !== null): ?>
                                <button class="budget-jump" type="button" aria-controls="catalog-budget" hidden>Check my budget</button>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (strcasecmp(trim($plan['product_name']), $planSections[$sectionType] ?? '') !== 0
                            && strcasecmp(trim($plan['product_name']), trim($plan['name'])) !== 0): ?>
                            <p class="site-catalog-plan-product"><?= e($plan['product_name']) ?></p>
                        <?php endif; ?>
                        <h3 id="<?= e($planFragment . '-name') ?>"><?= e($plan['name']) ?></h3>
                        <?php if ($isRawPilot): ?>
                            <p class="site-catalog-choice-label">Private hosting pilot</p>
                            <p>The platform owner manages your approved custom site without converting it to Builder. Contact support to plan the move before making any changes.</p>
                        <?php endif; ?>
                        <?php if ($domainOffer !== null): ?>
                            <dl class="domain-rates" aria-label="Prices for .<?= e($domainOffer['suffix']) ?>">
                                <div>
                                    <dt>First year</dt>
                                    <dd><?= e(format_money($domainOffer['registration'])) ?> USD</dd>
                                </div>
                                <div>
                                    <dt>Annual renewal</dt>
                                    <dd><?= e(format_money($domainOffer['renewal'])) ?> USD</dd>
                                </div>
                            </dl>
                        <?php elseif (!$compareWebsites && $displayPrice !== null): ?>
                            <?php if ($isDomain): ?><p class="small mb-1">Catalog reference only</p><?php endif; ?>
                            <div class="site-catalog-price fw-bold"><?= e($displayPrice) ?><?php if ($priceUnit !== ''): ?><span class="text-muted"><?= e($priceUnit) ?></span><?php endif; ?></div>
                        <?php endif; ?>
                        <?php if (!$compareWebsites && !$isDomain): ?>
                            <ul>
                                <?php if ($perInbox): ?>
                                    <li><?= number_format(MailboxSeatReservation::PURCHASED_QUOTA_MB) ?> MB per inbox</li>
                                <?php else: ?>
                                    <li><?= e((string) $plan['storage_gb']) ?> GB storage</li>
                                <?php endif; ?>
                                <?php if ($isEmail): ?>
                                    <?php if ($perInbox && $rateReady): ?>
                                        <li>Up to <?= $inboxLimit ?> <?= $inboxLimit === 1 ? 'inbox' : 'inboxes' ?></li>
                                    <?php elseif (!$perInbox): ?>
                                        <li><?= e((string) $plan['email_accounts']) ?> mailbox slots</li>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <li><?= $plan['builder_enabled'] ? 'Visual Builder included' : 'Hosting only · No Builder' ?></li>
                                    <?php if ($plan['builder_enabled']): ?>
                                        <li><?= $freeWebsiteSignup
                                            ? 'Enable Builder on a new empty website after setup'
                                            : 'Start with a template or a blank page once setup is complete' ?></li>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if (!$isRawPilot && in_array((int)$plan['id'],$signup_trial_links['plans'] ?? [],true)): ?>
                            <a href="/trials/<?= e((string)$plan['id']) ?>">Review trial terms</a>
                        <?php endif; ?>
                    </div>
                    <?php if ($compareWebsites): ?>
                        <?php // Keep reviews independent so opening a later plan cannot move a submit button under the pointer. ?>
                        <details class="catalog-review"<?= $chosen ? ' open' : '' ?>>
                            <summary aria-labelledby="<?= e($planFragment . '-review ' . $planFragment . '-name') ?>" aria-describedby="<?= e($planFragment . '-facts') ?>">
                                <span class="catalog-facts" id="<?= e($planFragment . '-facts') ?>">
                                    <span class="site-catalog-price fw-bold">
                                        <?= e($displayPrice) ?>
                                        <?php if ($freeWebsiteSignup): ?>
                                            <span class="catalog-approval"><?= $enrollment === null ? 'Approval required' : ($enrollment['started'] ? 'Approval used' : 'Approved for your account') ?></span>
                                        <?php else: ?>
                                            <span><?= e($priceUnit) ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <span>Storage <strong><?= e((string) $plan['storage_gb']) ?> GB</strong></span>
                                    <span>Visual Builder
                                        <?php if ($plan['builder_enabled']): ?><strong class="catalog-included">Included</strong>
                                        <?php else: ?><strong>Not included</strong><?php endif; ?>
                                    </span>
                                </span>
                                <span class="catalog-review-toggle" id="<?= e($planFragment . '-review') ?>">Review</span>
                            </summary>
                    <?php endif; ?>
                    <div class="catalog-checkout">
                        <?php if ($chosen && !empty($plan['builder_enabled']) && \App\Services\PlatformSuperAdmin::isDirectSession()): ?>
                            <?php require dirname(__DIR__) . '/public/partials/kept-design.php'; ?>
                        <?php endif; ?>
                        <?php if ($domainOffer !== null): ?>
                            <a class="btn btn-outline-primary w-100 domain-action" href="/domains?ending=<?= e($domainOffer['suffix']) ?>">Find a domain ending in .<?= e($domainOffer['suffix']) ?></a>
                        <?php elseif ($isDomain && !empty($domainPricesUnavailable)): ?>
                            <p>Prices unavailable</p>
                        <?php elseif ($isDomain): ?>
                            <p>Standalone checkout isn’t available here.</p>
                            <a class="btn btn-outline-primary w-100" href="/dashboard#services">Find your website</a>
                        <?php else: ?>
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
                        <form method="post" action="<?= $freeWebsiteSignup ? '/orders/free-website' : '/orders' ?>" aria-labelledby="<?= e($planFragment . '-name') ?>">
                            <?= csrf_input() ?>
                            <input type="hidden" name="plan_id" value="<?= e((string) $plan['id']) ?>">
                            <?php if (!$freeWebsiteSignup): ?>
                                <input type="hidden" name="purchase_request_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
                                <input type="hidden" name="reviewed_offer" value="<?= e(\App\Services\CatalogOrderReceipt::offerVersion($plan)) ?>">
                            <?php endif; ?>
                            <?php if ($isEmail): ?>
                                <?php if (!$canConfigureEmail): ?>
                                    <p id="<?= e($planFragment . '-help') ?>">
                                        <?php if ($perInbox && !$rateReady): ?>
                                            This email plan can’t be ordered right now.
                                        <?php elseif (!$hasEmailHosting): ?>
                                            Business email needs an active website hosting service.
                                            <?php if ($hostingPlanId !== null): ?>
                                                <a href="#<?= e('plan-' . (string) $hostingPlanId) ?>">View a hosting plan</a>
                                                or <a href="/dashboard#services">check your existing services</a>.
                                            <?php else: ?>
                                                <a href="/dashboard#services">Check your existing services</a>.
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </p>
                                    <details>
                                        <summary>Preview email setup</summary>
                                <?php endif; ?>
                                <?php if ($perInbox && $inboxLimit > 0 && $rateReady): ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($planFragment . '-inboxes') ?>">Number of inboxes</label>
                                        <input class="form-control" type="number" id="<?= e($planFragment . '-inboxes') ?>" name="inbox_quantity" min="1" max="<?= $inboxLimit ?>" step="1" value="1" required aria-describedby="<?= e($planFragment . '-inbox-help') ?>" <?= !$canConfigureEmail ? 'disabled' : '' ?><?= $canConfigureEmail && $inboxUnitCents !== null ? ' data-inbox-unit-cents="' . $inboxUnitCents . '"' : '' ?>>
                                        <p class="form-text" id="<?= e($planFragment . '-inbox-help') ?>">The monthly invoice is the price per inbox times the number you choose.</p>
                                        <?php if ($canConfigureEmail): $hasInboxEstimate = true; ?>
                                            <p class="small mb-0" data-inbox-monthly-estimate role="status" aria-atomic="true" hidden></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($planFragment . '-hosting') ?>">Website hosting service</label>
                                    <select class="form-select" id="<?= e($planFragment . '-hosting') ?>" name="parent_service_id" aria-describedby="<?= e($planFragment . '-help') ?>" <?= $canConfigureEmail ? 'required' : 'disabled' ?>>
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
                                    <?php if ($canConfigureEmail && $perInbox): ?>
                                        <p class="form-text mb-1" data-inbox-selected-parent aria-hidden="true" hidden>
                                            <strong>Selected website:</strong> <span data-inbox-selected-parent-text></span>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($canConfigureEmail): ?>
                                        <p id="<?= e($planFragment . '-help') ?>" class="form-text site-catalog-help"<?= $perInbox && $selectedEmailParent !== null ? ' data-inbox-initial-help' : '' ?>>
                                            <?php if ($selectedEmailParent !== null && ($websiteHint !== null || $perInbox)): ?>
                                                Initially selected: <?= e((string) $selectedEmailParent['name']) ?><?= $perInbox ? ' / ' . e((string) $selectedEmailParent['plan_name']) : '' ?>.<?= !$perInbox || count($emailParents) > 1 ? ' You can choose a different website.' : ' This is your only active hosting service.' ?>
                                            <?php elseif ($websiteHint !== null): ?>
                                                That website is not available for this email add-on. Choose an active website from the list.
                                            <?php else: ?>
                                                Choose the website that should use this email add-on.
                                            <?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$canConfigureEmail): ?>
                                    </details>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($isRawPilot || (!$freeWebsiteSignup && $plan['service_type'] === 'website_hosting' && !empty($plan['builder_enabled']))): ?>
                                <div class="site-catalog-order-impact" id="<?= e($planFragment . '-order-help') ?>">
                                    <p class="mb-2"><?= $isRawPilot
                                        ? 'Creating the invoice does not charge you or make your site public. Verified payment queues setup.'
                                        : 'Create order generates an invoice for this plan. No payment is taken now. Website setup starts after payment is confirmed.' ?></p>
                                    <ul class="pt-2 mb-0" role="list">
                                        <li><strong>First month.</strong> Pay <?= e($displayPrice) ?> up front. <?= $isRawPilot
                                            ? 'Your full month starts when we verify your site is usable.'
                                            : 'Your full month starts when Builder is ready to edit. You decide when to publish.' ?> <?= $isRawPilot
                                            ? 'If that date is missing next month, we use its last day.'
                                            : 'If the start date doesn’t exist next month, we use its last day.' ?></li>
                                        <li><strong>Partial month.</strong> We prorate any gap to the first using the actual month length in UTC and round once to cents. Under $0.50 is free and never carries over. At $0.50 or more, you pay the exact prorated amount.</li>
                                        <li class="mb-0"><strong>Then <?= e($displayPrice) ?></strong> is due on the first of each month.</li>
                                    </ul>
                                </div>
                            <?php elseif (!$freeWebsiteSignup): ?>
                                <p class="site-catalog-order-impact" id="<?= e($planFragment . '-order-help') ?>">
                                    <?php if ($perInbox): ?>
                                        Create order generates an invoice for the number of inboxes you choose. No payment is taken now. Email setup starts after payment is confirmed.
                                    <?php elseif ($isEmail): ?>
                                        Create order generates an invoice for the flat monthly rate. No payment is taken now. Email setup starts after payment is confirmed.
                                    <?php else: ?>
                                        Create order generates an invoice for this plan. No payment is taken now. Website setup starts after payment is confirmed.
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                            <button class="btn btn-primary w-100" type="submit"<?= !$freeWebsiteSignup ? ' aria-describedby="' . e($planFragment . '-order-help') . '"' : '' ?><?= $isEmail && !$canConfigureEmail ? ' disabled' : '' ?>>
                                <?= $isRawPilot ? 'Create raw hosting invoice' : ($freeWebsiteSignup ? 'Start approved free website' : 'Create order') ?>
                                <?php if ($compareWebsites && !$isRawPilot): ?><span class="visually-hidden"> for <?= e($plan['name']) ?></span><?php endif; ?>
                            </button>
                        </form>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php if ($compareWebsites): ?></details><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
<?php if ($hasInboxEstimate): ?>
    <script src="/assets/catalog-inbox-estimate.js?v=2" defer></script>
<?php endif; ?>
