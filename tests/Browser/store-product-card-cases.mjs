import assert from 'node:assert/strict';

const input = (page, key) => page.locator('[data-store-product-form] [name="' + key + '"]');
const detail = (page, key) => page.locator('[data-card-field="' + key + '"]');

export function registerProductCardCases({test, environment, fits, save, idle, until}) {
    for (const [width, theme] of [[320, 'dark'], [390, 'light'], [768, 'dark'], [1200, 'light'], [1440, 'dark']]) {
        test('Private product card follows the current form without saving at ' + width, async t => {
            const {page, requests, control, initial} = await environment(t, {width, theme});
            const card = page.locator('[data-product-card]');
            const summary = card.locator('summary');
            const interactions = [];
            page.on('request', request => interactions.push(request.url()));
            const desktop = width >= 1200;
            assert.equal(await card.evaluate(el => el.open), desktop);
            assert.ok((await input(page, 'name').boundingBox()).y < 850);
            if (!desktop) {
                await page.getByRole('button', {name: 'Review edits'}).press('Enter');
                assert.ok(await summary.evaluate(el => el.matches(':focus')));
            }
            assert.ok((await summary.boundingBox()).height <= 64);
            assert.ok((await summary.boundingBox()).height >= 44);
            const malicious = '<img src="https://example.invalid/x"> & テスト';
            const description = 'A single piece.\n' + 'Hand thrown. '.repeat(260);
            const sku = 'PRIVATE-123';
            await input(page, 'name').fill(malicious);
            await input(page, 'description').fill(description);
            await input(page, 'sku').fill(sku);
            await input(page, 'available').selectOption('0');
            assert.equal(await detail(page, 'name').textContent(), malicious);
            assert.equal(await detail(page, 'description').textContent(), description.trim());
            assert.equal(await detail(page, 'available').textContent(), 'Unavailable');
            assert.ok(!(await card.textContent()).includes(sku));
            assert.equal(await card.locator('img[src]').count(), 0);
            const expand = card.locator('[data-card-expand]');
            await expand.press('Enter');
            assert.equal(await expand.getAttribute('aria-expanded'), 'true');
            await fits(page);
            await expand.press('Enter');
            await input(page, 'description').fill('A small batch.');
            assert.ok(await expand.isHidden());

            for (const key of ['name', 'price', 'description', 'available']) {
                const trigger = detail(page, key);
                assert.ok((await trigger.boundingBox()).height >= 44, key);
                await trigger.press('Enter');
                assert.ok(await input(page, key).evaluate(el => el.matches(':focus')), key);
            }
            await detail(page, 'image_asset_id').press('Enter');
            assert.ok(await page.locator('[data-media-picker]').evaluate(el => el.matches(':focus')));
            await input(page, 'price').fill('99999999.99');
            await input(page, 'name').fill('M'.repeat(150));
            await input(page, 'description').fill('W'.repeat(4000));
            await fits(page);
            await summary.press('Enter');
            assert.equal(await card.locator('[data-card-amount]').textContent(), '$99999999.99');
            await fits(page);
            assert.deepEqual(requests, []);
            assert.deepEqual(interactions, []);
            const after = await control({op: 'state'});
            assert.deepEqual(after.products, initial.products);
            assert.equal(after.product_audits, initial.product_audits);
        });
    }

    test('Private product card shows exact USD and never rounds invalid or incomplete text', async t => {
        const {page, requests} = await environment(t, {width: 1440});
        for (const [value, display] of [
            ['0', '$0.00 USD'], ['0.01', '$0.01 USD'], [' 17.5 ', '$17.50 USD'],
            ['99999999.99', '$99999999.99 USD'], ['', 'Add a price'], ['0.', 'Check price'],
            ['01', 'Check price'], ['-9', 'Check price'], ['1e2', 'Check price'], ['10.009', 'Check price'],
            ['100000000', 'Check price'], ['1,200', 'Check price'], ['.50', 'Check price'],
        ]) {
            await input(page, 'price').fill(value);
            assert.equal(await detail(page, 'price').textContent(), display);
            assert.equal(await input(page, 'price').inputValue(), value);
        }
        assert.deepEqual(requests, []);
    });

    for (const width of [320, 390, 1440]) test('Private product card keeps newer edits through a second save click at ' + width, async t => {
        let release;
        const gate = new Promise(resolve => { release = resolve; });
        t.after(() => release());
        const {page, posts, control} = await environment(t, {width, intercept: async (route, response) => {
            await gate;
            return route.fulfill({response});
        }});
        await input(page, 'name').fill('First edition');
        await save(page);
        await until(() => posts.length === 1);
        await input(page, 'name').fill('  Second edition  ');
        await input(page, 'price').fill('34.9');
        release();
        await idle(page);
        assert.equal((await control({op: 'state'})).products[0].name, 'First edition');
        assert.equal(await detail(page, 'name').textContent(), 'Second edition');
        assert.equal(await detail(page, 'price').textContent(), '$34.90 USD');
        assert.equal(await page.locator('[data-store-product-form]').getAttribute('data-unsaved'), 'true');
        // Keep focus in Price until a single real click. Its blur fires
        // change, which can otherwise hide feedback and move Save between
        // pointerdown and pointerup, swallowing the second submission.
        assert.ok(await input(page, 'price').evaluate(el => el.matches(':focus')));
        if (width < 500) await page.evaluate(() => scrollTo(0, document.body.scrollHeight));
        await save(page);
        await idle(page);
        assert.equal(posts.length, 2);
        assert.equal(await input(page, 'name').inputValue(), 'Second edition');
        assert.equal(await detail(page, 'name').textContent(), (await control({op: 'state'})).products[0].name);
        assert.equal(await page.locator('[data-store-product-form]').getAttribute('data-unsaved'), 'false');
    });

    test('Native product editing keeps the saved preview link without exposing inactive local controls', async t => {
        const {page} = await environment(t, {javascript: false, width: 320});
        assert.ok(await page.locator('[data-product-card]').isHidden());
        assert.ok(await page.locator('[data-review-product]').isHidden());
        assert.ok(await page.getByRole('button', {name: 'Save draft', exact: true}).isEnabled());
        assert.ok(await page.getByRole('link', {name: 'Preview saved product (new tab)'}).isVisible());
        await fits(page);
    });
}
