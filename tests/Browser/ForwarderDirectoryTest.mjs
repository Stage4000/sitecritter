import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

test('phone keyboard can jump to a saved forwarder without JavaScript', async () => {
    const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
    const fixture = fileURLToPath(new URL('./forwarder-directory-fixture.php', import.meta.url));
    const html = execFileSync(process.env.PHP_BINARY || 'php', [fixture], { encoding: 'utf8' });
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' });
    try {
        const page = await browser.newPage({ viewport: { width: 320, height: 640 }, javaScriptEnabled: false });
        const url = 'https://platform.example.test/forwarders';
        await page.route(url, route => route.fulfill({ contentType: 'text/html', body: html.replace('<main', '<style>' + css + '</style><main') }));
        await page.goto(url);
        await page.keyboard.press('Tab');
        assert.equal(await page.locator(':focus').innerText(), 'Jump to a forwarder');
        await page.keyboard.press('Enter');
        await page.keyboard.press('Tab');
        await page.keyboard.press('Tab');
        await page.keyboard.press('Enter');
        await page.waitForURL(url + '#forwarder-address-8');
        assert.equal(await page.locator(':focus').getAttribute('id'), 'forwarder-address-8');
        assert.match(await page.locator(':focus').innerText(), /Forwards to staff@example.test/);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    } finally {
        await browser.close();
    }
});
