import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerCanvasSaveCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';

    async function session(t, {width = 1200, reply, native = false} = {}) {
        const call = fixture(t);
        const serve = async input => {
            const result = await call(input);
            return reply && input.path === path && input.method === 'POST' ? reply(result) : result;
        };
        const {context, requests, unexpected} = await mount(t, serve, {width, js: true, dark: width < 400});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        if (native) await page.route('**/assets/builder-draft-save.js*', route => route.abort());
        await page.goto(origin + path);
        const dialog = page.locator('dialog.visual-editor');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const open = async () => {
            // A native conflict renders the error summary before deferred
            // Builder scripts reveal the opener. Press only when it can focus.
            await page.locator('[data-canvas-open]:visible').press('Enter');
            await ready();
        };
        return {
            page, dialog, open, ready, call,
            save: dialog.locator('[data-canvas-save]'),
            heading: dialog.locator('.studio-heading-field input'),
            revision: page.locator('#builder-editor-form [name=access_revision]'),
            waitFor: state => dialog.locator('[data-canvas-save-state][data-state="' + state + '"]').waitFor({state: 'attached'}),
            saves: () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas'),
        };
    }

    async function pendingSave(t) {
        let release;
        const gate = new Promise(resolve => { release = resolve; });
        t.after(() => release());
        const editor = await session(t, {
            reply: async result => { await gate; return result; },
        });
        return {...editor, release};
    }

    async function saveElsewhere(call, revision, body = '') {
        const peer = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Peer edit', slug: '/', is_homepage: '1',
            content_mode: 'blocks', access_revision: revision,
            block_stack_json: JSON.stringify([{type: 'content', heading: 'Peer content', body}]),
        }});
        assert.equal(peer.status, 302);
    }

    test('Canvas saves the submitted snapshot once and keeps newer typing in the selected block', async t => {
        const {dialog, open, call, save, heading, revision, waitFor, saves, release} = await pendingSave(t);
        await open();
        const initial = await revision.inputValue();
        await heading.fill('First edit');
        await save.press('Enter');
        await waitFor('saving');
        assert.ok(await save.isDisabled());
        // Leaving this view must not cancel the form's save or allow a second one.
        await dialog.locator('[data-canvas-done]').press('Enter');
        await open();
        await waitFor('saving');
        assert.ok(await save.isDisabled());
        await heading.fill('Newer edit');
        await heading.press('Control+s');
        release();
        await waitFor('dirty');
        assert.equal(await dialog.locator('[data-canvas-save-state]').textContent(), 'Newer edits unsaved');
        assert.ok(await heading.evaluate(el => el.matches(':focus')));
        assert.equal(await heading.inputValue(), 'Newer edit');
        const first = await revision.inputValue();
        assert.notEqual(first, initial);
        assert.deepEqual(saves().map(r => r.result.status), [200]);
        const preview = await call({path: path + '/preview'});
        assert.ok(preview.body.includes('First edit') && !preview.body.includes('Newer edit'));
        await heading.press('Control+s');
        await waitFor('saved');
        assert.ok(await dialog.isVisible());
        assert.notEqual(await revision.inputValue(), first);
        assert.deepEqual(saves().map(r => r.result.status), [200, 200]);
        const next = await call({path: path + '/preview'});
        assert.ok(next.body.includes('Newer edit'));
        assert.equal(next.selectedId, preview.selectedId);
        assert.equal(next.releaseCount, preview.releaseCount);
    });

    for(const [width,outcome,moved] of [[320,'saved',false],[1200,'saved',true],[320,'conflict',false],[1200,'conflict',true]])test('Canvas toolbar keyboard focus remains during '+outcome+' at '+width+'px, moved: '+moved,async t=>{
        let release;
        const gate=new Promise(resolve=>release=resolve);
        t.after(()=>release());
        const {page,dialog,open,call,save,heading,revision,waitFor,saves}=await session(t,{
            width,reply:async result=>{await gate;return result;},
        });
        await open();
        const initial=await revision.inputValue();
        const before=await call({path:path+'/preview'});
        await heading.fill('Keyboard submitted canvas heading');
        if(outcome==='conflict')await saveElsewhere(call,initial);
        await save.press('Enter');
        await waitFor('saving');
        assert.ok(await save.isDisabled());
        assert.equal(await save.evaluate(el=>el===document.activeElement),true);
        assert.equal(await save.getAttribute('aria-disabled'),'true');
        assert.ok(await save.evaluate(el=>getComputedStyle(el).outlineStyle!=='none'&&parseFloat(getComputedStyle(el).outlineWidth)>=2));
        assert.equal(await save.evaluate(el=>getComputedStyle(el).pointerEvents),'none');
        assert.equal(await page.locator('#builder-save-button').isDisabled(),true);
        await page.keyboard.press('Space');
        await save.evaluate(el=>el.click());
        await page.keyboard.press('Control+s');
        if(moved){
            await heading.focus();
            await heading.fill('Newer keyboard canvas heading');
            await heading.press('Control+s');
        }
        release();
        await waitFor(outcome==='conflict'?'paused':moved?'dirty':'saved');
        assert.deepEqual(saves().map(r=>r.result.status),[outcome==='conflict'?409:200]);
        assert.equal(await heading.inputValue(),moved?'Newer keyboard canvas heading':'Keyboard submitted canvas heading');
        assert.equal(await save.getAttribute('aria-disabled'),null);
        const preview=await call({path:path+'/preview'});
        assert.equal(preview.selectedId,before.selectedId);
        assert.equal(preview.releaseCount,before.releaseCount);
        if(outcome==='conflict'){
            assert.match(preview.body,/Peer content/);
            assert.doesNotMatch(preview.body,/Keyboard submitted canvas heading/);
            const review=dialog.locator('[data-canvas-review-save]');
            assert.equal(await revision.inputValue(),initial);
            assert.ok(await save.isDisabled());
            assert.equal(await (moved?heading:review).evaluate(el=>el===document.activeElement),true);
        }else{
            assert.notEqual(await revision.inputValue(),initial);
            assert.ok(await save.isEnabled());
            assert.equal(await (moved?heading:save).evaluate(el=>el===document.activeElement),true);
            assert.match(preview.body,/Keyboard submitted canvas heading/);
            assert.doesNotMatch(preview.body,/Newer keyboard canvas heading/);
        }
        assert.ok(await dialog.isVisible());
        assert.ok(await dialog.evaluate(el=>el.scrollWidth<=el.clientWidth));
    });

    test('Canvas saves do not dismiss an unfinished on-page edit or announce it as saved', async t => {
        const {dialog, open, ready, heading, waitFor, saves, release} = await pendingSave(t);
        await open();
        await heading.fill('First version');
        await heading.press('Control+s');
        await waitFor('saving');
        await ready();
        const frame = dialog.frameLocator('iframe:visible');
        await frame.locator('[data-canvas-block="0"] h1').click();
        const input = frame.locator('[data-canvas-text]');
        await input.fill('Still typing');
        release();
        await waitFor('editing');
        assert.equal(await dialog.locator('[data-canvas-save-state]').textContent(), 'Newer edits unsaved');
        assert.ok(await input.evaluate(el => el.ownerDocument.activeElement === el));
        assert.equal(await input.inputValue(), 'Still typing');
        await input.press('Control+s');
        await waitFor('saved');
        await ready();
        assert.ok(await heading.evaluate(el => el.matches(':focus')));
        assert.equal(await frame.locator('[data-canvas-block="0"] h1').innerText(), 'Still typing');
        assert.deepEqual(saves().map(r => r.result.status), [200, 200]);
    });

    for (const [width, clipboard] of [[320, 'denied'], [390, 'missing'], [1200, 'available']]) {
        test('Canvas keeps local text reachable after a conflicting save with clipboard ' + clipboard, async t => {
            const {page, dialog, open, call, save, heading, revision, waitFor, saves} = await session(t, {width});
            await page.evaluate(mode => {
                window.copied = [];
                Object.defineProperty(navigator, 'clipboard', {value: mode === 'missing' ? undefined : {
                    async writeText(value) {
                        if (mode === 'denied') throw new Error('Clipboard denied');
                        window.copied.push(value);
                    },
                }});
            }, clipboard);
            await open();
            const local = dialog.getByRole('button', {name: 'Copy local text'});
            assert.equal(await local.count(), 0);
            const original = await revision.inputValue();
            const text = 'Hand-thrown bowls · <b>Summer & fall</b> 🌿';
            await heading.fill(text);
            await saveElsewhere(call, original);
            await save.press('Enter');
            await waitFor('paused');
            assert.equal(await local.count(), 1, 'Offer a local way to rescue text without closing the visual editor.');
            const payload = page.locator('[data-stack-input]');
            const snapshot = await payload.inputValue();
            await local.press('Enter');
            const popup = page.getByRole('dialog', {name: 'Text from this tab'});
            const passage = popup.getByRole('textbox', {name: 'Your text'});
            assert.equal(await passage.inputValue(), text);
            assert.ok(await passage.evaluate(node => node.readOnly && !node.name));
            assert.doesNotMatch(await popup.innerHTML(), /authoring-release-token|access_revision|block_stack_json|Peer content|<b>Summer/);
            if (process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS) {
                const directory = process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS;
                mkdirSync(directory, {recursive: true});
                await page.screenshot({path: resolve(directory, 'local-text-' + width + '.png')});
            }
            if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
            assert.ok(await popup.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            const button = popup.getByRole('button', {name: 'Copy text', exact: true});
            if (clipboard === 'missing') {
                assert.equal(await button.count(), 0);
                await popup.getByRole('button', {name: 'Select text'}).press('Enter');
            } else {
                await button.press('Enter');
            }
            if (clipboard === 'available') {
                await popup.getByText('Text copied. Nothing was saved or sent.').waitFor();
                assert.deepEqual(await page.evaluate(() => window.copied), [text]);
            } else {
                await popup.locator('textarea:focus').waitFor();
                assert.ok(await passage.evaluate(el => el.selectionStart === 0 && el.selectionEnd === el.value.length));
                assert.deepEqual(await page.evaluate(() => window.copied), []);
            }
            await page.keyboard.press('Escape');
            await popup.waitFor({state: 'detached'});
            assert.ok(await local.evaluate(node => node === document.activeElement));
            assert.equal(await payload.inputValue(), snapshot);
            assert.equal(await revision.inputValue(), original);
            assert.ok(await save.isDisabled());
            assert.deepEqual(saves().map(r => r.result.status), [409]);
            await heading.fill('Another edit after the pause');
            await local.press('Enter');
            assert.equal(await passage.inputValue(), 'Another edit after the pause');
            await popup.getByRole('button', {name: 'Close', exact: true}).press('Enter');
            await popup.waitFor({state: 'detached'});
            assert.equal(await heading.inputValue(), 'Another edit after the pause');
        });
    }

    test('Canvas recovery keeps link targets private and ignores delayed copy feedback for a different passage', async t => {
        const {page, dialog, open, call, heading, revision, save, waitFor, saves} = await session(t, {width: 320});
        const seeded = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Open studio', slug: '/', is_homepage: '1',
            content_mode: 'blocks', access_revision: await revision.inputValue(),
            block_stack_json: JSON.stringify([
                {type: 'hero', heading: 'Pottery', button: {label: 'Jump to the studio', url: '/private-booking'}},
                {type: 'faq', draft_only: true, entries: [{question: 'What should I bring?', answer: 'Apron & towel'}]},
            ]),
        }});
        assert.equal(seeded.status, 302);
        await page.reload();
        await page.evaluate(() => {
            Object.defineProperty(navigator, 'clipboard', {value: {
                writeText: value => new Promise(resolve => { window.finishCopy = () => resolve(value); }),
            }});
        });
        await open();
        await heading.fill('Summer at the studio');
        await saveElsewhere(call, await revision.inputValue());
        await save.press('Enter');
        await waitFor('paused');
        await dialog.locator('[data-canvas-review-save]:focus').waitFor();
        await page.keyboard.press('Tab');
        const opener = dialog.locator('[data-canvas-copy-local]');
        assert.ok(await opener.evaluate(el => el.matches(':focus')));
        await page.keyboard.press('Enter');
        const popup = page.getByRole('dialog', {name: 'Text from this tab'});
        const section = popup.getByRole('combobox', {name: 'Block'});
        const passage = popup.getByRole('combobox', {name: 'Passage'});
        const copy = popup.getByRole('button', {name: 'Copy text', exact: true});
        const value = popup.getByRole('textbox', {name: 'Your text'});
        assert.deepEqual(await passage.locator('option').allTextContents(), ['Heading', 'Button']);
        await passage.selectOption({label: 'Button'});
        assert.equal(await value.inputValue(), 'Jump to the studio');
        assert.doesNotMatch(await popup.innerHTML(), /private-booking/);
        await copy.press('Enter');
        assert.equal(await copy.getAttribute('aria-disabled'), 'true');
        assert.match(await section.locator('option').nth(1).innerText(), /draft/);
        await section.selectOption({index: 1});
        assert.equal(await value.inputValue(), 'What should I bring?');
        await passage.selectOption({label: 'FAQ 1 · Answer'});
        await passage.focus();
        await page.evaluate(() => window.finishCopy());
        assert.equal(await copy.getAttribute('aria-disabled'), null);
        assert.equal(await popup.getByRole('status').innerText(), '');
        assert.ok(await passage.evaluate(el => el.matches(':focus')));
        assert.equal(await value.inputValue(), 'Apron & towel');
        assert.deepEqual(saves().map(r => r.result.status), [409]);
    });

    async function saveAndCheckRelease({page, fresh, editor, current, call, saves, text, peerBody}) {
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state="saved"]').waitFor({state: 'attached'});
        await fresh.reload();
        await fresh.locator('[data-canvas-open]:visible').press('Enter');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        assert.equal(await current.inputValue(), text);
        await editor.locator('[data-canvas-publish]').click();
        await editor.locator('[data-release-preview]').press('Enter');
        const preview = editor.locator('[data-page-review]');
        await preview.frameLocator('iframe:visible').getByRole('heading', {name: text}).waitFor();
        await preview.locator('[data-review-next]').press('Enter');
        await editor.locator('[data-release-review]').press('Enter');
        await fresh.waitForURL(origin + base + '/releases');
        const approval = fresh.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.equal(await approval.isChecked(), false);
        assert.equal((await call({path: base})).selectedId, null);
        await approval.check();
        await fresh.getByRole('button', {name: 'Publish checked release'}).click();
        await fresh.getByRole('status').waitFor();
        await fresh.goto(publicOrigin + '/');
        await fresh.getByRole('heading', {name: text}).waitFor();
        await fresh.getByText(peerBody, {exact: true}).waitFor();
        assert.doesNotMatch(await fresh.locator('body').innerText(), /Peer content|Copy local text/);
        assert.deepEqual(saves().map(r => [r.path, r.result.status]), [[path, 409], [path, 200], [base + '/releases', 200]]);
        assert.ok(await page.locator('#builder-save-button').isDisabled(), 'The old tab stays paused.');
    }

    test('Canvas recovers selected writing beside a newer edit through checked publication', async t => {
        const {page, dialog, open, call, save, heading, revision, waitFor, saves} = await session(t, {width: 390});
        await saveElsewhere(call, await revision.inputValue(), 'Winter classes resume in January.');
        await page.reload();
        await open();
        const text = 'Saturday wheel classes';
        const peerBody = 'Book by Thursday. Clay and tools provided.';
        await heading.fill(text);
        await saveElsewhere(call, await revision.inputValue(), peerBody);
        await save.press('Enter');
        await waitFor('paused');
        await dialog.locator('[data-canvas-review-save]').press('Enter');
        const popup = page.context().waitForEvent('page');
        await page.getByRole('button', {name:'Recover writing in a new tab'}).press('Enter');
        const fresh = await popup;
        const review = fresh.getByRole('dialog', {name:'Review unsaved writing'});
        await review.getByRole('checkbox', {name:'Use unsaved 1. Text · Heading'}).press('Space');
        await review.getByRole('button', {name:'Use selected writing'}).press('Enter');
        await review.waitFor({state:'detached'});
        await fresh.locator('[data-canvas-open]:visible').press('Enter');
        const editor = fresh.locator('dialog.visual-editor');
        const current = editor.locator('.studio-heading-field input');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        assert.equal(await current.inputValue(), text);
        assert.deepEqual(saves().map(r => r.result.status), [409]);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.equal(await current.inputValue(), 'Peer content');
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.equal(await current.inputValue(), text);
        await saveAndCheckRelease({page, fresh, editor, current, call, saves, text, peerBody});
    });

    test('Canvas recovery takes one passage into the fresh page, through undo and explicit publication', async t => {
        const {page, dialog, open, call, save, heading, revision, waitFor, saves} = await session(t);
        await open();
        const text = 'Summer ceramics workshop';
        const peerBody = 'Bring an apron to the studio.';
        await heading.fill(text);
        await saveElsewhere(call, await revision.inputValue(), peerBody);
        await save.press('Enter');
        await waitFor('paused');
        await dialog.getByRole('button', {name: 'Copy local text'}).press('Enter');
        const panel = page.getByRole('dialog', {name: 'Text from this tab'});
        await panel.getByRole('button', {name: 'Select text'}).press('Enter');
        const selected = await panel.locator('textarea').evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd));
        assert.equal(selected, text);
        await panel.getByRole('button', {name: 'Close', exact: true}).press('Enter');
        await dialog.locator('[data-canvas-review-save]').press('Enter');
        const popup = page.context().waitForEvent('page');
        await page.locator('[data-draft-recovery]:focus').press('Enter');
        const fresh = await popup;
        await fresh.waitForURL(origin + path);
        await fresh.locator('[data-canvas-open]:visible').press('Enter');
        const editor = fresh.locator('dialog.visual-editor');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const current = editor.locator('.studio-heading-field input');
        assert.equal(await current.inputValue(), 'Peer content');
        assert.deepEqual(saves().map(r => r.result.status), [409]);
        await current.fill(selected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.equal(await current.inputValue(), 'Peer content');
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.equal(await current.inputValue(), text);
        await saveAndCheckRelease({page, fresh, editor, current, call, saves, text, peerBody});
    });

    test('A heading alone explains how to unblock release, then rechecks the saved body without publishing', async t => {
        const {page, call, revision, saves} = await session(t, {width: 390});
        await saveElsewhere(call, await revision.inputValue());
        await page.goto(origin + base + '/releases');
        const problem = page.locator('.release-check-error');
        assert.match(await problem.innerText(), /Peer edit/);
        assert.match(await problem.innerText(), /Add body text to block 1/);
        const approve = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.equal(await approve.count(), 0);
        const opened = page.context().waitForEvent('page');
        await page.getByRole('link', {name: 'Edit page Peer edit (new tab)'}).press('Enter');
        const edit = await opened;
        await edit.waitForURL(origin + path);
        await edit.locator('[data-canvas-open]:visible').press('Enter');
        const editor = edit.locator('dialog.visual-editor');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await editor.locator('.studio-body-field textarea').fill('Join our open studio on Sundays.');
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state="saved"]').waitFor({state: 'attached'});
        await edit.close();
        await page.getByRole('button', {name: 'Recheck saved pages'}).press('Enter');
        await page.getByText(/Saved pages rechecked/).waitFor();
        assert.equal(await problem.count(), 0);
        assert.equal(await approve.isChecked(), false);
        assert.deepEqual(saves().map(r => [r.path, r.result.status]), [[path, 200], [base + '/releases', 200]]);
        const state = await call({path: base});
        assert.equal(state.selectedId, null);
        assert.equal(state.releaseCount, 0);
    });

    for (const failure of ['conflict', 'wrong receipt']) {
        test('Canvas pauses after a ' + failure + ', preserves local edits and reaches comparison', async t => {
            const {page, dialog, open, call, save, heading, revision, waitFor, saves} = await session(t, {
                width: 320,
                reply(result) {
                    if (failure === 'conflict') return result;
                    const response = JSON.parse(result.body);
                    response.receipt.previous_revision = '999999';
                    return {...result, bytes: Buffer.from(JSON.stringify(response))};
                },
            });
            if (failure === 'wrong receipt') {
                await page.setViewportSize({width: 320, height: 568});
                await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            }
            await open();
            const original = await revision.inputValue();
            const previousHeading = await heading.inputValue();
            await heading.fill('Keep this version');
            if (failure === 'conflict') await saveElsewhere(call, original);
            await save.press('Enter');
            await waitFor('paused');
            assert.equal(await revision.inputValue(), original);
            assert.ok(await save.isDisabled());
            assert.ok(await dialog.locator('[data-canvas-review-save]').evaluate(el => {
                const action = el.getBoundingClientRect();
                const region = el.closest('[data-canvas-save-issue]').getBoundingClientRect();
                return el.matches(':focus') && action.top >= region.top && action.bottom <= region.bottom;
            }), 'the recovery action has focus and is visible in the warning');
            assert.match(await dialog.locator('[data-canvas-save-message]').innerText(),
                failure === 'conflict' ? /changed in another save/ : /could not be confirmed/);
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
            await heading.press('Control+s');
            await dialog.locator('[data-canvas-review-save]').press('Enter');
            await page.locator('[data-draft-recovery]:focus').waitFor();
            const review = page.getByRole('button', {name: 'Review changes', exact: true});
            const panel = page.getByRole('dialog', {name: 'Changes in this tab'});
            await review.press('Enter');
            await panel.locator('summary').press('Enter');
            const retained = panel.getByRole('textbox', {name: 'Heading · In this tab', exact: true});
            assert.equal(await retained.inputValue(), 'Keep this version');
            assert.equal(await panel.getByRole('textbox', {name: 'Heading · Before', exact: true}).inputValue(), previousHeading);
            assert.doesNotMatch(await panel.innerText(), /authoring-release-token|access_revision|Peer content/);
            assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth));
            await retained.press('Escape');
            await panel.waitFor({state: 'hidden'});
            assert.ok(await review.evaluate(el => el.matches(':focus')));
            assert.equal(await revision.inputValue(), original);
            await open();
            await waitFor('paused');
            assert.ok(await save.isDisabled());
            assert.equal(await heading.inputValue(), 'Keep this version');
            assert.deepEqual(saves().map(r => r.result.status), [failure === 'conflict' ? 409 : 200]);
        });
    }

    test('Canvas change review preserves removed photo and inquiry wording without exposing destinations', async t => {
        const {page, call, revision, saves} = await session(t, {width: 390});
        const seeded = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Classes', slug: '/', is_homepage: '1',
            content_mode: 'blocks', access_revision: await revision.inputValue(),
            block_stack_json: JSON.stringify([
                {type: 'hero', heading: 'Visit the studio'},
                {type: 'gallery', heading: 'The workshop', items: ['/assets/builder-demos/gardens-hero.webp'],
                    photo_settings: [{caption: 'Saturday at the studio', alt: 'A bench among the trees'}]},
                {type: 'form', heading: 'Request a place', enabled: true, submit_label: 'Ask the studio',
                    choice: {label: 'Which session?', options: ['Morning', 'Afternoon'], required: false},
                    message_label: 'Your group', message_hint: 'Tell us how many people will be joining.'},
            ]),
        }});
        assert.equal(seeded.status, 302);
        await page.reload();
        const cards = page.locator('.studio-card');
        await cards.nth(2).waitFor();
        const before = await revision.inputValue();
        for (const index of [2, 1]) {
            const card = cards.nth(index);
            if (!await card.evaluate(el => el.open)) await card.locator('summary').first().press('Enter');
            await card.locator('[data-block-action=remove]').press('Enter');
            assert.equal(await cards.count(), index);
        }
        await page.getByRole('button', {name: 'Review changes', exact: true}).press('Enter');
        const panel = page.getByRole('dialog', {name: 'Changes in this tab'});
        await panel.getByLabel('Review text for Removed block 2').press('Enter');
        await panel.getByLabel('Review text for Removed block 3').press('Enter');
        for (const [label, expected] of [
            ['Photo 1 · Caption', 'Saturday at the studio'], ['Photo 1 · Image description', 'A bench among the trees'],
            ['Choice question', 'Which session?'], ['Answer options', 'Morning\nAfternoon'],
            ['Message label', 'Your group'], ['Help text', 'Tell us how many people will be joining.'],
        ]) {
            const field = panel.getByRole('textbox', {name: label + ' · Before', exact: true});
            assert.equal(await field.inputValue(), expected);
            assert.ok(await field.evaluate(el => el.readOnly && !el.form));
        }
        const values = await panel.locator('textarea').evaluateAll(nodes => nodes.map(node => node.value));
        assert.doesNotMatch(values.join('\n'), /gardens-hero|authoring-release-token|access_revision|photo_settings/);
        assert.equal(await revision.inputValue(), before);
        assert.equal(saves().length, 0);
    });

    test('Canvas pauses on a native conflict and links back to the server-rendered comparison', async t => {
        const {page, dialog, open, call, save, heading, revision, waitFor, saves} = await session(t, {native: true});
        await open();
        await heading.fill('My local copy');
        await saveElsewhere(call, await revision.inputValue());
        await save.press('Enter');
        await page.locator('#builder-draft-errors').waitFor();
        await open();
        await waitFor('paused');
        assert.ok(await save.isDisabled());
        assert.equal(await heading.inputValue(), 'My local copy');
        const reason = await page.locator('#builder-draft-errors li').first().textContent();
        assert.match(reason, /draft changed/);
        assert.equal(await dialog.locator('[data-canvas-save-message]').textContent(), reason);
        await heading.press('Control+s');
        await dialog.locator('[data-canvas-review-save]').press('Enter');
        await page.locator('#builder-draft-errors a:focus').waitFor();
        assert.deepEqual(saves().map(r => r.result.status), [422]);
    });

    test('Canvas surfaces the actual validation error and returns to the original correction link', async t => {
        const {page, dialog, open, save, heading, waitFor, saves} = await session(t);
        await page.locator('#builder-page-title').fill('');
        await open();
        await save.press('Enter');
        await dialog.locator('[data-page-field=title]:focus:invalid').waitFor();
        assert.ok(await dialog.isVisible());
        await dialog.locator('[data-page-advanced]').press('Enter');
        await page.locator('#builder-page-title:focus:invalid').waitFor();
        assert.equal(saves().length, 0);
        await page.locator('#builder-page-title').fill('   ');
        await open();
        await heading.fill('Keep this heading');
        await save.press('Enter');
        await waitFor('error');
        assert.equal(await dialog.locator('[data-canvas-save-message]').innerText(), 'Enter a page title.');
        await dialog.locator('[data-canvas-review-save]').press('Enter');
        await page.locator('#builder-draft-feedback:focus').waitFor();
        await page.locator('[data-draft-errors] button').press('Enter');
        await page.locator('#builder-page-title:focus').fill('Recovered');
        await open();
        assert.equal(await heading.inputValue(), 'Keep this heading');
        await save.press('Enter');
        await waitFor('saved');
        assert.ok(await save.evaluate(el => el.matches(':focus')));
        assert.deepEqual(saves().map(r => r.result.status), [422, 200]);
    });

    test('Canvas keeps the oversized draft available to shorten after a size rejection', async t => {
        const {page, dialog, open, save, heading, revision, waitFor, saves} = await session(t);
        const initial = await revision.inputValue();
        await page.locator('.builder-secondary > summary').click();
        const description = page.locator('#builder-page-seo-description');
        await description.fill('x'.repeat(262145));
        await open();
        await heading.fill('Retain this edit');
        await save.press('Enter');
        await waitFor('error');
        assert.match(await dialog.locator('[data-canvas-save-message]').innerText(), /256 KiB/);
        assert.equal(await heading.inputValue(), 'Retain this edit');
        assert.equal(await revision.inputValue(), initial);
        assert.ok(await save.isEnabled());
        assert.deepEqual(saves().map(r => r.result.status), [413]);
        await dialog.locator('[data-canvas-review-save]').press('Enter');
        assert.equal((await description.inputValue()).length, 262145);
    });

    test('Canvas submits through the native editor when inline saving is unavailable', async t => {
        const {page, dialog, open, call, save, heading, saves} = await session(t, {native: true});
        const title = page.locator('#builder-page-title');
        await title.fill('');
        await open();
        await heading.fill('Keep through native validation');
        await save.press('Enter');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await title.evaluate(el => el.matches(':focus:invalid')));
        assert.equal(saves().length, 0);
        await title.fill('Native article');
        await open();
        assert.equal(await heading.inputValue(), 'Keep through native validation');
        const response = page.waitForResponse(r => r.url() === origin + path && r.request().method() === 'POST');
        await save.press('Enter');
        assert.equal((await response).status(), 302);
        assert.equal(saves().length, 1);
        assert.ok((await call({path: path + '/preview'})).body.includes('Keep through native validation'));
    });
}
