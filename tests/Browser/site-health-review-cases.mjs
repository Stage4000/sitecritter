import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {resolve} from 'node:path';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin = 'https://health.example.test';
const button = (scope, name) => scope.getByRole('button', {name, exact: true});
const focused = item => item.evaluate(el => document.activeElement === el);
const key = (scope, name) => button(scope, name).press('Enter');

async function launch(t) {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    t.after(() => browser.close());
    return browser;
}

async function open(browser, mode, width, height, colorScheme = 'light', init) {
    const connection = typeof mode === 'number';
    const path = '/services/' + (connection ? mode : 10);
    const source = connection ? 'site-health-connection-evidence-fixture.php' : 'site-health-selection-fixture.php';
    const fixture = fileURLToPath(new URL(source, import.meta.url));
    const markup = execFileSync(process.env.PHP_BINARY || 'php', [fixture, String(mode)], {encoding: 'utf8'});
    assert.doesNotMatch(markup, /Warning:|Notice:|Fatal error:/);
    const body = connection ? '<!doctype html><html lang="en" data-site-panel><meta charset="utf-8">'
        + '<link rel="stylesheet" href="/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css">'
        + '<link rel="stylesheet" href="/assets/panel-product.css"><body class="site-product-panel">'
        + '<main id="sitecritter-app-main">' + markup + '</main></body></html>' : markup;
    const page = await browser.newPage({viewport: {width, height}, colorScheme, hasTouch: width < 500, reducedMotion: 'reduce'});
    page.setDefaultTimeout(7000);
    const unexpected = [];
    let loaded = false;
    page.on('pageerror', error => unexpected.push(error.message));
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (request.method() === 'GET') {
            if (url.origin === origin && url.pathname === path && !url.search && !loaded) {
                loaded = true;
                return route.fulfill({contentType: 'text/html', body});
            }
            if (url.pathname.endsWith('/bootstrap.min.css')) {
                return route.fulfill({contentType: 'text/css', body: readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
            }
            if (url.origin === origin && (/^\/assets\/(app|panel-product)\.css$/.test(url.pathname)
                || /^\/assets\/scenes\/sitecritter-workshop-red-v2-(512|1024|1536)\.webp$/.test(url.pathname))) {
                return route.fulfill({path: fileURLToPath(new URL('../../public' + url.pathname, import.meta.url))});
            }
        }
        unexpected.push(request.method() + ' ' + request.url());
        return route.abort();
    });
    if (init) await page.addInitScript(init);
    await page.goto(origin + path + '#site-health');
    const panel = page.locator('#site-health');
    await panel.waitFor();
    const dialog = panel.locator('dialog.health-review');
    const start = button(panel, 'Walk through checks');
    const finish = async () => {
        await page.close();
        assert.deepEqual(unexpected, [], 'reviewing saved records must not run any checks or writes');
    };
    return {page, panel, start, dialog, finish};
}

async function fits(page, label) {
    const overflow = await page.locator('#site-health').evaluate(root => {
        const elements = [document.documentElement, root, ...root.querySelectorAll(
            '.health-overview, .review-steps, dialog, .review-record, .review-summary, .health-record, .health-drafts li, button, .review-controls'
        )];
        return elements.filter(el => el.clientWidth && (el.scrollWidth > el.clientWidth + 1
            || (el.matches('button') && el.scrollHeight > el.clientHeight + 1)))
            .map(el => [el.className || el.tagName, el.clientWidth, el.scrollWidth, el.innerText.slice(0, 45)]);
    });
    assert.deepEqual(overflow, [], label);
}

test('Launch review follows the real records by keyboard and touch and returns each shortcut intact', async t => {
    const browser = await launch(t);
    for (const [width, height, theme] of [[320, 640, 'dark'], [390, 844, 'light'], [768, 960, 'dark'],
        [1200, 760, 'light'], [1440, 950, 'dark']]) {
        const {page, panel, dialog, start, finish} = await open(browser, 'changed', width, height, theme);
        const links = () => panel.locator('a').evaluateAll(nodes => nodes.map(a => a.getAttribute('href')));
        const original = await links();
        const expected = await panel.locator('.health-record').allTextContents();
        const enter = item => width < 500 ? item.tap() : item.press('Enter');
        await fits(page, 'overview at ' + width);
        await enter(start);
        assert.ok(await dialog.evaluate(el => el.matches(':modal')));
        assert.equal(await dialog.locator('#launch-review-site').innerText(), 'Synthetic Site');
        const step = dialog.locator('[aria-current=step]');
        for (const [i, name] of ['Domain', 'HTTPS', 'Pages', 'Backup', 'Summary'].entries()) {
            assert.equal((await step.textContent()).trim(), name);
            assert.ok(await focused(dialog.locator('h2')));
            assert.match(await dialog.locator('#launch-review-note').innerText(), /saved records only/i);
            assert.ok(await dialog.locator('button:visible').evaluateAll(buttons =>
                buttons.every(el => el.getBoundingClientRect().height >= 44)));
            if (i < 4) {
                assert.equal(await dialog.locator('#launch-review-position').textContent(), 'Check ' + (i + 1) + ' of 4');
                const item = dialog.locator('.health-record:visible');
                assert.ok((await item.textContent()).startsWith(expected[i]));
                assert.equal(await item.locator('.health-return:visible').count(), 0);
            }
            if (name === 'Pages') {
                await enter(dialog.locator('.health-drafts summary'));
                const drafts = dialog.locator('.health-drafts');
                assert.match(await drafts.innerText(), /Different draft/);
                assert.match(await drafts.innerText(), /<img src=x onerror=alert\(1\)>/);
                assert.equal(await drafts.locator('img,script').count(), 0);
                assert.equal(await drafts.locator('a').last().getAttribute('href'), '/services/10/builder/pages/2#design');
            }
            await fits(page, name + ' at ' + width);
            if (i < 4) await enter(dialog.getByRole('button', {name: /^Next: /}));
        }
        assert.equal(await dialog.locator('.health-record:visible').count(), 0);
        assert.equal(await dialog.getByRole('link', {name: 'Open connection checks'}).getAttribute('href'), '/services/10/connection');
        await key(dialog, 'Back');
        assert.equal(await step.innerText(), 'Backup');
        await key(dialog, 'Summary');
        await key(dialog, 'All checks');
        assert.ok(await start.isVisible());
        if (width >= 500) assert.ok(await focused(start));
        assert.deepEqual(await links(), original);
        assert.equal(await panel.locator('.health-launch-pair .health-drafts').evaluate(el => el.open), true);
        assert.equal(await panel.locator('.health-record:visible').count(), 4);
        await key(panel, 'View summary');
        assert.equal(await step.innerText(), 'Summary');
        await page.keyboard.press('Escape');
        assert.ok(await focused(button(panel, 'View summary')));
        assert.deepEqual(await links(), original);
        await finish();
    }
});

test('A review action opens the same site section and keeps native fragment navigation working', async t => {
    const {page, dialog, panel, start, finish} = await open(await launch(t), 'current', 390, 844);
    await start.press('Space');
    await page.keyboard.press('Tab');
    const domain = dialog.getByRole('link', {name: 'Review domain setup'});
    assert.ok(await focused(domain));
    await page.keyboard.press('Enter');
    await page.waitForURL(origin + '/services/10#connected-domain-1');
    assert.ok(await dialog.isHidden());
    assert.ok(await focused(page.locator('#connected-domain-1')));
    await panel.getByRole('link', {name: /^HTTPS:/}).press('Enter');
    await page.waitForURL(origin + '/services/10#site-health-check-1');
    assert.ok(await focused(page.locator('#site-health-check-1')));
    await start.press('Enter');
    await key(dialog, 'Overview');
    assert.ok(await focused(start));
    await panel.locator('.health-return').nth(1).press('Enter');
    await page.waitForURL(origin + '/services/10#site-health-check-index');
    await start.press('Enter');
    await key(dialog, 'Pages');
    await page.goBack();
    await page.waitForURL(origin + '/services/10#site-health-check-1');
    await dialog.waitFor({state: 'hidden'});
    const target = page.locator('#site-health-check-1');
    await page.locator('#site-health-check-1:focus').waitFor();
    assert.ok(await focused(target), 'Back should focus the restored check');
    const rect = await target.boundingBox();
    assert.ok(rect.y >= 0 && rect.y + rect.height <= page.viewportSize().height, 'restored check is in view');
    await finish();
});

test('Launch summary copies only the server handoff and selects it if permission is unavailable', async t => {
    const {page, dialog, panel, finish} = await open(await launch(t), 'changed', 390, 844);
    const text = panel.getByLabel('Launch summary', {exact: true});
    const expected = await text.inputValue();
    assert.match(expected, /Builder selection: Recorded/);
    assert.doesNotMatch(expected, /Synthetic Site|LongTitle|Contact|onerror|customer-1|https?:\/\/|\/services|reviewed_revision|[a-f0-9]{24}/);
    const copies = [];
    await page.exposeFunction('saveCopy', value => copies.push(value));
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
        configurable: true, value: {writeText: text => window.saveCopy(text)},
    }));
    await key(panel, 'View summary');
    assert.deepEqual(copies, []);
    await key(dialog, 'Copy summary');
    await dialog.getByText('Launch summary copied.').waitFor();
    assert.deepEqual(copies, [expected]);
    await key(dialog, 'Close launch review');
    await panel.locator('.site-health-share-summary summary').press('Enter');
    assert.equal(await panel.locator('.health-copy [role=status]').textContent(), '');
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
        configurable: true, value: {writeText: () => Promise.reject(new DOMException('Denied', 'NotAllowedError'))},
    }));
    await key(panel, 'Copy summary');
    assert.match(await panel.locator('.health-copy [role=status]').innerText(), /Copy command/);
    assert.ok(await focused(text));
    assert.equal(await text.evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), expected);
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {value: undefined}));
    await key(panel, 'View summary');
    await key(dialog, 'Copy summary');
    assert.ok(await focused(text));
    assert.equal(await text.evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), expected);
    assert.deepEqual(copies, [expected]);
    await finish();
});

test('Clipboard permission can resolve after the owner leaves the summary without stealing focus', async t => {
    const {page, panel, dialog, finish} = await open(await launch(t), 'current', 320, 640);
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
        value: {writeText: () => new Promise((resolve, reject) => { window.deny = () => reject(new Error()); })},
    }));
    await key(panel, 'View summary');
    await key(dialog, 'Copy summary');
    await page.keyboard.press('Escape');
    await page.evaluate(() => window.deny());
    assert.ok(await focused(button(panel, 'View summary')));
    assert.equal(await panel.locator('[aria-busy=true]').count(), 0);
    assert.equal(await panel.locator('.health-copy [role=status]').textContent(), '');
    await finish();
});

test('Missing modal support leaves the direct checklist, draft comparison and copy controls available', async t => {
    const {panel, start, finish} = await open(await launch(t), 'changed', 320, 640, 'light', () => {
        HTMLDialogElement.prototype.showModal = undefined;
    });
    assert.equal(await start.count(), 0);
    assert.equal(await panel.locator('.health-record:visible').count(), 4);
    await panel.locator('.health-drafts summary').press('Enter');
    assert.ok(await panel.locator('#site-health-drafts').isVisible());
    await panel.locator('.site-health-share-summary summary').press('Enter');
    assert.ok(await button(panel, 'Copy summary').isVisible());
    await finish();
});

test('Holds, restricted sessions, expired evidence and custom-site backups keep their original safeguards', async t => {
    const browser = await launch(t);
    for (const mode of ['held', 'support', 'preview', 'pending', 31, 44, 48, 52]) {
        const {panel, dialog, start, finish} = await open(browser, mode, 390, 844, 'dark');
        const original = await panel.locator('.site-health-priority a').evaluateAll(nodes => nodes.map(a => a.getAttribute('href')));
        await start.press('Enter');
        assert.equal(await dialog.locator('.health-drafts, a[href*="/builder/releases"]').count(), 0);
        await key(dialog, 'Next: HTTPS');
        if (mode === 'held') {
            assert.match(await dialog.innerText(), /Delivery is on hold/);
            assert.doesNotMatch(await dialog.innerText(), /Private fixture reason/);
            await key(dialog, 'Hosting');
            assert.equal(await dialog.locator('.health-record:visible .badge').innerText(), 'On hold');
        }
        await key(dialog, 'Summary');
        const share = await dialog.getByLabel('Launch summary', {exact: true}).inputValue();
        assert.doesNotMatch(share, /https?:\/\/|example\.test|\/services|review_check|#[0-9]+|Private fixture|synthetic private/);
        assert.deepEqual(await dialog.locator('.site-health-priority a').evaluateAll(nodes => nodes.map(a => a.getAttribute('href'))), original);
        if (mode === 'support' || mode === 'preview') assert.equal(await dialog.locator('a[href*="/connection"]').count(), 0);
        if (mode === 31) assert.match(share, /already more than 15 minutes old/);
        if (mode === 44) assert.match(share, /Saved verification file: The file used for the saved check has expired/);
        if (mode === 48) {
            assert.match(await dialog.innerText(), /Make a separate backup before sharing/);
            await dialog.getByRole('link', {name: 'See manual checks'}).press('Enter');
            await panel.locator('#site-health-manual-steps:focus').waitFor();
        } else {
            if (mode === 52) {
                assert.match(share, /Backup record and coverage \(Failed\)/);
                assert.ok(original.includes('/services/52?backup_reference=952#backup-record-952'));
            }
            await key(dialog, 'Close launch review');
        }
        await finish();
    }
});

test('The launch guide fits short screens, doubled text and forced colors', async t => {
    const {page, start, dialog, finish} = await open(await launch(t), 'changed', 320, 568);
    await start.press('Enter');
    for (const [width, height, scale] of [[568, 320, 1], [320, 568, 2], [768, 600, 2], [1200, 820, 2]]) {
        await page.setViewportSize({width, height});
        await page.emulateMedia({forcedColors: scale === 2 ? 'active' : 'none'});
        await page.evaluate(value => document.documentElement.style.fontSize = value * 100 + '%', scale);
        for (const name of ['Domain', 'HTTPS', 'Pages', 'Backup', 'Summary']) {
            await key(dialog, name);
            if (name === 'Domain' || name === 'Pages') {
                const details = dialog.locator('.health-record:visible details');
                if (!await details.evaluate(el => el.open)) await details.locator('summary').press('Enter');
            }
            await fits(page, name + ' at ' + width + ' and ' + scale + 'x');
            if (name === 'Summary' && width === 1200) {
                await page.keyboard.press('Tab');
                await page.keyboard.press('Tab');
                const text = dialog.getByLabel('Launch summary', {exact: true});
                assert.ok(await focused(text));
                const field = await text.boundingBox();
                const controls = await dialog.locator('.review-controls').boundingBox();
                assert.ok(field.y >= 0 && field.y + field.height <= controls.y,
                    'The navigation must not cover the focused summary at 200% text');
            }
        }
    }
    await finish();
});
