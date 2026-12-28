<?php
$offers = $signup_guide['websites'] ?? [];
if (!$offers): ?>
    <p class="site-auth-intro"><?= !empty($signup_guide['approval'])
        ? 'Free website plans require account approval.'
        : 'Website plans are unavailable right now.' ?> You can still create an account.</p>
<?php else:
    $multiple = count($offers) > 1;
    $types = array_column($offers, 'builder');
    $mixed = count(array_unique($types)) > 1;
    $rates = array_column($offers, 'price', 'cents');
    ksort($rates, SORT_NUMERIC);
    $title = $multiple ? 'Find a website plan' : 'View website plan';
    require __DIR__ . '/register-plans-style.php';
?>
<div class="register-guide">
    <svg width="0" height="0" aria-hidden="true" class="guide-symbols">
        <symbol id="guide-builder" viewBox="0 0 96 76" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linejoin="round" stroke-linecap="round">
            <rect class="guide-paper" x="9" y="10" width="72" height="51" rx="6"/>
            <path d="M9 22h72M17 16h.5m5.5 0h.5m5.5 0h.5"/>
            <rect class="guide-color" x="17" y="30" width="21" height="5" rx="1"/>
            <path d="M17 42h18m-18 6h12"/>
            <rect class="guide-tint" x="47" y="30" width="26" height="21" rx="2"/>
            <path d="m47 47 7-7 5 4 6-7 8 8"/>
            <path class="guide-color" d="m41 46 24 10-9 3 6 9-6 4-6-10-6 7z"/>
            <path d="M86 5v10m-5-5h10"/>
        </symbol>
        <symbol id="guide-files" viewBox="0 0 96 76" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linejoin="round" stroke-linecap="round">
            <path class="guide-tint" d="M9 56V15q0-5 5-5h20l7 7h31q5 0 5 5v34z"/>
            <rect class="guide-paper" x="13" y="24" width="70" height="38" rx="5"/>
            <path d="m31 37-7 6 7 6m18-12 7 6-7 6m-7-15-5 18"/>
            <circle class="guide-color" cx="75" cy="56" r="15"/>
            <path class="guide-inverse" d="M75 64V49m-7 7 7-7 7 7"/>
            <path d="M86 7v10m-5-5h10"/>
        </symbol>
    </svg>
    <details>
        <summary class="guide-trigger">
            <svg aria-hidden="true" viewBox="0 0 96 76"><use href="#<?= in_array(true, $types, true) ? 'guide-builder' : 'guide-files' ?>"/></svg>
            <span class="guide-label">
                <strong><?= $title ?></strong>
                <span class="guide-price"><?= count($rates) > 1 ? 'From ' : '' ?><?= format_money(reset($rates)) ?> USD / month</span>
            </span>
            <span class="guide-change">Optional</span>
        </summary>
        <div class="guide-content">
            <div class="guide-heading">
                <h2 id="guide-title"><?= $multiple ? 'Website plans' : 'Website plan' ?></h2>
                <button type="button" class="guide-close" aria-label="Close plan preview" hidden>
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="m5 5 14 14M19 5 5 19" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
            </div>
            <p id="guide-description">Pick a plan to review after signup, or decide later.</p>
            <p data-guide-native>Each plan opens in a new tab. Your entries stay here.</p>
            <?php if ($mixed || count($rates) > 1): ?>
                <div class="guide-filters" hidden>
                    <?php if ($mixed): ?>
                        <fieldset>
                            <legend>Website type</legend>
                            <div>
                                <label><input type="radio" name="guide-type" value="all" checked>All plans</label>
                                <label><input type="radio" name="guide-type" value="1">Use Builder</label>
                                <label><input type="radio" name="guide-type" value="0">Bring a site</label>
                            </div>
                        </fieldset>
                    <?php endif; ?>
                    <?php if (count($rates) > 1): ?>
                        <label>Monthly budget
                            <select aria-label="Monthly budget in USD">
                                <option value="">Any price</option>
                                <?php foreach (array_slice($rates, 0, -1, true) as $cents => $rate): ?>
                                    <option value="<?= (int) $cents ?>">Up to <?= format_money($rate) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                </div>
                <div class="guide-feedback">
                    <p class="guide-results" role="status"></p>
                    <button type="button" class="guide-relax" hidden>Remove budget limit</button>
                    <button type="button" class="guide-reset" hidden>Show all plans</button>
                </div>
            <?php endif; ?>
            <div class="guide-options">
                <?php foreach ($offers as $offer): ?>
                    <a class="guide-offer" href="/register?plan=<?= (int) $offer['id'] ?>" target="_blank" rel="noopener noreferrer"
                       data-plan-guide-offer="<?= (int) $offer['id'] ?>" data-builder="<?= (int) $offer['builder'] ?>" data-cents="<?= (int) $offer['cents'] ?>">
                        <svg aria-hidden="true" viewBox="0 0 96 76"><use href="#<?= $offer['builder'] ? 'guide-builder' : 'guide-files' ?>"/></svg>
                        <span class="guide-product"><?= e($offer['product']) ?></span>
                        <strong class="guide-name"><?= e($offer['name']) ?></strong>
                        <span class="guide-rate"><strong><?= format_money($offer['price']) ?></strong> USD / month</span>
                        <span class="guide-features">
                            <?php if ($offer['builder']): ?>
                                <span><span class="guide-wide">Visual </span>Builder included</span>
                            <?php else: ?>
                                <span><span class="guide-wide">Bring your site · </span>No Builder</span>
                            <?php endif; ?>
                            <?php if ($offer['storage'] > 0): ?>
                                <span><?= (int) $offer['storage'] ?> GB storage</span>
                            <?php endif; ?>
                        </span>
                        <span class="guide-action">Choose plan <span data-guide-native> (new tab)</span></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <p class="guide-note">Email and domain registration are separate. Check current prices before ordering.<?php if ($signup_guide['approval']): ?> Free website plans require account approval.<?php endif; ?></p>
            <button type="button" class="guide-skip" hidden>Decide later</button>
        </div>
    </details>
</div>
<?php require __DIR__ . '/register-plans-script.php'; ?>
<?php endif; ?>
