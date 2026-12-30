import assert from 'node:assert/strict';
import {test} from 'node:test';

const body = result => Buffer.from(result.bodyBase64, 'base64').toString();
const addresses = links => links.evaluateAll(list => list.map(link => link.getAttribute('href')));

function unchanged(before, result) {
    assert.deepEqual(result.pages, before.pages);
    assert.equal(result.audits, before.audits);
    assert.equal(result.releaseCount, before.releaseCount);
    assert.equal(result.selectedId, before.selectedId);
}

async function loaded(photo) {
    // Lazy images outside a narrow viewport may defer decoding until scrolled.
    await photo.scrollIntoViewIfNeeded();
    const handle = await photo.elementHandle();
    const frame = await handle.ownerFrame();
    await frame.waitForFunction(image => image.complete, handle, {polling: 50});
    assert.ok(await photo.evaluate(image => image.naturalWidth > 0));
}

async function post(page, button, expected = 200) {
    const [response] = await Promise.all([
        page.waitForNavigation({waitUntil: 'domcontentloaded'}), button.press('Enter'),
    ]);
    assert.equal(response.request().method(), 'POST');
    assert.equal(response.status(), expected);
    assert.match(response.headers()['cache-control'], /no-store/);
}

export function registerStarterReviewCases({environment, origin, base, open, checkFit}) {
    const start = async (env, both = true) => {
        const {page} = env;
        const {before, chooser, path} = await open(env);
        await chooser.getByRole('checkbox', {name: /^Menu/}).press('Space');
        if (both) await chooser.getByRole('checkbox', {name: /^Reservations/}).press('Space');
        await post(page, chooser.getByRole('button', {name: /Review pages/}));
        const form = chooser.locator('[data-review]');
        await form.waitFor();
        return {
            before, path, form,
            frame: form.frameLocator('.sr-window iframe'),
            button: name => form.getByRole('button', {name, exact: typeof name === 'string'}),
        };
    };

    for (const [width, js] of [[320, false], [1440, true]]) {
        test('Starter review updates related links and publishes exactly the proposed pages at ' + width + 'px', async t => {
            const env = await environment(t, width, js ? 'light' : 'dark', js);
            const {page, fixture, posts} = env;
            const {form, before, button, frame} = await start(env);
            const details = form.locator('.sr-details').last();
            await details.locator('summary').press('Enter');
            const heading = 'Dinner under the trees';
            const introduction = 'Join us on the patio.\nOur kitchen will confirm by email.';
            const subtitle = 'Reservations · Friday and Saturday';
            const label = 'Ask about the patio';
            await details.getByLabel('Opening heading for Reservations').fill(heading);
            await details.getByLabel('Opening subheading for Reservations').fill(subtitle);
            await details.getByLabel('Opening button text for Reservations').fill(label);
            await details.getByLabel('Introduction for Reservations').fill(introduction);
            await details.getByLabel('Page title').fill('Supper & conversation');
            await details.getByLabel('Page address').fill('/club');
            await checkFit(page);
            if (js) {
                await button('Review changes').waitFor();
                await form.getByText(/edits aren’t in this preview/).waitFor();
                assert.ok(await button('Expand').isHidden());
                await post(page, button('Preview changes'));
                assert.equal(new URL(page.url()).hash, '#sr-preview');
            } else {
                await post(page, button(/^Update review for Reservations/));
            }
            await form.getByText(/Review updated/).waitFor();
            assert.equal(await form.locator('[data-now]').textContent(), 'Supper & conversation');
            await frame.getByText(heading, {exact: true}).first().waitFor({state: 'attached'});
            await frame.getByText(subtitle, {exact: true}).waitFor({state: 'attached'});
            assert.equal(await frame.locator('.hero a').getAttribute('href'), '#contact');
            assert.equal((await frame.locator('.hero a').textContent()).trim(), label);
            const previous = button('Previous page');
            if (js) await previous.press('Enter');
            else await post(page, previous);
            await form.locator('[data-now]').filter({hasText: /^Menu$/}).waitFor();
            await frame.locator('body[inert]').waitFor({state: 'attached'});
            const iframe = form.locator('.sr-window iframe');
            assert.equal(await iframe.getAttribute('sandbox'), '');
            assert.equal(await iframe.getAttribute('referrerpolicy'), 'no-referrer');
            assert.deepEqual(await frame.locator('header nav a').allTextContents(),
                ['Synthetic Site', 'Home', 'Contact', 'Menu', 'Supper & conversation']);
            assert.deepEqual(await addresses(frame.locator('main a')), ['/club', '/club']);
            const previewPhoto = frame.locator('main img').first();
            await loaded(previewPhoto);
            assert.ok(await previewPhoto.evaluate(image => image.src.startsWith('data:image/webp;base64,')));
            const alt = await previewPhoto.getAttribute('alt');
            assert.ok(alt);
            await checkFit(page);
            for (const entry of posts) unchanged(before, entry);
            await button('Add 2 drafts and edit').press('Enter');
            await page.waitForURL(new RegExp(base + '/pages/[0-9]+#design$'));
            const saved = await fixture({path: base});
            assert.equal(saved.pages.length, before.pages.length + 2);
            assert.equal(saved.selectedId, before.selectedId);
            for (const item of before.pages) assert.deepEqual(saved.pages.find(p => p.id === item.id), item);
            const menu = saved.pages.find(p => p.slug === '/menu');
            assert.equal(menu.id, Number(new URL(page.url()).pathname.split('/').pop()));
            assert.equal(JSON.parse(menu.current_content_json).sections[0].button.url, '/club');
            const booking = saved.pages.find(p => p.slug === '/club');
            assert.equal(booking.title, 'Supper & conversation');
            const opening = JSON.parse(booking.current_content_json).sections[0];
            assert.equal(opening.heading, heading);
            assert.equal(opening.body, introduction);
            assert.equal(opening.subheading, subtitle);
            assert.deepEqual(opening.button, {label, url: '#contact'});
            assert.equal((await fixture({public: true, path: '/menu'})).status, 404);

            await page.goto(origin + base + '/releases');
            const consent = page.getByLabel('I approve selecting this reviewed release.');
            assert.equal(await consent.isChecked(), false);
            await consent.press('Space');
            await post(page, page.getByRole('button', {name: 'Publish checked release'}));
            assert.ok(posts.at(-1).selectedId);
            const canonical = await fixture({public: true, path: '/menu'});
            assert.equal(canonical.status, 308);
            const visitor = 'https://site.customer-1.invalid';
            assert.equal(canonical.headers.Location, visitor + '/menu/');
            const live = await fixture({public: true, path: '/menu/'});
            assert.equal(live.status, 200);
            assert.doesNotMatch(body(live), /\/reservations|revise_slug|sr-preview|data:image\/webp/i);
            assert.match(body(live), /Supper &amp; conversation/);
            assert.equal((body(live).match(/href="\/club"/g) || []).length, 2);
            assert.equal((body(live).match(/href="\/club\/"/g) || []).length, 1);
            const club = await fixture({public: true, path: '/club/'});
            assert.equal(club.status, 200);
            assert.match(body(club), /href="\/menu"/);
            assert.equal((await fixture({public: true, path: '/reservations'})).status, 404);
            // Serve the real checked documents and frozen images in a browser
            // without carrying the owner's session into the visitor requests.
            await page.route(visitor + '/**', async route => {
                const request = route.request();
                const url = new URL(request.url());
                assert.equal(request.method(), 'GET');
                const response = await fixture({public: true, path: url.pathname});
                if (response.status === 308) {
                    assert.equal(response.headers.Location, visitor + '/club/');
                    return route.fulfill({status: 200, headers: {refresh: '0; url=' + response.headers.Location}, body: ''});
                }
                await route.fulfill({status: response.status, headers: response.headers, body: Buffer.from(response.bodyBase64, 'base64')});
            });
            await page.goto(canonical.headers.Location);
            const photo = page.locator('main img').first();
            await loaded(photo);
            assert.equal(await photo.getAttribute('alt'), alt);
            assert.match(await photo.getAttribute('src'), /^\/media\/[a-f0-9]{64}\.webp$/);
            await page.getByRole('link', {name: 'Ask for a table', exact: true}).press('Enter');
            await page.waitForURL(visitor + '/club/');
            await page.getByRole('heading', {name: heading, exact: true}).waitFor();
            await page.getByText('Join us on the patio.', {exact: false}).first().waitFor();
            assert.doesNotMatch(body(club), /Start with a day and a time/);
            await page.getByText(subtitle, {exact: true}).waitFor();
            const action = page.getByRole('link', {name: label, exact: true});
            assert.equal(await action.getAttribute('href'), '#contact');
            await action.press('Enter');
            await page.waitForURL(visitor + '/club/#contact');
            await page.locator('#contact form').waitFor();
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        });
    }

    test('Starter review repairs both omitted buttons, includes the page and rechecks pending edits before Add', async t => {
        const env = await environment(t, 390, 'dark', false);
        const {fixture, page, posts} = env;
        const {before, form, frame, button} = await start(env, false);
        await form.getByText('2 buttons need a destination').waitFor();
        await checkFit(page);
        await form.getByLabel('Saved page for Reservations').selectOption('/contact');
        await post(page, button('Update links for Reservations'));
        assert.deepEqual(await addresses(frame.locator('main a')), ['/contact', '/contact']);
        assert.equal(await form.locator('.sr-warning').count(), 0);
        const connection = form.locator('.sr-connect');
        await connection.locator('summary').press('Enter');
        await post(page, button(/Include Reservations in review/));
        assert.equal(await form.locator('[data-now]').textContent(), 'Reservations');
        assert.equal(await form.locator('.sr-connect').count(), 0);
        const edit = form.locator('.sr-details').last();
        await edit.locator('summary').press('Enter');
        const address = edit.getByLabel('Page address');
        await address.fill('/terrace');
        await post(page, address);
        await form.getByText(/Review your changes before adding/).waitFor();
        assert.deepEqual(await addresses(frame.locator('main a')), ['/terrace', '/terrace']);
        await edit.locator('summary').press('Enter');
        await address.fill('/reserved');
        const add = button('Add 2 drafts and edit');
        await post(page, add);
        await form.getByText(/Review your changes before adding/).waitFor();
        assert.deepEqual(await addresses(frame.locator('main a')), ['/reserved', '/reserved']);
        for (const item of posts) unchanged(before, item);
        await add.press('Enter');
        await page.waitForURL(new RegExp(base + '/pages/[0-9]+#design$'));
        const saved = await fixture({path: base});
        assert.equal(saved.pages.length, before.pages.length + 2);
        assert.ok(saved.pages.find(p => p.slug === '/reserved'));
        assert.deepEqual(saved.pages.find(p => p.slug === '/contact'), before.pages.find(p => p.slug === '/contact'));
    });

    test('Starter review switches by keyboard and recovers from failed or superseded previews', async t => {
        const env = await environment(t, 768, 'dark');
        const {page, posts} = env;
        const {before, path, form, button, frame} = await start(env);
        const screen = form.locator('[data-now]');
        const active = async text => {
            await form.locator('[data-now]').filter({hasText: text}).waitFor();
            assert.equal(await screen.textContent(), text);
            assert.equal(await form.locator('[data-page][aria-pressed=true] [data-title]').textContent(), text);
        };
        const history = await page.evaluate(() => window.history.length);
        const follow = button('Preview Reservations from Ask for a table');
        await page.route(origin + path, route => route.fulfill({status: 503, body: 'Unavailable'}), {times: 1});
        await follow.press('Enter');
        await form.getByRole('alert').filter({hasText: /previous preview/}).waitFor();
        await active('Menu');
        await checkFit(page);
        await button('Try again').press('Enter');
        await active('Reservations');
        assert.equal(await form.locator('[data-index]').textContent(), '2');
        const result = posts.at(-1);
        assert.match(result.headers['Content-Type'], /application\/json/);
        assert.match(result.headers['Cache-Control'], /no-store/);
        const data = JSON.parse(body(result));
        assert.equal(data.version, result.form.version);
        assert.ok(!body(result).includes(result.form._csrf));
        assert.deepEqual(await addresses(frame.locator('main a')), ['#contact', '/menu']);

        const expand = button('Expand');
        await expand.press('Enter');
        const dialog = form.getByRole('dialog', {name: 'Reservations'});
        await dialog.waitFor();
        assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), '');
        await dialog.getByRole('button', {name: 'Phone'}).press('Enter');
        assert.equal((await dialog.locator('iframe').boundingBox()).width, 390);
        await dialog.getByRole('button', {name: 'Full width'}).press('Enter');
        assert.ok((await dialog.locator('iframe').boundingBox()).width > 390);
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await expand.evaluate(el => el === document.activeElement));

        let unlock;
        const gate = new Promise(resolve => { unlock = resolve; });
        const held = page.waitForRequest(request => request.url() === origin + path && request.method() === 'POST');
        await page.route(origin + path, async route => {
            await gate;
            await route.fulfill({contentType: 'application/json', body: JSON.stringify(data)});
        }, {times: 1});
        try {
            await button('Next page').press('Enter');
            await held;
            await form.locator('#sr-preview[aria-busy=true]').waitFor();
            assert.ok(await expand.isDisabled());
            await form.locator('[data-page][aria-pressed=true]').press('Enter');
            await form.locator('#sr-preview[aria-busy]').waitFor({state: 'detached'});
        } finally {
            unlock();
        }
        await button('Next page').press('Enter');
        await active('Menu');
        assert.equal(await page.evaluate(() => window.history.length), history);
        assert.equal(page.url(), origin + path);
        for (const item of posts) unchanged(before, item);
    });

    test('Starter review keeps unsaved translated labels through correction and refuses unreviewed copy', async t => {
        const env = await environment(t, 320, 'dark');
        const {fixture, page} = env;
        const {before, form, path, frame, button} = await start(env);
        const details = form.locator('.sr-details').first();
        await details.locator('summary').press('Enter');
        const label = details.getByLabel('Opening button text for Menu');
        const valid = '春'.repeat(40);
        await label.fill(valid + '茶');
        const size = details.locator('small').filter({hasText: /123 of 120 bytes/});
        await size.waitFor();
        const subtitle = 'Choix <saison> & thé';
        await details.getByLabel('Opening subheading for Menu').fill(subtitle);
        await post(page, button('Update review for Menu'), 422);
        const retained = page.getByLabel('Opening button text for Menu');
        assert.equal(await retained.getAttribute('aria-invalid'), 'true');
        assert.equal(await retained.inputValue(), valid + '茶');
        assert.equal(await page.getByLabel('Opening subheading for Menu').inputValue(), subtitle);
        await page.getByRole('alert').getByRole('link').press('Enter');
        assert.ok(await retained.evaluate(el => document.activeElement === el));
        await retained.fill(valid);
        await retained.locator('..').getByText(/120 of 120 bytes/).waitFor();
        await post(page, page.getByRole('button', {name: /Review pages/}));
        await frame.getByText(subtitle, {exact: true}).waitFor({state: 'attached'});
        assert.equal(await frame.locator('saison').count(), 0);
        assert.equal((await frame.locator('.hero a').textContent()).trim(), valid);
        assert.equal(await frame.locator('.hero a').getAttribute('href'), '/reservations');
        const formData = await form.evaluate(node => Object.fromEntries(new FormData(node)));
        const prior = JSON.parse(formData.review_copy);
        const key = Object.keys(prior).find(name => prior[name] === valid);
        assert.ok(key.startsWith('button_'));
        for (const [patch, status] of [
            [{review_copy: 'not JSON'}, 422],
            [{review_copy: '{"slug_1":"/foreign"}'}, 422],
            [{review_copy: JSON.stringify({[key]: ['wrong shape']})}, 422],
            [{[key]: valid}, 422],
            [{review_copy: JSON.stringify({...prior, [key]: 'Later'}), ['revise_' + key]: 'Later'}, 409],
        ]) {
            const result = await fixture({method: 'POST', path, form: {...formData, ...patch, action: 'add'}});
            assert.equal(result.status, status);
            unchanged(before, result);
        }
        await checkFit(page);
        unchanged(before, await fixture({path: base}));
    });

    test('Starter review keeps all fields in a hundred-page design within the native submission budget', async t => {
        const env = await environment(t, 1440);
        const {page, fixture} = env;
        const {before, chooser, path} = await open(env);
        await fixture({control: 'large_design', path});
        await page.goto(origin + path);
        await chooser.getByRole('button', {name: 'Select all'}).press('Enter');
        await post(page, chooser.getByRole('button', {name: /Review pages/}));
        const form = chooser.locator('[data-review]');
        assert.equal(await form.locator('[data-page]').count(), 100);
        const total = await form.evaluate(node => [...new FormData(node)].length);
        assert.ok(total + 1 <= 1000, total + ' fields plus the submit button');
        const last = form.locator('.sr-details').last();
        await last.locator('summary').press('Enter');
        await last.getByLabel(/Opening button text/).fill('Final workshop');
        await post(page, last.getByRole('button', {name: /Update review/}));
        await form.frameLocator('.sr-window iframe').getByText('Final workshop', {exact: true}).waitFor({state: 'attached'});
        assert.equal(await form.locator('[data-page]').count(), 100);
        unchanged(before, await fixture({path: base}));
    });

    test('Starter review protects proposed content and leaves invalid changes repairable', async t => {
        const env = await environment(t, 390);
        const {fixture, page} = env;
        const {path, before, form, button} = await start(env);
        const first = await form.locator('[data-page]').first().getAttribute('data-page');
        const proposal = await form.evaluate(node => Object.fromEntries(new FormData(node)));
        const headers = {HTTP_X_REQUESTED_WITH: 'StarterPreview'};
        const preview = 'preview:' + first;
        for (const [actor, patch, status] of [
            [1, {_csrf: ''}, 403], [2, {}, 404], [3, {}, 404],
            [1, {version: ''}, 409], [1, {design_version: ''}, 409], [1, {action: 'preview:9999999'}, 422],
            [1, {action: 'include:' + first}, 422], [1, {action: 'update:9999999'}, 422],
            [1, {action: 'add', ['revise_slug_' + first]: ['/unexpected']}, 422],
        ]) {
            const denied = await fixture({path, actor, method: 'POST', headers, form: {...proposal, action: preview, ...patch}});
            assert.equal(denied.status, status);
            assert.match(denied.headers['Cache-Control'], /no-store/);
            assert.doesNotMatch(body(denied), /"html":|data:image\/webp;base64/);
            if (actor !== 1) assert.doesNotMatch(body(denied), /Synthetic Site|Restaurant and Cafe|Supper club/i);
            unchanged(before, denied);
        }
        const card = form.locator('.sr-details').first();
        await card.locator('summary').press('Enter');
        const revised = 'An evening at the café';
        await card.getByLabel('Opening heading for Menu').fill(revised);
        await card.getByLabel('Page title').fill('Weekend guests');
        await card.getByLabel('Page address').fill('/contact');
        await post(page, button('Update review for Menu'), 422);
        assert.equal(await page.getByLabel('Page title for Menu').inputValue(), 'Weekend guests');
        assert.equal(await page.getByLabel('Opening heading for Menu').inputValue(), revised);
        const address = page.getByLabel('Page address for Menu');
        assert.equal(await address.getAttribute('aria-invalid'), 'true');
        await address.fill('/saturday');
        await post(page, page.getByRole('button', {name: /Review pages/}));
        await form.getByText('Weekend guests', {exact: true}).first().waitFor();
        assert.equal(await form.locator('.sr-follow').last().textContent().then(t => t.trim()), '/saturday');

        const newer = await fixture({path: base + '/pages', method: 'POST', actor: 1,
            form: {_csrf: proposal._csrf, title: 'New page', slug: '/new-page', content_mode: 'blocks',
                block_stack_json: JSON.stringify([{type: 'content', heading: 'Other tab', body: 'Existing work.'}])}});
        assert.equal(newer.pages.length, before.pages.length + 1);
        await button('Next page').press('Enter');
        await form.getByText(/These pages changed/).waitFor();
        assert.ok(await button('Try again').isHidden());
        assert.equal(await form.locator('[data-now]').textContent(), 'Weekend guests');
        await card.locator('summary').press('Enter');
        await card.getByLabel('Opening heading for Menu').fill('Keep this unsaved edit');
        await post(page, button('Update review for Weekend guests'), 409);
        assert.equal(await page.getByLabel('Opening heading for Menu').inputValue(), 'Keep this unsaved edit');
        assert.equal(await page.getByLabel('Page address for Menu').inputValue(), '/saturday');
        unchanged(newer, await fixture({path: base}));
    });
}
