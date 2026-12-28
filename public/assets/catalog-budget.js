(() => {
    'use strict';

    const panel = document.getElementById('catalog-budget');
    const group = panel?.closest('.site-catalog-group');
    if (!group) return;

    const trigger = group.querySelector('.budget-trigger');
    const jump = group.querySelector('.budget-jump');
    const reset = panel.querySelector('.budget-reset');
    const mail = panel.querySelector('#budget-mail');
    const count = panel.querySelector('#budget-inboxes');
    const amount = panel.querySelector('#budget-amount');
    const status = panel.querySelector('#budget-status');
    const prototype = panel.querySelector('template').content.firstElementChild;
    const cards = Array.from(group.querySelectorAll('article[data-budget-cents]'), card => ({
        host: Number(card.dataset.budgetCents),
        facts: card.querySelector('.catalog-facts') || card.querySelector('.catalog-summary'),
        result: prototype.cloneNode(true)
    }));
    if (!cards.length || cards.some(({host, facts}) => !facts || !Number.isSafeInteger(host) || host < 1)) return;

    // Keep calculations in cents, including a budget set exactly on the limit.
    // The currency mark and thousands separators are for display only.
    const usd = new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD'});
    const money = cents => usd.format(cents / 100);
    function parseAmount(raw) {
        const value = raw.trim();
        if (!value) return null;
        if (!/^(?:\d{1,7}(?:\.\d{0,2})?|\.\d{1,2})$/.test(value)) return NaN;
        const [whole, part = ''] = value.split('.');
        return Number(whole) * 100 + Number(part.padEnd(2, '0'));
    }

    function announce(text, invalid) {
        if (status.textContent !== text) status.textContent = text;
        status.classList.toggle('budget-error', invalid);
    }
    function render() {
        if (panel.hidden) return;
        const choice = mail?.selectedOptions[0];
        const unit = Number(choice?.dataset.cents ?? 0);
        const limit = Number(choice?.dataset.maximum ?? 0);
        const quantity = limit ? Number(count.value) : 1;
        const extra = quantity * unit;
        const budget = parseAmount(amount.value);
        const problems = [];
        if (count) {
            count.closest('label').hidden = !limit;
            count.disabled = !limit;
            count.max = String(limit || 1);
            const valid = !limit || (/^[1-9]\d*$/.test(count.value) && count.validity.valid
                && Number.isSafeInteger(extra));
            count.setAttribute('aria-invalid', String(!valid));
            if (!valid) problems.push('Enter a whole number of inboxes from 1 to ' + limit + '.');
        }
        amount.setAttribute('aria-invalid', String(Number.isNaN(budget)));
        if (Number.isNaN(budget)) problems.push('Use a budget from 0 to 9999999.99, such as 25.50.');
        if (problems.length) {
            for (const {result} of cards) result.hidden = true;
            announce(problems.join(' '), true);
            return;
        }

        // A shared scale keeps the lengths meaningful between cards, including
        // when every available plan is above or below the customer's budget.
        const base = cards.reduce((max, card) => Math.max(max, card.host), 0);
        const scale = Math.max(budget ?? 0, base + extra);
        const percent = value => 100 * value / scale + '%';
        let matches = 0;
        for (const {host, result} of cards) {
            const total = host + extra;
            result.querySelector('.budget-breakdown').textContent = extra
                ? money(host) + ' hosting + ' + money(extra) + ' email' : 'Hosting only';
            result.querySelector('.budget-total').textContent = money(total) + ' / month';
            result.style.setProperty('--budget-host', percent(host));
            result.style.setProperty('--budget-extra', percent(extra));
            result.style.setProperty('--budget-target', percent(budget ?? 0));
            result.querySelector('.budget-target').hidden = budget === null;
            const balance = result.querySelector('.budget-balance');
            balance.hidden = budget === null;
            if (budget !== null) {
                const difference = budget - total;
                if (difference >= 0) matches++;
                balance.classList.toggle('budget-over', difference < 0);
                balance.textContent = difference === 0 ? 'Exactly on budget'
                    : money(Math.abs(difference)) + (difference > 0 ? ' under budget' : ' over budget');
            }
            result.hidden = false;
        }

        const notes = [];
        if (extra) notes.push((limit ? quantity + ' × ' + money(unit) + ' = ' : '') + money(extra) + ' per month for email.');
        if (budget !== null) {
            notes.push(cards.length === 1
                ? (matches ? 'This plan fits your budget.' : 'This plan is over budget.')
                : matches + ' of ' + cards.length + ' plans within budget.');
        }
        if (!notes.length) notes.push(mail ? 'Add email or enter a budget to compare costs.' : 'Enter a budget to compare costs.');
        announce(notes.join(' '), false);
    }

    function setOpen(open) {
        panel.hidden = !open;
        trigger.setAttribute('aria-expanded', String(open));
        trigger.querySelector('span').textContent = open ? 'Hide estimate' : 'Estimate costs';
        if (jump) jump.hidden = open;
        if (open) render();
        else for (const {result} of cards) result.hidden = true;
    }
    trigger.addEventListener('click', () => setOpen(panel.hidden));
    jump?.addEventListener('click', () => {
        setOpen(true);
        (mail || amount).focus({preventScroll:true});
        trigger.scrollIntoView({block:'start', behavior:'instant'});
    });
    reset.addEventListener('click', () => {
        amount.value = '';
        if (mail) mail.selectedIndex = 0;
        if (count) count.value = '1';
        render();
        (mail || amount).focus();
    });
    panel.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || event.defaultPrevented) return;
        setOpen(false);
        trigger.focus();
    });
    for (const {facts, result} of cards) facts.append(result);
    mail?.addEventListener('change', render);
    count?.addEventListener('input', render);
    amount.addEventListener('input', render);
    window.addEventListener('pageshow', render);
    trigger.hidden = false;
    if (jump) jump.hidden = false;
})();
