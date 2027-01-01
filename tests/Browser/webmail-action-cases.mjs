import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerWebmailActionCases({browser, visit, unlock, fixture, route, origin, request}) {
    const path = route + '/organize';
    const headers = {HTTP_ORIGIN: origin, HTTP_X_SITECRITTER_WEBMAIL: 'organize'};
    const identity = {uid: '28', validity: '1903', folder: ''};
    const prepare = async call => {
        const response = await call({method: 'GET', path: route});
        assert.equal(response.status, 200);
        const context = response.body.match(/data-context="([a-f0-9]{64})"/)?.[1];
        assert.ok(context);
        const {view, ...auth} = request().form;
        return {...auth, ...identity, context, action: 'read'};
    };

    test('Webmail actions require an approved direct session and a current mailbox on every request', async t => {
        const call = fixture(t, 'cohort-actions');
        const form = await prepare(call);
        const change = (fields = {}, overrides = {}) => request({headers, path, form: {...form, ...fields}, ...overrides});
        for (const mode of ['bound', 'cohort', 'cohort-actions-stale', 'cohort-actions-bad', 'cohort-actions-duplicate']) {
            const readOnly = fixture(t, mode);
            const shell = await readOnly({method: 'GET', path: route});
            assert.equal(shell.status, 200);
            assert.doesNotMatch(shell.body, /id="organize"|id="choose-destination"|data-context=/);
            assert.equal((await readOnly(change())).status, 403);
            assert.equal((await readOnly(request())).status, 200);
        }
        for (const invalid of [
            {action: 'delete'}, {action: ['star']}, {uid: '0'}, {uid: '1:28'}, {validity: '4294967296'},
            {folder: 'Archive'}, {folder: null}, {folder: []}, {destination: ''}, {action: 'move'},
            {destination: ['']}, {action: 'move', destination: []},
            {action: 'move', destination: ''}, {action: 'move', destination: 'Studio Archive'},
        ]) assert.equal((await call(change(invalid))).status, 400);
        for (const attempt of [
            change({}, {headers: {...headers, HTTP_ORIGIN: 'https://outside.invalid'}}),
            change({}, {headers: request().headers}), change({_csrf: 'stale'}), change({context: 'stale'}),
            change({context: ['stale']}), change({}, {path: route}),
        ]) assert.equal((await call(attempt)).status, 403);
        assert.equal((await call(request({form: {...request().form, ...form}}))).status, 400);
        assert.equal((await call(change({password: 'incorrect'}))).status, 401);
        for (const actor of [2, 3, 4, 5]) assert.equal((await call(change({}, {actor}))).status, 404);
        for (const control of ['switch', 'preview']) {
            assert.equal((await call(change({}, {control}))).status, control === 'switch' ? 403 : 404);
        }
        const other = '/services/813/mailboxes/51/webmail';
        const booking = {address: 'booking@custom.example.invalid', password: 'fictional-reservations'};
        const settings = await call({method: 'GET', path: other});
        assert.equal(settings.status, 200);
        assert.doesNotMatch(settings.body, /id="organize"/);
        assert.equal((await call(change(booking, {path: other + '/organize'}))).status, 403);
        const neighbor = '/services/814/mailboxes/52/webmail';
        const shipping = {address: 'desk@foreign.example.invalid', password: 'fictional-shipping'};
        const customer = {path: neighbor + '/organize', actor: 2};
        assert.equal((await call(change(shipping, {path: customer.path}))).status, 404);
        assert.equal((await call(change(shipping, customer))).status, 403, 'another mailbox has a distinct context');
        const second = await call({method: 'GET', path: neighbor, actor: 2});
        const context = second.body.match(/data-context="([a-f0-9]{64})"/)?.[1];
        assert.ok(context);
        assert.equal((await call(change({...shipping, context}, customer))).status, 200);
        assert.equal((await call(change({validity: '1902'}))).status, 409);
        assert.equal((await call(change({uid: '100'}))).status, 409);
        assert.equal((await call(change({action: 'move', destination: 'a'.repeat(64)}))).status, 409);
        const original = await call(request({form: {...request().form, ...identity}}));
        assert.equal(JSON.parse(original.body).message.unread, true);
        const saved = await call(change());
        assert.equal(saved.status, 200);
        assert.deepEqual(JSON.parse(saved.body), {state: 'ok', uid: 28, validity: 1903, action: 'read', unread: false, starred: false});
        assert.equal((await call(change({action: 'unread'}, {control: 'hold'}))).status, 404);
        for (const control of ['rotated', 'rotate']) {
            const stale = fixture(t, 'cohort-actions');
            const before = await prepare(stale);
            const denied = await stale(request({headers, path, form: before, control}));
            assert.equal(denied.status, 403);
            assert.doesNotMatch(denied.body, /Courtyard|fictional|custom\.example/);
        }
    });

    for (const [width, scale, theme] of [[1440, 100, 'light'], [320, 200, 'dark']]) {
        test('Webmail actions persist across mailbox reads and move only the pinned letter at ' + width, async t => {
            const {page, call, requests} = await visit(t, browser(), width, theme, true, 'cohort-actions');
            await unlock(page);
            const button = name => page.getByRole('button', {name, exact: true});
            const first = page.locator('#letters button').first();
            await first.press('Enter');
            const actions = page.getByRole('group', {name: 'Organize message'});
            await actions.waitFor();
            assert.doesNotMatch(await page.locator('nav').textContent(), /Read-only mailbox/);
            const before = requests.length;
            await page.evaluate(size => document.documentElement.style.fontSize = size + '%', scale);
            const fit = async node => {
                assert.ok(await node.evaluate(el => el.scrollWidth <= el.clientWidth + 1 &&
                    [...el.querySelectorAll('button,select')].every(button =>
                        button.scrollWidth <= button.clientWidth + 1 && button.getBoundingClientRect().height >= 44)));
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            };
            await fit(actions);
            await button('Mark read').press('Enter');
            await button('Mark unread').waitFor();
            assert.ok(await button('Mark unread').evaluate(el => document.activeElement === el));
            await button('Star').press('Enter');
            await button('Unstar').waitFor();
            assert.match(await first.getAttribute('aria-label'), /^Read, Starred/);
            const reread = async extra => {
                const res = await call(request({form: {...request().form, ...identity, ...extra}}));
                return JSON.parse(res.body);
            };
            const other = await reread({});
            assert.ok(!other.message.unread && other.message.starred);
            assert.equal(requests.length, before + 2);
            await button('Move').press('Enter');
            const chooser = page.getByRole('dialog', {name: 'Move message'});
            const target = chooser.getByLabel('Move to', {exact: true});
            await target.locator('option', {hasText: 'Studio Archive'}).waitFor({state: 'attached'});
            const focused = control => control.evaluate(el => el === document.activeElement);
            assert.ok(await focused(chooser.getByRole('heading', {name: 'Move message'})));
            assert.ok(await chooser.getByRole('button', {name: 'Move', exact: true}).isDisabled());
            assert.equal(await chooser.locator('img').count(), 0);
            await fit(chooser);
            await page.keyboard.press('Escape');
            await chooser.waitFor({state: 'hidden'});
            assert.ok(await actions.isVisible());
            assert.equal(requests.filter(r => r.path === path).length, 2);
            await button('Move').press('Enter');
            await target.locator('option', {hasText: 'Studio Archive'}).waitFor({state: 'attached'});
            await page.keyboard.press('Tab');
            assert.ok(await focused(target));
            await target.selectOption({label: 'Studio Archive'});
            const archive = await target.inputValue();
            const shots = process.env.SC_MAIL_ACTION_EVIDENCE;
            await fit(chooser);
            await page.keyboard.press('Tab');
            assert.ok(await focused(button('Cancel')));
            await page.keyboard.press('Tab');
            assert.ok(await focused(button('Move to Studio Archive')));
            if (shots) {
                await button('Move to Studio Archive').scrollIntoViewIfNeeded();
                mkdirSync(shots, {recursive:true});
                await page.screenshot({path: resolve(shots, 'move-' + width + '.png')});
            }
            await page.keyboard.press('Enter');
            await page.getByText('Moved to Studio Archive.', {exact: true}).waitFor();
            assert.ok(await first.evaluate(el => el === document.activeElement));
            assert.doesNotMatch(await first.getAttribute('aria-label'), /Courtyard photos/);
            assert.equal((await reread({})).state, 'changed');
            assert.ok((await reread({folder: archive})).message.unread, 'same UID in another folder is untouched');
            const moved = await reread({folder: archive, uid:'101'});
            assert.ok(moved.message.starred && !moved.message.unread);
            assert.equal(moved.message.subject, other.message.subject);
            assert.equal(moved.message.text, other.message.text);
            assert.deepEqual(moved.message.attachments, other.message.attachments);
            await page.evaluate(() => document.documentElement.style.fontSize = '');
            await button('Browse folders').press('Enter');
            await button('Studio Archive').press('Enter');
            await page.locator('#view-label').filter({hasText: 'Studio Archive'}).waitFor();
            await first.press('Enter');
            await button('Unstar').press('Enter');
            await button('Star').waitFor();
            await button('Mark unread').press('Enter');
            await button('Mark read').waitFor();
            assert.ok(!(await reread({folder: archive, uid:'101'})).message.starred);
            if (shots) await page.screenshot({path: resolve(shots, 'message-' + width + '.png')});
            await button('Move').press('Enter');
            await target.selectOption({label: 'Inbox'});
            await button('Move to Inbox').press('Enter');
            await page.getByText('Moved to Inbox.', {exact: true}).waitFor();
            assert.ok((await reread({uid:'101'})).message.unread);
            assert.equal(requests.filter(r => r.path === path).length, 6);
        });
    }

    test('Webmail actions keep discard warnings and downloads inside the composer', async t => {
        const {page} = await visit(t, browser(), 390, 'dark', true, 'cohort-actions');
        await unlock(page);
        await page.locator('#compose').press('Enter');
        const composer = page.locator('#composer');
        const feedback = composer.locator('.notice[role=status]');
        await composer.locator('#to').fill('studio@example.invalid');
        await composer.locator('#body').fill('Please keep the prints.');
        await composer.locator('#discard').press('Enter');
        assert.equal(await feedback.innerText(), 'Discard this draft from the tab?');
        await composer.locator('#body').fill('Please keep both prints.');
        assert.equal(await feedback.innerText(), '');
        const [copy] = await Promise.all([
            page.waitForEvent('download'), composer.getByRole('button', {name: 'Download draft'}).press('Enter'),
        ]);
        assert.equal(copy.suggestedFilename(), 'draft.eml');
        assert.equal(await feedback.innerText(), 'Draft prepared for download. It has not been sent.');
        assert.equal(await page.locator('#choose-destination .notice').textContent(), '');
        await page.keyboard.press('Escape');
        assert.equal(await feedback.textContent(), '');
        await page.getByRole('button', {name: 'Resume draft'}).press('Enter');
        assert.equal(await composer.locator('#body').inputValue(), 'Please keep both prints.');
    });

    test('Webmail actions remove only the changed row from filtered results and respect a service hold', async t => {
        const {page, call} = await visit(t, browser(), 768, 'light', true, 'cohort-actions');
        await unlock(page);
        const rows = page.locator('#letters button');
        const view = page.locator('#view-label');
        await page.locator('[data-view=unread]').press('Enter');
        await view.filter({hasText: 'Unread'}).waitFor();
        assert.equal(await rows.count(), 2);
        await rows.first().press('Enter');
        await page.getByRole('button', {name: 'Mark read', exact: true}).press('Enter');
        await page.getByText('Marked as read.', {exact: true}).waitFor();
        assert.equal(await rows.count(), 1);
        assert.match(await rows.innerText(), /Order confirmation/);
        assert.ok(await rows.evaluate(el => el === document.activeElement));
        await page.locator('[data-view=starred]').press('Enter');
        await view.filter({hasText: 'Starred'}).waitFor();
        await rows.first().press('Enter');
        await page.getByRole('button', {name: 'Unstar'}).press('Enter');
        await page.getByText('No starred messages', {exact: true}).waitFor();
        assert.equal(await rows.count(), 0);
        assert.ok(await view.evaluate(el => el === document.activeElement));
        await page.locator('[data-view=inbox]').press('Enter');
        await rows.first().press('Enter');
        await page.getByRole('button', {name: 'Mark unread'}).waitFor();
        assert.equal((await call({method:'GET', path:route, control:'hold'})).status, 404);
        await page.getByRole('button', {name: 'Star', exact: true}).press('Enter');
        await page.getByText(/Mailbox access changed/).waitFor();
        assert.ok(await page.locator('#workspace').isHidden());
        assert.equal(await page.locator('#copy').textContent(), '');
        assert.equal(await rows.count(), 0);
    });

    test('Webmail actions discard delayed results on lock and never re-open the letter', async t => {
        const {page} = await visit(t, browser(), 390, 'dark', true, 'cohort-actions');
        await unlock(page);
        const first = page.locator('#letters button').first();
        await first.press('Enter');
        let resume;
        const held = new Promise(resolve => resume = resolve);
        await page.getByRole('button', {name: 'Star', exact: true}).waitFor();
        const started = page.waitForRequest(origin + path);
        await page.route(origin + path, async operation => {
            await held;
            await operation.fulfill({status: 200, json: {
                state: 'ok', action: 'star', uid: 28, validity: 1903, starred: true, unread: true,
            }});
        });
        await page.getByRole('button', {name: 'Star', exact: true}).press('Enter');
        await started;
        try {
            assert.equal(await page.locator('#workspace').evaluate(el => el.inert), true);
            await page.locator('#lock-mail').press('Enter');
            await page.getByText('Mailbox locked.', {exact: true}).waitFor();
        } finally {
            resume();
        }
        await unlock(page);
        assert.doesNotMatch(await first.getAttribute('aria-label'), /Starred/);
        assert.ok(await page.locator('article').isHidden());
        assert.equal(await page.locator('#mail-progress').textContent(), '');
        assert.equal(await page.locator('#copy').textContent(), '');
    });

    test('Webmail actions recover uncertain changes by reading again without repeating the request', async t => {
        const {page, call, requests} = await visit(t, browser(), 390, 'light', true, 'cohort-actions');
        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        await page.getByRole('button', {name: 'Draft reply'}).press('Enter');
        await page.locator('#body').fill('Preserve this thought');
        await page.locator('#minimize').press('Enter');
        let attempts = 0;
        await page.route(origin + path, async intercepted => {
            attempts++;
            const form = Object.fromEntries(new URLSearchParams(intercepted.request().postData()));
            const result = await call(request({headers, path, form}));
            assert.equal(result.status, 200, 'the mailbox committed but the response was lost');
            return intercepted.abort();
        });
        await page.getByRole('button', {name: 'Star', exact: true}).press('Enter');
        await page.getByText(/couldn’t confirm the change/).waitFor();
        assert.ok(await page.locator('#star-message').isHidden());
        await page.locator('#check-messages').press('Enter');
        await page.locator('#letters button').first().and(page.getByRole('button', {name: /Starred/})).waitFor();
        await page.locator('#letters button').first().press('Enter');
        await page.getByRole('button', {name: 'Unstar', exact: true}).waitFor();
        assert.equal(attempts, 1);
        assert.ok(requests.every(item => item.path !== path));
        await page.locator('#drafts').press('Enter');
        assert.equal(await page.locator('#body').inputValue(), 'Preserve this thought');
    });
}
