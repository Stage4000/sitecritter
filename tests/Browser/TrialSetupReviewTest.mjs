import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const directory = process.env.TRIAL_SETUP_HTML_DIR;
assert.ok(directory, 'Render TrialSetupReviewTest.php with TRIAL_SETUP_HTML_DIR first.');
const css = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const panel = readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8');
const bootstrap = process.env.FORMS_BOOTSTRAP_CSS ? readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8') : '';

for (const [width, javaScriptEnabled] of [[320, false], [1280, true]]) {
    test(`native trial setup confirmation and recovery at ${width}px`, { timeout: 30000 }, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled });
        const posts = [];
        let state = 'ready';
        await context.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (request.method() === 'POST') {
                posts.push({ path: url.pathname, body: new URLSearchParams(request.postData()) });
                // A lost acknowledgement never licenses a replacement. The
                // subsequent native GET is the actual integration-rendered receipt.
                state = 'queued';
                return route.abort('connectionreset');
            }
            if (url.pathname === '/trials/1') {
                const fixture = state === 'history' && url.searchParams.has('before_event') ? 'earlier' : state;
                const html = readFileSync(resolve(directory, `${fixture}.html`), 'utf8');
                // These scenarios exercise native navigation and forms. Keep the rendered HTML intact.
                return route.fulfill({
                    contentType: 'text/html',
                    headers: { 'content-security-policy': "script-src 'none'" },
                    body: html,
                });
            }
            if (url.pathname === '/billing/invoices/1') {
                return route.fulfill({contentType:'text/html',body:'<h1>Saved trial invoice 1</h1>'});
            }
            if (url.pathname === '/assets/panel-product.css') {
                return route.fulfill({ contentType: 'text/css', body: panel });
            }
            if (url.pathname.endsWith('.css')) {
                return route.fulfill({ contentType: 'text/css', body: url.href.includes('bootstrap') ? bootstrap : css });
            }
            return route.abort();
        });
        let page = await context.newPage(); page.setDefaultTimeout(5000);
        await page.goto('https://trial.example.test/trials/1');
        const sections = () => page.getByRole('navigation', { name: 'Trial sections' });
        await sections().getByRole('link', { name: 'Status' }).press('Enter');
        await page.locator('#trial-setup-heading:focus').waitFor();
        await page.keyboard.press('Tab');
        const form = page.locator('form[action="/trials/1/setup"]');
        assert.equal(await form.getByRole('checkbox').evaluate(el => el === document.activeElement), true);
        assert.equal(await form.getByRole('checkbox').isChecked(), false);
        assert.equal(await form.evaluate(node => node.checkValidity()), false);
        await form.getByRole('button').click(); assert.equal(posts.length, 0);
        await form.getByRole('checkbox').check();
        // A deliberately lost acknowledgment need not load an error document.
        // Observe the actual failed setup request before fetching the receipt.
        const [submitted, failed] = await Promise.all([
            page.waitForRequest(request => request.method() === 'POST'),
            page.waitForEvent('requestfailed', request => request.method() === 'POST'
                && new URL(request.url()).pathname === '/trials/1/setup'),
            form.getByRole('button').click(),
        ]);
        assert.equal(failed, submitted);
        assert.ok(failed.failure());
        assert.equal(posts.length, 1);
        assert.equal(posts[0].path, '/trials/1/setup');
        assert.equal(posts[0].body.get('request_setup'), '1');
        assert.equal(posts[0].body.get('trial_identity'), '2:1');
        assert.match(posts[0].body.get('terms_sha256'), /^[a-f0-9]{64}$/);
        // Reopen in the same session. Do not race the browser's internal
        // error page or reload a POST that could already have succeeded.
        await page.close();
        page = await context.newPage();
        page.setDefaultTimeout(5000);
        await page.goto('https://trial.example.test/trials/1');
        assert.equal(await page.locator('form[action$="/setup"]').count(), 0);
        assert.equal(await page.getByRole('heading', { name: 'Website setup requested' }).count(), 1);
        await page.getByRole('link', { name: 'Refresh recorded status' }).click();
        assert.equal(posts.length, 1);
        assert.equal(await page.locator('form[action$="/cancel"]').count(), 1);

        const labels = { held: 'Website setup has not started', running: 'Website setup in progress',
            completed: 'Setup request processed', failed: 'Website setup needs operator review',
            missing: 'Setup needs review', ended: 'Trial period ended', canceled: 'Trial canceled' };
        for (const [fixture, heading] of Object.entries(labels)) {
            state = fixture; await page.goto('https://trial.example.test/trials/1');
            assert.equal(await page.getByRole('heading', { name: heading, exact: true }).count(), 1);
            assert.equal(await page.locator('form[action$="/setup"]').count(), 0);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
            assert.equal(await page.locator('dl time[datetime$="Z"]').count(), 2);
            assert.doesNotMatch(await page.locator('main').innerText(), /hidden\.env|private-key|password/);
            if (fixture === 'ended') {
                assert.match(await page.getByRole('status').innerText(), /period has ended/);
                assert.doesNotMatch(await page.locator('main').innerText(), /Your trial is active|an invoice was created/);
                assert.equal(await page.getByRole('link', { name: 'Open dashboard', exact: true }).getAttribute('href'), '/dashboard');
                assert.equal(await sections().getByRole('link', { name: 'Cancellation' }).count(), 1);
            } else if (fixture === 'canceled') {
                assert.equal(await sections().getByRole('link', { name: 'Cancellation' }).count(), 0);
            }
            assert.equal(posts.length, 1);
        }
        state = 'converted'; await page.goto('https://trial.example.test/trials/1');
        const exactInvoice=page.getByRole('link',{name:'Review trial invoice #1',exact:true});
        assert.equal(await exactInvoice.getAttribute('href'),'/billing/invoices/1');
        assert.equal(await page.locator('form[action^="/trials/"]').count(),0);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),true);
        await exactInvoice.press('Enter');
        await page.waitForURL('https://trial.example.test/billing/invoices/1');
        await page.getByRole('heading',{name:'Saved trial invoice 1'}).waitFor();
        state = 'unverified'; await page.goto('https://trial.example.test/trials/1');
        assert.match(await page.getByRole('status').innerText(),/The linked invoice could not be verified/);
        assert.equal(await page.locator('a[href^="/billing/invoices/"]').count(),0);
        assert.equal(await page.getByRole('link',{name:'Review invoices and payment status',exact:true}).getAttribute('href'),'/dashboard#invoices');
        assert.equal(posts.length,1);
        state = 'history'; await page.goto('https://trial.example.test/trials/1');
        const history = page.getByRole('region', { name: 'Recorded trial activity' });
        assert.equal(await history.locator('li').count(), 25);
        const earlier = history.getByRole('link', { name: 'Earlier recorded activity' });
        const href = await earlier.getAttribute('href');
        assert.match(href, /^\/trials\/1\?before_event=[1-9][0-9]*#trial-history-heading$/);
        assert.equal(await history.locator('time[datetime$="Z"]').count(), 25);
        await sections().getByRole('link', { name: 'Activity' }).press('Enter');
        await page.locator('#trial-history-heading:focus').waitFor();
        await earlier.press('Enter');
        await page.waitForURL(new URL(href, page.url()).href);
        await page.locator('#trial-history-heading:focus').waitFor();
        assert.equal(await history.locator('li').count(), 7);
        assert.equal(await earlier.count(), 0);
        await history.getByRole('link', { name: 'Latest activity' }).press('Enter');
        await page.waitForURL('https://trial.example.test/trials/1#trial-history-heading');
        await page.locator('#trial-history-heading:focus').waitFor();
        assert.equal(await history.locator('li').count(), 25);
        assert.equal(posts.length, 1);
        if (process.env.TRIAL_SETUP_SCREENSHOT_DIR) {
            await page.screenshot({ path: resolve(process.env.TRIAL_SETUP_SCREENSHOT_DIR, `trial-history-${width}.png`), fullPage: true });
        }
    });
}
