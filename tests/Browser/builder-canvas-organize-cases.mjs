import assert from 'node:assert/strict';
import {registerRemovalCases} from './builder-canvas-organize-removal-cases.mjs';
import {registerOrganizerMoves} from './builder-canvas-organize-move-cases.mjs';

export function registerOrganizeCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const hero = {
        type: 'hero', heading: 'A weekend on the water', body: 'Kayak the inlet and stay for supper on the pier.',
        image_url: '/assets/builder-demos/stay-hero.webp', image_alt: 'Cabin at the water’s edge',
        button: {label: 'See the cabins', url: '#section-lodging'},
        style: {layout: 'hero-retreat-picture-poster', tone: 'light', spacing: 'normal'},
    };
    const lodging = {type: 'cards', heading: 'Waterfront cabins', anchor: 'section-lodging', items: [
        {heading: 'The lookout', body: 'Two bedrooms with a view.', button: {label: 'Ask about dates', url: '#contact'}},
        {heading: 'Blue heron', body: 'A private jetty and a pair of kayaks.'},
    ]};
    const paddle = {type: 'content', heading: 'Sunset paddle', body: 'Meet at the boathouse at six.'};
    const draft = {type: 'content', heading: 'Winter rentals', draft_only: true};
    const form = {type: 'form', heading: 'Ask about dates', enabled: true, submit_label: 'Send',
        success_message: 'We will get back to you with dates.'};

    async function start(t, {blocks = [hero, paddle, draft, lodging, form], serve, writes = [], width = 1440, touch = false} = {}) {
        const call = fixture(t);
        const before = await call({path});
        const result = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Harbor House', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302, result.body.slice(0, 180));
        const {context, requests, unexpected} = await mount(t, serve ? serve(call) : call, {width, touch, js: true, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(8000);
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const panel = editor.locator('dialog.visual-organize[open]');
        const item = key => panel.locator('[data-organize-' + key + ']');
        const list = item('list');
        const input = i => list.locator('input').nth(i);
        const frame = panel.frameLocator('[data-organize-frame] iframe');
        const opener = editor.locator('[data-organize-open]');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const verified = () => panel.locator('[data-organize-apply]:enabled').waitFor();
        const move = async at => {
            await item('target').selectOption(String(at));
            await item('move').press('Enter');
        };
        await page.goto(origin + path + '#design');
        await ready();
        const original = await stack();
        await editor.locator('[data-canvas-layers]').press('Enter');
        await opener.press('Enter');
        await frame.locator('main').waitFor({state: 'attached'});
        return {page, call, requests, editor, panel, item, list, input, frame, opener, stack, ready, verified, move, original};
    }

    registerOrganizerMoves({test, start});
    registerRemovalCases({test, start, path, base, origin, publicOrigin, hero, paddle, draft, lodging, form});

    test('Organize blocks moves a nonadjacent selection as one undoable edit and keeps nested fields intact', async t => {
        const {editor, panel, item, list, input, frame, stack, ready, verified, move, original} = await start(t);
        assert.ok(await input(0).evaluate(box => box.matches(':focus')));
        await input(1).press('Space');
        await input(3).press('Space');
        assert.equal(await item('count').textContent(), '2 of 5 selected');
        assert.ok(await item('all').evaluate(box => box.indeterminate));
        assert.equal(await frame.locator('[data-picked]').count(), 2);
        await move(0);
        await verified();
        assert.deepEqual(await list.locator('strong').allTextContents(), [paddle, lodging, hero, draft, form].map(b => b.heading));
        assert.equal(await frame.locator('#section-lodging').getAttribute('data-canvas-block'), '1');
        assert.equal(await frame.locator('script, form, a[href]').count(), 0);
        assert.equal(await item('frame').locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.deepEqual(await stack(), original);
        await item('apply').press('Enter');
        await ready();
        assert.equal(await panel.count(), 0);
        assert.equal(await editor.locator('#visual-section').inputValue(), '0');
        const expected = [1, 3, 0, 2, 4].map(i => original[i]);
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), expected);
    });

    test('Organize blocks supports range selection and preview clicks, cancels without leaking page shortcuts', async t => {
        const {page, editor, panel, item, list, input, frame, stack, opener, verified, original, requests} = await start(t);
        const calls = () => requests.filter(r => r.path === base + '/canvas').length;
        const before = calls();
        await input(1).press('Space');
        await input(3).press('Shift+Space');
        assert.equal(await list.locator(':checked').count(), 3);
        assert.equal(await frame.locator('[data-picked]').count(), 2);
        await item('clear').press('Enter');
        await frame.locator('h1').click();
        assert.ok(await input(0).isChecked());
        assert.equal(calls(), before);
        assert.equal(await list.locator('canvas[aria-hidden=true]').count(), 1);
        await item('copy').press('Enter');
        await verified();
        assert.equal(await item('summary').innerText(), '1 copy');
        await page.keyboard.press('Control+z');
        assert.equal(await list.locator('li').count(), 5);
        assert.ok(await item('apply').isDisabled());
        await item('all').check();
        assert.ok(await item('copy').isDisabled());
        assert.ok(await item('target').isDisabled());
        assert.ok(await item('visibility').isDisabled());
        assert.match(await item('guidance').textContent(), /form/);
        await input(4).press('Space');
        await item('copy').press('Enter');
        await verified();
        await input(5).press('Control+s');
        await input(5).press('Escape');
        assert.equal(await panel.count(), 0);
        assert.ok(await opener.evaluate(button => button.matches(':focus')));
        assert.deepEqual(await stack(), original);
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
    });

    test('Organize blocks keeps the original section address, separates copies and prevents hidden button targets', async t => {
        const {item, input, frame, list, original, stack, verified, ready, editor} = await start(t);
        await input(3).check();
        await item('visibility').click();
        assert.match(await item('note').innerText(), /Block 1 links to #section-lodging/);
        assert.ok(await item('apply').isDisabled());
        await item('visibility').click();
        assert.ok(await item('apply').isDisabled());
        await input(0).check();
        await item('copy').click();
        await verified();
        assert.equal(await frame.locator('#section-lodging').count(), 1);
        assert.equal(await frame.locator('#section-lodging').getAttribute('data-canvas-block'), '3');
        assert.equal(await list.locator('input:checked').count(), 2);
        assert.match(await list.locator('li').nth(5).innerText(), /Copy/);
        await item('visibility').press('Enter');
        await verified();
        assert.equal(await item('visibility').innerText(), 'Include');
        assert.equal(await frame.locator('[data-picked]').count(), 0);
        assert.match(await item('context').innerText(), /Draft only/);
        await item('apply').press('Enter');
        await ready();
        const copy = {...original[3], draft_only: true};
        delete copy.anchor;
        assert.deepEqual(await stack(), [...original.slice(0, 4), {...original[0], draft_only: true}, copy, original[4]]);
        assert.equal(await editor.locator('#visual-section').inputValue(), '4');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
    });

    test('Organize blocks respects full pages, supports a 30-block move and ignores selection order', async t => {
        const blocks = Array.from({length: 29}, (_, i) => ({type: 'content', heading: 'Cabin ' + (i + 1)}));
        const {item, input, list, original, move, stack, ready, verified} = await start(t, {blocks});
        await input(28).check();
        await input(1).check();
        assert.ok(await item('copy').isDisabled());
        assert.match(await item('guidance').textContent(), /Room for 1 more/);
        await input(1).uncheck();
        await item('copy').press('Enter');
        assert.equal(await list.locator('li').count(), 30);
        assert.ok(await item('copy').isDisabled());
        await input(1).check();
        await move(0);
        await verified();
        await item('apply').press('Enter');
        await ready();
        assert.deepEqual(await stack(), [original[1], original[28], original[0], ...original.slice(2)]);
    });

    test('Organize blocks verifies the latest proposal, retries an invalid frame and rejects a changed receipt', {timeout: 30000}, async t => {
        const delayed = Promise.withResolvers();
        const release = Promise.withResolvers();
        let invalid = true;
        const serve = call => async input => {
            const result = await call(input);
            if (input.path !== base + '/canvas' || input.form?.view !== 'editor') return result;
            const blocks = JSON.parse(input.form.block_stack_json);
            if (blocks.length === 6 && !blocks[2].draft_only) {
                delayed.resolve();
                await release.promise;
            } else if (blocks.length === 6 && invalid) {
                invalid = false;
                return {...result, bytes: Buffer.from(JSON.stringify({html: '<main><form></form></main>'}))};
            }
            return result;
        };
        const {page, item, stack, input, original, verified, frame} = await start(t, {serve});
        try {
            await input(1).check();
            await item('copy').click();
            await delayed.promise;
            assert.ok(await item('apply').isDisabled());
            await item('visibility').click();
            await item('retry').waitFor();
            assert.match(await item('note').textContent(), /could not be verified/);
            assert.ok(await item('apply').isDisabled());
            await item('retry').press('Enter');
            await verified();
        } finally { release.resolve(); }
        assert.equal(await frame.locator('[data-canvas-block="2"]').count(), 0);
        await page.locator('[name=access_revision]').evaluate(node => { node.value = '999999'; });
        await item('apply').press('Enter');
        assert.match(await item('note').textContent(), /page changed/);
        assert.ok(await item('apply').isDisabled());
        assert.deepEqual(await stack(), original);
    });

    test('Organize blocks rechecks the page budget and pauses on busy or uncertain saves', async t => {
        const {page, item, stack, input, original, verified} = await start(t);
        const payload = page.locator('[data-stack-input]');
        await input(0).check();
        await item('copy').click();
        await verified();
        await payload.evaluate(node => { node.form.elements.seo_description.value = '界'.repeat(100000); });
        await item('apply').press('Enter');
        assert.match(await item('note').textContent(), /too large to save/);
        await payload.evaluate(node => {
            node.form.elements.seo_description.value = '';
            node.form.setAttribute('aria-busy', 'true');
        });
        await item('note').filter({hasText: 'finish saving'}).waitFor();
        assert.ok(await item('apply').isDisabled());
        await payload.evaluate(node => { node.form.removeAttribute('aria-busy'); });
        await verified();
        await payload.evaluate(node => { node.form.dataset.draftPaused = 'true'; });
        await item('note').filter({hasText: 'page changed'}).waitFor();
        assert.ok(await item('apply').isDisabled());
        assert.deepEqual(await stack(), original);
    });

    test('Organize blocks keeps controls reachable in dark mode, narrow windows, landscape and at 200% text', async t => {
        const {page, panel, input, item, verified, ready, stack, original} = await start(t, {width: 390});
        await input(0).check();
        await input(1).check();
        await item('copy').click();
        await verified();
        const overflow = () => panel.evaluate(el => [el, ...el.querySelectorAll('header, section, footer, button, ol, li, label, .organize-actions, .organize-position, .organize-tools, .organize-devices')]
            .filter(n => n.scrollWidth > n.clientWidth + 1).map(n => [n.className || n.tagName, n.scrollWidth, n.clientWidth]));
        for (const [width, height, zoom] of [[1200, 740, 1], [768, 900, 1], [390, 844, 1], [320, 568, 1],
            [640, 360, 1], [736, 520, 2], [320, 680, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(scale => { document.documentElement.style.fontSize = 100 * scale + '%'; }, zoom);
            assert.deepEqual(await overflow(), [], 'List at ' + width + ' / ' + zoom);
            assert.deepEqual(await panel.evaluate(el => [...el.querySelectorAll('button:not([hidden]),h2')]
                .filter(button => {
                    // A split word can still fit within the container width.
                    const range = document.createRange();
                    for (const node of button.childNodes) {
                        if (node.nodeType !== Node.TEXT_NODE) continue;
                        for (const match of node.data.matchAll(/\S+/gu)) {
                            range.setStart(node, match.index);
                            range.setEnd(node, match.index + match[0].length);
                            if (range.getClientRects().length > 1) return true;
                        }
                    }
                    return false;
                }).map(button => button.innerText)), [], 'Split words at ' + width + ' / ' + zoom);
            assert.ok(await panel.evaluate(el => {
                const bottom = selector => el.querySelector(selector).getBoundingClientRect().bottom;
                return bottom('.organize-actions') <= el.querySelector('footer').getBoundingClientRect().top + 1;
            }), 'Footer overlapping actions at ' + width + ' / ' + zoom);
            if (zoom === 1) assert.ok(await panel.evaluate(el => el.scrollHeight <= el.clientHeight + 1), 'Footer at ' + width);
            if (await item('view').isVisible()) await item('view').press('Enter');
            for (const size of ['390', '1200']) {
                await panel.locator('[data-organize-size="' + size + '"]').press('Enter');
                assert.equal(await item('width').textContent(), size + ' px');
                assert.ok((await item('frame').boundingBox()).height >= 140);
                assert.deepEqual(await overflow(), [], 'Preview at ' + width + ' / ' + zoom);
            }
            if (await item('view').isVisible()) await item('view').press('Enter');
        }
        await item('apply').press('Enter');
        await ready();
        assert.deepEqual(await stack(), [original[0], original[1], ...original]);
    });

    test('Organize blocks publishes the reviewed order only after explicit checked release approval', async t => {
        const {call, page, input, item, editor, move, original, stack, ready, verified} = await start(t, {
            blocks: [hero, paddle, draft, lodging, {type: 'content', heading: 'Closed on Mondays'}, form],
            writes: [[path, 200], [base + '/releases', 200]],
        });
        await input(3).check();
        await input(4).check();
        await move(1);
        await item('clear').click();
        await input(2).check();
        await item('visibility').click();
        await verified();
        await item('apply').press('Enter');
        await ready();
        assert.deepEqual(await stack(), [original[0], original[3], {...original[4], draft_only: true}, original[1], original[2], original[5]]);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        await approval.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const main = page.locator('main');
        assert.equal(await main.locator('h1').innerText(), hero.heading);
        assert.equal(await main.locator('a[href="#section-lodging"]').count(), 1);
        assert.equal(await main.locator('#section-lodging').count(), 1);
        const content = await main.innerText();
        assert.ok(content.includes(lodging.heading) && content.indexOf(lodging.heading) < content.indexOf(paddle.heading));
        assert.doesNotMatch(content, /Closed on Mondays|Winter rentals/);
        assert.equal(await page.locator('[data-canvas-block], [data-picked], .visual-organize').count(), 0);
    });

    test('Organize blocks can move a form, expose draft-only content and cancel from inside the sandbox', async t => {
        const {editor, input, opener, move, item, stack, frame, original, verified, panel, ready} = await start(t);
        await input(4).check();
        await move(0);
        await verified();
        assert.equal(await frame.locator('#contact').count(), 1);
        assert.ok(await item('copy').isDisabled());
        assert.ok(await item('visibility').isDisabled());
        await frame.locator('main').press('Escape');
        assert.equal(await panel.count(), 0);
        assert.deepEqual(await stack(), original);
        await opener.press('Enter');
        await input(2).check();
        await item('visibility').press('Enter');
        await verified();
        assert.equal(await frame.locator('[data-canvas-block="2"] h2').innerText(), draft.heading);
        await item('visibility').press('Enter');
        assert.ok(await item('apply').isDisabled());
        await item('visibility').press('Enter');
        await verified();
        await item('apply').press('Enter');
        await ready();
        const expected = structuredClone(original);
        delete expected[2].draft_only;
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
    });

    test('Organize blocks handles a blank preview, keeps omitted indices and rejects stale unsaved content', async t => {
        const {page, input, stack, item, frame, verified, original} = await start(t, {blocks: [draft, {type: 'content'}, paddle]});
        assert.equal(await frame.locator('[data-canvas-block="0"], [data-canvas-block="1"]').count(), 0);
        await input(2).check();
        await item('visibility').click();
        await verified();
        assert.ok(await item('empty').isVisible());
        await item('undo').click();
        assert.ok(await item('apply').isDisabled());
        await input(0).check();
        await item('copy').click();
        await verified();
        const changed = structuredClone(original);
        changed[2].body = 'Meet at the boathouse at five.';
        await page.locator('[data-stack-input]').evaluate((el, value) => { el.value = value; }, JSON.stringify(changed));
        await item('apply').press('Enter');
        assert.match(await item('note').innerText(), /page changed/);
        assert.ok(await item('apply').isDisabled());
        assert.deepEqual(await stack(), changed);
    });
}
