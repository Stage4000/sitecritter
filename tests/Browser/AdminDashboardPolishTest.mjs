import {test, before, after} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync, mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const directory = process.env.ADMIN_DASHBOARD_HTML_DIR || process.env.STAFF_APPEARANCE_HTML_DIR;
assert.ok(directory, 'Generate the real-view screenshot fixtures first.');
const manifest = JSON.parse(readFileSync(resolve(directory, 'manifest.json'), 'utf8'));
const entry = manifest.entries.find(row => row.view === 'admin/dashboard' && row.role === 'admin');
assert.ok(entry, 'Include the real admin dashboard view.');
const html = readFileSync(resolve(directory, entry.file));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
let browser;
before(async () => { browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'}); });
after(async () => { await browser?.close(); });

for (const width of [390, 1440]) for (const theme of ['light', 'dark']) {
    test(`admin overview keeps readable metrics and native maintenance disclosure at ${width}px ${theme}`, {timeout: 20000}, async t => {
        const javascript = width === 1440;
        const context = await browser.newContext({viewport: {width, height: 1000}, javaScriptEnabled: javascript, colorScheme: theme});
        t.after(() => context.close());
        if (javascript) await context.addInitScript(value => localStorage.setItem('sitecritter:appearance', value), theme);
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            assert.equal(request.method(), 'GET', 'The overview test must never submit operational work.');
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({body: bootstrap, contentType: 'text/css'});
            }
            assert.equal(url.origin, 'https://admin-polish.example.test');
            if (url.pathname === '/') return route.fulfill({body: html, contentType: 'text/html'});
            if (url.pathname.startsWith('/assets/')) {
                return route.fulfill({body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
                    contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript'});
            }
            return route.abort();
        });
        const page = await context.newPage();
        page.setDefaultTimeout(5000);
        await page.goto('https://admin-polish.example.test/');
        const metrics = page.locator('.site-admin-metrics > a');
        assert.equal(await metrics.count(), 4);
        const minimum = width === 1440 ? 220 : 150;
        const cardWidths = await metrics.evaluateAll(elements => elements.map(element => element.getBoundingClientRect().width));
        assert.ok(cardWidths.every(value => value >= minimum), 'Summary cards must not collapse into narrow label strips: ' + JSON.stringify(cardWidths));
        assert.deepEqual(await metrics.evaluateAll(elements => elements.map(element => element.getAttribute('href'))),
            ['/admin/customers', '/admin/services', '/admin/jobs', '/admin/alerts?state=open']);
        assert.match(await metrics.last().innerText(),/Open operator alerts[\s\S]*Review open alerts/);
        await metrics.first().focus();
        for (let index = 0; index < 4; index++) {
            assert.equal(await metrics.nth(index).evaluate(element => element === document.activeElement), true);
            if (index < 3) await page.keyboard.press('Tab');
        }
        const positions = await page.evaluate(() => ({
            alerts: document.querySelector('#admin-operator-alerts').getBoundingClientRect().top,
            jobs: document.querySelector('#admin-jobs-title').getBoundingClientRect().top,
            details: document.querySelector('.site-admin-secondary-metrics').getBoundingClientRect().top,
            automation: document.querySelector('.site-admin-automation').getBoundingClientRect().top,
        }));
        assert.ok(positions.alerts < positions.details && positions.jobs < positions.details && positions.details < positions.automation,
            'Recorded alerts and recent work must precede secondary counts and maintenance controls.');
        const advanced = page.locator('details.site-admin-automation');
        assert.equal(await advanced.evaluate(element => element.open), false);
        assert.equal(await advanced.locator('form').count(), 7);
        assert.equal(await advanced.locator('form:visible').count(), 0);
        const summary = advanced.locator(':scope > summary');
        await summary.focus();
        await summary.press('Enter');
        assert.equal(await advanced.evaluate(element => element.open), true);
        assert.equal(await advanced.locator('form:visible').count(), 7);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await summary.press('Enter');
        assert.equal(await advanced.evaluate(element => element.open), false);
        if (process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR) {
            mkdirSync(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR, {recursive: true});
            await page.evaluate(async enabled => {
                scrollTo(0, 0);
                if (enabled) await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            }, javascript);
            await page.screenshot({path: resolve(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR, `admin-overview-${width}-${theme}.png`)});
        }
    });
}
