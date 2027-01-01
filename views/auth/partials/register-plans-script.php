<script>
document.addEventListener('DOMContentLoaded', () => {
    const guide = document.querySelector('.register-guide');
    const form = document.querySelector('.site-auth-register form[action="/register"]');
    if (!window.HTMLDialogElement?.prototype.showModal || !guide || !form) return;

    // The native disclosure and links still work if dialog support is missing.
    function asButton(element) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = element.className;
        Object.assign(button.dataset, element.dataset);
        button.append(...element.childNodes);
        element.replaceWith(button);
        return button;
    }

    const details = guide.querySelector('details');
    const trigger = asButton(details.querySelector('summary'));
    const original = trigger.cloneNode(true);
    const dialog = document.createElement('dialog');
    trigger.setAttribute('aria-haspopup', 'dialog');
    dialog.setAttribute('aria-labelledby', 'guide-title');
    dialog.setAttribute('aria-describedby', 'guide-description');
    dialog.append(details.querySelector('.guide-content'));
    details.replaceWith(trigger, dialog);
    for (const note of dialog.querySelectorAll('[data-guide-native]')) note.remove();

    const close = dialog.querySelector('.guide-close');
    const skip = dialog.querySelector('.guide-skip');
    const filters = dialog.querySelector('.guide-filters');
    const offers = Array.from(dialog.querySelectorAll('.guide-offer'), asButton);
    const links = document.querySelectorAll(
        ':is(.site-header-actions,.site-auth-alternate) :is(a[href="/login"],a[href="/register"])'
    );
    const hint = document.createElement('input');
    hint.type = 'hidden';
    hint.name = 'plan';

    // Only an explicit choice attaches a public plan ID to the existing signup form.
    function select(offer) {
        const query = offer ? '?plan=' + offer.dataset.planGuideOffer : '';
        history.replaceState(history.state, '', '/register' + query);
        for (const link of links) link.setAttribute('href', link.pathname + query);
        for (const item of offers) {
            if (item === offer) item.setAttribute('aria-current', 'true');
            else item.removeAttribute('aria-current');
            item.querySelector('.guide-action').textContent = item === offer ? 'Keep this plan' : 'Choose plan';
        }
        skip.textContent = offer ? 'Continue without a plan' : 'Decide later';
        trigger.classList.toggle('guide-selected', Boolean(offer));
        if (offer) {
            hint.value = offer.dataset.planGuideOffer;
            form.append(hint);
            trigger.querySelector('svg').replaceWith(offer.querySelector('svg').cloneNode(true));
            trigger.querySelector('.guide-label strong').textContent = offer.querySelector('.guide-name').textContent;
            trigger.querySelector('.guide-price').textContent = offer.querySelector('.guide-rate').textContent;
            trigger.querySelector('.guide-change').textContent = 'Change plan';
        } else {
            hint.remove();
            trigger.replaceChildren(...original.cloneNode(true).childNodes);
        }
        dialog.close();
    }

    if (filters) {
        const results = dialog.querySelector('.guide-results');
        const reset = dialog.querySelector('.guide-reset');
        const relax = dialog.querySelector('.guide-relax');
        const budget = filters.querySelector('select');
        const all = filters.querySelector('[value="all"]');
        function filter() {
            const priority = filters.querySelector('input:checked');
            const limit = budget?.value ? Number(budget.value) : Infinity;
            let count = 0;
            let lowest;
            for (const offer of offers) {
                const matches = !priority || priority.value === 'all'
                    || (priority.value === 'price' ? offer.dataset.cents : offer.dataset.capacity) === priority.dataset.target;
                const cents = Number(offer.dataset.cents);
                if (matches && (!lowest || cents < Number(lowest.dataset.cents))) lowest = offer;
                offer.hidden = !matches || cents > limit;
                if (!offer.hidden) count++;
            }
            results.textContent = count ? count + (count === 1 ? ' plan' : ' plans') : 'No plans match both choices.';
            if (!count && lowest) {
                const label = priority?.value === 'storage' ? 'Plans with the most storage' : 'Plans';
                results.textContent += ' ' + label + ' start at ' + lowest.querySelector('.guide-rate').textContent + '.';
            }
            relax.hidden = count > 0;
            reset.hidden = count === offers.length;
        }
        filters.hidden = false;
        filters.addEventListener('change', filter);
        function clearFilters() {
            if (all) all.checked = true;
            if (budget) budget.value = '';
            filter();
        }
        reset.addEventListener('click', () => {
            clearFilters();
            (all || budget).focus();
        });
        relax.addEventListener('click', () => {
            budget.value = '';
            filter();
            budget.focus();
        });
        trigger.addEventListener('click', clearFilters);
        filter();
    }

    for (const offer of offers) offer.addEventListener('click', () => select(offer));
    close.hidden = skip.hidden = false;
    close.addEventListener('click', () => dialog.close());
    skip.addEventListener('click', () => hint.isConnected ? select(null) : dialog.close());
    // Native close restores the opener immediately. A queued close handler
    // could steal focus from the next form control or reset a reopened guide.
    trigger.addEventListener('click', () => {
        trigger.focus({preventScroll: true});
        dialog.showModal();
    });
});
</script>
