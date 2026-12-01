import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide the local Bootstrap 5.3.3 stylesheet used by the panel.');
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const html = execFileSync(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./article-preview-fixture.php', import.meta.url))], { encoding: 'utf8' })
    .replace('</head>', `<style>${css}</style></head>`);
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' }); });
after(async () => { await browser?.close(); });

for (const width of [390, 720, 1440]) {
    test(`saved draft disclosures have large keyboard targets without JavaScript at ${width}px`, { timeout: 20000 }, async t => {
        const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled: false });
        t.after(() => context.close());
        const page = await context.newPage();
        await page.setContent(html);
        const index = page.getByRole('link', { name: 'Preview article list', exact: true });
        assert.equal(await index.getAttribute('href'), '/services/10/builder/blog-layout/preview');
        assert.ok((await index.boundingBox()).height >= 44);
        assert.equal(await index.getAttribute('target'), null);
        await index.focus();
        assert.ok(await index.evaluate(el => el === document.activeElement));
        const summary = page.getByText('Checks for this saved draft', { exact: true });
        assert.ok((await summary.boundingBox()).height >= 44);
        const search = page.getByText('Search appearance preview', { exact: true });
        assert.ok((await search.boundingBox()).height >= 44);
        for (let i = 0; i < 30 && !(await summary.evaluate(el => el === document.activeElement)); i++) {
            await page.keyboard.press('Tab');
        }
        assert.ok(await summary.evaluate(el => el === document.activeElement));
        assert.ok(await summary.evaluate(el => {
            const css = getComputedStyle(el);
            return css.outlineStyle === 'solid' && parseFloat(css.outlineWidth) >= 3;
        }));
        assert.ok(await summary.evaluate(el => el.parentElement.open));
        await page.keyboard.press('Enter');
        assert.equal(await summary.evaluate(el => el.parentElement.open), false);
        await page.keyboard.press('Enter');
        assert.ok(await summary.evaluate(el => el.parentElement.open));
        assert.ok(await page.getByRole('link', { name: 'Edit the article body' }).isVisible());
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    });
}
