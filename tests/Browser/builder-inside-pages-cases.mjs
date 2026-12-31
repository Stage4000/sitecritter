import assert from 'node:assert/strict';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerInsidePagesCases({test, fixture, mount, origin, publicOrigin, base}) {
    async function fit(page, root) {
        const width = page.viewportSize().width;
        assert.deepEqual(await root.evaluate((el, max) => {
            const bounds = el.getBoundingClientRect();
            return [bounds.left >= -1, bounds.right <= max + 1, el.scrollWidth <= el.clientWidth + 1];
        }, width), [true, true, true]);
    }

    async function editHeading(editor, value) {
        const host = editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible');
        await host.waitFor();
        assert.equal(await host.getAttribute('sandbox'), 'allow-same-origin');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const controls = editor.getByRole('group', {name: 'Block preview controls'});
        // In engines that suppress parent listeners in a scriptless frame, the editor
        // explicitly directs the author to settings. Exercise that path only there.
        if (await controls.isVisible()) {
            assert.equal(await host.getAttribute('title'), 'Block preview');
            assert.match(await editor.locator('[data-canvas-status]').textContent(), /Preview only/);
            await controls.getByRole('button', {name: /Edit Hero in settings/}).press('Enter');
            const field = editor.locator('.studio-heading-field input');
            assert.ok(await field.evaluate(el => el === document.activeElement));
            await field.fill(value);
        } else {
            await frame.locator('h1').click();
            const input = frame.locator('[data-canvas-text]');
            await input.fill(value);
            await input.press('Enter');
        }
        await frame.getByRole('heading', {name: value, exact: true, level: 1}).waitFor();
        await host.waitFor();
    }

    test('Inside pages offer native previews, keep the original Contact page and reject mixed sources', async t => {
        const call = fixture(t);
        const before = await call({path: base});
        const {context, requests, unexpected} = await mount(t, call, {width: 320, js: false});
        const page = await context.newPage();
        page.setDefaultTimeout(7500);
        await page.goto(origin + base);
        const shelf = page.locator('.inside-pages');
        await shelf.locator('summary').press('Space');
        const starts = shelf.getByRole('link', {name: /^Start /});
        const pages = {
            about: 'About', services: 'Services', project: 'Project', contact: 'Contact',
            workshops: 'Workshops', orders: 'Group orders', visit: 'First visit', trade: 'Trade',
        };
        assert.deepEqual(await starts.allTextContents(), Object.values(pages).map(title => 'Start ' + title));
        for (const size of [100, 200]) {
            await page.evaluate(size => document.documentElement.style.fontSize = size + '%', size);
            await fit(page, shelf);
            for (const action of await starts.all()) {
                await fit(page, action);
                assert.ok((await action.boundingBox()).height >= 44);
            }
        }
        for (const [index, [suffix, title]] of Object.entries(pages).entries()) {
            const key = 'inside-' + suffix;
            const url = base + '/pages/create?design=' + key;
            assert.equal(await starts.nth(index).getAttribute('href'), url + '#design');
            const preview = shelf.getByRole('link', {name: 'Preview ' + title + ' in a new tab'});
            assert.equal(await preview.getAttribute('href'), url + '&design_preview=1');
            const [tab] = await Promise.all([context.waitForEvent('page'), preview.press('Enter')]);
            await tab.waitForURL(origin + url + '&design_preview=1');
            await tab.getByText('Sending is off in preview.', {exact: true}).waitFor();
            assert.equal(await tab.locator('h1').count(), 1);
            assert.equal(await tab.locator('form,script').count(), 0);
            for (const width of [320, 768, 1200]) {
                await tab.setViewportSize({width, height: 860});
                for (const size of [100, 200]) {
                    await tab.evaluate(size => document.documentElement.style.fontSize = size + '%', size);
                    await fit(tab, tab.locator('html'));
                    for (const section of await tab.locator('[data-builder-block]').all()) await fit(tab, section);
                }
            }
            await tab.close();
        }
        await shelf.getByRole('link', {name: 'Start Contact', exact: true}).press('Enter');
        await page.waitForURL(origin + base + '/pages/create?design=inside-contact#design');
        assert.equal(await page.locator('#builder-page-slug').inputValue(), '/contact-2');
        assert.equal(await page.locator('#builder-page-title').inputValue(), 'Project inquiry');
        assert.equal(requests.filter(r => r.method === 'POST').length, 0);
        assert.deepEqual(unexpected, []);
        for (const extra of [{copy_page_id: '1'}, {template_page_id: '2'}, {design_style: 'ink'},
            {design_sections: 'flowers.hero,flowers.form'}, {design: ['inside-about']}]) {
            const result = await call({path: base + '/pages/create', query: {design: 'inside-about', design_preview: '1', ...extra}});
            assert.equal(result.status, 404);
            assert.equal(result.headers['Cache-Control'], 'private, no-store');
            assert.match(result.headers['Content-Security-Policy'], /form-action 'none'/);
        }
        assert.equal((await call({path: base})).audits, before.audits);
        await call({path: base, control: 'empty_pages'});
        await page.goto(origin + base);
        assert.equal(await page.locator('.inside-pages').count(), 0);
    });

    const examples = [
        {
            name: 'Inside pages preserve pending edits and carry an edited service from the Pages drawer to a private inquiry',
            key: 'services', label: 'Services', slug: '/services/',
            sample: 'From a single bed to a whole garden.', title: 'A garden for all seasons',
            action: 'Describe your project', choice: 'A planting plan', message: 'A shaded balcony for herbs.',
        },
        {
            key: 'workshops', label: 'Workshops', slug: '/workshops/',
            sample: 'A handful of spring', title: 'Ribbons and ranunculus',
            action: 'Ask about the next class', choice: 'A private group', message: 'Would six friends fit at the bench?',
        },
        {
            key: 'orders', label: 'Group orders', slug: '/group-orders/',
            sample: 'Pass the pastry box.', title: 'Loaves for the whole table',
            action: 'Plan a pickup', choice: 'Bread', message: 'Could I collect sourdough for twelve?',
        },
        {
            key: 'visit', label: 'First visit', slug: '/first-visit/',
            sample: 'Find your mat.', title: 'A morning at the studio',
            action: 'Ask a question', choice: 'Finding the room', message: 'Which entrance is closest to the station?',
        },
        {
            key: 'trade', label: 'Trade', slug: '/trade/',
            sample: 'From wheel to shelf', title: 'Cobalt on porcelain',
            action: 'Share a trade brief', choice: 'Restaurant or café', message: 'Can you make a stack of eight bowls?',
        },
    ];
    for (const example of examples) {
        test(example.name ?? 'Inside pages carry ' + example.label + ' from an edited draft to a private inquiry',
            t => publishExample(t, example));
    }

    async function publishExample(t, {key, label, slug, sample, title, action, choice, message}) {
        const call = fixture(t);
        const {context, unexpected} = await mount(t, call, {width: 1440, js: true, dark: true});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        await page.goto(origin + base + '/pages/1#design');
        const editor = page.locator('.visual-editor[open]');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const heading = frame.locator('h1');
        await ready();
        const original = await heading.textContent();
        await editHeading(editor, 'My unfinished homepage');
        await editor.locator('[data-canvas-pages]:visible').press('Enter');
        const shelf = editor.locator('#visual-pages .inside-pages');
        const start = shelf.getByRole('link', {name: 'Start ' + label, exact: true});
        await shelf.locator('summary').press('Enter');
        assert.equal(await start.getAttribute('target'), '_blank');
        assert.equal(await start.getAttribute('aria-describedby'), 'visual-pages-note');
        for (const width of [320, 390, 768, 1440]) {
            await page.setViewportSize({width, height: 840});
            await start.focus();
            await fit(page, shelf);
            await fit(page, start);
        }
        const [draft] = await Promise.all([context.waitForEvent('page'), start.press('Enter')]);
        draft.setDefaultTimeout(8000);
        await draft.waitForURL(origin + base + '/pages/create?design=inside-' + key + '#design');
        assert.equal(await draft.evaluate(() => window.opener), null);
        await editor.locator('[data-close-pages]').press('Enter');
        assert.equal(await heading.textContent(), 'My unfinished homepage');
        const studio = draft.locator('.visual-editor[open]');
        const canvas = studio.frameLocator('[data-canvas-preview] iframe:visible');
        const rendered = text => canvas.getByRole('heading', {level: 1, name: text, exact: true}).waitFor();
        await rendered(sample);
        const open = studio.locator('[data-sample-open="stage"]');
        await open.press('Enter');
        const dialog = studio.locator('.sample-review[open]');
        await dialog.locator('[data-sample-frame][aria-busy=false] iframe:visible').waitFor();
        assert.equal(await dialog.getByLabel('Heading', {exact: true}).inputValue(), sample);
        assert.equal(await dialog.locator('[data-sample-block] option').count(), 4);
        await dialog.locator('[data-sample-close]').press('Enter');
        await dialog.waitFor({state: 'detached'});
        await editHeading(studio, title);
        await studio.locator('[data-canvas-undo]').press('Enter');
        await rendered(sample);
        await studio.locator('[data-canvas-redo]').press('Enter');
        await rendered(title);
        await studio.locator('[data-canvas-save]').press('Enter');
        await draft.waitForURL(/\/builder\/pages\/3#design/);
        await draft.reload();
        await rendered(title);
        const layouts = await canvas.locator('[data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout));
        assert.equal(layouts.length, 4);
        assert.equal((await call({path: base})).selectedId, null);
        const saved = new URL(draft.url()).pathname;
        const revision = await draft.locator('[name=access_revision]').inputValue();
        await draft.goto(origin + base + '/releases');
        const reminder = draft.locator('.release-starter-review').filter({has: draft.locator('a[href^="' + saved + '#"]')});
        assert.match(await reminder.innerText(), /form confirmation/);
        if (key === 'workshops') assert.match(await reminder.innerText(), /key facts/);
        const customize = reminder.getByRole('link', {name: /Personalize text/});
        assert.equal(await customize.getAttribute('href'), saved + '#design-1-samples-' + revision);
        await draft.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await draft.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        assert.match(await draft.getByRole('status').innerText(), /Checked release selected/);
        const plain = await mount(t, call, {width: 320, js: false});
        const visitor = await plain.context.newPage();
        visitor.setDefaultTimeout(8000);
        await visitor.goto(publicOrigin + '/');
        assert.equal(await visitor.locator('h1').textContent(), original);
        await visitor.locator('header summary').press('Enter');
        await visitor.getByRole('link', {name: label, exact: true}).press('Enter');
        await visitor.waitForURL(publicOrigin + slug);
        assert.equal(await visitor.locator('h1').textContent(), title);
        assert.deepEqual(await visitor.locator('[data-builder-block]').evaluateAll(nodes => nodes.map(el => el.dataset.layout)), layouts);
        const shots = process.env.BUILDER_INSIDE_SCREENSHOTS;
        for (const width of [1200, 768, 320]) {
            await visitor.setViewportSize({width, height: 860});
            await fit(visitor, visitor.locator('html'));
            const photos = await visitor.locator('main img').all();
            assert.ok(photos.length >= 2);
            for (const photo of photos) {
                await photo.scrollIntoViewIfNeeded();
                // decode() can stay pending in a script-disabled Firefox document.
                // Read a painted pixel from the same-origin release instead.
                assert.ok(await photo.evaluate(img => {
                    if (!img.complete || !img.alt.trim() || img.naturalWidth < 1 || img.naturalHeight < 1) return false;
                    const canvas = document.createElement('canvas');
                    canvas.width = canvas.height = 1;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, 1, 1);
                    return ctx.getImageData(0, 0, 1, 1).data[3] > 0;
                }), 'checked release contains a decoded photo with an image description');
            }
            if (shots) {
                mkdirSync(shots, {recursive: true});
                await visitor.screenshot({path: resolve(shots, key + '-' + width + '.png'), fullPage: true});
            }
        }
        await visitor.getByRole('link', {name: action, exact: true}).press('Enter');
        await visitor.waitForURL(publicOrigin + slug + '#contact');
        const live = visitor.locator('#contact');
        await live.locator('[name=name]').fill('River Reed');
        await live.locator('[name=email]').fill('river@example.test');
        await live.getByRole('radio', {name: choice, exact: true}).press('Space');
        // The owner sees the first 120 characters in the inbox. The choice
        // and the rest of the inquiry belong in the opened message.
        const ending = 'Please include reference RIVER-18 in the reply.';
        const note = message + ' I am looking at a few options and can be flexible about the exact date. Please let me know what is possible. ' + ending;
        await live.locator('[name=message]').fill(note);
        await live.getByRole('button', {name: 'Send inquiry'}).press('Enter');
        await visitor.waitForURL(origin + '/forms/submit/20/3');
        await visitor.getByText('Thank you. Your inquiry has been submitted.', {exact: true}).waitFor();
        await draft.goto(origin + '/services/10/forms');
        const receipt = draft.getByRole('link', {name: /River Reed.*Read message/});
        assert.equal(await receipt.count(), 1);
        assert.ok(!(await draft.locator('body').innerText()).includes(choice));
        assert.equal(await receipt.locator('.site-inbox-preview').innerText(), note.slice(0, 120).trim() + '…');
        assert.ok(!(await draft.locator('body').innerText()).includes(ending));
        await receipt.press('Enter');
        assert.equal(await draft.locator('.message-choice dd').textContent(), choice);
        assert.ok((await draft.locator('body').innerText()).includes(note));
        assert.deepEqual(plain.unexpected, []);
        assert.deepEqual(unexpected, []);
    }
}
