import assert from 'node:assert/strict';
import {test} from 'node:test';
import {spawn, spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {fileURLToPath} from 'node:url';
import {readFileSync} from 'node:fs';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';
import {registerMailReviewCases} from './webmail-review-cases.mjs';
import {registerWebmailFileCases} from './webmail-file-cases.mjs';
import {registerWebmailDraftCases} from './webmail-draft-cases.mjs';
import {registerWebmailActionCases} from './webmail-action-cases.mjs';
import {registerWebmailFolderCases} from './webmail-folder-cases.mjs';
import {registerDashboardMailboxCases} from './dashboard-mailbox-cases.mjs';

const origin = 'https://panel.example.invalid';
const route = '/services/11/mailboxes/31/webmail';
const address = 'office@custom.example.invalid';
const assets = snapshotUiAssets(fileURLToPath(new URL('../..', import.meta.url)));

function fixture(t, mode = 'bound') {
    const child = spawn(process.env.PHP_BINARY || 'php', [
        fileURLToPath(new URL('./MailboxActionGeometryFixture.php', import.meta.url)), 'webmail', mode,
    ]);
    const lines = createInterface({input: child.stdout, crlfDelay: Infinity})[Symbol.asyncIterator]();
    const exit = once(child, 'exit');
    let pending = Promise.resolve(), errors = '';
    child.stderr.on('data', bytes => errors += bytes);
    t.after(async () => {
        await pending;
        child.stdin.end();
        assert.equal((await exit)[0], 0, errors);
        assert.equal(errors, '');
    });
    return input => {
        const response = pending.then(async () => {
            child.stdin.write(JSON.stringify(input) + '\n');
            const line = await lines.next();
            assert.equal(line.done, false, errors);
            return JSON.parse(line.value);
        });
        pending = response.catch(() => {});
        return response;
    };
}

function request(changes = {}) {
    return {
        method: 'POST', path: route,
        headers: {HTTP_ORIGIN: origin, HTTP_X_SITECRITTER_WEBMAIL: 'read'},
        form: {address, _csrf: 'site-connection-fixture-token', view: 'inbox', password: 'fictional-inbox'},
        ...changes,
    };
}

async function visit(t, browser, width, colorScheme = 'light', javaScriptEnabled = true, mode = 'bound') {
    const call = fixture(t, mode);
    const paged = mode === 'paged';
    const page = await browser.newPage({viewport: {width, height: 900}, colorScheme, javaScriptEnabled});
    const errors = [], requests = [];
    t.after(async () => {
        await page.close();
        assert.deepEqual(errors, []);
    });
    page.setDefaultTimeout(7000);
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', async intercepted => {
        const req = intercepted.request();
        const url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return intercepted.fulfill({contentType: 'text/css', body: readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
        }
        const asset = localUiResponse(assets, origin, url, req.resourceType());
        if (asset) return intercepted.fulfill(asset);
        if (url.origin === origin && url.pathname === '/favicon.ico') return intercepted.fulfill({status: 204});
        const directoryLink = req.method() === 'GET' && url.pathname === '/services/11'
            && ((paged && url.search === '?mailbox_page=2') || url.search === '?mailbox_reference=31');
        if (url.origin !== origin || !['/services/11', route, route + '/organize', route + '/drafts'].includes(url.pathname) || (url.search && !directoryLink)) {
            errors.push('Unexpected network destination');
            return intercepted.abort();
        }
        const headers = await req.allHeaders();
        const form = Object.fromEntries(new URLSearchParams(req.postData() || ''));
        const result = await call({method: req.method(), path: url.pathname, form, query: Object.fromEntries(url.searchParams), headers: {
            HTTP_ORIGIN: headers.origin, HTTP_X_SITECRITTER_WEBMAIL: headers['x-sitecritter-webmail'],
        }});
        requests.push({path: url.pathname, status: result.status});
        assert.ok(!result.body.includes('fictional-inbox'));
        await intercepted.fulfill(result);
    });
    await page.goto(origin + '/services/11');
    if (paged) {
        assert.equal(await page.locator('#mailbox-address-31').count(), 0);
        await page.getByRole('link', {name: 'Next mailboxes', exact: true}).press('Enter');
        await page.waitForURL(origin + '/services/11?mailbox_page=2#saved-mailboxes');
        await page.locator('#mailbox-address-31').waitFor();
    }
    const link = page.getByRole('link', {name: 'Open webmail for ' + address});
    assert.equal(await link.getAttribute('href'), route);
    assert.equal(await page.locator('a[href$="/webmail"]').count(), 1);
    await link.press('Enter');
    await page.waitForURL(origin + route);
    return {page, call, requests};
}

async function unlock(page) {
    const field = page.getByLabel('Mailbox password');
    await field.fill('fictional-inbox');
    await field.press('Enter');
    await page.locator('#letters button').first().waitFor();
    assert.equal(await field.inputValue(), '');
}

async function downloadDraft(page) {
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        page.getByRole('button', {name: 'Download draft', exact: true}).press('Enter'),
    ]);
    const bytes = [];
    try {
        for await (const chunk of await download.createReadStream()) bytes.push(chunk);
        return Buffer.concat(bytes).toString();
    } finally {
        await download.delete();
    }
}

export function registerWebmailCases(browser) {
    registerWebmailDraftCases({browser, visit, unlock, fixture, route, origin, request});
    registerMailReviewCases({browser, visit, unlock, downloadDraft});
    registerWebmailFileCases({browser, visit, unlock, fixture, route, request});
    registerWebmailActionCases({browser, visit, unlock, fixture, route, origin, address, request});
    registerWebmailFolderCases({browser, visit, unlock, fixture, route, origin, address});

    for (const script of [false, true]) {
        test('Webmail returns to the right mailbox beyond the first directory page, script=' + script, async t => {
            const {page, call} = await visit(t, browser(), script ? 1440 : 320, 'light', script, 'paged');
            if (script) await unlock(page);
            const settings = page.getByRole('link', {name: 'Mailbox settings'});
            const back = '/services/11?mailbox_reference=31#mailbox-address-31';
            assert.equal(await settings.getAttribute('href'), back);
            await settings.press('Enter');
            await page.waitForURL(origin + back);
            const current = page.locator('#mailbox-address-31');
            await current.waitFor();
            assert.equal((await current.innerText()).trim(), address);
            assert.equal(await page.locator('section.site-mailbox').count(), 1);
            assert.equal(await page.getByRole('link', {name: 'Open webmail for ' + address}).getAttribute('href'), route);
            assert.doesNotMatch(await page.locator('body').innerText(), /PRIVATE_FOREIGN_MAILBOX/);
            await page.getByRole('link', {name: 'Show all mailboxes', exact: true}).press('Enter');
            await page.waitForURL(origin + '/services/11#business-email');
            await page.getByRole('link', {name: 'Next mailboxes', exact: true}).waitFor();
            assert.equal(await current.count(), 0);
            const other = await call({method: 'GET', path: '/services/11', query: {mailbox_reference: '35'}});
            assert.equal(other.status, 200);
            assert.match(other.body, /No saved mailbox matches that reference/);
            assert.doesNotMatch(other.body, /PRIVATE_FOREIGN_MAILBOX|mailbox-address-35|private@foreign/);
        });
    }

    test('Webmail protects minimized writing on the way back to settings and leaves only on confirmation', async t => {
        const {page, requests} = await visit(t, browser(), 390, 'dark');
        await unlock(page);
        const before = requests.length;
        const link = page.getByRole('link', {name: 'Mailbox settings'});
        const destination = new URL(await link.getAttribute('href'), page.url()).href;
        const leave = page.locator('#leave-mail');
        const draft = page.locator('#body');
        const start = async text => {
            await page.getByRole('button', {name: 'Write draft'}).press('Enter');
            await draft.fill(text);
            await page.locator('#minimize').press('Enter');
        };
        await start('First private note');
        await link.press('Enter');
        await page.getByRole('dialog', {name: 'One draft in this tab'}).waitFor();
        const review = leave.getByRole('button', {name: 'Review draft'});
        assert.ok(await review.evaluate(el => el === document.activeElement));
        assert.doesNotMatch(await leave.innerText(), /private note/);
        await page.keyboard.press('Escape');
        await leave.waitFor({state: 'hidden'});
        assert.ok(await link.evaluate(el => el === document.activeElement));
        await link.press('Enter');
        await review.press('Enter');
        assert.equal(await draft.inputValue(), 'First private note');
        await page.keyboard.press('Escape');
        await start('Second private note');
        await link.press('Enter');
        await page.getByRole('dialog', {name: '2 drafts in this tab'}).waitFor();
        for (const [width, scale] of [[1440, 100], [768, 200], [390, 100], [320, 200]]) {
            await page.setViewportSize({width, height: 740});
            await page.evaluate(n => document.documentElement.style.fontSize = n + '%', scale);
            assert.ok(await leave.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
                [...el.querySelectorAll('button')].every(button => button.getBoundingClientRect().height >= 44 &&
                    button.scrollWidth <= button.clientWidth + 1)));
        }
        await leave.getByRole('button', {name: 'Stay in webmail'}).press('Enter');
        assert.equal(page.url(), origin + route);
        await link.press('Enter');
        await leave.getByRole('button', {name: 'Review drafts'}).press('Enter');
        const rows = page.locator('#draft-rows button');
        assert.equal(await rows.count(), 2);
        await rows.last().press('Enter');
        assert.equal(await draft.inputValue(), 'First private note');
        await page.locator('#minimize').press('Enter');
        assert.equal(requests.length, before);
        await link.press('Enter');
        await leave.getByRole('button', {name: 'Clear drafts and leave'}).press('Enter');
        await page.waitForURL(destination);
        assert.equal(requests.length, before + 1);
        await page.getByRole('link', {name: 'Open webmail for ' + address}).press('Enter');
        await page.waitForURL(origin + route);
        await unlock(page);
        assert.ok(await page.locator('#drafts').isHidden());
        assert.equal(await draft.inputValue(), '');
    });

    test('Webmail keeps the open letter and reply when dismissing the leave dialog by keyboard', async t => {
        const {page, requests} = await visit(t, browser(), 1440, 'dark');
        await unlock(page);
        const row = page.locator('#letters button').first();
        await row.press('Enter');
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        await page.locator('#body').fill('Still discussing the schedule.');
        await page.locator('#minimize').press('Enter');
        const before = requests.length;
        const settings = page.getByRole('link', {name: 'Mailbox settings'});
        const leave = page.locator('#leave-mail');
        const original = await page.locator('#copy').innerText();
        assert.ok(original);
        for (const key of ['Escape', '/']) {
            await settings.press('Enter');
            await leave.waitFor();
            await page.keyboard.press(key);
            if (key === '/') {
                assert.ok(await leave.isVisible());
                await leave.getByRole('button', {name: 'Stay in webmail'}).press('Enter');
            }
            await leave.waitFor({state: 'hidden'});
            assert.ok(await page.locator('article').isVisible(), 'Dismissing the dialog keeps the message open');
            assert.ok(await settings.evaluate(el => document.activeElement === el));
            assert.equal(await page.locator('#copy').innerText(), original);
            assert.ok(await row.getAttribute('aria-current'));
        }
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        assert.equal(await page.locator('#body').inputValue(), 'Still discussing the schedule.');
        assert.equal(requests.length, before);
    });

    test('Webmail warns in the active writing surface and still clears all drafts on the original deadline', async t => {
        const {page, requests} = await visit(t, browser(), 320);
        await page.clock.install();
        await unlock(page);
        const before = requests.length;
        const reminder = page.locator('#draft-warning');
        await page.clock.fastForward(545000);
        assert.equal(await reminder.count(), 0);
        await page.locator('#compose').press('Enter');
        const text = page.locator('#body');
        await text.fill('Private writing');
        await text.press('End');
        await page.clock.fastForward(530000);
        assert.equal(await reminder.count(), 0);
        await page.clock.fastForward(15000);
        await page.locator('#composer #draft-warning[role=alert]').waitFor();
        assert.ok(await text.evaluate(el => el === document.activeElement));
        assert.doesNotMatch(await reminder.innerText(), /Private writing/);
        await text.press('Space');
        assert.equal(await reminder.count(), 0);
        await page.clock.fastForward(75000);
        assert.equal(await text.inputValue(), 'Private writing ');
        await page.locator('#minimize').press('Enter');
        await page.clock.fastForward(545000);
        await page.locator('#workspace #draft-warning').waitFor();
        await page.getByRole('link', {name: 'Mailbox settings'}).press('Enter');
        assert.equal(await reminder.count(), 0);
        await page.clock.fastForward(545000);
        await page.locator('#leave-mail #draft-warning[role=alert]').waitFor();
        await page.clock.fastForward(56000);
        await page.getByText(/Locked after 10 minutes/).waitFor();
        assert.equal(await page.locator('dialog[open], #draft-warning, #draft-rows li').count(), 0);
        assert.equal(await text.inputValue(), '');
        assert.equal(requests.length, before);
        await unlock(page);
        assert.ok(await page.locator('#drafts').isHidden());
    });

    test('Webmail keeps direct settings navigation for an empty composer and lock remains immediate', async t => {
        const {page} = await visit(t, browser(), 768);
        await unlock(page);
        await page.locator('#compose').press('Enter');
        await page.locator('#body').fill('Private writing');
        await page.locator('#minimize').press('Enter');
        await page.getByRole('button', {name: 'Lock mailbox'}).press('Enter');
        await page.getByLabel('Mailbox password').waitFor();
        assert.equal(await page.locator('dialog[open]').count(), 0);
        await unlock(page);
        await page.locator('#compose').press('Enter');
        await page.locator('#minimize').press('Enter');
        const link = page.getByRole('link', {name: 'Mailbox settings'});
        const destination = new URL(await link.getAttribute('href'), page.url()).href;
        await link.press('Enter');
        await page.waitForURL(destination);
    });

    test('Webmail downloads just the current draft writing before leaving, including unfinished messages', async t => {
        const {page, requests} = await visit(t, browser(), 390);
        await unlock(page);
        const to = page.locator('#to');
        const minimize = page.locator('#minimize');
        const settings = page.getByRole('link', {name: 'Mailbox settings'});
        const button = page.getByRole('button', {name: 'Download draft text'});
        await page.locator('#compose').press('Enter');
        await to.fill('someone@example.invalid');
        await minimize.press('Enter');
        await settings.press('Enter');
        assert.ok(await page.locator('#writing-copy').isHidden());
        await page.keyboard.press('Escape');

        await page.locator('#letters button').first().press('Enter');
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        const subject = await page.locator('#subject').inputValue();
        await page.locator('#body').fill('A reply with an inflection — tomorrow?');
        await minimize.press('Enter');
        await page.locator('#compose').press('Enter');
        await page.getByRole('button', {name: 'Add Cc'}).press('Enter');
        await page.getByLabel('Cc 1', {exact: true}).fill('hidden-copy@example.invalid');
        await page.locator('#body').fill('まだ編集中\nSecond line');
        await minimize.press('Enter');
        const before = requests.length;
        await settings.press('Enter');
        await button.waitFor();
        assert.equal(await page.locator('#writing-copy-status').textContent(), '');
        const [file] = await Promise.all([page.waitForEvent('download'), button.press('Enter')]);
        try {
            assert.equal(file.suggestedFilename(), 'draft-writing.txt');
            const bytes = [];
            for await (const chunk of await file.createReadStream()) bytes.push(chunk);
            assert.equal(Buffer.concat(bytes).toString(),
                'Draft 1\n\n\nまだ編集中\nSecond line\n\n────────\n\nDraft 2\n' + subject + '\n\nA reply with an inflection — tomorrow?');
        } finally {
            await file.delete();
        }
        assert.match(await page.locator('#writing-copy-status').textContent(), /Check your file/);
        assert.equal(requests.length, before);
        await page.keyboard.press('Escape');
        await page.getByRole('button', {name: 'Drafts (3)'}).press('Enter');
        await page.locator('#draft-rows button').first().press('Enter');
        assert.equal(await page.getByLabel('Cc 1', {exact: true}).inputValue(), 'hidden-copy@example.invalid');
        assert.equal(await page.locator('#body').inputValue(), 'まだ編集中\nSecond line');
        await minimize.press('Enter');
        await page.locator('#lock-mail').press('Enter');
        assert.equal(await page.locator('#writing-copy-status').textContent(), '');
        assert.equal(await page.locator('#body').inputValue(), '');
        assert.equal(requests.length, before);
    });

    test('Webmail directory never offers an inbox that its owner cannot open', async t => {
        const denied = [];
        for (const control of ['active', 'parent', 'domain', 'detached', 'generation', 'owner', 'mismatch', 'inactive', 'hold', 'mixed', 'switch', 'preview']) {
            const call = fixture(t);
            const settings = await call({method:'GET', path:'/services/11', control});
            const link = settings.body.includes('href="' + route + '"');
            const screen = await call({method:'GET', path:route, control});
            const expected = control === 'active';
            if (['parent', 'domain', 'detached', 'generation', 'owner', 'mismatch', 'inactive'].includes(control)) {
                assert.equal(settings.status, 200);
                assert.match(settings.body, /Webmail is unavailable for this address/);
                assert.equal(screen.status, 404);
            } else {
                assert.doesNotMatch(settings.body, /Webmail is unavailable for this address/);
            }
            if (link !== expected || (screen.status === 200) !== expected) {
                denied.push({control, settings:settings.status, link, screen:screen.status});
            }
        }
        assert.deepEqual(denied, []);
    });

    test('Webmail restores the shortcut after the website returns and keeps settings usable on a lookup failure', async t => {
        const {page, call, requests} = await visit(t, browser(), 320, 'light', false);
        await call({method: 'GET', path: route, control: 'parent'});
        await page.getByRole('link', {name: 'Mailbox settings'}).press('Enter');
        await page.getByText(/Webmail is unavailable for this address/).waitFor();
        assert.equal(await page.getByRole('link', {name: /Open webmail/}).count(), 0);
        assert.equal((await call({method: 'GET', path: route, control: 'restored'})).status, 200);
        await page.reload();
        await page.getByRole('link', {name: 'Open webmail for ' + address}).press('Enter');
        await page.waitForURL(origin + route);
        const settings = await call({method: 'GET', path: '/services/11', control: 'lookup-outage'});
        assert.equal(settings.status, 200);
        assert.match(settings.body, /Webmail is unavailable for this address/);
        assert.doesNotMatch(settings.body, /Open webmail|SQLSTATE|native_session_generation/);
        assert.ok(requests.every(item => item.status === 200));
    });

    test('Webmail verifies the IMAPS peer and performs a read-only conversation over a private socket pair', () => {
        const script = fileURLToPath(new URL('../Integration/WebmailImaps.py', import.meta.url));
        const probe = spawnSync('/usr/bin/python3', ['-I', '-B', script], {encoding: 'utf8'});
        assert.equal(probe.status, 0, probe.stderr);
        assert.match(probe.stdout, /Verified IMAPS host identity/);
    });

    test('Webmail requires a direct customer, explicit binding, active parent and current mailbox credentials', async t => {
        const call = fixture(t);
        const unbound = fixture(t, 'unbound');
        const get = {method: 'GET', path: route};
        assert.equal((await unbound(get)).status, 404);
        assert.equal((await unbound(request())).status, 404);
        assert.doesNotMatch((await unbound({...get, path: '/services/11'})).body, /Open webmail/);
        for (const actor of [2, 3, 4, 5]) {
            assert.equal((await call({...get, actor})).status, 404);
            assert.equal((await call(request({actor}))).status, 404);
        }
        for (const number of [32, 33, 34, 35, 0, 999]) {
            assert.equal((await call(request({path: route.replace('/31/', '/' + number + '/')}))).status, 404);
        }
        for (const control of ['switch', 'preview']) {
            const response = await call(request({control}));
            assert.ok([403, 404].includes(response.status));
            assert.doesNotMatch(response.body, /Courtyard photos|office@/);
        }
        const {headers, form} = request();
        assert.equal((await call(request({form: {}, query: form}))).status, 403);
        assert.equal((await call(request({headers: {...headers, HTTP_ORIGIN: 'https://wrong.invalid'}}))).status, 403);
        assert.equal((await call(request({headers: {HTTP_ORIGIN: origin}}))).status, 403);
        assert.equal((await call(request({form: {...form, uid: '1:*'}}))).status, 400);
        assert.equal((await call(request({form: {...form, uid: '27'}}))).status, 400);
        assert.equal((await call(request({form: {...form, address: 'other@example.invalid'}}))).status, 404);
        const ok = await call(get);
        assert.equal(ok.status, 200);
        assert.equal(ok.headers['Cache-Control'], 'private, no-store');
        assert.match(ok.headers['Content-Security-Policy'], /default-src 'none'.*frame-ancestors 'none'.*form-action 'none'/);
        const list = await call(request());
        assert.equal(list.status, 200);
        assert.equal(JSON.parse(list.body).items.length, 25);
        assert.doesNotMatch(list.body, /NEVER-RETURN|Here are the new photographs|fictional-inbox|mailbox_path/);
        for (const [uid, validity, status] of [[28, 20, 409], [25, 1903, 413], [23, 1903, 503], [2, 1903, 409]]) {
            const result = await call(request({form: {...form, uid, validity}}));
            assert.equal(result.status, status);
            assert.doesNotMatch(result.body, /Courtyard photos|fictional-inbox/);
        }
        assert.equal((await call(request({control: 'hold'}))).status, 404);
        for (const control of ['inactive', 'mixed', 'rotate']) {
            const response = await fixture(t)(request({control}));
            assert.equal(response.status, control === 'rotate' ? 403 : 404);
            assert.doesNotMatch(response.body, /Courtyard photos/);
        }
    });

    test('Webmail throttles rejected credentials without returning password or message data', async t => {
        const call = fixture(t);
        const invalid = request();
        invalid.form.password = 'wrong-fixture-password';
        for (let i = 0; i < 6; ++i) {
            const response = await call(invalid);
            assert.equal(response.status, 401);
            assert.equal(response.body, '{"state":"locked"}');
        }
        assert.equal((await call(request())).status, 429);
    });

    test('Webmail searches every inbox page explicitly, preserves the view and clears private search state', async t => {
        const {page, requests} = await visit(t, browser(), 390, 'dark');
        await unlock(page);
        const search = page.getByRole('searchbox');
        const entries = page.locator('#letters button');
        const active = page.locator('#active-search bdi');
        const first = requests.length;
        await page.keyboard.press('/');
        await search.pressSequentially('Edition 3');
        await page.getByText('No matches on this page').waitFor();
        assert.equal(requests.length, first);
        await search.press('Enter');
        await active.filter({hasText: 'Edition 3'}).waitFor();
        assert.equal(requests.length, first + 1);
        assert.equal(await entries.count(), 1);
        assert.ok(await page.locator('#view-label:focus').isVisible());
        await search.fill('Studio');
        await page.getByRole('button', {name: 'Clear page filter'}).press('Enter');
        assert.equal(await search.inputValue(), '');
        assert.ok(await search.evaluate(node => node === document.activeElement));
        await search.fill('nothing');
        await search.press('Escape');
        assert.equal(await entries.count(), 1);
        assert.equal(await active.innerText(), 'Edition 3');
        assert.equal(requests.length, first + 1);
        await entries.first().press('Enter');
        await page.locator('#copy').waitFor();
        await page.locator('#close-letter').press('Enter');
        assert.equal(await active.innerText(), 'Edition 3');
        await search.fill('studio');
        await page.getByRole('button', {name: 'Search all pages in Inbox'}).press('Enter');
        await active.filter({hasText: 'studio'}).waitFor();
        assert.equal(await entries.count(), 25);
        await page.locator('#older').press('Enter');
        await page.getByText('Page 2', {exact: true}).waitFor();
        assert.equal(await entries.count(), 2);
        assert.ok(await page.locator('#older').isDisabled());
        await page.locator('#newer').press('Enter');
        await page.getByText('Page 1', {exact: true}).waitFor();
        await page.locator('[data-view=unread]').press('Enter');
        await page.getByRole('heading', {name: 'Unread'}).waitFor();
        assert.equal(await entries.count(), 1);
        assert.match(await entries.first().getAttribute('aria-label'), /Order confirmation/);
        await page.locator('#reload').press('Enter');
        await page.locator('#mail:not([aria-busy])').waitFor();
        assert.equal(await entries.count(), 1);
        await page.getByRole('button', {name: 'Clear mailbox search'}).press('Enter');
        await page.locator('#active-search').waitFor({state: 'hidden'});
        assert.equal(await entries.count(), 2);
        await search.fill('álvarez');
        await search.press('Enter');
        await active.filter({hasText: 'álvarez'}).waitFor();
        assert.equal(await entries.count(), 1);
        assert.match(await entries.first().getAttribute('aria-label'), /Nora Álvarez/);
        assert.equal(page.url(), origin + route);
        await page.locator('#lock-mail').press('Enter');
        assert.ok(await search.isHidden());
        assert.equal(await page.locator('#query').inputValue(), '');
        assert.equal(await active.textContent(), '');
        assert.equal(await page.locator('#active-search').getAttribute('title'), null);
        assert.doesNotMatch(await page.locator('body').textContent(), /álvarez/i);
    });

    test('Webmail distinguishes server search refusals from empty results and keeps the last confirmed page', async t => {
        const {page} = await visit(t, browser(), 320);
        await unlock(page);
        const search = page.getByRole('searchbox');
        await search.fill('not supported');
        await search.press('Enter');
        await page.getByText(/could not search all pages/).waitFor();
        assert.ok(await page.locator('#active-search').isHidden());
        assert.equal(await search.inputValue(), 'not supported');
        await page.locator('#clear').press('Enter');
        assert.equal(await page.locator('#letters button').count(), 25);
        await search.fill('missing from every page');
        await search.press('Enter');
        await page.getByRole('heading', {name: 'No matches in Inbox'}).waitFor();
        assert.ok(await page.locator('#older').isDisabled());
        await search.press('Escape');
        await page.locator('#letters button').first().waitFor();
        assert.equal(await page.locator('#letters button').count(), 25);
        assert.equal(await page.locator('#active-search bdi').textContent(), '');
    });

    test('Webmail keeps mailbox search inside the same read-only scope, revision and limits', async t => {
        const call = fixture(t);
        const {form} = request();
        for (const search of ['a'.repeat(101), 'one\ntwo', '   ', '\u2067', ['x']]) {
            assert.equal((await call(request({form: {...form, search}}))).status, 400);
        }
        for (const value of [
            {view: ['unread']}, {password: [form.password]}, {view: 'trash'}, {validity: '4294967296'},
            {before: '28'}, {uid: '28', before: '27', validity: '1903'}, {search: 0}, {field: false},
        ]) {
            const response = await call(request({form: {...form, ...value}}));
            assert.equal(response.status, 400);
            assert.deepEqual(JSON.parse(response.body), {state: 'invalid'});
        }
        const filtered = {...form, search: 'álvarez'};
        for (const field of ['body', 'subject OR ALL', ['sender'], '']) {
            assert.equal((await call(request({form: {...filtered, field}}))).status, 400);
        }
        assert.equal((await call(request({form: {...form, field: 'sender'}}))).status, 400);
        const names = await call(request({form: {...filtered, field: 'sender'}}));
        assert.deepEqual(JSON.parse(names.body).items.map(item => item.uid), [28]);
        const subjects = await call(request({form: {...filtered, field: 'subject'}}));
        assert.deepEqual(JSON.parse(subjects.body).items, []);
        assert.equal((await call(request({form: {...filtered, uid: '28', validity: '1903'}}))).status, 400);
        assert.equal((await call(request({form: {...filtered, before: '27', validity: '10'}}))).status, 409);
        assert.equal((await call(request({form: {...filtered, address: 'elsewhere@example.invalid'}}))).status, 404);
        for (const control of ['switch', 'preview', 'hold', 'rotate']) {
            const reply = await fixture(t)(request({form: filtered, control}));
            assert.ok([403, 404].includes(reply.status));
            assert.doesNotMatch(reply.body, /Álvarez|Courtyard|fictional-inbox/i);
        }
    });

    test('Webmail navigates downloaded rows without reading and searches the displayed sender across the Inbox', async t => {
        const {page, requests} = await visit(t, browser(), 1440);
        await unlock(page);
        const search = page.getByRole('searchbox');
        const letters = page.locator('#letters button');
        const before = requests.length;
        await search.press('ArrowDown');
        const hasFocus = target => target.evaluate(node => document.activeElement === node);
        assert.ok(await hasFocus(letters.first()));
        await page.keyboard.press('End');
        assert.ok(await hasFocus(letters.last()));
        await page.keyboard.press('Home');
        await page.keyboard.press('ArrowUp');
        assert.ok(await hasFocus(search));
        await search.fill('Studio');
        const field = name => page.getByRole('radio', {name});
        assert.equal(await letters.count(), 24);
        await field('Subject').check();
        assert.equal(await letters.count(), 0);
        await field('Subject').press('ArrowLeft');
        assert.ok(await field('Sender').isChecked());
        assert.equal(await letters.count(), 24);
        assert.equal(requests.length, before);
        await search.press('Enter');
        const group = page.locator('#active-search');
        await group.waitFor();
        assert.equal(await group.locator('#match-field').innerText(), 'Sender');
        assert.equal(await letters.count(), 25);
        await page.locator('#older').press('Enter');
        await page.getByText('Page 2', {exact: true}).waitFor();
        assert.equal(await letters.count(), 2);
        await page.locator('[data-view=starred]').press('Enter');
        await page.getByRole('heading', {name: 'Starred'}).waitFor();
        assert.equal(await letters.count(), 1);
        await letters.first().press('Enter');
        await page.getByText(/Replies go to a different address/).waitFor();
        const sender = page.locator('.author bdi');
        assert.equal(await sender.innerText(), 'studio@example.invalid');
        await page.getByRole('button', {name: 'Search sender'}).press('Enter');
        await group.locator('bdi').filter({hasText:'studio@example.invalid'}).waitFor();
        assert.equal(await page.locator('#view-label').innerText(), 'Inbox');
        assert.equal(await group.locator('#match-field').innerText(), 'Sender');
        assert.equal(await letters.count(), 25);
        assert.equal(await sender.textContent(), '');
        assert.ok(await hasFocus(page.locator('#view-label')));
        await search.fill('Studio');
        await field('Subject').check();
        await search.press('Enter');
        await page.getByRole('heading', {name: 'No matches in Inbox'}).waitFor();
        assert.equal(await group.locator('#match-field').innerText(), 'Subject');
        await page.locator('#end-search').press('Enter');
        await group.waitFor({state:'hidden'});
        await search.fill('Nora');
        assert.ok(await field('Both').isChecked());
        assert.equal(await letters.count(), 1);
        assert.equal(page.url(), origin + route);
    });

    test('Webmail cancels an outstanding server search when the customer clears or revises the filter', async t => {
        const {page, call} = await visit(t, browser(), 390, 'dark');
        await unlock(page);
        const search = page.getByRole('searchbox');
        const rows = page.locator('#letters button');
        for (const action of ['clear', 'edit']) {
            let release, start;
            const waiting = new Promise(resolve => { release = resolve; });
            const requested = new Promise(resolve => { start = resolve; });
            let done;
            const finished = new Promise(resolve => { done = resolve; });
            const handler = async intercepted => {
                const form = Object.fromEntries(new URLSearchParams(intercepted.request().postData()));
                assert.equal(form.search, 'Edition 3');
                const reply = await call(request({form}));
                start();
                await waiting;
                try { await intercepted.fulfill(reply); } finally { done(); }
            };
            await page.route(origin + route, handler, {times: 1});
            await search.fill('Edition 3');
            await search.press('Enter');
            await requested;
            try {
                assert.ok(await page.locator('#mail[aria-busy=true]').isVisible());
                if (action === 'clear') await page.locator('#clear').press('Enter');
                else await search.fill('catalog');
                assert.ok(await page.locator('#mail:not([aria-busy])').isVisible());
                assert.ok(await search.evaluate(input => input === document.activeElement));
            } finally {
                release();
                await finished;
            }
            assert.ok(await page.locator('#active-search').isHidden());
            assert.equal(await rows.count(), action === 'clear' ? 25 : 1);
        }
    });

    test('Webmail opens through the email service, pages, searches locally and reads without remote content', async t => {
        const {page, requests} = await visit(t, browser(), 1440);
        await unlock(page);
        const first = page.locator('#letters button').first();
        assert.match(await first.getAttribute('aria-label'), /Unread, Nora Álvarez.*Courtyard photos/);
        assert.equal(await page.locator('#letters button').count(), 25);
        const count = requests.length;
        await page.keyboard.press('/');
        const search = page.getByRole('searchbox');
        await search.fill('missing subject');
        assert.ok(await page.getByText('No matches on this page').isVisible());
        await search.fill('álvarez');
        assert.equal(await page.locator('#letters button').count(), 1);
        assert.equal(requests.length, count);
        await first.press('Enter');
        await page.locator('#copy').waitFor();
        assert.match(await page.locator('#copy').innerText(), /courtyard at sunset/);
        assert.equal(await page.locator('article img').count(), 0);
        assert.match(await page.locator('#attachments').textContent(), /photo <img/);
        await page.keyboard.press('Escape');
        assert.ok(await first.evaluate(el => el.matches(':focus')));
        await search.fill('');
        await page.locator('#older').press('Enter');
        await page.getByText('Page 2', {exact: true}).waitFor();
        assert.equal(await page.locator('#letters button').count(), 3);
        await page.locator('#newer').press('Enter');
        await page.getByText('Page 1', {exact: true}).waitFor();
        await page.locator('[data-view=starred]').press('Enter');
        await page.getByRole('heading', {name: 'Starred'}).waitFor();
        assert.equal(await page.locator('#letters button').count(), 1);
        await first.press('Enter');
        await page.locator('#copy').waitFor();
        assert.match(await page.locator('#copy').innerText(), /A new collection/);
        assert.doesNotMatch(await page.locator('article').innerText(), /PRIVATE|outside.invalid/);
        await page.locator('#lock-mail').press('Enter');
        assert.equal(await page.locator('#letters li').count(), 0);
        assert.equal(await page.locator('#copy').textContent(), '');
        assert.equal(await page.locator('#mail-password').inputValue(), '');
    });
    test('Webmail starts a clean unsent message after an emptied reply to the same recipient', async t => {
        const {page, requests} = await visit(t, browser(), 390);
        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        const to = page.getByLabel('To', {exact: true});
        const subject = page.getByRole('dialog').getByLabel('Subject', {exact: true});
        const count = requests.length;
        const original = await to.inputValue();
        await to.fill('');
        await subject.fill('');
        await page.locator('#minimize').press('Enter');
        await page.getByRole('button', {name: 'Write draft', exact: true}).press('Enter');
        await to.fill(original);
        await subject.fill('Separate conversation');
        await page.locator('#body').fill('A different message.');
        const eml = await downloadDraft(page);
        assert.doesNotMatch(eml, /^(In-Reply-To|References):/mi);
        assert.match(eml, /^X-Unsent: 1\r\n/);
        assert.equal(requests.length, count);
    });
    test('Webmail keeps two conversations and a new message separate through minimize, escape and export', async t => {
        const {page, requests} = await visit(t, browser(), 390, 'dark');
        await unlock(page);
        const open = page.getByRole('button', {name: 'Draft reply', exact: true});
        const to = page.getByLabel('To', {exact: true});
        const subject = page.getByRole('dialog').getByLabel('Subject', {exact: true});
        const body = page.getByLabel('Message', {exact: true});
        const draft = page.locator('#composer');
        const tray = page.locator('#draft-picker');
        await page.locator('#letters button').first().press('Enter');
        await open.press('Enter');
        await body.fill('Private note for the courtyard');
        await page.keyboard.press('Escape');
        await page.getByRole('button', {name: 'Resume draft'}).waitFor();
        await page.getByRole('button', {name: 'Next message'}).press('Enter');
        await page.getByText(/Replies go to a different address/).waitFor();
        const count = requests.length;
        await open.press('Enter');
        assert.equal(await to.inputValue(), 'visits@example.invalid');
        assert.equal(await body.inputValue(), '');
        await body.fill('Ask for the schedule');
        await page.locator('#minimize').press('Enter');
        await page.getByRole('button', {name: 'Write draft'}).press('Enter');
        assert.equal(await to.inputValue(), '');
        assert.equal(await subject.inputValue(), '');
        await to.fill('visits@example.invalid');
        await subject.fill('A separate <conversation>');
        await body.fill('Separate text 日本語');
        await page.keyboard.press('Escape');
        await open.press('Enter');
        assert.equal(await body.inputValue(), 'Ask for the schedule');
        assert.ok(await page.locator('#reply-source').isVisible());
        assert.ok(await to.evaluate(el => el === document.activeElement));
        const replyFile = await downloadDraft(page);
        assert.match(replyFile, /\r\nIn-Reply-To: <note\.27@example\.invalid>\r\n/);
        assert.equal(Buffer.from(replyFile.split('\r\n\r\n')[1], 'base64').toString(), 'Ask for the schedule');
        await page.locator('#minimize').press('Enter');
        await page.getByRole('button', {name: 'Drafts (3)'}).press('Enter');
        assert.ok(await tray.isVisible());
        assert.equal(await tray.getByRole('listitem').count(), 3);
        assert.doesNotMatch(await tray.innerText(), /Separate text|Private note|Ask for the schedule/);
        assert.equal(await tray.locator('conversation').count(), 0);
        await tray.getByRole('button', {name: /A separate <conversation>/}).press('Enter');
        assert.ok(await draft.isVisible());
        assert.equal(await body.inputValue(), 'Separate text 日本語');
        const standalone = await downloadDraft(page);
        assert.doesNotMatch(standalone, /^(In-Reply-To|References):/mi);
        assert.equal(await page.locator('#draft-rows').textContent(), '');
        await page.locator('#discard').press('Enter');
        await page.getByRole('button', {name: 'Confirm discard'}).press('Enter');
        await page.getByRole('button', {name: 'Drafts (2)'}).press('Enter');
        await tray.getByRole('button', {name: /nora@example.invalid/}).press('Enter');
        assert.equal(await body.inputValue(), 'Private note for the courtyard');
        await to.fill('other@example.invalid');
        await draft.getByText(/leave out the original conversation headers/).waitFor();
        assert.doesNotMatch(await downloadDraft(page), /^(In-Reply-To|References):/mi);
        await page.locator('#minimize').press('Enter');
        assert.equal(requests.length, count);
        await page.locator('#lock-mail').press('Enter');
        await unlock(page);
        assert.ok(await page.locator('#drafts').isHidden());
        await page.locator('#compose').press('Enter');
        assert.equal(await body.inputValue(), '');
        assert.equal(await to.inputValue(), '');
    });

    test('Webmail distinguishes two replies with identical visible subjects and recipients after reordering', async t => {
        const {page} = await visit(t, browser(), 320);
        await unlock(page);
        const picker = page.getByRole('button', {name: 'Drafts (2)'});
        const rows = page.locator('#draft-rows');
        const openReply = async uid => {
            await page.getByRole('button', {name: new RegExp('Edition ' + uid + ',')}).press('Enter');
            await page.getByRole('button', {name: 'Draft reply', exact: true}).press('Enter');
        };
        const body = page.locator('#body');
        for (const uid of [22, 21]) {
            await openReply(uid);
            assert.equal(await page.locator('#to').inputValue(), 'studio@example.invalid');
            await page.locator('#subject').fill('Shared subject');
            await body.fill('Private response ' + uid);
            await page.locator('#minimize').press('Enter');
            await page.locator('#close-letter').press('Enter');
        }
        await picker.press('Enter');
        assert.match(await rows.locator('li').first().innerText(), /Draft 2/);
        await page.keyboard.press('Escape');
        await page.locator('#draft-picker').waitFor({state: 'hidden'});
        assert.ok(await picker.evaluate(el => el === document.activeElement));
        await openReply(22);
        assert.equal(await body.inputValue(), 'Private response 22');
        await page.locator('#minimize').press('Enter');
        await picker.press('Enter');
        assert.match(await rows.locator('li').first().innerText(), /Draft 1/);
        await rows.getByRole('button', {name: /Draft 2/}).press('Enter');
        assert.equal(await body.inputValue(), 'Private response 21');
        assert.match(await downloadDraft(page), /\r\nIn-Reply-To: <note\.21@example\.invalid>\r\n/);
        const discard = async () => {
            await page.locator('#discard').press('Enter');
            await page.getByRole('button', {name: 'Confirm discard'}).press('Enter');
        };
        await discard();
        await page.getByRole('button', {name: 'Resume draft'}).press('Enter');
        assert.equal(await body.inputValue(), 'Private response 22');
        assert.match(await downloadDraft(page), /\r\nIn-Reply-To: <note\.22@example\.invalid>\r\n/);
        await discard();
        assert.ok(await page.locator('#compose').evaluate(el => el === document.activeElement));
        assert.ok(await page.locator('#drafts').isHidden());
    });

    test('Webmail lets a writer consult the open original without copying it into the reply or another draft', async t => {
        const {page, requests} = await visit(t, browser(), 320, 'dark');
        await unlock(page);
        const letter = uid => page.getByRole('button', {name: new RegExp('Edition ' + uid + ',')});
        const reply = page.getByRole('button', {name: 'Draft reply', exact: true});
        await letter(20).press('Enter');
        await reply.press('Enter');
        const open = page.getByRole('button', {name: 'Review original'});
        const original = page.locator('#original-text');
        const body = page.locator('#body');
        const count = requests.length;
        await body.fill('Yes, please send both proofs.');
        await open.press('Enter');
        assert.equal(await open.getAttribute('aria-expanded'), 'true');
        assert.equal(await original.textContent(), await page.locator('#copy').textContent());
        assert.match(await original.textContent(), /revised <img src=outside>/);
        assert.doesNotMatch(await original.textContent(), /Omitted final sentence/);
        assert.ok(await page.locator('#original-limit').isVisible());
        assert.equal(await original.locator('img').count(), 0);
        await page.keyboard.press('Tab');
        assert.ok(await original.evaluate(el => document.activeElement === el && el.scrollHeight > el.clientHeight));
        await page.keyboard.press('Tab');
        assert.ok(await body.evaluate(el => document.activeElement === el));
        assert.ok(await page.locator('#composer').evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        const file = await downloadDraft(page);
        assert.match(file, /\r\nIn-Reply-To: <note\.20@example\.invalid>\r\n/);
        assert.equal(Buffer.from(file.split('\r\n\r\n')[1], 'base64').toString(), 'Yes, please send both proofs.');
        const to = page.locator('#to');
        await to.fill('someone@example.invalid');
        assert.equal(await original.textContent(), '');
        assert.ok(await open.isHidden());
        await to.fill('studio@example.invalid');
        assert.equal(await open.getAttribute('aria-expanded'), 'false');
        await open.press('Enter');
        await page.locator('#minimize').press('Enter');
        assert.equal(await original.textContent(), '');
        assert.equal(requests.length, count);
        await page.locator('#close-letter').press('Enter');
        await letter(21).press('Enter');
        await reply.waitFor();
        await page.getByRole('button', {name: 'Resume draft'}).press('Enter');
        assert.equal(await body.inputValue(), 'Yes, please send both proofs.');
        assert.ok(await open.isHidden(), 'a different message from the same sender must stay out');
        await page.locator('#minimize').press('Enter');
        await page.locator('#close-letter').press('Enter');
        await letter(20).press('Enter');
        await reply.press('Enter');
        await open.press('Enter');
        assert.match(await original.textContent(), /first proof/);
        await page.keyboard.press('Escape');
        assert.equal(await original.textContent(), '');
        await page.locator('#lock-mail').press('Enter');
        assert.equal(await page.locator('#copy').textContent(), '');
        assert.equal(await body.inputValue(), '');
    });

    test('Webmail Cc protects an original conversation and exports only the addresses typed into this draft', async t => {
        const {page, requests} = await visit(t, browser(), 390, 'dark');
        await unlock(page);
        await page.getByRole('button', {name: /Edition 20,/}).press('Enter');
        const reply = page.getByRole('button', {name: 'Draft reply', exact: true});
        await reply.press('Enter');
        const before = requests.length;
        const original = page.locator('#original-text');
        const note = page.getByRole('button', {name: 'Review original'});
        await note.press('Enter');
        assert.match(await original.textContent(), /first proof/);
        const body = page.getByLabel('Message', {exact: true});
        await body.fill('A new invitation for Saturday.');
        const add = page.getByRole('button', {name: 'Add Cc', exact: true});
        await add.press('Enter');
        const cc = page.getByLabel('Cc 1', {exact: true});
        assert.ok(await cc.evaluate(el => el === document.activeElement));
        assert.equal(await cc.inputValue(), '');
        assert.ok(await note.isHidden());
        assert.equal(await original.textContent(), '');
        assert.match(await page.locator('#reply-source').textContent(), /leave out the original/);
        const remove = page.getByRole('button', {name: 'Remove Cc 1'});
        await remove.press('Enter');
        assert.ok(await add.evaluate(el => el === document.activeElement));
        assert.equal(await note.getAttribute('aria-expanded'), 'false');
        assert.match(await downloadDraft(page), /\r\nIn-Reply-To: <note\.20@example\.invalid>\r\n/);

        await add.press('Enter');
        await cc.fill('host+studio@example.invalid');
        await page.getByRole('button', {name: 'Add another Cc'}).press('Enter');
        await page.getByLabel('Cc 2', {exact: true}).fill('guest@example.invalid');
        assert.deepEqual(await page.locator('#address-review dd').allTextContents(),
            ['studio@example.invalid', 'host+studio@example.invalid', 'guest@example.invalid']);
        const file = await downloadDraft(page);
        assert.match(file, /^X-Unsent: 1\r\n/);
        assert.match(file, /\r\nTo: studio@example\.invalid\r\nCc: host\+studio@example\.invalid,\r\n guest@example\.invalid\r\nSubject: /);
        assert.equal((file.match(/^Cc:/gm) || []).length, 1);
        // Parse the file independently, including the folded second address.
        const parsed = spawnSync('/usr/bin/python3', ['-c', [
            'import email, email.policy, json, sys',
            'message = email.message_from_bytes(sys.stdin.buffer.read(), policy=email.policy.default)',
            'assert not message.defects and not message["Cc"].defects',
            'print(json.dumps([a.addr_spec for a in message["Cc"].addresses]))',
        ].join('\n')], {input: file, encoding: 'utf8'});
        assert.equal(parsed.status, 0, parsed.stderr);
        assert.deepEqual(JSON.parse(parsed.stdout), ['host+studio@example.invalid', 'guest@example.invalid']);
        assert.doesNotMatch(file, /^(In-Reply-To|References|Bcc):|note\.20|first proof/im);
        assert.equal(Buffer.from(file.split('\r\n\r\n')[1], 'base64').toString(), 'A new invitation for Saturday.');
        await page.keyboard.press('Escape');
        assert.equal(await cc.count(), 0);
        assert.equal(await page.locator('#address-review dd').count(), 0);
        // A widened audience is a separate draft, even on the original message.
        await reply.press('Enter');
        assert.equal(await body.inputValue(), '');
        assert.equal(await cc.count(), 0);
        await page.keyboard.press('Escape');
        const rows = page.locator('#draft-rows button');
        await page.locator('#drafts').press('Enter');
        await rows.filter({hasText: 'Cc (2)'}).press('Enter');
        assert.equal(await body.inputValue(), 'A new invitation for Saturday.');
        assert.equal(await cc.inputValue(), 'host+studio@example.invalid');
        assert.ok(await note.isHidden());
        await remove.press('Enter');
        assert.ok(await cc.evaluate(el => el === document.activeElement));
        assert.equal(await cc.inputValue(), 'guest@example.invalid');
        await remove.press('Enter');
        assert.doesNotMatch(await downloadDraft(page), /^(Cc|In-Reply-To|References):/im);
        assert.equal(requests.length, before);
    });

    test('Webmail Cc shows the first invalid or repeated address and keeps the draft on the device', async t => {
        const {page, requests} = await visit(t, browser(), 1280);
        await unlock(page);
        const before = requests.length;
        let downloads = 0;
        page.on('download', () => downloads++);
        await page.locator('#compose').press('Enter');
        const to = page.locator('#to');
        await to.fill('aria@example.invalid');
        await page.locator('#body').fill('Invitation and agenda');
        await page.locator('#add-cc').press('Enter');
        const copy = page.locator('#cc-1');
        const save = page.getByRole('button', {name: 'Download draft'});
        for (const [text, reason] of [
            ['', /one email address/],
            ['two@example.invalid, person@example.invalid', /one email address/],
            ['ARIA@EXAMPLE.INVALID', /already listed/],
            ['a'.repeat(249) + '@long.example.invalid', /254 characters/],
        ]) {
            await copy.fill(text);
            await save.press('Enter');
            assert.equal(await copy.getAttribute('aria-invalid'), 'true');
            assert.ok(await copy.evaluate(el => document.activeElement === el));
            assert.match(await page.locator('#address-error').textContent(), reason);
            assert.equal(await page.locator('#body').inputValue(), 'Invitation and agenda');
        }
        await copy.fill('guest@example.invalid');
        assert.equal(await copy.getAttribute('aria-invalid'), null);
        await page.locator('#add-cc').press('Enter');
        const second = page.locator('#cc-2');
        await second.fill('Guest@example.invalid');
        await save.press('Enter');
        assert.ok(await second.evaluate(el => el === document.activeElement));
        assert.match(await page.locator('#address-error').textContent(), /^Cc 2.*already listed/);
        assert.equal(downloads, 0);
        await second.fill('desk@example.invalid');
        await page.getByRole('button', {name: 'Edit recipients'}).press('Enter');
        assert.ok(await to.evaluate(el => el === document.activeElement));
        const file = await downloadDraft(page);
        assert.match(file, /Cc: guest@example\.invalid,\r\n desk@example\.invalid\r\n/);
        assert.equal(downloads, 1);
        assert.equal(requests.length, before);
    });

    test('Webmail Cc keeps addresses readable with enlarged text and clears every copy on discard and lock', async t => {
        const {page, requests} = await visit(t, browser(), 320, 'dark');
        await unlock(page);
        const before = requests.length;
        const compose = page.locator('#compose');
        const add = page.locator('#add-cc');
        await compose.press('Enter');
        const long = 'b'.repeat(58) + '@' + 'a'.repeat(60) + '.example.invalid';
        const copies = [long, 'editor@example.invalid', 'press@example.invalid', 'team@example.invalid', 'cohost@example.invalid'];
        for (const [index, value] of copies.entries()) {
            await add.press('Enter');
            await page.getByLabel('Cc ' + (index + 1), {exact: true}).fill(value);
        }
        assert.ok(await add.isHidden());
        await page.keyboard.press('Escape');
        await page.locator('#drafts').press('Enter');
        assert.deepEqual(await page.locator('#cc-rows input').evaluateAll(inputs => inputs.map(input => input.value)), copies);
        for (const [width, scale] of [[320, 1], [320, 2], [390, 2], [768, 1], [768, 2], [1440, 1], [1440, 2]]) {
            await page.setViewportSize({width, height: 820});
            await page.evaluate(size => document.documentElement.style.fontSize = size + '%', scale * 100);
            const spill = await page.evaluate(() => Array.from(document.querySelectorAll(
                '#composer, #recipients, .address-row, #address-review, #address-review dd, #composer button'
            )).filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1).map(el => el.id || el.tagName));
            assert.deepEqual(spill, [], 'overflow at ' + width + ' × ' + scale);
        }
        assert.equal(await page.locator('#address-review dd').nth(1).textContent(), long);
        const discard = page.locator('#discard');
        await discard.press('Enter');
        await page.getByRole('button', {name: 'Confirm discard'}).press('Enter');
        assert.ok(await page.locator('#drafts').isHidden());
        await compose.press('Enter');
        assert.equal(await page.locator('#cc-rows input').count(), 0);
        await add.press('Enter');
        await page.locator('#cc-1').fill(long);
        await page.keyboard.press('Escape');
        await page.locator('#lock-mail').press('Enter');
        assert.equal(await page.locator('#address-review dd').count(), 0);
        assert.equal(await page.locator('#draft-rows li').count(), 0);
        assert.ok(await page.locator('#drafts').isHidden());
        assert.equal(requests.length, before);
        assert.deepEqual(await page.evaluate(() => [localStorage.length, sessionStorage.length]), [0, 0]);
    });

    test('Webmail warns about unsaved drafts without extending the idle limit or changing keyboard focus', async t => {
        const {page, requests} = await visit(t, browser(), 320, 'dark');
        await page.clock.install();
        await unlock(page);
        const count = requests.length;
        const warning = page.locator('#draft-warning');
        await page.clock.fastForward(545000);
        assert.equal(await warning.count(), 0, 'no reminder for an empty mailbox workspace');
        await page.locator('#compose').press('Enter');
        await page.locator('#add-cc').press('Enter');
        const cc = page.locator('#cc-1');
        await cc.fill('guest@example.invalid');
        const message = page.locator('#body');
        await message.fill('A private invitation');
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await page.clock.fastForward(530000);
        assert.equal(await warning.count(), 0);
        await page.clock.fastForward(15000);
        assert.ok(await page.locator('#composer [role=alert]#draft-warning').isVisible());
        assert.match(await warning.textContent(), /clears drafts/);
        assert.ok(await warning.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        assert.ok(await message.evaluate(el => el === document.activeElement));
        await page.keyboard.press('Shift');
        assert.equal(await warning.count(), 0);
        await page.clock.fastForward(61000);
        assert.equal(await message.inputValue(), 'A private invitation');
        await page.keyboard.press('Escape');
        await page.clock.fastForward(545000);
        assert.ok(await page.locator('#workspace #draft-warning').isVisible());
        await warning.click();
        assert.equal(await warning.count(), 0);
        await page.clock.fastForward(61000);
        assert.ok(await page.locator('#drafts').isVisible());
        await page.locator('#drafts').press('Enter');
        assert.equal(await cc.inputValue(), 'guest@example.invalid');
        await page.clock.fastForward(545000);
        assert.ok(await warning.isVisible());
        await page.clock.fastForward(56000);
        assert.ok(await page.locator('#unlock').isVisible());
        assert.equal(await message.inputValue(), '');
        assert.equal(await cc.count(), 0);
        assert.equal(await warning.count(), 0);
        assert.equal(requests.length, count);
    });

    test('Webmail bounds drafts without evicting older work and clears the picker on inactivity', async t => {
        const {page, requests} = await visit(t, browser(), 1440);
        await page.clock.install();
        await unlock(page);
        const count = requests.length;
        const tray = page.locator('#draft-picker');
        for (let i = 0; i < 5; i++) {
            await page.locator('#compose').press('Enter');
            await page.locator('#subject').fill('Separate subject ' + i + ' ' + 'W'.repeat(180));
            await page.locator('#body').fill('Message number ' + i);
            await page.locator('#minimize').press('Enter');
        }
        await page.locator('#compose').press('Enter');
        assert.ok(await page.locator('#draft-limit').isVisible());
        assert.equal(await tray.getByRole('listitem').count(), 5);
        assert.equal(await tray.getAttribute('aria-describedby'), 'draft-limit draft-help');
        assert.ok(await page.locator('#draft-limit').evaluate(el => el === document.activeElement));
        await page.keyboard.press('Tab');
        assert.ok(await tray.getByRole('listitem').first().getByRole('button').evaluate(el => el === document.activeElement));
        for (const [width, scale] of [[1440, 1], [768, 2], [390, 1], [320, 2]]) {
            await page.setViewportSize({width, height: 800});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale * 100 + '%', scale);
            assert.ok(await tray.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
                [...el.querySelectorAll('button')].every(button => button.getBoundingClientRect().height >= 44 &&
                    button.scrollWidth <= button.clientWidth + 1)));
        }
        await tray.getByRole('button', {name: /Separate subject 0/}).press('Enter');
        assert.equal(await page.locator('#body').inputValue(), 'Message number 0');
        await page.locator('#minimize').press('Enter');
        await page.getByRole('button', {name: 'Drafts (5)'}).press('Enter');
        assert.equal(await tray.getAttribute('aria-describedby'), 'draft-help');
        assert.ok(await tray.getByRole('listitem').first().getByRole('button').evaluate(el => {
            const row = el.getBoundingClientRect();
            const bounds = el.closest('dialog').getBoundingClientRect();
            return el === document.activeElement && row.top >= bounds.top && row.bottom <= bounds.bottom &&
                bounds.width >= innerWidth - 24;
        }));
        await page.keyboard.press('Escape');
        await tray.waitFor({state: 'hidden'});
        assert.equal(await page.locator('#draft-rows').textContent(), '');
        await page.locator('#drafts').press('Enter');
        await page.clock.fastForward(600001);
        await page.getByText(/Locked after 10 minutes/).waitFor();
        assert.equal(await page.locator('dialog[open], #draft-rows li').count(), 0);
        assert.equal(await page.locator('#body').inputValue(), '');
        assert.doesNotMatch(await page.locator('body').textContent(), /Separate subject|Message number/);
        assert.equal(requests.length, count);
    });

    test('Webmail steps through filtered rows and calls out different or ambiguous reply recipients', async t => {
        const {page} = await visit(t, browser(), 320);
        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        await page.locator('#copy').waitFor();
        const previous = page.getByRole('button', {name: 'Previous message'});
        const next = page.getByRole('button', {name: 'Next message'});
        assert.ok(await previous.isDisabled());
        await next.press('Enter');
        await page.getByText(/Replies go to a different address/).waitFor();
        assert.equal(await page.locator('#sequence').textContent(), '2 of 25');
        assert.match(await page.locator('#reply-note').textContent(), /visits@example\.invalid/);
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        const recipient = page.getByLabel('To', {exact: true});
        assert.equal(await recipient.inputValue(), 'visits@example.invalid');
        assert.ok(await recipient.evaluate(el => document.activeElement === el));
        assert.ok(await page.locator('#reply-source').isVisible());
        await page.locator('#add-cc').press('Enter');
        const warning = await page.locator('#reply-source').textContent();
        assert.match(warning, /different address/);
        assert.match(warning, /leave out the original/);
        await page.locator('#discard').press('Enter');
        await page.getByRole('button', {name: 'Confirm discard'}).press('Enter');
        await next.press('Enter');
        await page.getByText(/check the reply addresses/).waitFor();
        assert.ok(await page.locator('#reply').isHidden());
        await page.keyboard.press('Escape');
        await page.locator('[data-view=unread]').press('Enter');
        await page.getByRole('heading', {name: 'Unread'}).waitFor();
        await page.locator('#letters button').first().press('Enter');
        await page.locator('#copy').waitFor();
        await next.press('Enter');
        await page.getByText(/check the reply addresses/).waitFor();
        assert.equal(await page.locator('#sequence').textContent(), '2 of 2');
        assert.ok(await next.isDisabled());
        await previous.press('Enter');
        await page.getByRole('heading', {name: /Courtyard photos/}).waitFor();
        await page.keyboard.press('Escape');
        assert.ok(await page.locator('#letters button').first().evaluate(el => el === document.activeElement));
    });

    test('Webmail continues reading past 25 in either direction and keeps a page filter local', async t => {
        const {page, requests} = await visit(t, browser(), 320, 'dark');
        const reads = [];
        page.on('request', req => {
            if (req.method() !== 'POST') return;
            const params = new URLSearchParams(req.postData());
            reads.push(['before', 'uid', 'validity'].map(key => params.get(key)));
        });
        await unlock(page);
        const letters = page.locator('#letters button');
        const last = letters.last();
        await last.press('Enter');
        const here = subject => page.getByRole('heading', {name: subject, exact: true}).waitFor();
        await here('Edition 4');
        const next = page.getByRole('button', {name: 'Next message'});
        const previous = page.getByRole('button', {name: 'Previous message'});
        assert.equal(await next.getAttribute('aria-description'), 'Opens page 2');
        assert.equal(await page.locator('#sequence').innerText(), '25 of 25');
        const count = reads.length;
        await next.press('Enter');
        await here('Edition 3');
        assert.equal(await page.locator('#reader-page').innerText(), 'Page 2');
        assert.equal(await page.locator('#sequence').innerText(), '1 of 3');
        assert.equal(await previous.getAttribute('aria-description'), 'Opens page 1');
        await previous.press('Enter');
        await here('Edition 4');
        assert.deepEqual(reads.slice(count), [
            ['4', null, '1903'], [null, '3', '1903'], ['0', null, '1903'], [null, '4', '1903'],
        ]);
        await page.keyboard.press('Escape');
        assert.equal(await letters.count(), 25);
        assert.ok(await last.evaluate(el => el.matches(':focus')));
        const local = requests.length;
        await page.getByRole('searchbox').fill('Edition 4');
        assert.equal(await letters.count(), 1);
        assert.equal(requests.length, local);
        await last.press('Enter');
        await here('Edition 4');
        assert.ok(await next.isDisabled());
        assert.ok(await previous.isDisabled());
        assert.equal(await next.getAttribute('aria-description'), null);
        assert.equal(await page.locator('#reader-page').innerText(), 'Filtered');
        assert.equal(requests.length, local + 1);
    });

    test('Webmail returns from a sender to an exact message with both filters and the draft intact', async t => {
        const {page} = await visit(t, browser(), 390);
        const terms = [];
        page.on('request', req => {
            if (req.method() === 'POST') terms.push(new URLSearchParams(req.postData()).get('search'));
        });
        await unlock(page);
        const search = page.getByRole('searchbox');
        await search.fill('Studio');
        await page.getByRole('radio', {name: 'Sender'}).check();
        await search.press('Enter');
        await page.locator('#active-search bdi').filter({hasText: 'Studio'}).waitFor();
        await page.locator('#older').press('Enter');
        await page.getByText('Page 2', {exact: true}).waitFor();
        await search.fill('Edition 1');
        await page.getByRole('radio', {name: 'Subject'}).check();
        const first = page.locator('#letters button').first();
        await first.press('Enter');
        const subject = page.getByRole('heading', {name: 'Edition 1', exact: true});
        await subject.waitFor();
        await page.locator('#reply').press('Enter');
        await page.locator('#body').fill('New studio proofs');
        await page.keyboard.press('Escape');
        await page.locator('#search-sender').press('Enter');
        const restore = page.getByRole('button', {name: /Return to message.*Inbox.*Page 2/});
        await restore.waitFor();
        assert.equal(await page.locator('#active-search bdi').textContent(), 'studio@example.invalid');
        await first.press('Enter');
        await page.getByRole('heading', {name: 'Your winter catalog'}).waitFor();
        await page.keyboard.press('Escape');
        await restore.press('Enter');
        await subject.waitFor();
        assert.ok(await restore.isHidden());
        assert.equal(await page.locator('#sequence').innerText(), '1 of 1');
        assert.equal(terms.at(-2), 'Studio');
        assert.ok(!terms.includes('Edition 1'), 'The local page filter must stay in the tab');
        await page.locator('#reply').press('Enter');
        assert.equal(await page.locator('#body').inputValue(), 'New studio proofs');
        await page.keyboard.press('Escape');
        await page.locator('#close-letter').press('Enter');
        assert.equal(await search.inputValue(), 'Edition 1');
        assert.ok(await page.getByRole('radio', {name: 'Subject'}).isChecked());
        assert.equal(await page.locator('#active-search bdi').textContent(), 'Studio');
        assert.equal(await page.locator('#match-field').innerText(), 'Sender');
        assert.equal(await page.locator('.pager span').innerText(), 'Page 2');
        assert.equal(page.url(), origin + route);
    });

    test('Webmail checks the prior boundary and refuses to substitute a different message on return', async t => {
        const {page, requests} = await visit(t, browser(), 1440);
        await unlock(page);
        await page.locator('#older').press('Enter');
        await page.getByText('Page 2', {exact: true}).waitFor();
        await page.locator('#letters button').first().press('Enter');
        const heading = page.getByRole('heading', {name: 'Edition 3', exact: true});
        await heading.waitFor();
        const changed = page.getByText(/inbox changed/i);
        const shifted = async (validity, uid) => {
            await page.route(origin + route, intercepted => intercepted.fulfill({json: {
                state: 'ok', validity, older: 0,
                items: [{uid, name: 'Studio', subject: 'Edition 3', from: 'studio@example.invalid'}],
            }}), {times: 1});
        };
        const count = requests.length;
        await shifted(1903, 5);
        await page.locator('#prev-letter').press('Enter');
        await changed.waitFor();
        assert.ok(await heading.isVisible());
        assert.equal(await page.locator('#reader-page').innerText(), 'Page 2');
        assert.equal(requests.length, count);
        await page.locator('#search-sender').press('Enter');
        const restore = page.locator('#return-message');
        await restore.waitFor();
        const found = requests.length;
        for (const [validity, uid] of [[1903, 7], [1904, 3]]) {
            await shifted(validity, uid);
            const response = page.waitForResponse(origin + route);
            await restore.press('Enter');
            await response;
            await page.locator('#mail:not([aria-busy])').waitFor();
            assert.ok(await changed.isVisible());
            assert.ok(await restore.isVisible());
            assert.equal(await page.locator('#active-search bdi').textContent(), 'studio@example.invalid');
            assert.equal(await page.locator('#letters button').count(), 25);
            assert.equal(await page.locator('#copy').textContent(), '');
            assert.equal(requests.length, found, 'No body request for a different UID or mailbox');
        }
        await page.locator('#end-search').press('Enter');
        await restore.waitFor({state: 'hidden'});
        assert.equal(await restore.locator('small').textContent(), '');
    });

    test('Webmail recovers a failed read and distinguishes a vanished message in mailbox results', async t => {
        const {page} = await visit(t, browser(), 768);
        await unlock(page);
        const search = page.getByRole('searchbox');
        await search.fill('studio');
        await search.press('Enter');
        await page.locator('#active-search').waitFor();
        const last = page.locator('#letters button').last();
        await page.route(origin + route, intercepted => intercepted.fulfill({
            status: 503, contentType: 'text/html', body: 'Service unavailable',
        }), {times: 1});
        await last.press('Enter');
        await page.getByText(/temporarily unavailable/i).waitFor();
        await page.getByRole('button', {name: 'Try again'}).press('Enter');
        await page.getByRole('heading', {name: 'Edition 3', exact: true}).waitFor();
        assert.ok(await page.locator('#try-message').isHidden());
        await page.locator('#next-letter').press('Enter');
        await page.getByText(/inbox changed/i).waitFor();
        assert.equal(await page.locator('#sequence').innerText(), '1 of 2');
        assert.equal(await page.locator('#copy').textContent(), '');
        await page.getByRole('button', {name: 'Refresh list'}).press('Enter');
        await page.getByText('Page 1', {exact: true}).waitFor();
        assert.ok(await page.locator('#view-label').evaluate(el => el.matches(':focus')));
        assert.equal(await page.locator('#active-search bdi').textContent(), 'studio');
        assert.equal(await page.locator('#letters button').count(), 25);
    });

    test('Webmail cancels a pending turn on Back and clears a return point on lost access', async t => {
        const {page, call} = await visit(t, browser(), 390, 'dark');
        await unlock(page);
        const last = page.locator('#letters button').last();
        await last.press('Enter');
        const here = page.getByRole('heading', {name: 'Edition 4', exact: true});
        await here.waitFor();
        let release;
        const gate = new Promise(resolve => { release = resolve; });
        await page.route(origin + route, async intercepted => {
            const params = Object.fromEntries(new URLSearchParams(intercepted.request().postData()));
            const reply = await call(request({form: params}));
            await gate;
            await intercepted.fulfill(reply);
        }, {times: 1});
        try {
            const [turn] = await Promise.all([
                page.waitForRequest(origin + route),
                page.locator('#next-letter').press('Enter'),
            ]);
            assert.equal(new URLSearchParams(turn.postData()).get('before'), '4');
            await page.keyboard.press('Escape');
            assert.ok(await last.evaluate(el => el.matches(':focus')));
        } finally {
            release();
        }
        await last.press('Enter');
        await here.waitFor();
        assert.equal(await page.locator('#reader-page').innerText(), 'Page 1');
        await page.locator('#search-sender').press('Enter');
        const restore = page.locator('#return-message');
        await restore.waitFor();
        await call({path: route, method: 'GET', control: 'hold'});
        await restore.press('Enter');
        await page.getByText(/Mailbox access changed/).waitFor();
        assert.equal(await page.locator('#letters li').count(), 0);
        assert.equal(await page.locator('#copy').textContent(), '');
        assert.equal(await page.locator('#active-search bdi').textContent(), '');
        assert.equal(await restore.locator('small').textContent(), '');
        assert.ok(await restore.evaluate(el => el.hidden));
    });

    test('Webmail finds literal text in a long message locally and forgets it on close, Next and Lock', async t => {
        const {page, requests} = await visit(t, browser(), 390, 'dark');
        await unlock(page);
        await page.getByRole('button', {name: /Edition 20,/}).press('Enter');
        const body = page.locator('#copy');
        await body.waitFor();
        const plain = await body.textContent();
        assert.equal([...plain].length, 64000);
        assert.ok(await page.locator('#shortened').isVisible());
        const initialCount = requests.length;
        const open = page.getByRole('button', {name: 'Find in message', exact: true});
        const field = page.getByRole('searchbox', {name: 'Find in message'});
        const counter = page.locator('#find-count');
        const mark = body.locator('mark');
        await open.press('Enter');
        assert.ok(await field.evaluate(el => el.matches(':focus')));
        await field.fill('Crème [5');
        await page.keyboard.press('/');
        await page.keyboard.type('7]');
        assert.equal(await field.inputValue(), 'Crème [5/7]');
        assert.equal(await counter.innerText(), '1 of 2');
        assert.equal(await mark.innerText(), 'Crème [5/7]');
        await field.press('Enter');
        assert.equal(await counter.innerText(), '2 of 2');
        assert.equal(await mark.innerText(), 'CRÈME [5/7]');
        await page.waitForFunction(() => {
            const target = document.querySelector('#copy mark').getBoundingClientRect();
            return target.top >= document.querySelector('#message-find').getBoundingClientRect().bottom
                && target.bottom <= innerHeight;
        });
        await field.press('Shift+Enter');
        assert.equal(await counter.innerText(), '1 of 2');
        await field.fill('<img src=outside>');
        assert.equal(await mark.textContent(), '<img src=outside>');
        assert.equal(await body.locator('img').count(), 0);
        await field.fill('Omitted final sentence');
        assert.equal(await counter.innerText(), 'No matches');
        assert.ok(await page.locator('#next-match').isDisabled());
        await field.fill('x');
        assert.equal(await mark.count(), 1);
        assert.equal(await body.textContent(), plain);
        await field.press('Escape');
        assert.ok(await open.evaluate(el => el.matches(':focus')));
        assert.equal(await mark.count(), 0);
        assert.equal(await body.textContent(), plain);
        assert.equal(await page.locator('#find-words').inputValue(), '');
        assert.equal(requests.length, initialCount);
        await open.press('Enter');
        await field.fill('Crème');
        await page.locator('#next-letter').press('Enter');
        await page.getByRole('heading', {name: 'Edition 19', exact: true}).waitFor();
        assert.equal(await page.locator('#find-words').inputValue(), '');
        assert.equal(await counter.textContent(), '');
        await open.press('Enter');
        await field.fill('photographs');
        await page.locator('#lock-mail').press('Enter');
        assert.equal(await page.locator('#find-words').inputValue(), '');
        assert.equal(await body.textContent(), '');
        assert.equal(await counter.textContent(), '');
        assert.equal(page.url(), origin + route);
    });

    test('Webmail shows bounded To and Cc details for a single message without changing reply targets', async t => {
        const {page, call, requests} = await visit(t, browser(), 320);
        const headers = await call(request());
        assert.equal(headers.status, 200);
        assert.doesNotMatch(headers.body, /team@example|partners@example|hidden-recipient|private-envelope/);
        const read = uid => call(request({form: {...request().form, uid, validity: 1903}}));
        const detail = await read(28);
        assert.equal(detail.status, 200);
        assert.doesNotMatch(detail.body, /hidden-recipient|private-envelope|NEVER-RETURN-ATTACHMENT/);
        const message = JSON.parse(detail.body).message;
        assert.deepEqual(message.to, {addresses: [address, 'team@example.invalid'], incomplete: false});
        assert.deepEqual(message.cc, {addresses: ['partners@example.invalid'], incomplete: false});
        const hidden = JSON.parse((await read(18)).body).message;
        assert.deepEqual(hidden.to, {addresses: [], incomplete: false});
        assert.deepEqual(hidden.cc, {addresses: [], incomplete: true});

        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        const details = page.locator('#message-info');
        const open = details.locator('summary');
        await open.waitFor();
        const count = requests.length;
        await open.press('Enter');
        const rows = details.locator('dl');
        assert.match(await rows.innerText(), /team@example\.invalid/);
        assert.match(await rows.innerText(), /partners@example\.invalid/);
        assert.equal(await rows.locator('a, img, button').count(), 0);
        assert.equal(requests.length, count);
        await page.locator('#reply').press('Enter');
        assert.equal(await page.locator('#to').inputValue(), 'nora@example.invalid');
        await page.keyboard.press('Escape');
        await page.locator('#next-letter').press('Enter');
        await page.getByRole('heading', {name: 'Your winter catalog'}).waitFor();
        assert.ok(!await details.evaluate(el => el.open));
        assert.doesNotMatch(await rows.textContent(), /team@example|partners@example/);
        await open.press('Enter');
        assert.match(await rows.innerText(), /visits@example\.invalid/);
        await page.keyboard.press('Escape');
        await page.getByRole('button', {name: /Edition 19,/}).press('Enter');
        await page.getByRole('heading', {name: 'Edition 19', exact: true}).waitFor();
        assert.ok(!await details.evaluate(el => el.open));
        await open.press('Enter');
        await rows.waitFor();
        assert.match(await rows.innerText(), /review7@example\.invalid/);
        assert.doesNotMatch(await rows.innerText(), /review8@example/);
        assert.match(await rows.innerText(), /More addresses not shown/);
        await page.locator('#lock-mail').press('Enter');
        assert.equal(await rows.textContent(), '');
        assert.ok(!await details.evaluate(el => el.open));
    });

    test('Webmail offers recovery inside the phone reader when the next page is unavailable', async t => {
        const {page} = await visit(t, browser(), 320);
        await unlock(page);
        await page.locator('#letters button').last().press('Enter');
        const at = subject => page.getByRole('heading', {name: subject, exact: true}).waitFor();
        await at('Edition 4');
        await page.route(origin + route, r => r.fulfill({status: 503, json: {state: 'offline'}}), {times: 1});
        await page.locator('#next-letter').press('Enter');
        await page.getByText(/temporarily unavailable/).waitFor();
        assert.ok(await page.locator('#messages').isHidden());
        await at('Edition 4');
        await page.getByRole('button', {name: 'Try again'}).press('Enter');
        await at('Edition 3');
        assert.equal(await page.locator('#sequence').innerText(), '1 of 3');
        assert.ok(await page.locator('#try-message').isHidden());
        await page.route(origin + route, r => r.fulfill({status: 409, json: {state: 'changed'}}), {times: 1});
        await page.locator('#prev-letter').press('Enter');
        await page.getByText(/inbox changed/i).waitFor();
        await at('Edition 3');
        assert.ok(await page.locator('#messages').isHidden());
        await page.getByRole('button', {name: 'Refresh list'}).press('Enter');
        await page.getByText('Page 1', {exact: true}).waitFor();
        assert.equal(await page.locator('#letters button').count(), 25);
        assert.ok(await page.locator('#view-label').evaluate(el => el.matches(':focus')));
        assert.equal(await page.locator('#copy').textContent(), '');
    });

    test('Webmail keeps the mailbox settings exit without asking for a password when scripts are unavailable', async t => {
        const {page, requests} = await visit(t, browser(), 320, 'dark', false);
        assert.ok(await page.getByText(/JavaScript is required/).isVisible());
        assert.equal(await page.getByRole('link', {name: 'Mailbox settings'}).getAttribute('href'), '/services/11?mailbox_reference=31#mailbox-address-31');
        assert.ok(await page.locator('#mail-password').isHidden());
        assert.equal(requests.length, 2);
    });

    test('Webmail preserves draft text on mobile, exports an unsent MIME message and clears the tab when locked', async t => {
        const {page, requests} = await visit(t, browser(), 320, 'dark');
        await unlock(page);
        const fits = async width => {
            const sizes = await page.evaluate(() => {
                const widths = [document.documentElement, ...document.querySelectorAll('main, nav, #messages, #reading, dialog, .tools, .pager, .actions')];
                return widths.filter(node => node.clientWidth && node.scrollWidth > node.clientWidth + 1)
                    .map(node => [node.id || node.tagName, node.scrollWidth, node.clientWidth]);
            });
            assert.deepEqual(sizes, [], 'overflow at ' + width + ': ' + JSON.stringify(sizes));
        };
        const first = page.locator('#letters button').first();
        for (const [width, text] of [[320, 1], [320, 2], [390, 2], [768, 1], [1200, 2], [1440, 1], [1440, 2]]) {
            await page.setViewportSize({width, height: 920});
            await page.evaluate(scale => document.documentElement.style.fontSize = 100 * scale + '%', text);
            await fits(width);
            await first.press('Enter');
            await page.locator('#copy').waitFor();
            await fits(width);
            await page.locator('#close-letter').press('Enter');
        }
        await page.setViewportSize({width: 320, height: 680});
        await first.press('Enter');
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        const dialog = page.getByRole('dialog');
        const body = dialog.getByLabel('Message', {exact: true});
        assert.equal(await dialog.getByLabel('To', {exact: true}).inputValue(), 'nora@example.invalid');
        assert.match(await dialog.getByLabel('Subject').inputValue(), /^Re: Courtyard/);
        await fits(320);
        const count = requests.length;
        await body.fill('Our meeting starts at noon. 日本語');
        await dialog.getByRole('button', {name: 'Minimize'}).press('Enter');
        await page.getByRole('button', {name: 'Resume draft'}).press('Enter');
        assert.equal(await body.inputValue(), 'Our meeting starts at noon. 日本語');
        const [download] = await Promise.all([page.waitForEvent('download'), dialog.getByRole('button', {name: 'Download draft'}).press('Enter')]);
        assert.equal(download.suggestedFilename(), 'draft.eml');
        const chunks = [];
        for await (const chunk of await download.createReadStream()) chunks.push(chunk);
        const eml = Buffer.concat(chunks).toString();
        assert.match(eml, /^X-Unsent: 1\r\nFrom: office@custom\.example\.invalid\r\nTo: nora@example\.invalid\r\nSubject: =\?UTF-8\?B\?/);
        assert.match(eml, /\r\nIn-Reply-To: <note\.28@example\.invalid>\r\nReferences: <note\.28@example\.invalid>\r\n/);
        assert.equal(Buffer.from(eml.split('\r\n\r\n')[1], 'base64').toString(), 'Our meeting starts at noon. 日本語');
        assert.doesNotMatch(eml, /fictional-inbox|site-connection-fixture/);
        await download.delete();
        assert.equal(requests.length, count);
        await page.keyboard.press('Escape');
        await page.locator('#lock-mail').press('Enter');
        assert.equal(await page.locator('#to').inputValue(), '');
        assert.equal(await page.locator('#body').inputValue(), '');
    });

    test('Webmail protects the next selection against late mail, handles errors and clears existing text on lost access', async t => {
        const {page, call} = await visit(t, browser(), 1200);
        await unlock(page);
        let finish;
        const delayed = new Promise(resolve => { finish = resolve; });
        let incoming;
        const first = new Promise(resolve => { incoming = resolve; });
        await page.route(origin + route, async intercepted => {
            const uid = new URLSearchParams(intercepted.request().postData()).get('uid');
            if (uid !== '28') return intercepted.fallback();
            const result = await call(request({form: {...request().form, uid, validity: 1903}}));
            incoming();
            await delayed;
            await intercepted.fulfill(result);
        });
        const rows = page.locator('#letters button');
        await rows.first().press('Enter');
        await first;
        assert.equal(await page.locator('#mail').getAttribute('aria-busy'), 'true');
        await rows.nth(1).press('Enter');
        await page.locator('#copy').waitFor();
        finish();
        assert.match(await page.locator('#copy').innerText(), /new collection/);
        await rows.nth(3).press('Enter');
        await page.getByText(/too large to display/).waitFor();
        assert.equal(await page.locator('#copy').textContent(), '');
        await rows.nth(5).press('Enter');
        await page.getByText(/Mail is temporarily unavailable/).waitFor();
        await rows.nth(1).press('Enter');
        await page.locator('#copy').waitFor();
        await page.locator('#reply').press('Enter');
        await page.locator('#body').fill('Reply while access was active');
        await page.locator('#minimize').press('Enter');
        await page.locator('#compose').press('Enter');
        await page.locator('#subject').fill('Other private draft');
        await page.locator('#minimize').press('Enter');
        await page.getByRole('button', {name: 'Drafts (2)'}).waitFor();
        await call({path: route, method: 'GET', control: 'hold'});
        await page.locator('#reload').press('Enter');
        await page.getByText(/Mailbox access changed/).waitFor();
        assert.equal(await rows.count(), 0);
        assert.ok(await page.locator('#drafts').isHidden());
        assert.equal(await page.locator('#draft-rows').textContent(), '');
        for (const field of ['#to', '#subject', '#body']) assert.equal(await page.locator(field).inputValue(), '');
        assert.equal(await page.locator('#copy').innerText(), '');
        assert.equal(await page.locator('#mail-password').inputValue(), '');
    });
    test('Webmail locks on an access refusal without JSON and keeps drafts on a temporary outage', async t => {
        const {page} = await visit(t, browser(), 390, 'dark');
        const refresh = page.getByRole('button', {name: 'Refresh messages'});
        const respond = async (status, contentType, body) => {
            await page.route(origin + route, intercepted => intercepted.fulfill({status, contentType, body}), {times: 1});
            await refresh.press('Enter');
            await page.locator('#mail:not([aria-busy])').waitFor();
        };
        await unlock(page);
        await page.locator('#compose').press('Enter');
        await page.locator('#body').fill('Keep this message during an outage');
        await page.locator('#minimize').press('Enter');
        await respond(503, 'text/html', '<h1>Offline upstream</h1>');
        await page.getByText(/Mail is temporarily unavailable/).waitFor();
        await page.getByRole('button', {name: 'Resume draft'}).press('Enter');
        assert.equal(await page.locator('#body').inputValue(), 'Keep this message during an outage');
        await page.keyboard.press('Escape');

        for (const [status, reason] of [[403, /Your session changed/], [401, /Check the password/],
            [404, /Mailbox access changed/], [429, /Too many requests/]]) {
            await page.getByRole('button', {name: 'Write draft'}).press('Enter');
            await page.locator('#subject').fill('A private subject');
            await page.locator('#body').fill('Unsaved private text');
            await page.locator('#minimize').press('Enter');
            await respond(status, 'text/html', '<h1>Upstream response</h1>');
            assert.ok(await page.locator('#workspace').isHidden(), 'Expected a locked mailbox on HTTP ' + status);
            assert.match(await page.locator('#unlock .notice').textContent(), reason);
            assert.equal(await page.locator('dialog[open], #draft-rows li, #letters li').count(), 0);
            assert.ok(await page.locator('#mail-password').evaluate(el => el === document.activeElement && !el.value));
            assert.doesNotMatch(await page.locator('body').textContent(), /Nora Álvarez|Upstream response|A private subject/);
            await unlock(page);
            assert.ok(await page.locator('#drafts').isHidden());
            await page.locator('#compose').press('Enter');
            assert.equal(await page.locator('#subject').inputValue(), '');
            assert.equal(await page.locator('#body').inputValue(), '');
            await page.locator('#minimize').press('Enter');
        }
    });

    test('Webmail clears private text on idle expiry and rejects an old inbox after a simulated page restore', async t => {
        const {page} = await visit(t, browser(), 768);
        await page.clock.install();
        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        await page.locator('#body').fill('Synthetic private draft');
        await page.clock.fastForward(600001);
        await page.getByText(/Locked after 10 minutes/).waitFor();
        for (const element of ['#mail-password', '#query', '#to', '#body']) {
            assert.equal(await page.locator(element).inputValue(), '');
        }
        assert.equal(await page.locator('dialog[open], #letters li').count(), 0);
        assert.doesNotMatch(await page.locator('body').textContent(), /at sunset|Nora Álvarez/);
        await unlock(page);
        await page.evaluate(() => {
            window.dispatchEvent(new PageTransitionEvent('pagehide', {persisted: true}));
            window.dispatchEvent(new PageTransitionEvent('pageshow', {persisted: true}));
        });
        assert.equal(await page.locator('#letters li').count(), 0);
        assert.ok(await page.locator('#mail-password').isVisible());
    });

    registerDashboardMailboxCases({browser, fixture, origin, address, route, assets, unlock});
}
