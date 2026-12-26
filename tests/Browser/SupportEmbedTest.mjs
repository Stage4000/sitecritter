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
const root=fileURLToPath(new URL('../..',import.meta.url));
function contrast(a,b){
 const luminance=rgb=>rgb.slice(0,3).map(n=>n/255).map(n=>n<=.04045?n/12.92:((n+.055)/1.055)**2.4).reduce((sum,n,i)=>sum+n*[.2126,.7152,.0722][i],0);
 const x=luminance(a),y=luminance(b);return(Math.max(x,y)+.05)/(Math.min(x,y)+.05);
}
let browser, tlsHome, fixtureCa, fixtureTls;
function tlsCommand(command,args){
 const result=spawnSync(command,args,{encoding:'utf8'});
 assert.equal(result.status,0,result.error?.message||result.stderr);
}
before(async()=>{
 // Trust only a freshly generated CA in this disposable browser home.
 tlsHome=mkdtempSync(join(tmpdir(),'sc-embed-tls-'));
 const caCert=join(tlsHome,'ca.pem'),caKey=join(tlsHome,'ca-key.pem');
 const leafCert=join(tlsHome,'leaf.pem'),leafKey=join(tlsHome,'leaf-key.pem'),leafCsr=join(tlsHome,'leaf.csr');
 const extensions=join(tlsHome,'leaf.ext');
 writeFileSync(extensions,[
  'basicConstraints=critical,CA:FALSE','keyUsage=critical,digitalSignature,keyEncipherment',
  'extendedKeyUsage=serverAuth','subjectAltName=DNS:support.test,DNS:client-a.test,DNS:client-b.test,DNS:in-house.test',
 ].join('\n')+'\n');
 tlsCommand('openssl',['req','-x509','-newkey','rsa:2048','-nodes','-subj','/CN=SiteCritter Synthetic Support CA',
  '-days','1','-addext','basicConstraints=critical,CA:TRUE,pathlen:0','-addext','keyUsage=critical,keyCertSign',
  '-keyout',caKey,'-out',caCert]);
 tlsCommand('openssl',['req','-newkey','rsa:2048','-nodes','-subj','/CN=support.test','-keyout',leafKey,'-out',leafCsr]);
 tlsCommand('openssl',['x509','-req','-in',leafCsr,'-CA',caCert,'-CAkey',caKey,'-CAcreateserial',
  '-days','1','-extfile',extensions,'-out',leafCert]);
 // Chromium versions use either location; both are inside this isolated home.
 for(const store of [join(tlsHome,'.pki','nssdb'),join(tlsHome,'.local','share','pki','nssdb')]){
  mkdirSync(store,{recursive:true});
  const database='sql:'+store, certutil=process.env.CERTUTIL_BIN||'certutil';
  tlsCommand(certutil,['-N','--empty-password','-d',database]);
  tlsCommand(certutil,['-A','-d',database,'-a','-n','SiteCritter Synthetic Support CA','-t','C,,','-i',caCert]);
 }
 fixtureCa=readFileSync(caCert);
 fixtureTls={key:readFileSync(leafKey),cert:readFileSync(leafCert)};
 browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',
  env:{...process.env,HOME:tlsHome,XDG_DATA_HOME:join(tlsHome,'.local','share'),XDG_CONFIG_HOME:join(tlsHome,'.config')},args:[
   '--no-proxy-server',
   '--host-resolver-rules=MAP support.test 127.0.0.1, MAP client-a.test 127.0.0.1, MAP client-b.test 127.0.0.1, MAP in-house.test 127.0.0.1']});
});
after(async()=>{
 try{await browser?.close()}finally{if(tlsHome)rmSync(tlsHome,{recursive:true,force:true})}
});
function command(args){const r=spawnSync('php',args,{encoding:'utf8'});assert.equal(r.status,0,r.stderr);return r.stdout}
async function freePort(){const s=net.createServer();s.listen(0,'127.0.0.1');await once(s,'listening');const port=s.address().port;await new Promise(r=>s.close(r));return port}

async function environment(t,width=390,colorScheme='light',{blockVisitorCookie=false}={}){
 const directory=mkdtempSync(join(tmpdir(),'sc-support-embed-'));
 writeFileSync(join(directory,'.support-browser-fixture'),'synthetic\n');mkdirSync(join(directory,'bootstrap'));mkdirSync(join(directory,'public'));
 cpSync(join(root,'src/SupportDesk'),join(directory,'src/SupportDesk'),{recursive:true});cpSync(join(root,'public/support'),join(directory,'public/support'),{recursive:true});
 for(const file of ['support-api.php','support-widget.php'])cpSync(join(root,'public',file),join(directory,'public',file));
 const backend=await freePort(),port=await freePort();
 const support='https://support.test:'+port,origins=['client-a','client-b','in-house'].map(h=>'https://'+h+'.test:'+port);
 command([join(root,'tests/Fixtures/SupportBrowser.php'),directory,'seed','https://localhost:'+port]);
 const fixture=(...args)=>command([join(root,'tests/Fixtures/SupportEmbed.php'),directory,...args]);fixture('configure',...origins);
 const child=spawn('php',['-d','display_errors=0','-d','session.save_path='+directory,'-S','127.0.0.1:'+backend,'-t',join(directory,'public')],
  {env:{...process.env,SUPPORT_PUBLIC_ORIGIN:support,SUPPORT_TRUSTED_DEVICES_ENABLED:'0'},stdio:['ignore','ignore','pipe']});
 let phpErrors='';child.stderr.on('data',v=>{phpErrors+=v});const exited=once(child,'exit');
 let loseStart=false,unavailable=false,lostStartResolve;const traffic=[];
 const proxy=https.createServer(fixtureTls,async(req,res)=>{
  const host=req.headers.host?.split(':')[0],url=new URL(req.url,'https://'+req.headers.host);
  if(host!=='support.test'){
   const index=['client-a.test','client-b.test','in-house.test'].indexOf(host);if(index<0){res.writeHead(404);res.end();return}
   const key='embed-site-00000'+(url.pathname==='/wrong-site'?1:index+1),widget=support+'/support-widget.php?site='+key;
   const script=url.pathname==='/script-blocked'?"'none'":support;
   const style=['/style-blocked','/links-only-style-blocked'].includes(url.pathname)?"'none'":support;
   const linksOnly=url.pathname.startsWith('/links-only');
   const fallback=url.pathname.endsWith('-blank')?'':`<a data-sitecritter-support="${key}" href="${widget}" target="_blank" rel="noopener noreferrer">Contact support</a>`;
   const frames=url.pathname==='/frame-blocked'?"'none'":support;
   res.writeHead(200,{'Content-Type':'text/html','Cache-Control':'no-store','Content-Security-Policy':`default-src 'none'; base-uri 'none'; object-src 'none'; form-action 'none'; script-src ${script}; style-src ${style}; frame-src ${frames}`});
   res.end(`<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Synthetic client ${index+1}</title><h1>Client ${index+1} public content</h1><a href="#content">Outside dialog link</a><main id="content"><p>Independent custom site.</p></main>${fallback}<script async src="${support}/support/embed.js" data-site="${key}"${linksOnly?' data-launcher="links-only"':''}></script></html>`);return;
  }
  const chunks=[];for await(const chunk of req)chunks.push(chunk);const body=Buffer.concat(chunks);let action='';
  if(url.pathname==='/support-api.php'&&body.length){try{action=JSON.parse(body).action}catch{}}
  const record={path:url.pathname,site:url.searchParams.get('site'),action,method:req.method,origin:req.headers.origin,hasCookie:Boolean(req.headers.cookie)};traffic.push(record);
  if(unavailable&&url.pathname==='/support-widget.php'){res.writeHead(503,{'Content-Type':'text/plain','Content-Security-Policy':"default-src 'none'; frame-ancestors 'none'"});res.end('Synthetic outage');return}
  const drop=loseStart&&action==='start';if(drop)loseStart=false;
  const upstream=http.request({hostname:'127.0.0.1',port:backend,path:req.url,method:req.method,headers:req.headers},reply=>{
   Object.assign(record,{responseStatus:reply.statusCode,csp:reply.headers['content-security-policy'],allowOrigin:reply.headers['access-control-allow-origin']});
   const parts=[];reply.on('data',part=>parts.push(part));reply.on('end',()=>{if(drop){res.destroy();lostStartResolve?.();return}const headers={...reply.headers};
   if(blockVisitorCookie&&Array.isArray(headers['set-cookie']))headers['set-cookie']=headers['set-cookie'].filter(v=>!v.startsWith('__Host-sc-visitor-'));
   res.writeHead(reply.statusCode,headers);res.end(Buffer.concat(parts))});
  });upstream.on('error',()=>{res.writeHead(503);res.end()});upstream.end(body);
 });proxy.listen(port,'127.0.0.1');await once(proxy,'listening');
 const contexts=[];const failures=[];
 const context=async(actor=0)=>{const c=await browser.newContext({viewport:{width,height:900},colorScheme,
  ...(actor?{extraHTTPHeaders:{'X-Fixture-Actor':String(actor)}}:{})});contexts.push(c);c.on('page',p=>p.on('pageerror',e=>failures.push(e.message)));return c};
 t.after(async()=>{
  for(const c of contexts)await c.close();child.kill();await exited;proxy.closeAllConnections();await new Promise(r=>proxy.close(r));rmSync(directory,{recursive:true,force:true});
  assert.deepEqual(failures,[]);
 });
 for(let i=0;i<50;i++){
  assert.equal(child.exitCode,null,phpErrors);
  try{await new Promise((done,reject)=>http.get('http://127.0.0.1:'+backend+'/support-api.php',r=>{r.resume();r.on('end',done)}).on('error',reject));break}catch{}
  if(i===49)assert.fail('Synthetic PHP server did not start');await new Promise(r=>setTimeout(r,30));
 }
 async function client(index=0,path='/',shared=null){const c=shared||await context(),page=await c.newPage();await page.goto(origins[index]+path);return {context:c,page}}
 async function open(page){await page.getByRole('button',{name:'Contact support',exact:true}).click();const frame=page.frameLocator('dialog iframe');await frame.getByLabel('Topic',{exact:true}).waitFor();await page.waitForFunction(()=>document.querySelector('.sitecritter-support-status').textContent==='');return frame}
 const rawRequest=(method,origin,servername='support.test')=>new Promise((done,reject)=>{
  const r=https.request({hostname:'127.0.0.1',port,servername,ca:fixtureCa,path:'/support-api.php',method,
   headers:{Host:'support.test:'+port,Origin:origin,'Content-Type':'application/json'}},response=>{
   response.resume();response.on('end',()=>done({status:response.statusCode,allowOrigin:response.headers['access-control-allow-origin']}));
  });r.on('error',reject);r.end(method==='POST'?'{}':undefined);
 });
 return {context,client,open,fixture,support,origins,traffic,directory,rawRequest,loseStart:()=>new Promise(resolve=>{loseStart=true;lostStartResolve=resolve}),outage:()=>{unavailable=true}};
}

for(const [width,color] of [[320,'light'],[390,'dark'],[1280,'light']]){
 test(`three distinct sites keep branding/history/agents isolated at ${width}px ${color}`,{timeout:60000},async t=>{
  const e=await environment(t,width,color),saved=[],pages=[],frames=[],visitorContext=await e.context();
  for(let i=0;i<3;i++){
   const {page}=await e.client(i,'/',visitorContext);pages.push(page);
   await page.getByRole('button',{name:'Contact support',exact:true}).waitFor();
   assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,i,'Widget loads only after opening');
   const frame=await e.open(page);frames.push(frame);
   assert.equal(await frame.locator('header').evaluate(x=>getComputedStyle(x).backgroundColor),['rgb(0, 51, 102)','rgb(255, 245, 204)','rgb(23, 101, 75)'][i]);
   const closeColors=await frame.getByRole('button',{name:'Close support',exact:true}).evaluate(button=>{
    const numbers=value=>value.match(/[\d.]+/g).map(Number),style=getComputedStyle(button),bg=numbers(style.backgroundColor);
    return{foreground:numbers(style.color),background:bg.length===4&&bg[3]===0?numbers(getComputedStyle(button.closest('header')).backgroundColor):bg,height:button.getBoundingClientRect().height};
   });assert.ok(contrast(closeColors.foreground,closeColors.background)>=4.5);assert.ok(closeColors.height>=44);
   const composerColors=await frame.getByRole('button',{name:'Send message',exact:true}).evaluate(button=>{
    const numbers=value=>value.match(/[\d.]+/g).map(Number),style=getComputedStyle(button);
    return {foreground:numbers(style.color),background:numbers(style.backgroundColor),
     header:numbers(getComputedStyle(document.querySelector('header')).backgroundColor)};
   });
   assert.deepEqual(composerColors.background,composerColors.header,'the action uses this site’s saved brand color');
   assert.ok(contrast(composerColors.foreground,composerColors.background)>=4.5,'the saved brand action remains readable');
   await frame.getByLabel('Topic',{exact:true}).fill('Site '+i+' unique ticket');await frame.getByLabel('Message',{exact:true}).fill('Visitor '+i+' <script>bad()</script>');
   await frame.getByRole('button',{name:'Send message',exact:true}).click();await frame.getByText('You: Visitor '+i+' <script>bad()</script>',{exact:true}).waitFor();
   saved.push(await frame.locator('body').evaluate(async(_,site)=>{
    const r=await fetch('/support-api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},
     body:JSON.stringify({site,action:'visitor-cookie-status',visitor_transport:'cookie-v1'})});
    return {...await r.json(), site, legacy:localStorage.getItem('sc-support:'+site), scriptCookies:document.cookie};
   },'embed-site-00000'+(i+1)));
   assert.equal(saved[i].state,'active');assert.equal(saved[i].legacy,null);
   assert.ok(!saved[i].scriptCookies.includes('__Host-sc-visitor-'));
   const agent=await e.context(i+1),inbox=await agent.newPage();await inbox.goto(e.support+'/support/?workspace='+(i+1));
   const ticket=inbox.getByRole('button',{name:new RegExp('Site '+i+' unique ticket')});await ticket.waitFor();
   const options=await inbox.getByLabel('Support workspace',{exact:true}).locator('option').allTextContents();assert.deepEqual(options,['Choose a support workspace',['Synthetic client','Other tenant','In-house workspace'][i]]);
   await ticket.click();
   await inbox.getByLabel('Internal note (agents only)').check();await inbox.getByLabel('Reply',{exact:true}).fill('PRIVATE '+i);
   await inbox.getByRole('button',{name:'Send',exact:true}).click();await inbox.getByText('PRIVATE '+i,{exact:true}).waitFor();
   await inbox.getByLabel('Internal note (agents only)').uncheck();await inbox.getByLabel('Reply',{exact:true}).fill('Only site '+i+' public reply');
   await inbox.getByRole('button',{name:'Send',exact:true}).click();await frame.getByText('Support: Only site '+i+' public reply',{exact:true}).waitFor();
   for(const other of [1,2,3].filter(x=>x!==i+1)){
    const result=await inbox.evaluate(async w=>{const r=await fetch('/support-api.php?action=inbox&workspace='+w);return r.status},other);assert.equal(result,403);
   }
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
   assert.equal(await frame.locator('body').evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
   const dialogBox=await page.getByRole('dialog').boundingBox(),closeBox=await page.getByRole('button',{name:'Close support',exact:true}).boundingBox();
   assert.ok(closeBox.x>=dialogBox.x&&closeBox.x+closeBox.width<=dialogBox.x+dialogBox.width);assert.ok(closeBox.height>=44);
   assert.equal(await page.getByRole('heading',{name:'Client '+(i+1)+' public content'}).evaluate(x=>getComputedStyle(x).fontSize),'32px');
  }
  for(let i=0;i<3;i++){
   const frame=frames[i],text=await frame.locator('body').innerText();assert.doesNotMatch(text,/PRIVATE/);
   for(let j=0;j<3;j++)if(i!==j){assert.ok(!text.includes('Only site '+j));const status=await frame.locator('body').evaluate(async(_,d)=>{
    const r=await fetch('/support-api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},
     body:JSON.stringify({site:d.own.site,action:'visitor-history',visitor_transport:'cookie-v1',workspace:d.target.workspace_id,
      conversation:d.target.conversation_id,creation_id:d.own.creation_id,access_fingerprint:d.own.capability_hash})});return r.status;
   },{target:saved[j],own:saved[i]});assert.equal(status,404)}
   assert.equal(await frame.locator('body').evaluate(async()=>{const r=await fetch('/support-api.php?action=workspaces',{credentials:'omit'});return r.status}),401);
  }
  assert.deepEqual(JSON.parse(e.fixture('counts')).conversations.map(x=>[Number(x.workspace_id),Number(x.total)]),[[1,1],[2,1],[3,1]]);
  for(const request of e.traffic.filter(x=>['start','visitor-history','visitor-send'].includes(x.action)))assert.equal(request.hasCookie,true);
  for(const request of e.traffic.filter(x=>x.path==='/support-api.php'))assert.equal(request.allowOrigin,undefined);
  for(let i=0;i<3;i++)assert.ok(e.traffic.find(x=>x.site==='embed-site-00000'+(i+1)).csp.endsWith('frame-ancestors '+e.origins[i]));
  if(process.env.SUPPORT_SCREENSHOT_DIR){mkdirSync(process.env.SUPPORT_SCREENSHOT_DIR,{recursive:true});await pages[0].screenshot({path:join(process.env.SUPPORT_SCREENSHOT_DIR,'embed-'+width+'-'+color+'.png'),fullPage:true})}
 });
}

test('cross-origin keyboard dialog closes from the frame and retains an unsent draft',{timeout:45000},async t=>{
 const e=await environment(t,390),{page}=await e.client();const launcher=page.getByRole('button',{name:'Contact support',exact:true});
 await launcher.focus();await page.keyboard.press('Enter');const frame=page.frameLocator('dialog iframe');await frame.getByLabel('Topic',{exact:true}).waitFor();
 assert.equal(await page.getByRole('dialog',{name:'Support conversation',exact:true}).count(),1);
 for(let i=0;i<25&&!await frame.getByLabel('Message',{exact:true}).evaluate(x=>x===document.activeElement);i++){
  await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>Boolean(document.activeElement.closest('dialog'))),true);
 }
 assert.equal(await frame.getByLabel('Message',{exact:true}).evaluate(x=>x===document.activeElement),true);
 await page.keyboard.type('Keep this unsent draft');
 for(const key of [...Array(35).fill('Tab'),...Array(15).fill('Shift+Tab')]){
  await page.keyboard.press(key);const focus=await page.evaluate(()=>({inside:Boolean(document.activeElement.closest('dialog')),tag:document.activeElement.tagName,hasFocus:document.hasFocus()}));assert.equal(focus.inside,true,JSON.stringify({key,...focus}));
 }
 await frame.getByLabel('Message',{exact:true}).focus();
 await page.keyboard.press('Escape');await page.waitForFunction(()=>!document.querySelector('dialog').open);
 // The asynchronous native close event completes parent focus and ARIA independently of dialog.open.
 await page.waitForFunction(()=>document.activeElement?.getAttribute('aria-expanded')==='false'
    && document.activeElement?.textContent.includes('Contact support'));
 assert.equal(await launcher.evaluate(x=>x===document.activeElement),true);assert.equal(await launcher.getAttribute('aria-expanded'),'false');
 await launcher.click();await frame.getByLabel('Message',{exact:true}).waitFor();assert.equal(await frame.getByLabel('Message',{exact:true}).inputValue(),'Keep this unsent draft');
 assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,1);
 await frame.getByRole('button',{name:'Close support',exact:true}).click();await page.waitForFunction(()=>!document.querySelector('dialog').open);
 assert.equal(await launcher.evaluate(x=>x===document.activeElement),true);
});

test('embedded recovery download works inside the restricted frame and messages disclose no credentials',{timeout:45000},async t=>{
 const e=await environment(t),{page}=await e.client();
 await page.addInitScript(()=>{window.__supportMessages=[];window.addEventListener('message',e=>window.__supportMessages.push(e.data))});await page.reload();
 const frame=await e.open(page);await frame.getByText('Save or use a recovery code',{exact:true}).click();await frame.getByRole('button',{name:'Prepare a recovery code before the first message'}).click();
 await frame.getByLabel('Private recovery code',{exact:true}).waitFor();
 const kit=JSON.parse(await frame.getByLabel('Private recovery code',{exact:true}).inputValue());
 const download=page.waitForEvent('download');await frame.getByRole('button',{name:'Download recovery code',exact:true}).click();
 assert.deepEqual(JSON.parse(readFileSync(await (await download).path(),'utf8')),kit);
 await page.evaluate(site=>window.postMessage({type:'sitecritter-support-close',site},location.origin),'embed-site-000001');
 await page.evaluate(({site,origin})=>window.dispatchEvent(new MessageEvent('message',{origin,source:window,data:{type:'sitecritter-support-close',site}})),{site:'embed-site-000001',origin:e.support});
 await frame.locator('body').evaluate((_,origin)=>parent.postMessage({type:'sitecritter-support-close',site:'embed-site-000002'},origin),e.origins[0]);
 assert.equal(await page.getByRole('dialog').isVisible(),true);
 await frame.getByRole('button',{name:'Close support',exact:true}).click();await page.waitForFunction(()=>!document.querySelector('dialog').open);
 const messages=await page.evaluate(()=>window.__supportMessages);assert.ok(messages.length>=2);
 for(const message of messages){assert.deepEqual(Object.keys(message).sort(),['site','type']);assert.ok(!JSON.stringify(message).includes(kit.proof))}
});

test('offline and lost creation response retain one durable ticket after reconnect and reopening',{timeout:45000},async t=>{
 const e=await environment(t),{page,context}=await e.client(),frame=await e.open(page);
 await frame.getByLabel('Topic',{exact:true}).fill('Offline unique ticket');await frame.getByLabel('Message',{exact:true}).fill('Keep offline message');
 await context.setOffline(true);await frame.locator('#connection-status').filter({hasText:'Your browser is offline.'}).waitFor();
 await frame.getByRole('button',{name:'Send message',exact:true}).click();
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);assert.equal(await frame.getByLabel('Message',{exact:true}).inputValue(),'Keep offline message');
 await frame.getByLabel('Message',{exact:true}).fill('Edited before reconnect');
 await context.setOffline(false);
 await frame.locator('#connection-status').filter({hasText:'nothing is sent automatically'}).waitFor();
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
 const lost=e.loseStart();await frame.getByRole('button',{name:'Send message',exact:true}).click();await lost;
 await frame.locator('#status').filter({hasText:'Your message remains here.'}).waitFor();assert.equal(JSON.parse(e.fixture('counts')).messages,1);
 await frame.getByRole('button',{name:'Close support',exact:true}).click();await page.waitForFunction(()=>!document.querySelector('dialog').open);
 await page.getByRole('button',{name:'Contact support',exact:true}).click();assert.equal(await frame.getByLabel('Message',{exact:true}).inputValue(),'Edited before reconnect');
 await frame.getByRole('button',{name:'Send message',exact:true}).click();await frame.getByText('You: Edited before reconnect',{exact:true}).waitFor();
 assert.equal(JSON.parse(e.fixture('counts')).messages,1);assert.deepEqual(JSON.parse(e.fixture('counts')).conversations.map(x=>Number(x.total)),[1]);
});

test('host CSP and widget ancestor policy fail closed with an ordinary new-tab fallback',{timeout:45000},async t=>{
 const e=await environment(t);
 for(const path of ['/script-blocked','/style-blocked']){
  const {page}=await e.client(0,path);const link=page.getByRole('link',{name:'Contact support',exact:true});await link.waitFor();
  assert.equal(await link.getAttribute('target'),'_blank');assert.ok((await link.getAttribute('rel')).includes('noopener'));
  assert.equal(await page.getByRole('button',{name:'Contact support',exact:true}).count(),0);
  const popup=page.waitForEvent('popup');await link.click();const standalone=await popup;await standalone.getByLabel('Topic',{exact:true}).waitFor();
  assert.equal(await standalone.evaluate(()=>window.opener),null);assert.equal(await standalone.evaluate(()=>document.referrer),'');await standalone.close();
 }
 for(const [index,path] of [[0,'/frame-blocked'],[1,'/wrong-site']]){
  const {page}=await e.client(index,path);await page.clock.install();await page.getByRole('button',{name:'Contact support',exact:true}).click();
  await page.clock.runFor(8500);await page.getByRole('status').filter({hasText:'Support could not be opened.'}).waitFor();
  assert.equal(await page.frameLocator('dialog iframe').getByLabel('Topic',{exact:true}).count(),0);
  await page.getByRole('button',{name:'Close support',exact:true}).click();
 }
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
 const wrongSite=e.traffic.filter(x=>x.path==='/support-widget.php').at(-1);assert.equal(wrongSite.responseStatus,200);assert.ok(wrongSite.csp.endsWith('frame-ancestors '+e.origins[0]));
 assert.deepEqual(await e.rawRequest('POST',e.origins[0]),{status:403,allowOrigin:undefined});
 assert.deepEqual(await e.rawRequest('OPTIONS',e.origins[0]),{status:405,allowOrigin:undefined});
 await assert.rejects(e.rawRequest('OPTIONS',e.origins[0],'not-a-fixture.test'),{code:'ERR_TLS_CERT_ALTNAME_INVALID'});
});

test('a browser without native dialog keeps the contact link without loading a frame',{timeout:30000},async t=>{
 const e=await environment(t),context=await e.context();await context.addInitScript(()=>{HTMLDialogElement.prototype.showModal=undefined});
 const page=await context.newPage();await page.goto(e.origins[0]);await page.getByRole('link',{name:'Contact support',exact:true}).waitFor();
 assert.equal(await page.locator('iframe').count(),0);assert.equal(await page.getByRole('button',{name:'Contact support',exact:true}).count(),0);
 assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,0);
});

test('a noisy client start quota does not consume another client site quota',{timeout:30000},async t=>{
 const e=await environment(t),a=await e.client(0),b=await e.client(1),frameA=await e.open(a.page),frameB=await e.open(b.page);
 const start=async(frame,site)=>frame.locator('body').evaluate(async(_,site)=>{
  const capability=Array.from(crypto.getRandomValues(new Uint8Array(32)),n=>n.toString(16).padStart(2,'0')).join('');
  const r=await fetch('/support-api.php',{method:'POST',credentials:'omit',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({action:'start',site,capability,client_id:crypto.randomUUID(),subject:'Synthetic quota',body:'Synthetic quota message'})});return r.status;
 },site);
 for(let i=0;i<6;i++)assert.equal(await start(frameA,'embed-site-000001'),201);
 assert.equal(await start(frameA,'embed-site-000001'),429);
 assert.equal(await start(frameB,'embed-site-000002'),201);
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations.map(x=>[Number(x.workspace_id),Number(x.total)]),[[1,6],[2,1]]);
});

test('an unavailable widget keeps host content usable and offers an explicit retry',{timeout:30000},async t=>{
 const e=await environment(t),{page}=await e.client();e.outage();await page.clock.install();await page.getByRole('button',{name:'Contact support',exact:true}).click();
 await page.clock.runFor(8500);await page.getByRole('status').filter({hasText:'Support could not be opened.'}).waitFor();
 assert.equal(await page.getByRole('button',{name:'Retry opening support',exact:true}).isVisible(),true);
 assert.equal(await page.getByRole('link',{name:'Open support in a new tab',exact:true}).isVisible(),true);
 await page.getByRole('button',{name:'Close support',exact:true}).click();assert.equal(await page.getByRole('heading',{name:'Client 1 public content'}).isVisible(),true);
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
});

async function markedLink(page,{name='Page support link',site='embed-site-000001',href,marked=true,target='_blank'}){
 await page.evaluate(({name,site,href,marked,target})=>{
  const anchor=document.createElement('a');anchor.id='host-link-'+name.replace(/\W/g,'-');
  anchor.href=href;anchor.target=target;anchor.rel='noopener noreferrer';
  if(marked)anchor.dataset.sitecritterSupport=site;
  const text=document.createElement('span');text.textContent=name;anchor.append(text);
  document.querySelector('main').append(anchor);
 },{name,site,href,marked,target});
 return page.getByRole('link',{name,exact:true});
}
for(const width of [390,1280])test('marked page links reuse the lazy dialog and return focus to their opener at '+width,{timeout:45000},async t=>{
 const e=await environment(t,width,width===390?'dark':'light'),{page}=await e.client();
 const launcher=page.getByRole('button',{name:'Contact support',exact:true});await launcher.waitFor();
 await page.evaluate(()=>{window.supportCloseEvents=0;document.querySelector('dialog').addEventListener('close',()=>window.supportCloseEvents++)});
 const first=await markedLink(page,{name:'Footer support',href:e.support+'/support-widget.php?site=embed-site-000001'});
 assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,0);
 if(width===390)await first.locator('span').click();else{await first.focus();await page.keyboard.press('Enter')}
 assert.equal(await page.locator('dialog').evaluate(node=>node.open),true,'An explicit matching page link opens the installed dialog.');
 const frame=page.frameLocator('dialog iframe');await frame.getByLabel('Topic',{exact:true}).waitFor();
 await page.waitForFunction(()=>document.querySelector('.sitecritter-support-status').textContent==='');
 await frame.getByLabel('Message',{exact:true}).fill('Keep the draft across page launchers');
 assert.equal(await launcher.getAttribute('aria-expanded'),'true');
 await page.locator('dialog').getByRole('button',{name:'Close support',exact:true}).click();
 await page.waitForFunction(()=>!document.querySelector('dialog').open&&window.supportCloseEvents===1);
 assert.equal(await first.evaluate(node=>node===document.activeElement),true);
 const second=await markedLink(page,{name:'Help section support',href:e.support+'/support-widget.php?site=embed-site-000001'});
 await second.click();await frame.getByLabel('Message',{exact:true}).waitFor();
 assert.equal(await frame.getByLabel('Message',{exact:true}).inputValue(),'Keep the draft across page launchers');
 assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,1,'Additional explicit page links reuse the same iframe.');
 await second.evaluate(node=>node.remove());
 await frame.getByRole('button',{name:'Close support',exact:true}).click();
 await page.waitForFunction(()=>!document.querySelector('dialog').open&&window.supportCloseEvents===2);
 assert.equal(await launcher.evaluate(node=>node===document.activeElement),true,'A removed opener falls back to the generated launcher.');
 const hidden=await markedLink(page,{name:'Hidden opener support',href:e.support+'/support-widget.php?site=embed-site-000001'});
 await hidden.click();await frame.getByLabel('Message',{exact:true}).waitFor();
 await hidden.evaluate(node=>{node.style.visibility='hidden'});
 await frame.getByRole('button',{name:'Close support',exact:true}).click();await page.waitForFunction(()=>!document.querySelector('dialog').open&&window.supportCloseEvents===3);
 assert.equal(await launcher.evaluate(node=>node===document.activeElement),true,'A hidden nonfocusable opener also falls back to the launcher.');

 assert.equal(await page.getByRole('heading',{name:'Client 1 public content',exact:true}).isVisible(),true);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
});

test('links-only placement preserves host links, lazy reuse, and separate client and in-house entry points',{timeout:45000},async t=>{
 const e=await environment(t,390,'dark');
 const a=await e.client(0,'/links-only'),b=await e.client(1,'/links-only-blank',a.context),inHouse=await e.client(2,'/',a.context);
 for(const {page} of [a,b]){
  await page.locator('dialog').waitFor({state:'attached'});
  assert.equal(await page.getByRole('button',{name:'Contact support',exact:true}).count(),0);
  assert.equal(await page.locator('dialog iframe').getAttribute('src'),null);
 }
 await inHouse.page.getByRole('button',{name:'Contact support',exact:true}).waitFor();
 assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,0);
 const direct=a.page.getByRole('link',{name:'Contact support',exact:true});
 assert.equal(await direct.isVisible(),true);
 assert.equal(await direct.getAttribute('target'),'_blank');
 assert.equal(await a.page.locator('.sitecritter-support-fallback').count(),0);
 assert.equal(await b.page.getByRole('link',{name:'Contact support',exact:true}).count(),0);
 const added=await markedLink(a.page,{name:'Help in the page',href:e.support+'/support-widget.php?site=embed-site-000001'});
 await added.press('Enter');
 const frameA=a.page.frameLocator('dialog iframe');await frameA.getByLabel('Message',{exact:true}).fill('Client A unsent draft');
 await a.page.waitForFunction(()=>document.querySelector('.sitecritter-support-status').textContent==='');
 await added.evaluate(node=>node.remove());
 await a.page.locator('dialog').getByRole('button',{name:'Close support',exact:true}).click();
 await a.page.waitForFunction(()=>document.activeElement?.textContent==='Contact support'&&!document.querySelector('dialog').open);
 assert.equal(await direct.evaluate(node=>node===document.activeElement),true);
 await direct.press('Enter');
 assert.equal(await frameA.getByLabel('Message',{exact:true}).inputValue(),'Client A unsent draft');
 const bLink=await markedLink(b.page,{name:'Client B support',site:'embed-site-000002',href:e.support+'/support-widget.php?site=embed-site-000002'});
 await bLink.press('Enter');
 const frameB=b.page.frameLocator('dialog iframe');assert.equal(await frameB.getByLabel('Message',{exact:true}).inputValue(),'');
 const frameC=await e.open(inHouse.page);assert.equal(await frameC.getByLabel('Message',{exact:true}).inputValue(),'');
 assert.deepEqual(e.traffic.filter(x=>x.path==='/support-widget.php').map(x=>x.site),['embed-site-000001','embed-site-000002','embed-site-000003']);
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
});

test('links-only placement leaves the exact ordinary link available when enhancement is blocked',{timeout:30000},async t=>{
 const e=await environment(t),{page}=await e.client(0,'/links-only-style-blocked');
 const link=page.getByRole('link',{name:'Contact support',exact:true});await link.waitFor();
 assert.equal(await page.locator('dialog,iframe,.sitecritter-support-toggle').count(),0);
 const popup=page.waitForEvent('popup');await link.press('Enter');const external=await popup;
 await external.getByLabel('Topic',{exact:true}).waitFor();
 assert.equal(new URL(external.url()).searchParams.get('site'),'embed-site-000001');
 assert.equal(await external.evaluate(()=>window.opener),null);
});
for(const variant of ['modified','unmarked','foreign','named-target'])test('page support link keeps ordinary navigation for '+variant,{timeout:30000},async t=>{
 const e=await environment(t),{page}=await e.client();
 await page.getByRole('button',{name:'Contact support',exact:true}).waitFor();
 const site=variant==='foreign'?'embed-site-000002':'embed-site-000001';
 const link=await markedLink(page,{name:'Ordinary support navigation',site,href:e.support+'/support-widget.php?site='+site,
  marked:variant!=='unmarked',target:variant==='named-target'?'support-help-window':'_blank'});
 const popup=variant==='modified'?page.context().waitForEvent('page'):page.waitForEvent('popup');await link.click(variant==='modified'?{modifiers:['Control']}:{});
 const external=await popup;await external.getByLabel('Topic',{exact:true}).waitFor();
 assert.equal(new URL(external.url()).searchParams.get('site'),site);
 assert.equal(await page.locator('dialog').evaluate(node=>node.open),false);
 assert.equal(await page.locator('dialog iframe').getAttribute('src'),null,'Ordinary navigation does not load the embedded frame.');
 await external.close();assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
});

test('page support link respects host cancellation and unavailable enhancement fallback',{timeout:30000},async t=>{
 const e=await environment(t),{page}=await e.client();await page.getByRole('button',{name:'Contact support',exact:true}).waitFor();
 const link=await markedLink(page,{name:'Host-controlled support',href:e.support+'/support-widget.php?site=embed-site-000001'});
 await link.evaluate(node=>node.addEventListener('click',event=>event.preventDefault()));
 await link.click();assert.equal(await page.locator('dialog').evaluate(node=>node.open),false);
 assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,0);
 const blocked=await e.client(0,'/style-blocked');
 const fallback=await markedLink(blocked.page,{name:'Unenhanced support',href:e.support+'/support-widget.php?site=embed-site-000001'});
 const popup=blocked.page.waitForEvent('popup');await fallback.click();const external=await popup;
 await external.getByLabel('Topic',{exact:true}).waitFor();await external.close();
 assert.equal(await blocked.page.locator('dialog').count(),0);assert.equal(await blocked.page.locator('iframe').count(),0);
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
});

test('partitioned visitor access cookie persists in the embed without becoming script-readable or top-level access',async t=>{
 const e=await environment(t),{context,page}=await e.client(0);
 const frame=await e.open(page),site='embed-site-000001',creation='fixture-chips-creation';
 const send=async(target,action,data={})=>target.evaluate(async(_,{site,action,data})=>{
  const r=await fetch('/support-api.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({site,action,visitor_transport:'cookie-v1',...data})});
  return {status:r.status,body:await r.json()};
 },{site,action,data});
 const body=frame.locator('body');
 assert.deepEqual((await send(body,'visitor-cookie-status')).body,{state:'unavailable'});
 assert.equal((await send(body,'visitor-cookie-init',{creation_id:creation})).status,200);
 assert.equal((await send(body,'visitor-cookie-status')).body.state,'pending');
 assert.ok(!(await body.evaluate(()=>document.cookie)).includes('__Host-sc-visitor-'));
 const start=await send(body,'start',{client_id:creation,subject:'Cookie fixture',body:'Synthetic embed'});
 assert.equal(start.status,201);
 const top=await context.newPage();await top.goto(e.support+'/support-widget.php?site='+site);
 assert.deepEqual((await send(top.locator('body'),'visitor-cookie-status')).body,{state:'unavailable'});
 await page.reload();
 await page.getByRole('button',{name:'Contact support',exact:true}).click();
 const again=page.frameLocator('dialog iframe');
 await again.getByText('You: Synthetic embed',{exact:true}).waitFor();
 await again.getByLabel('Topic',{exact:true}).waitFor({state:'hidden'});
 await page.waitForFunction(()=>document.querySelector('.sitecritter-support-status').textContent==='');
 const saved=await send(again.locator('body'),'visitor-cookie-status');
 assert.equal(saved.body.state,'active');assert.equal(saved.body.conversation_id,start.body.id);
 assert.equal((await send(again.locator('body'),'visitor-history',{
  workspace:start.body.workspace_id,conversation:start.body.id,creation_id:creation,access_fingerprint:saved.body.capability_hash
 })).body.messages[0].body,'Synthetic embed');
});

test('widget migrates a saved legacy conversation only after verifying the browser cookie',async t=>{
 const e=await environment(t),{page}=await e.client(0),frame=await e.open(page);
 const site='embed-site-000001',legacy='a'.repeat(64);
 await frame.locator('body').evaluate(async(_,{site,legacy})=>{
  const creationId='legacy-fixture-creation';
  const r=await fetch('/support-api.php',{method:'POST',credentials:'omit',headers:{'Content-Type':'application/json'},
   body:JSON.stringify({action:'start',site,client_id:creationId,capability:legacy,subject:'Old stored ticket',body:'Previously saved'})});
  if(!r.ok)throw Error('Fixture could not create old access.');
  const ticket=await r.json();
  localStorage.setItem('sc-support:'+site,JSON.stringify({creationId,capability:legacy,workspace:ticket.workspace_id,
   conversation:ticket.id,expires:ticket.access_expires*1000}));
 },{site,legacy});
 await page.reload();const reopened=await e.open(page);
 await reopened.getByText('You: Previously saved',{exact:true}).waitFor();
 const storage=await reopened.locator('body').evaluate((_,site)=>localStorage.getItem('sc-support:'+site),site);
 assert.equal(storage,null);
 assert.equal(JSON.parse(e.fixture('counts')).messages,1);
});

test('widget never persists a new bearer if browser cookies are unavailable',async t=>{
 const e=await environment(t,390,'light',{blockVisitorCookie:true}),{page}=await e.client(0),frame=await e.open(page);
 await frame.getByLabel('Topic',{exact:true}).fill('Memory-only ticket');
 await frame.getByLabel('Message',{exact:true}).fill('Still sent safely');
 await frame.getByRole('button',{name:'Send message',exact:true}).click();
 await frame.locator('#status').filter({hasText:'keep this page open to retain access'}).waitFor();
 await frame.getByText('You: Still sent safely',{exact:true}).waitFor();
 assert.equal(await frame.locator('body').evaluate(()=>localStorage.getItem('sc-support:embed-site-000001')),null);
 await page.reload();const reopened=await e.open(page);
 assert.equal(await reopened.getByText('You: Still sent safely',{exact:true}).isVisible(),false);
 assert.equal(JSON.parse(e.fixture('counts')).messages,1);
});

for(const [width,scale,color] of [[320,'200%','dark'],[390,'200%','light'],[768,'200%','dark'],[1280,'200%','light'],[320,'100%','light'],[390,'100%','dark'],[1280,'100%','light']])test('Embedded support privacy guidance and native controls remain readable at '+width+'px '+scale,{timeout:45000},async t=>{
 const e=await environment(t,width,color),{page}=await e.client(),launcher=page.getByRole('button',{name:'Contact support',exact:true});
 await page.evaluate(scale=>document.documentElement.style.fontSize=scale,scale);
 await launcher.focus();await page.keyboard.press('Enter');
 const frame=page.frameLocator('dialog iframe');await frame.getByLabel('Topic',{exact:true}).waitFor();
 await page.waitForFunction(()=>document.querySelector('.sitecritter-support-status').textContent==='');
 await frame.locator('body').evaluate((_,scale)=>document.documentElement.style.fontSize=scale,scale);
 await frame.locator('body').evaluate(()=>document.fonts.ready);
 const measureFrame=()=>frame.locator('body').evaluate(root=>{
  const fragments=[],clipped=[],shortControls=[];
  for(const section of root.querySelectorAll('header,#status,main>section')){
   const box=section.getBoundingClientRect(),style=getComputedStyle(section),capacity=section.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd),walk=document.createTreeWalker(section,NodeFilter.SHOW_TEXT);
   while(walk.nextNode()){
    const node=walk.currentNode,el=node.parentElement;
    if(!el?.closest('h1,h2,label,p,button,summary')||!el.checkVisibility()||el.closest('[hidden],script,style'))continue;
    for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
     const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
     const rects=[...range.getClientRects()].filter(r=>r.width>0),wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
     if(rects.length>1&&wordWidth<=innerWidth-24)fragments.push({word:word[0],lines:rects.length,wordWidth,capacity,owner:el.id||el.tagName});
     if(rects.some(r=>r.left<box.left-1||r.right>box.right+1||r.left<0||r.right>innerWidth))clipped.push(word[0]);
    }
   }
   for(const el of section.querySelectorAll('button,input,textarea,summary')){
    if(!el.checkVisibility()||el.type==='hidden')continue;
    const rect=el.getBoundingClientRect();
    if(rect.width<24||rect.height<44)shortControls.push({id:el.id,w:rect.width,h:rect.height});
   }
  }
  const rootFont=parseFloat(getComputedStyle(document.documentElement).fontSize),submit=root.querySelector('#message-form button[type=submit]'),main=root.querySelector('main');
  return {fragments,clipped,shortControls,viewport:innerWidth,rootFont,
   submitFont:parseFloat(getComputedStyle(submit).fontSize),
   submitPad:parseFloat(getComputedStyle(submit).paddingInlineStart),mainPad:parseFloat(getComputedStyle(main).paddingInlineStart),
   submitColor:getComputedStyle(submit).backgroundColor,headerColor:getComputedStyle(root.querySelector('header')).backgroundColor};
 });
 const measure=await measureFrame();
 const outer=await page.getByRole('dialog').evaluate(root=>{
  const box=root.getBoundingClientRect(),fragments=[],clipped=[];
  for(const el of root.querySelectorAll('h2,button,a,p')){
   if(!el.checkVisibility()||el.closest('[hidden]'))continue;
   const walk=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);
   while(walk.nextNode()){
    const node=walk.currentNode;
    for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
     const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
     const rects=[...range.getClientRects()].filter(r=>r.width>0),wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
     if(rects.length>1&&wordWidth<=root.clientWidth-24)fragments.push({word:word[0],lines:rects.length,wordWidth,owner:el.tagName});
     if(rects.some(r=>r.left<box.left-1||r.right>box.right+1))clipped.push(word[0]);
    }
   }
  }
  const heading=root.querySelector('.sitecritter-support-heading'),title=heading.querySelector('h2'),close=heading.querySelector('button');
  return {fragments,clipped,width:root.clientWidth,viewport:innerWidth,rootFont:parseFloat(getComputedStyle(document.documentElement).fontSize),
    titleFont:parseFloat(getComputedStyle(title).fontSize),wrap:getComputedStyle(heading).flexWrap,closeHeight:close.getBoundingClientRect().height,
    titleBottom:title.getBoundingClientRect().bottom,closeTop:close.getBoundingClientRect().top};
 });
 assert.deepEqual({outer:outer.fragments,inner:measure.fragments},{outer:[],inner:[]},'Ordinary embedded support words should not fragment: '+JSON.stringify({outer,measure}));
 assert.deepEqual({outer:outer.clipped,inner:measure.clipped},{outer:[],inner:[]},'No clipped embedded support words: '+JSON.stringify({outer,measure}));
 assert.deepEqual(measure.shortControls,[]);
 assert.equal(measure.submitFont,measure.rootFont);
 assert.equal(measure.submitColor,measure.headerColor);
 assert.equal(outer.titleFont,outer.rootFont);
 assert.ok(outer.closeHeight>=44);
 if(width<=390&&scale==='200%'){
  assert.equal(outer.wrap,'wrap');assert.ok(outer.closeTop>=outer.titleBottom);
  assert.ok(measure.mainPad<.65*measure.rootFont&&measure.submitPad<1.15*measure.rootFont);
 }else{
  assert.equal(outer.wrap,'nowrap');assert.ok(outer.closeTop<outer.titleBottom);
  assert.ok(Math.abs(measure.submitPad-1.15*measure.rootFont)<.1);
 }
 const recovery=frame.locator('#recovery-details');
 await recovery.locator('summary').focus();await page.keyboard.press('Enter');
 assert.equal(await recovery.evaluate(el=>el.open),true);
 const expanded=await measureFrame();
 assert.deepEqual(expanded.fragments,[],'Recovery guidance stays whole: '+JSON.stringify(expanded));
 assert.deepEqual(expanded.clipped,[]);
 assert.deepEqual(expanded.shortControls,[]);
 await recovery.locator('summary').focus();await page.keyboard.press('Enter');
 assert.equal(await recovery.evaluate(el=>el.open),false);
 assert.equal(await frame.locator('#support-message-note').innerText(),'Describe what you need help with. Don’t include passwords or send payment details.');
 assert.ok(await frame.locator('body').evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 const message=frame.getByLabel('Message',{exact:true});
 await message.fill('Synthetic unsent layout check');
 await message.focus();await page.keyboard.press('Escape');
 await page.waitForFunction(()=>document.activeElement?.getAttribute('aria-expanded')==='false');
 assert.equal(await launcher.evaluate(el=>el===document.activeElement),true);
 await launcher.focus();await page.keyboard.press('Enter');
 assert.equal(await message.inputValue(),'Synthetic unsent layout check');
 assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,1);
 assert.equal(e.traffic.filter(x=>['start','visitor-send','recover'].includes(x.action)).length,0);
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
 await frame.getByRole('button',{name:'Close support',exact:true}).click();
 await page.waitForFunction(()=>document.activeElement?.getAttribute('aria-expanded')==='false');
 assert.equal(await launcher.evaluate(el=>el===document.activeElement),true);
});

for (const theme of ['light', 'dark']) {
 test('Visitor controls have discernible boundaries across all site brands in '+theme,{timeout:45000},async t=>{
  const e=await environment(t,390,theme);
  for(let i=0;i<3;i++){
   const {page}=await e.client(i),launcher=page.getByRole('button',{name:'Contact support',exact:true});
   await launcher.focus();await page.keyboard.press('Enter');
   const frame=page.frameLocator('dialog iframe');
   await frame.getByLabel('Topic',{exact:true}).waitFor();
   async function boundaries(controls){
    for(const control of controls){
     const colors=await control.evaluate(el=>{
      const rgb=value=>{
       const match=value.match(/^rgba?\((\d+), (\d+), (\d+)(?:, ([\d.]+))?\)$/);
       if(!match)throw new Error('Expected RGB color: '+value);
       return [Number(match[1]),Number(match[2]),Number(match[3]),Number(match[4]??1)];
      };
      const s=getComputedStyle(el);
      let parent=el.parentElement,outer=rgb(getComputedStyle(parent).backgroundColor);
      while(outer[3]===0&&parent.parentElement){parent=parent.parentElement;outer=rgb(getComputedStyle(parent).backgroundColor);}
      return {outer,inner:rgb(s.backgroundColor),border:rgb(s.borderTopColor),name:el.id||el.textContent.trim(),filled:el.matches('#message-form button[type=submit]')};
     });
     assert.ok(contrast(colors.border,colors.outer)>=3,JSON.stringify(colors));
     if(!colors.filled)assert.ok(contrast(colors.border,colors.inner)>=3,JSON.stringify(colors));
    }
   }
   const topic=frame.getByLabel('Topic',{exact:true}),message=frame.getByLabel('Message',{exact:true});
   const send=frame.getByRole('button',{name:'Send message',exact:true});
   await boundaries([topic,message,send,frame.getByRole('button',{name:'Start a different conversation',exact:true})]);
   const brand=await send.evaluate(button=>{
    const s=getComputedStyle(button);
    return {background:s.backgroundColor,header:getComputedStyle(document.querySelector('header')).backgroundColor,
     foreground:s.color};
   });
   assert.equal(brand.background,brand.header);
   const rgb=value=>value.match(/[\d.]+/g).map(Number);
   assert.ok(contrast(rgb(brand.foreground),rgb(brand.background))>=4.5);
   await topic.focus();assert.ok(await topic.evaluate(el=>el===document.activeElement&&getComputedStyle(el).outlineWidth==='3px'));
   const recovery=frame.locator('#recovery-details');
   await recovery.locator('summary').focus();await page.keyboard.press('Enter');
   assert.ok(await recovery.evaluate(el=>el.open));
   await boundaries([frame.getByLabel('Your saved recovery code',{exact:true}),
    frame.getByRole('button',{name:'Prepare a recovery code before the first message',exact:true}),
    frame.getByRole('button',{name:'Recover this conversation',exact:true}),
    frame.getByRole('button',{name:'Discard pending recovery retry',exact:true})]);
   await recovery.locator('summary').focus();await page.keyboard.press('Enter');assert.equal(await recovery.evaluate(el=>el.open),false);
   // The user's forced color palette still supplies its own visible field boundary.
   await page.emulateMedia({forcedColors:'active'});
   await boundaries([topic,message]);
   await page.emulateMedia({forcedColors:'none'});
   await message.fill('Synthetic unsent accessibility check');
   await message.focus();await page.keyboard.press('Escape');
   await page.waitForFunction(()=>document.activeElement?.getAttribute('aria-expanded')==='false');
   assert.ok(await launcher.evaluate(el=>el===document.activeElement));
   await launcher.focus();await page.keyboard.press('Enter');
   assert.equal(await message.inputValue(),'Synthetic unsent accessibility check');
   await frame.getByRole('button',{name:'Close support',exact:true}).click();
   await page.waitForFunction(()=>document.activeElement?.getAttribute('aria-expanded')==='false');
   assert.ok(await launcher.evaluate(el=>el===document.activeElement));
  }
  assert.equal(e.traffic.filter(x=>x.path==='/support-widget.php').length,3);
  assert.equal(e.traffic.filter(x=>['start','visitor-send','recover'].includes(x.action)).length,0);
  assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
 });
}

for(const theme of ['light','dark']){
 test('Outer launcher keyboard focus contrasts with independent client surfaces in '+theme,{timeout:30000},async t=>{
  const e=await environment(t,390,theme),{page}=await e.client();
  const launcher=page.getByRole('button',{name:'Contact support',exact:true});
  await launcher.waitFor();
  for(const hostBackground of theme==='light'?['#101923','#ffffff','#767676']:['#ffffff','#101923','#767676']){
   // Client authors choose the surface independently of browser preference.
   await page.evaluate(color=>{document.body.style.backgroundColor=color},hostBackground);
   const hostLink=page.getByRole('link',{name:'Outside dialog link',exact:true});await hostLink.focus();
   for(let i=0;i<15&&!await launcher.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
   const ring=await launcher.evaluate(el=>{
    const s=getComputedStyle(el),rect=el.getBoundingClientRect();
    return {active:el===document.activeElement,host:getComputedStyle(document.body).backgroundColor,
     outline:s.outlineColor,width:parseFloat(s.outlineWidth),offset:parseFloat(s.outlineOffset),
     shadow:s.boxShadow,contained:rect.left>=6&&rect.right<=innerWidth-6&&rect.top>=6&&rect.bottom<=innerHeight-6};
   });
   assert.ok(ring.active&&ring.contained);
   const rgb=value=>value.match(/[\d.]+/g).map(Number);
   const shadow=ring.shadow.match(/^(rgb\([^)]+\)) 0px 0px 0px ([\d.]+)px$/);
   const outerContrast=contrast(rgb(ring.outline),rgb(ring.host));
   const innerContrast=shadow?contrast(rgb(shadow[1]),rgb(ring.host)):0;
   assert.ok(Math.max(outerContrast,innerContrast)>=3,JSON.stringify({theme,hostBackground,ring,outerContrast,innerContrast}));
   assert.ok(ring.width>=3&&ring.offset>=3&&shadow&&Number(shadow[2])>=3);
  }
  await page.emulateMedia({forcedColors:'active'});
  const forced=await launcher.evaluate(el=>{const s=getComputedStyle(el);return {active:el===document.activeElement,style:s.outlineStyle,width:parseFloat(s.outlineWidth),shadow:s.boxShadow};});
  assert.ok(forced.active&&forced.style==='solid'&&forced.width>=3&&forced.shadow==='none');
  await page.emulateMedia({forcedColors:'none'});
  await page.keyboard.press('Enter');const frame=page.frameLocator('dialog iframe');
  await frame.getByLabel('Topic',{exact:true}).waitFor();
  await frame.getByRole('button',{name:'Close support',exact:true}).click();
  await page.waitForFunction(()=>document.activeElement?.getAttribute('aria-expanded')==='false');
  assert.ok(await launcher.evaluate(el=>el===document.activeElement));
  assert.equal(e.traffic.filter(x=>['start','visitor-send','recover'].includes(x.action)).length,0);
  assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
 });
}

for(const [width,scale,color] of [[320,'200%','dark'],[390,'200%','light'],[768,'200%','dark'],[1024,'200%','light'],[1280,'200%','dark'],[320,'100%','light'],[390,'100%','dark'],[1280,'100%','light']])test('Agent inbox intro and workspace controls remain readable at '+width+'px '+scale,{timeout:45000},async t=>{
 const e=await environment(t,width,color),agent=await e.context(1),page=await agent.newPage();
 await page.goto(e.support+'/support/?workspace=1');
 const workspace=page.getByLabel('Support workspace',{exact:true});
 await page.waitForFunction(()=>document.querySelector('#workspace')?.options.length===2);
 assert.deepEqual(await workspace.locator('option').allTextContents(),['Choose a support workspace','Synthetic client']);
 assert.equal(await workspace.inputValue(),'1');
 await page.evaluate(scale=>document.documentElement.style.fontSize=scale,scale);
 await page.evaluate(()=>document.fonts.ready);
 await page.locator('.support-mascot').evaluate(img=>img.decode());
 const measure=await page.locator('main').evaluate(root=>{
  const fragments=[],clipped=[],invalidControls=[];
  for(const card of root.querySelectorAll('.support-intro,.support-toolbar,.support-grid>.support-panel')){
   const box=card.getBoundingClientRect(),style=getComputedStyle(card),capacity=card.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd);
   const walk=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
   while(walk.nextNode()){
    const node=walk.currentNode,el=node.parentElement;
    if(!el?.closest('h1,h2,h3,p,a,label,button,summary')||!el.checkVisibility()||el.closest('[hidden],script,style,svg'))continue;
    for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
     const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
     const rects=[...range.getClientRects()].filter(r=>r.width>0),wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
     if(rects.length>1&&wordWidth<=innerWidth-32)fragments.push({word:word[0],lines:rects.length,wordWidth,capacity,owner:el.id||el.className||el.tagName});
     if(rects.some(r=>r.left<box.left-1||r.right>box.right+1||r.left<0||r.right>innerWidth))clipped.push({word:word[0],owner:el.id||el.className||el.tagName});
    }
   }
   for(const el of card.querySelectorAll('button,select,input:not([type="checkbox"]):not([type="radio"]),textarea')){
    if(!el.checkVisibility()||el.type==='hidden')continue;
    const rect=el.getBoundingClientRect();
    if(rect.width<24||rect.height<44||rect.left<box.left-1||rect.right>box.right+1)invalidControls.push({control:el.id||el.textContent,w:rect.width,h:rect.height});
   }
  }
  const intro=root.querySelector('.support-intro'),art=intro.querySelector('.support-mascot'),title=intro.querySelector('h1');
  return {fragments,clipped,invalidControls,viewport:innerWidth,grid:getComputedStyle(intro).gridTemplateColumns,artWidth:art.clientWidth,headingFont:parseFloat(getComputedStyle(title).fontSize),rootFont:parseFloat(getComputedStyle(document.documentElement).fontSize),introPadding:parseFloat(getComputedStyle(intro).paddingInlineStart),titleBottom:title.getBoundingClientRect().bottom,artTop:art.getBoundingClientRect().top};
 });
 assert.deepEqual(measure.fragments,[],'Ordinary inbox wording should not fragment: '+JSON.stringify(measure));
 assert.deepEqual(measure.clipped,[],'Inbox wording should not clip: '+JSON.stringify(measure));
 assert.deepEqual(measure.invalidControls,[],'Inbox controls remain contained and usable: '+JSON.stringify(measure));
 if(width<=390){
  assert.equal(measure.headingFont,2*measure.rootFont);
  assert.ok(measure.artTop>=measure.titleBottom);
  if(scale==='200%')assert.ok(measure.introPadding<measure.rootFont);
  else assert.ok(measure.introPadding>=measure.rootFont);
 }
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 assert.equal(await page.getByRole('heading',{name:'Support inbox',exact:true}).count(),1);
 assert.equal(await page.getByRole('navigation',{name:'Support tickets',exact:true}).count(),1);
 assert.equal(await page.getByRole('heading',{name:'Select a ticket',exact:true}).count(),1);
 assert.equal(await page.getByText('Notifications are off for this window.',{exact:true}).count(),1);
 assert.equal(await page.evaluate(async()=>{const r=await fetch('/support-api.php?action=inbox&workspace=2');return r.status}),403);
 assert.deepEqual(JSON.parse(e.fixture('counts')).conversations,[]);
 assert.equal(e.traffic.filter(x=>['start','visitor-send','recover','reply','assign','close'].includes(x.action)).length,0);
});
