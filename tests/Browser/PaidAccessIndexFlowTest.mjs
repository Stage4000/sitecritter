import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const css = readFileSync(resolve(root, 'public/assets/paid-access-workspace.css'));
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true }); });
after(async () => { await browser?.close(); });

async function open(t, mode, width, theme = 'light') {
    const rendered = spawnSync('php', [resolve(root, 'tests/Browser/paid-access-index-fixture.php'), mode], {
        cwd: root, encoding: 'utf8', env: process.env,
    });
    assert.equal(rendered.status, 0, rendered.stderr);
    const context = await browser.newContext({ viewport: { width, height: 900 } });
    t.after(() => context.close());
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    await page.route('**/*', route => {
        const url = new URL(route.request().url());
        assert.equal(url.origin, 'http://paid-access.test');
        if (url.pathname === '/assets/paid-access-workspace.css') return route.fulfill({ contentType: 'text/css', body: css });
        return route.fulfill({ contentType: 'text/html', body: rendered.stdout });
    });
    await page.goto('http://paid-access.test/services/10/paid-access');
    await page.evaluate(theme => document.documentElement.dataset.bsTheme = theme, theme);
    return page;
}

for (const [width, theme, zoom] of [[320, 'dark', 2], [768, 'light', 1], [1200, 'dark', 1]]) {
    test(`paid-access tasks, draft state and keyboard links at ${width}px ${theme}`, async t => {
        const page = await open(t, 'populated', width, theme);
        if (zoom !== 1) await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        const tools = page.getByRole('link', {name: 'Back to website tools', exact: true});
        assert.equal(await tools.getAttribute('href'), '/services/10#site-content-hub-heading');
        assert.ok((await tools.boundingBox()).height >= 44);
        await page.keyboard.press('Tab');
        assert.ok(await tools.evaluate(node => document.activeElement === node));
        const cards = page.locator('.paid-access-task');
        assert.equal(await cards.count(), 4);
        assert.deepEqual(await cards.evaluateAll(nodes => nodes.map(node => new URL(node.href).pathname + new URL(node.href).hash)), [
            '/services/10/paid-access#paid-access-offers',
            '/services/10/paid-access/members',
            '/services/10/paid-access/private-pages',
            '/services/10/paid-access/member-downloads',
        ]);
        assert.match(await page.getByRole('status').textContent(), /Checkout is unavailable/);
        assert.equal(await page.locator('a[href="/services/10/paid-access/9/review"]').count(), 2);
        await cards.first().focus();
        assert.equal(await cards.first().evaluate(node => node === document.activeElement), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), true);
        assert.equal(await cards.first().evaluate(node => node.getBoundingClientRect().height >= 44), true);
        if (process.env.PAID_ACCESS_SCREENSHOT_DIR) {
            mkdirSync(process.env.PAID_ACCESS_SCREENSHOT_DIR, { recursive: true });
            await page.screenshot({ path: resolve(process.env.PAID_ACCESS_SCREENSHOT_DIR, `paid-access-${width}-${theme}.png`), fullPage: true });
        }
        if (width === 768) {
            await cards.nth(1).focus();
            await cards.nth(1).press('Enter');
            await page.waitForURL('**/services/10/paid-access/members');
        }
    });
}

test('empty and paged states keep direct recovery paths without inventing offers', async t => {
    const empty = await open(t, 'empty', 390);
    assert.equal(await empty.getByRole('heading', { name: 'Create your first offer draft' }).count(), 1);
    assert.equal(await empty.locator('.paid-access-offer').count(), 0);
    assert.equal(await empty.getByRole('link', { name: 'Create offer draft' }).count(), 2);
    const older = await open(t, 'older', 390);
    assert.equal(await older.getByRole('heading', { name: 'No older offer drafts' }).count(), 1);
    assert.equal(await older.getByRole('link', { name: 'Newest offers' }).count(), 2);
});

test('payment availability changes only the explanatory state, not private draft links', async t => {
    const page = await open(t, 'payments', 390);
    assert.match(await page.getByRole('status').textContent(), /Review each offer and its checkout state/);
    assert.equal(await page.locator('.paid-access-offer').count(), 2);
    assert.equal(await page.locator('a[href="/services/10/paid-access/9/review"]').count(), 2);
});
