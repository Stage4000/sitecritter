import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture = fileURLToPath(new URL('./article-time-preview-fixture.php', import.meta.url));
const script = readFileSync(new URL('../../public/assets/article-draft.js', import.meta.url), 'utf8');
const css = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const render = (mode, query = {}) => execFileSync(process.env.PHP_BINARY || 'php',
    [fixture, mode, JSON.stringify(query)], { encoding: 'utf8' });

for (const [width, javaScriptEnabled] of [[390, true], [1440, true], [390, false]]) {
    test(`article time checks recover without changing original edits at ${width}px (JavaScript ${javaScriptEnabled})`, { timeout: 45000 }, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled });
        let interrupted = false;
        let writes = 0;
        await context.route('**/*', async route => {
            const req = route.request();
            assert.equal(req.method(), 'GET', 'Time checks must never send a save or scheduling request');
            if (req.method() !== 'GET') writes++;
            const url = new URL(req.url());
            assert.equal(url.origin, 'https://time.example.test');
            if (url.pathname === '/assets/article-draft.js') return route.fulfill({ contentType: 'text/javascript', body: script });
            const preview = url.pathname === '/services/10/articles/time-preview';
            assert.ok(preview || url.pathname === '/services/10/articles/1');
            if (preview && interrupted) { interrupted = false; return route.abort('failed'); }
            const html = render(preview ? 'preview' : 'editor', Object.fromEntries(url.searchParams));
            return route.fulfill({ contentType: 'text/html', body: html.replace('</head>', '<style>' + css + '</style></head>') });
        });
        const editor = await context.newPage();
        editor.setDefaultTimeout(5000);
        await editor.goto('https://time.example.test/services/10/articles/1');
        await editor.locator('#article-title').fill('My unsaved title');
        await editor.locator('#article-body').fill('My unsaved article body');
        const popup = editor.waitForEvent('popup');
        await editor.getByRole('link', { name: 'Check a publication time (new tab)', exact: true }).click();
        const preview = await popup;
        preview.setDefaultTimeout(5000);
        await preview.getByRole('heading', { name: 'Check a publication time', exact: true }).waitFor();
        assert.equal(await preview.locator('#publication-timezone').inputValue(), '');
        assert.equal(await preview.locator('form[method="post"]').count(), 0);
        const check = async (time, zone, expected) => {
            await preview.locator('#publication-local-time').fill(time);
            await preview.locator('#publication-timezone').selectOption(zone);
            await Promise.all([preview.waitForNavigation(), preview.getByRole('button', { name: 'Check time', exact: true }).press('Enter')]);
            await preview.locator('#time-result-heading').waitFor();
            assert.match(await preview.locator('[role="status"]').innerText(), expected);
            assert.equal(await preview.locator('#publication-local-time').inputValue(), time);
            assert.equal(await preview.locator('#publication-timezone').inputValue(), zone);
        };
        await check('2026-03-08T02:30', 'America/New_York', /does not exist/);
        await check('2026-11-01T01:30', 'America/New_York', /happens more than once/);
        assert.equal(await preview.locator('[role="status"] time').count(), 2);
        await check('2099-12-01T17:00', 'UTC', /2099-12-01T17:00:00Z/);
        await check('2099-12-01T17:00', 'Asia/Kathmandu', /2099-12-01T11:15:00Z/);
        await Promise.all([preview.waitForNavigation(), preview.getByRole('link', { name: 'Cancel time check', exact: true }).press('Enter')]);
        await preview.waitForFunction(() => !location.search.includes('check='));
        assert.equal(await preview.locator('[role="status"]').count(), 0);
        assert.equal(await preview.locator('#publication-local-time').inputValue(), '');
        await preview.goBack();
        await preview.locator('#time-result-heading').waitFor();
        assert.equal(await preview.locator('#publication-timezone').inputValue(), 'Asia/Kathmandu');

        // Invalid server values are retained and can be corrected, even if a client bypasses native constraints.
        await preview.goto('https://time.example.test/services/10/articles/time-preview?article=1&check=1&local_time=2099-12-01T17%3A00&timezone=EST');
        assert.match(await preview.locator('[role="alert"]').innerText(), /named timezone/);
        assert.equal(await preview.locator('#publication-timezone').inputValue(), 'EST');
        await check('2099-12-01T17:00', 'UTC', /one UTC interpretation/);
        interrupted = true;
        await preview.locator('#publication-local-time').fill('2099-12-02T12:00');
        const failedRequest = preview.waitForEvent('requestfailed', request => request.url().includes('2099-12-02'));
        await preview.getByRole('button', { name: 'Check time', exact: true }).press('Enter').catch(() => {});
        assert.match((await failedRequest).failure().errorText, /ERR_FAILED/);
        await preview.waitForURL('chrome-error://chromewebdata/', { waitUntil: 'domcontentloaded' });
        await preview.goBack();
        await preview.locator('#publication-local-time').waitFor();
        await check('2099-12-03T12:00', 'UTC', /one UTC interpretation/);
        for (const control of ['#publication-local-time', '#publication-timezone', 'form[method="get"] button[type="submit"]']) {
            await preview.keyboard.press('Tab');
            await preview.locator(control).focus();
            assert.ok((await preview.locator(control).boundingBox()).height >= 44);
            assert.equal(await preview.locator(control).evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        }
        assert.equal(await preview.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await preview.close();
        assert.equal(await editor.locator('#article-title').inputValue(), 'My unsaved title');
        assert.equal(await editor.locator('#article-body').inputValue(), 'My unsaved article body');
        if (javaScriptEnabled) assert.match(await editor.locator('#article-save-status').innerText(), /unsaved changes/);
        if (javaScriptEnabled) assert.equal(await editor.evaluate(() => {
            const event = new Event('beforeunload', { cancelable: true });
            window.dispatchEvent(event); return event.defaultPrevented;
        }), true);
        assert.equal(writes, 0);
    });
}
