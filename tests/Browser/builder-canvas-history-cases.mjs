import assert from 'node:assert/strict';
import {registerHistoryTextCases} from './builder-canvas-history-text-cases.mjs';
import {registerPageBlockCases} from './builder-canvas-page-blocks-cases.mjs';

export function registerCanvasHistoryCases({test, fixture, mount, origin, publicOrigin, base}) {
    registerPageBlockCases({test, fixture, mount, origin, publicOrigin, base});
    const path = base + '/pages/1';
    const endpoint = path + '/history';
    const token = 'authoring-release-token';
    const hero = {
        type: 'hero', heading: 'A space for slow mornings', body: 'Stay for a weekend in the woods.',
        image_url: '/assets/builder-demos/stay-hero.webp', image_alt: 'A cabin in the trees',
        button: {label: 'Plan your stay', url: '/contact'}, style: {tone: 'tint', layout: 'split'},
    };
    const text = {type: 'content', heading: 'At the cabin', body: 'Coffee and a trail map are waiting for you.'};
    const form = {type: 'form', heading: 'Check dates', enabled: true, submit_label: 'Ask about dates'};
    const before = [hero, text, {type: 'features', heading: 'What to bring', items: ['A warm layer', 'Walking shoes']}, form];
    const now = [{...hero, heading: 'Explore the forest'}, text, {...form, heading: 'Get in touch'}];
    const revision = result => String(result.pages.find(p => Number(p.id) === 1).current_revision_id);

    async function save(call, blocks, version) {
        const result = await call({path, method: 'POST', form: {
            _csrf: token, title: 'Pine Hollow', slug: '/', is_homepage: '1', access_revision: version,
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks), accent_color: '#245041',
        }});
        assert.equal(result.status, 302, result.body.slice(0, 200));
        assert.notEqual(revision(result), version);
        return revision(result);
    }

    async function open(t, {width = 1440, touch = false, serve, first = before, last = now} = {}) {
        const call = fixture(t);
        const firstId = await save(call, first, revision(await call({path})));
        const lastId = await save(call, last, firstId);
        const {context, unexpected, requests} = await mount(t, serve ? serve(call) : call,
            {width, js: true, dark: width < 500, touch});
        const page = await context.newPage();
        page.setDefaultTimeout(7000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + path + '#design');
        const editor = page.locator('dialog.visual-editor[open]');
        const panel = editor.locator('dialog.page-history[open]');
        const frame = panel.frameLocator('[data-history-preview] iframe:visible');
        const canvas = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const editorReady = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await editorReady();
        const ready = () => panel.locator('[data-history-preview][aria-busy=false] iframe:visible').waitFor();
        const start = async () => {
            const shortcut = editor.locator('.visual-tools [data-history-open]');
            if (await shortcut.isVisible()) await shortcut.press('Enter');
            else {
                await editor.locator('[data-canvas-pages]').press('Enter');
                await editor.locator('#visual-pages [data-history-open]').press('Enter');
            }
        };
        const payload = page.locator('[data-stack-input]');
        const blocks = async () => JSON.parse(await payload.inputValue());
        const saves = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas' && r.path !== endpoint);
        return {page, call, editor, panel, frame, canvas, firstId, lastId, editorReady, ready, start, blocks, saves, requests};
    }

    registerHistoryTextCases({test, open, save, hero, text, form, base, endpoint, origin, publicOrigin});

    test('Page history previews a saved version and inserts one block as a single undoable edit', async t => {
        const {editor, panel, frame, start, ready, editorReady, blocks, saves, firstId, requests} = await open(t);
        const original = await blocks();
        assert.equal(requests.filter(r => r.path === endpoint).length, 0);
        await start();
        await ready();
        assert.equal(await panel.locator('#history-version').inputValue(), firstId);
        assert.equal(await frame.locator('main h1').textContent(), hero.heading);
        assert.equal(await frame.locator('script,form,a[href]').count(), 0);
        await panel.locator('[data-history-view=editor]').press('Enter');
        await ready();
        assert.equal(await frame.locator('main h1').textContent(), now[0].heading);
        await panel.locator('[data-history-view=saved]').press('Enter');
        await ready();
        const entry = panel.locator('[data-history-list] button').filter({hasText: 'What to bring'});
        await entry.press('Enter');
        await frame.locator('[data-canvas-block="2"][data-history-chosen]').waitFor();
        await entry.press('Control+s');
        assert.equal(saves().length, 0);
        await panel.locator('#history-position').selectOption('insert:2');
        await panel.locator('[data-history-apply]').press('Enter');
        await panel.waitFor({state: 'detached'});
        await editorReady();
        assert.equal((await blocks())[2].heading, 'What to bring');
        assert.equal(await editor.locator('#visual-section').evaluate(el => el.selectedIndex), 2);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await blocks(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.equal((await blocks())[2].heading, 'What to bring');
        assert.equal(saves().length, 0);
    });

    test('Page history filters a long list and suggests the exact gap until a manual choice', async t => {
        const first = [hero, ...Array.from({length: 28}, (_, i) => ({...text, heading: 'Stop ' + (i + 1)})), form];
        const last = first.filter((_, i) => i !== 24);
        const {panel, start, ready, frame, blocks, saves} = await open(t, {width: 390, first, last});
        const original = await blocks();
        await start();
        await ready();
        const filter = panel.getByRole('checkbox', {name: 'Hide matches'});
        const visible = panel.locator('[data-history-list] button:visible');
        const position = panel.locator('#history-position');
        await filter.press('Space');
        assert.equal(await visible.count(), 1);
        assert.match(await visible.innerText(), /Stop 24/);
        assert.equal(await visible.getAttribute('aria-pressed'), 'true');
        assert.equal(await position.inputValue(), 'insert:24');
        assert.match(await panel.locator('[data-history-help]').innerText(), /Suggested/);
        await panel.locator('[data-history-try]').press('Enter');
        await ready();
        assert.equal(await frame.locator('[data-history-chosen]').getAttribute('data-canvas-block'), '24');
        await panel.locator('[data-history-return]').press('Enter');
        await ready();
        await frame.locator('[data-canvas-block="23"] h2').click();
        assert.ok(!await filter.isChecked());
        assert.equal(await visible.count(), 30);
        await position.selectOption('insert:0');
        await filter.press('Space');
        assert.equal(await position.inputValue(), 'insert:0');
        await panel.locator('[data-history-newer]').press('Enter');
        await ready();
        assert.ok(await filter.isHidden());
        assert.equal(await visible.count(), 29);
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Page history never suggests a gap between ambiguous repeated blocks', async t => {
        const {panel, start, ready} = await open(t, {first: [text, hero, text], last: [text, text]});
        await start();
        await ready();
        await panel.getByRole('checkbox', {name: 'Hide matches'}).check();
        assert.doesNotMatch(await panel.locator('[data-history-help]').innerText(), /Suggested/);
        assert.equal(await panel.locator('[data-history-list] button:visible').count(), 1);
    });

    test('Page history rejects another tab’s save before changing the open editor', async t => {
        const {call, editor, panel, start, ready, blocks, lastId, saves} = await open(t);
        const original = await blocks();
        await start();
        await ready();
        await panel.locator('[data-history-try]').press('Enter');
        await ready();
        await save(call, [text], lastId);
        await panel.locator('[data-history-apply]').press('Enter');
        await panel.locator('[data-history-fresh]').waitFor();
        assert.ok(await panel.locator('#history-version').isDisabled());
        assert.ok(await panel.locator('[data-history-return]').isHidden());
        assert.equal(await panel.locator('iframe, [data-history-list] button, #history-version option').count(), 0);
        assert.ok(await panel.locator('[data-history-apply]').isDisabled());
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
        await panel.locator('[data-design-close]').press('Enter');
        assert.ok(await editor.locator('.visual-tools [data-history-open]').evaluate(el => document.activeElement === el));
    });

    test('Page history can try a placement and recover one saved field group without losing unsaved content', async t => {
        const {editor, panel, frame, start, ready, canvas, blocks, saves, lastId} = await open(t);
        await canvas.locator('main h1').click();
        await canvas.locator('[data-canvas-text]').fill('Newer than the last save');
        await canvas.locator('[data-canvas-text]').press('Enter');
        await start();
        await ready();
        assert.equal(await panel.locator('#history-version').inputValue(), lastId);
        const typing = await blocks();
        assert.equal(typing[0].heading, 'Newer than the last save');
        await panel.locator('[data-history-older]').press('Enter');
        await ready();
        await frame.locator('[data-canvas-block="2"] h2').click();
        await panel.locator('[data-history-try]').press('Enter');
        await ready();
        assert.equal(await frame.locator('[data-history-chosen]').getAttribute('data-canvas-block'), '1');
        assert.equal(await frame.locator('main h1').textContent(), typing[0].heading);
        assert.match(await frame.locator('[data-history-chosen]').innerText(), /What to bring/);
        assert.deepEqual(await blocks(), typing);
        await panel.locator('#history-position').selectOption('replace:1');
        await ready();
        assert.equal(await frame.locator('[data-canvas-block]').count(), 3);
        await panel.locator('[data-history-apply]').press('Enter');
        await panel.locator('[data-history-cancel]').press('Escape');
        assert.ok(await panel.locator('[data-history-confirm]').isHidden());
        assert.deepEqual(await blocks(), typing);
        await panel.locator('[data-history-apply]').press('Enter');
        await panel.locator('[data-history-replace]').press('Enter');
        await panel.waitFor({state: 'detached'});
        const recovered = await blocks();
        assert.deepEqual(recovered.map(b => b.heading), [typing[0].heading, 'What to bring', now[2].heading]);
        assert.deepEqual(recovered[1].items, before[2].items);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await blocks(), typing);
        assert.equal(saves().length, 0);
    });

    test('Page history reads the latest inline receipt and restores all blocks only after confirmation', async t => {
        const {page, editor, panel, start, ready, editorReady, blocks, saves, lastId} = await open(t);
        const original = await blocks();
        const heading = editor.locator('.studio-heading-field input');
        await heading.fill('A new title');
        await editor.locator('[data-canvas-setup]').press('Enter');
        await editor.locator('[data-page-field=title]').fill('Changed page title');
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor({state: 'attached'});
        const revision = await page.locator('[name=access_revision]').inputValue();
        assert.notEqual(revision, lastId);
        await editor.locator('[data-visual-page] [data-history-open]').press('Enter');
        await ready();
        assert.equal(await panel.locator('#history-version option').first().getAttribute('value'), revision);
        assert.equal(await panel.locator('#history-version').inputValue(), lastId);
        await panel.locator('[data-history-all]').press('Enter');
        await panel.locator('[data-history-cancel]').press('Enter');
        assert.equal((await blocks())[0].heading, 'A new title');
        await panel.locator('[data-history-all]').press('Enter');
        await panel.locator('[data-history-replace]').press('Enter');
        await panel.waitFor({state: 'detached'});
        await editorReady();
        assert.deepEqual(await blocks(), original);
        assert.equal(await page.locator('[name=access_revision]').inputValue(), revision);
        assert.equal(await page.locator('#builder-page-title').inputValue(), 'Changed page title');
        assert.equal(saves().length, 1);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.equal((await blocks())[0].heading, 'A new title');
        await editor.locator('[data-canvas-redo]').press('Enter');
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor({state: 'attached'});
        assert.equal(saves().length, 2);
        assert.equal(saves()[1].result.status, 200);
        assert.equal(JSON.parse(saves()[1].result.body).receipt.previous_revision, revision);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('h1').textContent(), now[0].heading);
        assert.equal(await page.locator('main [data-builder-block]').count(), 3);
        assert.equal(await page.locator('[data-canvas-block],.page-history').count(), 0);
        await page.goto(origin + path + '#design');
        await editorReady();
        await start();
        await ready();
        assert.match(await panel.locator('#history-version option').first().textContent(), /Published/);
    });

    test('Page history never adds a second form or 31st block and counts exact duplicate matches once', async t => {
        const last = [hero, text, ...Array.from({length: 27}, (_, i) => ({...text, heading: 'Block ' + i})), form];
        const {panel, start, ready, blocks, saves} = await open(t, {first: [text, text, form], last});
        await start();
        await ready();
        const entries = panel.locator('[data-history-list] button');
        assert.match(await entries.nth(0).innerText(), /Matches #2/);
        assert.match(await entries.nth(1).innerText(), /Different/);
        assert.ok(await panel.locator('[data-history-apply]').isDisabled());
        assert.match(await panel.locator('[data-history-help]').innerText(), /30 blocks/);
        await entries.nth(2).press('Enter');
        await panel.locator('#history-position').selectOption('replace:1');
        assert.match(await panel.locator('[data-history-help]').innerText(), /contact form/);
        assert.ok(await panel.locator('[data-history-apply]').isDisabled());
        await panel.locator('#history-position').selectOption('replace:29');
        assert.match(await panel.locator('[data-history-help]').innerText(), /already match/);
        await entries.first().press('Enter');
        assert.ok(await panel.locator('[data-history-apply]').isEnabled());
        assert.equal((await blocks()).length, 30);
        assert.equal(saves().length, 0);
    });

    test('Page history keeps a usable preview and reachable controls at compact widths and 200% text', async t => {
        const {page, panel, start, ready, blocks, saves} = await open(t, {width: 390});
        const original = await blocks();
        await start();
        await ready();
        for (const [width, height, zoom] of [[1440, 900, 1], [768, 950, 1], [390, 844, 1],
            [320, 680, 1], [844, 390, 1], [736, 520, 2], [320, 680, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(scale => { document.documentElement.style.fontSize = 100 * scale + '%'; }, zoom);
            await panel.locator('[data-history-size="390"]').press('Enter');
            await page.waitForFunction(() => document.querySelector('[data-history-preview]')?.style.getPropertyValue('--frame-width') === '390px');
            const fits = await panel.evaluate(el => {
                const rect = selector => el.querySelector(selector).getBoundingClientRect();
                const preview = rect('[data-history-preview]');
                const bar = rect('.site-design-caption');
                const controls = rect('.site-design-controls');
                return preview.height >= 140 && preview.top >= bar.bottom - 1 &&
                    (preview.right <= controls.left + 1 || preview.bottom <= controls.top + 1) &&
                    [el, ...el.querySelectorAll('aside, .history-blocks, .history-recovery, button')]
                        .every(node => node.scrollWidth <= node.clientWidth + 1);
            });
            assert.ok(fits, width + ' at text scale ' + zoom);
            await panel.locator('[data-history-expand]').press('Enter');
            assert.ok(await panel.locator('.site-design-controls').isHidden());
            await page.keyboard.press('Escape');
            assert.ok(await panel.locator('.site-design-controls').isVisible());
            await panel.locator('[data-history-all]').press('Enter');
            await panel.locator('[data-history-cancel]').press('Enter');
            await panel.locator('[data-history-size=fit]').press('Enter');
        }
        await page.keyboard.press('Escape');
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Page history denies unsupported sessions, forged scopes and cross-page identifiers without writing', async t => {
        const call = fixture(t);
        const initial = await call({path});
        const body = {_csrf: token, identity: '1:1:10:20', revision: revision(initial)};
        const send = (fields, extra) => call({method: 'POST', path: endpoint, form: {...body, ...fields}, ...extra});
        const result = await send();
        assert.equal(result.status, 200);
        assert.match(result.headers['Cache-Control'], /private, no-store/);
        assert.match(result.headers['Content-Security-Policy'], /default-src 'none'/);
        assert.ok(!result.body.includes('heading'));
        for (const [fields, status] of [
            [{identity: '1:1:10:22'}, 404], [{_csrf: 'other'}, 403], [{revision: '1'}, 409],
            [{source: '2'}, 404], [{source: '01'}, 400], [{source: ['1']}, 400],
            [{source: '1', before: '3'}, 400], [{revision: '0'}, 400],
        ]) {
            const response = await send(fields);
            assert.equal(response.status, status);
            assert.equal(response.body, '{}');
        }
        assert.equal((await send({source: '1'}, {control: 'hold'})).status, 404);
        assert.equal((await send({source: '1'}, {control: 'unhold', actor: null})).status, 403);
        const final = await call({path, actor: 1});
        assert.deepEqual(final.pages, initial.pages);
        assert.equal(final.audits, initial.audits);
        assert.equal(final.releaseCount, initial.releaseCount);
    });

    test('Page history opens from revision history while the original restore form guards unsaved and stale drafts', async t => {
        const {editor, panel, page, ready, blocks, lastId, saves} = await open(t, {width: 390});
        await editor.locator('[data-canvas-done]').press('Enter');
        const compare = page.getByRole('button', {name: 'Compare saved blocks'});
        const restore = page.locator('[form=builder-revision-restore-form]').first();
        assert.ok(await restore.isEnabled());
        const title = page.locator('#builder-page-title');
        const original = await title.inputValue();
        await title.fill('A different page name');
        assert.ok(await restore.isDisabled());
        assert.ok(await page.locator('[data-restore-paused]').isVisible());
        await title.fill(original);
        assert.ok(await restore.isEnabled());
        await title.fill('A different page name');
        await page.locator('#builder-save-button').press('Enter');
        await page.locator('[data-saved-preview-link]:visible').waitFor();
        assert.ok(await restore.isDisabled());
        const version = await page.locator('[name=access_revision]').inputValue();
        assert.notEqual(version, lastId);
        await compare.press('Enter');
        await ready();
        assert.equal(await panel.locator('#history-version option').first().getAttribute('value'), version);
        await panel.locator('[data-history-older]').press('Enter');
        await ready();
        const originalBlocks = await blocks();
        await page.keyboard.press('Escape');
        await editor.locator('[data-canvas-done]').press('Enter');
        assert.ok(await compare.evaluate(el => document.activeElement === el));
        assert.deepEqual(await blocks(), originalBlocks);
        assert.equal(saves().length, 1);
    });

    test('Page history keeps an empty version read-only and lets the owner move back to the draft', async t => {
        const {panel, start, ready, blocks, saves} = await open(t, {first: []});
        const original = await blocks();
        await start();
        await panel.locator('[data-history-none]').waitFor();
        await ready();
        for (const action of ['apply', 'all', 'try']) {
            assert.ok(await panel.locator('[data-history-' + action + ']').isDisabled());
        }
        await panel.locator('[data-history-newer]').press('Enter');
        await ready();
        assert.equal(await panel.locator('[data-history-list] button').count(), original.length);
        assert.ok(await panel.locator('[data-history-all]').isDisabled());
        assert.deepEqual(await blocks(), original);
        assert.equal(saves().length, 0);
    });

    test('Page history discards delayed responses and rejects mismatched blocks before applying a change', async t => {
        let release, seen;
        const gate = new Promise(resolve => { release = resolve; });
        const requested = new Promise(resolve => { seen = resolve; });
        let delayed = true;
        let wrong = false;
        const {page, panel, start, ready, blocks, saves} = await open(t, {serve: call => async input => {
            const response = await call(input);
            if (input.path === endpoint && input.form.source) {
                if (delayed) {
                    delayed = false;
                    seen();
                    await gate;
                } else if (wrong) {
                    const data = JSON.parse(response.body);
                    data.source = '999';
                    return {...response, bytes: Buffer.from(JSON.stringify(data))};
                }
            }
            return response;
        }});
        const original = await blocks();
        await start();
        await requested;
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        await start();
        await ready();
        release();
        wrong = true;
        await panel.locator('[data-history-apply]').press('Enter');
        await panel.locator('[data-history-retry]').waitFor();
        assert.equal(await panel.locator('iframe, [data-history-list] button').count(), 0);
        assert.ok(await panel.locator('[data-history-apply]').isDisabled());
        assert.deepEqual(await blocks(), original);
        wrong = false;
        await panel.locator('[data-history-retry]').press('Enter');
        await ready();
        assert.ok(await panel.locator('[data-history-apply]').isEnabled());
        assert.equal(saves().length, 0);
    });
}
