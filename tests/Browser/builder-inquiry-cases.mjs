import assert from 'node:assert/strict';

export function registerInquiryCases({test, fixture, mount, origin, publicOrigin, base}) {
    const path = base + '/pages/1';
    const pricing = {type: 'pricing', heading: 'Portrait sessions', plans: [
        {heading: 'Studio portrait', price: '$180', body: 'A quiet half hour in our daylight studio.'},
        {heading: 'Coastal walk', price: '$310', body: 'An hour outside with the whole family.'},
        {heading: 'Fine art prints', price: '$45', button: {label: 'Print sizes', url: 'https://example.test/prints'}},
    ]};
    async function start(t, blocks, width = 1440) {
        const call = fixture(t);
        const before = await call({path});
        const result = await call({path, method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Field Notes Studio', slug: '/', is_homepage: '1',
            access_revision: String(before.pages.find(p => Number(p.id) === 1).current_revision_id),
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302, result.body.slice(0, 180));
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 600});
        const page = await context.newPage();
        page.setDefaultTimeout(9000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        const editor = page.locator('.visual-editor[open]');
        const ready = () => editor.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const launch = editor.getByRole('button', {name: 'Set up inquiries'});
        const panel = editor.locator('.inquiry-setup[open]');
        const get = key => panel.locator('[data-i-' + key + ']');
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').map(r => r.path);
        await page.goto(origin + path + '#design-1');
        await ready();
        const review = async () => {
            await get('check').press('Enter');
            await panel.locator('[data-i-apply]:visible, [data-i-error]:visible').waitFor();
            assert.equal(await get('error').isVisible(), false, await get('error').textContent());
        };
        return {page, editor, ready, stack, launch, panel, get, writes, review, call, requests};
    }

    test('Inquiry setup connects offers in one undoable edit and a checked release collects one searchable answer', async t => {
        const {page, editor, ready, stack, launch, panel, get, review, writes} = await start(t, [pricing]);
        const original = await stack();
        await launch.press('Enter');
        assert.equal(await get('items').locator('li').count(), 3);
        const letter = get('layout-row').getByRole('button', {name: 'Letter'});
        await letter.press('Enter');
        assert.equal(await letter.getAttribute('aria-pressed'), 'true');
        await get('extra').press('Space');
        await get('more').fill('I need help choosing');
        await get('required').press('Space');
        const answer = 'Beach & cliffs <family>';
        await panel.getByLabel('Answer 2').fill(answer);
        await get('cta').fill('Ask about a session');
        await review();
        const frame = panel.frameLocator('iframe');
        assert.equal(await frame.locator('form, script, a[href]').count(), 0);
        assert.equal(await frame.locator('#contact input[type=radio]:disabled').count(), 4);
        await get('form').press('Enter');
        assert.ok(await frame.locator('#contact').evaluate(el => {
            const rect = el.getBoundingClientRect();
            return rect.top < innerHeight && rect.bottom > 0;
        }));
        await get('offers').press('Enter');
        assert.ok(await frame.getByRole('heading', {name: 'Portrait sessions'}).evaluate(el => {
            const rect = el.getBoundingClientRect();
            return rect.top < innerHeight && rect.bottom > 0;
        }));
        assert.deepEqual(await stack(), original);
        await get('apply').press('Enter');
        await ready();
        const updated = await stack();
        assert.equal(updated.length, 2);
        assert.equal(updated[1].type, 'form');
        assert.equal(updated[1].style.layout, 'section-form-contact-letter');
        assert.equal(updated[1].choice.required, true);
        assert.equal(updated[1].choice.options[1], answer);
        assert.equal(updated[1].choice.options[3], 'I need help choosing');
        for (const plan of updated[0].plans.slice(0, 2)) {
            assert.deepEqual(plan.button, {label: 'Ask about a session', url: '#contact'});
        }
        assert.deepEqual(updated[0].plans[2], original[0].plans[2]);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), original);
        await editor.locator('[data-canvas-redo]').press('Enter');
        assert.deepEqual(await stack(), updated);
        await ready();
        assert.deepEqual(writes(), []);
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await ready();
        assert.deepEqual(await stack(), updated);

        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        assert.match(await page.getByRole('status').innerText(), /Checked release selected/);
        await page.goto(publicOrigin + '/');
        const buttons = page.getByRole('link', {name: 'Ask about a session'});
        assert.equal(await buttons.count(), 2);
        await buttons.last().press('Enter');
        await page.waitForURL(publicOrigin + '/#contact');
        const form = page.locator('#contact');
        assert.equal(await form.locator('family, input[type=radio]:checked').count(), 0);
        await form.locator('[name=name]').fill('Kim Field');
        await form.locator('[name=email]').fill('kim@example.test');
        await form.locator('[name=message]').fill('Could we bring our dog?');
        await form.locator('button').press('Enter');
        const radio = form.getByRole('radio', {name: answer, exact: true});
        assert.ok(await radio.evaluate(el => el.validity.valueMissing));
        await radio.press('Space');
        await form.locator('button').press('Enter');
        await page.waitForURL(/forms\/submit/);
        assert.equal(writes().filter(p => p.startsWith('/forms/submit/')).length, 1);
        await page.goto(origin + '/services/10/forms?q=cliffs');
        const receipt = page.getByRole('link', {name: /Kim Field.*Read message/});
        assert.equal(await receipt.count(), 1);
        await receipt.press('Enter');
        assert.equal(await page.locator('.message-choice dd').textContent(), answer);
        assert.equal(await page.locator('.message-body').textContent(), 'Could we bring our dog?');
    });

    const cards = {type: 'cards', heading: 'Events & workshops', items: [
        {heading: 'Private class', body: 'A session with your group.'},
        {heading: 'In progress', body: ''},
        {heading: 'Open studio', body: 'Explore the whole workshop.'},
        {heading: 'Private class', body: 'On location.', button: {label: 'Ask first', url: ''}},
    ]};
    const form = {
        type: 'form', enabled: true, heading: 'Studio questions', submit_label: 'Send to Lee',
        collect_phone: true, success_message: 'Thank you for writing to our studio.',
        choice: {label: 'Best time to call?', options: ['Morning', 'Evening'], required: true},
    };
    test('Inquiry setup on the form chooses one visible section and leaves existing questions and unfinished links intact', async t => {
        const {editor, launch, get, panel, review, stack, writes} = await start(t,
            [form, {...pricing, draft_only: true}, pricing, cards], 390);
        const original = await stack();
        await launch.press('Enter');
        const sources = get('sources').getByRole('button');
        assert.equal(await sources.count(), 2);
        await sources.getByText(/Events & workshops/).press('Enter');
        assert.equal(await get('ask').isChecked(), false);
        assert.match(await get('old').innerText(), /Best time to call/);
        assert.match(await get('skip').innerText(), /Incomplete/);
        await panel.getByRole('checkbox', {name: 'Open studio'}).press('Space');
        await review();
        await get('apply').press('Enter');
        const updated = await stack();
        const expected = structuredClone(original);
        expected[3].items[0].button = {label: 'Ask a question', url: '#contact'};
        assert.deepEqual(updated, expected);
        await editor.locator('[data-canvas-undo]').press('Enter');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    test('Inquiry setup only replaces the existing question by consent and catches invalid answers at the field', async t => {
        const {page, launch, get, panel, stack, review, writes} = await start(t, [cards, form], 768);
        const original = await stack();
        const answers = get('items').locator('input[type=text]');
        const invalid = async (field, pattern) => {
            await get('check').press('Enter');
            assert.match(await get('error').innerText(), pattern);
            assert.equal(await field.getAttribute('aria-invalid'), 'true');
            assert.ok(await field.evaluate(el => el === document.activeElement));
            assert.deepEqual(await stack(), original);
        };
        await launch.press('Enter');
        await get('buttons').press('Space');
        assert.ok(await get('check').isHidden());
        assert.ok(await get('target').isVisible());
        await get('ask').press('Space');
        assert.ok(await get('required').isChecked());
        await invalid(answers.last(), /different name/);
        await answers.last().fill(' Skip   THIS question ');
        await invalid(answers.last(), /different name/);
        await answers.last().fill('樹'.repeat(61));
        await invalid(answers.last(), /60 characters/);
        await answers.last().fill('Private class outside');
        await get('extra').press('Space');
        await get('more').fill('PRIVATE CLASS');
        await invalid(get('more'), /different name/);
        await get('extra').press('Space');
        await get('label').fill('  ');
        await invalid(get('label'), /Enter some text/);
        await get('label').fill('Choose   a class');
        await get('buttons').press('Space');
        await get('cta').fill('樹'.repeat(41));
        await invalid(get('cta'), /Shorten the text/);
        await get('cta').fill('Plan a visit');
        await panel.getByRole('checkbox', {name: 'Open studio'}).press('Space');
        const first = get('items').locator('input[type=checkbox]').first();
        await first.press('Space');
        await invalid(first, /at least two/);
        await first.press('Space');
        await review();
        await page.keyboard.press('Escape');
        assert.ok(await get('edit').isVisible());
        assert.equal(await answers.last().inputValue(), 'Private class outside');
        await review();
        await get('apply').press('Enter');
        const updated = await stack();
        const expected = structuredClone(original);
        expected[0].items[0].button = {label: 'Plan a visit', url: '#contact'};
        expected[1].choice = {label: 'Choose a class', options: ['Private class', 'Private class outside'], required: true};
        assert.deepEqual(updated, expected);
        assert.deepEqual(writes(), []);
    });

    test('Inquiry setup leaves a paused form paused and does not create a duplicate at the block limit', async t => {
        const {editor, stack, get, launch, writes} = await start(t, [pricing, {...form, enabled: false}], 320);
        const original = await stack();
        await launch.press('Enter');
        assert.match(await get('intro').innerText(), /turn it on/);
        assert.equal(await get('check').isVisible(), false);
        await get('target').press('Enter');
        assert.equal(await editor.locator('#visual-section').inputValue(), '1');
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
        const full = await start(t, [pricing, ...Array.from({length: 29}, (_, index) =>
            ({type: 'content', heading: 'Work ' + index, body: 'Portfolio entry.'}))]);
        await full.launch.press('Enter');
        assert.match(await full.get('intro').innerText(), /block limit/);
        assert.ok(await full.get('check').isHidden());
        assert.equal((await full.stack()).length, 30);
        assert.deepEqual(full.writes(), []);
        await full.get('cancel').press('Enter');
        await full.editor.locator('[data-canvas-done]').press('Enter');
        await full.page.locator('[name=access_visibility]').selectOption('members');
        await full.page.locator('[data-builder-content-link]').press('Enter');
        await full.ready();
        assert.ok(await full.editor.locator('.inquiry-launch').isHidden());
        assert.deepEqual(full.writes(), []);
    });


    test('Inquiry setup keeps choices after denied or mismatched previews and never applies to a newer draft', async t => {
        const {page, editor, launch, panel, get, stack, writes, review, call, requests} = await start(t, [pricing]);
        const original = await stack();
        await launch.press('Enter');
        await get('cta').fill('Ask about a walk');
        const canvas = origin + base + '/canvas';
        for (const [actor, status] of [[2, 404], [3, 403], [null, 403]]) {
            await call({path: base, actor});
            const start = requests.length;
            await get('check').press('Enter');
            await get('error').waitFor();
            const reviews = requests.slice(start).filter(r => r.path === base + '/canvas');
            assert.equal(reviews.length, 1);
            assert.equal(reviews[0].result.status, status);
            assert.equal(reviews[0].result.body, '{}');
            assert.match(await get('error').textContent(), /session/);
            assert.equal(await panel.locator('iframe').count(), 0);
            assert.ok(await get('apply').isHidden());
            assert.equal(await get('cta').inputValue(), 'Ask about a walk');
            assert.deepEqual(await stack(), original);
        }
        await call({path: base, actor: 1});
        await page.route(canvas, route => route.fulfill({status: 200, json: {
            html: '<!doctype html><main><section data-canvas-block="0">Out of date</section></main>',
        }}), {times: 1});
        await get('check').press('Enter');
        await get('error').waitFor();
        assert.match(await get('error').textContent(), /verify/);
        assert.ok(await get('apply').isHidden());
        let release;
        const delayed = new Promise(resolve => { release = resolve; });
        t.after(release);
        const waiting = page.waitForRequest(canvas);
        await page.route(canvas, async route => {
            await delayed;
            await route.fulfill({status: 403, json: {}});
        }, {times: 1});
        await get('check').press('Enter');
        await waiting;
        await get('back').press('Enter');
        release();
        assert.equal(await get('cta').inputValue(), 'Ask about a walk');
        await review();
        const revision = page.locator('[name=access_revision]').first();
        const saved = await revision.inputValue();
        await revision.evaluate(input => { input.value = '7890'; });
        await get('apply').press('Enter');
        await get('error').waitFor();
        assert.match(await get('error').textContent(), /page changed/);
        assert.deepEqual(await stack(), original);
        await get('close').press('Enter');
        await revision.evaluate((input, value) => { input.value = value; }, saved);
        assert.ok(await editor.isVisible());
        assert.ok(await launch.evaluate(el => el === document.activeElement));
        assert.deepEqual(writes(), []);
    });

    test('Inquiry setup reflows six long offers in both themes and keeps actions reachable at double text size', async t => {
        const plans = Array.from({length: 6}, (_, index) => ({
            heading: '海'.repeat(57) + index, price: 'W'.repeat(80),
        }));
        const {launch, page, panel, get, review, stack, writes} = await start(t,
            [{...pricing, heading: 'W'.repeat(140), plans}], 320);
        const original = await stack();
        const fits = async () => assert.deepEqual(await panel.evaluate(root => {
            const items = root.querySelectorAll('header,footer,button,fieldset,h2,h3,div,section,li,label');
            return [root, ...items].filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 2)
                .map(el => el.className || el.tagName);
        }), []);
        const reachable = async button => {
            await button.scrollIntoViewIfNeeded();
            assert.ok(await button.evaluate(el => {
                const rect = el.getBoundingClientRect();
                return rect.height >= 44 && el.contains(document.elementFromPoint(
                    rect.x + rect.width / 2, rect.y + rect.height / 2));
            }));
        };
        await launch.press('Enter');
        const last = get('items').locator('input[type=checkbox]').last();
        assert.ok(await get('extra').isDisabled());
        await last.press('Space');
        await get('extra').press('Space');
        await last.press('Space');
        await get('check').press('Enter');
        assert.match(await get('error').innerText(), /six answers/);
        await get('extra').press('Space');
        for (const [width, height, zoom] of [[320, 600, 1], [390, 844, 1], [768, 900, 1], [1440, 950, 1],
            [1440, 950, 2], [768, 950, 2], [390, 844, 2], [320, 680, 2], [720, 360, 1]]) {
            await page.setViewportSize({width, height});
            await page.evaluate(scale => { document.documentElement.style.fontSize = scale * 100 + '%'; }, zoom);
            await page.emulateMedia({colorScheme: width > 600 ? 'light' : 'dark'});
            await fits();
            await reachable(get('check'));
            await review();
            await fits();
            assert.ok(await get('close').evaluate(el => {
                const box = el.getBoundingClientRect();
                return box.top >= el.closest('dialog').getBoundingClientRect().top && box.bottom <= innerHeight;
            }), 'the review opens at the top with Close in view at ' + width + 'px');
            await reachable(get('apply'));
            await get('back').press('Enter');
        }
        await get('cta').press('Control+s');
        await page.keyboard.press('Escape');
        await panel.waitFor({state: 'detached'});
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });


    test('Inquiry setup keeps every lesson and the public form usable without visitor scripts', async t => {
        const call = fixture(t);
        await call({path: base, control: 'empty_pages'});
        const owner = await mount(t, call, {width: 1440, js: true});
        const page = await owner.context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(origin + base);
        await page.locator('[data-page-design=surf] [data-use-design]').press('Enter');
        const editor = page.locator('dialog.visual-editor[open]');
        const frame = editor.frameLocator('[data-canvas-preview] iframe:visible');
        const answers = ['Group lesson', 'Bring a friend', 'Private lesson', 'Help me choose', 'Skip this question'];
        const labels = root => root.locator('#contact .contact-choice label span').allTextContents();
        await frame.getByRole('heading', {name: 'Your first wave.'}).waitFor();
        assert.deepEqual(await labels(frame), answers);
        await editor.locator('#visual-section').selectOption('1');
        await editor.getByRole('button', {name: 'Set up inquiries'}).press('Enter');
        const panel = editor.locator('dialog.inquiry-setup');
        assert.deepEqual(await panel.locator('[data-i-previous] li').allTextContents(), answers.slice(0, 4));
        assert.equal(await panel.locator('[data-i-ask]').isChecked(), false);
        assert.ok(await panel.locator('[data-i-check]').isHidden());
        await panel.locator('[data-i-target]').press('Enter');
        assert.equal(await editor.locator('#visual-section').inputValue(), '4');
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/pages\/\d+#design/);
        await frame.locator('#contact .contact-choice').waitFor();
        assert.deepEqual(await labels(frame), answers);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        assert.match(await page.getByRole('status').innerText(), /Checked release selected/);

        const visitor = await mount(t, call, {width: 320, js: false});
        const site = await visitor.context.newPage();
        await site.goto(publicOrigin + '/');
        assert.deepEqual(await labels(site), answers);
        const offers = site.locator('.builder-price-card');
        assert.equal(await offers.count(), 3);
        for (const width of [320, 390, 768, 1200, 1440]) {
            await site.setViewportSize({width, height: 900});
            const geometry = await site.evaluate(() => {
                const rects = query => [...document.querySelectorAll(query)].map(el => el.getBoundingClientRect());
                return {
                    overflow: document.documentElement.scrollWidth > innerWidth,
                    prices: rects('.builder-price-value').map(el => el.top),
                    actions: rects('.builder-price-action').map(el => [el.bottom, el.height]),
                    disclosures: rects('.builder-faq summary').map(el => [el.left, el.width, el.height]),
                };
            });
            assert.equal(geometry.overflow, false);
            for (const [left, size, height] of geometry.disclosures) {
                assert.ok(height >= 44);
                assert.equal(left, geometry.disclosures[0][0]);
                assert.equal(size, geometry.disclosures[0][1]);
            }
            for (const [bottom, height] of geometry.actions) {
                assert.ok(height >= 44);
                if (width >= 768) assert.ok(Math.abs(bottom - geometry.actions[0][0]) < 1, 'compare aligned lesson actions');
            }
            if (width >= 768) assert.ok(Math.max(...geometry.prices) - Math.min(...geometry.prices) < 1, 'one price row');
        }
        await site.setViewportSize({width: 320, height: 670});
        const faq = site.locator('.builder-faq summary').first();
        await faq.press('Enter');
        assert.ok(await faq.evaluate(summary => summary.parentElement.open));
        await faq.press('Space');
        await site.getByRole('link', {name: 'Ask about a pair'}).press('Enter');
        await site.waitForURL(publicOrigin + '/#contact');
        const contact = site.locator('#contact');
        assert.equal(await contact.locator('input:checked').count(), 0);
        await contact.locator('[name=name]').fill('Lee Brooks');
        await contact.locator('[name=email]').fill('lee@example.test');
        await contact.getByRole('radio', {name: 'Bring a friend'}).press('Space');
        await contact.locator('textarea').fill('Is Saturday morning available?');
        await contact.getByRole('button', {name: 'Request lesson times'}).press('Enter');
        await site.waitForURL(/forms\/submit/);
        assert.equal(visitor.requests.filter(r => r.method === 'POST').length, 1);
        await page.goto(origin + '/services/10/forms?q=friend');
        const message = page.getByRole('link', {name: /Lee Brooks.*Read message/});
        assert.equal(await message.count(), 1);
        await message.press('Enter');
        assert.equal(await page.locator('.message-choice dd').textContent(), 'Bring a friend');
        assert.equal(await page.locator('.message-body').textContent(), 'Is Saturday morning available?');
        assert.deepEqual(errors, []);
        assert.deepEqual(owner.unexpected, []);
        assert.deepEqual(visitor.unexpected, []);
    });
}
