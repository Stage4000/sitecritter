import assert from 'node:assert/strict';

const story = [
    {type: 'hero', heading: 'The reading room', subheading: 'Library open days',
        body: 'Meet the people behind the collection.', button: {label: 'Plan a visit', url: '#contact'}},
    ...Array.from({length: 8}, (_, i) => ({
        type: 'content', heading: 'Chapter ' + (i + 1), body: 'Follow a book from the bindery to the shelves.',
    })),
];

export function registerLocateCases({test, open}) {
    for (const width of [1440, 320, 768]) {
        test('Canvas locate moves only the preview and returns to the previous reading position at ' + width, async t => {
            const {page, editor, frame, scroll, stack, requests} = await open(t, story, width);
            const button = editor.locator('[data-locate]');
            const heading = editor.locator('.studio-heading-field input');
            const before = await stack();
            const postCount = () => requests.filter(r => r.method === 'POST').length;
            const posts = postCount();
            await frame.locator('body').evaluate(() => scrollTo(0, document.body.scrollHeight));
            await editor.locator('[data-locate][data-direction=above]').waitFor();
            const y = await scroll();
            assert.ok(y > 0);
            await heading.focus();
            await heading.evaluate(input => input.setSelectionRange(4, 11));
            const mark = frame.locator('[data-canvas-field]');
            await mark.waitFor();
            assert.equal(await mark.evaluate(el => el.tagName), 'H1');
            assert.equal(await button.getAttribute('aria-label'), 'Locate in preview');
            assert.equal(await button.getAttribute('aria-description'), 'Heading, above view');
            assert.equal(await scroll(), y);
            await button.click();
            await editor.locator('[data-locate][data-back]').waitFor();
            assert.ok(await mark.evaluate(el => el.getBoundingClientRect().top >= -1 && el.getBoundingClientRect().bottom <= innerHeight + 1));
            assert.deepEqual(await heading.evaluate(el => [el.matches(':focus'), el.selectionStart, el.selectionEnd]), [true, 4, 11]);
            await page.keyboard.press('Alt+Shift+L');
            assert.equal(await scroll(), y);
            await page.keyboard.press('Alt+Shift+L');
            assert.ok(await scroll() < y);
            await frame.locator('body').evaluate(() => scrollBy(0, 40));
            await editor.locator('[data-locate][data-back]').waitFor({state: 'detached'});
            assert.equal(await stack(), before);
            assert.equal(postCount(), posts);
            assert.ok(await editor.evaluate(el => el.scrollWidth <= el.clientWidth && el.scrollTop === 0));
        });
    }

    test('Canvas locate follows the source row, survives a redraw and skips missing values', async t => {
        const samples = [
            ['facts', 'facts', {value: '6', label: 'Seats'}, {value: 'strong', label: 'span'}],
            ['cards', 'items', {heading: 'Bindery', body: 'Bind a notebook.', button: {label: 'Register', url: '#contact'}},
                {heading: 'h3', body: '.content-copy', button: 'a.builder-entry-action'}],
            ['process', 'steps', {heading: 'Check in', body: 'Collect a lanyard.'}, {heading: 'h3', body: '.content-copy'}],
            ['testimonials', 'quotes', {quote: 'I enjoyed the tour.', name: 'Alex', role: 'Student'},
                {quote: 'blockquote p', name: 'figcaption strong', role: 'figcaption span'}],
            ['pricing', 'plans', {heading: 'Tour', price: '$9', unit: 'Per person', badge: 'New', features: ['Materials'],
                body: 'With a local artist.', button: {label: 'Book now', url: '#contact'}},
                {heading: 'h3', price: '.builder-price-value', unit: '.builder-price-unit', badge: '.builder-price-badge',
                    features: 'ul', body: '.content-copy', button: 'a.builder-price-action'}],
        ];
        const blocks = samples.map(([type, key, item]) => ({type, [key]: [{}, item, item]}));
        const {editor, frame, stack, choose, picker, ready, scroll} = await open(t, blocks, 390);
        const mark = frame.locator('[data-canvas-field]');
        const before = await stack();
        for (const [i, [type, , , properties]] of samples.entries()) {
            await choose(i);
            await editor.locator('[data-editor-entry="0"] [data-entry-property]').first().focus();
            assert.equal(await mark.count(), 0);
            await picker.selectOption('2');
            for (const [key, target] of Object.entries(properties)) {
                const field = editor.locator('[data-editor-entry="2"] [data-entry-property="' + key + '"]');
                if (key === 'button') await editor.locator('[data-editor-entry="2"] .studio-entry-action summary').press('Enter');
                await field.focus();
                await frame.locator('[data-canvas-item] ' + target + '[data-canvas-field]').waitFor();
                assert.equal(await mark.count(), 1, type + ' ' + key);
                assert.equal(await frame.locator('[data-canvas-item]').evaluate(item =>
                    (item.matches('[data-canvas-entry]') ? item : item.querySelector('[data-canvas-entry]')).dataset.canvasEntry), '2');
            }
        }
        assert.equal(await stack(), before);
        await frame.locator('body').evaluate(() => scrollTo(0, 0));
        const input = editor.locator('[data-editor-entry="2"] [data-entry-property="price"]');
        await input.fill('$12');
        await ready();
        assert.equal(await mark.innerText(), '$12');
        assert.equal(await scroll(), 0);
        await editor.locator('[data-locate][data-direction=below]').waitFor();
        await input.press('Alt+Shift+L');
        assert.ok(await scroll() > 0);
        await input.fill('$15');
        await ready();
        assert.equal(await mark.innerText(), '$15');
        await editor.locator('[data-locate][data-back]').click();
        assert.equal(await scroll(), 0);
        await input.press('Alt+Shift+L');
        await editor.locator('[data-panel=design]').press('Enter');
        await mark.waitFor({state: 'detached'});
        assert.equal(await editor.locator('[data-locate][data-back]').count(), 0);
    });

    test('Canvas locate opens a collapsed FAQ answer on request and Back restores its original state', async t => {
        const item = {question: 'Which days?', answer: 'Tuesdays and Fridays.'};
        const {editor, frame, picker, stack, scroll} = await open(t, [
            {type: 'faq', entries: [item, {}, item]}, ...story.slice(1),
        ], 390);
        const before = await stack();
        await picker.selectOption('2');
        const answer = editor.locator('[data-editor-entry="2"] [data-entry-property="answer"]');
        await answer.focus();
        await frame.locator('body').evaluate(() => scrollTo(0, document.body.scrollHeight));
        const y = await scroll();
        await editor.locator('[data-location-state]').getByText('Collapsed').waitFor();
        assert.equal(await frame.locator('details[open]').count(), 0);
        await answer.press('Alt+Shift+L');
        assert.equal(await frame.locator('details[open] summary').getAttribute('data-canvas-entry'), '2');
        assert.equal(await frame.locator('[data-canvas-field]').innerText(), item.answer);
        await editor.locator('[data-locate]').click();
        assert.equal(await frame.locator('details[open]').count(), 0);
        assert.equal(await scroll(), y);
        assert.equal(await stack(), before);
    });

    test('Canvas locate connects hero, list, gallery and form settings to visible content only', async t => {
        const {editor, frame, stack, choose, ready} = await open(t, [
            story[0], {type: 'features', items: ['Prepare', 'Print', 'Bind']},
            {type: 'gallery', items: ['https://images.example.invalid/one.jpg', 'https://images.example.invalid/two.jpg']},
            {type: 'form', heading: 'Register', intro: 'Select a time.', enabled: true, collect_phone: true,
                message_label: 'Time', message_hint: 'Morning or afternoon?', submit_label: 'Register'},
            {...story[0], draft_only: true},
        ]);
        const mark = frame.locator('[data-canvas-field]');
        async function check(selector, target) {
            await editor.locator('[data-panel-body=content] ' + selector).focus();
            await frame.locator('[data-selected] ' + target + '[data-canvas-field]').waitFor();
            assert.equal(await mark.count(), 1, selector);
        }
        const before = await stack();
        await check('.studio-subheading-field input', '.lead');
        await check('.studio-body-field textarea', '.content-copy');
        await check('.studio-link-field input', 'a.button');
        await check('.studio-destination input', 'a.button');
        await choose(1);
        await check('textarea', '.feature-list');
        await choose(3);
        await check('.studio-contact-intro textarea', '.contact-shell .content-copy');
        await check('[data-contact-setting=submit] input', '.contact-form button:disabled');
        await editor.locator('[data-contact-fields] summary').press('Enter');
        await check('[data-contact-setting=phone] input', 'label:has([name=phone])');
        await check('[data-contact-setting=message_label] input', '#contact-message-label');
        await check('[data-contact-setting=message_hint] input', '#contact-message-hint');
        await editor.locator('[data-canvas-setup]').press('Enter');
        await mark.waitFor({state: 'detached'});
        await editor.locator('[data-canvas-setup]').press('Enter');
        await choose(4);
        await editor.locator('.studio-heading-field input').focus();
        await editor.locator('[data-locate]').click();
        assert.equal(await mark.count(), 0);
        assert.equal(await frame.locator('[data-canvas-guide]').count(), 1);
        assert.match(await editor.locator('[data-canvas-status]:visible').innerText(), /Draft only/);
        assert.equal(await stack(), before);
        await choose(2);
        await editor.locator('[data-visual-photo]').last().press('Enter');
        await editor.locator('[data-photo-caption] input').fill('The outdoor press');
        await ready();
        assert.equal(await mark.innerText(), 'The outdoor press');
        assert.equal(await frame.locator('.gallery-card').last().locator('[data-canvas-field]').count(), 1);
    });

    test('Canvas locate stays usable with a short dock, keyboard navigation and forced colors', async t => {
        const {page, editor, frame, scroll, stack} = await open(t, story, 320);
        await page.emulateMedia({reducedMotion: 'reduce', forcedColors: 'active'});
        const button = editor.locator('[data-locate]');
        const before = await stack();
        for (const [width, height] of [[320, 568], [568, 320], [1200, 720]]) {
            await page.setViewportSize({width, height});
            await editor.locator('#visual-section').focus();
            await page.keyboard.press('Tab');
            assert.ok(await button.evaluate(el => el.matches(':focus-visible')));
            await frame.locator('body').evaluate(() => scrollTo(0, document.body.scrollHeight));
            await editor.locator('[data-locate][data-direction=above]').waitFor();
            const origin = await scroll();
            const bounds = await button.boundingBox();
            assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width && bounds.width >= 44 && bounds.height >= 44);
            assert.ok(await editor.locator('.visual-controls').evaluate(el => el.scrollWidth <= el.clientWidth));
            await page.keyboard.press('Enter');
            assert.ok(await scroll() < origin);
            await page.keyboard.press('Space');
            assert.equal(await scroll(), origin);
        }
        assert.equal(await stack(), before);
    });

    test('Canvas locate ignores a stale frame, recovers after retry and stays out of visitor previews', async t => {
        const {page, editor, frame, preview, ready, stack} = await open(t, story);
        const button = editor.locator('[data-locate]');
        const field = editor.locator('.studio-heading-field input');
        await page.route('**/canvas', route => route.abort(), {times: 1});
        await field.fill('Studio tour');
        const draft = await stack();
        await editor.locator('[data-locate][aria-disabled=true]').waitFor();
        await field.press('Alt+Shift+L');
        await editor.locator('[data-canvas-retry]').waitFor();
        assert.equal(await preview.locator('iframe').count(), 0);
        assert.equal(await button.getAttribute('aria-disabled'), 'true');
        assert.equal(await editor.locator('[data-location]:visible').count(), 0);
        assert.equal(await stack(), draft);
        await editor.locator('[data-canvas-retry]').click();
        await ready();
        await field.focus();
        assert.equal(await frame.locator('[data-canvas-field]').innerText(), 'Studio tour');
        await editor.locator('[data-canvas-review]:visible').press('Enter');
        const review = editor.frameLocator('[data-page-review] iframe:visible');
        assert.equal(await review.locator('h1').innerText(), 'Studio tour');
        assert.equal(await review.locator('[data-canvas-field], [data-locate], [data-selected]').count(), 0);
        assert.ok(!await review.locator('head').evaluate(el => el.textContent.includes('data-canvas-field')));
        assert.equal(await stack(), draft);
    });
}
