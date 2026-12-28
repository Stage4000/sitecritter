import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide the local Bootstrap stylesheet.');
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const origin = 'https://store-workspace.example.test', base = '/services/10/store';
const csrf = { _csrf: 'store-fixture-token' };
const product = { ...csrf, name: 'Studio mug', sku: 'MUG-01', description: 'Private ceramic mug', price: '19.90', available: '1', revision: '0' };
const reports = [];
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => {
    await browser?.close();
    if (process.env.STORE_WORKSPACE_REPORT) writeFileSync(resolve(process.env.STORE_WORKSPACE_REPORT), JSON.stringify({
        scope: 'Production private Store routes/views on disposable SQLite with real panel assets; no provider or human acceptance', reports,
    }, null, 2) + '\n');
});

async function environment(t, { width, javascript, theme = 'light' }) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./store-estimates-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    const completed = once(child, 'exit');
    let stderr = '', pending = Promise.resolve();
    child.stderr.on('data', value => { stderr += value; });
    assert.equal(JSON.parse((await lines.next()).value).ready, true, stderr);
    const fixture = input => {
        const next = pending.then(async () => {
            child.stdin.write(JSON.stringify(input) + '\n');
            const line = await lines.next(); assert.equal(line.done, false, stderr);
            return JSON.parse(line.value);
        });
        pending = next.catch(() => {});
        return next;
    };
    const context = await browser.newContext({ viewport: { width, height: 1000 }, javaScriptEnabled: javascript, colorScheme: theme });
    if (javascript) await context.addInitScript(value => {
        try { localStorage.setItem('sitecritter:appearance', value); }
        catch { /* The browser may create an opaque initial popup document. */ }
    }, theme);
    const responses = [], posts = [], errors = [];
    context.on('page', candidate => candidate.on('pageerror', error => errors.push(error.message)));
    t.after(async () => {
        await context.close(); await pending;
        child.stdin.end(); assert.equal((await completed)[0], 0, stderr); assert.equal(stderr, ''); assert.deepEqual(errors, []);
    });
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ body: bootstrap, contentType: 'text/css' });
        assert.equal(url.origin, origin, 'No external/provider request.');
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        // These journeys exercise the existing native form and recovery contract.
        if (['/assets/store-product-save.js', '/assets/store-settings-save.js'].includes(url.pathname)) return route.abort();
        if (url.pathname.startsWith('/assets/')) return route.fulfill({
            body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
            contentType: url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.js') ? 'text/javascript' : 'image/webp',
        });
        assert.match(url.pathname, /^\/services\/(10|11)\/store(?:\/[a-z0-9/-]+)?$/);
        if (request.method() === 'POST') posts.push(url.pathname);
        const result = await fixture({ method: request.method(), path: url.pathname + url.search, formEncoded: request.postData() || '' });
        responses.push(result);
        if (result.headers.Location) {
            const target = new URL(result.headers.Location, url); assert.equal(target.origin, origin);
            return route.fulfill({ status: 200, contentType: 'text/html', headers: { refresh: `0; url=${target.href}` }, body: '' });
        }
        return route.fulfill({ status: result.status, headers: result.headers, body: result.body });
    });
    const page = await context.newPage(); page.setDefaultTimeout(6000);
    return { page, context, fixture, responses, posts };
}

async function keyboard(page, target) {
    await target.focus();
    assert.equal(await target.evaluate(element => element === document.activeElement), true);
    assert.ok(await target.evaluate(element => {
        const style = getComputedStyle(element);
        return element.getBoundingClientRect().height >= 44 && ((style.outlineStyle !== 'none' && parseFloat(style.outlineWidth) > 0) || style.boxShadow !== 'none');
    }), 'Store navigation/action has a large visible keyboard focus target.');
    await page.keyboard.press('Enter');
}
async function fits(page) {
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'No page-level horizontal overflow.');
    if (page.viewportSize().width === 390) {
        assert.ok(await page.locator('.site-module-header').evaluate(header => {
            const available = header.getBoundingClientRect().width;
            return header.firstElementChild.getBoundingClientRect().width >= available - 1;
        }), 'Mobile Store context and description use full width above the primary action.');
    }
    for (const field of await page.locator('.site-filter-field').all()) {
        if (!await field.isVisible()) continue;
        const geometry = await field.evaluate(element => {
            const label = element.querySelector('label').getBoundingClientRect();
            const input = element.querySelector('input,select').getBoundingClientRect();
            return { labelBottom: label.bottom, inputTop: input.top, inputHeight: input.height };
        });
        assert.ok(geometry.inputHeight >= 44 && geometry.inputHeight <= 64, 'Filter controls keep a compact, accessible height.');
        assert.ok(geometry.inputTop >= geometry.labelBottom && geometry.inputTop - geometry.labelBottom < 24, 'Each filter label remains grouped with its control.');
    }
}
async function tabs(page, current) {
    const nav = page.getByRole('navigation', { name: 'Store navigation', exact: true });
    assert.equal(await nav.count(), 1);
    for (const [label, suffix] of [['Products', 'products'], ['Estimates', 'estimates'], ['Quotes', 'quotes'], ['Settings', 'settings']]) {
        const link = nav.getByRole('link', { name: label, exact: true });
        assert.equal(await link.count(), 1); assert.equal(new URL(await link.getAttribute('href'), origin).pathname, base + '/' + suffix);
        assert.equal(await link.getAttribute('aria-current'), label === current ? 'page' : null);
    }
    assert.equal((await page.locator('.site-module-context').textContent()).trim(), 'Store · Synthetic Site');
    assert.equal(await nav.getByRole('link', { name: /builder|design|orders|checkout/i }).count(), 0, 'Daily Store tasks stay separate from design and unsupported commerce.');
}
async function capture(page, section, width, theme) {
    reports.push({ section, width, theme, ...await page.evaluate(() => ({
        height: document.documentElement.scrollHeight,
        headingTop: Math.round(document.querySelector('h1').getBoundingClientRect().top + scrollY),
        tabsTop: Math.round(document.querySelector('[aria-label="Store navigation"]').getBoundingClientRect().top + scrollY),
        primaryActions: [...document.querySelectorAll('.site-module-header .btn-primary')].map(element => element.textContent.trim()),
        forms: [...document.forms].map(form => ({ method: form.method, action: form.getAttribute('action'),
            fields: [...form.elements].filter(field => field.name).map(field => ({name: field.name, type: field.type, value: field.value})) })),
    })) });
    if (process.env.STORE_WORKSPACE_SCREENSHOTS) {
        mkdirSync(process.env.STORE_WORKSPACE_SCREENSHOTS, { recursive: true });
        await page.screenshot({ path: resolve(process.env.STORE_WORKSPACE_SCREENSHOTS, `${section}-${width}-${theme}.png`), fullPage: true });
    }
}
async function seed(fixture) {
    assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: product })).status, 302);
    assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: { ...product, name: 'Canvas tote', sku: 'TOTE-01', available: '0' } })).status, 302);
}
function unchangedCommerce(state) {
    assert.equal(state.jobs.length, 0); assert.deepEqual(state.published, ['.', '..']);
    assert.equal(state.website_store_variants.length, 0);
}

for (const [width, javascript, theme] of [[390, false, 'light'], [1440, true, 'dark']]) {
    test(`owned Store tabs connect catalog, working estimates, saved quotes and settings at ${width}px`, { timeout: 45000 }, async t => {
        const { page, fixture, responses, posts } = await environment(t, { width, javascript, theme });
        await seed(fixture);
        await page.goto(origin + base + '/products'); await tabs(page, 'Products');
        assert.equal(await page.locator('.site-module-header').getByRole('link', { name: 'Add product', exact: true }).count(), 1);
        assert.equal(await page.getByRole('link', { name: 'Prepare quote for Canvas tote', exact: true }).count(), 0);
        const before = responses.at(-1).state;
        await fits(page); await capture(page, 'products', width, theme);
        await keyboard(page, page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Estimates', exact: true }));
        await page.waitForURL(origin + base + '/estimates'); await tabs(page, 'Estimates');
        assert.equal(await page.getByRole('link', { name: 'Start an estimate', exact: true }).count(), 1);
        assert.equal(await page.getByRole('heading', { name: 'No working estimates yet', exact: true }).count(), 1);
        await fits(page); await capture(page, 'estimates', width, theme);
        await keyboard(page, page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Quotes', exact: true }));
        await page.waitForURL(origin + base + '/quotes'); await tabs(page, 'Quotes');
        assert.equal(await page.getByRole('heading', { name: 'Saved quotes', exact: true }).count(), 1);
        assert.equal(await page.getByRole('heading', { name: 'No saved quotes yet', exact: true }).count(), 1);
        const filters = page.locator('details.site-filter-disclosure');
        assert.equal(await filters.getAttribute('open'), null, 'Unfiltered quotes prioritize the saved list.');
        await filters.locator('summary').press('Enter');
        assert.equal(await filters.getByLabel('Saved from', { exact: true }).isVisible(), true);
        await fits(page);
        await filters.locator('summary').press('Enter');
        assert.equal(await page.locator('.site-module-header').getByRole('link', { name: 'Choose a product to quote', exact: true }).getAttribute('href'), base + '/products');
        await fits(page); await capture(page, 'quotes', width, theme);
        await keyboard(page, page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Settings', exact: true }));
        await page.waitForURL(origin + base + '/settings'); await tabs(page, 'Settings');
        assert.equal(await page.getByRole('button', { name: 'Save settings', exact: true }).count(), 1);
        assert.equal(await page.getByLabel('Low-stock threshold', { exact: true }).inputValue(), '0');
        await fits(page); await capture(page, 'settings', width, theme);
        assert.deepEqual(responses.at(-1).state, before, 'Reading and changing sections cannot mutate catalog/quote/estimate/audit state.');
        assert.deepEqual(posts, []); unchangedCommerce(before);
        const supportCatalog = await fixture({ path: base + '/products', roles: ['support'] });
        assert.equal(supportCatalog.status, 200);
        assert.ok(!supportCatalog.body.includes('aria-label="Prepare quote for '), 'Support-only catalog readers do not receive a forbidden quote shortcut.');
        assert.ok(!/href="[^"]*\/store\/(?:quotes|estimates|settings)"[^>]*>(?:Quotes|Estimates|Settings)</.test(supportCatalog.body));
        for (const input of [{ customer: 2 }, { roles: ['support'] }, { signedOut: true }]) {
            const denied = await fixture({ path: base + '/quotes', ...input });
            assert.ok([302, 403, 404].includes(denied.status)); assert.ok(!denied.body.includes('aria-label="Store navigation"'));
        }
    });

    test(`a catalog quote shortcut saves an immutable quote and keeps its list return context at ${width}px`, { timeout: 45000 }, async t => {
        const { page, fixture, responses } = await environment(t, { width, javascript, theme });
        await seed(fixture);
        await page.goto(origin + base + '/products?q=mug&availability=available');
        await tabs(page, 'Products');
        assert.equal(await page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Products', exact: true }).getAttribute('href'), base + '/products?q=mug&availability=available');
        await keyboard(page, page.getByRole('link', { name: 'Prepare quote for Studio mug', exact: true }));
        const productContext = '?product_q=mug&product_availability=available';
        await page.waitForURL(origin + base + '/products/1/quote' + productContext); await tabs(page, 'Quotes');
        assert.equal(await page.getByRole('link', { name: 'Back to product results' }).getAttribute('href'),
            base + '/products?q=mug&availability=available');
        await page.getByLabel('Quantity', { exact: true }).fill('2');
        await keyboard(page, page.getByRole('button', { name: 'Save quote', exact: true }));
        await page.waitForURL(origin + base + '/quotes/1' + productContext); await tabs(page, 'Quotes');
        await page.getByRole('heading', { name: 'Checkout quote 1', exact: true }).waitFor();
        const saved = responses.at(-1).state.website_store_checkout_drafts;
        assert.equal(saved.length, 1); assert.equal(Number(saved[0].quantity), 2);
        await keyboard(page, page.getByRole('link', { name: 'Back to product results' }));
        await page.waitForURL(origin + base + '/products?q=mug&availability=available');
        assert.deepEqual(responses.at(-1).state.website_store_checkout_drafts, saved);
        await page.goto(origin + base + '/quotes?q=MUG-01&saved_from=2000-01-01');
        assert.equal(await page.locator('details.site-filter-disclosure').getAttribute('open'), '', 'Applied quote filters stay visible on return.');
        await keyboard(page, page.getByRole('link', { name: 'Quote 1', exact: true }));
        await page.waitForURL(url => url.pathname === base + '/quotes/1');
        const returnUrl = await page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Quotes', exact: true }).getAttribute('href');
        assert.equal(new URL(returnUrl, origin).searchParams.get('q'), 'MUG-01');
        assert.equal(new URL(returnUrl, origin).searchParams.get('saved_from'), '2000-01-01');
        await keyboard(page, page.getByRole('link', { name: 'Back to checkout drafts', exact: true }));
        await page.waitForURL(url => url.pathname === base + '/quotes' && url.searchParams.get('q') === 'MUG-01');
        assert.deepEqual(responses.at(-1).state.website_store_checkout_drafts, saved); unchangedCommerce(responses.at(-1).state);
        await fits(page);
    });
}

for (const [width, javascript, theme] of [[390, false, 'light'], [1440, true, 'dark']]) {
    test(`Store stock pages retain filters, worksheet scope and unsaved history comparison at ${width}px`, { timeout: 45000 }, async t => {
        const { page, context, fixture, responses, posts } = await environment(t, { width, javascript, theme });
        await seed(fixture);
        const variants = base + '/products/1/variants', variant = variants + '/1';
        const fields = { ...csrf, revision: '0', name: 'Blue glaze', sku: 'MUG-BLUE', stock_quantity: '7', available: '1' };
        assert.equal((await fixture({ method: 'POST', path: variants + '/new', form: fields })).status, 302);
        assert.equal((await fixture({ method: 'POST', path: variant, form: { ...fields, revision: '1', stock_quantity: '3' } })).status, 302);
        assert.equal((await fixture({ method: 'POST', path: base + '/settings', form: { ...csrf, revision: '0', settings_identity: '1:1:10:20', low_stock_threshold: '5' } })).status, 302);
        const list = variants + '?stock=low&q=BLUE&before=999';
        await page.goto(origin + list); await tabs(page, 'Products');
        const before = responses.at(-1).state;
        const worksheet = page.getByRole('link', { name: 'Download stock count worksheet (CSV)', exact: true });
        assert.equal(await worksheet.getAttribute('href'), variants + '/stock-count?stock=low&q=BLUE', 'Worksheet retains applied filters across all matching pages.');
        await capture(page, 'variants', width, theme); await fits(page);
        const downloadReady = page.waitForEvent('download'); await keyboard(page, worksheet); const download = await downloadReady;
        const csv = readFileSync(await download.path(), 'utf8'); assert.ok(csv.includes('MUG-BLUE')); assert.ok(csv.includes('Counted units'));
        assert.deepEqual(responses.at(-1).state, before);
        await keyboard(page, page.getByRole('link', { name: 'Blue glaze', exact: true }));
        await page.waitForURL(url => url.pathname === variant && url.searchParams.get('before') === '999'); await tabs(page, 'Products');
        const quantity = page.getByLabel('Stock on hand', { exact: true }); await quantity.fill('999');
        const popupReady = context.waitForEvent('page'); await keyboard(page, page.getByRole('link', { name: 'View saved stock history (new tab)', exact: true }));
        const history = await popupReady; await history.getByRole('heading', { name: 'Saved stock history', exact: true }).waitFor(); await tabs(history, 'Products');
        assert.equal(new URL(history.url()).searchParams.get('list_before'), '999'); assert.equal(new URL(history.url()).searchParams.get('q'), 'BLUE');
        const back = new URL(await history.getByRole('link', { name: 'Back to saved variant', exact: true }).getAttribute('href'), origin);
        assert.equal(back.pathname, variant); assert.equal(back.searchParams.get('before'), '999'); assert.equal(back.searchParams.get('stock'), 'low');
        assert.equal(await quantity.inputValue(), '999'); assert.deepEqual(responses.at(-1).state, before);
        await capture(history, 'stock-history', width, theme); await fits(history); await history.close();
        if (javascript) {
            const dialogs = []; page.on('dialog', async dialog => { dialogs.push(dialog.type()); await dialog.dismiss(); });
            await keyboard(page, page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Estimates', exact: true }));
            assert.equal(new URL(page.url()).pathname, variant); assert.equal(await quantity.inputValue(), '999'); assert.deepEqual(dialogs, ['beforeunload']);
        }
        assert.deepEqual(posts, []); assert.equal(before.jobs.length, 0); assert.deepEqual(before.published, ['.', '..']);
    });
}

for (const [width,theme] of [[390,'dark'],[1440,'light']]) {
    test('Native Store variant navigation releases an exact undo at '+width+'px', async t => {
        const {page,fixture,posts} = await environment(t,{width,javascript:true,theme});
        await seed(fixture);
        const variants = base+'/products/1/variants';
        const variant = variants+'/1';
        const fields = {...csrf,revision:'0',name:'Blue glaze',sku:'MUG-BLUE',stock_quantity:'7',available:'1'};
        assert.equal((await fixture({method:'POST',path:variants+'/new',form:fields})).status,302);
        const baseline = (await fixture({path:variant})).state;
        await page.goto(origin+variant);
        const stock = page.getByLabel('Stock on hand',{exact:true});
        const availability = page.getByLabel('Availability',{exact:true});
        const status = page.locator('#store-save-status');
        const originalStatus = await status.innerText();
        await stock.click();
        await stock.fill('8');
        await availability.selectOption('0');
        assert.match(await status.innerText(),/unsaved changes/);
        await stock.fill('7');
        await availability.selectOption('1');
        const restoredStatus = await status.innerText();
        const dialogs = [];
        const accept = async dialog=>{dialogs.push(dialog.type());await dialog.accept();};
        page.on('dialog',accept);
        const back = page.getByRole('link',{name:'Back to variants and stock',exact:true});
        await Promise.all([page.waitForURL(origin+variants),back.press('Enter')]);
        page.off('dialog',accept);
        assert.deepEqual(dialogs,[],'Exact stock and availability undo has no unsaved edit');
        assert.equal(restoredStatus,originalStatus);
        await page.goto(origin+variant);
        await availability.selectOption('0');
        const warning = page.waitForEvent('dialog').then(async dialog=>{
            assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();
        });
        await back.press('Enter');
        await warning;
        assert.equal(await availability.inputValue(),'0','A different saved choice still requires protection');
        await availability.selectOption('1');
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        await fits(page);
        assert.deepEqual(posts,[]);
        assert.deepEqual((await fixture({path:variant})).state,baseline);
    });
}

test('Native Store variant validation retains protection when an unconfirmed value is exactly restored', async t => {
    const {page,fixture,responses,posts} = await environment(t,{width:390,javascript:true,theme:'dark'});
    await seed(fixture);
    const variants = base+'/products/1/variants', variant = variants+'/1';
    assert.equal((await fixture({method:'POST',path:variants+'/new',form:{
        ...csrf,revision:'0',name:'Blue glaze',sku:'MUG-BLUE',stock_quantity:'7',available:'1'
    }})).status,302);
    const baseline = (await fixture({path:variant})).state;
    await page.goto(origin+variant);
    const stock = page.getByLabel('Stock on hand',{exact:true});
    const status = page.locator('#store-save-status');
    await stock.fill('9999999999');
    await page.getByRole('button',{name:'Save variant draft'}).press('Enter');
    await page.getByRole('alert').waitFor();
    assert.equal(responses.at(-1).status,422);
    assert.equal(await stock.inputValue(),'9999999999');
    const retainedStatus = await status.innerText();
    assert.match(retainedStatus,/not confirmed saved/);
    await stock.fill('8');
    await stock.fill('9999999999');
    assert.equal(await status.innerText(),retainedStatus);
    const warning = page.waitForEvent('dialog').then(async dialog=>{
        assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();
    });
    await page.getByRole('link',{name:'Back to variants and stock',exact:true}).press('Enter');
    await warning;
    assert.equal(await stock.inputValue(),'9999999999');
    assert.deepEqual(posts,[variant]);
    assert.deepEqual((await fixture({path:variant})).state,baseline);
});

test('new Store links respect unsaved settings and paused conflict recovery', { timeout: 45000 }, async t => {
    const { page, fixture, responses, posts } = await environment(t, { width: 390, javascript: true });
    await page.goto(origin + base + '/settings');
    const threshold = page.getByLabel('Low-stock threshold', { exact: true }); await threshold.fill('8');
    const dialogs = []; page.on('dialog', async dialog => { dialogs.push(dialog.type()); await dialog.dismiss(); });
    await keyboard(page, page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Quotes', exact: true }));
    assert.equal(page.url(), origin + base + '/settings'); assert.equal(await threshold.inputValue(), '8'); assert.deepEqual(dialogs, ['beforeunload']);
    const other = await fixture({ method: 'POST', path: base + '/settings', form: { ...csrf, revision: '0', settings_identity: '1:1:10:20', low_stock_threshold: '5' } });
    assert.equal(other.status, 302);
    await keyboard(page, page.getByRole('button', { name: 'Save settings', exact: true }));
    await page.getByText('Your entry remains below.', { exact: false }).waitFor();
    assert.equal(await threshold.inputValue(), '8'); assert.equal(await page.locator('[data-save-paused]').getAttribute('data-save-paused'), 'true');
    assert.equal(await page.locator('[data-store-settings-form]').count(), 0, 'An uncertain/conflicting recovery does not regain a Save action.');
    assert.equal(await page.getByRole('navigation', { name: 'Store navigation' }).getByRole('link', { name: 'Settings', exact: true }).getAttribute('aria-current'), 'page');
    const fresh = await fixture({ path: base + '/settings' });
    assert.equal(fresh.status, 200);
    assert.match(fresh.body, /id="store-low-stock-threshold"[^>]*value="5"/, 'The conflicting tab did not overwrite the saved threshold.');
    assert.deepEqual(posts, [base + '/settings']); await fits(page);
});

test('Store product search keeps availability, draft context and the website return outside Builder at 320px', {timeout:45000},async t=>{
    const {page,fixture,posts,responses}=await environment(t,{width:320,javascript:false,theme:'dark'});
    await seed(fixture);
    const products=base+'/products';
    await page.goto(origin+products+'?q=missing-sku&availability=available');
    const empty=page.getByRole('region',{name:'No matching drafts',exact:true});
    const widen=empty.getByRole('link',{name:'Browse this availability without searching',exact:true});
    assert.equal(await widen.getAttribute('href'),products+'?availability=available');
    const keepQuery=empty.getByRole('link',{name:'Search across every availability setting',exact:true});
    assert.equal(await keepQuery.getAttribute('href'),products+'?q=missing-sku');
    await widen.press('Enter');
    await page.waitForURL(origin+products+'?availability=available');
    assert.equal(await page.getByRole('link',{name:'Canvas tote',exact:true}).count(),0);
    const form=page.getByRole('search',{name:'Search product drafts'});
    await form.getByRole('searchbox').fill('MUG-01');
    await form.getByRole('button',{name:'Search',exact:true}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('q')==='MUG-01');
    await keyboard(page,page.getByRole('link',{name:'Studio mug',exact:true}));
    await page.waitForURL(url=>url.pathname===products+'/1');
    const back=page.locator('main').getByRole('link',{name:/^Back to .*products|^Back to .*results/}).first();
    const target=new URL(await back.getAttribute('href'),origin);
    assert.equal(target.searchParams.get('q'),'MUG-01');
    assert.equal(target.searchParams.get('availability'),'available');
    await back.press('Enter');
    await page.waitForURL(url=>url.pathname===products && url.searchParams.get('q')==='MUG-01');
    const website=page.getByRole('link',{name:'Back to website tools',exact:true});
    assert.equal(await website.getAttribute('href'),'/services/10#site-content-hub-heading');
    assert.ok((await website.boundingBox()).height>=44);
    await fits(page);
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Large text may increase control height, not make the page scroll sideways.');
    assert.ok((await form.getByRole('searchbox').boundingBox()).height>=44);
    assert.deepEqual(posts,[]);
    unchangedCommerce(responses.at(-1).state);
});

for (const [width, javascript, theme] of [[390, false, 'light'], [1440, true, 'dark']]) {
    test(`working estimate cards show item and fixed-copy progress at ${width}px`, {timeout:45000}, async t => {
        const {page, fixture, posts} = await environment(t, {width, javascript, theme});
        const estimates = base + '/estimates';
        assert.equal((await fixture({method:'POST', path:base+'/products/new', form:product})).status, 302);
        assert.equal((await fixture({method:'POST', path:estimates+'/new', form:{...csrf, operation_key:'a'.repeat(64), title:'Office kit', notes:''}})).status, 302);

        await page.goto(origin + estimates);
        let card = page.locator('.estimate-list-card').filter({has:page.getByRole('link',{name:'Office kit',exact:true})});
        assert.match(await card.innerText(), /0 items/);
        assert.match(await card.innerText(), /Add items/);
        await keyboard(page, card.getByRole('link',{name:'Add items to estimate',exact:true}));
        await page.getByRole('heading',{name:'Working estimate 1',exact:true}).waitFor();

        assert.equal((await fixture({method:'POST', path:estimates+'/1/items/new', form:{...csrf, operation_key:'b'.repeat(64),
            revision:'1', product_id:'1', product_revision:'1', variant_id:'', variant_revision:'', quantity:'2'}})).status, 302);
        await page.goto(origin + estimates);
        card = page.locator('.estimate-list-card').filter({has:page.getByRole('link',{name:'Office kit',exact:true})});
        assert.match(await card.innerText(), /1 item/);
        assert.match(await card.innerText(), /Working estimate/);
        assert.equal(await card.getByRole('link',{name:'View fixed copy',exact:true}).count(), 0);

        assert.equal((await fixture({method:'POST', path:estimates+'/1', form:{...csrf, operation_key:'c'.repeat(64),
            revision:'2', title:'Office kit', notes:'', quantities:{1:'2'}, intent:'copy'}})).status, 302);
        await page.reload();
        card = page.locator('.estimate-list-card').filter({has:page.getByRole('link',{name:'Office kit',exact:true})});
        assert.match(await card.innerText(), /Fixed copy saved for this version/);
        await capture(page, 'estimate-progress', width, theme); await fits(page);
        await keyboard(page, card.getByRole('link',{name:'View fixed copy',exact:true}));
        await page.getByRole('heading',{name:'Fixed estimate copy 1',exact:true}).waitFor();
        await fits(page);

        assert.equal((await fixture({method:'POST', path:estimates+'/1', form:{...csrf, operation_key:'d'.repeat(64),
            revision:'2', title:'Office kit', notes:'', quantities:{1:'3'}, intent:'draft'}})).status, 302);
        await page.goto(origin + estimates);
        card = page.locator('.estimate-list-card').filter({has:page.getByRole('link',{name:'Office kit',exact:true})});
        assert.match(await card.innerText(), /Changes since the last fixed copy/);
        assert.equal(await card.getByRole('link',{name:'View fixed copy',exact:true}).count(), 0);
        assert.deepEqual(posts, [], 'List browsing and fixed-copy navigation perform no write.');
        await fits(page);
    });
}
