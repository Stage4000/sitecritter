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

    test('Button destinations keep a visitor email editable through Undo, save and checked publication', async t => {
        const {page, editor, panel, open, press, stack, writes, ready} = await setup(t);
        const address = panel.getByLabel('Email address');
        const subject = panel.getByLabel('Subject', {exact: false}).filter({visible: true});
        const body = panel.getByLabel('Starter message', {exact: false});
        const preview = panel.getByRole('region', {name: 'Visitor email preview'});
        const apply = panel.locator('[data-link-apply]');
        const recipient = 'stay+weekends@example.org';
        const title = 'Rates for 2 + 1 & a dog?';
        const message = 'Hello, how much for 3 nights?\n\nI’d like a room near the café. <b>Thanks!</b>';
        const expected = 'mailto:' + recipient + '?subject=Rates%20for%202%20%2B%201%20%26%20a%20dog%3F'
            + '&body=' + encodeURIComponent(message.replaceAll('\n', '\r\n'));
        const original = await stack();
        await open();
        await press('Email');
        assert.ok(await address.evaluate(node => node === document.activeElement));
        await address.fill(recipient);
        await subject.fill(title);
        await body.fill('Hello, how much for 3 nights?');
        await body.press('End');
        await body.press('Enter');
        await body.press('Enter');
        await body.pressSequentially(message.split('\n').at(-1));
        assert.equal(await preview.locator('b,a,button').count(), 0);
        assert.equal(await preview.locator('[data-email-message]').textContent(), message);
        assert.equal(await preview.locator('[data-email-to]').textContent(), recipient);
        assert.equal(await preview.locator('[data-email-title]').textContent(), title);
        await press('Phone');
        await press('Email');
        assert.equal(await body.inputValue(), message);
        await page.keyboard.press('Control+s');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
        await apply.press('Enter');
        assert.equal((await stack())[0].button.url, expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await open();
        assert.equal(await subject.inputValue(), title);
        assert.equal(await body.inputValue(), message);
        assert.ok(await apply.isDisabled());
        await subject.fill('Discard me');
        await page.keyboard.press('Escape');
        assert.ok(await editor.locator('[data-edit-link]').evaluate(el => el === document.activeElement));
        assert.equal((await stack())[0].button.url, expected);
        await editor.locator('[data-canvas-save]').click();
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(writes().length, 1);
        await page.reload();
        await ready();
        assert.equal((await stack())[0].button.url, expected);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await page.getByRole('link', {name: 'Plan a stay'}).getAttribute('href'), expected);
        assert.equal(await page.locator('[data-link-email]').count(), 0);
    });

    test('Button destinations preserve unsupported email options and require a deliberate replacement', async t => {
        const {editor, panel, open, press, stack, writes} = await setup(t, 390);
        const field = editor.getByLabel('Button link', {exact: true});
        const replace = panel.locator('[data-email-replace]');
        const apply = panel.locator('[data-link-apply]');
        for (const suffix of ['?cc=other@example.org', '?body=one&Body=two', '?subject=Hello%0d%0aBcc%3Aother',
            '?subject=%E0%A4', '?subject=Visit#old', ',another@example.org', '?body=ok&x=unknown']) {
            const url = 'mailto:guest@example.org' + suffix;
            await field.fill(url);
            await open();
            assert.ok(await replace.isVisible());
            assert.ok(await apply.isDisabled());
            assert.ok(await panel.getByLabel('Email address').isHidden());
            await press('Cancel');
            assert.equal((await stack())[0].button.url, url);
        }
        const original = await stack();
        await open();
        await replace.press('Enter');
        const address = panel.getByLabel('Email address');
        assert.equal(await address.inputValue(), '');
        assert.ok(await apply.isDisabled());
        for (const value of ['abc', 'hello?topic@example.org', 'one@example.org?bcc=two@example.org', 'a%0Ab@example.org', 'two@example.org,one@example.org']) {
            await address.fill(value);
            assert.ok(await apply.isDisabled());
        }
        await address.fill('accounts@example.org');
        const subject = panel.locator('[data-email-subject]');
        const body = panel.locator('[data-email-body]');
        for (const input of [subject, body]) {
            // Firefox strips the bell during fill. Exercise validation with
            // exactly the same control character in each engine.
            const invalid = 'Hello\u0007there';
            await input.evaluate((field, value) => {
                field.value = value;
                field.dispatchEvent(new Event('input', {bubbles: true}));
            }, invalid);
            assert.equal(await input.inputValue(), invalid);
            assert.ok(await apply.isDisabled());
            assert.equal(await input.getAttribute('aria-invalid'), 'true');
            await input.clear();
            assert.equal(await input.getAttribute('aria-invalid'), 'false');
        }
        await subject.fill('Time &bcc=other@example.org');
        await press('Apply link');
        assert.equal((await stack())[0].button.url, 'mailto:accounts@example.org?subject=Time%20%26bcc%3Dother%40example.org');
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Button destinations preserve literal plus signs and protect the original against stale or oversized email edits', async t => {
        const {editor, panel, open, press, stack, writes} = await setup(t, 320);
        const url = 'mailto:info@example.org?body=Pick+up%20time&Subject=Suite%20%231';
        const input = editor.getByLabel('Button link', {exact: true});
        await input.fill(url);
        await open();
        const body = panel.locator('[data-email-body]');
        const subject = panel.locator('[data-email-subject]');
        const apply = panel.locator('[data-link-apply]');
        assert.equal(await subject.inputValue(), 'Suite #1');
        assert.equal(await body.inputValue(), 'Pick+up time');
        assert.ok(await apply.isDisabled());
        await body.fill('🍒'.repeat(175));
        assert.ok(await apply.isDisabled());
        assert.match(await panel.getByRole('status').innerText(), /too long/);
        assert.ok(await panel.evaluate(box => [box, box.querySelector('.visual-link-body'), box.querySelector('.link-envelope')]
            .every(element => element.scrollWidth <= element.clientWidth)));
        await body.fill('Pick+up time');
        assert.ok(await apply.isDisabled());
        await subject.clear();
        assert.ok(await apply.isEnabled());
        await input.evaluate(node => {
            node.value = '/contact';
            node.dispatchEvent(new Event('input', {bubbles: true}));
        });
        await apply.press('Enter');
        assert.match(await panel.getByRole('status').innerText(), /link changed/);
        await press('Cancel');
        assert.equal((await stack())[0].button.url, '/contact');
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
