import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.ADMIN_TRIAL_HTML_DIR, 'Render AdminTrialEnrollmentsTest.php first.');
const css = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const panel = readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8');
const bootstrap = process.env.FORMS_BOOTSTRAP_CSS ? readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8') : '';

for (const [width, javaScriptEnabled] of [[320, false], [1280, true]]) {
    test(`private native trial records filter and page at ${width}px`, { timeout: 30000 }, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled });
        let posts = 0;
        await context.route('**/*', async route => {
            const request = route.request(), url = new URL(request.url());
            if (request.method() !== 'GET') { posts++; return route.abort(); }
            if (url.pathname === '/admin/trial-offers') {
                const query = url.searchParams;
                const fixture = query.has('before') ? 'earlier' : query.get('q') === 'No such customer' ? 'empty'
                    : query.get('q') === 'Customer 103' && query.get('state') === 'attention' ? 'conversion-review'
                    : query.get('q') ? 'search' : ['attention', 'converted', 'ended'].includes(query.get('state')) ? query.get('state') : 'all';
                const html = readFileSync(resolve(process.env.ADMIN_TRIAL_HTML_DIR, `${fixture}.html`), 'utf8');
                // Exercise native navigation and forms without rewriting the rendered HTML.
                return route.fulfill({
                    contentType: 'text/html',
                    headers: { 'content-security-policy': "script-src 'none'" },
                    body: html,
                });
            }
            if (url.pathname === '/assets/panel-product.css') {
                return route.fulfill({ contentType: 'text/css', body: panel });
            }
            if (url.pathname.endsWith('.css')) {
                return route.fulfill({ contentType: 'text/css', body: url.href.includes('bootstrap') ? bootstrap : css });
            }
            return route.abort();
        });
        const page = await context.newPage(); page.setDefaultTimeout(5000);
        const cards = page.locator('section[aria-labelledby^="trial-record-"]');
        await page.goto('https://trial.example.test/admin/trial-offers?view=enrollments');
        assert.equal(await cards.count(), 25);
        assert.match(await page.getByRole('heading', { name: 'Recorded website trials' }).innerText(), /Recorded/);
        await page.getByRole('link', { name: 'Earlier matching records' }).click();
        assert.equal(await cards.count(), 11);
        assert.match(new URL(page.url()).searchParams.get('before'), /^2026-12-01T12:00:00Z~112$/);
        assert.match(await page.locator('main').innerText(), /Accepted terms need review/);
        assert.doesNotMatch(await page.locator('main').innerText(), /Changed catalog|private_operator_note/);
        assert.equal(await page.getByRole('link', { name: 'Earlier matching records' }).count(), 0);
        await page.getByRole('link', { name: 'First matching records' }).click(); assert.equal(await cards.count(), 25);

        await page.getByLabel('Customer name or billing email').fill('100%_! Café');
        await page.getByRole('button', { name: 'Filter trial records' }).click();
        assert.equal(new URL(page.url()).searchParams.get('q'), '100%_! Café');
        const attention = page.getByRole('link', { name: 'Show records needing attention' });
        const href = new URL(await attention.getAttribute('href'), page.url());
        assert.equal(href.pathname, '/admin/trial-offers');
        assert.equal(href.searchParams.get('view'), 'enrollments');
        assert.equal(href.searchParams.get('state'), 'attention');
        assert.equal(href.searchParams.get('q'), '100%_! Café');
        assert.equal(await cards.count(), 1);
        assert.match(await cards.innerText(), /100%_! Café <script>unsafe\(\)<\/script>/);
        assert.equal(await cards.getByRole('link',{name:/Open .* customer details/}).getAttribute('href'), '/admin/customers/132');
        const serviceLink=cards.getByRole('link',{name:/Review saved website service #/});
        assert.match(await serviceLink.getAttribute('href'),/^\/admin\/services\/[1-9]\d*$/);
        assert.ok((await serviceLink.boundingBox()).height>=44);
        await page.getByLabel('Customer name or billing email').fill('');
        await page.getByLabel('Trial records', { exact: true }).selectOption('converted');
        await page.getByRole('button', { name: 'Filter trial records' }).click();
        assert.equal(await cards.count(), 2);
        assert.match(await page.locator('main').innerText(), /Original invoice unavailable; conversion remains recorded/);
        assert.match(await page.locator('main').innerText(), /Paid/);
        const conversion=page.locator('section[aria-labelledby="trial-record-103"]');
        const invoice=conversion.getByRole('link',{name:/Review recorded conversion invoice #/});
        assert.match(await invoice.getAttribute('href'),/^\/admin\/customers\/103#invoice-[1-9]\d*$/);
        assert.ok((await invoice.boundingBox()).height>=44);
        assert.equal(await page.locator('section[aria-labelledby="trial-record-109"]').getByRole('link',{name:/Review recorded conversion invoice/}).count(),0);


        await page.getByLabel('Trial records', { exact: true }).selectOption('attention');
        await page.getByRole('button', { name: 'Filter trial records' }).click();
        assert.equal(await cards.count(), 5);
        assert.equal(await attention.count(), 0);
        const filter = page.getByLabel('Trial records', { exact: true });
        assert.equal(await filter.locator('option:checked').textContent(), 'Needs attention');
        const clipped = await filter.evaluate(select => {
            const style = getComputedStyle(select);
            const context = document.createElement('canvas').getContext('2d');
            context.font = style.font;
            const available = select.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            return [...select.options].filter(option => context.measureText(option.text).width > available)
                .map(option => option.text);
        });
        assert.deepEqual(clipped, []);
        assert.match(await page.locator('main').innerText(), /Service missing or ownership changed/);
        for(const id of [101,105])assert.equal(await page.locator('section[aria-labelledby="trial-record-'+id+'"]').getByRole('link',{name:/Review saved website service/}).count(),0);
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),true);
        await page.evaluate(()=>document.documentElement.style.fontSize='');

        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), true);
        if (process.env.ADMIN_TRIAL_SCREENSHOT_DIR) {
            await page.screenshot({ path: resolve(process.env.ADMIN_TRIAL_SCREENSHOT_DIR, `trial-records-${width}.png`), fullPage: true });
        }
        const search = page.getByLabel('Customer name or billing email');
        await search.fill('Customer 103');
        await search.press('Enter');
        const warning = cards.getByText('Check the original invoice', { exact: true });
        await warning.waitFor();
        assert.equal(await cards.count(), 1);
        assert.equal(await cards.locator('a[href*="#invoice-"]').count(), 0);
        assert.match(await cards.innerText(), /before collecting payment/);
        assert.doesNotMatch(await cards.innerText(), /private_operator_note/);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
        const service = cards.getByRole('link', {name: /Review saved website service/});
        const customer = cards.getByRole('link', {name: 'Open Customer 103 customer details'});
        await service.focus();
        await page.keyboard.press('Tab');
        assert.ok(await customer.evaluate(link => link === document.activeElement));
        assert.equal(await customer.getAttribute('href'), '/admin/customers/103');
        assert.ok((await customer.boundingBox()).height >= 44);
        await page.evaluate(() => document.documentElement.style.fontSize = '');

        await page.getByLabel('Customer name or billing email').fill('No such customer');
        await page.getByRole('button', { name: 'Filter trial records' }).click();
        await page.getByRole('status').filter({hasText: 'No trial records match'}).waitFor();
        assert.equal(await cards.count(), 0);
        assert.match(await page.getByRole('status').innerText(), /No trial records match/);
        assert.equal(posts, 0);
    });
}
