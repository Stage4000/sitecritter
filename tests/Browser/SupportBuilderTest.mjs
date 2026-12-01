import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn,spawnSync} from 'node:child_process';
import {once} from 'node:events';
import {mkdtempSync,writeFileSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
import net from 'node:net';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const root=fileURLToPath(new URL('../..',import.meta.url)),password='Synthetic builder current password';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'})});
after(async()=>{await browser?.close()});
async function environment(t,width=390){
 const dir=mkdtempSync(join(tmpdir(),'sc-builder-widget-'));writeFileSync(join(dir,'.support-builder-fixture'),'synthetic');
 const fixture=(...args)=>{const r=spawnSync('php',[join(root,'tests/Fixtures/SupportBuilder.php'),dir,...args],{encoding:'utf8'});assert.equal(r.status,0,r.stderr);return r.stdout};fixture('seed');
 const probe=net.createServer();probe.listen(0,'127.0.0.1');await once(probe,'listening');const port=probe.address().port;await new Promise(r=>probe.close(r));
 const origin='http://127.0.0.1:'+port,child=spawn('php',['-d','opcache.jit=0','-d','opcache.jit_buffer_size=0','-d','display_errors=0','-d','session.save_path='+dir,'-S','127.0.0.1:'+port,join(root,'tests/Fixtures/SupportBuilder.php')],{env:{...process.env,SUPPORT_BUILDER_FIXTURE:dir,SUPPORT_BUILDER_FIXTURE_ORIGIN:origin},stdio:['ignore','ignore','pipe']});
 let errors='';child.stderr.on('data',v=>errors+=v);const exited=once(child,'exit');
 const context=await browser.newContext({viewport:{width,height:900}}),page=await context.newPage(),failures=[];page.on('pageerror',e=>failures.push(e.message));page.on('dialog',d=>d.accept());
 t.after(async()=>{await context.close();child.kill();await exited;rmSync(dir,{recursive:true,force:true});assert.deepEqual(failures,[]);assert.doesNotMatch(errors,/PHP (?:Fatal|Warning)/)});
 for(let i=0;i<100;i++){try{await fetch(origin+'/builder');break}catch{await new Promise(r=>setTimeout(r,25))}}
 await page.goto(origin+'/builder');await page.getByText('Current widget setting loaded.',{exact:false}).waitFor();
 const site=page.getByLabel('Widget site',{exact:true}),pw=page.getByLabel('Confirm your current password'),save=page.getByRole('button',{name:'Save widget setting',exact:true});
 const submit=async(value,p=password)=>{await site.selectOption(String(value));await pw.fill(p);await save.click()};
 const counts=()=>JSON.parse(fixture('counts'));
 return {context,page,site,pw,save,submit,fixture,counts,origin};
}
for(const width of [320,390,1280])test(`Builder widget is opt-in, scoped and password-confirmed at ${width}px`,{timeout:30000},async t=>{
 const e=await environment(t,width);assert.equal(await e.site.inputValue(),'0');assert.deepEqual(await e.site.locator('option').evaluateAll(xs=>xs.map(x=>x.value)),['0','1','4']);
 await e.submit(1,'wrong');await e.page.getByText('Current password was not accepted.',{exact:true}).waitFor();assert.equal(await e.pw.inputValue(),'');assert.equal(await e.site.inputValue(),'1');assert.equal(e.counts().audits,0);
 await e.submit(1);await e.page.getByText('Widget setting saved.',{exact:false}).waitFor();assert.equal(e.counts().audits,1);assert.equal(e.counts().receipts,1);assert.equal(await e.pw.inputValue(),'');
 assert.equal(await e.page.evaluate(()=>JSON.stringify({...sessionStorage}).includes('Synthetic builder')),false);
 assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 e.fixture('revoke');await e.page.getByRole('button',{name:'Reload current widget settings',exact:true}).click();await e.site.locator('option[value="-1"]').waitFor({state:'attached'});
 await e.submit(0);await e.page.getByText('Widget setting saved.',{exact:false}).waitFor();assert.equal(e.counts().binding[0].site_id,null);
});
test('Lost save response retries unchanged after reload with one audit and no persisted password',{timeout:30000},async t=>{
 const e=await environment(t);let drop=true;const posts=[];
 await e.page.route('**/builder/support',async route=>{if(route.request().method()!=='POST'){await route.continue();return}posts.push(route.request().postDataJSON());const response=await route.fetch();if(drop){drop=false;await route.abort('failed')}else await route.fulfill({response})});
 await e.submit(1);await e.page.getByText('The save could not be confirmed.',{exact:false}).waitFor();assert.equal(e.counts().audits,1);assert.equal(await e.pw.inputValue(),'');
 const stored=await e.page.evaluate(()=>JSON.stringify({...sessionStorage}));assert.ok(!stored.includes(password));assert.ok(!stored.includes('password'));assert.ok(!stored.includes('Client A'));
 await e.page.reload();await e.page.getByText('A previous change was not confirmed.',{exact:false}).waitFor();assert.equal(await e.site.inputValue(),'1');
 await e.pw.fill(password);await e.save.click();await e.page.getByText('Widget setting saved.',{exact:false}).waitFor();assert.equal(posts[0].operation,posts[1].operation);assert.equal(posts[0].version,posts[1].version);assert.equal(e.counts().audits,1);assert.equal(e.counts().receipts,1);
});
test('Version conflict preserves choice and requires a reload before saving',{timeout:30000},async t=>{
 const e=await environment(t);e.fixture('other-change');await e.submit(1);await e.page.getByText('Widget settings changed.',{exact:false}).waitFor();assert.equal(await e.site.inputValue(),'1');assert.equal(e.counts().audits,1);
 await e.pw.fill(password);await e.save.click();await e.page.getByText('Reload current widget settings before saving.',{exact:false}).waitFor();assert.equal(e.counts().audits,1);
 await e.page.getByRole('button',{name:'Reload current widget settings',exact:true}).click();await e.page.getByText('Your unsaved choice is kept.',{exact:false}).waitFor();assert.equal(await e.site.inputValue(),'1');
 await e.pw.fill(password);await e.save.click();await e.page.getByText('Widget setting saved.',{exact:false}).waitFor();assert.equal(e.counts().binding[0].version,2);
});
test('Offline saves keep the choice and clear the password; in-flight controls cannot replace the submitted choice',{timeout:30000},async t=>{
 const e=await environment(t);await e.context.setOffline(true);await e.submit(1);await e.page.getByRole('alert').waitFor();assert.equal(e.counts().audits,0);assert.equal(await e.pw.inputValue(),'');assert.equal(await e.site.inputValue(),'1');
 await e.context.setOffline(false);let release;const held=new Promise(r=>release=r);let seen;const started=new Promise(r=>seen=r);
 await e.page.route('**/builder/support',async route=>{if(route.request().method()==='POST'){seen();await held}await route.continue()});
 await e.pw.fill(password);await e.save.click();await started;
 assert.equal(await e.site.isDisabled(),true);assert.equal(await e.page.getByRole('button',{name:'Reload current widget settings',exact:true}).isDisabled(),true);release();
 await e.page.getByText('Widget setting saved.',{exact:false}).waitFor();assert.equal(e.counts().audits,1);
});
for(const action of ['switch','delegated','preview'])test(`A ${action} account clears private widget state before a mutation`,{timeout:30000},async t=>{
 const e=await environment(t);e.fixture(action);await e.submit(1);await e.page.getByRole('alert').waitFor();assert.equal(await e.pw.inputValue(),'');assert.equal(await e.site.isDisabled(),true);assert.equal(await e.site.locator('option').count(),1);assert.equal(e.counts().audits,0);assert.equal(await e.page.evaluate(()=>sessionStorage.length),0);
});
test('Controller rejects cross-origin, missing CSRF, changed actor and non-integer JSON inputs',{timeout:30000},async t=>{
 const e=await environment(t),statuses=await e.page.evaluate(async password=>{
  const base=await(await fetch('/services/7/builder/support')).json(),body={site:1,version:base.version,operation:'browser-security-test01',password,_csrf:base.csrf};
  const request=async(data,headers={})=>(await fetch('/services/7/builder/support',{method:'POST',headers:{'Content-Type':'application/json','X-Support-User':String(base.user_id),...headers},body:JSON.stringify(data)})).status;
  return [await request({...body,_csrf:''}),await request(body,{'X-Support-User':'2'}),await request({...body,site:true}),await request({...body,version:'0'}),await request({...body,site:1.5})];
 },password);assert.deepEqual(statuses,[403,401,400,400,400]);
 const state=await(await e.context.request.get(e.origin+'/services/7/builder/support')).json();
 const cross=await e.context.request.post(e.origin+'/services/7/builder/support',{headers:{Origin:'https://other.example.test','X-Support-User':'1'},data:{site:1,version:0,operation:'browser-cross-origin01',password,_csrf:state.csrf}});
 assert.equal(cross.status(),403);assert.equal(e.counts().audits,0);
});
