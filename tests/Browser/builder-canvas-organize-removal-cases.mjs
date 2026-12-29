import assert from 'node:assert/strict';

export function registerRemovalCases({test, start, path, base, origin, publicOrigin, hero, paddle, draft, lodging, form}) {
    test('Organize removal reviews actual blocks in order, protects destinations and forms and cancels twice', async t => {
        const {page, panel, input, item, stack, original, list, opener} = await start(t);
        const review = item('review');
        assert.ok(await item('remove').isDisabled());
        await input(4).press('Space');
        await input(3).press('Space');
        await item('remove').press('Enter');
        assert.ok(await review.isVisible());
        assert.equal(await review.getByRole('checkbox').count(), 0);
        assert.match(await item('choices').textContent(), /Waterfront cabins.*#section-lodging.*Ask about dates.*Contact form/s);
        assert.ok(await item('confirm').isDisabled());
        await review.press('Escape');
        assert.ok(await item('remove').evaluate(button => button === document.activeElement));
        await input(2).press('Space');
        await input(0).press('Space');
        await item('remove').press('Enter');
        assert.deepEqual(await review.locator('bdi').allTextContents(), [hero, draft, lodging, form].map(b => b.heading));
        assert.equal(await item('tally').innerText(), '2 to remove · 3 blocks left');
        const keep = review.getByRole('checkbox', {name: /Winter rentals/});
        await keep.press('Space');
        assert.equal(await item('confirm').innerText(), 'Remove 1');
        await keep.press('Control+z');
        await keep.press('Control+s');
        assert.ok(!await keep.isChecked());
        await item('back').press('Enter');
        assert.equal(await list.locator('input:checked').count(), 4);
        assert.ok(await item('undo').isDisabled());
        await item('remove').press('Enter');
        assert.equal(await review.locator(':checked').count(), 2);
        await item('confirm').press('Enter');
        assert.deepEqual(await list.locator('strong').allTextContents(), [paddle, lodging, form].map(b => b.heading));
        assert.equal(await item('count').innerText(), 'Select all · 3 blocks');
        assert.ok(await input(0).evaluate(box => box === document.activeElement));
        assert.deepEqual(await stack(), original);
        await page.keyboard.press('Escape');
        assert.equal(await panel.count(), 0);
        assert.ok(await opener.isVisible());
        assert.deepEqual(await stack(), original);
    });

    test('Organize removal keeps unsaved originals through group undo, redo and individual Undo remove', async t => {
        const {page, panel, editor, input, item, verified, stack, ready, original, list} = await start(t);
        await input(1).press('Space');
        await input(2).press('Space');
        await item('remove').press('Enter');
        await item('confirm').press('Enter');
        await verified();
        assert.equal(await item('summary').innerText(), '2 removed');
        assert.ok(await input(1).evaluate(n => n === document.activeElement));
        await panel.press('Control+z');
        assert.equal(await list.locator('input:checked').count(), 2);
        assert.ok(await item('apply').isDisabled());
        await panel.press('Control+Shift+z');
        await verified();
        await item('apply').press('Enter');
        await ready();
        const remaining = [original[0], original[3], original[4]];
        assert.deepEqual(await stack(), remaining);
        assert.equal(await editor.locator('#visual-section').inputValue(), '1');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.ok(await page.locator('[data-undo-remove]').evaluate(button => button.hidden));
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), remaining);
        await page.keyboard.press('Escape');
        const recover = page.getByRole('button', {name: 'Undo remove', exact: true});
        await recover.press('Enter');
        assert.deepEqual(await stack(), [original[0], original[1], ...original.slice(3)]);
        await recover.press('Enter');
        assert.deepEqual(await stack(), original);
        assert.ok(!await recover.isVisible());
    });

    test('Organize removal refuses to leave a blank draft or an empty rendered page', async t => {
        const {item, input, stack, original} = await start(t, {blocks: [paddle, draft, {type: 'content'}]});
        await item('all').press('Space');
        await item('remove').press('Enter');
        assert.match(await item('warning').textContent(), /Keep at least one block/);
        assert.ok(await item('confirm').isDisabled());
        const chosen = item('choices').getByRole('checkbox');
        await chosen.nth(1).press('Space');
        assert.match(await item('warning').textContent(), /draft only/);
        assert.ok(await item('confirm').isDisabled());
        await chosen.nth(2).press('Space');
        await item('confirm').press('Enter');
        await item('note').filter({hasText: 'No blocks would be visible'}).waitFor();
        assert.ok(await item('apply').isDisabled());
        await item('undo').press('Enter');
        assert.equal(await item('list').locator('input:checked').count(), 3);
        assert.ok(await input(0).isChecked());
        assert.deepEqual(await stack(), original);
    });

    test('Organize removal drops only new copies and keeps previous removals out of the order summary', async t => {
        const {page, input, item, list, stack, original, verified, ready} = await start(t);
        await input(3).check();
        await item('copy').click();
        await item('remove').click();
        assert.equal(await item('review').getByRole('checkbox', {name: /Waterfront cabins.*Copy/}).count(), 1);
        await item('confirm').click();
        assert.ok(await item('apply').isDisabled());
        assert.equal(await list.locator('strong').count(), 5);
        await input(2).check();
        await item('remove').click();
        await item('confirm').click();
        await input(1).check();
        await item('copy').click();
        await verified();
        assert.equal(await item('summary').innerText(), '1 removed · 1 copy');
        await item('apply').click();
        await ready();
        assert.deepEqual(await stack(), [original[0], original[1], original[1], ...original.slice(3)]);
        await page.keyboard.press('Escape');
        const recover = page.locator('[data-undo-remove]');
        await recover.press('Enter');
        assert.deepEqual(await stack(), [...original.slice(0, 3), original[1], ...original.slice(3)]);
        assert.ok(!await recover.isVisible());
    });

    test('Organize removal rechecks selection against pending saves and stale page input at confirmation', async t => {
        const {page, item, input, stack, original, list} = await start(t);
        await input(1).check();
        await item('remove').press('Enter');
        const payload = page.locator('[data-stack-input]');
        await payload.evaluate(el => el.form.setAttribute('aria-busy', 'true'));
        await item('warning').filter({hasText: 'finish saving'}).waitFor();
        assert.ok(await item('confirm').isDisabled());
        await payload.evaluate(el => el.form.removeAttribute('aria-busy'));
        await item('review').locator('button[data-organize-confirm]:enabled').waitFor();
        const newer = structuredClone(original);
        newer[1].heading = 'Latest sunset paddle';
        await payload.evaluate((el, value) => { el.value = value; }, JSON.stringify(newer));
        await item('confirm').press('Enter');
        assert.match(await item('warning').textContent(), /page changed/);
        assert.ok(await item('review').isVisible());
        assert.ok(await item('confirm').isDisabled());
        assert.equal(await list.locator('input').count(), original.length);
        assert.deepEqual(await stack(), newer);
    });

    test('Organize removal keeps long lists keyboard reachable at 200% and preserves the last visible block', async t => {
        const title = 'Muelle · ' + 'A'.repeat(179);
        const blocks = Array.from({length: 30}, (_, i) => ({...paddle, heading: i ? 'Excursion ' + (i + 1) : title}));
        const {page, item, panel, original, input, verified, list, stack} = await start(t, {width: 390, blocks});
        await item('all').press('Space');
        await item('remove').press('Enter');
        const review = item('review');
        const boxes = review.getByRole('checkbox');
        assert.equal(await boxes.count(), 30);
        assert.equal(await review.locator('bdi').first().textContent(), title);
        assert.ok(await item('confirm').isDisabled());
        await boxes.first().press('Space');
        for (const [width,height,scale] of [[1440,900,1],[768,900,2],[320,620,1],[667,350,2],[320,620,2]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(size => { document.documentElement.style.fontSize = size + '%'; }, scale * 100);
            assert.deepEqual(await review.evaluate(root => [root, ...root.querySelectorAll('h2,p,label,button,div')]
                .filter(node => node.scrollWidth > node.clientWidth + 1)
                .map(node => node.tagName)), [], 'Review fits at ' + width + ' / ' + scale);
        }
        await boxes.first().focus();
        for (let i = 1; i < 30; i++) {
            await page.keyboard.press('Tab');
            assert.ok(await boxes.nth(i).evaluate(box => document.activeElement === box));
        }
        await page.keyboard.press('Tab');
        assert.ok(await item('back').evaluate(button => document.activeElement === button));
        await page.keyboard.press('Tab');
        assert.ok(await item('confirm').evaluate(button => {
            const rect = button.getBoundingClientRect();
            return document.activeElement === button && rect.top >= 0 && rect.bottom <= innerHeight;
        }));
        await page.keyboard.press('Enter');
        await verified();
        assert.equal(await item('summary').innerText(), '29 removed');
        assert.ok(await input(0).evaluate(box => document.activeElement === box));
        assert.equal(await list.locator('li').count(), 1);
        assert.deepEqual(await stack(), original);
        await panel.press('Control+z');
        assert.equal(await list.locator('input:checked').count(), 30);
        assert.ok(await item('apply').isDisabled());
    });

    test('Organize removal saves just the revised page and publishes only after checked approval', async t => {
        const {call, page, input, item, editor, original, stack, ready, verified} = await start(t, {
            width: 390,
            blocks: [hero, paddle, lodging, {type: 'content', heading: 'Not in this season'}, form],
            writes: [[path, 200], [base + '/releases', 200]],
        });
        await item('all').press('Space');
        await item('remove').press('Enter');
        const review = item('review');
        assert.equal(await review.getByRole('checkbox').count(), 3);
        await review.getByRole('checkbox', {name: /A weekend on the water/}).press('Space');
        assert.equal(await item('confirm').innerText(), 'Remove 2');
        await item('confirm').press('Enter');
        await verified();
        assert.equal(await item('summary').innerText(), '2 removed');
        assert.ok(await input(1).evaluate(box => document.activeElement === box));
        assert.deepEqual(await stack(), original);
        await item('apply').press('Enter');
        await ready();
        assert.deepEqual(await stack(), [original[0], original[2], original[4]]);
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-action]').press('Enter');
        await editor.locator('[data-release-state][data-confirmed]').waitFor();
        await editor.locator('[data-release-review]').press('Enter');
        await page.waitForURL(origin + base + '/releases');
        assert.equal((await call({path: base})).selectedId, null);
        const approval = page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
        assert.ok(!await approval.isChecked());
        await approval.press('Space');
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        await page.getByRole('status').waitFor();
        const response = await page.goto(publicOrigin + '/');
        assert.equal(response.status(), 200);
        const main = page.locator('main');
        assert.equal(await main.locator('h1').innerText(), hero.heading);
        assert.equal(await main.locator('a[href="#section-lodging"]').count(), 1);
        assert.equal(await main.locator('#section-lodging').count(), 1);
        assert.match(await main.innerText(), /Waterfront cabins/);
        assert.equal(await main.locator('#contact').getByRole('heading', {name: form.heading, exact: true}).count(), 1);
        assert.equal(await main.locator('#contact form[method="post"]').count(), 1);
        assert.equal(await main.locator('a[href="#contact"]').count(), 1);
        assert.doesNotMatch(await main.innerText(), /Sunset paddle|Meet at the boathouse|Not in this season/);
        assert.equal(await page.locator('[data-canvas-block], [data-picked], .organize-removal').count(), 0);
    });

    test('Organize matches acts once per matching block, keeps the filter on cancel and keeps normal Organize separate', async t => {
        const blocks = [
            hero, {...paddle, body: 'Afternoon kayak hire. Two kayaks available.'}, draft,
            {...lodging, items: [{heading: 'Quiet cove', body: 'Bring a kayak.'}]}, form,
            {...draft, body: 'Ask about a kayak in January.'},
        ];
        const {page, editor, item, panel, list, stack, input, opener, original, verified, ready} = await start(t, {width: 390, blocks});
        await panel.press('Escape');
        const search = editor.locator('[data-layer-search]');
        const group = editor.getByRole('button', {name: 'Organize matches'});
        assert.ok(!await group.isVisible());
        await search.fill('not a section');
        assert.ok(!await group.isVisible());
        await search.fill('KAYAK');
        assert.equal(await editor.locator('[data-layer-count]').textContent(), '4 of 6 blocks');
        assert.ok(await group.isVisible());
        await search.press('Control+Enter');
        await panel.waitFor();
        assert.equal(await list.locator('li').count(), 6);
        assert.equal(await list.locator('input:checked').count(), 4);
        for (const i of [0, 1, 3, 5]) assert.ok(await input(i).isChecked(), 'Original position ' + i);
        assert.ok(await input(0).evaluate(box => document.activeElement === box));
        await panel.press('Escape');
        assert.equal(await search.inputValue(), 'KAYAK');
        await opener.press('Enter');
        assert.equal(await list.locator('input:checked').count(), 0);
        await panel.press('Escape');
        await search.fill('kayak in January');
        await group.press('Enter');
        assert.ok(await input(5).evaluate(box => box.checked && document.activeElement === box));
        await item('visibility').press('Enter');
        await verified();
        assert.equal(await item('summary').textContent(), '1 included');
        assert.deepEqual(await stack(), original);
        await item('apply').press('Enter');
        await ready();
        const expected = structuredClone(original);
        delete expected[5].draft_only;
        assert.deepEqual(await stack(), expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        assert.ok(await page.locator('dialog.organize-removal').count() === 0);
    });

    test('Organize matches rechecks changed search results before selecting rows', async t => {
        const {editor, panel, input, stack, original} = await start(t);
        await panel.press('Escape');
        const search = editor.locator('[data-layer-search]');
        const matches = editor.locator('[data-organize-matches]');
        await search.fill('sunset');
        await search.evaluate(el => { el.value = 'waterfront'; });
        await matches.press('Enter');
        assert.equal(await panel.count(), 0);
        assert.ok(await search.evaluate(el => document.activeElement === el));
        assert.match(await editor.locator('[data-layer-feedback]').textContent(), /results changed/);
        await matches.press('Enter');
        assert.ok(await input(3).evaluate(box => box.checked && document.activeElement === box));
        assert.ok(!await input(1).isChecked());
        await panel.press('Escape');
        assert.deepEqual(await stack(), original);
    });
}
