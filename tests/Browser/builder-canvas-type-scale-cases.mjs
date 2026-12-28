import assert from 'node:assert/strict';

async function inspect({editor}) {
    const details = editor.locator('[data-panel-body="design"] [data-design-type]');
    if (!await details.evaluate(el => el.open)) await details.locator(':scope > summary').press('Enter');
    const palette = details.locator('.visual-type-palette');
    const field = name => palette.getByRole('group', {name: 'Text to style'}).getByRole('button', {name, exact: true});
    const role = name => palette.locator('[data-type-role="' + name + '"]');
    const note = palette.locator('[data-type-note]');
    const locate = palette.locator('[data-type-locate]');
    const excerpt = palette.locator('[data-type-excerpt]');
    await note.filter({hasText: /Sizes at|isn’t visible/}).waitFor();
    return {details, palette, field, role, note, locate, excerpt};
}

export function registerTypeScaleCases({test, open, origin, base, publicOrigin}) {
    test('Text palette shows responsive sizes, keeps other fields and publishes the exact heading and body styles', async t => {
        const session = await open(t);
        const {page, editor, frame, stack, ready, press, writes} = session;
        const {field, role, note, palette, excerpt} = await inspect(session);
        const before = await stack();
        const heading = frame.locator('[data-selected] h1');
        const size = name => role(name).locator('small').innerText();
        assert.equal(await excerpt.innerText(), 'Meet the makers');
        assert.equal(await role('').getAttribute('aria-pressed'), 'true');
        for (const [device, width, expected] of [['Desktop',1200,60], ['Phone',390,32], ['Tablet',768,38.4]]) {
            await press(device);
            await note.filter({hasText: width + ' px wide'}).waitFor();
            assert.equal(await size('display'), expected + ' px');
            assert.equal(await size(''), await heading.evaluate(el => Math.round(parseFloat(getComputedStyle(el).fontSize) * 10) / 10 + ' px'));
        }
        assert.deepEqual(await stack(), before);
        assert.equal(await frame.locator('[data-measure]').count(), 0);
        await role('display').press('Enter');
        await ready();
        assert.equal(await heading.getAttribute('data-text-style'), 'display');
        assert.equal(await role('display').getAttribute('aria-pressed'), 'true');
        await field('Body').press('Space');
        assert.equal(await excerpt.innerText(), before[0].body);
        await role('subheading').click();
        await ready();
        const styled = structuredClone(before);
        styled[0].text_styles = {heading: 'display', body: 'subheading'};
        assert.deepEqual(await stack(), styled);
        assert.deepEqual(writes(), []);
        await press('Undo block change');
        await ready();
        assert.deepEqual((await stack())[0].text_styles, {heading: 'display'});
        await press('Redo block change');
        await ready();
        assert.deepEqual(await stack(), styled);
        await press('Preview page');
        const review = editor.locator('[data-page-review]');
        const preview = review.frameLocator('iframe:visible');
        await preview.locator('h1[data-text-style=display]').waitFor();
        assert.equal(await preview.locator('.visual-type-palette, [data-measure]').count(), 0);
        await review.locator('[data-review-back]').click();
        await press('Save draft');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(writes().length, 1);
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), styled);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        assert.equal(await palette.count(), 0);
        assert.equal(await page.locator('.visual-type-palette, [data-measure], [data-type-role]').count(), 0);
        for (const [width, expected] of [[1200,60], [768,38.4], [320,32]]) {
            await page.setViewportSize({width,height:760});
            const hero = page.locator('[data-builder-block]').first();
            assert.equal(await hero.locator('h1').innerText(), 'Meet the makers');
            assert.equal(await hero.locator('h1').evaluate(el => parseFloat(getComputedStyle(el).fontSize)), expected);
            assert.equal(await hero.locator('[data-text-style=subheading]').innerText(), before[0].body);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
    });

    test('Text palette handles empty text, reset to page style, new selections and local site typography', async t => {
        const session = await open(t, 1280, [{type:'cards', heading:'Local studios', items:[{heading:'Pottery', body:'New work'}]}]);
        const {page, frame, stack, ready, choose, press, writes} = session;
        const before = await stack();
        const hero = await inspect(session);
        await hero.field('Subheading').click();
        assert.match(await hero.note.innerText(), /Subheading isn’t visible/);
        assert.ok(await hero.locate.isHidden());
        assert.equal(await hero.excerpt.innerText(), 'Subheading');
        await hero.field('Heading').click();
        const root = frame.locator('html');
        await root.evaluate(el => {
            el.style.setProperty('--sc-text-heading-size', '2.125rem');
            el.style.setProperty('--sc-text-heading-family', 'monospace');
        });
        await hero.field('Body').click();
        assert.equal(await hero.role('heading').locator('small').innerText(), '34 px');
        assert.equal(await hero.role('heading').locator('.visual-type-specimen').evaluate(el => getComputedStyle(el).fontFamily), 'monospace');
        await hero.locate.press('Enter');
        assert.equal(await hero.locate.evaluate(el => el.matches(':focus')), true);
        await choose(3);
        const cards = await inspect(session);
        assert.equal(await cards.field('Body').count(), 0);
        assert.equal(await cards.excerpt.innerText(), 'Local studios');
        await choose(1);
        const content = await inspect(session);
        assert.equal(await content.role('display').getAttribute('aria-pressed'), 'true');
        await content.role('display').press('Enter');
        assert.deepEqual(await stack(), before);
        await content.role('').press('Space');
        await ready();
        const inherited = structuredClone(before);
        delete inherited[1].text_styles;
        assert.deepEqual(await stack(), inherited);
        assert.equal(await frame.locator('[data-selected] [data-text-style]').count(), 0);
        await press('Undo block change');
        await ready();
        assert.deepEqual(await stack(), before);
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('dialog.visual-editor[open]').count(), 0);
        assert.equal(await page.locator('.visual-type-palette').count(), 0);
        assert.deepEqual(writes(), []);
    });

    test('Text palette styles the right introduction without touching pricing plans or form fields', async t => {
        const session = await open(t, 1440, [
            {type: 'pricing', heading: 'Studio passes', body: 'Includes all workshops.',
                plans: [{heading: 'All day', price: '$35', features: ['Materials'], button: {url: '#contact', label: 'Book'}}]},
            {type: 'form', enabled: true, heading: 'Save a place', intro: 'Send us your dates.', submit_label: 'Book',
                collect_phone: true, success_message: 'Message received.'},
        ]);
        const {choose, frame, ready, stack, writes} = session;
        const expected = await stack();
        for (const [index, key, role] of [[3, 'body', 'subheading'], [4, 'intro', 'small']]) {
            await choose(index);
            const controls = await inspect(session);
            await controls.field('Introduction').press('Enter');
            assert.equal(await controls.excerpt.innerText(), expected[index][key]);
            await controls.role(role).press('Enter');
            await ready();
            const styled = frame.locator('[data-selected] [data-text-style]');
            assert.equal(await styled.getAttribute('data-text-style'), role);
            assert.equal(await styled.textContent(), expected[index][key]);
            expected[index].text_styles = {[key]: role};
            assert.deepEqual(await stack(), expected);
        }
        assert.deepEqual(writes(), []);
    });

    test('Text palette follows a setting search and keeps native edits and keyboard choices in sync', async t => {
        const session = await open(t, 320);
        const {editor, page, stack, ready, press, writes} = session;
        const before = await stack();
        await press('Find a block setting');
        const search = editor.getByRole('searchbox', {name: 'Search settings and values'});
        await search.fill('Body font');
        await search.press('Enter');
        const native = editor.getByRole('combobox', {name: 'Body style', exact: true});
        await native.waitFor();
        assert.ok(await native.evaluate(el => el === document.activeElement));
        const {palette, field, role} = await inspect(session);
        assert.equal(await field('Body').getAttribute('aria-pressed'), 'true');
        assert.deepEqual(await stack(), before);
        await page.keyboard.press('End');
        await ready();
        assert.equal(await role('small').getAttribute('aria-pressed'), 'true');
        assert.deepEqual((await stack())[0].text_styles, {body: 'small'});
        await role('heading').press('Enter');
        await ready();
        assert.equal(await native.inputValue(), 'heading');
        assert.deepEqual((await stack())[0].text_styles, {body: 'heading'});
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        assert.ok(await palette.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await press('Undo block change');
        await ready();
        assert.deepEqual((await stack())[0].text_styles, {body: 'small'});
        await press('Undo block change');
        await ready();
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    test('Text palette remains touch and keyboard accessible on a narrow dock and with larger text', async t => {
        const session = await open(t, 390, [], true);
        const {page, editor, ready, stack, writes} = session;
        const {palette, field, role} = await inspect(session);
        await field('Body').tap();
        await role('small').tap();
        await ready();
        assert.equal((await stack())[0].text_styles.body, 'small');
        for (const [width, height, scale] of [[390,844,1], [320,568,1], [320,700,2], [768,900,2], [1200,830,1]]) {
            await page.setViewportSize({width,height});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale * 100 + '%', scale);
            await page.emulateMedia({forcedColors: width === 1200 ? 'active' : 'none'});
            await role('heading').focus();
            assert.equal(await role('heading').evaluate(el => el === document.activeElement), true);
            assert.equal(await palette.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true, width + 'px');
            assert.equal(await editor.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true);
            assert.deepEqual(await palette.locator('button:visible').evaluateAll(buttons =>
                buttons.filter(el => el.getBoundingClientRect().height < 44 || el.scrollWidth > el.clientWidth + 1)
                    .map(el => el.textContent.trim())), [], width + 'px at ' + scale);
        }
        assert.deepEqual(writes(), []);
    });
}
