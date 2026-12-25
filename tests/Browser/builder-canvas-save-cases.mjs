import assert from 'node:assert/strict';

export function registerCanvasSaveCases({test, fixture, mount, origin, base}) {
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

    async function saveElsewhere(call, revision) {
        const peer = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Peer edit', slug: '/', is_homepage: '1',
            content_mode: 'blocks', access_revision: revision,
            block_stack_json: JSON.stringify([{type: 'content', heading: 'Peer content'}]),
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
            await open();
            await waitFor('paused');
            assert.ok(await save.isDisabled());
            assert.equal(await heading.inputValue(), 'Keep this version');
            assert.deepEqual(saves().map(r => r.result.status), [failure === 'conflict' ? 409 : 200]);
        });
    }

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
