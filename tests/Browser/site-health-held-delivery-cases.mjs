import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture = fileURLToPath(new URL('./site-health-held-delivery-fixture.php', import.meta.url));

for (const width of [390, 1280]) {
    test(`Site Health stops sharing during a recorded hold at ${width}px`, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 800 }, javaScriptEnabled: false });
        let requests = 0;
        let fixtureMode = 'held';
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, 'https://health.example.test');
            if (url.pathname.startsWith('/assets/')) return route.fulfill({status: 404});
            assert.equal(url.pathname, '/services/73');
            assert.equal(route.request().method(), 'GET');
            requests++;
            const result = spawnSync(process.env.PHP_BINARY || 'php', [fixture, fixtureMode], { encoding: 'utf8' });
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            await route.fulfill({ contentType: 'text/html', body: result.stdout });
        });
        await page.goto('https://health.example.test/services/73');
        const health = page.locator('#site-health');
        assert.equal(await health.getByText('Check your site before sharing it').count(), 0);
        assert.equal(await health.locator('a[href^="https://custom.example.test"]').count(), 0);
        assert.match(await health.innerText(), /Wait for this website’s hold to clear/);
        assert.doesNotMatch(await health.innerText(), /INTERNAL_DO_NOT_DISCLOSE/);
        const detail = health.getByRole('region', { name: 'Review first: Website delivery' });
        assert.match(await detail.innerText(), /On hold.*not a live test/);
        assert.match(await health.innerText(), /HTTPS/);
        const link = detail.getByRole('link', { name: 'Review website status', exact: true });
        await link.focus();
        assert.equal(await link.evaluate(el => el === document.activeElement), true);
        await Promise.all([page.waitForURL('**/73#website'), page.keyboard.press('Enter')]);
        assert.equal(await page.locator('#website').evaluate(el => el === document.activeElement),true);
        assert.equal(requests, 1);
        fixtureMode = 'clear';
        await page.goto('https://health.example.test/services/73');
        const manual = health.getByText('Check your site before sharing it', {exact:true});
        await manual.press('Enter');
        assert.equal(await health.getByRole('link',{name:'open in a new tab'}).getAttribute('href'),'https://custom.example.test/');
        assert.equal(requests, 2);
    });
}
