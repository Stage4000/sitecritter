import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture = fileURLToPath(new URL('./site-health-selection-fixture.php', import.meta.url));
const origin = 'https://health.example.test';
const html = new Map();

async function openChecklist(browser, mode, width, colorScheme, jsEnabled = width === 390 || width === 1200) {
    if (!html.has(mode)) {
        const page = execFileSync(process.env.PHP_BINARY || 'php', [fixture, mode], { encoding: 'utf8' });
        assert.doesNotMatch(page, /Warning:|Fatal error:|Notice:/);
        html.set(mode, page);
    }
    const page = await browser.newPage({ viewport: { width, height: 900 }, javaScriptEnabled: jsEnabled, colorScheme });
    page.setDefaultTimeout(6000);
    const unexpected = [];
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin === origin && url.pathname === '/services/10') {
            return route.fulfill({ contentType: 'text/html', body: html.get(mode) });
        }
        if (url.pathname.endsWith('/bootstrap.min.css')) {
            return route.fulfill({ contentType: 'text/css', body: readFileSync(process.env.FORMS_BOOTSTRAP_CSS) });
        }
        if (url.origin === origin && ['/assets/app.css', '/assets/panel-product.css'].includes(url.pathname)) {
            return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        }
        if (url.origin === origin && /^\/assets\/scenes\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) {
            return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        }
        unexpected.push(url.href);
        return route.abort();
    });
    await page.goto(origin + '/services/10');
    const shortcut = page.locator('#website a[href="#site-health-drafts"]');
    if (['changed', 'omitted', 'collection'].includes(mode)) {
        await shortcut.press('Enter');
        await page.locator('#site-health-drafts:focus').waitFor();
        assert.equal(await page.locator('.health-drafts').evaluate(el => el.open), true);
        await page.locator('.health-drafts summary').press('Enter');
    } else if (mode === 'pending') {
        await page.locator('#website').getByRole('link', { name: 'Review publication' }).press('Enter');
        await page.locator('#site-health-check-2:focus').waitFor();
        assert.equal(await page.locator('.health-selection').count(), 0);
    } else {
        assert.equal(await shortcut.count(), 0);
        await page.locator('.site-launch-checklist > summary').press('Enter');
    }
    assert.deepEqual(unexpected, []);
    return page;
}

test('The service-detail controller supplies public help only to the direct owner with failed setup', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    for (const mode of ['failed-support-owner', 'failed-support-missing', 'failed-support-assisted']) {
        const page = await openChecklist(browser, mode, 320, 'dark', false);
        const website = page.locator('#website');
        const contact = website.getByRole('link', { name: 'Email SiteCritter support' });
        if (mode === 'failed-support-owner') {
            assert.equal(await contact.getAttribute('href'), 'mailto:help%2Bsetup@example.invalid');
            assert.equal(await website.locator('textarea[readonly]').inputValue(), 'Please check website service #10. Setup could not finish. What should I do next?');
            assert.equal(await website.locator('form').count(), 0);
        } else {
            assert.equal(await contact.count(), 0);
            if (mode === 'failed-support-missing') assert.match(await website.innerText(), /No public support email is listed here/);
            else assert.equal(await website.locator('#website-setup-note').count(), 0);
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.close();
    }
});

test('Owners can compare drafts by keyboard without confusing selection with public delivery', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    for (const [width, scheme] of [[320, 'dark'], [390, 'light'], [768, 'dark'], [1200, 'light'], [1440, 'dark']]) {
        const page = await openChecklist(browser, 'changed', width, scheme);
        const panel = page.locator('#site-health');
        const selection = panel.getByRole('region', { name: '2 pages selected in Builder' });
        const drafts = panel.locator('.health-drafts');
        assert.match(await drafts.innerText(), /1 draft differs/);
        assert.equal(await selection.getByRole('link').getAttribute('href'), '/services/10/builder/releases#release-saved-pages');
        assert.equal(await panel.locator('#site-health-check-2 .badge').innerText(), 'Recorded');
        assert.equal(await panel.locator('[href="/services/10/connection"]').count(), 1);
        assert.equal(await panel.locator('#site-health-review-first').innerText(), 'Check public access');
        const summary = drafts.locator('summary');
        assert.equal(await drafts.locator('ul').isVisible(), false);
        await summary.press('Space');
        assert.deepEqual(await drafts.locator('.health-page-label span').allTextContents(), ['Same revision', 'Different draft']);
        assert.match(await drafts.locator('li').last().innerText(), /<img src=x onerror=alert\(1\)>/);
        assert.equal(await drafts.locator('img, form, button').count(), 0);
        for (const url of ['/1/preview?reviewed_revision=3', '/1#design', '/2/preview?reviewed_revision=5', '/2#design']) {
            await page.keyboard.press('Tab');
            const link = page.locator(':focus');
            assert.equal(await link.getAttribute('href'), '/services/10/builder/pages' + url);
            if (url.includes('/preview')) {
                assert.equal(await link.getAttribute('target'), '_blank');
                assert.equal(await link.getAttribute('rel'), 'noopener noreferrer');
            }
            assert.ok((await link.boundingBox()).height >= 44);
            assert.equal(await link.evaluate(el => getComputedStyle(el).outlineStyle !== 'none'), true);
        }
        const shared = await panel.locator('#site-launch-share-text').inputValue();
        assert.match(shared, /Builder selection: Recorded/);
        assert.doesNotMatch(shared, /LongTitle|Contact|onerror|customer-1|\/services|reviewed_revision|draft differs|[a-f0-9]{24}/);
        const fits = () => panel.evaluate(root => document.documentElement.scrollWidth <= innerWidth &&
            [root, ...root.querySelectorAll('.health-selection, .health-drafts, .health-drafts li')].every(el => el.scrollWidth <= el.clientWidth + 1));
        assert.ok(await fits(), 'Selection fits at ' + width);
        await page.emulateMedia({ forcedColors: 'active' });
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        assert.ok(await fits(), 'Zoomed selection fits at ' + width);
        await summary.press('Enter');
        assert.equal(await drafts.locator('ul').isVisible(), false);
        await page.close();
    }
});

test('Omissions are distinct from new edits and comparison is private to the active owner', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    for (const mode of ['current', 'omitted', 'support', 'preview', 'held', 'pending']) {
        const page = await openChecklist(browser, mode, 1200, 'light');
        const panel = page.locator('#site-health');
        const selection = panel.locator('.health-selection');
        if (mode === 'current' || mode === 'omitted') {
            assert.equal(await selection.locator('h3').innerText(), mode === 'current'
                ? '2 pages selected in Builder' : '1 page selected in Builder');
            await panel.locator('.health-drafts summary').press('Enter');
            assert.deepEqual(await panel.locator('.health-page-label span').allTextContents(),
                ['Same revision', mode === 'current' ? 'Same revision' : 'Outside selection']);
            assert.doesNotMatch(await panel.locator('.health-drafts summary').innerText(), /draft differs/);
        } else {
            assert.equal(await selection.count(), 0);
            assert.equal(await panel.locator('.health-drafts').count(), 0);
            assert.equal(await panel.locator('[href*="/builder/releases"]').count(), 0);
            const state = { held: 'On hold', pending: 'Pending' }[mode] || 'Unknown';
            assert.equal(await panel.locator('#site-health-check-2 .badge').innerText(), state);
        }
        await page.close();
    }
});


test('An owner can narrow a hundred drafts without changing the selection or disclosing a search', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    for (const [width, scheme] of [[320, 'dark'], [390, 'light'], [768, 'dark'], [1200, 'light']]) {
        const page = await openChecklist(browser, 'collection', width, scheme, true);
        const extra = [];
        page.on('request', request => extra.push(request.url()));
        const drafts = page.locator('.health-drafts');
        const summary = drafts.locator('summary');
        const status = drafts.getByRole('status');
        const search = drafts.getByRole('searchbox', { name: 'Find a draft by title' });
        const rows = drafts.getByRole('listitem');
        const share = page.locator('#site-launch-share-text');
        const report = await share.inputValue();
        const href = page.url();
        await summary.press('Enter');
        assert.equal(await rows.count(), 100);
        assert.equal(await status.innerText(), '100 of 100 pages.');
        const before = await rows.nth(1).getByRole('link').first().getAttribute('href');
        await page.keyboard.press('Tab');
        assert.equal(await page.locator(':focus').getAttribute('value'), 'all');
        await page.keyboard.press('ArrowRight');
        assert.equal(await rows.count(), 1);
        assert.match(await status.innerText(), /1 of 100 pages.*differ/);
        assert.equal(await rows.getByRole('link').first().getAttribute('href'), before);
        await page.keyboard.press('ArrowRight');
        assert.equal(await rows.count(), 98);
        await page.keyboard.press('Tab');
        assert.ok(await search.evaluate(el => el === document.activeElement));
        await search.fill('  CAFE ');
        assert.deepEqual(await rows.locator('bdi').allTextContents(), ['Café menu & prices', 'Café opening hours']);
        await search.fill('hours  CAFÉ');
        assert.equal(await rows.getByRole('link').last().getAttribute('href'), '/services/10/builder/pages/6#design');
        await search.fill('<b>private</b>');
        assert.equal(await rows.count(), 1);
        assert.equal(await rows.locator('bdi b').count(), 0);
        const fits = () => drafts.evaluate(root => [root, ...root.querySelectorAll('.health-page-filters, fieldset, label, li:not([hidden])')]
            .every(node => node.scrollWidth <= node.clientWidth + 1) && document.documentElement.scrollWidth <= innerWidth);
        assert.ok(await fits(), 'Long title and filters fit at ' + width);
        await page.emulateMedia({ forcedColors: 'active' });
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        assert.ok(await fits(), 'Enlarged filters fit at ' + width);
        await search.fill('unlisted draft');
        assert.equal(await rows.count(), 0);
        assert.match(await status.innerText(), /No matching pages/);
        await summary.press('Space');
        await summary.press('Space');
        assert.equal(await rows.count(), 0);
        await drafts.getByRole('button', { name: 'Reset filters' }).press('Enter');
        assert.equal(await search.inputValue(), '');
        assert.ok(await search.evaluate(el => el === document.activeElement));
        assert.equal(await rows.count(), 100);
        await page.keyboard.press('Tab');
        assert.match(await page.locator(':focus').getAttribute('href'), /\/1\/preview\?reviewed_revision=\d+$/);
        await drafts.getByRole('radio', { name: /Same revision/ }).check();
        assert.equal(await rows.count(), 1);
        assert.equal(await share.inputValue(), report);
        assert.doesNotMatch(report, /private|Café|subscriptions|unlisted draft|reviewed_revision/);
        assert.equal(page.url(), href);
        assert.deepEqual(extra, []);
        await page.close();
    }
});

test('The complete saved comparison and revision links still work without scripts', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    const page = await openChecklist(browser, 'collection', 390, 'light', false);
    const drafts = page.locator('.health-drafts');
    await drafts.locator('summary').press('Space');
    assert.equal(await drafts.getByRole('searchbox').count(), 0);
    assert.equal(await drafts.getByRole('radio').count(), 0);
    assert.equal(await drafts.getByRole('listitem').count(), 100);
    assert.equal(await drafts.getByRole('link', { name: /Preview draft/ }).count(), 100);
    await drafts.getByRole('link', { name: 'Back to page comparison' }).press('Enter');
    await page.locator('#site-health-drafts:focus').waitFor();
});
