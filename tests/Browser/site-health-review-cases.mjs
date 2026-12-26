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
    const nativeHeld = mode === 'native-held';
    const path = '/services/' + (connection ? mode : nativeHeld ? 73 : 10);
    const source = connection ? 'site-health-connection-evidence-fixture.php'
        : nativeHeld ? 'site-health-held-delivery-fixture.php' : 'site-health-selection-fixture.php';
    const fixture = fileURLToPath(new URL(source, import.meta.url));
    const markup = execFileSync(process.env.PHP_BINARY || 'php', [fixture, nativeHeld ? 'held' : String(mode)], {encoding: 'utf8'});
    assert.doesNotMatch(markup, /Warning:|Notice:|Fatal error:/);
    const body = connection ? '<!doctype html><html lang="en" data-site-panel><meta charset="utf-8">'
        + '<link rel="stylesheet" href="/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css">'
        + '<link rel="stylesheet" href="/assets/panel-product.css"><body class="site-product-panel">'
        + '<main id="sitecritter-app-main">' + markup + '</main></body></html>'
        : nativeHeld ? markup.replace('</head>', '<link rel="stylesheet" href="/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css"></head>').replace('<body>', '<body class="site-product-panel" data-site-panel>') : markup;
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

const savedPhone = {serviceId: 48, domainId: 2, websiteId: null, address: 'https://custom.example.test/'};

async function phoneCheck(browser, width, height, theme, allowCode = true, record = savedPhone) {
    const view = await open(browser, record.serviceId, width, height, theme);
    const {page, panel} = view;
    const requests = [];
    const phone = panel.getByRole('dialog', {name: 'Test on your phone'});
    const trigger = button(panel, 'Test on phone');
    const path = origin + '/services/' + record.serviceId + '/connection?phone=1';
    await page.route(origin + '/assets/site-health-qr.js?v=1', route => {
        requests.push('code');
        if (!allowCode) return route.abort();
        return route.fulfill({contentType: 'text/javascript', body: readFileSync(new URL('../../public/assets/site-health-qr.js', import.meta.url))});
    });
    await page.route(path, route => {
        const request = route.request();
        requests.push([request.method(), request.headers().accept, request.headers().referer]);
        return route.fulfill({json: record});
    });
    return {...view, phone, trigger, path, requests};
}

test('Phone check renders the saved public address locally, supports touch and keyboard and clears on close', async t => {
    const browser = await launch(t);
    for (const [width, height, theme] of [[320, 568, 'light'], [390, 844, 'dark'], [768, 960, 'light'],
        [1200, 720, 'dark'], [1440, 900, 'light']]) {
        const {page, panel, trigger, phone, requests, finish} = await phoneCheck(browser, width, height, theme);
        await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
            value: {writeText: async text => { window.copied = text; }},
        }));
        await fits(page, 'before phone check at ' + width);
        assert.deepEqual(requests, []);
        if (width < 500) await trigger.tap();
        else await trigger.press('Enter');
        const canvas = phone.locator('canvas');
        await phone.locator('.phone-scan:not([hidden])').waitFor({state: 'attached'});
        assert.ok(await focused(button(phone, 'Close phone check')));
        if (width < 500) {
            assert.ok(await canvas.isHidden());
            await button(phone, 'Show QR code').tap();
            await button(phone, 'Close phone check').focus();
        }
        await canvas.waitFor();
        assert.ok(await phone.evaluate(el => el.matches(':modal')));
        assert.deepEqual(requests, [['GET', 'application/json', undefined], 'code']);
        await fits(page, 'phone check at ' + width);
        const link = phone.getByRole('link', {name: savedPhone.address});
        assert.equal(await link.getAttribute('href'), savedPhone.address);
        assert.equal(await link.getAttribute('rel'), 'noopener noreferrer');
        assert.equal(await link.getAttribute('target'), '_blank');
        // Reference bitmap decoded independently with jsQR 1.4.0 to the exact saved address.
        const pixels = await canvas.evaluate(async el => {
            const rgba = el.getContext('2d').getImageData(0, 0, el.width, el.height).data;
            const bytes = new Uint8Array(await crypto.subtle.digest('SHA-256', rgba));
            return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
        });
        assert.equal(pixels, 'd298c93eadd2af838429813984e1db8321b6f462e37921e45b41905e441b840b');
        await page.keyboard.press('Tab');
        assert.ok(await focused(link));
        await page.keyboard.press('Tab');
        assert.ok(await focused(button(phone, 'Copy address')));
        await page.keyboard.press('Enter');
        await phone.getByText('Address copied.').waitFor();
        assert.equal(await page.evaluate(() => window.copied), savedPhone.address);
        await page.keyboard.press('Tab');
        if (width < 500) {
            assert.ok(await focused(button(phone, 'Hide QR code')));
            await page.keyboard.press('Enter');
            assert.ok(await canvas.isHidden());
            await page.keyboard.press('Tab');
        }
        const tasks = phone.getByRole('checkbox');
        assert.ok(await focused(tasks.first()));
        await page.keyboard.press('Space');
        assert.equal(await phone.locator('legend span').innerText(), '1 of 3');
        if (width < 500) await tasks.last().tap();
        else await tasks.last().press('Space');
        assert.equal(await phone.locator('legend span').innerText(), '2 of 3');
        await page.keyboard.press('Escape');
        await phone.waitFor({state: 'hidden'});
        assert.ok(await focused(trigger));
        await trigger.press('Enter');
        await phone.locator('.phone-scan:not([hidden])').waitFor({state: 'attached'});
        assert.equal(await canvas.isVisible(), width >= 500);
        assert.equal(await phone.locator('legend span').innerText(), '0 of 3');
        assert.ok(!(await tasks.first().isChecked()));
        assert.doesNotMatch(await phone.innerText(), /copied/);
        await key(phone, 'Close phone check');
        assert.ok(await focused(trigger));
        assert.equal(requests.length, 3, 'each visit reads fresh records');
        assert.doesNotMatch(await panel.locator('#site-launch-share-text').inputValue(), /https:|custom\.example/);
        await finish();
    }
});

for (const theme of ['light','dark']) test('Phone check keeps visible keyboard focus when the QR toggle changes width in ' + theme, async t => {
    const {page,phone,trigger,requests,finish}=await phoneCheck(await launch(t),390,840,theme);
    await trigger.press('Enter');
    const toggle=phone.locator('.phone-toggle');
    const copy=button(phone,'Copy address');
    const task=phone.getByRole('checkbox').first();
    const canvas=phone.locator('canvas');
    const link=phone.getByRole('link',{name:savedPhone.address});
    await toggle.waitFor();
    await task.press('Space');
    assert.equal(await task.isChecked(),true);
    const compact=()=>page.setViewportSize({width:390,height:840});
    const wide=()=>page.setViewportSize({width:1280,height:840});
    const pixels=()=>canvas.evaluate(async el=>{
        const data=el.getContext('2d').getImageData(0,0,el.width,el.height).data;
        return Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',data)),b=>b.toString(16).padStart(2,'0')).join('');
    });
    const initial=await pixels();
    for (const expanded of [true,false]) {
        await toggle.press('Enter');
        assert.ok(await focused(toggle));
        assert.equal(await toggle.getAttribute('aria-expanded'),String(expanded));
        assert.equal(await canvas.isVisible(),expanded);
        await wide();
        await toggle.waitFor({state:'hidden'});
        await copy.and(page.locator(':focus')).waitFor();
        assert.ok(await focused(copy));
        assert.ok(await canvas.isVisible());
        await fits(page,'wide phone check focus');
        await compact();
        await toggle.waitFor();
        assert.ok(await focused(copy));
        assert.equal(await toggle.getAttribute('aria-expanded'),String(expanded));
        assert.equal(await canvas.isVisible(),expanded);
        await fits(page,'compact phone check focus');
    }
    await toggle.focus();
    await task.focus();
    await wide();
    await toggle.waitFor({state:'hidden'});
    assert.ok(await focused(task));
    await compact();
    await toggle.waitFor();
    assert.ok(await focused(task));
    assert.equal(await task.isChecked(),true);
    assert.equal(await phone.locator('legend span').innerText(),'1 of 3');
    assert.equal(await link.getAttribute('href'),savedPhone.address);
    assert.equal(await pixels(),initial);
    assert.deepEqual(requests,[['GET','application/json',undefined],'code']);
    await page.keyboard.press('Escape');
    await phone.waitFor({state:'hidden'});
    assert.ok(await focused(trigger));
    await finish();
});

test('Phone check withholds stale destinations and only retries on request', async t => {
    const browser = await launch(t);
    const {page, trigger, phone, path, requests, finish} = await phoneCheck(browser, 390, 760, 'dark');
    await trigger.press('Enter');
    await button(phone, 'Show QR code').waitFor();
    await page.keyboard.press('Escape');
    const failures = [
        {status: 403, json: savedPhone}, {status: 409, json: {}},
        {json: {...savedPhone, address: 'https://another.example.test/'}},
        {json: {...savedPhone, serviceId: 49}}, {json: {...savedPhone, domainId: 3}},
        {json: {...savedPhone, websiteId: 4}},
    ];
    for (const failure of failures) {
        await page.route(path, route => route.fulfill(failure), {times: 1});
        await trigger.press('Enter');
        await button(phone, 'Reload checklist').waitFor();
        assert.match(await phone.innerText(), /may have changed/);
        assert.equal(await phone.getByRole('link').getAttribute('href'), '/services/48/connection');
        assert.equal(await phone.locator('canvas:visible, .phone-address[href], input:visible').count(), 0);
        assert.equal(await phone.locator('canvas').evaluate(c => c.width), 0);
        assert.equal(await button(phone, 'Copy address').count(), 0);
        assert.equal(requests.length, 2);
        await page.keyboard.press('Escape');
    }
    for (const failure of [{status: 503, json: {}}, {contentType: 'text/html', body: '<p>Sign in</p>'},
        {contentType: 'application/json', body: 'broken'}, null]) {
        await page.route(path, route => failure ? route.fulfill(failure) : route.abort(), {times: 1});
        if (await phone.isVisible()) await key(phone, 'Try again');
        else await trigger.press('Enter');
        await button(phone, 'Try again').waitFor();
        assert.equal(await phone.locator('.phone-address[href]').count(), 0);
    }
    await key(phone, 'Try again');
    await button(phone, 'Show QR code').waitFor();
    assert.equal(requests.length, 3);
    await finish();
});

test('Phone check leaves a selectable address if the encoder or clipboard is unavailable', async t => {
    const browser = await launch(t);
    const {page, trigger, phone, finish} = await phoneCheck(browser, 320, 568, 'dark', false);
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {value: undefined}));
    await trigger.press('Enter');
    await phone.getByText(/QR code unavailable/).waitFor();
    await key(phone, 'Copy address');
    await phone.getByText(/Copy command/).waitFor();
    assert.equal(await page.evaluate(() => window.getSelection().toString()), savedPhone.address);
    await fits(page, 'manual copy fallback');
    await finish();
});

test('Phone check stays absent when the checklist withholds a visit or the customer is ineligible', async t => {
    const browser = await launch(t);
    for (const mode of [30, 40, 45, 52, 'held', 'changed']) {
        const {panel, finish} = await open(browser, mode, 768, 960);
        assert.equal(await button(panel, 'Test on phone').count(), 0);
        assert.equal(await panel.locator('#launch-phone').count(), 0);
        await finish();
    }
});

test('Phone check preserves whole QR modules at the longest supported address on a narrow screen', async t => {
    const browser = await launch(t);
    const address = 'https://' + ('z'.repeat(63) + '.').repeat(3) + 'a'.repeat(56) + '.test/';
    const record = {...savedPhone, serviceId: 53, address};
    const {page, phone, trigger, finish} = await phoneCheck(browser, 320, 740, 'dark', true, record);
    await page.emulateMedia({forcedColors: 'active'});
    await page.addStyleTag({content: 'html {font-size: 150% !important}'});
    await trigger.press('Enter');
    await key(phone, 'Show QR code');
    const canvas = phone.locator('canvas');
    await canvas.waitFor();
    assert.equal(await phone.locator('.phone-address').innerText(), address);
    assert.deepEqual(await canvas.evaluate(el => [
        el.width, el.clientWidth, el.clientHeight, getComputedStyle(el).forcedColorAdjust,
    ]), [219, 219, 219, 'none']);
    const overflow = await phone.evaluate(dialog => [...dialog.querySelectorAll('div,a,button,label'), dialog]
        .filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1).map(el => el.className));
    assert.deepEqual(overflow, []);
    await finish();
});

test('Phone check ignores a delayed lookup and an old clipboard prompt after dismissal', async t => {
    const browser = await launch(t);
    const {page, phone, trigger, path, requests, finish} = await phoneCheck(browser, 768, 840, 'light');
    let release;
    const paused = new Promise(resolve => { release = resolve; });
    await page.route(path, async route => {
        await paused;
        await route.fulfill({status: 409, json: {}}).catch(() => {});
    }, {times: 1});
    await Promise.all([page.waitForRequest(path), trigger.press('Enter')]);
    await page.keyboard.press('Escape');
    await trigger.press('Enter');
    await phone.locator('canvas').waitFor();
    release();
    await page.evaluate(() => Object.defineProperty(navigator, 'clipboard', {
        value: {writeText: () => new Promise(resolve => { window.finishCopy = resolve; })},
    }));
    await key(phone, 'Copy address');
    await page.waitForFunction(() => typeof window.finishCopy === 'function');
    await page.keyboard.press('Escape');
    await trigger.press('Enter');
    await phone.locator('canvas').waitFor();
    await page.evaluate(() => window.finishCopy());
    assert.ok(await focused(button(phone, 'Close phone check')));
    assert.equal(await phone.locator('.phone-details [role=status]').innerText(), '');
    assert.equal(await phone.locator('.phone-address').innerText(), savedPhone.address);
    assert.equal(requests.length, 3);
    await finish();
});

for(const width of [320,1280])test('A denied pending phone address copy never steals focus from a checklist step at '+width+'px', async t=>{
    const browser=await launch(t);
    const {page,phone,trigger,requests,finish}=await phoneCheck(browser,width,840,'dark');
    await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{value:{
        writeText(text){
            (window.phoneCopies??=[]).push(text);
            return new Promise((resolve,reject)=>{window.rejectPhoneCopy=()=>reject(new Error('denied'));});
        },
    }}));
    await trigger.press('Enter');
    await phone.locator('.phone-scan:not([hidden])').waitFor({state:'attached'});
    const copy=button(phone,'Copy address');
    await copy.press('Enter');
    await page.waitForFunction(()=>window.phoneCopies?.length===1);
    assert.ok(await focused(copy));
    await page.keyboard.press('Space');
    assert.deepEqual(await page.evaluate(()=>window.phoneCopies),[savedPhone.address]);
    await page.keyboard.press('Tab');
    if(width<500)await page.keyboard.press('Tab');
    const task=phone.getByRole('checkbox').first();
    assert.ok(await focused(task));
    await page.keyboard.press('Space');
    assert.equal(await task.isChecked(),true);
    await page.evaluate(()=>window.rejectPhoneCopy());
    await phone.getByText(/Copy command/).waitFor();
    assert.ok(await focused(task));
    assert.match(await phone.locator('.phone-details [role=status]').innerText(),/Select the address.*Copy command/);
    assert.equal(await task.isChecked(),true);
    assert.equal(await phone.locator('legend span').innerText(),'1 of 3');
    assert.equal(await page.evaluate(()=>window.getSelection().toString()),'');
    await copy.press('Enter');
    await page.waitForFunction(()=>window.phoneCopies?.length===2);
    await page.evaluate(()=>window.rejectPhoneCopy());
    const link=phone.getByRole('link',{name:savedPhone.address});
    await link.waitFor();
    assert.ok(await focused(link));
    assert.equal(await page.evaluate(()=>window.getSelection().toString()),savedPhone.address);
    assert.deepEqual(await page.evaluate(()=>window.phoneCopies),[savedPhone.address,savedPhone.address]);
    assert.deepEqual(requests,[['GET','application/json',undefined],'code']);
    await finish();
});

async function measureLaunchGuide(dialog, {stage,width,scale,theme,forcedColors}) {
   const data=await dialog.evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const p=node.parentElement;if(!p?.getClientRects().length||p.closest('[hidden],script,style,option,.visually-hidden,.review-steps'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      if(p.matches('bdi') && m[0]==='LongTitle'.repeat(12))continue;
      const token=node.textContent.slice(0,m.index).match(/\S*$/)[0]+node.textContent.slice(m.index).match(/^\S*/)[0];if(token.includes('/')||token.includes('@'))continue;
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      const edge=(p.closest('h1,h2,h3,button,a,.health-record,.review-lead,.review-top')||root).getBoundingClientRect();
      if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||r.left<0||r.right>innerWidth))words.push([m[0],p.tagName,p.className,Math.round(p.getBoundingClientRect().width),parseFloat(getComputedStyle(p).fontSize),Math.round(edge.width)]);
     }
    }
    for(const el of root.querySelectorAll('button,a,summary,textarea')){
     const r=el.getBoundingClientRect(),edge=root.getBoundingClientRect();
     if(r.width&&(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1))outside.push([el.id||el.className,Math.round(r.width),Math.round(edge.width)]);
    }
    return {words,outside,overflow:root.scrollWidth-root.clientWidth};
   });
   assert.deepEqual(data,{words:[],outside:[],overflow:0},JSON.stringify({stage,width,scale,theme,forcedColors}));
}
for(const [theme,forcedColors] of [['light','none'],['dark','none'],['light','active']]) test('Launch review keeps ordinary words whole and saved evidence intact ('+theme+', '+forcedColors+')',{timeout:120000},async t=>{
 const browser=await launch(t);
 for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
  const {page,panel,start,dialog,finish}=await open(browser,'changed',width,950,theme);
  await page.emulateMedia({forcedColors});
  await page.evaluate(scale=>document.documentElement.style.fontSize=scale*100+'%',scale);
  const originalLinks=await panel.locator('a').evaluateAll(nodes=>nodes.map(a=>a.getAttribute('href')));
  const originalRecords=await panel.locator('.health-record').allTextContents();
  const originalSummary=await panel.getByLabel('Launch summary',{exact:true}).inputValue();
  await start.press('Enter');
  for(const [index,stage] of ['Domain','HTTPS','Pages','Backup','Summary'].entries()){
   await key(dialog,stage);
   assert.ok(await focused(dialog.locator('h2')));
   assert.equal(await dialog.locator('[aria-current=step]').innerText(),stage);
   assert.equal(await dialog.locator('.review-steps button svg').count(),5);
   assert.ok(await dialog.locator('button:visible').evaluateAll(buttons=>buttons.every(el=>el.getBoundingClientRect().height>=44)));
   if(stage==='Summary'){
    assert.equal(await dialog.getByLabel('Launch summary',{exact:true}).inputValue(),originalSummary);
    assert.doesNotMatch(originalSummary,/Synthetic Site|LongTitle|onerror|https?:\/\/|\/services/);
   }else{
    assert.ok((await dialog.locator('.health-record:visible').textContent()).startsWith(originalRecords[index]));
   }
   if(stage==='Domain'||stage==='Pages'){
    const details=dialog.locator('.health-record:visible details');
    if(!await details.evaluate(el=>el.open))await details.locator('summary').press('Enter');
   }
   await measureLaunchGuide(dialog,{stage,width,scale,theme,forcedColors});
  }
  await key(dialog,'Close launch review');assert.ok(await focused(start));
  assert.deepEqual(await panel.locator('a').evaluateAll(nodes=>nodes.map(a=>a.getAttribute('href'))),originalLinks);
  assert.deepEqual(await panel.locator('.health-record').allTextContents(),originalRecords);
  await finish();
 }
 // The held and failed saved-evidence variants keep the exact restrictions at the same narrow width.
 for(const mode of ['native-held','held',52]){
  const width=320,scale=2;
  const {page,panel,start,dialog,finish}=await open(browser,mode,width,950,theme);
  await page.emulateMedia({forcedColors});
  await page.evaluate(()=>document.documentElement.style.fontSize='200%');
  const originalSummary=await panel.getByLabel('Launch summary',{exact:true}).inputValue();
  if(mode==='native-held'){
   // This minimal held-delivery fixture exposes the native status directly.
   assert.equal(await panel.locator('a[href^="https://custom.example.test"]').count(),0);
   assert.match(await panel.innerText(),/Wait for this website’s hold to clear/);
   assert.doesNotMatch(await panel.innerText(),/INTERNAL_DO_NOT_DISCLOSE/);
   await finish();continue;
  }
  await start.press('Enter');
  for(const step of await dialog.locator('.review-steps button').all()){
   const stage=await step.textContent();
   await step.press('Enter');
   assert.ok(await focused(dialog.locator('h2')));
   await measureLaunchGuide(dialog,{stage,width,scale,theme,forcedColors});
  }
  assert.equal(await dialog.getByLabel('Launch summary',{exact:true}).inputValue(),originalSummary);
  assert.doesNotMatch(originalSummary,/INTERNAL_DO_NOT_DISCLOSE|synthetic private backup error|https?:\/\/|\/services/);
  if(mode==='held'){
   assert.match(await dialog.locator('.review-hold').innerText(),/Delivery is on hold/);
   assert.equal(await panel.locator('a[href^="https://custom.example.test"]').count(),0);
  }else assert.match(originalSummary,/Saved connection check needs review: Public DNS/);
  await key(dialog,'Close launch review');assert.ok(await focused(start));await finish();
 }
});
