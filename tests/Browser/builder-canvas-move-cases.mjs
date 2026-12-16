import assert from 'node:assert/strict';

export function registerCanvasMoveCases({test, fixture, mount, origin, base}) {
    async function setup(t, width = 1440, extra = 0) {
        const call = fixture(t);
        const before = await call({path: base + '/pages/1'});
        const text = heading => ({type: 'content', heading, style: {spacing: 'compact'}});
        const blocks = [
            text('The art of making books'),
            {...text('Private notes'), draft_only: true},
            {type: 'form', enabled: false},
            text('Choose the paper'), text('Print the pages'), text('Bind the book'),
            ...Array.from({length: extra}, (_, index) => text('Edition ' + (index + 1))),
        ];
        const saved = await call({method: 'POST', path: base + '/pages/1', form: {
            _csrf: 'authoring-release-token', title: 'Bookmaking', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(page => Number(page.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas'), []);
        });
        await page.goto(origin + base + '/pages/1#design');
        const dialog = page.getByRole('dialog', {name: 'Visual editor'});
        const iframe = dialog.locator('[data-canvas-preview] iframe:visible');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await ready();
        const frame = iframe.contentFrame();
        const grip = frame.locator('[data-canvas-move]');
        const line = frame.locator('[data-canvas-drop]');
        const block = index => frame.locator('[data-canvas-block="' + index + '"]');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const selector = dialog.locator('#visual-section');
        async function drag(index, fraction) {
            const from = await grip.boundingBox();
            const to = await block(index).boundingBox();
            await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
            await page.mouse.down();
            await page.mouse.move(to.x + to.width / 2, to.y + to.height * fraction, {steps: 4});
        }
        return {page, dialog, iframe, frame, ready, grip, line, block, stack, selector, drag};
    }

    test('Canvas moves before and after visible blocks in source order with one undo per drop', async t => {
        const {page, dialog, frame, ready, grip, line, stack, selector, drag} = await setup(t);
        const original = await stack();
        assert.deepEqual(await frame.locator('[data-canvas-block]').evaluateAll(
            sections => sections.map(section => section.dataset.canvasBlock)), ['0', '3', '4', '5']);
        await selector.selectOption('1');
        assert.ok(await grip.isHidden());
        await selector.selectOption('0');
        assert.equal(await grip.innerText(), '1. Text');
        await drag(3, .75);
        assert.equal(await line.innerText(), 'After 4. Text');
        assert.deepEqual(await stack(), original);
        await page.mouse.up();
        await ready();
        const moved = [...original.slice(1, 4), original[0], ...original.slice(4)];
        assert.deepEqual(await stack(), moved);
        assert.equal(await selector.inputValue(), '3');
        assert.equal(await frame.locator('[data-selected] h2').innerText(), original[0].heading);
        assert.equal(await grip.innerText(), '4. Text');
        await drag(2, .25);
        assert.equal(await line.innerText(), 'Before 3. Text');
        await page.mouse.up();
        await ready();
        assert.deepEqual(await stack(), [original[1], original[2], original[0], ...original.slice(3)]);
        assert.equal(await selector.inputValue(), '2');
        for (const expected of [moved, original]) {
            await dialog.locator('[data-canvas-undo]').press('Enter');
            await ready();
            assert.deepEqual(await stack(), expected);
        }
        await dialog.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), moved);
    });

    test('Canvas moves defer a pending inspector refresh through cancellation or drop', async t => {
        const {page, dialog, iframe, frame, ready, line, stack, selector, drag} = await setup(t);
        const heading = dialog.locator('.studio-heading-field input');
        const preview = dialog.locator('[data-canvas-preview]');
        const original = await stack();
        await page.clock.install();
        await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1000));
        for (const [title, cancel] of [['First edition', true], ['Revised edition', false]]) {
            const active = await iframe.elementHandle();
            await heading.fill(title);
            assert.equal(await preview.getAttribute('aria-busy'), 'true');
            await drag(4, .75);
            // Cross the inspector's debounce while the pointer is still down.
            await page.clock.fastForward(800);
            assert.ok(await active.evaluate(el => el.isConnected));
            assert.ok(await line.isVisible());
            assert.equal(await preview.getAttribute('aria-busy'), 'false');
            if (cancel) await page.keyboard.press('Escape');
            await page.mouse.up();
            await page.clock.fastForward(800);
            await ready();
            const updated = {...original[0], heading: title};
            const expected = cancel ? [updated, ...original.slice(1)]
                : [...original.slice(1, 5), updated, ...original.slice(5)];
            assert.deepEqual(await stack(), expected);
            assert.equal(await selector.inputValue(), cancel ? '0' : '4');
            assert.equal(await frame.locator('[data-selected] h2').innerText(), title);
        }
        await page.clock.resume();
    });

    test('Canvas ignores outside drops and external drags, and Escape preserves the current edit', async t => {
        const {page, dialog, iframe, frame, ready, grip, line, block, stack, drag} = await setup(t);
        const original = await stack();
        await grip.click();
        await drag(0, .75);
        assert.ok(await line.isHidden());
        await page.mouse.up();
        await drag(4, .75);
        assert.ok(await line.isVisible());
        const box = await iframe.boundingBox();
        await page.mouse.move(box.x + box.width + 12, box.y + box.height / 2);
        assert.ok(await line.isHidden());
        await page.mouse.up();
        await dialog.locator('[data-canvas-pages]').press('Enter');
        const pages = dialog.locator('#visual-pages');
        const drawer = await pages.boundingBox();
        const covered = await block(4).boundingBox();
        await drag(4, .75);
        assert.ok(await line.isVisible());
        await page.mouse.move(drawer.x + drawer.width / 2, covered.y + covered.height * .75);
        assert.ok(await line.isHidden());
        await page.mouse.up();
        assert.ok(await pages.isVisible());
        assert.deepEqual(await stack(), original);
        await pages.locator('[data-close-pages]').press('Enter');
        await block(4).evaluate(section => {
            const dataTransfer = new DataTransfer();
            dataTransfer.setData('text/plain', 'SiteCritter block');
            for (const name of ['dragover', 'drop']) {
                section.dispatchEvent(new DragEvent(name, {dataTransfer, bubbles: true, cancelable: true}));
            }
        });
        await drag(4, .75);
        await page.keyboard.press('Escape');
        await page.mouse.up();
        assert.ok(await dialog.isVisible());
        assert.ok(await line.isHidden());
        await block(0).locator('h2').click();
        const editor = frame.locator('[data-canvas-text]');
        await editor.fill('Handmade books');
        await drag(4, .75);
        assert.ok(await line.isVisible());
        await page.keyboard.press('Escape');
        await page.mouse.up();
        assert.equal(await editor.inputValue(), 'Handmade books');
        assert.ok(await line.isHidden());
        await editor.press('Escape');
        assert.deepEqual(await stack(), original);
        assert.ok(await dialog.locator('[data-canvas-undo]').isDisabled());
        await block(0).locator('h2').click();
        await editor.fill('Handmade books');
        await drag(4, .75);
        await page.mouse.up();
        await ready();
        assert.equal((await stack())[4].heading, 'Handmade books');
        assert.equal(await frame.locator('[data-selected] h2').innerText(), 'Handmade books');
        await frame.locator('[data-visual-add]').click();
        await dialog.locator('[data-palette-search]').waitFor();
    });

    test('Canvas touch drag scrolls to a distant block at phone width and respects touch cancellation', async t => {
        const {page, iframe, frame, ready, grip, line, stack, selector} = await setup(t, 320, 8);
        const original = await stack();
        const session = await page.context().newCDPSession(page);
        const touch = (type, ...touchPoints) => session.send('Input.dispatchTouchEvent', {type, touchPoints});
        // A completed drop replaces the preview. Wait for the new grip to be
        // stable and hit-testable before sampling this gesture's coordinates.
        async function dragToEdge(direction) {
            await grip.click({trial: true});
            const [from, box] = await Promise.all([grip.boundingBox(), iframe.boundingBox()]);
            assert.ok(from && box);
            const heading = await frame.locator('[data-selected] h2').boundingBox();
            assert.ok(from.height >= 24 && from.y + from.height <= heading.y);
            const x = from.x + from.width / 2;
            const y = from.y + from.height / 2;
            await touch('touchStart', {x, y});
            await touch('touchMove', {x, y: y + direction * 24});
            await frame.locator('body[data-canvas-moving]').waitFor();
            await touch('touchMove', {x: box.x + box.width / 2, y: box.y + (direction > 0 ? box.height - 6 : 6)});
        }
        await dragToEdge(1);
        await line.filter({hasText: 'After ' + original.length + '. Text'}).waitFor();
        assert.ok(await frame.locator('html').evaluate(root => root.scrollTop > root.clientHeight));
        await touch('touchEnd');
        await ready();
        const moved = [...original.slice(1), original[0]];
        assert.deepEqual(await stack(), moved);
        assert.equal(await selector.inputValue(), String(original.length - 1));
        const scroll = () => frame.locator('html').evaluate(root => root.scrollTop);
        const position = await scroll();
        await dragToEdge(-1);
        await line.filter({hasText: 'Before 3. Text'}).waitFor();
        assert.ok(await scroll() < position);
        await touch('touchCancel');
        await line.waitFor({state: 'hidden'});
        assert.equal(await scroll(), position);
        assert.deepEqual(await stack(), moved);
    });
}
