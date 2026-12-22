import assert from 'node:assert/strict';

function controls({chooser, preview}) {
    return {
        feature: chooser.getByRole('combobox', {name: 'Find one-page designs by section'}),
        jump: chooser.locator('[data-outline-jump]'),
        outline: chooser.locator('.starter-outline'),
        current: chooser.locator('.starter-outline [aria-current=location]'),
        blocks: preview.locator('main [data-builder-block]'),
        cards: chooser.locator('[data-starter-page]:visible'),
        button: name => chooser.getByRole('button', {name, exact: true}),
    };
}

export function registerStarterOutlineCases({test, open, origin, create}) {
    test('Page outline finds a section by need and opens it across matching designs without changing the starter', async t => {
        const session = await open(t);
        const {search, use, chooser, requests, noWrites} = session;
        const {feature, button, cards, blocks, current, outline} = controls(session);
        const initial = await cards.count();
        const pricing = await chooser.locator('[data-starter-sections~="pricing"]').evaluateAll(nodes =>
            nodes.map(node => new URL(node.dataset.starterPage, document.baseURI).searchParams.get('design')));
        for (const key of ['surf', 'rooms', 'bakery']) assert.ok(pricing.includes(key), key);
        for (const key of ['process', 'facts', 'features', 'cards', 'faq', 'pricing']) {
            await feature.selectOption(key);
            const matching = await cards.evaluateAll(nodes => nodes.map(el => el.dataset.starterSections));
            assert.ok(matching.length > 0 && matching.every(value => value.split(' ').includes(key)));
        }
        assert.equal(requests.filter(r => r.path === create).length, 1, 'filtering never fetches a preview');
        assert.equal(await cards.count(), pricing.length);
        assert.equal(await button('One-page designs').getAttribute('aria-pressed'), 'true');
        await search.fill('bakery');
        assert.equal(await cards.count(), 1);
        await search.fill('florist');
        assert.equal(await cards.count(), 0);
        await search.press('Enter');
        assert.ok(await use.isHidden());
        await search.fill('');
        await search.press('ArrowDown');
        assert.ok(await cards.first().evaluate(el => el.matches(':focus')));
        await cards.first().press('Enter');
        const aligned = () => blocks.evaluateAll(nodes => nodes.some(n =>
            n.classList.contains('builder-pricing') && Math.abs(n.getBoundingClientRect().top) < 2));
        for (const [index, design] of pricing.entries()) {
            if (index) await button('Next design').press('Enter');
            await use.waitFor();
            assert.equal(await use.getAttribute('href'), origin + create + '?design=' + design + '#design');
            assert.match(await current.textContent(), /Pricing/);
            assert.ok(await aligned(), design);
            for (const device of ['Phone', 'Desktop', 'Fit']) {
                await button(device).press('Space');
                assert.ok(await aligned(), design + ' ' + device);
            }
        }
        await outline.getByRole('button', {name: /Opening/}).press('Enter');
        assert.match(await current.textContent(), /Opening/);
        assert.equal(await blocks.first().evaluate(el => el.ownerDocument.defaultView.scrollY), 0);
        await button('Back to page designs').click();
        assert.equal(await outline.locator('button').count(), 0);
        assert.equal(await feature.inputValue(), 'pricing');
        assert.ok(await cards.last().evaluate(el => el.matches(':focus')));
        await button('Clear filters').press('Enter');
        assert.equal(await feature.inputValue(), '');
        assert.equal(await cards.count(), initial);
        assert.ok(await search.evaluate(el => el.matches(':focus')));
        await search.fill('faq');
        assert.ok(await cards.count() > 0);
        assert.ok(await chooser.locator('[data-starter-page$="design=flowers"]').isVisible());
        await noWrites();
    });

    test('Page outline follows the preview scroll, handles installed pages and discards stale sections on failure', async t => {
        const session = await open(t);
        const {chooser, page, search, use, noWrites} = session;
        const {button, feature, current, outline, jump, blocks} = controls(session);
        await feature.selectOption('pricing');
        await button('Page sets').click();
        assert.equal(await chooser.locator('[data-starter-feature]').inputValue(), '');
        assert.ok(await feature.isHidden());
        await search.fill('contact');
        await search.press('Enter');
        await use.waitFor();
        assert.match(await use.getAttribute('href'), /template_page_id=\d+#design$/);
        assert.ok(await chooser.locator('[data-mix-design]').isHidden());
        await outline.locator('button').last().press('Space');
        assert.equal(await current.evaluate(el => el.closest('li').nextElementSibling), null);
        await blocks.first().evaluate(el => el.ownerDocument.defaultView.scrollTo(0, 0));
        await outline.locator('li:first-child [aria-current=location]').waitFor();
        await page.route('**/pages/create?*design_preview=1', route => route.fulfill({
            contentType: 'text/html', body: '<main>Sign in to continue.</main>',
        }), {times: 1});
        await button('Next design').click();
        await button('Try again').waitFor();
        assert.equal(await outline.locator('button').count(), 0);
        assert.equal(await jump.locator('option').count(), 0);
        assert.equal(await use.getAttribute('href'), null);
        await button('Try again').click();
        await use.waitFor();
        assert.equal(await jump.locator('option').count(), await blocks.count());
        await noWrites();
    });

    test('Page outline keeps keyboard navigation and the entire unsaved page on small and enlarged screens', async t => {
        const session = await open(t, {width: 390, seed: false});
        const {page, chooser, search, use, ready, editor, noWrites} = session;
        const {feature, jump, current, blocks} = controls(session);
        await feature.selectOption('faq');
        await search.fill('florist');
        await search.press('Enter');
        await use.waitFor();
        assert.match(await jump.locator('option:checked').textContent(), /FAQ/);
        await jump.focus();
        await jump.press('Home');
        await jump.press('End');
        assert.match(await jump.locator('option:checked').textContent(), /Contact/);
        assert.ok(await blocks.last().evaluate(el => el.getBoundingClientRect().top < el.ownerDocument.defaultView.innerHeight));
        for (const [width, height, scale] of [[320,568,1], [768,700,1], [320,700,2], [1152,800,2], [1440,900,1]]) {
            await page.setViewportSize({width,height});
            await page.evaluate(scale => document.documentElement.style.fontSize = scale * 100 + '%', scale);
            await page.emulateMedia({forcedColors: width === 1152 ? 'active' : 'none'});
            const active = await jump.isVisible() ? jump : current;
            await active.focus();
            assert.ok(await active.evaluate(el => el.matches(':focus') && el.clientHeight >= 40));
            assert.ok(await chooser.evaluate(el => el.scrollWidth <= el.clientWidth + 1), width + ' at ' + scale);
            assert.match(await current.textContent(), /Contact/);
        }
        const titles = await blocks.evaluateAll(nodes => nodes.map(node => node.querySelector('h1,h2').textContent));
        await use.press('Enter');
        await ready();
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const drafts = frame.locator('[data-canvas-block]');
        assert.deepEqual(await drafts.evaluateAll(nodes => nodes.map(n => n.querySelector('h1,h2').textContent)), titles);
        await noWrites();
    });
}
