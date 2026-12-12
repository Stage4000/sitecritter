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

const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
    ?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const root=fileURLToPath(new URL('../..',import.meta.url));
const password='synthetic-device-password';
let browser;
before(async()=>{browser=await chromium.launch({
    executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',
    args:['--ignore-certificate-errors']
})});
after(async()=>{await browser?.close()});
function command(args){
    const result=spawnSync('php',args,{encoding:'utf8'});
    assert.equal(result.status,0,result.stderr);
    return result.stdout;
}
async function port(){
    const server=net.createServer();
    server.listen(0,'127.0.0.1');
    await once(server,'listening');
    const result=server.address().port;
    await new Promise(resolve=>server.close(resolve));
    return result;
}
async function environment(t,{javascript=true,width=390}={}){
    const directory=mkdtempSync(join(tmpdir(),'sc-assigned-configuration-'));
    writeFileSync(join(directory,'.support-browser-fixture'),'synthetic\n');
    mkdirSync(join(directory,'bootstrap'));
    mkdirSync(join(directory,'public'));
    cpSync(join(root,'src/SupportDesk'),join(directory,'src/SupportDesk'),{recursive:true});
    cpSync(join(root,'public/support'),join(directory,'public/support'),{recursive:true});
    for(const name of ['support-api.php','support-widget.php']){
        cpSync(join(root,'public',name),join(directory,'public',name));
    }
    const certificate=spawnSync('openssl',['req','-x509','-newkey','rsa:2048','-nodes',
        '-subj','/CN=localhost','-days','1','-keyout',join(directory,'key.pem'),
        '-out',join(directory,'cert.pem')],{encoding:'utf8'});
    assert.equal(certificate.status,0);
    const backend=await port();
    const proxy=https.createServer({key:readFileSync(join(directory,'key.pem')),
        cert:readFileSync(join(directory,'cert.pem'))},(request,response)=>{
        const upstream=http.request({hostname:'127.0.0.1',port:backend,path:request.url,
            method:request.method,headers:request.headers},reply=>{
            response.writeHead(reply.statusCode,reply.headers);
            reply.pipe(response);
        });
        upstream.on('error',()=>{response.writeHead(503);response.end()});
        request.pipe(upstream);
    });
    proxy.listen(0,'127.0.0.1');
    await once(proxy,'listening');
    const origin='https://localhost:'+proxy.address().port;
    const fixture=(...args)=>command([join(root,'tests/Fixtures/SupportBrowser.php'),directory,...args]);
    const configuration=(...args)=>command([join(root,'tests/Fixtures/SupportConfiguration.php'),directory,...args]);
    fixture('seed',origin);
    configuration('prepare',origin);
    const server=spawn('php',['-d','display_errors=0','-d','session.save_path='+directory,
        '-S','127.0.0.1:'+backend,'-t',join(directory,'public')],
        {env:{...process.env,SUPPORT_PUBLIC_ORIGIN:origin,SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED:'0',
            SUPPORT_TRUSTED_DEVICES_ENABLED:'0'},stdio:['ignore','ignore','pipe']});
    let errors='';
    server.stderr.on('data',chunk=>{errors+=chunk});
    const exited=once(server,'exit');
    const context=await browser.newContext({javaScriptEnabled:javascript,ignoreHTTPSErrors:true,
        viewport:{width,height:900},reducedMotion:'reduce'});
    const failures=[];
    context.on('page',page=>page.on('pageerror',error=>failures.push(error.message)));
    t.after(async()=>{
        await context.close();
        server.kill();
        await exited;
        proxy.closeAllConnections();
        await new Promise(resolve=>proxy.close(resolve));
        rmSync(directory,{recursive:true,force:true});
        assert.deepEqual(failures,[]);
    });
    for(let attempt=0;attempt<60;attempt++){
        assert.equal(server.exitCode,null,errors);
        try{
            const ready=await context.request.get(origin+'/support-api.php?action=workspaces');
            if(ready.ok())break;
        }catch{}
        if(attempt===59)assert.fail('Private PHP fixture did not start: '+errors);
        await new Promise(resolve=>setTimeout(resolve,40));
    }
    const page=await context.newPage();
    const open=async(target=page)=>{await target.goto(origin+'/support/configuration/');return target};
    const counts=()=>JSON.parse(configuration('counts'));
    return {context,page,open,origin,fixture,configuration,counts,directory};
}
const form=(page,action)=>page.locator('[data-configuration-form="'+action+'"]');
async function notice(page,text){
    try{await page.locator('#configuration-status').filter({hasText:text}).waitFor({timeout:7000})}
    catch(error){assert.fail('Expected notice '+text+'; actual '+(await page.locator('#configuration-status').allTextContents()).join(' ')+'; URL '+page.url())}
}
async function save(target){
    const confirmed=target.locator('input[name=confirmed]');
    if(await confirmed.count())await confirmed.check();
    await target.locator('input[name=password]').fill(password);
    await target.locator('[data-save]').click();
}
async function binding(target){
    return target.evaluate(element=>Object.fromEntries(new FormData(element)));
}
async function nativeRequest(e,data,extra={}){
    return e.context.request.post(e.origin+'/support/configuration/',{
        form:data,headers:{Origin:e.origin,Accept:'application/json',...extra}
    });
}

for(const javascript of [false,true]){
    for(const width of [390,1280]){
        test('assigned configuration workspace save and disabled repair '+(javascript?'enhanced':'native')+' '+width,
            {timeout:45000},async t=>{
            const e=await environment(t,{javascript,width});
            await e.open();
            await e.page.getByRole('heading',{name:'Synthetic client',exact:true}).waitFor();
            assert.equal(await e.page.locator('select[name=workspace]').count(),0);
            assert.equal(await e.page.getByRole('button',{name:'Create workspace',exact:true}).count(),0);
            const origins=[];
            e.page.on('request',request=>{
                if(request.method()==='POST'&&new URL(request.url()).pathname==='/support/configuration/')origins.push(request.allHeaders().then(headers=>headers.origin));
            });
            const workspace=form(e.page,'workspace');
            const name='Client <img src=x onerror="window.configXss=1"> '+ 'x'.repeat(60);
            await workspace.getByLabel('Workspace name',{exact:true}).fill(name);
            await workspace.getByLabel('Enable this workspace',{exact:true}).uncheck();
            await save(workspace);
            await notice(e.page,'Change saved.');
            assert.equal(await e.page.locator('#configuration-title').innerText(),name);
            assert.equal(await e.page.locator('#configuration-title img').count(),0);
            assert.equal(await workspace.locator('input[name=password]').inputValue(),'');
            assert.equal(await e.page.locator('#configuration-state').innerText(),'Workspace disabled');
            assert.equal(e.counts().workspaces.find(row=>Number(row.id)===1).enabled,0);
            assert.equal(e.counts().operations.length,1);
            assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            await e.page.reload();
            await e.page.getByRole('heading',{name,exact:true}).waitFor();
            await workspace.getByLabel('Enable this workspace',{exact:true}).check();
            await save(workspace);
            await notice(e.page,'Change saved.');
            assert.equal(e.counts().workspaces.find(row=>Number(row.id)===1).enabled,1);
            assert.equal(e.counts().operations.length,2);
            const sentOrigins=await Promise.all(origins);
            assert.ok(sentOrigins.length>=2);assert.ok(sentOrigins.every(value=>value===e.origin));
            assert.equal((await e.context.request.get(e.origin+'/support/settings/')).status(),404);
            const bootstrap=await e.context.request.get(e.origin+'/support-api.php?action=workspaces');
            assert.equal((await bootstrap.json()).assigned_configuration,true);
        });
    }
}
for(const javascript of [false,true]){
    test('assigned team widget and visitor revocation workflow '+(javascript?'enhanced':'native'),
        {timeout:60000},async t=>{
        const e=await environment(t,{javascript});
        await e.open();
        await e.page.getByLabel('Team member',{exact:true}).selectOption('4');
        await e.page.getByRole('button',{name:'Load member',exact:true}).click();
        const member=form(e.page,'member');
        await member.getByLabel('Active Support membership',{exact:true}).check();
        await save(member);
        await notice(e.page,'Change saved.');
        assert.match(await e.page.locator('#configuration-members').innerText(),/Synthetic teammate.*agent.*Active membership/);
        await e.page.getByLabel('Widget site',{exact:true}).selectOption('0');
        await e.page.getByRole('button',{name:'Load widget site',exact:true}).click();
        const widget=form(e.page,'site');
        await widget.getByLabel('Site display name',{exact:true}).fill('Client <b> widget');
        await widget.getByLabel('Allowed website origin',{exact:true}).fill(e.origin+'/');
        await widget.getByLabel('Brand color',{exact:true}).fill('#ffffff');
        await widget.getByLabel('Enable this widget site',{exact:true}).check();
        await save(widget);
        await notice(e.page,'Change saved.');
        const created=e.counts().sites.find(row=>row.name==='Client <b> widget');
        assert.ok(created);
        assert.equal(await widget.locator('input[name=site]').inputValue(),String(created.id));
        const embed=await e.page.getByLabel('Embed code for selected site',{exact:true}).inputValue();
        assert.ok(embed.includes(e.origin+'/support/embed.js'));
        assert.ok(!embed.includes(password));
        const href=await e.page.getByRole('link',{name:'Preview widget in a new tab',exact:true}).getAttribute('href');
        const visitorContext=await browser.newContext({ignoreHTTPSErrors:true,viewport:{width:390,height:900}});
        t.after(()=>visitorContext.close());
        const visitor=await visitorContext.newPage();
        await visitor.goto(e.origin+href);
        await visitor.getByLabel('Topic',{exact:true}).fill('Native configuration visitor');
        await visitor.getByLabel('Message',{exact:true}).fill('A retained private thread');
        await visitor.getByRole('button',{name:'Send message',exact:true}).click();
        await visitor.getByText('You: A retained private thread',{exact:true}).waitFor();
        const key=new URL(href,e.origin).searchParams.get('site');
        const access=await visitor.evaluate(key=>JSON.parse(localStorage.getItem('sc-support:'+key)),key);
        await save(form(e.page,'revoke-visitors'));
        await notice(e.page,'Change saved.');
        const history=await e.context.request.post(e.origin+'/support-api.php',{
            data:{action:'visitor-history',site:key,capability:access.capability,
                workspace:access.workspace,conversation:access.conversation},
            headers:{Origin:e.origin}
        });
        assert.equal(history.status(),404);
        const staff=await e.context.request.get(e.origin+'/support-api.php?action=history&workspace=1&conversation='+access.conversation);
        assert.equal(staff.status(),200);
        assert.equal(e.counts().messages,1);
        assert.equal(e.counts().operations.length,3);
        assert.equal(e.counts().sites.find(row=>Number(row.id)===2).name,'Foreign private widget');
    });
}
for(const javascript of [false,true]){
    test('assigned stale edit review keeps inputs without saving '+(javascript?'enhanced':'native'),
        {timeout:60000},async t=>{
        const e=await environment(t,{javascript});
        await e.open();
        const peer=await e.context.newPage();
        await e.open(peer);
        const own=form(e.page,'workspace'),other=form(peer,'workspace');
        await own.getByLabel('Workspace name',{exact:true}).fill('Keep my local edits');
        await other.getByLabel('Workspace name',{exact:true}).fill('Saved by peer');
        await save(other);
        await notice(peer,'Change saved.');
        await save(own);
        await notice(e.page,'Settings changed.');
        assert.equal(await own.getByLabel('Workspace name',{exact:true}).inputValue(),'Keep my local edits');
        assert.equal(await e.page.locator('[data-saved="workspace"] [data-saved-field="name"]').innerText(),'Saved by peer');
        assert.equal(await own.locator('[data-save]').isDisabled(),true);
        await own.locator('input[name=reviewed]').check();
        await own.getByRole('button',{name:'Keep reviewed edits',exact:true}).click();
        await notice(e.page,'Saved settings reviewed.');
        assert.equal(await own.getByLabel('Workspace name',{exact:true}).inputValue(),'Keep my local edits');
        assert.equal(e.counts().operations.length,1);
        assert.equal(await own.locator('input[name=password]').inputValue(),'');
        await save(own);
        await notice(e.page,'Change saved.');
        assert.equal(e.counts().operations.length,2);
        assert.equal(e.counts().workspaces.find(row=>Number(row.id)===1).name,'Keep my local edits');
    });
}


test('default configuration navigation and native boundary reject forged scope and request envelopes',{timeout:45000},async t=>{
    const e=await environment(t);
    await e.page.goto(e.origin+'/support/');
    await e.page.getByRole('link',{name:'Support configuration',exact:true}).click();
    await e.page.getByRole('heading',{name:'Synthetic client',exact:true}).waitFor();
    const original=await binding(form(e.page,'workspace'));
    const data={...original,intent:'save',password,confirmed:'1',name:'Must not be saved'};
    for(const [override,status] of [
        [{account:'2'},401],
        [{workspace:'2'},403],
        [{action:'site'},409],
        [{version:'999'},409],
        [{form_token:'f'.repeat(32)},409],
        [{action:'create-workspace'},404],
        [{_csrf:''},403]
    ]){
        const response=await nativeRequest(e,{...data,...override});
        assert.equal(response.status(),status,JSON.stringify(override));
        const body=await response.json();
        assert.ok(!JSON.stringify(body).includes(password));
    }
    const wrongOrigin=await nativeRequest(e,data,{Origin:'https://foreign.example'});
    assert.equal(wrongOrigin.status(),403);
    assert.equal((await wrongOrigin.json()).model.available,false);
    const wrongType=await e.context.request.post(e.origin+'/support/configuration/',{
        data,headers:{Origin:e.origin,Accept:'application/json'}
    });
    assert.equal(wrongType.status(),415);
    const tooLarge=await nativeRequest(e,{...data,name:'x'.repeat(20000)});
    assert.equal(tooLarge.status(),413);
    for(const suffix of ['?workspace=2','?site=2','?member=2']){
        const response=await e.context.request.get(e.origin+'/support/configuration/'+suffix,{headers:{Accept:'application/json'}});
        assert.ok([403,404].includes(response.status()));
        const body=await response.json();
        assert.equal(body.model.available,false);
        assert.ok(!JSON.stringify(body).includes('Foreign private widget'));
    }
    assert.equal(e.counts().operations.length,0);
    assert.equal(e.counts().workspaces.length,3);
});

for(const scenario of ['disabled','agent','ambiguous','revoked','delegated','preview','signed-out']){
    test('assigned configuration fails closed or remains repairable: '+scenario,{timeout:30000},async t=>{
        const e=await environment(t);
        let expected=200;
        if(scenario==='disabled')e.configuration('disable');
        if(scenario==='agent'){e.configuration('agent');expected=403}
        if(scenario==='ambiguous'){e.configuration('ambiguous');expected=409}
        if(scenario==='revoked'){e.fixture('revoke');expected=404}
        if(scenario==='delegated'){e.fixture('delegated');expected=403}
        if(scenario==='preview'){e.fixture('preview');expected=403}
        if(scenario==='signed-out'){e.fixture('signout');expected=401}
        const response=await e.page.goto(e.origin+'/support/configuration/');
        assert.equal(response.status(),expected);
        if(scenario==='disabled'){
            assert.equal(await e.page.locator('#configuration-state').innerText(),'Workspace disabled');
            assert.equal(await form(e.page,'workspace').isVisible(),true);
        }else{
            assert.equal(await e.page.locator('[data-configuration-form]').count(),0);
            assert.doesNotMatch(await e.page.locator('body').innerText(),/agent1@example.invalid|Foreign private widget|Never expose this workspace choice/);
        }
        assert.equal(e.counts().operations.length,0);
    });
}
for(const [actor,title,opponent] of [['2','Other tenant','Synthetic client'],['3','In-house workspace','Synthetic client']]){
    test('assigned configuration keeps client and in-house manager scopes separate: '+actor,{timeout:30000},async t=>{
        const e=await environment(t);
        e.configuration('actor',actor);
        await e.open();
        await e.page.getByRole('heading',{name:title,exact:true}).waitFor();
        assert.ok(!(await e.page.locator('body').innerText()).includes(opponent));
        const denied=await e.context.request.get(e.origin+'/support/configuration/?workspace=1',{headers:{Accept:'application/json'}});
        assert.equal(denied.status(),403);
        assert.equal((await denied.json()).model.available,false);
        const own=form(e.page,'workspace');
        await own.getByLabel('Workspace name',{exact:true}).fill(title+' configured');
        await save(own);
        await notice(e.page,'Change saved.');
        assert.equal(e.counts().operations.length,1);
        assert.equal(e.counts().workspaces.find(row=>Number(row.id)===1).name,'Synthetic client');
        assert.equal(e.counts().workspaces.find(row=>Number(row.id)===Number(actor)).name,title+' configured');
    });
}
for(const javascript of [false,true]){
    test('old configuration forms cannot write or expose a switched account '+(javascript?'enhanced':'native'),{timeout:30000},async t=>{
        const e=await environment(t,{javascript});
        await e.open();
        const workspace=form(e.page,'workspace');
        await workspace.getByLabel('Workspace name',{exact:true}).fill('Old account private draft');
        e.configuration('actor','2');
        await save(workspace);
        await notice(e.page,'Account changed.');
        assert.equal(await e.page.locator('#configuration-body').isVisible(),false);
        assert.doesNotMatch(await e.page.locator('body').innerText(),/Old account private draft|Other tenant|Foreign private widget|agent1@example.invalid/);
        assert.equal(e.counts().operations.length,0);
        if(javascript)assert.equal(await workspace.locator('input[name=name]').inputValue(),'');
    });
}

test('enhanced saved acknowledgements retain new same-section edits and require review for other dirty sections',{timeout:45000},async t=>{
    const e=await environment(t);
    await e.open();
    let release,started,first=true;
    const gate=new Promise(resolve=>{release=resolve});
    const pending=new Promise(resolve=>{started=resolve});
    await e.context.route('**/support/configuration/',async route=>{
        const body=new URLSearchParams(route.request().postData()||'');
        if(first&&body.get('intent')==='save'){
            first=false;
            const response=await route.fetch();
            started();
            await gate;
            return route.fulfill({response});
        }
        return route.continue();
    });
    try{
        const workspace=form(e.page,'workspace');
        await workspace.getByLabel('Workspace name',{exact:true}).fill('First submitted name');
        await save(workspace);
        await pending;
        assert.equal(await workspace.locator('input[name=password]').inputValue(),'');
        await workspace.getByLabel('Workspace name',{exact:true}).fill('New edit while saving');
        await form(e.page,'member').getByLabel('Support role',{exact:true}).selectOption('agent');
        release();
        await notice(e.page,'Change saved.');
        assert.equal(await workspace.getByLabel('Workspace name',{exact:true}).inputValue(),'New edit while saving');
        assert.equal(await e.page.locator('[data-saved="workspace"] [data-saved-field="name"]').innerText(),'First submitted name');
        assert.equal(await workspace.locator('[data-save]').isDisabled(),true);
        assert.equal(await form(e.page,'member').locator('[data-save]').isDisabled(),true);
        assert.equal(e.counts().operations.length,1);
        await workspace.locator('input[name=reviewed]').check();
        await workspace.getByRole('button',{name:'Keep reviewed edits',exact:true}).click();
        await notice(e.page,'Saved settings reviewed.');
        assert.equal(await workspace.getByLabel('Workspace name',{exact:true}).inputValue(),'New edit while saving');
        assert.equal(await workspace.locator('[data-save]').isDisabled(),false);
        assert.equal(e.counts().operations.length,1);
    }finally{release();await e.context.unrouteAll({behavior:'wait'})}
});

for(const reload of [false,true]){
    test('enhanced unconfirmed configuration keeps operation identity and never retries automatically '+(reload?'after reload':'after changed inputs'),{timeout:60000},async t=>{
        const e=await environment(t);
        await e.open();
        const sends=[];
        let lose=true;
        await e.context.route('**/support/configuration/',async route=>{
            const data=new URLSearchParams(route.request().postData()||'');
            if(data.get('intent')==='save'){
                sends.push(data.get('form_token'));
                const response=await route.fetch();
                if(lose){lose=false;return route.abort('failed')}
                return route.fulfill({response});
            }
            return route.continue();
        });
        const workspace=form(e.page,'workspace');
        await workspace.getByLabel('Workspace name',{exact:true}).fill('Unconfirmed original name');
        await save(workspace);
        await notice(e.page,'may already be recorded.');
        assert.equal(await e.page.locator('#pending-section').getAttribute('href'),'#config-workspace');
        assert.equal(e.counts().operations.length,1);
        assert.equal(await workspace.locator('input[name=password]').inputValue(),'');
        const stored=await e.page.evaluate(()=>JSON.parse(sessionStorage.getItem('sc-assigned-support-retry')));
        assert.deepEqual(Object.keys(stored).sort(),['action','target','token','user','version','workspace']);
        assert.ok(!JSON.stringify(stored).includes('Unconfirmed original name'));
        assert.ok(!JSON.stringify(stored).includes(password));
        if(reload){
            e.page.once('dialog',dialog=>dialog.accept());
            await e.page.reload();
            await notice(e.page,'previous save was not confirmed');
            assert.equal(await e.page.locator('#pending-section').getAttribute('href'),'#config-workspace');
            assert.equal(sends.length,1);
            assert.equal(await workspace.getByLabel('Workspace name',{exact:true}).inputValue(),'Unconfirmed original name');
        }else{
            await workspace.getByLabel('Workspace name',{exact:true}).fill('Different uncertain inputs');
            await save(workspace);
            await notice(e.page,'different inputs');
            assert.equal(e.counts().operations.length,1);
            await workspace.getByLabel('Workspace name',{exact:true}).fill('Unconfirmed original name');
        }
        await save(workspace);
        await notice(e.page,'Change saved.');
        assert.equal(e.counts().operations.length,1);
        assert.equal(e.counts().events.length,1);
        assert.ok(sends.every(token=>token===sends[0]));
        assert.equal(await e.page.evaluate(()=>sessionStorage.getItem('sc-assigned-support-retry')),null);
        assert.equal(await workspace.locator('input[name=password]').inputValue(),'');
    });
}

test('page history clearing ignores late configuration responses and removes private DOM snapshots',{timeout:45000},async t=>{
    const e=await environment(t);
    await e.open();
    let release,started;
    const gate=new Promise(resolve=>{release=resolve});
    const pending=new Promise(resolve=>{started=resolve});
    await e.context.route('**/support/configuration/',async route=>{
        const data=new URLSearchParams(route.request().postData()||'');
        if(data.get('intent')==='save'){
            const response=await route.fetch();started();await gate;return route.fulfill({response});
        }
        return route.continue();
    });
    try{
        const workspace=form(e.page,'workspace');
        await workspace.getByLabel('Workspace name',{exact:true}).fill('Private late response name');
        await save(workspace);
        await pending;
        await e.page.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pagehide',{persisted:true})));
        release();
        await e.page.waitForResponse(response=>new URL(response.url()).pathname==='/support/configuration/'&&response.request().method()==='POST');
        assert.equal(await e.page.locator('#configuration-body').isVisible(),false);
        assert.equal(await workspace.locator('input[name=name]').inputValue(),'');
        assert.equal(await workspace.locator('input[name=password]').inputValue(),'');
        const snapshot=await e.page.locator('body').innerHTML();
        assert.doesNotMatch(snapshot,/Private late response name|Synthetic client|agent1@example.invalid|Foreign private widget/);
        assert.equal(e.counts().operations.length,1);
    }finally{release();await e.context.unrouteAll({behavior:'wait'})}
});

test('unavailable browser retry storage offers functional standard forms without sending',{timeout:45000},async t=>{
    const e=await environment(t);
    await e.page.addInitScript(()=>{Storage.prototype.setItem=function(){throw Error('Synthetic unavailable retry storage')}});
    await e.open();
    const workspace=form(e.page,'workspace');
    await workspace.getByLabel('Workspace name',{exact:true}).fill('Storage fallback draft');
    await save(workspace);
    await notice(e.page,'Temporary retry storage is unavailable.');
    assert.equal(e.counts().operations.length,0);
    e.page.once('dialog',dialog=>dialog.accept());
    await e.page.getByRole('link',{name:'Open standard forms',exact:true}).click();
    await e.page.waitForURL('**/support/configuration/?native=1');
    await workspace.getByLabel('Workspace name',{exact:true}).fill('Native fallback saved');
    await save(workspace);
    await notice(e.page,'Change saved.');
    assert.equal(e.counts().operations.length,1);
});


test('unreceived save recovery requires review and rejects a late abandoned request',{timeout:45000},async t=>{
    const e=await environment(t);
    await e.open();
    let drop=true,oldBody=null;
    await e.context.route('**/support/configuration/',async route=>{
        const data=new URLSearchParams(route.request().postData()||'');
        if(drop&&data.get('intent')==='save'){
            drop=false;
            oldBody=Object.fromEntries(data);
            return route.abort('failed');
        }
        return route.continue();
    });
    const workspace=form(e.page,'workspace');
    await workspace.getByLabel('Workspace name',{exact:true}).fill('An unreceived original draft');
    await save(workspace);
    await notice(e.page,'may already be recorded.');
    assert.equal(e.counts().operations.length,0);
    await e.page.getByRole('button',{name:'Refresh saved settings',exact:true}).click();
    await notice(e.page,'Original save inputs were not recorded.');
    assert.equal(await workspace.locator('[data-save]').isDisabled(),true);
    assert.equal(await workspace.getByLabel('Workspace name',{exact:true}).inputValue(),'An unreceived original draft');
    await workspace.locator('input[name=reviewed]').check();
    await workspace.getByRole('button',{name:'Keep reviewed edits',exact:true}).click();
    await notice(e.page,'Saved settings reviewed.');
    assert.equal(e.counts().operations.length,0);
    await save(workspace);
    await notice(e.page,'Change saved.');
    assert.equal(e.counts().operations.length,1);
    const late=await nativeRequest(e,oldBody);
    assert.equal(late.status(),409);
    assert.equal(e.counts().operations.length,1);
});

test('configuration keyboard controls remain visible and usable on a dark small screen',{timeout:45000},async t=>{
    const e=await environment(t,{width:390});
    await e.page.emulateMedia({colorScheme:'dark'});
    await e.open();
    const workspace=form(e.page,'workspace');
    const name=workspace.getByLabel('Workspace name',{exact:true});
    for(let i=0;i<35&&!await name.evaluate(element=>element===document.activeElement);i++)await e.page.keyboard.press('Tab');
    assert.equal(await name.evaluate(element=>element===document.activeElement),true);
    assert.equal(await name.evaluate(element=>getComputedStyle(element).outlineStyle),'solid');
    await e.page.keyboard.press('ControlOrMeta+A');
    await e.page.keyboard.type('Keyboard managed workspace');
    const confirm=workspace.locator('input[name=confirmed]');
    for(let i=0;i<12&&!await confirm.evaluate(element=>element===document.activeElement);i++)await e.page.keyboard.press('Tab');
    assert.equal(await confirm.evaluate(element=>element===document.activeElement),true);
    await e.page.keyboard.press('Space');
    await e.page.keyboard.press('Tab');
    await e.page.keyboard.type(password);
    await e.page.keyboard.press('Tab');
    const saveButton=workspace.locator('[data-save]');
    assert.equal(await saveButton.evaluate(element=>element===document.activeElement),true);
    assert.ok((await saveButton.boundingBox()).height>=44);
    await e.page.keyboard.press('Enter');
    await notice(e.page,'Change saved.');
    assert.equal(e.counts().workspaces.find(row=>Number(row.id)===1).name,'Keyboard managed workspace');
    assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    if(process.env.SUPPORT_CONFIGURATION_SCREENSHOTS){
        mkdirSync(process.env.SUPPORT_CONFIGURATION_SCREENSHOTS,{recursive:true});
        await e.page.screenshot({path:join(process.env.SUPPORT_CONFIGURATION_SCREENSHOTS,'configuration-390-dark.png'),fullPage:true});
    }
});


test('temporary unavailable refresh retains opaque retry identity without restoring private inputs',{timeout:45000},async t=>{
    const e=await environment(t);
    await e.open();
    let lose=true,unavailable=true;
    const sends=[];
    await e.context.route('**/support/configuration/',async route=>{
        const data=new URLSearchParams(route.request().postData()||'');
        if(data.get('intent')==='save'){
            sends.push(data.get('form_token'));
            const response=await route.fetch();
            if(lose){lose=false;return route.abort('failed')}
            return route.fulfill({response});
        }
        if(data.get('intent')==='resume'&&unavailable){
            unavailable=false;
            return route.fulfill({status:503,json:{csrf:'',public_origin:'',model:{
                available:false,user_id:0,detail:null,forms:{},pending:null,values:{},
                notice:'Configuration could not be loaded. Reload and review current settings.',error:true
            }}});
        }
        return route.continue();
    });
    const workspace=form(e.page,'workspace');
    await workspace.getByLabel('Workspace name',{exact:true}).fill('Saved before unavailable refresh');
    await save(workspace);
    await notice(e.page,'may already be recorded.');
    const original=await e.page.evaluate(()=>JSON.parse(sessionStorage.getItem('sc-assigned-support-retry')));
    await e.page.getByRole('button',{name:'Refresh saved settings',exact:true}).click();
    await notice(e.page,'Configuration could not be loaded.');
    assert.equal(await e.page.locator('#configuration-body').isVisible(),false);
    assert.deepEqual(await e.page.evaluate(()=>JSON.parse(sessionStorage.getItem('sc-assigned-support-retry'))),original);
    assert.equal(await workspace.locator('input[name=name]').inputValue(),'');
    assert.equal(sends.length,1);
    await e.page.getByRole('link',{name:'Reload assigned configuration',exact:true}).click();
    await notice(e.page,'previous save was not confirmed');
    assert.equal(sends.length,1);
    assert.equal(await workspace.getByLabel('Workspace name',{exact:true}).inputValue(),'Saved before unavailable refresh');
    await save(workspace);
    await notice(e.page,'Change saved.');
    assert.ok(sends.every(token=>token===original.token));
    assert.equal(e.counts().operations.length,1);
    assert.equal(await e.page.evaluate(()=>sessionStorage.getItem('sc-assigned-support-retry')),null);
});

const protocolBinding=async target=>{
 const values=await binding(target);
 return Object.fromEntries(['_csrf','account','workspace','version','action','form_token','review_version'].map(name=>[name,values[name]]));
};
for(const width of [390,1280])test('discard local configuration edits restores only its section without requests at '+width,{timeout:45000},async t=>{
 const e=await environment(t,{width});await e.open();
 const workspace=form(e.page,'workspace'),member=form(e.page,'member'),site=form(e.page,'site');
 const bindings=await Promise.all([workspace,member,site].map(protocolBinding)),before=e.counts();
 const saved={name:await workspace.locator('[name=name]').inputValue(),enabled:await workspace.locator('[name=enabled]').isChecked(),
  days:await workspace.locator('[name=recovery_days]').inputValue(),role:await member.locator('[name=role]').inputValue(),
  active:await member.locator('[name=active]').isChecked(),siteName:await site.locator('[name=site_name]').inputValue(),
  origin:await site.locator('[name=origin]').inputValue(),color:await site.locator('[name=color]').inputValue(),siteEnabled:await site.locator('[name=site_enabled]').isChecked()};
 let posts=0;e.page.on('request',r=>{if(r.method()==='POST')posts++});
 await workspace.locator('[name=name]').fill('Local workspace draft');await workspace.locator('[name=enabled]').setChecked(!saved.enabled);
 await workspace.locator('[name=recovery_days]').fill('7');await workspace.locator('[name=password]').fill(password);await workspace.locator('[name=confirmed]').check();
 await member.locator('[name=role]').selectOption(saved.role==='manager'?'agent':'manager');await member.locator('[name=active]').setChecked(!saved.active);await member.locator('[name=password]').fill(password);
 await site.locator('[name=site_name]').fill('Local widget draft');await site.locator('[name=origin]').fill('https://edited.example.invalid');await site.locator('[name=color]').fill('#abcdef');
 await site.locator('[name=site_enabled]').setChecked(!saved.siteEnabled);await site.locator('[name=password]').fill(password);
 const discard=workspace.getByRole('button',{name:'Discard workspace edits',exact:true});
 assert.equal(await discard.isVisible(),true);
 e.page.once('dialog',dialog=>dialog.dismiss());await discard.click();
 assert.equal(await workspace.locator('[name=name]').inputValue(),'Local workspace draft');assert.equal(await workspace.locator('[name=password]').inputValue(),password);
 e.page.once('dialog',dialog=>{assert.match(dialog.message(),/Nothing will be saved/);return dialog.accept()});await discard.click();
 await notice(e.page,'Local edits discarded for this section.');
 assert.equal(await workspace.locator('[name=name]').inputValue(),saved.name);assert.equal(await workspace.locator('[name=enabled]').isChecked(),saved.enabled);
 assert.equal(await workspace.locator('[name=recovery_days]').inputValue(),saved.days);assert.equal(await workspace.locator('[name=password]').inputValue(),'');
 assert.equal(await workspace.locator('[name=confirmed]').isChecked(),false);assert.equal(await workspace.locator('[name=reviewed]').isChecked(),false);
 assert.equal(await member.locator('[name=password]').inputValue(),password);assert.equal(await site.locator('[name=site_name]').inputValue(),'Local widget draft');
 e.page.once('dialog',dialog=>dialog.accept());await member.getByRole('button',{name:'Discard team edits',exact:true}).click();
 assert.equal(await member.locator('[name=role]').inputValue(),saved.role);assert.equal(await member.locator('[name=active]').isChecked(),saved.active);
 assert.equal(await member.locator('[name=password]').inputValue(),'');assert.equal(await site.locator('[name=password]').inputValue(),password);
 e.page.once('dialog',dialog=>dialog.accept());await site.getByRole('button',{name:'Discard widget edits',exact:true}).click();
 assert.equal(await site.locator('[name=site_name]').inputValue(),saved.siteName);assert.equal(await site.locator('[name=origin]').inputValue(),saved.origin);
 assert.equal(await site.locator('[name=color]').inputValue(),saved.color);assert.equal(await site.locator('[name=site_enabled]').isChecked(),saved.siteEnabled);
 assert.equal(await site.locator('[name=password]').inputValue(),'');assert.deepEqual(await Promise.all([workspace,member,site].map(protocolBinding)),bindings);
 assert.deepEqual(e.counts(),before);assert.equal(posts,0);
 await e.page.getByLabel('Widget site',{exact:true}).selectOption('0');await e.page.getByRole('button',{name:'Load widget site',exact:true}).click();
 const newBinding=await protocolBinding(site);await site.locator('[name=site_name]').fill('Unsent new widget');await site.locator('[name=origin]').fill('https://new.example.invalid');
 await site.locator('[name=color]').fill('#ffffff');await site.locator('[name=site_enabled]').check();
 e.page.once('dialog',dialog=>dialog.accept());await site.getByRole('button',{name:'Discard widget edits',exact:true}).click();
 assert.equal(await site.locator('[name=site]').inputValue(),'0');assert.equal(await site.locator('[name=site_name]').inputValue(),'');assert.equal(await site.locator('[name=origin]').inputValue(),'');
 assert.equal(await site.locator('[name=color]').inputValue(),'#17654b');assert.equal(await site.locator('[name=site_enabled]').isChecked(),false);
 assert.deepEqual(await protocolBinding(site),newBinding);assert.deepEqual(e.counts(),before);assert.equal(posts,0);
 assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('discard local configuration controls stay hidden in native forms',{timeout:30000},async t=>{
 const e=await environment(t,{javascript:false});await e.open();
 const controls=e.page.locator('[data-discard]');assert.equal(await controls.count(),3);
 for(const control of await controls.all()){assert.equal(await control.isVisible(),false);assert.equal(await control.getAttribute('type'),'button')}
 assert.equal(e.counts().operations.length,0);
});

test('discard local configuration cannot abandon an in-flight or unconfirmed save',{timeout:45000},async t=>{
 const e=await environment(t);await e.open();const workspace=form(e.page,'workspace');
 await workspace.locator('[name=name]').fill('Original ambiguous workspace edit');
 let release,started;const gate=new Promise(resolve=>release=resolve),began=new Promise(resolve=>started=resolve);
 await e.context.route('**/support/configuration/',async route=>{
  if(route.request().method()!=='POST')return route.continue();
  const response=await route.fetch();started();await gate;return route.fulfill({status:503,json:{error:'Synthetic lost configuration acknowledgement'}});
 });
 try{
  await save(workspace);await began;
  for(const button of await e.page.locator('[data-discard]').all())assert.equal(await button.isDisabled(),true);
  release();await notice(e.page,'The save may already be recorded.');
  const token=await workspace.locator('[name=form_token]').inputValue();
  for(const button of await e.page.locator('[data-discard]').all())assert.equal(await button.isDisabled(),true);
  await workspace.locator('[data-discard]').dispatchEvent('click');
  assert.equal(await workspace.locator('[name=name]').inputValue(),'Original ambiguous workspace edit');assert.equal(await workspace.locator('[name=form_token]').inputValue(),token);
  assert.equal(e.counts().operations.length,1);assert.equal(e.counts().workspaces.find(row=>Number(row.id)===1).name,'Original ambiguous workspace edit');
 }finally{release();await e.context.unrouteAll({behavior:'wait'})}
});

test('discard local configuration cannot bypass stale saved-state review',{timeout:45000},async t=>{
 const e=await environment(t);await e.open();const peer=await e.context.newPage();await e.open(peer);
 const workspace=form(e.page,'workspace');await workspace.locator('[name=name]').fill('Keep stale local workspace edits');
 await form(peer,'workspace').locator('[name=name]').fill('Current peer saved value');await save(form(peer,'workspace'));await notice(peer,'Change saved.');
 await save(workspace);await notice(e.page,'Settings changed.');
 assert.equal(await workspace.locator('[data-discard]').isDisabled(),true);
 const token=await workspace.locator('[name=form_token]').inputValue();await workspace.locator('[data-discard]').dispatchEvent('click');
 assert.equal(await workspace.locator('[name=name]').inputValue(),'Keep stale local workspace edits');assert.equal(await workspace.locator('[name=form_token]').inputValue(),token);
 assert.equal(await workspace.locator('[data-save]').isDisabled(),true);assert.equal(e.counts().operations.length,1);
});
