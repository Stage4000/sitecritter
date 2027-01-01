import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerWebmailDraftCases({browser, visit, unlock, fixture, route, origin, request}) {
    const approved = 'cohort-actions-drafts';
    const path = route + '/drafts';
    const headers = {HTTP_ORIGIN: origin, HTTP_X_SITECRITTER_WEBMAIL: 'drafts'};
    const subject = 'Welcome · portfolio proofs';
    const original = '  Keep this spacing.\n\n日本語 · Déjà vu 🌷\n<img src="https://remote.invalid/no">\n';
    const to = 'studio@example.invalid';
    const cc = 'assistant@example.invalid';
    const snapshot = async (page, file) => {
        const dir = process.env.SC_MAIL_DRAFT_EVIDENCE;
        if (dir) {
            mkdirSync(dir, {recursive: true});
            await page.screenshot({path: resolve(dir, file + '.png')});
        }
    };

    test('Webmail saved drafts require the explicit purchase, owner and generation before writing', async t => {
        const call = fixture(t, approved);
        const shell = await call({method: 'GET', path: route});
        assert.equal(shell.status, 200);
        const context = shell.body.match(/data-context="([a-f0-9]{64})"/)?.[1];
        assert.ok(context);
        const {view, ...auth} = request().form;
        const fields = {...auth, context, to, subject, cc: JSON.stringify([cc]), body: original};
        const save = (extra = {}, opts = {}) => request({path, headers, form: {...fields, ...extra}, ...opts});
        for (const mode of ['bound', 'cohort-actions', 'cohort-actions-drafts-extra']) {
            const denied = fixture(t, mode);
            const result = await denied({method: 'GET', path: route});
            assert.doesNotMatch(result.body, /id="store-copy"|id="edit-draft"|id="check-copy"/);
            assert.equal((await denied(save())).status, 403);
        }
        for (const attempt of [
            save({context: 'old'}), save({_csrf: ''}), save({}, {headers: request().headers}),
            save({}, {headers: {...headers, HTTP_ORIGIN: 'https://other.invalid'}}),
        ]) assert.equal((await call(attempt)).status, 403);
        for (const invalid of [
            {to: to + '\nBcc: ' + cc}, {cc: '{}'}, {cc: '[1]'}, {cc: JSON.stringify([to])},
            {subject: ['untrusted']}, {subject: 'Other\nFrom: ' + cc}, {body: 'x'.repeat(60001)},
            {body: '🌷'.repeat(30001)}, {uid: '111'}, {folder: 'a'.repeat(64)},
        ]) assert.ok([400, 422].includes((await call(save(invalid))).status));
        for (const actor of [2, 3, 4, 5]) assert.equal((await call(save({}, {actor}))).status, 404);
        assert.equal((await call(save({}, {control: 'preview'}))).status, 404);
        assert.equal((await call(save({}, {control: 'switch'}))).status, 403);
        assert.equal((await call(save({password: 'wrong'}))).status, 401);
        const neighbor = '/services/814/mailboxes/52/webmail';
        const second = {actor: 2, path: neighbor + '/drafts'};
        const account = {address: 'desk@foreign.example.invalid', password: 'fictional-shipping'};
        assert.equal((await call(save(account, second))).status, 403);
        const large = '日本語'.repeat(20000);
        const receipt = await call(save({body: large}));
        assert.equal(receipt.status, 200);
        assert.doesNotMatch(receipt.body, /日本語|studio@|Welcome/);
        const {folder, uid, validity} = JSON.parse(receipt.body);
        assert.equal(uid, 101, 'rejected saves never appended a draft');
        const read = {folder, uid: String(uid), validity: String(validity)};
        const result = await call(request({form: {...request().form, ...read}}));
        assert.equal(result.status, 200);
        const letter = JSON.parse(result.body).message;
        assert.deepEqual(letter.draft, {to, cc: [cc], subject});
        assert.equal(letter.text, large);
        assert.equal(JSON.stringify(JSON.parse(result.body)).split(large).length, 2, 'the bounded result contains a single copy');
        const foreign = await call(request({path: neighbor, actor: 2, form: {...request().form, ...read, ...account}}));
        assert.equal(JSON.parse(foreign.body).state, 'changed');
        // Keep the two rotation boundaries distinct from losing mailbox access.
        for (const [control, status] of [['rotated', 403], ['rotate', 403], ['generation', 404], ['hold', 404]]) {
            const stale = fixture(t, approved);
            const before = await stale({method: 'GET', path: route});
            const token = before.body.match(/data-context="([a-f0-9]{64})"/)?.[1];
            assert.ok(token);
            const denied = await stale(save({context: token}, {control}));
            assert.equal(denied.status, status, control);
            assert.doesNotMatch(denied.body, /fictional|example\.invalid|Welcome|日本語/);
        }
    });

    for (const width of [320, 1440]) {
        test('Webmail saved drafts reopen after locking without changing the original at ' + width, async t => {
            const {page, requests} = await visit(t, browser(), width, width < 400 ? 'dark' : 'light', true, approved);
            await unlock(page);
            if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            const write = page.locator('#composer');
            const button = name => page.getByRole('button', {name, exact: true});
            const press = async name => button(name).press('Enter');
            const save = button('Save a copy');
            const status = page.locator('#copy-status');
            await page.locator('#compose').press('Enter');
            await write.locator('#to').fill(to);
            await write.locator('#add-cc').press('Enter');
            await write.locator('#cc-rows input').first().fill(cc);
            await write.locator('#subject').fill(subject);
            await write.locator('#body').fill(original);
            assert.equal(requests.filter(r => r.path === path).length, 0);
            await save.press('Enter');
            await status.filter({hasText: 'Copy saved in Brouillons'}).waitFor();
            assert.equal(await save.getAttribute('aria-disabled'), 'true');
            assert.ok(await write.evaluate(el => el.scrollWidth <= el.clientWidth));
            await snapshot(page, 'save-' + width);
            await page.keyboard.press('Escape');
            await press('Resume draft');
            assert.equal(await save.getAttribute('aria-disabled'), 'true');
            await page.keyboard.press('Escape');
            await page.locator('#lock-mail').press('Enter');
            await page.getByText('Mailbox locked.', {exact: true}).waitFor();
            assert.equal(await write.locator('#body').inputValue(), '');
            assert.equal(await status.textContent(), '');
            await unlock(page);
            assert.ok(await page.locator('#drafts').isHidden());
            await press('Browse folders');
            await press('Brouillons');
            const rows = page.locator('#letters button');
            await rows.filter({hasText: subject}).first().press('Enter');
            await button('Edit a copy').waitFor();
            assert.equal(await page.locator('.author strong').innerText(), 'Saved draft');
            assert.match(await page.locator('#saved-copy').innerText(), /studio@example.invalid/);
            assert.ok(await page.locator('#saved-copy').evaluate(el => el.scrollWidth <= el.clientWidth));
            assert.ok(await page.locator('#reply').isHidden());
            assert.equal(await page.locator('#message img').count(), 0);
            await button('Edit a copy').scrollIntoViewIfNeeded();
            await snapshot(page, 'resume-' + width);
            await press('Edit a copy');
            assert.equal(await write.locator('#body').inputValue(), original);
            assert.equal(await write.locator('#subject').inputValue(), subject);
            assert.equal(await write.locator('#to').inputValue(), to);
            assert.equal(await write.locator('#cc-rows input').first().inputValue(), cc);
            assert.ok(await write.locator('#to').evaluate(el => el === document.activeElement));
            await write.locator('#body').fill('Revised proof');
            await save.press('Enter');
            await status.filter({hasText: 'Copy saved in Brouillons'}).waitFor();
            await page.keyboard.press('Escape');
            await page.locator('#close-letter').press('Enter');
            await page.locator('#reload').press('Enter');
            await rows.nth(1).waitFor();
            assert.equal(await rows.count(), 2);
            await rows.nth(1).press('Enter');
            await page.locator('#copy').filter({hasText: 'Keep this spacing.'}).waitFor();
            assert.equal(requests.filter(r => r.path === path).length, 2);
            assert.ok(await page.evaluate(() => !localStorage.length && !sessionStorage.length));
        });
    }

    for (const confirmed of [false, true]) {
        const title = confirmed ? subject : 'Lost receipt';
        test('Webmail draft undo protects the last ' + (confirmed ? 'confirmed' : 'uncertain') + ' save', async t => {
            const {page, requests} = await visit(t, browser(), confirmed ? 1280 : 320, confirmed ? 'light' : 'dark', true, approved);
            await unlock(page);
            if (!confirmed) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await page.locator('#compose').press('Enter');
            const body = page.locator('#body');
            const save = page.locator('#store-copy');
            const feedback = page.locator('#copy-status');
            const writes = () => requests.filter(r => r.path === path).length;
            const receipt = confirmed ? /Copy saved in Brouillons/ : /Save not confirmed/;
            await page.locator('#to').fill(to);
            await page.locator('#subject').fill(title);
            await body.fill(original);
            await save.press('Enter');
            await feedback.filter({hasText: receipt}).waitFor();
            assert.equal(writes(), 1);
            await body.press('Control+End');
            await body.press('x');
            assert.notEqual(await body.inputValue(), original);
            assert.equal(await save.getAttribute('aria-disabled'), 'false');
            await body.press('Control+z');
            assert.equal(await body.inputValue(), original);
            assert.equal(await save.getAttribute('aria-disabled'), 'true', 'Undo must restore the saved state');
            assert.match(await feedback.innerText(), receipt);
            await save.press('Enter');
            assert.equal(writes(), 1);

            // Cc changes, minimizing and resuming must not lose the receipt.
            await page.locator('#add-cc').press('Enter');
            await page.locator('#cc-rows input').fill(cc);
            await page.keyboard.press('Escape');
            await page.locator('#drafts').press('Enter');
            assert.equal(await save.getAttribute('aria-disabled'), 'false');
            assert.match(await feedback.innerText(), confirmed ? /separate copy/ : /unconfirmed save/);
            await page.getByRole('button', {name: 'Remove Cc 1'}).press('Enter');
            assert.equal(await save.getAttribute('aria-disabled'), 'true');
            await save.focus();
            await page.keyboard.press('Tab');
            const browse = page.getByRole('button', {name: 'Minimize and browse folders'});
            assert.ok(await browse.evaluate(el => el === document.activeElement));
            assert.ok(await page.locator('#composer').evaluate(el => el.scrollWidth <= el.clientWidth));
            await snapshot(page, confirmed ? 'confirmed' : 'uncertain');
            await browse.press('Enter');
            const folders = page.getByRole('dialog', {name: 'Mail folders'});
            assert.ok(await folders.evaluate(el => el.contains(document.activeElement)));
            await folders.getByRole('status').filter({hasText: 'Your drafts folder is Brouillons.'}).waitFor();
            await folders.getByRole('button', {name: 'Brouillons'}).press('Enter');
            const rows = page.locator('#letters button');
            await rows.filter({hasText: title}).first().waitFor();
            assert.equal(await rows.count(), 1);
            await page.locator('#drafts').press('Enter');
            assert.equal(await body.inputValue(), original);
            assert.match(await feedback.innerText(), receipt);
            assert.equal(await save.getAttribute('aria-disabled'), 'true');
            assert.equal(writes(), 1);

            // A definite refusal must not erase the earlier saved or uncertain version.
            await page.locator('#subject').fill('Over quota');
            await save.press('Enter');
            await feedback.filter({hasText: /mailbox is full/}).waitFor();
            await page.locator('#subject').fill(title);
            assert.match(await feedback.innerText(), receipt);
            assert.equal(await save.getAttribute('aria-disabled'), 'true');
            assert.equal(writes(), 2);

            // A distinct revision still saves. It never overwrites the original.
            await page.locator('#subject').fill('New edition');
            await save.press('Enter');
            await feedback.filter({hasText: 'Copy saved in Brouillons'}).waitFor();
            assert.equal(writes(), 3);
            await page.keyboard.press('Escape');
            await page.locator('#reload').press('Enter');
            await rows.filter({hasText: 'New edition'}).first().waitFor();
            assert.equal(await rows.count(), 2);
            assert.equal(await rows.filter({hasText: title}).count(), 1);
            assert.ok(await page.evaluate(() => !localStorage.length && !sessionStorage.length));
        });
    }

    test('Webmail saved drafts preserve local text on quota refusal, lost confirmation and suspension', async t => {
        const {page, requests, call} = await visit(t, browser(), 390, 'light', true, approved);
        await unlock(page);
        await page.locator('#compose').press('Enter');
        const body = page.locator('#body');
        const save = page.locator('#store-copy');
        const status = page.locator('#copy-status');
        await body.fill(original);
        await page.locator('#subject').fill('Over quota');
        await save.press('Enter');
        await status.filter({hasText: /mailbox is full/}).waitFor();
        assert.equal(await body.inputValue(), original);
        await page.locator('#subject').fill('Lost receipt');
        await save.press('Enter');
        await status.filter({hasText: /Save not confirmed/}).waitFor();
        await page.keyboard.press('Escape');
        // Leaving can offer a local text copy while the mailbox write is still
        // uncertain. The local notice must never replace that warning.
        await page.locator('#mail-settings').press('Enter');
        const leave = page.locator('#leave-mail');
        await leave.waitFor();
        assert.match(await leave.innerText(), /already saved in your mailbox/);
        assert.equal(await leave.locator('#writing-copy-status').textContent(), '');
        assert.equal(await status.textContent(), '', 'Minimizing clears the composer surface');
        assert.match(await leave.innerText(), /Save not confirmed/);
        assert.doesNotMatch(await leave.innerText(), /Lost receipt|Déjà vu/);
        await leave.getByRole('button', {name: 'Download draft text'}).press('Enter');
        await leave.locator('#writing-copy-status').filter({hasText: 'Check your file'}).waitFor();
        assert.match(await leave.innerText(), /Save not confirmed/);
        assert.equal(requests.filter(r => r.path === path).length, 2);
        await page.keyboard.press('Escape');
        await page.locator('#drafts').press('Enter');
        assert.match(await status.innerText(), /Save not confirmed/);
        assert.equal(await save.getAttribute('aria-disabled'), 'true');
        await save.focus();
        await page.keyboard.press('Enter');
        assert.equal(requests.filter(r => r.path === path).length, 2);
        assert.equal(await body.inputValue(), original);
        await page.locator('#subject').fill(subject);
        await call({method: 'GET', path: route, control: 'hold'});
        await save.press('Enter');
        await page.getByText(/Mailbox access changed/).waitFor();
        assert.equal(await body.inputValue(), '');
        assert.equal(await status.textContent(), '');
        assert.ok(await page.locator('#workspace').isHidden());
    });
}
