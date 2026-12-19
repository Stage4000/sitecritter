import assert from 'node:assert/strict';

const handle = (editor, edge) => editor.locator('[data-space-band=' + edge + '] button');

async function drag(page, editor, edge, distance) {
    const box = await handle(editor, edge).boundingBox();
    const x = box.x + box.width / 2;
    const y = box.y + box.height / 2;
    await page.mouse.move(x, y);
    await page.mouse.down();
    await page.mouse.move(x, y + distance, {steps: 5});
}

async function measurements(editor) {
    return editor.locator('.visual-spacing [data-size]').allTextContents();
}

export function registerSpacingCases({test, open, origin, base, publicOrigin}) {
    test('Spacing guides measure the actual layout, reveal the focused edge and leave no draft edits', async t => {
        const {page, editor, frame, button, press, top, bottom, stack, writes, choose} = await open(t);
        const original = await stack();
        const layer = editor.locator('.visual-space-layer');
        assert.ok(await layer.isHidden());
        await press('Show guides');
        const selected = frame.locator('[data-selected]');
        for (const device of ['Desktop', 'Tablet', 'Phone']) {
            await press(device);
            const sizes = await selected.evaluate(el => {
                const css = getComputedStyle(el);
                return [css.paddingTop, css.paddingBottom].map(v => Math.round(parseFloat(v)) + ' px');
            });
            assert.deepEqual(await measurements(editor), sizes);
            assert.deepEqual(await layer.locator('[data-space-size]').allTextContents(), sizes);
            assert.ok((await top.getAttribute('aria-valuetext')).startsWith(sizes[0] + ' in preview'));
            assert.ok(await button('Reset top spacing').isDisabled());
        }
        await page.setViewportSize({width: 320, height: 640});
        await press('Fit');
        for (const [edge, slider] of [['bottom', bottom], ['top', top]]) {
            await slider.focus();
            const grip = await handle(editor, edge).boundingBox();
            const viewport = await editor.locator('[data-canvas-preview]').boundingBox();
            assert.ok(grip.y >= viewport.y - 1 && grip.y + grip.height <= viewport.y + viewport.height + 1, edge);
            assert.ok(grip.width >= 44 && grip.height >= 44);
        }
        assert.deepEqual(await measurements(editor), ['44 px', '44 px']);
        await page.keyboard.press('Escape');
        assert.ok(await editor.isVisible());
        assert.ok(await layer.isHidden());
        assert.ok(await button('Show guides').evaluate(el => document.activeElement === el));
        await press('Show guides');
        await press('Content');
        await layer.waitFor({state: 'hidden'});
        await press('Design');
        await choose(2);
        assert.ok(await layer.isHidden());
        assert.equal(await button('Show guides').getAttribute('aria-pressed'), 'false');
        await press('Show guides');
        for (const device of ['Fit', 'Desktop']) {
            await press(device);
            await bottom.focus();
            assert.deepEqual(await measurements(editor), ['0 px', '0 px']);
            const [upper, lower, actions, insert, text] = await Promise.all([
                handle(editor, 'top').boundingBox(), handle(editor, 'bottom').boundingBox(),
                frame.locator('[data-canvas-toolbar]').boundingBox(), frame.locator('[data-visual-add]').boundingBox(),
                selected.locator('.content-copy').boundingBox(),
            ]);
            assert.ok(upper.x + upper.width <= actions.x && lower.x >= insert.x + insert.width, device);
            assert.ok(upper.y + upper.height <= text.y + 1 && lower.y >= text.y + text.height - 1, device);
        }
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        assert.ok(await editor.locator('.visual-fields').evaluate(e => e.scrollWidth <= e.clientWidth + 1));
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Spacing handles cancel on Escape, pointer loss and selection change without leaving stale section styles', async t => {
        const {page, editor, frame, press, stack, choose, writes} = await open(t);
        const original = await stack();
        const hero = frame.locator('[data-canvas-block="0"]');
        await press('Show guides');
        for (const reason of ['Escape', 'resize', 'selection']) {
            await drag(page, editor, 'top', 40);
            assert.ok(await hero.getAttribute('data-space-top'));
            assert.deepEqual(await stack(), original);
            if (reason === 'Escape') await page.keyboard.press('Escape');
            else if (reason === 'selection') await choose(1);
            else {
                await page.setViewportSize({width: 1280, height: 880});
                await editor.locator('.visual-space-layer[data-dragging]').waitFor({state: 'detached'});
            }
            await page.mouse.up();
            assert.ok(await editor.isVisible());
            assert.equal(await hero.getAttribute('data-space-top'), null, reason);
            assert.deepEqual(await stack(), original, reason);
        }
        assert.deepEqual(await measurements(editor), ['16 px', '32 px']);
        assert.deepEqual(writes(), []);
    });

    test('Spacing on a phone supports touch, cancellation and resetting an edge on a draft-only block', async t => {
        const {page, editor, frame, press, button, bottom, stack, ready, writes} = await open(t, 390);
        const original = await stack();
        const session = await page.context().newCDPSession(page);
        const touch = (type, ...touchPoints) => session.send('Input.dispatchTouchEvent', {type, touchPoints});
        const moving = editor.locator('.visual-space-layer[data-dragging=bottom]');
        await press('Show guides');
        await bottom.focus();
        for (const end of ['touchCancel', 'touchEnd']) {
            const grip = handle(editor, 'bottom');
            await grip.click({trial: true});
            const box = await grip.boundingBox();
            const x = box.x + box.width / 2;
            const y = box.y + box.height / 2;
            await touch('touchStart', {x, y});
            await touch('touchMove', {x, y: y - 20});
            await moving.waitFor();
            assert.deepEqual(await measurements(editor), ['44 px', '24 px']);
            assert.deepEqual(await stack(), original);
            await touch(end);
            await moving.waitFor({state: 'detached'});
            if (end === 'touchCancel') assert.deepEqual(await measurements(editor), ['44 px', '44 px']);
        }
        await ready();
        assert.equal((await stack())[0].style.space_bottom, 's48');
        await editor.locator('[data-canvas-visibility]').press('Enter');
        await ready();
        assert.match(await frame.locator('[data-canvas-guide]').innerText(), /Draft only/);
        assert.ok(await button('Show guides').isDisabled());
        assert.ok(await editor.locator('.visual-space-layer').isHidden());
        assert.deepEqual(await measurements(editor), ['Auto', '48 px']);
        await press('Reset bottom spacing');
        await ready();
        assert.equal((await stack())[0].style.space_bottom, undefined);
        assert.deepEqual(await measurements(editor), ['Auto', 'Auto']);
        await editor.locator('[data-canvas-visibility]').press('Enter');
        await ready();
        assert.ok(await button('Show guides').isEnabled());
        assert.deepEqual(await measurements(editor), ['44 px', '44 px']);
        assert.deepEqual(writes(), []);
    });

    test('Spacing drag honors preview scale, undoes linked edits once and publishes just the requested override', async t => {
        const {page, editor, frame, press, button, top, bottom, stack, ready, writes} = await open(t);
        const original = await stack();
        await press('Show guides');
        await press('Link top and bottom spacing');
        const iframe = editor.locator('[data-canvas-preview] iframe:visible');
        const scale = await iframe.evaluate(el => el.getBoundingClientRect().width / el.clientWidth);
        await drag(page, editor, 'top', 56 * scale);
        assert.deepEqual(await measurements(editor), ['128 px', '128 px']);
        assert.deepEqual(await stack(), original);
        await page.mouse.up();
        await ready();
        const both = await stack();
        assert.deepEqual(both[0].style, {...original[0].style, space_top: 's128', space_bottom: 's128'});
        await press('Undo block change');
        await ready();
        assert.deepEqual(await stack(), original);
        await press('Redo block change');
        await ready();
        assert.deepEqual(await stack(), both);

        await press('Phone');
        await press('Link top and bottom spacing');
        await press('Reset top spacing');
        await ready();
        assert.ok(await top.evaluate(el => document.activeElement === el));
        assert.deepEqual((await stack())[0].style, {...original[0].style, space_bottom: 's128'});
        assert.deepEqual(await measurements(editor), ['44 px', '64 px']);
        await press('Link top and bottom spacing');
        await press('Show guides');
        await bottom.focus();
        await drag(page, editor, 'bottom', -16);
        assert.deepEqual(await measurements(editor), ['44 px', '48 px']);
        await page.mouse.up();
        await ready();
        await bottom.press('ArrowRight');
        await ready();
        assert.deepEqual(await measurements(editor), ['44 px', '52 px']);
        const saved = await stack();
        assert.deepEqual(saved[0].style, {...original[0].style, space_bottom: 's104'});
        assert.deepEqual(saved.slice(1), original.slice(1));
        assert.equal(await frame.locator('[data-selected]').getAttribute('data-space-bottom'), 's104');
        assert.deepEqual(writes(), []);
        await press('Preview page');
        const review = editor.locator('[data-page-review]');
        const preview = review.frameLocator('iframe:visible');
        assert.equal(await preview.locator('[data-builder-block]').first().getAttribute('data-space-bottom'), 's104');
        assert.equal(await review.locator('[data-space-band]').count(), 0);
        await review.locator('[data-review-back]').click();
        await button('Save draft').click();
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(writes().length, 1);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), saved);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.locator('[data-space-band], .visual-space-layer, [data-canvas-block]').count(), 0);
        for (const [width, topSize, bottomSize] of [[320, 44, 52], [1200, 72, 104]]) {
            await page.setViewportSize({width, height: 720});
            const padding = await page.locator('[data-builder-block]').first().evaluate(el => {
                const style = getComputedStyle(el);
                return [parseFloat(style.paddingTop), parseFloat(style.paddingBottom)];
            });
            assert.deepEqual(padding, [topSize, bottomSize]);
        }
    });
}
