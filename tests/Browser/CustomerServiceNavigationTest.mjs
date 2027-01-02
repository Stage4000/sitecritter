import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {registerDirectoryCases} from './website-directory-cases.mjs';
import {registerWebmailCases} from './webmail-cases.mjs';
import {registerMailboxActionCases} from './mailbox-action-cases.mjs';
import {registerSavedDnsReviewCases} from './saved-dns-review-cases.mjs';
import {registerDomainRequestCases} from './domain-request-cases.mjs';
import {registerDelegationCases} from './domain-delegation-cases.mjs';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const origin='https://navigation.example.test';
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>browser?.close());
registerDirectoryCases(() => browser, assertContrast);
registerMailboxActionCases(() => browser);
registerWebmailCases(() => browser);
registerSavedDnsReviewCases(() => browser);
registerDelegationCases({test, environment, origin, fits});
registerDomainRequestCases(() => browser, fits);
async function environment(t,{width=390,theme='light',javascript=true,websiteStates=false,invoiceHistory=false,maintenance='',emailSetupState='',mailboxStorageFixture='',dnsZones=false,mailDnsZones=false,blankMx=false,dkimDnsZones=false,dmarcZones=false,spfZones=false,websiteHoldState=null}={}) {
    const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./customer-service-navigation-fixture.php',import.meta.url)),maintenance]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='';child.stderr.on('data',b=>stderr+=b);const completed=once(child,'exit');let pending=Promise.resolve();
    const fixture=path=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify({path,websiteStates,invoiceHistory,emailSetupState,mailboxStorageFixture,dnsZones,mailDnsZones,blankMx,dkimDnsZones,dmarcZones,spfZones,websiteHoldState})+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value).html;});pending=next.catch(()=>{});return next;};
    const context=await browser.newContext({viewport:{width,height:950},colorScheme:javascript?(theme==='light'?'dark':'light'):theme,javaScriptEnabled:javascript});
    if(javascript)await context.addInitScript(theme=>localStorage.setItem('sitecritter:appearance',theme),theme);
    t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await completed)[0],0,stderr);assert.equal(stderr,'');});
    await context.route('**/*',async route=>{
        const req=route.request(),url=new URL(req.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin);assert.equal(req.method(),'GET','This acceptance must not submit service/provider actions.');
        if(url.pathname.startsWith('/assets/')){const file=new URL('../../public'+url.pathname,import.meta.url);return route.fulfill({body:readFileSync(file),contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':'image/webp'});}
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        return route.fulfill({contentType:'text/html',body:await fixture(url.pathname+url.search)});
    });
    const page=await context.newPage();page.setDefaultTimeout(5000);const errors=[];page.on('pageerror',e=>errors.push(e.message));t.after(()=>assert.deepEqual(errors,[]));
    return {page,context};
}
async function fits(page){const result=await page.evaluate(()=>({fits:document.documentElement.scrollWidth<=innerWidth,offenders:[...document.querySelectorAll('main *')].filter(el=>!el.children.length&&!el.closest('.table-responsive')&&el.checkVisibility()&&el.getBoundingClientRect().right>innerWidth+1).slice(0,15).map(el=>({tag:el.tagName,id:el.id,classes:el.className,width:el.clientWidth,right:el.getBoundingClientRect().right,minWidth:getComputedStyle(el).minWidth,text:el.textContent.trim().slice(0,60)}))}));assert.equal(result.fits,true,'No horizontal overflow: '+JSON.stringify(result.offenders));}
async function follow(page,link,target){await link.press('Enter');await page.waitForURL(target);await page.waitForLoadState('networkidle');}
async function followFromFocusedFragment(page, fragment, link, expectedUrl) {
    // The same document section can acquire fragment focus after navigation begins.
    // Verify that native focus landed before the keyboard takes over the link.
    await page.waitForLoadState('load');
    await fragment.and(page.locator(':focus')).waitFor({state:'attached'});
    await link.focus();
    await link.and(page.locator(':focus')).waitFor({state:'visible'});
    await Promise.all([page.waitForURL(expectedUrl,{waitUntil:'commit'}),page.keyboard.press('Enter')]);
}
for (const [width, theme, javascript] of [[320, 'dark', false], [768, 'light', true], [1440, 'dark', true]]) {
    test(`Website switcher keeps the tool and changes only the website ${width}px`, async t => {
        const {page} = await environment(t, {width, theme, javascript});
        await page.goto(origin + '/services/13');
        const menu = page.locator('.site-navigation-compact');
        if (await menu.isVisible()) await menu.locator('summary').press('Enter');
        const switcher = page.getByRole('link', {name:'Switch website', exact:true});
        assert.ok((await switcher.boundingBox()).height >= 44);
        await follow(page, switcher, origin + '/services/13/switch-website');
        await fits(page);
        const rows = page.locator('.directory-list article');
        assert.equal(await rows.count(), 6);
        assert.equal(await rows.filter({hasText:'Current website'}).locator('h3').innerText(), 'Harbor Studio');
        assert.doesNotMatch(await page.locator('main').innerText(), /other-owner|Private neighboring site/);
        await page.goto(origin + '/services/13/switch-website?tool=builder');
        assert.deepEqual(await rows.locator('a[href$="/builder"]').evaluateAll(links => links.map(link=>link.pathname)),
            ['/services/22/builder', '/services/13/builder']);
        const search = page.getByRole('searchbox');
        await search.fill('fieldwork.example');
        await search.press('Enter');
        await page.waitForURL(url => url.searchParams.get('q') === 'fieldwork.example' && url.hash === '#website-results');
        assert.equal(await rows.count(), 1);
        assert.equal(await page.evaluate(() => document.activeElement.id), 'website-results');
        assert.equal(await page.getByRole('link', {name:'Edit website · Website #22'}).getAttribute('href'), '/services/22/builder');
        await search.fill('outside');
        await search.press('Enter');
        await page.getByText('No websites match', {exact:false}).waitFor();
        await page.getByRole('link', {name:'Clear search'}).press('Enter');
        await page.waitForURL(url => !url.searchParams.has('q') && url.searchParams.get('tool') === 'builder');
        assert.equal(await rows.count(), 6);
        await page.getByLabel('Open in', {exact:true}).selectOption('messages');
        await page.getByRole('button', {name:'Search', exact:true}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('tool') === 'messages');
        assert.equal(await page.getByLabel('Open in', {exact:true}).inputValue(), 'messages');
        assert.equal(new URL(page.url()).pathname, '/services/13/switch-website');
        const target = page.getByRole('article', {name:'The Coast House'});
        assert.equal(await target.getByRole('link', {name:'Messages · Website #23'}).getAttribute('href'), '/services/23/forms');
        assert.equal(await page.getByRole('link', {name:'Messages · Website #14'}).count(), 0);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await fits(page);
        await follow(page, target.getByRole('link', {name:'Overview · Website #23'}), origin + '/services/23');
        await fits(page);
    });
}

async function openServiceTools(article){
    const summary=article.locator('summary').filter({hasText:/^(Website|Email) tools$/});
    assert.equal(await summary.count(),1,'The service exposes its named native tools disclosure');
    if(!await summary.locator('..').evaluate(el=>el.open))await summary.press('Enter');
}
async function openPanelMenu(page){
    const menu=page.locator('[data-panel-menu]');
    if(await menu.count()&&!await menu.evaluate(el=>el.open))await menu.locator('summary').press('Enter');
}

for (const [width, theme, javascript] of [[320, 'dark', false], [768, 'light', true], [1200, 'dark', true]]) {
    test(`recent pages link to the correct website and respect filters at ${width}px`, async t => {
        const {page} = await environment(t, {width, theme, javascript});
        const url = origin + '/dashboard?recent_pages=1';
        await page.goto(url);
        const region = page.getByRole('region', {name: 'Recently updated pages'});
        const edit = region.getByRole('link', {name: 'Edit page Summer menu North Studio'});
        assert.equal(await region.getByRole('link').count(), 2);
        assert.equal(await edit.getAttribute('href'), '/services/22/builder/pages/701');
        await edit.press('Tab');
        assert.equal(await page.locator(':focus').getAttribute('href'), '/services/22/builder/pages/701/preview');
        await region.locator('summary').press('Enter');
        assert.equal(await region.getByRole('link').count(), 6);
        const preview = region.getByRole('link', {name: /Preview Open studios South Studio.*Homepage/});
        assert.equal(await preview.getAttribute('href'), '/services/23/builder/pages/714/preview');
        await fits(page);
        await assertContrast(page, '.dashboard-recent h3,.dashboard-recent p,.dashboard-recent time,.dashboard-recent a', 15);
        if (process.env.CUSTOMER_FLOW_SCREENSHOTS) {
            mkdirSync(process.env.CUSTOMER_FLOW_SCREENSHOTS, {recursive: true});
            await region.screenshot({path: resolve(process.env.CUSTOMER_FLOW_SCREENSHOTS, `recent-${width}.png`)});
        }
        await page.evaluate(() => {document.documentElement.style.fontSize = '200%'});
        await fits(page);
        await page.goto(url + '&service_search=north');
        assert.equal(await region.locator('a').count(), 2);
        assert.equal(await region.locator('summary').count(), 0);
        await page.goto(url + '&website_status=attention');
        assert.equal(await region.count(), 0);
    });

    test(`a new site can open a homepage before connecting a domain at ${width}px`, async t => {
        const {page} = await environment(t, {width, theme, javascript});
        await page.goto(origin + '/dashboard?first_homepage=designs');
        const region = page.getByRole('region', {name: 'Design your homepage'});
        const menu = region.getByRole('combobox', {name: 'Starting design'});
        assert.equal(await menu.inputValue(), '');
        const inspect = region.getByRole('button', {name: 'Preview template'});
        assert.equal(await inspect.count(), 0);
        await menu.press('ArrowDown');
        assert.equal(await menu.inputValue(), '75');
        assert.equal(await inspect.count(), javascript ? 1 : 0);
        assert.equal(await menu.locator('option:checked').innerText(), 'Summer studio & workshop');
        const form = region.locator('form');
        const create = '/services/22/builder/pages/create';
        assert.equal(await form.getAttribute('action'), create + '#design');
        assert.equal(await form.getAttribute('method'), 'get');
        assert.equal(await form.evaluate(el => new URLSearchParams(new FormData(el)).toString()), 'template_page_id=75');
        assert.equal(await region.getByRole('link').getAttribute('href'), '/services/22#primary-domain');
        const shelf = page.getByRole('region', {name: 'Preview a design'});
        const first = shelf.getByRole('link', {name: /^Preview Flowers in season/});
        assert.equal(await first.getAttribute('href'), create + '?design=flowers&design_preview=1');
        assert.equal(await first.getAttribute('target'), '_blank');
        assert.equal(await first.getAttribute('rel'), 'noopener');
        assert.equal(await first.getAttribute('aria-haspopup'), javascript ? 'dialog' : null);
        assert.equal(await shelf.locator('img').count(), 3);
        assert.equal(await shelf.locator('iframe').count(), 0);
        assert.equal(await shelf.getByRole('link', {name: /Browse .* one-page designs/}).getAttribute('href'),
            '/services/22/builder#builder-designs');
        await assertContrast(page, '.dashboard-design-intro h2,.dashboard-design-intro p,.dashboard-design-stills h3,.dashboard-design-actions a', 6);
        await fits(page);
        if (process.env.CUSTOMER_FLOW_SCREENSHOTS) {
            await region.screenshot({path: resolve(process.env.CUSTOMER_FLOW_SCREENSHOTS, `homepage-${width}.png`)});
        }
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        await fits(page);
        await page.route(origin + create + '*', async route => {
            assert.equal(route.request().method(), 'GET');
            await route.fulfill({contentType: 'text/html', body: '<main>Editor destination</main>'});
        });
        await form.getByRole('button', {name: 'Open editor'}).press('Enter');
        await page.waitForURL(origin + create + '?template_page_id=75#design');
        await page.goto(origin + '/dashboard?first_homepage=blank');
        assert.equal(await region.getByRole('combobox').count(), 0);
        assert.ok(await region.getByRole('button',{name:'Open editor'}).isVisible());
        await region.getByRole('button', {name: 'Open editor'}).press('Enter');
        await page.waitForURL(url => url.pathname === create && !url.search && url.hash === '#design');
        await page.goto(origin + '/services/22?first_homepage=designs');
        assert.equal(await region.locator('form').getAttribute('action'), create + '#design');
        assert.equal(await menu.locator('option').count(), 2);
        await menu.press('ArrowDown');
        assert.equal(await inspect.count(), javascript ? 1 : 0);
        if (javascript) {
            await inspect.press('Enter');
            const viewer = page.getByRole('dialog', {name: 'Design preview'});
            await viewer.getByRole('button', {name: 'Try again'}).waitFor();
            assert.equal(await viewer.locator('iframe').count(), 0);
            assert.equal(await viewer.locator('[data-edit-preview][href]').count(), 0);
            await page.keyboard.press('Escape');
            await viewer.waitFor({state: 'hidden'});
            assert.ok(await inspect.evaluate(el => document.activeElement === el));
        }
        await fits(page);
        await page.goto(origin + '/dashboard?builder_fixture=1');
        assert.equal(await region.count(), 0);
    });
}

for (const [width, theme, javascript] of [[320, 'dark', false], [768, 'light', true], [1200, 'dark', true], [1440, 'light', true]]) test(`dashboard starts content and email work without Builder at ${width}px`, async t => {
    const {page} = await environment(t, {width, theme, javascript});
    await page.goto(origin + '/dashboard?builder_fixture=1');
    const builderSite = page.getByRole('article').filter({has: page.getByRole('heading', {name: 'Builder website', exact: true})});
    const content = builderSite.getByRole('link', {name: 'Manage content', exact: true});
    assert.equal(await content.getAttribute('href'), '/services/22#site-content-hub-heading');
    assert.equal(await builderSite.getByRole('link', {name: 'Edit design', exact: true}).getAttribute('href'), '/services/22/builder');
    const shortcuts = builderSite.getByRole('navigation', {name: 'Content shortcuts for Builder website'});
    for (const [label, path] of [['Form inbox', '/forms'], ['Blog', '/articles'], ['Store', '/store/products'], ['Media library', '/media'], ['Estimates', '/store/estimates']]) {
        const link = shortcuts.getByRole('link', {name: label, exact: true});
        assert.equal(await link.getAttribute('href'), '/services/22' + path);
        assert.ok((await link.boundingBox()).height >= 44);
    }
    const tools = builderSite.locator('details.site-dashboard-more');
    await tools.locator('summary').press('Enter');
    for (const [label, path] of [['Pages', '/builder#builder-pages'], ['Start a page', '/builder/pages/create'],
        ['Forum', '/forum'], ['Paid access', '/paid-access'], ['Redirects and releases', '/builder/releases']]) {
        const link = tools.getByRole('link', {name:label, exact:true});
        assert.equal(await link.getAttribute('href'), '/services/22' + path);
        assert.ok((await link.boundingBox()).height >= 44);
    }
    await fits(page);
    await tools.locator('summary').press('Space');
    const customSite = page.getByRole('article').filter({has: page.getByRole('heading', {name: 'First website', exact: true})});
    assert.equal(await customSite.getByRole('link', {name: 'Manage content', exact: true}).count(), 0);
    assert.equal(await customSite.getByRole('navigation', {name: /Content shortcuts/}).count(), 0);
    const email = page.getByRole('article').filter({has: page.getByRole('heading', {name: 'First email service', exact: true})});
    assert.equal(await email.getByRole('link', {name: 'Manage email', exact: true}).getAttribute('href'), '/services/11#business-email');
    await fits(page);
    await assertContrast(page, '.site-dashboard-service-actions .btn-outline-secondary', 3);
    if (process.env.CUSTOMER_FLOW_SCREENSHOTS) {
        mkdirSync(process.env.CUSTOMER_FLOW_SCREENSHOTS, {recursive: true});
        await page.screenshot({path: resolve(process.env.CUSTOMER_FLOW_SCREENSHOTS, `dashboard-workflows-${width}-${theme}.png`), fullPage: true});
    }
    if (width === 320) {
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        await fits(page);
    }
    await follow(page, content, origin + '/services/22#site-content-hub-heading');
    assert.equal(await page.locator('#site-content-hub-heading').evaluate(el => el === document.activeElement), true);
    assert.equal(await page.getByRole('region', {name: 'Manage website content'}).count(), 1);
    await fits(page);
    await page.goto(origin + '/dashboard?builder_fixture=1');
    await follow(page, email.getByRole('link', {name: 'Manage email', exact: true}), origin + '/services/11#business-email');
    assert.equal(await page.locator('#business-email').evaluate(el => el === document.activeElement), true);
    await fits(page);
});

for(const [width,theme,columns] of [[320,'dark',1],[768,'light',1],[1200,'light',2]])test(`customer billing records keep a readable layout at ${width}px ${theme}`,async t=>{
    const {page}=await environment(t,{width,theme,javascript:false});
    await page.goto(origin+'/dashboard?invoice_fixture=1&subscription_fixture=1');
    const billing=page.locator('.site-dashboard-billing-owner');
    assert.equal(await billing.getByRole('heading',{name:'Subscriptions'}).count(),1);
    assert.equal(await billing.getByRole('heading',{name:'Invoices'}).count(),1);
    assert.equal(await billing.locator('.site-billing-subscription').count(),1);
    assert.equal(await billing.locator('.site-billing-invoice').count(),4);
    assert.equal(await billing.evaluate(el=>getComputedStyle(el.querySelector(':scope > .card > .card-body')).gridTemplateColumns.split(' ').length),columns);
    const invoiceLink=billing.getByRole('link',{name:'Review invoice #105',exact:true});
    await invoiceLink.focus();
    assert.equal(await invoiceLink.evaluate(el=>el===document.activeElement),true);
    assert.ok((await invoiceLink.boundingBox()).height>=44);
    await fits(page);
});

test('saved payment evidence replaces checkout on only its own open dashboard invoices',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    await page.goto(origin+'/dashboard?invoice_fixture=1&checkout_review_fixture=1&checkout_saved_payment_fixture=1&checkout_invoice=47&payment=cancelled#invoice-47');
    const totals=page.locator('section[aria-labelledby="invoices-payment-heading"]');
    const totalNote=totals.getByText('This saved total includes invoices that need payment review. Check the notices below before trying to pay again.',{exact:true});
    assert.equal(await totalNote.count(),1);
    assert.match(await totals.innerText(),/Total on matching unpaid and overdue invoices:/);
    for (const id of [47,48]) {
        const row=page.locator('#invoice-'+id);
        const notice=row.getByRole('status');
        assert.equal(await notice.count(),1);
        assert.match(await notice.innerText(),new RegExp('Payment information is already recorded[\\s\\S]*invoice #'+id));
        assert.equal(await row.locator('form[action="/billing/checkout"]').count(),0);
        assert.doesNotMatch(await row.innerText(),/12:30:00|still awaiting payment/);
    }
    assert.equal(await page.locator('#invoice-41').getByRole('button',{name:'Pay with Stripe'}).count(),1);
    assert.match(await page.locator('#invoice-42').getByRole('status').innerText(),/Checkout needs review/);
    assert.equal(await page.locator('#invoice-43').getByText('Payment information is already recorded.',{exact:true}).count(),0);
    await fits(page);
    await page.goto(origin+'/dashboard?invoice_fixture=1');
    assert.equal(await totalNote.count(),0,'Ordinary unpaid invoices do not show a review warning');
});

test('checkout review stays on the exact overdue invoice and leaves other payment options alone',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    await page.goto(origin+'/dashboard?invoice_fixture=1&checkout_review_fixture=1#invoice-42');
    const review=page.locator('#invoice-42');
    const notice=review.getByRole('status');
    assert.equal(await notice.count(),1);
    assert.match(await notice.innerText(),/Checkout needs review[\s\S]*invoice #42/);
    assert.equal(await review.locator('form[action="/billing/checkout"]').count(),0);
    assert.equal(await page.locator('#invoice-41').getByRole('button',{name:'Pay with Stripe'}).count(),1);
    assert.equal(await page.locator('#invoice-43').getByText('Checkout needs review.',{exact:true}).count(),0);
    assert.equal(await page.locator('#invoice-44').getByRole('button',{name:'Pay with Stripe'}).count(),0);
    await fits(page);
    await page.goto(origin+'/dashboard?invoice_fixture=1&checkout_review_fixture=1&checkout_invoice=42&payment=success#invoice-42');
    assert.match(await review.innerText(),/Payment has not been confirmed yet[\s\S]*confirmation for support/);
    assert.doesNotMatch(await review.innerText(),/refresh this page before trying again/);
    assert.equal(await review.locator('form[action="/billing/checkout"]').count(),0);
    await fits(page);
});

test('subscription opens its exact saved invoice and billed service without checkout',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    const overview=origin+'/dashboard?subscription_fixture=1#subscriptions';
    await page.goto(overview);
    const invoice=page.getByRole('link',{name:'Review invoice #105',exact:true});
    await invoice.waitFor();
    assert.ok((await invoice.boundingBox()).height>=44);
    assert.equal(await invoice.getAttribute('href'),'/dashboard?invoice_search=%23105#invoice-105');
    await fits(page);
    await follow(page,invoice,origin+'/dashboard?invoice_search=%23105#invoice-105');
    assert.equal(await page.locator('#invoice-105').count(),1);
    assert.equal(await page.locator('[id^="invoice-"].site-dashboard-record').count(),1);
    await page.goto(overview);
    await follow(page,page.getByRole('link',{name:'Open billed service #10',exact:true}),origin+'/services/10');
    assert.equal(await page.getByRole('heading',{name:'First website',exact:true}).count(),1);
});
for(const [width,theme,javascript] of [[390,'dark',false],[1440,'light',true]])test(`connected-domain search keeps all setup context at ${width}px`,async t=>{
    const {page}=await environment(t,{width,theme,javascript});
    await page.goto(origin+'/services/17#domains');
    const domains=page.locator('#domains');
    assert.equal(await domains.getByRole('region',{name:'first.example.invalid'}).count(),1);
    assert.equal(await domains.getByRole('region',{name:'second.example.invalid'}).count(),1);
    const search=domains.getByRole('searchbox',{name:'Find connected domain'});
    await search.focus();await search.fill('SECOND');
    await domains.getByRole('button',{name:'Find',exact:true}).press('Enter');
    await page.waitForURL(origin+'/services/17?domain_search=SECOND#domains');
    assert.equal(await domains.getByRole('region',{name:'first.example.invalid'}).count(),0);
    assert.equal(await domains.getByRole('region',{name:'second.example.invalid'}).count(),1);
    assert.match(await domains.getByRole('status').textContent(),/Showing 1 of 2 saved connected domains/);
    assert.equal(await page.locator('#primary-domain').getByRole('heading',{name:'Primary domain'}).count(),1,'Filtering must not change primary-domain setup');
    await fits(page);
    await follow(page,domains.getByRole('link',{name:'Show all'}),origin+'/services/17#domains');
    assert.equal(await domains.getByRole('region').count(),2);
    await page.goto(origin+'/services/17?domain_search=nope#domains');
    assert.match(await domains.textContent(),/No connected domains match this name/);
    assert.equal(await domains.getByRole('region').count(),0);
    assert.equal(await page.locator('#ssl').count(),1,'Filtering must not remove certificate controls');
    await page.goto(origin+'/services/17?domain_search='+encodeURIComponent('"<script>fixture</script>')+'#domains');
    assert.equal(await domains.getByRole('searchbox',{name:'Find connected domain'}).inputValue(),'"<script>fixture</script>');
    assert.equal(await page.locator('script').filter({hasText:'fixture'}).count(),0,'Query must be escaped as an input value');
    await page.goto(origin+'/services/11');
    assert.equal(await page.getByRole('searchbox',{name:'Find connected domain'}).count(),0,'Email uses parent hosting domain controls');
});
test('a pending registrar state does not promote a prior expiry as an actionable renewal',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    await page.goto(origin+'/services/17?registrar_pending_fixture=1#domains');
    const warning=page.getByRole('region',{name:'Domain dates to review',exact:true});
    assert.equal(await warning.getByRole('link',{name:'first.example.invalid',exact:true}).count(),0);
    const active=warning.getByRole('link',{name:'second.example.invalid',exact:true});
    assert.equal(await active.getAttribute('href'),'/services/17#connected-domain-22');
    const pending=page.locator('#connected-domain-21');
    assert.match(await pending.innerText(),/Previous saved registrar expiry.*registrar status doesn’t confirm this expiry date/s);
    assert.equal(await pending.getByRole('button',{name:'Renew',exact:true}).count(),0);
    assert.equal(await pending.getByRole('button',{name:'Sync registrar',exact:true}).count(),1);
    assert.equal(await page.locator('#connected-domain-22').getByRole('button',{name:'Renew',exact:true}).count(),1);
    await fits(page);
    await follow(page,active,origin+'/services/17#connected-domain-22');
    assert.equal(await page.locator('#connected-domain-22').evaluate(el=>el===document.activeElement),true);
});

test('saved domain expiry notices stay visible through domain search without taking a registrar action',async t=>{
    const {page}=await environment(t,{width:390,javascript:false});
    await page.goto(origin+'/services/17?domain_search=FIRST&renewal_fixture=1#domains');
    const notices=page.getByRole('region',{name:'Domain dates to review'});
    assert.match(await notices.textContent(),/don’t confirm live registration, renewal, or DNS status/);
    assert.equal(await notices.getByRole('link').count(),1,'Only domains with an eligible saved registrar date are included');
    assert.equal(await notices.getByText('Saved expiry',{exact:false}).count(),1);
    assert.match(await notices.locator('time').getAttribute('datetime'),/^\d{4}-\d{2}-\d{2}$/);
    assert.equal(await page.locator('#connected-domain-22').count(),0);
    await fits(page);
    await follow(page,notices.getByRole('link',{name:'second.example.invalid',exact:true}),origin+'/services/17#connected-domain-22');
    assert.equal(await page.locator(':focus').getAttribute('id'),'connected-domain-22');
    assert.equal(await page.getByRole('region',{name:'Domain dates to review'}).count(),0);
});
for(const [width,javascript] of [[390,false],[1440,true]])test(`custom hosting has an owned-site operations menu at ${width}px`,async t=>{
    const {page}=await environment(t,{width,theme:'dark',javascript});
    await page.goto(origin+'/services/10');
    const nav=page.getByRole('navigation',{name:'Website navigation'});
    assert.equal(await nav.count(),1,'Custom hosting without Builder still has site navigation');
    if(width<768)await nav.locator('summary').press('Enter');
    const visible=name=>nav.getByRole('link',{name,exact:true}).filter({visible:true});
    for(const [name,hash,heading] of [
        ['Connect domain','#primary-domain','Primary domain'],
        ['Domains','#domains','Domains'],
        ['DNS records','#dns-records','DNS records'],
        ['HTTPS','#ssl','SSL certificates'],
        ['Backups','#backups','Backups'],
        ['Business email','#business-email','Linked email services'],
    ]){
        const link=visible(name);assert.equal(await link.getAttribute('href'),'/services/10'+hash);
        await follow(page,link,origin+'/services/10'+hash);
        assert.equal(await page.locator(hash).getByRole('heading',{name:heading,exact:true}).count(),1);
        assert.equal(await page.locator(hash).evaluate(el=>el===document.activeElement),true);
        await fits(page);
    }
    assert.equal(await visible('Edit website').count(),0,'Custom website is never coerced into Builder');
    assert.equal(await visible('Messages').count(),0,'No website record means no Forms inbox claim');
    assert.equal(await page.getByText('Foreign mail',{exact:true}).count(),0);
    assert.equal(await page.getByText('Other website mail',{exact:true}).count(),0);
    const linked=page.getByRole('group',{name:'Email actions for First email service',exact:true});
    await follow(page,linked.getByRole('link',{name:'Manage mailboxes',exact:true}),origin+'/services/11#business-email');
    assert.equal(await page.getByRole('navigation',{name:'Website navigation'}).count(),0,'Email service has its own mailbox navigation');
});
test('saved DNS values and priority fit a 320px screen without changing the copyable value',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/10#dns-records');
    const dns=page.locator('#dns-records');
    const rows=dns.getByRole('list',{name:'Saved DNS records',exact:true}).getByRole('listitem');
    assert.equal(await rows.count(),2);
    assert.equal(await rows.nth(0).locator('dd code').nth(1).textContent(),'v=DKIM1;  p='+'a'.repeat(210)+'<fixture>');
    assert.equal(await rows.nth(0).locator('fixture').count(),0);
    assert.equal(await rows.nth(0).getByText('3600 seconds',{exact:true}).count(),1);
    assert.equal(await rows.nth(0).getByText('Priority',{exact:true}).count(),0);
    assert.equal(await rows.nth(1).getByText('Priority',{exact:true}).count(),1);
    assert.equal(await rows.nth(1).locator('dd').last().textContent(),'0');
    assert.equal(await dns.locator('form[method="get"]').count(),1);
    assert.equal(await dns.locator('form[method="post"]').count(),0);
    assert.match(await dns.textContent(),/don’t confirm what is currently published/);
    assert.equal(await rows.nth(0).evaluate(el=>el.scrollWidth<=el.clientWidth),true);
    await fits(page);

    await page.goto(origin+'/services/11#dns-records');
    assert.equal(await dns.getByRole('list',{name:'Saved DNS records'}).getByRole('listitem').count(),2);
    const parent=()=>dns.getByRole('link',{name:'View DNS records on the hosting service',exact:true});
    assert.equal(await parent().getAttribute('href'),'/services/10#dns-records');

    const scope='?dns_type=TXT&dns_host=selector._domainkey&dns_zone=first.example.invalid#dns-records';
    await page.goto(origin+'/services/11'+scope);
    assert.equal(await parent().getAttribute('href'),'/services/10'+scope);
    await followFromFocusedFragment(page,dns,parent(),origin+'/services/10'+scope);
    await rows.first().waitFor();
    assert.equal(await rows.count(),1);
    assert.equal(await dns.locator('#saved-dns-host').inputValue(),'selector._domainkey');
    assert.equal(await dns.locator('#saved-dns-zone').inputValue(),'first.example.invalid');
    assert.equal(await dns.locator('#saved-dns-type').inputValue(),'TXT');
    await fits(page);
});
async function assertContrast(page,selector,minimum){
    await page.mouse.move(0,0);
    // A script-disabled Firefox document can render CSS transitions without
    // resolving animation promises or scheduling a page-side polling callback.
    const deadline = performance.now() + 5000;
    while (await page.evaluate(() => document.getAnimations().some(animation =>
        animation.effect?.getComputedTiming().iterations !== Infinity
        && animation.playState !== 'finished' && animation.playState !== 'idle'
    ))) {
        assert.ok(performance.now() < deadline, 'Finite transitions must settle before measuring contrast');
        await new Promise(resolve => setTimeout(resolve, 16));
    }
    const values=await page.evaluate(selector=>{
        const rgb=value=>{const n=value.match(/[\d.]+/g).map(Number);return [n[0],n[1],n[2],n[3]??1];};
        const blend=(a,b)=>a.slice(0,3).map((n,i)=>n*a[3]+b[i]*(1-a[3]));
        const bg=el=>{if(!el)return [255,255,255];const c=rgb(getComputedStyle(el).backgroundColor);return c[3]===1?c.slice(0,3):blend(c,bg(el.parentElement));};
        const lum=c=>{const n=c.map(x=>x/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return n[0]*.2126+n[1]*.7152+n[2]*.0722;};
        return [...document.querySelectorAll(selector)].map(el=>{
            const background=bg(el),foreground=blend(rgb(getComputedStyle(el).color),background);const a=lum(background),b=lum(foreground);return {text:el.textContent.trim(),ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
        });
    },selector);
    assert.ok(values.length>=minimum);for(const value of values)assert.ok(value.ratio>=4.5,'Text contrast >= 4.5:1 '+JSON.stringify(value));
}
async function readable(page){
    assert.equal(await page.locator('.site-service-overview .text-danger').count(),3,'Registrar, certificate and mailbox failure messages are present');
    await assertContrast(page,'.site-mailbox h3,.site-mailbox label,.site-mailbox .text-muted,.site-mailbox button,#email-setup-heading,.site-service-overview .alert a,.site-service-overview .text-danger',15);
}
for(const width of [390,1440])for(const theme of ['light','dark'])test(`website/domain/email keyboard navigation and mailbox identity at ${width}px ${theme}`,async t=>{
    const {page,context}=await environment(t,{width,theme});await page.goto(origin+'/dashboard');
    assert.equal(await page.getByRole('main').count(),1);await openPanelMenu(page);assert.equal(await page.getByLabel('Appearance',{exact:true}).isVisible(),true);assert.equal(await page.getByRole('radiogroup',{name:'Appearance'}).locator('input:checked').inputValue(),theme);await fits(page);
    const website=page.getByRole('article').filter({has:page.getByRole('heading',{name:'First website',exact:true})});
    await openServiceTools(website);
    await follow(page,website.getByRole('link',{name:'Website setup',exact:true}),origin+'/services/10#website');
    await page.getByText('Your website is not public yet',{exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Open builder',exact:true}).count(),0,'Custom hosting does not require builder enrollment');
    const websiteMenu=page.getByRole('navigation',{name:'Website navigation',exact:true});
    const compactMenu=websiteMenu.locator('.site-navigation-compact');
    if(await compactMenu.isVisible()&&!await compactMenu.evaluate(el=>el.open))await compactMenu.locator('summary').press('Enter');
    await follow(page,websiteMenu.getByRole('link',{name:'Connect domain',exact:true}).filter({visible:true}),origin+'/services/10#primary-domain');
    assert.equal(new URL(page.url()).hash,'#primary-domain');
    assert.equal(await page.locator('#primary-domain').evaluate(el=>el===document.activeElement),true);
    const domain=page.getByLabel('Domain name',{exact:true});await domain.focus();await domain.fill('draft.example.invalid');
    assert.equal(await domain.evaluate(el=>el.form.action),origin+'/services/10/domains');
    await follow(page,page.getByRole('link',{name:'Back to websites',exact:true}),origin+'/dashboard#websites');
    const email=page.getByRole('article').filter({has:page.getByRole('heading',{name:'First email service',exact:true})});
    await openServiceTools(email);
    await follow(page,email.getByRole('link',{name:'Manage mailboxes',exact:true}),origin+'/services/11#business-email');
    await page.locator('summary').filter({hasText:/^Review email setup/}).press('Enter');
    const progress=page.getByRole('progressbar',{name:'Launch checklist',exact:true});assert.equal(await progress.count(),1);
    for(const [id,address,access] of [[31,'info@first.example.invalid','Suspend'],[32,'billing@first.example.invalid','Reactivate']]) {
        const mailbox=page.getByRole('region',{name:address,exact:true});assert.equal(await mailbox.count(),1);
        await mailbox.getByRole('heading',{level:3,name:address,exact:true}).waitFor();
        const disclosures=mailbox.locator('details.site-mailbox-action');
        assert.equal(await disclosures.count(),3);
        assert.deepEqual(await disclosures.evaluateAll(elements=>elements.map(element=>element.open)),[false,false,false]);
        for(const disclosure of await disclosures.all()){
            const summary=disclosure.locator('summary');assert.ok((await summary.boundingBox()).height>=44);
            await summary.press('Enter');assert.equal(await disclosure.evaluate(element=>element.open),true);
        }
        const input=mailbox.getByLabel('New password',{exact:true});await input.focus();
        assert.equal(await input.getAttribute('aria-describedby'),'mailbox-address-'+id+' mailbox-password-hint-'+id);
        const cdp=await context.newCDPSession(page);const {root}=await cdp.send('DOM.getDocument');const {nodeId}=await cdp.send('DOM.querySelector',{nodeId:root.nodeId,selector:'#mailbox-password-'+id});const ax=await cdp.send('Accessibility.getPartialAXTree',{nodeId,fetchRelatives:false});
        assert.equal(ax.nodes[0].name.value,'New password');assert.equal(ax.nodes[0].description.value,address+' Use 10 to 72 bytes. Some characters use more than one byte.');await cdp.detach();
        for(const name of ['Update password for '+address,access+' mailbox '+address,'Save automatic reply for '+address]) {
            const action=mailbox.getByRole('button',{name,exact:true});await action.focus();
            assert.equal(await action.evaluate(el=>el===document.activeElement),true);assert.ok((await action.boundingBox()).height>=44);
            assert.equal(await action.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
            assert.equal(await action.evaluate(el=>el.matches(':focus-visible')),true);await readable(page);
            assert.equal(await action.evaluate(el=>el.form.method),'post');
            assert.equal(await action.evaluate(el=>el.form.querySelector('[name=_csrf]').value),'synthetic-navigation-token');
        }
        const responder=mailbox.getByLabel('Enable automatic reply',{exact:true});await responder.focus();await page.keyboard.press('Space');assert.equal(await responder.isChecked(),true);
    }
    await fits(page);await readable(page);
    if(process.env.CUSTOMER_SERVICE_SCREENSHOTS){mkdirSync(process.env.CUSTOMER_SERVICE_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.CUSTOMER_SERVICE_SCREENSHOTS,`email-${width}-${theme}.png`),fullPage:true});}
    await follow(page,page.getByRole('link',{name:'Back to email services',exact:true}),origin+'/dashboard#email');
});
for(const [width,theme,javascript] of [[390,'dark',false],[1440,'light',true]])test(`linked email shortcuts stay on the owned website at ${width}px`,async t=>{
    const {page}=await environment(t,{width,theme,javascript});await page.goto(origin+'/services/10#business-email');
    const actions=page.getByRole('group',{name:'Email actions for First email service',exact:true});
    assert.equal(await page.getByText('Foreign mail',{exact:true}).count(),0);
    assert.equal(await page.getByText('Other website mail',{exact:true}).count(),0);
    assert.equal(await actions.getByRole('link',{name:'Manage forwarders',exact:true}).getAttribute('href'),'/services/11#forwarders');
    await follow(page,actions.getByRole('link',{name:'Manage mailboxes',exact:true}),origin+'/services/11#business-email');
    await follow(page,page.getByRole('link',{name:'View linked email on the hosting site',exact:true}),origin+'/services/10#business-email');
    await follow(page,actions.getByRole('link',{name:'Manage forwarders',exact:true}),origin+'/services/11#forwarders');
    await page.goto(origin+'/services/13#business-email');
    const add=page.getByRole('link',{name:'Add business email for this website',exact:true});
    assert.equal(await add.getAttribute('href'),'/catalog?website=13');await fits(page);
    await page.goto(origin+'/services/14#business-email');
    assert.equal(await add.count(),0);
    await page.goto(origin+'/services/15#business-email');
    assert.equal(await page.getByRole('link',{name:'View linked email on the hosting site',exact:true}).count(),0);
});
for (const [width, theme, javascript] of [[320,'dark',false], [390,'light',true], [768,'dark',true], [1440,'light',false]]) {
    test(`mailbox allowance separates hosting, paid slots and forwarding at ${width}px`, async t => {
        const {page} = await environment(t, {width, theme, javascript});
        await page.goto(origin + '/services/10');
        const summary = page.locator('.site-service-summary');
        assert.match(await summary.innerText(), /Included mailboxes on the hosting plan\s+0/);
        const link = summary.getByRole('link', {name:'1 linked email service'});
        await follow(page, link, origin + '/services/10#business-email');
        const linked = page.locator('#business-email');
        assert.match(await linked.innerText(), /2 saved mailboxes\s+· 1 marked active/);
        assert.doesNotMatch(await linked.innerText(), /Foreign mail|Other website mail|83 saved|@/);
        await fits(page);
        await follow(page, linked.getByRole('link', {name:'Manage mailboxes'}), origin + '/services/11#business-email');

        const panel = page.getByRole('region', {name:'Inbox capacity'});
        assert.match(await panel.innerText(), /2 of 2 mailbox slots used/);
        assert.match(await panel.innerText(), /Suspended mailboxes still use a slot/);
        assert.match(await panel.innerText(), /2 saved forwarders/);
        assert.equal(await page.locator('#new-mailbox-name').count(), 0);
        await page.goto(origin + '/services/11?mail_terms_fixture=purchased&mailbox_search=billing&forwarder_search=sales#business-email');
        assert.match(await summary.innerText(), /1,024 MB per inbox/);
        assert.match(await panel.innerText(), /2 of 3 mailbox slots used/);
        assert.match(await panel.innerText(), /2 saved forwarders/);
        const meter = panel.getByRole('meter', {name:'Mailbox slots used'});
        assert.deepEqual(await meter.evaluate(el => [el.value, el.max]), [2, 3]);
        assert.equal(await page.locator('#new-mailbox-name').count(), 1);
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await fits(page);
        assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth));
    });
}

test('mailbox allowance explains a legacy record, an excess and the direct owner boundary', async t => {
    const {page} = await environment(t, {width:320, javascript:false});
    await page.goto(origin + '/services/13?mail_terms_fixture=legacy#business-email');
    assert.match(await page.locator('#business-email').innerText(), /Check your existing terms with support/);
    assert.equal(await page.getByRole('link', {name:'Add business email for this website'}).getAttribute('href'), '/catalog?website=13');
    await page.goto(origin + '/services/11?mail_terms_fixture=over#business-email');
    const panel = page.getByRole('region', {name:'Inbox capacity'});
    assert.match(await panel.innerText(), /More mailboxes are saved than the current limit/);
    assert.equal(await panel.getByRole('meter').count(), 0);
    assert.equal(await page.locator('#new-mailbox-name').count(), 0);
    await page.goto(origin + '/services/11?mail_terms_fixture=assisted#business-email');
    assert.equal(await panel.count(), 0);
    assert.equal(await page.locator('#new-mailbox-name').count(), 0);
    assert.match(await page.locator('#business-email').innerText(), /customer must sign in directly/);
});

for (const [width, javascript] of [[320, false], [1440, true]]) {
    test('unconfirmed inboxes retain the directory and a keyboard route to plan review at ' + width + 'px', async t => {
        const {page} = await environment(t, {width, theme:javascript ? 'light' : 'dark', javascript});
        const service = origin + '/services/11?inventory_fixture=owner&mail_terms_fixture=';
        const review = page.getByRole('region', {name:'Check your email plan'});
        for (const mode of ['review', 'review-assist']) {
            await page.goto(service + mode);
            assert.equal(await page.locator('.site-service-summary dd').nth(2).innerText(), 'Needs review');
            const link = page.getByRole('link', {name:'Check inbox count', exact:true});
            await link.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(service + mode + '#inbox-plan-review');
            assert.equal(await page.evaluate(() => document.activeElement.id), 'inbox-plan-review');
            assert.match(await review.innerText(), /2 saved mailboxes/);
            assert.match(await review.innerText(), /service #11/);
            assert.equal(await review.getByRole('link', {name:'Email SiteCritter support'}).count(), mode === 'review' ? 1 : 0);
            const invoices = review.getByRole('link', {name:'Review invoices', exact:true});
            assert.equal(await invoices.count(), mode === 'review' ? 1 : 0);
            if (mode === 'review') {
                assert.equal(await invoices.getAttribute('href'), '/dashboard?invoice_service=11#invoices');
                await page.keyboard.press('Tab');
                assert.equal(await invoices.evaluate(el => el === document.activeElement), true);
                assert.ok(await invoices.evaluate(el => el.getBoundingClientRect().height >= 44));
            }
            assert.equal(await page.getByRole('meter', {name:'Mailbox slots used'}).count(), 0);
            assert.equal(await page.locator('#new-mailbox-name, #new-mailbox-quota, [href*="download_email_inventory"]').count(), 0);
            assert.equal(await page.locator('#saved-mailboxes').count(), 1);
            assert.doesNotMatch(await page.locator('#business-email').innerText(), /of [09] mailbox slots|All mailbox slots are in use/);
            if (!javascript) await page.locator('html').evaluate(el => el.style.fontSize='200%');
            await fits(page);
        }
    });
}

test('linked email points directly to its owning website DNS and HTTPS by keyboard with no JavaScript',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    const service=origin+'/services/11', hosting=origin+'/services/10';
    const sections=page.getByRole('navigation',{name:'Service sections',exact:true});
    for(const [local,label,target,linkLabel] of [
        ['#dns-records','DNS records','#dns-records','View DNS records on the hosting service'],
        ['#ssl','SSL certificates','#ssl','View HTTPS certificates on the hosting service'],
    ]) {
        await page.goto(service);
        await follow(page,sections.getByRole('link',{name:label,exact:true}),service+local);
        const link=page.locator(local).getByRole('link',{name:linkLabel,exact:true});
        for(let index=0;index<12 && !(await link.evaluate(el=>el===document.activeElement));index++) await page.keyboard.press('Tab');
        assert.ok(await link.evaluate(el=>el===document.activeElement && el.getBoundingClientRect().height>=44
            && el.matches(':focus-visible')),'An obvious keyboard target appears inside the relevant section');
        await page.keyboard.press('Enter');
        await page.waitForURL(hosting+target);
        // URL commit can precede the browser's native fragment-focus update.
        // Read the actual focus without moving it, including with JS disabled.
        for(let attempt=0;attempt<40 && !(await page.locator(target).evaluate(el=>el===document.activeElement));attempt++) await new Promise(resolve=>setTimeout(resolve,50));
        assert.equal(await page.locator(target).evaluate(el=>el===document.activeElement),true);
        assert.equal(await page.getByRole('heading',{name:'First website',exact:true}).count(),1);
        assert.equal(await page.getByRole('link',{name:'Open builder',exact:true}).count(),0);
        assert.equal(await page.getByRole('link',{name:linkLabel,exact:true}).count(),0);
        await fits(page);
    }
    await page.goto(origin+'/services/15');
    assert.equal(await page.getByRole('link',{name:'View DNS records on the hosting service',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'View HTTPS certificates on the hosting service',exact:true}).count(),0);
});
test('mailbox access controls do not offer a status change until saved setup and hold rules permit it',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    for(const [mode,message] of [
        ['queued','Wait until the mailbox is provisioned'],
        ['failed','Access changes are unavailable until setup succeeds'],
        ['held','This mailbox cannot be activated while its email service is on hold'],
        ['missing','Wait until the mailbox is provisioned'],
    ]) {
        await page.goto(origin+'/services/11?mailbox_fixture='+mode+'#mailbox-address-31');
        const target=page.getByRole('region',{name:'info@first.example.invalid',exact:true});
        const neighbor=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
        assert.equal(await target.locator('form[action$="/status"]').count(),0);
        assert.equal(await neighbor.locator('form[action$="/status"] button').count(),1);
        assert.equal(await neighbor.getByRole('button',{name:'Reactivate mailbox billing@first.example.invalid',exact:true}).count(),0,'The action stays behind its deliberate disclosure.');
        assert.match(await target.textContent(),new RegExp(message));
        assert.doesNotMatch(await target.innerHTML(),/Synthetic mailbox provider failure|\/private\/mail\//);
        await fits(page);
    }
});
for(const width of [320,1440])test(`native mailbox context, large text and form targets at ${width}px`,async t=>{
    const {page}=await environment(t,{width,theme:'dark',javascript:false});await page.goto(origin+'/services/11');
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');await fits(page);await readable(page);
    const directory=page.getByRole('navigation',{name:'Mailbox directory'});
    assert.equal(await page.getByText('2 of 2 mailbox slots used',{exact:true}).count(),1);
    assert.equal(await directory.isVisible(),false);
    await page.locator('summary').filter({hasText:'Jump to a mailbox'}).press('Space');
    assert.equal(await directory.getByRole('link').count(),2);
    const shortcut=directory.getByRole('link',{name:'billing@first.example.invalid',exact:true});
    assert.ok((await shortcut.boundingBox()).height>=44);
    await fits(page);
    await follow(page,shortcut,origin+'/services/11#mailbox-address-32');
    assert.equal(await page.locator(':focus').getAttribute('id'),'mailbox-address-32');
    const mailbox=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    await mailbox.locator('details.site-mailbox-action > summary').filter({hasText:'Reactivate mailbox'}).press('Enter');
    const action=mailbox.getByRole('button',{name:'Reactivate mailbox billing@first.example.invalid',exact:true});await action.focus();assert.equal(await action.evaluate(el=>el===document.activeElement),true);
    await readable(page);
    assert.equal(await action.evaluate(el=>el.form.getAttribute('action')),'/services/11/mailboxes/32/status');
    assert.equal(await action.evaluate(el=>el.form.querySelector('[name=status]').value),'active');
    assert.equal(await page.locator('script[src*="settings-save"]').count(),0);assert.equal(await page.getByRole('main').count(),1);
    await page.getByRole('link',{name:'Back to email services',exact:true}).press('Enter');await page.waitForURL(origin+'/dashboard#email');await fits(page);
    await page.goto(origin+'/services/10');await page.locator('html').evaluate(el=>el.style.fontSize='200%');await fits(page);
    await page.goto(origin+'/services/12');await page.locator('html').evaluate(el=>el.style.fontSize='200%');await fits(page);
    assert.equal(await page.getByText('0 of 2 mailbox slots used',{exact:true}).count(),1);
    assert.equal(await page.locator('summary').filter({hasText:'Jump to a mailbox'}).count(),0);
    for(const selector of ['#new-mailbox-name','#new-mailbox-domain','#new-mailbox-display-name','#new-mailbox-password','#new-mailbox-quota']) {
        const field=page.locator(selector);await field.focus();assert.ok((await field.boundingBox()).height>=44);
        assert.equal(await field.evaluate(el=>el.form.action),origin+'/services/12/mailboxes');
    }
    assert.equal(await page.locator('#new-mailbox-password').getAttribute('aria-describedby'),'new-mailbox-password-hint');
    assert.match(await page.locator('#new-mailbox-password-hint').innerText(), /10 to 72 bytes/);
    const mailboxName = page.locator('#new-mailbox-name');
    assert.equal(await mailboxName.getAttribute('maxlength'), '64');
    assert.equal(await mailboxName.getAttribute('aria-describedby'), 'email-mailbox-name-format');
    assert.match(await page.locator('#email-mailbox-name-format').innerText(), /single periods, underscores or hyphens/);
    assert.equal(await page.locator('#new-forwarder-name').count(), 0);
    await page.emulateMedia({forcedColors:'active'});const create=page.getByRole('button',{name:'Create mailbox',exact:true});await create.focus();assert.equal(await create.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');await fits(page);
    await page.goto(origin+'/services/11?forwarder_pilot_fixture=1#forwarders');
    const forwarder = page.locator('#new-forwarder-name');
    assert.equal(await forwarder.getAttribute('maxlength'), '64');
    assert.equal(await forwarder.getAttribute('aria-describedby'), 'email-forwarder-name-format');
    assert.match(await page.locator('#email-forwarder-name-format').innerText(), /single periods, underscores or hyphens/);
});

for (const [width, theme] of [[320, 'dark'], [768, 'light'], [1200, 'dark']]) test(`mailbox management stays compact and preserves unsent edits at ${width}px`, async t => {
    const {page} = await environment(t, {width, theme, javascript:false});
    await page.goto(origin + '/services/11?mailbox_fixture=held#saved-mailboxes');
    const mailbox = page.getByRole('region', {name:'info@first.example.invalid', exact:true});
    assert.match(await mailbox.innerText(), /Email service hold on record/);
    assert.equal(await mailbox.locator('form[action$="/status"]').count(), 0);
    const actions = mailbox.locator('details.site-mailbox-action');
    assert.equal(await actions.count(), 2);
    assert.deepEqual(await actions.evaluateAll(elements => elements.map(element => element.open)), [false, false]);
    assert.equal(await mailbox.getByRole('button', {name:'Update password for info@first.example.invalid'}).count(), 0);
    if (process.env.CUSTOMER_MAILBOX_SCREENSHOTS) {
        mkdirSync(process.env.CUSTOMER_MAILBOX_SCREENSHOTS, {recursive:true});
        await page.screenshot({path:resolve(process.env.CUSTOMER_MAILBOX_SCREENSHOTS, `mailboxes-compact-${width}-${theme}.png`), fullPage:true});
    }
    const passwordSummary = actions.nth(0).locator('summary');
    await passwordSummary.focus();
    assert.equal(await passwordSummary.evaluate(element => getComputedStyle(element).outlineStyle), 'solid');
    await passwordSummary.press('Enter');
    const password = mailbox.getByLabel('New password', {exact:true});
    await password.fill('unsent-local-password');
    await actions.nth(1).locator('summary').press('Enter');
    assert.equal(await password.inputValue(), 'unsent-local-password');
    assert.equal(await mailbox.getByRole('button', {name:'Save automatic reply for info@first.example.invalid'}).isVisible(), true);
    if (width === 320) await page.locator('html').evaluate(element => element.style.fontSize = '200%');
    await fits(page);
});

test('email setup shows saved mailbox preparation or failure without suggesting a duplicate',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    for(const [id,state,link,copy] of [
        [20,'Waiting','Check mailbox status','still being prepared'],
        [21,'Blocked','Review mailboxes','Mailbox setup needs attention'],
    ]) {
        await page.goto(origin+'/services/'+id+'#email-setup');
        const checklist=page.locator('#email-setup');
        const step=checklist.locator('.border.rounded').filter({hasText:'Create your first mailbox'});
        assert.match(await step.textContent(),new RegExp(copy));
        assert.equal(await step.getByText(state,{exact:true}).count(),1);
        assert.equal(await checklist.getByRole('link',{name:'Create mailbox',exact:true}).count(),0);
        await follow(page,step.getByRole('link',{name:link,exact:true}),origin+'/services/'+id+'#business-email');
        assert.equal(await page.locator('#business-email').evaluate(el=>el===document.activeElement),true);
        await fits(page);
    }
});
test('email setup shows forwarding state and does not offer new setup or resume during a hosting hold',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    for(const state of ['held','paused','enabled']) {
        await page.goto(origin+'/services/11?onboarding_mail_fixture='+state+'#email-setup');
        const checklist=page.locator('#email-setup');
        const forwarding=checklist.locator('.border.rounded').filter({hasText:'Optional: add forwarders'});
        const mailbox=checklist.locator('.border.rounded').filter({hasText:'Create your first mailbox'});
        assert.equal(await checklist.isVisible(),true);
        if(state==='held') {
            assert.match(await mailbox.innerText(),/setup is paused until the linked hosting hold is cleared/);
            assert.match(await forwarding.innerText(),/inactive or on hold/);
            assert.equal(await page.locator('form[action="/services/11/mailboxes"]').count(),0);
            assert.equal(await page.locator('form[action="/services/11/forwarders"]').count(),0);
            assert.equal(await page.getByRole('button',{name:/^Resume forwarding for/}).count(),0);
            assert.match(await page.locator('#forwarders').innerText(),/Forwarder creation is paused/);
        } else if(state==='paused') {
            assert.match(await forwarding.innerText(),/A forwarding rule is paused/);
            const review=forwarding.getByRole('link',{name:'Review saved forwarders',exact:true});
            await review.focus();
            assert.equal(await review.getAttribute('href'),'/services/11#forwarders');
            assert.ok(await review.evaluate(el=>el===document.activeElement));
        } else {
            assert.match(await forwarding.innerText(),/enabled on record. Delivery has not been checked/);
        }
        await fits(page);
    }
});
test('domain card distinguishes the previous DNS check from the next action',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/10#ssl');
    await follow(page,page.locator('#ssl').getByRole('link',{name:'Review this domain’s DNS'}),origin+'/services/10#connected-domain-21');
    const domain=page.getByRole('region',{name:'first.example.invalid',exact:true});
    assert.equal(await domain.locator('time[datetime="2026-12-01T15:25:00Z"]').textContent(), '2026-12-01 15:25:00 UTC');
    assert.equal(await domain.getByText('Expected nameservers: ns1.example.invalid. Observed: ns1.old.example.invalid.',{exact:true}).count(),1);
    assert.match(await domain.getByRole('status').innerText(),/^DNS check queued/);
    const button=domain.getByRole('button',{name:'Run delegation check'});
    assert.ok((await button.boundingBox()).height>=44);
    assert.equal(await button.evaluate(el=>el.form.getAttribute('action')),'/services/10/domains/21/verify');
    await follow(page,domain.getByRole('link',{name:'Compare expected nameservers'}),origin+'/services/10#site-dns-nameservers');
    assert.equal(await page.locator(':target').getAttribute('id'),'site-dns-nameservers');
    await fits(page);
    await page.goto(origin+'/services/17#connected-domain-22');
    const additional=page.getByRole('region',{name:'second.example.invalid',exact:true});
    assert.equal(await additional.getByText('No usable check time recorded',{exact:true}).count(),1);
    assert.equal(await additional.getByRole('button',{name:'Run delegation check'}).count(),0);
    await page.goto(origin+'/services/11#domains');
    assert.equal(await page.getByText('Last recorded DNS check:',{exact:false}).count(),0);
});

test('mailbox and forwarder domains echo the current choice independently on a narrow phone', async t => {
    const {page} = await environment(t, {width:320, theme:'dark'});
    const fields = ['new-mailbox-domain', 'new-forwarder-domain'];
    for (const mode of ['primary', 'two-primaries']) {
        await page.goto(origin + '/services/12?forwarder_pilot_fixture=1&domain_fixture=' + mode);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        const names = page.locator('[data-mail-domain-name]');
        const initial = mode === 'primary' ? 'first.example.invalid (primary)' : '';
        assert.equal(await names.count(), 2);
        for (const name of await names.all()) {
            assert.equal(await name.isVisible(), initial !== '');
            assert.equal((await name.textContent()).trim(), initial);
        }
        for (const [index, field] of fields.entries()) {
            const select = page.locator('#' + field);
            await select.selectOption('22');
            assert.equal(await select.inputValue(), '22');
            assert.equal(await names.nth(index).innerText(), 'second.example.invalid');
            if (!index) assert.equal((await names.last().textContent()).trim(), initial);
        }
        await fits(page);
    }
});

test('mailbox and forwarder forms use the saved primary domain, not the most recently attached one',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    for(const mode of ['primary','no-primary','two-primaries']){
        await page.goto(origin+'/services/12?forwarder_pilot_fixture=1&domain_fixture='+mode+'#business-email');
        for(const [field,path] of [['new-mailbox-domain','mailboxes'],['new-forwarder-domain','forwarders']]){
            const select=page.locator('#'+field);
            assert.equal(await select.getAttribute('name'),'domain_id');
            assert.notEqual(await select.getAttribute('required'),null);
            assert.equal(await select.inputValue(),mode==='primary'?'21':'');
            assert.equal(await select.locator('option:checked').textContent(),mode==='primary'?'first.example.invalid (primary)':'Choose a domain');
            assert.equal(await select.evaluate(el=>el.form.action),origin+'/services/12/'+path);
            await select.selectOption('22');
            assert.equal(await select.inputValue(),'22');
        }
        await fits(page);
    }
});
test('SSL panel leads to the missing or unverified primary domain without submitting at 390px',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    for(const [id,message,label,target] of [
        [16,'Connect a primary domain before requesting a certificate.','Connect a domain','#primary-domain'],
        [10,'The latest check did not confirm the expected nameservers. Check DNS before requesting a certificate.','Review this domain’s DNS','#connected-domain-21'],
    ]){
        const service=origin+'/services/'+id;await page.goto(service+'#ssl');
        const ssl=page.locator('#ssl');
        assert.equal(await ssl.getByText(message,{exact:true}).count(),1);
        assert.equal(await ssl.locator('form[action$="/ssl/request"]').count(),0);
        const guidance=ssl.getByRole('link',{name:label,exact:true});
        // Fragment navigation reveals the native HTTPS disclosure asynchronously.
        // A keyboard press itself does not wait for its target to become visible.
        await guidance.waitFor({state:'visible'});
        await follow(page,guidance,service+target);
        assert.equal(await page.locator(':target').getAttribute('id'),target.slice(1));
        await fits(page);
    }
});
test('SSL request controls stay off after a saved DNS failure at 390px',async t=>{
    const {page}=await environment(t,{width:390,theme:'light',javascript:false});
    await page.goto(origin+'/services/17?ssl_fixture=failed-delegation#ssl');
    const ssl=page.locator('#ssl');
    const review=ssl.getByRole('link',{name:'Review this domain’s DNS',exact:true});
    await review.waitFor({state:'visible'});
    assert.match(await ssl.innerText(),/latest check did not confirm the expected nameservers/);
    assert.equal(await page.locator('form[action$="/ssl/request"]').count(),0);
    assert.equal(await review.getAttribute('href'),'/services/17#connected-domain-21');
    await follow(page,review,origin+'/services/17#connected-domain-21');
    assert.equal(await page.locator(':target').getAttribute('id'),'connected-domain-21');
    await fits(page);
});

test('a failed DNS check can be retried without reopening certificate actions',async t=>{
    const {page}=await environment(t,{width:320,theme:'light',javascript:false});
    const service=origin+'/services/17';
    await page.goto(service+'?ssl_fixture=failed-delegation#connected-domain-21');
    const first=page.getByRole('region',{name:'first.example.invalid',exact:true});
    const second=page.getByRole('region',{name:'second.example.invalid',exact:true});
    const retry=first.getByRole('button',{name:'Run delegation check',exact:true});
    assert.equal(await retry.count(),1);
    assert.match(await first.innerText(),/The last DNS check did not confirm the expected nameservers/);
    assert.equal(await first.locator('.status-pill').textContent(),'DNS needs review');
    assert.equal(await second.locator('.status-pill').textContent(),'DNS ready on record');
    assert.equal(await retry.evaluate(el=>el.form.getAttribute('action')),'/services/17/domains/21/verify');
    assert.equal(await retry.evaluate(el=>el.form.getAttribute('method')),'post');
    assert.equal(await first.locator('form[action$="/verify"] input[name="_csrf"]').count(),1);
    assert.equal(await first.getByRole('button',{name:'Request SSL',exact:true}).count(),0);
    assert.equal(await second.getByRole('button',{name:'Run delegation check',exact:true}).count(),0);
    await retry.focus();
    assert.ok((await retry.boundingBox()).height>=44);
    await fits(page);
    await page.goto(service+'#connected-domain-21');
    assert.equal(await retry.count(),0);
    assert.equal(await first.locator('.status-pill').textContent(),'DNS ready on record');
    assert.equal(await first.getByRole('button',{name:'Request SSL',exact:true}).count(),1);
});

test('connected domains show only usable saved DNS check times',async t=>{
    const {page}=await environment(t,{width:320,theme:'light',javascript:false});
    const service=origin+'/services/17';
    const first=page.getByRole('region',{name:'first.example.invalid',exact:true});
    const second=page.getByRole('region',{name:'second.example.invalid',exact:true});
    await page.goto(service+'#connected-domain-21');
    const recorded=first.locator('time[datetime="2026-12-01T15:25:00Z"]');
    assert.equal(await recorded.textContent({timeout:5000}),'2026-12-01 15:25:00 UTC');
    assert.match(await second.innerText(),/No usable check time recorded/);
    await page.goto(service+'?ssl_fixture=offset-delegation-time#connected-domain-21');
    assert.equal(await recorded.textContent({timeout:5000}),'2026-12-01 15:25:00 UTC');
    await page.goto(service+'?ssl_fixture=unusable-delegation-times#connected-domain-21');
    for (const domain of [first,second]) {
        assert.match(await domain.innerText(),/No usable check time recorded/);
        assert.doesNotMatch(await domain.innerText(),/2099-12-01|2026-02-31/);
    }
    assert.equal(await first.getByRole('button',{name:'Run delegation check',exact:true}).count(),0);
    assert.equal(await first.getByRole('button',{name:'Request SSL',exact:true}).count(),1);
    await fits(page);
});

test('SSL forms bind the ready primary domain and do not duplicate a listed request',async t=>{
    const {page}=await environment(t,{width:390,theme:'light',javascript:false});
    for(const [id,message] of [
        [17,null],[18,'A certificate request is already pending for this domain.'],[19,'A certificate is listed as active for this domain.'],
    ]){
        await page.goto(origin+'/services/'+id+'#ssl');
        const ssl=page.locator('#ssl');
        assert.equal(await ssl.getByText('first.example.invalid',{exact:true}).first().isVisible(),true);
        const primaryForm=ssl.locator('form[action$="/ssl/request"]');
        const domainForms=page.locator('#domains form[action$="/ssl/request"]');
        assert.equal(await primaryForm.count(),message===null?1:0);
        assert.equal(await domainForms.count(),message===null?1:0);
        if(message===null){
            assert.equal(await primaryForm.locator('[name=domain_id]').inputValue(),'21');
            assert.equal(await domainForms.locator('[name=domain_id]').inputValue(),'21');
        } else { assert.equal(await ssl.getByText(message,{exact:true}).count(),1); }
        await fits(page);
    }
});

test('the Dashboard offers business email plans only to eligible owners with an empty Email section',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    const section=page.getByRole('region',{name:'Your email services',exact:true});
    const link=section.getByRole('link',{name:'Browse business email plans',exact:true});
    await page.goto(origin+'/dashboard?email_catalog_fixture=eligible#email');
    assert.equal(await link.getAttribute('href'),'/catalog#catalog-email_service');
    await link.focus();
    assert.equal(await link.and(page.locator(':focus')).count(),1);
    await fits(page);
    for(const fixture of ['no-parent','support','missing','filtered&service_search=no-such-service']){
        await page.goto(origin+'/dashboard?email_catalog_fixture='+fixture+'#email');
        assert.equal(await section.isVisible(),true);
        assert.equal(await link.count(),0);
    }
});

test('only a directly owned empty Websites section links to website plans', async t => {
    const {page} = await environment(t, {width:320,javascript:false});
    const section = page.getByRole('region', {name:'Your websites',exact:true});
    const link = section.getByRole('link', {name:'Choose a website plan',exact:true});

    await page.goto(origin+'/dashboard?empty_websites_fixture=owner#websites');
    assert.equal(await section.getByText('No website hosting yet.',{exact:true}).isVisible(),true);
    assert.equal(await link.getAttribute('href'),'/catalog?category=websites&from=dashboard');
    await link.focus();
    assert.equal(await link.and(page.locator(':focus')).count(),1);
    await fits(page);

    await page.goto(origin+'/dashboard?website_status=attention&service_search=no-such-site#websites');
    assert.equal(await section.getByText('No websites match this status and search.',{exact:true}).isVisible(),true);
    assert.equal(await link.count(),0);

    await page.goto(origin+'/dashboard?empty_websites_fixture=support#websites');
    assert.equal(await section.isVisible(),true);
    assert.equal(await link.count(),0);
});

for (const [width, theme, javascript] of [[320,'dark',false],[1440,'light',true]]) {
    test('Assistance review finds flagged email and other services without widening access at '+width+'px', async t => {
        const {page}=await environment(t,{width,theme,javascript});
        const region=page.getByRole('region',{name:/Other services needing review/});
        await page.goto(origin+'/dashboard?assistance_review_fixture=read-only');
        assert.equal(await region.isVisible(),true);
        assert.equal(await region.getByRole('link').count(),3);
        for(const [id,name,status] of [[31,'Business email needs review','Needs attention'],[32,'Paused email','Access paused'],[35,'Domain <script>','On hold']]){
            const link=region.getByRole('link',{name:new RegExp(name.replace(/[.*+?^$${}()|[\]\\]/g,'\\$&'))});
            assert.equal(await link.getAttribute('href'),'#dashboard-service-'+id);
            assert.match(await link.innerText(),new RegExp(status));
            assert.ok((await link.boundingBox()).height>=44,'Each review destination remains a full-size target');
            assert.equal(await page.locator('#dashboard-service-'+id).count(),1);
            assert.equal(await page.locator('a[href="/services/'+id+'"]').count(),0);
            assert.ok(await page.locator('a[href="/support/services/'+id+'"]').count()>0);
        }
        assert.doesNotMatch(await region.innerText(),/Ready email|Queued email|Private operations note/);
        assert.equal(await region.locator('script').count(),0);
        assert.equal(await page.locator('body').getByText('Private operations note is not part of the review').count(),0);
        await fits(page);
        if(process.env.ASSISTANCE_REVIEW_SCREENSHOT_DIR){
            mkdirSync(process.env.ASSISTANCE_REVIEW_SCREENSHOT_DIR,{recursive:true});
            await page.screenshot({path:resolve(process.env.ASSISTANCE_REVIEW_SCREENSHOT_DIR,'read-only-'+width+'.jpg'),type:'jpeg',quality:80});
        }
        await page.evaluate(()=>document.documentElement.style.setProperty('font-size','200%','important'));
        await fits(page);
        await page.goto(origin+'/dashboard?assistance_review_fixture=full&service_search=Website');
        assert.equal(await region.getByRole('link',{name:/Business email needs review/}).getAttribute('href'),'/dashboard#dashboard-service-31');
        assert.equal(await page.locator('#dashboard-service-31').count(),0);
        assert.equal(await region.getByRole('link').count(),3);
        await fits(page);
        await page.goto(origin+'/dashboard?assistance_review_fixture=full');
        if(process.env.ASSISTANCE_REVIEW_SCREENSHOT_DIR){
            await page.screenshot({path:resolve(process.env.ASSISTANCE_REVIEW_SCREENSHOT_DIR,'full-'+width+'.jpg'),type:'jpeg',quality:80});
        }
        const first=region.getByRole('link',{name:/Business email needs review/});
        await first.focus(); await page.keyboard.press('Enter');
        await page.waitForURL(url=>url.hash==='#dashboard-service-31');
        assert.ok(await page.locator('#dashboard-service-31').isVisible());
        await fits(page);
        await page.goto(origin+'/dashboard?assistance_review_fixture=read-only&assistance_review_more=1');
        assert.equal(await region.getByRole('link').count(),3);
        const more=region.locator('summary');
        assert.equal(await more.innerText(),'View 3 more services');
        assert.equal(await region.locator('details').evaluate(el=>el.open),false);
        assert.equal(await region.locator('details a').count(),3);
        assert.equal(await region.locator('details a').first().isVisible(),false);
        assert.ok((await more.boundingBox()).height>=44);
        await more.focus(); await page.keyboard.press('Enter');
        assert.equal(await region.getByRole('link').count(),6);
        const last=region.getByRole('link',{name:/More paused service 38/});
        assert.equal(await last.getAttribute('href'),'#dashboard-service-38');
        await last.focus(); await page.keyboard.press('Enter');
        await page.waitForURL(url=>url.hash==='#dashboard-service-38');
        assert.ok(await page.locator('#dashboard-service-38').isVisible());
        await fits(page);
    });
}

test('customer dashboard searches saved names and domains and can clear the search without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/dashboard');
    const search=page.getByRole('search',{name:'Find a service'});
    const input=search.getByRole('searchbox',{name:'Find by service name or connected domain'});
    const submit=search.getByRole('button',{name:'Search',exact:true});
    const searchBy=async (term, submitWith)=>{
        await input.fill(term);
        await Promise.all([
            page.waitForURL(url=>url.origin===origin && url.pathname==='/dashboard'
                && url.searchParams.get('service_search')===term && url.hash==='#services',{waitUntil:'commit'}),
            submitWith.press('Enter'),
        ]);
        // A committed URL can precede Chromium's native fragment focus.
        // Wait for the browser to finish moving focus before the next control takes it.
        await page.locator('#services:focus').waitFor();
        assert.equal(await input.inputValue(),term);
    };
    await searchBy('#10',input);
    const result = page.getByRole('article',{name:'First website'});
    assert.match(await result.innerText(), /Service #10/);
    assert.equal(await page.getByRole('article',{name:'First email service'}).count(),0);
    await searchBy('#1',submit);
    assert.equal(await page.getByText('0 matching services',{exact:true}).count(),1);
    await searchBy('FIRST.EXAMPLE.INVALID',input);
    assert.equal(await page.getByText('1 matching service',{exact:true}).count(),1);
    assert.equal(await page.getByRole('region',{name:'Your websites'}).getByRole('article',{name:'First website'}).count(),1);
    assert.equal(await page.getByRole('region',{name:'Your domains'}).getByText('first.example.invalid',{exact:true}).count(),1);
    assert.equal(await page.getByRole('article',{name:'First email service'}).count(),0);
    await fits(page);
    await searchBy('email service',submit);
    assert.equal(await page.getByRole('article',{name:'First email service'}).count(),1);
    assert.equal(await page.getByText('No matching websites to show connected domains for.',{exact:true}).count(),1);
    await searchBy('<not a service>',submit);
    assert.equal(await page.getByText('0 matching services',{exact:true}).count(),1);
    const clear=search.getByRole('link',{name:'Clear search'});
    assert.equal(await clear.getAttribute('href'),'/dashboard#services');
    await Promise.all([
        page.waitForURL(url=>url.origin===origin && url.pathname==='/dashboard' && url.search==='' && url.hash==='#services',{waitUntil:'commit'}),
        clear.press('Enter'),
    ]);
    await page.locator('#services:focus').waitFor();
    assert.equal(await input.inputValue(),'');
    assert.equal(await page.getByRole('article',{name:'First email service'}).count(),1);
});

test('dashboard status takes owners straight to matching websites and keeps invoice search intact',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,websiteStates:true});
    await page.goto(origin+'/dashboard?service_search=first&invoice_search=44');
    assert.equal(await page.getByRole('link',{name:'Switch website',exact:true}).getAttribute('href'),'/websites');
    const direct=page.getByRole('link',{name:'Show the website that needs attention',exact:true});
    await follow(page,direct,origin+'/dashboard?invoice_search=44&website_status=attention#websites');
    const status=page.getByRole('navigation',{name:'Website status',exact:true});
    const websites=page.getByRole('region',{name:'Your websites',exact:true});
    assert.equal(await status.getByRole('link',{name:'Needs attention',exact:true}).getAttribute('aria-current'),'true');
    assert.equal(await websites.getByRole('article',{name:'Paused website',exact:true}).count(),1);
    assert.equal(await websites.getByRole('article',{name:'First website',exact:true}).count(),0);
    assert.equal(await page.getByRole('article',{name:'First email service',exact:true}).count(),1);
    assert.equal(await page.getByLabel('Find by invoice number or billed service').inputValue(),'44');
    const search=page.getByRole('search',{name:'Find a service'});
    await search.getByRole('searchbox').fill('first');
    await Promise.all([
        page.waitForURL(url=>url.searchParams.get('website_status')==='attention'&&url.searchParams.get('service_search')==='first'&&url.hash==='#services'),
        search.getByRole('button',{name:'Search',exact:true}).press('Enter'),
    ]);
    assert.equal(await websites.getByText('No websites match this status and search.',{exact:true}).count(),1);
    await Promise.all([
        page.waitForURL(url=>url.origin===origin&&url.pathname==='/dashboard'
            && !url.searchParams.has('service_search')&&url.searchParams.get('website_status')==='attention'
            &&url.searchParams.get('invoice_search')==='44',{waitUntil:'domcontentloaded'}),
        search.getByRole('link',{name:'Clear search',exact:true}).press('Enter'),
    ]);
    await websites.getByRole('article',{name:'Paused website',exact:true}).waitFor();
    const setup=status.getByRole('link',{name:'In setup',exact:true});
    const setupTarget=origin+'/dashboard?invoice_search=44&website_status=setup#websites';
    assert.equal(new URL(await setup.getAttribute('href'), origin).href,setupTarget);
    // Exercise the document navigation directly. The parent workflow still
    // uses real keyboard activation for its entry link, filter form and reset.
    await Promise.all([page.waitForURL(setupTarget,{waitUntil:'commit'}),setup.evaluate(link=>link.click())]);
    await websites.getByRole('article',{name:'New website',exact:true}).waitFor();
    assert.equal(await status.getByRole('link',{name:'In setup',exact:true}).getAttribute('aria-current'),'true');
    const all = status.getByRole('link',{name:'All websites',exact:true});
    const allTarget=origin+'/dashboard?invoice_search=44#websites';
    assert.equal(new URL(await all.getAttribute('href'),origin).href,allTarget);
    await Promise.all([page.waitForURL(allTarget,{waitUntil:'commit'}),all.evaluate(link=>link.click())]);
    await all.and(page.locator('[aria-current="true"]')).waitFor({state:'visible'});
    await websites.getByRole('article',{name:'First website',exact:true}).waitFor();
    assert.equal(await websites.getByRole('article').count(),3);
    await fits(page);
});

test('domain setup separates registrar errors from DNS and HTTPS without exposing provider diagnostics',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    await page.goto(origin+'/services/10#domains');
    const domain=page.getByRole('region',{name:'first.example.invalid',exact:true});
    assert.match(await domain.textContent(),/The last registrar update did not complete/);
    assert.match(await domain.textContent(),/Before repeating a registration or renewal, contact SiteCritter support with this domain name/);
    assert.doesNotMatch(await page.locator('main').textContent(),/Synthetic registrar provider failure|provider-state[.]log/);
    assert.match(await domain.textContent(),/Expected nameservers: ns1.example.invalid[.] Observed: ns1.old.example.invalid/);
    assert.match(await domain.textContent(),/separate from the saved DNS result/);
    assert.equal(await domain.getByRole('button',{name:'Run delegation check',exact:true}).count(),1);
    assert.equal(await domain.getByRole('button',{name:'Renew',exact:true}).count(),0,'External registrations are not renewable here');
    await fits(page);
});
test('certificate errors use safe guidance and the exact connected domain without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/17#ssl');
    const ssl=page.locator('#ssl');
    assert.equal(await ssl.getByRole('heading',{name:'first.example.invalid',exact:true}).count(),1);
    assert.equal(await ssl.getByText('This certificate request did not complete.',{exact:true}).count(),1);
    assert.match(await ssl.innerText(),/certificate #41/);
    assert.doesNotMatch(await ssl.innerHTML(),/backend-state\.log|Synthetic certificate provider failure/);
    const domain=ssl.getByRole('link',{name:'Review DNS for first.example.invalid',exact:true});
    assert.equal(await domain.getAttribute('href'),'/services/17#connected-domain-21');
    assert.equal(await ssl.getByRole('link',{name:'Review DNS for second.example.invalid',exact:true}).count(),0);
    assert.ok((await domain.boundingBox()).height>=44);
    await fits(page);
    await follow(page,domain,origin+'/services/17#connected-domain-21');
    assert.equal(await page.locator(':focus').getAttribute('id'),'connected-domain-21');
});

test('DNS review links clear a connected-domain search that hides their target',async t=>{
    const {page}=await environment(t,{width:390,javascript:false});
    await page.goto(origin+'/services/17?domain_search=nope#ssl');
    assert.equal(await page.locator('#connected-domain-21').count(),0);
    const domain=page.locator('#ssl').getByRole('link',{name:'Review DNS for first.example.invalid',exact:true});
    assert.equal(await domain.getAttribute('href'),'/services/17#connected-domain-21');
    await follow(page,domain,origin+'/services/17#connected-domain-21');
    assert.equal(await page.locator('#connected-domain-21').count(),1);
    await page.goto(origin+'/services/10?domain_search=nope#ssl');
    const primary=page.locator('#ssl').getByRole('link',{name:'Review this domain’s DNS'});
    if(await primary.count()) {
        assert.match(await primary.getAttribute('href'),/^\/services\/10#connected-domain-\d+$/);
    }
});

test('primary HTTPS request keeps the exact hostname and refuses an ambiguous primary selection',async t=>{
    const {page}=await environment(t,{width:390,javascript:false});
    await page.goto(origin+'/services/17#ssl');
    const ssl=page.locator('#ssl');
    const action=ssl.locator('form[action="/services/17/ssl/request"]');
    assert.equal(await action.count(),1);
    assert.equal(await action.locator('input[name=domain_id]').getAttribute('value'),'21');
    assert.equal(await action.locator('input[name=certificate_scope]').getAttribute('value'),'primary');
    await page.goto(origin+'/services/17?ssl_fixture=ambiguous#ssl');
    assert.match(await ssl.innerText(),/More than one domain is marked primary/);
    assert.equal(await ssl.getByRole('link',{name:'Review connected domains',exact:true}).getAttribute('href'),'/services/17#domains');
    assert.equal(await action.count(),0);
    assert.equal(await page.locator('#connected-domain-21 form[action$="/ssl/request"] input[name=domain_id]').getAttribute('value'),'21');
    await fits(page);
});

test('linked email and recorded active certificates do not imply live HTTPS',async t=>{
    const {page}=await environment(t,{width:1280,javascript:false});
    await page.goto(origin+'/services/11#ssl');
    let ssl=page.locator('#ssl');
    assert.equal(await ssl.getByRole('link',{name:'Review DNS for first.example.invalid',exact:true}).count(),0);
    assert.equal(await ssl.getByRole('link',{name:'View HTTPS certificates on the hosting service',exact:true}).count(),1);
    await page.goto(origin+'/services/19#ssl');
    ssl=page.locator('#ssl');
    assert.match(await ssl.innerText(),/A certificate is listed as active/);
    assert.match(await ssl.innerText(),/This record does not verify live HTTPS/);
    assert.doesNotMatch(await ssl.innerHTML(),/Synthetic renewal worker diagnostic/);
    await fits(page);
});

test('primary HTTPS heading does not treat expired or former-host certificates as current',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    for(const [kind,label,expected] of [
        ['expired-primary','Saved certificate expired','Expired on record'],
        ['former-primary','Certificate hostname differs','Different hostname'],
        ['missing-hostname','Certificate hostname unavailable','Hostname unavailable'],
        ['unknown-date','Certificate dates need review','Expiry unknown'],
    ]){
        // Open the disclosure by keyboard instead of starting a second
        // fragment navigation which could still move focus after the load.
        await page.goto(origin+'/services/19?ssl_fixture='+kind);
        const ssl=page.locator('#ssl');
        const disclosure=ssl.locator('..');
        const summary=disclosure.locator(':scope > summary');
        assert.equal(await summary.locator('.site-task-evidence').innerText(),label);
        await summary.press('Enter');
        const review=ssl.getByRole('link',{name:'Review saved certificate',exact:true});
        await review.waitFor({state:'visible'});
        assert.equal(await disclosure.getAttribute('open'),'');
        assert.equal(await review.getAttribute('href'),'#saved-certificate-41');
        await review.focus();
        assert.ok(await review.evaluate(el=>el===document.activeElement));
        await Promise.all([
            page.waitForURL(origin+'/services/19?ssl_fixture='+kind+'#saved-certificate-41',{waitUntil:'commit'}),
            page.keyboard.press('Enter'),
        ]);
        const record=page.locator('#saved-certificate-41');
        await record.getByText(expected,{exact:true}).waitFor();
        await page.waitForFunction(()=>document.activeElement?.id==='saved-certificate-41');
        assert.doesNotMatch(await ssl.innerText(),/A certificate is listed as active|Synthetic renewal worker diagnostic/);
        assert.equal(await ssl.locator('form[action$="/ssl/request"]').count(),0);
        await fits(page);
    }
});

for (const [width,theme,javascript] of [[320,'dark',false],[1440,'light',true]]) {
    test('customer certificate records identify only matched saved expiry approaching at '+width+'px',async t=>{
        const {page}=await environment(t,{width,theme,javascript});
        const record=page.locator('#saved-certificate-41');
        await page.goto(origin+'/services/19?ssl_fixture=near-expiry#ssl');
        const review=record.getByRole('region',{name:'Recorded expiry review',exact:true});
        assert.ok(await review.isVisible());
        assert.match(await review.innerText(),/Within 6 days of the saved expiry/);
        assert.match(await review.innerText(),/does not verify live HTTPS or confirm that renewal is scheduled/);
        assert.equal(await record.getByText('Recorded active',{exact:true}).count(),1);
        const dns=record.getByRole('link',{name:'Review DNS for first.example.invalid',exact:true});
        assert.equal(await dns.getAttribute('href'),'/services/19#connected-domain-21');
        assert.ok((await dns.boundingBox()).height>=44);
        await assertContrast(page,'#saved-certificate-41 [aria-label="Recorded expiry review"] strong,#saved-certificate-41 [aria-label="Recorded expiry review"] p',2);
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        await fits(page);
        for(const kind of ['far-expiry','former-near-expiry','expired-primary','unknown-date']){
            await page.goto(origin+'/services/19?ssl_fixture='+kind+'#ssl');
            assert.equal(await review.count(),0);
        }
    });
}

for(const [width,theme,javascript] of [[390,'dark',false],[1280,'light',true]])test('saved DNS type filter keeps values and service context at '+width+'px',async t=>{
    const {page}=await environment(t,{width,theme,javascript});
    await page.goto(origin+'/services/10#dns-records');
    const dns=page.locator('#dns-records');
    const type=dns.getByLabel('DNS record type',{exact:true});
    assert.deepEqual(await type.locator('option').allTextContents(),['All saved types','MX','TXT']);
    await type.selectOption('TXT');
    const apply=dns.getByRole('button',{name:'Filter records',exact:true});
    await page.keyboard.press('Tab');await apply.focus();
    assert.equal(await apply.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
    assert.ok((await apply.boundingBox()).height>=44);
    await apply.press('Enter');
    await page.waitForURL(origin+'/services/10?dns_type=TXT&dns_host=#dns-records');
    assert.equal(await type.inputValue(),'TXT');
    const rows=dns.getByRole('list',{name:'Saved DNS records'}).getByRole('listitem');
    assert.equal(await rows.count(),1);
    assert.equal(await rows.locator('dd code').nth(1).textContent(),'v=DKIM1;  p='+'a'.repeat(210)+'<fixture>');
    await dns.getByText('Showing 1 of 2 saved records.',{exact:true}).waitFor();
    const jsonDownload=dns.getByRole('link',{name:'Download shown DNS records (.json)',exact:true});
    assert.equal(await jsonDownload.getAttribute('href'),'/services/10?download_dns=1&dns_type=TXT&dns_format=json');
    assert.ok((await jsonDownload.boundingBox()).height>=44);
    await fits(page);
    await dns.getByRole('link',{name:'Show all saved records',exact:true}).press('Enter');
    await page.waitForURL(origin+'/services/10#dns-records');
    assert.equal(await rows.count(),2);
    await page.goto(origin+'/services/11?dns_type=MX#dns-records');
    assert.equal(await rows.count(),1);
    assert.equal(await rows.locator('dd').last().textContent(),'0');
    assert.match(await dns.getByRole('form',{name:'Filter saved DNS records'}).getAttribute('action'),/^\/services\/11#dns-records$/);
    await page.goto(origin+'/services/10?dns_type[]=MX#dns-records');
    await dns.getByRole('alert').filter({hasText:'Showing all saved records'}).waitFor();
    assert.equal(await rows.count(),2);
    await fits(page);
});
test('saved DNS copy copies the exact filtered value and offers a keyboard fallback',async t=>{
    const {page,context}=await environment(t,{width:390});
    await context.grantPermissions(['clipboard-read','clipboard-write'],{origin});
    await page.goto(origin+'/services/10?dns_type=TXT&dns_host=selector#dns-records');
    const dns=page.getByRole('list',{name:'Saved DNS records'});
    const card=dns.getByRole('listitem');
    const [host,value]=await card.locator('code').allTextContents();
    assert.equal(host,'selector._domainkey');
    const copy=card.getByRole('button',{name:/Copy DNS value for TXT selector/});
    await copy.press('Enter');
    await page.locator('[data-dns-copy-status]').filter({hasText:'Value copied.'}).waitFor();
    assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),value);
    await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async()=>{throw new DOMException('denied','NotAllowedError');}}}));
    await card.getByRole('button',{name:/Copy DNS host for TXT selector/}).press('Enter');
    await page.locator('[data-dns-copy-status]').filter({hasText:'Host selected.'}).waitFor();
    assert.equal(await page.evaluate(()=>window.getSelection().toString()),host);
    await fits(page);
});

test('saved DNS controls stay hidden without JavaScript and records stay legible in dark mode',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,dnsZones:true});
    await page.goto(origin+'/services/10?dns_type=TXT&dns_host=selector#dns-records');
    const records=page.getByRole('list',{name:'Saved DNS records'});
    assert.equal(await records.getByRole('listitem').count(),2);
    assert.equal(await records.getByRole('button',{name:/Copy DNS/}).count(),0);
    assert.equal(await records.locator('[data-dns-copy]').count(),4);
    assert.equal(await records.locator('[data-dns-copy]:visible').count(),0);
    await assertContrast(page,'[data-dns-copy-list] dt,[data-dns-copy-list] code',8);
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await fits(page);
});

test('saved DNS copy identifies duplicate hosts and does not steal focus after a delayed denial',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',dnsZones:true});
    await page.goto(origin+'/services/10?dns_type=TXT&dns_host=selector#dns-records');
    const records=page.getByRole('list',{name:'Saved DNS records'});
    const first=records.getByRole('listitem').filter({hasText:'first.example.invalid'});
    const second=records.getByRole('listitem').filter({hasText:'second.example.invalid'});
    const copyFirst=first.getByRole('button',{name:/Copy DNS value for TXT selector.*first.example.invalid/});
    const copySecond=second.getByRole('button',{name:/Copy DNS value for TXT selector.*second.example.invalid/});
    const status=page.locator('[data-dns-copy-status]');
    await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{
        writeText:value=>new Promise((resolve,reject)=>{
            (window.copyRequests??=[]).push({value,resolve,reject});
        })
    }}));
    await copyFirst.press('Enter');
    await page.waitForFunction(()=>window.copyRequests?.length===1);
    await copySecond.focus();
    await page.keyboard.press('Enter');
    assert.equal(await page.evaluate(()=>window.copyRequests.length),1,'Cannot overlap clipboard operations');
    assert.match(await status.innerText(),/Copy in progress/);
    await page.evaluate(()=>window.copyRequests[0].reject(new DOMException('denied','NotAllowedError')));
    await status.filter({hasText:'not copied'}).waitFor();
    assert.equal(await copySecond.evaluate(el=>el===document.activeElement),true);
    assert.match(await status.innerText(),/first.example.invalid/);
    await copySecond.press('Enter');
    await page.waitForFunction(()=>window.copyRequests?.length===2);
    assert.equal(await page.evaluate(()=>window.copyRequests[1].value),'SECOND-ZONE-TXT');
    await page.evaluate(()=>window.copyRequests[1].resolve());
    await status.filter({hasText:'Value copied.'}).waitFor();
    assert.match(await status.innerText(),/second.example.invalid/);
    assert.equal(await copySecond.evaluate(el=>el===document.activeElement),true);
    await fits(page);
});

test('saved DNS zone selection keeps same-host records and both downloads scoped without JavaScript',async t=>{
    const {page}=await environment(t,{width:390,javascript:false,dnsZones:true});
    await page.goto(origin+'/services/10#dns-records');
    const dns=page.locator('#dns-records');
    const zone=dns.getByLabel('DNS zone',{exact:true});
    await zone.selectOption('second.example.invalid');
    await dns.getByLabel('DNS record type',{exact:true}).selectOption('TXT');
    await dns.getByRole('searchbox',{name:'Host contains'}).fill('selector');
    await dns.getByRole('button',{name:'Filter records'}).press('Enter');
    await page.waitForURL(origin+'/services/10?dns_type=TXT&dns_host=selector&dns_zone=second.example.invalid#dns-records');
    assert.equal(await zone.inputValue(),'second.example.invalid');
    const records=dns.getByRole('list',{name:'Saved DNS records'});
    assert.equal(await records.getByRole('listitem').count(),1);
    assert.match(await records.textContent(),/SECOND-ZONE-TXT/);
    assert.equal(await dns.getByRole('link',{name:'Download shown DNS records (.csv)'}).getAttribute('href'),
        '/services/10?download_dns=1&dns_type=TXT&dns_host=selector&dns_zone=second.example.invalid');
    assert.equal(await dns.getByRole('link',{name:'Download shown DNS records (.json)'}).getAttribute('href'),
        '/services/10?download_dns=1&dns_type=TXT&dns_host=selector&dns_zone=second.example.invalid&dns_format=json');
    await fits(page);
    await page.goto(origin+'/services/10?dns_type=TXT&dns_host=not-there&dns_zone=second.example.invalid#dns-records');
    const clearHost=dns.getByRole('link',{name:'Clear host search'});
    assert.equal(await clearHost.getAttribute('href'),'/services/10?dns_type=TXT&dns_zone=second.example.invalid#dns-records');
    await followFromFocusedFragment(page,dns,clearHost,origin+'/services/10?dns_type=TXT&dns_zone=second.example.invalid#dns-records');
    assert.equal(await records.getByRole('listitem').count(),1);
    assert.match(await records.textContent(),/SECOND-ZONE-TXT/);
    await page.goto(origin+'/services/10?dns_type=TXT&dns_host=not-there&dns_zone=removed.example.invalid#dns-records');
    assert.equal(await clearHost.count(),0);
    assert.equal(await records.getByRole('listitem').count(),0);
    assert.match(await dns.getByRole('alert').textContent(),/zone is not available/);
    assert.equal(await dns.getByRole('link',{name:/Download shown DNS/}).count(),0);
});

test('saved DNS host search combines with type and keeps raw record values private to the owned service',async t=>{
    const {page}=await environment(t,{width:390,theme:'light',javascript:false});
    await page.goto(origin+'/services/10#dns-records');
    const dns=page.locator('#dns-records');
    await dns.getByLabel('DNS record type',{exact:true}).selectOption('TXT');
    const host=dns.getByRole('searchbox',{name:'Host contains'});
    await host.fill('SELECTOR');
    await dns.getByRole('button',{name:'Filter records'}).press('Enter');
    await page.waitForURL(origin+'/services/10?dns_type=TXT&dns_host=SELECTOR#dns-records');
    assert.equal(await dns.getByRole('list',{name:'Saved DNS records'}).getByRole('listitem').count(),1);
    assert.equal(await host.inputValue(),'SELECTOR');
    await host.fill('not-there');
    await dns.getByRole('button',{name:'Filter records'}).press('Enter');
    await page.waitForURL(origin+'/services/10?dns_type=TXT&dns_host=not-there#dns-records');
    assert.match(await dns.getByRole('status').textContent(),/No saved DNS records match/);
    const clearHost=dns.getByRole('link',{name:'Clear host search'});
    assert.equal(await clearHost.count(),1);
    assert.equal(await clearHost.getAttribute('href'),'/services/10?dns_type=TXT#dns-records');
    await followFromFocusedFragment(page,dns,clearHost,origin+'/services/10?dns_type=TXT#dns-records');
    assert.equal(await host.inputValue(),'');
    assert.equal(await dns.getByLabel('DNS record type',{exact:true}).inputValue(),'TXT');
    assert.equal(await dns.getByRole('list',{name:'Saved DNS records'}).getByRole('listitem').count(),1);
    // Native fragment focus can settle after the filtered document first becomes observable.
    await page.waitForFunction(()=>document.activeElement?.id==='dns-records');
    const clear=dns.getByRole('link',{name:'Show all saved records'});
    assert.equal(await clear.getAttribute('href'),'/services/10#dns-records');
    await clear.focus();
    assert.equal(await clear.evaluate(link=>link===document.activeElement),true);
    await Promise.all([
        page.waitForURL(origin+'/services/10#dns-records',{waitUntil:'commit'}),
        page.keyboard.press('Enter'),
    ]);
    await dns.getByRole('list',{name:'Saved DNS records'}).waitFor();
    assert.equal(await dns.getByRole('list',{name:'Saved DNS records'}).getByRole('listitem').count(),2);
    await fits(page);
});

for (const [width,theme] of [[320,'dark'],[1280,'light']]) test(`free partial hosting month stays separate from the paid receipt at ${width}px`,async t=>{
    const {page}=await environment(t,{width,theme,javascript:false,invoiceHistory:true});
    const service=origin+'/services/10';
    const checkWaiver=async region=>{
        assert.equal(await region.getByRole('heading',{name:'Additional hosting at no charge',exact:true}).count(),1);
        const text=await region.innerText();
        assert.match(text,/First prepaid period.*\$0\.00 USD due.*Nothing carries over/s);
        assert.match(text,/Starts\s+2026-11-30 12:00:00 UTC\s+Ends \(exclusive\)\s+2026-12-01 00:00:00 UTC/s);
        assert.match(text,/Calculated prorate\s+\$0\.21 USD\s+Waived\s+\$0\.21 USD/s);
        assert.equal(await region.locator('button,form').count(),0);
        await fits(page);
    };
    await page.goto(service+'?coverage_fixture=waived');
    const coverage=page.getByRole('region',{name:'Latest paid hosting period',exact:true});
    await checkWaiver(coverage);
    await follow(page,coverage.getByRole('link',{name:'View invoice #126',exact:true}),origin+'/billing/invoices/126');
    await checkWaiver(page.getByRole('region',{name:'Paid hosting period',exact:true}));
    await page.goto(service+'?coverage_fixture=waived-support');
    assert.equal(await coverage.count(),0);
    assert.doesNotMatch(await page.locator('body').innerText(),/\$0\.21 USD|Additional hosting at no charge/);
});

test('an owned raw hosting period opens the exact older invoice without JavaScript at 320px',async t=>{
    const {page}=await environment(t,{width:320,javascript:false,invoiceHistory:true});
    const service=origin+'/services/10';
    await page.goto(service+'?coverage_fixture=owned');
    const coverage=page.getByRole('region',{name:'Latest paid hosting period',exact:true});
    assert.match(await coverage.innerText(),/Prorated period.*2026-11-30 12:00:00 UTC.*2026-12-01 00:00:00 UTC/s);
    assert.match(await coverage.innerText(),/do not confirm that your site is online/);
    assert.equal(await coverage.locator('form').count(),0);
    await follow(page,coverage.getByRole('link',{name:'View invoice #101',exact:true}),origin+'/billing/invoices/101');
    assert.equal(await page.getByRole('heading',{name:'Invoice #101',exact:true}).count(),1);
    const receipt=page.getByRole('region',{name:'Paid hosting period',exact:true});
    assert.match(await receipt.innerText(),/Prorated period.*2026-11-30 12:00:00 UTC.*2026-12-01 00:00:00 UTC/s);
    assert.doesNotMatch(await receipt.innerText(),/2027-01-01|Monthly period/);
    assert.equal(await page.locator('.site-workspace form').count(),0);
    await fits(page);
    await page.goto(origin+'/billing/invoices/125');
    assert.match(await receipt.innerText(),/Monthly period.*2027-01-01 00:00:00 UTC/s);
    await page.goto(service+'?coverage_fixture=support');
    assert.equal(await coverage.count(),0);
});

test('scheduled paid hosting and current billing coverage keep their own invoice links',async t=>{
    const {page}=await environment(t,{width:320,javascript:false,invoiceHistory:true});
    const service=origin+'/services/10';
    const coverage=page.getByRole('region',{name:'Latest paid hosting period',exact:true});
    await page.goto(service+'?coverage_fixture=upcoming');
    assert.match(await coverage.innerText(),/This paid period has not started yet/);
    assert.equal(await coverage.getByRole('link',{name:'View invoice #125',exact:true}).getAttribute('href'),'/billing/invoices/125');
    assert.equal(await coverage.getByRole('heading',{name:'Current recorded paid period',exact:true}).count(),1);
    assert.equal(await coverage.getByText(/No paid period covering today could be verified/).count(),0);
    assert.equal(await coverage.locator('form,button').count(),0);
    await fits(page);
    await follow(page,coverage.getByRole('link',{name:'View current-period invoice #101',exact:true}),origin+'/billing/invoices/101');
    assert.equal(await page.getByRole('heading',{name:'Invoice #101',exact:true}).count(),1);
    await page.goto(service+'?coverage_fixture=upcoming-uncertain');
    assert.equal(await coverage.getByRole('heading',{name:'Current recorded paid period',exact:true}).count(),0);
    assert.equal(await coverage.getByRole('link',{name:/current-period invoice/}).count(),0);
    await coverage.getByText('No paid period covering today could be verified from the saved invoices. This doesn’t mean a payment is due.',{exact:true}).waitFor({timeout:4000});
    const history=coverage.getByRole('link',{name:'Review invoice history',exact:true});
    assert.equal(await history.getAttribute('href'),'/dashboard#invoices');
    assert.equal(await coverage.locator('form,button').count(),0);
    await follow(page,history,origin+'/dashboard#invoices');
    const invoiceHeading=page.getByRole('heading',{name:'Invoices',exact:true});
    await invoiceHeading.waitFor();
    assert.equal(await invoiceHeading.getAttribute('id'),'invoices');
    await page.goto(service+'?coverage_fixture=upcoming-support');
    assert.equal(await coverage.count(),0);
});

test('prepaid Builder setup explains the clock and offers recovery without a duplicate payment', async t => {
    const {page} = await environment(t, {width:320, theme:'dark', javascript:false});
    const path = origin + '/services/10?prepaid_fixture=';
    const note = page.getByRole('region', {name:'Paid · Your first month hasn’t started', exact:true});
    for (const state of ['builder', 'builder-failed']) {
        await page.goto(path + state);
        assert.match(await note.innerText(), /when you can edit your website in Builder\. You can publish later/);
        assert.doesNotMatch(await note.innerText(), /confirms public access/);
        assert.equal(await note.locator('form, button').count(), 0);
        const invoice = note.getByRole('link', {name:'View paid invoice #130', exact:true});
        assert.equal(await invoice.getAttribute('href'), '/billing/invoices/130');
        await invoice.focus();
        assert.equal(await invoice.evaluate(el => el === document.activeElement), true);
        assert.ok((await invoice.boundingBox()).height >= 44);
        if (state === 'builder-failed') {
            assert.match(await note.innerText(), /Ask support to check this invoice/);
            await page.locator('#website-setup-note summary').press('Enter');
            const message = page.locator('#website-setup-message');
            assert.ok(await message.isVisible());
            assert.match(await message.inputValue(), /website service #10/);
        } else {
            assert.doesNotMatch(await note.innerText(), /Setup stopped/);
        }
        await fits(page);
    }
    await page.goto(path + 'builder-support');
    assert.equal(await note.count(), 0);
    assert.equal(await page.locator('a[href="/billing/invoices/130"]').count(), 0);
});

test('upfront paid raw hosting does not ask customers to pay again before coverage begins at 320px',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    const url=origin+'/services/10';
    await page.goto(url+'?prepaid_fixture=owned');
    const note=page.getByRole('region',{name:'First hosting period hasn’t started',exact:true});
    assert.match(await note.innerText(),/Your upfront invoice is paid.*starts once SiteCritter confirms public access/s);
    assert.equal(await note.locator('form,button').count(),0);
    const link=note.getByRole('link',{name:'View paid invoice #130',exact:true});
    assert.equal(await link.getAttribute('href'),'/billing/invoices/130');
    await link.focus();
    assert.equal(await link.evaluate(el=>el===document.activeElement),true);
    assert.ok((await link.boundingBox()).height>=44);
    assert.equal(await page.getByRole('region',{name:'Latest paid hosting period',exact:true}).count(),0);
    await fits(page);
    await page.goto(url+'?prepaid_fixture=support');
    assert.equal(await note.count(),0);
});

test('invoice group counts lead to the exact section by keyboard without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/dashboard?invoice_fixture=1');
    const menu=page.getByRole('navigation',{name:'Invoice sections'});
    for(const [label,group,invoice] of [['Needs payment (2)','payment',41],['Invoice history (2)','history',43]]){
        const link=menu.getByRole('link',{name:label,exact:true});
        assert.ok((await link.boundingBox()).height>=44);
        const hash='#invoices-'+group+'-heading';
        await link.press('Enter');
        await page.waitForURL(url=>url.hash===hash);
        const heading=page.locator(hash);
        assert.equal(await heading.evaluate(el=>el===document.activeElement),true);
        assert.equal(await heading.locator('..').getByText('Invoice #'+invoice,{exact:true}).count(),1);
    }
    await fits(page);
    await page.goto(origin+'/dashboard');
    assert.equal(await page.getByRole('navigation',{name:'Invoice sections'}).count(),0);
});

test('invoice history limits past cards without hiding payments or losing filters at 320px',async t=>{
    const {page}=await environment(t,{width:320,javascript:false,invoiceHistory:true});
    const url=origin+'/dashboard?invoice_search=Studio&invoice_due_from=2026-12-10';
    await page.goto(url);
    const history=page.getByRole('region',{name:'Invoice history',exact:true});
    const payment=page.getByRole('region',{name:'Needs payment',exact:true});
    assert.equal(await history.locator('.site-dashboard-record').count(),10);
    assert.equal(await payment.locator('.site-dashboard-record').count(),2);
    assert.match(await history.getByRole('status').textContent(),/1 to 10 of 25/);
    const page2=page.getByRole('link',{name:'Older past invoices'});
    assert.ok((await page2.boundingBox()).height>=44);
    await follow(page,page2,url+'&invoice_history_page=2#invoices-history-heading');
    assert.equal(await history.locator('.site-dashboard-record').count(),10);
    assert.equal(await payment.locator('.site-dashboard-record').count(),2);
    assert.match(await history.getByRole('status').textContent(),/11 to 20 of 25/);
    assert.equal(await page.locator(':focus').getAttribute('id'),'invoices-history-heading');
    assert.equal(await page.getByRole('link',{name:'Download matching invoices (CSV)'}).getAttribute('href'),
        '/dashboard?download_invoices=1&invoice_search=Studio&invoice_due_from=2026-12-10');
    await follow(page,page.getByRole('link',{name:'Older past invoices'}),url+'&invoice_history_page=3#invoices-history-heading');
    assert.equal(await history.locator('.site-dashboard-record').count(),5);
    assert.match(await history.getByRole('status').textContent(),/21 to 25 of 25/);
    assert.equal(await page.getByRole('link',{name:'Older past invoices'}).count(),0);
    await follow(page,page.getByRole('link',{name:'Newer past invoices'}),url+'&invoice_history_page=2#invoices-history-heading');
    await fits(page);
});
test('invoice totals follow the matching unpaid rows and retain each saved currency at 320px',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    await page.goto(origin+'/dashboard?invoice_fixture=currency');
    const group=page.getByRole('region',{name:'Needs payment',exact:true});
    assert.match(await group.innerText(),/Total on matching unpaid and overdue invoices: 12.40 EUR · 20.00 USD/);
    assert.match(await page.locator('#invoice-47').innerText(),/12.40 EUR/);
    assert.match(await page.locator('#invoice-45').innerText(),/19.99 USD/);
    const form=page.getByRole('form',{name:'Filter invoices'});
    assert.equal(await form.locator('input[type=search]').count(),1);
    await page.goto(origin+'/dashboard?invoice_fixture=currency&invoice_search=Studio#invoices');
    assert.match(await group.innerText(),/Total on matching unpaid and overdue invoices: 20.00 USD/);
    assert.equal(await page.locator('#invoice-47').count(),0);
    assert.equal(await page.locator('#invoice-48').count(),1);
    assert.equal(await page.locator('#invoice-49').count(),1);
    await page.goto(origin+'/dashboard?invoice_balance_fixture=invalid#invoices');
    assert.match(await group.innerText(),/A total is unavailable/);
    assert.doesNotMatch(await group.innerText(),/Total on matching unpaid/);
    assert.match(await page.locator('#invoice-47').innerText(),/Saved amount unavailable/);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('a Stripe return finds an older saved invoice without treating the URL as payment proof',async t=>{
    const {page}=await environment(t,{width:1280,javascript:false,invoiceHistory:true});
    await page.goto(origin+'/dashboard?checkout_invoice=101&payment=success#invoice-101');
    assert.equal(await page.locator('#invoice-101').getByText('Payment confirmed. This invoice is paid.').count(),1);
    assert.equal(await page.locator('#invoice-125').count(),0);
    await page.goto(origin+'/dashboard?checkout_invoice=130&payment=success#invoice-130');
    assert.equal(await page.locator('#invoice-130').getByText(/Payment has not been confirmed yet/).count(),1);
    await page.goto(origin+'/dashboard?checkout_invoice=999&payment=success#invoice-999');
    assert.equal(await page.locator('#invoice-125').count(),1);
    assert.equal(await page.getByText('Payment confirmed. This invoice is paid.').count(),0);
    await fits(page);
});

test('a paid initial invoice explains the exact saved setup stage at 320px without JavaScript', async t => {
    const {page} = await environment(t, {width:320,javascript:false,invoiceHistory:true});
    for (const [state,message] of [
        ['queued','Service setup is queued. There is no need to pay this invoice again.'],
        ['runtime_ready','Setup is prepared, but public access is still on hold.'],
        ['failed','Setup needs attention. Contact support with this invoice number before placing another order.'],
        ['provisioning_failed','Setup needs attention. Contact support with this invoice number before placing another order.'],
        ['activation_failed','Setup needs attention. Contact support with this invoice number before placing another order.'],
        ['on_hold','Service access is on hold. Open the service to review its status.'],
    ]) {
        await page.goto(origin+'/dashboard?checkout_invoice=101&payment=success&checkout_setup_fixture='+state+'#invoice-101');
        const row = page.locator('#invoice-101');
        assert.equal(await row.getByRole('status').innerText(),'Payment confirmed. This invoice is paid.');
        assert.equal(await row.getByText(message,{exact:true}).count(),1);
        assert.equal(await row.getByRole('link',{name:'Studio hosting',exact:true}).getAttribute('href'),'/services/10');
        assert.equal(await row.getByRole('button',{name:'Pay with Stripe'}).count(),0);
        await fits(page);
    }
    await page.goto(origin+'/dashboard?checkout_invoice=130&payment=success&checkout_setup_fixture=failed#invoice-130');
    assert.equal(await page.locator('#invoice-130').getByText(/Payment has not been confirmed yet/).count(),1);
    assert.equal(await page.getByText(/Setup needs attention/).count(),0);
});

test('active custom hosting links to recorded health without implying a live site or requiring Builder',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:false});
    await page.goto(origin+'/services/13?domain_search=FIRST#website');
    const website=page.locator('#website');
    await website.getByRole('heading',{name:'Your hosting service is active',exact:true}).waitFor();
    assert.match(await website.textContent(),/doesn’t confirm that your site is reachable/);
    assert.doesNotMatch(await website.textContent(),/Website setup needs attention|Contact SiteCritter support/);
    assert.equal(await website.locator('a[href*="/builder"],form').count(),0);
    await follow(page,website.getByRole('link',{name:'Review the launch checklist',exact:true}),origin+'/services/13?domain_search=FIRST#site-health');
    assert.match(await page.locator('#site-health').textContent(),/does not test your live site/);
    await fits(page);
});

test('customer home puts the next action first and keeps all status details readable on a phone',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/dashboard');
    const snapshot=page.getByRole('definition').filter({hasText:'need attention'});
    assert.equal(await page.locator('.site-dashboard-focus').evaluate((el)=>Boolean(el.compareDocumentPosition(document.querySelector('.site-dashboard-snapshot'))&Node.DOCUMENT_POSITION_FOLLOWING)),true);
    assert.equal(await snapshot.isVisible(),true);
    const metrics=page.locator('.site-dashboard-snapshot');
    for(const label of ['Websites','Connected domains','Email services']){
        const link=metrics.getByRole('link',{name:label,exact:true});
        assert.ok((await link.boundingBox()).height>=44);
        await link.focus();assert.equal(await link.evaluate(el=>el===document.activeElement),true);
    }
    await metrics.getByRole('link',{name:'Email services',exact:true}).press('Enter');
    await page.waitForURL(origin+'/dashboard#email');
    assert.equal(await page.locator('#email').evaluate(el=>el===document.activeElement),true);
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    await fits(page);
});

test('website and email summaries preserve readable status, focus and native setup at 320px',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    for(const [path,disclosure] of [['/services/10','Review the launch checklist'],['/services/11','Review email setup']]){
        await page.goto(origin+path);
        const status=page.locator('.site-service-summary');
        assert.match(await status.innerText(),/Status[\s\S]*Billing[\s\S]*Storage allowance[\s\S]*Included mailboxes/);
        const control=page.locator('summary').filter({hasText:disclosure});
        assert.ok((await control.boundingBox()).height>=44);
        await control.press('Enter');
        assert.equal(await control.evaluate(el=>el.parentElement.open&&document.activeElement===el),true);
        await page.locator('html').evaluate(el=>el.style.fontSize='200%');
        await fits(page);
    }
});

test('email owner finds a saved mailbox and forwarder independently without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11#business-email');
    const mail=page.getByRole('search',{name:'Find a mailbox'});
    await mail.getByRole('searchbox').fill('BiLLiNg');
    await mail.getByRole('button',{name:'Find'}).press('Enter');
    await page.waitForURL(/\?mailbox_search=BiLLiNg&mailbox_state=#business-email$/);
    assert.equal(await page.getByText('Showing 1 of 2 saved mailboxes.',{exact:true}).count(),1);
    assert.equal(await page.getByText('2 of 2 mailbox slots used',{exact:true}).count(),1);
    assert.equal(await page.getByRole('region',{name:'info@first.example.invalid',exact:true}).count(),0);
    const selected=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    assert.equal(await selected.locator('form[action="/services/11/mailboxes/32/status"]').count(),1);
    const forward=page.getByRole('search',{name:'Find a forwarder'});
    await forward.getByRole('searchbox').fill('orders@');
    await forward.getByRole('button',{name:'Find'}).press('Enter');
    await page.waitForURL(/#forwarders$/);
    assert.equal(await page.getByText('Showing 1 of 2 saved forwarders.',{exact:true}).count(),1);
    assert.equal(await page.locator('#forwarder-address-71').count(),0);
    assert.equal(await page.locator('#forwarder-address-72').count(),1);
    assert.equal(await mail.getByRole('searchbox').inputValue(),'BiLLiNg');
    await page.getByRole('link',{name:'Show all mailboxes',exact:true}).press('Enter');
    await page.waitForURL(/#business-email$/);
    assert.equal(await page.getByRole('region',{name:'info@first.example.invalid',exact:true}).count(),1);
    assert.equal(await forward.getByRole('searchbox').inputValue(),'orders@');
    await forward.getByRole('searchbox').fill('first-destination');
    await forward.getByRole('button',{name:'Find'}).press('Enter');
    await page.waitForURL(/forwarder_search=first-destination#forwarders$/);
    assert.equal(await page.getByText('No forwarders match this source address.',{exact:false}).count(),1);
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    await fits(page);
    await page.goto(origin+'/services/10?mailbox_search=billing');
    assert.equal(await page.getByRole('search',{name:'Find a mailbox'}).count(),0);
});

test('mailbox status filter preserves independent forwarder search without JavaScript', async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11?forwarder_search=orders%40#business-email');
    const mailbox=page.getByRole('search',{name:'Find a mailbox'});
    await mailbox.getByRole('combobox',{name:'Mailbox status'}).selectOption('failed');
    await mailbox.getByRole('button',{name:'Find'}).press('Enter');
    await page.waitForURL(/mailbox_state=failed#business-email$/);
    assert.equal(await page.getByText('Showing 0 of 2 saved mailboxes.',{exact:true}).count(),1);
    assert.equal(await page.getByText('2 of 2 mailbox slots used',{exact:true}).count(),1);
    assert.equal(await page.getByRole('search',{name:'Find a forwarder'}).getByRole('searchbox').inputValue(),'orders@');
    await page.getByRole('link',{name:'Show all mailboxes',exact:true}).press('Enter');
    await page.waitForURL(/forwarder_search=orders%40#business-email$/);
    assert.equal(await page.getByRole('combobox',{name:'Mailbox status'}).inputValue(),'');
    await fits(page);
});

test('service hold finds the exact saved mailbox independently of pagination and status at 320px',async t=>{
    const {page}=await environment(t,{width:320,javascript:false,theme:'dark'});
    await page.goto(origin+'/services/38?mailbox_search=team&forwarder_search=orders#business-email');
    assert.equal(await page.locator('#mailbox-address-128').count(),0);
    const filter=page.getByRole('search',{name:'Find a mailbox'});
    await filter.getByRole('combobox',{name:'Mailbox status'}).selectOption('service_hold');
    await Promise.all([page.waitForURL(url=>url.searchParams.get('mailbox_state')==='service_hold'),
        filter.getByRole('button',{name:'Find'}).press('Enter')]);
    const held=page.getByRole('region',{name:'team128@first.example.invalid',exact:true});
    await held.waitFor();
    assert.equal(await page.locator('.site-mailbox').count(),1);
    assert.equal(await page.getByRole('navigation',{name:'Mailbox pages',exact:true}).count(),0);
    assert.equal(await held.getByText('active',{exact:true}).count(),1);
    assert.match(await held.innerText(),/Email service hold on record[.].*not a live sign-in check/s);
    assert.equal(await page.getByRole('search',{name:'Find a forwarder'}).getByRole('searchbox').inputValue(),'orders');
    await fits(page);
});

test('mailbox pages keep searches and the exact saved feedback without JavaScript', async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    const path=origin+'/services/38';
    await page.goto(path+'?mailbox_search=team&mailbox_state=active&forwarder_search=orders');
    const pager=page.getByRole('navigation',{name:'Mailbox pages',exact:true});
    await pager.getByText('Page 1 of 3').waitFor();
    assert.equal(await page.locator('.site-mailbox').count(),12);
    assert.equal(await page.locator('#mailbox-address-113').count(),0);
    await pager.getByRole('link',{name:'Next mailboxes',exact:true}).press('Enter');
    await page.waitForURL(u=>u.searchParams.get('mailbox_page')==='2'&&u.hash==='#saved-mailboxes');
    await pager.getByText('Page 2 of 3').waitFor();
    assert.equal(await page.locator('.site-mailbox').count(),12);
    assert.equal(await page.locator('#mailbox-address-113').count(),1);
    assert.equal(await page.locator('#mailbox-address-112').count(),0);
    assert.equal(await page.getByRole('search',{name:'Find a forwarder'}).getByRole('searchbox').inputValue(),'orders');
    assert.equal(await page.getByRole('region',{name:'team113@first.example.invalid',exact:true})
        .locator('form[action$="/password"] input[name=mailbox_page]').inputValue(),'2');
    await fits(page);
    await page.goto(path+'?mailbox_search=team&mailbox_page=1&feedback_fixture=paged#mailbox-address-128');
    await pager.getByText('Page 3 of 3').waitFor();
    const target=page.getByRole('region',{name:'team128@first.example.invalid',exact:true});
    await target.getByRole('status').getByText('Mailbox password updated.').waitFor();
    // Native fragment focus can settle after the feedback becomes visible.
    await page.locator('#mailbox-address-128:focus').waitFor({state:'attached'});
    assert.equal(await page.locator('#mailbox-address-128:focus').count(),1);
    await page.getByRole('search',{name:'Find a mailbox'}).getByRole('searchbox').fill('team101');
    await page.getByRole('search',{name:'Find a mailbox'}).getByRole('button',{name:'Find'}).press('Enter');
    await page.waitForURL(u=>u.searchParams.get('mailbox_search')==='team101');
    assert.equal(new URL(page.url()).searchParams.has('mailbox_page'),false);
    assert.equal(await pager.count(),0);
    assert.equal(await page.locator('#mailbox-address-101').count(),1);
});

test('forwarder opens only its exact saved destination inbox across mailbox pages',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    const path=origin+'/services/38';
    await page.goto(path+'?mailbox_search=team101&forwarder_search=orders#forwarders');
    const alias=page.locator('#forwarder-address-71');
    assert.match(await alias.innerText(),/Saved inbox status: On hold\. Delivery has not been checked\./);
    assert.equal(await page.locator('#mailbox-address-128').count(),0);
    const link=alias.getByRole('link',{name:'Review destination inbox for orders@first.example.invalid',exact:true});
    assert.ok((await link.boundingBox()).height>=44);
    await follow(page,link,path+'?mailbox_reference=128&mailbox_search=team101&forwarder_search=orders#mailbox-address-128');
    assert.equal(await page.locator('.site-mailbox').count(),1);
    assert.equal(await page.locator('#mailbox-address-128:focus').count(),1);
    assert.equal(await page.getByRole('search',{name:'Find a forwarder'}).getByRole('searchbox').inputValue(),'orders');
    const forwarders=page.getByRole('search',{name:'Find a forwarder'});
    assert.equal(await forwarders.locator('input[name="mailbox_reference"]').inputValue(),'128');
    const query=forwarders.getByRole('searchbox');
    await query.fill('support');
    await forwarders.getByRole('button',{name:'Find',exact:true}).press('Enter');
    await page.waitForURL(path+'?mailbox_reference=128&mailbox_search=team101&forwarder_search=support#forwarders');
    assert.equal(await page.locator('.site-mailbox').count(),1);
    assert.equal(await page.locator('#mailbox-address-128').count(),1);
    await followFromFocusedFragment(page,page.locator('#forwarders'),forwarders.getByRole('link',{name:'Show all forwarders',exact:true}),path+'?mailbox_reference=128&mailbox_search=team101#forwarders');
    assert.equal(await page.locator('.site-mailbox').count(),1);
    assert.equal(await page.locator('#mailbox-address-128').count(),1);
    await fits(page);
    await page.goto(path+'?mailbox_reference=999#saved-mailboxes');
    assert.equal(await page.locator('.site-mailbox').count(),0);
    assert.ok(await page.getByText('No saved mailbox matches that reference on this email service.').isVisible());
    assert.equal(await page.locator('input[name="mailbox_reference"]').count(),0);
    await follow(page,page.getByRole('link',{name:'Show all mailboxes',exact:true}),path+'#business-email');
    assert.equal(await page.locator('.site-mailbox').count(),12);
});
test('reviewing a forwarder destination preserves the prior filtered mailbox list',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    const path=origin+'/services/38';
    const original=path+'?mailbox_search=team101&forwarder_search=orders#forwarders';
    await page.goto(original);
    const alias=page.locator('#forwarder-address-71');
    await alias.getByRole('link',{name:'Review destination inbox for orders@first.example.invalid',exact:true}).press('Enter');
    await page.locator('#mailbox-address-128:focus').waitFor({state:'visible'});
    assert.equal(await page.locator('.site-mailbox').count(),1);
    const back=page.getByRole('link',{name:'Back to filtered mailboxes',exact:true});
    assert.equal(await back.count(),1);
    await follow(page,back,path+'?mailbox_search=team101&forwarder_search=orders#saved-mailboxes');
    await page.locator('#saved-mailboxes:focus').waitFor({state:'visible'});
    assert.equal(await page.locator('#mailbox-address-101').count(),1);
    assert.equal(await page.locator('#mailbox-address-128').count(),0);
    await fits(page);
});
test('mailbox feedback stays beside the saved mailbox and preserves both search filters at 320px',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    const path=origin+'/services/11?mailbox_search=billing&forwarder_search=orders%40&feedback_fixture=mailbox';
    await page.goto(path+'#mailbox-address-32');
    const mailbox=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    assert.equal(await mailbox.getByRole('status').getByText('Autoresponder settings updated.').isVisible(),true);
    assert.equal(await page.getByRole('status').filter({hasText:'Autoresponder settings updated.'}).count(),1);
    assert.equal(await mailbox.getByRole('heading').first().evaluate(el=>el===document.activeElement),true);
    for (const suffix of ['password','status','responder']) {
        const form=mailbox.locator('form[action$="/'+suffix+'"]');
        assert.equal(await form.locator('[name=mailbox_search]').inputValue(),'billing');
        assert.equal(await form.locator('[name=forwarder_search]').inputValue(),'orders@');
    }
    await fits(page);
    await page.goto(path.replace('mailbox_search=billing','mailbox_search=none')+'#business-email');
    assert.equal(await mailbox.count(),0);
    assert.equal(await page.locator('#business-email').getByRole('status').getByText('Autoresponder settings updated.').isVisible(),true);
});

test('domain tasks show saved state first and keep DNS and HTTPS tools directly reachable',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/10#dns-records');
    const dns=page.locator('#dns-records');
    const summary=dns.locator('..').locator(':scope > summary');
    assert.match(await summary.innerText(),/2 saved records/);
    assert.equal(await dns.locator('form[aria-label="Filter saved DNS records"]').count(),1);
    const help=dns.getByText('What DNS settings do',{exact:true});
    assert.equal(await help.evaluate(el=>el.parentElement.open),false);
    await help.press('Enter');
    assert.equal(await help.evaluate(el=>el.parentElement.open),true);
    assert.match(await dns.innerText(),/not a live connection test/);
    await dns.getByRole('link',{name:'Continue to HTTPS and certificates',exact:true}).press('Enter');
    await page.waitForURL(origin+'/services/10#ssl');
    assert.equal(await page.locator('#ssl').evaluate(el=>el===document.activeElement),true);
    assert.match(await page.locator('#ssl').locator('..').locator(':scope > summary').innerText(),/DNS verification needed/);
    await page.goto(origin+'/services/18#ssl');
    assert.match(await page.locator('#ssl').locator('..').locator(':scope > summary').innerText(),/Certificate request pending/);
    assert.equal(await page.locator('form[action$="/ssl/request"]').count(),0);
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    await fits(page);
});

test('direct owners can open the saved email inventory download on a 320px no-JavaScript screen',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11?inventory_fixture=owner#business-email');
    const summary=page.locator('summary').filter({hasText:'Download saved email inventory'});
    const download=page.getByRole('link',{name:'Download email inventory (JSON)',exact:true});
    assert.equal(await download.count(),0);
    await summary.focus();
    await page.keyboard.press('Enter');
    assert.equal(await summary.locator('..').evaluate(el=>el.open),true);
    assert.ok((await download.boundingBox()).height>=44);
    assert.equal(await download.getAttribute('href'),'/services/11?download_email_inventory=1');
    assert.match(await summary.locator('..').innerText(),/does not include messages or passwords/);
    await page.keyboard.press('Tab');
    assert.equal(await download.evaluate(el=>el===document.activeElement),true);
    await fits(page);
    await page.goto(origin+'/services/11#business-email');
    assert.equal(await summary.count(),0);
    await page.goto(origin+'/services/10?inventory_fixture=owner#business-email');
    assert.equal(await summary.count(),0);
});

test('mailbox shortcuts guide a first setup and bypass setup for experienced customers',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/12#business-email');
    await follow(page,page.getByRole('link',{name:'Set up your first mailbox'}),origin+'/services/12#mailbox-create-heading');
    assert.equal(await page.locator(':focus').getAttribute('id'),'mailbox-create-heading');
    const help=page.locator('summary').filter({hasText:'Help choosing an email address'});
    assert.equal(await help.evaluate(el=>el.parentElement.open),false);
    await help.press('Enter');
    assert.equal(await help.evaluate(el=>el.parentElement.open),true);
    await follow(page,page.getByRole('link',{name:'set up a forwarder instead'}),origin+'/services/12#forwarders');
    assert.equal(await page.locator(':focus').getAttribute('id'),'forwarders');
    await page.goto(origin+'/services/11#business-email');
    assert.equal(await page.getByRole('link',{name:'Set up your first mailbox'}).count(),0);
    await follow(page,page.getByRole('link',{name:'Manage saved mailboxes'}),origin+'/services/11#saved-mailboxes');
    assert.equal(await page.locator(':focus').getAttribute('id'),'saved-mailboxes');
    assert.equal(await page.getByRole('region',{name:'billing@first.example.invalid'}).count(),1);
    assert.equal(await page.getByText('Active is a saved mailbox status. It does not confirm sign-in or mail delivery.',{exact:true}).count(),1);
    await follow(page,page.getByRole('link',{name:'Mail app settings',exact:true}),origin+'/services/11#mail-connection');
    assert.match(await page.locator('#mail-connection').innerText(),/do not verify sign-in or delivery/);
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    await fits(page);
});

for(const [width,theme,javascript] of [[320,'dark',false],[1440,'light',true]])test(`website overview exposes operational modules without opening Builder at ${width}px`,async t=>{
    const {page}=await environment(t,{width,theme,javascript});
    await page.goto(origin+'/services/22');
    const hub=page.getByRole('region',{name:'Manage website content'});
    assert.equal(await hub.count(),1);
    const paths=[['Form inbox','/forms'],['Blog','/articles'],['Store','/store/products'],['Forum','/forum'],['Paid access','/paid-access']];
    for(const [label,path] of paths){
        const link=hub.getByRole('link',{name:label,exact:true});
        assert.equal(await link.getAttribute('href'),'/services/22'+path);
        assert.ok((await link.boundingBox()).height>=44);
        await link.focus();
        assert.equal(await link.evaluate(el=>document.activeElement===el),true);
        assert.equal(await link.evaluate(el=>getComputedStyle(el).outlineStyle),'solid');
    }
    assert.equal(await hub.getByRole('link',{name:'Open Builder',exact:true}).getAttribute('href'),'/services/22/builder');
    assert.equal(await hub.locator('form').count(),0);
    // Verify the real keyboard navigation request without mutating an account.
    await page.route(origin+'/services/22/forms',route=>route.fulfill({status:200,body:'Owned Forms destination'}));
    await follow(page,hub.getByRole('link',{name:'Form inbox',exact:true}),origin+'/services/22/forms');
    await page.goto(origin+'/services/22');
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    await fits(page);
    await assertContrast(page,'.site-content-hub h2,.site-content-hub p,.site-content-hub a,.site-content-hub a span',13);
    await page.goto(origin+'/services/10');
    assert.equal(await hub.count(),0,'Custom hosting should not advertise enrolled Builder modules');
    await page.goto(origin+'/services/11');
    assert.equal(await hub.count(),0,'Business email should not advertise website modules');
});

test('custom website operations guide new domains without Builder or false upload controls',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/23#website');
    const guide=page.getByRole('region',{name:'Your hosting service is active'});
    assert.equal(await guide.locator('form,a[href*="/builder"]').count(),0);
    const help=guide.locator('summary').filter({hasText:'Using an existing website'});
    assert.equal(await help.evaluate(el=>el.parentElement.open),false);
    await help.press('Enter');
    assert.match(await guide.innerText(),/does not provide file uploads or a database editor/);
    await follow(page,guide.getByRole('link',{name:'Connect your domain',exact:true}),origin+'/services/23#primary-domain');
    assert.equal(await page.locator(':focus').getAttribute('id'),'primary-domain');
    await follow(page,guide.getByRole('link',{name:'Review backup coverage',exact:true}),origin+'/services/23#backups');
    assert.equal(await page.locator(':focus').getAttribute('id'),'backups');
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');await fits(page);
    await page.goto(origin+'/services/24#website');
    assert.equal(await guide.count(),0);
    assert.equal(await page.locator('#website').getByRole('heading',{name:'Payment is needed',exact:true}).count(),1);
});
test('owned website setup progress distinguishes payment, preparation, and public access',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    const website=page.locator('#website');
    const progress=website.getByRole('list',{name:'Website setup progress'});
    await page.goto(origin+'/services/24#website');
    assert.match(await progress.locator('[aria-current=step]').innerText(),/Payment: Needed/);
    assert.equal(await website.getByRole('link',{name:'View invoices for this service',exact:true}).getAttribute('href'),'/dashboard?invoice_service=24#invoices');
    assert.equal(await website.locator('form').count(),0);
    await page.goto(origin+'/services/24?setup_fixture=support#website');
    assert.equal(await website.getByRole('link',{name:'View invoices for this service',exact:true}).count(),0);
    await page.goto(origin+'/services/10?setup_fixture=preparing#website');
    assert.match(await progress.locator('[aria-current=step]').innerText(),/Hosting preparation: In progress/);
    await page.goto(origin+'/services/10?setup_fixture=free#website');
    assert.match(await progress.locator('.recorded').innerText(),/Payment: Not required/);
    assert.match(await progress.locator('[aria-current=step]').innerText(),/Hosting preparation: In progress/);
    assert.equal(await website.locator('a[href="#service-activity"]').count(),1);
    await fits(page);
    await follow(page,website.getByRole('link',{name:'Check progress'}),origin+'/services/10');
    assert.match(await progress.locator('[aria-current=step]').innerText(),/Public access: Still needs verification/);
    assert.match(await progress.innerText(),/Payment: Confirmed on record/);
    assert.equal(await website.getByRole('link',{name:'Review the launch checklist',exact:true}).getAttribute('href'),'#site-health');
    await fits(page);
    await page.goto(origin+'/services/23#website');
    assert.equal(await progress.count(),0,'An active legacy site must not be presented as a new setup');
});
test('saved email DNS checklist distinguishes a missing or sample record on a phone',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11?mail_dns_fixture=1#mail-connection');
    const guide=page.locator('#saved-mail-dns-checklist');
    const summary=guide.getByText('Saved email DNS checklist',{exact:true});
    await summary.press('Enter');
    assert.notEqual(await guide.getAttribute('open'),null);
    await guide.getByRole('heading',{name:'first.example.invalid',exact:true}).waitFor();
    assert.equal(await guide.getByText('Review an empty or sample key',{exact:true}).count(),1);
    assert.equal(await guide.getByText('Saved',{exact:true}).count(),1);
    assert.equal(await guide.getByText('Not listed here',{exact:true}).count(),2);
    assert.match(await guide.innerText(),/does not check live DNS, sign-in, or mail delivery/);
    assert.ok(!((await guide.innerText()).includes('replace-with-public-key')));
    assert.equal(await guide.getByRole('link',{name:'Review all saved DNS records',exact:true}).getAttribute('href'),'/services/10#dns-records');
    await fits(page);
});

test('saved DKIM conflicts open both saved record types in their zone without contacting DNS',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,dnsZones:true,dkimDnsZones:true});
    await page.goto(origin+'/services/11?mail_dns_fixture=dkim-conflict#mail-connection');
    const guide=page.locator('#saved-mail-dns-checklist');
    await guide.getByText('Saved email DNS checklist',{exact:true}).press('Enter');
    await guide.getByText('Review conflicting saved DKIM entries: a selector has both a key and a delegation',{exact:true}).waitFor();
    assert.doesNotMatch(await guide.innerText(),/signing-target|v=DKIM1/);
    const review=guide.getByRole('link',{name:'Review saved DKIM records',exact:true});
    await fits(page);
    const destination='/services/10?dns_host=._domainkey&dns_zone=first.example.invalid#dns-records';
    assert.equal(await review.getAttribute('href',{timeout:2500}),destination);
    assert.ok((await review.boundingBox()).height>=44);
    await follow(page,review,origin+destination);
    const dns=page.locator('#dns-records');
    const rows=dns.getByRole('list',{name:'Saved DNS records',exact:true}).getByRole('listitem');
    assert.equal(await rows.count(),2);
    const entries=(await rows.allTextContents()).join(' ');
    assert.match(entries,/TXT.*v=DKIM1/s);
    assert.match(entries,/CNAME.*signing-target[.]example[.]invalid/s);
    assert.doesNotMatch(entries,/SECOND-ZONE-TXT|mail[.]example[.]invalid/);
    assert.equal(await dns.locator('#saved-dns-zone').inputValue(),'first.example.invalid');
    assert.equal(await dns.locator('#saved-dns-host').inputValue(),'._domainkey');
    assert.equal(await dns.locator('#saved-dns-type').inputValue(),'');
    await fits(page);
});

test('saved email DNS conflict opens the owning website’s MX records without running a DNS check',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,mailDnsZones:true});
    await page.goto(origin+'/services/11?mail_dns_fixture=conflict#mail-connection');
    const guide=page.locator('#saved-mail-dns-checklist');
    await guide.getByText('Saved email DNS checklist',{exact:true}).press('Enter');
    const warning=guide.getByText('Review conflicting saved MX entries: no-mail and mail servers are both listed',{exact:true});
    await warning.waitFor();
    await fits(page);
    const link=guide.getByRole('link',{name:'Review saved MX records',exact:true});
    assert.equal(await link.getAttribute('href'),'/services/10?dns_type=MX&dns_zone=first.example.invalid#dns-records');
    assert.ok((await link.boundingBox()).height>=44);
    await Promise.all([page.waitForURL('**/services/10?dns_type=MX&dns_zone=first.example.invalid#dns-records'),link.press('Enter')]);
    const section=page.locator('#dns-records');
    await section.waitFor();
    assert.ok((await section.innerText()).includes('mail.example.invalid'));
    assert.ok(!(await section.innerText()).includes('selector._domainkey'));
    assert.ok(!(await section.innerText()).includes('other-mail.example.invalid'));
    assert.equal(await section.locator('#saved-dns-zone').inputValue(),'first.example.invalid');
});

test('an empty saved apex MX opens only its owning website zone for review without a DNS check',async t=>{
    const {page,context}=await environment(t,{width:320,theme:'dark',javascript:false,mailDnsZones:true,blankMx:true});
    const documents=[];
    context.on('request', request=>{
        if (request.isNavigationRequest()) documents.push([request.method(),new URL(request.url()).pathname]);
    });
    await page.goto(origin+'/services/11#mail-connection');
    const guide=page.locator('#saved-mail-dns-checklist');
    await guide.getByText('Saved email DNS checklist',{exact:true}).press('Enter');
    await guide.getByText('Review the saved MX destination or priority',{exact:true}).waitFor();
    assert.equal(await guide.getByText(/Review conflicting saved MX/).count(),0);
    await fits(page);
    const destination='/services/10?dns_type=MX&dns_zone=first.example.invalid#dns-records';
    const review=guide.getByRole('link',{name:'Review saved MX records',exact:true});
    assert.equal(await review.getAttribute('href'),destination);
    assert.ok((await review.boundingBox()).height>=44);
    await follow(page,review,origin+destination);
    const dns=page.locator('#dns-records');
    assert.equal(await dns.locator('#saved-dns-zone').inputValue(),'first.example.invalid');
    assert.equal(await dns.locator('#saved-dns-type').inputValue(),'MX');
    const rows=dns.getByRole('list',{name:'Saved DNS records',exact:true}).getByRole('listitem');
    assert.equal(await rows.count(),2);
    const summary=(await rows.allTextContents()).join(' ');
    assert.match(summary,/mail[.]example[.]invalid/);
    assert.doesNotMatch(summary,/other-mail[.]example[.]invalid|selector[.]_domainkey/);
    assert.deepEqual(documents,[['GET','/services/11'],['GET','/services/10']]);
});

test('mail setup shows the configured TLS mode for each protocol and omits disabled POP',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11?mail_profile=split#mail-connection');
    const settings=page.locator('#mail-connection');
    assert.match(await settings.innerText(),/IMAP security: SSL\/TLS/);
    assert.match(await settings.innerText(),/SMTP security: STARTTLS/);
    assert.doesNotMatch(await settings.innerText(),/POP|995/);
    await settings.getByText('Copy mail app settings',{exact:true}).press('Enter');
    const note=await settings.getByRole('textbox',{name:'Mail app setup note',exact:true}).inputValue();
    assert.match(note,/Outgoing \(SMTP\): mail\.example\.invalid:587/);
    assert.match(note,/IMAP security: SSL\/TLS/);
    assert.match(note,/SMTP security: STARTTLS/);
    assert.doesNotMatch(note,/POP|995|@/);
    await fits(page);
});


test('mail setup notes are readable and selectable on a 320px phone without JavaScript', async t => {
    const {page} = await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11#mail-connection');
    const settings=page.locator('#mail-connection');
    await settings.getByText('Copy mail app settings',{exact:true}).press('Enter');
    const note=settings.getByRole('textbox',{name:'Mail app setup note',exact:true});
    await note.waitFor();
    const content=await note.inputValue();
    assert.match(content,/Incoming \(IMAP\): mail\.example\.invalid:993/);
    assert.match(content,/Incoming \(POP\): mail\.example\.invalid:995/);
    assert.match(content,/Outgoing \(SMTP\): mail\.example\.invalid:465/);
    assert.match(content,/Security: SSL\/TLS/);
    assert.match(content,/Password is not included/);
    assert.doesNotMatch(content,/@/);
    assert.equal(await note.evaluate(input=>input.readOnly),true);
    assert.equal(await settings.getByRole('button',{name:'Copy settings',exact:true}).count(),0);
    await fits(page);
});

test('keyboard copy uses the real Clipboard API and falls back to manual selection on denial', async t => {
    const {page,context} = await environment(t,{width:1280,theme:'light'});
    await context.grantPermissions(['clipboard-read','clipboard-write'],{origin});
    await page.goto(origin+'/services/11#mail-connection');
    const settings=page.locator('#mail-connection');
    const summary=settings.getByText('Copy mail app settings',{exact:true});
    await summary.press('Enter');
    const note=settings.getByRole('textbox',{name:'Mail app setup note',exact:true});
    const button=settings.getByRole('button',{name:'Copy settings',exact:true});
    await button.press('Enter');
    await settings.getByText('Mail app settings copied.',{exact:true}).waitFor();
    assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),await note.inputValue());
    assert.equal(await button.evaluate(el=>document.activeElement===el),true);
    await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async()=>{throw new DOMException('denied','NotAllowedError');}}}));
    await button.press('Enter');
    await settings.getByText('Settings selected. Use your device’s Copy command.',{exact:true}).waitFor();
    assert.equal(await note.evaluate(el=>document.activeElement===el&&el.selectionStart===0&&el.selectionEnd===el.value.length),true);
    await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:()=>new Promise((resolve,reject)=>{window.rejectSettingsCopy=reject;})}}));
    await button.press('Enter');
    const otherControl=page.getByRole('heading',{name:'Saved mailboxes',exact:true});
    await otherControl.focus();
    await page.evaluate(()=>window.rejectSettingsCopy(new DOMException('denied','NotAllowedError')));
    const feedback=settings.locator('[data-mail-copy-status]');
    await feedback.filter({hasText:/Settings selected|Could not copy automatically/}).waitFor();
    assert.equal(await otherControl.evaluate(el=>el===document.activeElement),true);
    assert.match(await feedback.innerText(),/Could not copy automatically/);
    await fits(page);
});

test('mail connection and mailbox notes cannot overlap clipboard writes or report a superseded copy',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark'});
    await page.goto(origin+'/services/11#mail-connection');
    const generic=page.locator('#mail-connection');
    const active=page.getByRole('region',{name:'info@first.example.invalid',exact:true});
    await generic.getByText('Copy mail app settings',{exact:true}).press('Enter');
    await active.getByText('Set up this mailbox in a mail app',{exact:true}).press('Enter');
    const genericButton=generic.getByRole('button',{name:'Copy settings',exact:true});
    const mailboxButton=active.getByRole('button',{name:'Copy settings',exact:true});
    const genericFeedback=generic.locator('[data-mail-copy-status]');
    const mailboxFeedback=active.locator('[data-mail-copy-status]');
    const genericValue=await generic.getByRole('textbox',{name:'Mail app setup note'}).inputValue();
    const mailboxValue=await active.getByRole('textbox',{name:'Mail app setup note'}).inputValue();
    assert.doesNotMatch(genericValue,/@/);
    assert.match(mailboxValue,/Username: info@first.example.invalid/);
    await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{
        writeText:value=>new Promise((resolve,reject)=>(window.mailCopyRequests??=[]).push({value,resolve,reject}))
    }}));
    await genericButton.press('Enter');
    await page.waitForFunction(()=>window.mailCopyRequests?.length===1);
    await mailboxButton.press('Enter');
    assert.equal(await page.evaluate(()=>window.mailCopyRequests.length),1);
    assert.match(await mailboxFeedback.innerText(),/Copy not started/);
    await page.evaluate(()=>window.mailCopyRequests[0].resolve());
    await genericFeedback.filter({hasText:'Mail app settings copied.'}).waitFor();
    assert.equal(await page.evaluate(()=>window.mailCopyRequests[0].value),genericValue);
    await mailboxButton.press('Enter');
    await page.waitForFunction(()=>window.mailCopyRequests?.length===2);
    assert.equal(await genericFeedback.innerText(),'');
    assert.equal(await page.evaluate(()=>window.mailCopyRequests[1].value),mailboxValue);
    await active.getByText('Set up this mailbox in a mail app',{exact:true}).press('Enter');
    await page.evaluate(()=>window.mailCopyRequests[1].reject(new DOMException('denied','NotAllowedError')));
    assert.equal(await active.getByText('Set up this mailbox in a mail app',{exact:true}).evaluate(el=>el===document.activeElement),true);
    await active.getByText('Set up this mailbox in a mail app',{exact:true}).press('Enter');
    assert.match(await mailboxFeedback.innerText(),/Could not copy automatically/);
    assert.equal(await genericFeedback.innerText(),'');
    await fits(page);
});

test('mailbox domain filter selects the exact saved domain at 320px without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/25#business-email');
    const mailbox=page.getByRole('search',{name:'Find a mailbox'});
    await mailbox.getByRole('combobox',{name:'Mailbox domain'}).selectOption('second.example.invalid');
    await mailbox.getByRole('button',{name:'Find'}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('mailbox_domain')==='second.example.invalid'&&url.hash==='#business-email');
    await page.getByText('Showing 1 of 2 saved mailboxes.',{exact:true}).waitFor();
    const selected=page.getByRole('region',{name:'billing@second.example.invalid',exact:true});
    assert.ok(await selected.locator('input[name="mailbox_domain"][value="second.example.invalid"]').count()>0);
    assert.equal(await page.getByRole('region',{name:'info@first.example.invalid',exact:true}).count(),0);
    await mailbox.getByRole('link',{name:'Show all mailboxes'}).press('Enter');
    await page.waitForURL(origin+'/services/25#business-email');
    assert.equal(await page.getByRole('region',{name:'info@first.example.invalid',exact:true}).count(),1);
    await fits(page);
});

test('saved DNS export link reflects the displayed filters on a phone without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/10?dns_type=TXT&dns_host=selector#dns-records');
    const dns=page.locator('#dns-records');
    const exportLink=dns.getByRole('link',{name:'Download shown DNS records (.csv)',exact:true});
    assert.equal(await exportLink.getAttribute('href'),'/services/10?download_dns=1&dns_type=TXT&dns_host=selector');
    assert.ok((await exportLink.boundingBox()).height>=44);
    assert.equal(await dns.getByRole('list',{name:'Saved DNS records'}).getByRole('listitem').count(),1);
    await dns.getByRole('link',{name:'Show all saved records',exact:true}).press('Enter');
    await page.waitForURL(origin+'/services/10#dns-records');
    assert.equal(await exportLink.getAttribute('href'),'/services/10?download_dns=1');
    await page.goto(origin+'/services/10?dns_type=TXT&dns_host=no-matches#dns-records');
    assert.equal(await exportLink.count(),0);
    await fits(page);
});

for (const [width, javascript] of [[320, false], [1280, true]]) test(`active mailbox has its own safe setup note at ${width}px`, async t => {
    const {page, context} = await environment(t,{width, theme:'dark', javascript});
    if (javascript) await context.grantPermissions(['clipboard-read','clipboard-write'],{origin});
    await page.goto(origin+'/services/11#mailbox-address-31');
    const active = page.getByRole('region',{name:'info@first.example.invalid',exact:true});
    const suspended = page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    const summary = active.getByText('Set up this mailbox in a mail app',{exact:true});
    await summary.press('Enter');
    const note = active.getByRole('textbox',{name:'Mail app setup note',exact:true});
    const value = await note.inputValue();
    assert.match(value,/^Username: info@first\.example\.invalid$/m);
    assert.match(value,/Incoming \(IMAP\): mail\.example\.invalid:993/);
    assert.match(value,/Outgoing \(SMTP\): mail\.example\.invalid:465/);
    assert.doesNotMatch(value,/billing@|\/private\/|fixture-31/);
    assert.equal(await note.evaluate(el=>el.readOnly),true);
    assert.equal(await suspended.getByText('Set up this mailbox in a mail app',{exact:true}).count(),0);
    const button = active.getByRole('button',{name:'Copy settings',exact:true});
    if (javascript) {
        await button.press('Enter');
        await active.getByText('Mail app settings copied.',{exact:true}).waitFor();
        assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),value);
    } else {
        assert.equal(await button.count(),0);
    }
    await fits(page);
    await page.goto(origin+'/services/11?mailbox_fixture=held#mailbox-address-31');
    assert.equal(await page.getByText('Set up this mailbox in a mail app',{exact:true}).count(),0);
    await page.goto(origin+'/services/11?mailbox_fixture=missing#mailbox-address-31');
    assert.equal(await page.getByText('Set up this mailbox in a mail app',{exact:true}).count(),0);
});


for (const width of [390, 1280]) test(`linked forwarding offers only the ready inbox at ${width}px`, async t => {
    const {page} = await environment(t,{width,javascript:false});
    await page.goto(origin + '/services/11?forwarder_pilot_fixture=1#forwarders');
    const forwards = page.locator('#forwarders');
    const select = forwards.getByLabel('Destination',{exact:true});
    assert.deepEqual(await select.locator('option').evaluateAll(items=>items.map(item=>item.value)),['','info@first.example.invalid']);
    await select.focus();
    await page.keyboard.press('ArrowDown');
    assert.equal(await select.inputValue(),'info@first.example.invalid');
    assert.equal(await forwards.getByRole('button',{name:'Create forwarder',exact:true}).isVisible(),true);
    assert.match(await forwards.locator('#new-forwarder-destination-help').textContent(),/does not use another inbox slot or verify delivery/);
    await fits(page);
    await page.goto(origin + '/services/12#forwarders');
    assert.equal(await forwards.getByRole('button',{name:'Create forwarder',exact:true}).count(),0);
    assert.match(await forwards.innerText(),/Create and activate an inbox/);
});

for (const [width, theme, javascript] of [[320,'dark',false],[1440,'light',true]]) {
    test(`forwarder replacement stays legible and uses all eligible saved inboxes at ${width}px`, async t => {
        const {page} = await environment(t,{width,theme,javascript});
        await page.goto(origin+'/services/11?replacement_fixture=ready&mailbox_search=billing&forwarder_search=sales#forwarders');
        const row = page.locator('#forwarder-address-71');
        const summary = row.getByText('Change destination',{exact:true});
        const openDestination = async () => {
            // Chromium can finish document load before native fragment focus
            // lands. Wait for that focus before activating the details summary.
            await page.waitForLoadState('load');
            await page.locator('#forwarders').and(page.locator(':focus')).waitFor({state:'attached'});
            await summary.focus();
            await summary.and(page.locator(':focus')).waitFor({state:'visible'});
            await page.keyboard.press('Enter');
            await row.locator('details[open]').waitFor({state:'visible'});
        };
        await openDestination();
        const select = row.getByRole('combobox',{name:'New destination inbox'});
        const target = 'a'.repeat(48)+'@first.example.invalid';
        assert.deepEqual(await select.locator('option').evaluateAll(options=>options.map(option=>option.value)),['',target]);
        assert.equal(await select.inputValue(),'');
        assert.equal(await select.evaluate(el=>el.validity.valueMissing),true);
        assert.match(await row.innerText(),/Currently forwards to info@first.example.invalid/);
        assert.ok(await row.getByText('Paused',{exact:true}).isVisible());
        await select.focus();
        await page.keyboard.press('End');
        const form = row.locator('form').filter({has:page.getByRole('combobox',{name:'New destination inbox'})});
        assert.equal(await form.getAttribute('action'),'/services/11/forwarders/71/destination');
        assert.equal(await form.evaluate(el=>new FormData(el).get('saved_destination')),'info@first.example.invalid');
        assert.equal(await form.evaluate(el=>new FormData(el).get('destination_address')),target);
        assert.equal(await form.evaluate(el=>new FormData(el).get('mailbox_search')),'billing');
        assert.equal(await form.evaluate(el=>new FormData(el).get('forwarder_search')),'sales');
        assert.ok((await select.boundingBox()).height>=44);
        assert.ok((await row.getByRole('button',{name:'Save destination'}).boundingBox()).height>=44);
        await assertContrast(page,'#forwarder-address-71 details summary,#forwarder-address-71 details form p,#forwarder-address-71 details label,#forwarder-address-71 details select,#forwarder-address-71 details button',6);
        await fits(page);
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        await fits(page);
        await page.goto(origin+'/services/11?replacement_fixture=none#forwarders');
        await openDestination();
        assert.equal(await row.getByRole('combobox').count(),0);
        assert.equal(await row.getByRole('button',{name:'Save destination'}).count(),0);
        assert.ok(await row.getByText(/No other eligible saved inbox/).isVisible());
        await row.getByRole('link',{name:'Review saved mailboxes'}).press('Enter');
        await page.waitForURL(url=>url.hash==='#saved-mailboxes');
        assert.equal(await page.locator(':focus').getAttribute('id'),'saved-mailboxes');
    });
}

for (const [state,title] of [['queued','Email setup is in progress'], ['failed','Email setup needs attention']]) {
    test(`Email setup explains saved ${state} state without opening another order`, async t => {
        const {page} = await environment(t, {width:320, theme:'dark', javascript:false, emailSetupState:state});
        await page.goto(origin+'/services/11');
        const control = page.locator('summary').filter({hasText:/^Review email setup/});
        await control.press('Enter');
        const setup = page.locator('#email-setup');
        assert.ok(await setup.getByText(title,{exact:true}).isVisible());
        assert.doesNotMatch(await setup.innerText(),/Synthetic private email setup error/);
        assert.equal(await setup.getByRole('link',{name:'Review unpaid invoices',exact:true}).count(),0);
        assert.equal(await page.getByRole('button',{name:'Create mailbox',exact:true}).count(),0);
        const action = setup.getByRole('link',{name:'Review email service activity',exact:true});
        assert.ok((await action.boundingBox()).height >= 44);
        await action.focus();
        assert.equal(await action.evaluate(el=>el===document.activeElement),true);
        assert.notEqual(await action.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
        const destination = origin+'/services/11#service-activity';
        assert.equal(new URL(await action.getAttribute('href'), origin).href,destination);
        await Promise.all([page.waitForURL(destination,{waitUntil:'domcontentloaded'}),action.press('Enter')]);
        assert.equal(await page.getByRole('region',{name:'Service activity',exact:true}).evaluate(el=>el===document.activeElement),true);
        await fits(page);
    });
}

test('saved mailbox storage distinguishes measured zero, stale samples and missing evidence at 320px',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11?storage_fixture=fresh#saved-mailboxes');
    const active=page.getByRole('region',{name:'info@first.example.invalid',exact:true});
    const suspended=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    assert.match(await active.innerText(),/Recorded storage use: 0 MiB of 1,024 MiB/);
    assert.match(await active.innerText(),/not a live reading/);
    assert.equal(await active.locator('time').getAttribute('datetime'),'2026-12-08T07:00:00Z');
    assert.match(await suspended.innerText(),/no verified measurement saved/);
    assert.doesNotMatch(await suspended.innerText(),/Recorded storage use/);
    await page.goto(origin+'/services/11?storage_fixture=stale#saved-mailboxes');
    assert.match(await active.innerText(),/less than 0.1 MiB of 1,024 MiB/);
    assert.match(await active.innerText(),/more than 24 hours old/);
    await fits(page);
    await page.goto(origin+'/services/11#saved-mailboxes');
    assert.doesNotMatch(await active.innerText(),/recorded storage use|verified measurement saved/i);
});

test('mailbox capacity warns only from recent verified samples at 320px',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    const active=page.getByRole('region',{name:'info@first.example.invalid',exact:true});
    const suspended=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    for(const [sample,label] of [['near','Near the mailbox limit when measured'],['reached','At or above the mailbox limit when measured']]){
        await page.goto(origin+'/services/11?storage_fixture='+sample+'#saved-mailboxes');
        assert.ok(await active.getByText(label,{exact:true}).isVisible());
        assert.match(await active.innerText(),/does not confirm a delivery problem/);
        assert.equal(await suspended.getByText(/mailbox limit when measured/).count(),0);
        await fits(page);
    }
    await page.goto(origin+'/services/11?storage_fixture=just-under#saved-mailboxes');
    assert.match(await active.innerText(),/Recorded storage use: just under the 1,024 MiB limit/);
    assert.ok(await active.getByText('Near the mailbox limit when measured',{exact:true}).isVisible());
    assert.equal(await active.getByText('At or above the mailbox limit when measured',{exact:true}).count(),0);
    await page.goto(origin+'/services/11?storage_fixture=old-reached#saved-mailboxes');
    assert.match(await active.innerText(),/more than 24 hours old/);
    assert.equal(await active.getByText(/mailbox limit when measured/).count(),0);
});

test('storage review opens only recent mailbox warnings by keyboard at 320px',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,mailboxStorageFixture:'near'});
    await page.goto(origin+'/services/11#saved-mailboxes');
    const review=page.getByRole('region',{name:'Mailbox storage to review',exact:true});
    assert.match(await review.innerText(),/1 mailbox has a recent saved storage warning/);
    const open=review.getByRole('link',{name:'Show mailboxes with storage warnings',exact:true});
    assert.ok((await open.boundingBox()).height>=44);
    await follow(page,open,origin+'/services/11?mailbox_storage=review#saved-mailboxes');
    const active=page.getByRole('region',{name:'info@first.example.invalid',exact:true});
    const suspended=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    assert.equal(await active.count(),1);
    assert.equal(await suspended.count(),0);
    const search=page.getByRole('search',{name:'Find a mailbox'});
    await search.getByRole('searchbox',{name:'Find a mailbox'}).fill('billing');
    await search.getByRole('button',{name:'Find',exact:true}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('mailbox_storage')==='review'&&url.searchParams.get('mailbox_search')==='billing');
    assert.match(await page.locator('main').innerText(),/No matching mailbox has a recent saved storage warning/);
    await follow(page,review.getByRole('link',{name:'Clear storage review filter',exact:true}),origin+'/services/11?mailbox_search=billing#saved-mailboxes');
    assert.equal(await suspended.count(),1);
    assert.equal(await active.count(),0);
    await fits(page);
});

test('mailbox storage review keeps matching filters and offers a direct route when none match',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,mailboxStorageFixture:'near'});
    const kept='mailbox_search=billing&mailbox_state=suspended&mailbox_domain=first.example.invalid&forwarder_search=contact';
    const shown=origin+'/services/11?'+kept+'#saved-mailboxes';
    const filtered=origin+'/services/11?mailbox_storage=review&'+kept+'#saved-mailboxes';
    await page.goto(shown);
    const review=page.getByRole('region',{name:'Mailbox storage to review',exact:true});
    const open=review.getByRole('link',{name:'Show storage warnings in these results',exact:true});
    const all=review.getByRole('link',{name:'Show all storage warnings',exact:true});
    const active=page.getByRole('region',{name:'info@first.example.invalid',exact:true});
    const suspended=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    assert.equal(await suspended.count(),1);
    assert.equal(await active.count(),0);
    assert.equal(await open.count(),0,'Do not offer a shortcut to an empty filtered result');
    assert.match(await review.innerText(),/No storage warnings match your mailbox filters/);
    assert.ok((await all.boundingBox()).height>=44);
    await follow(page,all,origin+'/services/11?mailbox_storage=review&forwarder_search=contact#saved-mailboxes');
    assert.equal(await active.count(),1);
    assert.equal(await suspended.count(),0);
    assert.equal(await all.count(),0);
    await page.goto(filtered);
    assert.match(await page.locator('main').innerText(),/No matching mailbox has a recent saved storage warning/);
    const clear=review.getByRole('link',{name:'Clear storage review filter',exact:true});
    assert.equal(await clear.getAttribute('href'),new URL(shown).pathname+new URL(shown).search+'#saved-mailboxes');
    const beforeClear=page.url();
    try {
        await followFromFocusedFragment(page,page.locator('#saved-mailboxes'),clear,shown);
        await suspended.waitFor({state:'visible'});
        await page.getByRole('link',{name:'Clear storage review filter',exact:true}).waitFor({state:'detached'});
    } catch (error) {
        console.error('MAILBOX_STORAGE_CLEAR_NAV',{before:beforeClear, expected:shown, actual:page.url(),
            mailboxes:await page.locator('#saved-mailboxes [aria-label]').count()});
        throw error;
    }
    assert.equal(await suspended.count(),1);
    const matches=kept.replace('search=billing','search=info').replace('state=suspended','state=active');
    await page.goto(origin+'/services/11?'+matches+'#saved-mailboxes');
    assert.match(await review.innerText(),/1 warning matches your mailbox filters/);
    await follow(page,open,origin+'/services/11?mailbox_storage=review&'+matches+'#saved-mailboxes');
    assert.equal(await active.count(),1);
    assert.equal(await suspended.count(),0);
    await fits(page);
});

test('an unconfigured mailbox storage pilot cannot be enabled by a review query',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    await page.goto(origin+'/services/11?mailbox_storage=review#saved-mailboxes');
    assert.equal(await page.getByRole('region',{name:'Mailbox storage to review'}).count(),0);
    assert.equal(await page.getByRole('region',{name:'info@first.example.invalid',exact:true}).count(),1);
    assert.equal(await page.getByRole('region',{name:'billing@first.example.invalid',exact:true}).count(),1);
});

test('a saved order opens its exact invoice, including older paid history, without a payment banner',async t=>{
    const {page}=await environment(t,{width:320,javascript:false,invoiceHistory:true});
    await page.goto(origin+'/dashboard?invoice_search=%23101#invoice-101');
    const history=page.getByRole('region',{name:'Invoice history',exact:true});
    const invoice=history.locator('#invoice-101');
    await invoice.waitFor();
    assert.equal(await page.locator('.site-dashboard-record[id^="invoice-"]').count(),1);
    assert.equal(await page.locator(':focus').getAttribute('id'),'invoice-101');
    assert.equal(await page.getByText('Payment confirmed. This invoice is paid.').count(),0);
    assert.equal(await invoice.getByRole('button',{name:/Pay/}).count(),0);
    assert.equal(await page.getByRole('searchbox',{name:'Find by invoice number or billed service'}).inputValue(),'#101');
    await page.goto(origin+'/dashboard?invoice_search=%23130#invoice-130');
    await page.locator('#invoice-130').waitFor();
    assert.equal(await page.locator('.site-dashboard-record[id^="invoice-"]').count(),1);
    assert.equal(await page.locator(':focus').getAttribute('id'),'invoice-130');
    assert.equal(await page.getByText(/Payment has not been confirmed yet/).count(),0);
    await page.goto(origin+'/dashboard?invoice_search=%23999#invoice-999');
    assert.equal(await page.locator('.site-dashboard-record[id^="invoice-"]').count(),0);
    await fits(page);
});

test('review saved invoice charges and return to the exact invoice without JavaScript at 320px',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    await page.goto(origin+'/dashboard#invoice-130');
    const link=page.getByRole('link',{name:'Review charges for invoice #130'});
    assert.ok((await link.boundingBox()).height>=44);
    await follow(page,link,origin+'/billing/invoices/130');
    await page.getByRole('heading',{name:'Invoice #130',exact:true}).waitFor();
    const charges=page.getByRole('region',{name:'Saved charges'});
    assert.match(await charges.innerText(),/Website hosting <North>[\s\S]*10.00 USD/);
    assert.match(await charges.innerText(),/Business email \(2 inboxes\)[\s\S]*9.00 USD/);
    assert.equal(await page.locator('main form').count(),0);
    assert.equal(await page.getByRole('button',{name:'Print or save PDF'}).count(),0);
    assert.match(await page.locator('main').innerText(),/Use your browser’s Print menu/);
    await fits(page);
    await follow(page,page.getByRole('link',{name:'Back to this invoice on the dashboard'}),origin+'/dashboard?invoice_search=%23130#invoice-130');
    assert.equal(await page.locator('#invoice-130').count(),1);
    assert.equal(await page.locator('#invoice-129').count(),0);
});


for (const [width, theme, path, expected] of [
    [320, 'dark', '130?invoice_fixture=difference', /Saved charges add up to 18\.99 USD/],
    [768, 'light', '125', /2027-01-01 00:00:00 UTC/],
    [1200, 'dark', '132?invoice_fixture=held', /hold is recorded/],
]) {
    test(`invoice print keeps the recorded amounts and context without the account menu at ${width}px`, async t => {
        const {page} = await environment(t, {width, theme, invoiceHistory: true});
        await page.addInitScript(() => {
            window.printCalls = 0;
            window.print = () => { window.printCalls++; };
        });
        await page.goto(origin + '/billing/invoices/' + path);
        const invoice = page.getByRole('region', {name: 'Saved invoice', exact: true});
        const original = await invoice.innerText();
        assert.match(original, /Invoice total\s+[0-9.]+ USD/);
        assert.match(original, /Due date\s+2026-12-/);
        if (path === '125') assert.match(original, /Paid\s+2026-12-01/);
        await fits(page);
        const print = page.getByRole('button', {name: 'Print or save PDF'});
        assert.ok((await print.boundingBox()).height >= 44);
        assert.equal(await page.evaluate(() => window.printCalls), 0);
        await print.press('Enter');
        assert.equal(await page.evaluate(() => window.printCalls), 1);
        assert.equal(page.url(), origin + '/billing/invoices/' + path);
        await page.emulateMedia({media: 'print'});
        for (const selector of ['.site-sidebar', '.site-product-bar', '.site-invoice-actions', '.site-invoice-guide']) {
            assert.equal(await page.locator(selector).isVisible(), false, selector);
        }
        assert.equal(await invoice.isVisible(), true);
        const copy = await page.locator('body').innerText();
        assert.equal(await page.locator('.site-invoice-imprint').innerText(), 'SiteCritter');
        assert.match(copy, expected);
        assert.match(copy, /Saved charges/);
        assert.doesNotMatch(copy, /Sign out|Synthetic Owner|PRIVATE_INVOICE_HOLD_NOTE|What does this invoice tell me/);
        const pdf = await page.pdf({format: 'A4'});
        assert.equal(pdf.subarray(0, 5).toString(), '%PDF-');
        await page.emulateMedia({media: 'screen'});
        assert.equal(await invoice.innerText(), original);
        assert.ok(await print.isVisible());
        await fits(page);
    });
}

test('printed invoice keeps the saved payment review warning with both evidence types', async t => {
    const {page} = await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    for (const [path,status] of [['130?payment_review=record','unpaid'],['132?payment_review=date','overdue']]) {
        await page.goto(origin+'/billing/invoices/'+path);
        const notice = page.getByText('This invoice still shows '+status+', but payment information is already recorded. Check with support before paying again.',{exact:true});
        assert.equal(await notice.isVisible(),true);
        await page.emulateMedia({media:'print'});
        assert.equal(await notice.isVisible(),true,'A printed copy must not omit the warning about existing payment evidence');
        assert.match(await page.locator('body').innerText(),/Check with support before paying again/);
        assert.equal(await page.locator('main form').count(),0);
        const pdf = await page.pdf({format:'A4'});
        assert.equal(pdf.subarray(0,5).toString(),'%PDF-');
        await page.emulateMedia({media:'screen'});
        assert.equal(await notice.isVisible(),true);
    }
    await page.goto(origin+'/billing/invoices/130');
    assert.equal(await page.getByText(/Check with support before paying again/).count(),0);
});

test('browser printing without JavaScript retains the configured platform identity and no account chrome', async t => {
    const {page} = await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    await page.goto(origin+'/billing/invoices/130?invoice_brand=1');
    const imprint = page.locator('.site-invoice-imprint');
    assert.equal(await imprint.isVisible(),false);
    await page.emulateMedia({media:'print'});
    assert.equal(await imprint.isVisible(),true,'Printed invoice must identify its configured platform without running script');
    assert.equal(await imprint.innerText(),'North & Field Studio');
    assert.match(await page.locator('body').innerText(),/Invoice #130/);
    assert.doesNotMatch(await page.locator('body').innerText(),/Synthetic Owner|Sign out/);
    assert.equal((await page.pdf({format:'A4'})).subarray(0,5).toString(),'%PDF-');
});

test('a saved invoice total stays unchanged when recorded charges differ by a cent',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    await page.goto(origin+'/billing/invoices/130?invoice_fixture=difference');
    const amount=page.getByRole('region',{name:'Saved invoice',exact:true});
    const charges=page.getByRole('region',{name:'Saved charges',exact:true});
    assert.match(await amount.innerText(),/Invoice total\s+19.00 USD/);
    assert.match(await charges.innerText(),/Saved charges add up to 18.99 USD/);
    assert.match(await charges.innerText(),/0.01 USD less than the saved invoice total/);
    assert.equal(await page.locator('main form').count(),0);
    await fits(page);
    await follow(page,page.getByRole('link',{name:'Back to this invoice on the dashboard'}),origin+'/dashboard?invoice_search=%23130#invoice-130');
    assert.equal(await page.locator('#invoice-130').count(),1);
});

for(const [maintenance,heading] of [
    ['upcoming','Planned maintenance'], ['active','Scheduled maintenance window now'], ['expired',null],
])test('panel maintenance '+maintenance+' leaves the mobile workspace usable without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,maintenance});
    await page.goto(origin+'/dashboard');
    const panel=page.locator('main #panel-maintenance-heading');
    if(heading===null){assert.equal(await panel.count(),0);}
    else{
        const notice=page.getByRole('complementary',{name:heading,exact:true});
        await notice.waitFor();
        const times=notice.locator('time');
        assert.equal(await times.count(),2);
        for(const date of await times.evaluateAll(nodes=>nodes.map(el=>[el.getAttribute('datetime'),el.textContent]))) {
            assert.match(date[0],/^20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$/);
            assert.match(date[1],/ UTC$/);
        }
        assert.match(await notice.innerText(),/Some services may be unavailable/);
        assert.equal(await notice.locator('form,button').count(),0);
    }
    assert.ok(await page.locator('#sitecritter-app-main').getByRole('heading',{level:1}).count()>0);
    await fits(page);
});

test('an open renewal links to the exact website without starting checkout',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    await page.goto(origin+'/billing/invoices/132');
    await page.getByRole('heading',{name:'Invoice #132',exact:true}).waitFor();
    const service=page.getByRole('region',{name:'Service on this invoice'});
    assert.match(await service.innerText(),/Payment has not been recorded/);
    assert.equal(await page.getByRole('region',{name:'Service after renewal'}).count(),0);
    assert.equal(await page.locator('main form').count(),0);
    const link=service.getByRole('link',{name:'Open service #10',exact:true});
    assert.equal(await link.getAttribute('href'),'/services/10');
    assert.ok((await link.boundingBox()).height>=44);
    await fits(page);
    await follow(page,link,origin+'/services/10');
    await page.getByRole('heading',{name:'First website',exact:true}).first().waitFor();
});

test('paid renewal keeps invoice and service restoration separate at 320px without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    await page.goto(origin+'/billing/invoices/131');
    await page.getByRole('heading',{name:'Invoice #131',exact:true}).waitFor();
    const service=page.getByRole('region',{name:'Service after renewal'});
    assert.match(await service.innerText(),/Restoration is in progress.*may still be unavailable/);
    const link=service.getByRole('link',{name:'Open service #11',exact:true});
    assert.equal(await link.getAttribute('href'),'/services/11');
    assert.equal(await page.locator('main form').count(),0);
    await fits(page);
    await follow(page,link,origin+'/services/11');
    await page.getByRole('heading',{name:'First email service',exact:true}).first().waitFor();
});


test('held renewals show paid and due invoices without exposing private hold details or opening checkout',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,invoiceHistory:true});
    for(const [invoice,serviceId,heading] of [[132,10,'Service on this invoice'],[131,11,'Service after renewal']]){
        await page.goto(origin+'/billing/invoices/'+invoice+'?invoice_fixture=held');
        const service=page.getByRole('region',{name:heading,exact:true});
        assert.match(await service.innerText(),/service hold is (still )?recorded/i);
        if(invoice===131) assert.match(await service.innerText(),/The invoice is paid/);
        else assert.match(await service.innerText(),/Payment has not been recorded/);
        assert.doesNotMatch(await page.locator('main').innerText(),/PRIVATE_INVOICE_HOLD_NOTE|active and up to date/);
        assert.equal(await page.locator('main form, a[href="/services/900"]').count(),0);
        const link=service.getByRole('link',{name:'Open service #'+serviceId,exact:true});
        assert.equal(await link.getAttribute('href'),'/services/'+serviceId);
        await fits(page);
        await follow(page,link,origin+'/services/'+serviceId);
    }
});

test('unverified registrar records lead to the exact owned domain without submitting a renewal',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    await page.goto(origin+'/services/17?registrar_record_fixture=1&domain_search=first#domains');
    const review=page.getByRole('region',{name:'Registrar records to check',exact:true});
    assert.match(await review.innerText(),/Last registrar update did not complete.*Previous saved expiry: 2026-11-01/s);
    assert.match(await review.innerText(),/second.example.invalid.*No usable expiry date on record/s);
    assert.doesNotMatch(await page.locator('#domains').innerText(),/PRIVATE_REGISTRAR_DIAGNOSTIC|0000-00-00/);
    const unresolved=page.locator('#connected-domain-21');
    assert.match(await unresolved.innerText(),/Previous saved registrar expiry: 2026-11-01/);
    assert.match(await unresolved.innerText(),/Renewal requests are paused/);
    assert.equal(await unresolved.getByRole('button',{name:'Renew',exact:true}).count(),0);
    assert.equal(await unresolved.getByRole('button',{name:'Sync registrar',exact:true}).count(),1);
    assert.equal(await page.locator('#connected-domain-22').count(),0);
    const exact=review.getByRole('link',{name:'second.example.invalid',exact:true});
    assert.ok((await exact.boundingBox()).height>=44);
    await fits(page);
    await follow(page,exact,origin+'/services/17#connected-domain-22');
    assert.equal(await page.locator('#connected-domain-22').evaluate(el=>el===document.activeElement),true);
});

test('a completed but unpaid checkout points to the saved invoice without asserting payment', async t => {
    const {page} = await environment(t, {width: 390, javascript: false, invoiceHistory: true});
    await page.goto(origin + '/dashboard?checkout_invoice=130&payment=pending#invoice-130');
    const unpaid = page.locator('#invoice-130');
    assert.equal(await unpaid.getByText(/awaiting payment confirmation/).count(), 1);
    assert.equal(await unpaid.getByText('Payment confirmed. This invoice is paid.').count(), 0);
    await page.goto(origin + '/dashboard?checkout_invoice=101&payment=pending#invoice-101');
    assert.equal(await page.locator('#invoice-101').getByText('Payment confirmed. This invoice is paid.').count(), 1);
    assert.equal(await page.getByText(/awaiting payment confirmation/).count(), 0);
    await page.goto(origin + '/dashboard?checkout_invoice=999&payment=pending#invoice-999');
    assert.equal(await page.getByText(/awaiting payment confirmation/).count(), 0);
    await fits(page);
});


for (const [websiteHoldState,title] of [
    ['on_hold','Website delivery is on hold'],
    ['reactivating','Website reactivation is in progress'],
]) test('dashboard opens the exact service hold for '+websiteHoldState+' at 320px',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,websiteHoldState});
    await page.goto(origin+'/dashboard');
    const next=page.getByRole('region',{name:title,exact:true});
    await next.getByRole('heading',{name:title,exact:true}).waitFor();
    assert.doesNotMatch(await page.locator('main').innerText(),/Internal hold fixture|customer-record/);
    await fits(page);
    await follow(page,next.getByRole('link',{name:'Review the service hold',exact:true}),origin+'/services/10#service-hold');
    const hold=page.locator('#service-hold');
    assert.match(await hold.innerText(),/This service has a hold on record/);
    assert.equal(await hold.evaluate(el=>el===document.activeElement),true);
    assert.doesNotMatch(await page.locator('main').innerText(),/Internal hold fixture|customer-record/);
    await fits(page);
});

test('Customer hold notice links to the service and never exposes the staff note',async t=>{
    const {page}=await environment(t,{width:390,javascript:false});
    for (const mode of ['with-note','without-note']) {
        await page.goto(origin+'/services/10?hold_notice_fixture='+mode);
        const hold=page.locator('#service-hold');
        assert.match(await hold.innerText(),/This service has a hold on record/);
        assert.doesNotMatch(await page.locator('main').innerText(),/Internal hold fixture|customer-record/);
        const link=page.getByRole('link',{name:'Review the service hold',exact:true});
        await Promise.all([page.waitForURL('**#service-hold'),link.press('Enter')]);
        assert.equal(await hold.isVisible(),true);
    }
});

test('saved DMARC warnings open only matching TXT records in the affected zone',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,dmarcZones:true});
    await page.goto(origin+'/services/11#mail-connection');
    const guide=page.locator('#saved-mail-dns-checklist');
    await guide.getByText('Saved email DNS checklist',{exact:true}).press('Enter');
    await guide.getByText('Review multiple saved DMARC entries',{exact:true}).waitFor();
    assert.doesNotMatch(await guide.innerText(),/v=DMARC1/i);
    const review=guide.getByRole('link',{name:'Review saved DMARC records',exact:true});
    const target='/services/10?dns_type=TXT&dns_host=_dmarc&dns_zone=first.example.invalid#dns-records';
    assert.equal(await review.getAttribute('href',{timeout:2500}),target);
    assert.ok((await review.boundingBox()).height>=44);
    await Promise.all([page.waitForURL(origin+target,{waitUntil:'commit'}),review.press('Enter')]);
    const dns=page.locator('#dns-records');
    const rows=dns.getByRole('list',{name:'Saved DNS records',exact:true}).getByRole('listitem');
    await rows.first().waitFor();
    assert.equal(await rows.count(),2);
    const entries=(await rows.allTextContents()).join(' ');
    assert.match(entries,/v=DMARC1; p=none/);
    assert.match(entries,/v=DMARC1; p=reject/);
    assert.doesNotMatch(entries,/quarantine|not-txt|selector[.]_domainkey|mail[.]example[.]invalid/);
    assert.equal(await dns.locator('#saved-dns-zone').inputValue(),'first.example.invalid');
    assert.equal(await dns.locator('#saved-dns-type').inputValue(),'TXT');
    assert.equal(await dns.locator('#saved-dns-host').inputValue(),'_dmarc');
    await fits(page);
});

test('saved email DNS checklist labels DMARC policy and testing without exposing reports',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
    await page.goto(origin+'/services/11?mail_dns_fixture=dmarc#mail-connection');
    const guide=page.locator('#saved-mail-dns-checklist');
    await guide.getByText('Saved email DNS checklist',{exact:true}).press('Enter');
    await guide.getByText('Saved policy: reject requested; testing mode requested',{exact:true}).waitFor();
    assert.doesNotMatch(await guide.innerText(),/PRIVATE_REPORT/);
    assert.match(await guide.innerText(),/does not check live DNS, sign-in, or mail delivery/);
    assert.equal(await guide.locator('form').count(),0);
    await fits(page);
});


test('multiple saved SPF records open saved TXT in the affected zone without JavaScript',async t=>{
    const {page}=await environment(t,{width:320,theme:'dark',javascript:false,spfZones:true});
    await page.goto(origin+'/services/11#mail-connection');
    const guide=page.locator('#saved-mail-dns-checklist');
    await guide.getByText('Saved email DNS checklist',{exact:true}).press('Enter');
    await guide.getByText('Review multiple saved SPF entries',{exact:true}).waitFor();
    assert.doesNotMatch(await guide.innerText(),/v=spf1/i);
    const review=guide.getByRole('link',{name:'Review saved TXT records for SPF',exact:true});
    const target='/services/10?dns_type=TXT&dns_zone=first.example.invalid#dns-records';
    assert.equal(await review.count(),1);
    assert.equal(await review.getAttribute('href'),target);
    assert.ok((await review.boundingBox()).height>=44);
    await Promise.all([page.waitForURL(origin+target,{waitUntil:'commit'}),review.press('Enter')]);
    const dns=page.locator('#dns-records');
    const rows=dns.getByRole('list',{name:'Saved DNS records',exact:true}).getByRole('listitem');
    await rows.first().waitFor();
    const entries=(await rows.allTextContents()).join(' ');
    assert.match(entries,/v=spf1 -all/);
    assert.match(entries,/v=spf1 ~all/);
    assert.doesNotMatch(entries,/v=spf1 \?all/);
    assert.equal(await dns.locator('#saved-dns-zone').inputValue(),'first.example.invalid');
    assert.equal(await dns.locator('#saved-dns-type').inputValue(),'TXT');
    await fits(page);
});


test('failed or pending certificate requests do not present saved dates as issuance',async t=>{
    const {page}=await environment(t,{width:320,javascript:false});
    for (const [fixture,label] of [['failed-with-dates','Failed'],['pending-with-dates','Pending']]) {
        await page.goto(origin+'/services/19?ssl_fixture='+fixture+'#ssl');
        const record=page.locator('#saved-certificate-41');
        await record.getByText(label,{exact:true}).waitFor();
        assert.doesNotMatch(await record.innerText(),/Issued:|Expires:|Recorded expiry:|2000-01-01|2099-01-01/);
        if (label==='Failed') assert.match(await record.innerText(),/This certificate request did not complete/);
        await fits(page);
    }
});

for(const [width,theme,javascript] of [[320,'dark',false],[1440,'light',true]]) test(`Recent updates show exact saved times and readable long notifications at ${width}px`,async t=>{
    const {page}=await environment(t,{width,theme,javascript});
    await page.goto(origin+'/dashboard?updates_fixture=1#updates');
    const region=page.getByRole('region',{name:'Recent updates'});
    const items=region.getByRole('listitem');
    assert.equal(await items.count(),3);
    assert.deepEqual(await items.getByRole('heading').allTextContents(),['First '+'x'.repeat(100),'Second saved update','Unknown timestamp update']);
    assert.equal(await items.nth(0).locator('time').getAttribute('datetime'),'2026-12-25T10:03:04+00:00');
    assert.equal(await items.nth(0).locator('time').innerText(),'Dec 25, 2026 · 10:03:04 AM UTC');
    assert.equal(await items.nth(1).locator('time').getAttribute('datetime'),'2026-12-24T12:01:02+00:00');
    assert.equal(await items.nth(2).locator('time').count(),0);
    assert.equal(await items.nth(2).getByText('Time not recorded',{exact:true}).isVisible(),true);
    assert.doesNotMatch(await region.innerText(),/invalid-internal-record/);
    assert.equal(await items.nth(0).locator('img').count(),0);
    assert.ok((await items.nth(0).textContent()).includes('Literal <img src=missing>\n'+'z'.repeat(150)));
    await fits(page);await assertContrast(page,'.site-dashboard-updates h3,.site-dashboard-updates time,.site-dashboard-updates p,.site-dashboard-updates li span',9);
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');await fits(page);
    await region.getByRole('link',{name:'Account settings'}).focus();
    assert.equal(await region.getByRole('link',{name:'Account settings'}).and(page.locator(':focus')).count(),1);
    await page.goto(origin+'/dashboard#updates');
    assert.equal(await region.getByText('No recent notifications.',{exact:true}).isVisible(),true);
    assert.equal(await region.getByRole('listitem').count(),0);
    await page.goto(origin+'/dashboard?updates_fixture=1&empty_websites_fixture=support');
    assert.equal(await region.count(),0);
    assert.equal(await page.getByText('Unknown timestamp update',{exact:true}).count(),0);
});

for (const theme of ['light','dark']) test('mailbox storage warnings remain readable with enlarged text '+theme,async t=>{
    const {page}=await environment(t,{width:320,theme,javascript:false,mailboxStorageFixture:'near'});
    const review=page.getByRole('region',{name:'Mailbox storage to review',exact:true});
    const active=page.getByRole('region',{name:'info@first.example.invalid',exact:true});
    const suspended=page.getByRole('region',{name:'billing@first.example.invalid',exact:true});
    const capacity=active.getByLabel('Recorded mailbox capacity',{exact:true});
    const textFits=async locator=>{
        const result=await locator.evaluate(root=>{
            const fragments=[];
            const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
            while(walker.nextNode()){
                const node=walker.currentNode;
                if(!node.parentElement.checkVisibility()||node.parentElement.closest('time'))continue;
                for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                    const range=document.createRange();range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                    const rects=[...range.getClientRects()].filter(rect=>rect.width>0&&rect.height>0);
                    if(new Set(rects.map(rect=>Math.round(rect.y))).size>1)fragments.push(match[0]);
                }
            }
            const box=root.getBoundingClientRect();
            return {fragments,overflows:box.left<0||box.right>innerWidth+1||root.scrollWidth>root.clientWidth+2};
        });
        assert.deepEqual(result,{fragments:[],overflows:false});
    };
    await page.goto(origin+'/services/11#saved-mailboxes');
    assert.match(await review.innerText(),/1 mailbox has a recent saved storage warning/);
    assert.ok(await capacity.getByText('Near the mailbox limit when measured',{exact:true}).isVisible());
    assert.match(await capacity.innerText(),/does not confirm a delivery problem/);
    assert.match(await suspended.innerText(),/no verified measurement saved/);
    const reading=active.getByText(/Recorded storage use:/);
    const open=review.getByRole('link',{name:'Show mailboxes with storage warnings',exact:true});
    for(const [width,scale] of [[320,100],[390,100],[768,100],[1440,100],[320,200],[390,200],[768,200],[1440,200]]){
        await page.setViewportSize({width,height:950});
        await page.evaluate(scale=>{document.documentElement.style.fontSize=scale+'%'},scale);
        await textFits(review);await textFits(capacity);await textFits(reading);
        assert.ok((await open.boundingBox()).height>=44);
        await fits(page);
        if(scale===100||width>=768){
            assert.equal(await review.evaluate(el=>getComputedStyle(el).paddingInlineStart),scale===100?'16px':'32px');
        }
    }
    await page.setViewportSize({width:320,height:950});
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    await follow(page,open,origin+'/services/11?mailbox_storage=review#saved-mailboxes');
    assert.equal(await active.count(),1);assert.equal(await suspended.count(),0);
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    await textFits(review);await textFits(capacity);
    const clear=review.getByRole('link',{name:'Clear storage review filter',exact:true});
    await followFromFocusedFragment(page,page.locator('#saved-mailboxes'),clear,origin+'/services/11#saved-mailboxes');
    await suspended.waitFor({state:'visible'});
    await page.goto(origin+'/services/11?storage_fixture=stale#saved-mailboxes');
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    assert.match(await reading.innerText(),/less than 0.1 MiB of 1,024 MiB.*more than 24 hours old/s);
    assert.equal(await capacity.count(),0);await textFits(reading);
    await page.goto(origin+'/services/11?storage_fixture=fresh#saved-mailboxes');
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    assert.match(await reading.innerText(),/0 MiB of 1,024 MiB.*not a live reading/s);
    await textFits(reading);await fits(page);
});

for(const [theme,javascript] of [['dark',false],['light',true]])test('Saved HTTPS certificate records retain ordinary words and status at enlarged text '+theme,async t=>{
 const {page}=await environment(t,{width:320,theme,javascript});
 const record=page.locator('#saved-certificate-41');
 const failures=[];
 for(const [kind,label] of [['near-expiry','Recorded active'],['expired-primary','Expired on record'],['former-primary','Different hostname'],['missing-hostname','Hostname unavailable'],['unknown-date','Expiry unknown'],['failed-with-dates','Failed'],['pending-with-dates','Pending']]){
  await page.goto(origin+'/services/19?ssl_fixture='+kind+'#ssl');
  await record.getByText(label,{exact:true}).waitFor();
  for(const [width,scale] of [[320,200],[390,200],[768,200],[320,100],[390,100],[1440,100]]){
   await page.setViewportSize({width,height:950});await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await record.evaluate(root=>{
    const words=[],controls=[];
    const outer=root.getBoundingClientRect();
    const ssl=root.closest('#ssl'),summary=ssl.closest('details').querySelector(':scope > summary');
    const walker=document.createTreeWalker(ssl,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent||!parent.getClientRects().length||parent.closest('[hidden],script,style,.visually-hidden'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      // Hostnames and explicit URL identifiers are intentionally breakable.
      const token=node.textContent.slice(0,m.index).match(/\S*$/)[0]+m[0]+node.textContent.slice(m.index+m[0].length).match(/^\S*/)[0];
      if(parent.closest('.text-break')&&/\w\.\w/.test(token))continue;
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push({word:m[0],tag:parent.tagName});
     }
    }
    for(const el of root.querySelectorAll('a,button,.status-pill,.badge')){
     if(!el.getClientRects().length)continue;
     const r=el.getBoundingClientRect();if(r.right>outer.right+1||r.left<outer.left-1||r.right>innerWidth+1)controls.push({text:el.innerText,left:r.left,right:r.right});
    }
    const rect=summary.getBoundingClientRect();
    return{cardWidth:outer.width,words,controls,pageOverflow:document.documentElement.scrollWidth-innerWidth,
      summaryWidth:rect.width,font:parseFloat(getComputedStyle(root).fontSize),padding:parseFloat(getComputedStyle(root).paddingInlineStart),
      statusFont:parseFloat(getComputedStyle(root.querySelector('.status-pill,.badge')).fontSize)};
   });
   if(report.words.length||report.controls.length||report.pageOverflow>1)failures.push({kind,width,scale,...report});
   assert.equal(report.font,scale===200?32:16);
   assert.ok(Math.abs(report.statusFont-(scale===200?23.36:11.68))<.02);
   if(scale===100||width>=768){
    const originalWidth=({320:202.8125,390:272.8125,768:516.40625,1440:849.21875})[width];
    assert.ok(Math.abs(report.cardWidth-originalWidth)<1,'Ordinary card widths remain unchanged');
    assert.equal(report.padding,scale===200?32:16);
   }
  }
  assert.doesNotMatch(await record.innerHTML(),/Synthetic renewal worker diagnostic|backend-state\.log/);
  if(kind==='near-expiry'){
   const review=record.getByRole('region',{name:'Recorded expiry review'});
   assert.match(await review.innerText(),/Within 6 days of the saved expiry/);
   assert.match(await review.innerText(),/does not verify live HTTPS or confirm that renewal is scheduled/);
   const dns=record.getByRole('link',{name:'Review DNS for first.example.invalid'});
   assert.equal(await dns.getAttribute('href'),'/services/19#connected-domain-21');
   await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
   await page.waitForLoadState('load');await dns.focus();await dns.and(page.locator(':focus')).waitFor({state:'visible'});
   await Promise.all([page.waitForURL(origin+'/services/19#connected-domain-21'),page.keyboard.press('Enter')]);
   await page.locator('#connected-domain-21').waitFor({state:'visible'});
  }
  if(kind==='former-primary')assert.equal(await record.getByRole('link',{name:'Review current domain'}).getAttribute('href'),'/services/19#connected-domain-21');
  if(kind==='failed-with-dates'||kind==='pending-with-dates')assert.doesNotMatch(await record.innerText(),/Issued:|Expires:|Recorded expiry:/);
 }
 assert.deepEqual(failures,[]);
});

test('the full saved service workspace keeps native backup status inside its enlarged card',async t=>{
 const {page}=await environment(t,{width:320,theme:'dark',javascript:false});
 await page.goto(origin+'/services/10?backup_layout_fixture=1#backups');
 const panel=page.locator('#backups');
 await panel.waitFor({state:'visible'});
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 const select=panel.getByLabel('Backup status');
 await select.waitFor({state:'visible'});
 assert.deepEqual(await select.locator('option').allTextContents(),['All statuses','Completed','Failed','Queued or running','Has a saved restore request']);
 assert.equal(await select.inputValue(),'');
 assert.equal(await select.evaluate(el=>{const r=el.getBoundingClientRect(),p=el.closest('#backups').getBoundingClientRect();return r.right<=p.right&&r.left>=p.left;}),true);
 await fits(page);
 const fragments=await panel.evaluate(root=>{
  const words=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
  while(node=walker.nextNode()){
   const parent=node.parentElement;if(!parent||!parent.getClientRects().length||parent.closest('[hidden],script,style,.visually-hidden,option')||parent.closest('details:not([open])')&&!parent.closest('summary'))continue;
   for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
    const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
    const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
   }
  }
  return words;
 });
 assert.deepEqual(fragments,[]);
 const summary=panel.getByRole('region',{name:'Backup activity'});
 assert.match(await summary.innerText(),/A completed entry does not verify that a restore will work/);
 assert.deepEqual(await panel.locator('[id^="backup-record-"]').evaluateAll(rows=>rows.map(row=>row.id)),['backup-record-42','backup-record-41']);
 assert.doesNotMatch(await panel.innerHTML(),/Synthetic private backup diagnostic/);
});

for(const [width,scale,theme] of [[320,'200%','dark'],[390,'200%','light'],[320,'100%','light'],[390,'100%','dark'],[768,'200%','dark'],[1200,'100%','light']])test('Saved subscription card keeps plan and service status words readable at '+width+'px '+scale,async t=>{
 const {page}=await environment(t,{width,theme,javascript:false,invoiceHistory:true});
 await page.goto(origin+'/dashboard?subscription_fixture=1#subscriptions');
 await page.evaluate(scale=>document.documentElement.style.fontSize=scale,scale);
 await page.evaluate(()=>document.fonts.ready);
 const subscription=page.locator('.site-billing-subscription');
 assert.equal(await subscription.count(),1);
 assert.match(await subscription.innerText(),/Studio subscription/);
 assert.match(await subscription.innerText(),/Owned website plan \/ Service status active/);
 assert.match(await subscription.innerText(),/Saved billing rate:\s*\$19\.00 each month/);
 assert.match(await subscription.innerText(),/Saved period end:\s*2026-12-15 00:00 UTC/);
 assert.match(await subscription.innerText(),/Next invoice date on record:\s*2026-12-15 00:00 UTC/);
 assert.equal(await subscription.getByRole('link',{name:'Review invoice #105',exact:true}).getAttribute('href'),'/dashboard?invoice_search=%23105#invoice-105');
 assert.equal(await subscription.getByRole('link',{name:'Open billed service #10',exact:true}).getAttribute('href'),'/services/10');
 assert.equal(await subscription.locator('form').count(),0);
 const measures=await subscription.evaluate(card=>{
  const head=card.firstElementChild,content=head.firstElementChild,bounds=head.getBoundingClientRect();
  const words=[];
  for(const el of content.children) {
   const node=el.firstChild;
   for(const word of node.textContent.matchAll(/[a-zA-Z]+/g)){
    const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
    const rects=[...range.getClientRects()].map(r=>({width:r.width,left:r.left,right:r.right,top:r.top}));
    const total=rects.reduce((sum,r)=>sum+r.width,0);
    words.push({word:word[0],rects,total});
   }
  }
  const badge=head.lastElementChild,pill=badge.getBoundingClientRect(),range=document.createRange();range.selectNodeContents(badge);
  return {headerWidth:head.clientWidth,contentWidth:content.clientWidth,left:bounds.left,right:bounds.right,pillLeft:pill.left,pillRight:pill.right,badgeText:badge.textContent,badgeRects:[...range.getClientRects()].map(r=>({left:r.left,right:r.right,width:r.width})),layout:getComputedStyle(head).flexDirection,words};
 });
 assert.equal(measures.layout,scale==='200%'&&width<=390?'column':'row','only constrained text-scaled cards stack');
 for(const word of measures.words){
  assert.equal(word.rects.length,1,'Do not crush ordinary saved plan words into fragments: '+JSON.stringify(measures));
  for(const rect of word.rects)assert.ok(rect.left>=measures.left-1&&rect.right<=measures.right+1,'Plan text remains inside the card: '+JSON.stringify(measures));
 }
 assert.ok(measures.pillLeft>=measures.left-1&&measures.pillRight<=measures.right+1);
 assert.equal(measures.badgeText,'active');assert.equal(measures.badgeRects.length,1);
 assert.ok(measures.badgeRects.every(r=>r.width>0&&r.left>=measures.pillLeft-1&&r.right<=measures.pillRight+1));
 for(const link of await subscription.getByRole('link').all()){
  assert.ok(await link.evaluate(el=>{const r=el.getBoundingClientRect(),card=el.closest('.site-billing-subscription').getBoundingClientRect();return r.height>=44&&r.left>=card.left-1&&r.right<=card.right+1;}));
  await link.focus();assert.equal(await link.evaluate(el=>el===document.activeElement),true);
 }
 assert.equal(await page.locator('#invoice-130').getByRole('link',{name:'Review charges for invoice #130'}).getAttribute('href'),'/billing/invoices/130');
 await fits(page);
});

for (const [width, scale, theme, javascript] of [[320,'200%','dark',false], [390,'100%','light',true],
    [768,'200%','light',true], [1440,'100%','dark',false]]) {
    test('First hosting month distinguishes the free interval from a payable half dollar at ' + width, async t => {
        const {page} = await environment(t, {width, theme, javascript, invoiceHistory:true});
        const resize = async () => {
            await page.evaluate(size => {document.documentElement.style.fontSize = size;}, scale);
            // Force layout first. Firefox with scripts off cannot always
            // settle a page-owned FontFaceSet promise in the test context.
            await page.waitForFunction(() => {
                document.documentElement.getBoundingClientRect();
                return document.fonts.status === 'loaded';
            });
            await fits(page);
        };
        await page.goto(origin + '/dashboard?subscription_fixture=builder-month#subscriptions');
        const records = page.locator('.site-billing-subscription');
        assert.equal(await records.count(), 2);
        const first = records.filter({hasText: 'First website'});
        const second = records.filter({hasText: 'Harbor Studio'});
        assert.doesNotMatch(await first.innerText(), /Next invoice date on record/);
        assert.match(await first.innerText(), /\$0\.00 for the partial month/);
        assert.match(await second.innerText(), /\$0\.50 for the partial month/);
        const breakdown = first.locator('details');
        await breakdown.locator('summary').press('Enter');
        await second.locator('details > summary').press('Enter');
        await resize();
        assert.match(await breakdown.innerText(), /\$0\.21.*below.*\$0\.50.*nothing carries over/is);
        assert.doesNotMatch(await second.innerText(), /below|free|\$12\.50|\$0\.21/i);
        assert.match(await second.innerText(), /\$30\.00.*on the first/is);
        assert.deepEqual(await breakdown.locator('time').evaluateAll(list => list.map(t => t.dateTime)),
            ['2026-11-30T12:00:00Z', '2026-12-01T00:00:00Z']);
        assert.equal(await records.locator('form,button').count(), 0);
        const splitWords = await records.locator('details[open]').evaluateAll(areas => {
            const broken = [];
            for (const area of areas) {
                const walker = document.createTreeWalker(area, NodeFilter.SHOW_TEXT);
                while (walker.nextNode()) {
                    const text = walker.currentNode;
                    for (const match of text.textContent.matchAll(/[A-Za-z]{4,}/g)) {
                        const range = document.createRange();
                        range.setStart(text, match.index);
                        range.setEnd(text, match.index + match[0].length);
                        if (new Set(Array.from(range.getClientRects(), r => Math.round(r.top))).size > 1) {
                            broken.push(match[0]);
                        }
                    }
                }
            }
            return broken;
        });
        assert.deepEqual(splitWords, []);
        if (process.env.FIRST_MONTH_SHOTS) {
            mkdirSync(process.env.FIRST_MONTH_SHOTS, {recursive: true});
            await first.screenshot({path: process.env.FIRST_MONTH_SHOTS + '/overview-' + width + '.png'});
        }
        await follow(page, first.getByRole('link', {name:'Open billed service #10'}), origin + '/services/10');
        await page.goto(origin + '/services/10?coverage_fixture=waived');
        const receipt = page.getByRole('region', {name:'Latest paid hosting period'});
        await resize();
        assert.match(await receipt.innerText(), /followed by a partial month at no charge/i);
        assert.equal(await receipt.locator('details').count(), 0, 'A verified waiver replaces the estimate');
        assert.match(await receipt.innerText(), /\$0\.00 USD due/);
    });
}
