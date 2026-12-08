// Local read-only capability review. Do not request permission, install, or send.
const panel = document.getElementById('support-browser-readiness');
if (panel) {
    const check = panel.querySelector('button');
    const results = panel.querySelector('dl');
    const status = panel.querySelector('[role="status"]');
    const display = (kind, text) => { results.querySelector('[data-readiness="' + kind + '"]').textContent = text; };
    async function registrationState() {
        if (!window.isSecureContext || !('serviceWorker' in navigator)) return 'Not available in this browser context';
        let timeout;
        try {
            const limit = new Promise(resolve => { timeout = window.setTimeout(() => resolve(null), 1500); });
            const registration = await Promise.race([navigator.serviceWorker.getRegistration('/support/'), limit]);
            if (registration === null) return 'Support worker status did not respond';
            const expectedScope = new URL('/support/', window.location.href).href;
            const expectedScript = new URL('/support/sw.js', window.location.href).href;
            return registration?.scope === expectedScope && registration.active?.scriptURL === expectedScript
                ? 'A support worker is registered' : 'No active support worker was found';
        } catch {
            return 'Could not read support worker registration';
        } finally {
            window.clearTimeout(timeout);
        }
    }
    let checking = false;
    check.addEventListener('click', async () => {
        if (checking) return;
        checking = true;
        results.hidden = false;
        status.textContent = 'Checking this browser…';
        let permission = 'This browser does not expose notification permission';
        try {
            if (!window.isSecureContext) permission = 'A secure browser connection is needed';
            else if ('Notification' in window) {
                permission = {
                    granted: 'Allowed by this browser',
                    denied: 'Blocked in browser settings',
                    default: 'Not decided in this browser',
                }[window.Notification.permission] ?? 'Permission state unavailable';
            }
        } catch {
            permission = 'Permission state unavailable';
        }
        display('permission', permission);
        display('network', navigator.onLine === false ? 'Browser reports offline' : 'Browser reports online; SiteCritter was not tested');
        const appWindow = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        display('window', appWindow ? 'Opened in a standalone app window' : 'Opened in a browser tab or another display mode');
        display('worker', await registrationState());
        checking = false;
        status.textContent = 'Checked this browser only. No alert was sent and no setting changed.';
    });
}
