import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture = fileURLToPath(new URL('./site-health-held-delivery-fixture.php', import.meta.url));

for (const width of [390, 1280]) {
    test(`Site Health stops sharing during a recorded hold at ${width}px`, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 800 }, javaScriptEnabled: false });
        let requests = 0;
        let fixtureMode = 'held';
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, 'https://health.example.test');
            if (url.pathname.startsWith('/assets/')) return route.fulfill({status: 404});
            assert.equal(url.pathname, '/services/73');
            assert.equal(route.request().method(), 'GET');
            requests++;
            const result = spawnSync(process.env.PHP_BINARY || 'php', [fixture, fixtureMode], { encoding: 'utf8' });
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            await route.fulfill({ contentType: 'text/html', body: result.stdout });
        });
        await page.goto('https://health.example.test/services/73');
        const health = page.locator('#site-health');
        assert.equal(await health.getByText('Check your site before sharing it').count(), 0);
        assert.equal(await health.locator('a[href^="https://custom.example.test"]').count(), 0);
        assert.match(await health.innerText(), /Wait for this website’s hold to clear/);
        assert.doesNotMatch(await health.innerText(), /INTERNAL_DO_NOT_DISCLOSE/);
        const detail = health.getByRole('region', { name: 'Review first: Website delivery' });
        assert.match(await detail.innerText(), /On hold.*not a live test/);
        assert.match(await health.innerText(), /HTTPS/);
        const link = detail.getByRole('link', { name: 'Review website status', exact: true });
        await link.focus();
        assert.equal(await link.evaluate(el => el === document.activeElement), true);
        await Promise.all([page.waitForURL('**/73#website'), page.keyboard.press('Enter')]);
        assert.equal(await page.locator('#website').evaluate(el => el === document.activeElement),true);
        assert.equal(requests, 1);
        fixtureMode = 'clear';
        await page.goto('https://health.example.test/services/73');
        const manual = health.getByText('Check your site before sharing it', {exact:true});
        await manual.press('Enter');
        assert.equal(await health.getByRole('link',{name:'open in a new tab'}).getAttribute('href'),'https://custom.example.test/');
        assert.equal(requests, 2);
    });
}

for (const [javaScriptEnabled, contactConfigured] of [[false, false], [false, true], [true, true]]) {
    test(`Failed website setup at 320px preserves tools and refreshes without a new order (JS ${javaScriptEnabled}, contact ${contactConfigured})`, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width: 320, height: 800 }, javaScriptEnabled });
        const fixture = fileURLToPath(new URL('./custom-website-operations-fixture.php', import.meta.url));
        const css = [process.env.FORMS_BOOTSTRAP_CSS, new URL('../../public/assets/app.css', import.meta.url),
            new URL('../../public/assets/panel-product.css', import.meta.url)].map(file => readFileSync(file, 'utf8')).join('\n');
        const visits = [];
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'clipboard', { value: {
                writeText: async () => { throw new Error('Clipboard unavailable'); },
            } });
        });
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            assert.equal(request.method(), 'GET');
            assert.equal(url.origin, 'https://health.example.test');
            if (url.pathname === '/assets/website-setup-recovery.js') {
                return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/website-setup-recovery.js', import.meta.url)) });
            }
            if (url.pathname.startsWith('/assets/')) return route.fulfill({ status: 404 });
            visits.push(url.pathname + url.search);
            const mode = visits.length === 1
                ? (contactConfigured ? 'failed-setup-contact' : 'failed-setup-invalid-contact') : 'owner';
            const result = spawnSync(process.env.PHP_BINARY || 'php', [fixture, mode], { encoding: 'utf8' });
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            await route.fulfill({ contentType: 'text/html',
                body: `<!doctype html><html lang="en"><style>${css}</style><main>${result.stdout}</main></html>` });
        });
        await page.goto('https://health.example.test/services/51#website');
        const website = page.locator('#website');
        const help = website.getByRole('link', {name: 'Email SiteCritter support'});
        if (contactConfigured) {
            assert.equal(await help.getAttribute('href'), 'mailto:help%2Bsetup@example.invalid');
            await help.focus();
            assert.ok(await help.evaluate(el => document.activeElement === el));
            assert.match(await website.innerText(), /Share the message below only if you choose to contact support/);
        } else {
            assert.equal(await help.count(), 0);
            assert.match(await website.innerText(), /No public support email is listed here/);
            assert.doesNotMatch(await website.innerText(), /SYNTHETIC-PRIVATE/);
        }
        await website.getByText('Support message', { exact: true }).press('Enter');
        const message = website.getByLabel('Message for support');
        assert.equal(await message.inputValue(), 'Please check website service #51. Setup could not finish. What should I do next?');
        assert.ok(await message.evaluate(el => el.readOnly && !el.form && !el.name));
        const copy = website.getByRole('button', {name: 'Copy message'});
        assert.equal(await copy.isVisible(), javaScriptEnabled);
        if (javaScriptEnabled) {
            await copy.press('Space');
            await website.getByText(/Copy unavailable/).waitFor();
            assert.ok(await message.evaluate(el => document.activeElement === el && !el.selectionStart && el.selectionEnd === el.value.length));
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        assert.equal(await page.locator('#site-dns-nameservers').count(), 0);
        const input = page.locator('#attach-domain-name');
        assert.equal(await input.isVisible(), false);
        await page.getByText('Show domain tools', {exact: true}).press('Enter');
        assert.equal(await input.isVisible(), true);
        await website.getByRole('link', {name: 'Check status'}).press('Enter');
        await website.getByText('Your hosting service is active', {exact: true}).waitFor();
        assert.equal(await message.count(), 0);
        assert.deepEqual(visits, ['/services/51', '/services/51']);
    });
}

// Exercise the same native refresh through a retry, an exhausted claim and a
// subsequently queued request. The service record itself stays queued throughout.
for (const [width, scale, theme, javaScriptEnabled] of [
    [320, 2, 'dark', false], [390, 1, 'light', true], [768, 2, 'light', false], [1440, 1, 'dark', true],
]) {
    test(`Website setup follows saved attempts at ${width}px without repeating an order`, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 940 }, javaScriptEnabled, colorScheme: theme });
        const script = fileURLToPath(new URL('./custom-website-operations-fixture.php', import.meta.url));
        const css = [process.env.FORMS_BOOTSTRAP_CSS, new URL('../../public/assets/app.css', import.meta.url),
            new URL('../../public/assets/panel-product.css', import.meta.url)].map(file => readFileSync(file, 'utf8')).join('\n');
        const states = ['retry', 'stopped', 'waiting', 'unconfirmed'];
        const destination = 'https://health.example.test/services/51';
        await page.route('**/*', async route => {
            const request = route.request();
            assert.equal(request.method(), 'GET');
            const url = new URL(request.url());
            assert.equal(url.origin, 'https://health.example.test');
            if (url.pathname === '/assets/website-setup-recovery.js') {
                return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/website-setup-recovery.js', import.meta.url)) });
            }
            if (url.pathname.startsWith('/assets/')) return route.fulfill({ status: 404 });
            assert.equal(url.href, destination);
            assert.ok(states.length > 0);
            const result = spawnSync(process.env.PHP_BINARY || 'php', [script, 'attempt-' + states.shift()], { encoding: 'utf8' });
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="en" data-bs-theme="${theme}">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <style>${css}html{font-size:${scale * 100}%}
                main{margin-inline:auto;width:calc(100% - 2.5rem)}</style><main>${result.stdout}</main></html>` });
        });

        await page.goto(destination + '#website');
        const overview = page.locator('#website');
        const expectStep = async (name, action) => {
            await overview.getByRole('heading', { name, exact: true }).waitFor();
            assert.equal(await overview.locator('form, a[href^="/orders"]').count(), 0);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            if (action) await overview.getByRole('link', { name: action, exact: true }).press('Enter');
        };
        await expectStep('Another setup attempt is queued', 'Check progress');
        await expectStep('Website setup needs attention');
        assert.match(await overview.innerText(), /Automatic setup stopped/);
        assert.doesNotMatch(await overview.innerText(), /In progress|being prepared/);
        await overview.getByText('Support message', { exact: true }).press('Enter');
        const message = overview.getByLabel('Message for support');
        assert.match(await message.inputValue(), /service #51/);
        const brokenWords = await message.evaluate(el => {
            const style = getComputedStyle(el);
            const available = el.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const measure = document.createElement('canvas').getContext('2d');
            measure.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
            return el.value.split(/\s+/).filter(word => measure.measureText(word).width > available);
        });
        assert.deepEqual(brokenWords, [], 'The support message should fit ordinary words at the chosen text size');
        await overview.getByRole('link', {name:'Check status'}).press('Enter');
        await expectStep('Your website is queued for setup', 'Check progress');
        await expectStep('Waiting for a setup update');
        assert.equal(await page.locator('#website-setup-note').count(), 0);
        assert.deepEqual(states, []);
    });
}
