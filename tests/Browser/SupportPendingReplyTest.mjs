import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { once } from 'node:events';
import { cpSync, mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import http from 'node:http';
import https from 'node:https';
import net from 'node:net';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = fileURLToPath(new URL('../..', import.meta.url));
const php = process.env.PHP_BINARY || 'php';
let browser;
before(async () => {
    // The certificate belongs only to an isolated loopback HTTPS fixture.
    // No CA/trust store is changed and no public TLS acceptance is claimed.
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', args: ['--ignore-certificate-errors'] });
});
after(async () => { await browser?.close(); });

function command(binary, args) {
    const result = spawnSync(binary, args, { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
    return result.stdout;
}
async function freePort() {
    const server = net.createServer(); server.listen(0, '127.0.0.1'); await once(server, 'listening');
    const port = server.address().port; await new Promise(resolve => server.close(resolve)); return port;
}
async function environment(t, width, remember=false, legacySetup=true, firstBackendPort=null, timezoneId=undefined) {
    const directory = mkdtempSync(join(tmpdir(), 'sc-support-browser-'));
    writeFileSync(join(directory, '.support-browser-fixture'), 'synthetic\n');
    mkdirSync(join(directory, 'bootstrap')); mkdirSync(join(directory, 'public'));
    cpSync(join(root, 'src/SupportDesk'), join(directory, 'src/SupportDesk'), { recursive: true });
    cpSync(join(root, 'public/support'), join(directory, 'public/support'), { recursive: true });
    for (const name of ['support-api.php', 'support-widget.php']) cpSync(join(root, 'public', name), join(directory, 'public', name));
    command('openssl', ['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=localhost', '-days', '1',
        '-keyout', join(directory, 'key.pem'), '-out', join(directory, 'cert.pem')]);
    let backend = firstBackendPort ?? await freePort();
    const proxy = https.createServer({ key: readFileSync(join(directory, 'key.pem')), cert: readFileSync(join(directory, 'cert.pem')) }, (req, res) => {
        const upstream = http.request({ hostname: '127.0.0.1', port: backend, path: req.url, method: req.method, headers: req.headers }, response => {
            res.writeHead(response.statusCode, response.headers); response.pipe(res);
        });
        upstream.on('error', () => { res.writeHead(502); res.end(); }); req.pipe(upstream);
    });
    proxy.listen(0, '127.0.0.1'); await once(proxy, 'listening');
    const origin = 'https://localhost:' + proxy.address().port;
    const fixture = (...args) => command(php, [join(root, 'tests/Fixtures/SupportBrowser.php'), directory, ...args]);
    fixture('seed', origin);
    let errors = '';
    const startBackend = () => {
        const child = spawn(php, ['-d', 'display_errors=0', '-d', 'session.save_path=' + directory, '-S', '127.0.0.1:' + backend, '-t', join(directory, 'public')],
            { env: { ...process.env, SUPPORT_PUBLIC_ORIGIN: origin, SUPPORT_TRUSTED_DEVICES_ENABLED: remember?'1':'0', SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED: legacySetup?'1':'0' }, stdio: ['ignore', 'ignore', 'pipe'] });
        child.stderr.on('data', value => { errors += value; });
        return { process: child, exit: once(child, 'exit') };
    };
    let running = startBackend();
    const context = await browser.newContext({ viewport: { width, height: 900 }, ignoreHTTPSErrors: true, reducedMotion: 'reduce', ...(timezoneId?{timezoneId}:{}) });
    t.after(async () => {
        await context.close(); running.process.kill(); await running.exit;
        proxy.closeAllConnections(); await new Promise(resolve => proxy.close(resolve));
        rmSync(directory, { recursive: true, force: true });
    });
    let bindRetries = 0;
    for (let attempt = 0; attempt < 50; attempt++) {
        if (running.process.exitCode !== null) {
            await running.exit;
            if (!/Failed to listen on 127\.0\.0\.1:\d+ \(reason: Address already in use\)/.test(errors) || bindRetries++ >= 4)
                assert.fail('Loopback support server exited before readiness: ' + errors);
            backend = await freePort();
            errors = '';
            running = startBackend();
        }
        try { const response = await context.request.get(origin + '/support-api.php?workspace=1', { timeout: 1000 }); if (response.ok()) break; } catch {}
        if (attempt === 49) assert.fail('Loopback support server did not become ready: ' + errors);
        await new Promise(resolve => setTimeout(resolve, 50));
    }
    const visitor = await context.newPage(); const agent = await context.newPage();
    const pages = [visitor, agent]; const pageErrors = [];
    for (const page of pages) page.on('pageerror', error => { pageErrors.push(error.message); });
    t.after(() => { assert.deepEqual(pageErrors, []); });
    await visitor.goto(origin + '/support-widget.php?site=browser-site-000001');
    return { context, visitor, agent, origin, fixture, directory };
}


async function create(visitor){
 await visitor.getByLabel('Topic',{exact:true}).fill('Restore reply fixture');
 await visitor.getByLabel('Message',{exact:true}).fill('Initial visitor message');
 await visitor.getByRole('button',{name:'Send message',exact:true}).click();
 await visitor.getByText('You: Initial visitor message',{exact:true}).waitFor();
}
async function open(agent,origin){
 await agent.goto(origin+'/support/?workspace=1');
 await agent.getByRole('button',{name:/Restore reply fixture ·/}).click();
 await agent.getByRole('heading',{name:'Restore reply fixture',exact:true}).waitFor();
}
for(const internal of [false,true])test('restore unconfirmed agent reply retains its text mode and retry ID: '+(internal?'private':'public'),{timeout:45000},async t=>{
 const {visitor,agent,context,origin,fixture}=await environment(t,internal?1280:390);await create(visitor);await open(agent,origin);
 const restore=agent.getByRole('button',{name:'Restore unconfirmed reply',exact:true}),body=agent.getByLabel('Reply',{exact:true}),mode=agent.getByLabel('Internal note (agents only)');
 assert.equal(await restore.isVisible(),false);
 const before=JSON.parse(fixture('counts')).messages;await mode.setChecked(internal);await body.fill('Original uncertain agent reply');
 let release,started;const gate=new Promise(resolve=>release=resolve),began=new Promise(resolve=>started=resolve),requests=[];
 await context.route('**/support-api.php',async route=>{
  const input=route.request().postDataJSON();if(!['send','note'].includes(input?.action))return route.continue();
  requests.push(input);const response=await route.fetch();
  if(requests.length===1){started();await gate;return route.fulfill({status:503,json:{error:'Synthetic lost reply acknowledgement'}})}
  return route.fulfill({response});
 });
 try{
  await agent.getByRole('button',{name:'Send',exact:true}).click();await began;
  assert.equal(await restore.isVisible(),true);assert.equal(await restore.isDisabled(),true);
  await body.fill('Newer agent draft');await mode.setChecked(!internal);release();
  await agent.locator('#status').filter({hasText:'Synthetic lost reply acknowledgement'}).waitFor();
  await restore.waitFor({state:'visible'});assert.equal(await restore.isDisabled(),false);
  agent.once('dialog',dialog=>dialog.dismiss());await restore.click();
  assert.equal(await body.inputValue(),'Newer agent draft');assert.equal(await mode.isChecked(),!internal);
  agent.once('dialog',dialog=>{assert.match(dialog.message(),/No message will be sent/);return dialog.accept()});if(internal)await restore.click();else{await restore.focus();await agent.keyboard.press('Enter')}
  assert.equal(await body.inputValue(),'Original uncertain agent reply');assert.equal(await mode.isChecked(),internal);
  assert.match(await agent.locator('#status').innerText(),/Nothing was sent/);
  assert.equal(requests.length,1);assert.equal(JSON.parse(fixture('counts')).messages,before+1);
  await agent.getByRole('button',{name:'Send',exact:true}).click();await restore.waitFor({state:'hidden'});
  assert.equal(requests.length,2);assert.equal(requests[1].client_id,requests[0].client_id);assert.equal(requests[1].action,requests[0].action);
  assert.equal(JSON.parse(fixture('counts')).messages,before+1);
  await visitor.reload();if(internal)assert.doesNotMatch(await visitor.locator('body').innerText(),/Original uncertain agent reply/);
  else await visitor.getByText('Support: Original uncertain agent reply',{exact:true}).waitFor();
  assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 }finally{release();await context.unrouteAll({behavior:'wait'})}
});


test('reply restore clears on known validation rejection and revoked private access',{timeout:45000},async t=>{
 const {visitor,agent,context,origin,fixture}=await environment(t,390);await create(visitor);await open(agent,origin);
 let rejected=true;
 await context.route('**/support-api.php',route=>{
  const input=route.request().postDataJSON();
  if(input?.action==='send')return route.fulfill({status:rejected?400:503,json:{error:rejected?'Synthetic known rejection':'Synthetic uncertain reply'}});
  return route.continue();
 });
 const restore=agent.getByRole('button',{name:'Restore unconfirmed reply',exact:true});
 await agent.getByLabel('Reply',{exact:true}).fill('Known rejected fixture');await agent.getByRole('button',{name:'Send',exact:true}).click();
 await agent.locator('#status').filter({hasText:'Synthetic known rejection'}).waitFor();assert.equal(await restore.isVisible(),false);
 rejected=false;await agent.getByLabel('Reply',{exact:true}).fill('Retained uncertain fixture');await agent.getByRole('button',{name:'Send',exact:true}).click();
 await agent.locator('#status').filter({hasText:'Synthetic uncertain reply'}).waitFor();assert.equal(await restore.isVisible(),true);
 fixture('revoke');await restore.waitFor({state:'hidden'});assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'');
 await agent.locator('#restore-reply').dispatchEvent('click');assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'','A private reset cannot restore the previous operation.');
 await context.unrouteAll({behavior:'wait'});assert.equal(JSON.parse(fixture('counts')).messages,1);
});
