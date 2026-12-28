import assert from 'node:assert/strict';
import {registerSavedSectionCases} from './builder-canvas-saved-sections-cases.mjs';

export function registerBlockSelectionCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const home = {type: 'hero', heading: 'A weekend in the woods'};
    const gallery = 'Chapter-break image essay';
    const essay = 'section-gallery-chapter-break-essay';
    const article = 'Studio three-zone article';
    const story = 'section-content-studio-three-zone-article';
    const cards = 'Dining counter dispatch';
    const active = item => item.evaluate(el => el === document.activeElement);
    const layouts = rows => rows.map(row => row.style?.layout);

    async function start(t, {width = 1440, serve, prepare, blocks, blank = false, writes = []} = {}) {
        const call = fixture(t);
        if (blocks) {
            const before = await call({path});
            const result = await call({path, method: 'POST', form: {
                _csrf: 'authoring-release-token', title: 'Woodland journal', slug: '/', is_homepage: '1',
                access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
                content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
            }});
            assert.equal(result.status, 302, result.body.slice(0, 200));
        }
        await prepare?.(call);
        const {context, requests, unexpected} = await mount(t, serve ? serve(call) : call,
            {width, js: true, dark: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        page.setDefaultTimeout(8500);
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.locator('dialog.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const create = base + '/pages/create' + (blank ? '' : '?design=studio');
        await page.goto(origin + (blocks ? path : create) + '#design');
        if (blank) await editor.locator('.visual-blank').waitFor();
        else await ready();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const tray = editor.locator('.visual-library');
        const button = name => tray.getByRole('button', {name, exact: true});
        const open = async (before = false) => {
            await editor.locator('[data-canvas-add]').press('Enter');
            if (before) await button('Before').press('Enter');
            await button('Select multiple blocks').press('Enter');
        };
        const search = tray.getByRole('searchbox', {name: 'Search blocks'});
        const items = tray.locator('[data-insert]');
        const pick = async name => {
            await search.fill(name);
            await search.press('ArrowDown');
            assert.ok(await active(items.first()));
            assert.equal(await items.first().locator('strong').textContent(), name);
            await page.keyboard.press('Enter');
        };
        const panel = editor.locator('dialog.block-selection[open]');
        const rows = panel.locator('.selection-item');
        const view = async name => {
            // Switching away from Preview removes its iframe. Verify the keyboard
            // action on the dialog itself, including the state exposed to readers.
            const tab = panel.locator('[data-selection-view=' + name + ']');
            await tab.waitFor({state: 'visible'});
            await tab.focus();
            assert.ok(await active(tab), 'Focus the ' + name + ' control');
            await page.keyboard.press('Enter');
            assert.equal(await panel.getAttribute('data-view'), name);
            assert.equal(await tab.getAttribute('aria-pressed'), 'true', name + ' must be announced as selected');
        };
        const frame = panel.frameLocator('[data-selection-preview] iframe:visible');
        const loaded = () => panel.locator('[data-selection-preview][aria-busy=false] iframe:visible').waitFor();
        const position = panel.locator('#selection-position');
        const apply = async () => {
            const button = panel.locator('[data-selection-add]');
            if (!await button.isVisible()) await view('order');
            await button.press('Enter');
            await panel.waitFor({state: 'detached'});
            await ready();
        };
        return {page, call, editor, stack, ready, open, tray, button, search, items, pick,
            panel, rows, view, frame, loaded, position, apply};
    }

    registerSavedSectionCases({test, start, origin, publicOrigin, base, home, article, story});

    test('Block selection combines categories, paging and favorites into one keyboard edit with Undo and Redo', async t => {
        const {page, editor, stack, open, tray, button, search, items, pick, rows, panel, position, apply} = await start(t);
        const original = await stack();
        await open(true);
        assert.ok(await active(search));
        assert.equal(await position.evaluate(el => el.selectedIndex), 0);
        assert.ok(await panel.locator('[data-selection-add]').isDisabled());
        await button('Next blocks').press('Enter');
        assert.match(await tray.locator('[data-palette-result-status]').textContent(), /^25–48/);
        await items.first().press('Space');
        assert.equal(await rows.count(), 1);
        await items.first().press('Space');
        assert.equal(await rows.count(), 0);
        await button('Galleries & media').press('Enter');
        await pick(gallery);
        assert.equal(await items.first().getAttribute('aria-pressed'), 'true');
        await button('Favorite block').first().press('Space');
        await button('Reset starter filters').press('Enter');
        await pick(cards);
        await button('Reset starter filters').press('Enter');
        await button('Favorites').press('Enter');
        assert.equal(await items.count(), 1);
        assert.equal(await items.locator('strong').getAttribute('data-order'), '1');
        await search.press('Control+Enter');
        assert.ok(await active(rows.last()));
        await page.keyboard.press('Alt+ArrowUp');
        assert.ok(await active(rows.first()));
        assert.deepEqual(await rows.allTextContents(), [cards, gallery]);
        assert.equal(await items.locator('strong').getAttribute('data-order'), '2');
        await rows.first().press('Control+s');
        await rows.first().press('Control+z');
        assert.deepEqual(await stack(), original);
        await apply();
        const added = await stack();
        assert.deepEqual(layouts(added.slice(0, 2)), ['section-cards-dining-counter-dispatch', essay]);
        assert.deepEqual(added.slice(2), original);
        assert.equal(await editor.locator('#visual-section').evaluate(el => el.selectedIndex), 0);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), added);
        await editor.locator('[data-canvas-add]').press('Enter');
        await button('Recent blocks').press('Enter');
        assert.deepEqual(await items.locator('strong').allTextContents(), [gallery, cards]);
        assert.equal(await tray.locator('[data-insert][aria-pressed]').count(), 0);
    });

    test('Block selection uses the unsaved page, drag order and placement in a read-only preview', async t => {
        const {page, editor, open, pick, stack, panel, view, rows, position, frame, loaded, apply} = await start(t);
        const title = 'Visit the sample library';
        await editor.locator('.studio-heading-field input').fill(title);
        const original = await stack();
        await open();
        await pick(article);
        await pick(gallery);
        await pick(cards);
        await rows.first().dragTo(rows.last());
        assert.deepEqual(await rows.allTextContents(), [gallery, cards, article]);
        await panel.getByRole('button', {name: 'Remove · ' + cards}).click();
        assert.ok(await active(rows.last()));
        await rows.first().press('Enter');
        await loaded();
        assert.equal(await frame.locator('main h1').textContent(), title);
        assert.equal(await frame.locator('[data-selected-preview]').getAttribute('data-layout'), essay);
        assert.equal(await frame.locator('a[href], script, form, input:not([inert])').count(), 0);
        assert.equal(await panel.locator('iframe:visible').getAttribute('sandbox'), 'allow-same-origin');
        await frame.locator('[data-selection-target]').last().click();
        assert.equal(await rows.last().getAttribute('aria-pressed'), 'true');
        await position.selectOption({index: 3});
        await loaded();
        assert.equal(await frame.locator('[data-selected-preview]').getAttribute('data-canvas-block'), '4');
        await panel.getByRole('button', {name: 'Move up · ' + article}).press('Enter');
        await loaded();
        assert.equal(await frame.locator('[data-selected-preview]').getAttribute('data-canvas-block'), '3');
        for (const size of [390, 768, 1200]) {
            await panel.locator('[data-selection-size="' + size + '"]').press('Enter');
            assert.equal(await frame.locator('body').evaluate(el => el.ownerDocument.defaultView.innerWidth), size);
        }
        await page.keyboard.press('Escape');
        assert.equal(await panel.getAttribute('data-view'), 'browse');
        assert.equal(await panel.locator('iframe').count(), 0);
        assert.deepEqual(await stack(), original);
        await view('preview');
        await loaded();
        await apply();
        const pageBlocks = await stack();
        assert.deepEqual(layouts(pageBlocks.slice(3, 5)), [story, essay]);
        assert.deepEqual([...pageBlocks.slice(0, 3), ...pageBlocks.slice(5)], original);
    });

    test('Block selection cancels without changing recents or taking over private and single insertions', async t => {
        const {page, editor, ready, open, tray, button, search, items, stack, panel, rows} = await start(t);
        const original = await stack();
        await open();
        await search.fill(gallery);
        await button('Preview').press('Enter');
        const sample = page.locator('dialog.studio-layout-dialog[open]');
        await sample.frameLocator('iframe:visible').locator('[data-builder-block]').waitFor();
        await sample.getByRole('button', {name: 'Select block'}).press('Enter');
        assert.equal(await rows.count(), 1);
        await button('Preview').press('Enter');
        await sample.getByRole('button', {name: 'Deselect block'}).press('Enter');
        assert.equal(await rows.count(), 0);
        await items.first().press('Enter');
        await page.keyboard.press('Escape');
        assert.ok(await active(panel.locator('[data-selection-keep]')));
        await page.keyboard.press('Escape');
        assert.equal(await rows.count(), 1);
        await panel.locator('[data-selection-back]').press('Enter');
        await panel.locator('[data-selection-leave]').press('Enter');
        assert.ok(await active(button('Select multiple blocks')));
        assert.equal(await search.inputValue(), gallery);
        await button('Reset starter filters').click();
        await button('Recent blocks').click();
        assert.equal(await items.count(), 0);
        await button('My sections').click();
        assert.ok(await tray.locator('[data-select-many]').isHidden());
        await button('Starter blocks').click();
        assert.deepEqual(await stack(), original);
        await button('Reset starter filters').click();
        await search.fill(gallery);
        await items.first().press('Enter');
        await ready();
        assert.equal((await stack())[1].style.layout, essay);
        await editor.locator('[data-canvas-done]').press('Enter');
        assert.equal(await page.locator('[data-select-many], .block-selection').count(), 0);
    });

    test('Block selection accounts for pending forms and the last two spaces in the same fit filter', async t => {
        const blocks = Array.from({length: 28}, (_, i) => ({type: 'content', heading: 'Stop ' + (i + 1), body: 'Travel notes.'}));
        const {page, editor, open, stack, button, items, panel, search, pick, rows, apply} = await start(t, {blocks});
        const original = await stack();
        await open();
        await button('Forms').press('Enter');
        await items.first().press('Enter');
        assert.ok(await items.nth(1).isDisabled());
        assert.match(await items.nth(1).textContent(), /form is already selected/);
        await button('Only blocks that fit').press('Enter');
        assert.equal(await items.count(), 1);
        await items.first().press('Enter');
        assert.ok(await active(items.first()));
        assert.ok(await items.count() > 1);
        await items.first().press('Enter');
        assert.ok(await active(items.first()));
        await button('All blocks').press('Enter');
        await pick(gallery);
        assert.equal(await rows.count(), 2);
        assert.equal(await panel.locator('[data-selection-limit]').textContent(), '2 of 2 selected');
        await search.fill('');
        assert.equal(await items.count(), 2);
        await button('Only blocks that fit').press('Enter');
        assert.equal(await panel.locator('[data-insert]:enabled').count(), 2);
        assert.match(await panel.locator('[data-insert]:disabled').first().textContent(), /All 30 spaces/);
        assert.deepEqual(await stack(), original);
        await apply();
        const result = await stack();
        assert.equal(result.length, 30);
        assert.equal(result.filter(b => b.type === 'form').length, 1);
        assert.equal(result[2].style.layout, essay);
        assert.ok(await editor.locator('[data-canvas-add]').isDisabled());
        await page.keyboard.press('Control+z');
        assert.deepEqual(await stack(), original);
    });

    test('Block selection excludes public images, links and forms on members-only pages', async t => {
        const {page, editor, ready, open, stack, button, search, items, pick, panel, apply} = await start(t, {blocks: [home]});
        await editor.locator('[data-canvas-done]').press('Enter');
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        await open();
        assert.ok(await items.first().isDisabled());
        assert.match(await items.first().textContent(), /members-only/);
        await button('Galleries & media').press('Enter');
        await search.fill(gallery);
        assert.ok(await items.first().isDisabled());
        await button('Only blocks that fit').press('Enter');
        assert.equal(await items.count(), 0);
        await search.fill('Photo grid');
        assert.ok(await items.first().isEnabled(), 'An empty gallery contains no public media');
        await search.fill('');
        await button('Forms').press('Enter');
        assert.equal(await items.count(), 0);
        await button('All blocks').press('Enter');
        await pick('Text section');
        await pick('Frequently asked questions');
        assert.equal(await panel.locator('[data-selection-add]').textContent(), 'Add 2 blocks');
        await apply();
        assert.deepEqual((await stack()).map(b => b.type), ['hero', 'content', 'faq']);
    });

    test('Block selection can start a blank page and return to it in one undo', async t => {
        const {editor, open, pick, stack, position, view, loaded, frame, apply} = await start(t, {width: 390, blank: true});
        await open();
        assert.equal(await position.evaluate(el => el.selectedIndex), 0);
        assert.ok(await position.isDisabled());
        await pick(gallery);
        await pick(article);
        await view('preview');
        await loaded();
        assert.equal(await frame.locator('[data-selection-target]').count(), 2);
        await apply();
        assert.deepEqual(layouts(await stack()), [essay, story]);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await editor.locator('.visual-blank').waitFor();
        assert.deepEqual(await stack(), []);
    });

    test('Block selection counts multibyte page fields outside the proposed stack before insertion', async t => {
        const {page, open, pick, stack, panel, rows, apply} = await start(t, {blocks: [home]});
        const original = await stack();
        const field = page.locator('[name=seo_description]');
        const limit = Number(await page.locator('[data-stack-input]').getAttribute('data-page-limit'));
        assert.ok(limit > 0);
        await field.evaluate((el, bytes) => { el.value = 'é'.repeat(bytes / 2 - 100); }, limit);
        await open();
        await pick(gallery);
        await pick(article);
        assert.ok(await panel.locator('[data-selection-add]').isDisabled());
        assert.ok(await panel.locator('[data-selection-view=preview]').isDisabled());
        assert.match(await panel.locator('[data-selection-help]').textContent(), /too large to save/);
        assert.deepEqual(await stack(), original);
        await field.evaluate(el => { el.value = 'A guide to the rooms.'; });
        await rows.last().press('Alt+ArrowUp');
        await apply();
        assert.deepEqual(layouts((await stack()).slice(1)), [story, essay]);
    });

    test('Block selection rechecks the draft and placement before inserting anything', async t => {
        const {page, open, stack, pick, panel} = await start(t, {blocks: [home]});
        const original = await stack();
        await open();
        await pick(gallery);
        await pick(article);
        const apply = panel.locator('[data-selection-add]');
        const form = page.locator('form:has([data-stack-input])');
        await form.evaluate(el => el.setAttribute('aria-busy', 'true'));
        assert.ok(await apply.isDisabled());
        await form.evaluate(el => el.removeAttribute('aria-busy'));
        assert.ok(await apply.isEnabled());
        await form.evaluate(el => { el.dataset.draftPaused = 'true'; });
        assert.ok(await apply.isDisabled());
        await form.evaluate(el => { delete el.dataset.draftPaused; });
        assert.ok(await apply.isEnabled());
        await form.locator('[name=access_revision]').evaluate(el => { el.value = '9999'; });
        await apply.press('Enter');
        assert.ok(await apply.isDisabled());
        assert.match(await panel.locator('[data-selection-help]').textContent(), /draft changed/);
        assert.deepEqual(await stack(), original);
    });

    test('Block selection ignores a late preview, retries a failure and retains the order', async t => {
        let resume;
        const held = new Promise(resolve => { resume = resolve; });
        let attempts = 0;
        const {page, open, stack, pick, panel, view, rows, frame, loaded} = await start(t, {blocks: [home],
            serve: call => async input => {
                const result = await call(input);
                if (input.path !== base + '/canvas' || !input.form.block_stack_json.includes(essay)) return result;
                const attempt = ++attempts;
                if (attempt === 1) await held;
                if (attempt === 2) return {...result, status: 503};
                return result;
            },
        });
        const original = await stack();
        try {
            await open();
            await pick(gallery);
            const started = page.waitForRequest(r => r.url() === origin + base + '/canvas' && r.postData()?.includes(essay));
            await view('preview');
            await started;
            await view('browse');
            await pick(article);
            await view('preview');
            await panel.locator('[data-selection-retry]').waitFor();
            assert.match(await panel.locator('[data-selection-message]').textContent(), /selection is still here/);
            assert.deepEqual(await rows.allTextContents(), [gallery, article]);
            await panel.locator('[data-selection-retry]').press('Enter');
            await loaded();
            resume();
            await rows.first().press('Enter');
            assert.equal(await frame.locator('[data-selection-target]').count(), 2);
            assert.equal(await frame.locator('[data-selected-preview]').getAttribute('data-layout'), essay);
            assert.deepEqual(await stack(), original);
            assert.equal(attempts, 3);
        } finally {
            resume();
        }
    });

    test('Block selection keeps the list, preview and review usable on phones, in landscape and with larger text', async t => {
        const {page, open, pick, panel, view, tray, rows, frame, loaded, apply, stack} = await start(t, {width: 390});
        await open();
        await pick(gallery);
        await pick(article);
        for (const [width, height, zoom] of [[320, 680, 1], [844, 390, 1], [768, 950, 1], [320, 680, 2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, zoom);
            for (const mode of ['browse', 'order', 'preview']) {
                await view(mode);
                if (mode === 'browse') assert.ok(await tray.isVisible());
                if (mode === 'order') assert.ok(await rows.first().isVisible());
                if (mode === 'preview') {
                    await loaded();
                    assert.equal(await frame.locator('[data-selected-preview]').getAttribute('data-layout'), story);
                    assert.ok(await frame.locator('[data-selected-preview]').evaluate(el => {
                        const box = el.getBoundingClientRect();
                        return box.top < el.ownerDocument.defaultView.innerHeight && box.bottom > 0;
                    }));
                }
                const overflow = await panel.evaluate(el => [el, ...el.querySelectorAll(
                    '.selection-bar,.selection-views,.selection-list,.selection-size,.selection-panel,.selection-item,.visual-library,footer'
                )].filter(n => n.clientWidth && n.scrollWidth > n.clientWidth + 1).map(n => n.className));
                assert.deepEqual(overflow, [], [mode, width, height, zoom].join(' '));
            }
        }
        await view('order');
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        await page.setViewportSize({width: 1200, height: 850});
        await panel.locator('[data-selection-view=browse][aria-pressed=true]').waitFor();
        assert.ok(await tray.isVisible());
        assert.ok(await rows.first().isVisible());
        await page.setViewportSize({width: 320, height: 680});
        await view('order');
        await apply();
        assert.deepEqual(layouts((await stack()).slice(1, 3)), [essay, story]);
    });

    test('Block selection carries independently editable designs from different goals through an explicit save and checked release', async t => {
        const {page, call, editor, open, pick, button, rows, search, view, frame, loaded, apply, stack} = await start(t, {
            blocks: [home], writes: [[path, 200], [base + '/releases', 200]],
        });
        const heading = 'A short walk to the water';
        const expected = [essay, story, 'section-cards-dining-counter-dispatch'];
        await open();
        await button('Browse by goal').press('Enter');
        await button('Tell a story').press('Enter');
        await pick(gallery);
        await pick(article);
        await search.fill('');
        await button('Tell a story, change goal').press('Enter');
        await button('Invite diners').press('Control+s');
        await page.keyboard.press('Escape');
        assert.deepEqual(await rows.allTextContents(), [gallery, article]);
        await button('Tell a story, change goal').press('Enter');
        await button('Invite diners').press('Enter');
        await pick(cards);
        assert.deepEqual(await rows.allTextContents(), [gallery, article, cards]);
        await view('preview');
        await loaded();
        assert.deepEqual(await frame.locator('[data-selection-target]').evaluateAll(nodes =>
            nodes.map(n => n.dataset.layout)), expected);
        await apply();
        await editor.locator('.studio-heading-field input').fill(heading);
        const proposed = await stack();
        assert.equal(proposed[1].heading, heading);
        assert.notEqual(proposed[2].heading, heading);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        // The review link is only actionable after the draft receipt is confirmed.
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        const review = editor.locator('[data-release-review]');
        await review.waitFor();
        await review.press('Enter');
        await page.waitForURL(origin + base + '/releases');
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        assert.equal((await call({path: base})).selectedId, null);
        await approval.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        const output = page.locator('main [data-builder-block]');
        assert.deepEqual(await output.evaluateAll(nodes => nodes.slice(1).map(n => n.dataset.layout)), expected);
        assert.equal(await output.nth(1).locator('h2').textContent(), heading);
        assert.equal(await output.nth(2).locator('h2').textContent(), proposed[2].heading);
        assert.equal(await page.locator('[data-canvas-block], [data-selection-target], [data-selected-preview], .library-goals').count(), 0);
        const images = await page.locator('main img').evaluateAll(nodes => nodes.map(node => node.getAttribute('src')));
        assert.ok(images.length >= 3);
        for (const src of images) assert.match(src, /^\/media\/[0-9a-f]{64}\.webp$/);
    });

    // Opt in with the same flag as the full thumbnail sweep. Take the real
    // typed entries from the picker and spread forms across separate pages.
    if (process.env.BUILDER_VERIFY_ALL_PREVIEWS === '1') {
        test('Block selection full catalog preserves every typed design across viewport sizes', {timeout: 900000}, async t => {
            const {page, editor, open, pick, stack, panel, view, frame, loaded, apply, ready} = await start(t, {blocks: [home]});
            const catalog = await page.locator('[data-builder-authored-catalog]').evaluate(n => JSON.parse(n.textContent));
            const unique = new Set(catalog.map(entry => entry.id));
            assert.equal(unique.size, catalog.length);
            assert.ok(unique.size >= 1000);
            const original = await stack();
            const places = Number(await page.locator('[data-stack-input]').getAttribute('data-block-limit')) - original.length;
            const forms = catalog.filter(entry => entry.content.type === 'form');
            const groups = Math.max(forms.length, Math.ceil(catalog.length / places));
            const batches = Array.from({length: groups}, (_, i) => forms[i] ? [forms[i]] : []);
            const others = catalog.filter(entry => entry.content.type !== 'form');
            others.forEach((entry, i) => batches[i % groups].push(entry));

            for (const [index, batch] of batches.entries()) {
                await page.setViewportSize({width: 1440, height: 950});
                await open();
                for (const entry of batch) await pick(entry.name);
                await view('preview');
                await loaded();
                const targets = frame.locator('[data-selection-target]');
                assert.deepEqual(await targets.evaluateAll(nodes => nodes.map(n => n.dataset.layout)),
                    batch.map(entry => entry.id), 'Rendered order in group ' + (index + 1));
                for (const width of [1200, 768, 320]) {
                    if (width === 320) await page.setViewportSize({width, height: 700});
                    await panel.locator('[data-selection-size="' + (width === 320 ? 'fit' : width) + '"]').press('Enter');
                    const [actual, content] = await frame.locator('html').evaluate(el => [el.clientWidth, el.scrollWidth]);
                    assert.equal(actual, width);
                    assert.ok(content <= width + 1, 'Horizontal overflow at ' + width + 'px in group ' + (index + 1));
                }
                assert.deepEqual(await stack(), original);
                await apply();
                assert.deepEqual(await stack(), [...original, ...batch.map(entry => entry.content)],
                    'Complete editable content in group ' + (index + 1));
                await editor.locator('[data-canvas-undo]').press('Enter');
                await ready();
                assert.deepEqual(await stack(), original);
                t.diagnostic('Group ' + (index + 1) + '/' + groups + ' verified ' + batch.length + ' designs');
            }
        });
    }
}
