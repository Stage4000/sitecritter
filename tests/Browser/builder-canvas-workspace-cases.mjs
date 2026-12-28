import assert from 'node:assert/strict';
import {registerSettingIndexCases} from './builder-canvas-setting-index-cases.mjs';

export function registerCanvasWorkspaceCases({test, fixture, mount, origin, base, publicOrigin}) {
    async function setup(t, width = 1440) {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width <= 390});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const dialog = page.getByRole('dialog', {name: 'Visual editor'});
        const frame = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const command = name => dialog.locator('[data-canvas-' + name + ']').press('Enter');
        const search = dialog.locator('[data-palette-search]');
        const selector = dialog.locator('#visual-section');
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        return {page, dialog, call, frame, ready, stack, command, search, selector, writes};
    }

    registerSettingIndexCases({test, setup, origin, base, publicOrigin});

    test('Workspace starts empty, inserts by keyboard and guides an incomplete section without saving hints', async t => {
        const {page, dialog, call, frame, ready, stack, command, search, selector, writes} = await setup(t, 390);
        await call({path: base, control: 'empty_pages'});
        await page.goto(origin + base + '/pages/create');
        await page.locator('[name=title]').fill('Visits');
        await page.locator('[data-builder-content-link]').press('Enter');
        await dialog.locator('.visual-blank').waitFor();
        assert.equal(await selector.isDisabled(), true);
        assert.equal(await dialog.locator('[data-setting-index]').isVisible(), false);
        assert.deepEqual(await stack(), []);
        await dialog.getByRole('button', {name: 'Add a block', exact: true}).press('Enter');
        await search.fill('Frequently asked questions');
        await search.press('ArrowDown');
        assert.equal(await page.evaluate(() => document.activeElement.dataset.insert), 'faq');
        await page.keyboard.press('Enter');
        await ready();
        assert.equal(await selector.isEnabled(), true);
        assert.equal(await dialog.locator('[data-setting-index]').isVisible(), true);
        assert.equal((await stack())[0].type, 'faq');
        const guide = frame.locator('[data-canvas-guide]');
        assert.match(await guide.innerText(), /question and its answer/);
        await guide.click();
        assert.equal(await page.evaluate(() => document.activeElement.dataset.entryProperty), 'question');
        await dialog.locator('[data-entry-property=question]').fill('When can I visit?');
        await dialog.locator('[data-entry-property=answer]').fill('Visit us on Saturday.');
        await ready();
        assert.equal(await guide.count(), 0);
        assert.equal(await frame.locator('summary').innerText(), 'When can I visit?');
        await command('remove');
        await dialog.locator('.visual-blank').waitFor();
        assert.deepEqual(await stack(), []);
        assert.ok(await dialog.locator('[data-canvas-add]').evaluate(el => el === document.activeElement));
        await page.keyboard.press('Control+z');
        await ready();
        assert.equal((await stack())[0].entries[0].answer, 'Visit us on Saturday.');
        assert.deepEqual(writes(), []);
        await command('save');
        await page.waitForURL(/\/builder\/pages\/\d+#design-1$/);
        await ready();
        assert.equal(await dialog.locator('[data-entry-property=question]').inputValue(), 'When can I visit?');
        assert.equal(writes().length, 1);
        const preview = await call({path: new URL(page.url()).pathname + '/preview'});
        assert.match(preview.body, /Visit us on Saturday/);
        assert.doesNotMatch(preview.body, /data-canvas-|Set up this block|data-visual-add/);
    });

    test('Workspace inserts from a real layout preview, edits in context and publishes exactly the included blocks', async t => {
        const {page, dialog, call, frame, ready, stack, command, search, selector, writes} = await setup(t);
        await call({path: base, control: 'empty_pages'});
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const original = await stack();
        const field = dialog.locator('.studio-heading-field input');
        const heading = 'Prints for the home';
        const withheld = 'Unreleased collection';
        await frame.locator('[data-visual-add]').click();
        await dialog.locator('[data-place=before]').press('Enter');
        await search.fill('Studio project spotlight');
        await dialog.locator('.studio-layout-view').press('Enter');
        const sample = page.locator('dialog[open]:has([data-layout-add])');
        await sample.frameLocator('iframe:visible').locator('[data-builder-block]').waitFor();
        assert.deepEqual(await stack(), original);
        await sample.locator('[data-layout-add]').press('Enter');
        await ready();
        assert.equal(await selector.inputValue(), '0');
        assert.deepEqual((await stack()).slice(1), original);
        await field.fill(heading);
        const destination = dialog.getByLabel('Choose a destination for button link');
        await destination.focus();
        await destination.selectOption({label: 'Contact form on this page'});
        assert.equal(await dialog.getByLabel('Button link', {exact: true}).inputValue(), '#contact');
        await dialog.locator('[data-panel=design]').press('Enter');
        const layout = dialog.locator('[data-kind=layout]');
        await layout.getByRole('button', {name: 'Split', exact: true}).press('Enter');
        await ready();
        await frame.locator('[data-selected][data-layout=split]').waitFor();
        await layout.getByRole('button', {name: 'Studio project spotlight'}).press('Enter');
        assert.equal((await stack())[0].heading, heading);
        for (const value of ['dark', 'roomy']) {
            const option = dialog.locator('[data-value="' + value + '"]');
            await option.press('Space');
            assert.equal(await option.getAttribute('aria-pressed'), 'true');
        }
        await dialog.getByLabel('Page-load animation').selectOption('rise');
        await ready();
        await frame.locator('[data-selected][data-tone=dark][data-spacing=roomy][data-animation=rise]').waitFor();
        await command('duplicate');
        await ready();
        assert.equal(await selector.inputValue(), '1');
        await dialog.locator('[data-panel=content]').press('Enter');
        await field.fill(withheld);
        await command('visibility');
        await ready();
        assert.ok((await stack())[1].draft_only);
        assert.equal(await frame.getByText(withheld).count(), 0);
        assert.match(await frame.locator('[data-canvas-guide]').innerText(), /Draft only/);
        await command('down');
        await ready();
        assert.equal(await selector.inputValue(), '2');
        await command('layers');
        const layer = dialog.getByRole('searchbox', {name: 'Find a layer'});
        await layer.fill('no such layer');
        assert.match(await dialog.locator('[data-layer-count]').innerText(), /No matching/);
        await layer.fill('Prints');
        await layer.press('Enter');
        assert.equal(await selector.inputValue(), '0');
        assert.equal(await field.inputValue(), heading);
        await command('add');
        await search.press('Escape');
        assert.ok(await dialog.isVisible());
        assert.equal(await dialog.locator('[data-palette]').count(), 0);
        assert.deepEqual(writes(), []);
        await selector.selectOption('2');
        await command('save');
        await page.waitForURL(/\/builder\/pages\/\d+#design-3$/);
        await ready();
        assert.equal(await selector.inputValue(), '2');
        assert.equal(await field.inputValue(), withheld);
        assert.equal(await dialog.locator('[data-canvas-save-state]').innerText(), 'Saved');
        assert.equal(writes().length, 1);
        assert.equal((await stack())[2].heading, withheld);
        assert.equal((await stack())[2].draft_only, true);
        await command('publish');
        const panel = page.locator('[data-release-panel]');
        await panel.locator('[data-release-omitted] summary').press('Enter');
        await panel.getByRole('button', {name: /Unreleased collection.*Draft only/}).press('Enter');
        assert.equal(await selector.inputValue(), '2');
        assert.equal(await field.inputValue(), withheld);
        await dialog.locator('[data-canvas-review]:visible').press('Enter');
        await page.locator('[data-page-review] iframe:visible').waitFor();
        await page.locator('[data-review-next]').press('Enter');
        await panel.getByRole('link', {name: 'Review website'}).press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal(writes().length, 1, 'preview and publish review must be read-only');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        await page.getByRole('heading', {name: heading, exact: true}).waitFor();
        const html = (await call({public: true, path: '/'})).body;
        assert.equal(html.includes(withheld), false);
        assert.doesNotMatch(html, /data-canvas-|data-visual-add|data-panel-body/);
        assert.equal(await page.locator('[data-builder-block]').count(), original.length + 1);
        assert.equal(await page.locator('[data-builder-block]').first().getAttribute('data-tone'), 'dark');
    });

    test('Workspace stays beside the page, restores its original fields and shares the same picker', async t => {
        const {page, dialog, ready, stack, command, selector, writes} = await setup(t);
        await page.goto(origin + base);
        await page.locator('[data-edit-page]').first().press('Enter');
        await ready();
        const inspector = dialog.getByRole('complementary', {name: 'Block settings'});
        const newTitle = 'The studio and its makers';
        await dialog.locator('.studio-heading-field input').fill(newTitle);
        const destination = dialog.getByLabel('Choose a destination for button link');
        await destination.focus();
        await destination.selectOption('/contact');
        assert.equal((await stack())[0].button.url, '/contact');
        await command('add');
        await dialog.locator('[data-section-library-open]').press('Enter');
        await dialog.locator('[data-section-message]').filter({hasText: /No saved sections/}).waitFor();
        await dialog.locator('[data-section-builtins]').press('Enter');
        assert.ok(await dialog.locator('[data-palette-search]').isVisible());
        await dialog.locator('[data-close-palette]').press('Enter');
        for (const [width, height, font] of [[1440, 940, 100], [1200, 800, 200], [768, 900, 100], [390, 844, 100], [320, 568, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            const panel = await inspector.boundingBox();
            const stage = await dialog.locator('.visual-stage').boundingBox();
            assert.ok(width >= 736 ? stage.x + stage.width <= panel.x + 1 : stage.y + stage.height <= panel.y + 1);
            assert.ok(panel.x + panel.width <= width + 1 && panel.y + panel.height <= height + 1);
            assert.ok(await selector.isVisible());
            const overlap = await dialog.evaluate(editor => {
                const box = selector => editor.querySelector(selector).getBoundingClientRect();
                const devices = box('.visual-devices');
                const tools = ['[data-canvas-layers]', '[data-canvas-setup]', '[data-canvas-add]', '[data-canvas-save]'];
                return tools.some(tool => {
                    const b = box(tool);
                    return b.left < devices.right && b.right > devices.left && b.top < devices.bottom && b.bottom > devices.top;
                });
            });
            assert.equal(overlap, false, String(width));
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        }
        await command('setup');
        await dialog.locator('[data-page-advanced]').press('Enter');
        assert.ok(await page.locator('input[name=title]').evaluate(el => el === document.activeElement));
        assert.equal(new URL(page.url()).hash, '');
        assert.equal(await page.locator('.studio-card .studio-heading-field input').first().inputValue(), newTitle);
        assert.equal(await page.locator('#block-studio [data-palette]').count(), 1);
        await page.locator('[data-builder-content-link]').press('Enter');
        await ready();
        assert.equal((await stack())[0].heading, newTitle);
        assert.deepEqual(writes(), []);
    });

    test('Workspace edits a managed photo and its description without losing the new selection on save', async t => {
        const {page, dialog, frame, ready, stack, command, writes, call} = await setup(t);
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const path = '/uploads/service-10/sample.png';
        const alt = 'A studio table with a scale model';
        await frame.locator('[data-selected] img').first().click();
        const photo = dialog.locator('.studio-media-controls');
        await photo.getByLabel('Choose from your media library').selectOption(path);
        await photo.getByLabel('Image description (alt text)').fill(alt);
        await ready();
        const image = frame.getByRole('img', {name: alt, exact: true});
        assert.equal(await image.getAttribute('src'), origin + path);
        assert.ok(await image.evaluate(el => el.complete && el.naturalWidth > 0));
        assert.equal((await stack())[0].image_alt, alt);
        assert.deepEqual(writes(), []);
        await command('save');
        await page.waitForURL(/\/builder\/pages\/\d+#design-1$/);
        await ready();
        assert.equal((await stack())[0].image_url, path);
        assert.equal(await image.getAttribute('src'), origin + path);
        const preview = await call({path: new URL(page.url()).pathname + '/preview'});
        assert.ok(preview.body.includes(alt));
        assert.ok(!preview.body.includes('Private library metadata'));
        assert.equal(writes().length, 1);
    });

    test('Workspace picks a thumbnail by keyboard and keeps a gallery free of duplicates across undo and redo', async t => {
        const {page, dialog, ready, stack, frame, command, search, writes} = await setup(t, 390);
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const path = '/uploads/service-10/sample.png';
        const before = (await stack())[0];
        await frame.locator('[data-selected] img').first().click();
        const tile = dialog.getByRole('button', {name: 'Use Synthetic sample.png'});
        await tile.scrollIntoViewIfNeeded();
        await page.waitForFunction(() => document.querySelector('[data-site-image] img')?.naturalWidth === 160);
        assert.equal(await tile.getAttribute('aria-pressed'), 'false');
        await tile.press('Enter');
        await ready();
        assert.equal((await stack())[0].image_url, path);
        assert.equal(await tile.getAttribute('aria-pressed'), 'true');
        assert.equal(await dialog.getByLabel('Image URL', {exact: true}).inputValue(), path);
        await command('undo');
        await ready();
        assert.deepEqual((await stack())[0], before);
        await command('add');
        await search.fill('Gallery');
        await dialog.locator('[data-insert=gallery]').first().press('Enter');
        await ready();
        await dialog.locator('.studio-media-controls summary').press('Enter');
        const add = dialog.getByRole('button', {name: 'Add Synthetic sample.png'});
        await add.press('Enter');
        await ready();
        assert.equal(await add.getAttribute('aria-disabled'), 'true');
        await add.press('Enter');
        assert.deepEqual((await stack())[1].items, [path]);
        await command('undo');
        await ready();
        assert.deepEqual((await stack())[1].items, []);
        await command('redo');
        await ready();
        assert.deepEqual((await stack())[1].items, [path]);
        await command('done');
        assert.equal(await page.locator('.visual-site-images').count(), 0);
        assert.equal(await page.locator('#block-studio .studio-gallery .studio-images img').count(), 1);
        assert.deepEqual(writes(), []);
    });

    test('Workspace pages through uploaded images without loading untrusted paths or changing a field', async t => {
        const {page, dialog, ready, command, stack, writes} = await setup(t);
        const loaded = [];
        const uploads = '/uploads/service-10/';
        await page.route('**/uploads/service-10/fixture-*.png', route => {
            loaded.push(new URL(route.request().url()).pathname);
            return route.fulfill({status: 404, body: ''});
        });
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const original = await stack();
        const media = dialog.locator('.studio-media-controls');
        await media.locator('select').evaluate((select, prefix) => {
            for (let i = 1; i <= 7; i++) select.add(new Option('Photo ' + i, prefix + 'fixture-' + i + '.png'));
            for (const bad of ['https://outside.invalid/t.png', '/uploads/service-55/private.png', prefix + '../t.png']) {
                select.add(new Option('Unavailable', bad));
            }
        }, uploads);
        assert.equal(loaded.length, 0);
        await media.locator('summary').press('Enter');
        const grid = media.locator('[data-image-grid]');
        await grid.scrollIntoViewIfNeeded();
        assert.equal(await grid.locator('button').count(), 6);
        await media.getByRole('button', {name: 'Next images'}).press('Enter');
        assert.equal(await grid.locator('button').count(), 2);
        assert.equal(await grid.locator('button:focus').getAttribute('aria-label'), 'Use Photo 6');
        assert.equal(await grid.getByText('Unavailable').count(), 0);
        await grid.getByText('Photo 6').waitFor();
        await media.getByRole('button', {name: 'Previous images'}).press('Enter');
        assert.equal(await grid.locator('button:focus').getAttribute('aria-label'), 'Use Synthetic sample.png');
        await command('done');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Workspace layers reorder by key and drag, follow selection and use one shared undo history', async t => {
        const {page, dialog, ready, stack, command, selector, writes} = await setup(t);
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const original = await stack();
        await command('layers');
        const rows = dialog.locator('[data-layer-list] button');
        await dialog.locator('[data-layer-search]').press('ArrowDown');
        await page.keyboard.press('Alt+ArrowDown');
        assert.equal((await stack())[1].heading, original[0].heading);
        assert.equal(await selector.inputValue(), '1');
        assert.ok(await rows.nth(1).evaluate(el => el === document.activeElement));
        await rows.nth(1).dragTo(rows.nth(3));
        await ready();
        assert.equal((await stack())[3].heading, original[0].heading);
        assert.equal(await selector.inputValue(), '3');
        await dialog.locator('[data-layer-search]').fill(original[0].heading);
        assert.equal(await rows.count(), 1);
        assert.equal(await rows.first().getAttribute('draggable'), null);
        await page.keyboard.press('Escape');
        await command('undo');
        assert.equal((await stack())[1].heading, original[0].heading);
        await command('undo');
        await ready();
        assert.deepEqual(await stack(), original);
        await command('redo');
        await ready();
        assert.equal((await stack())[1].heading, original[0].heading);
        assert.deepEqual(writes(), []);
    });

    test('Workspace divider resizes with keys and pointer without changing the draft or reloading the frame', async t => {
        const {page, dialog, ready, stack, writes} = await setup(t);
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await ready();
        const before = await stack();
        const frame = await dialog.locator('iframe').elementHandle();
        const divider = dialog.getByRole('separator', {name: 'Block settings width'});
        const width = async () => (await dialog.locator('.visual-inspector').boundingBox()).width;
        const initial = await width();
        await divider.press('ArrowLeft');
        assert.equal(Math.round(await width()), Math.round(initial) + 24);
        await divider.press('End');
        assert.equal(await width(), 560);
        await divider.press('Home');
        assert.equal(await width(), 292);
        const box = await divider.boundingBox();
        await page.mouse.move(box.x + box.width / 2, box.y + 40);
        await page.mouse.down();
        await page.mouse.move(box.x - 112, box.y + 40, {steps: 6});
        await page.mouse.up();
        assert.equal(await width(), 416);
        await divider.click();
        assert.equal(await width(), 560);
        await divider.press('Enter');
        assert.equal(await width(), initial);
        await page.setViewportSize({width: 390, height: 844});
        assert.equal(await divider.isVisible(), false);
        assert.ok(await frame.evaluate(el => el.isConnected));
        assert.deepEqual(before, await stack());
        assert.deepEqual(writes(), []);
    });

    test('Workspace all twelve block types keep expanded settings within the panel at narrow widths', async t => {
        const {page, dialog, call, ready, stack, selector, writes} = await setup(t);
        const before = await call({path: base + '/pages/1'});
        const blocks = [
            {type: 'hero', heading: 'Conversations around the table', subheading: 'Dining club', body: 'A day for makers and friends.', image_url: '/uploads/service-10/sample.png', image_alt: 'A garden workshop', button: {url: '#contact', label: 'Take a seat'}},
            {type: 'content', heading: 'A space for slow mornings', body: 'Try a new recipe or stay for the conversation.'},
            {type: 'features', heading: 'The menu', items: ['Garden tomato salads', 'Fresh sourdough', 'Handmade pasta']},
            {type: 'gallery', heading: 'Snapshots', items: ['/uploads/service-10/sample.png']},
            {type: 'cta', heading: 'Make a reservation', body: 'Come and see us.', button: {url: '#contact', label: 'Sign me up'}},
            {type: 'faq', heading: 'Before you visit', entries: [{question: 'Can I bring a friend?', answer: 'Yes, please book enough seats.'}]},
            {type: 'facts', heading: 'Our table', facts: [{value: '12', label: 'Seats'}, {value: '3', label: 'Courses'}]},
            {type: 'cards', heading: 'Classes', items: [{heading: 'Garden sessions', body: 'Start in the garden.', button: {label: 'Reserve a place', url: '#contact'}, image_url: '/uploads/service-10/sample.png', image_alt: 'The garden'}, {heading: 'Pasta making', body: 'Mix and fold.'}]},
            {type: 'pricing', heading: 'Our tickets', plans: [{heading: 'Meet and eat', price: '$35', features: ['Recipes'], button: {url: '#contact', label: 'Book'}}]},
            {type: 'process', heading: 'The day', steps: [{heading: 'Pick', body: 'Gather the herbs.'}, {heading: 'Bake', body: 'Bake our bread.'}]},
            {type: 'testimonials', heading: 'From the community', quotes: [{quote: 'A synthetic quote', name: 'Sample participant', role: 'Test guest'}]},
            {type: 'form', enabled: true, heading: 'Reserve your place', intro: 'Send us a note.', submit_label: 'Reach out', success_message: 'Message received.'}
        ];
        const saved = await call({method: 'POST', path: base + '/pages/1', form: {
            _csrf: 'authoring-release-token', title: 'Garden table', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        await page.goto(origin + base + '/pages/1#design');
        await ready();
        const original = await stack();
        assert.deepEqual(original.map(block => block.type), blocks.map(block => block.type));
        for (const [width, height, font] of [[1200, 840, 100], [768, 960, 200], [320, 568, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            for (const [index, block] of blocks.entries()) {
                await selector.selectOption(String(index));
                const result = await dialog.evaluate(editor => {
                    const field = editor.querySelector('.visual-fields');
                    const issues = [];
                    for (const tab of editor.querySelectorAll('[data-panel]')) {
                        tab.click();
                        const body = field.querySelector('[data-panel-body="' + tab.dataset.panel + '"]');
                        if (body.hidden || !body.querySelector('input, select, textarea')) issues.push(tab.dataset.panel);
                        for (const details of body.querySelectorAll('details')) details.open = true;
                        if (field.scrollWidth > field.clientWidth + 1) issues.push('overflow in ' + tab.dataset.panel);
                    }
                    return {
                        issues,
                        duplicate: !editor.querySelector('[data-canvas-duplicate]').disabled,
                        visibility: !editor.querySelector('[data-canvas-visibility]').disabled,
                    };
                });
                const allowed = block.type !== 'form';
                assert.deepEqual(result, {issues: [], duplicate: allowed, visibility: allowed}, block.type + ' at ' + width);
            }
        }
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Workspace only resumes a valid block position on a locally created page', async t => {
        const call = fixture(t);
        for (const [i, position] of ['1#other', '0', '31', '02', ['1'], '30'].entries()) {
            const result = await call({method: 'POST', path: base + '/pages', form: {
                _csrf: 'authoring-release-token', title: 'Draft ' + i, slug: '/draft-' + i,
                content_mode: 'blocks', block_stack_json: JSON.stringify([{type: 'content', heading: 'Draft'}]),
                canvas_position: position,
            }});
            assert.equal(result.status, 302);
            assert.match(result.headers.Location, position === '30' ? /\/builder\/pages\/\d+#design-30$/ : /\/builder\/pages\/\d+$/);
        }
    });

    test('Workspace module failure leaves the form, picker and draft intact', async t => {
        const {page, dialog, stack, writes} = await setup(t);
        await page.route('**/assets/builder-canvas.js*', route => route.abort());
        await page.goto(origin + base + '/pages/create?design=studio#design');
        await page.locator('[data-canvas-error]').filter({hasText: /Visual editor unavailable/}).waitFor();
        assert.equal(await dialog.count(), 0);
        const field = page.locator('.studio-card .studio-heading-field input').first();
        await field.fill('Still editable');
        await page.locator('[data-open-palette]').first().press('Enter');
        await page.locator('[data-palette-search]').press('Escape');
        assert.equal((await stack())[0].heading, 'Still editable');
        assert.deepEqual(writes(), []);
    });
}
