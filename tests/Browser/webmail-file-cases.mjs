import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync, readFileSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerWebmailFileCases({browser, visit, unlock, fixture, route, request}) {
    const fields = {...request().form, uid: 28, validity: 1903};
    const read = changes => request({form: {...fields, ...changes}});
    const approved = 'cohort-files';
    const first = 'First invitation · Zoë\r\n';

    test('Webmail attachments require an exact binding and a fresh read of one immutable message', async t => {
        const call = fixture(t, approved);
        const opened = await call(read());
        assert.equal(opened.status, 200);
        assert.doesNotMatch(opened.body, /First invitation|Rmlyc3QgaW52|NEVER-RETURN-ATTACHMENT/);
        const {message} = JSON.parse(opened.body);
        assert.equal(message.attachmentCount, 9);
        assert.deepEqual(message.files.map(f => f.index), [1, 2, 5, 6, 7]);
        const attachment = message.files[0].key;
        const get = (change = {}) => read({view: 'attachment', attachment, ...change});
        const received = await call(get());
        assert.equal(received.status, 200);
        assert.match(received.headers['Cache-Control'], /private, no-store/);
        const data = JSON.parse(received.body);
        assert.equal(Buffer.from(data.content, 'base64').toString(), first);
        assert.equal(data.type, 'txt');
        assert.doesNotMatch(received.body, /subject|message|filename|example\.invalid|fictional-inbox/);
        for (const bad of [{uid: 0}, {validity: 0}, {before: 27}, {attachment: ''}, {attachment: [attachment]},
            {view: 'inbox'}, {view: 'folders'}, {action: 'move'}, {search: 'Nora'}]) {
            assert.equal((await call(get(bad))).status, 400);
        }
        assert.equal((await call(get({_csrf: ''}))).status, 403);
        assert.equal((await call(get({validity: 1904}))).status, 409);
        for (const mismatch of [{uid: 24}, {attachment: 'a'.repeat(64)}, {attachment: message.files[3].key}]) {
            const blocked = await call(get(mismatch));
            assert.equal(blocked.status, 422);
            assert.deepEqual(JSON.parse(blocked.body), {state: 'file_unavailable'});
        }
        const second = get({address: 'booking@custom.example.invalid', password: 'fictional-reservations'});
        second.path = '/services/813/mailboxes/51/webmail';
        assert.equal((await call(second)).status, 422);
        const foreign = get({address: 'desk@foreign.example.invalid', password: 'fictional-shipping'});
        foreign.path = '/services/814/mailboxes/52/webmail';
        assert.equal((await call(foreign)).status, 404);
        for (const mode of ['bound', 'cohort-files-invalid', 'cohort-files-extra']) {
            const restricted = fixture(t, mode);
            assert.equal(JSON.parse((await restricted(read())).body).message.files, undefined);
            assert.equal((await restricted(get())).status, 404);
        }
        for (const [control, status] of [['switch', 403], ['preview', 404], ['hold', 404], ['rotate', 403], ['rotated', 422]]) {
            const blocked = await fixture(t, approved)({...get(), control});
            assert.equal(blocked.status, status, control);
            assert.doesNotMatch(blocked.body, /content|example\.invalid|fictional-inbox/);
        }
    });

    test('Webmail attachments ignore a delayed response after locking the mailbox', {timeout: 20000}, async t => {
        const {page, call} = await visit(t, browser(), 1440, 'light', true, approved);
        await unlock(page);
        await page.locator('#letters button').first().press('Enter');
        await page.locator('#attachments summary').waitFor();
        await page.locator('#attachments summary').press('Enter');
        await page.locator('#attachments button').first().waitFor();
        let release, started, settled;
        const wait = new Promise(resolve => { release = resolve; });
        const sent = new Promise(resolve => { started = resolve; });
        const done = new Promise(resolve => { settled = resolve; });
        const downloads = [];
        page.on('download', download => downloads.push(download));
        await page.route(page.url(), async intercepted => {
            const form = Object.fromEntries(new URLSearchParams(intercepted.request().postData()));
            const result = await call(request({form}));
            started([form.view, result.status]);
            await wait;
            try { await intercepted.fulfill(result); } finally { settled(); }
        }, {times: 1});
        await page.locator('#attachments button').first().press('Enter');
        try {
            assert.deepEqual(await sent, ['attachment', 200]);
            await page.locator('#lock-mail').press('Enter');
            await page.getByLabel('Mailbox password').waitFor();
        } finally {
            release();
        }
        await done;
        await unlock(page);
        assert.equal(downloads.length, 0);
        assert.equal(await page.locator('#file-status').textContent(), '');
        assert.equal(await page.locator('#attachments button').count(), 0);
    });

    for (const width of [320, 1440]) {
        test('Webmail attachments keep duplicate names distinct and download only on request at ' + width, async t => {
            const {page, requests, call} = await visit(t, browser(), width, width === 320 ? 'dark' : 'light', true, approved);
            await unlock(page);
            if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            await page.locator('#letters button').first().press('Enter');
            const panel = page.locator('#attachments');
            await panel.locator('summary').waitFor();
            const before = requests.length;
            await panel.locator('summary').press('Enter');
            assert.equal(await panel.locator('img, a, iframe').count(), 0);
            assert.equal(await panel.getByRole('button').count(), 5);
            assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth));
            assert.ok(await panel.locator('button').evaluateAll(buttons => buttons.every(button => {
                const text = document.createRange();
                text.selectNodeContents(button);
                return text.getClientRects().length === 1 && button.getBoundingClientRect().height >= 44;
            })), 'download label fits on one line with a full keyboard target');
            assert.equal(requests.length, before);
            if (process.env.SC_FILE_EVIDENCE) {
                mkdirSync(process.env.SC_FILE_EVIDENCE, {recursive: true});
                await panel.screenshot({path: resolve(process.env.SC_FILE_EVIDENCE, 'files-' + width + '.png')});
            }
            for (const [index, text] of [[2, first], [3, 'Second invitation\r\n'], [6, null], [8, null]]) {
                const btn = panel.getByRole('button', {name: new RegExp('file ' + index + ' of 9')});
                const [file] = await Promise.all([page.waitForEvent('download', {timeout: 6000}), btn.press('Enter')]);
                try {
                    const bytes = readFileSync(await file.path());
                    if (text) assert.equal(bytes.toString(), text);
                    else if (index === 8) assert.equal(bytes.subarray(0, 3).toString('hex'), 'ffd8ff');
                    else assert.equal(bytes.subarray(0, 8).toString('hex'), '89504e470d0a1a0a');
                    assert.equal(file.suggestedFilename(), 'attachment-' + index + (text ? '.txt' : index === 8 ? '.jpg' : '.png'));
                } finally {
                    await file.delete();
                }
                assert.ok(await btn.evaluate(el => el === document.activeElement));
            }
            assert.equal(requests.length, before + 4);
            const bad = panel.getByRole('button', {name: /file 7 of 9/});
            await bad.press('Enter');
            await panel.getByText(/This copy is unavailable/).waitFor();
            assert.ok(await bad.evaluate(el => el.nextElementSibling.id === 'file-status'));
            await call({path: route, method: 'GET', control: 'hold'});
            await bad.press('Enter');
            await page.getByLabel('Mailbox password').waitFor();
            assert.equal(await panel.locator('li').count(), 0);
            assert.equal(await panel.locator('#file-status').textContent(), '');
            assert.equal(await page.getByLabel('Mailbox password').inputValue(), '');
        });
    }
}
