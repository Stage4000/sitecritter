import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { registerOrderProgressCases } from './customer-order-progress-cases.mjs';
import { registerAccountReviewCases } from './account-review-cases.mjs';
import { registerInvoiceHelpCases } from './customer-invoice-help-cases.mjs';
import { registerWorkQueueCases } from './customer-work-queues-cases.mjs';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide the local Bootstrap stylesheet.');
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const origin = 'https://product-polish.example.test';
const reports = [];
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => {
    await browser?.close();
    if (process.env.PRODUCT_POLISH_REPORT) writeFileSync(resolve(process.env.PRODUCT_POLISH_REPORT), JSON.stringify({
        scope: 'Synthetic production views, real panel assets and native browser navigation; no provider or human acceptance', reports,
    }, null, 2) + '\n');
});

async function environment(t, { width, theme = 'light', javascript = true, empty = false, mode = 'customer', websiteStates = false, catalog = false, order = false, invoiceRecords = false, interruptedCheckout = false }) {
    const fixtureFile = order ? 'customer-order-progress-fixture.php' : catalog ? 'signup-funnel-fixture.php'
        : (empty ? 'panel-sidebar-fixture.php' : 'customer-service-navigation-fixture.php');
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./' + fixtureFile, import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let stderr = '', pending = Promise.resolve();
    child.stderr.on('data', data => { stderr += data; });
    const completed = once(child, 'exit');
    const fixture = input => {
        const next = pending.then(async () => {
            child.stdin.write(JSON.stringify(input) + '\n');
            const line = await lines.next();
            assert.equal(line.done, false, stderr);
            return JSON.parse(line.value);
        });
        pending = next.catch(() => {});
        return next;
    };
    const context = await browser.newContext({ viewport: { width, height: 1000 }, colorScheme: theme, javaScriptEnabled: javascript });
    if (javascript) await context.addInitScript(value => localStorage.setItem('sitecritter:appearance', value), theme);
    const requests = [], errors = [];
    t.after(async () => {
        await context.close();
        await pending;
        child.stdin.end();
        assert.equal((await completed)[0], 0, stderr);
        assert.equal(stderr, '');
        assert.deepEqual(errors, []);
        assert.ok(requests.every(request => request.method === 'GET'), 'Exploring the panel must not submit any service/provider action.');
    });
    if (catalog) {
        assert.equal(JSON.parse((await lines.next()).value).ready, true);
        const login = await fixture({ path: '/login', method: 'POST', form: {
            _csrf: 'synthetic-signup-csrf', email: 'existing@example.invalid', password: 'SYNTHETIC-FUNNEL-PASSWORD',
        } });
        assert.equal(login.headers.Location, '/dashboard');
    }
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        requests.push({ method: request.method(), path: url.pathname });
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({ contentType: 'text/css', body: bootstrap });
        }
        assert.equal(url.origin, origin);
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        if (url.pathname.startsWith('/assets/')) return route.fulfill({
            body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
            contentType: url.pathname.endsWith('.js') ? 'text/javascript' : url.pathname.endsWith('.css') ? 'text/css' : 'image/webp',
        });
        const result = await fixture({ path: url.pathname + url.search, websiteStates, invoiceRecords, interruptedCheckout, ...(empty ? { surface: 'dashboard', mode } : {}) });
        if (catalog) {
            assert.equal(result.status, 200);
            assert.equal(result.state.invoices, 0);
            assert.equal(result.state.jobs, 0);
        }
        return route.fulfill({ contentType: 'text/html', body: catalog ? result.body : result.html });
    });
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    page.on('pageerror', error => errors.push(error.message));
    return { page, requests, fixture };
}

registerOrderProgressCases({ test, environment, origin, fit });
registerAccountReviewCases({ test, environment, origin, fit, capture });
registerInvoiceHelpCases({ test, environment, origin, fit, capture });
registerWorkQueueCases({ test, environment, origin, fit, capture });

test('dashboard puts website setup before DNS and keeps attached domains available for review', async t => {
    const { page } = await environment(t, { width: 390, javascript: false, websiteStates: true });
    await page.goto(origin + '/dashboard');
    const attached = page.getByRole('link', { name: 'Review primary domain', exact: true });
    const connect = page.getByRole('link', { name: 'Connect or register a domain', exact: true });
    assert.equal(await page.getByText('Being set up', { exact: true }).count(), 1);
    assert.equal(await page.getByText('Access paused', { exact: true }).count(), 1);
    assert.deepEqual(await attached.evaluateAll(links => links.map(link => link.getAttribute('href'))),
        ['/services/10#primary-domain', '/services/30#primary-domain']);
    assert.equal(await connect.count(), 0, 'An unfinished website must not lead with a DNS change.');
    const pending = page.locator('article').filter({ has: page.locator('#service-domains-31') });
    assert.equal(await pending.getAttribute('aria-label'), 'Domains for service #31');
    assert.equal(await page.getByRole('article', {name: 'New website'}).count(), 1);
    assert.match(await pending.innerText(), /Keep your current nameservers/);
    const review = pending.getByRole('link', { name: 'Review website setup for New website' });
    assert.equal(await review.getAttribute('href'), '/services/31#website');
    await review.focus();
    await page.keyboard.press('Tab');
    const summary = pending.locator('summary');
    assert.ok(await summary.evaluate(el => el === document.activeElement));
    assert.ok((await summary.boundingBox()).height >= 44);
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    assert.ok(await connect.evaluate(el => el === document.activeElement));
    assert.equal(await connect.getAttribute('href'), '/services/31#primary-domain');
    assert.equal(await page.getByRole('link', { name: 'See domain options', exact: true }).getAttribute('href'), '/services/31#domains');
    assert.equal(await pending.getByRole('link', { name: 'View DNS records' }).getAttribute('href'), '/services/31#dns-records');
    assert.equal(await pending.getByRole('link', { name: 'Manage SSL' }).getAttribute('href'), '/services/31#ssl');
    await fit(page);
    await summary.press('Space');
    assert.equal(await connect.count(), 0);
    await fit(page);
});

async function fit(page) {
    const value = await page.evaluate(() => ({ width: innerWidth, pageWidth: document.documentElement.scrollWidth }));
    assert.ok(value.pageWidth <= value.width, 'No page-level horizontal overflow: ' + JSON.stringify(value));
}
async function capture(page, name, width, theme) {
    const geometry = await page.evaluate(() => ({
        pageHeight: document.documentElement.scrollHeight,
        headings: [...document.querySelectorAll('main h1, main h2')].filter(element => element.checkVisibility()).map(element => ({
            text: element.textContent.trim(), top: Math.round(element.getBoundingClientRect().top + scrollY),
        })),
        cards: [...document.querySelectorAll('main .card')].filter(element => element.checkVisibility()).map(element => ({
            title: element.querySelector('h2,h3,h4')?.textContent.trim(), width: Math.round(element.getBoundingClientRect().width),
        })),
    }));
    reports.push({ name, width, theme, ...geometry });
    if (process.env.PRODUCT_POLISH_SCREENSHOTS) {
        mkdirSync(process.env.PRODUCT_POLISH_SCREENSHOTS, { recursive: true });
        await page.screenshot({ path: resolve(process.env.PRODUCT_POLISH_SCREENSHOTS, `${name}-${width}-${theme}.png`), fullPage: true });
    }
}

test('payment reminder reaches the saved invoice queue at 320px without JavaScript', async t => {
    const { page, requests } = await environment(t, { width: 320, javascript: false });
    await page.goto(origin + '/dashboard?invoice_fixture=1');
    const reminder = page.getByRole('region', { name: 'Payment reminder' });
    assert.match(await reminder.innerText(), /2 invoices need payment/);
    const link = reminder.getByRole('link', { name: 'Review invoices' });
    assert.equal(await link.getAttribute('href'), '/dashboard#invoices-payment-heading');
    assert.ok((await link.boundingBox()).height >= 44);
    await fit(page);
    await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
    await fit(page);
    assert.ok((await link.boundingBox()).height >= 44, 'Payment shortcut remains usable with enlarged text.');
    assert.ok(requests.every(request => request.method === 'GET'));
});

for (const width of [390, 1440]) for (const theme of ['light', 'dark']) {
    test(`dashboard brings services into view and exposes owned website tools by keyboard at ${width}px ${theme}`, async t => {
        const { page } = await environment(t, { width, theme });
        await page.goto(origin + '/dashboard?invoice_fixture=1');
        const menu = page.locator('[data-panel-menu]');
        if (width < 1024) {
            assert.equal(await menu.evaluate(element => element.open), false, 'Mobile Menu starts collapsed.');
            assert.ok((await page.locator('.site-sidebar').boundingBox()).height <= 100, 'Closed navigation stays compact.');
            assert.equal(await page.getByRole('button', { name: 'Sign out', exact: true }).isVisible(), false);
            await menu.locator('summary').press('Enter');
            assert.equal(await page.getByRole('button', { name: 'Sign out', exact: true }).isVisible(), true);
            await menu.locator('summary').press('Escape');
            assert.equal(await menu.evaluate(element => element.open), false);
        }
        const services = await page.getByRole('heading', { name: 'Your services', exact: true }).boundingBox();
        assert.ok(services.y < 950, 'Service work appears in the first screen instead of below repeated summary cards.');
        const reminder = page.getByRole('region', { name: 'Payment reminder' });
        assert.match(await reminder.innerText(), /2 invoices need payment.*Review the saved charges and due dates/s);
        assert.equal(await reminder.getByRole('link', { name: 'Review invoices' }).getAttribute('href'), '/dashboard#invoices-payment-heading');
        assert.equal(await page.locator('#invoices-payment-heading').count(), 1);
        await fit(page);
        await capture(page, 'dashboard-populated', width, theme);
        const website = page.getByRole('article').filter({ has: page.getByRole('heading', { name: 'First website', exact: true }) });
        assert.equal(await website.first().getByText('Not public yet', { exact: true }).count(), 1,
            'A prepared runtime must not look publicly ready to a customer.');
        const primaryDomain = page.getByRole('link', { name: 'Review primary domain', exact: true });
        assert.equal(await primaryDomain.getAttribute('href'), '/services/10#primary-domain');
        assert.equal(await page.getByRole('link', { name: 'Connect or register a domain', exact: true }).count(), 0,
            'An attached domain should lead to review rather than repeat setup.');
        const tools = website.locator('details').filter({ has: page.locator('summary').filter({ hasText: /^Website tools$/ }) });
        assert.equal(await tools.evaluate(element => element.open), false);
        await tools.locator('summary').press('Enter');
        const setup = tools.getByRole('link', { name: 'Website setup', exact: true });
        assert.equal(await setup.getAttribute('href'), '/services/10#website');
        await setup.press('Enter');
        await page.waitForURL(origin + '/services/10#website');
        assert.equal(await page.locator('#website').isVisible(), true);
        const navigation = page.getByRole('navigation', { name: 'Website navigation', exact: true });
        assert.equal(await navigation.getByRole('link', { name: 'Edit website', exact: true }).count(), 0, 'Custom hosting never requires Builder.');
        assert.equal(await page.getByText('Foreign mail', { exact: true }).count(), 0);
        assert.equal(await page.getByText('Other website mail', { exact: true }).count(), 0);
    });

    test(`service guidance preserves typed domain edits and direct task access at ${width}px ${theme}`, async t => {
        const { page } = await environment(t, { width, theme });
        await page.goto(origin + '/services/10');
        assert.equal(await page.getByRole('navigation', { name: 'Service sections', exact: true }).count(), 0, 'Website navigation is not duplicated.');
        const guidance = page.locator('.site-service-guidance').first();
        assert.equal(await guidance.evaluate(element => element.open), false);
        const tasks = await page.locator('.site-service-tasks > .card').evaluateAll(elements => elements.map(element => element.id).filter(Boolean));
        assert.deepEqual(tasks.slice(0, 3), ['website', 'primary-domain', 'domains'], 'Website and domain tasks appear before secondary operations.');
        const registration = page.locator('.site-service-registration');
        assert.equal(await registration.evaluate(element => element.open), false, 'Registering a new domain is a deliberate alternative.');
        assert.equal(await page.getByLabel('Domain name', { exact: true }).isVisible(), true);
        assert.equal(await page.getByLabel('Domain to register', { exact: true }).isVisible(), false);
        await fit(page);
        await capture(page, 'custom-website', width, theme);
        if (width >= 1280) {
            const nav = await page.getByRole('navigation', { name: 'Website navigation', exact: true }).boundingBox();
            const body = await page.locator('#website').boundingBox();
            assert.ok(body.x > nav.x + nav.width, 'Desktop tasks sit beside the inner site rail.');
            assert.ok(body.width >= 380, 'The content column retains usable room beside both navigation rails.');
        }
        const domain = page.getByLabel('Domain name', { exact: true });
        await domain.fill('unsaved-example.invalid');
        await guidance.locator(':scope > summary').press('Enter');
        assert.equal(await domain.inputValue(), 'unsaved-example.invalid');
        await guidance.locator(':scope > summary').press('Enter');
        await page.goto(origin + '/services/10#site-health');
        assert.equal(await page.locator('#site-health').isVisible(), true);
        assert.equal(await guidance.evaluate(element => element.open), true, 'Direct hashes reveal their guidance.');
        assert.equal(await domain.inputValue(), 'unsaved-example.invalid', 'Following same-page guidance keeps the typed domain draft.');
        await page.goto(origin + '/services/11#business-email');
        assert.equal(await page.getByRole('navigation', { name: 'Service sections', exact: true }).count(), 1);
        await page.getByRole('region', { name: 'info@first.example.invalid', exact: true })
            .getByText('Change password', { exact: true }).press('Enter');
        const password = page.getByLabel('New password', { exact: true }).first();
        assert.equal(await password.getAttribute('aria-describedby'), 'mailbox-address-31 mailbox-password-hint-31');
        assert.equal(await page.locator('#mailbox-address-31').count(), 1);
        assert.equal(await page.locator('#mailbox-password-hint-31').isVisible(), true);
        assert.equal(await password.evaluate(element => element.form.querySelector('[name=_csrf]').value), 'synthetic-navigation-token');
        await fit(page);
    });

    test(`empty dashboard gives a usable first step at ${width}px ${theme}`, async t => {
        const { page } = await environment(t, { width, theme, empty: true });
        await page.goto(origin + '/dashboard');
        assert.equal(await page.getByRole('heading', { level: 1, name: 'Dashboard', exact: true }).count(), 1);
        const start = page.locator('.site-dashboard-focus').getByRole('link');
        assert.equal(await start.getAttribute('href'), '/catalog');
        assert.equal(await page.getByRole('region', { name: 'Payment reminder' }).count(), 0);
        assert.ok((await start.boundingBox()).y < 1000, 'The first action is reachable in the first mobile screen.');
        assert.equal(await page.getByRole('navigation', { name: 'Main navigation', exact: true }).getByRole('link', { name: 'Customers', exact: true }).count(), 0);
        await fit(page);
        await capture(page, 'dashboard-empty', width, theme);
    });
}

for (const width of [390, 1440]) test(`native links reveal setup and secondary tasks with JavaScript unavailable at ${width}px`, async t => {
    const { page } = await environment(t, { width, javascript: false });
    await page.goto(origin + '/dashboard');
    const menu = page.locator('[data-panel-menu]');
    assert.equal(await menu.evaluate(element => element.open), false, 'Native Menu starts compact without depending on JavaScript.');
    assert.equal(await menu.getByRole('button', { name: 'Sign out', exact: true }).isVisible(), false);
    await menu.locator('summary').press('Enter');
    assert.equal(await menu.getByRole('button', { name: 'Sign out', exact: true }).isVisible(), true, 'Account actions remain available through the native Menu.');
    for (const [path, target] of [['/services/10', 'site-health'], ['/services/10', 'site-health-check-0'], ['/services/11', 'email-setup'],
        ['/services/10', 'dns-records'], ['/services/10', 'ssl'], ['/services/10', 'register-domain-name']]) {
        await page.goto(origin + path + '#' + target);
        assert.equal(await page.locator('#' + target).isVisible(), true);
        assert.equal(await page.locator('#' + target).evaluate(element => element.closest('details').open), true);
        await fit(page);
    }
});

for (const [width, theme, javascript] of [[320, 'dark', false], [390, 'light', true], [1440, 'dark', true]]) {
    test(`compare website plans and submit only the reviewed plan at ${width}px ${theme}`, async t => {
        const { page, requests } = await environment(t, { width, theme, javascript, catalog: true });
        await page.goto(origin + '/catalog');
        const hosting = page.getByRole('region', { name: 'Website hosting' });
        const starter = hosting.getByRole('article', { name: 'Starter' });
        const own = hosting.getByRole('article', { name: 'Your own site' });
        assert.match(await starter.innerText(), /\$12\.00\s*\/ month\s*Storage\s*10 GB\s*Visual Builder\s*Included/);
        assert.match(await own.innerText(), /\$20\.00\s*\/ month\s*Storage\s*25 GB\s*Visual Builder\s*Included/);
        assert.equal(await hosting.getByRole('button', { name: 'Create order' }).count(), 0);
        const prices = await hosting.locator('.site-catalog-price').evaluateAll(items => items.map(item => {
            const { left, bottom } = item.getBoundingClientRect();
            return { left, bottom };
        }));
        assert.equal(prices.length, 2);
        assert.equal(prices[0].left, prices[1].left);
        assert.ok(prices[1].bottom <= page.viewportSize().height, 'Both prices are visible before opening any order form.');
        await fit(page);
        await capture(page, 'website-comparison', width, theme);

        await page.getByRole('navigation', { name: 'Plan categories' }).getByRole('link', { name: 'Website hosting' }).press('Enter');
        await page.waitForURL(origin + '/catalog#plan-22');
        await page.keyboard.press('Tab');
        const first = starter.locator('summary');
        assert.equal(await first.evaluate(el => el === document.activeElement && getComputedStyle(el).outlineStyle === 'solid'), true);
        assert.ok((await first.boundingBox()).height >= 44);
        await page.keyboard.press('Space');
        assert.equal(await starter.getByRole('form', { name: 'Starter' }).isVisible(), true);
        // A second click on Review must never hit a submit button moved by a collapsing row above it.
        const review = own.getByText('Review', { exact: true });
        await review.dblclick();
        assert.equal(await starter.getByRole('button', { name: 'Create order for Starter' }).isVisible(), true);
        assert.equal(await own.getByRole('button').count(), 0);
        // Navigate through both open and closed rows, without moving focus directly to the target.
        await first.press('Tab');
        assert.equal(await starter.getByRole('button').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Tab');
        assert.equal(await own.locator('summary').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Enter');
        const order = own.getByRole('button', { name: 'Create order for Your own site' });
        await page.keyboard.press('Tab');
        assert.equal(await order.evaluate(el => el === document.activeElement), true);
        assert.match(await own.innerText(), /generates an invoice.*No payment is taken now.*after payment is confirmed/s);
        assert.ok(requests.every(request => request.method === 'GET'));

        // Stop the deliberate native submit in the browser before the read-only fixture.
        const key = await own.locator('[name=purchase_request_key]').inputValue();
        assert.match(key, /^[a-f0-9]{32}$/);
        const reviewed = await own.locator('[name=reviewed_offer]').inputValue();
        assert.match(reviewed, /^[a-f0-9]{64}$/);
        assert.notEqual(reviewed, await starter.locator('[name=reviewed_offer]').inputValue());
        await page.route(origin + '/orders', route => route.fulfill({
            status: 200, contentType: 'text/html', body: '<!doctype html><title>Order request captured</title>',
        }));
        const [response] = await Promise.all([page.waitForResponse(origin + '/orders'), page.keyboard.press('Enter')]);
        assert.equal(response.status(), 200);
        const request = response.request();
        assert.equal(request.method(), 'POST');
        assert.deepEqual([...new URLSearchParams(request.postData())], [
            ['_csrf', 'synthetic-signup-csrf'], ['plan_id', '23'], ['purchase_request_key', key], ['reviewed_offer', reviewed],
        ]);
    });
}

test('catalog reopens only the signup choice and reflows changed plan details at 200% text', async t => {
    const { page, fixture } = await environment(t, { width: 320, javascript: false, catalog: true });
    await fixture({ control: 'long-name' });
    await fixture({ control: 'price' });
    await page.goto(origin + '/catalog?plan=23#plan-23');
    const hosting = page.getByRole('region', { name: 'Website hosting' });
    assert.equal(await hosting.locator('article').first().getAttribute('id'), 'plan-23');
    assert.equal(await hosting.getByRole('form').getAttribute('aria-labelledby'), 'plan-23-name');
    const other = page.locator('#plan-22');
    const otherHeading = other.getByRole('heading');
    assert.ok((await otherHeading.innerText()).includes('<script>'), 'The tag spelling must remain visible as plain text.');
    assert.equal(await otherHeading.locator('script').count(), 0, 'The plan name must not create a script element.');
    assert.match(await other.locator('summary').innerText(), /\$19\.25/);
    await page.setViewportSize({ width: 1200, height: 900 });
    assert.equal(await other.getByRole('heading').evaluate(el => el.scrollWidth <= el.clientWidth + 1), true,
        'A long plan name must wrap inside its column without obscuring the price.');
    await page.setViewportSize({ width: 320, height: 900 });
    await page.evaluate(() => document.documentElement.style.fontSize = '200%');
    await fit(page);
    await other.locator('summary').press('Enter');
    assert.equal(await other.getByRole('form').getAttribute('aria-labelledby'), 'plan-22-name');
    await fit(page);
    await fixture({ control: 'remove-plan' });
    await page.goto(origin + '/catalog?plan=22#plan-22');
    assert.equal(await hosting.locator('summary').count(), 0);
    assert.equal(await hosting.getByRole('button', { name: 'Create order' }).isVisible(), true);
    assert.equal(await hosting.locator('[data-signup-choice]').count(), 0);
});
