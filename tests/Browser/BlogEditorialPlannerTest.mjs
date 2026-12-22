import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, existsSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import {registerPlannerCalendarTests} from './blog-planner-calendar-cases.mjs';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin = 'https://editorial-planner.test';
const root = fileURLToPath(new URL('../../public', import.meta.url));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const planner = '/services/10/articles/planner?month=2030-04&timezone=UTC&day=2030-04-15';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, { width=390, theme='light', empty=false, javascript=false }={}) {
    const args=[fileURLToPath(new URL('./blog-planner-fixture.php',import.meta.url))];
    if(empty) args.push('--empty');
    const child=spawn(process.env.PHP_BINARY||'php',args);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    const done=once(child,'exit');let stderr='';child.stderr.on('data',data=>stderr+=data);
    const initial=JSON.parse((await lines.next()).value);assert.equal(initial.ready,true);
    let pending=Promise.resolve();
    const fixture=input=>{
        const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const row=await lines.next();assert.equal(row.done,false,stderr);return JSON.parse(row.value);});
        pending=next.catch(()=>{});return next;
    };
    const context=await browser.newContext({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled:javascript});
    const errors=[],posts=[],responses=[];let latest=initial.state;
    await context.route('**/*',async route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'No provider or foreign network request');
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/')){
            const file=resolve(root,'.'+url.pathname);assert.ok(file.startsWith(root+'/assets/')&&existsSync(file),file);
            return route.fulfill({contentType:file.endsWith('.css')?'text/css':file.endsWith('.js')?'text/javascript':'image/svg+xml',body:readFileSync(file)});
        }
        if(url.pathname==='/login')return route.fulfill({contentType:'text/html',body:'<h1>Sign in</h1>'});
        if(request.method()==='POST')posts.push({url:url.pathname,body:request.postData()});
        const result=await fixture({method:request.method(),url:url.pathname+url.search,body:request.postData()||'',accept:request.headers().accept||''});
        responses.push({method:request.method(),url:url.pathname+url.search,status:result.response.status,location:result.response.headers.Location});
        if(request.method()==='GET')assert.deepEqual(result.state,latest,'Planner and time-check GETs do not mutate saved state');
        latest=result.state;assert.equal(latest.published_sha256,initial.state.published_sha256,'Public bytes stay unchanged');
        // Match the existing Article fixture's deterministic redirect transport.
        // The real controller status/Location remain recorded and independently asserted in PHP.
        if(result.response.headers.Location)return route.fulfill({status:200,headers:{refresh:'0; url='+new URL(result.response.headers.Location,url).href},body:''});
        return route.fulfill({status:result.response.status,headers:result.response.headers,body:result.response.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(7000);page.on('pageerror',error=>errors.push(error.message));
    t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await done)[0],0,stderr);assert.equal(stderr,'');assert.deepEqual(errors,[]);});
    const control=async name=>{const result=await fixture({control:name});latest=result.state;return result;};
    return {page,context,control,posts,responses,initial,state:()=>latest};
}

async function choosePlans(page, titles) {
    for(const title of titles) await page.getByRole('checkbox',{name:'Select '+title+' to move',exact:true}).check();
}
async function reviewMove(page, days='7') {
    await page.getByLabel('Calendar days to move (negative means earlier)',{exact:true}).fill(days);
    await page.getByRole('button',{name:'Review planned moves',exact:true}).click();
    await page.getByRole('heading',{name:/Review [0-9]+ planned moves/}).waitFor();
}
async function confirmMove(page) {
    await page.getByRole('checkbox',{name:'Move these private plans. Any recorded pending release approvals must be reviewed again.',exact:true}).check();
    await page.getByRole('button',{name:'Confirm planned moves',exact:true}).click();
}

for(const width of [390,1440]) for(const theme of ['light','dark']) {
    test(`native editorial calendar reviews and atomically moves a week at ${width}px ${theme}`,async t=>{
        const {page,posts,responses,state,initial}=await environment(t,{width,theme,javascript:theme==='dark'});
        await page.goto(origin+planner);
        await page.getByRole('heading',{name:'Editorial planner',exact:true}).waitFor();
        assert.equal(await page.locator('article.planner-plan').getByRole('heading',{name:'Cancelled plan',exact:true}).count(),0);
        assert.equal(await page.getByRole('checkbox',{name:'Select Newer saved draft to move',exact:true}).isDisabled(),true);
        assert.equal(await page.getByRole('checkbox',{name:'Select Past plan to move',exact:true}).isDisabled(),true);
        const before=state().website_blog_publication_plans;
        await choosePlans(page,['Garden & Guide','Workshop how-to']);
        const review=page.getByRole('button',{name:'Review planned moves',exact:true});
        await review.focus();assert.ok((await review.boundingBox()).height>=44);
        await page.keyboard.press('Enter');
        await page.getByRole('heading',{name:'Review 2 planned moves',exact:true}).waitFor();
        assert.deepEqual(state().website_blog_publication_plans,before);
        assert.ok(await page.getByText('No plan has moved yet.',{exact:false}).isVisible());
        assert.ok(await page.getByText('A recorded pending release approval will be held.',{exact:false}).isVisible());
        assert.ok(await page.getByText('2030-04-17T13:00:00Z',{exact:true}).isVisible());
        await confirmMove(page);
        await page.waitForURL(url=>url.pathname==='/services/10/articles/planner');
        await page.waitForLoadState();
        await page.getByText('2 private plans moved. 1 recorded release approvals now need a fresh review.',{exact:false}).waitFor();
        assert.equal(posts.length,2);
        const changed=state().website_blog_publication_plans.filter(row=>[initial.ids.garden,initial.ids.workshop].includes(row.article_id));
        assert.ok(changed.every(row=>row.plan_version===2));
        assert.equal(changed.find(row=>row.article_id===initial.ids.garden).timezone,'America/New_York');
        assert.equal(state().website_blog_scheduled_releases[0].status,'needs_review');
        assert.deepEqual(state().website_article_revisions,initial.state.website_article_revisions);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    });
}

test('a beginner creates a private draft and returns to a date-prefilled native planning flow without JavaScript',async t=>{
    const {page,context,state,posts}=await environment(t,{empty:true});
    await page.goto(origin+planner);
    const popup=page.waitForEvent('popup');await page.getByRole('link',{name:'Write an article (new tab)',exact:true}).click();
    const editor=await popup;await editor.waitForLoadState();assert.equal(await editor.evaluate(()=>window.opener),null);
    await editor.getByLabel('Article title',{exact:true}).fill('My first planned article');
    await editor.getByLabel('Your article',{exact:true}).fill('My private saved story.');
    await editor.getByRole('button',{name:'Save draft',exact:true}).click();
    await editor.getByRole('heading',{name:'Edit article draft',exact:true}).waitFor();
    assert.equal(state().website_blog_publication_plans.length,0);
    await page.reload();
    await page.getByRole('link',{name:'Plan this saved draft',exact:true}).click();
    await page.getByRole('heading',{name:'Check a publication time',exact:true}).waitFor();
    assert.equal(await page.getByLabel('Date and local time',{exact:true}).inputValue(),'2030-04-15T09:00');
    assert.equal(await page.getByLabel('Timezone for this check',{exact:true}).inputValue(),'UTC');
    await page.getByRole('button',{name:'Check time',exact:true}).click();
    await page.getByRole('button',{name:'Save planned time',exact:true}).click();
    await page.getByText('Saved publication plan',{exact:true}).waitFor();
    await page.getByRole('link',{name:'Back to editorial planner',exact:true}).click();
    await page.getByRole('heading',{name:'My first planned article',exact:true}).waitFor();
    assert.equal(state().website_blog_publication_plans.length,1);
    assert.equal(state().website_blog_scheduled_releases.length,0);
    assert.equal(await editor.getByLabel('Your article',{exact:true}).inputValue(),'My private saved story.');
    assert.equal(posts.length,2);
    assert.equal(context.pages().length,2);
});

test('native planner returns to the first plan page with keyboard focus, exact topic and literal search',async t=>{
    const {page,control,posts,state}=await environment(t,{width:390});await control('busy');
    const before=state();
    await page.goto(origin+planner+'&q=Bulk&topic=Garden');
    assert.equal(await page.getByRole('heading',{name:'Bulk plan 101',exact:true}).count(),0);
    await page.getByRole('link',{name:'More plans in this month',exact:true}).click();
    await page.getByRole('heading',{name:'Bulk plan 101',exact:true}).waitFor();
    assert.equal(new URL(page.url()).searchParams.get('topic'),'Garden');
    assert.equal(new URL(page.url()).searchParams.get('q'),'Bulk');
    await page.getByRole('link',{name:'First plan page',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Bulk plan 1',exact:true}).waitFor();
    const returned=new URL(page.url());
    assert.equal(returned.hash,'#planner-plans');
    assert.equal(returned.searchParams.has('after'),false);
    assert.equal(returned.searchParams.get('topic'),'Garden');
    assert.equal(returned.searchParams.get('q'),'Bulk');
    await page.locator('#planner-plans:focus').waitFor();
    assert.deepEqual(posts,[]);
    assert.deepEqual(state(),before);
    await page.getByLabel('Saved title contains',{exact:true}).fill('Workshop');
    await page.getByLabel('Exact saved topic (optional)',{exact:true}).fill('Workshop');
    await page.getByRole('button',{name:'Show planner',exact:true}).click();
    await page.getByRole('heading',{name:'Workshop how-to',exact:true}).waitFor();
    assert.equal(await page.getByRole('heading',{name:'Garden & Guide',exact:true}).count(),0);
});

test('native month and timezone changes show the stored plan in the chosen local date and retain the original zone',async t=>{
    const {page}=await environment(t,{width:1440});
    await page.goto(origin+planner);
    await page.getByLabel('Display times in',{exact:true}).selectOption('Asia/Kathmandu');
    await page.getByLabel('View',{exact:true}).selectOption('calendar');
    await page.getByRole('button',{name:'Show planner',exact:true}).click();
    await page.getByRole('heading',{name:'April 2030 in Asia/Kathmandu',exact:true}).waitFor();
    const garden=page.locator('article.planner-plan').filter({has:page.getByRole('heading',{name:'Garden & Guide',exact:true})});
    assert.ok((await garden.textContent()).includes('18:45'));
    assert.ok((await garden.textContent()).includes('2030-04-10 09:00 in America/New_York'));
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    await page.getByRole('link',{name:'Next month',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'May 2030 in Asia/Kathmandu',exact:true}).waitFor();
    assert.equal(new URL(page.url()).hash,'#planner-plans');
    await page.locator('#planner-plans:focus').waitFor();
    assert.ok(await page.getByText('No matching plans in this month.',{exact:false}).isVisible());
    await page.getByRole('link',{name:'Previous month',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Garden & Guide',exact:true}).waitFor();
    assert.equal(new URL(page.url()).hash,'#planner-plans');
    await page.locator('#planner-plans:focus').waitFor();
});

test('a stale review locates only blocked selected plans and keeps all saved state and other choices',async t=>{
    const {page,control,state,posts,responses}=await environment(t,{width:390,javascript:false});
    const recovery=page.getByRole('region',{name:'Selected plans here that need individual review',exact:true});
    await page.goto(origin+planner);assert.equal(await recovery.count(),0);
    await choosePlans(page,['Garden & Guide','Workshop how-to']);await reviewMove(page);
    assert.equal(await recovery.count(),0);
    await control('peer');const before=state();
    await confirmMove(page);
    await page.getByRole('alert').filter({hasText:'Nothing was moved.'}).waitFor();
    assert.deepEqual(state(),before);
    assert.equal(responses.at(-1).status,409);
    assert.equal(await page.getByRole('button',{name:'Confirm planned moves',exact:true}).count(),0);
    assert.equal(await page.getByRole('checkbox',{name:'Select Workshop how-to to move',exact:true}).isChecked(),true);
    const stale=page.getByRole('checkbox',{name:'Select Peer current garden to move',exact:true});
    assert.equal(await stale.isDisabled(),true);
    assert.deepEqual(await recovery.getByRole('link').allTextContents(),['Peer current garden']);
    const jump=recovery.getByRole('link',{name:'Peer current garden',exact:true});
    const fragment=await jump.getAttribute('href');
    const count=responses.length;
    await Promise.all([page.waitForURL(url=>url.hash===fragment),jump.press('Enter')]);
    assert.equal(await page.evaluate(()=>document.activeElement.textContent),'Peer current garden');
    assert.match(await page.locator(fragment).locator('..').innerText(),/Newer draft saved/);
    assert.equal(await page.getByRole('checkbox',{name:'Select Workshop how-to to move',exact:true}).isChecked(),true);
    assert.equal(responses.length,count);
    assert.equal(posts.length,2);
    assert.deepEqual(state(),before);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('a late audit failure keeps plans approvals and public bytes and requires explicit fresh recovery',async t=>{
    const {page,control,state}=await environment(t);
    await page.goto(origin+planner);await choosePlans(page,['Garden & Guide','Workshop how-to']);await reviewMove(page);
    await control('fail-audit');const before=state();
    await confirmMove(page);await page.getByRole('alert').filter({hasText:'We could not confirm the move.'}).waitFor();
    assert.deepEqual(state(),before);
    assert.equal(await page.getByRole('button',{name:'Review planned moves',exact:true}).isDisabled(),true);
    assert.equal(await page.getByRole('button',{name:'Confirm planned moves',exact:true}).count(),0);
    assert.equal(await page.getByRole('region',{name:'Selected plans here that need individual review',exact:true}).count(),0);
    assert.equal((await page.locator('body').textContent()).includes('PRIVATE-PLANNER-ERROR'),false);
    const popup=page.waitForEvent('popup');await page.getByRole('link',{name:'Open current planner in a new tab',exact:true}).click();
    const current=await popup;await current.waitForLoadState();assert.equal(await current.evaluate(()=>window.opener),null);
    assert.equal(await current.getByRole('button',{name:'Review planned moves',exact:true}).isEnabled(),true);
});

for(const [month,title]of[['2030-03','Clock gap plan'],['2030-10','Clock fold plan']])test(`batch review refuses a clock transition in ${month} without partially moving any selected plan`,async t=>{
    const {page,control,state}=await environment(t);await control('dst');
    await page.goto(origin+'/services/10/articles/planner?month='+month+'&timezone=America%2FNew_York');
    await choosePlans(page,[title]);const before=state().website_blog_publication_plans;
    await page.getByRole('button',{name:'Review planned moves',exact:true}).click();
    await page.getByRole('alert').filter({hasText:'repeated, missing or past local time'}).waitFor();
    assert.deepEqual(state().website_blog_publication_plans,before);
    assert.equal(await page.getByRole('button',{name:'Confirm planned moves',exact:true}).count(),0);
});

test('cancelled plan inclusion and enlarged phone text retain usable keyboard controls',async t=>{
    const {page}=await environment(t,{width:390,theme:'dark',javascript:true});
    await page.goto(origin+planner);await page.addStyleTag({content:'html{font-size:200%}'});
    await page.getByRole('checkbox',{name:'Include cancelled private plans',exact:true}).check();
    await page.getByRole('button',{name:'Show planner',exact:true}).click();await page.addStyleTag({content:'html{font-size:200%}'});
    await page.locator('article.planner-plan').getByRole('heading',{name:'Cancelled plan',exact:true}).waitFor();
    const cancelled=page.getByRole('checkbox',{name:'Select Cancelled plan to move',exact:true});assert.equal(await cancelled.isDisabled(),true);
    const month=page.getByRole('link',{name:'Next month',exact:true});await month.focus();
    assert.ok((await month.boundingBox()).height>=44);
    assert.notEqual(await month.evaluate(el=>getComputedStyle(el).outlineStyle),'none');
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for (const control of ['foreign','revoked','signed-out']) {
    test(`native confirmation rechecks ${control} authority before returning private planner data`, async t => {
        const {page,control:change,state,posts,responses}=await environment(t);
        await page.goto(origin+planner);
        await choosePlans(page,['Garden & Guide','Workshop how-to']);
        await reviewMove(page);
        const result=await change(control), before=result.state;
        await confirmMove(page);
        if(control==='signed-out') {
            await page.getByRole('heading',{name:'Sign in',exact:true}).waitFor();
            assert.equal(responses.at(-1).location,'/login');
        } else {
            await page.getByRole('heading',{name:'Articles unavailable',exact:true}).waitFor();
            assert.equal(responses.at(-1).status,404);
            assert.equal(await page.getByRole('heading',{name:'Garden & Guide',exact:true}).count(),0);
        }
        assert.equal(posts.length,2);
        assert.deepEqual(state().website_blog_publication_plans,before.website_blog_publication_plans);
        assert.deepEqual(state().website_blog_scheduled_releases,before.website_blog_scheduled_releases);
        assert.deepEqual(state().audit_logs,before.audit_logs);
    });
}

test('native invalid navigation recovers to an explicit UTC month without applying a pending batch', async t => {
    const {page,initial,state,posts,responses}=await environment(t);
    await page.goto(origin+planner+'&timezone=Not%2FAZone');
    await page.getByRole('heading',{name:'Editorial planner',exact:true}).waitFor();
    assert.equal(responses.at(-1).status,422);
    assert.match(await page.getByRole('alert').textContent(),/Showing this month in UTC/);
    assert.equal(await page.getByLabel('Display times in',{exact:true}).inputValue(),'UTC');
    assert.equal(await page.getByLabel('Month',{exact:true}).inputValue(),'2030-04');
    assert.equal(posts.length,0);
    assert.deepEqual(state(),initial.state);
});

test('planner applies timing before rendering and downloading without JavaScript',async t=>{
    const {page,posts,state,initial}=await environment(t,{width:390,javascript:false});
    await page.goto(origin+planner);
    const timing=page.getByLabel('Planned time',{exact:true});
    const plans=page.locator('article.planner-plan');
    await timing.selectOption('past');
    await Promise.all([page.waitForURL(url=>url.searchParams.get('timing')==='past'),page.getByRole('button',{name:'Show planner',exact:true}).press('Enter')]);
    await plans.getByRole('heading',{name:'Past plan',exact:true}).waitFor();
    assert.equal(await plans.count(),1);
    const calendar=page.getByRole('link',{name:'Download private calendar (.ics)',exact:true});
    assert.equal(new URL(await calendar.getAttribute('href'),origin).searchParams.get('timing'),'past');
    const [download]=await Promise.all([page.waitForEvent('download'),calendar.press('Enter')]);
    const downloadedPath=await download.path();
    assert.ok(downloadedPath);
    const body=readFileSync(downloadedPath,'utf8');
    assert.match(body,/SUMMARY:Blog plan: Past plan/);assert.doesNotMatch(body,/Garden & Guide|Workshop how-to/);
    await page.reload();
    assert.equal(await timing.inputValue(),'past');
    await timing.selectOption('upcoming');
    await Promise.all([page.waitForURL(url=>url.searchParams.get('timing')==='upcoming'),page.getByRole('button',{name:'Show planner',exact:true}).press('Enter')]);
    await plans.getByRole('heading',{name:'Garden & Guide',exact:true}).waitFor();
    assert.equal(await plans.getByRole('heading',{name:'Past plan',exact:true}).count(),0);
    assert.equal(await plans.getByRole('heading',{name:'Cancelled plan',exact:true}).count(),0);
    assert.deepEqual(posts,[]);assert.deepEqual(state(),initial.state);
});

registerPlannerCalendarTests({environment, origin, planner});

test('go to today keeps planner filters and puts the selected day on screen by keyboard',async t=>{
    const {page,posts}=await environment(t,{width:390,theme:'dark'});
    const start='/services/10/articles/planner?month=2030-03&timezone=America%2FLos_Angeles&view=calendar&q=Garden&topic=Garden&day=2030-03-07&draft_before=88';
    await page.goto(origin+start);
    const today=page.getByRole('link',{name:'Go to today',exact:true});
    await today.press('Enter');
    await page.waitForURL(url=>url.hash==='#planner-day-2030-04-05');
    const url=new URL(page.url());
    assert.equal(url.searchParams.get('month'),'2030-04');
    assert.equal(url.searchParams.get('day'),'2030-04-05');
    assert.equal(url.searchParams.get('timezone'),'America/Los_Angeles');
    assert.equal(url.searchParams.get('view'),'calendar');
    assert.equal(url.searchParams.get('topic'),'Garden');
    assert.equal(url.searchParams.get('q'),'Garden');
    assert.equal(url.searchParams.has('draft_before'),false);
    const day=page.locator('#planner-day-2030-04-05');
    assert.equal(await day.getByRole('link',{name:/Today/}).getAttribute('aria-current'),'date');
    assert.ok(await day.evaluate(el=>el.classList.contains('planner-selected-day')&&el.getBoundingClientRect().top<innerHeight));
    assert.equal(await page.getByLabel('Day to start the time check',{exact:true}).inputValue(),'2030-04-05');
    assert.deepEqual(posts,[]);
});

test('empty planner results recover by keyboard without changing the selected display or saved plans', async t => {
    const {page,posts,state,initial}=await environment(t,{width:320,javascript:false});
    const params='?month=2030-04&timezone=America%2FLos_Angeles&view=calendar&day=2030-04-15';
    const path='/services/10/articles/planner'+params;
    await page.goto(origin+path+'&q=DoesNotExist&topic=Garden&timing=past&cancelled=1&draft_before=1');
    const all=page.getByRole('link',{name:'Clear plan filters',exact:true});
    const draft=page.getByRole('link',{name:'Clear draft title and topic filters',exact:true});
    const draftUrl=new URL(await draft.getAttribute('href'),origin);
    for(const key of ['q','topic','after','draft_before']) assert.equal(draftUrl.searchParams.has(key),false);
    assert.equal(draftUrl.searchParams.get('timing'),'past');
    assert.equal(draftUrl.searchParams.get('cancelled'),'1');
    await draft.press('Enter');
    await page.waitForURL(url=>url.hash==='#planner-drafts');
    await page.getByRole('heading',{name:'Unplanned & notes',exact:true}).waitFor();
    await page.getByRole('heading',{name:'Past plan',exact:true}).waitFor();
    assert.equal(await page.getByRole('button',{name:'Review planned moves',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Review this time plan',exact:true}).count()>0,true);

    await page.goto(origin+path+'&q=DoesNotExist&topic=Garden&timing=past&cancelled=1&draft_before=1');
    const url=new URL(await all.getAttribute('href'),origin);
    for(const key of ['q','topic','timing','cancelled','after','draft_before']) assert.equal(url.searchParams.has(key),false);
    for(const [key,value] of Object.entries({month:'2030-04',timezone:'America/Los_Angeles',view:'calendar',day:'2030-04-15'})) {
        assert.equal(url.searchParams.get(key),value);
    }
    await all.press('Enter');
    await page.waitForURL(target=>target.hash==='#planner-plans');
    await page.getByRole('heading',{name:'Garden & Guide',exact:true}).waitFor();
    assert.equal(await page.getByRole('button',{name:'Review planned moves',exact:true}).isEnabled(),true);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);

    const lastPlan = Buffer.from('2030-04-29 12:00:00|999', 'utf8').toString('base64url');
    await page.goto(origin+path+'&q=Garden&after='+lastPlan+'&draft_before=1');
    const firstPage=page.getByRole('link',{name:'Show the first page of plans',exact:true});
    await firstPage.press('Enter');
    await page.waitForURL(target=>target.hash==='#planner-plans');
    await page.getByRole('heading',{name:'Garden & Guide',exact:true}).waitFor();
    const firstUrl=new URL(page.url());
    assert.equal(firstUrl.searchParams.has('after'),false);
    assert.equal(firstUrl.searchParams.get('q'),'Garden');
    assert.equal(firstUrl.searchParams.get('draft_before'),'1');
    assert.deepEqual(posts,[]);
    assert.deepEqual(state(),initial.state);
});

test('saved article preview returns to the same planner page and section without JavaScript',async t=>{
    const {page,posts,state,initial}=await environment(t,{width:320,theme:'dark',javascript:false});
    const sectionPaths=[
        {params:{q:'Garden',topic:'Garden',timing:'upcoming',after:Buffer.from('2030-04-09 09:00:00|1').toString('base64url')}, link:'Review saved article', heading:'Garden & Guide', section:'planner-plans'},
        {params:{q:'Unplanned',topic:'Garden',cancelled:'1',draft_before:'88'}, link:'Preview saved text first', heading:'Unplanned & notes', section:'planner-drafts'},
    ];
    const display={month:'2030-04',timezone:'America/Los_Angeles',view:'calendar',day:'2030-04-15'};
    for(const check of sectionPaths){
        const params={...display,...check.params};
        const list='/services/10/articles/planner?'+new URLSearchParams(params);
        await page.goto(origin+list);
        const panel=page.locator('#'+check.section);
        await panel.getByRole('heading',{name:check.heading,exact:true}).waitFor();
        await panel.getByRole('link',{name:check.link,exact:true}).press('Enter');
        await page.getByRole('heading',{name:'Preview saved draft',exact:true}).waitFor();
        const back=page.getByRole('link',{name:'Back to editorial planner',exact:true});
        assert.equal(await back.count(),1,'Provide a planner return from the private preview');
        const target=new URL(await back.getAttribute('href'),origin);
        assert.equal(target.pathname,'/services/10/articles/planner');
        assert.equal(target.hash,'#'+check.section);
        for(const [key,value] of Object.entries(params)) assert.equal(target.searchParams.get(key),value);
        await back.press('Enter');
        await page.waitForURL(target.href);
        await panel.getByRole('heading',{name:check.heading,exact:true}).waitFor();
    }
    const preview=origin+'/services/10/articles/'+initial.ids.garden+'/preview';
    await page.goto(preview+'?planner_from=plans&planner_month=bad&planner_timezone=UTC');
    await page.getByRole('heading',{name:'Preview saved draft',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Back to editorial planner',exact:true}).count(),0);
    assert.equal(await page.getByRole('link',{name:'Back to saved drafts',exact:true}).count(),1);
    assert.deepEqual(posts,[]);assert.deepEqual(state(),initial.state);
});
