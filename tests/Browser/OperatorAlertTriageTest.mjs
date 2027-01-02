import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync,mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS),origin='https://panel.example.invalid',queue='/admin/alerts';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{await browser?.close();});
async function environment(t,width,javascript,theme,withJournal=false) {
    const child=spawn('php',[fileURLToPath(new URL('./operator-alert-triage-fixture.php',import.meta.url))],{env:{...process.env,SC_OPERATOR_JOURNAL_FIXTURE:withJournal?'1':'0'}});
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    let pending=Promise.resolve(),stderr='';child.stderr.on('data',data=>stderr+=data);const completed=once(child,'exit');
    assert.equal(JSON.parse((await lines.next()).value).ready,true,stderr);
    const fixture=input=>{const result=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=result.catch(()=>{});return result;};
    const context=await browser.newContext({viewport:{width,height:1000},javaScriptEnabled:javascript,colorScheme:theme});
    if(javascript)await context.addInitScript(theme=>{try{localStorage.setItem('sitecritter:appearance',theme);}catch{/* Initial opaque popup document. */}},theme);
    const errors=[],responses=[],posts=[];context.on('page',page=>page.on('pageerror',error=>errors.push(error.message)));
    t.after(async()=>{for(const page of context.pages())await page.close();await context.unrouteAll({behavior:'wait'});await context.close();await pending;child.stdin.end();assert.equal((await completed)[0],0,stderr);assert.equal(stderr,'');assert.deepEqual(errors,[]);});
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No collector, provider or external request.');
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/'))return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':'image/webp'});
        if (url.pathname === '/admin/audit') assert.equal(request.method(), 'GET');
        else assert.match(url.pathname,/^\/admin\/alerts(?:\/[1-9][0-9]*(?:\/(?:triage|acknowledge))?)?$/);
        if(request.method()==='POST')posts.push(new URLSearchParams(request.postData()).get('action'));
        const result=await fixture({method:request.method(),path:url.pathname+url.search,formEncoded:request.postData()||''});responses.push(result);
        if(result.headers.Location)return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+new URL(result.headers.Location,origin).href},body:''});
        return route.fulfill({status:result.status,headers:{'content-type':'text/html',...result.headers},body:result.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(7000);return{page,context,fixture,responses,posts};
}
async function activate(page,target) {
    await page.keyboard.press('Tab');await target.focus();assert.equal(await target.evaluate(el=>el===document.activeElement),true);
    assert.ok(await target.evaluate(el=>{const css=getComputedStyle(el);return el.getBoundingClientRect().height>=44&&(css.outlineStyle!=='none'||css.boxShadow!=='none');}),'Large named action has visible keyboard focus.');
    if(await target.evaluate(el=>el.tagName==='A'&&el.target==='_blank'))await page.keyboard.press('Enter');
    else await Promise.all([page.waitForNavigation({waitUntil:'load'}),page.keyboard.press('Enter')]);
}
async function fits(page){assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'No horizontal overflow.');}
async function privateProjection(page) {
    const text=await page.locator('.operator-alerts').innerText();
    for(const secret of ['PRIVATE TITLE','PRIVATE MESSAGE','PRIVATE_CONTEXT_SECRET','PRIVATE_JOB_PAYLOAD','PRIVATE_SOURCE','Synthetic owner','owner@example.invalid'])assert.ok(!text.includes(secret),secret);
    assert.equal(await page.locator('.operator-alerts textarea').count(),0,'No arbitrary diagnostic or note field.');
}
async function capture(page,name,width,theme) {
    await fits(page);await privateProjection(page);
    if(process.env.OPERATOR_ALERT_SCREENSHOTS){mkdirSync(process.env.OPERATOR_ALERT_SCREENSHOTS,{recursive:true});const stem=name+'-'+width+'-'+theme;await page.screenshot({path:resolve(process.env.OPERATOR_ALERT_SCREENSHOTS,stem+'.png'),fullPage:true});writeFileSync(resolve(process.env.OPERATOR_ALERT_SCREENSHOTS,stem+'.html'),await page.content());}
}
const currentState=page=>page.getByRole('region',{name:'Current recorded state',exact:true});

for (const [width, javascript, theme] of [[320, false, 'light'], [1440, true, 'dark']]) {
    test('Collection review connects a redacted alert to its audit event at ' + width, async t => {
        const {page, fixture, responses, posts} = await environment(t, width, javascript, theme);
        await fixture({collectionReview: true});
        await page.goto(origin + queue);
        const alert = page.getByRole('link', {name: 'Alert #601', exact: true});
        assert.match(await alert.locator('xpath=ancestor::li').innerText(), /Payment review/);
        await activate(page, alert);
        if (width === 320) await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.match(await currentState(page).innerText(), /Collection stopped/);
        const handoff = page.getByRole('region', {name: 'Match the invoice'});
        assert.match(await handoff.innerText(), /Operator alert ID #601/);
        assert.doesNotMatch(await page.locator('.operator-alerts').innerText(), /#315|#316/);
        await capture(page, 'collection', width, theme);
        await activate(page, handoff.getByRole('link', {name: 'Review collection events'}));
        assert.equal(responses.at(-1).status, 200);
        assert.equal(new URL(page.url()).pathname, '/admin/audit');
        assert.equal(new URL(page.url()).searchParams.get('q'), 'billing.collection_review');
        assert.equal(new URL(page.url()).searchParams.get('entity'), 'invoice');
        const entry = page.locator('.site-audit-details');
        assert.equal(await entry.count(), 1);
        await entry.locator('summary').press('Enter');
        assert.match(await entry.innerText(), /Operator alert ID\s*#601/);
        assert.match(await entry.innerText(), /billing\.collection_review/);
        assert.match(await page.locator('main').innerText(), /Invoice #315/);
        assert.doesNotMatch(await page.locator('main').innerText(), /#316|PRIVATE_CONTEXT_SECRET/);
        await fits(page);
        assert.deepEqual(posts, []);
        assert.deepEqual(responses.at(-1).events, []);
        for (const path of [queue + '/601', '/admin/audit' + new URL(page.url()).search]) {
            const denied = await fixture({path, actor: 3});
            assert.equal(denied.status, 403);
            assert.doesNotMatch(denied.body, /#315|#601|PRIVATE_CONTEXT_SECRET/);
        }
    });
}

for(const [width,javascript,theme] of [[390,false,'light'],[1440,true,'dark']])test('recorded alerts filter page review acknowledge resolve and reopen at '+width+'px '+theme+' JS '+javascript,{timeout:60000},async t=>{
    const{page,fixture,responses}=await environment(t,width,javascript,theme);await fixture({seedMany:true});await page.goto(origin+queue);
    assert.equal(await page.locator('.operator-alert-list>li').count(),25);
    assert.equal(await page.locator('.operator-alert-filters').getAttribute('open'),null);
    assert.deepEqual(responses.at(-1).heads,[]);assert.deepEqual(responses.at(-1).events,[]);
    await page.locator('.operator-alert-filters>summary').press('Enter');
    await page.getByLabel('Review state',{exact:true}).selectOption('open');await page.getByLabel('Severity',{exact:true}).selectOption('error');
    await page.getByLabel('Recorded source',{exact:true}).selectOption('job_queue');await page.getByLabel('Alert or job number',{exact:true}).fill('10');
    await activate(page,page.getByRole('button',{name:'Apply filters',exact:true}));
    assert.equal(await page.locator('.operator-alert-list>li').count(),25);
    // The applied scope stays readable without pushing the results below an expanded form.
    const filters=page.locator('.operator-alert-filters');
    assert.equal(await filters.getAttribute('open'),null);
    assert.match(await page.locator('.operator-alert-scope').innerText(),/Open · Error · Job queue · #10/);
    await capture(page,'filtered-queue',width,theme);
    await filters.locator('summary').press('Enter');
    assert.equal(await filters.getAttribute('open'),'');
    for(const [name,value] of Object.entries({state:'open',severity:'error',source:'job_queue',number:'10'})) {
        assert.equal(await filters.locator('[name='+name+']').inputValue(),value);
    }
    await filters.locator('summary').press('Space');
    assert.ok((await page.locator('.operator-alert-list>li').first().boundingBox()).y < 900);
    const repeats=page.getByRole('region',{name:'Recurring job alerts on this page',exact:true});
    await repeats.getByText('Service setup',{exact:true}).waitFor();
    assert.match(await repeats.innerText(),/25 alerts/);
    await repeats.getByText(/not necessarily the same cause/).waitFor();
    const latest=repeats.getByRole('link',{name:/Review alert #[0-9]+/});
    const filtered=new URL(page.url());
    assert.equal(filtered.searchParams.get('since'),'all');
    filtered.searchParams.delete('since'); // Default time filter is omitted from canonical links.
    assert.equal(new URL(await latest.getAttribute('href'),origin).search,filtered.search);
    await activate(page,latest);
    await currentState(page).getByText('Open',{exact:true}).waitFor();
    const groupBack=page.getByRole('link',{name:'Back to alert queue',exact:true});
    await activate(page,groupBack);
    assert.equal(page.url(),filtered.href);
    await activate(page,page.getByRole('link',{name:'Older alerts',exact:true}));const older=page.url();
    await page.getByRole('link',{name:'Alert #100',exact:true}).waitFor();
    await activate(page,page.getByRole('link',{name:'Alert #100',exact:true}));
    await currentState(page).getByText('Open',{exact:true}).waitFor();
    const back=page.getByRole('link',{name:'Back to alert queue',exact:true});assert.equal(new URL(await back.getAttribute('href'),origin).search,new URL(older).search);
    assert.equal(await page.getByRole('link',{name:'Open related job #10',exact:true}).getAttribute('href'),'/admin/jobs/10');
    await capture(page,'detail-open',width,theme);
    await activate(page,page.getByRole('button',{name:'Acknowledge alert',exact:true}));
    await currentState(page).getByText('Acknowledged',{exact:true}).waitFor();assert.equal(responses.at(-1).events.length,1);
    await page.getByLabel('Resolution decision',{exact:true}).selectOption('no_action');
    await page.getByRole('checkbox',{name:/I have reviewed this record and want to resolve/}).check();
    await activate(page,page.getByRole('button',{name:'Resolve alert',exact:true}));
    await currentState(page).getByText('Resolved',{exact:true}).waitFor();assert.equal(responses.at(-1).events.length,2);
    await capture(page,'detail-resolved',width,theme);
    await page.getByRole('checkbox',{name:'This alert needs another review.',exact:true}).check();
    await activate(page,page.getByRole('button',{name:'Reopen alert',exact:true}));
    await currentState(page).getByText('Open',{exact:true}).waitFor();
    assert.deepEqual(responses.at(-1).events.map(e=>e.action),['acknowledge','resolve','reopen']);
    await activate(page,back);assert.equal(page.url(),older);await page.getByRole('link',{name:'Alert #100',exact:true}).waitFor();
    await activate(page,page.getByRole('navigation',{name:'Alert queue views',exact:true}).getByRole('link',{name:'Resolved',exact:true}));
    await page.getByRole('heading',{name:'No matching recorded alerts',exact:true}).waitFor();
    await page.getByText('This view has no matching records. It does not establish whether new errors are being captured.',{exact:true}).waitFor();
    await capture(page,'empty-filter',width,theme);
});

for (const [width, javascript, theme] of [[320, false, 'dark'], [390, true, 'light'], [768, false, 'light'], [1440, true, 'dark']]) {
    test('Step back one filtered alert page by keyboard at ' + width + 'px', {timeout: 45000}, async t => {
        const {page, fixture, posts, responses} = await environment(t, width, javascript, theme);
        await fixture({seedPages: true});
        const filter = '?state=open&severity=error&source=job%3Aservice.provision&number=10';
        const pages = page.getByRole('navigation', {name:'Alert pages'});
        const link = name => pages.getByRole('link', {name, exact:true});
        const ids = () => page.locator('.operator-alert-list li .operator-alert-title a').allInnerTexts();
        const checkSize = async () => {
            await page.locator('html').evaluate(el => { el.style.fontSize = '200%'; });
            await fits(page);
            assert.ok(await pages.getByRole('link').evaluateAll(links => links.every(el => {
                const box = el.getBoundingClientRect();
                return box.left >= -1 && box.right <= innerWidth + 1 && box.height >= 44;
            })));
        };
        await page.goto(origin + queue + filter);
        await activate(page, link('Older alerts'));
        const middle = await ids();
        assert.equal(middle.length, 25);
        assert.equal(await link('Newer alerts').count(), 0);
        await activate(page, link('Older alerts'));
        assert.equal(new URL(page.url()).search, filter + '&before=422');
        assert.equal((await ids()).length, 11);
        await checkSize();
        await capture(page, 'deep-filter', width, theme);
        assert.equal(await link('Older alerts').count(), 0);
        await activate(page, link('Newer alerts'));
        assert.equal(page.url(), origin + queue + filter + '&before=472#alert-results');
        await page.locator('#alert-results:focus').waitFor();
        assert.deepEqual(await ids(), middle);
        await checkSize();
        await activate(page, link('Newest matching alerts'));
        assert.equal(new URL(page.url()).search, filter);
        await page.goto(origin + queue + filter + '&before=100');
        await page.getByRole('heading', {name:'No older matching alerts'}).waitFor();
        assert.equal(await page.getByRole('link', {name:'Newest matching alerts'}).count(), 1);
        await activate(page, link('Newer alerts'));
        assert.equal((await ids()).length, 25);
        await privateProjection(page);
        assert.deepEqual(posts, []);
        assert.ok(responses.every(result => result.status === 200 && !result.events.length && !result.heads.length));
        const denied = await fixture({path: queue + filter + '&before=422', actor:3});
        assert.equal(denied.status, 403);
        assert.doesNotMatch(denied.body, /Newer alerts|Alert #420|PRIVATE/);
    });
}

test('error source coverage is keyboard usable without JavaScript and keeps references private',{timeout:30000},async t=>{
    const {page,responses}=await environment(t,320,false,'light',true);
    await page.goto(origin+queue);
    assert.equal(await page.getByRole('note',{name:'Request error capture warning'}).count(),0);
    const disclosure=page.locator('summary').filter({hasText:'Error source coverage'});
    await disclosure.press('Enter');
    const details=disclosure.locator('..');
    await details.getByText('Current log contains saved errors.',{exact:true}).waitFor();
    await details.getByText('Runtime coverage not verified here.',{exact:true}).waitFor();
    const jobs=details.getByRole('link',{name:'View failed jobs',exact:true});
    assert.equal(await jobs.getAttribute('href'),'/admin/jobs?job_status=failed');
    assert.doesNotMatch(await details.innerText(),/1a2b3c4d5e6f101112131415|requests\.jsonl/);
    assert.deepEqual(responses.at(-1).events,[]);
    await fits(page);
    await disclosure.press('Space');
    assert.equal(await details.getAttribute('open'),null);
});

test('stale and unknown decisions preserve structured intent and pause retries in separate fresh copies',{timeout:60000},async t=>{
    const{page,context,fixture,responses,posts}=await environment(t,390,true,'dark');await page.goto(origin+queue+'/100');
    await page.locator('summary').filter({hasText:'Resolve this alert instead'}).press('Enter');
    await page.getByLabel('Resolution decision',{exact:true}).selectOption('superseded');
    await page.getByRole('checkbox',{name:/I have reviewed this record/}).check();await fixture({compete:true});
    await activate(page,page.getByRole('button',{name:'Resolve alert',exact:true}));
    await page.getByRole('alert').filter({hasText:'changed after'}).waitFor();assert.equal(responses.at(-1).status,409);
    await currentState(page).getByText('Acknowledged',{exact:true}).waitFor();
    assert.equal(await page.locator('form[data-alert-decision]').count(),0);
    await page.getByRole('heading',{name:'Your selected decision',exact:true}).waitFor();await page.getByText('Superseded',{exact:true}).waitFor();
    const popup=context.waitForEvent('page');await activate(page,page.getByRole('link',{name:'Open a fresh alert copy (new tab)',exact:true}));
    const fresh=await popup;await currentState(fresh).getByText('Acknowledged',{exact:true}).waitFor();assert.equal(await fresh.evaluate(()=>window.opener),null);
    await fresh.getByLabel('Resolution decision',{exact:true}).selectOption('fixed');await fresh.getByRole('checkbox',{name:/I have reviewed this record/}).check();
    await fixture({commitFault:'after'});await activate(fresh,fresh.getByRole('button',{name:'Resolve alert',exact:true}));
    await fresh.getByRole('alert').filter({hasText:'outcome could not be confirmed'}).waitFor();assert.equal(responses.at(-1).status,503);
    await currentState(fresh).getByText('Resolved',{exact:true}).waitFor();assert.equal(await fresh.locator('form[data-alert-decision]').count(),0);
    assert.equal(responses.at(-1).events.length,2);assert.deepEqual(posts,['resolve','resolve']);
    const originalUrl=fresh.url(),count=responses.length;
    const canceled=fresh.waitForEvent('dialog').then(async dialog=>{assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();});
    await fresh.getByRole('link',{name:'Back to alert queue',exact:true}).press('Enter');await canceled;
    assert.equal(fresh.url(),originalUrl);assert.equal(responses.length,count);
    await capture(fresh,'unknown-decision',390,'dark');
});

test('invalid filters do not reveal an unfiltered list and read access stays private and authoritative',{timeout:30000},async t=>{
    const{page,fixture,responses}=await environment(t,390,false,'light');await page.goto(origin+queue+'?state%5B%5D=open&before=0');
    assert.equal(responses.at(-1).status,422);assert.equal(await page.locator('.operator-alert-list').count(),0);
    await activate(page,page.getByRole('link',{name:'Clear filters and open the queue',exact:true}));assert.equal(responses.at(-1).status,200);
    for(const actor of [null,3,4,5,6]){const denied=await fixture({path:queue+'/100',actor});assert.equal(denied.status,403);assert.equal(denied.headers['Cache-Control'],'private, no-store, max-age=0');assert.ok(!denied.body.includes('Current recorded state'));}
    assert.deepEqual(responses.at(-1).heads,[]);assert.deepEqual(responses.at(-1).events,[]);await fits(page);
});

for(const [width,javascript,theme] of [[320,false,'light'],[1440,true,'dark']])test('direct owner looks up a saved request error at '+width+'px '+theme,{timeout:45000},async t=>{
    const {page,fixture,responses,posts}=await environment(t,width,javascript,theme,true);
    const ref='1a2b3c4d5e6f101112131415';
    await page.goto(origin+queue);
    const link=page.getByRole('link',{name:'Look up an error reference',exact:true});
    await Promise.all([page.waitForURL('**/admin/alerts?request_ref='),link.press('Enter')]);
    assert.equal(await page.getByRole('heading',{name:'Look up an error reference',exact:true}).count(),1);
    const summary=page.getByRole('region',{name:'Saved platform errors'});
    assert.equal(await summary.getByText('Database errors',{exact:true}).count(),1);
    const counts=summary.locator('dl[aria-label="Saved platform error counts by category"]');
    assert.deepEqual(await counts.locator('dt').allTextContents(),['Application errors','Database errors','Application type errors']);
    const database=counts.locator('dt').filter({hasText:'Database errors'}).locator('..');
    assert.match(await database.locator('dd').innerText(),/Last 24 hours: [01]/);
    assert.equal(await database.getByText('All retained: 1',{exact:true}).count(),1);
    assert.equal(await summary.locator('p time').getAttribute('datetime'),'2026-12-07T08:00:00Z');
    const byDay=summary.getByText('See saved errors by UTC day',{exact:true});
    assert.ok((await byDay.boundingBox()).height>=44);
    await byDay.focus();
    await page.keyboard.press('Enter');
    assert.equal(await byDay.evaluate(el=>el===document.activeElement),true);
    const daily=summary.getByRole('table');
    assert.equal(await daily.locator('tbody tr').count(),7);
    assert.match(await daily.locator('caption').innerText(),/Zero means none retained/);
    assert.deepEqual(await daily.locator('thead th').allTextContents(),['UTC date','Application','Database','Type']);
    assert.match(await daily.locator('tbody time').first().getAttribute('datetime'),/^20[0-9]{2}-[0-9]{2}-[0-9]{2}$/);
    assert.ok(!(await summary.innerText()).includes(ref));
    await fits(page);
    await activate(page,summary.getByRole('link',{name:'Browse saved error references',exact:true}));
    const saved=page.getByRole('region',{name:'Saved error references',exact:true});
    assert.equal(await saved.getByRole('listitem').count(),1);
    assert.match(await saved.locator('li .small').innerText(),/Database error$/);
    const savedLink=saved.getByRole('link',{name:'Reference '+ref,exact:true});
    assert.ok(await savedLink.evaluate(el=>el.getBoundingClientRect().height>=44));
    await capture(page,'request-references-browse',width,theme);
    await activate(page,savedLink);
    assert.equal(await page.getByRole('heading',{name:'Saved error reference',exact:true}).count(),1);
    await page.goto(origin+queue+'?request_ref=');
    const entry=page.getByRole('textbox',{name:'Error reference',exact:true});
    await entry.fill(ref.toUpperCase());
    await activate(page,page.getByRole('button',{name:'Find reference',exact:true}));
    assert.equal(await page.getByRole('heading',{name:'Saved error reference',exact:true}).count(),1);
    assert.equal(await page.getByText('Database error',{exact:true}).count(),1);
    assert.equal(await page.locator('time').getAttribute('datetime'),'2026-12-07T08:00:00Z');
    assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
    assert.deepEqual(responses.at(-1).audits,[]);
    await capture(page,'request-reference-found',width,theme);
    await entry.fill('f'.repeat(24));
    await activate(page,page.getByRole('button',{name:'Find reference',exact:true}));
    assert.equal(await page.getByRole('heading',{name:'Reference not found',exact:true}).count(),1);
    assert.equal(responses.at(-1).status,404);
    assert.equal(posts.length,0);
    const denied=await fixture({path:queue+'?request_ref='+ref,actor:3});
    assert.equal(denied.status,403);
    assert.ok(!denied.body.includes('Database error'));
});


test('Full platform error storage warns at 320px without hiding retained counts', {timeout: 30000}, async t => {
    const {page,fixture,posts}=await environment(t,320,false,'light',true);
    const queueWarning=page.getByRole('note',{name:'Request error capture warning'});
    for (const [journalSize, warning] of [
        ['near','The private error log is nearly full.'],
        ['limited','Some new error records no longer fit.'],
        ['full','The private error log is full.'],
    ]) {
        await fixture({journalSize});
        await page.goto(origin + queue);
        assert.ok(await queueWarning.getByText(warning,{exact:true}).isVisible());
        await fits(page);
    }
    assert.ok(await queueWarning.getByText('The private error log is full.',{exact:true}).isVisible());
    assert.ok(await queueWarning.getByText(/No new error records fit/).isVisible());
    assert.doesNotMatch(await queueWarning.innerText(),/1a2b3c4d5e6f101112131415|requests[.]jsonl/);
    await fits(page);
    const savedCounts=queueWarning.getByRole('link',{name:'See saved error counts'});
    await Promise.all([page.waitForURL(origin+queue+'?request_ref='),savedCounts.press('Enter')]);
    const panel=page.getByRole('region',{name:'Saved platform errors'});
    assert.ok(await panel.getByText('The private error log is full.',{exact:true}).isVisible());
    assert.ok(await panel.getByText(/No new error records fit/).isVisible());
    assert.equal(await panel.getByText('All retained:',{exact:false}).count(),3);
    const details=panel.getByText('See saved errors by UTC day',{exact:true});
    await details.press('Enter');
    assert.ok(await panel.getByRole('table').isVisible());
    await fits(page);
    assert.deepEqual(posts,[]);
});

test('future-only platform error records warn about clock skew without showing a healthy empty log', {timeout:30000}, async t=>{
    const {page,fixture,posts,responses}=await environment(t,320,false,'dark',true);
    await fixture({futureOnly:true});
    await page.goto(origin+queue+'?request_ref=');
    const summary=page.getByRole('region',{name:'Saved platform errors'});
    assert.match(await summary.innerText(),/1 saved record has a future timestamp/);
    assert.match(await summary.innerText(),/check the server clock/);
    assert.match(await summary.innerText(),/All retained: 1/);
    assert.doesNotMatch(await summary.innerText(),/Latest saved error|No errors are in the current saved log|2098|dddddddd/);
    assert.equal(await summary.getByRole('table').count(),0);
    assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
    const counts=origin+queue+'?request_ref=';
    const browse=origin+queue+'?request_ref=&browse_error_refs=1&error_category=application';
    await activate(page,summary.getByRole('link',{name:'Browse application error references',exact:true}));
    await page.waitForURL(browse);
    const refs=page.getByRole('region',{name:'Saved error references',exact:true});
    const row=refs.getByRole('listitem').filter({hasText:'Reference '+ 'd'.repeat(24)});
    await row.getByText('Future timestamp',{exact:true}).waitFor({timeout:4000});
    assert.equal(await row.locator('time').getAttribute('datetime'),'2098-01-01T00:00:00Z');
    await activate(page,row.getByRole('link',{name:'Reference '+ 'd'.repeat(24),exact:true}));
    const detail=page.getByRole('region',{name:'Saved error reference',exact:true});
    await detail.getByText('This timestamp is ahead of the server clock. The record is retained but excluded from recent counts.',{exact:true}).waitFor();
    await activate(page,page.getByRole('link',{name:'Back to saved references',exact:true}));
    await page.waitForURL(browse+'#saved-error-'+'d'.repeat(24));
    await activate(page,refs.getByRole('link',{name:'Back to saved error counts',exact:true}));
    await page.waitForURL(counts);
    assert.equal(posts.length,0);
    const denied=await fixture({path:queue+'?request_ref=',actor:3});
    assert.equal(denied.status,403);
    assert.ok(!denied.body.includes('future timestamp'));
    await fits(page);
});

test('direct operator downloads the aggregate preview by keyboard without JavaScript', {timeout:30000}, async t=>{
    const {page,fixture,responses,posts}=await environment(t,390,false,'light',true);
    await page.goto(origin+queue+'?request_ref=');
    const summary=page.getByRole('region',{name:'Saved platform errors'});
    assert.match(await summary.innerText(),/The download contains aggregate counts only/);
    await fits(page);
    const link=summary.getByRole('link',{name:'Download saved error counts (.json)',exact:true});
    await link.focus();
    assert.equal(await link.evaluate(el=>el===document.activeElement),true);
    const [download]=await Promise.all([page.waitForEvent('download'),link.press('Enter')]);
    assert.equal(download.suggestedFilename(),'sitecritter-platform-error-counts.json');
    const text=readFileSync(await download.path(),'utf8');
    const report=JSON.parse(text);
    assert.equal(report.scope,'retained_platform_request_errors');
    assert.equal(report.counts_all_retained.database,1);
    assert.equal(report.complete_telemetry,false);
    assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
    assert.doesNotMatch(text,/1a2b3c4d5e6f101112131415|requests\.jsonl|PRIVATE_/);
    const denied=await fixture({path:queue+'?request_ref=&download_error_summary=1',actor:3});
    assert.equal(denied.status,403);
    assert.equal(denied.headers['Content-Disposition'],undefined);
    assert.deepEqual(posts,[]);
});

for (const [width, javascript, theme] of [[320, false, 'dark'], [768, true, 'dark'], [1200, true, 'light']]) {
    test('Review a recurring job across pages and return to the exact match at '+width+'px', {timeout:45000}, async t => {
        const {page, fixture, responses, posts} = await environment(t, width, javascript, theme);
        await page.goto(origin + queue);
        await capture(page, 'recorded-queue', width, theme);
        await page.getByRole('link', {name:'Jump to results'}).press('Enter');
        await page.locator('#alert-results:focus').waitFor();
        await page.keyboard.press('Tab');
        assert.equal(await page.locator(':focus').innerText(), 'Alert #103');
        await fixture({seedMany:true});
        await page.goto(origin + queue + '?state=open&number=10');
        const group = page.getByRole('region', {name:'Recurring job alerts on this page'});
        const drill = group.getByRole('link', {name:'View matches for Service setup · error'});
        const scope = '?state=open&severity=error&source=job%3Aservice.provision&number=10';
        assert.equal(await drill.getAttribute('href'), queue + scope + '#alert-results');
        await activate(page, drill);
        assert.equal(page.url(), origin + queue + scope + '#alert-results');
        const filters = page.locator('.operator-alert-filters');
        await filters.locator('summary').press('Enter');
        assert.equal(await filters.getByLabel('Recorded source').inputValue(), 'job:service.provision');
        await filters.locator('summary').press('Space');
        assert.match(await page.locator('.operator-alert-scope').innerText(), /Open · Error · Service setup · #10/);
        assert.equal(await group.getByRole('link', {name:/View matches/}).count(), 0);
        const link = name => page.getByRole('link', {name, exact:true});
        const reader = page.getByRole('navigation', {name:'Matching alerts'});
        await activate(page, link('Alert #205'));
        assert.match(await reader.innerText(), /25 of 25 on this page/);
        assert.equal(await link('Newer #206').getAttribute('href'), queue + '/206' + scope);
        const older = scope + '&before=205';
        assert.equal(await link('Older #204').getAttribute('href'), queue + '/204' + older);
        await activate(page, link('Older #204'));
        assert.match(await reader.innerText(), /1 of 6 on this page/);
        await activate(page, link('Newer #205'));
        assert.equal(page.url(), origin + queue + '/205' + scope);
        assert.match(await reader.innerText(), /25 of 25 on this page/);
        await activate(page, link('Older #204'));
        await activate(page, link('Older #203'));
        assert.equal(await link('Back to alert queue').getAttribute('href'), queue + older);
        await capture(page, 'job-type-reader', width, theme);
        await activate(page, link('Show in queue'));
        assert.equal(page.url(), origin + queue + older + '#alert-203');
        assert.ok(await link('Alert #203').evaluate(a => {
            const rect = a.getBoundingClientRect();
            return a === document.activeElement && a.matches(':target') && rect.top >= 0 && rect.bottom <= innerHeight;
        }));
        await capture(page, 'matched-page', width, theme);
        assert.deepEqual(posts, []);
        assert.deepEqual(responses.at(-1).events, []);
        await activate(page, link('Alert #203'));
        await activate(page, page.getByRole('button', {name:'Acknowledge alert', exact:true}));
        await page.waitForURL(origin + queue + '/203' + older);
        assert.match(await reader.innerText(), /Outside the current results/);
        assert.equal(await reader.getByRole('link', {name:'Show in queue'}).count(), 0);
        assert.equal(await link('Newer #204').getAttribute('href'), queue + '/204' + older);
        await capture(page, 'left-results', width, theme);
        await activate(page, link('Older #202'));
        assert.match(await reader.innerText(), /2 of 5 on this page/);
        assert.equal(await link('Newer #204').getAttribute('href'), queue + '/204' + older);
        await activate(page, link('Show in queue'));
        assert.equal(await link('Alert #203').count(), 0);
        await activate(page, link('Clear filters'));
        assert.equal(page.url(), origin + queue);
        assert.equal(await page.locator('.operator-alert-scope').count(), 0);
        assert.deepEqual(posts, ['acknowledge']);
        assert.equal(responses.at(-1).events.length, 1);
        assert.equal(responses.at(-1).audits.length, 1);
    });
}

test('Queue summaries, native filters and reader navigation reflow with long numbers and enlarged text', {timeout:45000}, async t => {
    const {page, fixture, posts} = await environment(t, 320, false, 'dark', true);
    const fitAtDoubleSize = async () => {
        await page.locator('html').evaluate(el => { el.style.fontSize = '200%'; });
        await fits(page);
        assert.deepEqual(await page.locator('.operator-alerts').evaluate(root =>
            [...root.querySelectorAll('a,button,select,summary,input,li,h1,h2')].filter(el => {
                const box=el.getBoundingClientRect();
                return box.width > 0 && (box.left < -1 || box.right > innerWidth+1);
            }).map(el=>el.tagName)
        ), []);
    };
    await page.goto(origin + queue);
    await capture(page, 'mixed-queue', 320, 'dark');
    await fitAtDoubleSize();
    await fixture({seedMany:true});
    await page.goto(origin + queue + '?state=open&severity=error&source=job%3Aservice.provision');
    await fitAtDoubleSize();
    await page.locator('.operator-alert-filters>summary').press('Enter');
    await fitAtDoubleSize();
    await page.goto(origin + queue + '/219?state=open&source=job%3Aservice.provision');
    await fitAtDoubleSize();
    await page.goto(origin + queue + '?number=9223372036854775807');
    await fitAtDoubleSize();
    assert.equal(await page.getByRole('link', {name:'View all recorded alerts'}).getAttribute('href'), queue + '?state=all');
    assert.deepEqual(posts, []);
});

test('saved request error detail returns to the same older page without JavaScript', {timeout:30000}, async t=>{
    const {page,fixture,responses,posts}=await environment(t,390,false,'light',true);
    await fixture({journalSize:'near'});
    await page.goto(origin+queue+'?request_ref=&browse_error_refs=1');
    await activate(page,page.getByRole('link',{name:'Older saved references',exact:true}));
    const older=new URL(page.url());
    const before=older.searchParams.get('before_ref');
    assert.match(before,/^[a-f0-9]{24}$/);
    const list=page.getByRole('list',{name:'Saved request error references'});
    const references=await list.getByRole('link').allTextContents();
    const first=list.getByRole('link').first();
    const target=new URL(await first.getAttribute('href'),origin);
    assert.equal(target.searchParams.get('return_before'),before);
    const code=target.searchParams.get('request_ref');
    const expectedReturn=older.href+'#saved-error-'+code;
    await activate(page,first);
    await page.getByRole('region',{name:'Saved error reference',exact:true}).waitFor();
    const back=page.getByRole('link',{name:'Back to saved references',exact:true});
    assert.equal(new URL(await back.getAttribute('href'),origin).href,expectedReturn);
    await activate(page,back);
    assert.equal(page.url(),expectedReturn);
    await list.locator('#saved-error-'+code+':focus').waitFor({state:'visible'});
    await page.keyboard.press('Tab');
    await list.getByRole('link').nth(1).and(page.locator(':focus')).waitFor({state:'visible'});
    assert.deepEqual(await list.getByRole('link').allTextContents(),references);
    assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
    assert.deepEqual(responses.at(-1).events,[]);
    assert.deepEqual(posts,[]);
    await fits(page);
});

test('operators can open saved references straight from a retained category count', {timeout:30000}, async t=>{
    const {page,fixture,responses,posts}=await environment(t,320,false,'dark',true);
    await page.goto(origin+queue+'?request_ref=');
    const summary=page.getByRole('region',{name:'Saved platform errors'});
    const direct=summary.getByRole('link',{name:'Browse database error references',exact:true});
    await direct.waitFor({timeout:4000});
    const ref='1a2b3c4d5e6f101112131415';
    assert.doesNotMatch(await summary.innerHTML(),new RegExp(ref));
    assert.equal(await summary.getByRole('link',{name:'Browse application type error references',exact:true}).count(),0);
    const href=queue+'?request_ref=&browse_error_refs=1&error_category=database';
    assert.equal(await direct.getAttribute('href'),href);
    assert.ok((await direct.boundingBox()).height>=44);
    await Promise.all([page.waitForURL(origin+href),activate(page,direct)]);
    const results=page.getByRole('region',{name:'Saved error references'});
    assert.equal(await results.getByLabel('Error category',{exact:true}).inputValue(),'database');
    assert.deepEqual(await results.getByRole('list',{name:'Saved request error references'}).getByRole('link').allTextContents(),['Reference '+ref]);
    assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
    assert.equal(posts.length,0);
    const denied=await fixture({path:href,actor:3});
    assert.equal(denied.status,403);
    assert.doesNotMatch(denied.body,new RegExp(ref));
    await fits(page);
});

test('daily retained error counts open the exact UTC day and keep it through paging', {timeout:30000}, async t=>{
    const {page,fixture,posts}=await environment(t,320,false,'dark',true);
    await fixture({utcDayFixture:true});
    await page.goto(origin+queue+'?request_ref=');
    const counts=page.getByRole('region',{name:'Saved platform errors',exact:true});
    await counts.getByText('See saved errors by UTC day',{exact:true}).press('Enter');
    const newest=counts.getByRole('table').locator('tbody tr').first();
    const day=await newest.locator('time').getAttribute('datetime');
    const original=origin+queue+'?request_ref=&browse_error_refs=1&error_day='+day;
    const exactCategory=newest.getByRole('link',{name:'Browse saved application type errors for '+day+' UTC (1)',exact:true});
    assert.equal(await exactCategory.count(),1,'The daily category count links to its saved references');
    assert.equal(await exactCategory.textContent(),'1');
    assert.ok((await exactCategory.boundingBox()).height>=44);
    const zeroCounts=counts.getByRole('table').locator('tbody td').filter({hasText:/^\s*0\s*$/});
    assert.ok(await zeroCounts.count()>0);
    assert.equal(await zeroCounts.getByRole('link').count(),0);
    await fits(page);
    const scopedHref=original+'&error_category=type';
    assert.equal(new URL(await exactCategory.getAttribute('href'),origin).href,scopedHref);
    await Promise.all([page.waitForURL(scopedHref),activate(page,exactCategory)]);
    const exactResults=page.getByRole('region',{name:'Saved error references',exact:true});
    await exactResults.getByText('Saved UTC day: '+day,{exact:true}).waitFor();
    assert.equal(await exactResults.getByLabel('Error category',{exact:true}).inputValue(),'type');
    assert.equal(await exactResults.getByRole('listitem').count(),1);
    const denied=await fixture({path:new URL(scopedHref).pathname+new URL(scopedHref).search,actor:3});
    assert.equal(denied.status,403);
    await activate(page,exactResults.getByRole('link',{name:'Back to saved error counts',exact:true}));
    await page.waitForURL(origin+queue+'?request_ref=');
    await counts.getByText('See saved errors by UTC day',{exact:true}).press('Enter');
    const link=newest.getByRole('link',{name:'Browse saved errors for '+day+' UTC',exact:true});
    await link.waitFor({timeout:4000});
    await activate(page,link);
    await page.waitForURL(original);
    const refs=page.getByRole('region',{name:'Saved error references',exact:true});
    await refs.getByText('Saved UTC day: '+day,{exact:true}).waitFor();
    assert.equal(await refs.getByRole('listitem').count(),25);
    assert.equal(await refs.getByRole('link',{name:'Reference '+'1c'.padStart(24,'0'),exact:true}).count(),0);
    const older=refs.getByRole('link',{name:'Older saved references',exact:true});
    await activate(page,older);
    const cursor=page.url();
    assert.equal(new URL(cursor).searchParams.get('error_day'),day);
    assert.equal(await refs.getByRole('listitem').count(),2);
    assert.equal(await refs.getByText('There are no older saved references matching these filters.',{exact:true}).count(),1);
    assert.equal(await refs.getByText('You have reached the oldest saved references in this log.',{exact:true}).count(),0);
    const allReferences=refs.getByRole('link',{name:'Show all saved references',exact:true});
    assert.equal(new URL(await allReferences.getAttribute('href'),origin).href,origin+queue+'?request_ref=&browse_error_refs=1');
    await activate(page,allReferences);
    await page.waitForURL(origin+queue+'?request_ref=&browse_error_refs=1');
    assert.equal(await refs.getByText('Saved UTC day: '+day,{exact:true}).count(),0);
    await page.goto(cursor);
    const firstOnDay=refs.getByRole('listitem').first().getByRole('link');
    const firstOnDayCode=new URL(await firstOnDay.getAttribute('href'),origin).searchParams.get('request_ref');
    await activate(page,firstOnDay);
    await page.getByRole('region',{name:'Saved error reference',exact:true}).waitFor();
    await activate(page,page.getByRole('link',{name:'Back to saved references',exact:true}));
    await page.waitForURL(cursor+'#saved-error-'+firstOnDayCode);
    await refs.getByLabel('Error category',{exact:true}).selectOption('type');
    await activate(page,refs.getByRole('button',{name:'Filter saved errors',exact:true}));
    assert.equal(new URL(page.url()).searchParams.get('error_day'),day);
    assert.equal(await refs.getByRole('listitem').count(),1);
    const filteredDay=page.url();
    const code=(await refs.getByRole('listitem').first().getByRole('link').innerText()).replace('Reference ','');
    const find=page.getByRole('button',{name:'Find reference',exact:true});
    await page.getByLabel('Error reference',{exact:true}).fill(code);
    await activate(page,find);
    const back=page.getByRole('link',{name:'Back to saved references',exact:true});
    await page.getByRole('region',{name:'Saved error reference',exact:true}).waitFor();
    assert.equal(await back.count(),1,'A typed lookup keeps the originating list');
    const missing='abcdef'.repeat(4);
    await page.getByLabel('Error reference',{exact:true}).fill(missing);
    await activate(page,find);
    await page.getByRole('heading',{name:'Reference not found',exact:true}).waitFor();
    const backTarget=new URL(await back.getAttribute('href'),origin);
    assert.equal(backTarget.searchParams.get('error_day'),day);
    assert.equal(backTarget.searchParams.get('error_category'),'type');
    assert.equal(new URL(filteredDay).searchParams.get('error_category'),'type');
    await activate(page,back);
    await refs.getByText('Saved UTC day: '+day,{exact:true}).waitFor();
    await activate(page,refs.getByRole('link',{name:'Show all saved dates',exact:true}));
    assert.equal(new URL(page.url()).searchParams.get('error_day'),null);
    assert.equal(new URL(page.url()).searchParams.get('error_category'),'type');
    const malformed=await fixture({path:queue+'?request_ref=&browse_error_refs=1&error_day=2026-02-30'});
    assert.equal(malformed.status,422);
    assert.doesNotMatch(malformed.body,/Reference 0000/);
    assert.equal(posts.length,0);
    await fits(page);
});

test('saved error category prepaginates and survives an exact detail return without scripts', {timeout:30000}, async t=>{
    const {page,fixture,responses,posts}=await environment(t,320,false,'dark',true);
    await fixture({journalSize:'near'});
    const browse=origin+queue+'?request_ref=&browse_error_refs=1';
    await page.goto(browse);
    const category=page.getByLabel('Error category',{exact:true});
    const filter=page.getByRole('button',{name:'Filter saved errors',exact:true});
    const older=page.getByRole('link',{name:'Older saved references',exact:true});
    await category.selectOption('database');
    await activate(page,filter);
    await page.waitForURL(browse+'&error_category=database');
    assert.equal(await page.getByText('No saved references in this category on this page.',{exact:true}).count(),1);
    assert.equal(await older.count(),0);
    await category.selectOption('type');
    await activate(page,filter);
    await page.waitForURL(browse+'&error_category=type');
    const list=page.getByRole('list',{name:'Saved request error references'});
    assert.equal(await list.getByRole('link').count(),25);
    await activate(page,older);
    const pageTwo=new URL(page.url());
    assert.equal(pageTwo.searchParams.get('error_category'),'type');
    assert.match(pageTwo.searchParams.get('before_ref'),/^[a-f0-9]{24}$/);
    const rows=await list.getByRole('link').allTextContents();
    const firstType=list.getByRole('link').first();
    const firstTypeCode=new URL(await firstType.getAttribute('href'),origin).searchParams.get('request_ref');
    await activate(page,firstType);
    await page.getByRole('region',{name:'Saved error reference',exact:true}).waitFor();
    const back=page.getByRole('link',{name:'Back to saved references',exact:true});
    assert.equal(new URL(await back.getAttribute('href'),origin).href,pageTwo.href+'#saved-error-'+firstTypeCode);
    await activate(page,back);
    assert.equal(await category.inputValue(),'type');
    assert.deepEqual(await list.getByRole('link').allTextContents(),rows);
    await fits(page);
    const otherScope=new URL(pageTwo.href);
    otherScope.searchParams.set('error_category','database');
    assert.equal((await page.goto(otherScope.href)).status(),409,'A cursor from another category cannot page this category');
    assert.equal(await list.count(),0);
    assert.equal((await page.goto(browse+'&error_category=unknown')).status(),422);
    const denied=await fixture({path:queue+'?request_ref=&browse_error_refs=1&error_category=type',actor:3});
    assert.equal(denied.status,403);
    assert.ok(!denied.body.includes('Saved error references'));
    assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
    assert.deepEqual(posts,[]);
});

for(const theme of ['light','dark'])test('saved error category keeps the applied label readable at enlarged text '+theme,async t=>{
    const {page,fixture,posts,responses}=await environment(t,320,false,theme,true);
    await fixture({journalSize:'near'});
    const browse=origin+queue+'?request_ref=&browse_error_refs=1';
    await page.goto(browse+'&error_category=type');
    const category=page.getByLabel('Error category',{exact:true});
    const filter=page.getByRole('button',{name:'Filter saved errors',exact:true});
    const applied=page.getByText('Applied category: Application type errors',{exact:true});
    const list=page.getByRole('list',{name:'Saved request error references'});
    assert.equal(await category.inputValue(),'type');
    assert.equal(await category.locator('option:checked').innerText(),'Application type errors');
    assert.equal(await list.getByRole('link').count(),25);
    const sizes=[[320,100,false],[390,100,false],[768,100,false],[1440,100,false],[320,200,true],[390,200,true],[768,200,false],[1440,200,false]];
    for(const [width,scale,visible] of sizes){
        await page.setViewportSize({width,height:950});
        await page.evaluate(scale=>{document.documentElement.style.fontSize=scale+'%'},scale);
        assert.equal(await applied.isVisible(),visible,'Applied result context is shown only when the select cannot fit its full label');
        if(visible){
            const geometry=await applied.evaluate(root=>{
                const fragments=[];
                const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
                while(walker.nextNode()){
                    const node=walker.currentNode;
                    for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                        const boxes=[...range.getClientRects()].filter(box=>box.width>0&&box.height>0);
                        if(new Set(boxes.map(box=>Math.round(box.y))).size>1)fragments.push(match[0]);
                    }
                }
                return {fragments,over:root.scrollWidth>root.clientWidth+2};
            });
            assert.deepEqual(geometry,{fragments:[],over:false});
        }
        assert.ok((await filter.boundingBox()).height>=44);
        await fits(page);
    }
    await page.setViewportSize({width:320,height:950});await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    await category.selectOption('database');
    assert.ok(await applied.isVisible(),'Changing the unsent native selection must not change applied results');
    assert.equal(new URL(page.url()).searchParams.get('error_category'),'type');
    await activate(page,filter);
    await page.waitForURL(browse+'&error_category=database');
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    assert.ok(await page.getByText('Applied category: Database errors',{exact:true}).isVisible());
    assert.ok(await page.getByText('No saved references in this category on this page.',{exact:true}).isVisible());
    await category.selectOption('type');await activate(page,filter);
    await page.waitForURL(browse+'&error_category=type');
    await activate(page,page.getByRole('link',{name:'Older saved references',exact:true}));
    const older=new URL(page.url());
    assert.equal(older.searchParams.get('error_category'),'type');
    const rows=await list.getByRole('link').allTextContents();
    const first=list.getByRole('link').first();
    const target=new URL(await first.getAttribute('href'),origin);
    const code=target.searchParams.get('request_ref');
    await activate(page,first);await page.getByRole('region',{name:'Saved error reference',exact:true}).waitFor();
    const back=page.getByRole('link',{name:'Back to saved references',exact:true});
    assert.equal(new URL(await back.getAttribute('href'),origin).href,older.href+'#saved-error-'+code);
    await activate(page,back);
    await list.locator('#saved-error-'+code+':focus').waitFor({state:'visible'});
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    assert.ok(await applied.isVisible());
    assert.deepEqual(await list.getByRole('link').allTextContents(),rows);
    const stale=new URL(older);stale.searchParams.set('error_category','database');
    assert.equal((await page.goto(stale.href)).status(),409);
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    assert.ok(await page.getByText('Applied category: Database errors',{exact:true}).isVisible());
    assert.equal(await list.count(),0);
    assert.equal((await page.goto(browse+'&error_category=invalid')).status(),422);
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    assert.equal(await page.locator('.operator-error-applied-category').count(),0);
    await page.goto(browse+'&error_category=type');
    await category.selectOption('');await activate(page,filter);
    await page.waitForURL(url=>url.searchParams.get('error_category')==='');
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    assert.equal(await page.locator('.operator-error-applied-category').count(),0);
    assert.equal(await category.inputValue(),'');
    assert.equal(await list.getByRole('link').count(),25);
    await privateProjection(page);assert.deepEqual(posts,[]);assert.deepEqual(responses.at(-1).events,[]);
    assert.equal(responses.at(-1).headers['Cache-Control'],'private, no-store, max-age=0');
});
