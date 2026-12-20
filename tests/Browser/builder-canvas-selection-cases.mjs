import assert from 'node:assert/strict';
import {registerLocateCases} from './builder-canvas-locate-cases.mjs';

export function registerCanvasSelectionCases({test, fixture, mount, origin, base}) {
    async function open(t, blocks, width = 1440) {
        const call = fixture(t);
        const path = base + '/pages/1';
        const before = await call({path});
        const saved = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'The reading room', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(saved.status, 302);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 500});
        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas'), []);
        });
        const editor = page.locator('dialog.visual-editor');
        const preview = editor.locator('[data-canvas-preview]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const frame = preview.frameLocator('iframe:visible');
        const mark = frame.locator('[data-canvas-item]');
        const stack = () => page.locator('[data-stack-input]').inputValue();
        const choose = index => editor.locator('#visual-section').selectOption(String(index));
        const picker = editor.locator('.visual-item-choice select');
        const scroll = () => frame.locator('body').evaluate(() => scrollY);
        await page.goto(origin + path + '#design');
        await ready();
        return {page, editor, preview, frame, ready, mark, stack, choose, picker, scroll, call, requests};
    }

    registerLocateCases({test, open});

    test('Canvas selection follows original row numbers across all structured types, hidden blocks and panel switches', async t => {
        const samples = [
            ['faq', 'entries', {question: 'Which days?', answer: 'Weekdays.'}, 'details'],
            ['facts', 'facts', {value: '42', label: 'Seats'}, '.builder-fact-list li'],
            ['cards', 'items', {heading: 'Reading room', body: 'A quiet space.'}, 'article.builder-entry'],
            ['process', 'steps', {heading: 'Register', body: 'Choose a day.'}, 'li.builder-entry'],
            ['testimonials', 'quotes', {quote: 'So peaceful.', name: 'Reader'}, 'figure.builder-entry'],
            ['pricing', 'plans', {heading: 'Drop in', price: '$10'}, '.builder-price-card'],
        ];
        const blocks = samples.map(([type, key, item]) => ({type, [key]: [{}, item, item]}));
        const {editor, frame, mark, stack, choose, picker} = await open(t, [...blocks, {...blocks[2], draft_only: true}]);
        const before = await stack();
        for (const [i, [type, , , selector]] of samples.entries()) {
            await choose(i);
            assert.equal(await mark.count(), 0, type + ' must not highlight a neighbour for an incomplete item');
            await editor.locator('.visual-item-choice').getByRole('button', {name: /^Next /}).press('Enter');
            assert.equal(await mark.count(), 1);
            assert.ok(await mark.evaluate((el, css) => el.matches(css) && getComputedStyle(el).outlineStyle === 'solid', selector));
            assert.equal(await mark.evaluate(el => (el.matches('[data-canvas-entry]') ? el : el.querySelector('[data-canvas-entry]')).dataset.canvasEntry), '1');
            await picker.selectOption('2');
            assert.ok(await frame.locator('[data-selected]').locator(selector).last().evaluate(el => el.hasAttribute('data-canvas-item')));
            await picker.selectOption('0');
            assert.equal(await mark.count(), 0);
        }
        await frame.locator('.builder-faq summary').last().click();
        assert.equal(await picker.inputValue(), '2');
        assert.equal(await mark.locator('summary').getAttribute('data-canvas-entry'), '2');
        await editor.locator('[data-panel=design]').press('Enter');
        assert.equal(await mark.count(), 0);
        await editor.locator('[data-panel=content]').press('Enter');
        assert.equal(await mark.count(), 1);
        await editor.locator('[data-canvas-setup]').press('Enter');
        assert.equal(await mark.count(), 0);
        await editor.locator('[data-canvas-setup]').press('Enter');
        assert.equal(await mark.count(), 1);
        await choose(samples.length);
        await picker.selectOption('2');
        assert.equal(await mark.count(), 0);
        assert.deepEqual(await stack(), before);
    });

    test('Canvas selection follows a quote between a wide credit wall and a narrow card', async t => {
        const quotes = ['First note', 'Second note', 'Third note'].map(quote => ({
            quote, name: 'Visitor', image_url: '/uploads/service-10/sample.png',
        }));
        const {page, editor, frame, mark, picker} = await open(t, [{
            type: 'testimonials', quotes, style: {layout: 'section-testimonials-credit-wall'},
        }]);
        await editor.locator('[data-device=fit]').press('Enter');
        await picker.selectOption('1');
        await frame.locator('blockquote[data-canvas-item]').waitFor();
        assert.equal(await mark.innerText(), 'Second note');
        await page.setViewportSize({width: 768, height: 950});
        await frame.locator('figure[data-canvas-item]').waitFor();
        assert.equal(await mark.locator('blockquote').innerText(), 'Second note');
        assert.equal(await picker.inputValue(), '1');
    });

    test('Canvas selection scrolls only enough to reveal a chosen card and keeps the viewport and caret during typing', async t => {
        const items = Array.from({length: 6}, (_, i) => ({heading: 'Room ' + (i + 1), body: 'A quiet room for reading.'}));
        const {page, editor, ready, picker, mark, scroll} = await open(t, [{type: 'cards', items}], 390);
        await picker.focus();
        await picker.press('End');
        assert.equal(await mark.locator('h3').innerText(), 'Room 6');
        assert.ok(await scroll() > 0);
        assert.ok(await mark.evaluate(el => Math.abs(el.getBoundingClientRect().bottom - innerHeight) < 12));
        assert.ok(await picker.evaluate(el => el.matches(':focus')));
        await mark.evaluate(() => scrollTo(0, 0));
        const field = editor.getByLabel('Card 6 heading', {exact: true});
        await field.fill('A new room');
        await page.keyboard.press('ArrowLeft');
        await ready();
        assert.equal(await mark.locator('h3').innerText(), 'A new room');
        assert.equal(await scroll(), 0);
        assert.ok(await field.evaluate(el => el.matches(':focus') && el.selectionStart === el.value.length - 1));
        assert.equal(await editor.evaluate(dialog => dialog.scrollTop), 0);
    });

    test('Canvas selection follows gallery photo clicks and arrow keys, including hidden external images, in the editor alone', async t => {
        const paths = Array.from({length: 8}, (_, i) => 'https://images.example.invalid/reading-' + i + '.jpg');
        paths[0] = '/assets/builder-demos/studio-hero.webp';
        const {editor, frame, ready, mark, scroll} = await open(t, [{type: 'gallery', items: paths}], 320);
        const tiles = editor.locator('[data-visual-photo]');
        await tiles.last().click();
        assert.ok(await scroll() > 0);
        assert.ok(await frame.locator('.gallery-card').last().evaluate(el => el.hasAttribute('data-canvas-item')));
        assert.equal(await mark.innerText(), 'External image hidden in this preview');
        await tiles.last().press('ArrowLeft');
        assert.ok(await frame.locator('.gallery-card').nth(6).evaluate(el => el.hasAttribute('data-canvas-item')));
        assert.ok(await tiles.nth(6).evaluate(el => el.matches(':focus')));
        await editor.getByLabel('Caption', {exact: true}).fill('An open book');
        await ready();
        assert.equal(await mark.locator('.gallery-caption').innerText(), 'An open book');
        await editor.locator('[data-canvas-review]:visible').press('Enter');
        const review = editor.frameLocator('[data-page-review] iframe:visible');
        await review.locator('.gallery-grid').waitFor();
        assert.equal(await review.locator('[data-canvas-item], [data-item-style]').count(), 0);
    });

    test('Canvas selection keeps the saved preview behind the editor local without changing standalone previews', async t => {
        const linked = origin + '.example.invalid/photo.jpg';
        const local = '/uploads/service-10/sample.png';
        const {page, call, requests} = await open(t, [
            {type: 'gallery', items: [linked, local], photo_settings: [{caption: 'Sketchbook'}, null]},
            {type: 'cards', items: [{heading: 'In the studio', body: 'Work in progress.', image_url: linked}]},
        ], 320);
        // Resizing can bring the lazy iframe into range even with the editor open.
        // Force that load independently of the browser's current lazy threshold.
        await page.setViewportSize({width: 1440, height: 950});
        await page.locator('.builder-preview-frame').evaluate(frame => { frame.loading = 'eager'; });
        const saved = page.frameLocator('.builder-preview-frame');
        const note = 'External image hidden in this preview';
        await saved.getByText(note, {exact: true}).first().waitFor({state: 'attached'});
        assert.equal(await saved.getByText(note, {exact: true}).count(), 2);
        assert.equal(await saved.locator('.gallery-caption').textContent(), 'Sketchbook');
        const image = saved.locator('.gallery-card img');
        assert.equal(await image.getAttribute('src'), origin + local);
        await image.evaluate(el => { el.loading = 'eager'; return el.decode(); });
        const path = base + '/pages/1/preview';
        const embedded = requests.find(request => request.path === path).result;
        assert.match(embedded.headers['Content-Security-Policy'], /default-src 'none';.*img-src 'self' data:;/);
        assert.ok(!embedded.body.includes(linked));
        const standalone = await call({path});
        assert.equal(standalone.status, 200);
        assert.ok(standalone.body.includes('src="' + linked + '"'));
        assert.ok(!standalone.body.includes(note));
    });

    test('Canvas selection never reuses an old position while items are being reordered', async t => {
        const items = Array.from({length: 6}, (_, i) => ({heading: 'Book ' + (i + 1), body: 'A collection of poems.'}));
        const {page, editor, preview, picker, mark, ready, scroll} = await open(t, [{type: 'cards', items}], 390);
        let resume;
        const hold = new Promise(resolve => { resume = resolve; });
        await page.route('**/builder/canvas', async route => { await hold; await route.fallback(); });
        try {
            await editor.getByRole('button', {name: 'Move card 1 down'}).press('Enter');
            await preview.locator('iframe[inert]').waitFor();
            await picker.selectOption('5');
            assert.equal(await mark.locator('h3').innerText(), 'Book 1');
            assert.equal(await scroll(), 0);
        } finally {
            resume();
        }
        await ready();
        assert.equal(await mark.locator('h3').innerText(), 'Book 6');
        assert.ok(await scroll() > 0);
    });
}
