import assert from 'node:assert/strict';
import {registerLayerCases} from './builder-canvas-layer-cases.mjs';
import {registerFinderCases} from './builder-canvas-finder-cases.mjs';

export function registerCanvasFindCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const home = {type: 'hero', heading: 'Lake House', body: 'By the lake at Lake House.',
        button: {label: 'Visit Lake House', url: 'https://lake.example.test/'},
        image_url: '/uploads/service-10/sample.png', image_alt: 'Lake at dawn'};
    const second = {type: 'content', heading: 'Waterfront', body: 'Lake House and Lakeside.'};
    const draft = {type: 'content', heading: 'Lake map', draft_only: true};

    async function start(t, {blocks = [home, second, draft], width = 1440, serve, writes = []} = {}) {
        const call = fixture(t);
        const before = await call({path});
        const result = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Lake holidays', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302, result.body.slice(0, 180));
        const {context, requests, unexpected} = await mount(t, serve ? serve(call) : call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(9000);
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });

        const editor = page.locator('dialog.visual-editor[open]');
        const panel = editor.locator('dialog.visual-find[open]');
        const item = name => panel.locator('[data-find-' + name + ']');
        const query = item('query');
        const replacement = item('replacement');
        const layers = editor.locator('.visual-layers');
        const opener = layers.locator('[data-find-open]');
        const bar = layers.locator('[data-layer-search]');
        const open = async text => {
            await editor.locator('[data-canvas-layers]').press('Enter');
            await bar.fill(text);
            await opener.press('Enter');
            await query.waitFor();
            assert.equal(await query.inputValue(), text);
            assert.ok(await query.evaluate(input => input.matches(':focus')));
        };
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const verified = () => panel.locator('[data-find-apply]:enabled').waitFor();
        const frame = panel.frameLocator('[data-find-frame] iframe');
        const hits = panel.locator('[data-hit]');
        const selected = () => hits.locator('input:checked').count();
        await page.goto(origin + path + '#design');
        await ready();
        return {page, call, editor, panel, item, query, replacement, bar, opener, open, ready, stack, verified, frame, hits, selected};
    }

    registerLayerCases({test, start, base});
    registerFinderCases({test, start, fixture, mount, origin, publicOrigin, base});

    test('Canvas find searches body copy from Layers, navigates by keyboard and leaves the draft alone on cancel or jump', async t => {
        const {page, editor, item, query, bar, opener, open, stack, hits, selected, panel} = await start(t);
        const original = await stack();
        await open('lake');
        assert.equal(await hits.count(), 6);
        await item('whole').check();
        assert.equal(await selected(), 5);
        await item('sensitive').check();
        assert.equal(await hits.count(), 1);
        assert.match(await hits.first().innerText(), /Body text/);
        await query.fill('Lake');
        assert.equal(await selected(), 4);
        await hits.first().locator('input').press('Space');
        assert.ok(await item('all').evaluate(input => input.indeterminate));
        await item('drafts').check();
        await item('descriptions').check();
        assert.equal(await hits.count(), 6);
        assert.equal(await selected(), 3);
        assert.match(await hits.last().innerText(), /Draft only/);
        await query.press('Shift+Enter');
        assert.equal(await item('count').innerText(), '6 of 6 matches');
        await query.press('Enter');
        assert.equal(await item('count').innerText(), '1 of 6 matches');
        await query.press('Control+s');
        await query.press('Escape');
        assert.equal(await panel.count(), 0);
        assert.equal(await bar.inputValue(), 'lake');
        assert.ok(await opener.evaluate(button => button.matches(':focus')));
        await opener.press('Enter');
        await query.fill('Lakeside');
        assert.equal(await hits.count(), 1);
        assert.equal(await item('count').textContent(), '1 match');
        await item('edit').press('Enter');
        assert.equal(await editor.locator('#visual-section').inputValue(), '1');
        assert.equal(await page.locator('.visual-editor .studio-heading-field input').inputValue(), second.heading);
        assert.equal(await editor.locator('.studio-body-field textarea:focus').evaluate(field =>
            field.value.slice(field.selectionStart, field.selectionEnd)), 'Lakeside');
        assert.deepEqual(await stack(), original);
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
    });

    test('Canvas find narrows a replacement to button text in one block and preserves its neighbors', async t => {
        const cards = {type: 'cards', heading: home.heading, items: [
            {heading: 'Lake view', body: 'Over the lake.', button: home.button},
            {heading: 'Lake map', body: 'Shore paths', button: {label: 'Lake guide', url: '/lake/'}},
        ]};
        const {open, item, hits, stack, ready, replacement, verified, frame, editor} =
            await start(t, {blocks: [home, cards, draft]});
        const before = await stack();
        await open('Lake');
        const block = item('block'), kind = item('kind');
        assert.deepEqual(await block.locator('option').allTextContents(), ['All blocks', '1. Lake House (4)', '2. Lake House (6)']);
        assert.deepEqual(await kind.locator('option').allTextContents(), ['All text', 'Headings (4)', 'Body & lists (3)', 'Buttons (3)']);
        await kind.selectOption('Buttons');
        assert.equal(await hits.count(), 3);
        assert.equal(await block.locator('option').last().innerText(), '2. Lake House (2)');
        await block.selectOption('1');
        assert.equal(await hits.count(), 2);
        assert.match(await hits.last().innerText(), /Card 2 · Button/);
        await replacement.fill('Cove');
        await verified();
        assert.equal(await item('apply').innerText(), 'Apply 2 changes');
        assert.equal(await frame.getByText('Visit Lake House', {exact: true}).count(), 1);
        assert.equal(await frame.getByText('Cove guide', {exact: true}).count(), 1);
        assert.deepEqual(await stack(), before);
        await item('apply').press('Enter');
        await ready();
        const expected = structuredClone(before);
        expected[1].items[0].button.label = 'Visit Cove House';
        expected[1].items[1].button.label = 'Cove guide';
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), before);
    });

    test('Canvas find remembers skipped occurrences across narrower searches, empty results and opt-ins', async t => {
        const {item, open, hits, query, replacement, verified, selected, ready, stack} = await start(t);
        const before = await stack();
        await open('lake');
        await hits.nth(2).locator('input').uncheck();
        await item('kind').selectOption('Headings');
        assert.equal(await selected(), 1);
        await item('block').selectOption('1');
        assert.equal(await hits.count(), 0);
        await item('reset').press('Enter');
        assert.ok(await item('block').evaluate(el => el.matches(':focus')));
        assert.equal(await selected(), 5);
        assert.ok(!await hits.nth(2).locator('input').isChecked());
        await item('descriptions').check();
        await item('drafts').check();
        assert.equal(await selected(), 5);
        await item('block').selectOption('2');
        await item('drafts').uncheck();
        assert.equal(await item('block').inputValue(), '2');
        assert.doesNotMatch(await item('block').innerText(), /Lake map/);
        assert.match(await item('guide').textContent(), /Turn on Draft-only blocks/);
        await replacement.fill('Cove');
        assert.equal(await hits.count(), 0);
        assert.ok(await item('apply').isDisabled());
        await item('reset').click();
        await item('kind').selectOption('Image descriptions');
        assert.equal(await hits.count(), 1);
        assert.equal(await selected(), 0);
        await item('all').check();
        await verified();
        await item('descriptions').uncheck();
        assert.match(await item('guide').textContent(), /Turn on Image descriptions/);
        assert.ok(await item('apply').isDisabled());
        assert.equal(await hits.count(), 0);
        await item('descriptions').check();
        await verified();
        assert.equal(await item('apply').innerText(), 'Apply 1 change');
        await query.press('Enter');
        await item('apply').press('Enter');
        await ready();
        const expected = structuredClone(before);
        expected[0].image_alt = 'Cove at dawn';
        assert.deepEqual(await stack(), expected);
    });

    test('Canvas find compares before and after, replaces only checked occurrences, and makes one undoable change', async t => {
        const {editor, panel, item, query, replacement, stack, verified, frame, hits, ready} = await start(t);
        const original = await stack();
        await editor.locator('[data-canvas-setup]').press('Enter');
        await editor.locator('[data-visual-page] [data-find-open]').press('Enter');
        await panel.locator('.find-heading-choice').first().press('Enter');
        assert.equal(await query.inputValue(), home.heading);
        await query.fill('lake');
        await item('whole').check();
        await hits.nth(1).locator('input').uncheck();
        await replacement.fill('Pine');
        await verified();
        assert.equal(await item('apply').innerText(), 'Apply 4 changes');
        assert.deepEqual(await stack(), original);
        assert.equal(await frame.locator('[data-find-focus] h1').textContent(), 'Pine House');
        assert.equal(await frame.locator('script,form,a[href]').count(), 0);
        assert.equal(await item('frame').locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        await panel.locator('[data-find-mode=before]').click();
        assert.ok(await item('apply').isDisabled());
        await frame.getByRole('heading', {name: 'Lake House'}).waitFor();
        await panel.locator('[data-find-mode=after]').click();
        await verified();
        await item('apply').press('Enter');
        await ready();
        const expected = structuredClone(original);
        expected[0].heading = 'Pine House';
        expected[0].body = 'By the lake at Pine House.';
        expected[0].button.label = 'Visit Pine House';
        expected[1].body = 'Pine House and Lakeside.';
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), expected);
    });

    test('Canvas find saves and publishes only through a checked release, leaving metadata and link addresses untouched', async t => {
        const {page, call, editor, item, replacement, open, verified, ready} = await start(t, {
            blocks: [home, second], writes: [[path, 200], [base + '/releases', 200]],
        });
        await open('Lake House');
        await replacement.fill('Pine & Fern');
        await verified();
        await item('apply').press('Enter');
        await ready();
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
        assert.match(await page.title(), /Lake holidays/);
        assert.equal(await page.locator('main h1').textContent(), 'Pine & Fern');
        assert.match(await page.locator('main').innerText(), /Pine & Fern and Lakeside/);
        const visit = page.getByRole('link', {name: 'Visit Pine & Fern'});
        assert.equal(await visit.getAttribute('href'), home.button.url);
        assert.equal(await page.locator('main img').first().getAttribute('alt'), home.image_alt);
        assert.equal(await page.locator('[data-canvas-block], [data-find-focus], .visual-find').count(), 0);
    });

    test('Canvas find reveals the right occurrence in long copy and folded answers without injecting markup', async t => {
        const blocks = [
            {type: 'content', heading: 'Trail guide', body: 'Oak. Oak. ' + 'A long path. '.repeat(250) + 'Oak.'},
            {type: 'faq', entries: [{question: 'Where do we meet?', answer: 'By Oak Square.'}]},
        ];
        const {item, frame, hits, replacement, open, verified, stack} = await start(t, {blocks});
        const original = await stack();
        await open('Oak');
        await hits.nth(1).locator('input').uncheck();
        await replacement.fill('Chestnut');
        await verified();
        const highlighted = () => frame.locator('main').evaluate(root => {
            const win = root.ownerDocument.defaultView;
            const [[name, ranges]] = win.CSS.highlights;
            const [range] = ranges;
            const box = range.getBoundingClientRect();
            return [name, range.toString(), box.top >= 0 && box.bottom <= win.innerHeight];
        });
        assert.deepEqual(await highlighted(), ['original', 'Oak', true]);
        await item('next').press('Enter');
        assert.deepEqual(await highlighted(), ['replacement', 'Chestnut', true]);
        assert.equal(await frame.locator('main mark').count(), 0);
        await item('next').press('Enter');
        assert.equal(await frame.locator('details[open]').count(), 1);
        assert.deepEqual(await highlighted(), ['replacement', 'Chestnut', true]);
        await item('close').press('Enter');
        assert.deepEqual(await stack(), original);
    });

    test('Canvas find treats Unicode words and punctuation literally and changes only typed text across every block kind', async t => {
        const image = {image_url: home.image_url, image_alt: 'Café'};
        const button = {label: 'Café', url: 'https://example.test/Caf%C3%A9'};
        const blocks = [
            {type: 'hero', heading: 'Café', subheading: 'CAFÉ', body: 'Caféine', ...image, button},
            {type: 'content', heading: 'Story', body: '[.*] $& Café', ...image},
            {type: 'cta', body: 'Café', button},
            {type: 'features', items: ['Café', 'Café']},
            {type: 'gallery', items: [image.image_url], photo_settings: [{caption: 'Café', alt: 'Café'}]},
            {type: 'faq', entries: [{question: 'Café?', answer: 'Café.'}]},
            {type: 'facts', facts: [{label: 'Café', value: 'Café'}]},
            {type: 'cards', items: [{heading: 'Café', body: 'Café', ...image, button}]},
            {type: 'process', steps: [{heading: 'Café', body: 'Café'}]},
            {type: 'testimonials', quotes: [{quote: 'Café', name: 'Café', role: 'Café', ...image}]},
            {type: 'pricing', body: 'Café', plans: [{heading: 'Café', price: 'Café', unit: 'Café',
                body: 'Café', badge: 'Café', features: ['Café'], button}]},
            {type: 'form', intro: 'Café', message_label: 'Café', message_hint: 'Café', submit_label: 'Café', success_message: 'Café'},
            {type: 'content', heading: 'Café', draft_only: true},
        ];
        const {item, hits, query, replacement, verified, stack, ready, open} = await start(t, {blocks});
        const original = await stack();
        await open('[.*]');
        assert.equal(await hits.count(), 1);
        await query.fill('$&');
        assert.equal(await hits.count(), 1);
        await query.fill('Café');
        await item('whole').check();
        await item('descriptions').check();
        await item('drafts').check();
        for (const [category, total] of [['Headings', 6], ['Buttons', 5], ['Captions', 1],
            ['Questions & answers', 2], ['Prices & facts', 5], ['Testimonials', 3], ['Image descriptions', 5], ['Form text', 4]]) {
            await item('kind').selectOption(category);
            assert.equal(await hits.count(), total, category);
        }
        await item('reset').press('Enter');
        const text = 'Tea $& <b>';
        await replacement.fill(text);
        await verified();
        assert.equal(await hits.locator('b').count(), 0);
        await item('apply').press('Enter');
        await ready();
        const expected = JSON.parse(JSON.stringify(original).replace(/café(?!ine)/giu, () => text));
        assert.deepEqual(await stack(), expected);
        assert.equal(original.length, 13);
    });

    test('Canvas find waits for the exact preview, recovers from invalid responses and rejects a changed receipt', {timeout: 30000}, async t => {
        let retries = 0;
        let release;
        const held = new Promise(resolve => { release = resolve; });
        let started;
        const pending = new Promise(resolve => { started = resolve; });
        const serve = call => async input => {
            const result = await call(input);
            if (input.path !== base + '/canvas' || input.form?.view !== 'editor') return result;
            const heading = JSON.parse(input.form.block_stack_json)[0].heading;
            if (heading === 'Old House') {
                started();
                await held;
            }
            if (heading === 'New House' && !retries++) {
                return {...result, bytes: Buffer.from(JSON.stringify({html: '<main><form></form></main>'}))};
            }
            return result;
        };
        const {open, page, item, replacement, stack, verified, frame} = await start(t, {serve});
        const original = await stack();
        await open('Lake House');
        try {
            await replacement.fill('Old House');
            await pending;
            assert.ok(await item('apply').isDisabled());
            await replacement.fill('New House');
            await item('retry').waitFor();
            assert.ok(await item('apply').isDisabled());
            assert.equal(await item('frame').locator('iframe').count(), 0);
            assert.match(await item('note').textContent(), /could not be verified/);
            await item('retry').press('Enter');
            await verified();
        } finally { release(); }
        assert.equal(await frame.locator('main h1').textContent(), 'New House');
        await page.locator('[name=access_revision]').evaluate(input => { input.value = '999999'; });
        await item('apply').press('Enter');
        assert.match(await item('note').textContent(), /page changed/);
        assert.ok(await item('apply').isDisabled());
        assert.deepEqual(await stack(), original);
    });

    test('Canvas find blocks oversized replacements, an over-budget page, a paused draft and a concurrent save', async t => {
        const {page, item, replacement, open, stack, verified} = await start(t);
        const original = await stack();
        await open('Lake House');
        await replacement.fill('a'.repeat(97));
        assert.match(await item('note').textContent(), /96 characters/);
        await replacement.fill('界'.repeat(23));
        assert.match(await item('note').textContent(), /Button/);
        assert.ok(await item('apply').isDisabled());
        const payload = page.locator('[data-stack-input]');
        await payload.evaluate(input => { input.form.elements.seo_description.value = 'x'.repeat(262144); });
        await replacement.fill('Pine House');
        assert.match(await item('note').textContent(), /too large to save/);
        await payload.evaluate(input => {
            input.form.elements.seo_description.value = '';
            input.form.setAttribute('aria-busy', 'true');
        });
        await item('note').filter({hasText: 'finish saving'}).waitFor();
        assert.ok(await item('apply').isDisabled());
        await payload.evaluate(input => { input.form.removeAttribute('aria-busy'); });
        await verified();
        await payload.evaluate(input => { input.form.dataset.draftPaused = 'true'; });
        await item('note').filter({hasText: 'page changed'}).waitFor();
        assert.ok(await item('apply').isDisabled());
        assert.deepEqual(await stack(), original);
    });

    test('Canvas find paginates repeated matches and keeps review controls reachable in dark mode and at 200% text', async t => {
        const blocks = [{type: 'content', heading: 'Hike', body: 'Trail. '.repeat(43)}];
        const {page, open, panel, query, item, hits, replacement, verified, stack, ready} = await start(t, {blocks, width: 390});
        const original = await stack();
        await open('Trail');
        assert.equal(await hits.count(), 20);
        await item('all').uncheck();
        await item('kind').selectOption('Body & lists');
        await item('later').press('Enter');
        assert.equal(await item('range').textContent(), '21–40');
        await item('earlier').press('Enter');
        await query.press('Shift+Enter');
        assert.equal(await item('range').textContent(), '41–43');
        await hits.last().locator('input').check();
        await replacement.fill('Lake');
        await verified();
        assert.match(await item('note').textContent(), /One block/);
        const overflow = () => panel.evaluate(el => [el, ...el.querySelectorAll('header, section, footer, button, .find-matches, .find-options, .find-toolbar')]
            .filter(n => n.scrollWidth > n.clientWidth + 1).map(n => n.className || n.tagName));
        for (const [width, height, zoom] of [[1200, 740, 1], [768, 900, 1], [390, 844, 1], [320, 568, 1],
            [640, 360, 1], [736, 520, 2], [320, 680, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(scale => { document.documentElement.style.fontSize = 100 * scale + '%'; }, zoom);
            assert.deepEqual(await overflow(), [], 'Matches at ' + width + ' / ' + zoom);
            if (await item('view').isVisible()) await item('view').press('Enter');
            for (const size of ['390', '1200']) {
                await panel.locator('[data-find-size="' + size + '"]').press('Enter');
                assert.equal(await item('width').textContent(), size + ' px');
                assert.ok((await item('frame').boundingBox()).height >= 140);
                assert.deepEqual(await overflow(), [], 'Preview at ' + width + ' / ' + zoom);
            }
            if (await item('view').isVisible()) await item('view').press('Enter');
        }
        await item('apply').press('Enter');
        await ready();
        assert.equal((await stack())[0].body, original[0].body.replace(/Trail\.$/, 'Lake.'));
    });
}
