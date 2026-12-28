import assert from 'node:assert/strict';
import {registerStyleMatchCases} from './builder-canvas-style-match-cases.mjs';
import {registerTypeScaleCases} from './builder-canvas-type-scale-cases.mjs';
import {registerSpacingCases} from './builder-canvas-spacing-cases.mjs';

export function registerCanvasDesignCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function open(t, width = 1440, additional = [], touch = false) {
        const call = fixture(t);
        const path = base + '/pages/1';
        const before = await call({path});
        const blocks = [
            {type: 'hero', heading: 'Meet the makers', body: 'Artists open their studios for one week.',
                image_url: '/assets/builder-demos/studio-hero.webp', image_alt: 'The workshop',
                style: {layout: 'hero-invitation-running-start', tone: 'dark', animation: 'rise'}},
            {type: 'content', heading: 'Visit a studio', body: 'Walk between workshops.',
                style: {layout: 'split', tone: 'tint', spacing: 'compact', space_top: 's16'},
                text_styles: {heading: 'display'}},
            {type: 'content', heading: 'Studio map', body: 'Start in the market square.',
                style: {space_top: 's0', space_bottom: 's0'}},
            ...additional,
        ];
        const result = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Open studios', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(page => Number(page.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500, touch});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + path + '#design');
        const editor = page.locator('dialog.visual-editor');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const button = name => editor.getByRole('button', {name, exact: true});
        const press = name => button(name).press('Enter');
        const choose = i => editor.locator('#visual-section').selectOption(String(i));
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        const top = editor.getByRole('slider', {name: 'Top spacing'});
        const bottom = editor.getByRole('slider', {name: 'Bottom spacing'});
        await ready();
        await press('Design');
        return {page, editor, frame, ready, button, press, choose, stack, writes, top, bottom};
    }

    registerTypeScaleCases({test, open, origin, base, publicOrigin});
    registerSpacingCases({test, open, origin, base, publicOrigin});
    registerStyleMatchCases({test, open, origin, base, publicOrigin});

    test('Design spacing presets override authored hero padding and reset both custom edges', async t => {
        const {frame, ready, press, stack, top, bottom} = await open(t);
        const hero = frame.locator('[data-selected]');
        const spacing = () => hero.evaluate(el => {
            const computed = getComputedStyle(el);
            return [computed.paddingTop, computed.paddingBottom];
        });
        const automatic = await spacing();
        await top.press('Home');
        await bottom.press('End');
        await ready();
        assert.deepEqual(await spacing(), ['0px', '160px']);
        for (const [preset, size] of [['Compact', '32px'], ['Roomy', '112px']]) {
            await press(preset);
            await ready();
            assert.deepEqual(await spacing(), [size, size]);
            assert.equal((await stack())[0].style.space_top, undefined);
            assert.equal((await stack())[0].style.space_bottom, undefined);
        }
        await press('Standard');
        await ready();
        assert.deepEqual(await spacing(), automatic);
    });

    test('Design previews spacing while dragging, commits once, and can restore the selected preset', async t => {
        const {page, frame, editor, ready, press, stack, top, bottom, writes} = await open(t);
        const original = await stack();
        const hero = frame.locator('[data-selected]');
        await press('Link top and bottom spacing');
        const box = await top.boundingBox();
        await page.mouse.move(box.x + box.width * .45, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(box.x + box.width - 3, box.y + box.height / 2, {steps: 8});
        assert.equal(await hero.getAttribute('data-space-top'), 's160');
        assert.equal(await hero.getAttribute('data-space-bottom'), 's160');
        assert.deepEqual(await stack(), original, 'An active pointer previews the spacing without editing the model');
        await page.mouse.up();
        await ready();
        const linked = await stack();
        assert.deepEqual(linked[0].style, {...original[0].style, space_top: 's160', space_bottom: 's160'});
        await press('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        await press('Redo block change');
        await ready();
        assert.deepEqual(await stack(), linked);
        await bottom.press('Home');
        await ready();
        assert.equal((await stack())[0].style.space_top, 's160');
        assert.equal((await stack())[0].style.space_bottom, 's0');
        assert.equal(await editor.locator('[data-kind=spacing] [aria-pressed=true]').count(), 0);
        await press('Standard');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.equal(await hero.getAttribute('data-space-bottom'), null);
        assert.deepEqual(writes(), []);
    });

    test('Copy style keeps the destination layout, text, and typography through undo, preview, save and checked release', async t => {
        const {page, frame, editor, ready, button, press, choose, stack, top, bottom, writes} = await open(t);
        assert.ok(await button('Paste style').isDisabled());
        await top.press('Home');
        await bottom.press('End');
        await ready();
        const original = await stack();
        await press('Copy style');
        await press('Paste style');
        assert.match(await editor.locator('#visual-style-note').innerText(), /already uses/);
        assert.deepEqual(await stack(), original);
        await choose(1);
        assert.deepEqual(await stack(), original);
        await press('Paste style');
        await ready();
        const pasted = await stack();
        assert.deepEqual(pasted[1], {...original[1], style: {...original[0].style, layout: 'split'}});
        assert.deepEqual([pasted[0], pasted[2]], [original[0], original[2]]);
        assert.ok(await button('Paste style').evaluate(el => el === document.activeElement));
        await press('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        await press('Redo block change');
        await ready();
        assert.deepEqual(await stack(), pasted);
        assert.equal(await frame.locator('[data-selected]').getAttribute('data-space-bottom'), 's160');
        await press('Preview page');
        const review = editor.locator('[data-page-review]');
        const preview = review.frameLocator('iframe:visible');
        const second = preview.locator('[data-builder-block]').nth(1);
        await second.waitFor();
        assert.equal(await second.getAttribute('data-space-bottom'), 's160');
        assert.equal(await preview.locator('[data-selected], [data-visual-add], [data-canvas-toolbar]').count(), 0);
        await review.locator('[data-review-back]').click();
        assert.deepEqual(writes(), []);
        await press('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(writes().length, 1);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), pasted);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('[data-visual-add], [data-canvas-toolbar], [data-canvas-block]').count(), 0);
        for (const [width, expected] of [[1200, 160], [768, 102.4], [320, 80]]) {
            await page.setViewportSize({width, height: 720});
            const geometry = await page.locator('[data-builder-block]').evaluateAll(sections =>
                sections.map(el => [parseFloat(getComputedStyle(el).paddingTop), parseFloat(getComputedStyle(el).paddingBottom)]));
            assert.deepEqual(geometry, [[0, expected], [0, expected], [0, 0]]);
        }
    });

    test('Spacing works in the narrow dock and a scaled desktop canvas keeps insertion clear of flush sections', async t => {
        const {page, editor, frame, ready, press, choose, stack, top, bottom} = await open(t, 320);
        await page.setViewportSize({width: 320, height: 568});
        await choose(1);
        await top.press('Home');
        await bottom.press('Home');
        await ready();
        for (const device of ['Fit', 'Desktop']) {
            await press(device);
            const insert = frame.locator('[data-visual-add]');
            await insert.scrollIntoViewIfNeeded();
            const [box, above, below] = await Promise.all([insert.boundingBox(),
                frame.locator('[data-selected] .content-copy').boundingBox(),
                frame.locator('[data-canvas-block="2"] h2').boundingBox()]);
            assert.ok(box.width >= 43.9 && box.height >= 43.9, device);
            assert.ok(box.y > above.y + above.height && box.y + box.height < below.y, device);
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await bottom.focus();
        assert.ok(await editor.locator('.visual-fields').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        await press('Back to page editor');
        const card = page.locator('.studio-card').nth(1);
        await card.locator('.studio-settings > summary').click();
        await card.locator('[data-space-edges] > summary').click();
        const raw = card.getByRole('combobox', {name: 'Top spacing', exact: true});
        assert.equal(await raw.inputValue(), 's0');
        await raw.selectOption('s96');
        assert.equal((await stack())[1].style.space_top, 's96');
        assert.equal((await stack())[1].style.space_bottom, 's0');
    });
}
