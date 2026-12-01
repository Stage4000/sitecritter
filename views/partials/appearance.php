<script>
(() => {
    const key = 'sitecritter:appearance';
    const allowed = value => ['light', 'dark', 'system'].includes(value) ? value : 'system';
    const device = window.matchMedia('(prefers-color-scheme: dark)');
    const read = () => { try { return allowed(localStorage.getItem(key)); } catch { return 'system'; } };
    let preference = read();
    function apply() {
        const theme = preference === 'system' ? (device.matches ? 'dark' : 'light') : preference;
        document.documentElement.setAttribute('data-bs-theme', theme);
        const select = document.querySelector('[data-site-appearance]');
        if (select) select.value = preference;
    }
    // Resolve before styles load; this preference belongs to this browser, not an account.
    apply();
    device.addEventListener('change', () => { if (preference === 'system') apply(); });
    window.addEventListener('storage', event => {
        if (event.key !== key && event.key !== null) return;
        try { if (event.storageArea !== localStorage) return; } catch { return; }
        preference = read();
        apply();
    });
    document.addEventListener('DOMContentLoaded', () => {
        const select = document.querySelector('[data-site-appearance]');
        if (!select) return;
        select.value = preference;
        select.addEventListener('change', () => {
            preference = allowed(select.value);
            try { localStorage.setItem(key, preference); } catch { /* Keep the current tab usable. */ }
            apply();
        });
        select.closest('[data-site-appearance-control]').hidden = false;
    }, { once: true });
})();
</script>
