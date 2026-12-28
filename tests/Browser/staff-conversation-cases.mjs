import assert from 'node:assert/strict';
import {test} from 'node:test';

function addMessages(e, messages) {
    const rows = messages.map(([kind, text], index) => [
        3, e.ids.native, kind === 'visitor' ? "'visitor'" : "'agent'", kind === 'visitor' ? 0 : 3,
        "'thread-message-" + index + "'", kind === 'note' ? "'internal'" : "'public'",
        "'" + text.replaceAll("'", "''") + "'", 1710000000 + index,
    ]);
    e.sql('INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) VALUES '
        + rows.map(row => '(' + row.join(',') + ')').join(','));
}

const button = (page, name) => page.getByRole('button', {name, exact: true});
const focused = locator => locator.evaluate(element => element === document.activeElement);
const readReceipt = page => page.waitForResponse(response => response.ok()
    && response.request().method() === 'POST' && response.request().postDataJSON()?.action === 'read');
const visitorRequest = (e, data) => e.context.request.post(e.origin + '/support-api.php', {
    headers: {Origin: e.origin},
    data: {site: 'staff-native-000003', workspace: 3, conversation: e.ids.native, capability: 'b'.repeat(64), ...data},
});

async function openThread(t, e) {
    const page = await e.context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    t.after(() => assert.deepEqual(errors, []));
    // Hold automatic polling until a test advances it. Requests still hit the
    // real PHP handlers, including the initial read acknowledgement.
    const now = Date.now();
    await page.clock.install({time: new Date(now)});
    await page.clock.pauseAt(new Date(now + 10000));
    const read = readReceipt(page);
    await page.goto(e.origin + '/admin/support?workspace=3&ticket=' + e.ids.native);
    await read;
    await button(page, 'Find messages').waitFor();
    return {
        page,
        text: page.getByLabel('Message text', {exact: true}),
        type: page.getByLabel('Message type', {exact: true}),
        status: page.getByRole('search', {name: 'Find in this conversation'}).getByRole('status'),
        selected: page.locator('#messages article[aria-current="true"]'),
        draft: page.getByLabel('Reply', {exact: true}),
        internal: page.getByLabel('Internal note (agents only)', {exact: true}),
    };
}

export function registerStaffConversationCases(environment) {
    for (const width of [320, 1440]) test('staff find saved messages by text and type without touching a draft at ' + width + 'px',
        {timeout: 45000}, async t => {
            const e = await environment(t, {width, dark: width === 320});
            addMessages(e, [
                ['agent', 'Café [A+2] and Café [A+2] in one reply.'],
                ['note', 'Private handoff for CAFÉ [a+2] <b>literal text</b>'],
                ['visitor', 'Checking on café [A+2].'],
                ['agent', 'This is a separate reply.'],
                ['note', 'Earlier context\n'.repeat(60) + 'Café [A+2] near the end.'],
                ['visitor', 'Thank you for following up.'],
            ]);
            const {page, text, type, status, selected, draft, internal} = await openThread(t, e);
            const queue = page.locator('#inbox button');
            await queue.first().waitFor();
            for (const row of [queue.first(), queue.last()]) {
                // Return by keyboard so the focus-visible outline is painted.
                await row.press('Tab');
                await page.keyboard.press('Shift+Tab');
                assert.ok(await focused(row));
                assert.ok(await row.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    const clip = el.closest('#inbox').getBoundingClientRect();
                    const style = getComputedStyle(el);
                    const width = parseFloat(style.outlineWidth);
                    const edge = width + parseFloat(style.outlineOffset);
                    return style.outlineStyle !== 'none' && width >= 2
                        && box.left - edge >= clip.left && box.right + edge <= clip.right
                        && box.top - edge >= clip.top && box.bottom + edge <= clip.bottom;
                }), 'the keyboard focus ring fits inside the scrollable ticket list');
            }
            const before = e.state();
            const browserState = () => page.evaluate(() => JSON.stringify([location.href, history.state, localStorage, sessionStorage]));
            const original = await browserState();
            const requests = [];
            page.on('request', request => requests.push(request.url()));
            const log = page.locator('#messages');
            const originalText = await log.textContent();
            assert.equal(await log.locator('b').count(), 0);
            assert.match(await page.locator('#staff-thread-count').innerText(), /7 messages loaded · 2 internal notes/);
            await draft.fill('Private unsent draft');
            await internal.check();
            await page.getByLabel('Status', {exact: true}).selectOption('pending');
            await button(page, 'Latest message').press('Enter');
            assert.ok(await focused(log.locator('article').last()));
            await page.keyboard.press('Escape');
            assert.ok(await focused(button(page, 'Find messages')));
            await page.keyboard.press('Enter');
            assert.ok(await focused(text));
            await text.fill('  CAFÉ [a+2] ');
            assert.equal(await status.innerText(), 'Match 1 of 4 · Staff reply');
            await page.keyboard.press('Enter');
            assert.equal(await status.innerText(), 'Match 2 of 4 · Internal note');
            assert.match(await selected.innerText(), /<b>literal text<\/b>/);
            await page.keyboard.press('Shift+Enter');
            assert.equal(await status.innerText(), 'Match 1 of 4 · Staff reply');
            await page.keyboard.press('Tab');
            assert.ok(await focused(type));
            await type.selectOption({label: 'Requester'});
            assert.equal(await status.innerText(), 'Match 1 of 1 · Requester');
            assert.ok(await button(page, 'Next match').isDisabled());
            await type.selectOption({label: 'Staff replies'});
            assert.equal(await status.innerText(), 'Match 1 of 1 · Staff reply');
            await type.selectOption({label: 'Internal notes'});
            assert.equal(await status.innerText(), 'Match 1 of 2 · Internal note');
            for (const name of ['Reset', 'Previous match', 'Next match', 'Read match']) {
                await page.keyboard.press('Tab');
                assert.ok(await focused(button(page, name)), name);
                if (name !== 'Reset') await page.keyboard.press('Enter');
                if (name === 'Previous match') assert.equal(await status.innerText(), 'Match 2 of 2 · Internal note');
            }
            assert.ok(await focused(selected));
            await page.keyboard.press('Escape');
            assert.ok(await focused(text));
            await page.keyboard.press('Enter');
            await button(page, 'Read match').press('Enter');
            assert.ok(await focused(selected));
            // A long message must reveal the phrase, even when its heading is
            // several screens away. Highlighting cannot rewrite the live log.
            assert.equal(await log.evaluate(element => {
                const [range] = CSS.highlights.get('staff-message-match');
                const phrase = range.getBoundingClientRect();
                const viewport = element.getBoundingClientRect();
                return range.toString() === 'Café [A+2]' && phrase.top >= Math.max(0, viewport.top)
                    && phrase.bottom <= Math.min(innerHeight, viewport.bottom);
            }), true);
            assert.equal(await log.textContent(), originalText);
            assert.equal(await log.locator('article:visible').count(), 7);
            await page.keyboard.press('Escape');
            await text.fill('');
            assert.equal(await status.innerText(), 'Match 1 of 2 · Internal note');
            await button(page, 'Reset').press('Enter');
            assert.equal(await type.inputValue(), '');
            assert.ok(await focused(text));
            for (const absent of ['Private unsent draft', 'Private client body', 'Internal note']) {
                await text.fill(absent);
                assert.equal(await status.innerText(), 'No matches in loaded messages.');
                assert.equal(await selected.count(), 0);
                assert.ok(await button(page, 'Read match').isDisabled());
            }
            await text.fill('Private handoff');
            await page.emulateMedia({forcedColors: 'active'});
            await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            assert.ok(await selected.evaluate(row => getComputedStyle(row).outlineStyle !== 'none'));
            for (const item of await page.locator('#staff-thread-tools :is(button, input, select):visible').all()) {
                const box = await item.boundingBox();
                assert.ok(box && box.x >= 0 && box.x + box.width <= width + 1 && box.height >= 44);
            }
            await text.press('Escape');
            assert.ok(await focused(button(page, 'Find messages')));
            assert.equal(await text.inputValue(), '');
            assert.equal(await page.evaluate(() => CSS.highlights.size), 0);
            assert.equal(await draft.inputValue(), 'Private unsent draft');
            assert.ok(await internal.isChecked());
            assert.equal(await page.getByLabel('Status', {exact: true}).inputValue(), 'pending');
            assert.deepEqual(e.state(), before);
            assert.deepEqual(requests, []);
            assert.equal(await browserState(), original);
        });

    test('staff search retains its place through history pages and polling, then clears on ticket and authority changes',
        {timeout: 45000}, async t => {
            const e = await environment(t);
            const messages = Array.from({length: 101}, (_, id) => ['agent', 'Message ' + id]);
            messages[1] = ['visitor', 'First mention of a renewal.'];
            messages[87] = ['note', 'Internal renewal question.'];
            messages[99] = ['note', 'Late renewal context on the next page.'];
            messages[100] = ['agent', 'Last renewal reply.'];
            addMessages(e, messages);
            e.sql("INSERT INTO support_messages(workspace_id,conversation_id,author_kind,author_id,client_id,visibility,body,created_at) "
                + "SELECT 3,id,'visitor',0,'other-ticket-message','public','Separate account question',1710000000 "
                + "FROM support_conversations WHERE subject='Queued request 100'");
            const {page, text, type, status, selected, draft} = await openThread(t, e);
            const count = page.locator('#staff-thread-count');
            const partial = page.locator('#staff-thread-partial');
            assert.equal(await count.innerText(), '100 messages loaded · 1 internal note');
            assert.ok(await partial.isVisible());
            assert.equal(await button(page, 'Latest message').isVisible(), false);
            await button(page, 'Find messages').press('Enter');
            await text.fill('Late renewal');
            assert.equal(await status.innerText(), 'No matches in loaded messages.');
            await text.fill('renewal');
            await text.press('Enter');
            assert.equal(await status.innerText(), 'Match 2 of 2 · Internal note');
            await draft.fill('Keep my draft');
            await Promise.all([readReceipt(page), button(page, 'Load more messages').press('Enter')]);
            assert.equal(await count.innerText(), '102 messages loaded · 2 internal notes');
            assert.equal(await partial.isVisible(), false);
            assert.equal(await status.innerText(), 'Match 2 of 4 · Internal note');
            assert.match(await selected.innerText(), /Internal renewal question/);
            await button(page, 'Next match').press('Enter');
            assert.match(await selected.innerText(), /Late renewal context/);
            const scroll = await page.locator('#messages').evaluate(log => log.scrollTop);
            await draft.focus();
            const incoming = await visitorRequest(e, {
                action: 'visitor-send', client_id: 'requester-renewal-001', body: 'Additional renewal information.',
            });
            assert.equal(incoming.status(), 200);
            await Promise.all([readReceipt(page), page.clock.fastForward(5100)]);
            assert.equal(await status.innerText(), 'Match 3 of 5 · Internal note');
            assert.match(await selected.innerText(), /Late renewal context/);
            assert.equal(await page.locator('#messages').evaluate(log => log.scrollTop), scroll);
            assert.ok(await focused(draft));
            assert.equal(await draft.inputValue(), 'Keep my draft');
            const other = page.locator('#inbox button').filter({hasText: 'Queued request 100'});
            await other.press('Enter');
            assert.equal(await text.inputValue(), 'renewal', 'A blocked switch keeps the current search');
            await draft.fill('');
            await type.selectOption('note');
            await Promise.all([readReceipt(page), other.press('Enter')]);
            assert.equal(await count.innerText(), '1 message loaded');
            assert.equal(await text.inputValue(), '');
            assert.equal(await type.inputValue(), '');
            assert.equal(await page.locator('#staff-thread-status').textContent(), '');
            assert.equal(await page.evaluate(() => CSS.highlights.size), 0);
            assert.doesNotMatch(await page.locator('#messages').innerText(), /renewal/);
            await button(page, 'Find messages').press('Enter');
            await text.fill('Separate account');
            await type.selectOption('visitor');
            assert.equal(await status.innerText(), 'Match 1 of 1 · Requester');
            e.sql('DELETE FROM user_roles WHERE user_id=3;UPDATE platform_owner SET user_id=4');
            await button(page, 'Filter tickets').press('Enter');
            await page.locator('#staff-thread-tools').waitFor({state: 'hidden'});
            assert.equal(await text.inputValue(), '');
            assert.equal(await type.inputValue(), '');
            for (const id of ['messages', 'staff-thread-count', 'staff-thread-status']) {
                assert.equal(await page.locator('#' + id).textContent(), '');
            }
            assert.equal(await page.evaluate(() => CSS.highlights.size), 0);
        });

    test('searching after a lost note confirmation preserves the retry and cannot expose the note to the requester',
        {timeout: 45000}, async t => {
            const e = await environment(t);
            const {page, text, type, selected, draft, internal} = await openThread(t, e);
            const sent = [];
            await page.route('**/support-api.php', async route => {
                const request = route.request().postDataJSON();
                if (!['note', 'send'].includes(request?.action)) return route.continue();
                sent.push(request);
                if (sent.length > 1) return route.continue();
                const saved = await route.fetch();
                assert.equal(saved.status(), 200);
                await route.abort();
            });
            const before = e.state();
            await internal.check();
            await draft.fill('Private delivery update');
            await button(page, 'Send').press('Enter');
            const restore = button(page, 'Restore unconfirmed reply');
            await page.locator('#status').filter({hasText: 'Your text is kept'}).waitFor();
            await draft.fill('Newer public draft');
            await internal.uncheck();
            await Promise.all([readReceipt(page), page.clock.fastForward(5100)]);
            await button(page, 'Find messages').press('Enter');
            await type.selectOption('note');
            await text.fill('delivery update');
            assert.match(await selected.innerText(), /Private delivery update/);
            assert.ok(await restore.isEnabled());
            assert.equal(await draft.inputValue(), 'Newer public draft');
            assert.equal(await internal.isChecked(), false);
            assert.equal(sent.length, 1);
            const saved = e.state();
            assert.equal(saved.messages, before.messages + 1);
            page.once('dialog', dialog => dialog.accept());
            await restore.press('Enter');
            assert.equal(await draft.inputValue(), 'Private delivery update');
            assert.ok(await internal.isChecked());
            await Promise.all([readReceipt(page), button(page, 'Send').press('Enter')]);
            assert.deepEqual(sent.map(item => item.action), ['note', 'note']);
            assert.equal(sent[1].client_id, sent[0].client_id);
            assert.deepEqual(e.state(), saved);
            const visitor = await visitorRequest(e, {action: 'visitor-history'});
            assert.equal(visitor.status(), 200);
            assert.doesNotMatch(await visitor.text(), /Private delivery update|Newer public draft/);
            await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pagehide', {persisted: true})));
            assert.equal(await text.inputValue(), '');
            assert.equal(await type.inputValue(), '');
            assert.equal(await page.evaluate(() => CSS.highlights.size), 0);
        });
}
