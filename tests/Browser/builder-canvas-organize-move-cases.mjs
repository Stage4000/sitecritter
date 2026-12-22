import assert from 'node:assert/strict';

async function drag({page, item}, from, to) {
    const start = await item('grip').nth(from).boundingBox();
    const end = await item('grip').nth(to).boundingBox();
    await page.mouse.move(start.x + 20, start.y + 24);
    await page.mouse.down();
    await page.mouse.move(end.x + 20, end.y + (from > to ? 10 : end.height - 10), {steps: 7});
}

export function registerOrganizerMoves({test, start}) {
    test('Organize blocks drags a scattered group across draft rows as one reviewed edit', async t => {
        const flow = await start(t);
        const {page, editor, item, list, input, original, stack, frame, verified, ready} = flow;
        const heading = index => original[index].heading;
        await input(3).check();
        await input(1).check();
        await drag(flow, 3, 0);
        assert.equal(await item('placement').innerText(), 'Move 2 blocks to 1–2');
        assert.equal(await list.locator('[data-lifted]').count(), 2);
        assert.equal(await list.locator('li').first().getAttribute('data-drop'), 'before');
        assert.deepEqual(await list.locator('strong').allTextContents(), original.map(b => b.heading));
        assert.ok(await item('apply').isDisabled());
        await page.mouse.up();
        await verified();
        const order = [1, 3, 0, 2, 4];
        assert.deepEqual(await list.locator('strong').allTextContents(), order.map(heading));
        assert.equal(await list.locator('[data-lifted], [data-drop]').count(), 0);
        assert.ok(await input(1).evaluate(el => el.matches(':focus')));
        assert.equal(await frame.locator('#section-lodging').getAttribute('data-canvas-block'), '1');
        assert.equal(await frame.locator('[data-picked]').count(), 2);
        assert.deepEqual(await stack(), original);
        await item('undo').click();
        assert.ok(await input(3).evaluate(el => el.matches(':focus')));
        assert.ok(await input(1).isChecked());
        assert.ok(await input(3).isChecked());
        assert.ok(await item('apply').isDisabled());
        await item('redo').click();
        await verified();
        assert.ok(await input(1).evaluate(el => el.matches(':focus')));
        await item('apply').click();
        await ready();
        assert.deepEqual(await stack(), order.map(i => original[i]));
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
    });

    test('Organize blocks moves an unchecked row alone and cancels a drag without losing the selection', async t => {
        const flow = await start(t, {width: 390});
        const {page, item, list, input, panel, original, stack, verified} = flow;
        await input(2).check();
        for (const stop of ['Escape', 'outside', 'resize']) {
            await drag(flow, 0, 3);
            assert.equal(await list.locator('[data-lifted]').count(), 1);
            if (stop === 'Escape') await page.keyboard.press('Escape');
            if (stop === 'outside') await page.mouse.move(20, 30);
            if (stop === 'resize') await page.setViewportSize({width: 430, height: 920});
            await item('placement').waitFor({state: 'hidden'});
            await page.mouse.up();
            assert.ok(await panel.isVisible());
            assert.ok(await input(2).isChecked());
            assert.equal(await list.locator('[data-lifted], [data-drop]').count(), 0);
            assert.ok(await item('undo').isDisabled());
        }
        await drag(flow, 0, 3);
        await page.mouse.up();
        await verified();
        assert.ok(await input(3).isChecked());
        assert.equal(await list.locator('input:checked').count(), 1);
        assert.equal(await list.locator('strong').nth(3).textContent(), original[0].heading);
        await input(3).press('Escape');
        assert.deepEqual(await stack(), original);
    });

    test('Organize blocks supports keyboard moves, bounded destinations and branching redo', async t => {
        const {input, item, list, original, stack, verified, ready} = await start(t);
        const rows = () => list.locator('strong').allTextContents();
        const names = indexes => indexes.map(i => original[i].heading);
        await input(0).press('Alt+ArrowUp');
        assert.ok(await item('undo').isDisabled());
        await input(1).check();
        await input(3).check();
        await input(3).press('Alt+ArrowDown');
        assert.deepEqual(await rows(), names([0, 2, 4, 1, 3]));
        assert.ok(await input(4).evaluate(control => control.matches(':focus')));
        assert.equal(await item('announcement').textContent(), 'Moved 2 blocks to positions 4 through 5.');
        await input(4).press('Alt+ArrowUp');
        assert.deepEqual(await rows(), names([0, 2, 1, 3, 4]));
        await input(3).press('Alt+Home');
        await input(1).press('Alt+End');
        await input(4).press('Control+z');
        assert.deepEqual(await rows(), names([1, 3, 0, 2, 4]));
        await input(0).press('Control+Shift+z');
        assert.deepEqual(await rows(), names([0, 2, 4, 1, 3]));
        await input(3).press('Control+z');
        await input(0).press('Control+y');
        assert.deepEqual(await rows(), names([0, 2, 4, 1, 3]));
        await input(3).press('Control+z');
        await input(1).press('Alt+ArrowDown');
        assert.ok(await item('redo').isDisabled());
        await verified();
        assert.deepEqual(await stack(), original);
        await item('apply').press('Enter');
        await ready();
        assert.deepEqual(await stack(), [0, 1, 3, 2, 4].map(i => original[i]));
    });

    test('Organize blocks scrolls a long list with a stationary touch and drops only on release', async t => {
        const blocks = Array.from({length: 18}, (_, i) => ({type: 'content', heading: 'Destination ' + (i + 1)}));
        const {page, input, list, item, original, stack, ready, verified} = await start(t, {width: 320, touch: true, blocks});
        await page.setViewportSize({width: 320, height: 667});
        await input(0).tap();
        await input(1).tap();
        const cdp = await page.context().newCDPSession(page);
        const {x, y, height, width} = await item('grip').first().boundingBox();
        assert.ok(height >= 44 && width >= 44);
        const box = await list.boundingBox();
        const touch = (type, at) => cdp.send('Input.dispatchTouchEvent', {type, touchPoints: at ? [{x: x + 16, y: at}] : []});
        await touch('touchStart', y + 18);
        await touch('touchMove', box.y + box.height - 8);
        await list.locator('li:last-child[data-drop=after]').waitFor();
        assert.ok(await item('apply').isDisabled());
        assert.equal(await list.locator('strong').first().textContent(), blocks[0].heading);
        await touch('touchEnd');
        await verified();
        assert.equal(await list.locator('strong').last().textContent(), blocks[1].heading);
        assert.deepEqual(await stack(), original);
        await item('apply').tap();
        await ready();
        assert.deepEqual(await stack(), [...original.slice(2), original[0], original[1]]);
    });
}
