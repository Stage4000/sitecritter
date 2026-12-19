<script>
document.addEventListener('DOMContentLoaded', () => {
    const panel = document.querySelector('.site-auth-plan');
    const hint = document.querySelector('.site-auth-form input[type="hidden"][name="plan"]');
    if (!panel || !hint) return;

    // Only the public plan hint changes. Leave all account fields and form submission alone.
    const current = panel.querySelector('[data-current-plan]');
    const picker = panel.querySelector('details');
    const summary = picker.querySelector('summary');
    const entries = document.querySelectorAll(
        ':is(.site-header-actions, .site-auth-alternate) :is(a[href^="/login?plan="], a[href^="/register?plan="])'
    );
    for (const link of picker.querySelectorAll('.plan-option')) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'plan-option';
        button.append(link.firstElementChild, link.querySelector('[data-offer]'));
        button.addEventListener('click', () => {
            const offer = button.querySelector('[data-offer]');
            const previous = current.querySelector('[data-offer]');
            const query = '?plan=' + offer.dataset.offer;
            history.replaceState(history.state, '', location.pathname + query);
            hint.value = offer.dataset.offer;
            for (const entry of entries) entry.setAttribute('href', entry.pathname + query);
            offer.querySelector('.plan-option-name').className = 'site-auth-plan-name';
            current.replaceChildren(offer);
            current.dispatchEvent(new Event('change'));
            if (previous) {
                previous.querySelector('.site-auth-plan-name').className = 'plan-option-name';
                button.append(previous);
            } else {
                button.remove();
            }
            picker.open = false;
            summary.textContent = 'Change plan';
            picker.hidden = !picker.querySelector('.plan-option');
            if (picker.hidden) current.focus();
            else summary.focus();
        });
        link.replaceWith(button);
    }
    picker.querySelector('[data-new-tab]').remove();
});
</script>
