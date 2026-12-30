import assert from 'node:assert/strict';
import {registerProtectedSelectionCases} from './builder-canvas-protected-selection-cases.mjs';
import {registerEntryTextCases} from './builder-canvas-entry-text-cases.mjs';
import {registerItemOrderCases} from './builder-canvas-item-order-cases.mjs';

export function registerCanvasItemsCases({test, fixture, mount, origin, publicOrigin, base}) {
    const samples = [
        ['faq', 'entries', 'question', {question: 'When is check-in?', answer: 'From 3 pm.'}],
        ['facts', 'facts', 'fact', {value: '12', label: 'Guest rooms'}],
        ['cards', 'items', 'card', {
            heading: 'Studio', body: 'A terrace and a garden view.', image_url: '/uploads/service-10/sample.png',
            image_alt: 'A room with a balcony', button: {label: 'See the studio', url: 'https://inn.example/studio'},
        }],
        ['process', 'steps', 'step', {heading: 'Pick a room', body: 'Choose a view and bed size.'}],
        ['testimonials', 'quotes', 'quote', {quote: 'We loved the garden.', name: 'Sample guest', role: 'Visitor'}],
        ['pricing', 'plans', 'package', {
            heading: 'Weekday', price: '$80', unit: 'per night', body: 'A quiet escape.', features: ['Breakfast', 'Parking'],
            badge: 'Best value', featured: true, text_styles: {price: 'display'}, button: {label: 'Explore', url: 'https://inn.example/rates'},
        }],
    ];

    async function open(t, blocks, width = 1440, touch = false, restrictPreview = false) {
        const call = fixture(t);
        const path = base + '/pages/1';
        const before = await call({path});
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Garden inn', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width === 320, touch, restrictPreview});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + path + '#design');
        const editor = page.getByRole('dialog', {name: 'Visual editor'});
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        await ready();
        const button = name => editor.getByRole('button', {name, exact: true});
        const press = name => button(name).press('Enter');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const select = index => editor.locator('#visual-section').selectOption(String(index));
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        return {page, editor, ready, button, press, stack, select, writes, requests};
    }

    registerItemOrderCases({test, open, samples, origin, publicOrigin, base});
    registerEntryTextCases({test, open, samples, origin, publicOrigin, base});
    registerProtectedSelectionCases({test, open, samples, origin, publicOrigin, base});

    test('Repeated items can be copied independently and reordered from Content through checked release', async t => {
        const blocks = samples.map(([type, key, , item]) => ({type, [key]: [item]}));
        const {page, editor, ready, button, press, stack, select, writes} = await open(t, blocks);
        const original = await stack();
        const renamed = ['Is parking included?', '4', 'Garden suite', 'Choose a date', 'The lake is beautiful.', 'Weekend'];
        for (const [i, [, key, name]] of samples.entries()) {
            await select(i);
            const first = original[i][key][0];
            assert.ok(await button('Move ' + name + ' 1 up').isDisabled());
            assert.ok(await button('Move ' + name + ' 1 down').isDisabled());
            await press('Duplicate ' + name + ' 1');
            assert.deepEqual((await stack())[i][key], [first, first]);
            const second = editor.locator('[data-editor-entry="1"]');
            const field = second.locator('[data-entry-property]').first();
            assert.ok(await field.evaluate(el => el.matches(':focus')), name);
            await field.fill(renamed[i]);
            if (name === 'card') {
                await second.getByText('Optional card link').press('Enter');
                await second.getByLabel('Card 2 button link', {exact: true}).fill('https://inn.example/garden');
            }
            if (name === 'package') {
                await second.locator('[data-entry-property=features]').fill('Breakfast\nLake tour');
                await second.locator('.studio-plan-typography summary').press('Enter');
                await second.getByLabel('Package 2 price style', {exact: true}).selectOption('heading');
            }
            const copy = (await stack())[i][key][1];
            assert.notDeepEqual(copy, first);
            await press('Move ' + name + ' 2 up');
            assert.ok(await editor.locator('[data-editor-entry="0"] [data-entry-property]').first().evaluate(el => el.matches(':focus')));
            assert.deepEqual((await stack())[i][key], [copy, first]);
        }
        const expected = await stack();
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual((await stack()).at(-1).plans, [...expected.at(-1).plans].reverse());
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), expected);
        await ready();
        assert.deepEqual(writes(), []);
        await press('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.deepEqual(writes().map(r => r.result.status), [200]);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), expected);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await page.locator('.builder-faq summary').allTextContents(), [renamed[0], 'When is check-in?']);
        assert.deepEqual(await page.locator('.builder-cards .builder-entry-action').evaluateAll(links =>
            links.map(link => link.getAttribute('href'))), ['https://inn.example/garden', 'https://inn.example/studio']);
        assert.deepEqual(await page.locator('.builder-price-features li').allTextContents(), ['Breakfast', 'Lake tour', 'Breakfast', 'Parking']);
        assert.equal(await page.locator('[data-canvas-entry], [data-editor-entry], .studio-item-actions').count(), 0);
    });

    test('Repeated item navigation reveals one editor at a time without changing the draft', async t => {
        const blocks = samples.map(([type, key, , item]) => ({type, [key]: [item, item]}));
        const {editor, button, press, stack, select, writes} = await open(t, blocks);
        const original = await stack();
        for (const [i, [, , name]] of samples.entries()) {
            await select(i);
            const picker = editor.getByRole('combobox', {name: 'Edit ' + name, exact: true});
            const visible = editor.locator('[data-editor-entry]:visible');
            assert.equal(await visible.count(), 1, name);
            assert.ok(await button('Previous ' + name).isDisabled());
            await press('Next ' + name);
            assert.equal(await picker.inputValue(), '1');
            assert.equal(await visible.getAttribute('data-editor-entry'), '1');
            assert.ok(await button('Next ' + name).isDisabled());
            await picker.press('ArrowUp');
            assert.equal(await visible.getAttribute('data-editor-entry'), '0');
        }
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Repeated items respect per-block limits, keep touch controls reachable and recover focus on the last removal', async t => {
        const blocks = samples.map(([type, key, , item]) => ({type, [key]: Array(type === 'faq' ? 7 : 5).fill(item)}));
        const {page, editor, button, press, stack, select, writes} = await open(t, blocks, 320);
        await page.setViewportSize({width: 320, height: 568});
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        for (const [i, [type, key, name]] of samples.entries()) {
            const max = type === 'faq' ? 8 : 6;
            await select(i);
            await press('Duplicate ' + name + ' 1');
            assert.equal((await stack())[i][key].length, max);
            assert.ok(await editor.evaluate(dialog => dialog.scrollTop === 0 && dialog.scrollHeight <= dialog.clientHeight + 1),
                name + ' must scroll within the inspector and keep the Save toolbar in view');
            assert.ok(await button('Duplicate ' + name + ' 2').isDisabled());
            assert.ok(await button('Add ' + name).isDisabled());
            assert.ok(await editor.locator('.visual-fields').evaluate(panel => {
                const controls = panel.querySelectorAll('[data-editor-entry="1"] .studio-item-actions button');
                return panel.scrollWidth <= panel.clientWidth + 1 && controls.length === 4 &&
                    [...controls].every(b => b.offsetWidth >= 44 && b.offsetHeight >= 44);
            }), name);
            await press('Remove ' + name + ' 2');
            assert.ok(await button('Add ' + name).isEnabled());
            await press('Add ' + name);
            assert.equal((await stack())[i][key].length, max);
            assert.ok(await editor.locator('[data-entry-property]:focus').evaluate(el => el.value === ''));
        }
        await select(1);
        for (let n = 6; n > 0; n--) await press('Remove fact ' + n);
        assert.ok(await button('Add fact').evaluate(el => el.matches(':focus')));
        assert.deepEqual((await stack())[1].facts, []);
        assert.deepEqual(writes(), []);
    });

    test('Repeated item positions cannot target a different field while the canvas is refreshing', async t => {
        const {page, editor, press, ready, writes} = await open(t, [{
            type: 'faq', entries: [samples[0][3], {question: 'When is check-out?', answer: 'By noon.'}],
        }]);
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const first = frame.locator('.builder-faq summary').first();
        let resume;
        const pause = new Promise(resolve => { resume = resolve; });
        await page.route('**/builder/canvas', async route => { await pause; await route.fallback(); });
        try {
            const request = page.waitForRequest('**/builder/canvas');
            await press('Move question 1 down');
            await request;
            await first.dispatchEvent('click');
            assert.equal(await editor.locator('[data-entry-property]:focus').inputValue(), 'When is check-in?');
        } finally {
            resume();
        }
        await ready();
        await first.click();
        assert.equal(await editor.locator('[data-entry-property]:focus').inputValue(), 'When is check-out?');
        assert.deepEqual(writes(), []);
    });
}
