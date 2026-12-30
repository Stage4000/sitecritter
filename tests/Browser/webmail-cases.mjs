import assert from 'node:assert/strict';
import {test} from 'node:test';
import {spawn, spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {fileURLToPath} from 'node:url';
import {readFileSync} from 'node:fs';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';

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

async function visit(t, browser, width, colorScheme = 'light', javaScriptEnabled = true) {
    const call = fixture(t);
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
        if (url.origin !== origin || !['/services/11', route].includes(url.pathname) || url.search) {
            errors.push('Unexpected network destination');
            return intercepted.abort();
        }
        const headers = await req.allHeaders();
        const form = Object.fromEntries(new URLSearchParams(req.postData() || ''));
        const result = await call({method: req.method(), path: url.pathname, form, headers: {
            HTTP_ORIGIN: headers.origin, HTTP_X_SITECRITTER_WEBMAIL: headers['x-sitecritter-webmail'],
        }});
        requests.push({path: url.pathname, status: result.status});
        assert.ok(!result.body.includes('fictional-inbox'));
        await intercepted.fulfill(result);
    });
    await page.goto(origin + '/services/11');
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

    test('Webmail keeps the mailbox settings exit without asking for a password when scripts are unavailable', async t => {
        const {page, requests} = await visit(t, browser(), 320, 'dark', false);
        assert.ok(await page.getByText(/JavaScript is required/).isVisible());
        assert.equal(await page.getByRole('link', {name: 'Mailbox settings'}).getAttribute('href'), '/services/11#mailbox-address-31');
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
}
