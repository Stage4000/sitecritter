import assert from 'node:assert/strict';
import {spawn, spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {createServer} from 'node:http';
import {createInterface} from 'node:readline';
import {readFileSync} from 'node:fs';
import {after, before, test} from 'node:test';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright-core');
const root = fileURLToPath(new URL('../../', import.meta.url));
const origin = 'https://accounts.example.invalid';
const assets = snapshotUiAssets(root);
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const responses = new Map();
let browser;
before(async () => { browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'}); });
after(async () => { await browser?.close(); });

// Render private GETs through the real dispatcher. No HTTP listener or other data source.
function render(url, changed) {
    const key = changed + url.pathname + url.search;
    if (!responses.has(key)) {
        const source = `
            require 'tests/bootstrap.php';
            if ($argv[1] === '/admin/staff') {
                require 'tests/Support/StaffDirectoryFixture.php';
                $fixture = staff_directory_fixture();
            } else {
                require 'tests/Support/AdminAccountLookupFixture.php';
                $fixture = admin_account_lookup_fixture($argv[3] === 'true');
            }
            parse_str($argv[2], $query);
            [$status, $headers, $body] = $fixture->dispatch('GET', $argv[1], query: $query);
            echo json_encode(compact('status', 'headers', 'body'), JSON_THROW_ON_ERROR);
        `;
        const result = spawnSync(process.env.PHP_BINARY || 'php',
            ['-r', source, url.pathname, url.search.slice(1), String(changed)], {cwd: root, encoding: 'utf8'});
        assert.equal(result.status, 0, result.stderr);
        assert.equal(result.stderr, '');
        const response = JSON.parse(result.stdout);
        assert.match(response.headers['Cache-Control'], /private, no-store/);
        if (['/admin/customers', '/admin/staff'].includes(url.pathname)) assert.equal(response.headers['Referrer-Policy'], 'no-referrer');
        responses.set(key, response);
    }
    return responses.get(key);
}

async function session(t, {width = 390, scripts = true, scale = 1, theme = 'dark', forced = false} = {}, base = origin) {
    const context = await browser.newContext({
        viewport: {width, height: 900}, javaScriptEnabled: scripts, colorScheme: theme,
        reducedMotion: 'reduce', forcedColors: forced ? 'active' : 'none', serviceWorkers: 'block',
    });
    const unexpected = [];
    let changed = false;
    t.after(async () => { await context.close(); assert.deepEqual(unexpected, []); });
    await context.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (base !== origin && url.origin === base && request.isNavigationRequest()
            && /^\/admin\/customers\/1(?:\/raw-hosting-access)?$/.test(url.pathname)) return route.continue();
        if (request.method() === 'GET') {
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType: 'text/css', body: bootstrap});
            }
            if (url.origin === base && url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            if (url.origin === base && (url.pathname === '/admin/staff' || /^\/admin\/customers(?:\/[1-9]\d*)?$/.test(url.pathname))) {
                const {status, headers, body} = render(url, changed);
                return route.fulfill({status, headers, body});
            }
            const asset = localUiResponse(assets, base, url, request.resourceType());
            if (asset && url.pathname === '/assets/app.css') {
                return route.fulfill({...asset, body: Buffer.concat([asset.body, Buffer.from(
                    '\nhtml{font-size:' + scale * 100 + '%!important}')])});
            }
            if (asset) return route.fulfill(asset);
        }
        unexpected.push([request.method(), url.href]);
        return route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(6000);
    page.on('pageerror', error => unexpected.push(error.message));
    return {page, attachService() { changed = true; }};
}

async function follow(page, target, path, base = origin) {
    await target.focus();
    assert.ok(await target.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44));
    await Promise.all([page.waitForURL(base + path), target.press('Enter')]);
}

for (const scripts of [false, true]) {
    test('Distinguish duplicate accounts, narrow to no services and resume the selected result, scripts ' + scripts, async t => {
        const {page} = await session(t, {scripts, width: 320});
        const url = '/admin/customers?q=northline.example.invalid';
        await page.goto(origin + '/admin/customers');
        const input = page.locator('#customer-search');
        await input.fill('northline.example.invalid');
        await Promise.all([page.waitForURL(origin + url), input.press('Enter')]);
        assert.equal(await page.locator('.site-customer-item').count(), 2);
        const filter = page.getByRole('checkbox', {name: 'No services (1)'});
        await filter.press('Space');
        assert.equal(await page.locator('.site-customer-item:visible').count(), 1);
        assert.equal(await page.locator('.account-subset-count:visible').innerText(), 'Showing 1 of 2');
        const open = page.getByRole('link', {name: 'Open Northline Studio, customer #4'});
        await follow(page, open, '/admin/customers/4');
        assert.match(await page.locator('#customer-services').innerText(), /No services/);
        assert.equal(await page.evaluate(() => document.referrer), '');
        if (scripts) {
            const state = await page.evaluate(() => navigation.entries().slice(-2)[0].getState());
            assert.deepEqual(state, {accountList: {row: 'account-open-4', empty: true}});
            await follow(page, page.locator('#customer-account button').filter({hasText: 'Back to results'}), url + '#account-open-4');
            await page.locator('#account-open-4:focus').waitFor();
            assert.equal(await filter.isChecked(), true);
        } else {
            await page.goBack();
        }
        assert.equal(await input.inputValue(), 'northline.example.invalid');
    });

    test('Invoices keep the visible customer, exact service and review sequence, scripts ' + scripts, async t => {
        const {page} = await session(t, {scripts, scale: 2, width: 320, forced: true});
        const list = '/admin/customers?q=Northline';
        await page.goto(origin + list);
        await follow(page, page.locator('#account-invoices-1'), '/admin/customers/1#customer-invoices');
        await page.locator('#customer-invoices:focus').waitFor();
        assert.match(await page.locator('.record-invoice-heading').innerText(), /Customer #1.*Northline Studio/s);
        await follow(page, page.getByRole('link', {name: 'Review flagged checkouts'}), '/admin/customers/1#checkout-reviews');
        await follow(page, page.getByRole('link', {name: 'Review invoice #516'}), '/admin/customers/1#invoice-516');
        await follow(page, page.getByRole('link', {name: 'Next review #11'}), '/admin/customers/1#invoice-11');
        const filtered = '/admin/customers/1?invoice_service=10';
        await follow(page, page.getByRole('link', {name: 'View invoices for service #10'}), filtered + '#customer-invoices');
        assert.deepEqual(await page.locator('.record-invoices tbody tr').evaluateAll(rows => rows.map(row => row.id)), ['invoice-516', 'invoice-11']);
        await follow(page, page.getByRole('link', {name: 'Find service #10'}), filtered + '#account-service-10');
        assert.equal(await page.locator('#account-service-10:focus a.btn').getAttribute('href'), '/admin/services/10');
        await follow(page, page.getByRole('link', {name: 'Show all customer invoices'}), '/admin/customers/1#customer-invoices');
        if (scripts) {
            await follow(page, page.locator('[data-invoice-back]'), list + '#account-invoices-1');
            await page.locator('#account-invoices-1:focus').waitFor();
        }
    });
}

test('Exact numbers are disambiguated and the keyboard can jump without hiding checkout warnings', async t => {
    const {page} = await session(t);
    const url = '/admin/customers/1';
    await page.goto(origin + url);
    const input = page.locator('#account-lookup');
    await input.fill('#0011');
    await input.press('Enter');
    await page.locator('#account-matches a:focus').waitFor();
    assert.equal(await page.locator('#account-matches a').count(), 2);
    assert.match(await page.locator('#account-matches a:focus').innerText(), /Service #11.*Spring portfolio/);
    await page.keyboard.press('Tab');
    await follow(page, page.locator('#account-matches a:focus'), url + '#invoice-11');
    await page.locator('#invoice-11:focus').waitFor();
    await follow(page, page.getByRole('link', {name: 'Back to matches'}), url + '#account-lookup');
    assert.equal(await page.locator('#account-lookup:focus').inputValue(), '#0011');
    await input.fill('archive <west>');
    await input.press('Enter');
    await page.locator('#account-service-10:focus').waitFor();
    assert.equal(await page.locator('#checkout-reviews:visible').count(), 1);
    assert.equal(await page.locator('.record-review-note:visible').count(), 2);
    assert.doesNotMatch(page.url(), /west/i);
    await input.press('Escape');
    assert.equal(await input.inputValue(), '');
    assert.equal(await page.locator('#account-matches a').count(), 0);
});

test('Account lookup cannot broaden invoice scope, escape account ownership or use a supplied redirect', async t => {
    const {page} = await session(t);
    const path = '/admin/customers/1?invoice_service=10&return=https%3A%2F%2Felsewhere.invalid';
    await page.goto(origin + path);
    assert.equal(await page.locator('[data-directory-back]').getAttribute('href'), '/admin/customers');
    const input = page.locator('#account-lookup');
    for (const value of ['#512', '#514', 'PRIVATE_OTHER_SERVICE', '<img src=/test>']) {
        await input.fill(value);
        await input.press('Enter');
        assert.equal(await page.locator('#account-matches a').count(), 0);
        assert.match(await page.locator('.record-finder [role=status]').innerText(), /No match/);
        assert.equal(page.url(), origin + path);
    }
});

test('When an account gains services the queue reports the change instead of focusing the next result', async t => {
    const {page, attachService} = await session(t);
    await page.goto(origin + '/admin/customers');
    await page.locator('#account-no-services').press('Space');
    await follow(page, page.locator('#account-open-4'), '/admin/customers/4');
    attachService();
    await follow(page, page.locator('#customer-account button').filter({hasText: 'Back to results'}), '/admin/customers#account-open-4');
    await page.locator('.account-no-longer-listed a:focus').waitFor();
    assert.equal(await page.locator('#account-open-4:visible').count(), 0);
});

test('Direct visits and browser Back still work without Navigation API', async t => {
    const {page} = await session(t);
    await page.addInitScript(() => Object.defineProperty(window, 'navigation', {value: undefined}));
    await page.goto(origin + '/admin/customers?q=Northline');
    await follow(page, page.locator('#account-open-1'), '/admin/customers/1');
    assert.equal(await page.locator('[data-directory-back]').getAttribute('href'), '/admin/customers');
    await page.goBack();
    await page.locator('#account-open-1:focus').waitFor();
    assert.equal(await page.locator('#customer-search').inputValue(), 'Northline');
});

async function assertFits(page) {
    const issues = await page.evaluate(() => {
        const issues = document.documentElement.scrollWidth > innerWidth ? ['document overflow'] : [];
        const nodes = document.querySelectorAll('.site-admin :is(li, td, a, label, button, input[type=search], .account-identity, .record-panel)');
        for (const node of nodes) {
            const box = node.getBoundingClientRect();
            if (!box.height || !box.width) continue;
            if (box.left < -1 || box.right > innerWidth + 1 ||
                (!node.matches('input') && node.scrollWidth > node.clientWidth + 1) ||
                (node.matches('a, button, input, .account-no-services') && box.height < 44)) {
                issues.push([node.tagName, node.textContent.trim().slice(0, 35), box.height, box.width]);
            }
        }
        return issues.slice(0, 6);
    });
    assert.deepEqual(issues, []);
}

for (const width of [320, 390, 768, 1200, 1440]) {
    for (const scale of [1, 2]) {
        test('Account and scoped invoice controls fit ' + width + 'px at ' + 100 * scale + '% text', async t => {
            const {page} = await session(t, {width, scale, theme: scale === 1 ? 'light' : 'dark'});
            await page.goto(origin + '/admin/customers');
            for (const name of ['Add customer', 'Admin staff']) {
                assert.ok(await page.getByRole('link', {name, exact: true}).isVisible(), name);
            }
            await assertFits(page);
            await follow(page, page.locator('#account-open-1'), '/admin/customers/1');
            assert.ok(await page.getByRole('button', {name: 'Preview dashboard (read-only)'}).isVisible());
            const input = page.locator('#account-lookup');
            await input.fill('#11');
            await input.press('Enter');
            await assertFits(page);
            await page.keyboard.press('Tab');
            await page.keyboard.press('Enter');
            await page.locator('#invoice-11:focus').waitFor();
            await assertFits(page);
            await follow(page, page.getByRole('link', {name: 'View invoices for service #10'}),
                '/admin/customers/1?invoice_service=10#customer-invoices');
            await assertFits(page);
        });
    }
}

test('Staff directory searches all administrator pages without scripts and keeps the exact filters on Next and First', async t => {
    const {page} = await session(t, {width: 390, scripts: false});
    await page.goto(origin + '/admin/staff');
    const form = page.getByRole('search', {name: 'Staff directory'});
    const input = form.getByRole('searchbox', {name: 'Find staff'});
    await input.fill('Office');
    await form.getByLabel('Account status').selectOption('active');
    await form.getByLabel('Saved role').selectOption('admin');
    await form.getByRole('button', {name: 'Search staff'}).press('Enter');
    await page.getByRole('heading', {name: 'Matching administrators'}).waitFor();
    const list = page.locator('.site-staff-person');
    assert.equal(await list.count(), 50);
    assert.equal(await list.last().locator('h3').innerText(), 'Office 60');
    const query = '/admin/staff?q=Office&state=active&role=admin';
    await follow(page, page.getByRole('link', {name: 'Next page', exact: true}), query + '&after=60');
    assert.equal(await list.count(), 4);
    assert.equal(await list.first().locator('h3').innerText(), 'Office 61');
    assert.equal(await form.getByLabel('Account status').inputValue(), 'active');
    await follow(page, page.getByRole('link', {name: 'First page', exact: true}), query);
    assert.equal(await list.first().locator('h3').innerText(), 'Office 11');
    await follow(page, page.getByRole('link', {name: 'Remove filter Active', exact: true}),
        '/admin/staff?q=Office&role=admin#site-staff-title');
    assert.equal(await form.getByLabel('Account status').inputValue(), '');
    assert.equal(await form.getByLabel('Saved role').inputValue(), 'admin');
    await input.fill('#64');
    await input.press('Enter');
    await page.waitForURL(url => url.searchParams.get('q') === '#64');
    assert.equal(await list.count(), 1);
    assert.equal(await list.first().locator('h3').innerText(), 'Office 64');
    await input.fill('#5');
    await input.press('Enter');
    await page.getByRole('heading', {name: 'No matching administrators'}).waitFor();
    assert.equal(await list.count(), 0);
    await follow(page, form.getByRole('link', {name: 'Clear filters'}), '/admin/staff');
    assert.equal(await input.inputValue(), '');
    assert.equal(await form.getByLabel('Saved role').inputValue(), '');
});

test('Staff directory keeps role labels, long searches and controls readable across sizes, contrast and text scaling', async t => {
    for (const options of [{width: 1440, theme: 'light'}, {width: 768, forced: true}, {width: 320}, {width: 320, scale: 2}]) {
        const {page} = await session(t, options);
        await page.goto(origin + '/admin/staff?state=inactive&role=super');
        const people = page.locator('.site-staff-person');
        assert.equal(await people.count(), 1);
        assert.match(await people.innerText(), /June & Team/);
        assert.match(await people.innerText(), /Super admin/);
        assert.match(await people.innerText(), /Inactive/);
        const form = page.getByRole('search', {name: 'Staff directory'});
        await form.getByRole('searchbox').fill('w'.repeat(120));
        await form.getByLabel('Saved role').selectOption('admin');
        assert.ok(await form.evaluate(el => [el, ...el.querySelectorAll('label, input, select, button')]
            .every(node => node.getBoundingClientRect().right <= innerWidth + 1
                && (!node.matches('input, select, button') || node.getBoundingClientRect().height >= 44))));
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        const response = await page.goto(origin + '/admin/staff?role=unknown');
        assert.equal(response.status(), 422);
        assert.equal(await people.count(), 0);
        await page.getByRole('alert').getByRole('heading', {name: 'Check your search'}).waitFor();
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.close();
    }
});

for (const theme of ['light', 'dark']) {
    test('Customer search heading keeps full words in duplicate, empty and invalid results, ' + theme, async t => {
        for (const [width, scale] of [[320, 2], [390, 2], [768, 2], [1024, 2], [320, 1], [390, 1], [1440, 1]]) {
            const {page} = await session(t, {width, scale, theme, scripts: false});
            for (const query of ['?q=northline.example.invalid', '?q=NoSuchSyntheticCustomer', '?q=%230']) {
                await page.goto(origin + '/admin/customers' + query);
                const heading = page.getByRole('heading', {name: 'Customers', exact: true});
                const geometry = await heading.evaluate(el => {
                    const range = document.createRange();
                    range.selectNodeContents(el);
                    const rects = [...range.getClientRects()].filter(rect => rect.width && rect.height);
                    const panel = el.closest('.account-search-panel').getBoundingClientRect();
                    return {
                        lines: new Set(rects.map(rect => Math.round(rect.y))).size,
                        contained: rects.every(rect => rect.left >= panel.left && rect.right <= panel.right),
                        fontSize: parseFloat(getComputedStyle(el).fontSize),
                        overflowing: document.documentElement.scrollWidth > innerWidth,
                    };
                });
                assert.equal(geometry.lines, 1, width + 'px / ' + scale + ' / ' + query);
                assert.equal(geometry.contained, true);
                assert.equal(geometry.overflowing, false);
                if (scale === 2) assert.ok(geometry.fontSize >= 52);
                if (query.includes('northline')) {
                    assert.equal(await page.locator('.site-customer-item').count(), 2);
                    assert.equal(await page.getByRole('status').innerText(), '2 matching customers.');
                    await page.getByRole('checkbox', {name: 'No services (1)'}).press('Space');
                    assert.equal(await page.locator('.site-customer-item:visible').count(), 1);
                    assert.equal(await page.locator('.account-subset-count:visible').innerText(), 'Showing 1 of 2');
                    if (width === 320 && scale === 2) {
                        await follow(page, page.getByRole('link', {name: 'Open Northline Studio, customer #4'}), '/admin/customers/4');
                        assert.match(await page.locator('#customer-services').innerText(), /No services/);
                    }
                } else if (query.includes('NoSuch')) {
                    assert.equal(await page.getByRole('status').innerText(), '0 matching customers.');
                    assert.ok(await page.getByRole('heading', {name: 'No matching customers.'}).isVisible());
                } else {
                    assert.equal(await page.locator('#customer-search').getAttribute('aria-invalid'), 'true');
                    assert.equal(await page.getByRole('alert').innerText(), 'That search could not be run. Enter up to 120 characters on one line, or use # followed by a valid account ID.');
                    assert.equal(await page.locator('.site-customer-item').count(), 0);
                    if (width === 320 && scale === 2) {
                        await follow(page, page.getByRole('link', {name: 'Clear search'}), '/admin/customers');
                        assert.equal(await page.locator('#customer-search').inputValue(), '');
                    }
                }
            }
        }
    });
}

// Browsers can follow a 303 outside interception. Serve both legs on loopback.
async function approvalRecord(t) {
    const child = spawn(process.env.PHP_BINARY || 'php', ['tests/Browser/admin-approval-fixture.php'],
        {cwd: root, stdio: ['pipe', 'pipe', 'inherit']});
    const completion = once(child, 'close');
    const responses = createInterface({input: child.stdout})[Symbol.asyncIterator]();
    t.after(async () => {
        child.stdin.end();
        assert.equal((await completion)[0], 0);
    });
    const send = async input => {
        child.stdin.write(JSON.stringify(input) + '\n');
        const row = await responses.next();
        assert.equal(row.done, false, 'Approval fixture stopped unexpectedly');
        return JSON.parse(row.value);
    };
    const errors = [];
    const local = createServer(async (req, res) => {
        try {
            const url = new URL(req.url, base);
            assert.equal(url.origin, base);
            let form = '';
            for await (const chunk of req) form += chunk;
            const {status, headers, body} = await send({
                method: req.method, path: url.pathname, query: url.search.slice(1), body: form,
            });
            assert.equal(status, req.method === 'GET' ? 200 : 303);
            if (status === 200) assert.match(headers['Cache-Control'], /private, no-store/);
            else assert.equal(headers.Location, '/admin/customers/1');
            res.writeHead(status, headers).end(body);
        } catch (error) {
            errors.push(error.message);
            res.writeHead(500).end();
        }
    });
    local.listen(0, '127.0.0.1');
    await once(local, 'listening');
    const base = 'http://127.0.0.1:' + local.address().port;
    t.after(async () => {
        local.closeAllConnections();
        await new Promise(resolve => local.close(resolve));
        assert.deepEqual(errors, []);
    });
    return {base, send};
}

for (const options of [
    {width: 320, scale: 2, scripts: false, theme: 'dark'},
    {width: 1280, scripts: true, theme: 'light'},
]) {
    test('Hosting approval recovers the filtered record and changes only future eligibility at ' + options.width, async t => {
        const {base, send} = await approvalRecord(t);
        const {page} = await session(t, options, base);
        const record = '/admin/customers/1';
        const filtered = record + '?invoice_service=10';
        await page.goto(base + '/admin/customers?q=Northline');
        await follow(page, page.locator('#account-invoices-1'), record + '#customer-invoices', base);
        await follow(page, page.getByRole('link', {name: 'View invoices for service #10'}), filtered + '#customer-invoices', base);
        await follow(page, page.getByRole('link', {name: 'Hosting approvals'}), filtered + '#customer-approvals', base);
        const panel = page.locator('.record-approval');
        assert.match(await panel.innerText(), /Approval status unavailable/);
        assert.equal(await panel.locator('form[method=post], input[name=approval_receipt]').count(), 0);
        await assertFits(page);
        const submit = async name => {
            const button = panel.getByRole('button', {name, exact: true});
            await button.focus();
            assert.ok(await button.evaluate(el => document.activeElement === el));
            await Promise.all([page.waitForNavigation({waitUntil: 'load'}), button.press('Enter')]);
        };
        const retry = async () => {
            const [response] = await Promise.all([
                page.waitForResponse(r => r.request().isNavigationRequest() && r.request().method() === 'GET'),
                submit('Retry approval check'),
            ]);
            assert.equal(response.status(), 200);
            assert.equal(page.url(), base + record + '?review=hosting&invoice_service=10');
            await page.locator('#customer-approvals:focus').waitFor();
        };
        await retry();
        assert.match(await panel.innerText(), /Approval status unavailable/);
        assert.deepEqual(await send('restore'), {restored: true});
        await retry();
        assert.deepEqual(await page.locator('.record-invoices tbody tr').evaluateAll(rows => rows.map(row => row.id)),
            ['invoice-516', 'invoice-11']);
        assert.match(await panel.innerText(), /Customer #1.*Northline Studio.*Not approved.*Pilot sales are paused/s);
        assert.equal(await panel.getByRole('button').getAttribute('aria-describedby'), 'approval-customer approval-scope');
        await assertFits(page);
        await submit('Record raw hosting approval');
        assert.equal(page.url(), base + record);
        assert.match(await panel.innerText(), /Customer approval: Approved.*Pilot sales are paused/s);
        await assertFits(page);
        await submit('Block new raw hosting orders');
        assert.match(await panel.innerText(), /Customer approval: Not approved/);
        assert.deepEqual(await send('verify'), {
            unchanged: true, grants: 0, revisions: [[1, 2]],
            audit: [[4, 'hosting.raw_access_granted', 1], [4, 'hosting.raw_access_revoked', 1]],
        });
    });
}
