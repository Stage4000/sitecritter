import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn,spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {mkdtempSync,writeFileSync,readFileSync,mkdirSync,rmSync} from 'node:fs';
import {join,resolve} from 'node:path';
import {tmpdir} from 'node:os';
import {fileURLToPath,pathToFileURL} from 'node:url';
import http from 'node:http';import https from 'node:https';
const {chromium}=await import(pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE||'node_modules/playwright-core/index.mjs')).href);
const root=fileURLToPath(new URL('../..',import.meta.url)),php=process.env.PHP_BINARY||'php',base='/services/10/paid-access/members';let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',args:['--ignore-certificate-errors']});});after(async()=>{await browser?.close();});
function command(bin,args){const r=spawnSync(bin,args,{encoding:'utf8'});assert.equal(r.status,0,r.stderr);return r.stdout;}
async function environment(t,width=390,theme='light',javaScriptEnabled=false){
 const directory=mkdtempSync(join(tmpdir(),'sc-paid-member-'));writeFileSync(join(directory,'.paid-member-workspace'),'disposable');
 const fixture=(...args)=>command(php,[join(root,'tests/Fixtures/PaidMemberWorkspace.php'),directory,...args]);fixture('seed');
 command('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-subj','/CN=localhost','-days','1','-keyout',join(directory,'key.pem'),'-out',join(directory,'cert.pem')]);
 let port;const proxy=https.createServer({key:readFileSync(join(directory,'key.pem')),cert:readFileSync(join(directory,'cert.pem'))},(req,res)=>{if (!port) {res.writeHead(503);res.end();return;}const upstream=http.request({hostname:'127.0.0.1',port,path:req.url,method:req.method,headers:req.headers},r=>{res.writeHead(r.statusCode,r.headers);r.pipe(res)});upstream.on('error',()=>{res.writeHead(502);res.end()});req.pipe(upstream)});proxy.listen(0,'127.0.0.1');await once(proxy,'listening');const origin='https://localhost:'+proxy.address().port;
 const child=spawn(php,['-d','display_errors=0','-S','127.0.0.1:0',join(root,'tests/Fixtures/PaidMemberWorkspace.php')],{env:{...process.env,PAID_MEMBER_FIXTURE:directory,PAID_MEMBER_ORIGIN:origin},stdio:['ignore','ignore','pipe']});const completion=once(child,'exit');let errors='';child.stderr.on('data',v=>errors+=v);const contexts=[];
 const fresh=async()=>{const c=await browser.newContext({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled,ignoreHTTPSErrors:true,acceptDownloads:true});contexts.push(c);await c.route('https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css',r=>r.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)}));return c;};
 t.after(async()=>{for(const c of contexts)await c.close();child.kill();await completion;proxy.closeAllConnections();await new Promise(done=>proxy.close(done));rmSync(directory,{recursive:true,force:true});});
 // Let PHP keep its OS-allocated socket instead of releasing a preselected port.
 const ready=/Development Server \(http:\/\/127\.0\.0\.1:(\d{1,5})\) started/;
 for(let n=0;n<50;n++){
  const bound=ready.exec(errors);
  if(bound){ port=Number(bound[1]);assert.ok(port>0 && port<=65535);break; }
  assert.equal(child.exitCode,null,'Actual PHP fixture exited before binding '+errors);
  await new Promise(done=>setTimeout(done,50));
 }
 assert.ok(port,'Actual PHP fixture did not announce its listening port '+errors);
 const context=await fresh();
 for(let n=0;n<50;n++){try{if((await context.request.post(origin+'/__fixture/owner',{timeout:500})).status()===204)break}catch{}if(n===49)assert.fail('Actual PHP fixture unavailable '+errors);await new Promise(done=>setTimeout(done,50));}
 const page=await context.newPage();page.setDefaultTimeout(6000);const responses=[];page.on('response',r=>{if(r.request().method()==='POST')responses.push({status:r.status(),url:r.url(),location:r.headers().location})});
 return {directory,fixture,origin,context,page,fresh,responses,width,theme,errors:()=>errors};
}
async function keyboard(page,target){await target.scrollIntoViewIfNeeded();for(let n=0;n<120&&!await target.evaluate(el=>el===document.activeElement);n++)await page.keyboard.press('Tab');assert.ok(await target.evaluate(el=>el===document.activeElement),'native keyboard reaches intended control');assert.ok((await target.boundingBox()).height>=44,'44px action target');await page.keyboard.press('Enter');}
async function capture(e,name){
 await e.page.waitForLoadState('load');
 const layout=await e.page.evaluate(async()=>{
  await document.fonts.ready;
  const memberSheet=document.querySelector('link[rel="stylesheet"][href="/assets/member-access.css"]');
  return {viewport:innerWidth,width:document.documentElement.scrollWidth,memberSheetLoaded:!!memberSheet?.sheet};
 });
 if(name.startsWith('visitor-'))assert.equal(layout.memberSheetLoaded,true,name+' has its local member stylesheet');
 assert.ok(layout.width<=layout.viewport,name+' exceeds its viewport: '+layout.width+' > '+layout.viewport);
 if(process.env.PAID_MEMBER_SCREENSHOTS){mkdirSync(process.env.PAID_MEMBER_SCREENSHOTS,{recursive:true});await e.page.screenshot({path:resolve(process.env.PAID_MEMBER_SCREENSHOTS,`${name}-${e.width}-${e.theme}.png`),fullPage:true});}
}
async function add(e,name='Maya <member>'){await e.page.goto(e.origin+base);await e.page.locator('form[method="post"][action$="/members"]').getByLabel('Member name',{exact:true}).fill(name);await keyboard(e.page,e.page.getByRole('button',{name:'Add member',exact:true}));await e.page.waitForURL(new RegExp(base+'/[0-9]+$'));assert.equal(e.responses.at(-1).status,303);return new URL(e.page.url()).pathname;}
async function choose(e,path,ids=['page:100:1','pdf:101']){await e.page.goto(e.origin+path+'/access');for(const id of ids)await e.page.locator(`input[name="picked[]"][value="${id}"]`).check();await keyboard(e.page,e.page.getByRole('button',{name:'Review changes',exact:true}));await e.page.getByRole('heading',{name:'Review access changes',exact:true}).waitFor();}
async function confirm(e){await e.page.getByLabel(/I confirm these access changes/).check();await keyboard(e.page,e.page.getByRole('button',{name:'Confirm access changes',exact:true}));await e.page.getByRole('heading',{name:'Maya <member>',exact:true}).waitFor();assert.equal(e.responses.at(-1).status,303);}
async function formData(page,selector='form'){return page.locator(selector).first().evaluate(form=>Object.fromEntries(new FormData(form)));}
for(const js of [false,true]) test('Member access choices and review remain readable and keyboard-visible with doubled text (JS '+js+')',{timeout:60000},async t=>{
    const e=await environment(t,320,js?'dark':'light',js),{page,origin,fixture}=e;
    const member=await add(e,'Synthetic review member');
    const before=JSON.parse(fixture('stats'));
    await page.goto(origin+member+'/access');
    await page.getByText('Find pages and PDFs',{exact:true}).press('Enter');
    const failures=[];
    const measure=async label=>{
        for(const scale of [1,2])for(const width of [320,390,768,1440]){
            await page.setViewportSize({width,height:950});
            await page.evaluate(scale=>document.documentElement.style.fontSize=scale*100+'%',scale);
            const result=await page.locator('.paid-member-workspace').evaluate(root=>{
                const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
                let node,count=0;
                const broken=[];
                while(node=walker.nextNode()){
                    const parent=node.parentElement;
                    if(!parent.getClientRects().length||getComputedStyle(parent).visibility==='hidden'
                        ||parent.closest('script,style,select,option,code,.visually-hidden,.site-navigation'))continue;
                    if(parent.closest('details:not([open])')&&!parent.closest('summary'))continue;
                    for(const word of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();
                        range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
                        const boxes=[...range.getClientRects()];
                        if(!boxes.length)continue;
                        count++;
                        if(new Set(boxes.map(box=>Math.round(box.y))).size>1)broken.push(word[0]);
                    }
                }
                const row=root.querySelector('.pm-row'),panel=root.querySelector('.pm-panel'),toolbar=root.querySelector('.pm-selection-toolbar');
                const controls=[...root.querySelectorAll('button,a,input:not([type=hidden]),select,summary')].filter(el=>el.getClientRects().length&&!el.closest('.site-navigation'));
                return {count,broken,width:document.documentElement.scrollWidth,
                    font:parseFloat(getComputedStyle(root).fontSize),
                    rowPadding:parseFloat(getComputedStyle(row).paddingInlineStart),
                    panelPadding:parseFloat(getComputedStyle(panel).paddingInlineStart),
                    sticky:toolbar?getComputedStyle(toolbar).position:null,
                    clipped:controls.filter(el=>{const box=el.getBoundingClientRect();return box.left<-1||box.right>innerWidth+1;}).length};
            });
            const labelAt=label+' '+width+'px at '+scale*100+'%';
            assert.ok(result.count>=50,labelAt);
            if(result.broken.length)failures.push([labelAt,result.broken]);
            assert.ok(result.width<=width,labelAt);
            assert.equal(result.clipped,0,labelAt);
            assert.equal(result.font,16*scale,labelAt);
            if(!result.broken.length&&width===320&&scale===2){
                // The already-shipped confirmation-specific gutter is narrower than the choice list.
                assert.equal(result.rowPadding,label==='review'?8:12,labelAt);
                assert.equal(result.panelPadding,label==='review'?8:16,labelAt);
            }
            if(width===1440){assert.equal(result.rowPadding,16*scale,labelAt);assert.equal(result.panelPadding,20*scale,labelAt);}
            if(label==='choices')assert.equal(result.sticky,'sticky',labelAt);
        }
    };
    await measure('choices');
    const toolbar=page.locator('.pm-selection-toolbar');
    await page.setViewportSize({width:320,height:568});
    await page.evaluate(()=>document.documentElement.style.fontSize='100%');
    assert.equal(await toolbar.evaluate(el=>getComputedStyle(el).position),'sticky');
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    await page.getByRole('button',{name:'Review changes',exact:true}).focus();
    let fields=0;
    // Real native keyboard traversal through Cancel and three choices, each
    // checkbox and duration control. Check the entire painted field, not just its centre.
    for(let i=0;i<7;i++){
        await page.keyboard.press('Tab');
        const focus=await page.evaluate(()=>{
            const el=document.activeElement;
            if(!el.matches('input[name="picked[]"],select[name^="rows["]'))return null;
            const box=el.getBoundingClientRect(),x=box.left+box.width/2;
            return {name:el.name,visible:box.top>=0&&box.bottom<=innerHeight,
                obstructed:[box.top+1,box.top+box.height/2,box.bottom-1].some(y=>!!document.elementFromPoint(x,y)?.closest('.pm-selection-toolbar'))};
        });
        if(!focus)continue;
        fields++;
        assert.ok(focus.visible,focus.name);
        if(focus.obstructed)failures.push(['short focused field',focus.name]);
    }
    assert.equal(fields,6);
    if(!failures.length)assert.equal(await toolbar.evaluate(el=>getComputedStyle(el).position),'static');
    assert.equal(await page.locator('input[name="picked[]"]:checked').count(),0);
    await page.setViewportSize({width:390,height:950});
    await page.evaluate(()=>document.documentElement.style.fontSize='100%');
    await page.locator('input[name="picked[]"][value="page:100:1"]').check();
    await page.getByRole('button',{name:'Review changes',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Review access changes',exact:true}).waitFor();
    await measure('review');
    assert.deepEqual(failures,[]);
    assert.deepEqual(JSON.parse(fixture('stats')),before);
    assert.equal(await page.getByLabel(/I confirm these access changes/).isChecked(),false);
    assert.equal(e.responses.length,2);
});

test('owner can search a member’s current and past access without changing it at 320px',{timeout:45000},async t=>{
 const e=await environment(t,320,'light',false),{page,origin,fixture}=e;
 const path=await add(e);await choose(e,path);await confirm(e);
 const search=page.getByRole('searchbox',{name:'Find a saved page or PDF by title',exact:true});
 const submit=page.getByRole('button',{name:'Search access',exact:true});
 await search.fill('Standalone practice');
 await keyboard(page,submit);await page.waitForURL(u=>u.searchParams.get('q')==='Standalone practice');
 await page.getByText('Standalone practice guide',{exact:true}).waitFor();
 assert.equal(await page.getByText('Published drawing lesson',{exact:true}).count(),0);
 assert.equal(await page.locator('main').getByText(/Nothing changes when you search/).count(),1);
 fixture('expire');
 const before=JSON.parse(fixture('stats')),posts=e.responses.length;
 await search.fill('Published drawing');
 await keyboard(page,submit);await page.waitForURL(u=>u.searchParams.get('q')==='Published drawing');
 await page.getByText('Published drawing lesson',{exact:true}).waitFor({state:'visible'});
 assert.equal(await page.locator('details').filter({hasText:'Past and removed access'}).evaluate(el=>el.open),true);
 assert.equal(await page.getByText('Standalone practice guide',{exact:true}).count(),0);
 await search.fill('No such title');
 await keyboard(page,submit);await page.getByRole('status').filter({hasText:'No saved access matches this title.'}).waitFor();
 await keyboard(page,page.getByRole('link',{name:'Clear access search',exact:true}));
 await page.waitForURL(origin+path);
 assert.equal(await search.inputValue(),'');
 assert.deepEqual(JSON.parse(fixture('stats')),before);
 assert.equal(e.responses.length,posts);
 await capture(e,'search-saved-access');
});

for(const [width,theme,js]of [[390,'light',false],[320,'dark',true],[1440,'dark',true]])test(`guided member invite uses actual sessions and protected page/PDF delivery ${width}px ${theme} JS=${js}`,{timeout:90000},async t=>{
 const e=await environment(t,width,theme,js),{page,context,origin,fixture}=e;await page.goto(origin+base);await page.getByRole('heading',{name:'Add your first member',exact:true}).waitFor();await capture(e,'empty');const path=await add(e);await capture(e,'member-empty');
 await choose(e,path);assert.doesNotMatch(await page.locator('main').innerText(),/UNPUBLISHED PRIVATE DRAFT|PRIVATE DRAFT MUST STAY PRIVATE/);await page.getByText('Includes PDF: Lesson worksheet',{exact:false}).waitFor();await capture(e,'review');await confirm(e);const state=JSON.parse(fixture('stats'));assert.equal(state.members.length,1);assert.equal(state.pages.length,1);assert.equal(state.pdfs.length,1);assert.equal(state.pdfs[0].asset_id,101);await capture(e,'member-access');
 await page.goto(origin+path+'/code');const issue=await formData(page,'form[action$="/code"]');await keyboard(page,page.getByRole('button',{name:'Issue sign-in code',exact:true}));const code=await page.getByLabel('New sign-in code',{exact:true}).inputValue();assert.match(code,/^[a-f0-9]{64}$/);const portal=await page.getByLabel('My access link',{exact:true}).inputValue();assert.equal(new URL(portal).origin,origin);await capture(e,'code-issued');
 assert.equal(await page.getByRole('button',{name:'Copy sign-in code',exact:true}).isVisible(),js,'native readonly code remains usable without JavaScript');
 assert.equal(await page.getByRole('button',{name:'Copy member link',exact:true}).isVisible(),js);
 assert.equal(await page.getByLabel('New sign-in code',{exact:true}).getAttribute('readonly'),'');
 const afterIssue=JSON.parse(fixture('stats'));const replay=await context.request.post(origin+path+'/code',{form:issue});assert.equal(replay.status(),200);assert.match(await replay.text(),/cannot be shown again/);assert.ok(!(await replay.text()).includes(code));assert.doesNotMatch(await replay.text(),/Copy sign-in code/);assert.deepEqual(JSON.parse(fixture('stats')),afterIssue);assert.ok(!readFileSync(join(e.directory,'fixture.sqlite')).includes(Buffer.from(code)),'no persisted raw code');
 const memberContext=await e.fresh(),member=await memberContext.newPage(),memberRequests=[];
 const memberWidth=width===390?320:width;
 await member.setViewportSize({width:memberWidth,height:950});
 member.on('request',request=>memberRequests.push(request.url()));
 const signedOut=await member.goto(portal);
 assert.match(signedOut.headers()['cache-control'],/private, no-store/);
 assert.equal(signedOut.headers()['referrer-policy'],'no-referrer');
 const memberAssets=()=>member.locator('link[rel="stylesheet"]').evaluateAll(links=>links.map(link=>link.getAttribute('href')));
 assert.deepEqual(await memberAssets(),['/assets/member-access.css']);
 assert.equal(await member.locator('body').evaluate(el=>getComputedStyle(el).backgroundColor),
  theme==='dark'?'rgb(21, 27, 36)':'rgb(247, 245, 246)');
 assert.equal(await member.locator('.member-guide').evaluate(el=>el.complete&&el.naturalWidth>0),true,'local guide art loads');
 assert.doesNotMatch(await member.locator('body').innerText(),/Published drawing lesson|Standalone practice guide|PRIVATE CURRENT LESSON/);
 const codeField=member.getByLabel('Sign-in code',{exact:true});
 const codeToggle=member.locator('[data-member-code-toggle]');
 if(js){
  await codeToggle.waitFor({state:'visible'});
  assert.equal(await codeToggle.getAttribute('aria-pressed'),'false');
  await codeField.fill('synthetic-visible-check');
  await keyboard(member,codeToggle);
  assert.equal(await codeField.getAttribute('type'),'text');
  assert.equal(await codeField.inputValue(),'synthetic-visible-check');
  assert.equal(await codeToggle.getAttribute('aria-pressed'),'true');
  assert.equal(await codeToggle.textContent(),'Hide code');
  await member.evaluate(()=>window.dispatchEvent(new Event('pagehide')));
  assert.equal(await codeField.getAttribute('type'),'password');
  assert.equal(await codeToggle.getAttribute('aria-pressed'),'false');
  await keyboard(member,codeToggle);
  await keyboard(member,codeToggle);
  assert.equal(await codeField.getAttribute('type'),'password');
  assert.equal(await codeToggle.getAttribute('aria-pressed'),'false');
  await codeField.fill('');
 }else assert.equal(await codeToggle.isVisible(),false,'native sign-in stays usable without JavaScript');
 await capture({...e,page:member,width:memberWidth},'visitor-sign-in');
 const before=(await memberContext.cookies()).find(c=>c.name==='PHPSESSID').value;
 await codeField.fill(code);
 await keyboard(member,member.getByRole('button',{name:'Sign in',exact:true}));
 const privatePage=member.getByRole('link',{name:'Published drawing lesson',exact:true});
 await privatePage.waitFor();
 const after=(await memberContext.cookies()).find(c=>c.name==='PHPSESSID').value;
 assert.notEqual(after,before,'native PHP session rotated on real sign-in');
 await capture({...e,page:member,width:memberWidth},'visitor-library');
 for(const responsiveWidth of [768,1200]){
  await member.setViewportSize({width:responsiveWidth,height:950});
  assert.equal(await member.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`member library fits ${responsiveWidth}px`);
  if(responsiveWidth===768)await capture({...e,page:member,width:responsiveWidth},'visitor-library-tablet');
 }
 await member.setViewportSize({width:memberWidth,height:950});
 await keyboard(member,privatePage);
 await member.getByRole('heading',{name:'Published drawing lesson',exact:true}).waitFor();
 assert.deepEqual(await memberAssets(),['/assets/member-access.css']);
 await member.getByRole('link',{name:'Download Lesson worksheet (PDF)',exact:true}).waitFor();
 await member.evaluate(()=>{document.documentElement.style.fontSize='200%'});
 for(const responsiveWidth of [320,768,1200]){
  await member.setViewportSize({width:responsiveWidth,height:950});
  assert.equal(await member.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,`enlarged private page fits ${responsiveWidth}px`);
 }
 await member.setViewportSize({width:memberWidth,height:950});
 await capture({...e,page:member,width:memberWidth},'visitor-private-page');
 await keyboard(member,member.getByRole('link',{name:'Back to My access',exact:true}));
 await member.getByRole('heading',{name:'My access',exact:true}).waitFor();
 assert.ok(memberRequests.some(url=>new URL(url).pathname==='/assets/member-access.css'));
 assert.ok(memberRequests.every(url=>new URL(url).origin===origin),'private member documents make only same-origin requests');
 const portalPath=new URL(portal).pathname;const pageGet=await memberContext.request.get(origin+portalPath+'/pages/100');assert.equal(pageGet.status(),200);assert.match(await pageGet.text(),/PRIVATE CURRENT LESSON/);assert.doesNotMatch(await pageGet.text(),/PRIVATE DRAFT MUST STAY PRIVATE/);assert.equal((await memberContext.request.head(origin+portalPath+'/pages/100')).status(),200);
 for(const suffix of ['/pages/100/attachments/1','/downloads/101']){const get=await memberContext.request.get(origin+portalPath+suffix);assert.equal(get.status(),200);const bytes=await get.body();assert.ok(bytes.subarray(0,8).equals(Buffer.from('%PDF-1.4')));const head=await memberContext.request.head(origin+portalPath+suffix);assert.equal(head.status(),200);assert.equal(head.headers()['content-length'],String(bytes.length));assert.equal((await head.body()).length,0);assert.match(get.headers()['cache-control'],/no-store/);}
 assert.equal((await memberContext.request.get(origin+portalPath+'/downloads/100')).status(),404,'inherited attachment does not become standalone right');const anonymous=await e.fresh();for(const suffix of ['/pages/100','/downloads/101','/pages/100/attachments/1'])assert.equal((await anonymous.request.get(origin+portalPath+suffix)).status(),404);
 await page.goto(origin+path+'/code');await page.getByRole('button',{name:'Issue sign-in code',exact:true}).click();await page.getByLabel('New sign-in code',{exact:true}).waitFor();assert.equal((await memberContext.request.get(origin+portalPath+'/pages/100')).status(),200,'new code does not revoke existing session');
 await page.goto(origin+path+'/remove');await page.getByLabel('I confirm removing this member’s access.',{exact:true}).check();await keyboard(page,page.getByRole('button',{name:'Remove member',exact:true}));await page.getByRole('heading',{name:'This member has been removed',exact:true}).waitFor();assert.equal((await memberContext.request.get(origin+portalPath+'/pages/100')).status(),404);assert.equal((await memberContext.request.head(origin+portalPath+'/downloads/101')).status(),404);
 const denied=await member.goto(origin+portalPath+'/pages/100');
 assert.equal(denied.status(),404);assert.match(denied.headers()['cache-control'],/private, no-store/);
 assert.deepEqual(await memberAssets(),['/assets/member-access.css']);
 assert.doesNotMatch(await member.locator('main').innerText(),/PRIVATE CURRENT LESSON|Published drawing lesson/);
 assert.ok(memberRequests.every(url=>new URL(url).origin===origin));
 await capture(e,'member-removed');
});
test('member downloads opens the exact saved access record for duplicate names', {timeout:90000}, async t=>{
    const e=await environment(t,320,'dark'),{page,context,origin,fixture}=e;
    const first=await add(e);
    const second=await add(e);
    assert.notEqual(first,second);
    await choose(e,first,['pdf:101']);
    await confirm(e);
    const stored=JSON.parse(fixture('stats'));
    const beforeActions=e.responses.length;
    await page.goto(origin+'/services/10/paid-access/member-downloads');
    await page.getByRole('heading',{name:'Member downloads',exact:true}).waitFor();
    const firstId=first.split('/').at(-1);
    const secondId=second.split('/').at(-1);
    const firstLink=page.getByRole('link',{name:'Review saved access for Maya <member>, member #'+firstId,exact:true});
    assert.equal(await page.getByRole('link',{name:'Review saved access for Maya <member>, member #'+secondId,exact:true}).getAttribute('href'),second);
    await keyboard(page,firstLink);
    await page.waitForURL(origin+first);
    const pdfs=page.getByRole('region',{name:'Standalone PDFs',exact:true});
    await pdfs.getByText('Standalone practice guide',{exact:true}).waitFor();
    assert.equal(e.responses.length,beforeActions,'Opening either page must not submit changes.');
    assert.deepEqual(JSON.parse(fixture('stats')),stored);
    const denied=await context.request.get(origin+first.replace('/services/10/','/services/11/'));
    assert.equal(denied.status(),404);
    assert.doesNotMatch(await denied.text(),/Maya|Standalone practice guide/);
    await capture(e,'from-downloads');
});

test('native choices preserve typed page/PDF selection across search, paging, back and stale review without partial grants',{timeout:90000},async t=>{
 const e=await environment(t),{page,origin,fixture}=e;fixture('page-content');const path=await add(e);await page.goto(origin+path+'/access');await page.locator('input[name="picked[]"][value="page:100:1"]').check();await page.locator('select[name="rows[page:100:1][days]"]').selectOption('7');await keyboard(page,page.getByRole('button',{name:'More content — keep choices',exact:true}));await page.getByText('1 selected changes',{exact:true}).waitFor();await capture(e,'choices-paged');
 await page.getByText('Find pages and PDFs',{exact:true}).click();await page.getByLabel('Published title or PDF name',{exact:true}).fill('Standalone practice guide');await page.getByRole('button',{name:'Find content',exact:true}).click();await page.locator('input[name="picked[]"][value="pdf:101"]').check();await page.getByRole('button',{name:'Review changes',exact:true}).click();await page.getByText('7 days from confirmation',{exact:true}).waitFor();await page.getByRole('button',{name:'Back to choices',exact:true}).click();assert.equal(await page.locator('input[name="picked[]"][value="pdf:101"]').isChecked(),true);await page.getByRole('button',{name:'Review changes',exact:true}).click();fixture('republish');await page.getByLabel(/I confirm these access changes/).check();await page.getByRole('button',{name:'Confirm access changes',exact:true}).click();await page.getByRole('alert').waitFor();assert.equal(e.responses.at(-1).status,409);const state=JSON.parse(fixture('stats'));assert.equal(state.pages.length+state.pdfs.length,0);assert.equal(await page.getByRole('button',{name:'Confirm access changes',exact:true}).count(),0);await capture(e,'stale-review');
});
test('an audit failure retains exact request and retry creates one member, then grant restore and explicit revoke remain reviewed',{timeout:90000},async t=>{
 const e=await environment(t),{page,origin,fixture,context}=e;await page.goto(origin+base);await page.getByLabel('Member name',{exact:true}).fill('Maya <member>');const original=await formData(page,'form[action$="/members"][method="post"]');fixture('fail-audit');await page.getByRole('button',{name:'Add member',exact:true}).click();await page.getByRole('button',{name:'Retry the same request',exact:true}).waitFor();assert.equal(e.responses.at(-1).status,503);assert.equal(JSON.parse(fixture('stats')).members.length,0);assert.doesNotMatch(await page.content(),/PRIVATE SYNTHETIC ERROR/);assert.equal(await page.locator('input[name="operation"]').inputValue(),original.operation);fixture('restore-audit');await capture(e,'unknown-create');await page.getByRole('button',{name:'Retry the same request',exact:true}).click();await page.waitForURL(new RegExp(base+'/[0-9]+$'));const path=new URL(page.url()).pathname;const saved=JSON.parse(fixture('stats'));await context.request.post(origin+base,{form:original});assert.deepEqual(JSON.parse(fixture('stats')),saved);
 await choose(e,path);await confirm(e);fixture('expire');await page.goto(origin+path+'/access');await page.locator('input[name="picked[]"][value="page:100:1"]').check();await page.locator('select[name="rows[page:100:1][days]"]').selectOption('30');await page.getByRole('button',{name:'Review changes',exact:true}).click();await page.getByText('Restore access',{exact:true}).waitFor();await confirm(e);const restored=JSON.parse(fixture('stats'));assert.equal(restored.pages[0].revision,2);assert.ok(restored.pages[0].expires_at>Math.floor(Date.now()/1000)+29*86400);
 await choose(e,path,['page:100:1']);await page.getByText('Remove access',{exact:true}).waitFor();await confirm(e);assert.equal(JSON.parse(fixture('stats')).pages[0].revision,3);assert.notEqual(JSON.parse(fixture('stats')).pages[0].revoked_at,null);
});
test('uncertain code issuance keeps one operation and a replay requires a fresh reviewed replacement without redisplaying a secret',{timeout:60000},async t=>{
 const e=await environment(t),{page,context,fixture,origin}=e;const path=await add(e);await page.goto(origin+path+'/code');const original=await formData(page,'form[action$="/code"]');fixture('fail-audit');await page.getByRole('button',{name:'Issue sign-in code',exact:true}).click();await page.getByRole('button',{name:'Retry the same request',exact:true}).waitFor();assert.equal(e.responses.at(-1).status,503);assert.equal(await page.locator('input[name="operation"]').inputValue(),original.operation);assert.equal(JSON.parse(fixture('stats')).operations,1);fixture('restore-audit');await capture(e,'unknown-code');
 await page.getByRole('button',{name:'Retry the same request',exact:true}).click();const first=await page.getByLabel('New sign-in code',{exact:true}).inputValue();const portal=await page.getByLabel('My access link',{exact:true}).inputValue();const saved=JSON.parse(fixture('stats'));const replay=await context.request.post(origin+path+'/code',{form:original});assert.equal(replay.status(),200);assert.match(await replay.text(),/cannot be shown again/);assert.ok(!(await replay.text()).includes(first));assert.deepEqual(JSON.parse(fixture('stats')),saved);
 await page.goto(origin+path+'/code');await page.getByRole('heading',{name:'Replace the unused code',exact:true}).waitFor();const attempted=e.responses.length;await page.getByRole('button',{name:'Replace sign-in code',exact:true}).click();assert.equal(e.responses.length,attempted,'native required replacement acknowledgement prevents submission');await page.getByLabel('I understand the previous unused code will stop working.',{exact:true}).check();await page.getByRole('button',{name:'Replace sign-in code',exact:true}).click();const replacement=await page.getByLabel('New sign-in code',{exact:true}).inputValue();assert.notEqual(replacement,first);assert.ok(!readFileSync(join(e.directory,'fixture.sqlite')).includes(Buffer.from(first)));assert.ok(!readFileSync(join(e.directory,'fixture.sqlite')).includes(Buffer.from(replacement)));
 const memberContext=await e.fresh(),member=await memberContext.newPage();await member.goto(portal);await member.getByLabel('Sign-in code',{exact:true}).fill(first);await member.getByRole('button',{name:'Sign in',exact:true}).click();await member.getByRole('alert').filter({hasText:'That code is unavailable'}).waitFor();await member.getByLabel('Sign-in code',{exact:true}).fill(replacement);await member.getByRole('button',{name:'Sign in',exact:true}).click();await member.getByRole('button',{name:'Sign out',exact:true}).waitFor();await capture(e,'code-replaced');
});


test('owners can find active members without grants by keyboard without changing their access', {timeout:45000}, async t=>{
 const e=await environment(t,320,'dark',false),{page,origin,fixture}=e;
 const path=await add(e); await choose(e,path); await confirm(e);
 await page.goto(origin+base);
 await page.getByLabel('Member name',{exact:true}).filter({visible:true}).last().fill('Lena');
 await keyboard(page,page.getByRole('button',{name:'Add member',exact:true}));
 await page.getByRole('heading',{name:'Lena',exact:true}).waitFor();
 const before=JSON.parse(fixture('stats'));
 await page.goto(origin+base);
 await keyboard(page,page.locator('summary').filter({hasText:'Find members'}));
 await page.getByLabel('Members shown',{exact:true}).selectOption('no-access');
 await keyboard(page,page.getByRole('button',{name:'Find members',exact:true}));
 await page.waitForURL(url=>url.searchParams.get('state')==='no-access');
 const members=page.getByRole('list',{name:'Members',exact:true});
 assert.equal(await members.getByRole('link',{name:'Lena',exact:true}).count(),1);
 assert.equal(await members.getByRole('link',{name:'Maya <member>',exact:true}).count(),0);
 assert.match(await members.innerText(),/0 current access items/);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.deepEqual(JSON.parse(fixture('stats')),before);
});

test('owner finds an exact member number among duplicate names and returns from an empty results page',{timeout:45000},async t=>{
 const e=await environment(t,320,'dark',false),{page,origin,fixture,context}=e;
 const first=await add(e), second=await add(e), memberId=first.split('/').at(-1);
 const saved=JSON.parse(fixture('stats')),postCount=e.responses.length;
 await page.goto(origin+base);
 await keyboard(page,page.locator('summary').filter({hasText:'Find members'}));
 await page.getByRole('searchbox',{name:'Member name or number',exact:true}).fill('#'+memberId);
 await keyboard(page,page.getByRole('button',{name:'Find members',exact:true}));
 await page.waitForURL(url=>url.searchParams.get('q')==='#'+memberId);
 const members=page.getByRole('list',{name:'Members',exact:true});
 assert.equal(await members.getByRole('listitem').count(),1);
 assert.equal(await members.getByRole('link',{name:'Maya <member>',exact:true}).getAttribute('href'),first);
 assert.notEqual(first,second);
 await page.goto(page.url()+'&before='+memberId);
 await page.getByRole('heading',{name:'No older matching members',exact:true}).waitFor();
 await keyboard(page,page.getByRole('link',{name:'First matching members page',exact:true}));
 await page.waitForURL(url=>!url.searchParams.has('before')&&url.searchParams.get('q')==='#'+memberId);
 await page.getByLabel('Members shown',{exact:true}).selectOption('removed');
 await keyboard(page,page.getByRole('button',{name:'Find members',exact:true}));
 await page.getByRole('heading',{name:'No matching members',exact:true}).waitFor();
 await keyboard(page,page.getByRole('link',{name:'Clear member search',exact:true}));
 await page.waitForURL(url=>url.searchParams.get('state')==='removed'&&!url.searchParams.has('q'));
 const foreign=await context.request.get(origin+base.replace('/services/10/','/services/11/')+'?q=%23'+memberId);
 assert.equal(foreign.status(),404);
 assert.doesNotMatch(await foreign.text(),/Maya/);
 assert.equal(e.responses.length,postCount);
 assert.deepEqual(JSON.parse(fixture('stats')),saved);
 await capture(e,'member-reference');
});

for (const [width,theme,js] of [[320,'dark',false],[1440,'light',true]]) {
 test('member directory retains removed history after the final active member is removed at '+width+'px', {timeout:45000}, async t=>{
  const e=await environment(t,width,theme,js),{page,origin,fixture,context}=e;
  await page.goto(origin+base);
  assert.ok(await page.getByRole('heading',{name:'Add your first member',exact:true}).isVisible());
  assert.equal(await page.getByRole('link',{name:'Review removed members',exact:true}).count(),0);
  const path=await add(e,'Last active member');
  await page.goto(origin+path+'/remove');
  await page.getByLabel('I confirm removing this member’s access.',{exact:true}).check();
  await keyboard(page,page.getByRole('button',{name:'Remove member',exact:true}));
  await page.getByRole('heading',{name:'This member has been removed',exact:true}).waitFor();
  const before=JSON.parse(fixture('stats'));
  const postCount=e.responses.length;
  await page.goto(origin+base);
  assert.ok(await page.getByRole('heading',{name:'No active members',exact:true}).isVisible());
  assert.equal(await page.getByRole('heading',{name:'Add your first member',exact:true}).count(),0);
  const removed=page.getByRole('link',{name:'Review removed members',exact:true});
  assert.equal(await removed.getAttribute('href'),base+'?state=removed');
  await keyboard(page,removed);
  await page.waitForURL(origin+base+'?state=removed');
  assert.equal(await page.getByLabel('Members shown',{exact:true}).inputValue(),'removed');
  const rows=page.getByRole('list',{name:'Members',exact:true});
  assert.equal(await rows.getByRole('link',{name:'Last active member',exact:true}).getAttribute('href'),path);
  assert.match(await rows.innerText(),/Removed/);
  assert.equal(await page.getByRole('button',{name:'Add member',exact:true}).count(),1);
  await keyboard(page,rows.getByRole('link',{name:'Last active member',exact:true}));
  await page.getByRole('heading',{name:'This member has been removed',exact:true}).waitFor();
  assert.equal(await page.getByRole('link',{name:'Review sign-in code',exact:true}).count(),0);
  assert.equal(e.responses.length,postCount);
  assert.deepEqual(JSON.parse(fixture('stats')),before);
  assert.equal((await context.request.get(origin+base.replace('/services/10/','/services/11/')+'?state=removed')).status(),404);
  await page.goto(origin+base);
  await page.evaluate(()=>document.documentElement.style.fontSize='200%');
  await capture(e,'removed-history-recovery');
 });
}
test('Native member downloads distinguish identical member names and PDF titles before granting access',{timeout:45000},async t=>{
 const e=await environment(t,320,'dark',false),{page,origin,fixture}=e;
 const first=await add(e,'Same member'),second=await add(e,'Same member');
 const firstId=Number(first.split('/').at(-1)),secondId=Number(second.split('/').at(-1));
 fixture('duplicate-pdf');
 const path='/services/10/paid-access/member-downloads';
 await page.goto(origin+path);
 const form=page.getByRole('region',{name:'Give download access'});
 const member=form.getByLabel('Member',{exact:true}),asset=form.getByLabel('Download',{exact:true});
 assert.deepEqual(await member.locator('option').allTextContents(),['Choose a member','Member #'+secondId+' · Same member','Member #'+firstId+' · Same member']);
 const assetLabels=await asset.locator('option').allTextContents();
 assert.ok(assetLabels.includes('PDF #101 · Standalone practice guide'));
 assert.ok(assetLabels.includes('PDF #102 · Standalone practice guide'));
 assert.ok((await member.boundingBox()).height>=44);
 assert.ok((await asset.boundingBox()).height>=44);
 const before=JSON.parse(fixture('stats'));
 await member.selectOption({label:'Member #'+firstId+' · Same member'});
 await asset.selectOption({label:'PDF #102 · Standalone practice guide'});
 await form.getByLabel('Access duration').selectOption('7');
 assert.deepEqual(JSON.parse(fixture('stats')),before);
 const receipt=page.waitForResponse(r=>r.request().method()==='POST'&&r.url()===origin+path);
 await keyboard(page,form.getByRole('button',{name:'Give access',exact:true}));
 assert.equal((await receipt).status(),303);
 await page.getByRole('region',{name:'Download access',exact:true}).getByText('PDF #102',{exact:true}).waitFor();
 const after=JSON.parse(fixture('stats'));
 assert.equal(after.pdfs.length,1);
 assert.equal(Number(after.pdfs[0].member_id),firstId);
 assert.equal(Number(after.pdfs[0].asset_id),102);
 assert.ok(Number(after.pdfs[0].expires_at)>Math.floor(Date.now()/1000)+6*86400);
 const grants=page.getByRole('region',{name:'Download access',exact:true});
 assert.ok(await grants.getByText('PDF #102',{exact:true}).isVisible());
 assert.ok(await grants.getByText('Member #'+firstId,{exact:true}).isVisible());
 assert.ok(await page.getByRole('button',{name:'Issue sign-in code for Same member, member #'+firstId}).isVisible());
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await capture(e,'duplicate-download-labels');
});

test('owner explicitly copies the one-time member code and separate sign-in link without a request or replacement',{timeout:45000},async t=>{
 const e=await environment(t,320,'dark',true),{page,origin,context,fixture}=e;
 await context.grantPermissions(['clipboard-read','clipboard-write'],{origin});
 const path=await add(e);
 await page.goto(origin+path+'/code');
 await page.evaluate(()=>navigator.clipboard.writeText('synthetic sentinel'));
 await keyboard(page,page.getByRole('button',{name:'Issue sign-in code',exact:true}));
 const codeField=page.getByLabel('New sign-in code',{exact:true});
 const code=await codeField.inputValue(),portalField=page.getByLabel('My access link',{exact:true}),portal=await portalField.inputValue();
 assert.match(code,/^[a-f0-9]{64}$/);
 assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),'synthetic sentinel','issue never copies a secret automatically');
 await page.waitForLoadState('load');
 const state=JSON.parse(fixture('stats')),posts=e.responses.length,requests=[];
 page.on('request',request=>requests.push(request.url()));
 const copyCode=page.getByRole('button',{name:'Copy sign-in code',exact:true});
 const copyLink=page.getByRole('button',{name:'Copy member link',exact:true});
 await keyboard(page,copyCode);
 await page.getByRole('status').filter({hasText:'Sign-in code copied.'}).waitFor();
 assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),code);
 assert.equal(await copyCode.evaluate(el=>el===document.activeElement),true);
 await keyboard(page,copyLink);
 await page.getByRole('status').filter({hasText:'Member link copied.'}).waitFor();
 assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),portal);
 await page.evaluate(()=>{Object.defineProperty(navigator.clipboard,'writeText',{value:()=>Promise.reject(new DOMException('Denied','NotAllowedError')),configurable:true});});
 await keyboard(page,copyCode);
 await page.getByRole('status').filter({hasText:'Code selected. Use your device’s Copy command.'}).waitFor();
 assert.equal(await codeField.evaluate(el=>el===document.activeElement&&el.selectionStart===0&&el.selectionEnd===el.value.length),true);
 assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),portal,'denied clipboard operation never claims success or replaces data');
 await page.evaluate(()=>{Object.defineProperty(navigator.clipboard,'writeText',{value:()=>new Promise((resolve,reject)=>{
  window.rejectCopy=()=>reject(new DOMException('Denied','NotAllowedError'));
 }),configurable:true});});
 await keyboard(page,copyCode);
 await page.waitForFunction(()=>typeof window.rejectCopy==='function');
 await portalField.focus();
 await keyboard(page,copyLink);
 await page.getByRole('status').filter({hasText:'A copy is in progress.'}).waitFor();
 await portalField.focus();
 await page.evaluate(()=>window.rejectCopy());
 await page.getByRole('status').filter({hasText:'Could not copy automatically. Select the sign-in code'}).waitFor();
 assert.equal(await portalField.evaluate(el=>el===document.activeElement),true,'late failure does not steal the user’s current focus');
 assert.equal(await page.locator('[data-member-copy=link] [role=status]').textContent(),'','the denied operation clears sibling waiting feedback');
 assert.deepEqual(JSON.parse(fixture('stats')),state);
 assert.equal(e.responses.length,posts);
 assert.deepEqual(requests,[]);
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await capture(e,'owner-code-copy-recovery');
});

for (const width of [320,1280]) test('Pending member copy feedback settles both panels at '+width+'px',{timeout:45000},async t=>{
 const e=await environment(t,width,'dark',true),{page,origin,context,fixture}=e;
 await context.grantPermissions(['clipboard-read','clipboard-write'],{origin});
 const path=await add(e);await page.goto(origin+path+'/code');
 await keyboard(page,page.getByRole('button',{name:'Issue sign-in code',exact:true}));
 const code=await page.getByLabel('New sign-in code',{exact:true}).inputValue();
 const link=await page.getByLabel('My access link',{exact:true}).inputValue();
 await page.waitForLoadState('load');
 const state=JSON.parse(fixture('stats')),posts=e.responses.length,requests=[];
 page.on('request',request=>requests.push(request.url()));
 const codeCopy=page.getByRole('button',{name:'Copy sign-in code',exact:true}),linkCopy=page.getByRole('button',{name:'Copy member link',exact:true});
 const codeStatus=page.locator('[data-member-copy=code] [role=status]'),linkStatus=page.locator('[data-member-copy=link] [role=status]');
 await page.evaluate(()=>{
  window.copyWrites=[];
  Object.defineProperty(navigator.clipboard,'writeText',{configurable:true,value:value=>{
   window.copyWrites.push(value);return new Promise(resolve=>window.settleCopy=resolve);
  }});
 });
 await keyboard(page,codeCopy);
 await page.waitForFunction(()=>typeof window.settleCopy==='function');
 await keyboard(page,linkCopy);
 assert.match(await linkStatus.textContent(),/A copy is in progress/);
 assert.equal(await page.evaluate(code=>window.copyWrites.length===1&&window.copyWrites[0]===code,code),true);
 await page.evaluate(()=>window.settleCopy());
 await codeStatus.getByText('Sign-in code copied.',{exact:false}).waitFor();
 assert.equal(await linkStatus.textContent(),'','sibling waiting feedback must end when the one copy settles');
 assert.equal(await linkCopy.evaluate(el=>el===document.activeElement),true);
 await keyboard(page,linkCopy);
 await page.waitForFunction(()=>window.copyWrites.length===2);
 assert.equal(await page.evaluate(link=>window.copyWrites[1]===link,link),true);
 await page.evaluate(()=>window.settleCopy());
 await linkStatus.getByText('Member link copied.',{exact:false}).waitFor();
 assert.equal(await codeStatus.textContent(),'');
 for(const status of [codeStatus,linkStatus]){
  const message=await status.textContent();assert.ok(!message.includes(code)&&!message.includes(link),'feedback does not contain copied data');
 }
 assert.deepEqual(JSON.parse(fixture('stats')),state);
 assert.equal(e.responses.length,posts);assert.deepEqual(requests,[]);
});

for (const width of [320,1280]) test('Member copy denial distinguishes untouched pointer focus from newer focus at '+width+'px',{timeout:45000},async t=>{
 const e=await environment(t,width,'light',true),{page,origin,context,fixture}=e;
 await context.grantPermissions(['clipboard-read','clipboard-write'],{origin});
 const path=await add(e);await page.goto(origin+path+'/code');
 await keyboard(page,page.getByRole('button',{name:'Issue sign-in code',exact:true}));
 const codeField=page.getByLabel('New sign-in code',{exact:true}),linkField=page.getByLabel('My access link',{exact:true});
 const code=await codeField.inputValue(),link=await linkField.inputValue();
 await page.waitForLoadState('load');
 const state=JSON.parse(fixture('stats')),posts=e.responses.length,requests=[];
 page.on('request',request=>requests.push(request.url()));
 const codeCopy=page.getByRole('button',{name:'Copy sign-in code',exact:true}),codeStatus=page.locator('[data-member-copy=code] [role=status]');
 await page.evaluate(()=>{
  window.copyWrites=[];
  Object.defineProperty(navigator.clipboard,'writeText',{configurable:true,value:value=>{
   window.copyWrites.push(value);return new Promise((resolve,reject)=>window.denyCopy=()=>reject(new DOMException('Denied','NotAllowedError')));
  }});
  // Exercise a real pointer activation that does not move native button focus.
  document.querySelector('[data-member-copy=code] button').addEventListener('mousedown',event=>event.preventDefault());
  document.activeElement.blur();
 });
 await codeCopy.click();
 await page.waitForFunction(()=>window.copyWrites.length===1);
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
 await page.evaluate(()=>window.denyCopy());
 await codeStatus.getByText('Code selected.',{exact:false}).waitFor();
 assert.equal(await codeField.evaluate(el=>el===document.activeElement&&el.selectionStart===0&&el.selectionEnd===el.value.length),true);
 await codeField.evaluate(el=>el.blur());
 await codeCopy.click();
 await page.waitForFunction(()=>window.copyWrites.length===2);
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
 await linkField.focus();
 await linkField.evaluate(el=>el.blur());
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true);
 await page.evaluate(()=>window.denyCopy());
 await page.waitForFunction(()=>document.querySelector('[data-member-copy=code] [role=status]').textContent!=='Copying…');
 assert.equal(await page.evaluate(()=>document.activeElement===document.body),true,'late denial must not displace newer user focus');
 assert.match(await codeStatus.textContent(),/Could not copy automatically/);
 assert.equal(await page.evaluate(code=>window.copyWrites.every(value=>value===code),code),true);
 const message=await codeStatus.textContent();assert.ok(!message.includes(code)&&!message.includes(link));
 assert.deepEqual(JSON.parse(fixture('stats')),state);
 assert.equal(e.responses.length,posts);assert.deepEqual(requests,[]);
});


test('Private pages distinguish saved and published revisions and exact duplicate PDF and member choices',{timeout:60000},async t=>{
 const e=await environment(t,320,'dark',false),{page,origin,fixture,context}=e;
 const first=await add(e,'Same member'),second=await add(e,'Same member');
 const firstId=Number(first.split('/').at(-1)),secondId=Number(second.split('/').at(-1));
 fixture('duplicate-pdf');
 const index='/services/10/paid-access/private-pages';
 await page.goto(origin+index);
 const saved=page.getByRole('region',{name:'Saved pages'});
 const card=saved.getByRole('listitem').filter({hasText:'Page #100'});
 assert.match(await card.innerText(),/Saved draft revision 2/);
 assert.match(await card.innerText(),/Published revision 1.*Published drawing lesson/s);
 assert.match(await card.innerText(),/Draft changes are not published/);
 const before=JSON.parse(fixture('stats'));
 const newForm=page.locator('form').filter({has:page.getByRole('heading',{name:'Create a private page'})});
 await newForm.getByLabel('Title',{exact:true}).fill('UNPUBLISHED PRIVATE DRAFT');
 await newForm.getByLabel('Page text',{exact:true}).fill('Disposable duplicate title.');
 const pdf=newForm.getByLabel('Private PDF (optional)');
 assert.ok((await pdf.boundingBox()).height>=44);
 assert.ok((await pdf.locator('option').allTextContents()).includes('PDF #101 · Standalone practice guide'));
 assert.ok((await pdf.locator('option').allTextContents()).includes('PDF #102 · Standalone practice guide'));
 await pdf.selectOption({label:'PDF #102 · Standalone practice guide'});
 assert.deepEqual(JSON.parse(fixture('stats')),before);
 await keyboard(page,newForm.getByRole('button',{name:'Save draft',exact:true}));
 await page.waitForURL(new RegExp(index+'/[0-9]+$'));
 const newPath=new URL(page.url()).pathname;
 const newId=Number(newPath.split('/').at(-1));
 assert.notEqual(newId,100);
 assert.equal(await page.getByLabel('Private PDF (optional)').inputValue(),'102');
 await page.getByRole('link',{name:'All private pages'}).press('Enter');
 await page.waitForURL(origin+index);
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await capture(e,'private-page-list-exact-identities');
 assert.equal(await saved.getByRole('link',{name:'Page #'+newId+' · UNPUBLISHED PRIVATE DRAFT',exact:true}).getAttribute('href'),newPath);
 await keyboard(page,saved.getByRole('link',{name:'Page #100 · UNPUBLISHED PRIVATE DRAFT',exact:true}));
 await page.waitForURL(origin+index+'/100');
 const publication=page.getByRole('region',{name:'Publication',exact:true});
 assert.match(await publication.innerText(),/Published revision 1.*Published drawing lesson/s);
 assert.match(await publication.innerText(),/PDF #100 · Lesson worksheet/);
 assert.match(await publication.innerText(),/Draft changes are not published/);
 const access=page.getByRole('region',{name:'Access to this publication'});
 const member=access.getByLabel('Member',{exact:true});
 assert.deepEqual(await member.locator('option').allTextContents(),['Choose a member','Member #'+firstId+' · Same member','Member #'+secondId+' · Same member']);
 assert.ok((await member.boundingBox()).height>=44);
 await member.selectOption({label:'Member #'+secondId+' · Same member'});
 await access.getByLabel('Access duration',{exact:true}).selectOption('7');
 const startGrant=JSON.parse(fixture('stats'));
 await keyboard(page,access.getByRole('button',{name:'Give page access',exact:true}));
 await access.getByText('Member #'+secondId,{exact:true}).waitFor();
 const granted=JSON.parse(fixture('stats'));
 assert.equal(granted.pages.length,startGrant.pages.length+1);
 assert.equal(Number(granted.pages[0].member_id),secondId);
 assert.equal(Number(granted.pages[0].page_id),100);
 assert.equal(Number(granted.pages[0].generation),1);
 assert.equal(granted.pdfs.length,startGrant.pdfs.length);
 assert.equal(await access.getByText('Member #'+firstId,{exact:true}).count(),0);
 const remove=access.locator('summary').filter({hasText:'Remove page access'});
 assert.match(await remove.getAttribute('aria-label'),new RegExp('member #'+secondId,'i'));
 await keyboard(page,remove);
 assert.match(await remove.locator('..').innerText(),new RegExp('Page #100.*Member #'+secondId,'s'));
 assert.deepEqual(JSON.parse(fixture('stats')),granted,'reading exact removal review does not post');
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await capture(e,'private-page-exact-identities');
 const denied=await context.request.get(origin+index.replace('/10/','/11/')+'/100');
 assert.equal(denied.status(),404);
 assert.doesNotMatch(await denied.text(),/Published drawing lesson|Same member|Standalone practice guide/);
});

for(const theme of ['light','dark'])test('Native member access and removal review keep exact consent readable at enlarged text '+theme,async t=>{
 const e=await environment(t,320,theme,false),{page,origin,fixture,responses,context}=e;
 const memberName='Professional workshop member';
 const path=await add(e,memberName);
 const before=JSON.parse(fixture('stats')),start=responses.length;
 await choose(e,path);
 assert.equal(responses.length,start+1);assert.deepEqual(JSON.parse(fixture('stats')),before);
 const rows=page.locator('.pm-list .pm-row');
 assert.deepEqual(await rows.getByRole('heading').allTextContents(),['Published drawing lesson','Standalone practice guide']);
 assert.equal(await rows.getByText('Add access',{exact:true}).count(),2);
 assert.equal(await rows.getByText('Until removed',{exact:true}).count(),2);
 assert.match(await rows.first().innerText(),/Private page · Publication 1 · Saved revision 1[\s\S]*Includes PDF: Lesson worksheet/);
 assert.doesNotMatch(await page.locator('main').innerText(),/UNPUBLISHED PRIVATE DRAFT|PRIVATE DRAFT MUST STAY PRIVATE/);
 const problems=[];
 const inspect=async stage=>{
  const fingerprint=page.locator('input[name="fingerprint"]'),operation=page.locator('input[name="operation"]');
  const prior=[await fingerprint.inputValue(),await operation.inputValue()];
  for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[320,100],[390,100],[1440,100]]){
   await page.setViewportSize({width,height:950});
   await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await page.locator('.paid-member-workspace').evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent?.getClientRects().length||parent.closest('[hidden],script,style,option,nav,code'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
      const edge=(parent.closest('.pm-row,.pm-panel,button,a')||root).getBoundingClientRect();
      if(rects.some(r=>r.left<edge.left-1||r.right>edge.right+1))outside.push(m[0]);
     }
    }
    for(const control of root.querySelectorAll('form :is(button,input:not([type=hidden]),a)')){
     if(!control.getClientRects().length)continue;
     const r=control.getBoundingClientRect(),edge=(control.closest('.pm-panel')||root).getBoundingClientRect();
     if(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1)outside.push(control.tagName);
    }
    const panel=root.querySelector('.pm-panel'),row=root.querySelector('.pm-row'),label=root.querySelector('.pm-check');
    return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,
     panelPadding:parseFloat(getComputedStyle(panel).paddingInlineStart),
     rowPadding:row&&parseFloat(getComputedStyle(row).paddingInlineStart),
     labelSize:parseFloat(getComputedStyle(label).fontSize),
     labelGap:parseFloat(getComputedStyle(label).gap),
     checkboxMargin:parseFloat(getComputedStyle(label.querySelector('input')).marginInlineEnd),
     checkboxWidth:label.querySelector('input').getBoundingClientRect().width};
   });
   if(report.words.length||report.outside.length||report.overflow>1)problems.push({stage,width,scale,...report});
   assert.equal(report.labelSize,scale===200?32:16);
   assert.ok(report.checkboxWidth===(scale===200?40:20));
   if(scale===100){
    assert.equal(report.panelPadding,width<=450?16:20);
    if(stage==='review')assert.equal(report.rowPadding,16);
    assert.ok(Math.abs(report.labelGap-2.4)<.1);
    assert.ok(Math.abs(report.checkboxMargin-9.6)<.1);
   }
   assert.deepEqual([await fingerprint.inputValue(),await operation.inputValue()],prior);
  }
 };
 await inspect('review');
 await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 const reviewConsent=page.getByRole('checkbox',{name:'I confirm these access changes for '+memberName+'.',exact:true});
 assert.equal(await reviewConsent.isChecked(),false);
 await keyboard(page,page.getByRole('button',{name:'Confirm access changes',exact:true}));
 assert.equal(await reviewConsent.evaluate(el=>el===document.activeElement&&!el.validity.valid),true);
 assert.equal(responses.length,start+1);assert.deepEqual(JSON.parse(fixture('stats')),before);
 await page.goto(origin+path+'/remove');
 await page.getByRole('heading',{name:'Review member removal',exact:true}).waitFor();
 assert.match(await page.locator('.pm-panel').innerText(),/Removing Professional workshop member stops their sign-in code and denies protected pages and PDFs, including in an existing member session\./);
 assert.match(await page.locator('.pm-panel').innerText(),/There is no restore-member action\./);
 await inspect('remove');
 await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 const removeConsent=page.getByRole('checkbox',{name:'I confirm removing this member’s access.',exact:true});
 assert.equal(await removeConsent.isChecked(),false);
 await keyboard(page,page.getByRole('button',{name:'Remove member',exact:true}));
 assert.equal(await removeConsent.evaluate(el=>el===document.activeElement&&!el.validity.valid),true);
 await keyboard(page,page.getByRole('link',{name:'Cancel',exact:true}));
 await page.waitForURL(origin+path);
 assert.equal(responses.length,start+1);assert.deepEqual(JSON.parse(fixture('stats')),before);
 for(const route of ['/access','/remove']){
  const foreign=await context.request.get(origin+path.replace('/services/10/','/services/11/')+route);
  assert.equal(foreign.status(),404);
  assert.doesNotMatch(await foreign.text(),/Professional workshop member|Published drawing lesson/);
 }
 assert.deepEqual(JSON.parse(fixture('stats')),before);
 assert.deepEqual(problems,[]);
});

for (const theme of ['light','dark']) test('Native member downloads keep exact grant identities readable at enlarged text '+theme,{timeout:45000},async t=>{
    const e=await environment(t,320,theme,false),{page,origin,fixture,context}=e;
    const first=await add(e),second=await add(e);
    const firstId=first.split('/').at(-1),secondId=second.split('/').at(-1);
    // Seed one explicitly reviewed disposable grant before the read-only geometry audit.
    await choose(e,first,['pdf:101']);await confirm(e);fixture('duplicate-pdf');
    const baseline=JSON.parse(fixture('stats')),postCount=e.responses.length;
    const path='/services/10/paid-access/member-downloads';
    await page.goto(origin+path);await page.waitForLoadState('load');
    await page.getByRole('heading',{name:'Member downloads',exact:true}).waitFor();
    const form=page.getByRole('region',{name:'Give download access',exact:true});
    const member=form.getByLabel('Member',{exact:true}),pdf=form.getByLabel('Download',{exact:true}),duration=form.getByLabel('Access duration',{exact:true});
    const memberOptions=await member.locator('option').allTextContents(),pdfOptions=await pdf.locator('option').allTextContents();
    assert.deepEqual(memberOptions,['Choose a member','Member #'+secondId+' · Maya <member>','Member #'+firstId+' · Maya <member>']);
    assert.ok(pdfOptions.includes('PDF #101 · Standalone practice guide'));
    assert.ok(pdfOptions.includes('PDF #102 · Standalone practice guide'));
    assert.deepEqual(await duration.locator('option').allTextContents(),['Until removed','7 days','30 days']);
    await member.focus();await page.keyboard.press('Home');await page.keyboard.press('ArrowDown');await page.keyboard.press('ArrowDown');
    assert.equal(await member.inputValue(),firstId,'native keyboard retains the chosen exact member number');
    await pdf.selectOption('102');await duration.selectOption('0');
    const verify=async()=>{
        for(const [width,scale] of [[320,200],[390,200],[768,200],[1024,200],[1280,200],[320,100],[390,100],[768,100],[1280,100]]){
            await page.setViewportSize({width,height:950});
            await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
            const measure=await page.evaluate(()=>{
                const root=document.querySelector('.site-workspace');
                const words=[],cards=[...root.querySelectorAll('.card-body')];
                for(const card of cards){
                    const bounds=card.getBoundingClientRect(),walker=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
                    while(walker.nextNode()){
                        const node=walker.currentNode,el=node.parentElement;
                        if(!el?.getClientRects().length||el.closest('script,style,.visually-hidden,option,textarea')||
                            (el.closest('details:not([open])')&&!el.closest('summary')))continue;
                        for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                            const range=document.createRange();
                            range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                            const rects=[...range.getClientRects()];
                            if(new Set(rects.map(r=>Math.round(r.top))).size>1||rects.some(r=>r.left<bounds.left-1||r.right>bounds.right+1))words.push(match[0]);
                        }
                    }
                }
                const selects=[...root.querySelectorAll('#grant-download-member,#grant-download-file,#grant-download-days')].map(el=>{
                    const style=getComputedStyle(el),canvas=document.createElement('canvas'),ctx=canvas.getContext('2d');
                    ctx.font=style.font;
                    const text=el.selectedOptions[0].text,identity=text.split(' · ')[0];
                    return {text,identity,available:el.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight),
                        full:ctx.measureText(text).width,minimum:ctx.measureText(identity).width,
                        arrow:parseFloat(style.backgroundSize),reserve:parseFloat(style.paddingRight),
                        font:parseFloat(style.fontSize),height:el.getBoundingClientRect().height};
                });
                const setup=[...root.querySelectorAll('h2')].filter(el=>['Add a member','Add a private PDF'].includes(el.innerText)).map(el=>el.closest('.card-body').getBoundingClientRect());
                const grantCard=root.querySelector('#grant-download-heading').closest('form');
                return{words,selects,scroll:document.documentElement.scrollWidth,
                    setupStacked:setup[1].top>=setup[0].bottom-1,
                    padding:parseFloat(getComputedStyle(grantCard).paddingInlineStart),
                    sheet:!!document.querySelector('link[href="/assets/member-downloads.css?v=1"]')?.sheet};
            });
            const label=theme+' '+width+'/'+scale;
            // The full label in the native popup is never shortened, and the
            // selected identity prefix/duration must fit before the arrow.
            assert.ok(measure.scroll<=width,label+' page fits');
            assert.equal(measure.selects.length,3);
            for(const select of measure.selects){
                assert.ok(select.available>=select.minimum,label+' '+select.identity+' fits before arrow: '+select.available+'/'+select.minimum);
                assert.ok(select.reserve>=select.arrow,label+' chooser arrow has reserved space');
                assert.equal(select.font,scale===200?32:16,label+' full typography');
                assert.ok(select.height>=44,label+' native target');
                if(scale===100&&width>=390)assert.ok(select.available>=select.full,label+' full synthetic labels fit when space permits');
            }
            assert.deepEqual(measure.words,[],label+' ordinary card words fit intact');
            assert.equal(measure.setupStacked,width<992||(scale===200&&width===1024),label+' setup cards stack only at constrained width');
            if(scale===100)assert.ok(Math.abs(measure.padding-(width<=430?17.6:22.4))<.15,label+' normal card spacing');
            assert.ok(measure.sheet,label+' real local stylesheet');
            assert.equal(await member.inputValue(),firstId);
            assert.equal(await pdf.inputValue(),'102');
            assert.equal(await duration.inputValue(),'0');
            assert.deepEqual(await member.locator('option').allTextContents(),memberOptions);
            assert.deepEqual(await pdf.locator('option').allTextContents(),pdfOptions);
        }
    };
    await verify();
    const grants=page.getByRole('region',{name:'Download access',exact:true});
    assert.ok(await grants.getByText('PDF #101',{exact:true}).isVisible());
    assert.ok(await grants.getByText('Member #'+firstId,{exact:true}).isVisible());
    assert.ok(await grants.getByText('Until removed',{exact:false}).isVisible());
    assert.deepEqual(JSON.parse(fixture('stats')),baseline);
    assert.equal(e.responses.length,postCount,'choosing exact native values and resizing never submits a grant');
    const link=page.getByRole('link',{name:'Review saved access for Maya <member>, member #'+firstId,exact:true});
    assert.equal(await link.getAttribute('href'),first);
    await keyboard(page,link);await page.waitForURL(origin+first);
    assert.ok(await page.getByRole('region',{name:'Standalone PDFs',exact:true}).getByText('Standalone practice guide',{exact:true}).isVisible());
    const denied=await context.request.get(origin+path.replace('/services/10/','/services/11/'));
    assert.equal(denied.status(),404);assert.doesNotMatch(await denied.text(),/Maya|Standalone practice guide/);
    assert.deepEqual(JSON.parse(fixture('stats')),baseline);assert.equal(e.responses.length,postCount);
});
for(const js of [false,true]) test('Signed-in member resource cards keep full-size titles intact at doubled text (JS '+js+')',{timeout:45000},async t=>{
    const e=await environment(t,320,js?'dark':'light',js),{page,origin,fixture}=e;
    const path=await add(e);
    await page.goto(origin+path+'/access');
    for(const [key,days] of [['page:100:1','7'],['pdf:101','30']]){
        await page.locator('input[name="picked[]"][value="'+key+'"]').check();
        await page.locator('select[name="rows['+key+'][days]"]').selectOption(days);
    }
    await keyboard(page,page.getByRole('button',{name:'Review changes',exact:true}));
    await page.getByRole('heading',{name:'Review access changes',exact:true}).waitFor();
    await confirm(e);
    await page.goto(origin+path+'/code');
    await keyboard(page,page.getByRole('button',{name:'Issue sign-in code',exact:true}));
    const code=await page.getByLabel('New sign-in code',{exact:true}).inputValue();
    const portal=await page.getByLabel('My access link',{exact:true}).inputValue();
    const visitorContext=await e.fresh(),visitor=await visitorContext.newPage(),requests=[];
    visitor.on('request',req=>requests.push({method:req.method(),url:req.url()}));
    await visitor.goto(portal);
    await visitor.getByLabel('Sign-in code',{exact:true}).fill(code);
    await keyboard(visitor,visitor.getByRole('button',{name:'Sign in',exact:true}));
    const link=visitor.getByRole('link',{name:'Published drawing lesson',exact:true});
    await link.waitFor();
    const before=JSON.parse(fixture('stats'));
    const titles=()=>visitor.locator('.member-list a').evaluateAll(links=>links.map(a=>[a.textContent.trim(),a.getAttribute('href')]));
    const expiry=()=>visitor.locator('.member-list .member-quiet').allTextContents();
    const original=await titles(),dates=await expiry();
    assert.equal(original.length,2);
    assert.equal(dates.length,2);assert.ok(dates.every(date=>/^Available until .* UTC$/.test(date)));
    const failures=[];
    const measure=async label=>{
        // The POST redirect can expose the library before its local stylesheet has sized the guide.
        await capture({...e,page:visitor,width:visitor.viewportSize().width},'visitor-resources-'+label);
        for(const scale of [1,2])for(const width of [320,390,768,1440]){
            await visitor.setViewportSize({width,height:950});
            await visitor.evaluate(scale=>document.documentElement.style.fontSize=scale*100+'%',scale);
            const result=await visitor.locator('.member-shell').evaluate(root=>{
                const nodes=[...root.querySelectorAll('.member-card,.member-action-bar,.member-crumb')];
                let count=0;
                const broken=[],clipped=[];
                for(const element of nodes){
                    const walker=document.createTreeWalker(element,NodeFilter.SHOW_TEXT);
                    let node;
                    while(node=walker.nextNode()){
                        const parent=node.parentElement;
                        if(!parent.getClientRects().length||getComputedStyle(parent).visibility==='hidden'||parent.closest('script,style'))continue;
                        for(const word of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                            const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
                            const boxes=[...range.getClientRects()];if(!boxes.length)continue;count++;
                            if(new Set(boxes.map(box=>Math.round(box.y))).size>1)broken.push(word[0]);
                        }
                    }
                    for(const control of element.querySelectorAll('a,button'))if(control.getClientRects().length){
                        const box=control.getBoundingClientRect();
                        if(box.left<-1||box.right>innerWidth+1)clipped.push(control.textContent.slice(0,35));
                    }
                }
                const resourceCards=[...root.querySelectorAll(':scope > section.member-card')];
                return {count,broken,clipped,width:document.documentElement.scrollWidth,
                    font:parseFloat(getComputedStyle(root).fontSize),
                    padding:resourceCards.map(card=>parseFloat(getComputedStyle(card).paddingInlineStart)),
                    linkFont:resourceCards[0]?parseFloat(getComputedStyle(resourceCards[0].querySelector('a')).fontSize):null};
            });
            const labelAt=label+' '+width+'px at '+scale*100+'%';
            assert.ok(result.count>=9,labelAt);
            if(result.broken.length)failures.push([labelAt,result.broken]);
            assert.deepEqual(result.clipped,[],labelAt);
            assert.equal(result.width,width,labelAt);
            assert.equal(result.font,16*scale,labelAt);
            if(label==='library'){
                assert.equal(result.linkFont,16*scale,labelAt);
                assert.deepEqual(await titles(),original);
                assert.deepEqual(await expiry(),dates);
                if(!result.broken.length&&width===320&&scale===2)assert.deepEqual(result.padding,[16,16],labelAt);
                if(width===320&&scale===1)assert.deepEqual(result.padding,[20,20],labelAt);
            }
        }
    };
    await measure('library');
    assert.ok(!(await visitor.content()).includes(code),'raw test code absent after sign-in');
    await keyboard(visitor,link);
    await visitor.getByRole('heading',{name:'Published drawing lesson',exact:true}).waitFor();
    assert.match(await visitor.locator('main').innerText(),/PRIVATE CURRENT LESSON/);
    assert.doesNotMatch(await visitor.locator('main').innerText(),/PRIVATE DRAFT MUST STAY PRIVATE/);
    await measure('private-page');
    assert.deepEqual(failures,[]);
    assert.deepEqual(JSON.parse(fixture('stats')),before);
    assert.equal(requests.filter(r=>r.method==='POST').length,1);
    assert.ok(requests.every(r=>new URL(r.url).origin===origin));
});


for(const [width,scale,theme,js] of [[320,'200%','dark',false],[390,'200%','light',true],[320,'100%','light',true],[390,'100%','dark',true],[1200,'100%','light',false],[768,'200%','dark',true],[1200,'200%','light',false]])test('Private member entry and library keep art clear of ordinary text at '+width+'px '+scale,{timeout:45000},async t=>{
 const e=await environment(t,width,theme,js),{page,origin,fixture}=e;
 const path=await add(e);await choose(e,path);await confirm(e);
 await page.goto(origin+path+'/code');
 await keyboard(page,page.getByRole('button',{name:'Issue sign-in code',exact:true}));
 const code=await page.getByLabel('New sign-in code',{exact:true}).inputValue(),portal=await page.getByLabel('My access link',{exact:true}).inputValue();
 const visitorContext=await e.fresh(),visitor=await visitorContext.newPage(),requests=[];
 visitor.on('request',r=>requests.push({method:r.method(),url:r.url()}));
 await visitor.goto(portal);
 const intro=visitor.locator('.member-intro');
 const check=async()=>{
  await visitor.evaluate(scale=>document.documentElement.style.fontSize=scale,scale);
  await visitor.evaluate(()=>document.fonts.ready);
  await intro.locator('img').evaluate(img=>img.decode());
  const result=await intro.evaluate(root=>{
   const copy=root.querySelector('.member-intro-copy'),image=root.querySelector('.member-guide'),bounds=root.getBoundingClientRect(),art=image.getBoundingClientRect(),style=getComputedStyle(root);
   const contentWidth=root.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight);
   const fragments=[],overlaps=[];
   const canvas=document.createElement('canvas');canvas.width=image.naturalWidth;canvas.height=image.naturalHeight;const ctx=canvas.getContext('2d');ctx.drawImage(image,0,0);
   const pixels=ctx.getImageData(0,0,canvas.width,canvas.height).data;
   const opaqueOverlap=rect=>{
    const left=Math.max(rect.left,art.left),right=Math.min(rect.right,art.right),top=Math.max(rect.top,art.top),bottom=Math.min(rect.bottom,art.bottom);
    if(left>=right||top>=bottom)return false;
    for(let y=Math.ceil(top);y<bottom;y+=2)for(let x=Math.ceil(left);x<right;x+=2){
     const px=Math.floor((x-art.left)*canvas.width/art.width),py=Math.floor((y-art.top)*canvas.height/art.height);
     if(pixels[(py*canvas.width+px)*4+3]>100)return true;
    }
    return false;
   };
   for(const element of copy.children){
    const node=element.firstChild;
    for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
     const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
     const rects=[...range.getClientRects()],wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
     if(rects.length>1&&wordWidth<=contentWidth)fragments.push({word:word[0],rectCount:rects.length,wordWidth,contentWidth});
     if(rects.some(opaqueOverlap))overlaps.push(word[0]);
    }
   }
   return {fragments,overlaps,copyWidth:copy.clientWidth,contentWidth,headingFont:getComputedStyle(copy.querySelector('h1')).fontSize,artPosition:getComputedStyle(image).position,artWidth:art.width,copyBottom:copy.getBoundingClientRect().bottom,artTop:art.top,card:[bounds.left,bounds.right],viewport:innerWidth};
  });
  assert.deepEqual(result.fragments,[],'Ordinary member heading/guidance must not fragment: '+JSON.stringify(result));
  assert.deepEqual(result.overlaps,[],'Opaque illustration must not cover ordinary member guidance: '+JSON.stringify(result));
  if(scale==='200%'&&width<1200){
   assert.equal(result.artPosition,'relative');
   assert.ok(result.artTop>=result.copyBottom,'Constrained illustration occupies its own row: '+JSON.stringify(result));
  }else{
   assert.equal(result.artPosition,width===320?'absolute':'relative');
   assert.ok(result.artTop<result.copyBottom,'Ordinary layout retains its original illustration placement: '+JSON.stringify(result));
  }
  assert.equal(result.headingFont, width<=620
   ?(scale==='200%'?'57.6px':Math.min(41.6,Math.max(28.8,width*.09))+'px')
   :(scale==='200%'?'64px':'52.8px'));
  assert.ok(await visitor.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 };
 assert.doesNotMatch(await visitor.locator('main').innerText(),/Published drawing lesson|Standalone practice guide|PRIVATE CURRENT LESSON/);
 assert.equal(await visitor.getByRole('heading',{name:'My access',exact:true}).count(),1);
 await check();
 const codeField=visitor.getByLabel('Sign-in code',{exact:true});
 assert.equal(await codeField.getAttribute('type'),'password');
 if(js){
  await codeField.fill('synthetic-code-check');
  const toggle=visitor.getByRole('button',{name:'Show code',exact:true});
  await keyboard(visitor,toggle);assert.equal(await codeField.getAttribute('type'),'text');
  await keyboard(visitor,visitor.getByRole('button',{name:'Hide code',exact:true}));assert.equal(await codeField.getAttribute('type'),'password');
 }
 await codeField.fill(code);
 const before=(await visitorContext.cookies()).find(c=>c.name==='PHPSESSID').value;
 await keyboard(visitor,visitor.getByRole('button',{name:'Sign in',exact:true}));
 const privatePage=visitor.getByRole('link',{name:'Published drawing lesson',exact:true});await privatePage.waitFor();
 assert.notEqual((await visitorContext.cookies()).find(c=>c.name==='PHPSESSID').value,before);
 assert.ok(!await visitor.locator('main').innerText().then(text=>text.includes(code)));
 await check();
 assert.deepEqual(requests.filter(r=>r.method==='POST').map(r=>new URL(r.url).pathname),[new URL(portal).pathname]);
 assert.ok(requests.every(r=>new URL(r.url).origin===origin));
 const anonymous=await e.fresh();
 assert.equal((await anonymous.request.get(origin+new URL(portal).pathname+'/pages/100')).status(),404);
 assert.doesNotMatch(await visitor.locator('main').innerText(),/PRIVATE DRAFT MUST STAY PRIVATE/);
});

for(const theme of ['light','dark'])test('Failed member request recovery keeps the exact operation readable without retry '+theme,{timeout:90000},async t=>{
    for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
        for(const stage of ['create','code']){
            const e=await environment(t,width,theme,false),{page,origin,fixture,responses,context}=e;
            const name='Professional workshop member';
            let path=base,original;
            if(stage==='create'){
                await page.goto(origin+base);
                await page.getByLabel('Member name',{exact:true}).fill(name);
                original=await formData(page,'form[action$="/members"][method="post"]');
            }else{
                path=await add(e,name);
                await page.goto(origin+path+'/code');
                original=await formData(page,'form[action$="/code"]');
            }
            const before=JSON.parse(fixture('stats')),start=responses.length;
            fixture('fail-audit');
            await page.getByRole('button',{name:stage==='create'?'Add member':'Issue sign-in code',exact:true}).press('Enter');
            const retry=page.getByRole('button',{name:'Retry the same request',exact:true});
            await retry.waitFor();
            assert.equal(responses.at(-1).status,503);
            assert.equal(responses.length,start+1);
            assert.deepEqual(JSON.parse(fixture('stats')),before);
            const retained=await formData(page,'.pm-panel form');
            assert.equal(retained.operation,original.operation);
            assert.equal(retained.action,original.action);
            assert.equal(await retry.locator('..').getAttribute('action'),path+(stage==='code'?'/code':''));
            if(stage==='create'){
                assert.equal(retained.name,name);
                assert.equal(await page.getByText('Retained member name: '+name,{exact:true}).count(),1);
            }
            assert.equal(await page.getByLabel('New sign-in code',{exact:true}).count(),0);
            assert.doesNotMatch(await page.locator('main').innerText(),/PRIVATE SYNTHETIC ERROR|[a-f0-9]{64}/);
            await page.evaluate(scale=>document.documentElement.style.fontSize=scale*100+'%',scale);
            const issues=await page.locator('.paid-member-workspace').evaluate(root=>{
                const issues=[];
                const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
                let node;
                while((node=walker.nextNode())){
                    const el=node.parentElement;
                    if(!el?.getClientRects().length||el.closest('[hidden],script,style,option,.visually-hidden,nav'))continue;
                    const edge=(el.closest('.pm-panel,button,a')||root).getBoundingClientRect();
                    for(const word of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();
                        range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
                        const rects=[...range.getClientRects()].filter(rect=>rect.width&&rect.height);
                        if(new Set(rects.map(rect=>Math.round(rect.y))).size>1||rects.some(rect=>rect.left<edge.left-1||rect.right>edge.right+1))
                            issues.push(word[0]);
                    }
                }
                for(const el of root.querySelectorAll('.pm-panel button,.pm-panel a')){
                    const rect=el.getBoundingClientRect(),edge=el.closest('.pm-panel').getBoundingClientRect();
                    if(rect.width&&(rect.left<edge.left-1||rect.right>edge.right+1||rect.right>innerWidth+1))
                        issues.push(el.textContent.trim());
                }
                if(document.documentElement.scrollWidth>innerWidth)issues.push('document overflow');
                return issues;
            });
            assert.deepEqual(issues,[],width+'px / '+scale+' / '+stage);
            const current=page.getByRole('link',{name:'Check current state in a new tab'});
            assert.equal(await current.getAttribute('href'),path);
            assert.equal(await current.getAttribute('target'),'_blank');
            assert.equal(await current.getAttribute('rel'),'noopener');
            if(width===320&&scale===2){
                await current.focus();
                assert.ok(await current.evaluate(el=>el===document.activeElement&&el.getBoundingClientRect().height>=44));
                const popupPromise=page.waitForEvent('popup');
                await current.press('Enter');
                const popup=await popupPromise;
                await popup.waitForURL(origin+path);
                await popup.waitForLoadState('load');
                assert.equal(await popup.getByLabel('New sign-in code',{exact:true}).count(),0);
                await popup.close();
            }
            assert.equal(responses.length,start+1);
            assert.deepEqual(JSON.parse(fixture('stats')),before);
            const denied=await context.request.get(origin+path.replace('/services/10/','/services/11/'));
            assert.equal(denied.status(),404);
            assert.doesNotMatch(await denied.text(),/Professional workshop member|PRIVATE SYNTHETIC ERROR/);
        }
    }
});
