import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORUM_TEST_HTML_DIR, 'Render render-forum-fixtures.php first.');
const html = readFileSync(resolve(process.env.FORUM_TEST_HTML_DIR, 'forum.html'), 'utf8');
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true }); });
after(async () => { await browser?.close(); });

async function fixture(t, width) {
    const context = await browser.newContext({ viewport: { width, height: 800 } });
    t.after(() => context.close());
    const requests = [];
    await context.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        assert.equal(url.origin, 'http://forum.test');
        assert.equal(request.method(), 'GET');
        requests.push(url.pathname + url.search);
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    page.setDefaultNavigationTimeout(8000);
    await page.goto('http://forum.test/services/10/forum');
    return { page, requests };
}

for (const width of [320, 768, 1280]) {
    test(`category cards wrap and retain readable theme colors at ${width}px`, async t => {
        const { page, requests } = await fixture(t, width);
        assert.equal(await page.locator('.forum-category').count(), 2);
        assert.equal(await page.locator('.forum-category script, .forum-category img').count(), 0);
        assert.equal(await page.evaluate(() => window.forumInjected), undefined);
        assert.ok((await page.locator('.forum-category__description').innerText()).includes('<script>'));
        assert.match(await page.locator('.forum-category').nth(1).innerText(), /Archived.*Threads remain readable/s);
        for (const accent of ['#ffffff', '#000000', '#ff00ff']) {
            await page.locator('main').evaluate((el, value) => el.style.setProperty('--accent', value), accent);
            const styles = await page.locator('.forum-category').first().evaluate(el => {
                const css = getComputedStyle(el);
                return { accent: css.borderInlineStartColor, ink: css.color, surface: css.backgroundColor };
            });
            assert.equal(styles.ink, 'rgb(15, 23, 42)');
            assert.equal(styles.surface, 'rgb(255, 255, 255)');
            assert.equal(styles.accent, { '#ffffff': 'rgb(255, 255, 255)', '#000000': 'rgb(0, 0, 0)', '#ff00ff': 'rgb(255, 0, 255)' }[accent]);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'No horizontal page overflow');
        }
        for (const link of await page.locator('.forum-category a').all()) {
            const box = await link.boundingBox();
            assert.ok(box.width >= 44 && box.height >= 44);
        }
        assert.deepEqual(requests, ['/services/10/forum']);
    });
}

test('keyboard users can focus every card action and repeatedly return to the scoped index', async t => {
    const { page, requests } = await fixture(t, 320);
    const expected = ['/services/10/forum/threads?category=7', '/services/10/forum/categories/7', '/services/10/forum/threads?category=8', '/services/10/forum/categories/8'];
    for (let cycle = 0; cycle < 2; cycle++) {
        const seen = [];
        for (let i = 0; i < 24 && seen.length < 4; i++) {
            await page.keyboard.press('Tab');
            const action = await page.evaluate(() => {
                const el = document.activeElement;
                if (!el.matches('.forum-category a')) return null;
                const css = getComputedStyle(el);
                const rect = el.getBoundingClientRect();
                return { href: el.getAttribute('href'), outline: css.outlineStyle, width: parseFloat(css.outlineWidth), offset: parseFloat(css.outlineOffset), left: rect.left, right: rect.right };
            });
            if (action) {
                assert.equal(action.outline, 'solid');
                assert.ok(action.width >= 3 && action.offset >= 3);
                assert.ok(action.left >= 3 && action.right <= 317, 'Focus ring fits viewport');
                seen.push(action.href);
            }
        }
        assert.deepEqual(seen, expected);
        await Promise.all([page.waitForURL('**/services/10/forum/categories/8'), page.keyboard.press('Enter')]);
        await page.goBack();
        assert.equal(new URL(page.url()).pathname, '/services/10/forum');
        // Reset to the start of keyboard traversal after browser history restores focus.
        await page.reload();
    }
    assert.ok(requests.every(path => path.startsWith('/services/10/forum')));
});
