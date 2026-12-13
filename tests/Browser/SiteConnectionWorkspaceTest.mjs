import {test} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {createServer} from 'node:http';
import {readFileSync,writeFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {createHash} from 'node:crypto';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const reports=[],path='/services/10/connection';
async function environment(t,width=390,theme='light'){
    const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./site-connection-fixture.php',import.meta.url))]);
    const completion=once(child,'exit'),lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    let pending=Promise.resolve(),errors='',browser,context,server,origin;const requests=[],serverErrors=[];
    child.stderr.setEncoding('utf8').on('data',chunk=>errors+=chunk);
    function call(input){const answer=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,errors);return JSON.parse(line.value).value;});pending=answer.catch(()=>{});return answer;}
    t.after(async()=>{await context?.close();await browser?.close();if(server)await new Promise(done=>server.close(done));await pending;child.stdin.end();const [code]=await completion;assert.equal(code,0,errors);assert.deepEqual(serverErrors,[]);});
    browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
    context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false,colorScheme:theme,acceptDownloads:true});
    server=createServer(async(req,res)=>{
        try{
            const url=new URL(origin+req.url);let data='';for await(const chunk of req)data+=chunk;
            if(/^\/assets\/[a-zA-Z0-9._-]+\.(css|webp)$/.test(url.pathname)){
                res.writeHead(200,{'Content-Type':url.pathname.endsWith('.css')?'text/css':'image/webp'});res.end(readFileSync(new URL('../../public'+url.pathname,import.meta.url)));return;
            }
            if(url.pathname==='/favicon.ico'){res.writeHead(204);res.end();return;}
            assert.match(url.pathname,/^\/services\/10\/connection(?:\/challenge\/[a-f0-9]{32})?$/);
            const response=await call({op:'route',method:req.method,path:url.pathname,query:Object.fromEntries(url.searchParams),form:Object.fromEntries(new URLSearchParams(data))});
            requests.push({method:req.method,path:url.pathname,status:response.status,location:response.headers.Location??null});
            res.writeHead(response.status,response.headers);res.end(response.body);
        }catch(error){serverErrors.push(error.stack);res.writeHead(500,{'Content-Type':'text/plain'});res.end('Disposable fixture request failed.');}
    });
    server.listen(0,'127.0.0.1');await once(server,'listening');origin='http://127.0.0.1:'+server.address().port;
    await context.route('https://cdn.jsdelivr.net/**',route=>route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)}));
    const page=await context.newPage();page.setDefaultTimeout(8000);
    async function capture(name){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,'No horizontal overflow: '+name);
        const failureContrast=await page.locator('.connection-state-failed').evaluateAll(elements=>elements.filter(el=>el.getBoundingClientRect().width>0).map(el=>{
            const rgb=value=>value.match(/[\d.]+/g).slice(0,3).map(Number),lum=rgb=>rgb.map(n=>{n/=255;return n<=.04045?n/12.92:((n+.055)/1.055)**2.4;}).reduce((sum,n,i)=>sum+n*[.2126,.7152,.0722][i],0);
            const foreground=lum(rgb(getComputedStyle(el).color)),background=lum(rgb(getComputedStyle(el.closest('.connection-result')).backgroundColor));return (Math.max(foreground,background)+.05)/(Math.min(foreground,background)+.05);
        }));assert.ok(failureContrast.every(value=>value>=4.5),'Failure status text remains readable in the selected appearance');if(process.env.SITE_CONNECTION_SCREENSHOTS){mkdirSync(process.env.SITE_CONNECTION_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.SITE_CONNECTION_SCREENSHOTS,`${name}-${width}-${theme}.png`),fullPage:true});}}
    return {page,call,requests,origin,capture,width,theme};
}
async function reach(page,control){for(let n=0;n<160&&!await control.evaluate(el=>el===document.activeElement);n++)await page.keyboard.press('Tab');assert.ok(await control.evaluate(el=>{const style=getComputedStyle(el);return el===document.activeElement&&(style.outlineStyle!=='none'||style.boxShadow!=='none');}),'Tab reaches the native control with visible focus');}
async function activate(page,control){await reach(page,control);assert.ok((await control.boundingBox()).height>=44);await page.keyboard.press('Enter');}
async function fields(page,action){return page.locator(`form:has(input[name=action][value=${action}])`).evaluate(form=>Object.fromEntries(new FormData(form)));}
async function waitNotice(page,text){await page.getByRole('status').filter({hasText:text}).first().waitFor();}
for(const [width,theme]of [[390,'light'],[1440,'dark']])test(`custom site connection workflow has native file download, separate observations and replacement recovery at ${width}px ${theme}`,{timeout:60000},async t=>{
    const e=await environment(t,width,theme),{page,call,origin,capture,requests}=e;const main=page.getByRole('main');
    await page.goto(origin+path);await main.getByRole('heading',{name:'Website connection',exact:true}).waitFor();
    const prepare=main.getByRole('button',{name:'Prepare verification file',exact:true});assert.ok((await prepare.boundingBox()).y<1000,'Primary first task is reachable near the first phone screen');
    assert.match(await main.innerText(),/example\.com/);assert.equal(await main.getByRole('link',{name:'Open checked website (new tab)',exact:true}).count(),0);assert.equal((await call({op:'state'})).calls,0);await capture('initial');
    const initialForm=await fields(page,'prepare');await activate(page,prepare);await waitNotice(page,'Verification file prepared.');
    const downloadLink=main.getByRole('link',{name:'Download verification file',exact:true}),downloadPath=await downloadLink.getAttribute('href');
    const downloadEvent=page.waitForEvent('download');await activate(page,downloadLink);const download=await downloadEvent,bytes=readFileSync(await download.path());
    assert.match(download.suggestedFilename(),/^sitecritter-connection-[a-f0-9]{32}\.txt$/);assert.ok(bytes.length>64);assert.equal(bytes.at(-1),10);
    const proof=bytes.toString().match(/[a-f0-9]{64}/)?.[0];assert.ok(proof);assert.equal((await page.content()).includes(proof),false,'Secret proof is attachment-only');
    const head=await page.request.head(origin+downloadPath);assert.equal(head.status(),200);assert.equal((await head.body()).length,0);assert.equal(Number(head.headers()['content-length']),bytes.length);
    await capture('file-instructions');
    await activate(page,main.getByRole('button',{name:'Run check',exact:true}));await waitNotice(page,'Connection check recorded.');
    const latest=main.getByRole('region',{name:'Latest recorded check',exact:true});await latest.waitFor();assert.equal(await latest.getByText('Passed',{exact:true}).count(),3);
    const openChecked=latest.getByRole('link',{name:'Open checked website (new tab)',exact:true});
    assert.equal(await openChecked.getAttribute('href'),'https://example.com/');
    assert.equal(await openChecked.getAttribute('target'),'_blank');
    assert.equal(await openChecked.getAttribute('rel'),'noopener noreferrer');
    await reach(page,openChecked);
    assert.ok((await openChecked.boundingBox()).height>=44);
    const certificate=latest.getByRole('region',{name:'HTTPS connection',exact:true});
    assert.equal(await certificate.locator('time[datetime="2031-01-01T12:34:56Z"]').textContent(),'2031-01-01 12:34:56 UTC');
    assert.match(await certificate.innerText(),/Certificate presented at this check expires.*saved observation/);
    assert.equal((await call({op:'state'})).calls,1);assert.equal(await main.getByRole('button',{name:'Run check',exact:true}).isDisabled(),true);await capture('passed-observations');
    await call({op:'advance',seconds:61});await call({op:'observer',mode:'redirect'});await page.goto(origin+path);await activate(page,main.getByRole('button',{name:'Run check',exact:true}));await waitNotice(page,'Connection check recorded.');await latest.getByText(/Redirects are not followed/).waitFor();assert.equal(await openChecked.count(),0);assert.equal(await latest.getByRole('link',{name:'Review the primary domain',exact:true}).getAttribute('href'),'/services/10#domains');await capture('redirect-guidance');
    await call({op:'advance',seconds:61});await call({op:'observer',mode:'mismatch'});await page.goto(origin+path);await activate(page,main.getByRole('button',{name:'Run check',exact:true}));await waitNotice(page,'Connection check recorded.');
    // A repeated status notice may still belong to the previous document. Wait
    // for this observation's content before inspecting the new result counts.
    await latest.getByText(/response did not match/).waitFor();await latest.getByText('Needs attention',{exact:true}).waitFor();assert.equal(await latest.getByText('Passed',{exact:true}).count(),2);
    await call({op:'advance',seconds:901});await page.goto(origin+path);await latest.getByText(/over 15 minutes old/).waitFor();await latest.getByText('Needs attention',{exact:true}).waitFor();await capture('stale-failure');
    const staleCheck=await fields(page,'check');await activate(page,main.getByText('Replace file',{exact:true}));
    const resetBox=main.getByRole('checkbox',{name:'I will upload the new file before checking again.'});await reach(page,resetBox);await page.keyboard.press('Space');await activate(page,main.getByRole('button',{name:'Create new file',exact:true}));await waitNotice(page,'A new verification file is prepared.');
    assert.equal((await page.request.get(origin+downloadPath)).status(),409,'Retired file is not downloaded');
    let response=await page.request.post(origin+path,{form:initialForm,maxRedirects:0});assert.equal(response.status(),303);await page.goto(origin+path);await waitNotice(page,'This request was already recorded.');assert.equal(await main.getByText('A new verification file is prepared.',{exact:false}).count(),0);
    const calls=(await call({op:'state'})).calls;await page.locator('form:has(input[name=action][value=check])').evaluate((form,values)=>{for(const [name,value]of Object.entries(values))form.elements.namedItem(name).value=value;},staleCheck);await activate(page,main.getByRole('button',{name:'Run check',exact:true}));await main.getByRole('alert').waitFor();assert.equal(requests.at(-1).status,409);assert.equal(await main.getByRole('button',{name:'Run check',exact:true}).isDisabled(),true);assert.equal((await call({op:'state'})).calls,calls);await capture('stale-receipt-recovery');
    await activate(page,main.getByRole('link',{name:'Refresh current connection state',exact:true}));await main.getByRole('button',{name:'Run check',exact:true}).waitFor();assert.equal(await main.getByRole('button',{name:'Run check',exact:true}).isDisabled(),false);
    await activate(page,main.locator('#connection-history > summary'));assert.ok(await main.getByText(/Check #/).count()>=2);await capture('history');await page.evaluate(()=>document.documentElement.style.setProperty('font-size','125%','important'));await capture('enlarged-text');
    for(const [index,row]of requests.entries())if(row.status===303&&requests[index+1]?.method==='GET')assert.equal(requests[index+1].path,row.location,'Native303 resolves within the same service');
    reports.push({width,theme,javascript:false,downloadSha256:createHash('sha256').update(bytes).digest('hex'),requests,observations:calls});
    if(process.env.SITE_CONNECTION_REPORT)writeFileSync(resolve(process.env.SITE_CONNECTION_REPORT),JSON.stringify({scope:'Actual loopback HTTP owner routes, disposable SQL and typed synthetic observer; real DNS/TLS transport is tested separately',reports},null,2)+'\n');
});
test('exact stored failure stays readable without JavaScript after a later check passes', {timeout:60000}, async t=>{
    const {page,call,origin,capture,requests}=await environment(t,320,'dark');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    await call({op:'observer',mode:'mismatch'});
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    const summary=page.getByRole('link',{name:'Download connection summary',exact:true});
    await summary.waitFor();
    const id=new URL(origin+await summary.getAttribute('href')).searchParams.get('summary_check');
    assert.match(id,/^[1-9][0-9]*$/);
    await call({op:'advance',seconds:61});
    await call({op:'observer',mode:'passed'});
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    await page.getByRole('region',{name:'Latest recorded check'}).getByText('Passed',{exact:true}).nth(2).waitFor();
    const before=requests.filter(r=>r.method==='POST').length;
    await page.goto(origin+path+'?review_check='+id);
    await page.getByRole('heading',{name:'Saved connection check #'+id,exact:true}).waitFor();
    const results=page.getByRole('region',{name:'Recorded results'});
    assert.deepEqual(await results.locator('dt').allTextContents(),['Public DNS','HTTPS connection','Verification file']);
    assert.match(await results.locator('dd').nth(2).innerText(),/Needs attention/);
    const advice=results.getByRole('link',{name:/replace the uploaded copy without changing its contents/i});
    await advice.waitFor();
    assert.equal(await advice.getAttribute('href'),'/services/10/connection#connection-file-instructions');
    assert.equal(await page.getByRole('article',{name:'Saved connection check #'+id}).locator('form').count(),0);
    assert.equal(await page.getByRole('link',{name:'Back to launch checklist'}).getAttribute('href'),'/services/10#site-health');
    await capture('saved-record-at-phone-width');
    const current=page.getByRole('link',{name:'Open current website connection'});
    await Promise.all([page.waitForURL(origin+path),activate(page,current)]);
    assert.equal(requests.filter(r=>r.method==='POST').length,before);
    assert.equal((await call({op:'state'})).calls,2);
});
test('uncertain check, expired file, changed domain and held service require explicit fresh recovery without automatic probes',{timeout:45000},async t=>{
    const {page,call,origin,capture}=await environment(t,390,'dark'),main=page.getByRole('main');
    await page.goto(origin+path);await activate(page,main.getByRole('button',{name:'Prepare verification file',exact:true}));await waitNotice(page,'Verification file prepared.');
    await call({op:'fault',mode:'commit_after'});await activate(page,main.getByRole('button',{name:'Run check',exact:true}));await main.getByRole('alert').waitFor();assert.equal((await call({op:'state'})).calls,0);await capture('unknown-outcome');
    await call({op:'advance',seconds:21});await page.goto(origin+path);await main.getByRole('heading',{name:'Check outcome not confirmed',exact:true}).waitFor();assert.equal((await call({op:'state'})).calls,0);
    await call({op:'advance',seconds:3601});await page.goto(origin+path);await main.getByText(/file has expired/).waitFor();assert.equal(await main.getByRole('link',{name:'Download verification file',exact:true}).count(),0);await capture('expired-file');
    const replacement=main.getByRole('link',{name:'Replace file',exact:true});
    assert.equal(await replacement.getAttribute('href'),'#connection-replace');
    assert.equal(await main.locator('#connection-replace').getAttribute('open'),'');
    await activate(page,replacement);await page.waitForURL(origin+path+'#connection-replace');
    assert.equal(await main.getByRole('button',{name:'Create new file',exact:true}).isDisabled(),false);
    assert.equal((await call({op:'state'})).calls,0,'Following recovery guidance never starts a check.');
    await page.setViewportSize({width:320,height:950});
    await page.evaluate(()=>document.documentElement.style.setProperty('font-size','200%','important'));
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'Recovery steps fit at 320px and 200% text.');
    assert.ok((await replacement.boundingBox()).height>=44);
    if(process.env.SITE_CONNECTION_SCREENSHOTS)await page.screenshot({path:resolve(process.env.SITE_CONNECTION_SCREENSHOTS,'replacement-320-dark-200.png'),fullPage:true});
    await page.evaluate(()=>document.documentElement.style.removeProperty('font-size'));
    await page.setViewportSize({width:390,height:950});
    await call({op:'target',hostname:'changed.example.com'});await page.goto(origin+path);assert.match(await main.innerText(),/changed\.example\.com/);assert.equal(await main.getByRole('link',{name:'Download verification file',exact:true}).count(),0);await capture('changed-target');
    await activate(page,replacement);await page.waitForURL(origin+path+'#connection-replace');
    assert.equal(await main.getByRole('button',{name:'Create new file',exact:true}).isDisabled(),false);
    await call({op:'hold',enabled:true});await page.goto(origin+path);await main.getByText(/hosting service is on hold/).waitFor();assert.equal(await main.getByRole('button',{name:'Create new file',exact:true}).isDisabled(),true);assert.equal(await replacement.count(),0);await capture('held-service');
    await call({op:'hold',enabled:false});await call({op:'remove-domain'});await page.goto(origin+path);await main.getByText('No single usable primary domain is available.',{exact:true}).waitFor();assert.equal(await main.getByRole('button').count(),0);assert.equal((await call({op:'state'})).calls,0);await capture('missing-domain');
});

test('Connection summary downloads a saved observation without rerunning the check', {timeout:60000}, async t=>{
    const {page,call,origin,requests}=await environment(t,390,'dark');
    await page.goto(origin+path);
    const link=page.getByRole('link',{name:'Download connection summary',exact:true});
    assert.equal(await link.count(),0);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    const challenge=await page.getByRole('link',{name:'Download verification file',exact:true}).getAttribute('href');
    const proof=await (await page.request.get(origin+challenge)).text();
    await call({op:'observer',mode:'redirect'});
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    await link.waitFor();
    const count=requests.filter(r=>r.method==='POST').length;
    const downloading=page.waitForEvent('download');
    await activate(page,link);
    const download=await downloading;
    assert.equal(download.suggestedFilename(),'sitecritter-connection-summary.txt');
    const summary=readFileSync(await download.path(),'utf8');
    assert.match(summary,/Website: example\.com/);
    assert.match(summary,/HTTPS connection: Passed/);
    assert.match(summary,/Verification file: Needs attention/);
    assert.match(summary,/does not confirm current availability or launch readiness/);
    assert.match(summary,/open directly over HTTPS without a redirect or sign-in/);
    assert.equal(summary.includes(proof.trim()),false);
    assert.equal(summary.includes(challenge.split('/').at(-1)),false);
    assert.equal((await call({op:'state'})).calls,1);
    assert.equal(requests.filter(r=>r.method==='POST').length,count);
});


test('Compare an older saved check with the latest result without running another observation', {timeout:60000}, async t=>{
    const {page,call,origin,capture,requests}=await environment(t,320,'dark');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    const latest=page.getByRole('region',{name:'Latest recorded check',exact:true});
    const summary=latest.getByRole('link',{name:'Download connection summary',exact:true});
    let previousPath=null;
    for(const mode of ['redirect','passed','passed-renewed']){
        await call({op:'observer',mode});
        if(previousPath!==null){await call({op:'advance',seconds:61});await page.goto(origin+path);}
        await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
        await waitNotice(page,'Connection check recorded.');
        if(previousPath!==null)await page.waitForFunction(previous=>{
            const href=document.querySelector('a[href*="summary_check="]')?.getAttribute('href');
            return !!href&&href!==previous;
        },previousPath);
        const currentPath=await summary.getAttribute('href');
        assert.ok(currentPath && currentPath!==previousPath);
        previousPath=currentPath;
    }
    const regular=latest.getByRole('region',{name:'What changed since the previous check?',exact:true});
    const expiry=regular.getByRole('listitem').filter({hasText:'Observed HTTPS certificate expiry'});
    assert.deepEqual(await expiry.locator('time').evaluateAll(times=>times.map(time=>time.dateTime)),['2031-01-01T12:34:56Z','2031-02-01T12:34:56Z']);
    assert.match(await expiry.innerText(),/dates alone do not confirm renewal/);
    assert.doesNotMatch(await regular.innerText(),/No result changed[.]/);
    const history=page.locator('#connection-history');
    await activate(page,history.locator(':scope > summary'));
    const earlier=history.locator('.connection-history-entry').filter({hasText:'Observation needs attention'});
    await activate(page,earlier.locator('summary'));
    const compare=earlier.getByRole('link',{name:/Compare saved check #[0-9]+ with the latest result/});
    const target=await compare.getAttribute('href');
    assert.match(target,/compare_check=[0-9]+#connection-comparison$/);
    const prior=await call({op:'state'});
    const posts=requests.filter(x=>x.method==='POST').length;
    await Promise.all([page.waitForURL(origin+target),activate(page,compare)]);
    const selected=latest.getByRole('region',{name:'Compare these saved checks',exact:true});
    assert.equal(await selected.evaluate(el=>el===document.activeElement),true);
    assert.match(await selected.getByRole('listitem').innerText(),/Verification file:\s+Needs attention to Passed/);
    assert.match(await selected.innerText(),/saved observations, not a live status/);
    assert.doesNotMatch(await selected.innerText(),/Observed HTTPS certificate expiry/);
    assert.deepEqual(await call({op:'state'}),prior);
    assert.equal(requests.filter(x=>x.method==='POST').length,posts);
    const rejected=await page.request.get(origin+path+'?compare_check=1');
    assert.equal(rejected.status(),404);
    assert.doesNotMatch(await rejected.text(),/example[.]com|verification file bytes/);
    await capture('selected-check-comparison');
});

test('Previous check keeps its own downloadable result after a newer check', {timeout:60000}, async t=>{
    const {page,call,origin,capture,requests}=await environment(t,390,'dark');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    await call({op:'observer',mode:'redirect'});
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    const latest=page.getByRole('region',{name:'Latest recorded check',exact:true});
    await latest.getByText(/Redirects are not followed/).waitFor();
    const original=await latest.getByRole('link',{name:'Download connection summary',exact:true}).getAttribute('href');
    assert.match(original,/\?summary_check=\d+$/);
    await call({op:'advance',seconds:61});
    await call({op:'observer',mode:'passed'});
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    await latest.getByText(/returned the exact current verification file/).waitFor();
    assert.notEqual(await latest.getByRole('link',{name:'Download connection summary',exact:true}).getAttribute('href'),original);
    const comparison=latest.getByRole('region',{name:'What changed since the previous check?'});
    assert.equal(await comparison.getByRole('listitem').count(),1);
    assert.match(await comparison.getByRole('listitem').textContent(),/Verification file:\s+Needs attention to Passed/);
    assert.match(await comparison.textContent(),/saved observations, not a live status/);

    const history=page.locator('#connection-history');
    await activate(page,history.locator(':scope > summary'));
    const earlier=history.locator('.connection-history-entry').filter({hasText:'Observation needs attention'});
    await activate(page,earlier.locator('summary'));
    const earlierDownload=earlier.getByRole('link',{name:/Download summary for check #/});
    assert.equal(await earlierDownload.getAttribute('href'),original);
    await capture('previous-check-summary');
    const posts=requests.filter(x=>x.method==='POST').length;
    const saved=page.waitForEvent('download');
    await activate(page,earlierDownload);
    const summary=readFileSync(await (await saved).path(),'utf8');
    assert.match(summary,/Public DNS: Passed/);
    assert.match(summary,/Verification file: Needs attention/);
    assert.doesNotMatch(summary,/Verification file: Passed/);
    assert.equal((await call({op:'state'})).calls,2);
    assert.equal(requests.filter(x=>x.method==='POST').length,posts);
});

test('connection history can show only the current verification file without running another check',{timeout:25000},async t=>{
    const {page,call,origin,capture}=await environment(t,320,'light');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    await waitNotice(page,'Connection check recorded.');
    await page.locator('#connection-history > summary').press('Enter');
    const history=page.locator('#connection-history');
    await history.locator('.connection-history-entry').first().waitFor();
    const first=await history.locator('.connection-history-entry > summary').first().innerText();
    await page.getByText('Replace file',{exact:true}).press('Enter');
    await page.getByRole('checkbox',{name:'I will upload the new file before checking again.'}).press('Space');
    await page.getByRole('button',{name:'Create new file',exact:true}).press('Enter');
    await waitNotice(page,'A new verification file is prepared.');
    await page.locator('#connection-history > summary').press('Enter');
    await history.getByRole('link',{name:'Current verification file',exact:true}).press('Enter');
    await page.waitForURL(u=>u.searchParams.get('history_scope')==='current');
    await history.getByText(/No checks are on this page for the current verification file/).waitFor();
    assert.equal(await history.locator('.connection-history-entry').count(),0);
    assert.equal((await call({op:'state'})).calls,1);
    await call({op:'advance',seconds:61});
    await page.goto(origin+path);
    await page.getByRole('button',{name:'Run check',exact:true}).press('Enter');
    await waitNotice(page,'Connection check recorded.');
    await page.locator('#connection-history > summary').press('Enter');
    await history.getByRole('link',{name:'Current verification file',exact:true}).press('Enter');
    await history.locator('.connection-history-entry').first().waitFor();
    assert.equal(await history.locator('.connection-history-entry').count(),1);
    assert.notEqual(await history.locator('.connection-history-entry > summary').first().innerText(),first);
    await capture('filtered-current-history');
    await history.getByRole('link',{name:'All saved checks',exact:true}).press('Enter');
    await page.waitForURL(u=>!u.searchParams.has('history_scope'));
    assert.equal(await history.locator('.connection-history-entry').count(),2);
    assert.equal((await call({op:'state'})).calls,2);
    assert.equal((await page.request.get(origin+path+'?history_scope=invalid')).status(),422);
});

test('an exact saved HTTPS report distinguishes expired evidence from live availability', {timeout:30000}, async t=>{
    const {page,call,origin,capture,requests}=await environment(t,390,'light');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    await waitNotice(page,'Connection check recorded.');
    const link=page.getByRole('link',{name:'Download connection summary',exact:true}).first();
    const downloadUrl=origin+await link.getAttribute('href');
    const id=new URL(downloadUrl).searchParams.get('summary_check');
    assert.match(id,/^[1-9][0-9]*$/);
    await call({op:'advance',seconds:365*86400});
    const requestsBefore=requests.filter(r=>r.method==='POST').length;
    await page.goto(origin+path+'?review_check='+id);
    const results=page.getByRole('region',{name:'Recorded results'});
    assert.match(await results.locator('dd').nth(1).innerText(),/Passed at check time; observed certificate has expired/);
    assert.equal(await results.getByRole('link',{name:'Review HTTPS details for this website.'}).getAttribute('href'),'/services/10#ssl');
    assert.match(await page.locator('article').innerText(),/does not tell you which certificate visitors get now/);
    const attachment=await page.request.get(downloadUrl);
    assert.equal(attachment.status(),200);
    assert.match(await attachment.text(),/observed certificate has since expired/);
    assert.equal((await call({op:'state'})).calls,1);
    assert.equal(requests.filter(r=>r.method==='POST').length,requestsBefore);
    await capture('expired-saved-observed-certificate');
});
