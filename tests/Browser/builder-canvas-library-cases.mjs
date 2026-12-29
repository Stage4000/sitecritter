import assert from 'node:assert/strict';

export function registerCanvasLibraryCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function setup(t, width = 1440, {call = fixture(t), path = base + '/pages/create?design=studio', writes = []} = {}) {
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 600});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas')
                .map(r => [r.path, r.result.status]), writes);
        });
        const editor = page.getByRole('dialog', {name: 'Visual editor'});
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const add = editor.locator('[data-canvas-add]');
        const tray = editor.locator('.visual-library');
        const button = name => tray.getByRole('button', {name, exact: true});
        const search = tray.getByRole('searchbox', {name: 'Search blocks'});
        const items = tray.locator('[data-insert]');
        await page.goto(origin + path + '#design');
        await ready();
        await add.press('Enter');
        return {page, editor, ready, stack, add, tray, button, search, items};
    }

    test('Canvas library switches categories and pages with one shared filter and a fixed insertion point', async t => {
        const {page, editor, stack, add, tray, button, search, items} = await setup(t);
        const original = await stack();
        const group = tray.getByRole('group', {name: 'Block categories'});
        const select = tray.locator('[data-palette-category]');
        const options = await select.evaluate(el => Array.from(el.options, item => [item.value, item.label]));
        assert.deepEqual(await group.locator('button').evaluateAll(nodes =>
            nodes.map(el => [el.dataset.libraryCategory, el.textContent])), options);
        assert.equal(await select.isHidden(), true);
        assert.ok(await search.evaluate(el => el === document.activeElement));
        await button('Before').click();
        const target = tray.locator('[data-place-target]');
        const position = await target.boundingBox();
        const results = tray.locator('.visual-library-results');
        assert.equal(await items.count(), 24);
        await results.evaluate(el => el.scrollTop = el.scrollHeight);
        assert.ok(await results.evaluate(el => el.scrollTop > 0));
        assert.deepEqual(await target.boundingBox(), position);
        await button('Next blocks').press('Enter');
        assert.match(await tray.locator('[data-palette-result-status]:focus').innerText(), /^25–48/);
        assert.equal(await results.evaluate(el => el.scrollTop), 0);

        await button('All blocks').press('ArrowDown');
        assert.equal(await select.inputValue(), options[1][0]);
        assert.equal(await group.locator('[aria-pressed=true]:focus').innerText(), options[1][1]);
        await page.keyboard.press('End');
        assert.equal(await select.inputValue(), options.at(-1)[0]);
        await button('Galleries & media').click();
        assert.equal(await select.inputValue(), 'gallery');
        assert.deepEqual(await items.evaluateAll(nodes => [...new Set(nodes.map(el => el.dataset.insert))]), ['gallery']);
        await button('My sections').press('Enter');
        assert.equal(await group.isHidden(), true);
        await tray.locator('[data-section-message]').filter({hasText: /No saved sections/}).waitFor();
        await button('Starter blocks').press('Enter');
        assert.equal(await button('Galleries & media').getAttribute('aria-pressed'), 'true');
        await button('Forms').press('Enter');
        assert.equal(await items.first().isDisabled(), true);
        await button('Only blocks that fit').press('Space');
        assert.equal(await items.count(), 0);
        assert.match(await tray.locator('[data-palette-empty]').innerText(), /fit this draft/);
        await button('Reset starter filters').press('Enter');
        assert.equal(await button('All blocks').getAttribute('aria-pressed'), 'true');
        assert.equal(await button('Before').getAttribute('aria-pressed'), 'true');
        assert.equal(await items.count(), 24);
        await search.press('Escape');
        assert.ok(await add.evaluate(el => el === document.activeElement));
        assert.deepEqual(await stack(), original);

        await editor.locator('[data-canvas-done]').press('Enter');
        const source = page.locator('#block-studio [data-palette]');
        assert.equal(await source.count(), 1);
        assert.equal(await source.locator('.visual-library-categories, .visual-library-results, .visual-placement, [data-library-icon]').count(), 0);
        await page.locator('[data-open-palette]').first().press('Enter');
        await source.locator('[data-palette-category]').selectOption('gallery');
        await source.locator('[data-palette-reset]').press('Enter');
        assert.equal(await source.locator('[data-palette-category]').inputValue(), '');
        assert.deepEqual(await stack(), original);
    });

    test('Canvas library keeps thumbnails, keyboard preview, favorites and recent insertions on a phone', async t => {
        const {page, ready, stack, add, tray, button, search, items} = await setup(t, 390);
        const original = await stack();
        await page.setViewportSize({width: 390, height: 844});
        await tray.getByRole('combobox', {name: 'Block category'}).selectOption('header');
        await search.fill('Studio project spotlight');
        await search.press('Enter');
        assert.deepEqual(await stack(), original);
        await search.press('ArrowDown');
        assert.ok(await items.evaluate(el => el === document.activeElement));
        assert.match(await items.locator('.studio-layout-sheet').getAttribute('src'), /^\/assets\/builder-demos\/block-layouts-/);
        await page.keyboard.press('Tab');
        const preview = button('Preview');
        assert.ok(await preview.evaluate(el => el === document.activeElement));
        await preview.press('Enter');
        const sample = page.locator('dialog[open]:has([data-layout-add])');
        await sample.frameLocator('iframe:visible').locator('[data-builder-block]').waitFor();
        await page.keyboard.press('Escape');
        await sample.waitFor({state: 'detached'});
        assert.ok(await preview.evaluate(el => el === document.activeElement));
        await button('Favorite block').press('Space');
        await button('Reset starter filters').click();
        await button('Favorites').click();
        assert.equal(await items.count(), 1);
        assert.equal(await button('Favorite block').getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await stack(), original);
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        const inserted = await stack();
        assert.equal(inserted[1].style.layout, 'hero-invitation-running-start');
        assert.deepEqual([inserted[0], ...inserted.slice(2)], original);
        await add.click();
        await button('Recent blocks').click();
        assert.equal(await items.count(), 1);
        assert.match(await items.innerText(), /Studio project spotlight/);
        await button('Clear recent blocks').click();
        assert.equal(await items.count(), 0);
        await button('Close').click();
        assert.deepEqual(await stack(), inserted);
    });

    test('Canvas library keeps the target and category while resizing, with search and paging visible at 200% text', async t => {
        const {page, editor, stack, add, tray, button, items} = await setup(t);
        await button('Before').click();
        await button('Galleries & media').click();
        const heading = 'A gallery of the studio';
        await editor.locator('.studio-heading-field input').fill(heading);
        await tray.locator('[data-place-target]').filter({hasText: heading}).waitFor();
        assert.equal(await button('Before').getAttribute('aria-pressed'), 'true');
        await page.setViewportSize({width: 768, height: 900});
        const category = tray.getByRole('combobox', {name: 'Block category'});
        assert.equal(await category.inputValue(), 'gallery');
        await category.selectOption('faq');
        await page.setViewportSize({width: 1440, height: 900});
        assert.equal(await button('Questions & answers').getAttribute('aria-pressed'), 'true');
        assert.equal(await items.first().getAttribute('data-insert'), 'faq');

        const visibleFocus = () => tray.evaluate(el => {
            const rect = el.getBoundingClientRect();
            const focus = document.activeElement.getBoundingClientRect();
            const head = el.querySelector('.studio-palette-head');
            const top = getComputedStyle(head).position === 'sticky' ? head.getBoundingClientRect().bottom : rect.top;
            return focus.top >= top - 1 && focus.bottom <= rect.bottom + 1;
        });
        for (const [width, height, font] of [[320, 568, 100], [640, 360, 100], [768, 960, 100], [1200, 800, 200], [320, 568, 200]]) {
            await button('Close').press('Enter');
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            await add.press('Enter');
            assert.ok(await visibleFocus(), 'search at ' + width + ' with ' + font + '% text');
            assert.deepEqual(await tray.evaluate(el => [el, ...el.querySelectorAll('.visual-library-results, .studio-palette-grid, .studio-preset-card')]
                .filter(node => node.scrollWidth > node.clientWidth + 1)
                .map(node => [node.className, node.clientWidth, node.scrollWidth])), [],
                'horizontal overflow at ' + width + ' with ' + font + '% text');
            await button('Next blocks').press('Enter');
            assert.ok(await visibleFocus(), 'page status at ' + width + ' with ' + font + '% text');
            assert.match(await tray.locator('[data-palette-result-status]:focus').textContent(), /^25–48/);
            if (font === 200 && width === 320) {
                for (const item of [items.first(), items.nth(1)]) {
                    await item.focus();
                    const label = await item.locator('strong').boundingBox();
                    const box = await tray.boundingBox();
                    assert.ok(label.y + label.height / 2 >= box.y && label.y + label.height / 2 <= box.y + box.height);
                }
            }
            if (font === 100) {
                const card = await items.first().boundingBox();
                const panel = await tray.boundingBox();
                assert.ok(card.y >= panel.y && card.y < panel.y + panel.height);
            }
        }
        assert.equal((await stack())[0].heading, heading);
    });

    test('Canvas library refinements count actual sample images, reject empty results and cancel without side effects', async t => {
        const {page, tray, stack, button, search, items} = await setup(t, 390);
        const original = await stack();
        const dialog = tray.getByRole('dialog', {name: 'Industry and images'});
        const input = dialog.getByLabel('Industry keyword');
        const trigger = button('Industry and images');
        await trigger.press('Enter');
        assert.ok(await input.evaluate(el => el === document.activeElement));
        const counts = await page.locator('[data-builder-authored-catalog]').evaluate(element => {
            const counts = [0, 0, 0, 0, 0];
            for (const {content} of JSON.parse(element.textContent)) {
                const photos = JSON.stringify(content).split('/assets/builder-demos/').length - 1;
                counts[0]++;
                counts[photos ? 2 : 1]++;
                if (photos) counts[photos === 1 ? 3 : 4]++;
            }
            return counts.map(String);
        });
        assert.deepEqual(await dialog.locator('.library-goal-count').allTextContents(), counts);
        await input.fill('NoSuchIndustry');
        await dialog.getByText(/No matching designs/).waitFor();
        assert.ok(await button('Show designs').isDisabled());
        await input.press('Enter');
        await input.press('Control+s');
        await input.press('Escape');
        assert.ok(await trigger.evaluate(el => el === document.activeElement));
        await trigger.press('Enter');
        assert.equal(await input.inputValue(), '');
        await button('Travel').click();
        await button('Two or more').press('Enter');
        const samples = dialog.locator('.library-refine-samples');
        await samples.locator('img').first().evaluate(image => image.decode());
        assert.ok((await samples.getAttribute('data-layouts')).includes('section-gallery-chapter-break-essay'));
        for (const [width, height, font] of [[1200, 768, 100], [768, 1024, 100], [320, 568, 100],
            [1200, 800, 200], [320, 568, 200], [390, 840, 100]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            await button('Show designs').focus();
            assert.deepEqual(await dialog.evaluate(el => [el, ...el.querySelectorAll('.library-goals-header, .library-goals-body, button')]
                .filter(node => node.clientWidth && node.scrollWidth > node.clientWidth + 1).map(node => node.className || node.textContent)),
                [], width + 'px at ' + font + '%');
        }
        await button('Show designs').press('Enter');
        assert.ok(await search.evaluate(el => el === document.activeElement));
        const results = await items.locator('strong').allTextContents();
        assert.ok(results.includes('Chapter-break image essay'));
        assert.ok(!results.includes('Retreat picture poster'));
        await search.fill('Retreat picture poster');
        assert.equal(await items.count(), 0);
        assert.match(await tray.locator('[data-palette-empty]').textContent(), /Reset starter filters/);
        await button('Clear industry and images').press('Enter');
        assert.equal(await items.first().locator('strong').textContent(), 'Retreat picture poster');
        assert.deepEqual(await stack(), original);
    });

    test('Canvas library refinements cross goals, categories and favorites without losing the placement or narrowing future searches', async t => {
        const {page, tray, button, search, items, ready, stack} = await setup(t);
        const original = await stack();
        await button('Before').press('Enter');
        await button('Browse by goal').press('Enter');
        await button('Welcome guests').press('Enter');
        await search.fill('Retreat picture poster');
        await button('Favorite block').press('Space');
        await button('Favorites').press('Enter');
        await button('Industry and images').press('Enter');
        await button('Travel').press('Enter');
        await button('With images').press('Enter');
        assert.equal(await tray.locator('.library-refine-count').innerText(), '1 matching design');
        await button('Show designs').press('Enter');
        await search.fill('');
        await button('Favorites').press('Enter');
        await button('Welcome guests, change goal').press('Enter');
        assert.equal(await button('Tell a story').isDisabled(), false);
        await button('Tell a story').press('Enter');
        assert.ok((await items.locator('strong').allTextContents()).includes('Chapter-break image essay'));
        await button('Clear goal').press('Enter');
        await button('Galleries & media').press('Enter');
        assert.ok(!(await items.locator('strong').allTextContents()).includes('Retreat picture poster'));
        await button('All blocks').press('Enter');
        await button('Favorites').press('Enter');
        assert.deepEqual(await items.locator('strong').allTextContents(), ['Retreat picture poster']);
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        const [first, ...rest] = await stack();
        assert.equal(first.style.layout, 'hero-retreat-picture-poster');
        assert.deepEqual(rest, original);
    });

    test('Canvas library refinements preserve mixed selections through preview, explicit save and checked release', async t => {
        const path = base + '/pages/1';
        const call = fixture(t);
        const initial = await call({path});
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'City guide', slug: '/', is_homepage: '1',
            access_revision: String(initial.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify([{type: 'hero', heading: 'Explore the city'}]),
        }});
        assert.equal(saved.status, 302);
        const {editor, page, tray, button, search, stack, ready} = await setup(t, 1440, {
            call, path, writes: [[path, 200], [base + '/releases', 200]],
        });
        const expected = ['section-gallery-chapter-break-essay', 'section-content-studio-three-zone-article'];
        const panel = editor.locator('dialog.block-selection[open]');
        await button('Select multiple blocks').press('Enter');
        for (const [industry, choice, title] of [['travel', 'Two or more', 'Chapter-break image essay'],
            ['workspaces', 'One image', 'Studio three-zone article']]) {
            await button('Industry and images').press('Enter');
            const input = tray.getByLabel('Industry keyword');
            await input.fill(industry);
            await button(choice).press('Enter');
            await input.press('Enter');
            await search.fill(title);
            await search.press('ArrowDown');
            await page.keyboard.press('Space');
            await button('Reset starter filters').press('Enter');
        }
        assert.equal((await stack()).length, 1);
        await panel.locator('[data-selection-view=preview]').press('Enter');
        await panel.locator('[data-selection-preview][aria-busy=false] iframe:visible').waitFor();
        const frame = panel.frameLocator('[data-selection-preview] iframe:visible');
        assert.deepEqual(await frame.locator('[data-selection-target]').evaluateAll(nodes => nodes.map(n => n.dataset.layout)), expected);
        const add = panel.locator('[data-selection-add]');
        if (!await add.isVisible()) await panel.locator('[data-selection-view=order]').press('Enter');
        await add.press('Enter');
        await ready();
        assert.deepEqual((await stack()).slice(1).map(row => row.style.layout), expected);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        assert.equal((await call({path: base})).selectedId, null);
        await approval.check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.deepEqual(await page.locator('main [data-builder-block]').evaluateAll(nodes =>
            nodes.slice(1).map(n => n.dataset.layout)), expected);
        assert.equal(await page.locator('.library-refine, .library-refine-dialog').count(), 0);
        const images = await page.locator('main img').evaluateAll(nodes => nodes.map(n => n.getAttribute('src')));
        assert.ok(images.length >= 4);
        for (const src of images) assert.match(src, /^\/media\/[0-9a-f]{64}\.webp$/);
    });

    test('Canvas library goals resolve once each in the live catalog and retain editorial order across pages', {timeout: 45000}, async t => {
        const {page, tray, stack, button, items} = await setup(t);
        const original = await stack();
        const dialog = tray.getByRole('dialog', {name: 'Browse by goal'});
        const trigger = tray.locator('.library-goal-browse');
        const status = tray.locator('[data-palette-result-status]');
        const loaded = () => page.evaluate(() => performance.getEntriesByType('resource')
            .filter(entry => entry.name.includes('builder-canvas-goal-catalog.js')).length);
        assert.equal(await loaded(), 0);
        await button('Next blocks').press('Enter');
        await trigger.press('Enter');
        await dialog.getByRole('button', {name: 'Show a portfolio'}).waitFor();
        const {goals, names, keys} = await page.evaluate(async () => {
            const {goalGroups} = await import('/assets/builder-canvas-goals.js?v=1');
            const {goalLayouts} = await import('/assets/builder-canvas-goal-catalog.js?v=1');
            const catalog = JSON.parse(document.querySelector('[data-builder-authored-catalog]').textContent);
            return {
                keys: Object.keys(goalLayouts),
                goals: goalGroups.flatMap(group => group.goals).map(goal => ({...goal, layouts: goalLayouts[goal.key]})),
                names: Object.fromEntries(catalog.map(block => [block.id, block.name])),
            };
        });
        const ids = goals.flatMap(goal => goal.layouts);
        const phrases = goals.flatMap(goal => [goal.key, goal.name.toLowerCase(), ...goal.terms]);
        assert.deepEqual(keys.sort(), goals.map(goal => goal.key).sort());
        assert.equal(new Set(phrases).size, phrases.length);
        assert.equal(new Set(ids).size, ids.length);
        assert.equal(new Set(goals.map(goal => goal.name)).size, goals.length);
        assert.deepEqual(ids.filter(id => !names[id]), []);
        assert.deepEqual(await dialog.locator('.library-goal strong').allTextContents(), goals.map(goal => goal.name));
        for (const goal of goals) {
            if (!await dialog.isVisible()) await trigger.press('Enter');
            const choice = dialog.getByRole('button', {name: goal.name, exact: true});
            assert.equal(await choice.locator('.library-goal-count').textContent(), String(goal.layouts.length));
            await choice.press('Enter');
            assert.match(await status.textContent(), /^1–/);
            const seen = await items.locator('strong').allTextContents();
            while (await button('Next blocks').isVisible() && await button('Next blocks').isEnabled()) {
                await button('Next blocks').press('Enter');
                seen.push(...await items.locator('strong').allTextContents());
                assert.ok(seen.length <= goal.layouts.length);
            }
            assert.deepEqual(seen, goal.layouts.map(id => names[id]), goal.name);
        }
        assert.equal(await loaded(), 1);
        assert.deepEqual(await stack(), original);
    });

    test('Canvas library goals combine with favorites and search without losing placement or private sections', async t => {
        const {page, editor, tray, button, stack, ready, search, items, add} = await setup(t, 390);
        const original = await stack();
        const trigger = tray.locator('.library-goal-browse');
        const dialog = tray.getByRole('dialog', {name: 'Browse by goal'});
        await button('Before').press('Enter');
        await trigger.press('Enter');
        await button('Show a portfolio').waitFor();
        await page.keyboard.press('Escape');
        assert.ok(await trigger.evaluate(el => el === document.activeElement));
        await page.keyboard.press('Enter');
        await button('Show a portfolio').press('Enter');
        assert.ok(await search.evaluate(el => el === document.activeElement));
        await search.fill('Studio project spotlight');
        await button('Favorite block').press('Space');
        await button('Favorites').press('Enter');
        await trigger.press('Enter');
        assert.equal(await button('Show a portfolio').getAttribute('aria-pressed'), 'true');
        assert.ok(await button('Welcome guests').isDisabled());
        assert.equal(await dialog.locator('.library-goal:enabled').count(), 1);
        await button('Close goals').press('Enter');
        await button('Clear goal').press('Enter');
        assert.equal(await search.inputValue(), 'Studio project spotlight');
        assert.equal(await button('Favorites').getAttribute('aria-pressed'), 'true');
        assert.equal(await items.count(), 1);
        await button('Reset starter filters').press('Enter');
        await trigger.press('Enter');
        await button('Take booking requests').press('Enter');
        await tray.locator('[data-palette-category]').selectOption('form');
        assert.ok(await items.count() > 0);
        assert.equal(await tray.locator('[data-insert]:enabled').count(), 0);
        await button('Only blocks that fit').press('Enter');
        assert.equal(await items.count(), 0);
        assert.match(await tray.locator('[data-palette-empty]').textContent(), /fit this draft/);
        await button('My sections').press('Enter');
        assert.ok(await trigger.isHidden());
        await tray.locator('[data-section-message]').filter({hasText: /No saved sections/}).waitFor();
        await button('Starter blocks').press('Enter');
        assert.equal(await trigger.innerText(), 'Take booking requests');
        await trigger.press('Enter');
        await dialog.getByText('No goals match your current filters.').waitFor();
        await button('Reset filters').press('Enter');
        await button('Welcome guests').press('Enter');
        assert.equal(await button('Before').getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await stack(), original);
        await search.press('ArrowDown');
        await page.keyboard.press('Enter');
        await ready();
        const [inserted, ...rest] = await stack();
        assert.equal(inserted.style.layout, 'hero-retreat-picture-poster');
        assert.deepEqual(rest, original);
        await add.press('Enter');
        assert.equal(await trigger.innerText(), 'Browse by goal');
        await button('Recent blocks').press('Enter');
        await trigger.press('Enter');
        await button('Welcome guests').press('Enter');
        assert.deepEqual(await items.locator('strong').allTextContents(), ['Retreat picture poster']);
        await button('Reset starter filters').press('Enter');
        assert.equal(await trigger.innerText(), 'Browse by goal');
        assert.equal(await items.count(), 24);
        await button('Close').press('Enter');
        await editor.locator('[data-canvas-done]').press('Enter');
        assert.equal(await page.locator('.library-goals, .library-goal-tools').count(), 0);
    });

    test('Canvas library goals offer a keyboard route from natural searches without replacing real matches', async t => {
        const {page, tray, stack, button, search, items} = await setup(t, 320);
        const original = await stack();
        const suggestion = tray.locator('.library-goal-suggestion');
        await search.fill('bookings');
        assert.equal(await suggestion.locator('strong').textContent(), 'Take booking requests');
        await search.press('ArrowDown');
        assert.ok(await items.first().evaluate(el => el === document.activeElement));
        await search.fill('  APPOINTMENTS ');
        assert.equal(await items.count(), 0);
        await search.press('ArrowDown');
        assert.ok(await suggestion.evaluate(el => el === document.activeElement));
        assert.ok(await suggestion.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await page.keyboard.press('Enter');
        await button('Take booking requests, change goal').waitFor();
        assert.equal(await search.inputValue(), '');
        assert.equal(await items.count(), 24);
        assert.ok(await suggestion.isHidden());
        await button('Clear goal').press('Enter');
        await search.fill('classes and    workshops');
        assert.equal(await suggestion.locator('strong').textContent(), 'Offer classes');
        await button('Favorites').click();
        assert.ok(await suggestion.isHidden());
        await button('Favorites').click();
        await tray.locator('[data-palette-category]').selectOption('form');
        assert.ok(await suggestion.isHidden());
        await button('Reset starter filters').press('Enter');
        await search.fill('Take booking requests tomorrow');
        assert.ok(await suggestion.isHidden());
        assert.deepEqual(await stack(), original);
    });

    test('Canvas library goals keep their counts, artwork and keyboard focus readable at 200% and on phones', async t => {
        const {page, tray, stack, button} = await setup(t);
        const original = await stack();
        const dialog = tray.getByRole('dialog', {name: 'Browse by goal'});
        await button('Browse by goal').press('Enter');
        await button('Grow a community').waitFor();
        for (const [width, height, font] of [[1200, 768, 100], [768, 1024, 100], [640, 360, 100], [320, 568, 100],
            [1200, 800, 200], [320, 568, 200]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(value => document.documentElement.style.fontSize = value + '%', font);
            const where = width + ' at ' + font + '%';
            for (const name of ['Show a portfolio', 'Grow a community']) {
                await button(name).focus();
                assert.ok(await dialog.evaluate(el => {
                    const body = el.querySelector('.library-goals-body').getBoundingClientRect();
                    const active = document.activeElement.getBoundingClientRect();
                    return active.bottom <= body.bottom + 1 && active.top >= body.top - 1
                        && [el, ...el.querySelectorAll('.library-goals-body, .library-goal, .library-goals-header')]
                            .every(node => node.scrollWidth <= node.clientWidth + 1);
                }), name + ' at ' + where);
            }
            if (font === 100) {
                const cover = dialog.locator('img').last();
                await cover.scrollIntoViewIfNeeded();
                await cover.evaluate(image => image.decode());
                assert.ok(await cover.evaluate(image => image.naturalWidth >= image.clientWidth - 1));
            }
        }
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), original);
    });

    test('Canvas library goals ignore a dismissed suggestion when the full chooser opens before data arrives', async t => {
        const {page, tray, button, search, stack} = await setup(t);
        const original = await stack();
        let release;
        const held = new Promise(resolve => { release = resolve; });
        await page.route('**/builder-canvas-goal-catalog.js*', async route => {
            await held;
            await route.fallback();
        });
        await search.fill('appointments');
        const chooser = tray.getByRole('dialog', {name: 'Browse by goal'});
        try {
            await tray.locator('.library-goal-suggestion').press('Enter');
            await chooser.getByText('Loading goals…').waitFor();
            await page.keyboard.press('Escape');
            await button('Browse by goal').press('Enter');
            await chooser.getByText('Loading goals…').waitFor();
        } finally {
            release();
        }
        await button('Reset filters').waitFor();
        await button('Close goals').press('Enter');
        assert.equal(await search.inputValue(), 'appointments');
        assert.equal(await button('Clear goal').count(), 0);
        assert.deepEqual(await stack(), original);
    });

    test('Canvas library goals keep ordinary search available when goal data fails to load', async t => {
        const {page, tray, button, stack, search} = await setup(t);
        const original = await stack();
        const dialog = tray.getByRole('dialog', {name: 'Browse by goal'});
        await page.route('**/builder-canvas-goal-catalog.js*', route => route.abort());
        await search.fill('appointments');
        await tray.locator('.library-goal-suggestion').press('Enter');
        await dialog.getByText(/Goals could not load/).waitFor();
        await page.keyboard.press('Escape');
        assert.equal(await search.inputValue(), 'appointments');
        await search.fill('Studio project spotlight');
        await search.press('ArrowDown');
        assert.equal(await tray.locator('[data-insert]:focus strong').textContent(), 'Studio project spotlight');
        assert.deepEqual(await stack(), original);
    });
}
