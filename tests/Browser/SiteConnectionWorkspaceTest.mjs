import {test} from 'node:test';
import assert from 'node:assert/strict';
import {spawn,spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {createServer} from 'node:http';
import {readFileSync,writeFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {createHash} from 'node:crypto';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const reports=[],path='/services/10/connection';
async function environment(t,width=390,theme='light',javaScriptEnabled=false){
    const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./site-connection-fixture.php',import.meta.url))]);
    const completion=once(child,'exit'),lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    let pending=Promise.resolve(),errors='',browser,context,server,origin;const requests=[],serverErrors=[];
    child.stderr.setEncoding('utf8').on('data',chunk=>errors+=chunk);
    function call(input){const answer=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,errors);return JSON.parse(line.value).value;});pending=answer.catch(()=>{});return answer;}
    t.after(async()=>{await context?.close();await browser?.close();if(server)await new Promise(done=>server.close(done));await pending;child.stdin.end();const [code]=await completion;assert.equal(code,0,errors);assert.deepEqual(serverErrors,[]);});
    browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
    context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled,serviceWorkers:'block',colorScheme:theme,acceptDownloads:true});
    server=createServer(async(req,res)=>{
        try{
            const url=new URL(origin+req.url);let data='';for await(const chunk of req)data+=chunk;
            if(/^\/assets\/[a-zA-Z0-9._-]+\.(css|js|webp)$/.test(url.pathname)
                || /^\/assets\/scenes\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)){
                const type=url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':'image/webp';
                res.writeHead(200,{'Content-Type':type});res.end(readFileSync(new URL('../../public'+url.pathname,import.meta.url)));return;
            }
            if(url.pathname==='/favicon.ico'){res.writeHead(204);res.end();return;}
            if(url.pathname==='/services/10'&&req.method==='GET'&&url.search===''){
                const overview=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./site-health-fixture.php',import.meta.url)),'10'],{encoding:'utf8'});
                assert.equal(overview.status,0,overview.stderr);
                assert.equal(overview.stderr,'');
                requests.push({method:'GET',path:url.pathname,status:200,location:null});
                res.writeHead(200,{'Content-Type':'text/html; charset=utf-8'});res.end(overview.stdout);return;
            }
            assert.match(url.pathname,/^\/services\/10\/connection(?:\/challenge\/[a-f0-9]{32})?$/);
            const response=await call({op:'route',method:req.method,path:url.pathname,query:Object.fromEntries(url.searchParams),form:Object.fromEntries(new URLSearchParams(data))});
            requests.push({method:req.method,path:url.pathname,status:response.status,location:response.headers.Location??null});
            res.writeHead(response.status,response.headers);res.end(response.body);
        }catch(error){serverErrors.push(error.stack);res.writeHead(500,{'Content-Type':'text/plain'});res.end('Disposable fixture request failed.');}
    });
    server.listen(0,'127.0.0.1');await once(server,'listening');origin='http://127.0.0.1:'+server.address().port;
    await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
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
for(const [width,theme] of [[320,'light'],[1440,'dark']]){
    test(`Connection workspace returns to the same saved launch checklist at ${width}px`,{timeout:30000},async t=>{
        const {page,call,origin,requests,capture}=await environment(t,width,theme);
        await page.goto(origin+path);
        const back=page.locator('.site-module-header').getByRole('link',{name:'Back to launch checklist',exact:true});
        assert.equal(await back.getAttribute('href'),'/services/10#site-health');
        await capture('return-to-launch-checklist');
        await activate(page,back);
        await page.waitForURL(origin+'/services/10#site-health');
        await page.getByRole('heading',{name:'Launch checklist',exact:true}).waitFor();
        assert.match(await page.locator('#site-health').innerText(),/uses saved records and does not test your live site/);
        assert.deepEqual(requests.map(x=>[x.method,x.path]),[['GET',path],['GET','/services/10']]);
        assert.equal((await call({op:'state'})).calls,0);
    });
}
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
    await activate(page,main.locator('#connection-history > details > summary'));assert.ok(await main.getByText(/Check #/).count()>=2);await capture('history');await page.evaluate(()=>document.documentElement.style.setProperty('font-size','125%','important'));await capture('enlarged-text');
    for(const [index,row]of requests.entries())if(row.status===303&&requests[index+1]?.method==='GET')assert.equal(requests[index+1].path,row.location,'Native303 resolves within the same service');
    reports.push({width,theme,javascript:false,downloadSha256:createHash('sha256').update(bytes).digest('hex'),requests,observations:calls});
    if(process.env.SITE_CONNECTION_REPORT)writeFileSync(resolve(process.env.SITE_CONNECTION_REPORT),JSON.stringify({scope:'Actual loopback HTTP owner routes, disposable SQL and typed synthetic observer; real DNS/TLS transport is tested separately',reports},null,2)+'\n');
});
for (const [firstCheck, earliest, renew] of [[3539,'10:59:59',false],[3540,'11:00:00',true],[3541,'11:00:01',true]]) {
    test('Connection wait explains file expiry when the next retry is '+earliest+' UTC', {timeout:30000}, async t=>{
        const {page,call,origin,requests,capture}=await environment(t,320,'light',false);
        const target=page.locator('#connection-target');
        const run=target.getByRole('button',{name:'Run check',exact:true});
        const wait=target.locator('.connection-wait');
        await page.goto(origin+path);
        await activate(page,target.getByRole('button',{name:'Prepare verification file',exact:true}));
        await waitNotice(page,'Verification file prepared.');
        await call({op:'advance',seconds:firstCheck});
        await activate(page,page.getByRole("button",{name:"Run check",exact:true}));
        await waitNotice(page,'Connection check recorded.');
        await wait.waitFor();
        assert.equal(await run.isDisabled(),true);
        const times=await wait.locator('time').evaluateAll(list=>list.map(el=>el.getAttribute('datetime')));
        assert.deepEqual(times,[...(renew?['2030-04-10T11:00:00Z']:[]),'2030-04-10T'+earliest+'Z']);
        assert.equal(await wait.getByText(/Prepare and upload a new file/).count(),renew?1:0);
        assert.equal(await wait.getByText(/Earliest retry/).count(),renew?0:1);
        const before=await call({op:'writes'});
        const posts=requests.filter(r=>r.method==='POST').length;
        await capture('file-expiry-wait-'+firstCheck);
        await call({op:'advance',seconds:60});
        const refresh=wait.getByRole('link',{name:'Refresh availability',exact:true});
        await Promise.all([page.waitForNavigation(),activate(page,refresh)]);
        if (renew) {
            await target.getByText(/file has expired/).waitFor();
            assert.equal(await target.getByRole('link',{name:'Replace file',exact:true}).getAttribute('href'),'#connection-replace');
            assert.equal(await run.count(),0);
        } else {
            assert.equal(await run.isEnabled(),true);
        }
        assert.equal(requests.filter(r=>r.method==='POST').length,posts);
        assert.equal((await call({op:'state'})).calls,1);
        assert.equal(await call({op:'writes'}),before);
    });
}
test('an impossible saved check stays visible without claiming a successful result or offering its report', {timeout:45000}, async t=>{
    const {page,call,origin,capture,requests}=await environment(t,320,'dark');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    const latest=page.getByRole('region',{name:'Latest recorded check'});
    await latest.getByRole('link',{name:'Open checked website (new tab)',exact:true}).waitFor();
    const before=requests.filter(r=>r.method==='POST').length;
    const id=await call({op:'skew-completion'});
    await call({op:'advance',seconds:61});
    assert.equal((await page.goto(origin+path)).status(),200);
    assert.equal(await latest.getByText('No confirmed result',{exact:true}).count(),3);
    assert.equal(await latest.getByRole('link',{name:/Open checked website|Download connection summary|Read saved report/}).count(),0);
    const history=page.locator('#connection-history');
    await activate(page,history.locator(':scope > details > summary'));
    await activate(page,history.getByText(new RegExp('Check #'+id+' · Outcome not confirmed')));
    assert.equal(await history.getByText('No confirmed result',{exact:true}).count(),3);
    assert.equal(await history.getByRole('link',{name:/summary for check|Read saved check/}).count(),0);
    assert.equal(await page.getByRole('button',{name:'Run check',exact:true}).isEnabled(),true);
    await capture('unconfirmed-check-at-phone-width');
    for(const query of ['review_check='+id,'summary_check='+id,'summary=1']){
        const denied=await page.goto(origin+path+'?'+query);
        assert.equal(denied.status(),503);
        assert.equal(await page.getByText('Passed',{exact:true}).count(),0);
    }
    assert.equal(requests.filter(r=>r.method==='POST').length,before);
    assert.equal((await call({op:'state'})).calls,1);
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
    const history=page.locator('#connection-history');
    await activate(page,history.locator(':scope > details > summary'));
    const entry=history.locator('.connection-history-entry').filter({hasText:'Observation needs attention'});
    await activate(page,entry.locator('summary'));
    const savedReport=entry.getByRole('link',{name:'Read saved check #'+id,exact:true});
    assert.equal(await savedReport.getAttribute('href'),path+'?review_check='+id+'&history=1');
    await activate(page,savedReport);
    await page.getByRole('heading',{name:'Saved connection check #'+id,exact:true}).waitFor();
    const results=page.getByRole('region',{name:'Recorded results'});
    assert.deepEqual(await results.locator('dt').allTextContents(),['Public DNS','HTTPS connection','Verification file']);
    assert.match(await results.locator('dd').nth(2).innerText(),/Needs attention/);
    const advice=results.getByRole('link',{name:/replace the uploaded copy without changing its contents/i});
    await advice.waitFor();
    assert.equal(await advice.getAttribute('href'),'/services/10/connection#connection-file-instructions');
    assert.equal(await page.getByRole('article',{name:'Saved connection check #'+id}).locator('form').count(),0);
    assert.equal(await page.getByRole('link',{name:'Back to launch checklist'}).getAttribute('href'),'/services/10#site-health');
    const savedSummary=page.getByRole('link',{name:'Download summary for check #'+id,exact:true});
    assert.equal(await savedSummary.getAttribute('href'),path+'?summary_check='+id);
    const [downloaded]=await Promise.all([page.waitForEvent('download'),activate(page,savedSummary)]);
    assert.equal(downloaded.url(),origin+path+'?summary_check='+id);
    const savedText=readFileSync(await downloaded.path(),'utf8');
    assert.match(savedText,/Verification file: Needs attention/);
    assert.doesNotMatch(savedText,/Verification file: Passed/);
    assert.match(savedText,/Saved observation only/);
    assert.equal(requests.filter(r=>r.method==='POST').length,before);
    assert.equal((await call({op:'state'})).calls,2);
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await page.emulateMedia({forcedColors:'active'});
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'saved evidence fits a narrow enlarged high-contrast screen');
    assert.ok((await savedSummary.boundingBox()).height>=44);
    assert.match(await results.locator('dd').nth(2).innerText(),/Needs attention/);
    await page.emulateMedia({forcedColors:'none'});
    await page.evaluate(()=>document.documentElement.style.fontSize='');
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
    const latestId=Number(new URL(previousPath,origin).searchParams.get('summary_check'));
    const historyPage=path+'?before='+latestId+'&history=1&history_scope=current#connection-history';
    await page.goto(origin+historyPage);
    assert.equal(await history.locator(':scope > details').getAttribute('open'),'');
    assert.equal(await history.getByRole('link',{name:'Current verification file'}).getAttribute('aria-current'),'page');
    assert.equal(await history.locator('.connection-history-entry').count(),2);
    const earlier=history.locator('.connection-history-entry').filter({hasText:'Observation needs attention'});
    await activate(page,earlier.locator('summary'));
    const compare=earlier.getByRole('link',{name:/Compare saved check #[0-9]+ with the latest result/});
    const target=await compare.getAttribute('href');
    assert.match(target,/compare_check=[0-9]+&before=[0-9]+&history=1&history_scope=current#connection-comparison$/);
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
    const back=selected.getByRole('link',{name:'Back to these saved checks'});
    assert.equal(await back.getAttribute('href'),historyPage);
    await Promise.all([page.waitForURL(origin+historyPage),activate(page,back)]);
    await history.and(page.locator(':focus')).waitFor({state:'visible',timeout:1500});
    await page.keyboard.press('Tab');
    await history.locator(':scope > details > summary:focus').waitFor({state:'visible',timeout:1500});
    assert.equal(await history.locator(':scope > details').getAttribute('open'),'');
    assert.equal(await history.locator('.connection-history-entry').count(),2);
    await activate(page,earlier.locator('summary'));
    await Promise.all([page.waitForURL(origin+target),activate(page,compare)]);
    const defaultComparison=selected.getByRole('link',{name:'Return to the previous-check comparison'});
    const contextualDefault=historyPage.replace('#connection-history','#connection-comparison');
    assert.equal(await defaultComparison.getAttribute('href'),contextualDefault);
    const beforeReturn=requests.length;
    await Promise.all([page.waitForURL(origin+contextualDefault),activate(page,defaultComparison)]);
    assert.equal(await regular.evaluate(el=>el===document.activeElement),true);
    assert.equal(await history.locator(':scope > details').getAttribute('open'),'');
    assert.equal(await history.getByRole('link',{name:'Current verification file'}).getAttribute('aria-current'),'page');
    assert.equal(await history.locator('.connection-history-entry').count(),2);
    assert.equal(requests.length,beforeReturn+1);
    assert.deepEqual(await call({op:'state'}),prior);
    assert.equal(requests.filter(x=>x.method==='POST').length,posts);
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
    await activate(page,history.locator(':scope > details > summary'));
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
    await page.locator('#connection-history > details > summary').press('Enter');
    const history=page.locator('#connection-history');
    await history.locator('.connection-history-entry').first().waitFor();
    const first=await history.locator('.connection-history-entry > summary').first().innerText();
    const currentFileResult=page.getByRole('region',{name:'Latest recorded check'}).getByRole('region',{name:'Verification file'});
    assert.match(await currentFileResult.innerText(),/exact current verification file/);
    await page.getByText('Replace file',{exact:true}).press('Enter');
    await page.getByRole('checkbox',{name:'I will upload the new file before checking again.'}).press('Space');
    await page.getByRole('button',{name:'Create new file',exact:true}).press('Enter');
    await waitNotice(page,'A new verification file is prepared.');
    await page.locator('#connection-history > details > summary').press('Enter');
    await history.getByRole('link',{name:'Current verification file',exact:true}).press('Enter');
    await page.waitForURL(u=>u.searchParams.get('history_scope')==='current');
    await history.getByText(/No checks are on this page for the current verification file/).waitFor();
    assert.equal(await history.locator('.connection-history-entry').count(),0);
    assert.equal((await call({op:'state'})).calls,1);
    await page.goto(origin+path+'?history=1#connection-history');
    const olderCheck=history.locator('.connection-history-entry').first();
    await activate(page,olderCheck.locator('summary'));
    const pastFileResult=olderCheck.getByRole('region',{name:'Verification file',exact:true});
    assert.match(await pastFileResult.innerText(),/matched the verification file used at the time/);
    assert.doesNotMatch(await pastFileResult.innerText(),/current verification file/);
    assert.equal((await call({op:'state'})).calls,1);
    await call({op:'advance',seconds:61});
    await page.goto(origin+path);
    await page.getByRole('button',{name:'Run check',exact:true}).press('Enter');
    await waitNotice(page,'Connection check recorded.');
    await page.locator('#connection-history > details > summary').press('Enter');
    await history.getByRole('link',{name:'Current verification file',exact:true}).press('Enter');
    await history.locator('.connection-history-entry').first().waitFor();
    assert.equal(await history.locator('.connection-history-entry').count(),1);
    assert.notEqual(await history.locator('.connection-history-entry > summary').first().innerText(),first);
    await capture('filtered-current-history');
    const id=Number((await history.locator('.connection-history-entry > summary').innerText()).match(/Check #(\d+)/)[1]);
    const historyPage=path+'?before='+(id+1)+'&history=1&history_scope=current#connection-history';
    await page.goto(origin+historyPage);
    const entry=history.locator('.connection-history-entry');
    await activate(page,entry.locator('summary'));
    const report=entry.getByRole('link',{name:'Read saved check #'+id,exact:true});
    await activate(page,report);
    await page.getByRole('heading',{name:'Saved connection check #'+id,exact:true}).waitFor();
    const back=page.getByRole('link',{name:'Back to saved checks',exact:true});
    assert.equal(await back.getAttribute('href'),historyPage);
    await activate(page,back);
    await page.waitForURL(origin+historyPage);
    await history.and(page.locator(':focus')).waitFor({state:'visible',timeout:1500});
    await page.keyboard.press('Tab');
    await history.locator(':scope > details > summary:focus').waitFor({state:'visible',timeout:1500});
    assert.equal(await history.locator(':scope > details').getAttribute('open'),'');
    assert.equal(await history.getByRole('link',{name:'Current verification file',exact:true}).getAttribute('aria-current'),'page');
    assert.equal(await history.locator('.connection-history-entry').count(),1);
    const latestReport=page.getByRole('region',{name:'Latest recorded check'}).getByRole('link',{name:'Read saved report',exact:true});
    assert.equal(await latestReport.getAttribute('href'),path+'?review_check='+id+'&before='+(id+1)+'&history=1&history_scope=current');
    await activate(page,latestReport);
    await page.getByRole('heading',{name:'Saved connection check #'+id,exact:true}).waitFor();
    assert.equal(await back.getAttribute('href'),historyPage);
    await activate(page,back);
    await page.waitForURL(origin+historyPage);
    await history.locator('.connection-history-entry').first().waitFor();
    assert.equal(await history.getByRole('link',{name:'Current verification file',exact:true}).getAttribute('aria-current'),'page');
    assert.equal(await history.locator('.connection-history-entry').count(),1);
    await history.getByRole('link',{name:'All saved checks',exact:true}).press('Enter');
    await page.waitForURL(u=>!u.searchParams.has('history_scope'));
    assert.equal(await history.locator('.connection-history-entry').count(),2);
    assert.equal((await call({op:'state'})).calls,2);
    for (const suffix of ['', '&history_scope=current']) {
        await page.goto(origin+path+'?before=1&history=1'+suffix+'#connection-history');
        assert.match(await history.innerText(),/No older checks are on this page/);
        assert.doesNotMatch(await history.innerText(),/No check history is recorded/);
        assert.equal(await history.locator('.connection-history-entry').count(),0);
        const newest=history.getByRole('link',{name:'Newest checks',exact:true});
        const newestPath=path+'?history=1'+suffix+'#connection-history';
        assert.equal(await newest.getAttribute('href'),newestPath);
        await Promise.all([page.waitForURL(origin+newestPath,{waitUntil:'commit'}),newest.press('Enter')]);
        await history.locator('.connection-history-entry').first().waitFor();
        assert.equal(await history.locator('.connection-history-entry').count(),suffix===''?2:1);
    }
    assert.equal((await call({op:'state'})).calls,2,'Reading another history page never reruns checks');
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

test('a phone owner can recover a missing file, refresh availability and read the exact report without scripts', async t => {
    const {page,call,origin,requests,capture} = await environment(t);
    const target = page.locator('#connection-target');
    const check = page.getByRole('button',{name:'Run check',exact:true});
    const download = page.getByRole('link',{name:'Download verification file',exact:true});
    const open = page.getByRole('link',{name:'Open checked website (new tab)',exact:true});
    const jumps = async (from,name,id) => {
        await activate(page,from.getByRole('link',{name,exact:true}));
        await page.waitForURL(origin+path+'#'+id);
        assert.equal(await page.evaluate(() => document.activeElement.id),id);
    };
    await page.goto(origin+path);
    await activate(page,target.getByRole('button',{name:'Prepare verification file'}));
    await waitNotice(page,'Verification file prepared.');
    assert.ok((await download.boundingBox()).y < 800);
    assert.equal(await page.getByRole('button',{name:/^Copy /}).count(),0);
    await jumps(target,'Upload instructions','connection-file-instructions');
    await call({op:'observer',mode:'missing'});
    await activate(page,check);

    const diagnosis = target.getByRole('heading',{name:'The file was missing'});
    await diagnosis.waitFor();
    assert.ok((await diagnosis.boundingBox()).y < 720,'Diagnosis is on the first phone screen.');
    assert.ok((await download.boundingBox()).y < 800,'Replacement download is reachable without reading every result.');
    assert.equal(await open.count(),0);
    assert.equal(await check.isDisabled(),true);
    assert.equal(await target.locator('.connection-wait time').getAttribute('datetime'),'2030-04-10T10:01:00Z');
    await capture('missing-file-recovery');
    await jumps(target,'Check file placement','connection-file-instructions');
    await jumps(page.locator('#connection-file-instructions'),'Back to check controls','connection-target');
    await call({op:'advance',seconds:61});
    await activate(page,target.getByRole('link',{name:'Refresh availability'}));
    await target.locator('button:enabled').waitFor();
    assert.equal(await check.isEnabled(),true);
    assert.equal((await call({op:'state'})).calls,1,'Following guidance and refreshing only reads saved results.');
    await call({op:'observer',mode:'passed'});
    await activate(page,check);
    await target.getByRole('heading',{name:'The file matched over HTTPS'}).waitFor();
    assert.equal(await open.count(),1);
    await jumps(target,'See saved results','connection-latest');

    const latest = page.locator('#connection-latest');
    const report = latest.getByRole('link',{name:'Read saved report',exact:true});
    const id = new URL(await report.getAttribute('href'),origin).searchParams.get('review_check');
    assert.match(id,/^[1-9][0-9]*$/);
    const attachment = latest.getByRole('link',{name:'Download connection summary'});
    assert.equal(new URL(await attachment.getAttribute('href'),origin).searchParams.get('summary_check'),id);
    await activate(page,report);
    await page.getByRole('heading',{name:'Saved connection check #'+id,exact:true}).waitFor();
    await call({op:'hold',enabled:true});
    await activate(page,page.getByRole('link',{name:'Open current website connection'}));
    await target.getByRole('heading',{name:'Checks are paused'}).waitFor();
    assert.equal(await open.count(),0);
    assert.equal(await download.count(),0,'The held service cannot serve an attachment.');
    assert.equal(await check.isDisabled(),true);
    assert.equal((await call({op:'state'})).calls,2);
    assert.equal(requests.filter(request=>request.method==='POST').length,3);
});

test('copy controls use only visible public file details and select text when clipboard access is denied', async t => {
    const {page,call,origin,requests,capture} = await environment(t,320,'dark',true);
    await page.addInitScript(() => {
        window.testWrites = [];
        Object.defineProperty(navigator,'clipboard',{value:{
            async writeText(value) {
                if (window.denyTestWrite) throw new Error('No clipboard access');
                window.testWrites.push(value);
            },
        }});
    });
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file'}));
    await waitNotice(page,'Verification file prepared.');
    await page.addStyleTag({content:'html{font-size:200%!important}'});
    const filename = await page.locator('#connection-file-name').textContent();
    const address = await page.locator('#connection-file-address').textContent();
    assert.match(filename,/^sitecritter-connection-[a-f0-9]{32}\.txt$/);
    assert.equal(address,'https://example.com/'+filename);
    const writes = () => page.evaluate(() => window.testWrites);
    assert.deepEqual(await writes(),[]);
    await activate(page,page.getByRole('button',{name:'Copy filename'}));
    await waitNotice(page,'Filename copied.');
    await activate(page,page.getByRole('button',{name:'Copy address'}));
    await waitNotice(page,'Address copied.');
    assert.deepEqual(await writes(),[filename,address]);

    await page.evaluate(() => {window.denyTestWrite = true;});
    await activate(page,page.getByRole('button',{name:'Copy address'}));
    await waitNotice(page,'Copy was unavailable.');
    assert.equal(await page.evaluate(() => window.getSelection().toString()),address);
    assert.equal(await page.evaluate(() => document.activeElement.id),'connection-file-address');
    assert.deepEqual(await writes(),[filename,address]);
    assert.equal((await call({op:'state'})).calls,0);
    assert.equal(requests.filter(request=>request.method==='POST').length,1);
    await capture('copy-fallback');
});

test('the tablet website menu keeps the first connection action and all domain links keyboard reachable', async t => {
    const {page,origin,call} = await environment(t,1024,'dark');
    await page.goto(origin+path);
    const nav = page.locator('.site-connection > .site-navigation');
    const prepare = page.getByRole('button',{name:'Prepare verification file'});
    assert.ok((await prepare.boundingBox()).y < 700);
    const toggle = nav.locator('summary');
    await activate(page,toggle);
    const link = nav.getByRole('link',{name:'Connect domain',exact:true});
    await reach(page,link);
    assert.equal(await link.getAttribute('href'),'/services/10#primary-domain');
    await activate(page,toggle);
    await reach(page,prepare);
    assert.equal((await call({op:'state'})).calls,0);
});

test('A saved missing-file response does not tell the owner to act on a replacement file', {timeout:60000}, async t=>{
    const {page,call,origin,requests}=await environment(t,320,'dark');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    await call({op:'observer',mode:'missing'});
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    await waitNotice(page,'Connection check recorded.');
    const current=page.getByRole('region',{name:'Latest recorded check'}).getByRole('region',{name:'Verification file',exact:true});
    assert.match(await current.innerText(),/Upload the current file at the website’s top level/);
    await page.getByText('Replace file',{exact:true}).press('Enter');
    await page.getByRole('checkbox',{name:'I will upload the new file before checking again.'}).press('Space');
    await page.getByRole('button',{name:'Create new file',exact:true}).press('Enter');
    await waitNotice(page,'A new verification file is prepared.');
    const postCount=requests.filter(r=>r.method==='POST').length;
    await page.goto(origin+path+'?history=1#connection-history');
    const olderCheck=page.locator('#connection-history .connection-history-entry').first();
    await activate(page,olderCheck.locator('summary'));
    const past=olderCheck.getByRole('region',{name:'Verification file',exact:true});
    const copy=await past.innerText();
    assert.match(copy,/was not found at the time of this check/);
    assert.doesNotMatch(copy,/Upload the current file/);
    assert.equal(requests.filter(r=>r.method==='POST').length,postCount);
    assert.equal((await call({op:'state'})).calls,1);
});

test('saved verification comparison shows a changed HTTP response even when both checks failed', {timeout:30000}, async t=>{
    const {page,call,origin,requests,capture}=await environment(t,320,'light');
    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    const latest=page.getByRole('region',{name:'Latest recorded check',exact:true});
    const comparison=latest.getByRole('region',{name:'What changed since the previous check?',exact:true});
    let previous=null;
    for (const [mode,changed] of [['redirect',null],['missing','302 to 404'],['missing',null],['mismatch','404 to 200']]) {
        if (previous!==null) { await call({op:'advance',seconds:61}); await page.goto(origin+path); }
        await call({op:'observer',mode});
        await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
        await waitNotice(page,'Connection check recorded.');
        if (previous!==null) await page.waitForFunction(href=>{
            const current=document.querySelector('a[href*="summary_check="]')?.getAttribute('href');
            return !!current && current!==href;
        },previous);
        const current=await latest.getByRole('link',{name:'Download connection summary',exact:true}).getAttribute('href');
        assert.notEqual(current,previous);
        if (changed!==null) {
            const response=comparison.getByRole('listitem').filter({hasText:'Verification file HTTP response'});
            assert.equal(await response.count(),1);
            assert.ok((await response.innerText()).includes(changed));
            assert.match(await response.innerText(),/Both checks still need attention/);
            assert.doesNotMatch(await comparison.innerText(),/No result changed/);
            assert.match(await comparison.innerText(),/saved observations, not a live status/);
        } else if (previous!==null) {
            assert.match(await comparison.innerText(),/No result changed/);
            assert.doesNotMatch(await comparison.innerText(),/Verification file HTTP response/);
        }
        if (mode==='mismatch') {
            assert.match(await latest.innerText(),/response did not match the current verification file/i);
        }
        previous=current;
    }
    const postCount=requests.filter(x=>x.method==='POST').length;
    await page.reload();
    assert.equal(requests.filter(x=>x.method==='POST').length,postCount);
    await capture('saved-verification-http-response');
});
test('current verification history explains missing and changed-address files without changing saved checks',{timeout:30000},async t=>{
    const {page,call,origin,requests,capture}=await environment(t,320,'light',false);
    const current=path+'?history=1&history_scope=current#connection-history';
    const history=page.locator('#connection-history');
    const rows=history.locator('.connection-history-entry');
    const all=history.getByRole('link',{name:'All saved checks',exact:true});
    const initialWrites=await call({op:'writes'});
    await page.goto(origin+current);
    await history.getByText(/No verification file is recorded for this website/).waitFor();
    assert.equal(await rows.count(),0);
    assert.equal(await call({op:'writes'}),initialWrites);
    assert.equal((await call({op:'state'})).calls,0);
    assert.equal(requests.every(x=>x.method==='GET'),true);
    await capture('history-no-file');

    await page.goto(origin+path);
    await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
    await waitNotice(page,'Verification file prepared.');
    await page.goto(origin+current);
    await history.getByText(/No checks are on this page for the current verification file/).waitFor();
    await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
    await waitNotice(page,'Connection check recorded.');
    const posts=requests.filter(x=>x.method==='POST').length;
    await call({op:'advance',seconds:3600});
    const beforeExpired=await call({op:'writes'});
    await page.goto(origin+current);
    await rows.first().waitFor();
    assert.equal(await rows.count(),1,'An expired file still matches the same address for history');
    const saved=await rows.locator('summary').innerText();
    assert.equal(await call({op:'writes'}),beforeExpired);

    await call({op:'target',hostname:'changed.example.com'});
    const beforeChanged=await call({op:'writes'});
    for(const url of [current.replace('?history','?before=1&history'),current]){
        await page.goto(origin+url);
        assert.match(await history.innerText(),/There is no verification file for the current website address/);
        assert.equal(await rows.count(),0);
        assert.equal(await history.getByText(/No older checks are on this page/).count(),0);
    }
    await capture('history-address-changed');
    await Promise.all([page.waitForURL(origin+path+'?history=1#connection-history'),all.press('Enter')]);
    assert.equal(await rows.count(),1);
    assert.equal(await rows.locator('summary').innerText(),saved);
    assert.equal(await all.getAttribute('aria-current'),'page');
    assert.equal(await call({op:'writes'}),beforeChanged);
    assert.equal((await call({op:'state'})).calls,1);
    assert.equal(requests.filter(x=>x.method==='POST').length,posts);
    assert.ok(requests.slice(-3).every(x=>x.method==='GET'&&x.path===path));
});

for(const [width,scale,theme,js] of [[320,'200%','dark',false],[390,'200%','light',true],[768,'200%','dark',false],[1280,'200%','light',true],[320,'100%','light',false],[390,'100%','dark',true],[1440,'100%','light',false]])test('Connection setup and recorded results keep ordinary words readable at '+width+'px '+scale,{timeout:45000},async t=>{
 const e=await environment(t,width,theme,js),{page,call,origin,requests}=e;
 await page.goto(origin+path);
 const measured=[];
 const measure=async state=>{
  await page.evaluate(scale=>document.documentElement.style.setProperty('font-size',scale,'important'),scale);
  await page.evaluate(()=>document.fonts.ready);
  const result=await page.locator('.site-connection').evaluate(root=>{
   const fragments=[],clipped=[],controls=[];
   const visit=root.querySelectorAll('.site-module-header,.connection-panel');
   for(const card of visit){
    if(!card.checkVisibility())continue;
    const box=card.getBoundingClientRect(),style=getComputedStyle(card),capacity=card.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd);
    const walk=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
    while(walk.nextNode()){
     const node=walk.currentNode,el=node.parentElement;
     if(!el?.closest('h1,h2,h3,p,a,label,button,summary,dt,.connection-state')||!el.checkVisibility()||el.closest('[hidden],script,style,svg,code,time,.visually-hidden'))continue;
     for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
      const token=node.textContent.slice(0,word.index).match(/\S*$/)[0]+node.textContent.slice(word.index).match(/^\S*/)[0];
      if(token.includes('.')&&/\.[A-Za-z]{2,}/.test(token))continue;
      const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0),wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
      if(rects.length>1&&wordWidth<=innerWidth-32)fragments.push({word:word[0],lines:rects.length,wordWidth,capacity,owner:el.id||el.className||el.tagName});
      if(rects.some(r=>r.left<box.left-1||r.right>box.right+1||r.left<0||r.right>innerWidth))clipped.push({word:word[0],owner:el.id||el.className||el.tagName});
     }
    }
    for(const el of card.querySelectorAll('button')){
     if(!el.checkVisibility())continue;
     const rect=el.getBoundingClientRect();
     if(rect.width<24||rect.height<44||rect.left<box.left-1||rect.right>box.right+1)controls.push({control:el.textContent.trim(),w:rect.width,h:rect.height});
    }
   }
   const file=root.querySelector('#connection-file-instructions'),fileHeading=file.querySelector('h2'),result=root.querySelector('.connection-result'),jump=root.querySelector('.connection-jump');
   return {fragments,clipped,controls,viewport:innerWidth,rootFont:parseFloat(getComputedStyle(document.documentElement).fontSize),
    fileHeadingFont:parseFloat(getComputedStyle(fileHeading).fontSize),panelPadding:parseFloat(getComputedStyle(file).paddingInlineStart),
    resultPadding:result?parseFloat(getComputedStyle(result).paddingInlineStart):null,
    jumpArrow:jump?jump.querySelector('span[aria-hidden=true]')?.textContent:null,
    jumpFont:jump?parseFloat(getComputedStyle(jump).fontSize):null};
  });
  measured.push({state,...result});
 };
 await measure('initial');
 assert.equal((await call({op:'state'})).calls,0);
 await activate(page,page.getByRole('button',{name:'Prepare verification file',exact:true}));
 await waitNotice(page,'Verification file prepared.');
 await measure('prepared');
 const download=page.getByRole('link',{name:'Download verification file',exact:true});
 assert.match(await download.getAttribute('href'),/\/connection\/challenge\/[a-f0-9]{32}/);
 await activate(page,page.getByRole('button',{name:'Run check',exact:true}));
 await waitNotice(page,'Connection check recorded.');
 const latest=page.getByRole('region',{name:'Latest recorded check',exact:true});
 await latest.getByText('Passed',{exact:true}).first().waitFor();
 await measure('recorded');
 assert.equal(await latest.getByText('Passed',{exact:true}).count(),3);
 assert.equal(await latest.getByRole('link',{name:'Open checked website (new tab)',exact:true}).getAttribute('href'),'https://example.com/');
 assert.equal((await call({op:'state'})).calls,1);
 assert.equal(requests.filter(r=>r.method==='POST').length,2);
 for(const result of measured){
  assert.deepEqual(result.fragments,[],'Ordinary connection words should not fragment: '+JSON.stringify(measured));
  assert.deepEqual(result.clipped,[],'No clipped connection wording: '+JSON.stringify(measured));
  assert.deepEqual(result.controls,[],'Native controls stay contained: '+JSON.stringify(measured));
  assert.ok(Math.abs(result.fileHeadingFont-1.25*result.rootFont)<.1);
  const normalPad=width<=420?Math.min(result.rootFont,Math.max(10,width*.04)):Math.min(1.5*result.rootFont,Math.max(.85*result.rootFont,width*.021));
  if(width===320&&scale==='200%'){
   assert.ok(result.panelPadding<normalPad);
   if(result.resultPadding!==null)assert.ok(result.resultPadding<.75*result.rootFont);
  }else{
   assert.ok(Math.abs(result.panelPadding-normalPad)<.1);
   if(result.resultPadding!==null)assert.ok(result.resultPadding>=.75*result.rootFont);
  }
  if(result.jumpArrow!==null){
   assert.equal(result.jumpArrow,'↓');
   assert.ok(Math.abs(result.jumpFont-result.rootFont)<.1);
  }
 }
});
