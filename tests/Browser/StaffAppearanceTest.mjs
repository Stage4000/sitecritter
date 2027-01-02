import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { resolve } from 'node:path';
import { pathToFileURL, fileURLToPath } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const directory = process.env.STAFF_APPEARANCE_HTML_DIR;
assert.ok(directory, 'Generate the real-view screenshot fixtures first.');
const manifest = JSON.parse(readFileSync(resolve(directory, 'manifest.json'), 'utf8'));
const entries = manifest.entries.filter(e => e.role === 'admin' && e.view.startsWith('admin/') && !['admin/support-inbox', 'admin/customer-preview'].includes(e.view));
const staffViews = new Set(entries.map(entry => entry.view));
const additionalStaffViews = ['admin/certificate-expiry', 'admin/failed-mailboxes', 'admin/registrar-holds', 'admin/domain-expiry']
    .filter(view => existsSync(new URL('../../views/' + view + '.php', import.meta.url)));
assert.equal(staffViews.size, 17 + additionalStaffViews.length, 'Cover every standard staff screen and the recorded triage queues.');
for (const view of additionalStaffViews) {
    assert.ok(staffViews.has(view), 'Include the actual staff triage screen: ' + view);
}
for (const view of ['admin/operator-alerts', 'admin/operator-alert', 'admin/operator-alert-unavailable']) {
    assert.ok(staffViews.has(view), 'Include the actual operator alert screen: ' + view);
}
assert.ok(staffViews.has('admin/trial-offers'), 'Include the synthetic trial-offer configuration screen.');
const css = readFileSync(process.env.STAFF_APPEARANCE_CSS || new URL('../../public/assets/app.css', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const productCss=readFileSync(new URL('../../public/assets/panel-product.css',import.meta.url));
const reports = []; let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => {
    await browser?.close();
    if (process.env.STAFF_APPEARANCE_REPORT) writeFileSync(resolve(process.env.STAFF_APPEARANCE_REPORT), JSON.stringify({ scope: 'synthetic real staff views; no login, provider or action acceptance', selected_staff_inputs: entries.length, renders: reports }, null, 2) + '\n');
});
async function open(t, entry, { width = 360, theme = 'light', javascript = true, textScale = 1, forcedColors = false, invoiceDestination = null } = {}) {
    const context = await browser.newContext({ viewport: { width, height: 1000 }, javaScriptEnabled: javascript, colorScheme: javascript ? (theme === 'dark' ? 'light' : 'dark') : theme, forcedColors: forcedColors ? 'active' : 'none' });
    t.after(() => context.close()); await context.addInitScript(theme => localStorage.setItem('sitecritter:appearance', theme), theme);
    const html = entry.html ?? readFileSync(resolve(directory, entry.file), 'utf8');
    await context.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url()); assert.equal(req.method(), 'GET', 'Appearance checks never submit staff actions');
        if (url.origin === 'https://staff.example.test' && ['/assets/staff-template-library.css', '/assets/staff-plan-directory.css'].includes(url.pathname)) {
            return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
        }
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
        assert.equal(url.origin, 'https://staff.example.test');
        if (/^\/assets\/scenes\/sitecritter-(?:builder|guide|workshop)-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: Buffer.concat([css, Buffer.from('\nhtml{font-size:' + textScale * 100 + '%;}')]) });
        if(url.pathname==='/assets/panel-product.css')return route.fulfill({contentType:'text/css',body:productCss});
        if (url.pathname === '/assets/dashboard-recent-pages.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/dashboard-recent-pages.css', import.meta.url)) });
        if(url.pathname==='/assets/customer-directory.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/customer-directory.css',import.meta.url))});
        if (url.pathname === '/assets/admin-overview.css') return route.fulfill({contentType:'text/css', body:readFileSync(new URL('../../public/assets/admin-overview.css', import.meta.url))});
        if (url.pathname === '/assets/scenes/sitecritter-statistics-guide-v1-512.webp') return route.fulfill({contentType:'image/webp', body:readFileSync(new URL('../../public/assets/scenes/sitecritter-statistics-guide-v1-512.webp', import.meta.url))});
        if(url.pathname==='/assets/admin-audit.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/admin-audit.css',import.meta.url))});
        if(url.pathname==='/assets/operator-alerts.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/operator-alerts.css',import.meta.url))});
        if (invoiceDestination && url.pathname === '/admin/customers/1' && url.searchParams.get('invoice_service') === '10')
            return route.fulfill({contentType:'text/html',body:readFileSync(resolve(directory,invoiceDestination.file),'utf8')});
        if (url.pathname === '/' + entry.file) return route.fulfill({ contentType: 'text/html', body: html });
        // Dedicated inbox scripts and all action endpoints stay unavailable.
        if (url.pathname==='/assets/platform-markup-preview.js') return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/platform-markup-preview.js',import.meta.url))});
        if (url.pathname.endsWith('.js')) return route.abort();
        return route.fulfill({ status: 204 });
    });
    const page = await context.newPage(); await page.goto('https://staff.example.test/' + entry.file); return page;
}
async function audit(page, theme, { forcedColors = false } = {}) {
    return page.evaluate(({ theme, forcedColors }) => {
        const root = document.querySelector('#sitecritter-app-main > .site-admin') || [...document.querySelectorAll('#sitecritter-app-main > .container')].find(el => el.querySelector('h1'));
        const issues = []; if (!root) return ['Staff view root is missing'];
        if (!root.classList.contains('site-admin')) issues.push('Staff appearance scope is missing');
        const rgb = s => { const n = s.match(/[\d.]+/g).map(Number); return [n[0], n[1], n[2], n[3] ?? 1]; };
        const blend = (a, b) => a.slice(0, 3).map((n, i) => n * a[3] + b[i] * (1 - a[3]));
        const bg = el => { if (!el) return [255, 255, 255]; const c = rgb(getComputedStyle(el).backgroundColor); return c[3] === 1 ? c.slice(0, 3) : blend(c, bg(el.parentElement)); };
        const lum = c => { const n = c.map(x => x / 255).map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4); return n[0] * .2126 + n[1] * .7152 + n[2] * .0722; };
        const ratio = (a, b) => (Math.max(lum(a), lum(b)) + .05) / (Math.min(lum(a), lum(b)) + .05);
        const visible = el => { const r = el.getBoundingClientRect(), c = getComputedStyle(el); return r.width > 0 && r.height > 0 && c.visibility !== 'hidden' && c.display !== 'none'; };
        const name = el => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + ' ' + (el.textContent || el.getAttribute('aria-label') || '').trim().replace(/\s+/g, ' ').slice(0, 55);
        const same = (a, b) => a.slice(0, 3).join(',') === b.join(',');
        if (!forcedColors) {
            if (!same(bg(document.body), theme === 'dark' ? [24, 23, 26] : [247, 247, 248])) issues.push('Canvas differs from the shared panel palette');
            for (const el of root.querySelectorAll('.card,.bg-white')) if (visible(el) && !same(bg(el), theme === 'dark' ? [36, 34, 39] : [255, 255, 255])) issues.push('Fixed or inconsistent panel surface: ' + name(el));
            for (const el of root.querySelectorAll('*')) {
                if (!visible(el) || el.closest(':disabled,[aria-disabled=true]')) continue;
                const own = [...el.childNodes].filter(n => n.nodeType === Node.TEXT_NODE).map(n => n.textContent).join('').trim();
                if (!own && !el.matches('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=color]),select,textarea')) continue;
                const c = getComputedStyle(el), paper = bg(el), contrast = ratio(blend(rgb(c.color), paper), paper);
                const large = parseFloat(c.fontSize) >= 24 || (parseFloat(c.fontSize) >= 18.66 && parseInt(c.fontWeight) >= 700);
                if (contrast < (large ? 3 : 4.5)) issues.push('Text contrast ' + contrast.toFixed(2) + ': ' + name(el));
            }
        }
        for (const el of root.querySelectorAll('a,button,input:not([type=hidden]),select,summary')) {
            if (!visible(el)) continue;
            if (el.matches('input[type=checkbox],input[type=radio]') && [...el.labels].some(label => visible(label) && label.getBoundingClientRect().height >= 43.5)) continue;
            if (el.getBoundingClientRect().height < 43.5) issues.push('Target shorter than 44px: ' + name(el));
        }
        for (const el of root.querySelectorAll('.table-responsive')) {
            if (!visible(el)) continue;
            if (el.tabIndex < 0 || el.getAttribute('role') !== 'region' || !el.getAttribute('aria-label')) issues.push('Table scroll area is not keyboard reachable and named');
            if (el.clientWidth > root.clientWidth) issues.push('Table exceeds the staff content width');
        }
        const focused = document.activeElement;
        if (root.contains(focused) && focused.matches('a,button,input,select,textarea,summary,[tabindex="0"]')) {
            const c = getComputedStyle(focused);
            if (c.outlineStyle === 'none' || parseFloat(c.outlineWidth) < 2) issues.push('Keyboard outline missing: ' + name(focused));
            else if (!forcedColors && ratio(rgb(c.outlineColor), bg(focused.parentElement)) < 3) issues.push('Keyboard outline contrast below 3: ' + name(focused));
        }
        if (document.documentElement.scrollWidth > innerWidth) issues.push('Horizontal document overflow ' + document.documentElement.scrollWidth + ' > ' + innerWidth);
        return [...new Set(issues)];
    }, { theme, forcedColors });
}
for (const entry of entries) for (const options of [{ width: 360, theme: 'light' }, { width: 1440, theme: 'dark' }, { width: 320, theme: 'dark', javascript: false, textScale: 2 }]) test(`${entry.id} ${entry.view} ${options.width}px ${options.theme}${options.textScale ? ' 200% native text' : ''}`, { timeout: 30000 }, async t => {
    const page = await open(t, entry, options); const issues = await audit(page, options.theme);
    const target = page.locator('.site-admin :is(a,button,input:not([type=hidden]),select):visible').first();
    if (await target.count()) { await target.focus(); issues.push(...await audit(page, options.theme)); }
    if (!options.textScale && process.env.STAFF_APPEARANCE_SCREENSHOTS) {
        // Capture the initial reading position after the separate focus audit.
        await page.evaluate(() => { document.activeElement?.blur(); for (const area of document.querySelectorAll('.table-responsive')) area.scrollLeft = 0; window.scrollTo(0, 0); });
        mkdirSync(process.env.STAFF_APPEARANCE_SCREENSHOTS, { recursive: true }); await page.screenshot({ path: resolve(process.env.STAFF_APPEARANCE_SCREENSHOTS, `${entry.id}-${options.width}-${options.theme}.png`), fullPage: true });
    }
    if (entry.view === 'admin/certificate-expiry') {
        const job = page.getByRole('link', {name:'Review renewal job #41',exact:true});
        assert.equal(await job.getAttribute('href'), '/admin/jobs/41');
        await job.focus();
        assert.equal(await job.evaluate(el => el === document.activeElement), true);
        issues.push(...await audit(page, options.theme));
    }
    reports.push({ id: entry.id, view: entry.view, ...options, issues }); assert.deepEqual([...new Set(issues)], []);
});
test('Staff can open only the service invoices and focus that section by keyboard', async t => {
    const service=entries.find(e=>e.view==='admin/service-detail'),customer=entries.find(e=>e.view==='admin/customer-detail');
    const page=await open(t,service,{width:320,theme:'dark',javascript:false,invoiceDestination:customer});
    const link=page.getByRole('link',{name:'Review invoices for this service',exact:true});
    const target='https://staff.example.test/admin/customers/1?invoice_service=10#customer-invoices';
    assert.equal(new URL(await link.getAttribute('href'),page.url()).href,target);
    assert.ok((await link.boundingBox()).height>=44);
    await Promise.all([page.waitForURL(target),link.press('Enter')]);
    const section=page.locator('#customer-invoices');
    assert.equal(await section.evaluate(el=>el===document.activeElement),true);
    assert.match(await section.innerText(),/Synthetic website service \(service #10\)/);
    assert.equal(await section.getByRole('link',{name:'Show all customer invoices',exact:true}).getAttribute('href'),'/admin/customers/1#customer-invoices');
    assert.deepEqual(await audit(page,'dark'),[]);
});
test('Jobs table is named and scrolls by keyboard without JavaScript on a phone', async t => {
    const page = await open(t, entries.find(e => e.view === 'admin/jobs'), { width: 360, theme: 'dark', javascript: false });
    const region = page.getByRole('region', { name: 'Jobs table', exact: true });
    for (let i = 0; i < 50 && !(await region.evaluate(el => el === document.activeElement)); i++) await page.keyboard.press('Tab');
    assert.equal(await region.evaluate(el => el === document.activeElement), true);
    const before = await region.evaluate(el => el.scrollLeft); await page.keyboard.press('ArrowRight');
    for (let i = 0; i < 20 && await region.evaluate(el => el.scrollLeft) === 0; i++) await new Promise(r => setTimeout(r, 25));
    assert.ok(await region.evaluate(el => el.scrollLeft) > before); assert.deepEqual(await audit(page, 'dark'), []);
});
test('Staff service setup shows a safe next check and exact job link without JavaScript', async t => {
    const page = await open(t, entries.find(e => e.view === 'admin/service-detail'), { width: 360, theme: 'dark', javascript: false });
    assert.equal(await page.getByText('Prepare website storage', {exact:true}).count(), 1);
    assert.equal(await page.getByText('Ask an operator to check website storage availability and permissions.', {exact:true}).count(), 1);
    assert.equal(await page.getByText('synthetic-private-provisioning-output', {exact:true}).count(), 0);
    const job = page.getByRole('link', {name:'Review provisioning job #39',exact:true});
    assert.equal(await job.getAttribute('href'), '/admin/jobs/39#provisioning-step-timeline');
    await job.focus();
    assert.equal(await job.evaluate(el => el === document.activeElement), true);
    assert.deepEqual(await audit(page, 'dark'), []);
});
for (const [width, theme, textScale] of [[320, 'dark', 1], [320, 'light', 2], [768, 'light', 2], [1200, 'light', 1]]) {
    test(`Staff service shortcuts reach failures and readable record tables at ${width}px and ${textScale * 100}% text without scripts`, async t => {
        const page = await open(t, entries.find(e => e.view === 'admin/service-detail'), {
            width, theme, textScale, javascript: false,
        });
        const sections = page.getByRole('navigation', { name: 'Service sections' });
        const failures = sections.getByRole('link', { name: '1 failed step', exact: true });
        const operations = page.locator('.card').filter({has: page.getByRole('heading', {name: 'Service operations'})});
        assert.ok(await operations.evaluate(el => el.scrollWidth <= el.clientWidth));
        assert.ok((await failures.boundingBox()).height >= 44);
        await failures.press('Enter');
        const step = page.locator('[id^="service-step-"]:focus');
        await step.waitFor();
        assert.match(await step.innerText(), /Prepare website storage/);
        await step.getByRole('link', { name: 'Back to service sections' }).press('Enter');
        assert.ok(await sections.evaluate(el => el === document.activeElement));
        for (const [section, name] of [['Website', 'Saved website records'], ['DNS', 'DNS records']]) {
            await sections.getByRole('link', { name: section, exact: true }).press('Enter');
            assert.ok(await page.getByRole('heading', { name, exact: true }).evaluate(el => el === document.activeElement));
            const table = page.getByRole('table', { name, exact: true });
            assert.ok(await table.evaluate(el => el.parentElement.scrollWidth <= el.parentElement.clientWidth));
            assert.ok(await table.getByRole('columnheader').count() >= 3);
        }
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    });
}

test('Phone table headings and numeric IDs remain readable on one line', async t => {
    const page = await open(t, entries.find(e => e.view === 'admin/jobs'), { width: 360, theme: 'light' });
    const fragments = await page.locator('.site-admin .table').evaluate(table => [...table.querySelectorAll('th,td:first-child')].map(el => {
        // A padded detail link adds its own rectangle at a different height.
        // Count text baselines, not the link box around that text.
        const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
        const positions = new Set();
        for (let text = walker.nextNode(); text; text = walker.nextNode()) {
            if (!text.textContent.trim()) continue;
            const range = document.createRange();
            range.selectNodeContents(text);
            for (const rect of range.getClientRects()) positions.add(Math.round(rect.top));
        }
        return { text: el.textContent.trim(), lines: positions.size };
    }));
    for (const fragment of fragments) assert.equal(fragment.lines, 1, fragment.text + ' must not split into fragments');
});
test('Staff certificate card keeps the saved failure readable and redacts provider output at 320px',async t=>{
    const page=await open(t,entries.find(e=>e.view==='admin/service-detail'),{width:320,theme:'dark',javascript:false});
    const card=page.locator('#certificate-47');
    assert.equal(await card.count(),1);
    for(const text of ['Certificate #47','Expired on record','Latest certificate update needs review']) {
        assert.ok(await card.getByText(text,{exact:false}).isVisible(),text);
    }
    assert.match(await card.innerText(),/do not verify live HTTPS/i);
    assert.doesNotMatch(await page.locator('body').innerText(),/SYNTHETIC_PRIVATE_CERTIFICATE_PROVIDER_OUTPUT/);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('Staff domain expiry links to the exact saved record and retains paging on a phone', async t => {
    const page = await open(t, entries.find(e => e.view === 'admin/domain-expiry'), { width: 320, javascript: false, theme: 'dark' });
    assert.equal(await page.getByRole('heading', {name:'Domain registration expiry review',exact:true}).count(), 1);
    assert.equal(await page.getByText('The last registrar update could not confirm this date.', {exact:true}).count(), 1);
    const record = page.getByRole('link', {name:'Review domain record #31',exact:true});
    assert.equal(await record.getAttribute('href'), '/admin/services/10#domain-31');
    assert.equal(await page.getByRole('link', {name:'Next page',exact:true}).getAttribute('href'), '/admin/domains/expiring?page=2');
    const views = page.getByRole('navigation', {name:'Domain expiry filters'});
    assert.equal(await views.getByRole('link', {name:'Due or passed on record'}).getAttribute('aria-current'), 'page');
    const gaps = views.getByRole('link', {name:'No saved expiry date',exact:true});
    assert.equal(await gaps.getAttribute('href'), '/admin/domains/expiring?view=missing');
    assert.ok((await gaps.boundingBox()).height >= 44);
    const failed = views.getByRole('link', {name:'Registrar update failed',exact:true});
    assert.equal(await failed.getAttribute('href'), '/admin/domains/expiring?view=update-failed');
    assert.ok((await failed.boundingBox()).height >= 44);
    await failed.focus();
    assert.equal(await failed.evaluate(el => el === document.activeElement), true);
    await gaps.focus();
    assert.equal(await gaps.evaluate(el => el === document.activeElement), true);
    await record.focus();
    assert.equal(await record.evaluate(el => el === document.activeElement), true);
    assert.equal(await page.locator('.site-admin form').count(), 0);
    assert.deepEqual(await audit(page, 'dark'), []);
});

for (const [width,theme,javascript] of [[320,'dark',false],[390,'dark',true],[1440,'light',true]]) test('saved and unsaved domain markup estimates remain distinct at '+width+'px',async t=>{
    const entry=entries.find(e=>e.view==='admin/platform-settings');
    const page=await open(t,entry,{width,theme,javascript});
    const input=page.getByRole('spinbutton',{name:'NameSilo markup (%)'});
    const details=page.locator('details').filter({hasText:'Standard .com example from the latest price sync'});
    await details.locator('summary').press('Enter');
    assert.match(await details.innerText(),/Saved markup: 10\.00%/);
    assert.match(await details.innerText(),/Saved estimate: \$11\.06/);
    const saved=await details.locator('[data-markup-saved-estimate]').allTextContents();
    assert.deepEqual(saved,['$11.06','$13.15','$11.44']);
    const draft=details.locator('[data-markup-draft-estimate]');
    await input.fill('12.50');
    if(javascript){
        assert.deepEqual(await draft.allTextContents(),['$11.31','$13.44','$11.70']);
        assert.equal(await draft.filter({visible:true}).count(),3);
        assert.match(await details.locator('[data-markup-draft-note]').innerText(),/Unsaved preview.*12\.50%/);
        await input.fill('0');
        assert.deepEqual(await draft.allTextContents(),['$10.05','$11.95','$10.40']);
        await input.fill('100');
        assert.deepEqual(await draft.allTextContents(),['$20.10','$23.90','$20.80']);
        for(const invalid of ['101','1e1','12.345','']){
            await input.fill(invalid);
            assert.equal(await draft.filter({visible:true}).count(),0);
            assert.match(await details.locator('[data-markup-draft-note]').innerText(),/No draft estimate/);
        }
        // Synthetic upper-bound and malformed cached-cost pairs; never rewrite real saved data.
        const lastRate=details.locator('[data-markup-rate]').last();
        await lastRate.evaluate(el=>el.dataset.cost='600000.00');
        await input.fill('100');
        assert.equal(await draft.last().innerText(),'Unavailable at this markup');
        await lastRate.evaluate(el=>el.dataset.cost='invalid');
        await input.fill('50');
        assert.equal(await draft.last().innerText(),'Unavailable');
        await lastRate.evaluate(el=>el.dataset.cost='10.40');
        await input.fill('10.00');
        assert.equal(await draft.filter({visible:true}).count(),0);
    }else{
        assert.equal(await draft.filter({visible:true}).count(),0);
    }
    assert.deepEqual(await details.locator('[data-markup-saved-estimate]').allTextContents(),saved);
    assert.equal(await page.locator('input[name=current_password]').inputValue(),'');
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(await audit(page,theme),[]);
});

test('Forced colors preserve staff form focus and named scroll regions', async t => {
    const page = await open(t, entries.find(e => e.view === 'admin/products'), { theme: 'dark', forcedColors: true });
    await page.locator('.site-admin input:not([type=hidden])').first().focus(); assert.deepEqual(await audit(page, 'dark', { forcedColors: true }), []);
});
for (const view of ['home', 'customer/dashboard', 'customer/forum-index', 'admin/support-inbox', 'admin/customer-preview', 'member/downloads']) test(`${view} does not inherit staff scope`, async t => {
    const entry = manifest.entries.find(e => e.view === view); assert.ok(entry); const page = await open(t, entry, { width: 1440, theme: 'dark' }); assert.equal(await page.locator('.site-admin').count(), 0);
});

for (const theme of ['light', 'dark']) for (const reduced of ['no-preference', 'reduce']) test(`Staff destructive outline text remains readable at rest, hover and keyboard focus: ${theme}, ${reduced}`, {timeout:30000}, async t => {
    const entry = entries.find(e => e.view === 'admin/platform-settings');
    const page = await open(t, entry, {width:1440,theme});
    await page.emulateMedia({reducedMotion:reduced});
    // Open only the synthetic disclosure; never activate either grant/revoke action.
    await page.locator('button[value="revoke"]').evaluate(el => { el.closest('details').open = true; });
    const button = page.getByRole('button', {name:'Revoke Super admin',exact:true});
    await button.scrollIntoViewIfNeeded();
    const box = await button.boundingBox();
    const snapshot = () => button.evaluate(el => {
        const style = getComputedStyle(el);
        return { color:style.color, background:style.backgroundColor, hovered:el.matches(':hover'),
            focused:el.matches(':focus-visible'), outline:style.outlineWidth,
            properties:style.transitionProperty, duration:style.transitionDuration };
    });
    const check = async state => {
        for (const ms of [0, 75, 150]) {
            await button.evaluate((el, ms) => {
                getComputedStyle(el).color;
                for (const animation of el.getAnimations()) {
                    animation.pause();
                    animation.currentTime = ms;
                }
            }, ms);
            const issues = (await audit(page, theme)).filter(issue => issue.includes('Revoke Super admin'));
            assert.deepEqual(issues, [], state + ' at ' + ms + 'ms');
        }
    };
    await page.mouse.move(1, 1);
    await check('rest');
    const rest = await snapshot();
    assert.equal(rest.properties, 'box-shadow', 'Foreground, background, and border changes must be instantaneous');
    if (reduced === 'reduce') assert.equal(rest.duration, '0s');
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await check('hover');
    const hover = await snapshot();
    assert.equal(hover.hovered, true);
    assert.notEqual(hover.color, rest.color);
    assert.notEqual(hover.background, rest.background);
    await page.mouse.move(1, 1);
    await page.keyboard.press('Tab');
    await button.focus();
    await check('focus');
    const focus = await snapshot();
    assert.equal(focus.focused, true);
    assert.ok(parseFloat(focus.outline) >= 2);
    assert.equal(focus.color, hover.color);
    assert.equal(focus.background, hover.background);
});

async function chooseProductType(page, label) {
    const add = page.locator('.staff-plan-add');
    if (!await add.evaluate(el => el.open)) await add.locator(':scope > summary').press('Enter');
    const choice = add.getByRole('radio', {name: label});
    await choice.press('Space');
    assert.equal(await choice.isChecked(), true);
}

for (const [from, to] of [['dark', 'light'], ['light', 'dark']]) {
    test(`Products create buttons keep readable contrast during ${from} to ${to} theme changes`, {timeout:30000}, async t => {
        const page = await open(t, entries.find(e => e.view === 'admin/products'), {width:360, theme:from});
        const choices = [['Create business email plan', 'Business email'], ['Create domain service plan', 'Domain service']];
        for (const [label, section] of choices) {
            await chooseProductType(page, section);
            const button = page.locator('button[type=submit]').filter({hasText:label});
            await button.evaluate(async (el, from) => {
                document.documentElement.dataset.bsTheme = from;
                getComputedStyle(el).backgroundColor;
                await Promise.all(el.getAnimations().map(animation => animation.finished));
                await new Promise(requestAnimationFrame);
                await new Promise(requestAnimationFrame);
            }, from);
            await button.scrollIntoViewIfNeeded();
            assert.equal(await button.isVisible(), true);
            await button.evaluate((el, to) => {
                document.documentElement.dataset.bsTheme = to;
                getComputedStyle(el).backgroundColor;
                for (const animation of el.getAnimations()) { animation.pause(); animation.currentTime = 75; }
            }, to);
            assert.deepEqual((await audit(page, to)).filter(issue => issue.includes(label)), []);
            assert.equal(await button.evaluate(el => getComputedStyle(el).transitionProperty), 'box-shadow');
        }
    });
}

for (const [from, to] of [['dark', 'light'], ['light', 'dark']]) {
    test('Themed actions stay readable during ' + from + ' to ' + to + ' appearance changes', {timeout:90000}, async t => {
        const shared = ':is(.site-dashboard,.site-catalog,.site-service-overview,#sitecritter-app-main > :is(.site-workspace,.site-admin)) .btn';
        const header = '.site-header :is(.nav-link,.btn)';
        const targets = entries.map(entry => ({entry, scope:'staff'}));
        for (const entry of manifest.entries.filter(entry => entry.role === 'customer')) {
            const html = readFileSync(resolve(directory, entry.file), 'utf8');
            const kind = html.match(/\bclass="[^"]*\bsite-(dashboard|catalog|service-overview|workspace)\b/);
            if (kind && /\bbtn\b/.test(html)) targets.push({entry, scope:kind[1]});
        }
        const home = manifest.entries.find(entry => entry.view === 'home');
        assert.ok(home);
        targets.push({entry:home, scope:'header'});
        targets.push({entry:entries.find(entry => entry.view === 'admin/customers'), scope:'staff-header'});
        targets.push({entry:manifest.entries.find(entry => entry.role === 'customer' && entry.view === 'customer/dashboard'), scope:'customer-header'});
        const scopes = new Set(), names = new Set(), failures = [];
        let checked = 0;
        for (const {entry, scope} of targets) {
            if (scope !== 'staff' && scopes.has(scope)) continue;
            const page = await open(t, entry, {width:360, theme:from});
            assert.ok(entry, 'Provide the real ' + scope + ' view');
            if (scope === 'staff' && entry.view === 'admin/products') await chooseProductType(page, 'Business email');
            const selector = scope.endsWith('header') ? header : shared;
            await page.evaluate(async selector => {
                for (const details of document.querySelectorAll('details')) details.open = true;
                const controls = [...document.querySelectorAll(selector)];
                for (const control of controls) getComputedStyle(control).backgroundColor;
                await Promise.all(controls.flatMap(control => control.getAnimations().map(animation => animation.finished)));
                await new Promise(requestAnimationFrame);
                await new Promise(requestAnimationFrame);
            }, selector);
            const controls = page.locator(selector + ':visible:not(:disabled):not(.disabled):not([aria-disabled=true])');
            if (await controls.count()) {
                await page.evaluate(({selector, to}) => {
                    document.documentElement.dataset.bsTheme = to;
                    for (const control of document.querySelectorAll(selector)) {
                        getComputedStyle(control).backgroundColor;
                        for (const animation of control.getAnimations()) {
                            animation.pause();
                            animation.currentTime = 75;
                        }
                    }
                }, {selector, to});
                const results = await controls.evaluateAll(controls => {
                    const rgb = value => { const n = value.match(/[\d.]+/g).map(Number); return [n[0], n[1], n[2], n[3] ?? 1]; };
                    const blend = (a, b) => a.slice(0, 3).map((n, i) => n * a[3] + b[i] * (1 - a[3]));
                    const background = el => {
                        if (!el) return [255, 255, 255];
                        const c = rgb(getComputedStyle(el).backgroundColor);
                        return c[3] === 1 ? c.slice(0, 3) : blend(c, background(el.parentElement));
                    };
                    const luminance = c => {
                        const n = c.map(x => x / 255).map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4);
                        return n[0] * .2126 + n[1] * .7152 + n[2] * .0722;
                    };
                    return controls.map(el => {
                        const paper = background(el), ink = blend(rgb(getComputedStyle(el).color), paper);
                        const a = luminance(ink), b = luminance(paper);
                        return {name:(el.textContent || el.getAttribute('aria-label') || el.value || '').trim().replace(/\s+/g, ' '),
                            contrast:(Math.max(a, b) + .05) / (Math.min(a, b) + .05)};
                    });
                });
                for (const result of results) {
                    checked++;
                    names.add(result.name);
                    if (result.contrast < 4.5) failures.push({view:entry.view, scope, ...result});
                }
                scopes.add(scope);
            }
            await page.context().close();
        }
        assert.ok(checked >= 12, 'Exercise visible actions across the actual themed surfaces');
        for (const scope of ['staff', 'dashboard', 'catalog', 'workspace', 'header', 'staff-header', 'customer-header']) {
            assert.ok(scopes.has(scope), 'Exercise ' + scope + ' actions');
        }
        for (const name of ['Add customer', 'Save settings', 'Create template', 'Create business email plan', 'Search']) {
            assert.ok(names.has(name), 'Exercise ' + name);
        }
        assert.deepEqual(failures, []);
    });
}


test('Certificate review filters are named same-site GET links reachable by keyboard without JavaScript', async t => {
    const entry = entries.find(e => e.view === 'admin/certificate-expiry');
    const page = await open(t, entry, {width: 360, theme: 'dark', javascript: false});
    const navigation = page.getByRole('navigation', {name: 'Certificate review filters', exact: true});
    const current = navigation.getByRole('link', {name: 'All to review', exact: true});
    assert.equal(await current.getAttribute('aria-current'),'page');
    const expired = navigation.getByRole('link', {name:'Expired on record',exact:true});
    const incomplete = navigation.getByRole('link', {name:'Incomplete dates',exact:true});
    assert.equal(await incomplete.getAttribute('href'),'/admin/certificates/expiring?view=incomplete-dates');
    const failed = navigation.getByRole('link', {name:'Latest renewal failed',exact:true});
    assert.equal(await expired.getAttribute('href'),'/admin/certificates/expiring?view=expired');
    assert.equal(await failed.getAttribute('href'),'/admin/certificates/expiring?view=renewal-failed');
    for (let i=0;i<70 && !(await failed.evaluate(el=>el===document.activeElement));i++) await page.keyboard.press('Tab');
    assert.equal(await failed.evaluate(el=>el===document.activeElement),true);
    assert.ok((await failed.boundingBox()).height>=44);
    for (let i=0;i<5 && !(await incomplete.evaluate(el=>el===document.activeElement));i++) await page.keyboard.press('Tab');
    assert.equal(await incomplete.evaluate(el=>el===document.activeElement),true);
    assert.ok((await incomplete.boundingBox()).height>=44);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('Certificate number lookup reaches an exact incomplete record with native keyboard access', async t => {
    const entry = entries.find(e => e.view === 'admin/certificate-expiry');
    const options = {width:320,theme:'dark',javascript:false,textScale:2};
    const page = await open(t, entry, options);
    const render = data => {
        const fragment = execFileSync('php', ['-r',
            'require "tests/bootstrap.php"; $data=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR); extract($data, EXTR_SKIP); require "views/admin/certificate-expiry.php";'],
        {cwd:fileURLToPath(new URL('../..',import.meta.url)),input:JSON.stringify(data),encoding:'utf8'});
        return `<!doctype html><html data-bs-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css"></head><body class="site-product-panel"><main id="sitecritter-app-main">${fragment}</main></body></html>`;
    };
    const base = {certificateFilter:'all',certificateLookupActive:true,certificateLookupId:55,
        certificateLookupInvalid:false,records:[],total:0,page:1,lastPage:1};
    const record = {id:55,serviceId:20,domain:'incomplete.example.invalid',expired:false,expiresAt:null,renewalJobId:null,renewalFailedAt:null};
    const seen = [];
    await page.route('**/admin/certificates/expiring*', async route => {
        assert.equal(route.request().method(),'GET');
        const url=new URL(route.request().url());
        assert.equal(url.origin,'https://staff.example.test');
        const id = url.searchParams.get('certificate');
        seen.push(id);
        const data = id === '#55' ? {...base,certificateFilter:'incomplete-dates',records:[record],total:1}
            : id === '#999' ? {...base,certificateLookupId:999}
            : {...base,certificateLookupId:null,certificateLookupInvalid:true};
        return route.fulfill({contentType:'text/html',status:data.certificateLookupInvalid?422:200,body:render(data)});
    });
    const search = page.getByRole('search',{name:'Find a saved certificate'});
    const field = search.getByRole('searchbox',{name:'Find by certificate number'});
    for (let i=0;i<75 && !(await field.evaluate(el=>el===document.activeElement));i++) await page.keyboard.press('Tab');
    assert.ok(await field.evaluate(el=>el===document.activeElement));
    await field.fill('#55');
    await field.press('Enter');
    await page.waitForURL('https://staff.example.test/admin/certificates/expiring?certificate=%2355#certificate-results');
    const results = page.getByRole('region',{name:'Certificates to review'});
    // A completed navigation and visible region do not mean the browser has
    // finished native fragment focusing. Wait for that exact focus target;
    // the assertion still fails if keyboard focus never reaches the results.
    await page.waitForLoadState('load');
    await results.and(page.locator(':focus')).waitFor({state:'attached', timeout:2000});
    assert.ok(await results.evaluate(el=>el===document.activeElement));
    assert.equal(await results.locator('article').count(),1);
    assert.match(await results.innerText(),/Certificate #55/);
    assert.match(await results.innerText(),/Expiry unverified/);
    assert.equal(await results.locator('time').count(),0);
    assert.equal(await results.getByRole('link',{name:'Review service #20'}).getAttribute('href'),'/admin/services/20#certificate-55');
    assert.equal(await page.getByRole('navigation',{name:'Certificate review filters'}).locator('[aria-current]').count(),0);
    assert.equal(await field.inputValue(),'#55');
    assert.deepEqual(await audit(page,options.theme),[]);
    await field.fill('#999');
    await field.press('Enter');
    await page.waitForURL('**/*certificate=%23999#certificate-results');
    assert.match(await results.innerText(),/No matching saved certificate in the review queues/);
    assert.equal(await results.locator('article').count(),0);
    assert.deepEqual(await audit(page,options.theme),[]);
    await field.fill('invalid');
    await field.press('Enter');
    await page.waitForURL('**/*certificate=invalid#certificate-results');
    assert.equal(await field.getAttribute('aria-invalid'),'true');
    assert.match(await search.getByRole('alert').innerText(),/Enter a positive certificate number/);
    assert.match(await results.innerText(),/No search was run/);
    assert.equal(await search.getByRole('link',{name:'Clear lookup'}).getAttribute('href'),'/admin/certificates/expiring#certificate-results');
    const correct = results.getByRole('link',{name:'Correct certificate number'});
    // The 422 document can render the recovery link before the browser finishes
    // its native fragment focus. Tab must start at that actual focused region.
    await page.waitForLoadState('load');
    await page.locator('#certificate-results:focus').waitFor();
    await page.keyboard.press('Tab');
    assert.ok(await correct.evaluate(el=>el===document.activeElement));
    await page.keyboard.press('Enter');
    assert.ok(await field.evaluate(el=>el===document.activeElement));
    assert.deepEqual(seen,['#55','#999','invalid']);
    assert.deepEqual(await audit(page,options.theme),[]);
});

test('Audit log reads exact synthetic events without hiding details or overflowing on a phone', async t => {
    const rows = [
        {id:57, actor_name:'Owner <script>', action:'dns.authoritative_synced', entity_type:'service', entity_id:11,
            context_json:'{"zone":"example.invalid","note":"<script>not executable</script>"}', created_at:'2026-12-12 00:00:00'},
        {id:56, actor_name:null, action:'mailbox_password_updated', entity_type:'mailbox', entity_id:null,
            context_json:'{}', created_at:'2026-12-11 23:50:00'},
    ];
    const rendered = execFileSync('php', ['-r',
        'require "tests/bootstrap.php"; $entries=json_decode((string) getenv("AUDIT_ROWS"), true, 512, JSON_THROW_ON_ERROR); require "views/admin/audit.php";'],
    {cwd:fileURLToPath(new URL('../..',import.meta.url)),env:{...process.env,AUDIT_ROWS:JSON.stringify(rows)}}).toString();
    for (const options of [{width:320,theme:'dark',javascript:false},{width:320,theme:'dark',javascript:false,textScale:2},{width:768,theme:'light'},{width:1200,theme:'dark'}]) {
        const html = `<!doctype html><html data-bs-theme="${options.theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css"></head><body class="site-product-panel"><main id="sitecritter-app-main">${rendered}</main></body></html>`;
        const page = await open(t,{file:'populated-audit.html',html},options);
        const events = page.locator('.site-audit-event');
        assert.equal(await events.count(),2);
        assert.match(await events.first().innerText(),/Authoritative synced/);
        assert.match(await events.nth(1).innerText(),/System/);
        assert.equal(await events.nth(1).getByText('Mailbox #',{exact:false}).count(),0);
        const detail = events.first().locator('details');
        assert.equal(await detail.evaluate(el=>el.open),false);
        const summary = detail.locator('summary');
        await summary.focus(); await summary.press('Enter');
        assert.equal(await detail.evaluate(el=>el.open),true);
        assert.equal(await detail.getByText('dns.authoritative_synced',{exact:true}).isVisible(),true);
        assert.match(await detail.locator('pre').innerText(),/<script>not executable<\/script>/);
        assert.equal(await page.locator('script').count(),0);
        assert.deepEqual(await audit(page,options.theme),[]);
        if (process.env.STAFF_APPEARANCE_SCREENSHOTS && !options.textScale) {
            mkdirSync(process.env.STAFF_APPEARANCE_SCREENSHOTS,{recursive:true});
            await page.screenshot({path:resolve(process.env.STAFF_APPEARANCE_SCREENSHOTS,`audit-populated-${options.width}-${options.theme}.png`),fullPage:true});
        }
        await page.context().close();
    }
});

test('Audit log has a truthful empty state without JavaScript', async t => {
    const rendered = execFileSync('php', ['-r',
        'require "tests/bootstrap.php"; $entries=[]; require "views/admin/audit.php";'],
    {cwd:fileURLToPath(new URL('../..',import.meta.url))}).toString();
    const html = `<!doctype html><html data-bs-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css"></head><body class="site-product-panel"><main id="sitecritter-app-main">${rendered}</main></body></html>`;
    const page = await open(t,{file:'empty-audit.html',html},{width:320,theme:'light',javascript:false});
    assert.equal(await page.locator('.site-audit-event').count(),0);
    assert.equal(await page.getByRole('heading',{name:'No events recorded yet'}).isVisible(),true);
    assert.match(await page.locator('.site-audit-empty').innerText(),/does not confirm that every operation succeeded/);
    assert.deepEqual(await audit(page,'light'),[]);
});

test('Dashboard incidents and failed jobs remain usable together without scripts', async t => {
    const records = {
        alerts: [
            {id: 218, status: 'open', severity: 'error', jobId: 74, jobAvailable: true, acknowledgedAt: null,
                jobLabel: 'Service setup', createdAt: '2026-12-13 10:35:00', summary: 'Check the recorded provisioning step.'},
            {id: 217, status: 'acknowledged', severity: 'warning', jobId: null, jobAvailable: false,
                sourceLabel: 'Other recorded source', createdAt: '2026-12-13 10:28:00', summary: 'Review the recorded alert.',
                acknowledgedAt: '2026-12-13 10:31:00'},
        ],
        jobs: [
            {id: 75, type: 'domain.registrar_sync_sweep', status: 'running', attempts: 1, updated_at: '2026-12-13 10:36:00'},
            {id: 74, type: 'service.provision', status: 'failed', attempts: 3, updated_at: '2026-12-13 10:35:00'},
            {id: 73, type: 'email.mailbox_reconcile_sweep', status: 'completed', attempts: 1, updated_at: '2026-12-13 10:25:00'},
        ],
    };
    const rendered = execFileSync('php', ['-r',
        'require "tests/bootstrap.php"; require "tests/Unit/AdminDashboardPolishTest.php"; echo admin_dashboard_polish_render(json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR));'],
        {cwd: fileURLToPath(new URL('../..', import.meta.url)), input: JSON.stringify(records), encoding: 'utf8'});
    for (const options of [{width: 320, theme: 'dark'}, {width: 320, textScale: 2, theme: 'light'},
        {width: 768, theme: 'light', forcedColors: true}, {width: 1200, theme: 'dark'}]) {
        const html = `<!doctype html><html data-bs-theme="${options.theme}"><head><meta charset="utf-8">
            <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
            <link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css">
            </head><body class="site-product-panel"><main id="sitecritter-app-main">${rendered}</main></body></html>`;
        const page = await open(t, {file: 'dashboard-activity.html', html}, {...options, javascript: false});
        const alerts = page.locator('#admin-operator-alerts');
        const jobs = page.locator('#admin-recent-jobs');
        const note = alerts.locator('details').first();
        assert.equal(await note.evaluate(el => el.open), false);
        await note.locator('summary').press('Enter');
        assert.match(await note.innerText(), /Check the recorded provisioning step/);
        assert.equal(await alerts.getByRole('link', {name:'Job #74'}).getAttribute('href'), '/admin/jobs/74');
        assert.equal(await alerts.getByRole('link', {name:'Review alert #218'}).getAttribute('href'), '/admin/alerts/218');
        assert.equal(await alerts.locator('form').count(), 0);
        const failures = jobs.getByRole('link', {name: 'View failed jobs'});
        assert.equal(await failures.getAttribute('href'), '/admin/jobs?job_status=failed');
        assert.match(await jobs.innerText(), /1 failed job in this list/);
        await failures.focus();
        await page.keyboard.press('Tab');
        assert.equal(await page.evaluate(() => document.activeElement.getAttribute('href')), '/admin/jobs/75');
        assert.equal(await jobs.getByRole('listitem').count(), 3);
        assert.match(await jobs.getByRole('listitem').nth(1).innerText(), /Service setup[\s\S]+10:35:00 UTC[\s\S]+3 attempts/);
        assert.ok(await page.locator('.site-admin-attention, .admin-activity-list, .admin-activity-list li')
            .evaluateAll(els => els.every(el => el.scrollWidth <= el.clientWidth + 1)));
        if (options.width === 1200) {
            // Keyboard focus can still settle the viewport's scroll position.
            // Read both cards in one layout sample rather than two remote calls.
            const row = await page.locator('.site-admin-attention').evaluate(grid => {
                const alerts = grid.querySelector('#admin-operator-alerts').getBoundingClientRect();
                const jobs = grid.querySelector('#admin-recent-jobs').getBoundingClientRect();
                return {alertsTop: alerts.top, jobsTop: jobs.top, alertsRight: alerts.right,
                    jobsLeft: jobs.left, alertsWidth: alerts.width, jobsWidth: jobs.width};
            });
            assert.equal(row.alertsTop, row.jobsTop, 'Alerts and jobs start on the same desktop row');
            assert.ok(row.alertsWidth > 0 && row.jobsWidth > 0 && row.alertsRight <= row.jobsLeft,
                'Alerts and jobs are visible, ordered side by side without overlap');
        }
        if (process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR) {
            mkdirSync(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR, {recursive: true});
            const clip = await page.locator('.site-admin-attention').evaluate(node => {
                const {x, y, width, height} = node.getBoundingClientRect();
                return {x: x + scrollX, y: y + scrollY, width, height};
            });
            await page.screenshot({fullPage: true, clip, path: resolve(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR,
                `dashboard-activity-${options.width}-${options.theme}.png`)});
        }
    }
});

for(const kind of ['certificate','domain'])for(const theme of ['light','dark'])test('expiry review count stays inside its outline '+kind+' '+theme,async t=>{
    const context=await browser.newContext({viewport:{width:320,height:950},javaScriptEnabled:false,colorScheme:theme});
    t.after(()=>context.close());
    const origin='https://staff-expiry-count.example.test';
    const path=kind==='domain'?'/admin/domains/expiring':'/admin/certificates/expiring';
    const fixture=fileURLToPath(new URL('./expiry-review-count-fixture.php',import.meta.url));
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());assert.equal(request.method(),'GET');
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({body:bootstrap,contentType:'text/css'});
        assert.equal(url.origin,origin);
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/'))return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'application/javascript':'image/webp'});
        assert.equal(url.pathname,path);
        const result=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',[fixture,JSON.stringify(Object.fromEntries(url.searchParams)),'many',kind],{encoding:'utf8'}));
        return route.fulfill({status:result.status,contentType:'text/html',body:result.body});
    });
    const page=await context.newPage();
    await page.goto(origin+path);
    const count=page.locator('.expiry-review-count');
    const label=kind==='domain'?'saved domains in this view':'saved certificates in this view';
    assert.equal(await count.innerText(),'12345');
    assert.equal(await count.getAttribute('aria-label'),'12345 '+label);
    const metrics=()=>count.evaluate(el=>{
        const box=el.getBoundingClientRect();
        const range=document.createRange();range.selectNodeContents(el);
        const text=range.getBoundingClientRect();
        const description=el.nextElementSibling.getBoundingClientRect();
        return {width:box.width,height:box.height,font:getComputedStyle(el).fontSize,left:text.left-box.left,
            right:box.right-text.right,countBottom:box.bottom,descriptionTop:description.top,
            columns:getComputedStyle(el.parentElement).gridTemplateColumns,over:document.documentElement.scrollWidth>innerWidth};
    });
    for(const [width,scale] of [[320,100],[390,100],[768,100],[1440,100],[320,200],[390,200],[768,200],[1024,200],[1440,200]]){
        await page.setViewportSize({width,height:950});
        await page.evaluate(scale=>{document.documentElement.style.fontSize=scale+'%'},scale);
        const geometry=await metrics();
        assert.ok(geometry.left>=8&&geometry.right>=8,'Every digit must stay comfortably inside the outline: '+JSON.stringify({width,scale,geometry}));
        assert.equal(geometry.font,scale===200?'48px':'24px');
        assert.equal(geometry.over,false);
        if(width===1024&&scale===200)assert.ok(geometry.descriptionTop>=geometry.countBottom,'Overview stacks when actual workspace shrinks');
        if(width===1440||width===768)assert.notEqual(geometry.columns,'none','Wide overview remains side by side');
    }
    await page.setViewportSize({width:320,height:950});
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    const root=page.locator('.site-expiry-review');
    assert.doesNotMatch(await root.innerText(),/PRIVATE DIAGNOSTIC|PRIVATE DETAILS|PRIVATE DELIVERY HOLD|PRIVATE REGISTRAR DIAGNOSTIC|foreign\.example/);
    if(kind==='certificate'){
        const records=page.getByRole('region',{name:'Certificates to review'});
        const first=records.locator('article').first();
        assert.match(await first.innerText(),/Certificate #9/);
        assert.match(await first.innerText(),/Website delivery is on hold/);
        assert.match(await first.innerText(),/Renewal job recorded; outcome not confirmed/);
        assert.equal(await first.getByRole('link',{name:'Review renewal job #33',exact:true}).getAttribute('href'),'/admin/jobs/33');
        assert.equal(await first.getByRole('link',{name:'Review pending renewal job #34',exact:true}).getAttribute('href'),'/admin/jobs/34');
        const field=page.getByRole('searchbox',{name:'Find by certificate number'});
        await field.fill('#10');await field.press('Enter');
        await page.waitForURL(url=>url.searchParams.get('certificate')==='#10'&&url.hash==='#certificate-results');
        await page.waitForLoadState('load');await records.and(page.locator(':focus')).waitFor({state:'visible'});
        assert.equal(await count.innerText(),'1');
        assert.match(await records.innerText(),/Expiry unverified/);
        assert.equal(await records.locator('time').count(),0);
        assert.equal(await records.getByRole('link',{name:'Review service #1',exact:true}).getAttribute('href'),'/admin/services/1#certificate-10');
    }else{
        const filters=page.getByRole('navigation',{name:'Domain expiry filters'});
        await filters.getByRole('link',{name:'No saved expiry date',exact:true}).press('Enter');
        await page.waitForURL(url=>url.searchParams.get('view')==='missing');
        assert.equal(await count.innerText(),'1');
        const record=root.locator('.expiry-review-record');
        assert.equal(await record.count(),1);
        assert.match(await record.innerText(),/missing-date\.example\.invalid/);
        assert.equal(await record.locator('time').count(),0);
        assert.equal(await record.locator('a[href="/admin/services/10#domain-8"]').count(),1);
    }
    assert.equal(await count.getAttribute('aria-label'),'1 '+label);
    for(const [width,scale] of [[320,100],[1440,100],[320,200],[1440,200]]){
        await page.setViewportSize({width,height:950});await page.evaluate(scale=>{document.documentElement.style.fontSize=scale+'%'},scale);
        const geometry=await metrics();
        assert.equal(geometry.width,scale===200?112:56,'Short counts retain original square');
        assert.equal(geometry.height,scale===200?112:56);
        assert.equal(geometry.over,false);
    }
    if(kind==='certificate'){
        await page.getByRole('link',{name:'Clear lookup',exact:true}).press('Enter');
        await page.waitForURL(origin+path+'#certificate-results');
    }else{
        await page.getByRole('navigation',{name:'Domain expiry filters'}).getByRole('link',{name:'Due or passed on record',exact:true}).press('Enter');
        await page.waitForURL(origin+path);
    }
    assert.equal(await count.innerText(),'12345');
});
