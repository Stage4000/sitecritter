import assert from 'node:assert/strict';

export function registerMenuArrangeCases({test, menu, send, base, origin, publicOrigin, mount}) {
    async function arrange(t, width = 1440) {
        const session = await menu(t, width, ['Gallery', 'Workshops', 'Private events', 'Visit the studio', 'Get in touch']);
        const {panel, ready, parent, row, page} = session;
        await panel.locator('[data-header-action]').selectOption('7');
        for (const id of [4,5]) {
            await parent(id).focus();
            await parent(id).selectOption('3');
        }
        await ready();
        const toggle = panel.locator('[data-menu-arrange]');
        await toggle.press('Enter');
        const grip = id => row(id).locator('[data-menu-grip]');
        const edit = id => row(id).locator('[data-menu-edit]');
        const undo = panel.locator('[data-menu-undo]');
        const drag = async (source, target) => {
            const from = await grip(source).boundingBox();
            const to = await row(target).boundingBox();
            const x = from.x + 15;
            await page.mouse.move(x, from.y + 16);
            await page.mouse.down();
            await page.mouse.move(x, to.y + (from.y < to.y ? to.height - 4 : 4), {steps: 5});
        };
        return {...session, toggle, grip, edit, undo, drag};
    }

    test('Arrange menu inserts a whole branch or sublink in one move and publishes the reviewed order', async t => {
        const {panel, page, frame, order, grip, drag, undo, ready, save, call, before, row} = await arrange(t);
        const branch = ['3','4','5','1','2','6','7'];
        assert.ok(await grip(7).isHidden());
        await drag(3, 1);
        assert.equal(await row(1).getAttribute('data-boundary'), 'before');
        assert.deepEqual(await order(), ['1','2','3','4','5','6','7']);
        await page.mouse.up();
        await ready();
        assert.deepEqual(await order(), branch);
        await drag(5, 4);
        await page.mouse.up();
        await ready();
        assert.deepEqual(await order(), ['3','5','4','1','2','6','7']);
        await undo.press('Enter');
        await ready();
        assert.deepEqual(await order(), branch);
        await drag(3, 6);
        await page.mouse.up();
        await ready();
        assert.deepEqual(await order(), ['1','2','6','3','4','5','7']);
        await drag(1, 3);
        assert.equal(await row(5).getAttribute('data-boundary'), 'after', 'indicator follows the whole target group');
        await page.mouse.up();
        await ready();
        assert.deepEqual(await order(), ['2','6','3','4','5','1','7']);
        const links = ['Contact', 'Visit the studio', 'Gallery', 'Workshops', 'Private events', 'Home', 'Get in touch'];
        assert.deepEqual(await frame.locator('nav .links a').allTextContents(), links);
        await save();
        const result = await send(call);
        assert.deepEqual(result.pages, before.pages);
        assert.equal(result.audits, before.audits + 1);
        assert.equal(result.selectedId, null);
        const {design} = JSON.parse(result.body).snapshot;
        assert.equal(design.action, '7');
        assert.deepEqual(design.items.filter(item => item.parent).map(item => item.parent), ['3','3']);
        await panel.locator('[data-design-close]').press('Enter');
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        const {context, unexpected} = await mount(t, call, {width: 320, touch: true, js: false});
        const visitor = await context.newPage();
        await visitor.goto(publicOrigin + '/');
        assert.deepEqual(await visitor.locator('nav .links a').allTextContents(), links);
        assert.equal(await visitor.locator('[data-menu-grip],[data-menu-edit]').count(), 0);
        await visitor.locator('nav > details > summary').tap();
        await visitor.locator('nav .sc-parent summary').tap();
        assert.deepEqual(await visitor.locator('nav .sc-submenu a:visible').allTextContents(), links.slice(3,5));
        assert.deepEqual(unexpected, []);
    });

    test('Arrange menu preserves focus, text edits, button position and the original order on cancellation', async t => {
        const {page, panel, order, drag, toggle, edit, label, undo, ready, before, call} = await arrange(t);
        const initial = await order();
        await drag(3, 1);
        await page.keyboard.press('Escape');
        await page.mouse.up();
        assert.ok(await panel.isVisible());
        await drag(1, 6);
        await page.mouse.move(0, 0);
        await page.mouse.up();
        assert.equal(await panel.locator('[data-boundary], [data-moving]').count(), 0);
        assert.deepEqual(await order(), initial);
        await edit(7).press('Home');
        await edit(1).press('ArrowUp');
        assert.deepEqual(await order(), initial);
        await edit(3).press('Home');
        await ready();
        assert.ok(await edit(3).evaluate(el => el.matches(':focus')));
        assert.deepEqual(await order(), ['3','4','5','1','2','6','7']);
        await edit(4).press('End');
        await ready();
        assert.deepEqual(await order(), ['3','5','4','1','2','6','7']);
        await edit(4).press('Enter');
        assert.ok(await label(4).evaluate(el => el.matches(':focus')));
        const text = 'Hands on <example> & friends';
        await label(4).fill(text);
        await toggle.press('Space');
        await undo.press('Enter');
        await undo.press('Enter');
        await ready();
        assert.equal(await edit(4).locator('strong').textContent(), text);
        assert.equal(await edit(4).locator('example').count(), 0);
        assert.deepEqual(await order(), initial);
        const after = await call({path: base});
        for (const key of ['pages','audits','selectedId','releaseCount']) assert.deepEqual(after[key], before[key]);
    });

    test('Arrange menu edge scroll reaches a distant link and an interrupted move never writes an order', async t => {
        const titles = Array.from({length: 13}, (_, i) => 'Workshop ' + (i + 1));
        const {page, panel, order, row, ready, call, before} = await menu(t, 390, titles);
        await panel.locator('[data-menu-arrange]').press('Enter');
        const initial = await order();
        const list = panel.locator('[data-header-items]');
        const fieldset = panel.locator('fieldset');
        await row(1).evaluate(el => el.scrollIntoView({block: 'center'}));
        const box = await fieldset.boundingBox();
        const grip = await row(1).locator('[data-menu-grip]').boundingBox();
        await page.mouse.move(grip.x + 16, grip.y + 20);
        await page.mouse.down();
        await page.mouse.move(grip.x + 16, box.y + box.height - 12, {steps: 4});
        await list.locator('[data-menu-id="15"][data-boundary=after]').waitFor();
        assert.deepEqual(await order(), initial);
        await page.evaluate(() => window.dispatchEvent(new Event('blur')));
        await page.mouse.up();
        assert.equal(await list.locator('[data-boundary], [data-moving]').count(), 0);
        assert.deepEqual(await order(), initial);
        await row(1).locator('[data-menu-edit]').press('End');
        await ready();
        assert.deepEqual(await order(), [...initial.slice(1), '1']);
        await panel.locator('[data-menu-undo]').press('Enter');
        await ready();
        assert.deepEqual(await order(), initial);
        const after = await call({path: base});
        assert.equal(after.audits, before.audits);
        assert.deepEqual(after.pages, before.pages);
    });

    test('Arrange menu supports touch drag, arrow controls and larger text in a narrow panel', async t => {
        const {page, panel, order, grip, row, ready, edit} = await arrange(t, 390);
        const cdp = await page.context().newCDPSession(page);
        await cdp.send('Emulation.setTouchEmulationEnabled', {enabled: true});
        await row(1).evaluate(el => el.scrollIntoView({block:'center'}));
        const from = await grip(1).boundingBox();
        const to = await grip(2).boundingBox();
        const touch = (type,y) => cdp.send('Input.dispatchTouchEvent', {
            type, touchPoints: y ? [{x: from.x + 15, y}] : [],
        });
        await touch('touchStart', from.y + 15);
        await touch('touchMove', to.y + to.height - 4);
        await panel.locator('[data-menu-id="2"][data-boundary=after]').waitFor();
        await touch('touchEnd');
        await ready();
        assert.deepEqual(await order(), ['2','1','3','4','5','6','7']);
        await row(2).locator('[data-direction="1"]').click();
        await ready();
        assert.deepEqual(await order(), ['1','2','3','4','5','6','7']);
        for (const [width, height, scale] of [[320,568,1], [390,844,2], [768,940,1], [1200,860,1]]) {
            await page.setViewportSize({width,height});
            await page.emulateMedia({forcedColors: width === 1200 ? 'active' : 'none'});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale * 100 + '%', scale);
            await edit(4).focus();
            const overflow = await panel.locator('fieldset,.menu-tally,[data-menu-id],.menu-compact,[data-menu-edit]')
                .evaluateAll(nodes => nodes.filter(n => n.scrollWidth > n.clientWidth + 1).map(n => n.className));
            assert.deepEqual(overflow, [], width + ' at ' + scale);
            assert.ok(await grip(4).evaluate(el => el.clientWidth >= 44 && el.clientHeight >= 44));
        }
    });
}
