import assert from 'node:assert/strict';
import {test} from 'node:test';
import {publish, registerBuilderOwner} from './builder-starter-journey.mjs';

async function visitAndEnquire(t, browser, call, origin) {
    const visitor = await browser.newPage({javaScriptEnabled: false, viewport: {width: 320, height: 810}});
    t.after(() => visitor.close());
    visitor.setDefaultTimeout(8500);
    const site = 'https://site.customer-1.invalid';
    const requests = [];
    await visitor.route('**/*', async route => {
        const req = route.request();
        const url = new URL(req.url());
        if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
        let response;
        if (url.origin === site && req.method() === 'GET') {
            response = await call({public: true, path: url.pathname});
        } else if (req.method() === 'POST' && url.origin === origin && /^\/forms\/submit\/20\/\d+$/.test(url.pathname)) {
            response = await call({visitor: true, path: url.pathname, form: Object.fromEntries(new URLSearchParams(req.postData()))});
            requests.push([response.status, response.headers['Cache-Control']]);
        } else {
            requests.push(['unexpected', url.pathname]);
            return route.abort();
        }
        return route.fulfill({status: response.status, headers: response.headers, body: Buffer.from(response.body, 'base64')});
    });
    await visitor.goto(site + '/');
    await visitor.getByRole('link', {name: 'Request a viewing'}).press('Enter');
    const form = visitor.locator('#contact form');
    await form.getByLabel('Name', {exact: true}).fill('Sample Guest');
    await form.getByLabel('Email', {exact: true}).fill('guest@example.invalid');
    await form.getByRole('radio', {name: 'Tuesday by appointment'}).press('Space');
    await form.getByRole('textbox', {name: 'Your preferred time'}).fill('Is noon still open?');
    await form.getByRole('button', {name: 'Request a visit'}).press('Enter');
    await visitor.waitForURL('**/forms/submit/20/*');
    assert.deepEqual(requests, [[200, 'private, no-store']]);
    await visitor.getByRole('heading', {name: 'Message received'}).waitFor();
    await visitor.getByText('Your viewing request is with us.').waitFor();
    assert.doesNotMatch(await visitor.locator('body').innerText(), /guest@example|Is noon still open/);
}

async function assertFieldInView(field) {
    assert.ok(await field.evaluate(input => {
        const panel = input.closest('.hg-scroll').getBoundingClientRect();
        const box = input.getBoundingClientRect();
        return document.activeElement === input && box.top >= panel.top - 1 && box.bottom <= panel.bottom + 1;
    }), 'Return to field focuses the exact input in the visible settings panel');
}

export function homepageSectionCases({getBrowser, root, origin, checkLayout}) {
    test('Homepage sections carry real rates, descriptions and answers through the first checked release', {timeout: 60000}, async t => {
        const {page, call} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Fox Glade');
        await page.setViewportSize({width: 1280, height: 850});
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const guide = page.getByRole('dialog', {name: 'Homepage setup'});
        const next = () => guide.locator('[data-next]:enabled').press('Enter');
        const preview = guide.frameLocator('iframe:visible');
        await guide.locator('[data-design="rooms"]').press('Enter');
        await next();
        await guide.getByLabel('Headline', {exact: true}).fill('Fox Glade');
        await guide.getByRole('button', {name: /Edit sample sections/}).press('Enter');
        const first = guide.getByRole('group', {name: 'Package 1'});
        const price = first.getByLabel('Price', {exact: true});
        assert.equal(await price.inputValue(), '$145');
        await price.fill('$192');
        await preview.getByText('$192', {exact: true}).waitFor();
        await first.getByRole('button', {name: 'Restore example for Price', exact: true}).press('Enter');
        assert.equal(await price.inputValue(), '$145');
        assert.ok(await price.evaluate(el => el === document.activeElement));
        await price.fill('$181');
        await first.getByLabel('Price note', {exact: true}).fill('for two nights');
        await first.getByLabel('Button label', {exact: true}).fill('Ask about the patio');
        await guide.getByLabel('Pricing introduction', {exact: true}).fill('Breakfast and local tax included.');
        await next();
        await guide.getByLabel('Story text', {exact: true}).fill('Take the blue footbridge.\n\nLook for the elm.');
        await next();
        const answer = guide.getByRole('group', {name: 'FAQ 1'}).getByLabel('Answer', {exact: true});
        await answer.fill('Check in from two until five.');
        await preview.getByText('Check in from two until five.').waitFor();
        assert.ok(await preview.locator('details').first().evaluate(el => el.open));
        await checkLayout(guide);
        await next();
        await guide.getByLabel('Thank you message', {exact: true}).fill('We received your dates.');
        const storage = await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]));
        assert.doesNotMatch(storage, /blue footbridge|Check in from two|\$181/);
        await next();
        const editor = page.locator('dialog.visual-editor[open]');
        await editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible').getByText('$181', {exact: true}).waitFor();
        assert.equal(await page.locator('#builder-editor-form').getAttribute('data-unsaved'), 'true');
        const blocks = JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.deepEqual(blocks[1].plans[0].button, {label: 'Ask about the patio', url: '#contact'});
        assert.equal(blocks[1].plans[1].price, '$195');
        assert.equal(blocks[4].success_message, 'We received your dates.');
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design/);
        await publish(page, call, origin);
        const response = await call({public: true, path: '/'});
        assert.equal(response.status, 200);
        const html = Buffer.from(response.body, 'base64').toString();
        for (const text of ['Fox Glade', '$181', '$195', 'for two nights', 'Breakfast and local tax included.',
            'Ask about the patio', 'Take the blue footbridge.', 'Look for the elm.', 'Check in from two until five.']) {
            assert.ok(html.includes(text), text);
        }
        assert.doesNotMatch(html, /\$145|Sample rates|Take the gravel turn|between 3 and 7 pm|section_edits|data-copy=/);
    });

    test('Homepage sections can be kept in the draft without exposing them in the checked output', {timeout: 60000}, async t => {
        const {page, call} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Maple Row');
        await page.setViewportSize({width: 768, height: 900});
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const guide = page.getByRole('dialog', {name: 'Homepage setup'});
        const ready = () => guide.locator('[data-next]:enabled').waitFor();
        const next = () => guide.locator('[data-next]:enabled').press('Enter');
        const preview = guide.frameLocator('iframe:visible');
        await guide.locator('[data-design="courtyard"]').press('Enter');
        await next();
        await guide.getByRole('button', {name: /Edit sample sections/}).press('Enter');
        const hidden = 'Early estimate for Maple Row';
        await guide.getByRole('group', {name: 'Fact 1'}).getByLabel('Value', {exact: true}).fill(hidden);
        const hold = guide.getByRole('checkbox', {name: 'Keep in draft only'});
        await hold.press('Space');
        await ready();
        assert.equal(await preview.locator('[data-builder-block]').count(), 4);
        assert.equal(await preview.getByText(hidden).count(), 0);
        await hold.press('Space');
        await preview.getByText(hidden, {exact: true}).waitFor();
        await hold.press('Space');
        await next();
        await guide.getByLabel('Story text', {exact: true}).fill('The side entrance faces the orchard.');
        await ready();
        await preview.getByText('The side entrance faces the orchard.').waitFor();
        assert.ok(await preview.getByText('The side entrance faces the orchard.').evaluate(node => {
            const box = node.getBoundingClientRect();
            return box.bottom > 0 && box.top < node.ownerDocument.defaultView.innerHeight;
        }));
        await next();
        await guide.getByRole('textbox', {name: 'Section heading', exact: true}).fill('Tuesday by appointment');
        await guide.getByRole('textbox', {name: 'Point 1', exact: true}).fill('Tell us which time suits you.');
        await next();
        const answer = guide.getByLabel('Answer 1', {exact: true});
        assert.equal(await answer.inputValue(), 'Saturday open house');
        const use = guide.getByRole('button', {name: 'Use “Tuesday by appointment” from the page'});
        await use.press('Enter');
        assert.ok(await answer.evaluate(el => el === document.activeElement));
        assert.equal(await answer.inputValue(), 'Tuesday by appointment');
        assert.equal(await use.count(), 0);
        await answer.fill('Afternoon viewing');
        await guide.locator('[data-next]:enabled').waitFor();
        await guide.locator('[data-back]').press('Enter');
        await next();
        assert.equal(await answer.inputValue(), 'Afternoon viewing');
        assert.equal(await use.count(), 0);
        await guide.getByRole('button', {name: 'Restore example for Answer 1', exact: true}).press('Enter');
        await use.press('Enter');
        await guide.getByRole('textbox', {name: 'Message label', exact: true}).fill('Your preferred time');
        await guide.getByLabel('Thank you message').fill('Your viewing request is with us.');
        await next();
        const editor = page.locator('dialog.visual-editor[open]');
        await editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible')
            .getByText('The side entrance faces the orchard.').waitFor();
        const stack = page.locator('[data-stack-input]');
        const blocks = JSON.parse(await stack.inputValue());
        assert.equal(blocks[1].draft_only, true);
        assert.equal(blocks[1].facts[0].value, hidden);
        await editor.locator('[data-canvas-save]').press('Enter');
        await page.waitForURL(/\/builder\/pages\/\d+#design/);
        await page.reload();
        assert.deepEqual(JSON.parse(await stack.inputValue())[1], blocks[1]);
        await publish(page, call, origin);
        const response = await call({public: true, path: '/'});
        assert.equal(response.status, 200);
        const html = Buffer.from(response.body, 'base64').toString();
        assert.ok(html.includes('The side entrance faces the orchard.'));
        assert.ok(html.includes('Tuesday by appointment'));
        assert.doesNotMatch(html, /Early estimate for Maple Row|section-courtyard-facts|Saturday open house/);
        await visitAndEnquire(t, getBrowser(), call, origin);
        await page.goto(origin + '/services/10/forms');
        await page.getByRole('link', {name: /Sample Guest/}).press('Enter');
        await page.getByRole('heading', {name: 'Message from Sample Guest'}).waitFor();
        await page.getByText('Tuesday by appointment', {exact: true}).waitFor();
        await page.getByText('Is noon still open?', {exact: true}).waitFor();
    });

    test('Homepage sections select the exact preview item without making links, forms or scripts active', {timeout: 45000}, async t => {
        const {page} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Oak Hollow', {entry: 'dashboard'});
        await page.setViewportSize({width: 1340, height: 850});
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const guide = page.getByRole('dialog', {name: 'Homepage setup'});
        const ready = () => guide.locator('[data-next]:enabled').waitFor();
        await guide.locator('[data-design=rooms]').press('Enter');
        await ready();
        const preview = guide.frameLocator('iframe:visible');
        assert.equal(await guide.locator('iframe:visible').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await preview.locator('[data-setup-active]').count(), 0);
        await guide.locator('[data-next]').press('Enter');
        // Linux WebKit suppresses event handlers in the sandboxed document.
        // Exercise its native parent controls, keeping the same field and focus checks.
        const direct = getBrowser().browserType().name() !== 'webkit';
        assert.equal(await preview.locator('[data-setup-active]').count(), direct ? 1 : 0);
        const find = guide.getByRole('button', {name: 'Find page text'});
        const finder = guide.getByRole('dialog', {name: 'Find page text'});
        const search = finder.getByRole('searchbox');
        async function pick(text) {
            if (direct) return preview.getByText(text, {exact: true}).click();
            await find.press('Enter');
            await search.fill(text);
            await finder.getByRole('button').filter({hasText: text}).press('Enter');
        }
        await find.press('Enter');
        await search.fill('per night');
        assert.equal(await finder.getByRole('button').filter({hasText: 'per night'}).count(), 2);
        const match = finder.getByRole('button').filter({hasText: 'Package 2'});
        assert.ok((await match.innerText()).includes('The canopy suite'));
        await match.press('Enter');
        const first = guide.getByRole('group', {name: 'Package 1'}).getByLabel('Price note', {exact: true});
        const second = guide.getByRole('group', {name: 'Package 2'}).getByLabel('Price note', {exact: true});
        await assertFieldInView(second);
        if (direct) {
            await preview.getByText('per night', {exact: true}).first().click();
            await assertFieldInView(first);
            await preview.getByText('per night', {exact: true}).nth(1).click();
            await assertFieldInView(second);
        }
        await second.fill('per weekend');
        await ready();
        assert.equal(await first.inputValue(), 'per night');
        await preview.getByText('per weekend', {exact: true}).waitFor();
        await pick('Ask about the garden');
        await assertFieldInView(guide.getByRole('group', {name: 'Package 1'}).getByLabel('Button label', {exact: true}));
        await guide.getByRole('checkbox', {name: 'Keep in draft only'}).press('Space');
        await ready();
        await pick('Look for the lantern');
        const story = guide.getByRole('textbox', {name: 'Section heading', exact: true});
        await assertFieldInView(story);
        assert.equal(await story.inputValue(), 'Look for the lantern');
        await pick('Which room caught your eye?');
        await assertFieldInView(guide.getByLabel('Form heading', {exact: true}));
        await guide.getByRole('button', {name: 'Expand', exact: true}).press('Enter');
        assert.equal(await preview.locator('[data-setup-active]').count(), 0);
        await guide.getByRole('button', {name: 'Edit', exact: true}).press('Enter');
        await pick('A slower morning.');
        await assertFieldInView(guide.getByLabel('Headline', {exact: true}));
        await checkLayout(guide);
        page.once('dialog', prompt => prompt.accept());
        await guide.getByRole('button', {name: 'Close setup'}).press('Enter');
        await guide.waitFor({state: 'detached'});
        assert.equal(page.url(), origin + '/dashboard');
    });

    test('Homepage sections keep edits with their design and recover hidden errors at double text size', {timeout: 60000}, async t => {
        const {page} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Field Study');
        const mix = 'bakery:bakery.hero,bakery.pricing,rooms.pricing,pilates.form';
        await page.evaluate(value => sessionStorage.setItem('sitecritter.start-design', value), mix);
        await page.reload();
        await page.setViewportSize({width: 320, height: 800});
        await page.emulateMedia({colorScheme: 'dark'});
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const guide = page.getByRole('dialog', {name: 'Homepage setup'});
        const next = () => guide.locator('[data-next]:enabled').press('Enter');
        const back = () => guide.locator('[data-back]').press('Enter');
        const launch = guide.getByRole('button', {name: /Edit sample sections/});
        await next();
        await launch.press('Enter');
        const select = guide.getByRole('combobox', {name: 'Editing section', exact: true});
        assert.equal(await select.locator('option').count(), 2);
        const price = guide.getByRole('group', {name: 'Package 1'}).getByLabel('Price', {exact: true});
        const original = await price.inputValue();
        await select.selectOption('2');
        assert.equal(await price.inputValue(), '$145');
        await price.fill('');
        await guide.locator('[aria-invalid=true]').waitFor();
        assert.ok(await guide.locator('[data-next]').isDisabled());
        await select.selectOption('1');
        assert.equal(await price.inputValue(), original);
        await guide.getByRole('button', {name: 'Return to field'}).press('Enter');
        await assertFieldInView(price);
        await price.fill('$232');
        await guide.locator('[data-next]:enabled').waitFor();
        const find = guide.getByRole('button', {name: 'Find page text'});
        await find.press('Enter');
        const finder = guide.getByRole('dialog', {name: 'Find page text'});
        const search = finder.getByRole('searchbox');
        await search.fill('No evening price here');
        await finder.getByText(/No matching text/).waitFor();
        await search.fill('$232');
        assert.ok(await finder.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        await search.press('Enter');
        await assertFieldInView(price);
        await checkLayout(guide);
        await guide.getByRole('button', {name: 'Back to opening'}).press('Enter');
        await back();
        await guide.locator('[data-design=flowers]').press('Enter');
        await next();
        await launch.press('Enter');
        assert.equal(await select.locator('option').count(), 3);
        assert.equal(await guide.locator('[data-copy$=".price"]').count(), 0);
        await back();
        await back();
        await guide.locator('[data-kept]').press('Enter');
        await next();
        await launch.press('Enter');
        assert.equal(await price.inputValue(), original);
        await next();
        assert.equal(await price.inputValue(), '$232');
        await next();
        const choice = guide.getByLabel('Answer 1', {exact: true});
        await guide.getByLabel('Answer 4', {exact: true}).fill('Suggest another class');
        await choice.fill('Morning flow');
        await guide.getByRole('alert').filter({hasText: /distinct/}).waitFor();
        await back();
        await guide.getByRole('button', {name: 'Return to field'}).press('Enter');
        await assertFieldInView(choice);
        await choice.fill('Afternoon practice');
        await guide.locator('[data-next]:enabled').waitFor();
        await checkLayout(guide);
        await next();
        await page.locator('dialog.visual-editor[open]').waitFor();
        const blocks = JSON.parse(await page.locator('[data-stack-input]').inputValue());
        assert.equal(blocks[1].plans[0].price, original);
        assert.equal(blocks[2].plans[0].price, '$232');
        assert.deepEqual(blocks[3].choice.options, ['Afternoon practice', 'Morning flow', 'Slow stretch', 'Suggest another class']);
    });
}
