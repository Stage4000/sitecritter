import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn,spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {cpSync,mkdtempSync,mkdirSync,readFileSync,rmSync,writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
import http from 'node:http';
import https from 'node:https';
import net from 'node:net';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const root=fileURLToPath(new URL('../..',import.meta.url)),php=process.env.PHP_BINARY||'php',site='enrollment-site-000001';let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',args:['--ignore-certificate-errors']});});
after(async()=>{await browser?.close();});
function command(binary,args){const r=spawnSync(binary,args,{encoding:'utf8'});assert.equal(r.status,0,r.stderr);return r.stdout;}
async function freePort(){const s=net.createServer();s.listen(0,'127.0.0.1');await once(s,'listening');const port=s.address().port;await new Promise(done=>s.close(done));return port;}
async function environment(t,width=390,theme='light',{firstBackendPort=null,publicDirectory='public'}={}){
 const directory=mkdtempSync(join(tmpdir(),'sc-support-enrollment-'));writeFileSync(join(directory,'.support-recovery-enrollment-fixture'),'synthetic');mkdirSync(join(directory,'bootstrap'));mkdirSync(join(directory,'public'));
 cpSync(join(root,'src/SupportDesk'),join(directory,'src/SupportDesk'),{recursive:true});cpSync(join(root,'public/support'),join(directory,'public/support'),{recursive:true});
 for(const file of ['support-api.php','support-widget.php'])cpSync(join(root,'public',file),join(directory,'public',file));
 command('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-subj','/CN=localhost','-days','1','-keyout',join(directory,'key.pem'),'-out',join(directory,'cert.pem')]);
 let backend;
 const proxy=https.createServer({key:readFileSync(join(directory,'key.pem')),cert:readFileSync(join(directory,'cert.pem'))},(req,res)=>{
  const upstream=http.request({hostname:'127.0.0.1',port:backend,path:req.url,method:req.method,headers:req.headers},response=>{res.writeHead(response.statusCode,response.headers);response.pipe(res)});
  upstream.on('error',()=>{res.writeHead(502);res.end()});req.pipe(upstream);
 });proxy.listen(0,'127.0.0.1');await once(proxy,'listening');const origin='https://localhost:'+proxy.address().port;
 // Bind the proxy first so it cannot claim a backend port we just released.
 backend=firstBackendPort??await freePort();
 const contexts=[];let running,backendStarts=0,bindRetries=0;
 t.after(async()=>{for(const c of contexts)await c.close();if(running){if(running.process.exitCode===null&&running.process.signalCode===null)running.process.kill();await running.exit;}proxy.closeAllConnections();await new Promise(done=>proxy.close(done));rmSync(directory,{recursive:true,force:true});});
 const fixture=(...args)=>command(php,[join(root,'tests/Fixtures/SupportRecoveryEnrollment.php'),directory,...args]);fixture('seed',origin);
 const startBackend=()=>{
  const child=spawn(php,['-d','display_errors=0','-d','session.save_path='+directory,'-S','127.0.0.1:'+backend,'-t',join(directory,publicDirectory)],{env:{...process.env,SUPPORT_PUBLIC_ORIGIN:origin,SUPPORT_TRUSTED_DEVICES_ENABLED:'0',SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED:'0'},stdio:['ignore','ignore','pipe']});
  const state={process:child,exit:once(child,'close'),errors:'',port:backend};backendStarts++;
  child.stderr.on('data',value=>state.errors+=value);return state;
 };
 running=startBackend();
 async function newContext(){const c=await browser.newContext({viewport:{width,height:950},ignoreHTTPSErrors:true,colorScheme:theme,acceptDownloads:true});contexts.push(c);return c;}
 const context=await newContext();
 for(let n=0;n<50;n++){
  if(running.process.exitCode!==null||running.process.signalCode!==null){
   await running.exit;
   const bindFailure='Failed to listen on 127.0.0.1:'+running.port+' (reason: Address already in use)';
   if(!running.errors.includes(bindFailure)||bindRetries>=4)assert.fail('Disposable HTTPS support server exited before readiness after '+backendStarts+' startup attempt(s): '+running.errors);
   bindRetries++;backend=await freePort();running=startBackend();
  }
  // An unrelated listener's HTTP 200 must never count as this child's readiness.
  if(running.errors.includes('Development Server (http://127.0.0.1:'+running.port+') started')){
   try{if((await context.request.get(origin+'/support-api.php?workspace=1',{timeout:1000})).ok())break}catch{}
  }
  if(n===49)assert.fail('Disposable HTTPS support server unavailable: '+running.errors);
  await new Promise(done=>setTimeout(done,50));
 }
 const visitor=await context.newPage(),agent=await context.newPage();const pageErrors=[];for(const p of [visitor,agent])p.on('pageerror',e=>pageErrors.push(e.message));t.after(()=>assert.deepEqual(pageErrors,[]));
 await visitor.goto(origin+'/support-widget.php?site='+site);
 return {context,visitor,agent,origin,fixture,directory,newContext,width,theme,bindRetries,backendPort:backend};
}
test('recovery enrollment fixture retries an owned loopback bind collision without changing its origin',{timeout:30000},async t=>{
 let unrelatedRequests=0;
 const occupied=http.createServer((req,res)=>{unrelatedRequests++;res.writeHead(200);res.end('Owned occupied-port fixture');});
 occupied.listen(0,'127.0.0.1');await once(occupied,'listening');const occupiedPort=occupied.address().port;
 try{
  const e=await environment(t,390,'light',{firstBackendPort:occupiedPort});
  assert.equal(e.bindRetries,1);assert.notEqual(e.backendPort,occupiedPort);assert.notEqual(e.backendPort,Number(new URL(e.origin).port));
  assert.equal(occupied.listening,true,'Startup recovery leaves the occupied listener running');
  assert.equal(unrelatedRequests,0,'An occupied listener cannot impersonate PHP readiness');
  const response=await e.context.request.get(e.origin+'/support-api.php?action=inbox&workspace=1');
  assert.equal(response.status(),200);assert.ok(Array.isArray((await response.json()).tickets));
 }finally{occupied.closeAllConnections();await new Promise(done=>occupied.close(done));}
});
test('recovery enrollment fixture fails closed on unrelated PHP startup failures',{timeout:30000},async t=>{
 await assert.rejects(environment(t,390,'light',{publicDirectory:'missing-public'}),error=>{
  assert.match(error.message,/exited before readiness after 1 startup attempt\(s\)/);
  assert.match(error.message,/Directory .*missing-public does not exist/);return true;
 });
});
async function keyboard(page,target,space=false){for(let n=0;n<100&&!await target.evaluate(el=>el===document.activeElement);n++)await page.keyboard.press('Tab');assert.ok(await target.evaluate(el=>el===document.activeElement&&getComputedStyle(el).outlineStyle==='solid'),'Control is keyboard reachable with visible focus');if(!space)assert.ok((await target.boundingBox()).height>=44);await page.keyboard.press(space?'Space':'Enter');}
async function create(visitor){await visitor.getByLabel('Topic',{exact:true}).fill('Existing ticket recovery');await visitor.getByLabel('Message',{exact:true}).fill('My existing conversation');await visitor.getByRole('button',{name:'Send message',exact:true}).click();await visitor.getByText('You: My existing conversation',{exact:true}).waitFor();}
async function options(visitor){const details=visitor.locator('#recovery-details');if(!await details.evaluate(el=>el.open))await keyboard(visitor,details.locator(':scope > summary'));await keyboard(visitor,visitor.getByRole('button',{name:'Check recovery options',exact:true}));await visitor.locator('#enrollment-prepare').waitFor();}
async function prepare(visitor,replacement=false){await options(visitor);await keyboard(visitor,visitor.getByRole('button',{name:replacement?'Prepare replacement recovery code':'Prepare recovery code for this conversation',exact:true}));assert.equal(await visitor.locator('#enrollment-activate').isDisabled(),true);const event=visitor.waitForEvent('download');await keyboard(visitor,visitor.getByRole('button',{name:'Download prepared recovery code',exact:true}));const download=await event;const kit=JSON.parse(readFileSync(await download.path(),'utf8'));assert.equal(kit.site,site);assert.match(kit.proof,/^[a-f0-9]{64}$/);if(replacement){assert.equal(await visitor.locator('#enrollment-activate').isDisabled(),true);await keyboard(visitor,visitor.getByLabel('I understand that activating this replacement stops the previous recovery code from working.',{exact:true}),true);}return kit;}
async function activate(visitor,replacement=false){await keyboard(visitor,visitor.locator('#enrollment-activate'));await visitor.locator('#enrollment-status').filter({hasText:replacement?'Replacement recovery code activated.':'Recovery code activated for this conversation.'}).waitFor();}
async function capture(e,name,page=e.visitor){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);if(process.env.SUPPORT_ENROLLMENT_SCREENSHOTS){mkdirSync(process.env.SUPPORT_ENROLLMENT_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.SUPPORT_ENROLLMENT_SCREENSHOTS,`${name}-${e.width}-${e.theme}.png`),fullPage:true});}}
for(const [width,theme]of [[390,'light'],[1280,'dark']])test(`existing requester protects and replaces a code then recovers the same agent conversation at ${width}px ${theme}`,{timeout:60000},async t=>{
 const e=await environment(t,width,theme),{visitor,agent,context,origin,fixture,newContext}=e;await create(visitor);fixture('old-created');
 const original=await visitor.evaluate(site=>JSON.parse(localStorage.getItem('sc-support:'+site)),site);
 await visitor.getByLabel('Message',{exact:true}).fill('My retained unsent draft');const first=await prepare(visitor);assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'My retained unsent draft');await capture(e,'prepared');await activate(visitor);
 assert.equal(await visitor.evaluate(proof=>JSON.stringify(localStorage).includes(proof),first.proof),false);assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'My retained unsent draft');const initial=JSON.parse(fixture('stats'));assert.equal(initial.enrollments,1);assert.equal(initial.conversations,1);assert.equal(initial.messages,1);assert.ok(initial.expiry<Math.floor(Date.now()/1000)+7*86400-3500);
 const replacement=await prepare(visitor,true);await activate(visitor,true);assert.equal(JSON.parse(fixture('stats')).expiry,initial.expiry);assert.equal(JSON.parse(fixture('stats')).enrollments,2);assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'My retained unsent draft');await capture(e,'activated');
 for(const proof of [first.proof,replacement.proof]){assert.equal(await visitor.evaluate(p=>JSON.stringify(localStorage).includes(p),proof),false);assert.equal(readFileSync(join(e.directory,'fixture.sqlite')).includes(Buffer.from(proof)),false);}
 const denied=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{action:'recover',site,creation_id:first.creation_id,proof:first.proof,operation_id:'old-proof-recovery-0001',replacement_capability:'e'.repeat(64),replacement_proof:'f'.repeat(64)}});assert.equal(denied.status(),404);
 await agent.goto(origin+'/support/?workspace=1');await agent.getByRole('button',{name:/Existing ticket recovery/}).click();await agent.getByRole('heading',{name:'Existing ticket recovery',exact:true}).waitFor();
 await agent.getByLabel('Reply',{exact:true}).fill('PRIVATE AGENT NOTE');await agent.getByLabel('Internal note (agents only)',{exact:true}).check();await agent.getByRole('button',{name:'Send',exact:true}).click();await agent.getByText('PRIVATE AGENT NOTE',{exact:true}).waitFor();
 await agent.getByLabel('Internal note (agents only)',{exact:true}).uncheck();await agent.getByLabel('Reply',{exact:true}).fill('Public agent continuation');await agent.getByRole('button',{name:'Send',exact:true}).click();await agent.getByText('Public agent continuation',{exact:true}).waitFor();
 const secondContext=await newContext(),second=await secondContext.newPage();await second.goto(origin+'/support-widget.php?site='+site);await second.getByText('Save or use a recovery code',{exact:true}).click();await second.getByLabel('Your saved recovery code',{exact:true}).fill(JSON.stringify(replacement));await second.getByRole('button',{name:'Recover this conversation',exact:true}).click();await second.locator('#status').filter({hasText:'Conversation recovered.'}).waitFor();await second.getByText('Support: Public agent continuation',{exact:true}).waitFor();assert.doesNotMatch(await second.locator('body').innerText(),/PRIVATE AGENT NOTE/);
 const recovered=await second.evaluate(site=>JSON.parse(localStorage.getItem('sc-support:'+site)),site);assert.equal(recovered.conversation,original.conversation);assert.equal(recovered.creationId,original.creationId);await second.getByRole('button',{name:'I saved the recovery code',exact:true}).click();await second.getByLabel('Message',{exact:true}).fill('Continued in my second browser');await second.getByRole('button',{name:'Send message',exact:true}).click();await agent.getByText('Continued in my second browser',{exact:true}).waitFor();assert.equal(JSON.parse(fixture('stats')).conversations,1);await capture(e,'recovered',second);
});
test('unconfirmed activation reload requires the saved code and retries one operation without losing drafts or auto-sending',{timeout:60000},async t=>{
 const e=await environment(t),{visitor,context,fixture}=e;await create(visitor);const code=await prepare(visitor);const attempts=[];let lose=true;
 await context.route('**/support-api.php',async route=>{const data=route.request().method()==='POST'?route.request().postDataJSON():{};if(data.action==='visitor-recovery-save'){attempts.push({...data});if(lose){lose=false;await route.fetch();return route.abort('failed')}}return route.continue()});
 await visitor.getByLabel('Message',{exact:true}).fill('Draft before uncertain activation');await keyboard(visitor,visitor.locator('#enrollment-activate'));await visitor.locator('#enrollment-status').filter({hasText:'Activation was not confirmed.'}).waitFor();assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'Draft before uncertain activation');assert.equal(await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).isDisabled(),true);assert.equal(await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).isDisabled(),true);assert.equal(attempts.length,1);assert.equal(JSON.parse(fixture('stats')).enrollments,1);await capture(e,'unconfirmed');
 assert.equal(await visitor.evaluate(proof=>JSON.stringify(localStorage).includes(proof),code.proof),false);await visitor.reload();await visitor.locator('#enrollment-retry-form').waitFor();assert.equal(await visitor.locator('#enrollment-code').inputValue(),'');assert.equal(attempts.length,1,'Reload does not dispatch activation');await visitor.getByLabel('Message',{exact:true}).fill('Draft typed after reload');
 const wrong={...code,proof:'a'.repeat(64)};await visitor.getByLabel('Saved code for unconfirmed activation',{exact:true}).fill(JSON.stringify(wrong));await visitor.getByRole('button',{name:'Retry same activation',exact:true}).click();await visitor.locator('#enrollment-status').filter({hasText:'Use the exact downloaded code'}).waitFor();assert.equal(attempts.length,1);
 await visitor.getByLabel('Saved code for unconfirmed activation',{exact:true}).fill(JSON.stringify(code));await visitor.getByRole('button',{name:'Retry same activation',exact:true}).click();await visitor.locator('#enrollment-status').filter({hasText:'Recovery code activated for this conversation.'}).waitFor();assert.equal(attempts.length,2);assert.deepEqual(attempts[0],attempts[1]);assert.equal(JSON.parse(fixture('stats')).enrollments,1);assert.equal(JSON.parse(fixture('stats')).messages,1);assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'Draft typed after reload');assert.equal(await visitor.evaluate(site=>localStorage.getItem('sc-support-enrollment:'+site),site),null);await capture(e,'retried');
});
test('enrollment storage failure sends nothing and an in-flight activation fences old recovery and new-ticket actions',{timeout:60000},async t=>{
 const e=await environment(t,390,'dark'),{visitor,context,fixture}=e;await create(visitor);const code=await prepare(visitor);let calls=0,release,entered;const started=new Promise(done=>entered=done),gate=new Promise(done=>release=done);
 await context.route('**/support-api.php',async route=>{if(route.request().method()==='POST'&&route.request().postDataJSON().action==='visitor-recovery-save'){calls++;const response=await route.fetch();entered();await gate;return route.fulfill({response})}return route.continue()});
 await visitor.evaluate(()=>{const native=Storage.prototype.setItem;window.restoreStorage=()=>Storage.prototype.setItem=native;Storage.prototype.setItem=function(key,value){if(key.startsWith('sc-support-enrollment:'))throw Error('Synthetic unavailable retry storage');return native.call(this,key,value)}});
 await keyboard(visitor,visitor.locator('#enrollment-activate'));await visitor.locator('#enrollment-status').filter({hasText:'No activation was sent.'}).waitFor();assert.equal(calls,0);assert.equal(JSON.parse(fixture('stats')).enrollments,0);await visitor.evaluate(()=>window.restoreStorage());await keyboard(visitor,visitor.locator('#enrollment-activate'));await started;
 assert.equal(await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).isDisabled(),true);assert.equal(await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).isDisabled(),true);await visitor.getByLabel('Message',{exact:true}).fill('Typed during activation; not sent');release();await visitor.locator('#enrollment-status').filter({hasText:'Recovery code activated for this conversation.'}).waitFor();assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'Typed during activation; not sent');assert.equal(JSON.parse(fixture('stats')).messages,1);assert.equal(calls,1);assert.equal(await visitor.evaluate(proof=>JSON.stringify(localStorage).includes(proof),code.proof),false);await capture(e,'owned-inflight-draft');
});
test('existing-ticket recovery HTTP rejects GET foreign origin malformed and foreign authority while disabled setup remains read-only',{timeout:30000},async t=>{
 const e=await environment(t),{visitor,context,origin,fixture}=e;await create(visitor);const access=await visitor.evaluate(site=>JSON.parse(localStorage.getItem('sc-support:'+site)),site);
 const base={site,workspace:access.workspace,conversation:access.conversation,capability:access.capability};
 for(const action of ['visitor-recovery-status','visitor-recovery-save']){
  const get=await context.request.get(origin+'/support-api.php?action='+action);assert.equal(get.status(),405);assert.match(get.headers()['cache-control'],/no-store/);
  const foreign=await context.request.post(origin+'/support-api.php',{headers:{Origin:'https://foreign.example.invalid'},data:{...base,action}});assert.equal(foreign.status(),403);assert.match(foreign.headers()['cache-control'],/no-store/);
 }
 const status=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{...base,action:'visitor-recovery-status'}});assert.equal(status.status(),200);const info=await status.json();assert.equal(info.state,'absent');assert.match(info.state_token,/^[a-f0-9]{64}$/);
 const malformed=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{...base,action:'visitor-recovery-save',operation_id:'malformed-operation-001',expected_state:info.state_token,proof_hash:['not-a-string']}});assert.equal(malformed.status(),400);
 const denied=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{...base,conversation:999999,action:'visitor-recovery-status'}});assert.equal(denied.status(),404);assert.doesNotMatch(JSON.stringify(await denied.json()),/Existing ticket recovery|requester_hash|proof_hash/);
 assert.equal(JSON.parse(fixture('stats')).enrollments,0);fixture('disable-recovery');await visitor.getByText('Save or use a recovery code',{exact:true}).click();await keyboard(visitor,visitor.getByRole('button',{name:'Check recovery options',exact:true}));await visitor.locator('#enrollment-status').filter({hasText:'Recovery setup is unavailable'}).waitFor();assert.equal(await visitor.locator('#enrollment-prepare').isVisible(),false);assert.equal(JSON.parse(fixture('stats')).enrollments,0);await capture(e,'unavailable');
});
test('unavailable browser storage keeps ordinary chat usable and refuses recovery activation without sending',{timeout:30000},async t=>{
 const e=await environment(t),{visitor,context,fixture}=e;await visitor.addInitScript(()=>{const get=Storage.prototype.getItem,set=Storage.prototype.setItem;Storage.prototype.getItem=function(key){if(key.startsWith('sc-support'))throw Error('Synthetic denied storage read');return get.call(this,key)};Storage.prototype.setItem=function(key,value){if(key.startsWith('sc-support'))throw Error('Synthetic denied storage write');return set.call(this,key,value)}});await visitor.reload();let activations=0;
 await context.route('**/support-api.php',route=>{if(route.request().method()==='POST'&&route.request().postDataJSON().action==='visitor-recovery-save')activations++;return route.continue()});await create(visitor);assert.equal(await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).isDisabled(),false);await prepare(visitor);await keyboard(visitor,visitor.locator('#enrollment-activate'));await visitor.locator('#enrollment-status').filter({hasText:'No activation was sent.'}).waitFor();assert.equal(activations,0);assert.equal(JSON.parse(fixture('stats')).conversations,1);assert.equal(JSON.parse(fixture('stats')).enrollments,0);assert.equal(await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).isDisabled(),false);
});
async function acknowledgeRecoveredCode(visitor){const event=visitor.waitForEvent('download');await visitor.getByRole('button',{name:'Download recovery code',exact:true}).click();const file=await event;const code=JSON.parse(readFileSync(await file.path(),'utf8'));assert.match(code.proof,/^[a-f0-9]{64}$/);await visitor.getByRole('button',{name:'I saved the recovery code',exact:true}).click();return code;}
test('recovered code must be saved and acknowledged before another enrollment can replace it',{timeout:30000},async t=>{
 const e=await environment(t),{visitor,origin,newContext}=e;await create(visitor);const initial=await prepare(visitor);await activate(visitor);
 const c=await newContext(),second=await c.newPage();await second.goto(origin+'/support-widget.php?site='+site);await second.getByText('Save or use a recovery code',{exact:true}).click();await second.getByLabel('Your saved recovery code',{exact:true}).fill(JSON.stringify(initial));await second.getByRole('button',{name:'Recover this conversation',exact:true}).click();await second.locator('#status').filter({hasText:'Conversation recovered.'}).waitFor();
 assert.equal(await second.locator('#kit-panel').isVisible(),true);assert.equal(await second.getByRole('button',{name:'Check recovery options',exact:true}).isDisabled(),true);await second.locator('#enrollment-status').filter({hasText:'Finish saving the current recovery code above'}).waitFor();await capture(e,'earlier-kit-blocks',second);
 await acknowledgeRecoveredCode(second);assert.equal(await second.locator('#kit-panel').isVisible(),false);assert.equal(await second.getByRole('button',{name:'Check recovery options',exact:true}).isDisabled(),false);await prepare(second,true);await activate(second,true);assert.equal(await second.locator('#kit-panel').isVisible(),false);await capture(e,'earlier-kit-finished',second);
});
for(const mode of ['retry','discard'])test(`old recovery envelope after reload blocks enrollment until explicit ${mode}`,{timeout:30000},async t=>{
 const e=await environment(t),{visitor,context,fixture}=e;await create(visitor);const original=await prepare(visitor);await activate(visitor);let lose=true;
 await context.route('**/support-api.php',async route=>{if(route.request().method()==='POST'&&route.request().postDataJSON().action==='recover'&&lose){lose=false;if(mode==='retry')await route.fetch();return route.abort('failed')}return route.continue()});
 await visitor.getByLabel('Your saved recovery code',{exact:true}).fill(JSON.stringify(original));await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).click();await visitor.locator('#status').filter({hasText:'Recovery was not confirmed.'}).waitFor();await visitor.reload();await visitor.getByText('Save or use a recovery code',{exact:true}).click();assert.equal(await visitor.getByRole('button',{name:'Check recovery options',exact:true}).isDisabled(),true);assert.equal(await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).isDisabled(),false);await visitor.locator('#enrollment-status').filter({hasText:'A saved-code recovery retry is pending.'}).waitFor();
 if(mode==='retry'){await visitor.getByLabel('Your saved recovery code',{exact:true}).fill(JSON.stringify(original));await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).click();await visitor.locator('#status').filter({hasText:'Conversation recovered.'}).waitFor();assert.equal(await visitor.getByRole('button',{name:'Check recovery options',exact:true}).isDisabled(),true);await acknowledgeRecoveredCode(visitor);}
 else{visitor.once('dialog',dialog=>dialog.accept());await visitor.getByRole('button',{name:'Discard pending recovery retry',exact:true}).click();await visitor.locator('#status').filter({hasText:'Pending recovery retry discarded.'}).waitFor();}
 assert.equal(await visitor.getByRole('button',{name:'Check recovery options',exact:true}).isDisabled(),false);await prepare(visitor,true);await activate(visitor,true);assert.equal(JSON.parse(fixture('stats')).conversations,1);assert.equal(JSON.parse(fixture('stats')).enrollments,2);await capture(e,'old-envelope-'+mode);
});


test('refresh discards the prepared code and requires a fresh download before activation',{timeout:30000},async t=>{
 const {visitor}=await environment(t);
 await create(visitor);
 const savedCode=await prepare(visitor);
 assert.equal(await visitor.locator('#enrollment-activate').isDisabled(),false);
 await options(visitor);
 assert.equal(await visitor.locator('#enrollment-code-panel').isHidden(),true);
 assert.equal(await visitor.locator('#enrollment-activate').isDisabled(),true);
 assert.equal(await visitor.locator('#enrollment-code').inputValue(),'');
 const freshCode=await prepare(visitor);
 assert.notEqual(freshCode.proof,savedCode.proof);
 await activate(visitor);
});

test('narrow visitor intake explains the message boundary and keeps recovery secondary', {timeout:30000}, async t=>{
 const {visitor,fixture}=await environment(t,320,'dark');
 const form=visitor.getByRole('form',{name:'Message support'});
 const message=form.getByLabel('Message',{exact:true});
 assert.equal(await message.getAttribute('aria-describedby'),'support-message-note');
 assert.match(await visitor.locator('#support-message-note').innerText(),/Don’t include passwords/);
 const send=form.getByRole('button',{name:'Send message',exact:true});
 assert.ok((await send.boundingBox()).height>=44);
 await send.focus();assert.equal(await send.evaluate(el=>el===document.activeElement),true);
 assert.equal(await visitor.locator('#recovery-details').evaluate(el=>el.open),false);
 await visitor.locator('html').evaluate(el=>el.style.fontSize='200%');
 assert.equal(await visitor.locator('body').evaluate(el=>getComputedStyle(el).fontSize),'32px');
 assert.equal(await visitor.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.equal(JSON.parse(fixture('stats')).conversations,0);
});
