import assert from 'node:assert/strict';
import {registerStoreDestinationCases} from './builder-canvas-store-cases.mjs';

export function registerCanvasLinksCases({test, fixture, mount, origin, publicOrigin, base}) {
    registerStoreDestinationCases({test, setup, origin, publicOrigin, base});

    async function setup(t, width = 1440) {
        const call = fixture(t);
        const path = base + '/pages/1';
        const before = await call({path});
        const blocks = [
            {type: 'hero', heading: 'A weekend on the bay', button: {label: 'Plan a stay', url: '#contact'}},
            {type: 'cards', items: [{heading: 'Garden suite', body: 'Wake up by the bay.',
                button: {label: 'Visit', url: '/contact'}}]},
            {type: 'pricing', plans: [{heading: 'Weekend', price: '$160',
                button: {label: 'Book by phone', url: '/contact'}}]},
            {type: 'cta', heading: 'Walk the coastal path', button: {label: 'Trail map', url: '/contact'}},
            {type: 'form', heading: 'Ask a question', enabled: true, submit_label: 'Send',
                success_message: 'We received your inquiry.'},
        ];
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Bay House', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500, touch: width < 500});
        const page = await context.newPage();
        const errors = [];
        page.setDefaultTimeout(8000);
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + path + '#design');
        const editor = page.locator('dialog.visual-editor');
        const panel = page.getByRole('dialog', {name: 'Button destination'});
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const open = () => editor.getByRole('button', {name: 'Edit link'}).press('Enter');
        const press = name => panel.getByRole('button', {name, exact: true}).press('Enter');
        const select = index => editor.locator('#visual-section').selectOption(String(index));
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        await ready();
        return {page, editor, panel, ready, open, press, select, stack, writes};
    }

    test('Button destinations search saved pages and contact forms without writing until Apply', async t => {
        const {page, editor, panel, open, select, stack, writes} = await setup(t);
        const original = await stack();
        const undo = editor.locator('[data-canvas-undo]');
        const search = panel.getByRole('searchbox');
        const note = editor.locator('[data-link-summary]');
        await open();
        assert.equal(await panel.locator('input:checked').inputValue(), '#contact');
        assert.ok(await search.evaluate(el => el.matches(':focus')));
        await search.fill('not a page');
        assert.match(await panel.getByRole('status').innerText(), /No matches/);
        await search.fill('/contact');
        await search.press('ArrowDown');
        assert.ok(await panel.getByRole('radio').evaluate(el => el.matches(':focus')));
        await page.keyboard.press('Space');
        await page.keyboard.press('Control+s');
        assert.deepEqual(await stack(), original);
        await page.keyboard.press('Escape');
        assert.ok(await editor.locator('[data-edit-link]').evaluate(el => el.matches(':focus')));
        assert.ok(await undo.isDisabled());
        await open();
        await search.fill('/contact');
        await panel.getByRole('radio').check();
        await panel.getByRole('button', {name: 'Apply link'}).click();
        assert.deepEqual((await stack())[0].button, {label: 'Plan a stay', url: '/contact'});
        await undo.press('Enter');
        assert.deepEqual(await stack(), original);
        await select(4);
        await editor.getByLabel('Show this contact form').uncheck();
        await select(0);
        assert.match(await note.innerText(), /enable a contact form/);
        await open();
        assert.equal(await panel.locator('[value="#contact"]').count(), 0);
        await panel.getByRole('button', {name: 'Cancel'}).click();
        const quick = editor.getByLabel('Choose a destination for button link');
        await quick.focus();
        await quick.selectOption('/contact');
        assert.equal((await stack())[0].button.url, '/contact');
        await editor.locator('[data-canvas-done]').click();
        assert.equal(await page.locator('[data-edit-link]').count(), 0);
        assert.equal(await page.locator('.studio-destination input').first().inputValue(), '/contact');
        assert.deepEqual(writes(), []);
    });

    test('Button destinations preserve existing links while invalid or cancelled and never navigate', async t => {
        const {editor, panel, open, press, stack, writes} = await setup(t, 390);
        const input = editor.getByLabel('Button link', {exact: true});
        const original = 'mailto:hello@example.org?subject=Room%20tour';
        await input.fill(original);
        await open();
        await press('Web');
        const address = panel.getByLabel('Web address or site path');
        const apply = panel.getByRole('button', {name: 'Apply link'});
        for (const value of ['javascript:alert(1)', '//example.org', 'https://', 'https://example.org/a b',
            'https://user:pass@example.org', 'https://bad_host.example.org', '/\\example.org', '/' + 'x'.repeat(1001)]) {
            await address.fill(value);
            assert.ok(await apply.isDisabled(), value);
        }
        await address.fill('https://example.org/café');
        assert.match(await panel.getByRole('status').innerText(), /caf%C3%A9/);
        await address.fill('https://example.org/rooms');
        await press('Email');
        await panel.getByLabel('Email address').fill('hello@example.org?bcc=other@example.org');
        assert.ok(await apply.isDisabled());
        await press('Phone');
        await panel.getByLabel('Phone number').fill('555abc');
        assert.ok(await apply.isDisabled());
        await press('Web');
        assert.equal(await address.inputValue(), 'https://example.org/rooms');
        await press('Cancel');
        assert.equal((await stack())[0].button.url, original);
        assert.equal(await input.inputValue(), original);
        assert.deepEqual(writes(), []);
    });

    test('Button destinations keep each Apply undoable and the controls usable at enlarged text sizes', async t => {
        const {page, editor, panel, open, press, stack, writes} = await setup(t, 320);
        const input = panel.getByLabel('Email address');
        for (const address of ['one@example.org', 'two@example.org']) {
            await open();
            await press('Email');
            await input.fill(address);
            await input.press('Enter');
        }
        assert.equal((await stack())[0].button.url, 'mailto:two@example.org');
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.equal((await stack())[0].button.url, 'mailto:one@example.org');
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.equal((await stack())[0].button.url, '#contact');
        await open();
        for (const [width, height, size] of [[320, 568, 200], [700, 320, 100], [768, 960, 200], [1200, 820, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', size);
            for (const kind of ['Page', 'Web', 'Email', 'Phone']) {
                await press(kind);
                assert.ok(await panel.evaluate(el => {
                    const body = el.querySelector('.visual-link-body');
                    const footer = el.querySelector('footer').getBoundingClientRect();
                    return body.scrollWidth <= body.clientWidth + 1 && el.scrollWidth <= el.clientWidth + 1
                        && footer.bottom <= innerHeight && footer.top >= 0;
                }), width + ' ' + kind);
            }
        }
        await press('Cancel');
        assert.deepEqual(writes(), []);
    });

    test('Button destinations stay unavailable in the members-only editor', async t => {
        const {page, editor, ready, stack, writes} = await setup(t);
        const original = await stack();
        await editor.locator('[data-canvas-done]').click();
        await page.locator('[name=access_visibility]').selectOption('members');
        await page.locator('[data-builder-content-link]').click();
        await ready();
        assert.equal(await editor.locator('[data-edit-link]').count(), 0);
        assert.ok(await editor.locator('.studio-choose-link').isHidden());
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Button destinations follow the selected item through duplication, save and checked release', async t => {
        const {page, editor, panel, ready, open, press, select, stack, writes} = await setup(t);
        const expected = ['mailto:rooms+bay@example.org', 'tel:+12025550153', 'https://trails.example.org/map?route=bay&km=2'];
        await select(1);
        await editor.getByRole('button', {name: 'Duplicate card 1'}).click();
        await editor.getByText('Optional card link').filter({visible: true}).click();
        await open();
        await press('Email');
        await panel.getByLabel('Email address').fill('rooms+bay@example.org');
        await press('Apply link');
        assert.deepEqual((await stack())[1].items.map(item => item.button.url), ['/contact', expected[0]]);
        await select(2);
        await editor.getByText('Optional package link').click();
        await open();
        await press('Phone');
        await panel.getByLabel('Phone number').fill('+1 (202) 555-0153');
        await press('Apply link');
        assert.equal((await stack())[2].plans[0].button.url, expected[1]);
        await select(3);
        await open();
        await press('Web');
        const address = panel.getByLabel('Web address or site path');
        await address.fill(expected[2]);
        await address.press('Enter');
        assert.equal((await stack())[3].button.url, expected[2]);
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').click();
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(writes().length, 1);
        await page.reload();
        await ready();
        const saved = await stack();
        assert.deepEqual([saved[1].items[1].button.url, saved[2].plans[0].button.url, saved[3].button.url], expected);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        for (const url of expected) assert.equal(await page.locator('a[href="' + url + '"]').count(), 1, url);
        assert.equal(await page.locator('[data-edit-link], .visual-link-dialog').count(), 0);
    });
}
