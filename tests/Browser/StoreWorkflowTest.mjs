import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide a local Bootstrap 5.3.3 stylesheet.');
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const appCss = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const origin = 'https://store.example.test';
const base = '/services/10/store';
const product = base + '/products/1';
const variant = product + '/variants/1';
const csrf = { _csrf: 'store-fixture-token' };
const productFields = { ...csrf, name: 'Studio mug', sku: 'MUG-01', description: 'Private description', price: '19.90', available: '1', revision: '0' };
const variantFields = { ...csrf, name: 'Blue glaze', sku: 'MUG-BLUE', stock_quantity: '7', available: '1', revision: '0' };
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, width, javaScriptEnabled = true, theme = "light") {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./store-workflow-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let errors = ''; child.stderr.on('data', bytes => { errors += bytes; });
    const completion = once(child, 'exit');
    t.after(async () => { child.stdin.end(); const [code] = await completion; assert.equal(code, 0, errors); });
    const ready = await lines.next(); assert.equal(JSON.parse(ready.value).ready, true, errors);
    let pending = Promise.resolve();
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); const line = await lines.next(); assert.equal(line.done, false, errors); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    const context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled, colorScheme: theme });
    t.after(() => context.close());
    const responses = [];
    await context.route('**/*', async route => {
        const req = route.request(); const url = new URL(req.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: css });
        assert.equal(url.origin, origin, 'No external requests');
        if (url.pathname === '/assets/first-homepage.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/first-homepage.css', import.meta.url)) });
        if (/^\/assets\/scenes\/sitecritter-builder-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: appCss });
        if (url.pathname === '/assets/panel-product.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url))});
        if (url.pathname === '/assets/store-quote-options.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/store-quote-options.css', import.meta.url))});
        if (url.pathname === '/assets/store-draft-list.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/store-draft-list.css', import.meta.url))});
        if (['/assets/dashboard-recent-pages.css', '/assets/dashboard-recent-pages.js',
            '/assets/saved-page-preview.css', '/assets/saved-page-preview.js'].includes(url.pathname)) {
            return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        if (/^\/services\/10\/builder\/pages\/[12]\/preview$/.test(url.pathname)) {
            assert.equal(req.method(), 'GET');
            assert.match(url.search, /^\?embedded=1&reviewed_revision=[12]&preview_from=dashboard$/);
            const preview = await fixture({method: 'GET', path: url.pathname + url.search});
            assert.equal(preview.status, 200);
            return route.fulfill({status: preview.status, headers: preview.headers, body: preview.body});
        }
        if (url.pathname === '/assets/dashboard-work-queues.css') return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/dashboard-work-queues.css', import.meta.url))});
        if (url.pathname === '/assets/dashboard-billing.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/dashboard-billing.css', import.meta.url))});
        // Serve the local thumbnails used by both the original and current dashboard starters.
        if ([
            '/assets/builder-demos/start-supper.webp',
            '/assets/builder-demos/start-stay.webp',
            '/assets/builder-demos/start-studio.webp',
            '/assets/builder-demos/start-flowers.webp',
            '/assets/builder-demos/start-surf.webp',
            '/assets/builder-demos/start-vinyl.webp',
        ].includes(url.pathname)) {
            return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        // This suite keeps exercising the native Store form fallback.
        if (url.pathname === '/assets/store-settings-save.js') return route.abort();
        if (url.pathname === '/assets/store-product-save.js') return route.abort();
        if (url.pathname === '/assets/store-product-card.css') return route.fulfill({
            contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
        });
        if (['/assets/store-draft.js', '/assets/media-picker.js', '/assets/store-product-media.js', '/assets/store-product-card.js', '/assets/store-quote-estimate.js', '/assets/store-quote-reference.js'].includes(url.pathname)) return route.fulfill({ contentType: 'text/javascript', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url), 'utf8') });
        assert.ok(url.pathname === '/dashboard' || /^\/services\/(10|11)(?:\/store\/[a-z0-9/-]+)?$/.test(url.pathname), 'Unexpected fixture route: ' + url.pathname);
        const result = await fixture({ method: req.method(), path: url.pathname + url.search,
            form: Object.fromEntries(new URLSearchParams(req.postData() || '')) });
        responses.push(result);
        if (result.headers.Location) {
            assert.ok([302, 303].includes(result.status));
            const destination = new URL(result.headers.Location, url);
            assert.equal(destination.origin, origin);
            // Keep the real redirect result in responses; a fresh navigation
            // ensures the follow-up remains intercepted, as in Forms acceptance.
            return route.fulfill({ status: 200, contentType: 'text/html',
                headers: { refresh: `0; url=${destination.href}` }, body: '' });
        }
        return route.fulfill({ status: result.status, headers: { 'content-type': result.headers['Content-Type'] || 'text/html', ...result.headers }, body: result.body });
    });
    const page = await context.newPage(); page.setDefaultTimeout(5000);
    return { page, context, fixture, responses };
}

async function keyboard(page, target) {
    const budget = await page.locator('a[href],button,input,select,textarea,summary,[tabindex]').count() + 2;
    for (let i = 0; i < budget && !(await target.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
    assert.ok(await target.evaluate(el => el === document.activeElement), 'Target reachable by Tab');
    assert.ok(await target.evaluate(el => {
        const css = getComputedStyle(el); return el.getBoundingClientRect().height >= 44
            && ((css.outlineStyle !== 'none' && parseFloat(css.outlineWidth) > 0) || css.boxShadow !== 'none');
    }), 'Large visible keyboard focus target');
    await page.keyboard.press('Enter');
}
async function fits(page) { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); }
test('variant name or SKU search keeps filtered context on a narrow no-JS screen', async t => {
    const { page, fixture } = await environment(t, 390, false);
    const variants = product + '/variants';
    assert.equal((await fixture({method:'POST', path:base+'/products/new', form:productFields})).status, 302);
    assert.equal((await fixture({method:'POST', path:variants+'/new', form:variantFields})).status, 302);
    assert.equal((await fixture({method:'POST', path:variants+'/new', form:{...variantFields, name:'Red clay', sku:'MUG-RED'}})).status, 302);
    await page.goto(origin + variants);
    await page.getByRole('searchbox', {name:'Find a variant by name or SKU'}).fill('mug-blue');
    await keyboard(page, page.getByRole('button', {name:'Filter', exact:true}));
    await page.waitForURL(url => url.pathname === variants && url.searchParams.get('q') === 'mug-blue', { waitUntil: 'commit' });
    await page.getByRole('link', {name:'Blue glaze', exact:true}).waitFor();
    assert.equal(await page.getByRole('link', {name:'Red clay', exact:true}).count(), 0);
    assert.equal(new URL(page.url()).searchParams.get('q'), 'mug-blue');
    await keyboard(page, page.getByRole('link', {name:'Blue glaze', exact:true}));
    await page.waitForURL(url => url.pathname === variant && url.searchParams.get('q') === 'mug-blue');
    assert.equal(await page.getByRole('link', {name:'Back to filtered variants'}).count(), 1);
    await fits(page);
});
for (const [width,js] of [[320,false],[1440,true]]) test(`invalid Store product and variant filters pause results rather than silently broadening at ${width}px`, {timeout:45000}, async t=>{
    const {page,fixture,responses}=await environment(t,width,js);
    const products=base+'/products',variants=product+'/variants';
    assert.equal((await fixture({method:'POST',path:products+'/new',form:productFields})).status,302);
    assert.equal((await fixture({method:'POST',path:products+'/new',form:{...productFields,name:'Canvas bag',sku:'BAG-01'}})).status,302);
    assert.equal((await fixture({method:'POST',path:variants+'/new',form:{...variantFields,stock_quantity:'0'}})).status,302);
    assert.equal((await fixture({method:'POST',path:variants+'/new',form:{...variantFields,name:'Red clay',sku:'MUG-RED'}})).status,302);
    const prior=await fixture({path:variants});
    await page.goto(origin+products+'?q=canvas&availability=unknown&before=999');
    assert.equal(responses.at(-1).status,422);
    assert.equal(await page.getByRole('link',{name:'Canvas bag',exact:true}).count(),0,'an invalid availability must not broaden the valid name search');
    await page.getByRole('heading',{name:'Correct the product filters',exact:true}).waitFor();
    assert.equal(await page.getByRole('searchbox',{name:'Find a product draft by name or SKU'}).inputValue(),'canvas');
    assert.equal(await page.getByRole('link',{name:'Studio mug',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:/Prepare quote for/}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Download matching product drafts (CSV)',exact:true}).count(),0);
    assert.equal(await page.getByRole('navigation',{name:'Product page shortcuts',exact:true}).count(),0);
    assert.equal(await page.getByRole('combobox',{name:'Product availability setting'}).getAttribute('aria-invalid'),'true');
    await page.getByRole('combobox',{name:'Product availability setting'}).selectOption('available');
    await keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    await page.getByRole('link',{name:'Canvas bag',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Studio mug',exact:true}).count(),0);
    await page.goto(origin+products+'?q%5B%5D=malformed');
    await page.getByRole('heading',{name:'Correct the product filters',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Canvas bag',exact:true}).count(),0);
    await page.goto(origin+variants+'?q%5B%5D=malformed&stock=out&before=999');
    await page.getByRole('heading',{name:'Correct the variant filters',exact:true}).waitFor();
    assert.equal(responses.at(-1).status,422);
    assert.equal(await page.getByRole('combobox',{name:'Show variants by stock status'}).inputValue(),'out');
    assert.equal(await page.getByRole('link',{name:'Blue glaze',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Red clay',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Download stock count worksheet (CSV)',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Enter and review stock counts',exact:true}).count(),0);
    assert.equal(await page.getByRole('navigation',{name:'Variant pages',exact:true}).count(),0);
    const search=page.getByRole('searchbox',{name:'Find a variant by name or SKU'});
    assert.equal(await search.getAttribute('aria-invalid'),'true');
    await search.fill('blue');
    await keyboard(page,page.getByRole('button',{name:'Filter',exact:true}));
    await page.getByRole('link',{name:'Blue glaze',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Red clay',exact:true}).count(),0);
    assert.deepEqual(responses.at(-1).state,prior.state);
    if(js) await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
    const denied=await fixture({path:variants+'?q%5B%5D=bad',customer:2});
    assert.equal(denied.status,404);
});

test('product draft search works on a phone without JavaScript', async t => {
    const { page, fixture } = await environment(t, 390, false);
    assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: productFields })).status, 302);
    assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: {
        ...productFields, name: 'Canvas bag', sku: 'BAG-01',
    } })).status, 302);
    await page.goto(origin + base + '/products');
    const search = page.getByRole('searchbox', { name: 'Find a product draft by name or SKU' });
    await search.fill('mug-01');
    await keyboard(page, page.getByRole('button', { name: 'Search', exact: true }));
    await page.waitForURL(url => url.pathname === base + '/products' && url.searchParams.get('q') === 'mug-01');
    await page.getByRole('link', { name: 'Studio mug', exact: true }).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'), 'mug-01');
    assert.equal(await page.getByRole('link', { name: 'Canvas bag', exact: true }).count(), 0);
    await fits(page);
    await keyboard(page, page.getByRole('link', { name: 'Clear search', exact: true }));
    await page.waitForURL(origin + base + '/products');
    await page.getByRole('link', { name: 'Canvas bag', exact: true }).waitFor();
    assert.equal(new URL(page.url()).search, '');
});

test('availability filter combines with search and clears independently without JavaScript', async t => {
    const { page, fixture } = await environment(t, 390, false);
    for (const [name, sku, available] of [['Canvas mug', 'MUG-A', '1'], ['Canvas bag', 'BAG-B', '0'], ['Paper pouch', 'POUCH-A', '0']]) {
        assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: {
            ...productFields, name, sku, available,
        } })).status, 302);
    }
    await page.goto(origin + base + '/products');
    await page.getByRole('searchbox', { name: 'Find a product draft by name or SKU' }).fill('canvas');
    await page.getByLabel('Product availability setting').selectOption('unavailable');
    await keyboard(page, page.getByRole('button', { name: 'Search', exact: true }));
    await page.waitForURL(url => url.pathname === base + '/products' && url.searchParams.get('q') === 'canvas' && url.searchParams.get('availability') === 'unavailable');
    await page.getByRole('link', { name: 'Canvas bag', exact: true }).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('availability'), 'unavailable');
    assert.equal(await page.getByRole('link', { name: 'Canvas mug', exact: true }).count(), 0);
    assert.equal(await page.getByRole('link', { name: 'Paper pouch', exact: true }).count(), 0);
    await page.getByText('Availability setting: Unavailable', { exact: true }).waitFor();
    await fits(page);
    await keyboard(page, page.getByRole('link', { name: 'Clear availability filter', exact: true }));
    await page.waitForURL(origin + base + '/products?q=canvas');
    await page.getByRole('link', { name: 'Canvas mug', exact: true }).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'), 'canvas');
    assert.equal(new URL(page.url()).searchParams.has('availability'), false);
    assert.equal(await page.getByRole('link', { name: 'Paper pouch', exact: true }).count(), 0);
});

test('find stock exceptions across products and return to the filtered list on a phone', async t=>{
    const {page,fixture,responses}=await environment(t,320,false);
    const list=base+'/products';
    for(const [index,name,quantity,enabled] of [
        [1,'Low stock mug',3,'1'],[2,'Sold out mug',0,'1'],[3,'Hidden option mug',0,'0'],[4,'No option mug',null,'1'],
    ]){
        assert.equal((await fixture({method:'POST',path:list+'/new',form:{...productFields,name,sku:'MUG-'+index}})).status,302);
        if(quantity!==null)assert.equal((await fixture({method:'POST',path:list+'/'+index+'/variants/new',form:{
            ...variantFields,name:'Small mug',sku:'OPTION-'+index,available:enabled,stock_quantity:String(quantity),
        }})).status,302);
    }
    assert.equal((await fixture({method:'POST',path:base+'/settings',form:{
        ...csrf,settings_identity:'1:1:10:20',revision:'0',low_stock_threshold:'3',
    }})).status,302);
    await page.goto(origin+list);
    await page.getByRole('searchbox',{name:'Find a product draft by name or SKU'}).fill('mug');
    const stock=page.getByLabel('Stock in product options',{exact:true});
    await stock.selectOption('low');
    await keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    await page.waitForURL(url=>url.pathname===list&&url.searchParams.get('option_stock')==='low');
    const low=page.getByRole('link',{name:'Low stock mug',exact:true});
    await low.waitFor();
    assert.equal(await page.getByRole('link',{name:'Sold out mug',exact:true}).count(),0);
    assert.match(await page.getByRole('link',{name:'Download matching product drafts (CSV)'}).getAttribute('href'),/q=mug&option_stock=low/);
    await keyboard(page,low);
    await page.waitForURL(url=>url.pathname===product&&url.searchParams.get('option_stock')==='low');
    await keyboard(page,page.getByRole('link',{name:'Back to filtered products',exact:true}));
    await page.waitForURL(url=>url.pathname===list&&url.searchParams.get('option_stock')==='low');
    await stock.selectOption('out');
    await keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    await page.waitForURL(url=>url.pathname===list&&url.searchParams.get('option_stock')==='out');
    const sold=page.getByRole('link',{name:'Review matching options for Sold out mug',exact:true});
    await sold.waitFor();
    assert.equal(await page.getByRole('link',{name:'Hidden option mug',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'No option mug',exact:true}).count(),0);
    await fits(page);
    await keyboard(page,sold);
    await page.waitForURL(url=>url.pathname===list+'/2/variants'&&url.searchParams.get('stock')==='out');
    await page.getByText('Out of stock',{exact:true}).filter({visible:true}).first().waitFor();
    assert.ok(responses.every(r=>r.status===200));
});
test('one keyboard action clears combined product filters and an older-page cursor', async t => {
    const {page,fixture,responses}=await environment(t,320,false);
    const list=base+'/products';
    const saved=await fixture({method:'POST',path:list+'/new',form:productFields});
    assert.equal(saved.status,302);
    await page.goto(origin+list+'?q=Missing&availability=unavailable&option_stock=out&before=1');
    await page.getByRole('heading',{name:'No older matching drafts',exact:true}).waitFor();
    const reset=page.getByRole('link',{name:'Clear all product filters',exact:true});
    assert.equal(await reset.count(),1);
    await fits(page);
    await keyboard(page,reset);
    await page.waitForURL(origin+list+'#product-draft-filters');
    await page.locator('#product-draft-filters:focus').waitFor();
    await page.getByRole('link',{name:'Studio mug',exact:true}).waitFor();
    assert.equal(await page.getByRole('searchbox',{name:'Find a product draft by name or SKU'}).inputValue(),'');
    assert.equal(await page.getByLabel('Product availability setting',{exact:true}).inputValue(),'');
    assert.equal(await page.getByLabel('Stock in product options',{exact:true}).inputValue(),'');
    assert.equal(await reset.count(),0);
    assert.ok(responses.every(r=>r.status===200));
    assert.deepEqual(responses.at(-1).state,saved.state);
    await fits(page);
});

test('edit and return to the same older filtered drafts without JavaScript', async t => {
    const { page, fixture, responses } = await environment(t, 390, false);
    for (let i = 1; i <= 26; ++i) {
        assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: {
            ...productFields, name: 'Mug draft ' + i, sku: 'MUG-' + i,
        } })).status, 302);
    }
    const list = origin + base + '/products';
    await page.goto(list + '?q=mug&availability=available');
    await keyboard(page, page.getByRole('link', { name: 'Browse older drafts', exact: true }));
    const older = list + '?q=mug&availability=available&before=2';
    await page.waitForURL(older);
    const name = page.getByRole('link', { name: 'Mug draft 1', exact: true });
    await keyboard(page, name);
    await page.waitForURL(origin + product + '?q=mug&availability=available&before=2');
    await fits(page);
    await keyboard(page, page.getByRole('link', { name: 'Back to filtered products', exact: true }));
    await page.waitForURL(older);
    assert.equal(await page.getByRole('link', { name: 'Mug draft 2', exact: true }).count(), 0);
    await keyboard(page, page.getByRole('link', { name: 'Clear search', exact: true }));
    await page.waitForURL(list + '?availability=available');
    await keyboard(page, page.getByRole('link', { name: 'Clear availability filter', exact: true }));
    await page.waitForURL(list);
    await page.goto(origin + product);
    assert.equal(await page.getByRole('link', { name: 'Back to products', exact: true }).getAttribute('href'), base + '/products');
    assert.ok(responses.every(entry => entry.status === 200), 'Navigation does not submit or redirect');
});

async function protectedEdits(page) {
    assert.ok(await page.evaluate(() => { const event = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(event); return event.defaultPrevented; }), 'Retained edits must warn before leaving');
}

for (const width of [390, 1440]) {
    test(`private website/product/variant/stock/quote workflow and recovery at ${width}px`, { timeout: 60000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        await page.goto(origin + '/dashboard');
        await page.locator('a[href="/services/10"]').first().press('Enter');
        await page.waitForURL(origin + '/services/10');
        if (width < 768) await page.locator('.site-navigation-compact summary').press('Enter');
        await page.getByRole('navigation', { name: 'Website navigation', exact: true }).getByRole('link', { name: 'Products', exact: true }).filter({ visible: true }).press('Enter');
        const emptyProducts = page.getByRole('region', { name: 'No product drafts yet', exact: true });
        await emptyProducts.getByRole('heading', { name: 'No product drafts yet', exact: true }).waitFor();
        assert.match(await emptyProducts.innerText(), /preview it privately/);
        assert.equal(await page.getByRole('link', { name: 'Add product', exact: true }).count(), 1);
        await keyboard(page, page.locator('.site-module-header').getByRole('link', { name: 'Add product', exact: true }));
        await page.waitForURL(origin + base + '/products/new');
        await page.getByLabel('Product name', { exact: true }).fill(productFields.name);
        await page.getByLabel('SKU', { exact: true }).fill(productFields.sku);
        await page.getByLabel('Price in USD', { exact: true }).fill(productFields.price);
        await page.getByLabel('Availability shown in preview', { exact: true }).selectOption('1');
        await keyboard(page, page.getByRole('button', { name: 'Save draft', exact: true }));
        await page.waitForURL(origin + product);
        await page.getByLabel('Price in USD', { exact: true }).fill('25.00');
        await page.getByLabel('Description (optional)', { exact: true }).fill('Revised <guide>\nSecond line');
        await keyboard(page, page.getByRole('button', { name: 'Save draft', exact: true }));
        await page.waitForFunction(() => document.querySelector('input[name="revision"]')?.value === '2');
        await page.getByRole('link', { name: 'Manage variants and stock', exact: true }).press('Enter');
        await page.getByRole('link', { name: 'Add variant', exact: true }).press('Enter');
        await page.getByLabel('Variant name', { exact: true }).fill(variantFields.name);
        await page.getByLabel('SKU', { exact: true }).fill(variantFields.sku);
        await page.getByLabel('Stock on hand', { exact: true }).fill('7');
        await page.getByLabel('Availability', { exact: true }).selectOption('1');
        await keyboard(page, page.getByRole('button', { name: 'Save variant draft', exact: true }));
        await page.waitForURL(origin + variant);
        await page.getByLabel('Stock on hand', { exact: true }).fill('3');
        await keyboard(page, page.getByRole('button', { name: 'Save variant draft', exact: true }));
        await page.waitForFunction(() => document.querySelector('input[name="revision"]')?.value === '2');
        await page.getByRole('link', { name: 'Back to variants and stock', exact: true }).press('Enter');
        await page.getByRole('navigation', { name: 'Store navigation', exact: true }).getByRole('link', { name: 'Settings', exact: true }).press('Enter');
        const settingsRevision = await page.locator('[data-store-settings-form] input[name="revision"]').inputValue();
        await page.getByLabel('Low-stock threshold', { exact: true }).fill('4');
        await keyboard(page, page.getByRole('button', { name: 'Save settings', exact: true }));
        // Native POST redirects to the same URL. The old page already has the
        // Back link and edited threshold, so require the server's new revision.
        await page.waitForFunction(saved => {
            const form = document.querySelector('[data-store-settings-form]');
            return form?.querySelector('input[name="revision"]')?.value === saved
                && form.querySelector('input[name="low_stock_threshold"]')?.value === '4';
        }, String(Number(settingsRevision) + 1));
        await page.getByRole('link', { name: 'Back to products', exact: true }).press('Enter');
        await page.getByRole('link', { name: 'Studio mug', exact: true }).press('Enter');
        await page.getByRole('link', { name: 'Manage variants and stock', exact: true }).press('Enter');
        await page.getByRole('listitem').getByText('Low stock', { exact: true }).waitFor(); await fits(page);
        await page.getByRole('link', { name: 'Back to product draft', exact: true }).press('Enter');
        await page.getByRole('link', { name: 'Prepare quote', exact: true }).press('Enter');
        await page.getByRole('heading', { name: 'Choose a variant for your quote' }).waitFor();
        await page.getByRole('link', { name: 'Blue glaze', exact: true }).press('Enter');
        await page.getByLabel('Quantity', { exact: true }).fill('2');
        await keyboard(page, page.getByRole('button', { name: 'Save quote', exact: true }));
        await page.getByRole('heading', { name: 'Checkout quote 1' }).waitFor();
        await page.getByText('50.00 USD', { exact: true }).waitFor();
        await page.getByRole('link', { name: 'Back to checkout drafts', exact: true }).press('Enter');
        await page.getByRole('link', { name: /Quote 1/ }).press('Enter');
        await page.getByText('50.00 USD', { exact: true }).waitFor(); await fits(page);
        if (process.env.STORE_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.STORE_SCREENSHOT_DIR, `quote-${width}.png`), fullPage: true });
        const state = (await fixture({ path: product })).state;
        assert.equal(state.website_store_variants[0].stock_quantity, 3, 'A quote reserves no stock');
        assert.equal(state.website_store_checkout_drafts.length, 1); assert.equal(state.jobs, 0); assert.deepEqual(state.published, ['.', '..']);

        // A second tab saves while this editor still has the old revision.
        await page.goto(origin + product);
        const concurrent = await fixture({ method: 'POST', path: product,
            form: { ...productFields, revision: '2', name: 'Saved elsewhere', price: '26.00' } });
        assert.equal(concurrent.status, 302);
        await page.getByLabel('Product name', { exact: true }).fill('Keep rejected edits');
        await keyboard(page, page.getByRole('button', { name: 'Save draft', exact: true }));
        await page.getByRole('alert').waitFor();
        assert.equal(responses.at(-1).status, 409);
        assert.deepEqual(responses.at(-1).state, concurrent.state);
        assert.equal(await page.getByLabel('Product name', { exact: true }).inputValue(), 'Keep rejected edits');
        assert.equal(await page.getByRole('button', { name: 'Save draft', exact: true }).count(), 0);
        await protectedEdits(page); await fits(page);
        const prompt = page.waitForEvent('dialog').then(async dialog => {
            assert.equal(dialog.type(), 'beforeunload'); await dialog.dismiss();
        });
        await Promise.all([prompt, keyboard(page, page.getByRole('navigation', { name: 'Store navigation', exact: true }).getByRole('link', { name: 'Products', exact: true }))]);
        assert.equal(page.url(), origin + product);
        if (process.env.STORE_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.STORE_SCREENSHOT_DIR, `recovery-${width}.png`), fullPage: true });
        const opened = context.waitForEvent('page');
        await keyboard(page, page.getByRole('link', { name: 'Open saved product draft (new tab)', exact: true }));
        const saved = await opened;
        await saved.getByLabel('Product name', { exact: true }).waitFor();
        assert.equal(await saved.getByLabel('Product name', { exact: true }).inputValue(), 'Saved elsewhere');
        assert.equal(await page.getByLabel('Product name', { exact: true }).inputValue(), 'Keep rejected edits');
        await saved.getByLabel('Price in USD', { exact: true }).fill('19.999');
        await keyboard(saved, saved.getByRole('button', { name: 'Save draft', exact: true }));
        await saved.getByRole('alert').waitFor();
        assert.equal(responses.at(-1).status, 422);
        assert.deepEqual(responses.at(-1).state, concurrent.state);
        assert.equal(await saved.getByLabel('Price in USD', { exact: true }).inputValue(), '19.999');
        await protectedEdits(saved);
        await saved.getByLabel('Price in USD', { exact: true }).fill('26.00');
        await keyboard(saved, saved.getByRole('button', { name: 'Save draft', exact: true }));
        await saved.waitForFunction(() => document.querySelector('input[name="revision"]')?.value === '4');

        const stock = await context.newPage(); await stock.goto(origin + variant);
        assert.equal((await fixture({ method: 'POST', path: variant, form: { ...variantFields, revision: '2', stock_quantity: '2' } })).status, 302);
        await stock.getByLabel('Stock on hand', { exact: true }).fill('9');
        await keyboard(stock, stock.getByRole('button', { name: 'Save variant draft', exact: true }));
        await stock.getByRole('alert').waitFor();
        assert.equal(responses.at(-1).status, 409);
        assert.equal(await stock.getByLabel('Stock on hand', { exact: true }).inputValue(), '9');
        assert.equal(await stock.getByRole('button', { name: 'Save variant draft', exact: true }).count(), 0);
        await protectedEdits(stock); await fits(stock);
        const settings = await context.newPage(); await settings.goto(origin + base + '/settings');
        assert.equal((await fixture({ method: 'POST', path: base + '/settings', form: { ...csrf, settings_identity: '1:1:10:20', revision: '1', low_stock_threshold: '5' } })).status, 302);
        await settings.getByLabel('Low-stock threshold', { exact: true }).fill('8');
        await keyboard(settings, settings.getByRole('button', { name: 'Save settings', exact: true }));
        await settings.getByRole('alert').waitFor();
        assert.equal(responses.at(-1).status, 409);
        assert.equal(await settings.getByLabel('Low-stock threshold', { exact: true }).inputValue(), '8');
        assert.equal(await settings.getByRole('button', { name: 'Save settings', exact: true }).count(), 0);
        await protectedEdits(settings); await fits(settings);

        const current = (await fixture({ path: product })).state;
        for (const request of [
            { path: '/services/11/store/products/1' }, { path: product, customer: 2 },
            { path: base + '/quotes/1', customer: 2 }, { path: base + '/quotes/1', roles: ['support'] },
        ]) {
            const denied = await fixture(request); assert.ok(denied.status >= 400);
            assert.deepEqual(denied.state, current); assert.ok(!denied.body.includes('Saved elsewhere'));
        }
        for (const actorChange of ['inactive', 'role', 'admin', 'customer']) {
            for (const [path, form] of [
                [product, { ...productFields, revision: '4' }],
                [variant, { ...variantFields, revision: '3' }],
                [base + '/settings', { ...csrf, settings_identity: '1:1:10:20', revision: '2', low_stock_threshold: '6' }],
                [variant + '/quote', { ...csrf, operation_key: 'e'.repeat(64), product_revision: '4', variant_revision: '3', quantity: '1' }],
            ]) {
                const denied = await fixture({ method: 'POST', path, form, actorChange });
                assert.equal(denied.status, path.endsWith('/quote') ? 409 : 403, `${actorChange} ${path}: ${denied.body.match(/<p[^>]*role="alert"[^>]*>(.*?)<\/p>/s)?.[1] || denied.status}`); assert.deepEqual(denied.state, current);
                assert.match(denied.body, path.endsWith('/quote') ? /Your website permissions changed/ : /Your website permissions may have changed\./);
                await fixture({ path: product, actorChange: 'reset' });
            }
        }
        const reopened = await fixture({ path: base + '/quotes/1' });
        assert.match(reopened.body, /50.00 USD/); assert.deepEqual(reopened.state, current);
        assert.equal(current.jobs, 0); assert.deepEqual(current.published, ['.', '..']);
    });
}

for (const width of [390, 1440]) {
    test(`saved themed product/options preview and private quote navigation at ${width}px`, { timeout: 60000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        const fields = { ...productFields, name: 'Studio <script> mug', description: '<script>window.previewInjected=true</script>\n' + 'LongText'.repeat(100) };
        assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: fields })).status, 302);
        await page.goto(origin + product + '/preview');
        await page.getByRole('heading', { name: 'No saved options yet', exact: true }).waitFor();
        for (const form of [variantFields, { ...variantFields, name: 'Empty option', sku: 'ZERO', stock_quantity: '0' },
            { ...variantFields, name: 'Hidden <script> option', sku: 'OFF', available: '0' }]) {
            assert.equal((await fixture({ method: 'POST', path: product + '/variants/new', form })).status, 302);
        }
        await fixture({ method: 'POST', path: base + '/settings', form: { ...csrf, settings_identity: '1:1:10:20', revision: '0', low_stock_threshold: '7' } });
        let snapshot;
        for (const [theme, border] of [
            ['{"accent":"#ffffff","business_phone":"PRIVATE-PREVIEW-SETTING"}', 'rgb(255, 255, 255)'],
            ['{"accent":"#000000"}', 'rgb(0, 0, 0)'],
            ['{"accent":"#fff; color:red"}', 'rgb(13, 110, 253)'],
            ['{"accent":"#F0A"}', 'rgb(255, 0, 170)'],
        ]) {
            snapshot = (await fixture({ path: product + '/preview', theme })).state;
            await page.goto(origin + product + '/preview');
            const card = page.locator('article.store-product-preview__card');
            assert.deepEqual(await card.evaluate(el => { const s = getComputedStyle(el); return [s.color, s.backgroundColor, s.borderInlineStartColor]; }), ['rgb(36, 33, 38)', 'rgb(255, 255, 255)', border]);
            assert.equal(await card.locator('.store-product-preview__description').innerText(), fields.description);
            assert.equal(await page.locator('.store-product-preview script:not([data-workspace-navigation]), .store-product-preview script[src], .store-product-preview img, .store-product-preview form').count(), 0);
            assert.equal(await page.locator('.store-product-preview script[data-workspace-navigation]').count(), 1);
            assert.ok(!(await page.content()).includes('PRIVATE-PREVIEW-SETTING'));
            assert.equal(await page.evaluate(() => window.previewInjected), undefined);
            await fits(page); assert.deepEqual(responses.at(-1).state, snapshot);
        }
        await page.getByText('Low stock · Stock on hand 7', { exact: true }).waitFor();
        await page.getByText('Out of stock · Stock on hand 0', { exact: true }).waitFor();
        assert.equal(await page.getByRole('link', { name: /^Prepare private quote/ }).count(), 1);
        await page.getByText('Checkout is not enabled.', { exact: false }).waitFor();
        for (let cycle = 0; cycle < 2; cycle++) {
            await keyboard(page, page.getByRole('link', { name: 'Prepare private quote for Blue glaze', exact: true }));
            await page.waitForURL(origin + variant + '/quote');
            await page.goBack();
            await page.waitForURL(origin + product + '/preview');
            assert.deepEqual(responses.at(-1).state, snapshot, 'Preview/quote reads cannot reserve or save');
        }
        if (process.env.STORE_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.STORE_SCREENSHOT_DIR, `product-options-${width}.png`), fullPage: true });
        const editor = await context.newPage();
        await editor.goto(origin + product);
        await editor.getByLabel('Product name', { exact: true }).fill('Unsaved owner title');
        const [savedPreview] = await Promise.all([context.waitForEvent('page'), keyboard(editor, editor.getByRole('link', { name: 'Preview saved product (new tab)', exact: true }))]);
        await savedPreview.getByRole('heading', { name: fields.name, exact: true }).waitFor();
        assert.equal(await editor.getByLabel('Product name', { exact: true }).inputValue(), 'Unsaved owner title');
        await protectedEdits(editor); await savedPreview.close(); await editor.close();
        let failed;
        const unavailable = async route => {
            failed = await fixture({ path: product + '/preview', previewStorage: false });
            await route.fulfill({ status: failed.status, contentType: 'text/html', body: failed.body });
        };
        await page.route(origin + product + '/preview', unavailable);
        await page.reload();
        await page.getByRole('heading', { name: 'Products unavailable', exact: true }).waitFor();
        await fits(page);
        assert.equal(failed.status, 503); assert.deepEqual(failed.state, snapshot);
        assert.ok(!failed.body.includes('held_preview_options') && !failed.body.includes('No saved options yet'));
        await keyboard(page, page.getByRole('link', { name: 'Back to my websites', exact: true }));
        await page.waitForURL(origin + '/dashboard');
        await page.unroute(origin + product + '/preview', unavailable);
        await page.goto(origin + product + '/preview');
        await page.getByRole('heading', { name: 'Saved options and stock', exact: true }).waitFor();
        // A link from an old preview must not bypass changed stock eligibility.
        const empty = await fixture({ method: 'POST', path: variant, form: { ...variantFields, revision: '1', stock_quantity: '0' } });
        assert.equal(empty.status, 302);
        await keyboard(page, page.getByRole('link', { name: 'Prepare private quote for Blue glaze', exact: true }));
        await page.waitForURL(origin + variant + '/quote');
        await page.getByRole('alert').waitFor();
        assert.equal(responses.at(-1).status, 422); assert.deepEqual(responses.at(-1).state, empty.state);
        assert.equal(await page.getByRole('button', { name: 'Save quote', exact: true }).count(), 0);
        await page.goBack(); await page.waitForURL(origin + product + '/preview');
        await page.reload(); assert.equal(await page.getByRole('link', { name: /^Prepare private quote/ }).count(), 0);
        const disabled = await fixture({ method: 'POST', path: product, form: { ...fields, revision: '1', available: '0' } });
        assert.equal(disabled.status, 302);
        await page.reload(); assert.equal(await page.getByRole('link', { name: /^Prepare private quote/ }).count(), 0);
        assert.deepEqual(responses.at(-1).state, disabled.state);
        for (const request of [{ path: '/services/11/store/products/1/preview' }, { path: product + '/preview', customer: 2 },
            { path: variant + '/quote', roles: ['support'] }]) {
            const denied = await fixture(request); assert.equal(denied.status, 404);
            assert.ok(!denied.body.includes(fields.description)); assert.deepEqual(denied.state, disabled.state);
        }
    });
}

for (const [width,javascript] of [[390,false],[1280,true]]) test('find saved quotes and recorded item details without losing search at '+width+'px', {timeout:30000}, async t => {
    const {page, fixture, responses} = await environment(t, width, javascript);
    const quotes = base + '/quotes';
    assert.equal((await fixture({method:'POST', path:base + '/products/new', form:{
        ...productFields, name:'Ceramic mug 100%', sku:'CERAMIC-01',
    }})).status, 302);
    assert.equal((await fixture({method:'POST', path:product + '/quote', form:{
        ...csrf, operation_key:'a'.repeat(64), product_revision:'1', quantity:'2',
    }})).status, 302);
    assert.equal((await fixture({method:'POST', path:base + '/products/new', form:{
        ...productFields, name:'Paper pouch', sku:'PAPER-01',
    }})).status, 302);
    assert.equal((await fixture({method:'POST', path:base + '/products/2/quote', form:{
        ...csrf, operation_key:'b'.repeat(64), product_revision:'1', quantity:'2',
    }})).status, 302);
    assert.equal((await fixture({method:'POST',path:product,form:{
        ...productFields,revision:'1',name:'Changed live draft name',sku:'CURRENT-99',price:'45.00',
    }})).status,302);
    const initial = await fixture({path:quotes});
    await page.goto(origin + quotes);
    await page.getByText('Filter quotes', { exact: true }).press('Enter');
    const search = page.getByRole('searchbox', {name:'Find a saved quote by item name or SKU', exact:true});
    await search.fill('ceramic-01');
    await keyboard(page, page.getByRole('button', {name:'Search', exact:true}));
    await page.waitForURL(url => url.pathname === quotes && url.searchParams.get('q') === 'ceramic-01' && !url.searchParams.get('saved_from') && !url.searchParams.get('saved_through'));
    const first = page.getByRole('link', {name:'Quote 1', exact:true});
    await first.waitFor();
    assert.equal(new URL(page.url()).searchParams.get('q'), 'ceramic-01');
    assert.equal(await page.getByRole('link', {name:'Quote 2', exact:true}).count(), 0);
    const card=page.locator('li.card').filter({has:first});
    assert.match(await card.innerText(),/Recorded SKU: CERAMIC-01 · Quantity: 2/);
    assert.ok((await card.innerText()).includes('Saved '+initial.state.website_store_checkout_drafts[0].created_at+' (recorded time)'));
    assert.ok(!(await card.innerText()).includes('CURRENT-99'));
    assert.ok(!(await card.innerText()).includes('Changed live draft name'));
    await fits(page);
    await keyboard(page, first);
    await page.getByRole('heading', {name:'Checkout quote 1'}).waitFor();
    assert.equal(await page.locator('dt').filter({hasText:/^SKU$/}).locator('xpath=following-sibling::dd[1]').innerText(),'CERAMIC-01');
    assert.equal(await page.locator('dt').filter({hasText:/^Quantity$/}).locator('xpath=following-sibling::dd[1]').innerText(),'2');
    await keyboard(page, page.getByRole('link', {name:'Back to checkout drafts', exact:true}));
    await page.waitForURL(url => url.pathname === quotes && url.searchParams.get('q') === 'ceramic-01' && !url.searchParams.get('saved_from') && !url.searchParams.get('saved_through'));
    assert.equal(await search.inputValue(), 'ceramic-01');
    await search.fill('#2');
    await keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    await page.waitForURL(url => url.pathname === quotes && url.searchParams.get('q') === '#2' && !url.searchParams.get('saved_from') && !url.searchParams.get('saved_through'));
    await page.getByRole('link',{name:'Quote 2',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Quote 1',exact:true}).count(),0);
    await keyboard(page,page.getByRole('link',{name:'Quote 2',exact:true}));
    await page.getByRole('heading',{name:'Checkout quote 2',exact:true}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Back to checkout drafts',exact:true}));
    await page.waitForURL(url => url.pathname === quotes && url.searchParams.get('q') === '#2' && !url.searchParams.get('saved_from') && !url.searchParams.get('saved_through'));
    assert.equal(new URL(page.url()).searchParams.get('q'),'#2');
    assert.equal(await search.inputValue(),'#2');
    await keyboard(page, page.getByRole('link', {name:'Clear search', exact:true}));
    await page.waitForURL(origin + quotes);
    assert.equal(await page.getByRole('link', {name:'Quote 2', exact:true}).count(), 1);
    await fits(page);
    assert.deepEqual(responses.at(-1).state, initial.state);
});

for (const width of [390, 1440]) {
    test(`saved quote cart-style preview preserves recorded terms and original edits at ${width}px`, { timeout: 60000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width);
        const quote = base + '/quotes/1';
        await page.goto(origin + base + '/quotes');
        await page.getByRole('heading', { name: 'No saved quotes yet', exact: true }).waitFor();
        assert.match(await page.locator('main').innerText(), /Private saved estimates only/);
        const fields = { ...productFields, name: 'Saved <script> mug ' + 'LongName'.repeat(16) };
        await fixture({ method: 'POST', path: base + '/products/new', form: fields });
        await fixture({ method: 'POST', path: product + '/variants/new', form: variantFields });
        await fixture({ method: 'POST', path: variant + '/quote', form: { ...csrf, operation_key: 'f'.repeat(64),
            product_revision: '1', variant_revision: '1', quantity: '2' } });
        await page.goto(origin + quote);
        await page.getByRole('heading', { name: 'Estimate summary', exact: true }).waitFor();
        assert.match(await page.locator('.store-quote-preview').innerText(), /39.80 USD/);
        assert.equal(await page.locator('.store-quote-preview form, .store-quote-preview button:not([data-quote-reference-copy])').count(), 0);
        for (const [theme, border] of [
            ['{"accent":"#F0A","business_phone":"PRIVATE-QUOTE-THEME"}', 'rgb(255, 0, 170)'],
            ['{"accent":"#fff; color:red"}', 'rgb(13, 110, 253)'],
        ]) {
            const saved = await fixture({ path: quote, theme });
            await page.reload();
            const panel = page.locator('.store-quote-preview__panel').first();
            assert.deepEqual(await panel.evaluate(el => { const s=getComputedStyle(el);return [s.color,s.backgroundColor,s.borderInlineStartColor]; }),
                ['rgb(36, 33, 38)', 'rgb(255, 255, 255)', border]);
            assert.ok(!(await page.content()).includes('PRIVATE-QUOTE-THEME'));
            assert.equal(await page.locator('.store-quote-preview h3').innerText(), fields.name);
            await fits(page);
            assert.deepEqual(responses.at(-1).state, saved.state);
        }
        for (let cycle=0;cycle<2;cycle++) {
            await keyboard(page, page.getByRole('link', { name: 'Back to checkout drafts', exact: true }));
            await page.waitForURL(origin + base + '/quotes');
            await keyboard(page, page.getByRole('link', { name: 'Quote 1', exact: true }));
            await page.waitForURL(origin + quote);
            await page.goBack();await page.waitForURL(origin + base + '/quotes');
            await page.goForward();await page.waitForURL(origin + quote);
        }
        const changed=await fixture({ method:'POST',path:product,form:{ ...fields, revision:'1', name:'Current changed product', price:'99', available:'0' } });
        await fixture({ method:'POST',path:variant,form:{ ...variantFields, revision:'1', stock_quantity:'0' } });
        const current=(await fixture({path:quote})).state;
        await page.reload();
        assert.match(await page.locator('.store-quote-preview').innerText(), /39.80 USD/);
        assert.ok(!(await page.locator('.store-quote-preview').innerText()).includes('99.00 USD'));
        assert.equal(await page.locator('.store-quote-preview h3').innerText(), fields.name);
        assert.deepEqual(responses.at(-1).state,current);

        // Native new-tab navigation leaves unsaved product fields and the #85 guard alone.
        const editor=await context.newPage();await editor.goto(origin+product);
        await editor.getByLabel('Product name', {exact:true}).fill('Keep my unsaved Store edit');
        const [preview]=await Promise.all([context.waitForEvent('page'),
            keyboard(editor,editor.getByRole('link',{name:'Preview saved quotes (new tab)',exact:true}))]);
        await preview.getByRole('link',{name:'Quote 1',exact:true}).press('Enter');
        await preview.waitForURL(origin+quote);
        await preview.getByRole('heading',{name:'Estimate summary',exact:true}).waitFor();
        await preview.close();
        assert.equal(await editor.getByLabel('Product name',{exact:true}).inputValue(),'Keep my unsaved Store edit');
        await protectedEdits(editor);await editor.close();

        let failed;
        const unavailable=async route=>{
            failed=await fixture({path:quote,quoteStorage:false});
            await route.fulfill({status:failed.status,contentType:'text/html',body:failed.body});
        };
        await page.route(origin+quote,unavailable);await page.reload();
        await page.getByRole('heading',{name:'Products unavailable',exact:true}).waitFor();
        assert.equal(failed.status,503);assert.deepEqual(failed.state,current);
        assert.ok(!failed.body.includes('held_quote_preview'));
        await keyboard(page,page.getByRole('link',{name:'Back to my websites',exact:true}));
        await page.waitForURL(origin+'/dashboard');
        await page.unroute(origin+quote,unavailable);await page.goto(origin+quote);
        await page.getByRole('heading',{name:'Estimate summary',exact:true}).waitFor();
        assert.deepEqual(responses.at(-1).state,current);
        assert.equal((await fixture({path:quote,roles:['support']})).status,404);
        assert.equal((await fixture({path:'/services/11/store/quotes/1'})).status,404);
        assert.equal((await fixture({path:quote,customer:2})).status,404);
        assert.equal(current.jobs,0);assert.deepEqual(current.published,['.','..']);
    });
}

test('exhausted draft pages return to newest drafts without changing data', { timeout: 30000 }, async t => {
    const { page, fixture } = await environment(t, 390);
    assert.equal((await fixture({ method: 'POST', path: base + '/products/new', form: productFields })).status, 302);
    await page.goto(origin + base + '/products?before=1');
    await page.getByRole('heading', { name: 'No product drafts on this page' }).waitFor();
    const newest = page.getByRole('link', { name: 'Newest drafts', exact: true });
    assert.equal(await newest.count(), 1);
    await keyboard(page, newest);
    await page.waitForURL(origin + base + '/products');
    await page.getByRole('link', { name: productFields.name, exact: true }).waitFor();
    assert.equal(await page.getByRole('link', { name: 'Add product', exact: true }).count(), 1);
    await fits(page);
});

test('a quote opened from older options returns to those choices after a native validation error', {timeout:30000}, async t => {
    const {page, fixture, responses} = await environment(t, 390, false);
    assert.equal((await fixture({method:'POST', path:base + '/products/new', form:productFields})).status, 302);
    for (let n = 1; n <= 26; n++) {
        assert.equal((await fixture({method:'POST', path:product + '/variants/new', form:{
            ...variantFields, name:'Quote option ' + n, sku:'QUOTE-' + n,
        }})).status, 302);
    }
    const initial = await fixture({path:product + '/quote'});
    await page.goto(origin + product + '/quote');
    await keyboard(page, page.getByRole('link', {name:'Older choices', exact:true}));
    await page.waitForURL(url => url.pathname === product + '/quote' && url.searchParams.has('before'));
    const choices = page.url();
    const picked = page.getByRole('link', {name:'Quote option 1', exact:true});
    await keyboard(page, picked);
    await page.waitForURL(url => url.pathname === variant + '/quote');
    assert.equal(new URL(page.url()).searchParams.get('choices_before'), new URL(choices).searchParams.get('before'));
    const back = page.getByRole('link', {name:'Back to these variant choices', exact:true});
    assert.equal(new URL(await back.getAttribute('href'), origin).href, choices);
    const quantity = page.getByRole('textbox', {name:'Quantity', exact:true});
    await quantity.fill('20'); // beyond the fixture's recorded 7 units
    await keyboard(page, page.getByRole('button', {name:'Save quote', exact:true}));
    await page.getByRole('alert').filter({hasText:'recorded stock'}).waitFor();
    assert.equal(await quantity.getAttribute('aria-invalid'), 'true');
    assert.deepEqual((await quantity.getAttribute('aria-describedby')).split(' '), ['store-quote-count-help', 'store-quote-quantity-error']);
    assert.match(await page.locator('#store-quote-quantity-error').innerText(), /recorded stock/);
    assert.equal(await quantity.inputValue(), '20');
    assert.equal(responses.at(-1).status, 422);
    assert.deepEqual(responses.at(-1).state, initial.state);
    await keyboard(page, back);
    await page.waitForURL(choices);
    assert.equal(await picked.count(), 1);
    assert.equal(await page.getByRole('link', {name:'Quote option 26', exact:true}).count(), 0);
    assert.deepEqual(responses.at(-1).state, initial.state);
    await fits(page);

    await page.goto(origin + variant + '/quote?choices_before=https%3A%2F%2Fexample.invalid');
    assert.equal(await page.getByRole('link', {name:'Choose variant', exact:true}).getAttribute('href'), product + '/quote');
    assert.equal(await page.getByRole('form', {name:'Prepare checkout quote'}).getAttribute('action'), variant + '/quote');
});

test('a saved quote returns to the exact filtered product results without JavaScript', {timeout:30000}, async t => {
    const {page,fixture,responses}=await environment(t,320,false);
    await fixture({method:'POST',path:base+'/products/new',form:productFields});
    await fixture({method:'POST',path:base+'/products/new',form:{...productFields,name:'Another mug',sku:'MUG-02'}});
    await fixture({method:'POST',path:product+'/variants/new',form:variantFields});
    const list=origin+base+'/products?q=mug&availability=available&before=2';
    const backToProducts=()=>page.getByRole('link',{name:'Back to product results',exact:true});
    await page.goto(list);
    assert.equal(await page.getByRole('link',{name:'Another mug',exact:true}).count(),0);
    await keyboard(page,page.getByRole('link',{name:'Prepare quote for '+productFields.name,exact:true}));
    await page.getByRole('heading',{name:'Choose a variant for your quote',exact:true}).waitFor();
    assert.equal(new URL(await backToProducts().getAttribute('href'),origin).href,list);
    const initial=responses.at(-1).state;
    await page.getByRole('searchbox',{name:'Find an available variant by name or SKU',exact:true}).fill(variantFields.name);
    await keyboard(page,page.getByRole('button',{name:'Search choices'}));
    await page.waitForURL(url=>url.searchParams.get('q')===variantFields.name);
    await keyboard(page,page.getByRole('link',{name:variantFields.name,exact:true}));
    await page.getByLabel('Quantity',{exact:true}).fill('20');
    await keyboard(page,page.getByRole('button',{name:'Save quote',exact:true}));
    await page.getByRole('alert').filter({hasText:'recorded stock'}).waitFor();
    assert.equal(new URL(await backToProducts().getAttribute('href'),origin).href,list);
    assert.deepEqual(responses.at(-1).state,initial);
    await page.getByLabel('Quantity',{exact:true}).fill('2');
    await keyboard(page,page.getByRole('button',{name:'Save quote',exact:true}));
    await page.getByRole('heading',{name:'Checkout quote 1',exact:true}).waitFor();
    assert.equal(new URL(await backToProducts().getAttribute('href'),origin).href,list);
    await keyboard(page,backToProducts());
    await page.waitForURL(list);
    assert.equal(await page.getByRole('link',{name:productFields.name,exact:true}).count(),1);
    assert.equal(await page.getByRole('link',{name:'Another mug',exact:true}).count(),0);
    assert.equal(responses.at(-1).state.website_store_checkout_drafts.length,1);
    assert.equal(responses.at(-1).state.jobs,0);
    const invalid='?product_q%5B%5D=bad&product_before=https%3A%2F%2Fexample.invalid&product_availability=bogus&product_option_stock=bad';
    await page.goto(origin+base+'/quotes/1'+invalid);
    assert.equal(await backToProducts().count(),0);
    assert.equal((await fixture({path:base+'/quotes/1?product_q=mug',customer:2})).status,404);
    await fits(page);
});

test('adding a variant starts from and returns to the filtered stock page', {timeout:30000}, async t => {
    const {page, fixture, responses} = await environment(t, 390, false);
    const variants = product + '/variants';
    assert.equal((await fixture({method:'POST', path:base+'/products/new', form:productFields})).status, 302);
    for (let n = 1; n <= 26; n++) {
        assert.equal((await fixture({method:'POST', path:variants+'/new', form:{
            ...variantFields, name:'Glaze option '+n, sku:'GLAZE-'+n, stock_quantity:'0',
        }})).status, 302);
    }
    const initial = await fixture({path:variants});
    await page.goto(origin+variants+'?stock=out&q=glaze');
    await keyboard(page, page.getByRole('link', {name:'Older variants', exact:true}));
    await page.waitForURL(url=>url.pathname===variants && url.searchParams.has('before'));
    const parameters = Object.fromEntries(new URL(page.url()).searchParams);
    assert.equal(parameters.stock,'out');
    assert.equal(parameters.q,'glaze');
    assert.match(parameters.before,/^[1-9][0-9]*$/);
    const open = page.getByRole('link', {name:'Add variant', exact:true});
    const destination = new URL(await open.getAttribute('href'),origin);
    assert.equal(destination.pathname, variants+'/new');
    assert.deepEqual(Object.fromEntries(destination.searchParams),parameters);
    await keyboard(page,open);
    await page.waitForURL(destination.href);
    const back = page.getByRole('link', {name:'Back to filtered variants',exact:true});
    const returnUrl = new URL(await back.getAttribute('href'),origin);
    assert.equal(returnUrl.pathname,variants);
    assert.deepEqual(Object.fromEntries(returnUrl.searchParams),parameters);
    await keyboard(page,back);
    await page.waitForURL(returnUrl.href);
    assert.equal(await page.getByRole('link', {name:'Glaze option 1',exact:true}).count(),1);
    assert.equal(await page.getByRole('link', {name:'Glaze option 26',exact:true}).count(),0);
    assert.deepEqual(responses.at(-1).state,initial.state);
    await page.goto(origin+variants+'/new?before=https%3A%2F%2Fexample.invalid&stock=fake&q%5B%5D=glaze');
    assert.equal(await page.getByRole('link', {name:'Back to variants and stock',exact:true}).getAttribute('href'),variants);
    assert.deepEqual(responses.at(-1).state,initial.state);
    await fits(page);
});

test('older variants stay in context after native validation and a successful stock edit', {timeout:30000}, async t => {
    const {page, fixture, responses} = await environment(t, 390, false);
    const variants = product + '/variants';
    assert.equal((await fixture({method:'POST', path:base + '/products/new', form:productFields})).status, 302);
    for (let n = 1; n <= 26; n++) {
        assert.equal((await fixture({method:'POST', path:variants + '/new', form:{
            ...variantFields, name:'Stock option ' + n, sku:'STOCK-' + n,
        }})).status, 302);
    }
    const initial = await fixture({path:variants});
    await page.goto(origin + variants);
    await keyboard(page, page.getByRole('link', {name:'Older variants', exact:true}));
    await page.waitForURL(url => url.pathname === variants && url.searchParams.has('before'));
    const older = page.url();
    const draft = origin + variant + new URL(older).search;
    await keyboard(page, page.getByRole('link', {name:'Stock option 1', exact:true}));
    await page.waitForURL(draft);
    const back = page.getByRole('link', {name:'Back to older variants', exact:true});
    const stock = page.getByRole('textbox', {name:'Stock on hand', exact:true});
    const save = page.getByRole('button', {name:'Save variant draft', exact:true});

    await stock.fill('1.1');
    await keyboard(page, save);
    await page.getByRole('alert').filter({hasText:'whole number'}).waitFor();
    assert.equal(await stock.inputValue(), '1.1');
    assert.equal(responses.at(-1).status, 422);
    assert.deepEqual(responses.at(-1).state, initial.state);
    assert.equal(page.url(), draft);
    assert.equal(new URL(await back.getAttribute('href'), origin).href, older);

    await stock.fill('8');
    await Promise.all([
        page.waitForResponse(response => response.url() === draft && response.request().method() === 'GET'),
        keyboard(page, save),
    ]);
    assert.equal(responses.at(-2).status, 302);
    assert.equal(responses.at(-2).headers.Location, new URL(draft).pathname + new URL(draft).search);
    assert.equal(responses.at(-1).status, 200);
    assert.equal(await stock.inputValue(), '8');
    assert.equal(page.url(), draft);
    await keyboard(page, back);
    await page.waitForURL(older);
    assert.equal(await page.getByRole('link', {name:'Stock option 1', exact:true}).count(), 1);
    assert.equal(await page.getByRole('link', {name:'Stock option 26', exact:true}).count(), 0);
    assert.equal(await page.getByText('Stock on hand 8', {exact:true}).count(), 1);
    const final = responses.at(-1).state;
    assert.equal(final.audits, initial.state.audits + 1);
    assert.equal(final.jobs, initial.state.jobs);
    assert.deepEqual(final.website_store_checkout_drafts, initial.state.website_store_checkout_drafts);
    assert.deepEqual(final.published, initial.state.published);
    await fits(page);
});

for (const [width,javascript] of [[390,true],[1280,true],[390,false]]) test('unsaved quote subtotal preview and authoritative save at '+width+'px JavaScript '+javascript,{timeout:30000},async t=>{
    const {page,fixture,responses}=await environment(t,width,javascript);
    await fixture({method:'POST',path:base+'/products/new',form:{...productFields,price:'0.10'}});
    const initial=await fixture({path:product+'/quote'});
    await page.goto(origin+product+'/quote');
    const quantity=page.getByLabel('Quantity',{exact:true});
    const output=page.locator('[data-quote-subtotal]');
    await quantity.fill('3');
    if(javascript){
        await output.filter({hasText:'Unsaved item subtotal: 0.30 USD.'}).waitFor();
        assert.equal(await page.locator('form[data-quote-estimate]').getAttribute('data-quote-max-quantity'),'2147483647');
        await quantity.fill('0003');
        assert.equal(await output.innerText(),'Unsaved item subtotal: 0.30 USD.');
        await quantity.fill('2147483648');
        assert.match(await output.innerText(),/within the quantity limit/);
        await quantity.fill('3');
        assert.deepEqual(responses.at(-1).state,initial.state,'Local previews never create a quote or reserve stock');
    }else{
        assert.equal(await output.isVisible(),false);
    }
    assert.match(await page.locator('form[data-quote-estimate]').innerText(),/Taxes, delivery and a final checkout total are not calculated/);
    await fits(page);
    await keyboard(page,page.getByRole('button',{name:'Save quote',exact:true}));
    await page.getByRole('heading',{name:'Checkout quote 1',exact:true}).waitFor();
    assert.match(await page.locator('.store-quote-preview').innerText(),/0.30 USD/);
    assert.equal(responses.at(-1).state.website_store_checkout_drafts.length,1);
});

for (const [width,value,expected] of [[390,'7','Unsaved item subtotal: 0.70 USD.'],[1280,'2147483648','Enter a positive whole number within the quantity limit to preview the subtotal.']]) {
    test('Quote subtotal follows the native history-restored quantity at '+width+'px',async t=>{
        const {page,fixture,responses}=await environment(t,width,true);
        await fixture({method:'POST',path:base+'/products/new',form:{...productFields,price:'0.10'}});
        const initial=await fixture({path:product+'/quote'});
        const quoteUrl=origin+product+'/quote';
        await page.goto(quoteUrl);
        const quantity=page.getByLabel('Quantity',{exact:true});
        const output=page.locator('[data-quote-subtotal]');
        await output.waitFor();
        assert.equal(await quantity.inputValue(),'1');
        assert.equal(await output.innerText(),'Unsaved item subtotal: 0.10 USD.');
        await quantity.fill(value);
        assert.equal(await output.innerText(),expected);
        page.on('dialog',async dialog=>await dialog.accept());
        const back=page.getByRole('link',{name:'Back to source draft',exact:true});
        const destination=origin+await back.getAttribute('href');
        await Promise.all([page.waitForURL(destination),back.press('Enter')]);
        await page.goBack();
        await page.waitForURL(quoteUrl);
        await page.waitForLoadState('load');
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        assert.equal(await page.evaluate(()=>performance.getEntriesByType('navigation')[0]?.type),'back_forward');
        assert.equal(await quantity.inputValue(),value,'The native history entry restores the edited quantity');
        assert.equal(await output.innerText(),expected,'The displayed subtotal must reflect the restored quantity, not the initial server value');
        assert.deepEqual(responses.at(-1).state,initial.state);
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        await fits(page);
    });
}

test('quote subtotal arithmetic stays exact for zero cents maximum bounds and overflow',async t=>{
    const page=await browser.newPage();t.after(()=>page.close());
    const script=readFileSync(new URL('../../public/assets/store-quote-estimate.js',import.meta.url),'utf8');
    const cases=[
        ['0.00','2147483647','', 'Unsaved item subtotal: 0.00 USD.'],
        ['0.01','3','', 'Unsaved item subtotal: 0.03 USD.'],
        ['0.10','3','', 'Unsaved item subtotal: 0.30 USD.'],
        ['92233720368547758.07','1','', 'Unsaved item subtotal: 92233720368547758.07 USD.'],
        ['92233720368547758.07','2','', 'This amount is too large to preview. Review the quantity before saving.'],
        ['1.00','0000000002','', 'Unsaved item subtotal: 2.00 USD.'],
        ['0.01','2','1', 'Choose a quantity within the recorded stock to preview the subtotal.'],
        ['0.01','0','', 'Enter a positive whole number within the quantity limit to preview the subtotal.'],
        ['0.01','1e2','', 'Enter a positive whole number within the quantity limit to preview the subtotal.'],
    ];
    for(const [price,count,stock,expected] of cases){
        await page.setContent('<form data-quote-estimate data-quote-unit-price="'+price+'" data-quote-max-quantity="2147483647" data-quote-max-minor="9223372036854775807" data-quote-recorded-stock="'+stock+'"><input name="quantity" value="'+count+'"><p data-quote-subtotal hidden role="status"></p></form>');
        await page.addScriptTag({content:script});
        assert.equal(await page.locator('[data-quote-subtotal]').innerText(),expected);
    }
});

for(const [width,javascript] of [[390,false],[1280,true]])test('find eligible quote variants and return to filtered older choices at '+width+'px',{timeout:40000},async t=>{
    const {page,fixture,responses}=await environment(t,width,javascript);
    await fixture({method:'POST',path:base+'/products/new',form:productFields});
    for(let n=1;n<=28;n++)await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,name:'Choice '+n,sku:'CHOICE-'+n}});
    await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,name:'Choice unavailable',sku:'BLOCKED',available:'0'}});
    await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,name:'Choice empty',sku:'EMPTY',stock_quantity:'0'}});
    const initial=await fixture({path:product+'/quote'});
    await page.goto(origin+product+'/quote');
    const search=page.getByRole('searchbox',{name:'Find an available variant by name or SKU',exact:true});
    await search.fill('Choice');
    await Promise.all([page.waitForURL(url=>url.searchParams.get('q')==='Choice'&&!url.searchParams.has('before')),keyboard(page,page.getByRole('button',{name:'Search choices',exact:true}))]);
    assert.equal(await page.getByRole('link',{name:'Choice unavailable',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Choice empty',exact:true}).count(),0);
    await Promise.all([page.waitForURL(url=>url.searchParams.has('before')),keyboard(page,page.getByRole('link',{name:'Browse older choices',exact:true}))]);
    const before=new URL(page.url()).searchParams.get('before');
    assert.ok(before);
    assert.equal(new URL(page.url()).searchParams.get('q'),'Choice');
    await Promise.all([page.waitForURL(url=>url.pathname.endsWith('/variants/1/quote')),keyboard(page,page.getByRole('link',{name:'Choice 1',exact:true}))]);
    assert.equal(new URL(page.url()).searchParams.get('choices_q'),'Choice');
    await page.getByLabel('Quantity',{exact:true}).fill('8');
    await keyboard(page,page.getByRole('button',{name:'Save quote',exact:true}));
    await page.getByRole('alert').filter({hasText:'recorded stock'}).waitFor();
    const back=page.getByRole('link',{name:'Back to these variant choices',exact:true});
    assert.equal(await back.getAttribute('href'),product+'/quote?before='+before+'&q=Choice');
    await Promise.all([page.waitForURL(url=>url.pathname.endsWith('/products/1/quote')),keyboard(page,back)]);
    assert.equal(await search.inputValue(),'Choice');
    assert.equal(new URL(page.url()).searchParams.get('before'),before);
    await Promise.all([page.waitForURL(url=>url.search===''),keyboard(page,page.getByRole('link',{name:'Clear choice search',exact:true}))]);
    assert.equal(new URL(page.url()).search,'');
    await search.fill('BLOCKED');
    await keyboard(page,page.getByRole('button',{name:'Search choices',exact:true}));
    await page.getByText('No matching available variants',{exact:true}).waitFor();
    await fits(page);
    assert.deepEqual(responses.at(-1).state,initial.state);
});

for (const [width, javaScriptEnabled] of [[390, false], [1440, true]]) {
    test(`private saved quote text downloads preserve recorded data at ${width}px, JS ${javaScriptEnabled}`, async t => {
        const { page, fixture, responses } = await environment(t, width, javaScriptEnabled);
        assert.equal((await fixture({ method:'POST', path:base+'/products/new', form:productFields })).status, 302);
        assert.equal((await fixture({ method:'POST', path:product+'/quote', form:{...csrf, product_revision:'1', operation_key:'a'.repeat(64), quantity:'3'} })).status, 302);
        assert.equal((await fixture({ method:'POST', path:product, form:{...productFields, revision:'1', name:'Changed product', price:'25.00', available:'0'} })).status, 302);
        const quote = origin + base + '/quotes/1?q=mug&before=5';
        await page.goto(quote);
        await page.getByRole('heading', {name:'Checkout quote 1', exact:true}).waitFor();
        const before = responses.at(-1).state;
        const pending = page.waitForEvent('download');
        await keyboard(page, page.getByRole('link', {name:'Download saved quote (.txt)', exact:true}));
        const download = await pending;
        assert.equal(download.suggestedFilename(), 'sitecritter-quote-1.txt');
        const text = readFileSync(await download.path(), 'utf8');
        for (const expected of ['Item: Studio mug', 'Recorded SKU: MUG-01', 'Quantity: 3', 'Estimated unit price: 19.90 USD', 'Estimated item subtotal: 59.70 USD', 'not an order or payment receipt', 'Taxes, delivery and a final checkout total are not calculated here.', 'does not reserve stock or take payment']) assert.ok(text.includes(expected), expected);
        assert.ok(!text.includes('Changed product'));
        assert.equal(page.url(), quote);
        assert.equal(responses.at(-1).headers['Content-Type'], 'text/plain; charset=utf-8');
        assert.deepEqual(responses.at(-1).state, before);
        assert.equal(before.jobs, 0); assert.deepEqual(before.published, ['.', '..']);
        await fits(page);
    });
}

for(const [width,javascript] of [[390,false],[1280,true]])test('compare a saved quote with the current item in a separate tab at '+width+'px',{timeout:30000},async t=>{
    const {page,context,fixture,responses}=await environment(t,width,javascript);
    await fixture({method:'POST',path:base+'/products/new',form:productFields});
    await fixture({method:'POST',path:product+'/variants/new',form:variantFields});
    await fixture({method:'POST',path:variant+'/quote',form:{...csrf,operation_key:'9'.repeat(64),product_revision:'1',variant_revision:'1',quantity:'2'}});
    await fixture({method:'POST',path:variant,form:{...variantFields,revision:'1',name:'Changed current option',sku:'CURRENT-OPTION'}});
    const before=await fixture({path:base+'/quotes/1'});
    await page.goto(origin+base+'/quotes/1');
    assert.equal(await page.locator('.store-quote-preview h3').innerText(),'Studio mug');
    assert.match(await page.locator('.store-quote-preview').innerText(),/Blue glaze/);
    assert.match(await page.locator('.store-quote-preview').innerText(),/39.80 USD/);
    const compare=page.getByRole('link',{name:'Review current variant draft (new tab)',exact:true});
    assert.equal(await compare.getAttribute('href'),variant);
    const popup=context.waitForEvent('page');
    await keyboard(page,compare);
    const current=await popup;await current.waitForLoadState();
    assert.equal(await current.evaluate(()=>window.opener),null);
    assert.equal(await current.getByLabel('Variant name',{exact:true}).inputValue(),'Changed current option');
    assert.equal(await current.getByLabel('SKU',{exact:true}).inputValue(),'CURRENT-OPTION');
    assert.equal(page.url(),origin+base+'/quotes/1');
    assert.match(await page.locator('.store-quote-preview').innerText(),/Blue glaze/);
    assert.deepEqual(responses.at(-1).state,before.state);
    await fits(page);await fits(current);
    await current.close();
});

test('newer quote pages retain filtered order and detail return context on a phone without JavaScript',async t=>{
    const {page,fixture,responses}=await environment(t,390,false);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    for(let i=1;i<=65;i++) assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:i.toString(16).padStart(64,'0')}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...productFields,name:'Other item',sku:'OTHER'}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/2/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:'b'.repeat(64)}})).status,302);
    const before=(await fixture({path:base+'/quotes'})).state;
    const ids=async()=>await page.getByRole('link',{name:/^Quote [0-9]+$/}).allTextContents();
    const expected=(high,low)=>Array.from({length:high-low+1},(_,i)=>'Quote '+(high-i));
    await page.goto(origin+base+'/quotes?q=MUG-01');
    assert.deepEqual(await ids(),expected(65,41));
    const activate=async name=>{const link=page.getByRole('link',{name,exact:true});await link.focus();await keyboard(page,link);};
    await activate('Older quotes');await page.waitForURL(url=>url.searchParams.get('before')==='41');
    assert.deepEqual(await ids(),expected(40,16));
    await activate('Older quotes');await page.waitForURL(url=>url.searchParams.get('before')==='16');
    assert.deepEqual(await ids(),expected(15,1));
    assert.equal(await page.getByRole('link',{name:'Older quotes',exact:true}).count(),0);
    await activate('Newer quotes');await page.waitForURL(url=>url.searchParams.get('after')==='15'&&url.searchParams.get('q')==='MUG-01');
    assert.deepEqual(await ids(),expected(40,16));
    await activate('Quote 40');await page.getByRole('heading',{name:'Checkout quote 40',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Back to checkout drafts',exact:true}).getAttribute('href'),base+'/quotes?q=MUG-01&after=15');
    await activate('Back to checkout drafts');await page.waitForURL(url=>url.pathname===base+'/quotes'&&url.searchParams.get('after')==='15');
    assert.deepEqual(await ids(),expected(40,16));
    await activate('Newer quotes');await page.waitForURL(url=>url.searchParams.get('after')==='40');
    assert.deepEqual(await ids(),expected(65,41));
    assert.equal(await page.getByRole('link',{name:'Newer quotes',exact:true}).count(),0);
    await page.goto(origin+base+'/quotes?q=MUG-01&after=65');
    await page.getByRole('heading',{name:'No newer matching quotes',exact:true}).waitFor();
    await activate('Newest quotes');await page.waitForURL(url=>url.searchParams.get('q')==='MUG-01'&&!url.searchParams.has('after'));
    assert.deepEqual(await ids(),expected(65,41));
    await fits(page);assert.deepEqual(responses.at(-1).state,before);
    assert.equal(before.jobs,0);assert.deepEqual(before.published,['.','..']);
});

test('related estimate history survives item renames and preserves native filter and detail context without JavaScript',async t=>{
    const {page,fixture,responses}=await environment(t,390,false);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:'a'.repeat(64)}})).status,302);
    assert.equal((await fixture({method:'POST',path:product,form:{...productFields,revision:'1',name:'Renamed mug',sku:'NEW-MUG'}})).status,302);
    for(let i=2;i<=27;i++) assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'2',quantity:'1',operation_key:i.toString(16).padStart(64,'0')}})).status,302);
    assert.equal((await fixture({method:'POST',path:product+'/variants/new',form:variantFields})).status,302);
    assert.equal((await fixture({method:'POST',path:variant+'/quote',form:{...csrf,product_revision:'2',variant_revision:'1',quantity:'1',operation_key:'b'.repeat(64)}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...productFields,name:'Renamed mug',sku:'OTHER'}})).status,302);
    const before=(await fixture({method:'POST',path:base+'/products/2/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:'c'.repeat(64)}})).state;
    const activate=async name=>{const link=page.getByRole('link',{name,exact:true});await link.focus();await keyboard(page,link);};
    await page.goto(origin+base+'/quotes/1');
    await activate('Saved estimates for this recorded item');
    await page.waitForURL(url=>url.pathname===base+'/quotes'&&url.searchParams.get('related')==='1');
    await page.getByRole('heading',{name:'Same recorded item as Quote 1',exact:true}).waitFor();
    await page.getByRole('region',{name:'Recorded item history',exact:true}).getByText('Studio mug',{exact:false}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Quote 28',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Quote 29',exact:true}).count(),0);
    await activate('Older quotes');await page.waitForURL(url=>url.searchParams.get('before')==='3'&&url.searchParams.get('related')==='1');
    assert.deepEqual(await page.getByRole('link',{name:/^Quote [0-9]+$/}).allTextContents(),['Quote 2','Quote 1']);
    await activate('Quote 2');await page.getByRole('heading',{name:'Checkout quote 2',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Back to checkout drafts',exact:true}).getAttribute('href'),base+'/quotes?related=1&before=3');
    await activate('Back to checkout drafts');await page.waitForURL(url=>url.pathname===base+'/quotes'&&url.searchParams.get('before')==='3');
    const search=page.getByRole('searchbox',{name:'Find a saved quote by item name or SKU'});
    await search.fill('MUG-01');await keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    await page.waitForURL(url=>url.searchParams.get('related')==='1'&&url.searchParams.get('q')==='MUG-01');
    assert.deepEqual(await page.getByRole('link',{name:/^Quote [0-9]+$/}).allTextContents(),['Quote 1']);
    await activate('Clear search');await page.waitForURL(origin+base+'/quotes?related=1');
    await search.fill('Renamed');await keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    await page.waitForURL(url=>url.searchParams.get('related')==='1'&&url.searchParams.get('q')==='Renamed');
    await activate('Clear recorded item filter');await page.waitForURL(origin+base+'/quotes?q=Renamed');
    await page.getByRole('link',{name:'Quote 29',exact:true}).waitFor();
    await page.getByRole('link',{name:'Quote 28',exact:true}).waitFor();
    assert.equal(await page.getByRole('region',{name:'Recorded item history',exact:true}).count(),0);
    assert.deepEqual(responses.at(-1).state,before);await fits(page);
    assert.equal(before.jobs,0);assert.deepEqual(before.published,['.','..']);
});

for (const [width, javaScriptEnabled] of [[390, false], [1440, true]]) {
    test(`saved quote print layout preserves recorded estimate terms at ${width}px, JS ${javaScriptEnabled}`, async t => {
        const { page, fixture, responses } = await environment(t, width, javaScriptEnabled);
        assert.equal((await fixture({method:'POST', path:base+'/products/new', form:{...productFields, name:'Long recorded '+ 'name '.repeat(25)}})).status, 302);
        assert.equal((await fixture({method:'POST', path:product+'/quote', form:{...csrf, product_revision:'1', operation_key:'a'.repeat(64), quantity:'3'}})).status, 302);
        const snapshot = (await fixture({method:'POST', path:product, form:{...productFields, revision:'1', name:'Changed product', price:'25.00', available:'0'}})).state;
        await page.emulateMedia({colorScheme:'dark'});
        await page.goto(origin + base + '/quotes/1');
        const navigation = page.getByRole('navigation', {name:'Website navigation', exact:true});
        assert.equal(await navigation.isVisible(), true);
        await page.getByText('Use your browser’s Print command', {exact:false}).waitFor();
        const freshEstimate = page.getByRole('link', {name:'Prepare another estimate with this quantity (new tab)',exact:true});
        await freshEstimate.waitFor();
        await page.emulateMedia({media:'print'});
        assert.equal(await freshEstimate.isVisible(), false);
        assert.equal(await navigation.isVisible(), false);
        assert.equal(await page.getByRole('navigation', {name:'Main navigation', exact:true}).isVisible(), false);
        assert.equal(await page.getByRole('link', {name:'Back to checkout drafts',exact:true}).isVisible(), false);
        assert.equal(await page.getByRole('link', {name:'Review current product draft (new tab)',exact:true}).isVisible(), false);
        const visible = await page.locator('.store-quote-preview').innerText();
        for (const text of ['Checkout quote 1', '(recorded time)', 'Long recorded', 'MUG-01', 'Quantity', '59.70 USD', '19.90 USD', 'Private quote preview', 'not an order or a working checkout', 'No stock is reserved and no payment is taken.', 'Taxes, delivery and a final checkout total are not calculated here.']) assert.ok(visible.includes(text), text);
        for (const excluded of ['Changed product', 'Use your browser', 'The decorative accent', 'Back to checkout drafts', 'Review current products', 'The original item is not available', 'Compare the current item', 'Prepare a new estimate']) assert.ok(!visible.includes(excluded), excluded);
        assert.deepEqual(await page.locator('.store-quote-preview__panel').first().evaluate(el=>{const s=getComputedStyle(el);return {color:s.color,border:s.borderInlineStartColor,radius:s.borderRadius,layout:getComputedStyle(el.parentElement).display};}), {color:'rgb(0, 0, 0)',border:'rgb(0, 0, 0)',radius:'0px',layout:'block'});
        const requestCount = responses.length;
        const pdf = await page.pdf({format:'A4', printBackground:false});
        assert.equal(pdf.subarray(0,5).toString(), '%PDF-'); assert.ok(pdf.length>5000);
        assert.equal(responses.length, requestCount, 'Printing makes no application requests');
        assert.deepEqual(responses.at(-1).state, snapshot);
        await fits(page);
        await page.emulateMedia({media:'screen'});
        assert.equal(await navigation.isVisible(), true);
        await page.getByRole('link', {name:'Review current product draft (new tab)',exact:true}).waitFor();
        assert.equal(snapshot.jobs,0); assert.deepEqual(snapshot.published,['.','..']);
    });
}

test('quote result totals stay scoped to the search across older and empty pages without JavaScript', async t => {
    const { page, fixture, responses } = await environment(t, 390, false);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    for(let i=0;i<26;i++) assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:i.toString(16).padStart(64,'0')}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...productFields,name:'Canvas bag',sku:'BAG-01'}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/2/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:'b'.repeat(64)}})).status,302);
    const foreign='/services/11/store/products';
    assert.equal((await fixture({method:'POST',path:foreign+'/new',form:{...productFields,name:'Outside mug'}})).status,302);
    const before=(await fixture({method:'POST',path:foreign+'/3/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:'c'.repeat(64)}})).state;
    await page.goto(origin+base+'/quotes');
    await page.getByText('27 saved quotes',{exact:true}).waitFor();
    await page.getByText('Filter quotes', { exact: true }).press('Enter');
    const search=page.getByRole('searchbox',{name:'Find a saved quote by item name or SKU'});
    await search.fill('MUG-01');
    await keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    await page.getByText('26 matching saved quotes',{exact:true}).waitFor();
    assert.match(await page.locator('[data-quote-result-summary]').innerText(), /25 on this page/);
    // Older navigation remains at the end of the 25 visible quote cards.
    const older=page.getByRole('link',{name:'Older quotes',exact:true});await older.focus();await older.press('Enter');
    await page.waitForURL(url=>url.searchParams.get('before')==='2');
    assert.match(await page.locator('[data-quote-result-summary]').innerText(),/26 matching saved quotes[\s\S]*1 on this page/);
    await page.goto(origin+base+'/quotes?q=MUG-01&before=1');
    assert.match(await page.locator('[data-quote-result-summary]').innerText(),/26 matching saved quotes[\s\S]*0 on this page/);
    await page.getByRole('heading',{name:'No older matching quotes',exact:true}).waitFor();
    await keyboard(page,page.getByRole('link',{name:'Newest quotes',exact:true}));
    await page.waitForURL(url=>url.searchParams.get('q')==='MUG-01'&&!url.searchParams.has('before'));
    assert.match(await page.locator('[data-quote-result-summary]').innerText(),/25 on this page/);
    await page.goto(origin+base+'/quotes?q=BAG-01');
    await page.getByText('1 matching saved quote',{exact:true}).waitFor();
    await page.goto(origin+base+'/quotes?q=missing');
    await page.getByText('0 matching saved quotes',{exact:true}).waitFor();
    await fits(page);assert.deepEqual(responses.at(-1).state,before);
    assert.equal(before.jobs,0);assert.deepEqual(before.published,['.','..']);
});

for(const [width,javaScriptEnabled] of [[390,false],[1440,true]]) test(`prepare a fresh estimate from saved quantity at ${width}px, JS ${javaScriptEnabled}`,async t=>{
    const {page,context,fixture,responses}=await environment(t,width,javaScriptEnabled);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'1',operation_key:'a'.repeat(64),quantity:'3'}})).status,302);
    const before=(await fixture({method:'POST',path:product,form:{...productFields,revision:'1',price:'25.00'}})).state;
    await page.goto(origin+base+'/quotes/1');
    const link=page.getByRole('link',{name:'Prepare another estimate with this quantity (new tab)',exact:true});
    const [editor]=await Promise.all([context.waitForEvent('page'),keyboard(page,link)]);
    await editor.getByRole('heading',{name:'Prepare checkout quote',exact:true}).waitFor();
    assert.equal(await editor.evaluate(()=>window.opener),null);
    assert.equal(await editor.getByLabel('Quantity',{exact:true}).inputValue(),'3');
    await editor.getByText('25.00 USD per unit',{exact:false}).waitFor();
    await editor.getByText('Quantity was prefilled',{exact:false}).waitFor();
    assert.deepEqual(responses.at(-1).state,before,'Opening the current editor cannot save or alter the old quote');
    assert.equal(page.url(),origin+base+'/quotes/1');
    await keyboard(editor,editor.getByRole('button',{name:'Save quote',exact:true}));
    await editor.getByRole('heading',{name:'Checkout quote 2',exact:true}).waitFor();
    await editor.getByText('75.00 USD',{exact:true}).waitFor();
    await page.reload();await page.getByText('59.70 USD',{exact:true}).waitFor();
    const after=responses.at(-1).state;
    assert.equal(after.jobs,0);assert.deepEqual(after.published,['.','..']);
    await fits(page);await fits(editor);
});

test('recorded quantity follows newly required variant choice pagination without JavaScript',async t=>{
    const {page,context,fixture,responses}=await environment(t,390,false);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'1',operation_key:'a'.repeat(64),quantity:'3'}})).status,302);
    for(let i=1;i<=26;i++) assert.equal((await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,name:'Option '+i,sku:'OPT-'+i}})).status,302);
    const before=(await fixture({path:base+'/quotes/1'})).state;
    await page.goto(origin+base+'/quotes/1');
    const [picker]=await Promise.all([context.waitForEvent('page'),keyboard(page,page.getByRole('link',{name:'Prepare another estimate with this quantity (new tab)',exact:true}))]);
    await picker.getByRole('heading',{name:'Choose a variant for your quote',exact:true}).waitFor();
    const search = picker.getByRole('search', {name:'Find quote variants'});
    await search.getByRole('searchbox').fill('Option 1');
    await keyboard(picker,search.getByRole('button',{name:'Search choices',exact:true}));
    await picker.waitForURL(url=>url.searchParams.get('q')==='Option 1'&&url.searchParams.get('quantity')==='3');
    const filtered = picker.getByRole('link',{name:'Option 1',exact:true});
    const filteredHref = new URL(await filtered.getAttribute('href'),origin);
    assert.equal(filteredHref.searchParams.get('choices_q'),'Option 1');
    assert.equal(filteredHref.searchParams.get('quantity'),'3');
    await keyboard(picker,search.getByRole('link',{name:'Clear choice search',exact:true}));
    await picker.waitForURL(url=>!url.searchParams.has('q')&&url.searchParams.get('quantity')==='3');
    const older=picker.getByRole('link',{name:'Older choices',exact:true});await older.focus();await keyboard(picker,older);
    await picker.waitForURL(url=>url.searchParams.get('before')==='2'&&url.searchParams.get('quantity')==='3');
    await keyboard(picker,picker.getByRole('link',{name:'Option 1',exact:true}));
    await picker.getByRole('heading',{name:'Prepare checkout quote',exact:true}).waitFor();
    assert.equal(await picker.getByLabel('Quantity',{exact:true}).inputValue(),'3');
    assert.match(await picker.getByRole('link',{name:'Back to these variant choices',exact:true}).getAttribute('href'),/before=2&quantity=3/);
    assert.deepEqual(responses.at(-1).state,before);
    await fits(picker);
});

async function referenceQuote(fixture) {
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'1',quantity:'3',operation_key:'a'.repeat(64)}})).status,302);
    return (await fixture({path:base+'/quotes/1'})).state;
}

test('copying a private quote reference requires keyboard intent and clipboard acknowledgement',async t=>{
    const {page,context,fixture,responses}=await environment(t,390);
    const before=await referenceQuote(fixture);
    await context.addInitScript(()=>{
        window.quoteCopies=[];
        Object.defineProperty(navigator,'clipboard',{value:{writeText:value=>{
            window.quoteCopies.push(value);return new Promise(resolve=>window.finishQuoteCopy=resolve);
        }}});
    });
    await page.emulateMedia({colorScheme:'dark'});
    await page.goto(origin+base+'/quotes/1?q=MUG-01&before=2');
    const input=page.getByRole('textbox',{name:'Quote reference',exact:true});
    const copy=page.getByRole('button',{name:'Copy quote reference',exact:true});
    const status=page.locator('[data-quote-reference-status]');
    assert.equal(await input.inputValue(),'#1');assert.equal(await input.getAttribute('readonly'),'');
    assert.deepEqual(await page.evaluate(()=>window.quoteCopies),[]);
    const requests=responses.length;
    await keyboard(page,copy);
    await status.filter({hasText:'Copying quote reference...'}).waitFor();
    assert.equal(await copy.evaluate(el=>el===document.activeElement),true,'Pending clipboard acknowledgement retains keyboard focus.');
    assert.equal(await copy.getAttribute('aria-disabled'),'true');
    assert.equal(await copy.isDisabled(),true);
    assert.notEqual(await copy.evaluate(el=>getComputedStyle(el).outlineWidth),'0px');
    await page.keyboard.press('Enter');
    await copy.evaluate(el=>el.click());
    assert.deepEqual(await page.evaluate(()=>window.quoteCopies),['#1']);
    assert.equal(await status.innerText(),'Copying quote reference...');
    await page.evaluate(()=>window.finishQuoteCopy());
    await status.filter({hasText:'Quote reference copied.'}).waitFor();
    assert.equal(await copy.isEnabled(),true);
    assert.equal(await copy.getAttribute('aria-disabled'),null);
    assert.equal(await copy.evaluate(el=>el===document.activeElement),true);
    assert.equal(page.url(),origin+base+'/quotes/1?q=MUG-01&before=2');
    assert.equal(responses.length,requests);assert.deepEqual(responses.at(-1).state,before);
    await fits(page);
});

test('quote reference copy denial selects manual text, permits retry and keeps a newer focus',async t=>{
    const {page,context,fixture,responses}=await environment(t,1440);
    const before=await referenceQuote(fixture);
    await context.addInitScript(()=>{
        window.quoteCopyAllowed=false;
        Object.defineProperty(navigator,'clipboard',{value:{writeText:async value=>{
            if(!window.quoteCopyAllowed)throw new DOMException('Denied','NotAllowedError');
            window.copiedQuote=value;
        }}});
    });
    await page.goto(origin+base+'/quotes/1');
    const input=page.getByRole('textbox',{name:'Quote reference',exact:true});
    const copy=page.getByRole('button',{name:'Copy quote reference',exact:true});
    const status=page.locator('[data-quote-reference-status]');
    await keyboard(page,copy);
    await status.filter({hasText:'The reference is selected.'}).waitFor();
    assert.deepEqual(await input.evaluate(el=>({focused:el===document.activeElement,selected:el.value.slice(el.selectionStart,el.selectionEnd)})),{focused:true,selected:'#1'});
    assert.equal(await copy.isEnabled(),true);
    await page.evaluate(()=>window.quoteCopyAllowed=true);
    await keyboard(page,copy);
    await status.filter({hasText:'Quote reference copied.'}).waitFor();
    assert.equal(await page.evaluate(()=>window.copiedQuote),'#1');
    await page.evaluate(()=>navigator.clipboard.writeText=()=>new Promise((resolve,reject)=>window.rejectQuoteCopy=reject));
    await copy.click();await status.filter({hasText:'Copying quote reference...'}).waitFor();
    assert.equal(await copy.evaluate(el=>el===document.activeElement),true);
    const back=page.getByRole('link',{name:'Back to checkout drafts',exact:true});await back.focus();
    await page.evaluate(()=>window.rejectQuoteCopy(new DOMException('Denied','NotAllowedError')));
    await status.filter({hasText:'Select the reference above'}).waitFor();
    assert.equal(await back.evaluate(el=>el===document.activeElement),true);
    assert.equal(await copy.isEnabled(),true);
    await copy.press('Enter');await status.filter({hasText:'Copying quote reference...'}).waitFor();
    await copy.evaluate(el=>el.blur());
    await page.evaluate(()=>window.rejectQuoteCopy(new DOMException('Denied','NotAllowedError')));
    await status.filter({hasText:'Select the reference above'}).waitFor();
    assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
    assert.equal(await copy.isEnabled(),true);
    assert.deepEqual(responses.at(-1).state,before);await fits(page);
});

for(const javascript of [false,true])test('quote reference remains manually copyable with '+(javascript?'no clipboard API':'JavaScript disabled'),async t=>{
    const {page,context,fixture,responses}=await environment(t,390,javascript);
    const before=await referenceQuote(fixture);
    if(javascript)await context.addInitScript(()=>Object.defineProperty(navigator,'clipboard',{value:undefined}));
    await page.goto(origin+base+'/quotes/1');
    assert.equal(await page.getByRole('button',{name:'Copy quote reference',exact:true}).count(),0);
    const input=page.getByRole('textbox',{name:'Quote reference',exact:true});
    await input.focus();await input.press('Control+A');
    assert.equal(await input.evaluate(el=>el.value.slice(el.selectionStart,el.selectionEnd)),'#1');
    assert.equal(await input.getAttribute('readonly'),'');
    assert.deepEqual(responses.at(-1).state,before);await fits(page);
});

for(const [width,javascript] of [[390,false],[1440,true]])test(`saved date filters preserve search, paging and recovery at ${width}px, JS ${javascript}`,async t=>{
    const {page,fixture,responses}=await environment(t,width,javascript);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    for(let i=1;i<=26;i++)assert.equal((await fixture({method:'POST',path:product+'/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:i.toString(16).padStart(64,'0')}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...productFields,name:'Other item',sku:'OTHER'}})).status,302);
    const before=(await fixture({method:'POST',path:base+'/products/2/quote',form:{...csrf,product_revision:'1',quantity:'1',operation_key:'b'.repeat(64)}})).state;
    const days=before.website_store_checkout_drafts.map(row=>row.created_at.slice(0,10)).sort();
    const day=days[0],lastDay=days.at(-1);
    await page.goto(origin+base+'/quotes?q=MUG-01');
    const from=page.getByLabel('Saved from',{exact:true});const through=page.getByLabel('Saved through',{exact:true});
    const search=page.getByRole('searchbox',{name:'Find a saved quote by item name or SKU'});
    const submit=()=>keyboard(page,page.getByRole('button',{name:'Search',exact:true}));
    const activate=async name=>{const link=page.getByRole('link',{name,exact:true});await link.focus();await keyboard(page,link);};
    await from.fill(day);await through.fill(lastDay);await submit();
    await page.waitForURL(url=>url.searchParams.get('saved_from')===day&&url.searchParams.get('saved_through')===lastDay);
    await page.getByText('26 matching saved quotes',{exact:true}).waitFor();
    await activate('Older quotes');await page.waitForURL(url=>url.searchParams.get('before')==='2'&&url.searchParams.get('saved_through')===lastDay);
    assert.deepEqual(await page.getByRole('link',{name:/^Quote [0-9]+$/}).allTextContents(),['Quote 1']);
    await activate('Quote 1');await page.getByRole('heading',{name:'Checkout quote 1',exact:true}).waitFor();
    const back=new URL(await page.getByRole('link',{name:'Back to checkout drafts',exact:true}).getAttribute('href'),origin);
    assert.equal(back.searchParams.get('saved_from'),day);assert.equal(back.searchParams.get('saved_through'),lastDay);assert.equal(back.searchParams.get('before'),'2');
    await activate('Back to checkout drafts');await page.waitForURL(url=>url.pathname===base+'/quotes'&&url.searchParams.get('before')==='2');
    await activate('Clear search');await page.waitForURL(url=>!url.searchParams.has('q')&&url.searchParams.get('saved_from')===day);
    await page.getByText('27 matching saved quotes',{exact:true}).waitFor();
    assert.equal(await from.inputValue(),day);assert.equal(await through.inputValue(),lastDay);
    await search.fill('MUG-01');await submit();await page.waitForURL(url=>url.searchParams.get('q')==='MUG-01');
    await activate('Clear saved dates');await page.waitForURL(origin+base+'/quotes?q=MUG-01');
    assert.equal(await from.inputValue(),'');assert.equal(await through.inputValue(),'');
    await from.fill('9999-12-31');await through.fill('9999-12-31');await submit();
    await page.getByRole('heading',{name:'No matching quotes',exact:true}).waitFor();
    await page.getByText('0 matching saved quotes',{exact:true}).waitFor();
    await from.fill('2027-01-02');await through.fill('2027-01-01');await submit();
    await page.getByRole('alert').filter({hasText:'Enter valid saved dates'}).waitFor();
    assert.equal(responses.at(-1).status,422);
    assert.equal(await from.inputValue(),'2027-01-02');assert.equal(await through.inputValue(),'2027-01-01');
    assert.equal(await from.getAttribute('aria-invalid'),'true');assert.equal(await through.getAttribute('aria-invalid'),'true');
    assert.equal(await page.locator('[data-quote-result-summary]').count(),0);
    await activate('Clear saved dates');await page.waitForURL(origin+base+'/quotes?q=MUG-01');
    await page.getByText('26 matching saved quotes',{exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Clear all quote filters',exact:true}).count(),0);
    await from.fill(day);await through.fill(lastDay);await submit();
    await page.waitForURL(url=>url.searchParams.get('saved_from')===day);
    await activate('Older quotes');await page.waitForURL(url=>url.searchParams.has('before'));
    const reset=page.getByRole('link',{name:'Clear all quote filters',exact:true});
    assert.equal(await reset.count(),1);
    assert.equal(await reset.getAttribute('href'),base+'/quotes');
    await activate('Clear all quote filters');
    await page.waitForURL(origin+base+'/quotes');
    await page.getByText('27 saved quotes',{exact:true}).waitFor();
    await page.getByText('Filter quotes',{exact:true}).press('Enter');
    assert.equal(await reset.count(),0);
    assert.equal(await search.inputValue(),'');
    assert.equal(await from.inputValue(),'');assert.equal(await through.inputValue(),'');
    await fits(page);assert.deepEqual(responses.at(-1).state,before);
    assert.equal(before.jobs,0);assert.deepEqual(before.published,['.','..']);
});

for (const [width, javaScriptEnabled] of [[390, false], [1440, true]]) {
    test(`stock count worksheets download all filtered pages without changing stock at ${width}px, JS ${javaScriptEnabled}`, {timeout:45000}, async t => {
        const { page, fixture, responses } = await environment(t, width, javaScriptEnabled);
        assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
        for (let n=1;n<=28;n++) assert.equal((await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,
            name:n===1?'=SUM(1,2)':'Countable '+n,sku:'COUNT-'+n,stock_quantity:'2'}})).status,302);
        await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,name:'Count plenty',sku:'COUNT-HIGH',stock_quantity:'80'}});
        assert.equal((await fixture({method:'POST',path:base+'/settings',form:{...csrf,settings_identity:'1:1:10:20',revision:'0',low_stock_threshold:'3'}})).status,302);
        const path=product+'/variants?stock=low&q=COUNT&before=4';
        await page.goto(origin+path);
        const link=page.getByRole('link',{name:'Download stock count worksheet (CSV)',exact:true});
        assert.equal(await link.getAttribute('href'),product+'/variants/stock-count?stock=low&q=COUNT');
        await page.getByText('Your saved stock stays unchanged.',{exact:false}).waitFor();
        const before=responses.at(-1).state;
        const pending=page.waitForEvent('download');await keyboard(page,link);const download=await pending;
        assert.equal(download.suggestedFilename(),'sitecritter-stock-count-1.csv');
        const csv=readFileSync(await download.path(),'utf8');
        assert.ok(csv.startsWith('\uFEFF'));assert.equal(csv.trimEnd().split('\r\n').length,29);
        for (const expected of ['Counted units','Count notes','COUNT-28','COUNT-1','Low stock',"'=SUM(1,2)"]) assert.ok(csv.includes(expected),expected);
        assert.ok(!csv.includes('COUNT-HIGH'));assert.equal(page.url(),origin+path);
        assert.equal(responses.at(-1).headers['Content-Type'],'text/csv; charset=utf-8');
        assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
        assert.deepEqual(responses.at(-1).state,before);await fits(page);
        await page.goto(origin+product+'/variants/stock-count?stock=wrong');
        await page.getByRole('heading',{name:'Stock worksheet unavailable',exact:true}).waitFor();
        const back=page.getByRole('link',{name:'Back to variants and stock',exact:true});
        await Promise.all([page.waitForURL(origin+product+'/variants'),keyboard(page,back)]);
        assert.deepEqual(responses.at(-1).state,before);await fits(page);
    });
}

for (const [width, javaScriptEnabled] of [[390,false],[1440,true]]) {
    test(`review saved stock history in another tab and preserve unsaved quantities at ${width}px, JS ${javaScriptEnabled}`, {timeout:45000}, async t=>{
        const {page,context,fixture,responses}=await environment(t,width,javaScriptEnabled);
        await fixture({method:'POST',path:base+'/products/new',form:productFields});
        await fixture({method:'POST',path:product+'/variants/new',form:variantFields});
        for(let revision=1;revision<=28;revision++) assert.equal((await fixture({method:'POST',path:variant,form:{...variantFields,
            revision:String(revision),stock_quantity:String(revision)}})).status,302);
        await page.goto(origin+variant+'?before=4&stock=low&q=Blue');
        await page.getByLabel('Stock on hand',{exact:true}).fill('999');
        const before=responses.at(-1).state;
        const popup=context.waitForEvent('page');
        await keyboard(page,page.getByRole('link',{name:'View saved stock history (new tab)',exact:true}));
        const history=await popup;history.setDefaultTimeout(5000);
        await history.getByRole('heading',{name:'Saved stock history',exact:true}).waitFor();
        assert.equal(new URL(history.url()).searchParams.get('list_before'),'4');
        assert.equal(new URL(history.url()).searchParams.get('q'),'Blue');
        assert.equal(await history.locator('ol[aria-label="Saved stock records"] > li').count(),25);
        await history.getByText('Currently saved stock on hand: 28',{exact:true}).waitFor();
        assert.equal(await page.getByLabel('Stock on hand',{exact:true}).inputValue(),'999');
        assert.deepEqual(responses.at(-1).state,before);await fits(history);
        await Promise.all([history.waitForURL(url=>url.searchParams.has('before')),keyboard(history,history.getByRole('link',{name:'Older stock records',exact:true}))]);
        await history.getByRole('heading',{name:'Initial stock recorded',exact:true}).waitFor();
        assert.equal(await history.locator('ol[aria-label="Saved stock records"] > li').count(),4);
        assert.equal(await history.getByRole('link',{name:'Back to saved variant',exact:true}).getAttribute('href'),variant+'?before=4&stock=low&q=Blue');
        await Promise.all([history.waitForURL(url=>!url.searchParams.has('before')),keyboard(history,history.getByRole('link',{name:'Newest stock records',exact:true}))]);
        assert.equal(await history.locator('ol[aria-label="Saved stock records"] > li').count(),25);
        assert.deepEqual(responses.at(-1).state,before);await fits(history);
        const failed=await fixture({path:variant+'/stock-history',historyStorage:false});
        assert.equal(failed.status,503);assert.equal(failed.headers['Cache-Control'],'private, no-store, max-age=0');
        await history.route('**/stock-history?failure=fixture',route=>route.fulfill({status:failed.status,headers:failed.headers,body:failed.body}));
        await history.goto(origin+variant+'/stock-history?failure=fixture');
        await history.getByRole('heading',{name:'Stock history unavailable',exact:true}).waitFor();await fits(history);
        await Promise.all([history.waitForURL(origin+variant),keyboard(history,history.getByRole('link',{name:'Back to saved variant',exact:true}))]);
        assert.equal(await history.getByLabel('Stock on hand',{exact:true}).inputValue(),'28');
        assert.deepEqual(responses.at(-1).state,before);
        await history.close();assert.equal(await page.getByLabel('Stock on hand',{exact:true}).inputValue(),'999');
    });
}

test('Stock history downloads the page viewed before another saved count',{timeout:45000}, async t=>{
    const {page,fixture,responses}=await environment(t,320,false);
    const historyPath=variant+'/stock-history';
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:productFields})).status,302);
    assert.equal((await fixture({method:'POST',path:product+'/variants/new',form:variantFields})).status,302);
    for(let revision=1;revision<=26;revision++){
        assert.equal((await fixture({method:'POST',path:variant,form:{...variantFields,revision:String(revision),stock_quantity:String(revision)}})).status,302);
    }
    const historyURL=origin+historyPath+'?list_before=4&stock=low&q=Blue';
    await page.goto(historyURL);
    const link=page.getByRole('link',{name:'Download these stock records',exact:true});
    const pinned=new URL(await link.getAttribute('href'),origin);
    assert.ok(Number(pinned.searchParams.get('through'))>0);
    assert.match(pinned.searchParams.get('page'),/^[0-9a-f]{64}$/);
    assert.equal(pinned.searchParams.get('list_before'),'4');
    assert.equal(pinned.searchParams.get('stock'),'low');
    assert.equal(pinned.searchParams.get('q'),'Blue');
    assert.equal((await fixture({method:'POST',path:variant,form:{...variantFields,revision:'27',stock_quantity:'27'}})).status,302);
    const state=(await fixture({path:historyPath})).state;
    await link.focus();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Shift+Tab');
    assert.ok(await link.evaluate(el=>el===document.activeElement&&el.getBoundingClientRect().height>=44));
    const [download]=await Promise.all([page.waitForEvent('download'),page.keyboard.press('Enter')]);
    assert.equal(download.suggestedFilename(),'store-stock-history-1.txt');
    const file=readFileSync(await download.path(),'utf8');
    assert.match(file,/Saved variant version: 27\b/);
    assert.match(file,/Saved variant version: 3\b/);
    assert.doesNotMatch(file,/Saved variant version: 28\b/);
    assert.match(file,/Stock on hand when downloaded: 27/);
    assert.deepEqual(responses.at(-1).state,state);
    assert.equal(page.url(),historyURL);
    await fits(page);
});

for(const width of [390,1440])for(const moved of [false,true])test('Quote reference pointer denial respects '+(moved?'newer':'untouched')+' focus at '+width+'px',async t=>{
 const {page,context,fixture,responses}=await environment(t,width);
 const before=await referenceQuote(fixture);
 await context.addInitScript(()=>{
  window.quoteCopies=[];
  Object.defineProperty(navigator,'clipboard',{value:{writeText:value=>{
   window.quoteCopies.push(value);return new Promise((resolve,reject)=>window.rejectQuoteCopy=reject);
  }}});
 });
 await page.goto(origin+base+'/quotes/1?q=MUG-01&before=2');
 const input=page.getByRole('textbox',{name:'Quote reference',exact:true});
 const copy=page.getByRole('button',{name:'Copy quote reference',exact:true});
 const status=page.locator('[data-quote-reference-status]');
 const requests=responses.length;
 await copy.evaluate(el=>el.addEventListener('mousedown',event=>event.preventDefault()));
 await page.evaluate(()=>document.activeElement.blur());
 await copy.click();
 await status.filter({hasText:'Copying quote reference...'}).waitFor();
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true,'actual pointer may leave focus on the document');
 if(moved){
  const back=page.getByRole('link',{name:'Back to checkout drafts',exact:true});
  await back.focus();await back.evaluate(el=>el.blur());
  assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
 }
 await page.evaluate(()=>window.rejectQuoteCopy(new DOMException('Denied','NotAllowedError')));
 await page.waitForFunction(()=>document.querySelector('[data-quote-reference-status]').textContent!=='Copying quote reference...');
 if(moved){
  assert.equal(await page.evaluate(()=>document.activeElement===document.body),true,'late denial must not displace newer focus');
  assert.match(await status.innerText(),/Select the reference above/);
 }else{
  assert.deepEqual(await input.evaluate(el=>({focused:el===document.activeElement,selected:el.value.slice(el.selectionStart,el.selectionEnd)})),{focused:true,selected:'#1'});
  assert.match(await status.innerText(),/The reference is selected/);
 }
 assert.deepEqual(await page.evaluate(()=>window.quoteCopies),['#1']);
 assert.equal(await copy.isEnabled(),true);
 assert.equal(page.url(),origin+base+'/quotes/1?q=MUG-01&before=2');
 assert.equal(responses.length,requests);assert.deepEqual(responses.at(-1).state,before);await fits(page);
});


for(const theme of ['light','dark']) test('Native quote variant choices retain exact available identity and readable cards at enlarged text '+theme,{timeout:45000},async t=>{
    const {page,fixture,responses}=await environment(t,320,false,theme);
    const title='Professional ceramic mug';
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...productFields,name:title}})).status,302);
    assert.equal((await fixture({method:'POST',path:base+'/products/new',form:{...productFields,name:'Other ceramic mug',sku:'MUG-02'}})).status,302);
    for(let i=1;i<=26;i++)assert.equal((await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,name:'Professional configuration '+i,sku:'QUOTE-'+i}})).status,302);
    assert.equal((await fixture({method:'POST',path:product+'/variants/new',form:{...variantFields,name:'Unavailable configuration',sku:'UNAVAILABLE',stock_quantity:'0'}})).status,302);
    const path=product+'/quote',context='product_q=ceramic&product_availability=available&product_before=2&quantity=3';
    const before=await fixture({path});
    const heading=page.getByRole('heading',{name:'Choose a variant for your quote',exact:true});
    const search=page.getByRole('search',{name:'Find quote variants',exact:true});
    const input=search.getByRole('searchbox');
    const inspect=async(label,empty=false)=>{
        await page.waitForLoadState('load');await heading.waitFor();
        assert.equal(await page.getByRole('heading',{name:title,exact:true}).count(),1);
        assert.equal(await page.getByText('19.90 USD per unit',{exact:true}).count(),1);
        assert.equal(await page.getByRole('link',{name:'Unavailable configuration',exact:true}).count(),0);
        for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[1280,200],[320,100],[390,100],[768,100],[1280,100]]){
            await page.setViewportSize({width,height:950});
            await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
            const geometry=await page.evaluate(()=>{
                const root=document.querySelector('main>.site-workspace'),cards=[...root.querySelectorAll('.card-body')],bad=[];
                for(const card of cards){
                    const bounds=card.getBoundingClientRect(),walker=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
                    while(walker.nextNode()){
                        const node=walker.currentNode,el=node.parentElement;
                        if(!el?.getClientRects().length||el.closest('script,style,.visually-hidden,option'))continue;
                        for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                            const range=document.createRange();
                            range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                            const rects=[...range.getClientRects()];
                            if(new Set(rects.map(r=>Math.round(r.top))).size>1||rects.some(r=>r.left<bounds.left-1||r.right>bounds.right+1))bad.push(match[0]);
                        }
                    }
                }
                return{bad:[...new Set(bad)],padding:cards.map(card=>parseFloat(getComputedStyle(card).paddingInlineStart)),
                    font:parseFloat(getComputedStyle(cards[0]).fontSize),scroll:document.documentElement.scrollWidth,
                    sheet:!!document.querySelector('link[href="/assets/store-quote-options.css?v=1"]')?.sheet};
            });
            const hint=theme+' '+label+' '+width+'/'+scale;
            assert.deepEqual(geometry.bad,[],hint+' ordinary words remain entirely in their cards');
            assert.ok(geometry.scroll<=width,hint+' viewport fits');
            assert.equal(geometry.font,scale===200?32:16,hint+' full type');
            const expected=scale===200?(width===320?8:width===390?35.2:44.8):(width<=430?17.6:22.4);
            for(const [i,padding] of geometry.padding.entries()){
                const target=empty&&i===1&&!(width===320&&scale===200)?24*(scale/100):expected;
                assert.ok(Math.abs(padding-target)<.15,hint+' original or constrained card spacing');
            }
            assert.ok(geometry.sheet,hint+' actual scoped stylesheet');
        }
        assert.deepEqual(responses.at(-1).state,before.state,label+' read-only state');
    };
    await page.goto(origin+path+'?'+context);
    await inspect('available');
    assert.equal(await page.getByRole('link',{name:'Professional configuration 26',exact:true}).count(),1);
    assert.equal(await page.getByRole('link',{name:'Professional configuration 1',exact:true}).count(),0);
    assert.equal(await page.getByText('SKU QUOTE-26',{exact:true}).count(),1);
    assert.ok(await page.getByText('Stock on hand 7',{exact:true}).count()>0);
    await input.fill('QUOTE-1');await keyboard(page,search.getByRole('button',{name:'Search choices',exact:true}));
    await page.waitForURL(url=>url.searchParams.get('q')==='QUOTE-1'&&url.searchParams.get('quantity')==='3');
    await inspect('filtered');
    const chosen=page.getByRole('link',{name:'Professional configuration 1',exact:true});
    assert.equal(await chosen.count(),1);
    const chosenHref=new URL(await chosen.getAttribute('href'),origin);
    assert.equal(chosenHref.pathname,variant+'/quote');
    assert.equal(chosenHref.searchParams.get('choices_q'),'QUOTE-1');
    assert.equal(chosenHref.searchParams.get('quantity'),'3');
    await input.fill('no such choice');await keyboard(page,search.getByRole('button',{name:'Search choices',exact:true}));
    await page.waitForURL(url=>url.searchParams.get('q')==='no such choice');
    await inspect('empty',true);
    assert.equal(await page.getByText('No matching available variants',{exact:true}).count(),1);
    await page.goto(origin+path+'?'+context+'&q%5B%5D=wrong');
    await inspect('invalid',true);
    assert.equal(responses.at(-1).status,422);
    assert.equal(await page.getByRole('alert').getByText(/Enter a single variant name or SKU/).count(),1);
    assert.equal(await page.getByRole('link',{name:/Professional configuration/}).count(),0);
    await keyboard(page,search.getByRole('link',{name:'Clear choice search',exact:true}));
    await page.waitForURL(url=>!url.searchParams.has('q')&&url.searchParams.get('quantity')==='3');
    await page.waitForLoadState('load');
    const olderLink=page.getByRole('link',{name:'Older choices',exact:true});await olderLink.waitFor({state:'visible'});
    await keyboard(page,olderLink);
    await page.waitForURL(url=>url.searchParams.has('before')&&url.searchParams.get('quantity')==='3');
    await page.waitForLoadState('load');await chosen.waitFor({state:'visible'});
    const older=page.url();
    assert.equal(await chosen.count(),1);assert.equal(await page.getByText('SKU QUOTE-1',{exact:true}).count(),1);
    await keyboard(page,chosen);
    await page.waitForURL(url=>url.pathname===variant+'/quote');
    assert.equal(await page.getByLabel('Quantity',{exact:true}).inputValue(),'3');
    const back=page.getByRole('link',{name:'Back to these variant choices',exact:true});
    const canonical=value=>{const u=new URL(value,origin);u.searchParams.sort();return u.href;};
    assert.equal(canonical(await back.getAttribute('href')),canonical(older));
    await keyboard(page,back);await page.waitForURL(url=>canonical(url.href)===canonical(older));
    const products=page.getByRole('link',{name:'Back to product results',exact:true});
    const expected=origin+base+'/products?q=ceramic&availability=available&before=2';
    assert.equal(new URL(await products.getAttribute('href'),origin).href,expected);
    await keyboard(page,products);await page.waitForURL(expected);
    assert.equal(await page.getByRole('link',{name:title,exact:true}).count(),1);
    assert.equal(await page.getByRole('link',{name:'Other ceramic mug',exact:true}).count(),0);
    assert.deepEqual((await fixture({path})).state,before.state);
    assert.ok(responses.every(response=>[200,422].includes(response.status)),'native browsing never submits a quote or reserves stock');
});
