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
const fixture = fileURLToPath(new URL('./article-text-download-fixture.php', import.meta.url));
const origin = 'https://private-article-text.test';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' }); });
after(async () => { await browser?.close(); });
for (const width of [390, 1280]) {
    test(`native current and historical text downloads preserve unsaved editor text at ${width}px`, { timeout: 20000 }, async t => {
        const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled: false, acceptDownloads: true });
        t.after(() => context.close());
        await context.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, origin);
            assert.equal(route.request().method(), 'GET');
            if (url.pathname.startsWith('/assets/')) return route.fulfill({ contentType: 'text/javascript', body: '' });
            const result = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [fixture, url.pathname + url.search], { encoding: 'utf8' }));
            const attachment = result.headers['Content-Disposition'];
            await route.fulfill({ status: result.status, headers: result.headers,
                contentType: attachment ? result.headers['Content-Type'] : 'text/html',
                body: attachment ? result.html : `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style></head><body>${result.html}</body></html>` });
        });
        const page = await context.newPage();
        await page.goto(origin + '/services/10/articles/1');
        await page.getByLabel('Article title', { exact: true }).fill('Unsaved local title');
        const link = page.getByRole('link', { name: 'Download latest saved text', exact: true });
        assert.ok((await link.boundingBox()).height >= 44);
        assert.equal(await link.getAttribute('target'), '_blank');
        assert.ok(await page.getByText('Image files and live publication state are not included.', { exact: false }).isVisible());
        const [download] = await Promise.all([page.waitForEvent('download'), link.press('Enter')]);
        assert.equal(download.suggestedFilename(), 'article-1-version-2.txt');
        const text = readFileSync(await download.path(), 'utf8');
        assert.ok(text.includes('Current saved title'));
        assert.ok(text.includes('Current saved body\n\n第二段 <literal>'));
        assert.ok(!text.includes('Unsaved local title'));
        assert.equal(await page.getByLabel('Article title', { exact: true }).inputValue(), 'Unsaved local title');
        const version = await context.newPage();
        await version.goto(origin + '/services/10/articles/1/versions/1');
        const [old] = await Promise.all([version.waitForEvent('download'), version.getByRole('link', { name: 'Download text from version 1', exact: true }).press('Enter')]);
        assert.equal(old.suggestedFilename(), 'article-1-version-1.txt');
        const historical = readFileSync(await old.path(), 'utf8');
        assert.ok(historical.includes('Original saved title') && historical.includes('Original saved body'));
        assert.ok(!historical.includes('Current saved title'));
        assert.equal(await page.getByLabel('Article title', { exact: true }).inputValue(), 'Unsaved local title');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    });
}
