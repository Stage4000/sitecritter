import assert from 'node:assert/strict';
import {test} from 'node:test';
import {spawnSync} from 'node:child_process';
import {readFileSync, mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const origin = 'https://statistics.example.test';

for (const [width, colorScheme] of [[320, 'light'], [768, 'dark'], [1200, 'light']]) {
    test(`Statistics date presets reveal exact dates only for custom range at ${width}px (${colorScheme})`, async t => {
        const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
        t.after(() => browser.close());
        const context = await browser.newContext({viewport: {width, height: 900}, colorScheme});
        t.after(() => context.close());
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            assert.equal(route.request().method(), 'GET');
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType: 'text/css', body: bootstrap});
            }
            assert.equal(url.origin, origin);
            if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            if (url.pathname.startsWith('/assets/')) {
                assert.match(url.pathname, /^\/assets\/[a-zA-Z0-9_./-]+\.(css|js|webp|svg|png)$/);
                const file = new URL('../../public' + url.pathname, import.meta.url);
                const contentType = url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.js') ? 'text/javascript'
                    : url.pathname.endsWith('.svg') ? 'image/svg+xml' : url.pathname.endsWith('.png') ? 'image/png' : 'image/webp';
                return route.fulfill({body: readFileSync(file), contentType});
            }
            const result = spawnSync(process.env.PHP_BINARY || 'php',
                [fileURLToPath(new URL('./statistics-fixture.php', import.meta.url)), url.pathname + url.search, 'custom-hosting'], {encoding: 'utf8'});
            assert.equal(result.status, 0, result.stderr);
            const fixture = JSON.parse(result.stdout);
            assert.equal(fixture.writes, 0);
            assert.equal(fixture.observations, 0);
            return route.fulfill({status: fixture.status, headers: fixture.headers, contentType: 'text/html', body: fixture.html});
        });

        const page = await context.newPage();
        await page.goto(origin + '/services/10/statistics');
        const period = page.getByLabel('Period', {exact: true});
        const start = page.getByLabel('Start (custom only)');
        const end = page.getByLabel('End (custom only)');
        const customDates = page.locator('[data-statistics-custom-dates]');
        assert.equal(await customDates.isHidden(), true);
        assert.equal(await start.isDisabled(), true);
        assert.equal(await end.isDisabled(), true);

        await period.focus();
        await page.keyboard.press('End');
        assert.equal(await period.inputValue(), 'custom');
        assert.equal(await customDates.isVisible(), true);
        assert.equal(await start.isEnabled(), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await start.fill('2026-10-01');
        await end.fill('2026-10-03');
        await page.getByRole('button', {name: 'Apply dates'}).click();
        await page.waitForURL(url => new URL(url).searchParams.get('start') === '2026-10-01');
        assert.equal(new URL(page.url()).searchParams.get('end'), '2026-10-03');
        assert.equal(await customDates.isVisible(), true, 'Custom selection stays open after navigation.');

        await period.focus();
        await page.keyboard.press('Home');
        assert.equal(await period.inputValue(), '7');
        assert.equal(await customDates.isHidden(), true);
        assert.equal(await start.isDisabled(), true);
        await page.getByRole('button', {name: 'Apply dates'}).click();
        await page.waitForURL(url => new URL(url).searchParams.get('period') === '7');
        assert.equal(new URL(page.url()).searchParams.has('start'), false);
        assert.equal(new URL(page.url()).searchParams.has('end'), false);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

        const rejected = await page.goto(origin + '/services/10/statistics?period=custom&start=2026-10-03&end=2026-10-01&timezone=UTC');
        assert.equal(rejected.status(), 422);
        assert.equal(await period.inputValue(), 'custom', 'Keep the selected date mode so the range can be corrected.');
        assert.equal(await customDates.isVisible(), true);
        assert.equal(await start.inputValue(), '2026-10-03');
        assert.equal(await end.inputValue(), '2026-10-01');
        await end.fill('2026-10-05');
        const corrected = page.waitForResponse(response => new URL(response.url()).searchParams.get('end') === '2026-10-05');
        await page.getByRole('button', {name: 'Apply dates'}).click();
        assert.equal((await corrected).status(), 200);
        assert.equal(new URL(page.url()).searchParams.get('start'), '2026-10-03');

        const malformed = await page.goto(origin + '/services/10/statistics?period=custom&start=2026-02-30&end=2026-03-01&timezone=UTC');
        assert.equal(malformed.status(), 422);
        assert.equal(await period.inputValue(), 'custom');
        assert.equal(await start.inputValue(), '', 'Impossible dates are not rendered as form values.');
        assert.equal(await end.inputValue(), '2026-03-01');

        if (process.env.STATISTICS_FILTER_SCREENSHOT_DIR) {
            mkdirSync(process.env.STATISTICS_FILTER_SCREENSHOT_DIR, {recursive: true});
            await page.screenshot({path: resolve(process.env.STATISTICS_FILTER_SCREENSHOT_DIR, `statistics-filters-${width}-${colorScheme}.png`), fullPage: true});
        }
    });
}
