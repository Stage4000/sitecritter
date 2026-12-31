import assert from 'node:assert/strict';
import {test} from 'node:test';
import {publish, registerBuilderOwner} from './builder-starter-journey.mjs';

const sites = [
    {
        name: 'Neighborhood Auto Repair', title: 'Repairs on your terms', edited: 'The corner workshop',
        service: 'What brings you in?', link: 'Describe a problem', path: '/appointment', contact: 'Plan a drop-off',
        question: 'What would you like us to look at?', answer: 'Diagnostics', field: 'Vehicle and visit details',
        message: 'The cabin fan started tapping last week. Would Tuesday work?',
        send: 'Send visit request', confirmation: 'Your request reached the service desk. The appointment still needs confirmation.',
    },
    {
        name: 'Advisory Studio', title: 'A room for decisions', edited: 'One direction for the team',
        service: 'Who needs to be in the room?', link: 'Discuss a workshop', path: '/contact', contact: 'What are you weighing up?',
        question: 'Which format are you considering?', answer: 'A team workshop', field: 'Your decision and timing',
        message: 'Six of us need to choose a new location in September.',
        send: 'Send brief', confirmation: 'We received your brief. We’ll discuss fit and scope before scheduling any work.',
    },
];

async function visitorPage(t, browser, call, origin, site) {
    const visitor = await browser.newPage({javaScriptEnabled: false, viewport: {width: 320, height: 800}});
    visitor.setDefaultTimeout(8500);
    t.after(() => visitor.close());
    const host = 'https://site.customer-1.invalid';
    const traffic = [];
    await visitor.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
        let reply;
        if (request.method() === 'GET' && url.origin === host) {
            reply = await call({public: true, path: url.pathname});
            if (reply.status === 308) {
                assert.equal(reply.headers.Location, host + url.pathname + '/');
                return route.fulfill({status: 200, headers: {refresh: '0;url=' + reply.headers.Location}, body: ''});
            }
        } else if (request.method() === 'POST' && url.origin === origin && /^\/forms\/submit\/20\/\d+$/.test(url.pathname)) {
            const fields = Object.fromEntries(new URLSearchParams(request.postData()));
            reply = await call({visitor: true, path: url.pathname, form: fields});
            traffic.push([reply.status, reply.headers['Cache-Control']]);
        } else {
            traffic.push(['unexpected', url.pathname]);
            return route.abort();
        }
        await route.fulfill({status: reply.status, headers: reply.headers, body: Buffer.from(reply.body, 'base64')});
    });
    await visitor.goto(host + '/');
    await visitor.getByRole('heading', {name: site.edited, exact: true}).waitFor();
    if (site.name === 'Advisory Studio') {
        await visitor.setViewportSize({width: 1200, height: 900});
        const ribbon = visitor.locator('[data-layout="briefing-ribbon"] .builder-structured-list');
        assert.ok(await ribbon.evaluate(el => {
            const last = el.lastElementChild.getBoundingClientRect();
            return last.top === el.firstElementChild.getBoundingClientRect().top &&
                Math.abs(last.right - el.getBoundingClientRect().right) < 2;
        }), 'Three edited steps should fill the Bootstrap row');
        await visitor.setViewportSize({width: 320, height: 800});
    }
    await visitor.locator('main .hero a').press('Enter');
    await visitor.getByRole('heading', {name: site.service, exact: true}).waitFor();
    const action = visitor.getByRole('link', {name: site.link, exact: true});
    assert.equal(await action.getAttribute('href'), site.path);
    await action.press('Enter');
    await visitor.getByRole('heading', {name: site.contact, exact: true}).waitFor();
    await visitor.locator('main .hero a').press('Enter');
    await visitor.waitForURL(host + site.path + '/#contact');
    const form = visitor.locator('#contact form');
    await form.getByText(site.question, {exact: false}).first().waitFor();
    await form.getByLabel('Name', {exact: true}).fill('Sample Guest');
    await form.getByLabel('Email', {exact: true}).fill('guest@example.invalid');
    const option = form.getByRole('radio', {name: site.answer, exact: true});
    assert.ok(await form.getByRole('radio', {name: 'Skip this question'}).isVisible());
    await option.press('Space');
    assert.ok(await option.isChecked());
    await form.getByRole('textbox', {name: site.field, exact: true}).fill(site.message);
    await form.getByRole('button', {name: site.send}).press('Enter');
    await visitor.getByRole('heading', {name: 'Message received'}).waitFor();
    await visitor.getByText(site.confirmation, {exact: true}).waitFor();
    assert.deepEqual(traffic, [[200, 'private, no-store']]);
    const receipt = await visitor.locator('body').innerText();
    assert.ok(!receipt.includes('guest@example.invalid') && !receipt.includes(site.message));
}

export function serviceStarterCases({getBrowser, root, origin, install, reveal}) {
    for (const site of sites) test('Service starter from visual edit to owner inbox · ' + site.name, {timeout: 60000}, async t => {
        const {page, call, base} = await registerBuilderOwner(t, getBrowser(), root, origin, 'Bridge Street');
        const card = page.locator('.site-builder-inset, .starter-design').filter({has: page.getByText(site.name, {exact: true})}).last();
        await reveal(card);
        const [tab] = await Promise.all([page.waitForEvent('popup'), card.locator('.starter-sample').press('Enter')]);
        try {
            tab.setDefaultTimeout(8500);
            await tab.getByRole('heading', {name: site.title, exact: true}).waitFor();
            await tab.locator('.hero a').press('Enter');
            await tab.getByRole('link', {name: site.link, exact: true}).press('Enter');
            await tab.getByRole('heading', {name: site.contact, exact: true}).waitFor();
            assert.equal(await tab.locator('form, script').count(), 0);
            await tab.getByText('Sending is off in preview.').waitFor();
        } finally {
            await tab.close();
        }
        await install(page, site.name);
        const edit = page.locator('a[href^="' + base + '/pages/"]').filter({hasText: /Edit/}).first();
        await reveal(edit);
        await edit.press('Enter');
        const canvas = page.getByRole('dialog', {name: 'Visual editor'});
        const preview = text => canvas.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible')
            .getByRole('heading', {name: text, exact: true}).waitFor();
        await preview(site.title);
        const heading = canvas.locator('.visual-fields .studio-heading-field input').first();
        await heading.fill(site.edited);
        await heading.press('Tab');
        await preview(site.edited);
        await canvas.locator('[data-canvas-undo]').press('Enter');
        await preview(site.title);
        await canvas.locator('[data-canvas-redo]').press('Enter');
        await preview(site.edited);
        await canvas.locator('[data-canvas-save]').press('Enter');
        await canvas.locator('[data-canvas-save-state][data-state=saved]').waitFor();
        await page.reload();
        await preview(site.edited);
        await publish(page, call, origin);
        await page.getByRole('status').filter({hasText: /Checked release selected/}).waitFor();
        await visitorPage(t, getBrowser(), call, origin, site);
        await page.goto(origin + '/services/10/forms');
        await page.getByRole('link', {name: /Sample Guest/}).press('Enter');
        await page.getByRole('heading', {name: 'Message from Sample Guest'}).waitFor();
        await page.getByText(site.answer, {exact: true}).waitFor();
        await page.getByText(site.message, {exact: true}).waitFor();
    });
}
