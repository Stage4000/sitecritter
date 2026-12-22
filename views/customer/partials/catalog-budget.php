<?php
// Read-only controls sit outside all order forms. The native cards, approval
// notices and independent review disclosures still work with scripts off.
?>
<section id="catalog-budget" aria-labelledby="catalog-budget-title" hidden>
    <div class="budget-heading">
        <h3 id="catalog-budget-title">Monthly estimate</h3>
        <button type="button" class="budget-reset">Reset</button>
    </div>
    <div class="budget-fields">
        <?php if ($budgetOffers['email'] !== []): ?>
            <label>Business email
                <select id="budget-mail" class="form-select" autocomplete="off">
                    <option value="">No email</option>
                    <?php foreach ($budgetOffers['email'] as $mailOffer): ?>
                        <option value="<?= (int) $mailOffer['id'] ?>" data-cents="<?= (int) $mailOffer['cents'] ?>" data-maximum="<?= (int) $mailOffer['maximum'] ?>"><?= e($mailOffer['name']) ?> · <?= e(format_money($mailOffer['price'])) ?> <?= $mailOffer['maximum'] ? '/ inbox' : 'flat rate' ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="budget-count" hidden>Inboxes
                <input id="budget-inboxes" class="form-control" type="number" inputmode="numeric" min="1" step="1"
                    value="1" required autocomplete="off" aria-describedby="budget-status" disabled>
            </label>
        <?php endif; ?>
        <label>Budget <span>(USD, optional)</span>
            <input id="budget-amount" class="form-control" type="text" inputmode="decimal" autocomplete="off"
                placeholder="Any amount" aria-describedby="budget-status">
        </label>
    </div>
    <p id="budget-status" role="status" aria-atomic="true"></p>
    <p class="budget-note">Standard monthly rates in USD. Domains are separate.<?php if ($budgetOffers['email'] !== []): ?>
        Order email separately after hosting is active.<?php endif; ?> Estimates don’t change your order.</p>
    <template>
        <span class="budget-result" hidden>
            <span class="budget-line">
                <span class="budget-breakdown"></span>
                <span class="budget-total"></span>
            </span>
            <span class="budget-meter" aria-hidden="true">
                <span class="budget-host"></span><span class="budget-extra"></span><span class="budget-target"></span>
            </span>
            <span class="budget-balance"></span>
        </span>
    </template>
</section>
<script src="/assets/catalog-budget.js" defer></script>
