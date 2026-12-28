<script>
document.addEventListener('DOMContentLoaded', () => {
    const panel = document.querySelector('.site-auth-plan');
    const hint = document.querySelector('.site-auth-form input[type="hidden"][name="plan"]');
    if (!panel || !hint) return;
    const current = panel.querySelector('[data-current-plan]');
    const picker = panel.querySelector('details');
    const summary = picker.querySelector('summary');
    const entries = document.querySelectorAll(
        ':is(.site-header-actions, .site-auth-alternate) :is(a[href^="/login?plan="], a[href^="/register?plan="])'
    );
    const compare = panel.querySelector('[data-plan-compare]');
    const dialog = panel.querySelector('.signup-compare');
    const more = panel.querySelector('[data-other-offers]')?.content;
    const offers = [...panel.querySelectorAll('[data-offer]'), ...(more?.querySelectorAll('[data-offer]') || [])];
    const selected = () => current.querySelector('[data-offer]');
    const quick = [];

    // Both entry points move the same server-rendered offer. Only the public
    // plan hint changes. Leave all account fields and form submission alone.
    function choose(offer) {
        const previous = selected();
        if (!offers.includes(offer) || offer === previous) return;
        const query = '?plan=' + offer.dataset.offer;
        history.replaceState(history.state, '', location.pathname + query);
        hint.value = offer.dataset.offer;
        for (const entry of entries) entry.setAttribute('href', entry.pathname + query);
        const slot = quick.find(button => button.contains(offer)) || quick[0];
        offer.querySelector('.plan-option-name').className = 'site-auth-plan-name';
        current.replaceChildren(offer);
        current.dispatchEvent(new Event('change'));
        if (previous) previous.querySelector('.site-auth-plan-name').className = 'plan-option-name';
        // Keep the prior selection close at hand after trying a plan that
        // wasn't among the three quick choices. Others remain in Compare.
        const buttons = [slot, ...quick.filter(button => button !== slot)];
        const available = offers.filter(item => item !== offer && item !== previous);
        if (previous) available.unshift(previous);
        buttons.forEach((button, i) => {
            button.querySelector('[data-offer]')?.remove();
            if (available[i]) button.append(available[i]);
            button.hidden = !available[i];
        });
        picker.open = false;
        summary.textContent = 'Change plan';
        picker.hidden = available.length === 0;
        if (picker.hidden) current.focus();
        else summary.focus();
    }

    for (const link of picker.querySelectorAll('.plan-option')) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'plan-option';
        button.append(link.firstElementChild, link.querySelector('[data-offer]'));
        button.addEventListener('click', () => choose(button.querySelector('[data-offer]')));
        link.replaceWith(button);
        quick.push(button);
    }
    picker.querySelector('[data-new-tab]').remove();
    if (!dialog?.showModal || !compare) return;

    const columns = [...dialog.querySelectorAll('.signup-column')];
    const description = dialog.querySelector('.signup-differences');
    const name = offer => offer.querySelector('.plan-rate > strong').textContent;
    const product = offer => offer.querySelector('.plan-product').textContent;
    const price = offer => offer.querySelector('.plan-rate span strong').textContent;
    const storage = offer => Number(offer.dataset.storage);
    const monthly = offer => Number(offer.dataset.monthly);
    const includes = offer => offer.dataset.includesBuilder === '1';
    const money = new Intl.NumberFormat('en-US', {style: 'currency', currency: 'USD'});
    let pair;

    function differences() {
        const [first, second] = pair;
        const cents = monthly(second) - monthly(first);
        const capacity = storage(second) - storage(first);
        const priceChange = cents === 0 ? 'the same monthly price'
            : money.format(Math.abs(cents) / 100) + (cents > 0 ? ' more' : ' less') + ' per month';
        const spaceChange = !storage(first) || !storage(second) ? ''
            : capacity === 0 ? 'the same storage' : Math.abs(capacity) + ' GB ' + (capacity > 0 ? 'more' : 'less') + ' storage';
        const builderChange = includes(first) === includes(second) ? ''
            : includes(second) ? 'adds Page Builder' : 'doesn’t include Page Builder';
        const title = document.createElement('strong');
        title.textContent = name(second) + ' compared with ' + name(first);
        const detail = document.createElement('span');
        detail.textContent = [priceChange, spaceChange, builderChange].filter(Boolean).join(' · ');
        description.replaceChildren(title, detail);
    }

    function show() {
        const largest = Math.max(storage(pair[0]), storage(pair[1]));
        columns.forEach((column, index) => {
            const offer = pair[index];
            const active = selected() === offer;
            const another = pair[1 - index];
            const pick = column.querySelector('[data-pick-plan]');
            const selector = column.querySelector('select');
            for (const option of selector.options) option.disabled = offers[option.index] === another;
            selector.selectedIndex = offers.indexOf(offer);
            column.toggleAttribute('data-selected', active);
            column.querySelector('[data-choice-label]').textContent = active ? 'Current selection'
                : selected() && pair.includes(selected()) ? 'Alternative' : 'Option ' + (index + 1);
            const category = column.querySelector('[data-product]');
            category.textContent = product(offer);
            category.hidden = product(offer) === product(another);
            column.querySelector('h3').textContent = name(offer);
            column.querySelector('[data-price]').textContent = price(offer);
            const capacity = storage(offer);
            column.querySelector('[data-capacity]').textContent = capacity > 0 ? capacity + ' GB storage' : 'Storage not listed';
            const meter = column.querySelector('.signup-meter');
            meter.hidden = !capacity || !storage(another);
            if (!meter.hidden) meter.firstElementChild.style.width = (capacity / largest * 100) + '%';
            column.querySelector('[data-builder-detail]').textContent = includes(offer)
                ? 'Included with starter designs' : 'Not included';
            pick.disabled = active;
            pick.textContent = active ? 'Selected' : 'Use this plan';
            pick.setAttribute('aria-label', (active ? 'Selected plan ' : 'Use plan ') + name(offer));
        });
        differences();
    }

    columns.forEach((column, index) => {
        const selector = column.querySelector('select');
        if (offers.length > 2) {
            for (const offer of offers) selector.add(new Option(name(offer) + ' · ' + price(offer), offer.dataset.offer));
            selector.hidden = false;
            selector.addEventListener('change', () => {
                const next = offers[selector.selectedIndex];
                if (next && next !== pair[1 - index]) pair[index] = next;
                show();
            });
        }
        column.querySelector('[data-pick-plan]').addEventListener('click', () => {
            dialog.close();
            choose(pair[index]);
        });
    });
    for (const button of dialog.querySelectorAll('[data-plan-close],[data-plan-back]')) {
        button.addEventListener('click', () => dialog.close());
    }
    compare.addEventListener('click', () => {
        const first = selected() || offers[0];
        pair = [first, offers.find(item => item !== first)];
        show();
        dialog.showModal();
        dialog.scrollTop = 0;
    });
    compare.hidden = false;
});
</script>
