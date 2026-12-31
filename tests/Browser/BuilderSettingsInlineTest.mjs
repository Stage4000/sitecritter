import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createInterface} from 'node:readline';
import {readFileSync,existsSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL,fileURLToPath} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const origin='https://settings.example.test',path='/services/10/builder',assetRoot=new URL('../../public',import.meta.url);
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>browser?.close());
async function environment(t,{width=390,theme='light',javascript=true,fetch=true,intercept,blockFirstEnhancement=false,fontCatalog=false,fontCatalogGate,nativeRefreshDelay=0}={}){
 const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./settings-save-fixture.php',import.meta.url)),...(fontCatalog?['font-catalog']:[])]);
 const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='';child.stderr.on('data',b=>stderr+=b);const completed=once(child,'exit');assert.equal(JSON.parse((await lines.next()).value).ready,true);
 let pending=Promise.resolve();const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});pending=next.catch(()=>{});return next;};
 const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme:theme});
 if(!fetch)await context.addInitScript(()=>{window.fetch=undefined;});
 let documents=0;const posts=[],responses=[],saves=[];
 t.after(async()=>{for(const page of context.pages())await page.close();await context.unrouteAll({behavior:'wait'});await context.close();await pending;child.stdin.end();assert.equal((await completed)[0],0,stderr);});
 await context.route('**/*',async route=>{
  const req=route.request(),url=new URL(req.url());
  if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
  assert.equal(url.origin,origin);
  // Include both preload and script requests for the first document.
  if(url.pathname==='/assets/settings-save.js'&&blockFirstEnhancement&&!posts.length)return route.abort();
  if(url.pathname==='/assets/builder-google-fonts.json'&&fontCatalogGate)await fontCatalogGate;
  if(req.method()==='GET' && /^\/assets\/(?:scenes|builder-demos)\/[a-z0-9-]+\.webp$/.test(url.pathname)){
   return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
  }
  if(/^\/assets\/[a-z0-9.-]+$/.test(url.pathname)){const file=resolve(fileURLToPath(assetRoot),'.'+url.pathname);assert.ok(existsSync(file),file);return route.fulfill({contentType:url.pathname.endsWith('.js')?'text/javascript':url.pathname.endsWith('.css')?'text/css':'image/webp',body:readFileSync(file)});}
  if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
  const raw=req.postData()||'';const form=req.headers()['content-type']?.includes('multipart/form-data')?Object.fromEntries([...raw.matchAll(/name="([^"]+)"\r\n\r\n([\s\S]*?)\r\n--/g)].map(m=>[m[1],m[2]])):Object.fromEntries(new URLSearchParams(raw));
  if(req.method()==='POST')posts.push(form);else ++documents;
  const r=await fixture({method:req.method(),path:url.pathname,form,headers:{HTTP_ACCEPT:req.headers().accept||''}});responses.push(r);if(req.method()==='POST')saves.push(r);assert.deepEqual(r.state.published,['.','..']);assert.equal(JSON.stringify(r.state.session).includes('PRIVATE-SMTP'),false);
  if(req.method()==='POST'&&intercept)return intercept(route,r,form,posts.length);
  if(r.headers.Location){const destination=new URL(r.headers.Location,url);assert.equal(destination.origin,origin);return route.fulfill({status:200,headers:{refresh:`${nativeRefreshDelay}; url=${destination.href}`},body:''});}
  return route.fulfill({status:r.status,headers:r.headers,body:r.body});
 });
 const page=await context.newPage();page.setDefaultTimeout(5000);const errors=[];page.on('pageerror',e=>errors.push(e.message));t.after(()=>assert.deepEqual(errors,[]));
 await page.goto(origin+path);const tools=page.locator('.builder-tools-panel');if(!await tools.evaluate(el=>el.open))await tools.locator(':scope>summary').click();return {page,fixture,posts,responses,saves,documents:()=>documents};
}
const save=page=>page.locator('#builder-site-settings button[type=submit]').click();
const waitStatus=(page,text)=>page.waitForFunction(text=>document.getElementById('builder-settings-status').textContent.includes(text),text);
const waitForNativeSave=(page,version,requireClean=false)=>page.waitForFunction(({version,requireClean})=>{
 const form=document.getElementById('builder-site-settings');
 const savedVersion=form?.querySelector('[name=settings_version]')?.value;
 return typeof savedVersion==='string'&&savedVersion!==version&&(!requireClean||form?.dataset.unsaved==='false');
},{version,requireClean});
const deliver=(route,r)=>route.fulfill({status:r.status,headers:r.headers,body:r.body});
for(const width of [390,1440])for(const theme of ['light','dark'])test(`website settings save without reload at ${width}px ${theme}`,async t=>{
 const {page,posts,responses,documents}=await environment(t,{width,theme});await page.locator('#builder-page-filter').fill('home');const before=await page.locator('[name=settings_version]').inputValue();
 await page.getByLabel('Website name',{exact:true}).fill('  Saved website  ');await page.getByLabel('Footer text (optional)',{exact:true}).fill('Saved footer');await save(page);await waitStatus(page,'Settings saved. No unsaved');
 assert.equal(documents(),1);assert.equal(await page.locator('#builder-page-filter').inputValue(),'home');assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'Saved website');assert.notEqual(await page.locator('[name=settings_version]').inputValue(),before);assert.equal(responses.at(-1).state.events,1);assert.equal(responses.at(-1).state.audits,1);assert.equal(posts.length,1);assert.equal(await page.locator('#builder-settings-feedback').getAttribute('role'),'status');
 assert.equal(await page.locator('#builder-site-settings').getAttribute('aria-busy'),null);
 assert.equal(await page.locator('[data-settings-site-name]').textContent(),'Saved website');
 if(process.env.SETTINGS_INLINE_SCREENSHOTS){mkdirSync(process.env.SETTINGS_INLINE_SCREENSHOTS,{recursive:true});await page.locator('#builder-site-settings').screenshot({path:resolve(process.env.SETTINGS_INLINE_SCREENSHOTS,`settings-${width}-${theme}.png`)});}
 const dialogs=[];page.on('dialog',async d=>{dialogs.push(d.type());await d.dismiss();});await page.goto(origin+path);assert.deepEqual(dialogs,[]);assert.equal(documents(),2);
});

for(const outcome of ['saved','validation','conflict','unconfirmed'])test('Builder settings keyboard Save retains focus while '+outcome+' acknowledgement is pending',async t=>{
 let release;const held=new Promise(resolve=>release=resolve);t.after(()=>release());
 const {page,fixture,posts,responses}=await environment(t,{width:390,theme:'dark',intercept:async(route,r)=>{
  await held;
  return outcome==='unconfirmed'?route.abort('failed'):deliver(route,r);
 }});
 const form=page.locator('#builder-site-settings');
 const button=form.getByRole('button',{name:'Save settings',exact:true});
 const name=page.getByLabel('Website name',{exact:true});
 if(outcome==='validation'){
  await form.evaluate(el=>el.noValidate=true);
  await name.fill('');
 }else await name.fill('Keyboard saved website');
 if(outcome==='conflict')await fixture({control:'peer'});
 await button.press('Enter');
 await waitStatus(page,'Saving settings');
 assert.equal(await form.getAttribute('aria-busy'),'true');
 assert.equal(await button.isDisabled(),true,'Save is unavailable while the server acknowledges');
 assert.equal(await button.evaluate(el=>el===document.activeElement),true,'Starting Save must retain keyboard focus');
 assert.equal(await button.getAttribute('aria-disabled'),'true');
 assert.ok(await button.evaluate(el=>getComputedStyle(el).outlineStyle!=='none' && parseFloat(getComputedStyle(el).outlineWidth)>=2),'Visible keyboard focus while pending');
 await page.keyboard.press('Enter');
 await button.evaluate(el=>el.click());
 assert.equal(posts.length,1,'Repeated keyboard or programmatic activation cannot post again');
 release();
 const expected={saved:'No unsaved settings',validation:'settings edits are unsaved',conflict:'Compare before retrying',unconfirmed:'Save unconfirmed'}[outcome];
 await waitStatus(page,expected);
 await button.waitFor();
 assert.equal(await form.getAttribute('aria-busy'),null);
 assert.equal(await button.getAttribute('aria-disabled'),null);
 assert.equal(await button.isDisabled(),false);
 assert.equal(await button.evaluate(el=>el===document.activeElement),true,'Acknowledgement must not lose or steal focus');
 assert.equal(posts.length,1);
 assert.equal(responses.at(-1).status,{saved:200,validation:422,conflict:409,unconfirmed:200}[outcome]);
});

test('pending settings save blocks duplicate submission, retains newer typing and leave protection',async t=>{
 let release;const held=new Promise(r=>release=r);t.after(()=>release());
 const {page,posts}=await environment(t,{intercept:async(route,r,form,count)=>{if(count===1)await held;return deliver(route,r);}});
 await page.getByLabel('Page typography',{exact:true}).selectOption('editorial');await page.getByLabel('Website name',{exact:true}).fill('Earlier website');await save(page);await page.getByLabel('Page typography',{exact:true}).selectOption('humanist');await page.getByLabel('Website name',{exact:true}).fill('Newer website');await page.getByLabel('Website name',{exact:true}).press('Enter');assert.equal(posts.length,1);release();await waitStatus(page,'newer edits are unsaved');assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'Newer website');assert.equal(await page.getByLabel('Page typography',{exact:true}).inputValue(),'humanist');
 const compact=page.locator('.site-navigation-compact');if(await compact.isVisible()&&await compact.getAttribute('open')===null)await compact.locator('summary').click();
 const canceled=new Promise(resolve=>page.once('dialog',async d=>{assert.equal(d.type(),'beforeunload');await d.dismiss();resolve();}));await page.getByRole('link',{name:'Overview',exact:true}).filter({visible:true}).click({noWaitAfter:true});await canceled;await save(page);await waitStatus(page,'No unsaved settings');assert.equal(posts.length,2);
});

test('peer settings require visible comparison and another explicit save without overwriting a draft',async t=>{
 const {page,fixture,posts}=await environment(t);await page.getByLabel('Website name',{exact:true}).fill('My website');await fixture({control:'peer'});await save(page);await waitStatus(page,'Compare before retrying');assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'My website');assert.equal(await page.locator('#builder-settings-comparison').isVisible(),true);assert.ok((await page.locator('#builder-settings-comparison').textContent()).includes('Peer website')||(await page.locator('#builder-settings-comparison').textContent()).includes('Peer site'));assert.equal(posts.length,1);await save(page);await waitStatus(page,'No unsaved settings');assert.equal(posts.length,2);
});

test('validation retains the original revision so an intervening peer save still conflicts',async t=>{
 const {page,fixture}=await environment(t);const before=await page.locator('[name=settings_version]').inputValue();await page.locator('#builder-site-settings').evaluate(f=>f.noValidate=true);await page.getByLabel('Website name',{exact:true}).fill('');await save(page);await waitStatus(page,'settings edits are unsaved');assert.equal(await page.locator('[name=settings_version]').inputValue(),before);await fixture({control:'peer'});await page.getByLabel('Website name',{exact:true}).fill('Corrected draft');await save(page);await waitStatus(page,'Compare before retrying');
});

test('late audit failure rolls back every settings write and preserves the draft for retry',async t=>{
 const {page,fixture,responses}=await environment(t);await fixture({control:'fail-audit'});await page.getByLabel('Website name',{exact:true}).fill('Retained website');await save(page);await waitStatus(page,'Save unconfirmed');assert.equal(responses.at(-1).state.name,'Synthetic Site');assert.equal(responses.at(-1).state.events,0);assert.equal(responses.at(-1).state.audits,0);assert.equal((await page.content()).includes('PRIVATE-DB-DETAIL'),false);await fixture({control:'audit-restored'});await save(page);await waitStatus(page,'No unsaved settings');
});

test('lost acknowledgement can be explicitly retried without a duplicate event or audit',async t=>{
 const {page,responses,posts}=await environment(t,{intercept:(route,r,form,count)=>count===1?route.abort('failed'):deliver(route,r)});await page.getByLabel('Website name',{exact:true}).fill('Possibly saved');await save(page);await waitStatus(page,'Save unconfirmed');await save(page);await waitStatus(page,'No unsaved settings');assert.deepEqual(posts[0],posts[1]);assert.equal(responses.at(-1).state.events,1);assert.equal(responses.at(-1).state.audits,1);
});
for(const control of ['signed-out','changed-user','plan-revoked'])test(`${control} retains edits without acknowledging a different account or plan`,async t=>{
 const {page,fixture,posts,responses}=await environment(t);const version=await page.locator('[name=settings_version]').inputValue();await page.getByLabel('Website name',{exact:true}).fill('Retained draft');await fixture({control});await save(page);await waitStatus(page,'settings edits are unsaved');assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'Retained draft');assert.equal(await page.locator('[name=settings_version]').inputValue(),version);assert.equal(posts.length,1);assert.equal(responses.at(-1).state.events,0);
});
for(const failure of ['wrong-identity','bad-version','html'])test(`malformed ${failure} acknowledgement retains the draft and original revision`,async t=>{
 const {page,posts}=await environment(t,{intercept:(route,r)=>{
  if(failure==='html')return route.fulfill({contentType:'text/html',body:'PRIVATE-RESPONSE-DETAIL'});
  const body=JSON.parse(r.body);body.snapshot[failure==='wrong-identity'?'identity':'version']='invalid';return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(body)});
 }});const version=await page.locator('[name=settings_version]').inputValue();await page.getByLabel('Website name',{exact:true}).fill('Retained draft');await save(page);await waitStatus(page,'Save unconfirmed');assert.equal(await page.locator('[name=settings_version]').inputValue(),version);assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'Retained draft');assert.equal((await page.content()).includes('PRIVATE-RESPONSE-DETAIL'),false);assert.equal(posts.length,1);
});
for(const fallback of ['javascript','fetch'])test(`native fallback without ${fallback} still saves with scope and version`,async t=>{
 const {page,posts,documents}=await environment(t,{javascript:fallback!=='javascript',fetch:fallback!=='fetch'});const version=await page.locator('[name=settings_version]').inputValue();await page.getByLabel('Page typography',{exact:true}).selectOption('editorial');await page.getByLabel('Website name',{exact:true}).fill('Native saved');await save(page);await waitForNativeSave(page,version,true);assert.equal(posts.length,1);assert.equal(posts[0].settings_identity,'7:1:10:20');assert.match(posts[0].settings_version,/^[a-f0-9]{64}$/);assert.ok(documents()>1);assert.equal(posts[0].font_pair,'editorial');assert.equal(await page.getByLabel('Page typography',{exact:true}).inputValue(),'editorial');
});

test('credential-bearing links are redacted on validation and never echoed in a receipt or session',async t=>{
 const {page,responses}=await environment(t);await page.getByLabel('Social links',{exact:true}).fill('Safe | https://social.example.test/\nPrivate | https://u:PRIVATE-SMTP@example.test/');await save(page);await waitStatus(page,'settings edits are unsaved');assert.equal((await page.getByLabel('Social links',{exact:true}).inputValue()).includes('PRIVATE-SMTP'),false);assert.equal(JSON.stringify(responses.at(-1)).includes('PRIVATE-SMTP'),false);
});

test('CSRF rejection and form identity tampering preserve a draft without writes',async t=>{
 const {page,responses}=await environment(t);await page.getByLabel('Website name',{exact:true}).fill('Scoped draft');await page.locator('#builder-site-settings [name=_csrf]').evaluate(el=>el.value='expired');await save(page);await waitStatus(page,'settings edits are unsaved');assert.equal(responses.at(-1).status,419);await page.locator('#builder-site-settings [name=_csrf]').evaluate(el=>el.value='synthetic-browser-token');await page.locator('[name=settings_identity]').evaluate(el=>el.value='8:2:10:20');await save(page);await page.waitForFunction(()=>!document.querySelector('#builder-site-settings button[type=submit]').matches(':disabled,[aria-disabled=true]') && document.getElementById('builder-site-settings').getAttribute('aria-busy')===null);assert.equal(responses.at(-1).status,403);assert.equal(responses.at(-1).state.events,0);
});

test('simulated restored settings page ignores an earlier pending acknowledgement and preserves newer edits',async t=>{
 let release;const held=new Promise(resolve=>release=resolve);t.after(()=>release());
 const {page}=await environment(t,{intercept:async(route,r,form,count)=>{if(count===1){await held;try{return await deliver(route,r);}catch{return;}}return deliver(route,r);}});
 const version=await page.locator('[name=settings_version]').inputValue();await page.getByLabel('Website name',{exact:true}).fill('Earlier save');await save(page);
 await page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pageshow',{persisted:true})));await page.getByLabel('Website name',{exact:true}).fill('Restored newer draft');release();await page.waitForFunction(()=>!document.querySelector('#builder-site-settings button[type=submit]').matches(':disabled,[aria-disabled=true]') && document.getElementById('builder-site-settings').getAttribute('aria-busy')===null);
 assert.equal(await page.locator('[name=settings_version]').inputValue(),version);assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'Restored newer draft');await save(page);await waitStatus(page,'Compare before retrying');
});

test('inline recovery clears a native validation error and its stale accessible description after success',async t=>{
 const {page}=await environment(t,{blockFirstEnhancement:true});await page.locator('#builder-site-settings').evaluate(f=>f.noValidate=true);await page.getByLabel('Website name',{exact:true}).fill('');await save(page);await page.locator('#settings-name-error').waitFor();
 await page.waitForFunction(()=>document.getElementById('builder-site-settings').dataset.inlineActive==='true');await page.getByLabel('Website name',{exact:true}).fill('Corrected website');await save(page);await waitStatus(page,'No unsaved settings');assert.equal(await page.locator('#settings-name-error').isVisible(),false);assert.equal(await page.getByLabel('Website name',{exact:true}).getAttribute('aria-invalid'),null);assert.equal(await page.getByLabel('Website name',{exact:true}).getAttribute('aria-describedby'),null);
});

for (const [pair,family] of [['original','Arial'],['modern','system-ui'],['editorial','Georgia'],['humanist','Trebuchet MS']]) test(`Builder typography ${pair} saves and renders without publishing at 320px`,async t=>{
 const {page,fixture,posts}=await environment(t,{width:320,theme:'dark'});
 await page.getByLabel('Page typography',{exact:true}).focus();await page.getByLabel('Page typography',{exact:true}).selectOption(pair);
 await save(page);await waitStatus(page,'No unsaved settings');assert.equal(posts[0].font_pair,pair);
 const {html}=await fixture({control:'page-preview'});await page.setContent(html);
 assert.equal(await page.locator('body').getAttribute('data-builder-typography'),pair==='original'?null:pair);
 assert.ok((await page.locator('h1').first().evaluate(el=>getComputedStyle(el).fontFamily)).includes(family));
 if(pair!=='original')await page.addStyleTag({content:'html { font-size:200%; }'});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,JSON.stringify(await page.evaluate(()=>[...document.querySelectorAll('body *')].filter(el=>el.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(el=>({tag:el.tagName,cls:el.className,text:el.textContent.slice(0,45),right:el.getBoundingClientRect().right})))));
 assert.equal(await page.locator('body').evaluate(el=>getComputedStyle(el).fontFamily.includes('Georgia')),false);
 if(process.env.SETTINGS_INLINE_SCREENSHOTS){mkdirSync(process.env.SETTINGS_INLINE_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.SETTINGS_INLINE_SCREENSHOTS,`typography-${pair}-320-dark.png`),fullPage:true});}
});

test('invalid typography is rejected without changing the saved font and is recoverable inline',async t=>{
 const {page,responses,posts}=await environment(t);
 const select=page.getByLabel('Page typography',{exact:true});
 await select.evaluate(el=>el.add(new Option('Invalid injected style','url(https://font.invalid)')));
 await select.selectOption('url(https://font.invalid)');await save(page);await waitStatus(page,'settings edits are unsaved');
 assert.equal(responses.at(-1).status,422);assert.equal(responses.at(-1).state.events,0);assert.equal(await select.getAttribute('aria-invalid'),'true');
 await select.selectOption('modern');await save(page);await waitStatus(page,'No unsaved settings');assert.equal(await select.getAttribute('aria-invalid'),null);assert.equal(await select.getAttribute('aria-describedby'),'settings-font-help');assert.equal(posts.length,2);
});

test('an unknown typography acknowledgement preserves the original revision and selected draft',async t=>{
 const {page}=await environment(t,{intercept:(route,r)=>{const body=JSON.parse(r.body);body.snapshot.values.font_pair='unknown';return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(body)});}});
 const revision=await page.locator('[name=settings_version]').inputValue();await page.getByLabel('Page typography',{exact:true}).selectOption('editorial');await save(page);await waitStatus(page,'Save unconfirmed');
 assert.equal(await page.locator('[name=settings_version]').inputValue(),revision);assert.equal(await page.getByLabel('Page typography',{exact:true}).inputValue(),'editorial');
});

test('five reusable styles can save independent fonts and sizes', async t => {
 const {page,posts}=await environment(t,{width:320});
 const panel=page.locator('details').filter({has:page.getByText('Reusable text styles',{exact:true})}).last();
 await panel.locator(':scope > summary').click();
 assert.deepEqual(await panel.locator('legend').allTextContents(),['Display','Heading','Subheading','Body','Small']);
 await panel.getByLabel('Display font',{exact:true}).selectOption('georgia');
 await panel.getByLabel('Body font',{exact:true}).selectOption('system-sans');
 await panel.getByLabel('Body size',{exact:true}).selectOption('generous');
 await save(page);
 await waitStatus(page,'Settings saved. No unsaved');
 assert.equal(posts.at(-1).text_display_family,'georgia');
 assert.equal(posts.at(-1).text_body_family,'system-sans');
 assert.equal(posts.at(-1).text_body_size,'generous');
 await page.reload();
 const tools=page.locator('.builder-tools-panel');
 if(!await tools.evaluate(el=>el.open))await tools.locator(':scope>summary').click();
 await panel.locator(':scope > summary').click();
 assert.equal(await panel.getByLabel('Display font',{exact:true}).inputValue(),'georgia');
 assert.equal(await panel.getByLabel('Body font',{exact:true}).inputValue(),'system-sans');
 assert.equal(await panel.getByLabel('Body size',{exact:true}).inputValue(),'generous');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
});

test('Google Fonts catalog is lazy, keyboard accessible, and local at 320px', async t => {
 const {page,posts,responses}=await environment(t,{width:320});
 const catalog=page.locator('[data-builder-font-catalog]');
 const requests=[];
 page.on('request',req=>requests.push(req.url()));
 assert.deepEqual(requests,[]);
 await catalog.locator('summary').focus();
 await page.keyboard.press('Enter');
 const status=catalog.getByRole('status');
 await status.getByText('1–20 of 1,961 font families').waitFor();
 assert.equal(await catalog.locator('li').count(),20);
 assert.equal(requests.filter(url=>url.endsWith('/assets/builder-google-fonts.json')).length,1);
 await catalog.getByRole('button',{name:'Next 20'}).click();
 await status.getByText('21–40 of 1,961 font families').waitFor();
 const search=catalog.getByRole('searchbox');
 await page.getByLabel('Website name',{exact:true}).fill('Unsaved while browsing fonts');
 await search.fill('noto naskh arabic');
 assert.equal(await search.evaluate(el=>el.form),null);
 await search.press('Enter');
 assert.match(await page.locator('#builder-settings-status').textContent(),/Unsaved settings changes/);
 assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'Unsaved while browsing fonts');
 const link=catalog.getByRole('link',{name:'Noto Naskh Arabic specimen on Google Fonts (opens in a new tab)',exact:true});
 await link.waitFor();
 assert.equal(await link.getAttribute('href'),'https://fonts.google.com/specimen/Noto+Naskh+Arabic');
 assert.equal(await link.getAttribute('rel'),'noopener noreferrer');
 await catalog.getByLabel('Style',{exact:true}).selectOption('monospace');
 await status.getByText('No fonts match.',{exact:false}).waitFor();
 assert.equal(await catalog.locator('li').count(),0);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);
 assert.ok(requests.every(url=>new URL(url).origin===origin));
 assert.equal(posts.length,0);
 await save(page);
 await waitStatus(page,'No unsaved settings');
 assert.equal(posts.length,1);
 assert.equal(responses.at(-1).state.name,'Unsaved while browsing fonts');
});

test('Google Fonts browsing leaves the native device typography form working', async t => {
 const {page,posts}=await environment(t,{javascript:false});
 const catalog=page.locator('[data-builder-font-catalog]');
 await catalog.locator('summary').click();
 assert.equal(await catalog.getByRole('link',{name:'Browse on Google Fonts (opens in a new tab)'}).isVisible(),true);
 assert.equal(await catalog.getByRole('searchbox').count(),0);
 await page.getByLabel('Page typography').selectOption('humanist');
 await save(page);
 await page.waitForFunction(()=>document.querySelector('[name=font_pair]')?.value==='humanist');
 assert.equal(posts.at(-1).font_pair,'humanist');
});


test('one searchable catalog assigns an installed font to the active role without submitting other edits', async t => {
 let releaseCatalog;
 const fontCatalogGate = new Promise(resolve => { releaseCatalog = resolve; });
 const {page,posts,responses}=await environment(t,{width:320,fontCatalog:true,fontCatalogGate});
 const panel=page.getByText('Reusable text styles',{exact:true});
 await panel.press('Enter');
 const display=page.getByLabel('Display font',{exact:true}),body=page.getByLabel('Body font',{exact:true});
 const trigger=page.getByRole('button',{name:'Choose a Google font for Display',exact:true});
 const catalog=page.locator('[data-builder-font-catalog]');
 const search=catalog.getByRole('searchbox');
 assert.equal(await display.locator('option').count(),4);
 await page.getByLabel('Website name',{exact:true}).fill('Keep this pending edit');
 try {
  await trigger.press('Enter');
  await search.waitFor();
  assert.equal(await search.evaluate(el=>el===document.activeElement),true);
  assert.match(await catalog.getByRole('status').textContent(),/Loading font catalog/);
  await search.fill('noto naskh arabic');
  await search.press('Enter');
  assert.equal(posts.length,0);
 } finally {
  releaseCatalog();
 }
 await catalog.getByText('Not installed for use on this site').waitFor();
 assert.equal(await search.inputValue(),'noto naskh arabic');
 assert.equal(await search.evaluate(el=>el===document.activeElement),true);
 await search.fill('atkinson hyperlegible');
 await catalog.getByRole('button',{name:'Use Atkinson Hyperlegible',exact:true}).press('Enter');
 assert.equal(await trigger.evaluate(el=>el===document.activeElement),true);
 assert.equal(await display.inputValue(),'google-atkinson-hyperlegible');
 assert.equal(await display.locator('option').count(),5);
 assert.equal(await body.inputValue(),'');
 assert.equal(await body.locator('option').count(),4);
 assert.equal(posts.length,0);
 assert.equal(await page.getByLabel('Website name',{exact:true}).inputValue(),'Keep this pending edit');
 await waitStatus(page,'Unsaved settings changes');
 await save(page);
 await waitStatus(page,'Settings saved. No unsaved');
 assert.equal(posts.length,1);
 assert.equal(posts[0].text_display_family,'google-atkinson-hyperlegible');
 assert.equal(responses.at(-1).state.events,1);
 await page.reload();
 const tools=page.locator('.builder-tools-panel');
 if(!await tools.evaluate(el=>el.open))await tools.locator(':scope>summary').click();
 await panel.press('Enter');
 assert.equal(await display.inputValue(),'google-atkinson-hyperlegible');
 assert.equal(await body.inputValue(),'');
 const useBody=page.getByRole('button',{name:'Choose a Google font for Body',exact:true});
 await useBody.press('Enter');
 await search.fill('noto sans');
 await catalog.getByRole('button',{name:'Use Noto Sans',exact:true}).press('Enter');
 await save(page);
 await waitStatus(page,'settings edits are unsaved');
 assert.equal(posts.length,2);
 assert.equal(responses.at(-1).status,422);
 assert.equal(responses.at(-1).state.events,1);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('a 320px keyboard owner chooses saved Builder content language without translating the panel',async t=>{
 // Hold the real fallback redirect's blank intermediate document for a moment.
 const {page,fixture,posts}=await environment(t,{width:320,theme:'dark',javascript:false,nativeRefreshDelay:1});
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 const select=page.getByLabel('Website content language',{exact:true});
 assert.equal(await select.inputValue(),'en');
 assert.equal(await page.locator('html').getAttribute('lang'),'en');
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.ok((await select.boundingBox()).height>=44);
 const before=await page.locator('[name=settings_version]').inputValue();
 await select.press('End');
 assert.equal(await select.inputValue(),'vi');
 await page.locator('#builder-site-settings button[type=submit]').press('Enter');
 await waitForNativeSave(page,before);
 assert.equal(posts.length,1);assert.equal(posts[0].content_language,'vi');
 assert.equal(await select.inputValue(),'vi');
 assert.equal(await page.locator('html').getAttribute('lang'),'en');
 const preview=await fixture({control:'page-preview'});
 assert.match(preview.html,/<html lang="vi">/);
 assert.match(preview.html,/Preview mode/);
});

test('inline settings reject an unrecognized content language and never acknowledge an unknown language receipt',async t=>{
 const {page,fixture,responses,posts}=await environment(t,{intercept:(route,r,form,count)=>{
  if(count!==2)return deliver(route,r);
  const result=JSON.parse(r.body);result.snapshot.values.content_language='zz-malformed';
  return route.fulfill({status:200,contentType:'application/json',body:JSON.stringify(result)});
 }});
 const select=page.getByLabel('Website content language',{exact:true});
 const revision=await page.locator('[name=settings_version]').inputValue();
 await select.evaluate(el=>el.add(new Option('Not supported','zz-malformed')));
 await select.selectOption('zz-malformed');await save(page);await waitStatus(page,'settings edits are unsaved');
 assert.equal(responses.at(-1).status,422);
 assert.equal(responses.at(-1).state.events,0);
 assert.equal(await select.getAttribute('aria-invalid'),'true');
 await select.selectOption('fr-CA');await save(page);await waitStatus(page,'Save unconfirmed');
 assert.equal(await select.inputValue(),'fr-CA');
 assert.equal(await page.locator('[name=settings_version]').inputValue(),revision);
 assert.equal(posts.length,2);
 assert.match((await fixture({control:'page-preview'})).html,/<html lang="fr-CA">/);
});

test('unbound Builder still offers the private site import form',async t=>{
 const {page,posts}=await environment(t,{width:320,javascript:false});
 const upload=page.getByLabel('Upload site export',{exact:true});
 await upload.waitFor();
 assert.equal(await upload.getAttribute('type'),'file');
 const form=upload.locator('xpath=ancestor::form');
 assert.equal(await form.getAttribute('action'),'/services/10/builder/imports');
 assert.equal(await form.getAttribute('enctype'),'multipart/form-data');
 await form.getByRole('button',{name:'Queue import',exact:true}).waitFor();
 assert.equal(posts.length,0);
});

for (const width of [390,1440]) test('Keyboard focus survives a pending settings save at '+width+'px', async t=>{
 let release;const held=new Promise(resolve=>release=resolve);t.after(()=>release());
 const {page,posts,responses,documents}=await environment(t,{width,intercept:async(route,r,form,count)=>{if(count===1)await held;return deliver(route,r);}});
 const button=page.locator('#builder-site-settings button[type=submit]');
 const name=page.getByLabel('Website name',{exact:true});
 const version=page.locator('[name=settings_version]');
 const original=await version.inputValue();
 await page.evaluate(()=>{window.settingInvalid=0;document.querySelector('#builder-site-settings').addEventListener('invalid',()=>++window.settingInvalid,true);});
 await name.fill('First keyboard draft');
 await button.press('Enter');
 await page.waitForFunction(()=>document.querySelector('#builder-site-settings').getAttribute('aria-busy')==='true');
 assert.equal(await button.evaluate(el=>el===document.activeElement),true);
 assert.equal(await button.getAttribute('aria-disabled'),'true');
 assert.equal(await button.evaluate(el=>getComputedStyle(el).pointerEvents),'none');
 await page.keyboard.press('Space');
 await name.focus();
 await name.fill('');
 await name.press('Enter');
 assert.equal(await page.evaluate(()=>window.settingInvalid),0);
 await name.fill('Newer keyboard draft');
 await name.press('Enter');
 release();
 await waitStatus(page,'newer edits are unsaved');
 assert.equal(await name.evaluate(el=>el===document.activeElement),true);
 assert.equal(await name.inputValue(),'Newer keyboard draft');
 assert.equal(posts.length,1);
 assert.equal(posts[0].website_name,'First keyboard draft');
 assert.equal(responses.at(-1).state.events,1);
 assert.equal(responses.at(-1).state.audits,1);
 assert.notEqual(await version.inputValue(),original);
 assert.equal(await button.getAttribute('aria-disabled'),null);
 assert.notEqual(await button.evaluate(el=>getComputedStyle(el).pointerEvents),'none');
 await name.fill('');
 await button.press('Space');
 assert.equal(await name.evaluate(el=>el.validity.valueMissing&&el===document.activeElement),true);
 assert.equal(await page.evaluate(()=>window.settingInvalid),1);
 assert.equal(posts.length,1);
 await name.fill('Newer keyboard draft');
 await button.press('Space');
 await waitStatus(page,'No unsaved settings');
 assert.equal(await button.evaluate(el=>el===document.activeElement),true);
 assert.equal(posts.length,2);
 assert.equal(posts[1].website_name,'Newer keyboard draft');
 assert.equal(responses.at(-1).state.events,2);
 assert.equal(responses.at(-1).state.audits,2);
 assert.equal(documents(),1);
});

for(const theme of ['light','dark']) test('Google Fonts catalog keeps ordinary words and role controls intact at enlarged text '+theme,async t=>{
 const {page,posts,responses}=await environment(t,{width:320,theme,fontCatalog:true});
 const panel=page.getByText('Reusable text styles',{exact:true});
 await panel.press('Enter');
 const catalog=page.locator('[data-builder-font-catalog]');
 const display=page.getByLabel('Display font',{exact:true});
 const trigger=page.getByRole('button',{name:'Choose a Google font for Display',exact:true});
 const search=catalog.getByRole('searchbox');
 const requests=[];page.on('request',r=>requests.push(r.url()));
 await trigger.press('Enter');
 await catalog.getByRole('status').getByText('1–20 of 1,961 font families').waitFor();
 const failures=[];
 for(const [width,scale] of [[320,200],[390,200],[768,200],[320,100],[390,100],[1440,100]]){
  await page.setViewportSize({width,height:950});
  await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
  for(const needle of ['', 'noto naskh arabic','atkinson hyperlegible']){
   await search.fill(needle);
   if(needle==='atkinson hyperlegible')await catalog.getByRole('button',{name:'Use Atkinson Hyperlegible',exact:true}).waitFor();
   if(needle==='noto naskh arabic')await catalog.getByText('Not installed for use on this site').first().waitFor();
   const report=await catalog.evaluate(root=>{
    const words=[],controls=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent||!parent.getClientRects().length||parent.closest('[hidden],script,style,option'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push(m[0]);
     }
    }
    const outer=root.getBoundingClientRect();
    for(const el of root.querySelectorAll('button,input,select,summary,a')){
     if(!el.getClientRects().length||el.closest('[hidden]'))continue;
     const r=el.getBoundingClientRect();if(r.left<outer.left-1||r.right>outer.right+1||r.right>innerWidth+1)controls.push({text:el.innerText||el.id,left:r.left,right:r.right});
    }
    return {cardWidth:outer.width,words,controls,pageOverflow:document.documentElement.scrollWidth-innerWidth,
      padding:parseFloat(getComputedStyle(root).paddingInlineStart),
      buttonPadding:parseFloat(getComputedStyle(root.querySelector('[data-font-previous]')).paddingInlineStart),
      buttonFont:parseFloat(getComputedStyle(root.querySelector('[data-font-previous]')).fontSize)};
   });
   if(report.words.length||report.controls.length||report.pageOverflow>1)failures.push({width,scale,needle,...report});
   if(scale===100){
    assert.ok(Math.abs(report.padding-(width<768?10.4:16))<.1,'Ordinary card gutter stays unchanged');
    assert.equal(report.buttonPadding,15.2,'Ordinary button padding stays unchanged');
    assert.equal(report.buttonFont,14,'Ordinary button font stays unchanged');
   }else assert.equal(report.buttonFont,28,'Enlarged labels retain full size');
  }
 }
 assert.equal(await display.inputValue(),'');
 await page.setViewportSize({width:320,height:950});
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await search.fill('atkinson hyperlegible');
 const use=catalog.getByRole('button',{name:'Use Atkinson Hyperlegible',exact:true});
 await use.press('Enter');
 assert.equal(await trigger.evaluate(el=>el===document.activeElement),true);
 assert.equal(await display.inputValue(),'google-atkinson-hyperlegible');
 assert.equal(await page.getByLabel('Body font',{exact:true}).inputValue(),'');
 assert.equal(await catalog.evaluate(el=>el.open),false);
 await waitStatus(page,'Unsaved settings changes');
 assert.equal(posts.length,0);
 assert.equal(responses.at(-1).state.events,0);
 assert.ok(requests.every(url=>new URL(url).origin===origin));
 assert.equal(requests.filter(url=>url.endsWith('/assets/builder-google-fonts.json')).length,1);
 assert.deepEqual(failures,[]);
});

async function secondSettingsPage(page) {
 const other = await page.context().newPage();
 other.setDefaultTimeout(5000);
 await other.goto(origin + path);
 const tools = other.locator('.builder-tools-panel');
 if (!await tools.evaluate(panel => panel.open)) await tools.locator(':scope > summary').click();
 return other;
}

test('Site settings retry keeps the footer saved in another tab when only the name was edited here', async t => {
 const {page,posts,saves} = await environment(t,{width:320,theme:'dark'});
 const other = await secondSettingsPage(page);
 const name = page.locator('[name=website_name]');
 await name.fill('Pine Studio');
 await other.locator('[name=footer_text]').fill('Open by appointment on Fridays');
 await save(other);
 await waitStatus(other,'No unsaved settings');
 await save(page);
 await waitStatus(page,'Compare before retrying');
 assert.equal(saves.at(-1).status,409);
 assert.equal(posts.length,2);
 assert.equal(await name.inputValue(),'Pine Studio');
 await page.locator('#builder-site-settings button[type=submit]').press('Enter');
 await waitStatus(page,'No unsaved settings');
 assert.equal(posts.length,3);
 assert.equal(saves.at(-1).state.events,2);
 assert.equal(saves.at(-1).state.audits,2);
 await other.reload();
 assert.equal(await other.locator('[name=website_name]').inputValue(),'Pine Studio');
 assert.equal(await other.locator('[name=footer_text]').inputValue(),'Open by appointment on Fridays');
});

for (const [width, theme, zoom] of [[320,'dark',2],[390,'light',1],[768,'dark',1],[1440,'light',1]]) {
 test('Site settings comparison offers a reversible keyboard choice at '+width,async t=>{
  const {page,posts,saves}=await environment(t,{width,theme});
  const other=await secondSettingsPage(page);
  const name=page.locator('[name=website_name]');
  const saveButton=page.locator('#builder-site-settings button[type=submit]');
  const comparison=page.locator('#builder-settings-comparison');
  await page.evaluate(factor=>document.documentElement.style.fontSize=(factor*100)+'%',zoom);
  await name.fill('Pine Studio');
  await other.locator('[name=website_name]').fill('Paper & Press');
  await other.locator('[name=font_pair]').selectOption('editorial');
  await save(other);
  await waitStatus(other,'No unsaved settings');
  await saveButton.press('Enter');
  await waitStatus(page,'Compare before retrying');
  assert.equal(await name.inputValue(),'Pine Studio');
  assert.equal(await saveButton.evaluate(el=>el===document.activeElement),true);
  assert.equal(await page.locator('[name=font_pair]').inputValue(),'editorial');
  assert.equal(await comparison.locator('dt').count(),2);
  assert.match(await comparison.innerText(),/Editorial/);
  assert.doesNotMatch(await comparison.innerText(),/Phone|Address|Display size|Social links/);
  const choice=comparison.getByRole('button',{name:'Use saved Website name',exact:true});
  await choice.focus();
  assert.ok(await choice.evaluate(el=>el.getBoundingClientRect().height>=44));
  const overflow=await comparison.evaluate(el=>[el,...el.querySelectorAll('button,dd,dt')].filter(item=>
   item.scrollWidth>item.clientWidth+1 || item.getBoundingClientRect().right>innerWidth+1).map(item=>item.tagName));
  assert.deepEqual(overflow,[]);
  const split=await comparison.evaluate(el=>{
   const broken=[];
   for(const item of el.querySelectorAll('summary,dt,p,button:not([hidden]),dd span')){
    const node=item.firstChild;
    for(const match of node.data.matchAll(/\S+/g)){
     const r=document.createRange();
     r.setStart(node,match.index);
     r.setEnd(node,match.index+match[0].length);
     // WebKit also returns a zero-width caret on the previous line.
     const boxes=[...r.getClientRects()].filter(box=>box.width>0 && box.height>0);
     const lines=new Set(boxes.map(box=>Math.round(box.top)));
     if(lines.size!==1)broken.push([match[0],boxes.map(box=>[box.top,box.width])]);
    }
   }
   return broken;
  });
  assert.deepEqual(split,[]);
  const directory=process.env.BUILDER_SETTINGS_SCREENSHOTS;
  if(directory){
   mkdirSync(directory,{recursive:true});
   await comparison.screenshot({path:resolve(directory,'compare-'+width+'.png'),animations:'disabled'});
  }
  await page.keyboard.press('Enter');
  assert.equal(await name.inputValue(),'Paper & Press');
  const undo=comparison.getByRole('button',{name:'Undo Website name',exact:true});
  assert.equal(await undo.evaluate(el=>el===document.activeElement),true);
  await page.keyboard.press('Space');
  assert.equal(await name.inputValue(),'Pine Studio');
  assert.equal(posts.length,2);
  await choice.press('Enter');
  await name.fill('Pine & Press');
  assert.equal(await undo.count(),0,'a later edit must never be undone by an obsolete choice');
  await choice.press('Enter');
  assert.equal(await name.inputValue(),'Paper & Press');
  await undo.press('Enter');
  assert.equal(await name.inputValue(),'Pine & Press');
  await saveButton.press('Enter');
  await waitStatus(page,'No unsaved settings');
  assert.equal(await comparison.isVisible(),false);
  assert.equal(saves.at(-1).state.name,'Pine & Press');
  assert.equal(posts.length,3);
  assert.equal(saves.at(-1).state.events,2);
  assert.equal(saves.at(-1).state.audits,2);
 });
}

test('Site settings comparison preserves typing during the conflict response and a second change in another tab',async t=>{
 let release;
 const gate=new Promise(resolve=>release=resolve);
 t.after(()=>release());
 const {page,posts,saves}=await environment(t,{intercept:async(route,result,form,count)=>{
  if(count===2)await gate;
  return deliver(route,result);
 }});
 const other=await secondSettingsPage(page);
 const footer=page.locator('[name=footer_text]');
 const updated=other.locator('[name=footer_text]');
 await page.locator('[name=business_phone]').fill('555 0100');
 await updated.fill('Friday');
 await save(other);
 await waitStatus(other,'No unsaved settings');
 await save(page);
 await waitStatus(page,'Saving settings');
 await footer.fill('Tuesday');
 release();
 await waitStatus(page,'Compare before retrying');
 assert.equal(await footer.inputValue(),'Tuesday');
 assert.equal(await footer.evaluate(el=>el===document.activeElement),true);
 const choice=page.getByRole('button',{name:/Use saved Footer text/});
 await choice.evaluate(el=>{
  const position=()=>el.getBoundingClientRect().top+scrollY;
  el.addEventListener('pointerdown',()=>el.dataset.before=String(position()),{once:true});
  document.addEventListener('pointerup',()=>el.dataset.after=String(position()),{once:true});
 });
 await choice.click();
 const movement=await page.locator('#builder-settings-comparison button[aria-controls="website-footer-text"]')
  .evaluate(el=>Math.abs(Number(el.dataset.before)-Number(el.dataset.after)));
 assert.ok(movement<1,'Use saved moved '+movement+'px while the owner was pressing it');
 assert.equal(await footer.inputValue(),'Friday');
 await updated.fill('Friday afternoon');
 await save(other);
 await waitStatus(other,'No unsaved settings');
 await save(page);
 await waitStatus(page,'Compare before retrying');
 assert.equal(saves.at(-1).status,409);
 assert.equal(await footer.inputValue(),'Friday afternoon');
 assert.equal(await page.getByRole('button',{name:/Undo Footer text/}).count(),0);
 assert.equal(await page.locator('[name=business_phone]').inputValue(),'555 0100');
 assert.equal(posts.length,4);
 await save(page);
 await waitStatus(page,'No unsaved settings');
 assert.equal(saves.at(-1).state.events,3);
 assert.equal(saves.at(-1).state.audits,3);
 await page.reload();
 assert.equal(await footer.inputValue(),'Friday afternoon');
 assert.equal(await page.locator('[name=business_phone]').inputValue(),'555 0100');
});


test('Site settings native conflict lists only different public fields and keeps the submitted draft without a write',async t=>{
 const {page,posts,saves}=await environment(t,{javascript:false,width:320});
 const other=await secondSettingsPage(page);
 const name=page.locator('[name=website_name]');
 const footer=page.locator('[name=footer_text]');
 await name.fill('Pine Studio');
 const first=await footer.inputValue();
 await other.locator('[name=footer_text]').fill('Open by appointment');
 const before=await other.locator('[name=settings_version]').inputValue();
 await save(other);
 await waitForNativeSave(other,before,true);
 await save(page);
 const review=page.locator('#builder-settings-comparison');
 await review.waitFor();
 assert.equal(posts.length,2);
 assert.equal(saves.at(-1).status,409);
 assert.equal(saves.at(-1).state.events,1);
 assert.equal(saves.at(-1).state.audits,1);
 assert.equal(await name.inputValue(),'Pine Studio');
 assert.equal(await footer.inputValue(),first);
 assert.match(await review.innerText(),/Open by appointment/);
 assert.doesNotMatch(await review.innerText(),/Business email|Content language|Social links/);
 assert.equal(await review.locator('button').count(),0);
 assert.ok(await review.evaluate(el=>el.getBoundingClientRect().right<=innerWidth+1));
 await footer.fill('Open by appointment');
 const conflict=await page.locator('[name=settings_version]').inputValue();
 await save(page);
 await waitForNativeSave(page,conflict,true);
 assert.equal(await name.inputValue(),'Pine Studio');
 assert.equal(await footer.inputValue(),'Open by appointment');
 assert.equal(posts.length,3);
});

test('Site settings comparison keeps an installed font chosen in another tab without a second catalog load',async t=>{
 const {page,posts,saves}=await environment(t,{width:390,fontCatalog:true});
 const other=await secondSettingsPage(page);
 await page.locator('[name=website_name]').fill('Pine Studio');
 const display=page.getByLabel('Display font',{exact:true});
 assert.equal(await display.locator('option').count(),4);
 let catalogs=0;
 page.on('request',r=>{if(r.url().includes('builder-google-fonts.json'))++catalogs;});
 await other.getByText('Reusable text styles',{exact:true}).press('Enter');
 await other.getByRole('button',{name:'Choose a Google font for Display',exact:true}).press('Enter');
 const picker=other.locator('[data-builder-font-catalog]');
 await picker.getByRole('searchbox').fill('atkinson hyperlegible');
 await picker.getByRole('button',{name:'Use Atkinson Hyperlegible',exact:true}).press('Enter');
 await save(other);
 await waitStatus(other,'Settings saved. No unsaved');
 await save(page);
 await waitStatus(page,'Compare before retrying');
 assert.equal(await display.inputValue(),'google-atkinson-hyperlegible');
 assert.match(await page.locator('#builder-settings-comparison').innerText(),/Atkinson Hyperlegible/);
 assert.equal(catalogs,0);
 await save(page);
 await waitStatus(page,'No unsaved settings');
 assert.equal(posts.length,3);
 assert.equal(posts.at(-1).text_display_family,'google-atkinson-hyperlegible');
 assert.equal(saves.at(-1).state.events,2);
 await page.reload();
 assert.equal(await display.inputValue(),'google-atkinson-hyperlegible');
});

for (const problem of ['identity','accent']) test('Site settings cannot import an invalid conflict '+problem,async t=>{
 const {page,fixture,posts,saves}=await environment(t,{intercept:async(route,result)=>{
  assert.equal(result.status,409);
  const reply=JSON.parse(result.body);
  if(problem==='accent')reply.current.values.accent_color='unrecognized';
  else reply.current.identity='42:91:101:20';
  return deliver(route,{...result,body:JSON.stringify(reply)});
 }});
 const version=page.locator('[name=settings_version]'), name=page.locator('[name=website_name]');
 const footer=page.locator('[name=footer_text]');
 const before=[await version.inputValue(),await footer.inputValue()];
 await name.fill('Chosen name');
 await fixture({control:'peer'});
 await save(page);
 await waitStatus(page,'Save unconfirmed');
 assert.deepEqual([await version.inputValue(),await footer.inputValue()],before);
 assert.equal(await name.inputValue(),'Chosen name');
 assert.equal(await page.locator('#builder-settings-comparison').isVisible(),false);
 assert.doesNotMatch(await page.content(),/Peer footer/);
 assert.equal(posts.length,1);
 assert.equal(saves.at(-1).state.events,1);
});

test('Site settings correction clears the native social URL error and keeps the format hint after an inline save',async t=>{
 const {page,saves}=await environment(t,{blockFirstEnhancement:true,width:320});
 const input=page.locator('#social-links');
 assert.equal(await page.locator('#builder-site-settings').getAttribute('data-inline-active'),null);
 await input.fill('Portfolio | this is not a link');
 await save(page);
 const problem=page.locator('#settings-social-links-error');
 await problem.waitFor();
 assert.equal(saves.at(-1).status,422);
 assert.equal(saves.at(-1).state.events,0);
 assert.equal(await input.getAttribute('aria-describedby'),'settings-social-links-help settings-social-links-error');
 await page.locator('#builder-site-settings[data-inline-active=true]').waitFor();
 await input.fill('Portfolio | https://studio.example.test/');
 await save(page);
 await waitStatus(page,'No unsaved settings');
 assert.equal(saves.at(-1).status,200);
 assert.equal(saves.at(-1).state.events,1);
 assert.equal(await problem.isVisible(),false);
 assert.equal(await input.getAttribute('aria-describedby'),'settings-social-links-help');
 assert.equal(await input.getAttribute('aria-invalid'),null);
});


test('Site settings correction leads from Save to the rejected field by keyboard with no automatic retry',async t=>{
 const {page,posts,saves}=await environment(t,{width:320,theme:'dark'});
 const input=page.locator('#social-links');
 const button=page.locator('#builder-site-settings button[type=submit]');
 await input.fill('Portfolio | this is not a link');
 await button.press('Enter');
 await waitStatus(page,'settings edits are unsaved');
 assert.equal(saves.at(-1).status,422);
 assert.equal(saves.at(-1).state.events,0);
 assert.ok(await button.evaluate(el=>el===document.activeElement));
 const fix=page.getByRole('button',{name:'Review Social links',exact:true});
 await page.keyboard.press('Tab');
 assert.ok(await fix.evaluate(el=>el===document.activeElement&&el.getBoundingClientRect().height>=44));
 assert.equal(await input.getAttribute('aria-invalid'),'true');
 assert.match(await input.getAttribute('aria-describedby'),/^settings-social-links-help social-links-inline-error$/);
 assert.match(await page.locator('#social-links-inline-error').innerText(),/public profile URL on line 1/);
 await page.keyboard.press('Enter');
 assert.ok(await input.evaluate(el=>el===document.activeElement));
 assert.equal(posts.length,1);
 await input.fill('Portfolio | https://portfolio.example.test/');
 await button.press('Enter');
 await waitStatus(page,'No unsaved settings');
 assert.equal(posts.length,2);
 assert.equal(saves.at(-1).state.events,1);
 assert.equal(await input.getAttribute('aria-invalid'),null);
 assert.equal(await input.getAttribute('aria-describedby'),'settings-social-links-help');
 assert.equal(await page.locator('#social-links-inline-error').count(),0);
 assert.equal(await fix.count(),0);
});

test('Site settings correction opens the right text style without exposing an obsolete error after retry',async t=>{
 const {page,posts}=await environment(t,{width:390});
 const styles=page.getByText('Reusable text styles',{exact:true});
 await styles.press('Enter');
 const font=page.locator('#text_body_family');
 await font.evaluate(el=>el.add(new Option('Unavailable style','unavailable')));
 await font.selectOption('unavailable');
 await styles.press('Enter');
 await save(page);
 await waitStatus(page,'settings edits are unsaved');
 const review=page.getByRole('button',{name:'Review Body font',exact:true});
 await review.press('Enter');
 assert.ok(await font.evaluate(el=>el===document.activeElement && el.closest('details').open));
 await font.selectOption('georgia');
 await save(page);
 await waitStatus(page,'No unsaved settings');
 assert.equal(await font.getAttribute('aria-describedby'),null);
 assert.equal(await review.count(),0);
 assert.equal(posts.length,2);
});
