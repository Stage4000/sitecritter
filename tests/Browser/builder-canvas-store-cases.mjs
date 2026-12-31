import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';

export function registerStoreDestinationCases({test, setup, origin, publicOrigin, base}) {
    // Read the actual owner responses and visitor page from a separate Store
    // fixture. Only the timing and order of delivery are controlled here.
    async function workspace(t, width) {
        const session = await setup(t, width);
        const {page, panel, press} = session;
        const data = JSON.parse(execFileSync('php', [
            fileURLToPath(new URL('builder-store-destinations-fixture.php', import.meta.url)),
        ], {encoding: 'utf8'}));
        const {url, products} = data.first.catalog;
        const reads = [];
        let respond = () => ({json: data.first});
        await page.route(origin + '/services/10/store/publication?for=builder-destinations', async route => {
            const request = route.request();
            reads.push([request.method(), request.headers().accept]);
            await route.fulfill(await respond());
        });
        const photo = products[0].photo;
        const image = {contentType: 'image/png', body: Buffer.from(data.photo, 'base64')};
        await page.route(origin + photo, route => route.fulfill(image));
        const store = panel.locator('[data-link-store]');
        const complete = () => panel.locator('[data-link-store][aria-busy=false]').waitFor();
        const browse = async () => {
            await press('Store');
            await complete();
        };
        const apply = panel.getByRole('button', {name: 'Apply link'});
        const search = store.getByRole('searchbox');
        return {...session, store, apply, search, data, url, photo, image, reads, complete, browse,
            answer(handler) { respond = handler; }};
    }

    async function checkRecovery(store, expected) {
        const title = store.locator('[data-store-title]');
        assert.match(await title.innerText(), expected);
        assert.ok(await title.evaluate(el => {
            const body = el.closest('.visual-link-body').getBoundingClientRect();
            const message = el.getBoundingClientRect();
            const retry = el.closest('[data-store-message]').querySelector('button').getBoundingClientRect();
            return message.top >= body.top - 1 && message.bottom <= body.bottom + 1 &&
                retry.top >= body.top - 1 && retry.bottom <= body.bottom + 1 && retry.height >= 44;
        }), 'the message and recovery button are inside the dialog scrollport');
    }

    test('Button destinations link to published Store products, list and catalog through save and checked release', async t => {
        const {page, editor, panel, store, apply, open, ready, browse, search, select, stack, writes, reads, data, url, photo, image} =
            await workspace(t, 1440);
        const original = await stack();
        const product = url + '/products/100';
        await open();
        assert.deepEqual(reads, []);
        await browse();
        assert.deepEqual(reads, [['GET', 'application/json']]);
        assert.doesNotMatch(await store.innerText(), /Pending name|19\.95|PRIVATE/);
        assert.match(await store.innerText(), /\$0\.00 USD/);
        assert.match(await store.innerText(), /\$99999999\.99 USD/);
        await search.fill('missing');
        assert.ok(await apply.isDisabled());
        await store.getByRole('button', {name: 'Clear search'}).press('Enter');
        assert.ok(await search.evaluate(el => el.matches(':focus')));
        await search.fill('bowl HAND');
        await search.press('ArrowDown');
        await page.keyboard.press('Space');
        const item = store.getByRole('radio', {name: /Handmade <bowl>/});
        assert.ok(await item.isChecked());
        await store.locator('summary').press('Enter');
        assert.equal(await store.locator('[data-store-address] span').innerText(), product);
        assert.deepEqual(await stack(), original);
        await apply.press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        assert.equal((await stack())[0].button.url, product);
        assert.equal(await editor.locator('[data-link-summary]').innerText(), 'Store · Handmade <bowl>');
        await editor.locator('[data-canvas-undo]').press('Enter');
        await ready();
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        await ready();
        await open();
        await browse();
        assert.ok(await item.isChecked());
        await store.getByRole('radio', {name: /Shopping list/}).check();
        await page.keyboard.press('Escape');
        assert.equal((await stack())[0].button.url, product);

        await select(2);
        await editor.getByText('Optional package link').click();
        await open();
        await browse();
        await store.getByRole('radio', {name: /Shopping list/}).check();
        await apply.click();
        await panel.waitFor({state: 'detached'});
        await ready();
        await select(3);
        await open();
        await browse();
        await store.getByRole('radio', {name: /Entire catalog/}).check();
        await apply.click();
        await panel.waitFor({state: 'detached'});
        await ready();
        assert.equal(reads.length, 7);
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').click();
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        assert.equal(writes().length, 1);
        await page.reload();
        await ready();
        const saved = await stack();
        assert.deepEqual([saved[0].button.url, saved[2].plans[0].button.url, saved[3].button.url], [product, url + '/list', url]);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).click();
        await page.getByRole('status').waitFor();
        await page.goto(publicOrigin + '/');
        for (const href of [product, url, url + '/list']) assert.equal(await page.locator('a[href="' + href + '"]').count(), 1);
        assert.equal(await page.locator('[data-link-store]').count(), 0);
        await page.route(new URL(photo, url).href, route => route.fulfill(image));
        await page.route(product, route => route.fulfill({contentType: 'text/html', body: data.product}));
        await page.locator('a[href="' + product + '"]').click();
        await page.waitForURL(product);
        assert.equal(await page.locator('h1').innerText(), 'Handmade <bowl>');
        assert.doesNotMatch(await page.locator('body').innerText(), /Pending name|19\.95|PRIVATE/);
    });

    test('Button destinations recheck the Store on Apply and recover from replacement, withdrawal and delay', async t => {
        const {page, panel, editor, store, apply, browse, complete, open, press, answer, data, stack, writes, url} =
            await workspace(t, 390);
        const original = await stack();
        await open();
        answer(() => ({json: data.empty}));
        await browse();
        assert.ok(await apply.isDisabled());
        const manage = store.locator('[data-store-manage]');
        assert.equal(await manage.getAttribute('href'), '/services/10/store/publication');
        assert.equal(await manage.getAttribute('target'), '_blank');
        answer(() => ({json: data.first}));
        await press('Refresh');
        await complete();
        await store.getByRole('radio', {name: /Handmade/}).tap();
        answer(() => ({json: data.second}));
        await apply.tap();
        await complete();
        assert.match(await store.innerText(), /Store changed/);
        assert.doesNotMatch(await store.innerText(), /Handmade/);
        assert.ok(await apply.isDisabled());
        assert.ok(await store.locator('h3').evaluate(el => document.activeElement === el));
        await store.getByRole('radio', {name: /Entire catalog/}).tap();
        answer(() => ({json: data.withdrawn}));
        await apply.tap();
        await complete();
        assert.equal(await store.locator('img').count(), 0);
        assert.match(await store.innerText(), /No published catalog/);
        await checkRecovery(store, /No published catalog/);
        assert.ok(await apply.isDisabled());
        answer(() => ({status: 503}));
        await press('Refresh');
        await complete();
        assert.match(await store.innerText(), /Store unavailable/);
        await checkRecovery(store, /Store unavailable/);
        answer(() => ({json: data.first}));
        await press('Try again');
        await complete();
        await store.getByRole('radio', {name: /Shopping list/}).tap();
        let release;
        const hold = new Promise(resolve => { release = resolve; });
        answer(() => hold);
        try {
            await apply.tap();
            await panel.locator('[aria-busy=true][data-link-store]').waitFor();
            await page.keyboard.press('Control+s');
            await press('Web');
            assert.ok(await store.isHidden());
        } finally { release({json: data.first}); }
        await panel.getByLabel('Web address or site path').fill('https://example.org/');
        await page.keyboard.press('Escape');
        assert.ok(await editor.locator('[data-edit-link]').evaluate(el => el.matches(':focus')));
        assert.deepEqual(await stack(), original);
        assert.notEqual(original[0].button.url, url);
        assert.deepEqual(writes(), []);
    });

    test('Button destinations reject mismatched or malformed Store choices before displaying images or applying a link', async t => {
        const {page, store, browse, complete, open, press, answer, data, stack, writes, url, apply} = await workspace(t, 768);
        const original = await stack();
        const {catalog} = data.first;
        const product = catalog.products[0];
        const response = fields => ({json: {...data.first, catalog: {...catalog, ...fields}}});
        const invalid = [
            {json: {...data.first, service: '11'}},
            {contentType: 'text/html', body: '<h1>Sign in</h1>'},
            response({url: url + '?q=draft'}),
            response({url: url.replace('https:', 'http:')}),
            response({url: url.replace('https://', 'https://user@')}),
            response({revision: 0}),
            response({products: [product, product]}),
            response({products: [{...product, id: 100}]}),
            response({products: [{...product, photo: 'https://foreign.invalid/cover.png'}]}),
            response({products: [{...product, photo: product.photo.replace('/media/', '/private/')}]}),
            response({products: [{...product, price: '4.000'}]}),
            response({products: Array.from({length: 51}, (_, i) => ({...product, id: String(i + 1)}))}),
        ];
        await open();
        for (const [i, result] of invalid.entries()) {
            answer(() => result);
            if (i === 0) await browse();
            else {
                await press('Try again');
                await complete();
            }
            assert.match(await store.innerText(), /Store unavailable/);
            assert.ok(await apply.isDisabled());
            assert.equal(await store.locator('img').count(), 0);
        }
        answer(() => ({json: data.first}));
        await press('Try again');
        await complete();
        await store.getByRole('radio', {name: /Handmade/}).check();
        answer(() => response({products: [{...product, price: '15.00'}]}));
        await apply.press('Enter');
        await complete();
        assert.match(await store.innerText(), /Store changed/);
        assert.match(await store.innerText(), /\$15\.00/);
        assert.ok(await apply.isDisabled());
        await page.keyboard.press('Escape');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Button destinations distinguish duplicate Store products at capacity with enlarged text and keyboard only', async t => {
        const {page, panel, search, store, browse, open, apply, answer, data, ready, stack, writes, url} = await workspace(t, 320);
        const products = Array.from({length: 50}, (_, i) => ({
            id: String(100 + i), name: i < 48 ? 'A'.repeat(150) : 'Weekend basket', price: '17.95', photo: null,
        }));
        const address = url.replace('/store/', ':443/store/');
        answer(() => ({json: {...data.first, catalog: {...data.first.catalog, url: address, products}}}));
        await open();
        await browse();
        assert.equal(await store.getByRole('radio').count(), 52);
        const chosen = store.getByRole('radio', {name: /Weekend basket.*#149/});
        await search.fill('basket');
        await search.press('Enter');
        await page.keyboard.press('ArrowDown');
        assert.ok(await chosen.isChecked());
        await search.fill('sold out');
        assert.ok(await apply.isDisabled(), 'a hidden result must not be applied');
        await search.fill('weekend');
        await search.press('ArrowDown');
        await page.keyboard.press('ArrowDown');
        assert.ok(await chosen.isChecked());
        for (const [width, height, zoom] of [[320, 640, 100], [640, 320, 200], [320, 640, 200], [768, 650, 150], [1200, 800, 100]]) {
            await page.setViewportSize({width, height});
            await page.emulateMedia({forcedColors: zoom === 200 ? 'active' : 'none'});
            await page.evaluate(n => document.documentElement.style.setProperty('font-size', n + '%', 'important'), zoom);
            assert.ok(await panel.evaluate(dialog => {
                const rect = dialog.querySelector('[data-link-apply]').getBoundingClientRect();
                return rect.height >= 44 && rect.top >= 0 && rect.bottom <= innerHeight && rect.right <= innerWidth
                    && [dialog, ...dialog.querySelectorAll('.visual-link-body, [data-store-items], footer')]
                        .every(el => el.scrollWidth <= el.clientWidth + 1);
            }), [width, height, zoom].join(' / '));
        }
        await chosen.press('Enter');
        await panel.waitFor({state: 'detached'});
        await ready();
        assert.equal((await stack())[0].button.url, address + '/products/149');
        assert.deepEqual(writes(), []);
    });
}
