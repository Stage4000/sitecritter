import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture = fileURLToPath(new URL('./service-activity-overview-fixture.php', import.meta.url));
const origin = 'https://activity.example.test';
const service = origin + '/services/10';
const activity = query => service + (query ? '?' + query : '') + '#service-activity';

function render(query, mode = '') {
    const result = spawnSync(process.env.PHP_BINARY || 'php', [fixture, query, mode], {encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.stderr, '');
    assert.doesNotMatch(result.stdout, /NEIGHBORING_SITE|FOREIGN_OWNER|HIDDEN_PATH/);
    return result.stdout;
}

async function open(t, width) {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    t.after(() => browser.close());
    const page = await browser.newPage({viewport: {width, height: 900}, javaScriptEnabled: width !== 320,
        colorScheme: width === 320 ? 'dark' : 'light'});
    page.setDefaultTimeout(6000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    t.after(() => assert.deepEqual(errors, []));
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        assert.equal(request.method(), 'GET');
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType: 'text/css', body: readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
        }
        assert.equal(url.origin, origin);
        if (url.pathname.startsWith('/assets/')) {
            return route.fulfill({body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
                contentType: url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.js') ? 'text/javascript' : 'image/webp'});
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({status:204});
        assert.equal(url.pathname, '/services/10');
        return route.fulfill({contentType: 'text/html', body: render(url.search.slice(1))});
    });
    return page;
}

async function fits(panel) {
    assert.ok(await panel.evaluate(root => document.documentElement.scrollWidth <= innerWidth &&
        [root, ...root.querySelectorAll('article, nav, form, h3, h4, p')].every(el => el.scrollWidth <= el.clientWidth + 1)));
    assert.ok(await panel.locator('a, button, input, select').evaluateAll(controls =>
        controls.every(el => !el.checkVisibility() || el.getBoundingClientRect().height >= 44)));
}

for (const width of [320, 1440]) {
    test(`Service activity opens, filters and returns to this website by keyboard at ${width}px`, async t => {
        const page = await open(t, width);
        await page.goto(service);
        const panel = page.getByRole('region', {name: 'Service activity', exact: true});
        const follow = async (control, query) => {
            await Promise.all([page.waitForURL(activity(query)), control.press('Enter')]);
            await page.locator('#service-activity:focus').waitFor();
            await fits(panel);
        };
        await follow(page.locator('#website').getByRole('link', {name:'View service activity (58)'}));
        assert.equal(await panel.getByRole('article').count(), 15);
        assert.equal(await panel.locator('h3').first().innerText(), 'Oct 7, 2026 · UTC');
        assert.equal(await panel.locator('article time').first().innerText(), '14:32:08 UTC');
        assert.match(await panel.innerText(), /1–15 of 58 updates/);
        await page.keyboard.press('Tab');
        const picker = panel.getByLabel('Type of update');
        const types = panel.getByRole('navigation', {name: 'Filter service activity'});
        const first = width === 320 ? picker : types.getByRole('link', {name:'All activity 58'});
        assert.ok(await first.evaluate(el => el === document.activeElement && getComputedStyle(el).outlineStyle === 'solid'));

        const filter = async (value, label) => {
            if (width === 320) {
                assert.match(await picker.locator('option[value="' + value + '"]').innerText(), label);
                await picker.selectOption(value);
                await follow(panel.getByRole('button', {name:'Filter activity'}), 'activity_category=' + value);
                assert.equal(await picker.inputValue(), value);
            } else {
                await follow(types.getByRole('link', {name:label}), 'activity_category=' + value);
                assert.match(await types.locator('[aria-current]').innerText(), label);
            }
        };
        await filter('pages', /Pages & media\s*\(?50/);
        assert.equal(await panel.getByRole('link', {name:'Review pages in Builder'}).getAttribute('href'), '/services/10/builder');
        assert.equal(await panel.getByRole('article').count(), 15);
        assert.doesNotMatch(await panel.innerText(), /Website published|Backup completed/);
        const jump = panel.getByRole('spinbutton', {name:/Activity Page/i});
        await jump.fill('5');
        await jump.press('Enter');
        assert.ok(await jump.evaluate(el => el.validity.rangeOverflow));
        assert.equal(page.url(), activity('activity_category=pages'));
        await jump.fill('3');
        await follow(jump, 'activity_category=pages&activity_page=3');
        assert.equal(await jump.inputValue(), '3');
        assert.match(await panel.innerText(), /31–45 of 50 updates/);
        assert.match(await panel.getByRole('article').first().innerText(), /Project 18/);
        await follow(panel.getByRole('link', {name:'Older updates'}), 'activity_category=pages&activity_page=4');
        assert.equal(await panel.getByRole('article').count(), 5);
        assert.equal(await panel.getByRole('link', {name:'Older updates'}).count(), 0);
        await follow(panel.getByRole('link', {name:'Newer updates'}), 'activity_category=pages&activity_page=3');
        await filter('web', /Website & publishing\s*\(?2/);
        assert.equal(await panel.getByRole('article').count(), 2);
        assert.equal(await panel.getByRole('heading', {name:'Website published'}).count(), 2);
        assert.equal(await jump.count(), 0);
        const review = panel.getByRole('link', {name:'Review launch checklist'});
        await review.press('Enter');
        await page.locator('#site-health:focus').waitFor();
        assert.equal(page.url(), service + '?activity_category=web#site-health');
        await page.goBack();
        await follow(width === 320 ? panel.getByRole('link', {name:'Show all activity'}) : first);
        assert.equal(await panel.getByRole('article').count(), 15);
        await page.emulateMedia({forcedColors: 'active'});
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await fits(panel);
    });
}

test('Activity limits related tools to the active site and recovers invalid and empty filters', async t => {
    const page = await open(t, 1280);
    const panel = page.locator('#service-activity');
    for (const mode of ['held', 'custom']) {
        await page.setContent(render('activity_category=pages', mode));
        assert.equal(await panel.locator('a[href*="/builder"]').count(), 0);
        assert.equal(await panel.getByRole('article').count(), 15);
    }
    assert.equal(render('activity_category=web&activity_page=1', 'foreign'), '');
    await page.goto(activity('activity_category=mail'));
    assert.match(await panel.innerText(), /No service updates match/);
    assert.equal(await panel.getByRole('link', {name:'All activity 58'}).getAttribute('href'), '/services/10#service-activity');
    await page.goto(activity('activity_category%5B%5D=web'));
    assert.match(await panel.getByRole('alert').innerText(), /Choose one/);
    assert.equal(await panel.getByRole('article').count(), 0);
    await panel.getByRole('link', {name:'Show all activity'}).press('Enter');
    await page.waitForURL(activity());
    assert.equal(await panel.getByRole('article').count(), 15);
});
