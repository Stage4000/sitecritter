import assert from 'node:assert/strict';

export function registerCanvasDockCases({test, fixture, mount, origin, base}) {
    async function open(t, dark = false) {
        const {context, requests, unexpected} = await mount(t, fixture(t), {width: 390, js: true, dark});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.setViewportSize({width: 390, height: 844});
        await page.goto(origin + base + '/pages/create?design=studio#design');
        const editor = page.locator('dialog.visual-editor');
        const frame = await editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').elementHandle();
        const grip = editor.getByRole('separator', {name: 'Settings height'});
        const panel = editor.locator('#visual-inspector');
        const height = async () => (await panel.boundingBox()).height;
        const stack = page.locator('[data-stack-input]');
        const initial = await stack.inputValue();
        async function unchanged() {
            assert.ok(await frame.evaluate(node => node.isConnected));
            assert.equal(await stack.inputValue(), initial);
            assert.ok(await editor.locator('[data-canvas-undo]').isDisabled());
            assert.deepEqual(requests.filter(r => r.method === 'POST').map(r => r.path), [base + '/canvas']);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
        }
        return {page, editor, grip, height, unchanged};
    }

    test('Mobile dock supports single taps and keyboard resizing independently of desktop width', async t => {
        const {page, editor, grip, height, unchanged} = await open(t);
        const initial = await height();
        assert.equal(await grip.getAttribute('aria-orientation'), 'horizontal');
        assert.equal(await grip.getAttribute('aria-controls'), 'visual-inspector');
        await grip.press('ArrowUp');
        assert.ok(Math.abs(await height() - initial - 32) < 1);
        await grip.press('ArrowDown');
        assert.equal(await height(), initial);
        const expand = editor.getByRole('button', {name: 'More space for settings'});
        const shrink = editor.getByRole('button', {name: 'More space for the page'});
        await expand.click();
        assert.ok(await height() > initial);
        await shrink.click();
        assert.equal(await height(), initial);
        await grip.press('Home');
        assert.ok(await height() < initial);
        assert.ok(await shrink.isDisabled());
        await grip.press('End');
        const large = await height();
        assert.ok(large > initial + 100);
        assert.ok(await expand.isDisabled());
        assert.equal(await grip.getAttribute('aria-valuenow'), '70');
        const desktop = editor.getByRole('separator', {name: 'Block settings width'});
        await page.setViewportSize({width: 1280, height: 800});
        assert.ok(await grip.isHidden());
        await desktop.press('End');
        assert.equal((await editor.locator('#visual-inspector').boundingBox()).width, 560);
        await page.setViewportSize({width: 390, height: 844});
        assert.ok(await desktop.isHidden());
        assert.equal(await height(), large);
        await grip.press('Enter');
        assert.equal(await height(), initial);
        await unchanged();
    });

    test('Mobile dock keeps the active field and scroll position, and Escape cancels only the drag', async t => {
        const {page, editor, grip, height, unchanged} = await open(t);
        const initial = await height();
        const input = editor.locator('.visual-fields textarea:visible').first();
        await input.focus();
        await input.press('Home');
        const caret = await input.evaluate(node => node.selectionStart);
        const bar = await grip.boundingBox();
        const x = bar.x + bar.width / 2;
        const y = bar.y + bar.height / 2;
        await page.mouse.move(x, y);
        await page.mouse.down();
        await page.mouse.move(x, y + 180, {steps: 5});
        await editor.locator('[data-short-dock]').waitFor();
        assert.ok(await input.evaluate((node, start) => {
            const box = node.getBoundingClientRect();
            const panel = node.closest('#visual-inspector').getBoundingClientRect();
            return document.activeElement === node && node.selectionStart === start
                && box.top >= panel.top - 1 && box.bottom <= panel.bottom + 1;
        }, caret));
        await page.keyboard.press('Escape');
        await page.mouse.up();
        await editor.locator('[data-short-dock]').waitFor({state: 'detached'});
        assert.ok(await editor.isVisible());
        assert.equal(await height(), initial);

        await grip.focus();
        const fields = editor.locator('.visual-fields');
        await fields.evaluate(el => el.scrollTop = 300);
        await grip.press('Home');
        await editor.locator('[data-short-dock]').waitFor();
        assert.equal(await editor.locator('#visual-inspector').evaluate(el => el.scrollTop), 300);
        await grip.press('End');
        await editor.locator('[data-short-dock]').waitFor({state: 'detached'});
        assert.equal(await fields.evaluate(el => el.scrollTop), 300);
        await unchanged();
    });

    test('Mobile dock cancellation preserves uncommitted typing inside the page frame', async t => {
        const {page, editor, grip, height, unchanged} = await open(t);
        const preview = editor.frameLocator('[data-canvas-preview] iframe:visible');
        await preview.locator('h1').click();
        const input = preview.locator('[data-canvas-text]');
        await input.fill('A room of your own');
        const initial = await height();
        const bar = await grip.boundingBox();
        await page.mouse.move(bar.x + bar.width / 2, bar.y + bar.height / 2);
        await page.mouse.down();
        await page.mouse.move(bar.x, bar.y - 110, {steps: 4});
        assert.ok(await height() > initial);
        await page.keyboard.press('Escape');
        await page.mouse.up();
        assert.equal(await height(), initial);
        assert.equal(await input.inputValue(), 'A room of your own');
        await input.press('Escape');
        await unchanged();
    });

    test('Mobile dock stays open when Escape repeatedly dismisses drawers and page settings', async t => {
        const {page, editor, unchanged} = await open(t);
        // After several quick dismissals a native dialog cancel can become
        // non-cancelable. Each Escape should close just the open tool.
        for (const name of ['pages', 'layers', 'add', 'pages', 'setup', 'layers']) {
            const button = editor.locator('[data-canvas-' + name + ']');
            const state = name === 'setup' ? 'aria-pressed' : 'aria-expanded';
            await button.press('Enter');
            assert.equal(await button.getAttribute(state), 'true');
            await page.keyboard.press('Escape');
            assert.ok(await editor.isVisible(), name);
            assert.equal(await button.getAttribute(state), 'false');
            assert.ok(await button.evaluate(node => node === document.activeElement), name);
        }
        await unchanged();

        // An uncancelable native dismissal must still return the edited
        // controls and the shared picker to the page form.
        const title = 'Designing for a small space';
        await editor.locator('.studio-heading-field input').fill(title);
        await editor.locator('[data-canvas-add]').press('Enter');
        await editor.evaluate(node => node.dispatchEvent(new Event('cancel', {cancelable: false})));
        assert.equal(await editor.count(), 0);
        assert.equal(await page.locator('.studio-card .studio-heading-field input').first().inputValue(), title);
        assert.equal(await page.locator('form [data-palette-search]').count(), 1);
        assert.equal(JSON.parse(await page.locator('[data-stack-input]').inputValue())[0].heading, title);
    });

    test('Mobile dock leaves search visible in all three drawers on a short screen with enlarged text', async t => {
        const {page, editor, grip, unchanged} = await open(t);
        await page.setViewportSize({width: 568, height: 320});
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await grip.press('End');
        for (const name of ['pages', 'layers', 'add']) {
            const button = editor.locator('[data-canvas-' + name + ']');
            await button.press('Enter');
            assert.ok(await editor.locator('.visual-stage input[type=search]:focus').evaluate(field => {
                const box = field.getBoundingClientRect();
                const stage = field.closest('.visual-stage').getBoundingClientRect();
                return box.top >= stage.top && box.bottom <= stage.bottom
                    && document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) === field;
            }), name);
            await button.press('Enter');
        }
        await unchanged();
    });

    test('Mobile dock follows a captured touch, respects cancellation and keeps both panes on screen', async t => {
        const {page, editor, grip, height, unchanged} = await open(t, true);
        const session = await page.context().newCDPSession(page);
        const touch = (type, ...touchPoints) => session.send('Input.dispatchTouchEvent', {type, touchPoints});
        const initial = await height();
        const start = async () => {
            const {x, y, width, height} = await grip.boundingBox();
            assert.ok(width >= 44 && height >= 24);
            await touch('touchStart', {x: x + width / 2, y: y + height / 2});
        };
        await start();
        await touch('touchMove', {x: 115, y: 120});
        await editor.locator('[data-canvas-dock][aria-valuenow="70"]').waitFor();
        await touch('touchCancel');
        await editor.locator('[data-canvas-dock][aria-valuenow="50"]').waitFor();
        assert.equal(await height(), initial);
        await start();
        await touch('touchMove', {x: 90, y: 800});
        await touch('touchEnd');
        assert.ok(await height() < initial);
        await start();
        await touch('touchEnd');
        assert.equal(await height(), initial);

        for (const [width, screenHeight, font] of [[320, 568, 200], [568, 320, 100], [640, 480, 100]]) {
            await page.setViewportSize({width, height: screenHeight});
            await page.evaluate(size => document.documentElement.style.fontSize = size + '%', font);
            for (const key of ['End', 'Home']) {
                await grip.press(key);
                assert.ok(await editor.evaluate(dialog => {
                    const bounds = selector => dialog.querySelector(selector).getBoundingClientRect();
                    const canvas = bounds('[data-canvas-preview]');
                    const bar = bounds('[data-canvas-dock]');
                    const settings = bounds('#visual-inspector');
                    return dialog.scrollWidth <= dialog.clientWidth + 1 && canvas.height >= 56 && settings.height >= 66
                        && canvas.top >= 0 && canvas.bottom <= bar.top && bar.bottom <= settings.top
                        && settings.bottom <= innerHeight + 1;
                }), width + 'px ' + key);
            }
            const field = editor.locator('.studio-heading-field input');
            await field.focus();
            await page.waitForFunction(() => {
                const box = document.activeElement.getBoundingClientRect();
                const panel = document.querySelector('#visual-inspector').getBoundingClientRect();
                return box.top >= panel.top - 1 && box.bottom <= panel.bottom + 1;
            });
        }
        await unchanged();
    });
}
