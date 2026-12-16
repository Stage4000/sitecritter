import assert from 'node:assert/strict';

export function registerCanvasAppearanceCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function open(t, {first = false, legacy, hold, width = 1440} = {}) {
        const call = fixture(t);
        if (first) await call({path: base, control: 'empty_pages'});
        if (legacy) {
            const path = base + '/pages/2';
            const before = await call({path});
            const response = await call({path, method: 'POST', form: {
                _csrf: 'authoring-release-token', title: 'Contact', slug: '/contact',
                access_revision: String(before.pages.find(page => Number(page.id) === 2).current_revision_id),
                hero_heading: 'Visit the studio', hero_body: 'We are open on Saturday.', accent_color: legacy,
            }});
            assert.equal(response.status, 302);
            const saved = response.pages.find(page => Number(page.id) === 2);
            assert.equal(JSON.parse(saved.current_content_json).theme.accent, legacy);
        }
        const writes = [];
        const serve = async input => {
            const result = await call(input);
            if (input.method === 'POST' && input.path !== base + '/canvas') {
                writes.push(input.form);
                if (input.path === base + '/pages/2') await hold;
            }
            return result;
        };
        const {context, unexpected} = await mount(t, serve, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const dialog = page.locator('dialog.visual-editor');
        const panel = dialog.locator('[data-visual-page]');
        const hex = panel.getByRole('textbox', {name: 'Hex color'});
        const picker = panel.getByLabel('Accent color', {exact: true});
        const choice = name => panel.getByRole('radio', {name, exact: true});
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const state = value => dialog.locator('[data-canvas-save-state][data-state="' + value + '"]').waitFor({state: 'attached'});
        const frame = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        const colors = root => root.locator('html').evaluate(el => ['--accent', '--accent-text'].map(key =>
            getComputedStyle(el).getPropertyValue(key).trim()));
        await page.goto(origin + base + '/pages/' + (first ? 'create?design=studio' : '2') + '#design');
        await ready();
        await dialog.locator('[data-canvas-setup]').press('Enter');
        await panel.waitFor();
        return {page, dialog, panel, hex, picker, choice, ready, state, frame, colors, writes};
    }

    test('Page accent expands legacy three-digit colors before the browser can replace them with black', async t => {
        const {page, hex, picker, frame, colors, state, writes} = await open(t, {legacy: '#aBc'});
        await state('clean');
        assert.equal(await page.locator('#page-accent').inputValue(), '#aabbcc');
        assert.equal(await hex.inputValue(), '#AABBCC');
        assert.equal(await picker.inputValue(), '#aabbcc');
        assert.deepEqual(await colors(frame), ['#aabbcc', '#000']);
        await hex.press('Control+s');
        await state('saved');
        assert.deepEqual(writes.map(form => form.accent_color), ['#aabbcc']);
    });

    test('Page accent presets, native color and reset share one field and match the rendered foreground', async t => {
        const {page, panel, picker, hex, choice, ready, state, frame, colors, writes} = await open(t);
        const initial = await picker.inputValue();
        const contrast = panel.locator('[data-accent-contrast]');
        const reset = panel.getByRole('button', {name: 'Reset'});
        assert.equal(await hex.inputValue(), initial.toUpperCase());
        assert.equal(await panel.getByRole('radio').count(), 6);
        assert.equal(await panel.locator('[role=radio][tabindex="0"]').count(), 1);
        await choice('Crimson').press('Space');
        await ready();
        assert.equal(await hex.inputValue(), '#B42339');
        assert.match(await contrast.textContent(), /White text/);
        assert.deepEqual(await colors(frame), ['#b42339', '#fff']);
        await choice('Crimson').press('ArrowLeft');
        assert.ok(await choice('Violet').isChecked());
        await page.keyboard.press('ArrowRight');
        assert.ok(await choice('Crimson').isChecked());
        assert.ok(await choice('Crimson').evaluate(el => el.matches(':focus')));
        await picker.fill('#ffffff');
        assert.equal(await panel.locator('[aria-checked=true]').count(), 0);
        assert.match(await contrast.innerText(), /Black text\s+21\.0:1/);
        assert.equal(await hex.inputValue(), '#FFFFFF');
        await reset.press('Enter');
        await state('clean');
        assert.equal(await picker.inputValue(), initial);
        assert.deepEqual(await page.locator('#builder-editor-form').evaluate(form =>
            new FormData(form).getAll('accent_color')), [initial]);
        assert.deepEqual(writes, []);
    });

    test('Page accent rejects malformed hex without changing the draft or losing typing during a save', async t => {
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        t.after(() => release());
        const {page, panel, picker, hex, state, writes} = await open(t, {hold});
        const initial = await picker.inputValue();
        for (const value of ['', '#12345678', 'blue', '#12z345', '#011222;']) {
            await hex.fill(value);
            assert.equal(await hex.getAttribute('aria-invalid'), 'true');
            assert.equal(await picker.inputValue(), initial);
            assert.equal(await page.locator('#page-accent').inputValue(), initial);
        }
        await state('clean');
        await hex.press('Escape');
        assert.ok(await panel.isVisible());
        assert.equal(await hex.inputValue(), initial.toUpperCase());
        await hex.fill('E47A3c');
        await state('dirty');
        await hex.press('Control+s');
        await state('saving');
        await hex.fill('#17');
        release();
        await state('saved');
        assert.equal(await hex.inputValue(), '#17');
        assert.equal(await picker.inputValue(), '#e47a3c');
        assert.deepEqual(writes.map(form => form.accent_color), ['#e47a3c']);
        await hex.pressSequentially('236A');
        await state('dirty');
        assert.equal(await hex.getAttribute('aria-invalid'), null);
        assert.equal(await page.locator('#page-accent').inputValue(), '#17236a');
        await hex.fill('incorrect');
        await hex.press('Tab');
        assert.equal(await hex.inputValue(), '#17236A');
        assert.match(await panel.locator('#visual-color-help').innerText(), /Kept #17236A/);
        assert.equal(writes.length, 1);
    });

    test('Page accent chosen during a save remains a distinct unsaved edit', async t => {
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        t.after(() => release());
        const {page, panel, choice, hex, state, writes} = await open(t, {hold});
        await hex.fill('#08364A');
        await hex.press('Control+s');
        await state('saving');
        await choice('Evergreen').click();
        release();
        await state('dirty');
        assert.equal(await hex.inputValue(), '#15705C');
        assert.ok(await choice('Evergreen').isChecked());
        assert.deepEqual(writes.map(form => form.accent_color), ['#08364a']);
        await choice('Evergreen').press('Control+s');
        await state('saved');
        assert.deepEqual(writes.map(form => form.accent_color), ['#08364a', '#15705c']);
        await panel.locator('[data-page-advanced]').click();
        assert.equal(await page.locator('#page-accent').inputValue(), '#15705c');
    });

    test('Page accent palette fits the phone dock and remains usable with enlarged text and forced colors', async t => {
        const {page, panel, hex, choice, writes} = await open(t, {width: 320});
        for (const [width, height, scale] of [[320, 568, 100], [330, 680, 100], [320, 568, 200], [568, 320, 100],
            [768, 900, 100], [768, 900, 200], [1200, 800, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(zoom => document.documentElement.style.fontSize = zoom + '%', scale);
            await choice('Saffron').press('Space');
            assert.ok(await page.locator('dialog.visual-editor #visual-section').isHidden());
            const light = await hex.boundingBox();
            await choice('Cobalt').press('ArrowDown');
            assert.ok(await choice('Violet').isChecked());
            assert.equal((await hex.boundingBox()).width, light.width, 'Contrast updates must not resize the input');
            if (scale === 100) assert.ok(await choice('Violet').evaluate(el =>
                parseFloat(getComputedStyle(el, '::before').width) >= 28));
            await hex.focus();
            assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await hex.evaluate(field => {
                const box = field.getBoundingClientRect();
                const view = field.closest('[data-visual-page]').getBoundingClientRect();
                return box.top >= Math.max(0, view.top) - 1 && box.bottom <= Math.min(innerHeight, view.bottom) + 1
                    && field.scrollWidth <= field.clientWidth + 1;
            }), 'The entire color stays legible at ' + width + 'px and ' + scale + '%');
        }
        await page.emulateMedia({forcedColors: 'active'});
        await choice('Cobalt').click();
        assert.ok(await choice('Cobalt').isChecked());
        assert.ok(await choice('Cobalt').locator('svg').isVisible());
        assert.deepEqual(writes, []);
    });

    test('Page accent on a new homepage reaches a checked release with the same text contrast', async t => {
        const {page, panel, dialog, hex, choice, colors, ready, frame, writes} = await open(t, {first: true});
        await choice('Saffron').click();
        await ready();
        const preview = await colors(frame);
        assert.deepEqual(preview, ['#f3bf47', '#000']);
        assert.match(await panel.locator('[data-accent-contrast]').innerText(), /Black text\s+12\.4:1/);
        assert.deepEqual(writes, []);
        await dialog.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/pages\/\d+#design-1$/);
        await ready();
        await dialog.locator('[data-canvas-setup]').press('Enter');
        assert.equal(await hex.inputValue(), '#F3BF47');
        assert.ok(await choice('Saffron').isChecked());
        assert.deepEqual(writes.map(form => form.accent_color), ['#f3bf47']);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await colors(page), preview);
        assert.equal(await page.locator('[data-page-hex]').count(), 0);
    });
}
