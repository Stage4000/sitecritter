import assert from 'node:assert/strict';

export function registerCanvasTextCases({test, fixture, mount, origin, base}) {
    async function start(t, width, restrictEvents = false) {
        const call = fixture(t);
        const before = await call({path: base, control: 'empty_pages'});
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width === 320});
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
        });
        if (restrictEvents) {
            // Model engines that decline parent listeners in a sandboxed srcdoc.
            await page.addInitScript(() => {
                document.addEventListener('load', ({target}) => {
                    if (target.matches?.('[data-canvas-preview] iframe')) {
                        target.contentDocument.addEventListener('canvas-probe', event => event.stopImmediatePropagation(), true);
                    }
                }, true);
            });
        }
        await page.goto(origin + base + '/pages/create?design=studio');
        const dialog = page.getByRole('dialog', {name: 'Visual editor'});
        if (!await dialog.isVisible()) await page.locator('[data-canvas-open]').press('Enter');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await ready();
        const frame = dialog.frameLocator('iframe:visible');
        return {
            page, dialog, before, call, ready,
            hero: frame.locator('[data-canvas-block="0"]'),
            editor: frame.locator('textarea[data-canvas-text]'),
            stack: async () => JSON.parse(await page.locator('[data-stack-input]').inputValue()),
            saves: () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas'),
        };
    }

    test('Canvas preview keeps the page visible beside the inspector with enlarged text and restricted events', async t => {
        const {page, dialog, stack, saves, ready} = await start(t, 1440, true);
        const controls = dialog.getByRole('group', {name: 'Block preview controls'});
        const edit = controls.getByRole('button', {name: /^Edit Hero in settings, block 1 of /});
        const original = await stack();
        await controls.waitFor();
        await page.setViewportSize({width: 640, height: 360});
        await page.evaluate(() => { document.documentElement.style.fontSize = '150%'; });
        await edit.locator('svg').waitFor();
        await ready();
        const preview = dialog.locator('[data-canvas-preview]');
        assert.ok((await preview.boundingBox()).height >= 100);
        assert.equal(await preview.locator('iframe:visible').getAttribute('sandbox'), 'allow-same-origin');
        assert.ok(await controls.evaluate(bar => {
            const buttons = [...bar.querySelectorAll('button')].filter(button => button.getClientRects().length);
            return buttons.length === 5 && buttons.some(button => button.getAttribute('aria-label') === 'Choose text to edit')
                && bar.scrollWidth <= bar.clientWidth + 1
                && buttons.every(button => button.offsetWidth >= 44 && button.offsetHeight >= 44);
        }));
        for (const scale of [150, 200]) {
            await page.evaluate(value => { document.documentElement.style.fontSize = value + '%'; }, scale);
            const tabs = dialog.getByRole('group', {name: 'Settings view'});
            assert.ok(await tabs.evaluate(row => {
                const panels = [...row.querySelectorAll('[data-panel]')];
                return panels.length === 2 && row.scrollWidth <= row.clientWidth + 1 && panels.every(button => {
                    const range = document.createRange();
                    range.selectNodeContents(button.lastChild);
                    return range.getClientRects().length === 1 && button.scrollWidth <= button.clientWidth + 1;
                });
            }), 'Settings names should fit at ' + scale + '%');
        }
        await controls.getByRole('button', {name: 'Next block'}).press('Enter');
        await controls.getByRole('button', {name: 'Previous block'}).press('Enter');
        assert.ok(await edit.evaluate(button => button.matches(':focus')));
        await page.setViewportSize({width: 1440, height: 900});
        await edit.locator('strong').waitFor();
        assert.equal(await edit.locator('strong').innerText(), 'Edit Hero');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(saves(), []);
    });

    for (const width of [320, 1440]) test('Canvas preview keeps block editing outside an event-restricted frame at ' + width, async t => {
        const {page, dialog, stack, saves, ready} = await start(t, width, true);
        const original = await stack();
        const frame = dialog.locator('[data-canvas-preview] iframe:visible');
        const preview = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        const controls = dialog.getByRole('group', {name: 'Block preview controls'});
        const next = controls.getByRole('button', {name: 'Next block'});
        const previous = controls.getByRole('button', {name: 'Previous block'});
        const edit = controls.getByRole('button', {name: /^Edit /});
        const block = dialog.getByRole('combobox', {name: 'Selected block'});
        const content = dialog.locator('.studio-heading-field input');
        const count = original.length;
        assert.ok(count > 1);
        assert.match(await dialog.locator('[data-canvas-status]').textContent(), /Preview only/);
        assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await frame.getAttribute('referrerpolicy'), 'no-referrer');
        assert.equal(await preview.locator('[data-visual-add],[data-canvas-toolbar],a[href],form[action],script').count(), 0);
        assert.ok(await previous.isDisabled());
        assert.ok(await controls.evaluate(el => el.clientWidth > 0 && el.scrollWidth <= el.clientWidth));
        const photo = controls.getByRole('button', {name: 'Photo settings', exact: true});
        assert.ok((await photo.boundingBox()).height >= 44 && (await photo.boundingBox()).width >= 44);
        await photo.press('Enter');
        const picker = dialog.locator('.studio-media-controls[open]');
        assert.ok(await picker.locator('summary').evaluate(el => document.activeElement === el));
        assert.equal(await picker.getByLabel('Choose from your media library').isVisible(), true);
        assert.deepEqual(await stack(), original);
        assert.deepEqual(saves(), []);
        await picker.locator('summary').press('Enter');
        await next.press('Enter');
        assert.equal(await block.inputValue(), '1');
        assert.equal(await preview.locator('[data-selected]').getAttribute('data-canvas-block'), '1');
        for (let i = 2; i < count; i++) await next.press('Enter');
        assert.ok(await next.isDisabled());
        assert.ok(await edit.evaluate(el => el === document.activeElement));
        await block.selectOption('1');
        await previous.click();
        assert.match(await edit.getAttribute('aria-label'), /Edit Hero in settings, block 1 of /);
        await dialog.locator('[data-panel="design"]').press('Enter');
        await dialog.getByRole('button', {name: 'Show guides'}).press('Enter');
        await dialog.locator('.visual-space-layer:visible').waitFor();
        await edit.press('Enter');
        assert.ok(await content.evaluate(el => el === document.activeElement));
        const heading = 'Studio lighting and design';
        await content.fill(heading);
        await preview.getByRole('heading', {name: heading}).waitFor();
        await ready();
        assert.equal((await stack())[0].heading, heading);
        assert.equal(await controls.count(), 1);
        assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
        assert.ok(await previous.isDisabled());
        await dialog.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.deepEqual(saves(), []);
    });

    test('Canvas text mirrors the inspector and protects unfinished typing during navigation', async t => {
        const {page, dialog, hero, editor, stack, saves} = await start(t, 1440);
        const original = await stack();
        const control = dialog.locator('.studio-heading-field input');
        const state = dialog.locator('[data-canvas-save-state]');
        const canLeave = () => page.evaluate(() => window.dispatchEvent(new Event('beforeunload', {cancelable: true})));
        await hero.locator('h1').click();
        assert.equal(await dialog.locator('.visual-preview-controls:visible').count(), 0);
        assert.ok(await canLeave(), 'selection alone is clean');
        await editor.fill('Still working');
        assert.equal(await control.inputValue(), 'Still working');
        assert.equal(await state.getAttribute('data-state'), 'editing');
        assert.ok(await dialog.locator('[data-canvas-undo]').isDisabled());
        const leaving = page.waitForEvent('dialog');
        await page.close({runBeforeUnload: true});
        const prompt = await leaving;
        assert.equal(prompt.type(), 'beforeunload');
        await prompt.dismiss();
        assert.equal(await editor.inputValue(), 'Still working');
        await editor.press('Escape');
        assert.equal(await control.inputValue(), original[0].heading);
        assert.equal(await state.getAttribute('data-state'), 'clean');
        assert.ok(await canLeave());
        assert.deepEqual(await stack(), original);
        assert.deepEqual(saves(), []);
    });

    test('Canvas text keeps the selection through a transient blur and commits on a real focus change', async t => {
        const {page, dialog, hero, editor, stack, saves, ready} = await start(t, 1440);
        const original = await stack();
        const control = dialog.locator('.studio-heading-field input');
        await hero.locator('h1').click();
        await editor.fill('Still working');
        await editor.evaluate(el => el.setSelectionRange(6, 13));
        // Firefox emits blur on dismissing a leave prompt while the textarea
        // still owns focus. Exercise that sequence even on other engines.
        await editor.dispatchEvent('blur');
        await page.keyboard.insertText('writing');
        assert.equal(await control.inputValue(), 'Still writing');
        assert.deepEqual(await stack(), original);
        assert.ok(await dialog.locator('[data-canvas-undo]').isDisabled());
        await page.keyboard.press('Control+z');
        assert.equal(await editor.inputValue(), 'Still working');
        await control.click();
        await ready();
        assert.ok(await control.evaluate(el => el === document.activeElement));
        assert.equal((await stack())[0].heading, 'Still working');
        await dialog.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.deepEqual(saves(), []);
    });

    for (const width of [320, 1440]) test('Canvas text keeps native undo and commits one bounded heading at ' + width, async t => {
        const {page, dialog, before, call, ready, hero, editor, stack, saves} = await start(t, width);
        const original = await stack();
        const heading = hero.locator('h1');
        const commits = await dialog.locator('.studio-heading-field input').evaluateHandle(control => {
            const values = [];
            control.addEventListener('input', () => values.push(control.value));
            return values;
        });
        await heading.click();
        assert.equal(await editor.getAttribute('aria-label'), 'Heading on page');
        assert.ok(await editor.evaluate(el => {
            const view = el.ownerDocument.defaultView;
            return el === el.ownerDocument.activeElement
                && view.getComputedStyle(el).font === view.getComputedStyle(el.parentElement).font;
        }));
        await editor.press('Control+a');
        await page.keyboard.type('A new idea');
        await editor.press('Control+z');
        assert.equal(await editor.inputValue(), original[0].heading);
        await editor.fill('東京');
        await editor.dispatchEvent('keydown', {key: 'Enter', isComposing: true});
        assert.ok(await editor.isVisible(), 'the IME owns Enter until composition is complete');
        await editor.press('Escape');
        assert.ok(await dialog.isVisible());
        assert.equal(await heading.innerText(), original[0].heading);
        assert.deepEqual(await stack(), original);
        await heading.click();
        await editor.press('Control+a');
        await page.keyboard.insertText('W'.repeat(110));
        assert.equal(await editor.inputValue(), 'W'.repeat(96));
        assert.ok(await editor.evaluate(el => el.ownerDocument.documentElement.scrollWidth <= el.ownerDocument.defaultView.innerWidth));
        assert.deepEqual(await stack(), original, 'the unfinished text has not entered block history');
        assert.deepEqual(await commits.jsonValue(), []);
        await editor.press('Enter');
        await ready();
        assert.deepEqual(await commits.jsonValue(), ['W'.repeat(96)]);
        await commits.dispose();
        assert.equal(await heading.innerText(), 'W'.repeat(96));
        await dialog.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original, 'one Undo restores the entire text gesture');
        assert.deepEqual(saves(), []);
        const after = await call({path: base});
        assert.deepEqual(after.pages, before.pages);
        assert.equal(after.audits, before.audits);
    });

    test('Canvas text switches fields in one click without a stale frame interrupting typing', async t => {
        const {hero, editor, dialog, stack, saves, ready} = await start(t, 1440);
        const heading = hero.locator('h1');
        const lead = hero.locator('.lead');
        await heading.click();
        await editor.fill('Rooms made for living.');
        await lead.click();
        const next = lead.locator('[data-canvas-text]');
        await next.press('Control+a');
        // Continue typing through the normal preview debounce interval.
        await next.pressSequentially('Quiet interiors', {delay: 40});
        assert.equal(await next.inputValue(), 'Quiet interiors');
        assert.equal(await dialog.locator('[data-canvas-save-state]').getAttribute('data-state'), 'editing');
        await next.press('Enter');
        await ready();
        const [saved] = await stack();
        assert.equal(saved.heading, 'Rooms made for living.');
        assert.equal(saved.subheading, 'Quiet interiors');
        assert.equal(await heading.textContent(), saved.heading);
        assert.equal(await lead.textContent(), saved.subheading);
        assert.deepEqual(saves(), []);
    });

    test('Canvas text commits on blur and saves multiline plain text once with the keyboard', async t => {
        const {page, ready, hero, editor, stack, saves} = await start(t, 1200);
        const lead = hero.locator('.lead');
        await lead.click();
        await editor.fill('Original\nobjects');
        await editor.blur();
        await ready();
        assert.equal((await stack())[0].subheading, 'Original objects');
        const body = hero.locator('.content-copy');
        await body.click();
        await editor.fill('Color & light');
        await editor.press('End');
        await editor.press('Enter');
        await page.keyboard.insertText('<img src="https://example.invalid/paint">');
        const expected = 'Color & light\n<img src="https://example.invalid/paint">';
        assert.equal(await editor.inputValue(), expected);
        assert.equal(await body.locator('img').count(), 0);
        await editor.press('Control+s');
        await page.waitForURL(/\/builder\/pages\/[0-9]+#design-1$/);
        assert.equal(saves().length, 1);
        assert.equal(saves()[0].result.selectedId, null);
        await page.goto(page.url().split('#')[0] + '/preview');
        const result = page.locator('.hero .content-copy').first();
        assert.equal(await result.textContent(), expected);
        assert.equal(await result.locator('img').count(), 0);
        assert.equal(await page.locator('[data-canvas-text]').count(), 0);
    });
}
