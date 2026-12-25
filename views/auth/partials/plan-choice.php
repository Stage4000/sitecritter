<?php if (isset($signup_plan_id)):
    $selected = $signup_plan['selected'] ?? null;
    $alternatives = $signup_plan['alternatives'] ?? [];
    $inlineLimit = 3;
    $entryPath = ($template ?? null) === 'auth/login' ? '/login' : '/register';
    $offerDetails = static function (array $offer, bool $current = false): void { ?>
        <span class="plan-offer" data-offer="<?= (int) $offer['id'] ?>" data-includes-builder="<?= (int) $offer['builder'] ?>"
              data-storage="<?= (int) $offer['storage'] ?>" data-monthly="<?= \App\Services\UsdAmount::minorUnits($offer['price']) ?>">
            <span class="plan-product"><?= e($offer['product']) ?></span>
            <span class="plan-rate">
                <strong class="<?= $current ? 'site-auth-plan-name' : 'plan-option-name' ?>"><?= e($offer['name']) ?></strong>
                <span><strong><?= format_money($offer['price']) ?></strong> USD / month</span>
            </span>
            <span class="plan-includes"><?php if ($offer['storage'] > 0): ?><?= (int) $offer['storage'] ?> GB storage · <?php endif; ?><?= $offer['builder'] ? 'Builder included' : 'No Builder' ?></span>
        </span>
    <?php }; ?>
    <style>
        .site-auth .site-auth-plan { display: block; padding: .875rem 1rem; font-size: .875rem; }
        .site-auth-plan .plan-offer { display: grid; gap: .2rem; color: var(--auth-ink); }
        .site-auth-plan .plan-product, .site-auth-plan .plan-includes, .site-auth-plan .plan-note { color: var(--auth-muted); }
        .site-auth-plan .plan-product { font-weight: 600; font-size: .825rem; }
        .site-auth-plan .plan-rate { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .125rem .5rem; }
        .site-auth-plan .plan-rate strong { font-size: 1rem; }
        .site-auth-plan .plan-rate > span { font-size: .8125rem; font-variant-numeric: tabular-nums; }
        .site-auth-plan .plan-note { display: block; margin-block-start: .375rem; }
        .site-auth-plan details { margin-block: .625rem -.5rem; border-top: 1px solid var(--auth-edge); }
        .site-auth-plan details[open] { margin-block-end: 0; }
        .site-auth-plan summary, .site-auth-plan a { color: var(--auth-accent); font-weight: 650; text-underline-offset: .2em; }
        .site-auth-plan summary { min-height: 44px; padding-block: .75rem; cursor: pointer; }
        .site-auth-plan summary:focus-visible { outline: 3px solid var(--auth-accent); outline-offset: 3px; }
        .site-auth-plan .plan-option {
            display: block; width: 100%; margin-block-start: .75rem; padding: .75rem; text-align: start;
            border: 1px solid var(--auth-control-edge); border-radius: .625rem; background: var(--auth-surface);
            color: var(--auth-accent); font-weight: 400; text-decoration: none;
        }
        .site-auth-plan .plan-option:is(:hover,:focus-visible) { border-color: var(--auth-accent); background: var(--auth-wash); }
        .site-auth-plan .plan-option-name { color: var(--auth-accent); text-decoration: underline; text-underline-offset: .2em; }
        .site-auth-plan .plan-all { display: inline-flex; align-items: center; min-height: 44px; }
    </style>
    <aside class="site-auth-plan" aria-labelledby="signup-plan-heading">
        <h2 class="visually-hidden" id="signup-plan-heading">Website plan</h2>
        <div data-current-plan aria-live="polite" aria-atomic="true" tabindex="-1">
            <?php if ($selected !== null): ?>
                <?php $offerDetails($selected, true); ?>
                <?php if (!$alternatives): ?>
                    <span class="plan-note">You’ll review the latest price before ordering.</span>
                <?php endif; ?>
            <?php else: ?>
                <strong>That plan can’t be confirmed right now.</strong>
                <span class="plan-note">You can continue and review plans after signing in.</span>
                <?php if (!empty($signup_plan['approval'])): ?>
                    <span class="plan-note">Free website plans require account approval.</span>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php if (!empty($selected['builder']) || in_array(true, array_column($alternatives, 'builder'), true)): ?>
            <?php require dirname(__DIR__, 2) . '/public/partials/kept-design.php'; ?>
        <?php endif; ?>
        <?php if ($alternatives): ?>
            <div class="signup-plan-actions">
            <details>
                <summary><?= $selected ? 'Change plan' : 'Choose a plan' ?></summary>
                <span>Domain registration and business email are separate. You’ll review the latest price before ordering.</span>
                <span class="plan-note" data-new-tab>Each plan opens in a new tab. Your entries stay here.</span>
                <?php foreach (array_slice($alternatives, 0, $inlineLimit) as $offer): ?>
                    <a class="plan-option" href="<?= $entryPath ?>?plan=<?= (int) $offer['id'] ?>" target="_blank" rel="noopener noreferrer">
                        <span class="visually-hidden">Choose </span>
                        <?php $offerDetails($offer); ?>
                        <span class="visually-hidden"> (new tab)</span>
                    </a>
                <?php endforeach; ?>
                <?php if (count($alternatives) > $inlineLimit): ?>
                    <a class="plan-all" href="/#website-plans" target="_blank" rel="noopener noreferrer">Compare all plans (new tab)</a>
                <?php endif; ?>
            </details>
            <?php if (count($alternatives) + (int) ($selected !== null) > 1): ?>
                <button type="button" data-plan-compare aria-label="Compare plans" aria-haspopup="dialog" hidden>
                    <svg viewBox="0 0 20 20" width="18" height="18" stroke="currentColor" stroke-width="1.7" fill="none" aria-hidden="true">
                        <rect x="2" y="4" width="6" height="12" rx="1.5"/><rect x="12" y="4" width="6" height="12" rx="1.5"/>
                    </svg>
                    <span>Compare<span> plans</span></span>
                </button>
                <?php require __DIR__ . '/plan-comparison.php'; ?>
            <?php endif; ?>
            </div>
        <?php endif; ?>
    </aside>
    <?php if ($alternatives) require __DIR__ . '/plan-choice-script.php'; ?>
<?php endif; ?>
