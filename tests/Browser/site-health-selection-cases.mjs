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

async function openChecklist(browser, mode, width, colorScheme) {
    if (!html.has(mode)) {
        const page = execFileSync(process.env.PHP_BINARY || 'php', [fixture, mode], { encoding: 'utf8' });
        assert.doesNotMatch(page, /Warning:|Fatal error:|Notice:/);
        html.set(mode, page);
    }
    const page = await browser.newPage({ viewport: { width, height: 900 }, javaScriptEnabled: width === 390 || width === 1200, colorScheme });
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
    if (mode === 'changed' || mode === 'omitted') {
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
