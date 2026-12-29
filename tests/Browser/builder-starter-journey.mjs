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

export async function registerBuilderOwner(t, browser, root, origin, business, {entry = 'builder', withoutDomain = false} = {}) {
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
    const page = await browser.newPage({viewport: {width: 390, height: 844}});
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

async function openStarter(t, browser, root, origin, business, starter) {
    const {page, call, base} = await registerBuilderOwner(t, browser, root, origin, business);
    const design = page.locator('.site-builder-inset, .starter-design').filter({has: page.getByText(starter, {exact: true})}).last();
    await reveal(design);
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
