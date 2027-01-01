import assert from 'node:assert/strict';
import {createHash} from 'node:crypto';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {createInterface} from 'node:readline';

async function reveal(locator) {
    const disclosures = locator.locator('xpath=ancestor::details');
    for (const details of await disclosures.all()) {
        if (!await details.evaluate(el => el.open)) await details.locator(':scope > summary').press('Enter');
    }
}

export async function registerBuilderOwner(t, browser, root, origin, business, {entry = 'builder', withoutDomain = false, javaScriptEnabled = true} = {}) {
    const page = await browser.newPage({viewport: {width: 390, height: 844}, javaScriptEnabled});
    const child = spawn(process.env.PHP_BINARY || 'php', [resolve(root, 'tests/Browser/builder-starter-journey.php')]);
    const lines = createInterface({input: child.stdout})[Symbol.asyncIterator]();
    const completion = once(child, 'close');
    let stderr = '';
    child.stderr.on('data', data => { stderr += data; });
    async function call(input) {
        child.stdin.write(JSON.stringify(input) + '\n');
        const line = await lines.next();
        assert.ok(!line.done, stderr);
        return JSON.parse(line.value);
    }
    page.setDefaultTimeout(8500);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    t.after(async () => {
        await page.close();
        child.stdin.end();
        assert.equal((await completion)[0], 0, stderr);
        assert.deepEqual(errors, []);
    });
    const base = '/services/10/builder';
    await page.context().route('**/*', async route => {
        const req = route.request();
        const url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType: 'text/css', body: readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
        }
        assert.equal(url.origin, origin);
        if (url.pathname.startsWith('/assets/')) {
            const file = resolve(root, 'public', '.' + url.pathname);
            assert.ok(file.startsWith(resolve(root, 'public/assets') + '/'));
            return route.fulfill({path: file});
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
        const headers = await req.allHeaders();
        const contentType = headers['content-type'] || '';
        const fields = contentType.startsWith('multipart/form-data')
            ? await new Response(req.postDataBuffer(), {headers: {'Content-Type': contentType}}).formData()
            : new URLSearchParams(req.postData() || '');
        const response = await call({method: req.method(), path: url.pathname, query: Object.fromEntries(url.searchParams),
            form: Object.fromEntries(fields),
            headers: {HTTP_ACCEPT: headers.accept || '', HTTP_X_REQUESTED_WITH: headers['x-requested-with'] || ''}});
        if (response.headers.Location) {
            const next = new URL(response.headers.Location, url);
            assert.equal(next.origin, origin);
            return route.fulfill({status: 200, headers: {refresh: '0; url=' + next.href}, body: ''});
        }
        return route.fulfill({status: response.status, headers: response.headers, body: Buffer.from(response.body, 'base64')});
    });

    await page.goto(origin + '/register?plan=1');
    await page.getByLabel('Business name').fill(business);
    await page.getByLabel('Full name').fill('Synthetic Owner');
    await page.getByLabel('Email', {exact: true}).fill('owner@example.invalid');
    await page.getByLabel('Password', {exact: true}).fill('only-a-fixture-password');
    await page.locator('form[action="/register"] button[type=submit]').click();
    await page.waitForURL('**/catalog?plan=1*');
    await page.getByText('Synthetic Builder Plan', {exact: false}).first().waitFor();
    assert.equal((await call({activate: true, without_domain: withoutDomain})).status, 204);
    await page.goto(origin + ({dashboard: '/dashboard', website: '/services/10', builder: base})[entry]);
    return {page, call, base};
}

async function chooseStarter(t, browser, root, origin, business, starter, preview) {
    const {page, call, base} = await registerBuilderOwner(t, browser, root, origin, business);
    const design = page.locator('.site-builder-inset, .starter-design').filter({has: page.getByText(starter, {exact: true})}).last();
    await reveal(design);
    if (preview) await preview(page, design);
    const confirm = design.locator('[name=confirm_replace]');
    await reveal(confirm);
    await confirm.press('Space');
    await design.locator('form[action$="/templates/apply"] button[type=submit]').press('Enter');
    await page.getByText(/Template applied/).first().waitFor();
    const edit = page.locator('a[href^="' + base + '/pages/"]').filter({hasText: /Edit/}).first();
    await reveal(edit);
    await edit.click();
    await page.waitForURL(/\/builder\/pages\/\d+#design$/);
    const workspace = page.getByRole('dialog', {name: 'Visual editor'});
    await workspace.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible').locator('.hero').waitFor();
    return {page, call, workspace};
}

async function openStarter(t, browser, root, origin, business, starter) {
    const {page, call, workspace} = await chooseStarter(t, browser, root, origin, business, starter);
    // Page setup still offers the original form after entering through the visual editor.
    await workspace.getByRole('button', {name: 'Page setup'}).press('Enter');
    await workspace.locator('[data-page-advanced]').press('Enter');
    await page.waitForURL(/\/builder\/pages\/\d+$/);
    const editor = page.url();
    const heading = page.locator('.studio-heading-field input').first();
    await reveal(heading);
    const save = async () => {
        await Promise.all([page.waitForResponse(r => r.request().method() === 'POST' && r.url() === editor),
            page.locator('#builder-save-button').click()]);
    };
    return {page, editor, heading, save, call};
}

export async function publish(page, call, origin) {
    assert.notEqual((await call({public: true, path: '/'})).status, 200);
    await page.goto(origin + '/services/10/builder/releases');
    await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
    await Promise.all([page.waitForResponse(r => r.request().method() === 'POST'),
        page.getByRole('button', {name: 'Publish checked release', exact: true}).click()]);
}

async function reviewDinnerMenu(page, origin) {
    await page.goto(origin + '/services/10/builder');
    await page.getByRole('button', {name: 'Review prices', exact: true}).press('Enter');
    const prices = page.locator('.builder-price-pair > span > bdi');
    await prices.first().waitFor();
    assert.deepEqual(await prices.allTextContents(), ['$12', '$24', '$9']);
    const menu = page.getByRole('article', {name: 'Menu', exact: true});
    const [tab] = await Promise.all([
        page.waitForEvent('popup'),
        menu.getByRole('link', {name: /Roast fennel/}).press('Enter'),
    ]);
    try {
        tab.setDefaultTimeout(8500);
        const editor = tab.getByRole('dialog', {name: 'Visual editor'});
        const amount = editor.getByLabel('Package 2 price', {exact: true});
        await amount.waitFor();
        assert.equal(await tab.evaluate(() => window.opener), null);
        assert.ok(await amount.evaluate(el => el.matches(':focus') && el.value.slice(el.selectionStart, el.selectionEnd) === '$24'));
        const preview = editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible');
        const dish = preview.locator('.builder-price-card').filter({hasText: 'Roast fennel'});
        await tab.keyboard.insertText('$28');
        await tab.keyboard.press('Tab');
        await dish.getByText('$28', {exact: true}).waitFor();
        await editor.locator('[data-canvas-undo]').press('Enter');
        await dish.getByText('$24', {exact: true}).waitFor();
        await editor.locator('[data-canvas-redo]').press('Enter');
        await dish.getByText('$28', {exact: true}).waitFor();
        await editor.locator('[data-canvas-save]').press('Enter');
        await editor.locator('[data-canvas-save-state][data-state=saved]').waitFor();
    } finally {
        await tab.close();
    }
    await page.getByRole('button', {name: 'Refresh prices'}).press('Enter');
    await page.locator('.builder-price-pair').getByText('$28', {exact: true}).waitFor();
    assert.deepEqual(await prices.allTextContents(), ['$12', '$28', '$9']);
}

export async function portfolioJourney(t, browser, root, origin, edition) {
    const {name, title, next, contact, action, edited} = edition;
    const {page, workspace, call} = await chooseStarter(t, browser, root, origin, 'Daylight Studio', name, async (page, design) => {
        const [tab] = await Promise.all([page.waitForEvent('popup'), design.locator('.starter-sample').press('Enter')]);
        try {
            tab.setDefaultTimeout(8500);
            await tab.getByRole('heading', {name: title, exact: true}).waitFor();
            assert.equal(await tab.evaluate(() => window.opener), null);
            await tab.locator('main .hero a').press('Enter');
            await tab.getByRole('heading', {name: next, exact: true}).waitFor();
            assert.match(tab.url(), /\/templates\/\d+\/preview\?page=\d+$/);
            await tab.locator('main .hero a').press('Enter');
            await tab.getByRole('heading', {name: contact, exact: true}).waitFor();
            assert.equal(await tab.locator('form,script').count(), 0);
            await tab.getByText('Sending is off in preview.').waitFor();
        } finally {
            await tab.close();
        }
    });
    const heading = workspace.locator('.visual-fields .studio-heading-field input').first();
    const liveTitle = text => workspace.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible')
        .getByRole('heading', {name: text, exact: true}).waitFor();
    assert.equal(await heading.inputValue(), title);
    await heading.fill(edited);
    await heading.press('Tab');
    await liveTitle(edited);
    await workspace.locator('[data-canvas-undo]').press('Enter');
    await liveTitle(title);
    await workspace.locator('[data-canvas-redo]').press('Enter');
    await liveTitle(edited);
    await workspace.locator('[data-canvas-save]').press('Enter');
    await workspace.locator('[data-canvas-save-state][data-state=saved]').waitFor();
    await page.reload();
    await liveTitle(edited);
    if (edition.inquiry) await reviewDinnerMenu(page, origin);
    await publish(page, call, origin);
    await page.getByRole('status').filter({hasText: /Checked release selected/}).waitFor();

    const visitor = await browser.newPage({viewport: {width: 320, height: 680}, javaScriptEnabled: false});
    visitor.setDefaultTimeout(8500);
    const traffic = [], redirects = [];
    const host = 'https://site.customer-1.invalid';
    try {
        await visitor.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            if (url.origin !== host || request.method() !== 'GET') {
                traffic.push(request.url());
                return route.abort();
            }
            if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            const response = await call({public: true, path: url.pathname});
            // Playwright only routes the first request of a redirect. Assert
            // the real 308, then keep the next hop inside this offline fixture.
            if (response.status === 308) {
                assert.equal(response.headers.Location, host + url.pathname + '/');
                redirects.push(url.pathname);
                return route.fulfill({status: 200, headers: {refresh: '0;url=' + response.headers.Location}, body: ''});
            }
            assert.equal(response.status, 200, url.pathname);
            await route.fulfill({status: response.status, headers: response.headers, body: Buffer.from(response.body, 'base64')});
        });
        await visitor.goto(host + '/');
        for (const label of [edited, next, contact]) {
            await visitor.getByRole('heading', {name: label, exact: true}).waitFor();
            if (edition.inquiry && label === next) {
                assert.deepEqual(await visitor.locator('.builder-price-value').allTextContents(), ['$12', '$28', '$9']);
                const faq = visitor.locator('summary').filter({hasText: 'Does sending a request save my place?'});
                await faq.press('Enter');
                assert.ok(await visitor.getByText('A request starts a conversation.', {exact: false}).isVisible());
            }
            assert.equal(await visitor.locator('.preview-banner').count(), 0);
            assert.equal(await visitor.locator('a[href*="/templates/"]').count(), 0);
            for (const image of await visitor.locator('main img').all()) {
                assert.match(await image.getAttribute('src'), /^\/media\/[a-f0-9]{64}\.webp$/);
                // A scriptless Firefox document can leave decode() pending.
                // Scroll lazy photos into view and check the rendered resource.
                await image.scrollIntoViewIfNeeded();
                await visitor.waitForFunction(el => el.complete, await image.elementHandle());
                assert.ok(await image.evaluate(el => el.naturalWidth > 0 && el.naturalHeight > 0));
            }
            await visitor.locator('main .hero a').press('Enter');
        }
        await visitor.waitForURL(/#contact$/);
        const submit = visitor.getByRole('button', {name: action, exact: true});
        await submit.focus();
        if (edition.inquiry) {
            const writes = [];
            await visitor.route(origin + '/forms/submit/20/*', async route => {
                const req = route.request(), url = new URL(req.url());
                if (req.method() !== 'POST' || url.search || !/^\/forms\/submit\/20\/\d+$/.test(url.pathname)) {
                    traffic.push(req.url());
                    return route.abort();
                }
                const response = await call({visitor: true, path: url.pathname, form: Object.fromEntries(new URLSearchParams(req.postData()))});
                writes.push([response.status, response.headers['Cache-Control']]);
                return route.fulfill({status: response.status, headers: response.headers, body: Buffer.from(response.body, 'base64')});
            });
            const form = visitor.locator('#contact form');
            assert.equal(await form.locator('input:checked').count(), 0);
            await form.getByLabel('Name', {exact: true}).fill('Morgan Field');
            await form.getByLabel('Email', {exact: true}).fill('gather@example.invalid');
            await form.getByRole('radio', {name: edition.inquiry, exact: true}).press('Space');
            await form.locator('textarea').fill('Is the long table available next Friday?');
            await submit.press('Enter');
            await visitor.getByRole('heading', {name: 'Message received'}).waitFor();
            assert.deepEqual(writes, [[200, 'private, no-store']]);
            assert.match(await visitor.locator('body').innerText(), /No seats have been reserved/);
            assert.doesNotMatch(await visitor.locator('body').innerText(), /gather@example|available next Friday/);
            await page.goto(origin + '/services/10/forms');
            const receipt = page.getByRole('link', {name: /Morgan Field.*Read message/});
            assert.equal(await receipt.count(), 1);
            await receipt.press('Enter');
            assert.equal(await page.locator('.message-choice dd').innerText(), edition.inquiry);
            assert.equal(await page.locator('.message-body').innerText(), 'Is the long table available next Friday?');
        }
        assert.deepEqual(redirects, edition.routes);
        assert.deepEqual(traffic, []);
    } finally {
        await visitor.close();
    }
}

export async function starterJourney(t, browser, root, origin, output) {
    const {page, editor, heading, save, call} = await openStarter(t, browser, root, origin, 'Clay Studio', 'Pottery Workshop');
    assert.equal(await heading.inputValue(), 'Make a cup by hand');
    const title = 'Make your first porcelain cup';
    await heading.fill(title);
    const artwork = page.getByLabel('Show illustration when there is no photo');
    await reveal(artwork);
    assert.equal(await artwork.isChecked(), true);
    await artwork.press('Space');
    await save();
    await page.goto(editor + '/preview');
    assert.equal(await page.locator('h1').innerText(), title);
    assert.equal(await page.locator('[data-illustrated]').count(), 0);
    assert.equal(await page.locator('svg.hero-print').count(), 0);
    await page.goto(editor);
    await reveal(artwork);
    assert.equal(await artwork.isChecked(), false);
    await artwork.press('Space');
    await save();
    await page.goto(editor + '/preview');
    await page.locator('.hero[data-illustrated]').waitFor();
    const print = page.locator('.hero svg.hero-print[aria-hidden=true][focusable=false]');
    assert.ok(await print.isVisible());
    const shape = await print.evaluate(el => el.outerHTML);
    if (output) await page.screenshot({path: resolve(output, 'edited-pottery-preview.png'), fullPage: true});
    await publish(page, call, origin);
    for (const [path, text] of [['/', title], ['/workshops/', 'Two ways into clay'], ['/visit/', 'First visit']]) {
        const response = await call({public: true, path});
        assert.equal(response.status, 200, path);
        const html = Buffer.from(response.body, 'base64').toString();
        assert.ok(html.includes(text), path);
        if (path === '/') {
            assert.ok(html.includes('data-illustrated'));
            const saved = await page.evaluate(text => {
                const doc = new DOMParser().parseFromString(text, 'text/html');
                return doc.querySelector('.hero svg.hero-print')?.outerHTML;
            }, html);
            assert.equal(saved, shape);
        }
    }
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
}

export async function guesthouseJourney(t, browser, root, origin, output) {
    const {page, editor, heading, save, call} = await openStarter(t, browser, root, origin, 'Brook House', 'Guesthouse and Local Stay');
    assert.equal(await heading.inputValue(), 'A woodland stay');
    const title = 'Three nights in the woods';
    await heading.fill(title);
    await save();
    await page.goto(editor + '/preview');
    assert.equal(await page.locator('h1').textContent(), title);
    const image = page.locator('.hero img');
    assert.ok(await image.evaluate(el => el.naturalWidth > 0 && el.alt.includes('timber cabin')));
    if (output) await page.screenshot({path: resolve(output, 'edited-guesthouse-preview.png')});
    await publish(page, call, origin);

    for (const [path, headingText, illustration] of [['/', title, 'hero'], ['/stay/', 'Garden or treetops?', 'detail'], ['/visit/', 'The last mile', null]]) {
        const response = await call({public: true, path});
        assert.equal(response.status, 200, path);
        const html = Buffer.from(response.body, 'base64').toString();
        assert.ok(html.includes(headingText), path);
        assert.ok(!html.includes('/assets/builder-demos/'));
        if (illustration) {
            const bytes = readFileSync(resolve(root, 'public/assets/builder-demos/stay-' + illustration + '.webp'));
            const asset = '/media/' + createHash('sha256').update(bytes).digest('hex') + '.webp';
            assert.ok(html.includes('src="' + asset + '"'));
            const download = await call({public: true, path: asset});
            assert.equal(download.status, 200);
            assert.ok(Buffer.from(download.body, 'base64').equals(bytes));
        } else {
            assert.match(html, /href="#contact"/);
            assert.match(html, /id="contact"/);
            assert.match(html, /Ask about a stay/);
        }
    }
}
