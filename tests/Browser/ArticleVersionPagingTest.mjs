import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS);
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const fixture = fileURLToPath(new URL('./article-version-paging-fixture.php', import.meta.url));
const origin = 'https://private-blog-history.test';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' }); });
after(async () => { await browser?.close(); });

for (const width of [390, 1280]) {
    test(`older saved versions remain reachable without losing editor text at ${width}px`, { timeout: 20000 }, async t => {
        // Disable Bootstrap's smooth scroll while focus moves from the title to version history.
        const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled: false, reducedMotion: 'reduce' });
        t.after(() => context.close());
        await context.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, origin);
            assert.equal(route.request().method(), 'GET');
            if (url.pathname.startsWith('/assets/')) return route.fulfill({ status: 200, contentType: 'text/javascript', body: '' });
            const rendered = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [fixture, url.pathname + url.search], { encoding: 'utf8' }));
            await route.fulfill({ status: rendered.status, contentType: 'text/html', body: `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style></head><body>${rendered.html}</body></html>` });
        });
        const page = await context.newPage();
        await page.goto(origin + '/services/10/articles/1');
        await page.getByLabel('Article title', { exact: true }).fill('Unsaved original editor');
        await page.locator('#article-saved-versions summary').click();
        assert.equal(await page.locator('#article-saved-versions li').count(), 50);
        assert.equal(await page.getByRole('link', { name: 'Review version 1 (new tab)', exact: true }).count(), 0);
        const olderLink = page.getByRole('link', { name: 'Open older saved versions (new tab)' });
        assert.ok((await olderLink.boundingBox()).height >= 44);
        assert.equal(await olderLink.getAttribute('href'), '/services/10/articles/1?versions_before=4#article-saved-versions');
        const [older] = await Promise.all([page.waitForEvent('popup'), olderLink.press('Enter')]);
        await older.waitForURL(origin + '/services/10/articles/1?versions_before=4#article-saved-versions');
        await older.getByRole('link', { name: 'Review version 1 (new tab)', exact: true }).waitFor();
        assert.equal(await older.locator('#article-saved-versions li').count(), 3);
        assert.equal(await older.getByRole('link', { name: 'Open older saved versions (new tab)' }).count(), 0);
        assert.equal(await older.getByLabel('Article title', { exact: true }).inputValue(), 'Saved version 53');
        assert.equal(await page.getByLabel('Article title', { exact: true }).inputValue(), 'Unsaved original editor');
        const [version] = await Promise.all([older.waitForEvent('popup'), older.getByRole('link', { name: 'Review version 1 (new tab)', exact: true }).press('Enter')]);
        await version.getByRole('heading', { name: 'Review saved version 1', exact: true }).waitFor();
        assert.equal(await version.getByRole('article').getByText('Body 1', { exact: true }).isVisible(), true);
        assert.ok(await version.getByText('Private saved-version review. Opening this page does not change your current draft or verify what is published.', { exact: true }).isVisible());
        const [latest] = await Promise.all([older.waitForEvent('popup'), older.getByRole('link', { name: 'Open newest saved versions (new tab)' }).press('Enter')]);
        await latest.waitForURL(origin + '/services/10/articles/1?versions=latest#article-saved-versions');
        assert.equal(await latest.locator('#article-saved-versions li').count(), 50);
        assert.ok(await latest.getByRole('link', { name: 'Review version 53 (new tab)', exact: true }).isVisible());
        assert.equal(await page.getByLabel('Article title', { exact: true }).inputValue(), 'Unsaved original editor');
        assert.ok(await older.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        for (const query of ['?versions_before=0', '?versions_before%5B%5D=4', '?versions_before=99999999999999999999999']) {
            assert.equal((await older.goto(origin + '/services/10/articles/1' + query)).status(), 404);
        }
        assert.equal((await older.goto(origin + '/services/10/articles/2?versions_before=4')).status(), 404);
        assert.equal(await older.getByText('Other website secret', { exact: true }).count(), 0);
        assert.equal((await older.goto(origin + '/services/10/articles/1?versions_before=1#article-saved-versions')).status(), 200);
        assert.ok(await older.getByText('No saved versions before version 1.', { exact: true }).isVisible());
        assert.ok(await older.getByRole('link', { name: 'Open newest saved versions (new tab)' }).isVisible());
    });
}
