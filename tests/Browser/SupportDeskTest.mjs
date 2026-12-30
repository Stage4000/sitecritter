import {visitorAccess,fixtureBearer,forwardVisitorRoute} from './SupportVisitorCookieFixture.mjs';
import { test as nodeTest, before, after } from 'node:test';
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
import {registerSupportBatchCases} from './support-batch-cases.mjs';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = fileURLToPath(new URL('../..', import.meta.url));
const php = process.env.PHP_BINARY || 'php';
let browser;
// Direct invocations retain the whole serial suite. CI opts into one of
// three disjoint shards, each with its own runner and Chromium instance.
const shard = process.env.SUPPORT_BROWSER_SHARD;
assert.ok(shard === undefined || /^[123]$/.test(shard), 'SUPPORT_BROWSER_SHARD must be 1, 2, or 3');
const cases = [];
const test = shard ? (...args) => { cases.push(args); } : nodeTest;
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

test('Support startup fails closed with actionable read guidance and recovers after reload', {timeout:30000}, async t=>{
    const {context,visitor,agent,origin,fixture,directory}=await environment(t,320);
    await create(visitor);
    const bootstrap=join(directory,'bootstrap','app.php');
    const original=readFileSync(bootstrap);
    const before=fixture('counts');
    try {
        writeFileSync(bootstrap, '<?php throw new RuntimeException("private synthetic startup failure");');
        const response=await context.request.get(origin+'/support-api.php?action=workspaces');
        assert.equal(response.status(),503);
        assert.match(response.headers()['content-type'],/application\/json/);
        assert.match(response.headers()['cache-control'],/no-store/);
        const body=await response.json();
        assert.match(body.error,/Reload the page.*administrator.*Support setup/);
        assert.doesNotMatch(body.error,/operation ID|private synthetic/i);
        const update=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1');
        assert.equal(update.status(),503);
        assert.match((await update.json()).error,/Try again in a moment/);
        const denied=await context.request.post(origin+'/support-api.php',{headers:{Origin:'https://unrelated.example'},data:{action:'send'}});
        assert.equal(denied.status(),403);
        const write=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{action:'send'}});
        assert.equal(write.status(),503);
        assert.match((await write.json()).error,/same operation ID/);
        await agent.goto(origin+'/support/?workspace=1');
        await agent.locator('#status').filter({hasText:'Support could not load.'}).waitFor();
        assert.doesNotMatch(await agent.locator('#status').innerText(),/operation ID|private synthetic/i);
    } finally {
        writeFileSync(bootstrap,original);
    }
    await agent.reload();
    await agent.getByRole('heading',{name:'Select a ticket'}).waitFor();
    await agent.getByRole('button',{name:/Synthetic browser ticket/}).waitFor();
    assert.equal(fixture('counts'),before);
});

test('widget uses its exact saved origin and refuses invalid saved configuration', {timeout:30000}, async t=>{
    const {context,origin,fixture}=await environment(t,320);
    const widget=origin+'/support-widget.php?site=browser-site-000001';
    const valid=await context.request.get(widget);
    assert.equal(valid.status(),200);
    assert.ok(valid.headers()['content-security-policy'].endsWith('frame-ancestors '+origin));
    assert.ok((await valid.text()).includes('data-parent-origin="'+origin+'"'));

    fixture('invalid-widget-origin');
    const invalid=await context.request.get(widget);
    assert.equal(invalid.status(),404);
    assert.ok(invalid.headers()['content-security-policy'].endsWith("frame-ancestors 'none'"));
    assert.equal(await invalid.text(),'Support is currently unavailable.');
});

test('browser readiness checks local capability without asking permission or showing an alert', {timeout:30000}, async t=>{
    const {context,agent,origin,fixture}=await environment(t,320);
    await context.addInitScript(()=>{
        window.readinessCalls={prompt:0,lookup:0,shown:0};
        window.readinessPermission='default';
        window.readinessScope='/support/';
        window.Notification=class {
            constructor(){window.readinessCalls.shown++}
            static get permission(){return window.readinessPermission}
            static async requestPermission(){window.readinessCalls.prompt++;return 'denied'}
        };
        Object.defineProperty(navigator.serviceWorker,'getRegistration',{configurable:true,value:async path=>{
            if(path==='/support/')window.readinessCalls.lookup++;
            if(window.readinessScope===null)return new Promise(()=>{});
            return {scope:new URL(window.readinessScope,location.href).href,active:{scriptURL:new URL('/support/sw.js',location.href).href}};
        }});
    });
    const before=fixture('counts');
    await agent.goto(origin+'/support/');
    const panel=agent.locator('#support-browser-readiness');
    await panel.locator('summary').press('Enter');
    assert.equal(await panel.getByRole('status').innerText(),'No browser check has run.');
    const check=panel.getByRole('button',{name:'Check this browser',exact:true});
    await check.press('Enter');
    await panel.getByText('A support worker is registered',{exact:true}).waitFor();
    assert.equal(await panel.locator('[data-readiness="permission"]').innerText(),'Not decided in this browser');
    assert.match(await panel.getByRole('status').innerText(),/No alert was sent and no setting changed/);
    assert.deepEqual(await agent.evaluate(()=>window.readinessCalls),{prompt:0,lookup:1,shown:0});
    await agent.evaluate(()=>{
        window.readinessPermission='denied';
        window.readinessScope='/';
        Object.defineProperty(navigator,'onLine',{configurable:true,value:false});
    });
    await check.press('Enter');
    await panel.getByText('Blocked in browser settings',{exact:true}).waitFor();
    assert.equal(await panel.locator('[data-readiness="network"]').innerText(),'Browser reports offline');
    assert.equal(await panel.locator('[data-readiness="worker"]').innerText(),'No active support worker was found');
    assert.deepEqual(await agent.evaluate(()=>window.readinessCalls),{prompt:0,lookup:2,shown:0});
    assert.equal(await check.evaluate(button=>document.activeElement===button),true);
    await agent.evaluate(()=>{window.readinessScope=null;});
    await check.press('Enter');
    await panel.getByText('Support worker status did not respond',{exact:true}).waitFor();
    assert.deepEqual(await agent.evaluate(()=>window.readinessCalls),{prompt:0,lookup:3,shown:0});
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.equal(fixture('counts'),before);
});
test('foreground test alert uses no ticket data and respects opt-in and quiet mode', {timeout:30000}, async t=>{
    const {visitor,agent,origin,fixture}=await environment(t,320);
    await create(visitor);
    await agent.addInitScript(()=>{
        window.supportTestAlerts=[];window.supportTestPrompts=0;window.supportTestClosed=0;
        class FixtureNotification {
            static permission='default';
            static async requestPermission(){window.supportTestPrompts++;this.permission='granted';return 'granted'}
            constructor(title,options){window.supportTestAlerts.push([title,options.body,options.tag])}
            close(){window.supportTestClosed++}
        }
        Object.defineProperty(window,'Notification',{value:FixtureNotification,configurable:true});
    });
    await open(agent,origin);
    const before=fixture('counts');
    const sample=agent.getByRole('button',{name:'Try a test alert',exact:true});
    const status=agent.locator('#test-notification-status');
    await sample.press('Enter');
    await status.filter({hasText:'Enable notifications in this window before trying a test alert.'}).waitFor();
    assert.equal(await agent.evaluate(()=>window.supportTestPrompts),0);
    assert.deepEqual(await agent.evaluate(()=>window.supportTestAlerts),[]);

    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    const disable=agent.getByRole('button',{name:'Disable notifications',exact:true});
    await disable.waitFor();
    await sample.press('Enter');
    await status.filter({hasText:/Test requested. If no alert appears/}).waitFor();
    assert.deepEqual(await agent.evaluate(()=>window.supportTestAlerts),
        [['SiteCritter support test','This is a sample alert. No ticket has changed.','sc-support-test']]);
    assert.equal(await agent.evaluate(()=>window.supportTestPrompts),1);

    const quiet=agent.getByRole('button',{name:'Quiet mode',exact:true});
    await quiet.press('Enter');
    assert.equal(await agent.evaluate(()=>window.supportTestClosed),1);
    await sample.press('Enter');
    await status.filter({hasText:'Alerts are paused in this window. Your inbox still receives updates.'}).waitFor();
    assert.equal(await agent.evaluate(()=>window.supportTestAlerts.length),1);
    await quiet.press('Enter');
    await sample.press('Enter');
    assert.equal(await agent.evaluate(()=>window.supportTestAlerts.length),2);
    await disable.press('Enter');
    assert.equal(await agent.evaluate(()=>window.supportTestClosed),2);
    assert.equal(await status.innerText(),'');
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.equal(fixture('counts'),before);
});
test('foreground test alert turns off foreground alerts if this browser cannot show them', {timeout:30000}, async t=>{
    const {visitor,agent,origin,fixture}=await environment(t,320);
    await create(visitor);
    await agent.addInitScript(()=>{
        window.sampleConstructorCalls=0;window.samplePermissionRequests=0;
        class RefusedNotification {
            static permission='granted';
            static async requestPermission(){window.samplePermissionRequests++;return 'granted'}
            constructor(){window.sampleConstructorCalls++;throw new DOMException('Synthetic notification refusal','NotSupportedError')}
        }
        Object.defineProperty(window,'Notification',{value:RefusedNotification,configurable:true});
    });
    await open(agent,origin);
    const before=fixture('counts');
    const enable=agent.getByRole('button',{name:'Enable notifications',exact:true});
    const sample=agent.getByRole('button',{name:'Try a test alert',exact:true});
    await enable.press('Enter');
    await agent.getByRole('button',{name:'Disable notifications',exact:true}).waitFor();
    await sample.press('Enter');
    const explanation=agent.locator('#test-notification-status');
    assert.match(await explanation.innerText(),/could not show a test alert/);
    assert.equal(await enable.isVisible(),true,'An unavailable alert must not leave the browser marked as enabled.');
    assert.match(await agent.locator('#notification-status').innerText(),/unavailable.*Use the inbox/);
    await sample.press('Enter');
    assert.match(await explanation.innerText(),/Enable notifications in this window/);
    assert.deepEqual(await agent.evaluate(()=>[window.sampleConstructorCalls,window.samplePermissionRequests]),[1,0]);
    assert.equal(fixture('counts'),before);
});
test('fixture retries a loopback backend bind collision without changing the visitor origin', {timeout:30000}, async t => {
    const occupied = net.createServer(socket => socket.destroy());
    occupied.listen(0, '127.0.0.1');
    await once(occupied, 'listening');
    try {
        const {context, origin} = await environment(t, 390, false, true, occupied.address().port);
        const response = await context.request.get(origin + '/support-api.php?action=inbox&workspace=1');
        assert.equal(response.status(), 200);
    } finally {
        await new Promise(resolve => occupied.close(resolve));
    }
});
test('regular support access does not expose the legacy setup screen or API', { timeout: 30000 }, async t => {
    const { context, agent, origin } = await environment(t, 390, false, false);
    await agent.goto(origin + '/support/');
    await agent.waitForURL(origin + '/support/?workspace=1');
    assert.equal(await agent.getByLabel('Support workspace',{exact:true}).isVisible(), false);
    assert.equal(await agent.getByRole('link', { name:'Support setup', exact:true }).count(), 0);
    const settings = await context.request.get(origin + '/support/settings/');
    const api = await context.request.get(origin + '/support-api.php?action=setup-workspaces');
    assert.equal(settings.status(), 404);
    assert.equal(api.status(), 404);
    assert.equal((await api.json()).error, 'Support setup is unavailable.');
    const inbox = await context.request.get(origin + '/support-api.php?action=inbox&workspace=1');
    assert.equal(inbox.status(), 200);
    assert.ok(Array.isArray((await inbox.json()).tickets));
});

async function keyboard(page, target) {
    for (let i = 0; i < 40 && !await target.evaluate(el => el === document.activeElement); i++) await page.keyboard.press('Tab');
    assert.equal(await target.evaluate(el => el === document.activeElement), true);
    assert.equal(await target.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
    await page.keyboard.press('Enter');
}
async function create(visitor) {
    await visitor.getByLabel('Topic').fill('Synthetic browser ticket');
    await visitor.getByLabel('Message', { exact: true }).fill('Hello <script>window.__supportXss=1</script>');
    await keyboard(visitor, visitor.getByRole('button', { name: 'Send message' }));
    await visitor.getByText('You: Hello <script>window.__supportXss=1</script>', { exact: true }).waitFor();
    assert.equal(await visitor.evaluate(() => window.__supportXss), undefined);
}
async function open(agent, origin) {
    await agent.goto(origin + '/support/?workspace=1');
    await agent.getByRole('button', { name: /Synthetic browser ticket/ }).waitFor();
    assert.equal(await agent.getByRole('button', { name: 'Remember this device' }).isDisabled(), true);
    await keyboard(agent, agent.getByRole('button', { name: /Synthetic browser ticket/ }));
    await agent.getByRole('heading', { name: 'Synthetic browser ticket' }).waitFor();
}
for (const width of [320,1280]) test(`durable unread activity spans queue filters and clears only after opening the saved conversation at ${width}px`, {timeout:45000}, async t=>{
    const {context,visitor,agent,origin,fixture}=await environment(t,width);
    await create(visitor);
    await agent.goto(origin+'/support/?workspace=1');
    const activity=agent.locator('#unread-activity');
    const summary=activity.locator('summary');
    await activity.waitFor({state:'visible'});
    await agent.evaluate(()=>{
        class DeniedNotification { static permission='denied'; }
        Object.defineProperty(window,'Notification',{value:DeniedNotification,configurable:true});
    });
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    await agent.locator('#notification-status').filter({hasText:'Browser permission is blocked.'}).waitFor();
    if(width===320)await agent.evaluate(()=>document.documentElement.style.fontSize='200%');
    const beforeFallback=fixture('counts');
    await agent.getByRole('link',{name:'Open unread messages',exact:true}).press('Enter',{timeout:4000});
    assert.equal(await activity.evaluate(panel=>panel.open),true);
    assert.equal(await summary.evaluate(element=>element===document.activeElement),true);
    assert.equal(agent.url(),origin+'/support/?workspace=1','The shortcut does not navigate or select a ticket');
    assert.equal(fixture('counts'),beforeFallback,'Opening the fallback does not acknowledge a message');
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    if(process.env.SUPPORT_UNREAD_SCREENSHOTS){
        mkdirSync(process.env.SUPPORT_UNREAD_SCREENSHOTS,{recursive:true});
        await agent.screenshot({path:join(process.env.SUPPORT_UNREAD_SCREENSHOTS,`unread-${width}.png`),fullPage:true});
    }
    const link=activity.locator('a');
    assert.equal(await link.count(),1);
    assert.match(await link.innerText(),/Ticket #\d+ · Synthetic browser ticket/);
    assert.doesNotMatch(await activity.innerText(),/Hello <script>|INTERNAL/);
    const before=fixture('counts');
    await agent.getByLabel('Ticket reading state').selectOption('read');
    await agent.getByRole('button',{name:'Filter tickets'}).click();
    await agent.locator('#inbox-empty').waitFor({state:'visible'});
    assert.equal(await link.count(),1,'The event feed is independent of queue filters');
    assert.equal(fixture('counts'),before,'Opening and filtering the feed does not acknowledge a message');
    await link.press('Enter');
    await agent.getByRole('heading',{name:'Synthetic browser ticket'}).waitFor();
    await activity.locator('#unread-activity-empty').waitFor({state:'visible',timeout:10000});
    assert.equal(await link.count(),0);
    const api=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1');
    assert.equal(api.status(),200);
    assert.deepEqual((await api.json()).unread_activity.items,[]);
});
for(const width of [320,1280])test('Polling the final filtered ticket out of the inbox recovers keyboard focus without opening a ticket at '+width+'px',{timeout:30000},async t=>{
    const {context,visitor,agent,origin,fixture}=await environment(t,width);
    await create(visitor);
    await agent.addInitScript(()=>{
        const normal=window.setInterval.bind(window);
        window.setInterval=(callback,delay,...args)=>{
            if(delay===5000){window.fixtureInboxPoll=callback;return 0}
            return normal(callback,delay,...args);
        };
    });
    await agent.goto(origin+'/support/?workspace=1');
    const ticket=agent.getByRole('button',{name:/Synthetic browser ticket/});
    await ticket.waitFor();
    const status=agent.getByLabel('Ticket status',{exact:true});
    await status.selectOption('open');
    await agent.getByRole('button',{name:'Filter tickets',exact:true}).press('Enter');
    await agent.waitForFunction(()=>document.getElementById('ticket-filter-status').value==='open');
    const peer=await context.newPage();
    await open(peer,origin);
    await peer.getByLabel('Status',{exact:true}).selectOption('resolved');
    await peer.getByRole('button',{name:'Update ticket'}).click();
    await peer.getByRole('button',{name:/Synthetic browser ticket · resolved/}).waitFor();
    const before=fixture('counts');
    await agent.bringToFront();
    await ticket.focus();
    assert.equal(await ticket.evaluate(el=>el===document.activeElement),true);
    await agent.evaluate(()=>window.fixtureInboxPoll());
    await agent.locator('#inbox-empty:visible').waitFor();
    assert.equal(await ticket.count(),0);
    assert.equal(await status.inputValue(),'open');
    assert.equal(await agent.getByRole('heading',{name:'Select a ticket'}).count(),1);
    assert.equal(fixture('counts'),before);
    const search=agent.getByLabel('Search by subject or ticket number',{exact:true});
    assert.equal(await search.evaluate(el=>el===document.activeElement),true);
    await agent.keyboard.type('#999999');
    await agent.keyboard.press('Enter');
    await agent.locator('#empty-inbox:visible').waitFor();
    assert.match(await agent.locator('#empty-inbox').textContent(),/No ticket matches this number/);
    assert.equal(await status.inputValue(),'open');
    assert.equal(fixture('counts'),before);
});

test('Polling focus remains on another queue control and uses a remaining ticket only when the focused row is gone',{timeout:30000},async t=>{
    const {context,visitor,agent,origin,fixture}=await environment(t,390);
    await create(visitor);
    const second=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{
        action:'start',site:'browser-site-000001',capability:'b'.repeat(64),client_id:'queue-focus-second-01',
        subject:'Other open ticket',body:'A separate synthetic message',
    }});
    assert.equal(second.status(),201);
    await agent.addInitScript(()=>{
        const normal=window.setInterval.bind(window);
        window.setInterval=(callback,delay,...args)=>{
            if(delay===5000){window.fixtureInboxPoll=callback;return 0}
            return normal(callback,delay,...args);
        };
    });
    const peer=await context.newPage();
    await agent.goto(origin+'/support/?workspace=1');
    const first=agent.getByRole('button',{name:/Synthetic browser ticket/});
    const other=agent.getByRole('button',{name:/Other open ticket/});
    await first.waitFor();
    await other.waitFor();
    const status=agent.getByLabel('Ticket status',{exact:true});
    await status.selectOption('open');
    await Promise.all([
        agent.waitForResponse(r=>new URL(r.url()).searchParams.get('action')==='inbox'&&new URL(r.url()).searchParams.get('status')==='open'),
        agent.getByRole('button',{name:'Filter tickets',exact:true}).press('Enter'),
    ]);
    await open(peer,origin);
    await peer.getByLabel('Status',{exact:true}).selectOption('resolved');
    await peer.getByRole('button',{name:'Update ticket'}).click();
    await peer.getByRole('button',{name:/Synthetic browser ticket · resolved/}).waitFor();
    const before=fixture('counts');
    await first.focus();
    await agent.evaluate(()=>window.fixtureInboxPoll());
    assert.equal(await first.count(),0);
    assert.equal(await other.evaluate(el=>el===document.activeElement),true);
    assert.equal(fixture('counts'),before);
    await peer.getByRole('button',{name:/Other open ticket/}).click();
    await peer.getByRole('heading',{name:'Other open ticket'}).waitFor();
    await peer.getByLabel('Status',{exact:true}).selectOption('resolved');
    await peer.getByRole('button',{name:'Update ticket'}).click();
    await peer.getByRole('button',{name:/Other open ticket · resolved/}).waitFor();
    const afterPeer=fixture('counts');
    let release,requested;
    const held=new Promise(resolve=>release=resolve);
    const waiting=new Promise(resolve=>requested=resolve);
    t.after(()=>release());
    await agent.route('**/support-api.php?**',async route=>{
        const url=new URL(route.request().url());
        if(url.searchParams.get('action')!=='inbox'||url.searchParams.get('status')!=='open')return route.continue();
        const response=await route.fetch();
        requested();
        await held;
        return route.fulfill({response});
    });
    await other.focus();
    const refresh=agent.evaluate(()=>window.fixtureInboxPoll());
    await waiting;
    const assignment=agent.getByLabel('Ticket assignment',{exact:true});
    await assignment.focus();
    release();
    await refresh;
    assert.equal(await other.count(),0);
    assert.equal(await assignment.evaluate(el=>el===document.activeElement),true);
    assert.equal(await status.inputValue(),'open');
    assert.equal(await agent.getByRole('heading',{name:'Select a ticket'}).count(),1);
    assert.equal(fixture('counts'),afterPeer);
});

test('activity feeds keep keyboard focus when an earlier row disappears during polling',{timeout:30000},async t=>{
    const {context,visitor,agent,origin}=await environment(t,320);
    agent.setDefaultTimeout(5000);
    await create(visitor);
    await agent.addInitScript(()=>{
        const normal=window.setInterval.bind(window);
        window.setInterval=(callback,delay,...args)=>{
            if(delay===5000){window.fixtureActivityPoll=callback;return 0}
            return normal(callback,delay,...args);
        };
    });
    const phases={unread_activity:0,assignment_activity:0};
    const rows=[
        {event_id:102,conversation_id:2,subject:'Earlier fixture row',created_at:1730611800,status:'open'},
        {event_id:101,conversation_id:1,subject:'Focused fixture row',created_at:1730611700,status:'open'},
    ];
    await context.route('**/support-api.php?**',async route=>{
        if(new URL(route.request().url()).searchParams.get('action')!=='inbox')return route.continue();
        const response=await route.fetch(), body=await response.json();
        for(const [key,phase] of Object.entries(phases))body[key]={items:rows.slice(phase),has_more:false};
        await route.fulfill({response,json:body});
    });
    await agent.goto(origin+'/support/?workspace=1');
    await agent.getByRole('button',{name:/Synthetic browser ticket/}).waitFor();
    await agent.waitForFunction(()=>typeof window.fixtureActivityPoll==='function');
    const poll=()=>agent.evaluate(()=>window.fixtureActivityPoll());
    for(const [field,panelId] of [['unread_activity','unread-activity'],['assignment_activity','assignment-activity']]){
        const panel=agent.locator('#'+panelId),summary=panel.locator('summary');
        await summary.press('Enter');
        const link=panel.getByRole('link',{name:/Focused fixture row/});
        await link.focus();
        assert.equal(await link.evaluate(el=>el===document.activeElement),true);
        phases[field]=1;
        await poll();
        assert.equal(await panel.getByRole('link',{name:/Earlier fixture row/}).count(),0);
        assert.equal(await link.evaluate(el=>el===document.activeElement),true,'The retained activity link keeps keyboard focus');
        phases[field]=2;
        await poll();
        assert.equal(await panel.getByRole('link').count(),0);
        assert.equal(await summary.evaluate(el=>el===document.activeElement),true,'A removed focused link returns focus to its own activity summary');
    }
    const outside=agent.getByLabel('Ticket assignment',{exact:true});
    await outside.focus();
    phases.unread_activity=0;phases.assignment_activity=0;
    await poll();
    assert.equal(await outside.evaluate(el=>el===document.activeElement),true,'Background activity does not steal focus from queue controls');
});
registerSupportBatchCases({test,assert,environment});

test('older support tickets remain reachable and newest navigation returns to the first page', {timeout:30000}, async t=>{
    const {agent,origin,fixture}=await environment(t,390);fixture('many-tickets');
    await agent.addInitScript(()=>{
        window.supportNotices=[];
        window.supportNoticeCloses=0;
        class FixtureNotification {
            static permission='granted';
            static async requestPermission(){return 'granted'}
            constructor(title){window.supportNotices.push(title)}
            close(){window.supportNoticeCloses++}
        }
        Object.defineProperty(window,'Notification',{value:FixtureNotification,configurable:true});
    });
    await agent.goto(origin+'/support/?workspace=1');
    await agent.getByRole('button',{name:/Paged ticket 100/}).waitFor();
    assert.equal(await agent.locator('#inbox button').count(),100);
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).click();
    await agent.getByRole('button',{name:'Older tickets',exact:true}).click();
    await agent.getByRole('button',{name:/Paged ticket 0 ·/}).waitFor();
    assert.equal(await agent.locator('#inbox button').count(),1);
    assert.deepEqual(await agent.evaluate(()=>window.supportNotices),[]);
    assert.equal(await agent.locator('#inbox-new-activity').textContent(),'');
    fixture('page-reply');
    await agent.waitForFunction(()=>window.supportNotices.length===1);
    assert.equal(await agent.locator('#inbox-new-activity').getAttribute('role'),'status');
    assert.equal(await agent.locator('#inbox-new-activity').textContent(),'New unread activity in 1 ticket.');
    assert.equal(await agent.locator('#inbox-unread-count').innerText(),'1 ticket with unread activity on this page.');
    await agent.evaluate(()=>{
        window.unreadMutations=0;
        const watch=new MutationObserver(changes=>window.unreadMutations+=changes.length);
        watch.observe(document.querySelector('#inbox-new-activity'),{childList:true,subtree:true});
    });
    await agent.waitForResponse(response=>response.url().includes('action=inbox')&&response.ok());
    assert.equal(await agent.evaluate(()=>window.unreadMutations),0);
    await keyboard(agent,agent.getByRole('button',{name:'Disable notifications',exact:true}));
    await agent.locator('#notification-status').filter({hasText:'Notifications are off for this window.'}).waitFor();
    assert.equal(await agent.evaluate(()=>window.supportNoticeCloses),1);
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).waitFor();
    await agent.getByRole('button',{name:/Paged ticket 0 ·/}).click();
    await agent.getByRole('heading',{name:'Paged ticket 0',exact:true}).waitFor();
    await agent.getByRole('button',{name:'Newest tickets',exact:true}).click();
    await agent.getByRole('button',{name:/Paged ticket 100/}).waitFor();
});

test('rejected message drafts can be corrected and a saved reply never clears newer edits', {timeout:45000},async t=>{
    const {context,visitor,agent,origin}=await environment(t,1280);await create(visitor);await open(agent,origin);
    for(const [page,label,button,action] of [[agent,'Reply','Send','send'],[visitor,'Message','Send message','visitor-send']]){
        const input=page.getByLabel(label,{exact:true}),submit=page.getByRole('button',{name:button,exact:true});
        for(const invalid of ['   ','😀'.repeat(4000)]){
            await input.fill(invalid);await submit.click();
            await page.locator('#status').filter({hasText:'Enter a message of at most'}).waitFor();
        }
        let release,started;const sent=new Promise(r=>{started=r}),gate=new Promise(r=>{release=r});
        await context.route('**/support-api.php',async route=>{
            if(route.request().method()==='POST'&&route.request().postDataJSON()?.action===action){
                const response=await (action==='visitor-send'?forwardVisitorRoute(route):route.fetch());
                started();await gate;return route.fulfill({response});
            }return route.continue();
        });
        await input.fill('Confirmed original '+action);await submit.click();await sent;
        await input.fill('Newer unsent '+action);release();
        await page.getByText((action==='send'?'':'You: ')+'Confirmed original '+action,{exact:true}).waitFor();
        assert.equal(await input.inputValue(),'Newer unsent '+action);
        await input.fill('');await context.unrouteAll({behavior:'wait'});
    }
});

for (const width of [390, 1280]) {
    test(`support visitor/agent keyboard workflow, privacy and revocation at ${width}px`, { timeout: 60000 }, async t => {
        const { visitor, agent, origin, fixture } = await environment(t, width);
        await create(visitor); await open(agent, origin);
        await visitor.locator('#visitor-ticket-state').filter({hasText:'Last recorded ticket status: Open.'}).waitFor();
        assert.deepEqual(await agent.getByLabel('Support workspace', { exact: true }).locator('option').allTextContents(), ['Choose a support workspace', 'Synthetic client']);
        assert.deepEqual(await agent.getByLabel('Assigned agent', { exact: true }).locator('option').allTextContents(), ['Unassigned', 'Synthetic agent']);
        await agent.getByLabel('Reply', { exact: true }).fill('Human reply');
        await keyboard(agent, agent.getByRole('button', { name: 'Send', exact: true }));
        await visitor.getByText('Support: Human reply', { exact: true }).waitFor();
        await agent.getByLabel('Reply', { exact: true }).fill('INTERNAL SYNTHETIC NOTE');
        await agent.getByLabel('Internal note (agents only)').check();
        await agent.getByRole('button', { name: 'Send', exact: true }).click();
        await agent.getByText('INTERNAL SYNTHETIC NOTE', { exact: true }).waitFor();
        await visitor.reload(); await visitor.getByText('Support: Human reply', { exact: true }).waitFor();
        assert.doesNotMatch(await visitor.locator('body').innerText(), /INTERNAL SYNTHETIC NOTE/);
        await agent.getByLabel('Status', { exact: true }).selectOption('pending');
        await agent.getByRole('button', { name: 'Update ticket' }).click();
        const visitorStatus = visitor.locator('#visitor-ticket-state');
        await visitorStatus.filter({hasText:'Last recorded ticket status: Pending.'}).waitFor();
        assert.match(await visitorStatus.innerText(), /a new saved reply moves this ticket back to Open/);
        const queueStatus = agent.getByLabel('Ticket status', {exact:true});
        const applyQueueStatus = agent.getByRole('button', {name:'Filter tickets',exact:true});
        // Hold exactly one real polling response so the keyboard submission races a busy inbox.
        // At the other viewport retain the ordinary user journey.
        if(width===1280){
            let signalPoll, releasePoll, finishPoll, captured=false;
            const pollCaptured=new Promise(resolve=>{signalPoll=resolve});
            const release=new Promise(resolve=>{releasePoll=resolve});
            const pollFinished=new Promise(resolve=>{finishPoll=resolve});
            const keepPoll=async route=>{
                const url=new URL(route.request().url());
                if(captured||url.searchParams.get('action')!=='inbox'||url.searchParams.get('status')!=='')return route.continue();
                captured=true;
                const realResponse=await route.fetch();
                signalPoll();
                try{await release;await route.fulfill({response:realResponse});}
                finally{finishPoll();}
            };
            await agent.route('**/support-api.php?*',keepPoll);
            try{
                await pollCaptured;
                await queueStatus.selectOption('open');
                await keyboard(agent, applyQueueStatus);
                assert.equal(await queueStatus.inputValue(),'open','Polling must not discard an explicitly submitted filter');
                assert.match(await agent.locator('#status').innerText(),/Applying your ticket filters/);
            }finally{
                releasePoll();
                if(captured)await pollFinished;
                await agent.unroute('**/support-api.php?*',keepPoll);
            }
        }else{
            await queueStatus.selectOption('open');
            await keyboard(agent, applyQueueStatus);
        }
        await agent.getByRole('button', {name:/Synthetic browser ticket/}).waitFor({state:'hidden'});
        await visitor.getByLabel('Message', {exact:true}).fill('I have a new update');
        await keyboard(visitor, visitor.getByRole('button', {name:'Send message',exact:true}));
        await visitor.getByText('You: I have a new update', {exact:true}).waitFor();
        await visitorStatus.filter({hasText:'Last recorded ticket status: Open.'}).waitFor();
        await agent.getByRole('button', {name:/Synthetic browser ticket · open/}).waitFor();
        assert.equal(await queueStatus.inputValue(), 'open', 'The pending ticket returns to the Open queue without clearing filters.');
        await agent.getByText('I have a new update', {exact:true}).waitFor();
        await agent.getByLabel('Assigned agent', { exact: true }).selectOption('1');
        await agent.getByLabel('Status', { exact: true }).selectOption('resolved');
        await agent.getByRole('button', { name: 'Update ticket' }).click();
        await visitorStatus.filter({hasText:'Last recorded ticket status: Resolved.'}).waitFor();
        await queueStatus.selectOption('');
        await keyboard(agent, applyQueueStatus);
        await agent.getByRole('button', { name: /Synthetic browser ticket · resolved/ }).waitFor();
        assert.match(await visitor.locator('#visitor-ticket-state').innerText(),/A saved message reopens this ticket/);
        await visitor.getByLabel('Message', { exact: true }).fill('Please reopen');
        await visitor.getByRole('button', { name: 'Send message' }).click();
        await agent.getByRole('button', { name: /Synthetic browser ticket · open/ }).waitFor();
        await visitor.locator('#visitor-ticket-state').filter({hasText:'Last recorded ticket status: Open.'}).waitFor();
        assert.equal(await agent.locator('main').count(), 1);
        for (const page of [visitor, agent]) assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        for (const page of [visitor, agent]) {
            assert.equal(await page.getByRole('main').count(), 1);
            await page.getByRole('link', { name: 'Skip to support' }).focus();
            await page.keyboard.press('Enter');
            assert.equal(await page.locator('#support-main').evaluate(el => el === document.activeElement), true);
        }
        if (process.env.SUPPORT_SCREENSHOT_DIR) await agent.screenshot({ path: resolve(process.env.SUPPORT_SCREENSHOT_DIR, `support-agent-${width}.png`), fullPage: true });
        await agent.getByLabel('Reply', { exact: true }).fill('Private unsent draft');
        fixture('revoke'); await agent.reload();
        await agent.getByRole('heading', { name: 'Support access unavailable' }).waitFor();
        assert.equal(await agent.locator('#messages').innerText(), '');
        assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), '');
        assert.doesNotMatch(await agent.locator('#inbox').innerText(), /Synthetic browser ticket/);
        assert.doesNotMatch(await agent.getByLabel('Support workspace', { exact: true }).innerText(), /Synthetic client/);
        assert.doesNotMatch(await agent.getByLabel('Assigned agent', { exact: true }).innerText(), /Synthetic agent/);
        if (process.env.SUPPORT_SCREENSHOT_DIR) await visitor.screenshot({ path: resolve(process.env.SUPPORT_SCREENSHOT_DIR, `support-visitor-${width}.png`), fullPage: true });
    });
}

test('uncertain support reply retries the same identity, account switching clears content, service worker stores no private cache', { timeout: 60000 }, async t => {
    const { context, visitor, agent, origin, fixture } = await environment(t, 1280);
    await create(visitor); await open(agent, origin);
    const sends = []; let loseResponse = true;
    await context.route('**/support-api.php', async route => {
        const input = route.request().postDataJSON();
        if (input?.action === 'send') {
            sends.push(input.client_id);
            const response = await route.fetch();
            if (loseResponse) { loseResponse = false; await route.abort('failed'); return; }
            return route.fulfill({ response });
        }
        return route.continue();
    });
    await agent.getByLabel('Reply', { exact: true }).fill('Keep uncertain reply');
    await agent.getByRole('button', { name: 'Send', exact: true }).click();
    await agent.locator('#status').filter({ hasText: 'Retry uses the same message ID' }).waitFor();
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), 'Keep uncertain reply');
    const inboxPoll=response=>new URL(response.url()).searchParams.get('action')==='inbox'&&response.ok();
    await agent.waitForResponse(inboxPoll);
    await agent.locator('#status').filter({hasText:'Reply confirmation is pending.'}).waitFor({timeout:2000});
    assert.equal(sends.length,1,'A successful history/inbox poll must not retry the reply.');
    await context.setOffline(true);
    await agent.locator('#status').filter({hasText:'You are offline.'}).filter({hasText:'Reply confirmation is pending.'}).waitFor();
    await context.setOffline(false);await agent.waitForResponse(inboxPoll);
    await agent.locator('#status').filter({hasText:'Reply confirmation is pending.'}).waitFor();
    assert.equal(sends.length,1);assert.equal(JSON.parse(fixture('counts')).messages,2);
    assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep uncertain reply');
    await agent.getByRole('button', { name: 'Send', exact: true }).click();
    await agent.getByText('Keep uncertain reply', { exact: true }).waitFor();
    await agent.locator('#status').filter({hasText:/Reply saved\.|Connected\./}).waitFor();
    assert.doesNotMatch(await agent.locator('#status').innerText(),/confirmation is pending/);
    assert.equal(sends.length, 2); assert.equal(sends[0], sends[1]);
    assert.equal(JSON.parse(fixture('counts')).messages, 2);
    await context.unrouteAll({ behavior: 'wait' });
    await agent.evaluate(() => navigator.serviceWorker.ready);
    assert.deepEqual(await agent.evaluate(() => caches.keys()), []);
    await agent.getByLabel('Reply', { exact: true }).fill('Draft across worker update');
    await agent.evaluate(async () => { const registration = await navigator.serviceWorker.ready; await registration.update(); });
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), 'Draft across worker update');
    fixture('switch');
    await agent.reload(); await agent.locator('#status').filter({ hasText: 'Choose a support workspace' }).waitFor();
    assert.equal(await agent.locator('#messages').innerText(), '');
    assert.deepEqual(await agent.evaluate(() => caches.keys()), []);
});

test('Support app relaunches offline without revealing private data or replaying a draft', { timeout: 45000 }, async t => {
    const { context, visitor, agent, origin, fixture } = await environment(t, 320, false, false);
    await create(visitor); await open(agent, origin);
    await agent.evaluate(() => navigator.serviceWorker.ready);
    await agent.waitForFunction(() => navigator.serviceWorker.controller?.state === 'activated');
    await agent.getByLabel('Reply', { exact: true }).fill('Private reply remains in its original tab');
    const originalCounts = JSON.parse(fixture('counts'));
    await context.setOffline(true);
    const launch = await context.newPage();
    await launch.emulateMedia({ colorScheme: 'dark' });
    const response = await launch.goto(origin + '/support/');
    assert.equal(response.fromServiceWorker(), true);
    assert.equal(response.status(), 503);
    assert.equal(response.headers()['cache-control'], 'private, no-store');
    await launch.getByRole('heading', { name: 'Support is offline', exact: true }).waitFor();
    assert.equal(await launch.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    assert.doesNotMatch(await launch.locator('body').innerText(), /Synthetic browser ticket|Private reply remains/);
    assert.equal(await launch.locator('script,form,input,textarea').count(), 0);
    assert.deepEqual(await launch.evaluate(() => caches.keys()), []);
    const privateLink = await context.newPage();
    await assert.rejects(privateLink.goto(origin + '/support/?workspace=1'), /ERR_INTERNET_DISCONNECTED/);
    await privateLink.close();
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), 'Private reply remains in its original tab');
    await context.setOffline(false);
    const online = launch.waitForResponse(response => response.url() === origin + '/support/');
    await keyboard(launch, launch.getByRole('link', { name: 'Try opening Support again', exact: true }));
    assert.equal((await online).status(), 200);
    await launch.getByRole('button', { name: /Synthetic browser ticket/ }).waitFor({ timeout: 10000 });
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), 'Private reply remains in its original tab');
    assert.equal(await launch.getByRole('heading', { name: 'Support is offline', exact: true }).count(), 0);
    assert.deepEqual(JSON.parse(fixture('counts')), originalCounts);
    assert.deepEqual(await launch.evaluate(() => caches.keys()), []);
});

test('offline visitor reply stays visible and reconnect never silently resends it', { timeout: 60000 }, async t => {
    const { context, visitor, agent, origin, fixture } = await environment(t, 390);
    await create(visitor); await open(agent, origin);
    await context.setOffline(true);
    await visitor.locator('#connection-status').filter({ hasText: 'Your browser is offline' }).waitFor();
    await visitor.getByLabel('Message', { exact: true }).fill('Keep this offline reply');
    await visitor.getByRole('button', { name: 'Send message' }).click();
    await visitor.locator('#connection-status').filter({ hasText: 'Your browser is offline' }).waitFor();
    assert.equal(await visitor.getByLabel('Message', { exact: true }).inputValue(), 'Keep this offline reply');
    assert.equal(JSON.parse(fixture('counts')).messages, 1);
    await context.setOffline(false);
    await visitor.waitForResponse(response => {
        if (!response.url().endsWith('/support-api.php') || response.request().method() !== 'POST') return false;
        return response.request().postDataJSON().action === 'visitor-history' && response.ok();
    });
    assert.equal(JSON.parse(fixture('counts')).messages, 1);
    await visitor.getByRole('button', { name: 'Send message' }).click();
    await visitor.getByText('You: Keep this offline reply', { exact: true }).waitFor();
    assert.equal(JSON.parse(fixture('counts')).messages, 2);
    await visitor.reload();
    await visitor.getByText('You: Keep this offline reply', { exact: true }).waitFor();
    assert.equal(await visitor.getByText('You: Keep this offline reply', { exact: true }).count(), 1);
    assert.equal(await visitor.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
});

test('disabled remembered sessions refuse an otherwise valid device cookie after platform sign-out', { timeout: 60000 }, async t => {
    const { context, visitor, agent, origin, fixture } = await environment(t, 1280);
    // Issue the synthetic device before inbox polling starts a competing
    // SQLite write. The browser still receives its cookie only after sign-in.
    const token = fixture('device');
    await create(visitor); await open(agent, origin);
    await context.addCookies([{ name: '__Secure-sc-support', value: token, domain: 'localhost', path: '/support-api.php', secure: true, httpOnly: true, sameSite: 'Strict' }]);
    fixture('signout');
    await agent.reload();
    await agent.getByRole('heading', { name: 'Sign in to continue' }).waitFor();
    assert.equal(await agent.getByRole('link', { name:'Sign in to SiteCritter',exact:true }).getAttribute('href'),'/login?support_return=app');
    assert.equal(await agent.locator('#messages').innerText(), '');
    assert.equal(await agent.getByRole('button', { name: 'Remember this device' }).isDisabled(), true);
    const response = await context.request.get(origin + '/support-api.php?workspace=1');
    assert.equal(response.status(), 401);
});

test('polling preserves edited ticket settings and a concurrent update requires explicit reload without losing reply text', { timeout: 60000 }, async t => {
    const { context, visitor, agent, origin } = await environment(t, 1280);
    await create(visitor); await open(agent, origin);
    await agent.getByLabel('Reply', { exact: true }).fill('Keep my unsent reply');
    await agent.getByLabel('Status', { exact: true }).selectOption('pending');
    const peer = await context.newPage(); await open(peer, origin);
    await peer.getByLabel('Status', { exact: true }).selectOption('resolved');
    await peer.getByRole('button', { name: 'Update ticket' }).click();
    await peer.getByRole('button', { name: /Synthetic browser ticket · resolved/ }).waitFor();
    await agent.bringToFront();
    await agent.getByRole('button', { name: /Synthetic browser ticket · resolved/ }).waitFor();
    assert.equal(await agent.getByLabel('Status', { exact: true }).inputValue(), 'pending');
    await agent.getByRole('button', { name: 'Update ticket' }).click();
    await agent.locator('#status').filter({ hasText: 'Ticket changed. Reload ticket settings' }).waitFor();
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), 'Keep my unsent reply');
    await agent.getByRole('button', { name: 'Reload ticket settings' }).click();
    await agent.waitForFunction(() => document.getElementById('ticket-status').value === 'resolved');
    assert.equal(await agent.getByLabel('Status', { exact: true }).inputValue(), 'resolved');
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), 'Keep my unsent reply');
    await agent.getByLabel('Status', { exact: true }).selectOption('pending');
    await agent.getByRole('button', { name: 'Update ticket' }).click();
    await agent.getByRole('button', { name: /Synthetic browser ticket · pending/ }).waitFor();
});

test('an unsent reply cannot follow a switch to another conversation', { timeout: 60000 }, async t => {
    const { context, visitor, agent, origin } = await environment(t, 390);
    await create(visitor); await open(agent, origin);
    await agent.getByRole('button', { name: /Synthetic browser ticket/ }).focus();
    const response = await context.request.post(origin + '/support-api.php', { headers: { Origin: origin }, data: {
        action: 'start', site: 'browser-site-000001', capability: 'b'.repeat(64), client_id: 'second-ticket-00001',
        subject: 'Different conversation', body: 'Another synthetic message',
    } });
    assert.equal(response.status(), 201);
    await agent.getByRole('button', { name: /Different conversation/ }).waitFor();
    assert.equal(await agent.getByRole('button', { name: /Synthetic browser ticket/ }).evaluate(el => el === document.activeElement), true);
    await agent.getByLabel('Reply', { exact: true }).fill('Draft for the first ticket');
    await agent.getByRole('button', { name: /Different conversation/ }).click();
    await agent.locator('#status').filter({ hasText: 'Send or clear your reply draft' }).waitFor();
    assert.equal(await agent.getByRole('heading', { name: 'Synthetic browser ticket' }).count(), 1);
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), 'Draft for the first ticket');
    await agent.getByLabel('Reply', { exact: true }).fill('');
    await agent.getByRole('button', { name: /Different conversation/ }).click();
    await agent.getByRole('heading', { name: 'Different conversation' }).waitFor();
    assert.equal(await agent.getByLabel('Reply', { exact: true }).inputValue(), '');
});

test('scheduled quiet hours silence only browser notices and never replay them', {timeout:60000}, async t=>{
    const {context,visitor,agent,origin}=await environment(t,390,false,true,null,'UTC');
    await create(visitor);
    await agent.clock.setFixedTime(new Date('2026-12-07T02:30:00Z'));
    await agent.addInitScript(()=>{
        window.quietNotices=[];window.quietNoticeCloses=0;window.quietPermissionRequests=0;
        class FixtureNotification {
            static permission='default';
            static async requestPermission(){window.quietPermissionRequests++;this.permission='granted';return 'granted'}
            constructor(title,options){window.quietNotices.push([title,options.body])}
            close(){window.quietNoticeCloses++}
        }
        Object.defineProperty(window,'Notification',{value:FixtureNotification,configurable:true});
    });
    await open(agent,origin);
    agent.setDefaultTimeout(8000);
    const reveal=async()=>{
        const summary=agent.locator('#quiet-hours summary');
        await summary.waitFor();
        if(!await summary.evaluate(el=>el.parentElement.open))await summary.press('Enter');
    };
    await reveal();
    const start=agent.getByLabel('Quiet hours start',{exact:true});
    const end=agent.getByLabel('Quiet hours end',{exact:true});
    const save=agent.getByRole('button',{name:'Save quiet hours',exact:true});
    await start.fill('22:00');await end.fill('22:00');await save.press('Enter');
    await agent.locator('#quiet-hours-error').filter({hasText:'Choose different start and end times.'}).waitFor();
    await end.fill('07:00');await save.press('Enter');
    await agent.locator('#quiet-hours-status').filter({hasText:/Quiet hours are on now/}).waitFor();
    assert.equal(await agent.evaluate(()=>window.quietPermissionRequests),0);
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    await agent.getByRole('button',{name:'Disable notifications',exact:true}).waitFor();
    assert.equal(await agent.evaluate(()=>window.quietPermissionRequests),1);

    async function receive(message){
        await visitor.getByLabel('Message',{exact:true}).fill(message);
        await visitor.getByRole('button',{name:'Send message',exact:true}).click();
        await agent.getByText(message,{exact:true}).waitFor();
    }
    await receive('Saved while notification hours were quiet');
    const waiting=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{
        action:'start',site:'browser-site-000001',capability:'b'.repeat(64),client_id:'quiet-inbox-snapshot-01',
        subject:'Another queued support conversation',body:'Synthetic second ticket that remains unread',
    }});
    assert.equal(waiting.status(),201);
    await agent.getByRole('button',{name:/Another queued support conversation.*1 unread/}).waitFor();
    await agent.locator('#inbox-new-activity span').filter({hasText:'New unread activity in 1 ticket.'}).waitFor({state:'attached'});
    assert.deepEqual(await agent.evaluate(()=>window.quietNotices),[]);
    await agent.clock.setFixedTime(new Date('2026-12-07T07:00:00Z'));
    await agent.locator('#quiet-hours-status').filter({hasText:/Quiet hours are set for 22:00 to 07:00/}).waitFor();
    assert.deepEqual(await agent.evaluate(()=>window.quietNotices),[]);
    await receive('Saved after the end of quiet hours');
    await agent.waitForFunction(()=>window.quietNotices.length===1);
    assert.deepEqual(await agent.evaluate(()=>window.quietNotices),[['SiteCritter support','Your support inbox has new activity.']]);
    await agent.clock.setFixedTime(new Date('2026-12-07T22:00:00Z'));
    await agent.waitForFunction(()=>window.quietNoticeCloses===1);
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);

    await agent.reload();
    await reveal();
    await agent.locator('#quiet-hours-status').filter({hasText:/Quiet hours are on now/}).waitFor();
    assert.equal(await start.inputValue(),'22:00');
    assert.equal(await end.inputValue(),'07:00');
    assert.equal(await agent.evaluate(()=>window.quietPermissionRequests),0);
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).waitFor();
    await agent.getByRole('button',{name:'Clear quiet hours',exact:true}).press('Enter');
    await agent.locator('#quiet-hours-status').filter({hasText:'No quiet hours set.'}).waitFor();
    assert.equal(await start.inputValue(),'');
});

test('assigned-only browser alerts leave other saved support activity visible', {timeout:60000}, async t=>{
    const {agent,origin,fixture}=await environment(t,320);
    fixture('alert-audience-tickets');
    await agent.addInitScript(()=>{
        window.audienceAlerts=[];window.audiencePermissionRequests=0;window.audienceCloses=0;
        class FixtureNotification {
            static permission='default';
            static async requestPermission(){window.audiencePermissionRequests++;this.permission='granted';return 'granted'}
            constructor(title,options){window.audienceAlerts.push([title,options.body])}
            close(){window.audienceCloses++}
        }
        Object.defineProperty(window,'Notification',{value:FixtureNotification,configurable:true});
    });
    await agent.goto(origin+'/support/?workspace=1');
    const mine=agent.getByRole('button',{name:/Mine alert ticket/});
    const other=agent.getByRole('button',{name:/Other alert ticket/});
    const unassigned=agent.getByRole('button',{name:/Unassigned alert ticket/});
    await mine.waitFor();
    const scope=agent.getByLabel('Browser alerts for',{exact:true});
    const refreshInbox=()=>agent.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
    assert.equal(await scope.inputValue(),'all');
    await scope.press('End');
    assert.equal(await scope.inputValue(),'mine');
    assert.equal(await agent.evaluate(()=>window.audiencePermissionRequests),0);
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);
    await agent.reload();
    await mine.waitFor();
    assert.equal(await scope.inputValue(),'mine');
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    await agent.getByRole('button',{name:'Disable notifications',exact:true}).waitFor();
    fixture('alert-audience-reply','other','first');
    fixture('alert-audience-reply','unassigned','first');
    await refreshInbox();
    await agent.getByRole('button',{name:/Other alert ticket .*1 unread/}).waitFor();
    await agent.getByRole('button',{name:/Unassigned alert ticket .*1 unread/}).waitFor();
    await agent.locator('#inbox-unread-count').filter({hasText:'2 tickets with unread activity'}).waitFor();
    assert.deepEqual(await agent.evaluate(()=>window.audienceAlerts),[]);
    fixture('alert-audience-reply','mine','first');
    await refreshInbox();
    await agent.waitForFunction(()=>window.audienceAlerts.length===1);
    assert.deepEqual(await agent.evaluate(()=>window.audienceAlerts),[['SiteCritter support','Your support inbox has new activity.']]);
    fixture('alert-audience-reassign');
    await refreshInbox();
    await agent.waitForFunction(()=>window.audienceCloses===1);
    fixture('alert-audience-reply','mine','second');
    await refreshInbox();
    await agent.getByRole('button',{name:/Mine alert ticket .*2 unread/}).waitFor();
    assert.equal(await agent.evaluate(()=>window.audienceAlerts.length),1);
    await scope.press('ArrowUp');
    assert.equal(await scope.inputValue(),'unassigned');
    fixture('alert-audience-reply','other','second');
    await refreshInbox();
    await agent.getByRole('button',{name:/Other alert ticket .*2 unread/}).waitFor();
    assert.equal(await agent.evaluate(()=>window.audienceAlerts.length),1);
    fixture('alert-audience-reply','unassigned','second');
    await refreshInbox();
    await agent.waitForFunction(()=>window.audienceAlerts.length===2);
    assert.deepEqual(await agent.evaluate(()=>window.audienceAlerts.at(-1)),['SiteCritter support','Your support inbox has new activity.']);
    fixture('alert-audience-reassign','unassigned');
    await refreshInbox();
    await agent.waitForFunction(()=>window.audienceCloses===2);
    await agent.reload();
    await unassigned.waitFor();
    assert.equal(await scope.inputValue(),'unassigned');
    assert.equal(await agent.evaluate(()=>window.audiencePermissionRequests),0);
    await scope.press('Home');
    assert.equal(await scope.inputValue(),'all');
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    await agent.getByRole('button',{name:'Disable notifications',exact:true}).waitFor();
    fixture('alert-audience-reply','other','third');
    await refreshInbox();
    await agent.waitForFunction(()=>window.audienceAlerts.length===1);
    await agent.getByRole('button',{name:/Other alert ticket .*3 unread/}).waitFor();
    assert.equal(await other.count(),1);
    assert.equal(await unassigned.count(),1);
});

test('foreground alerts clear once the exact ticket is read or leaves the current view', {timeout:30000}, async t=>{
    const {agent,origin,fixture}=await environment(t,320);
    fixture('alert-audience-tickets');
    await agent.addInitScript(()=>{
        window.readbackAlerts=[];
        const realSetInterval=window.setInterval.bind(window);
        // Drive the real inbox poll explicitly; timers must not race the test's user actions.
        window.setInterval=(handler,delay,...args)=>delay===5000 ? 0 : realSetInterval(handler,delay,...args);
        class FixtureNotification {
            static permission='granted';
            constructor(title,options){this.closed=false;window.readbackAlerts.push(this)}
            close(){this.closed=true}
        }
        Object.defineProperty(window,'Notification',{value:FixtureNotification,configurable:true});
    });
    await agent.goto(origin+'/support/?workspace=1');
    const mine=agent.getByRole('button',{name:/Mine alert ticket/});
    await mine.waitFor();
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    const refresh=()=>agent.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
    fixture('alert-audience-reply','mine','first');
    await refresh();
    await agent.waitForFunction(()=>window.readbackAlerts.length===1);
    assert.equal(await agent.evaluate(()=>window.readbackAlerts[0].closed),false);

    // Leave the alerting tab's queue untouched while the same agent reads the ticket in another tab.
    const reader=await agent.context().newPage();
    await reader.bringToFront();
    await reader.goto(origin+'/support/?workspace=1');
    const markedRead=reader.waitForResponse(result=>result.ok()&&result.request().method()==='POST'
        && result.request().url().includes('/support-api.php')&&result.request().postDataJSON()?.action==='read');
    await keyboard(reader,reader.getByRole('button',{name:/Mine alert ticket/}));
    await markedRead;
    await reader.close();
    await agent.bringToFront();
    await refresh();
    await agent.getByRole('button',{name:/Mine alert ticket .*0 unread/}).waitFor();
    assert.deepEqual(await agent.evaluate(()=>window.readbackAlerts.map(alert=>alert.closed)),[true]);

    fixture('alert-audience-reply','other','first');
    await refresh();
    await agent.waitForFunction(()=>window.readbackAlerts.length===2);
    const search=agent.locator('#ticket-search');
    await search.fill('Mine alert ticket');
    await keyboard(agent,agent.locator('#apply-search'));
    await agent.locator('#ticket-search-summary').filter({hasText:'Subject contains: Mine alert ticket.'}).waitFor();
    assert.deepEqual(await agent.evaluate(()=>window.readbackAlerts.map(alert=>alert.closed)),[true,true]);
    await keyboard(agent,agent.locator('#clear-search'));
    await agent.getByRole('button',{name:/Other alert ticket .*1 unread/}).waitFor();
    assert.equal(await agent.evaluate(()=>window.readbackAlerts.length),2,'Changing queue views does not replay the old alert.');
    assert.equal(JSON.parse(fixture('counts')).messages,2);
});

test('a new Support reply alerts even when another tab kept the unread count unchanged', {timeout:30000}, async t=>{
    const {agent,origin,fixture}=await environment(t,320);
    fixture('alert-audience-tickets');
    fixture('alert-audience-reply','mine','first');
    await agent.addInitScript(()=>{
        window.sameCountAlerts=[];
        const realAdd=document.addEventListener.bind(document);
        document.addEventListener=(type,handler,options)=>realAdd(type,type==='visibilitychange'
            ? event=>{if(!event.isTrusted)handler.call(document,event)}:handler,options);
        const realSetInterval=window.setInterval.bind(window);
        window.setInterval=(handler,delay,...args)=>delay===5000 ? 0 : realSetInterval(handler,delay,...args);
        class FixtureNotification {
            static permission='granted';
            constructor(title,options){window.sameCountAlerts.push({title,body:options.body})}
            close(){}
        }
        Object.defineProperty(window,'Notification',{value:FixtureNotification,configurable:true});
    });
    await agent.goto(origin+'/support/?workspace=1');
    const count=agent.getByRole('button',{name:/Mine alert ticket .*1 unread/});
    await count.waitFor();
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    assert.deepEqual(await agent.evaluate(()=>window.sameCountAlerts),[]);

    const reader=await agent.context().newPage();
    await reader.bringToFront();
    await reader.goto(origin+'/support/?workspace=1');
    const markedRead=reader.waitForResponse(result=>result.ok()&&result.request().method()==='POST'
        && result.request().url().includes('/support-api.php')&&result.request().postDataJSON()?.action==='read');
    await keyboard(reader,reader.getByRole('button',{name:/Mine alert ticket/}));
    await markedRead;
    await reader.close();
    fixture('alert-audience-reply','mine','second');

    // Keep the alerting tab's poll paused during the read and reply, then load it once.
    const refresh=async ()=>{
        const inbox=agent.waitForResponse(result=>result.ok()&&result.request().url().includes('action=inbox'));
        await agent.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
        return (await inbox).json();
    };
    await agent.bringToFront();
    await refresh();
    await count.waitFor();
    await agent.waitForFunction(()=>window.sameCountAlerts.length===1, undefined, {timeout:1800});
    await refresh();
    assert.deepEqual(await agent.evaluate(()=>window.sameCountAlerts),[
        {title:'SiteCritter support',body:'Your support inbox has new activity.'},
    ]);
    assert.equal(JSON.parse(fixture('counts')).messages,2);
});

test('Support asks before refreshing an unsent draft but not after clear or confirmed send', {timeout:45000}, async t=>{
    const {visitor,agent,origin,fixture}=await environment(t,390);
    await create(visitor);
    await open(agent,origin);
    const draft=agent.getByLabel('Reply',{exact:true});
    const internal=agent.getByLabel('Internal note (agents only)');
    const send=agent.getByRole('button',{name:'Send',exact:true});
    const count=()=>JSON.parse(fixture('counts')).messages;
    const before=count();
    const refresh=()=>agent.evaluate(()=>{window.setTimeout(()=>location.reload(),0)});
    const expectWarning=async choice=>{
        const warned=agent.waitForEvent('dialog',{timeout:2500});
        await refresh();
        const dialog=await warned;
        assert.equal(dialog.type(),'beforeunload');
        if(choice==='stay')await dialog.dismiss();
        else await dialog.accept();
    };
    const cleanRefresh=async ()=>{
        let warned=false;
        const onDialog=async dialog=>{warned=true;await dialog.accept()};
        agent.on('dialog',onDialog);
        try{
            await Promise.all([agent.waitForNavigation({waitUntil:'load'}),refresh()]);
            assert.equal(warned,false);
            await agent.getByRole('heading',{name:'Synthetic browser ticket',exact:true}).waitFor();
        }finally{agent.off('dialog',onDialog)}
    };
    await internal.check();
    await draft.pressSequentially('Unsaved private reply');
    await draft.press('Enter');
    await draft.pressSequentially('Keep this whole line');
    await expectWarning('stay');
    assert.equal(await draft.inputValue(),'Unsaved private reply\nKeep this whole line');
    assert.equal(await internal.isChecked(),true);
    assert.equal(count(),before);

    await draft.press('Control+A');
    await draft.press('Backspace');
    await cleanRefresh();
    assert.equal(await draft.inputValue(),'');
    assert.equal(count(),before);

    await draft.pressSequentially('Saved public reply');
    await send.click();
    await agent.getByText('Saved public reply',{exact:true}).waitFor();
    assert.equal(await draft.inputValue(),'');
    assert.equal(count(),before+1);
    await cleanRefresh();

    await draft.pressSequentially('Discarded draft');
    const finished=agent.waitForNavigation({waitUntil:'load'});
    await expectWarning('leave');
    await finished;
    await agent.getByRole('heading',{name:'Synthetic browser ticket',exact:true}).waitFor();
    assert.equal(await draft.inputValue(),'');
    assert.equal(await internal.isChecked(),false);
    assert.equal(count(),before+1);
});

test('a browser notification failure leaves durable messages and the active inbox working', { timeout: 60000 }, async t => {
    const { visitor, agent, origin } = await environment(t, 1280);
    await create(visitor);
    await agent.addInitScript(() => {
        class RefusedNotification {
            static permission = 'granted';
            static async requestPermission() { return 'granted'; }
            constructor() { throw new DOMException('Synthetic notification refusal', 'NotSupportedError'); }
        }
        Object.defineProperty(window, 'Notification', { value: RefusedNotification, configurable: true });
    });
    await open(agent, origin);
    await agent.getByRole('button', { name: /Synthetic browser ticket.*0 unread/ }).waitFor();
    await agent.getByRole('button', { name: 'Enable notifications' }).click();
    await visitor.getByLabel('Message', { exact: true }).fill('Message survives notification failure');
    await visitor.getByRole('button', { name: 'Send message' }).click();
    await agent.getByText('Message survives notification failure', { exact: true }).waitFor();
    await agent.locator('#status').filter({ hasText: 'Browser notifications are unavailable' }).waitFor();
    await agent.getByLabel('Reply', { exact: true }).fill('Inbox reply still works');
    await agent.getByRole('button', { name: 'Send', exact: true }).click();
    await visitor.getByText('Support: Inbox reply still works', { exact: true }).waitFor();
});

test('an agent can pause foreground alerts for 30 minutes without stopping inbox updates', {timeout:60000}, async t=>{
    const {visitor,agent,origin}=await environment(t,320,false,true,null,'UTC');
    await create(visitor);
    await agent.clock.setFixedTime(new Date('2026-12-08T03:00:00Z'));
    await agent.addInitScript(()=>{
        window.foregroundAlerts=[];window.permissionRequests=0;
        class FixtureNotification {
            static permission='default';
            static async requestPermission(){window.permissionRequests++;this.permission='granted';return 'granted'}
            constructor(title,options){window.foregroundAlerts.push([title,options.body])}
            close(){}
        }
        Object.defineProperty(window,'Notification',{value:FixtureNotification,configurable:true});
    });
    await open(agent,origin);
    agent.setDefaultTimeout(8000);
    const reveal=async()=>{
        const summary=agent.locator('#quiet-hours summary');
        await summary.waitFor();
        if(!await summary.evaluate(el=>el.parentElement.open))await summary.press('Enter');
        assert.equal(await summary.evaluate(el=>el.parentElement.open),true);
    };
    await reveal();
    const pause=agent.getByRole('button',{name:'Pause alerts for 30 minutes',exact:true});
    assert.ok((await pause.boundingBox()).height>=44);
    await pause.press('Enter');
    const cancel=agent.getByRole('button',{name:'End 30-minute pause',exact:true});
    assert.equal(await cancel.evaluate(el=>el===document.activeElement),true);
    assert.equal(await agent.evaluate(()=>window.permissionRequests),0);
    await agent.getByRole('button',{name:'Enable notifications',exact:true}).press('Enter');
    await agent.getByRole('button',{name:'Disable notifications',exact:true}).waitFor();
    assert.equal(await agent.evaluate(()=>window.permissionRequests),1);
    async function receive(message){
        await visitor.getByLabel('Message',{exact:true}).fill(message);
        await visitor.getByRole('button',{name:'Send message',exact:true}).click();
        await agent.getByText(message,{exact:true}).waitFor();
    }
    await receive('Ticket reply received during the temporary pause');
    assert.deepEqual(await agent.evaluate(()=>window.foregroundAlerts),[]);
    await agent.clock.setFixedTime(new Date('2026-12-08T03:30:00Z'));
    await pause.waitFor();
    assert.deepEqual(await agent.evaluate(()=>window.foregroundAlerts),[]);
    await receive('Ticket reply received after the temporary pause');
    await agent.waitForFunction(()=>window.foregroundAlerts.length===1);
    assert.deepEqual(await agent.evaluate(()=>window.foregroundAlerts),[['SiteCritter support','Your support inbox has new activity.']]);
    await pause.press('Enter');
    await cancel.press('Enter');
    await pause.waitFor();
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    await pause.press('Enter');
    await cancel.waitFor();
    await agent.reload();
    await reveal();
    await pause.waitFor();
    assert.equal(await agent.evaluate(()=>window.permissionRequests),0);
});

test('a read-only customer support session cannot use the separate direct agent API', { timeout: 60000 }, async t => {
    const { context, visitor, agent, origin, fixture } = await environment(t, 1280);
    await create(visitor); await open(agent, origin);
    const bootstrap = await context.request.get(origin + '/support-api.php?workspace=1');
    const before = await bootstrap.json();
    const count = JSON.parse(fixture('counts'));
    for(const mode of ['delegated','preview']){fixture(mode);
    const denied = await context.request.get(origin + '/support-api.php?workspace=1');
    assert.equal(denied.status(), 403);
    const deniedWrite = await context.request.post(origin + '/support-api.php', { headers: {
        Origin: origin, 'X-CSRF-Token': before.csrf,
    }, data: { action: 'send', workspace: 1, conversation: before.tickets[0].id, client_id: 'read-only-denied-001', body: 'Must not be stored' } });
    assert.equal(deniedWrite.status(), 403);
    assert.deepEqual(JSON.parse(fixture('counts')), count);
    const setup=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin,'X-CSRF-Token':before.csrf,'X-Support-User':String(before.user_id)},data:{action:'setup-workspace',workspace:1,version:1,operation_id:'preview-setup-denied01',password:'synthetic-device-password',data:{name:'Must not change',enabled:true,recovery_days:0}}});assert.equal(setup.status(),403);
    assert.equal(JSON.parse(fixture('setup-counts')).operations,0);}
    await agent.reload(); await agent.getByRole('heading', { name: 'Support access unavailable' }).waitFor();
    assert.equal(await agent.locator('#messages').innerText(), '');
});

test('remembered-device controls remain useful while enrollment is disabled and do not disclose credentials', { timeout: 60000 }, async t => {
    const { context, visitor, agent, origin, fixture } = await environment(t, 1280);
    fixture('long-workspace');
    const token = fixture('device');
    fixture('device');
    fixture('device');
    await create(visitor); await open(agent, origin);
    await agent.getByRole('button',{name:'Manage remembered devices',exact:true}).click();
    await agent.getByText(/Device .*Created/).first().waitFor();
    assert.equal(await agent.getByRole('button',{name:'Confirm remember device'}).isDisabled(),true);
    const response=await context.request.get(origin+'/support-api.php?action=devices&workspace=1');
    const list=await response.json();assert.equal(list.devices.length,3);
    for(const value of [token.split('.')[1],'secret_hash','password_fingerprint','user_id":1,'])assert.doesNotMatch(JSON.stringify(list.devices),new RegExp(value));
    await agent.getByLabel('Current password',{exact:true}).fill('wrong-password');
    await agent.getByRole('button',{name:'Sign out device '+token.split('.')[0].slice(-8),exact:true}).click();
    await agent.locator('#device-status').filter({hasText:'Current password was not accepted'}).waitFor();
    assert.equal(await agent.getByLabel('Current password',{exact:true}).inputValue(),'');
    assert.equal(JSON.parse(fixture('device-counts')).revoked,0);
    await agent.getByLabel('Current password',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Sign out device '+token.split('.')[0].slice(-8),exact:true}).click();
    await agent.locator('#device-status').filter({hasText:'Remembered support device signed out'}).waitFor();
    assert.equal(JSON.parse(fixture('device-counts')).revoked,1);
    assert.equal(await agent.locator('#device-list li').count(),2);
    await agent.setViewportSize({width:390,height:1000});
    const overflow=await agent.evaluate(()=>[...document.querySelectorAll('body *')].filter(e=>e.getBoundingClientRect().right>innerWidth+1).map(e=>({id:e.id,tag:e.tagName,text:e.innerText?.slice(0,70),right:e.getBoundingClientRect().right})));
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,JSON.stringify(overflow));
    if(process.env.SUPPORT_SCREENSHOT_DIR)await agent.screenshot({path:resolve(process.env.SUPPORT_SCREENSHOT_DIR,'support-device-controls-390.png'),fullPage:true});
});

for(const width of [320,1280])test('Keyboard device sign-out returns to the device heading rather than another sign-out at '+width+'px',{timeout:30000},async t=>{
    const {context,visitor,agent,origin,fixture}=await environment(t,width);
    const token=fixture('device');
    const id=token.split('.')[0].slice(-8);
    const retained=width===1280?fixture('device').split('.')[0].slice(-8):null;
    const total=retained?2:1;
    await create(visitor);await open(agent,origin);
    await agent.getByRole('button',{name:'Manage remembered devices',exact:true}).press('Enter');
    const revoke=agent.getByRole('button',{name:'Sign out device '+id,exact:true});
    await revoke.waitFor();
    const password=agent.getByLabel('Current password',{exact:true});
    const status=agent.locator('#device-status');
    const heading=agent.getByRole('heading',{name:'Your remembered support devices',exact:true});
    await password.fill('wrong-password');
    await revoke.press('Enter');
    await status.filter({hasText:'Current password was not accepted'}).waitFor();
    assert.equal(await revoke.evaluate(el=>el===document.activeElement),true);
    assert.equal(await password.inputValue(),'');
    assert.deepEqual(JSON.parse(fixture('device-counts')),{total,revoked:0});
    await password.fill('synthetic-device-password');
    await revoke.press('Enter');
    await status.filter({hasText:'Remembered support device signed out'}).waitFor();
    assert.equal(await revoke.count(),0);
    assert.equal(await password.inputValue(),'');
    assert.deepEqual(JSON.parse(fixture('device-counts')),{total,revoked:1});
    assert.equal(await heading.evaluate(el=>el===document.activeElement),true);
    if(retained)assert.equal(await agent.getByRole('button',{name:'Sign out device '+retained,exact:true}).count(),1);
    assert.equal((await context.request.get(origin+'/support-api.php?workspace=1')).status(),200);
});

test('A delayed device-list acknowledgement preserves newer exact device and outside focus',{timeout:30000},async t=>{
    const {visitor,agent,origin,fixture}=await environment(t,390);
    const ids=Array.from({length:3},()=>fixture('device').split('.')[0].slice(-8));
    await create(visitor);await open(agent,origin);
    await agent.getByRole('button',{name:'Manage remembered devices',exact:true}).press('Enter');
    const device=id=>agent.getByRole('button',{name:'Sign out device '+id,exact:true});
    await device(ids[0]).waitFor();
    const password=agent.getByLabel('Current password',{exact:true});
    const status=agent.locator('#device-status');
    let hold;
    await agent.route('**/support-api.php?**',async route=>{
        const url=new URL(route.request().url());
        if(!hold||url.searchParams.get('action')!=='devices')return route.continue();
        const operation=hold;
        const response=await route.fetch();
        operation.requested();
        await operation.gate;
        return route.fulfill({response});
    });
    function pauseRead(){
        let resolve,requested;
        const gate=new Promise(r=>resolve=r);
        const waiting=new Promise(r=>requested=r);
        t.after(()=>resolve());
        hold={gate,requested};
        return {waiting,release(){hold=null;resolve()}};
    }
    const first=pauseRead();
    await password.fill('synthetic-device-password');
    await device(ids[0]).press('Enter');
    await first.waiting;
    await device(ids[1]).focus();
    first.release();
    await status.filter({hasText:'Remembered support device signed out'}).waitFor();
    assert.equal(await device(ids[0]).count(),0);
    assert.equal(await device(ids[1]).evaluate(el=>el===document.activeElement),true);
    assert.deepEqual(JSON.parse(fixture('device-counts')),{total:3,revoked:1});
    assert.equal(await password.inputValue(),'');
    const second=pauseRead();
    await password.fill('synthetic-device-password');
    await device(ids[1]).press('Enter');
    await second.waiting;
    // Both responses have the same success text. The previous acknowledgement
    // must disappear before the next device list arrives.
    assert.equal(await status.innerText(),'Signing out the selected device…');
    assert.equal(await password.inputValue(),'');
    assert.equal(await device(ids[1]).count(),1);
    const close=agent.getByRole('button',{name:'Close device controls',exact:true});
    await close.focus();
    second.release();
    await status.filter({hasText:'Remembered support device signed out'}).waitFor();
    assert.equal(await device(ids[1]).count(),0);
    assert.equal(await device(ids[2]).count(),1);
    assert.equal(await close.evaluate(el=>el===document.activeElement),true);
    assert.deepEqual(JSON.parse(fixture('device-counts')),{total:3,revoked:2});
    assert.equal(await password.inputValue(),'');
    const third=pauseRead();
    await password.fill('synthetic-device-password');
    await device(ids[2]).press('Enter');
    await third.waiting;
    await close.press('Enter');
    assert.equal(await agent.locator('#devices').isHidden(),true);
    third.release();
    await agent.waitForFunction(()=>!document.getElementById('device-expiry').disabled);
    const manage=agent.getByRole('button',{name:'Manage remembered devices',exact:true});
    assert.equal(await manage.evaluate(el=>el===document.activeElement),true);
    assert.equal(await agent.locator('#devices').isHidden(),true);
    assert.equal(await agent.locator('#device-list li').count(),0);
    assert.equal(await password.inputValue(),'');
    assert.deepEqual(JSON.parse(fixture('device-counts')),{total:3,revoked:3});
});

test('remembered devices can be filtered by date without changing sign-in on a 320px screen', { timeout: 60000 }, async t => {
    const {context,visitor,agent,origin,fixture}=await environment(t,320);
    const ended=fixture('device').split('.')[0];fixture('device-expire',ended);
    const retained=fixture('device').split('.')[0];
    await create(visitor);await open(agent,origin);
    await agent.getByRole('button',{name:'Manage remembered devices'}).press('Enter');
    const expiry=agent.getByRole('combobox',{name:'Filter remembered devices by expiration'});
    await agent.locator('#device-list li').first().waitFor();
    const rows=agent.locator('#device-list li');
    assert.equal(await rows.count(),2);
    await expiry.focus();
    await expiry.press('End');
    await agent.locator('#device-status').filter({hasText:'expired by date'}).waitFor();
    assert.equal(await rows.count(),1);assert.match(await rows.first().innerText(),new RegExp(ended.slice(-8)));
    await expiry.selectOption('unexpired');
    await agent.locator('#device-status').filter({hasText:'not expired by date'}).waitFor();
    assert.equal(await rows.count(),1);assert.match(await rows.first().innerText(),new RegExp(retained.slice(-8)));
    assert.equal((await context.request.get(origin+'/support-api.php?action=devices&workspace=1&expiry=unknown')).status(),400);
    assert.deepEqual(JSON.parse(fixture('device-counts')),{total:2,revoked:0});
    await agent.getByRole('button',{name:'Close device controls'}).press('Enter');
    await agent.getByRole('button',{name:'Manage remembered devices'}).press('Enter');
    await agent.locator('#device-status').filter({hasText:'of any expiration'}).waitFor();
    assert.equal(await expiry.inputValue(),'all');
    assert.equal(await rows.count(),2);
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('fresh enrollment sets protected bounded cookies and sign-out-others revokes a copied older token without expanding device authority', { timeout: 60000 }, async t => {
    const {context,agent,origin,fixture}=await environment(t,1280,true);
    const oldToken=fixture('device');
    await agent.goto(origin+'/support/?workspace=1');
    await agent.getByRole('button',{name:'Remember this device',exact:true}).waitFor();
    await agent.waitForFunction(()=>!document.getElementById('remember').disabled);
    await agent.getByRole('button',{name:'Remember this device',exact:true}).click();
    await agent.getByLabel('Current password',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Confirm remember device'}).click();
    await agent.locator('#device-status').filter({hasText:'This private device is remembered'}).waitFor();
    assert.equal(await agent.getByLabel('Current password',{exact:true}).inputValue(),'');
    const cookie=(await context.cookies()).find(c=>c.name==='__Secure-sc-support');
    assert.ok(cookie);assert.equal(cookie.secure,true);assert.equal(cookie.httpOnly,true);assert.equal(cookie.sameSite,'Strict');assert.equal(cookie.path,'/support-api.php');
    assert.ok(cookie.expires<=Date.now()/1000+2592005);
    assert.equal((await agent.locator('#device-list').innerText()).includes('This browser'),true);
    const other=await browser.newContext({ignoreHTTPSErrors:true});t.after(()=>other.close());
    await other.addCookies([{...cookie,value:oldToken}]);
    fixture('signout');
    const discovered=await other.request.get(origin+'/support-api.php?action=workspaces');
    assert.equal(discovered.status(),200);assert.deepEqual((await discovered.json()).workspaces.map(w=>Number(w.id)),[1]);
    const launched=await other.newPage();await launched.goto(origin+'/support/');
    await launched.waitForURL('**/support/?workspace=1');
    assert.equal((await other.request.get(origin+'/support-api.php?workspace=2')).status(),401);
    const remembered=await other.request.get(origin+'/support-api.php?workspace=1');assert.equal(remembered.status(),200);assert.equal((await remembered.json()).persistent,true);
    assert.equal((await other.request.get(origin+'/support-api.php?action=devices&workspace=1')).status(),403);
    fixture('signin');
    await agent.getByLabel('Current password',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Sign out other remembered devices',exact:true}).click();
    await agent.locator('#device-status').filter({hasText:'Other remembered support devices are signed out'}).waitFor();
    assert.equal(JSON.parse(fixture('device-counts')).revoked,1);
    fixture('signout');
    assert.equal((await other.request.get(origin+'/support-api.php?workspace=1')).status(),401);
    assert.equal((await context.request.get(origin+'/support-api.php?workspace=1')).status(),200);
});

test('switching accounts in a shared workspace refuses old device commands and clears password and private draft', { timeout: 60000 }, async t => {
    const {visitor,agent,origin,fixture}=await environment(t,1280);
    // Seed the synthetic device before the inbox poller can start a concurrent
    // SQLite write. This case exercises account switching, not device issuance.
    fixture('device');
    await create(visitor);await open(agent,origin);fixture('shared-workspace');
    await agent.getByRole('button',{name:'Manage remembered devices',exact:true}).click();
    await agent.getByText(/Device .*Created/).first().waitFor();
    await agent.getByLabel('Reply',{exact:true}).fill('Private account-one draft');
    await agent.getByLabel('Current password',{exact:true}).fill('synthetic-device-password');
    fixture('switch');
    await agent.getByRole('button',{name:'Sign out other remembered devices',exact:true}).click();
    await agent.getByRole('heading',{name:'Sign in to continue'}).waitFor();
    assert.equal(await agent.getByLabel('Current password',{exact:true}).inputValue(),'');
    assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'');
    assert.equal(await agent.locator('#messages').innerText(),'');
    assert.equal(await agent.locator('#devices').isHidden(),true);
    assert.equal(JSON.parse(fixture('device-counts')).revoked,0);
});

test('uncertain enrollment never resends and history snapshots clear private content and password', { timeout: 60000 }, async t => {
    const {context,agent,origin,fixture}=await environment(t,1280,true);
    await agent.goto(origin+'/support/?workspace=1');
    await agent.waitForFunction(()=>!document.getElementById('remember').disabled);
    let attempts=0, captured=false, sawInitialRead, releaseInitialRead;
    const initialRead=new Promise(resolve=>{sawInitialRead=resolve;});
    const allowInitialRead=new Promise(resolve=>{releaseInitialRead=resolve;});
    t.after(()=>releaseInitialRead());
    const isDeviceRead=url=>url.pathname==='/support-api.php'&&url.searchParams.get('action')==='devices';
    await context.route(url=>url.pathname==='/support-api.php',async route=>{
        const request=route.request();
        if(!captured && request.method()==='GET' && isDeviceRead(new URL(request.url()))){
            captured=true;const stale=await route.fetch();sawInitialRead();
            await allowInitialRead;await route.fulfill({response:stale});return;
        }
        if(request.method()==='POST' && request.postDataJSON().action==='remember'){
            attempts++;await route.fetch();await route.abort('failed');return;
        }
        await route.continue();
    });
    await agent.getByRole('button',{name:'Remember this device',exact:true}).click();
    await initialRead;
    await agent.getByLabel('Current password',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Confirm remember device'}).click();
    const status=agent.locator('#device-status');
    await status.filter({hasText:'Device change could not be confirmed'}).waitFor();
    const staleDelivered=agent.waitForResponse(response=>isDeviceRead(new URL(response.url())));
    releaseInitialRead();
    await (await staleDelivered).finished();
    await agent.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
    assert.match(await status.innerText(),/Device change could not be confirmed/,
        'A late list read must not erase the newer uncertain write result');
    assert.equal(await agent.getByLabel('Current password',{exact:true}).inputValue(),'');
    await agent.getByRole('button',{name:'Refresh device list',exact:true}).click();
    await agent.locator('#device-list li').waitFor();assert.equal(attempts,1);assert.equal(JSON.parse(fixture('device-counts')).total,1);
    await agent.getByLabel('Reply',{exact:true}).fill('Private memory-only draft');
    await agent.getByLabel('Current password',{exact:true}).fill('private-password-to-clear');
    await agent.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pagehide',{persisted:true})));
    assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'');
    assert.equal(await agent.getByLabel('Current password',{exact:true}).inputValue(),'');
    assert.equal(await agent.locator('#devices').isHidden(),true);
    assert.equal(await agent.locator('#device-list').innerText(),'');
    assert.deepEqual(await agent.evaluate(()=>caches.keys()),[]);
    assert.equal(await agent.evaluate(()=>localStorage.length),0);
});

test('manager setup saves brand origin and team access and preserves stale inputs until explicit reload', {timeout:60000},async t=>{
    const {context,agent,visitor,origin}=await environment(t,390);
    await agent.goto(origin+'/support/settings/?workspace=1');
    await agent.getByRole('heading',{name:'Synthetic client',exact:true}).waitFor();
    assert.doesNotMatch(await agent.getByLabel('Team member',{exact:true}).innerText(),/Other tenant|In-house admin/);
    await agent.getByLabel('Workspace name',{exact:true}).fill('Managed test workspace');
    await agent.getByLabel('Recovery-code lifetime from ticket creation, in days',{exact:true}).fill('7');
    await agent.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Save workspace',exact:true}).click();
    await agent.locator('#status').filter({hasText:'Saved. Current settings are shown.'}).waitFor();
    assert.equal(await agent.getByLabel('Confirm current password for each change',{exact:true}).inputValue(),'');
    await agent.getByLabel('Team member',{exact:true}).selectOption('4');
    await agent.getByLabel('Active support membership',{exact:true}).check();
    await agent.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Save member',exact:true}).click();
    await agent.locator('#members').filter({hasText:'Synthetic teammate · agent · Membership active'}).waitFor();
    await agent.getByLabel('Site display name',{exact:true}).fill('Brand <script>safe text</script>');
    await agent.getByLabel('Allowed website origin',{exact:true}).fill('https://client.example/');
    await agent.getByLabel('Brand color',{exact:true}).fill('#ffffff');
    await agent.getByLabel('Enable this widget site',{exact:true}).check();
    await agent.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Save widget site',exact:true}).click();
    await agent.getByRole('link',{name:'Preview widget in a new tab'}).waitFor();
    const href=await agent.getByRole('link',{name:'Preview widget in a new tab'}).getAttribute('href');
    const embedCode=agent.getByLabel('Custom-site embed code',{exact:true});
    const launcherMode=agent.getByLabel('Support launcher on your website',{exact:true});
    const defaultEmbed=await embedCode.inputValue();
    assert.match(defaultEmbed,/data-site="[a-f0-9]{48}"/);
    assert.doesNotMatch(defaultEmbed,/data-launcher/);
    const settingsWrites=[];
    agent.on('request',request=>{if(request.method()==='POST')settingsWrites.push(request.url())});
    await agent.getByLabel('Site display name',{exact:true}).fill('Unsent display name');
    await launcherMode.selectOption('links-only');
    assert.match(await embedCode.inputValue(),/data-launcher="links-only"/);
    assert.equal(await agent.getByLabel('Site display name',{exact:true}).inputValue(),'Unsent display name');
    await launcherMode.selectOption('floating');
    assert.equal(await embedCode.inputValue(),defaultEmbed);
    assert.deepEqual(settingsWrites,[]);
    const widgetResponse=await visitor.goto(origin+href);
    assert.match(widgetResponse.headers()['content-security-policy'],/frame-ancestors https:\/\/client.example$/);
    await visitor.getByRole('heading',{name:'Brand <script>safe text</script> support',exact:true}).waitFor();
    assert.deepEqual(await visitor.locator('header').evaluate(e=>({bg:getComputedStyle(e).backgroundColor,ink:getComputedStyle(e).color})),{bg:'rgb(255, 255, 255)',ink:'rgb(0, 0, 0)'});
    const peer=await context.newPage();await peer.goto(origin+'/support/settings/?workspace=1');
    await peer.getByRole('heading',{name:'Managed test workspace',exact:true}).waitFor();
    await agent.getByLabel('Workspace name',{exact:true}).fill('Keep this unsaved name');
    await peer.getByLabel('Workspace name',{exact:true}).fill('Peer saved name');
    await peer.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await peer.getByRole('button',{name:'Save workspace',exact:true}).click();
    await peer.getByRole('heading',{name:'Peer saved name',exact:true}).waitFor();
    await agent.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Save workspace',exact:true}).click();
    await agent.locator('#status').filter({hasText:'Settings changed. Reload settings'}).waitFor();
    assert.equal(await agent.getByLabel('Workspace name',{exact:true}).inputValue(),'Keep this unsaved name');
    await agent.getByRole('button',{name:'Reload current settings',exact:true}).click();
    await agent.getByRole('heading',{name:'Peer saved name',exact:true}).waitFor();
    assert.equal(await agent.getByLabel('Workspace name',{exact:true}).inputValue(),'Keep this unsaved name');
    await agent.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Save workspace',exact:true}).click();
    await agent.getByRole('heading',{name:'Keep this unsaved name',exact:true}).waitFor();
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    if(process.env.SUPPORT_SCREENSHOT_DIR)await agent.screenshot({path:resolve(process.env.SUPPORT_SCREENSHOT_DIR,'support-setup-390.png'),fullPage:true});
});

test('saved visitor recovery rotates both keys after expiry and encrypted interrupted recovery resumes after reload', {timeout:60000},async t=>{
    const {context,visitor,agent,origin,fixture}=await environment(t,390);fixture('enable-recovery');await visitor.reload();
    await visitor.getByText('Save or use a recovery code',{exact:true}).click();
    await visitor.getByRole('button',{name:'Prepare a recovery code before the first message',exact:true}).click();
    await visitor.getByLabel('Private recovery code',{exact:true}).waitFor();
    const oldKit=JSON.parse(await visitor.getByLabel('Private recovery code',{exact:true}).inputValue());
    assert.equal(await visitor.evaluate(proof=>JSON.stringify(localStorage).includes(proof),oldKit.proof),false);
    const download=visitor.waitForEvent('download');await visitor.getByRole('button',{name:'Download recovery code',exact:true}).click();await download;
    await visitor.getByRole('button',{name:'I saved the recovery code',exact:true}).click();
    await create(visitor);await open(agent,origin);
    await agent.getByLabel('Reply',{exact:true}).fill('RECOVERY PRIVATE NOTE');await agent.getByLabel('Internal note (agents only)').check();await agent.getByRole('button',{name:'Send',exact:true}).click();
    await agent.getByText('RECOVERY PRIVATE NOTE',{exact:true}).waitFor();
    const oldSaved=await visitorAccess(visitor),oldBearer=await fixtureBearer(context);
    fixture('expire-visitors');await visitor.reload();
    const attempts=[];let lose=true;
    await context.route('**/support-api.php',async route=>{
        if(route.request().method()==='POST'&&route.request().postDataJSON().action==='recover'){
            const data=route.request().postDataJSON();attempts.push(data.operation_id);
            if(lose){lose=false;await route.fetch();await route.abort('failed');return;}
        }await route.continue();
    });
    await visitor.getByText('Save or use a recovery code',{exact:true}).click();
    await visitor.getByLabel('Your saved recovery code',{exact:true}).fill(JSON.stringify(oldKit));
    await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).click();
    await visitor.locator('#status').filter({hasText:'Recovery was not confirmed'}).waitFor();
    const nextKit=JSON.parse(await visitor.getByLabel('Private recovery code',{exact:true}).inputValue());
    assert.equal(await visitor.getByLabel('Your saved recovery code',{exact:true}).inputValue(),'');
    for(const proof of [oldKit.proof,nextKit.proof])assert.equal(await visitor.evaluate(p=>JSON.stringify(localStorage).includes(p),proof),false);
    await visitor.reload();await visitor.getByText('Save or use a recovery code',{exact:true}).click();
    await visitor.getByLabel('Your saved recovery code',{exact:true}).fill(JSON.stringify(oldKit));
    await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).click();
    await visitor.locator('#status').filter({hasText:'Conversation recovered.'}).waitFor();
    await visitor.getByRole('heading',{name:'Topic: Synthetic browser ticket',exact:true}).waitFor();
    await visitor.getByText('You: Hello <script>window.__supportXss=1</script>',{exact:true}).waitFor();
    assert.equal(attempts.length,2);assert.equal(attempts[0],attempts[1]);assert.equal(JSON.parse(fixture('setup-counts')).recovery_operations,1);
    assert.equal(JSON.parse(await visitor.getByLabel('Private recovery code',{exact:true}).inputValue()).proof,nextKit.proof);
    assert.doesNotMatch(await visitor.locator('body').innerText(),/RECOVERY PRIVATE NOTE/);
    assert.equal(await visitor.getByLabel('Topic',{exact:true}).isVisible(),false);
    const stale=await context.request.post(origin+'/support-api.php',{headers:{Origin:origin},data:{action:'visitor-history',workspace:oldSaved.workspace_id,conversation:oldSaved.conversation_id,capability:oldBearer}});assert.equal(stale.status(),404);
    await visitor.getByRole('button',{name:'I saved the recovery code',exact:true}).click();
    assert.equal(await visitor.evaluate(()=>localStorage.getItem('sc-support-recovery:browser-site-000001')),null);
    assert.equal(await visitor.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    if(process.env.SUPPORT_SCREENSHOT_DIR)await visitor.screenshot({path:resolve(process.env.SUPPORT_SCREENSHOT_DIR,'support-recovered-visitor-390.png'),fullPage:true});
});

test('recovering a conversation preserves a draft typed while the response is pending', {timeout:60000},async t=>{
    const {context,visitor,agent,origin,fixture}=await environment(t,390);fixture('enable-recovery');await visitor.reload();
    await visitor.getByText('Save or use a recovery code',{exact:true}).click();
    await visitor.getByRole('button',{name:'Prepare a recovery code before the first message',exact:true}).click();
    await visitor.getByLabel('Private recovery code',{exact:true}).waitFor();
    const oldKit=JSON.parse(await visitor.getByLabel('Private recovery code',{exact:true}).inputValue());
    await visitor.getByRole('button',{name:'I saved the recovery code',exact:true}).click();
    await create(visitor);await open(agent,origin);
    fixture('expire-visitors');await visitor.reload();
    let entered;const pendingResponse=new Promise(resolve=>{entered=resolve});
    let release;const released=new Promise(resolve=>{release=resolve});
    let recoverRequests=0;
    await context.route('**/support-api.php',async route=>{
        if(route.request().method()==='POST'&&route.request().postDataJSON().action==='recover'){
            recoverRequests++;
            const response=await route.fetch();
            entered();await released;await route.fulfill({response});return;
        }
        await route.continue();
    });
    await visitor.getByText('Save or use a recovery code',{exact:true}).click();
    await visitor.getByLabel('Your saved recovery code',{exact:true}).fill(JSON.stringify(oldKit));
    await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).click();
    await pendingResponse;
    const draft='Typed while recovery was waiting, not sent';
    await visitor.getByLabel('Message',{exact:true}).fill(draft);
    release();
    await visitor.locator('#status').filter({hasText:'Conversation recovered.'}).waitFor();
    await visitor.getByRole('heading',{name:'Topic: Synthetic browser ticket',exact:true}).waitFor();
    assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),draft);
    assert.equal(recoverRequests,1);
    assert.equal(await visitor.getByText('You: '+draft,{exact:true}).count(),0);
    visitor.once('dialog',dialog=>dialog.accept());
    await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).click();
    assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'');
});

test('uncertain configuration creation resumes the same password-confirmed operation after reload without storing inputs', {timeout:60000},async t=>{
    const {context,agent,origin,fixture}=await environment(t,1280);
    await agent.goto(origin+'/support/settings/');
    await agent.locator('#setup').waitFor();
    const attempts=[];let lose=true;
    await context.route('**/support-api.php',async route=>{
        if(route.request().method()==='POST'&&route.request().postDataJSON().action==='setup-create-workspace'){
            attempts.push(route.request().postDataJSON().operation_id);
            if(lose){lose=false;await route.fetch();await route.abort('failed');return;}
        }await route.continue();
    });
    await agent.getByLabel('New workspace name',{exact:true}).fill('Uncertain setup workspace');
    await agent.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Create workspace',exact:true}).click();
    await agent.locator('#status').filter({hasText:'Save could not be confirmed.'}).waitFor();
    assert.equal(await agent.getByLabel('Confirm current password for each change',{exact:true}).inputValue(),'');
    for(const value of ['Uncertain setup workspace','synthetic-device-password'])assert.equal(await agent.evaluate(v=>JSON.stringify(sessionStorage).includes(v),value),false);
    assert.equal(JSON.parse(fixture('setup-counts')).operations,1);
    await agent.reload();await agent.locator('#setup').waitFor();
    await agent.getByLabel('New workspace name',{exact:true}).fill('Uncertain setup workspace');
    await agent.getByLabel('Confirm current password for each change',{exact:true}).fill('synthetic-device-password');
    await agent.getByRole('button',{name:'Create workspace',exact:true}).click();
    await agent.getByRole('heading',{name:'Uncertain setup workspace',exact:true}).waitFor();
    assert.equal(attempts.length,2);assert.equal(attempts[0],attempts[1]);
    assert.equal(JSON.parse(fixture('setup-counts')).operations,1);assert.equal(JSON.parse(fixture('setup-counts')).workspaces,4);
    assert.equal(await agent.getByLabel('Enable this workspace',{exact:true}).isChecked(),false);
});

// Product-scope acceptance uses the same isolated authentication seam as the suite.
test('default assigned inbox isolates in-house staff and both clients without workspace selection', {timeout:60000}, async t=>{
 const {context,visitor,agent,origin,fixture}=await environment(t,390,false,false);
 await visitor.getByLabel('Topic').fill('Client one private ticket');
 await visitor.getByLabel('Message',{exact:true}).fill('Synthetic client one visitor message');
 await visitor.getByRole('button',{name:'Send message',exact:true}).click();
 await visitor.getByText('You: Synthetic client one visitor message',{exact:true}).waitFor();
 for(const [actor,id] of [['signin',1],['switch',2],['admin',3]]){
  fixture(actor);
  await agent.goto(origin+'/support/?workspace='+(id===1?2:1));
  await agent.waitForURL(origin+'/support/?workspace='+id);
  assert.equal(await agent.getByLabel('Support workspace',{exact:true}).isVisible(),false);
  assert.equal(await agent.getByRole('link',{name:'Support setup',exact:true}).count(),0);
  const listing=await context.request.get(origin+'/support-api.php?action=workspaces');
  assert.deepEqual((await listing.json()).workspaces.map(w=>Number(w.id)),[id]);
  for(const target of [1,2,3]){
   const inbox=await context.request.get(origin+'/support-api.php?action=inbox&workspace='+target);
   assert.equal(inbox.status(),target===id?200:403);
   if(target===id){const tickets=(await inbox.json()).tickets;assert.equal(tickets.length,id===1?1:0);}
  }
  const setup=await context.request.get(origin+'/support-api.php?action=setup-workspaces');
  assert.equal(setup.status(),404);
  if(id!==1)assert.doesNotMatch(await agent.locator('body').innerText(),/Client one private ticket|Synthetic client one visitor message/);
 }
 for(const mode of ['preview','delegated']){
  fixture(mode);
  const result=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1');
  assert.equal(result.status(),403);
 }
});

test('saved Support queue filters reload only for the current agent and inbox', {timeout:60000}, async t=>{
    const {agent,origin,fixture}=await environment(t,390,false,false);
    fixture('status-tickets');
    const count=JSON.parse(fixture('counts'));
    await agent.goto(origin+'/support/?workspace=1');
    agent.setDefaultTimeout(9000);
    const status=agent.getByLabel('Ticket status',{exact:true}).first();
    const assignment=agent.getByLabel('Ticket assignment',{exact:true}).first();
    const reading=agent.getByLabel('Ticket reading state',{exact:true});
    const search=agent.getByRole('searchbox',{name:'Search by subject or ticket number',exact:true});
    const prefs=agent.locator('#saved-queue-filters');
    const feedback=agent.locator('#saved-queue-filter-status');
    const show=async()=>{
        const summary=prefs.locator('summary');
        await summary.waitFor();
        if(!await summary.evaluate(el=>el.parentElement.open))await summary.press('Enter');
    };
    const loadQueue=(criteria={})=>agent.waitForResponse(r=>{
        const u=new URL(r.url());
        return u.pathname==='/support-api.php'&&u.searchParams.get('action')==='inbox'&&r.ok()
            &&Object.entries(criteria).every(([key,value])=>u.searchParams.get(key)===value);
    });
    await show();
    await status.selectOption('pending');await assignment.selectOption('unassigned');await reading.selectOption('read');
    const applied=loadQueue({status:'pending',assignment:'unassigned',reading:'read'});
    await agent.getByRole('button',{name:'Filter tickets',exact:true}).press('Enter');
    await applied;
    await agent.getByRole('button',{name:/Status ticket 240/}).waitFor();
    await search.fill('Status ticket 20');
    const searched=loadQueue({search:'Status ticket 20'});
    await agent.getByRole('button',{name:'Search',exact:true}).press('Enter');
    await searched;
    await agent.locator('#ticket-search-summary').filter({hasText:'Status ticket 20'}).waitFor();
    await status.selectOption('resolved'); // This choice was not applied.
    await agent.getByRole('button',{name:'Save applied filters',exact:true}).press('Enter');
    await feedback.filter({hasText:'Saved the applied filters'}).waitFor();
    const values=await agent.evaluate(()=>Object.entries(sessionStorage).filter(([key])=>key.startsWith('sc-support:queue-filters:')));
    assert.deepEqual(values,[['sc-support:queue-filters:v1:1:1',JSON.stringify(['pending','unassigned','read'])]]);

    const restored=loadQueue({status:'pending',assignment:'unassigned',reading:'read'});
    await agent.goto(origin+'/support/?workspace=1&ticket=2');
    await restored;
    await agent.getByRole('heading',{name:'Status ticket 1',exact:true}).waitFor();
    assert.equal(await status.inputValue(),'pending');
    assert.equal(await assignment.inputValue(),'unassigned');
    assert.equal(await reading.inputValue(),'read');
    assert.equal(await search.inputValue(),'');
    await show();
    assert.equal(await agent.locator('#inbox-new-activity').textContent(),'');
    await status.selectOption('open');
    const temporary=loadQueue({status:'open'});
    await agent.getByRole('button',{name:'Filter tickets',exact:true}).press('Enter');
    await temporary;
    await agent.getByRole('button',{name:/Status ticket 239/}).waitFor();
    const reapplied=loadQueue({status:'pending'});
    await agent.getByRole('button',{name:'Use saved filters',exact:true}).press('Enter');
    await reapplied;
    await feedback.filter({hasText:'Saved filters are applied'}).waitFor();

    fixture('switch');
    await agent.reload();
    await agent.waitForURL(origin+'/support/?workspace=2');
    await show();
    await feedback.filter({hasText:'No default filters saved.'}).waitFor();
    assert.equal(await status.inputValue(),'');
    assert.equal(await assignment.inputValue(),'');
    assert.equal(await reading.inputValue(),'');
    fixture('signin');
    const original=loadQueue({status:'pending',assignment:'unassigned',reading:'read'});
    await agent.reload();
    await agent.waitForURL(origin+'/support/?workspace=1');
    await original;
    await show();
    await agent.getByRole('button',{name:'Forget saved filters',exact:true}).press('Enter');
    await feedback.filter({hasText:'Your current view is unchanged.'}).waitFor();
    assert.equal(await status.inputValue(),'pending');
    await agent.reload();
    await show();
    await feedback.filter({hasText:'No default filters saved.'}).waitFor();
    assert.equal(await status.inputValue(),'');
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    assert.deepEqual(JSON.parse(fixture('counts')),count);
});

for(const ambiguous of [false,true]){
 test('default inbox refuses '+(ambiguous?'ambiguous':'missing')+' assignment even with an explicit URL', {timeout:30000},async t=>{
  const {context,agent,origin,fixture,directory}=await environment(t,390,false,false);
  if(ambiguous){
   command(php,['-r',`$db=new PDO('sqlite:'.$argv[1].'/fixture.sqlite');$db->exec("INSERT INTO support_workspaces VALUES(4,1,'Second authorized client inbox',1,0);INSERT INTO support_members VALUES(4,1,'agent',1)");`,directory]);
  }else{fixture('revoke');}
  await agent.goto(origin+'/support/?workspace=1');
  await agent.getByRole('heading',{name:'Support access unavailable',exact:true}).waitFor();
  assert.equal(await agent.getByLabel('Support workspace',{exact:true}).isVisible(),false);
  await agent.getByText(ambiguous?'The right inbox could not be identified. Contact SiteCritter for help.':'No support inbox is available for this account.',{exact:true}).waitFor();
  assert.equal(await agent.locator('#inbox button').count(),0);
  assert.equal(await agent.locator('#messages').innerText(),'');
 });
}

for(const width of [390,1280])test('ticket links restore an authorized older thread and keep draft and tenant boundaries at '+width+'px',{timeout:45000},async t=>{
    const {agent,origin,fixture}=await environment(t,width,false,false);fixture('many-tickets');
    await agent.goto(origin+'/support/?workspace=1&ticket=1');
    await agent.getByRole('heading',{name:'Paged ticket 0',exact:true}).waitFor();
    assert.equal(await agent.locator('#inbox button').count(),100);
    assert.equal(new URL(agent.url()).searchParams.get('ticket'),'1');
    const input=agent.getByLabel('Reply',{exact:true});
    await input.fill('Keep unsent link draft');
    const other=agent.getByRole('button',{name:/Paged ticket 100 ·/});
    await other.click();
    assert.equal(new URL(agent.url()).searchParams.get('ticket'),'1');
    assert.equal(await input.inputValue(),'Keep unsent link draft');
    await input.fill('');await keyboard(agent,other);
    await agent.getByRole('heading',{name:'Paged ticket 100',exact:true}).waitFor();
    assert.equal(new URL(agent.url()).searchParams.get('ticket'),'101');
    await agent.reload();
    await agent.getByRole('heading',{name:'Paged ticket 100',exact:true}).waitFor();
    assert.equal(new URL(agent.url()).searchParams.get('ticket'),'101');
    fixture('revoke');
    await agent.waitForURL(url=>!url.searchParams.has('ticket'));
    assert.equal(await agent.locator('#inbox button').count(),0);
    fixture('switch');
    await agent.goto(origin+'/support/?workspace=1&ticket=1');
    await agent.locator('#status').filter({hasText:'Conversation not found.'}).waitFor();
    assert.equal(new URL(agent.url()).searchParams.get('workspace'),'2');
    assert.equal(new URL(agent.url()).searchParams.has('ticket'),false);
    assert.doesNotMatch(await agent.locator('body').innerText(),/Paged ticket|Historical unread message/);
    await agent.goto(origin+'/support/?workspace=2&ticket=not-an-id');
    await agent.locator('#status').filter({hasText:'Connected.'}).waitFor();
    assert.equal(new URL(agent.url()).searchParams.has('ticket'),false);
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for(const reselect of [false,true]){
 test('a delayed unavailable history cannot change a reopened ticket, same-selection request: '+reselect,
  {timeout:45000},t=>reopenedHistory(t,reselect?'reselect':'open'));
}

async function reopenedHistory(t,source){
  const {agent,origin,fixture}=await environment(t,390,false,false);fixture('many-tickets');
  await agent.addInitScript(()=>{
   const json=Response.prototype.json;
   Response.prototype.json=async function(...args){
    const value=await json.apply(this,args);
    if(this.headers.get('x-fixture-stale-history')==='1')setTimeout(()=>{window.staleHistorySettled=true},0);
    return value;
   };
  });
  await agent.goto(origin+'/support/?workspace=1');
  const a=agent.getByRole('button',{name:/Paged ticket 100/});
  const b=agent.getByRole('button',{name:/Paged ticket 99/});
  const reopened=agent.locator('#ticket-reference').filter({hasText:'Ticket #101'});
  if(source!=='open'){await a.click();await reopened.waitFor()}
  let release,started,held=false;
  const gate=new Promise(r=>{release=r}),began=new Promise(r=>{started=r});
  try{
   await agent.route('**/support-api.php?**',async route=>{
    const q=new URL(route.request().url()).searchParams;
    if(!held&&q.get('action')==='history'&&q.get('conversation')==='101'){
     held=true;started();await gate;
     return route.fulfill({status:404,headers:{'x-fixture-stale-history':'1'},json:{error:'Delayed unavailable fixture history'}});
    }
    return route.continue();
   });
   if(source==='poll')await agent.evaluate(()=>document.dispatchEvent(new Event('visibilitychange')));
   else await a.click();
   await began;
   await b.click();await agent.locator('#ticket-reference').filter({hasText:'Ticket #100'}).waitFor();
   await a.click();await reopened.waitFor();
   await agent.getByRole('heading',{name:'Paged ticket 100',exact:true}).waitFor();
   await agent.getByLabel('Reply',{exact:true}).fill('Keep the reopened draft');
   release();await agent.waitForFunction(()=>window.staleHistorySettled===true);
   assert.equal(new URL(agent.url()).searchParams.get('ticket'),'101');
   assert.equal(await agent.getByRole('heading',{name:'Paged ticket 100',exact:true}).count(),1);
   assert.equal(await reopened.isVisible(),true);
   assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep the reopened draft');
   assert.doesNotMatch(await agent.locator('#status').innerText(),/Delayed unavailable fixture history/);
  }finally{release();await agent.unrouteAll({behavior:'wait'})}
}

for(const timezoneId of ['America/New_York','Europe/Berlin']){
 test('agent message saved times preserve UTC instants in '+timezoneId,{timeout:30000},async t=>{
  const {context,visitor,agent,origin}=await environment(t,390,false,true,null,timezoneId);
  await create(visitor);await open(agent,origin);
  await agent.getByLabel('Reply',{exact:true}).fill('Public timestamp reply');
  await agent.getByRole('button',{name:'Send',exact:true}).click();await agent.getByText('Public timestamp reply',{exact:true}).waitFor();
  await agent.getByLabel('Internal note (agents only)').check();
  await agent.getByLabel('Reply',{exact:true}).fill('Private timestamp note');
  await agent.getByRole('button',{name:'Send',exact:true}).click();await agent.getByText('Private timestamp note',{exact:true}).waitFor();
  const stamps=[1730611800,1730615400,'<script>invalid timestamp</script>'];
  await context.route('**/support-api.php?**',async route=>{
   if(new URL(route.request().url()).searchParams.get('action')!=='history')return route.continue();
   const response=await route.fetch(),value=await response.json();
   value.messages.forEach((message,index)=>{message.created_at=stamps[index]});
   await route.fulfill({response,json:value});
  });
  await open(agent,origin);
  const rows=agent.locator('#messages article');await rows.nth(2).waitFor();
  assert.equal(await rows.count(),3);assert.equal(await agent.locator('#messages time').count(),2);
  for(let index=0;index<2;index++){
   const expected=new Date(stamps[index]*1000).toISOString(),time=rows.nth(index).locator('time');
   assert.equal(await time.getAttribute('datetime'),expected);
   assert.equal(await time.getAttribute('title'),'Saved '+expected);
   const label=await agent.evaluate(seconds=>'Saved '+new Intl.DateTimeFormat(undefined,{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',timeZoneName:'short'}).format(new Date(seconds*1000)),stamps[index]);
   assert.equal(await time.innerText(),label);
  }
  const labels=await agent.locator('#messages time').allTextContents();assert.notEqual(labels[0],labels[1],'The repeated clock hour must remain distinguishable by timezone.');
  assert.equal(await agent.evaluate(()=>Intl.DateTimeFormat().resolvedOptions().timeZone),timezoneId);
  assert.match(await rows.nth(2).innerText(),/Internal note/);
  assert.doesNotMatch(await agent.locator('#messages').innerText(),/Invalid Date|invalid timestamp/);
  await visitor.reload();await visitor.getByText('Support: Public timestamp reply',{exact:true}).waitFor();
  assert.doesNotMatch(await visitor.locator('body').innerText(),/Private timestamp note/);
 });
}

test('subject search reaches older matching tickets and keeps the open reply draft',{timeout:45000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,390);fixture('search-tickets');
 await agent.goto(origin+'/support/?workspace=1');
 await agent.getByRole('button',{name:/Findable ticket 240 ·/}).click();
 await agent.getByRole('heading',{name:'Findable ticket 240',exact:true}).waitFor();
 await agent.getByLabel('Reply',{exact:true}).fill('Keep this selected ticket draft');
 const search=agent.getByLabel('Search by subject or ticket number',{exact:true}),submit=agent.getByRole('button',{name:'Search',exact:true});
 await search.fill('Findable');await submit.click();
 await agent.locator('#ticket-search-summary').filter({hasText:'Subject contains: Findable.'}).waitFor();
 assert.equal(await agent.locator('#inbox button').count(),100);
 await agent.getByRole('button',{name:'Older tickets',exact:true}).click();
 await agent.getByRole('button',{name:/Findable ticket 0 ·/}).waitFor();
 assert.equal(await agent.locator('#inbox button').count(),21);
 assert.equal(await agent.getByRole('heading',{name:'Findable ticket 240',exact:true}).count(),1);
 assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep this selected ticket draft');
 const olderTicket=agent.getByRole('button',{name:/Findable ticket 0 ·/});
 const ticketNumber=await olderTicket.getAttribute('data-ticket-id');
 assert.match(ticketNumber,/^[1-9][0-9]*$/);
 await search.fill('#'+ticketNumber);await submit.click();
 await agent.locator('#ticket-search-summary').filter({hasText:'Ticket number: #'+ticketNumber+'.'}).waitFor();
 await olderTicket.waitFor();
 assert.equal(await agent.locator('#inbox button').count(),1);
 assert.equal(await agent.getByRole('button',{name:'Newest tickets',exact:true}).isDisabled(),true);
 assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep this selected ticket draft');
 const foreign=await context.request.get(origin+'/support-api.php?action=inbox&workspace=2&search='+encodeURIComponent('#'+ticketNumber));
 assert.equal(foreign.status(),403);
 await agent.getByRole('button',{name:'Clear search',exact:true}).click();
 await agent.getByRole('button',{name:/Invoice 100% _done!/}).waitFor();
 assert.equal(await agent.getByRole('button',{name:'Newest tickets',exact:true}).isDisabled(),true);
 await search.fill('100% _done!');await submit.click();
 await agent.locator('#ticket-search-summary').filter({hasText:'Subject contains: 100% _done!.'}).waitFor();
 assert.equal(await agent.locator('#inbox button').count(),1);
 await search.fill("' OR 1=1 --");await submit.click();
 await agent.locator('#empty-inbox').filter({hasText:'No tickets match this subject search.'}).waitFor();
 assert.equal(await agent.locator('#inbox button').count(),0);
 assert.equal((await context.request.get(origin+'/support-api.php?action=inbox&workspace=2&search=Findable')).status(),403);
 assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('failed subject search restores its applied query and revoked access clears private search text',{timeout:30000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,1280);fixture('search-tickets');
 await agent.goto(origin+'/support/?workspace=1');await agent.getByRole('button',{name:/Findable ticket 240 ·/}).waitFor();
 const search=agent.getByLabel('Search by subject or ticket number',{exact:true}),submit=agent.getByRole('button',{name:'Search',exact:true});
 await search.fill('Findable');await submit.click();
 await agent.locator('#ticket-search-summary').filter({hasText:'Subject contains: Findable.'}).waitFor();
 await context.route('**/support-api.php?**',async route=>{
  const url=new URL(route.request().url());
  if(url.searchParams.get('action')==='inbox'&&url.searchParams.get('search')==='Unavailable')return route.fulfill({status:503,json:{error:'Synthetic search unavailable'}});
  return route.continue();
 });
 await search.fill('Unavailable');await submit.click();
 await agent.locator('#status').filter({hasText:'Synthetic search unavailable'}).waitFor();
 assert.equal(await search.inputValue(),'Findable');assert.equal(await agent.locator('#inbox button').count(),100);
 assert.equal(await agent.locator('#ticket-search-summary').innerText(),'Subject contains: Findable.');
 await context.unrouteAll({behavior:'wait'});
 fixture('revoke');await search.fill('Sensitive search draft');await submit.click();
 await agent.locator('#status').filter({hasText:'Support access'}).waitFor();
 assert.equal(await search.inputValue(),'');assert.equal(await agent.locator('#ticket-search-summary').innerText(),'');
 assert.equal(await agent.locator('#inbox button').count(),0);assert.equal(await agent.getByRole('button',{name:'Clear search',exact:true}).isDisabled(),true);
});

for(const [width,internal] of [[390,false],[1280,true]])test('a confirmed send retains an unchanged reply when its visibility mode changed while waiting at '+width+'px',{timeout:45000},async t=>{
    const {visitor,agent,context,origin,fixture}=await environment(t,width);await create(visitor);await open(agent,origin);
    const input=agent.getByLabel('Reply',{exact:true}),mode=agent.getByLabel('Internal note (agents only)');
    await mode.setChecked(internal);await input.fill('Mode-sensitive fixture message');
    const before=JSON.parse(fixture('counts'));
    let release,started;const gate=new Promise(resolve=>release=resolve),began=new Promise(resolve=>started=resolve);
    await context.route('**/support-api.php',async route=>{
        if(route.request().method()==='POST'&&route.request().postDataJSON()?.action===(internal?'note':'send')){
            const response=await route.fetch();started();await gate;return route.fulfill({response});
        }return route.continue();
    });
    await agent.getByRole('button',{name:'Send',exact:true}).click();await began;
    await mode.setChecked(!internal);release();
    await agent.getByText('Mode-sensitive fixture message',{exact:true}).waitFor();
    assert.equal(await input.inputValue(),'Mode-sensitive fixture message');
    assert.equal(await mode.isChecked(),!internal);
    assert.equal(JSON.parse(fixture('counts')).messages,before.messages+1);
    await context.unrouteAll({behavior:'wait'});
    await visitor.reload();
    if(internal)assert.doesNotMatch(await visitor.locator('body').innerText(),/Mode-sensitive fixture message/);
    else await visitor.getByText('Support: Mode-sensitive fixture message',{exact:true}).waitFor();
    assert.match(await agent.locator('#reply-mode-hint').innerText(),internal?/visitor/:/Only agents/);
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for(const width of [390,1280])test('ticket status filter reaches older matches and preserves the open reply at '+width+'px',{timeout:45000},async t=>{
    const {agent,context,origin,fixture}=await environment(t,width);fixture('status-tickets');
    await agent.goto(origin+'/support/?workspace=1');
    await agent.getByRole('button',{name:/Status ticket 240 · pending/}).waitFor();
    const filter=agent.getByLabel('Ticket status',{exact:true});
    await filter.selectOption('pending');
    await keyboard(agent,agent.getByRole('button',{name:'Filter tickets',exact:true}));
    await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===100&&[...document.querySelectorAll('#inbox button')].every(b=>b.textContent.includes(' · pending · ')));
    await agent.getByRole('button',{name:/Status ticket 240 ·/}).click();
    await agent.getByRole('heading',{name:'Status ticket 240',exact:true}).waitFor();
    await agent.getByLabel('Reply',{exact:true}).fill('Keep my unsent reply');
    await agent.getByRole('button',{name:'Older tickets',exact:true}).click();
    await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===21);
    assert.equal(await filter.inputValue(),'pending');
    assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep my unsent reply');
    assert.equal(await agent.getByRole('heading',{name:'Status ticket 240',exact:true}).count(),1);
    await filter.selectOption('resolved');
    await keyboard(agent,agent.getByRole('button',{name:'Filter tickets',exact:true}));
    await agent.locator('#inbox-empty').waitFor({state:'visible'});
    assert.equal(await agent.locator('#inbox button').count(),0);
    assert.equal(await agent.getByRole('button',{name:'Newest tickets',exact:true}).isDisabled(),true);
    assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep my unsent reply');
    await filter.selectOption('open');
    await keyboard(agent,agent.getByRole('button',{name:'Filter tickets',exact:true}));
    await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===100&&[...document.querySelectorAll('#inbox button')].every(b=>b.textContent.includes(' · open · ')));
    const response=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&status=pending');
    const rows=(await response.json()).tickets;
    assert.equal(rows.length,100);assert.ok(rows.every(row=>row.status==='pending'));
    const combined=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&status=pending&search=Status+ticket+240');
    assert.deepEqual((await combined.json()).tickets.map(row=>row.subject),['Status ticket 240']);
    const wrongStatus=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&status=open&search=Status+ticket+240');
    assert.deepEqual((await wrongStatus.json()).tickets,[]);
    const bad=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&status[]=pending');
    assert.equal(bad.status(),400);
    const invalid=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&status=secret');
    assert.equal(invalid.status(),400);
    const foreign=await context.request.get(origin+'/support-api.php?action=inbox&workspace=2&status=pending');
    assert.equal(foreign.status(),403);
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for(const width of [390,1280])test('stable ticket references distinguish duplicate subjects and clear before replacement or revoked access at '+width+'px',{timeout:45000},async t=>{
    const {agent,context,origin,fixture}=await environment(t,width);fixture('many-tickets');fixture('duplicate-subjects');
    await agent.goto(origin+'/support/?workspace=1');
    const first=agent.getByRole('button',{name:'Ticket #101 · Shared support question · open · 0 unread',exact:true});
    const second=agent.getByRole('button',{name:'Ticket #100 · Shared support question · open · 0 unread',exact:true});
    await first.waitFor();await keyboard(agent,first);
    const reference=agent.locator('#ticket-reference');
    await reference.filter({hasText:'Ticket #101'}).waitFor();
    assert.equal(await agent.getByRole('heading',{name:'Shared support question',exact:true}).count(),1);
    let release,started;const gate=new Promise(resolve=>release=resolve),began=new Promise(resolve=>started=resolve);
    await context.route('**/support-api.php?**',async route=>{
        const url=new URL(route.request().url());
        if(url.searchParams.get('action')==='history'&&url.searchParams.get('conversation')==='100'){
            const response=await route.fetch();started();await gate;return route.fulfill({response});
        }return route.continue();
    });
    await second.click();await began;
    assert.equal(await reference.isHidden(),true);assert.equal(await reference.textContent(),'');
    release();await reference.filter({hasText:'Ticket #100'}).waitFor();
    await context.unrouteAll({behavior:'wait'});
    assert.equal(await reference.textContent(),'Ticket #100');
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    fixture('revoke');
    await reference.waitFor({state:'hidden'});
    assert.equal(await reference.textContent(),'');
    assert.equal(await agent.locator('#inbox button').count(),0);
});

for(const width of [320,390,1280])test('choosing yourself stages assignment until explicit save without clearing reply text at '+width+'px',{timeout:45000},async t=>{
    const {visitor,agent,context,origin,fixture}=await environment(t,width);await create(visitor);await open(agent,origin);
    const choose=agent.getByRole('button',{name:'Choose me',exact:true});
    const input=agent.getByLabel('Reply',{exact:true}),assigned=agent.getByLabel('Assigned agent',{exact:true});
    await input.fill('Keep assignment reply draft');
    let updates=0;agent.on('request',request=>{
        if(request.method()==='POST'&&new URL(request.url()).pathname==='/support-api.php'&&request.postDataJSON()?.action==='update')updates++;
    });
    await keyboard(agent,choose);
    assert.equal(await assigned.inputValue(),'1');
    assert.equal(updates,0);
    const before=await context.request.get(origin+'/support-api.php?action=history&workspace=1&conversation=1&after=0');
    assert.equal((await before.json()).ticket.assigned_user_id,null);
    await agent.locator('#status').filter({hasText:'Your assignment choice is not saved.'}).waitFor();
    assert.equal(await input.inputValue(),'Keep assignment reply draft');
    const saved=agent.waitForResponse(response=>response.request().method()==='POST'&&response.request().postDataJSON()?.action==='update');
    await agent.getByRole('button',{name:'Update ticket',exact:true}).click();await saved;
    const after=await context.request.get(origin+'/support-api.php?action=history&workspace=1&conversation=1&after=0');
    assert.equal(Number((await after.json()).ticket.assigned_user_id),1);
    assert.equal(updates,1);
    assert.equal(await input.inputValue(),'Keep assignment reply draft');
    const activity=agent.locator('#assignment-activity');
    await activity.waitFor({state:'visible'});
    const inbox=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1');
    assert.equal((await inbox.json()).assignment_activity.items.length,1);
    await activity.locator('summary').press('Enter');
    const assignedTicket=activity.getByRole('link',{name:/Ticket #1 · Synthetic browser ticket/});
    await assignedTicket.waitFor();
    await agent.getByLabel('Ticket reading state').selectOption('unread');
    await agent.getByRole('button',{name:'Filter tickets'}).click();
    await agent.locator('#inbox-empty').waitFor({state:'visible'});
    assert.equal(await assignedTicket.count(),1,'assignment activity remains available beyond queue filters');
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    if(process.env.SUPPORT_ASSIGNMENT_SCREENSHOTS){
        mkdirSync(process.env.SUPPORT_ASSIGNMENT_SCREENSHOTS,{recursive:true});
        await agent.screenshot({path:join(process.env.SUPPORT_ASSIGNMENT_SCREENSHOTS,`assignment-${width}.png`),fullPage:true});
    }
    await assignedTicket.press('Enter');
    await agent.getByRole('heading',{name:'Synthetic browser ticket'}).waitFor();
    assert.equal(await input.inputValue(),'Keep assignment reply draft');
    fixture('revoke');
    await agent.locator('#status').filter({hasText:'Support access denied.'}).waitFor();
    assert.equal(await choose.isDisabled(),true);
    await activity.waitFor({state:'hidden'});
    assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('my assignment queue pages combine with status and subject search while retaining the open draft',{timeout:30000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,390);fixture('assignment-tickets');
 await agent.addInitScript(()=>{const interval=window.setInterval.bind(window);window.setInterval=(callback,delay,...args)=>delay===5000?0:interval(callback,delay,...args)});
 await agent.goto(origin+'/support/?workspace=1');
 await agent.getByRole('button',{name:/Assignment ticket 362 ·/}).click();
 await agent.getByRole('heading',{name:'Assignment ticket 362',exact:true}).waitFor();
 await agent.getByLabel('Reply',{exact:true}).fill('Keep this queue navigation draft');
 const assignment=agent.getByLabel('Ticket assignment',{exact:true}),apply=agent.getByRole('button',{name:'Filter tickets',exact:true});
 await assignment.selectOption('mine');await apply.click();
 await agent.waitForFunction(()=>{const rows=[...document.querySelectorAll('#inbox button')];return rows.length===100&&rows.every(row=>Number(row.dataset.ticketId)%3===1)});
 await agent.getByRole('button',{name:/Assignment ticket 360 ·/}).waitFor();assert.equal(await agent.locator('#inbox button').count(),100);
 await agent.getByRole('button',{name:'Older tickets',exact:true}).click();
 await agent.getByRole('button',{name:/Assignment ticket 0 ·/}).waitFor();assert.equal(await agent.locator('#inbox button').count(),21);
 assert.equal(await agent.getByRole('heading',{name:'Assignment ticket 362',exact:true}).count(),1);
 assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep this queue navigation draft');
 await agent.getByLabel('Ticket status',{exact:true}).selectOption('open');await apply.click();
 await agent.getByRole('button',{name:/Assignment ticket 360 · open/}).waitFor();
 assert.equal(await agent.locator('#inbox button').count(),61);assert.equal(await agent.getByRole('button',{name:'Newest tickets',exact:true}).isDisabled(),true);
 assert.ok((await agent.locator('#inbox button').allTextContents()).every(text=>text.includes(' · open · ')));
 await agent.getByLabel('Search by subject or ticket number',{exact:true}).fill('ticket 0');
 await agent.getByRole('button',{name:'Search',exact:true}).click();
 await agent.locator('#ticket-search-summary').filter({hasText:'Subject contains: ticket 0.'}).waitFor();
 await agent.getByRole('button',{name:/Assignment ticket 0 · open/}).waitFor();assert.equal(await agent.locator('#inbox button').count(),1);
 await agent.getByRole('button',{name:'Clear search',exact:true}).click();
 await agent.getByRole('button',{name:/Assignment ticket 360 · open/}).waitFor();assert.equal(await agent.locator('#inbox button').count(),61);
 assert.equal(await assignment.inputValue(),'mine');
 assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep this queue navigation draft');
 assert.equal((await context.request.get(origin+'/support-api.php?action=inbox&workspace=2&assignment=mine')).status(),403);
 assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

test('a full last Support page disables forward navigation in both orders',{timeout:30000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,390);fixture('activity-tickets-exact');
 const base=origin+'/support-api.php?action=inbox&workspace=1&search=Activity';
 await agent.goto(origin+'/support/?workspace=1');
 const queue=agent.locator('#inbox button'),order=agent.getByLabel('Ticket order',{exact:true});
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===100);
 assert.equal(await agent.getByRole('button',{name:'Older tickets',exact:true}).isDisabled(),true);
 const created=(await (await context.request.get(base)).json());
 assert.equal(created.tickets.length,100);assert.equal(created.next,null);
 await order.selectOption('activity');
 await agent.getByRole('button',{name:'Filter tickets',exact:true}).press('Enter');
 await agent.getByRole('button',{name:'Next page',exact:true}).waitFor();
 assert.match(await queue.first().textContent(),/Activity ticket 0 ·/);
 assert.equal(await agent.getByRole('button',{name:'Next page',exact:true}).isDisabled(),true);
 const active=(await (await context.request.get(base+'&order=activity')).json());
 assert.equal(active.tickets.length,100);assert.equal(active.next,null);
});

test('latest activity promotes an older ticket, pages through timestamp ties and preserves a reply draft',{timeout:30000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,390);fixture('activity-tickets');
 await agent.addInitScript(()=>{const interval=window.setInterval.bind(window);window.setInterval=(callback,delay,...args)=>delay===5000?0:interval(callback,delay,...args)});
 const base=origin+'/support-api.php?action=inbox&workspace=1';
 await agent.goto(origin+'/support/?workspace=1');
 const queue=agent.locator('#inbox button'),order=agent.getByLabel('Ticket order',{exact:true}),apply=agent.getByRole('button',{name:'Filter tickets',exact:true});
 const initial=agent.getByRole('button',{name:/Activity ticket 120 ·/});
 await initial.waitFor();assert.match(await queue.first().textContent(),/Activity ticket 120 ·/);
 await initial.press('Enter');
 await agent.getByRole('heading',{name:'Activity ticket 120',exact:true}).waitFor();
 await agent.getByLabel('Reply',{exact:true}).fill('Preserve this unsent reply');
 await order.selectOption('activity');
 await apply.press('Enter');
 await agent.waitForFunction(()=>document.querySelector('#inbox button')?.textContent.includes('Activity ticket 0 ·'));
 const first=await queue.evaluateAll(rows=>rows.map(r=>r.dataset.ticketId));
 assert.equal(first.length,100);
 const firstPage=await (await context.request.get(base+'&order=activity')).json();
 assert.deepEqual(firstPage.next,{before:Number(first[99]),before_activity:Number(firstPage.tickets[99].updated_at)});
 await agent.getByRole('button',{name:'Next page',exact:true}).press('Enter');
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===21);
 const second=await queue.evaluateAll(rows=>rows.map(r=>r.dataset.ticketId));
 assert.equal(new Set([...first,...second]).size,121);
 assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Preserve this unsent reply');
 assert.equal(await agent.getByRole('heading',{name:'Activity ticket 120',exact:true}).count(),1);
 await agent.getByRole('button',{name:'First page',exact:true}).press('Enter');
 await agent.waitForFunction(()=>document.querySelector('#inbox button')?.textContent.includes('Activity ticket 0 ·'));
 await agent.getByLabel('Search by subject or ticket number',{exact:true}).fill('Activity ticket 0');
 await agent.getByRole('button',{name:'Search',exact:true}).press('Enter');
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===1);
 assert.match(await queue.first().textContent(),/Activity ticket 0 ·/);
 const failedOrder=route=>{
  const url=new URL(route.request().url());
  return url.searchParams.get('action')==='inbox'&&!url.searchParams.has('order')
   ?route.fulfill({status:503,json:{error:'Synthetic queue interruption'}}):route.continue();
 };
 await agent.route('**/support-api.php?**',failedOrder);
 await order.selectOption('');await apply.press('Enter');
 await agent.locator('#status').filter({hasText:'Synthetic queue interruption'}).waitFor();
 assert.equal(await order.inputValue(),'activity');
 assert.match(await queue.first().textContent(),/Activity ticket 0 ·/);
 await agent.unroute('**/support-api.php?**',failedOrder);
 for(const query of ['order=activity&before=70','order=activity&before_activity=120','before=70&before_activity=120','order[]=activity','order=other']){
  assert.equal((await context.request.get(base+'&'+query)).status(),400);
 }
 assert.equal((await context.request.get(origin+'/support-api.php?action=inbox&workspace=2&order=activity')).status(),403);
 assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});
test('unassigned queue pages restore their filter on transient failure and clear it on revoked access',{timeout:30000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,1280);fixture('assignment-tickets');
 await agent.goto(origin+'/support/?workspace=1');await agent.getByRole('button',{name:/Assignment ticket 362 ·/}).waitFor();
 const assignment=agent.getByLabel('Ticket assignment',{exact:true}),apply=agent.getByRole('button',{name:'Filter tickets',exact:true});
 await assignment.selectOption('unassigned');await apply.click();
 await agent.waitForFunction(()=>{const rows=[...document.querySelectorAll('#inbox button')];return rows.length===100&&rows.every(row=>Number(row.dataset.ticketId)%3===2)});
 await agent.getByRole('button',{name:/Assignment ticket 361 ·/}).waitFor();assert.equal(await agent.locator('#inbox button').count(),100);
 await agent.getByRole('button',{name:'Older tickets',exact:true}).click();
 await agent.getByRole('button',{name:/Assignment ticket 1 ·/}).waitFor();assert.equal(await agent.locator('#inbox button').count(),21);
 await context.route('**/support-api.php?**',async route=>{
  const url=new URL(route.request().url());
  if(url.searchParams.get('action')==='inbox'&&url.searchParams.get('assignment')==='mine')return route.fulfill({status:503,json:{error:'Synthetic assignment filter unavailable'}});
  return route.continue();
 });
 await assignment.selectOption('mine');await apply.click();
 await agent.locator('#status').filter({hasText:'Synthetic assignment filter unavailable'}).waitFor();
 assert.equal(await assignment.inputValue(),'unassigned');assert.equal(await agent.locator('#inbox button').count(),21);
 await context.unrouteAll({behavior:'wait'});fixture('revoke');
 await assignment.selectOption('mine');await apply.click();
 await agent.locator('#status').filter({hasText:'Support access'}).waitFor();
 assert.equal(await assignment.inputValue(),'');assert.equal(await agent.getByLabel('Ticket status',{exact:true}).inputValue(),'');
 assert.equal(await agent.locator('#inbox button').count(),0);
});

for(const width of [390,1280]){
 test('explicit support message history pages retain drafts and privacy at '+width+'px',{timeout:30000},async t=>{
  const {visitor,agent,origin,fixture}=await environment(t,width);
  // Hold the background interval so each explicit cursor boundary is observable.
  await agent.addInitScript(()=>{const interval=window.setInterval.bind(window);window.setInterval=(callback,delay,...args)=>delay===5000?0:interval(callback,delay,...args)});
  await create(visitor);fixture('long-history');await open(agent,origin);
  const messages=agent.locator('#messages article'),more=agent.getByRole('button',{name:'Load more messages',exact:true});
  assert.equal(await messages.count(),100);await more.waitFor();
  await agent.getByLabel('Reply',{exact:true}).fill('Keep this long-thread reply draft');
  await agent.getByLabel('Status',{exact:true}).selectOption('pending');
  await more.click();await agent.locator('#status').filter({hasText:'Loaded 100 more saved messages.'}).waitFor();
  assert.equal(await messages.count(),200);assert.equal(await more.isVisible(),true);
  await more.click();await agent.locator('#status').filter({hasText:'Loaded 41 more saved messages.'}).waitFor();
  assert.equal(await messages.count(),241);assert.equal(await more.isVisible(),false);
  assert.equal(await agent.getByText('PRIVATE PAGED NOTE 240',{exact:true}).count(),1);
  assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep this long-thread reply draft');
  assert.equal(await agent.getByLabel('Status',{exact:true}).inputValue(),'pending');
  assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  await visitor.reload();await visitor.getByText('You: Paged public message 1',{exact:true}).waitFor();
  assert.doesNotMatch(await visitor.locator('body').innerText(),/PRIVATE PAGED NOTE/);
  assert.equal(JSON.parse(fixture('counts')).messages,241,'History controls must not send additional messages.');
  await agent.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pagehide',{persisted:true})));
  assert.equal(await more.isVisible(),false);assert.equal(await messages.count(),0);
 });
}


test('overlapping history responses cannot restore completed paging controls',{timeout:30000},async t=>{
 const {context,visitor,agent,origin,fixture}=await environment(t,390);
 await agent.addInitScript(()=>{const interval=window.setInterval.bind(window);window.setInterval=(callback,delay,...args)=>delay===5000?0:interval(callback,delay,...args)});
 await create(visitor);fixture('long-history');await open(agent,origin);
 let first=true,release,started;const gate=new Promise(r=>{release=r}),pending=new Promise(r=>{started=r});
 await context.route('**/support-api.php?**',async route=>{
  const url=new URL(route.request().url());
  if(first&&url.searchParams.get('action')==='history'&&url.searchParams.get('after')==='100'){
   first=false;const response=await route.fetch();started();await gate;return route.fulfill({response});
  }return route.continue();
 });
 try{
  await agent.getByRole('button',{name:'Load more messages',exact:true}).click();await pending;
  await agent.getByRole('button',{name:/Synthetic browser ticket ·/}).click();
  await agent.getByText('Paged public message 199',{exact:true}).waitFor();
  await agent.getByRole('button',{name:/Synthetic browser ticket ·/}).click();
  await agent.getByText('PRIVATE PAGED NOTE 240',{exact:true}).waitFor();
  assert.equal(await agent.locator('#messages article').count(),241);
  assert.equal(await agent.locator('#more-messages').isVisible(),false);
  release();await agent.waitForFunction(()=>!document.querySelector('#more-messages').disabled);
  assert.equal(await agent.locator('#more-messages').isVisible(),false);
  assert.equal(await agent.locator('#history-page-hint').isVisible(),false);
  assert.equal(await agent.locator('#messages article').count(),241);
  assert.equal(JSON.parse(fixture('counts')).messages,241);
 }finally{release();await context.unrouteAll({behavior:'wait'})}
});

for(const mode of ['polling','validation','recovery','pending']){
 test('visitor history reconnect clears only polling notices: '+mode,{timeout:30000},async t=>{
  const {context,visitor,fixture}=await environment(t,390);
  if(mode==='recovery'){fixture('enable-recovery');await visitor.reload()}
  await create(visitor);
  const sends=[];let lose=true;
  if(mode==='pending'){
   await context.route('**/support-api.php',async route=>{
    const input=route.request().postDataJSON();
    if(input?.action==='visitor-send'){
     sends.push(input.client_id);const response=await forwardVisitorRoute(route);
     if(lose){lose=false;return route.abort('failed')}
     return route.fulfill({response});
    }return route.continue();
   });
   await visitor.getByLabel('Message',{exact:true}).fill('Keep this uncertain visitor message');
   await visitor.getByRole('button',{name:'Send message',exact:true}).click();
   await visitor.locator('#status').filter({hasText:'Retry keeps its original ID.'}).waitFor();
  }else await visitor.getByLabel('Message',{exact:true}).fill('Keep this offline message draft');
  if(mode!=='pending'){await context.setOffline(true);await visitor.locator('#connection-status').filter({hasText:'Your browser is offline.'}).waitFor();}
  let protectedNotice=mode==='pending'?await visitor.locator('#status').innerText():'';
  if(mode==='validation'){
   await visitor.getByLabel('Message',{exact:true}).fill('   ');
   await visitor.getByRole('button',{name:'Send message',exact:true}).click();
   await visitor.locator('#status').filter({hasText:'Enter a message of at most'}).waitFor();
   protectedNotice=await visitor.locator('#status').innerText();
  }
  if(mode==='recovery'){
   await visitor.getByLabel('Message',{exact:true}).fill('');
   await visitor.getByText('Save or use a recovery code',{exact:true}).click();
   await visitor.getByLabel('Your saved recovery code',{exact:true}).fill('invalid recovery JSON');
   await visitor.getByRole('button',{name:'Recover this conversation',exact:true}).click();
   await visitor.locator('#status').filter({hasText:'Recovery was not confirmed.'}).waitFor();
   protectedNotice=await visitor.locator('#status').innerText();
  }
  let failHistory=true;
  {
   let failures=0;
   await context.route('**/support-api.php',async route=>{
    if(failHistory&&route.request().postDataJSON()?.action==='visitor-history'){
     failures++;return route.fulfill({status:503,json:{error:'Synthetic repeated history failure'}});
    }
    return route.fallback();
   });
   // Allow two background failures to finish before recording the reconnect message.
   const failed=()=>visitor.waitForResponse(r=>r.status()===503&&r.request().postDataJSON()?.action==='visitor-history');
   const first=failed();await context.setOffline(false);await first;await failed();
   assert.equal(failures,2);
  }
  fixture('page-reply');const before=JSON.parse(fixture('counts')).messages;
  failHistory=false;await context.setOffline(false);
  await visitor.getByText('You: New message on the older page',{exact:true}).waitFor();
  if(mode==='polling'){
   await visitor.locator('#connection-status').filter({hasText:'Your browser is back online.'}).waitFor();
   await visitor.locator('#status').filter({hasText:'Connected. Your saved conversation is available.'}).waitFor({timeout:2000});
   assert.equal(await visitor.locator('#status').getAttribute('data-error'),'false');
   assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'Keep this offline message draft');
  }else if(mode==='pending'){
   assert.equal(await visitor.locator('#status').innerText(),protectedNotice);
   assert.equal(sends.length,1);assert.equal(JSON.parse(fixture('counts')).messages,before);
   assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'Keep this uncertain visitor message');
   await visitor.getByRole('button',{name:'Send message',exact:true}).click();
   await visitor.locator('#status').filter({hasText:'Message saved.'}).waitFor();
   assert.equal(sends.length,2);assert.equal(sends[0],sends[1]);
  }else assert.equal(await visitor.locator('#status').innerText(),protectedNotice);
  assert.equal(JSON.parse(fixture('counts')).messages,before,'History reconnection must not resend messages.');
 });
}

for(const width of [320,1280]){
 test('saved visitor conversation topic stays plain text and clears with its thread at '+width+'px',{timeout:30000},async t=>{
  const {visitor,fixture}=await environment(t,width);
  const topic='Topic <img src=x onerror="window.__supportTopicXss=1"> '+'x'.repeat(90);
  assert.ok(new TextEncoder().encode(topic).length<=160);
  await visitor.getByLabel('Topic',{exact:true}).fill(topic);
  await visitor.getByLabel('Message',{exact:true}).fill('A saved topic context message');
  await visitor.getByRole('button',{name:'Send message',exact:true}).click();
  const heading=visitor.getByRole('heading',{name:'Topic: '+topic,exact:true});await heading.waitFor();
  assert.equal(await visitor.getByLabel('Topic',{exact:true}).isVisible(),false);
  assert.equal(await visitor.locator('#conversation-topic img').count(),0);
  assert.equal(await visitor.evaluate(()=>window.__supportTopicXss),undefined);
  assert.equal(await visitor.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  await visitor.reload();await heading.waitFor();
  assert.equal(JSON.parse(fixture('counts')).messages,1);
  visitor.once('dialog',dialog=>dialog.accept());
  const cleared=visitor.waitForResponse(response=>response.ok()&&response.request().postDataJSON()?.action==='visitor-cookie-clear');
  await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).click();
  await cleared;
  await visitor.locator('#conversation-topic').waitFor({state:'hidden'});
  assert.equal(await visitor.locator('#conversation-topic').innerText(),'');
  await visitor.getByLabel('Topic',{exact:true}).fill('A different saved topic');
  await visitor.getByLabel('Message',{exact:true}).fill('A different thread message');
  await visitor.getByRole('button',{name:'Send message',exact:true}).click();
  await visitor.getByRole('heading',{name:'Topic: A different saved topic',exact:true}).waitFor();
  assert.equal(await heading.count(),0);
  await visitor.evaluate(()=>window.dispatchEvent(new PageTransitionEvent('pagehide',{persisted:true})));
  assert.equal(await visitor.locator('#conversation-topic').isVisible(),false);
  assert.equal(await visitor.locator('#conversation-topic').innerText(),'');
 });
}

for(const oldOutcome of ['saved','failed','forbidden']){
 test('late reply '+oldOutcome+' cannot change a new account send in a shared workspace',{timeout:45000},async t=>{
  const {context,visitor,agent,origin,fixture}=await environment(t,390);fixture('shared-workspace');
  await create(visitor);await open(agent,origin);
  let releaseOld,releaseNew,startedOld,startedNew;
  const oldGate=new Promise(r=>{releaseOld=r}),newGate=new Promise(r=>{releaseNew=r});
  const oldStarted=new Promise(r=>{startedOld=r}),newStarted=new Promise(r=>{startedNew=r}),sends=[];
  await context.route('**/support-api.php',async route=>{
   const input=route.request().postDataJSON();
   if(!['send','note'].includes(input?.action))return route.continue();
   sends.push({id:input.client_id,user:route.request().headers()['x-support-user'],action:input.action});
   const index=sends.length,response=await route.fetch();
   if(index===1){startedOld();await oldGate;if(oldOutcome==='failed')return route.fulfill({status:503,json:{error:'Old sender acknowledgement unavailable'}});if(oldOutcome==='forbidden')return route.fulfill({status:403,json:{error:'Old account access expired'}})}
   else if(index===2){startedNew();await newGate}
   return route.fulfill({response});
  });
  try{
   await agent.getByLabel('Reply',{exact:true}).fill('Same text in separate account drafts');
   await agent.getByRole('button',{name:'Send',exact:true}).click();await oldStarted;
   fixture('switch');
   await agent.getByRole('heading',{name:'Select a ticket',exact:true}).waitFor();
   assert.equal(await agent.locator('#messages').innerText(),'');
   await agent.getByRole('button',{name:/Synthetic browser ticket ·/}).click();
   await agent.getByRole('heading',{name:'Synthetic browser ticket',exact:true}).waitFor();
   await agent.getByLabel('Reply',{exact:true}).fill('Same text in separate account drafts');
   await agent.getByLabel('Internal note (agents only)').check();
   assert.equal(await agent.getByRole('button',{name:'Send',exact:true}).isDisabled(),false,'The new account must own its send control after private state resets.');
   await agent.getByRole('button',{name:'Send',exact:true}).click();await newStarted;
   const nextPoll=agent.waitForResponse(response=>new URL(response.url()).searchParams.get('action')==='inbox'&&response.ok());
   releaseOld();await nextPoll;
   await agent.waitForFunction(()=>document.querySelector('#assigned').querySelector('option[value="2"]'));
   assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Same text in separate account drafts');
   assert.equal(await agent.getByLabel('Internal note (agents only)').isChecked(),true);
   assert.equal(await agent.getByRole('button',{name:'Send',exact:true}).isDisabled(),true,'An old callback must not release the new send control.');
   assert.equal(sends.length,2);assert.notEqual(sends[0].id,sends[1].id);
   assert.deepEqual(sends.map(send=>[send.user,send.action]),[['1','send'],['2','note']]);
   releaseNew();
   await agent.waitForFunction(()=>document.querySelector('#body').value===''&&!document.querySelector('#reply button').disabled);
   assert.equal(JSON.parse(fixture('counts')).messages,3);
   await visitor.reload();await visitor.getByText('Support: Same text in separate account drafts',{exact:true}).waitFor();
   assert.equal(await visitor.getByText('Support: Same text in separate account drafts',{exact:true}).count(),1,'The new account internal note remains private.');
  }finally{releaseOld();releaseNew();await context.unrouteAll({behavior:'wait'})}
 });
}

for(const width of [390,1280])test('per-agent reading queues page before limits while retaining the open reply at '+width+'px',{timeout:45000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,width);fixture('reading-tickets');
 await agent.goto(origin+'/support/?workspace=1');await agent.getByRole('button',{name:/Reading ticket 482 ·/}).waitFor();
 const reading=agent.getByLabel('Ticket reading state',{exact:true}),status=agent.getByLabel('Ticket status',{exact:true}),assignment=agent.getByLabel('Ticket assignment',{exact:true});
 await reading.selectOption('unread');await status.selectOption('pending');await assignment.selectOption('mine');
 await keyboard(agent,agent.getByRole('button',{name:'Filter tickets',exact:true}));
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===100&&[...document.querySelectorAll('#inbox button')].every(b=>b.textContent.includes(' · pending · 1 unread')));
 const acknowledged=agent.waitForResponse(r=>r.request().method()==='POST'&&r.request().postDataJSON()?.action==='read');
 await agent.getByRole('button',{name:/Reading ticket 482 ·/}).click();await acknowledged;
 await agent.getByRole('heading',{name:'Reading ticket 482',exact:true}).waitFor();
 await agent.getByLabel('Reply',{exact:true}).fill('Keep the reply while reading queues change');
 await agent.getByRole('button',{name:'Filter tickets',exact:true}).click();
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===100&&![...document.querySelectorAll('#inbox button')].some(b=>b.textContent.includes('Reading ticket 482 ·')));
 await agent.getByRole('button',{name:'Older tickets',exact:true}).click();
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===20);
 assert.equal(await reading.inputValue(),'unread');assert.equal(await status.inputValue(),'pending');assert.equal(await assignment.inputValue(),'mine');
 assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep the reply while reading queues change');
 assert.equal(await agent.getByRole('heading',{name:'Reading ticket 482',exact:true}).count(),1);
 assert.equal(await agent.getByRole('button',{name:'Older tickets',exact:true}).isDisabled(),true);
 await reading.selectOption('read');await agent.getByRole('button',{name:'Filter tickets',exact:true}).click();
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===100&&[...document.querySelectorAll('#inbox button')].every(b=>b.textContent.includes(' · 0 unread')));
 assert.equal(await agent.getByRole('button',{name:'Newest tickets',exact:true}).isDisabled(),true);
 assert.equal(await agent.getByLabel('Reply',{exact:true}).inputValue(),'Keep the reply while reading queues change');
 const normal=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&reading=unread&status=pending&assignment=mine&search=Reading');
 const forged=await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&reading=unread&status=pending&assignment=mine&search=Reading&user_id=4');
 const rows=(await normal.json()).tickets;assert.equal(rows.length,100);assert.ok(rows.every(row=>Number(row.unread)>0&&Number(row.assigned_user_id)===1));
 assert.deepEqual((await forged.json()).tickets.map(row=>row.id),rows.map(row=>row.id),'Reading cursors cannot be chosen with a forged user parameter.');
 for(const query of ['reading=unknown','reading[]=unread'])assert.equal((await context.request.get(origin+'/support-api.php?action=inbox&workspace=1&'+query)).status(),400);
 assert.equal((await context.request.get(origin+'/support-api.php?action=inbox&workspace=2&reading=unread')).status(),403);
 await agent.getByLabel('Search by subject or ticket number',{exact:true}).fill('Reading ticket 482');
 await agent.getByRole('button',{name:'Search',exact:true}).click();
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===1);
 assert.match(await agent.locator('#inbox').innerText(),/Reading ticket 482 · pending · 0 unread/);
 assert.equal(await reading.inputValue(),'read');
 assert.equal(await agent.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.equal(JSON.parse(fixture('counts')).messages,483,'Filtering does not send any message.');
});

test('reading queue failure restores the applied state and access loss clears private controls',{timeout:30000},async t=>{
 const {agent,origin,fixture,context}=await environment(t,390);fixture('reading-tickets');
 await agent.goto(origin+'/support/?workspace=1');await agent.getByRole('button',{name:/Reading ticket 482 ·/}).waitFor();
 const reading=agent.getByLabel('Ticket reading state',{exact:true});
 await reading.selectOption('unread');await agent.getByRole('button',{name:'Filter tickets',exact:true}).click();
 await agent.waitForFunction(()=>document.querySelectorAll('#inbox button').length===100&&[...document.querySelectorAll('#inbox button')].every(b=>b.textContent.includes(' · 1 unread')));
 const ids=await agent.locator('#inbox button').evaluateAll(rows=>rows.map(row=>row.dataset.ticketId));
 await context.route('**/support-api.php?**',route=>{
  const url=new URL(route.request().url());
  if(url.searchParams.get('action')==='inbox'&&url.searchParams.get('reading')==='read')return route.fulfill({status:503,json:{error:'Synthetic reading queue unavailable'}});
  return route.continue();
 });
 await reading.selectOption('read');await agent.getByRole('button',{name:'Filter tickets',exact:true}).click();
 await agent.locator('#status').filter({hasText:'Synthetic reading queue unavailable'}).waitFor();
 assert.equal(await reading.inputValue(),'unread');
 assert.deepEqual(await agent.locator('#inbox button').evaluateAll(rows=>rows.map(row=>row.dataset.ticketId)),ids);
 await context.unrouteAll({behavior:'wait'});fixture('revoke');
 await reading.selectOption('read');await agent.getByRole('button',{name:'Filter tickets',exact:true}).click();
 await agent.locator('#status').filter({hasText:'Support access'}).waitFor();
 assert.equal(await reading.inputValue(),'');assert.equal(await agent.locator('#inbox button').count(),0);
 assert.equal(await agent.getByLabel('Ticket status',{exact:true}).inputValue(),'');
 assert.equal(await agent.getByLabel('Ticket assignment',{exact:true}).inputValue(),'');
});

for(const oldKind of ['start','reply','failure']){
 test('replaced visitor conversation owns its send despite late '+oldKind+' response',{timeout:45000},async t=>{
  const {context,visitor,fixture}=await environment(t,390);
  if(oldKind==='reply')await create(visitor);
  await visitor.evaluate(()=>{
   window.visitorSendsSettled=[];
   const original=window.fetch.bind(window);
   window.fetch=async(...args)=>{
    const response=await original(...args);let input=null;
    try{input=JSON.parse(args[1]?.body||'null')}catch{}
    if(['start','visitor-send'].includes(input?.action)){
     const json=response.json.bind(response);
     response.json=async()=>{
      try{return await json()}finally{setTimeout(()=>window.visitorSendsSettled.push(input.client_id),0)}
     };
    }return response;
   };
  });
  let releaseOld,releaseNew,startedOld,startedNew;
  const oldGate=new Promise(resolve=>{releaseOld=resolve}),newGate=new Promise(resolve=>{releaseNew=resolve});
  const oldStarted=new Promise(resolve=>{startedOld=resolve}),newStarted=new Promise(resolve=>{startedNew=resolve}),sends=[];
  await context.route('**/support-api.php',async route=>{
   const input=route.request().postDataJSON();
   if(!['start','visitor-send'].includes(input?.action))return route.continue();
   sends.push(input);const index=sends.length,response=await forwardVisitorRoute(route);
   if(index===1){startedOld();await oldGate;if(oldKind==='failure')return route.fulfill({status:503,json:{error:'Old visitor acknowledgement unavailable'}})}
   else if(index===2){startedNew();await newGate}
   return route.fulfill({response});
  });
  try{
   if(oldKind!=='reply')await visitor.getByLabel('Topic',{exact:true}).fill('Original conversation topic');
   await visitor.getByLabel('Message',{exact:true}).fill('Same text in separate threads');
   await visitor.getByRole('button',{name:'Send message',exact:true}).click();await oldStarted;
   visitor.once('dialog',dialog=>dialog.accept());
   await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).click();
   await visitor.locator('#status').filter({hasText:'Ready for a new conversation.'}).waitFor();
   assert.equal(await visitor.getByRole('button',{name:'Send message',exact:true}).isDisabled(),false,'A replacement conversation must release the old send control.');
   await visitor.getByLabel('Topic',{exact:true}).fill('Replacement conversation topic');
   await visitor.getByLabel('Message',{exact:true}).fill('Same text in separate threads');
   await visitor.getByRole('button',{name:'Send message',exact:true}).click();await newStarted;
   const before=await visitorAccess(visitor);
   assert.equal(before.creation_id,sends[1].client_id);assert.equal(await visitor.getByLabel('Topic',{exact:true}).isVisible(),true);
   releaseOld();
   await visitor.waitForFunction(id=>window.visitorSendsSettled.includes(id),sends[0].client_id);
   const after=await visitorAccess(visitor);
   assert.equal(after.creation_id,before.creation_id);assert.equal(after.capability_hash,before.capability_hash);
   assert.equal(await visitor.getByLabel('Topic',{exact:true}).isVisible(),true,'An old acknowledgement must not bind the new conversation UI.');
   assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'Same text in separate threads');
   assert.equal(await visitor.getByRole('button',{name:'Send message',exact:true}).isDisabled(),true,'An old callback must not release the new in-flight send.');
   assert.doesNotMatch(await visitor.locator('#status').innerText(),/Old visitor acknowledgement unavailable/);
   releaseNew();
   await visitor.getByText('You: Same text in separate threads',{exact:true}).waitFor();
   await visitor.waitForFunction(()=>!document.querySelector('#message-form button').disabled);
   assert.equal(await visitor.locator('#conversation-topic').innerText(),'Topic: Replacement conversation topic');
   assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'');
   const current=await visitorAccess(visitor);
   assert.equal(current.creation_id,sends[1].client_id);assert.notEqual(sends[0].client_id,sends[1].client_id);
   assert.equal(JSON.parse(fixture('counts')).messages,oldKind==='reply'?3:2);
   assert.equal(sends.length,2,'Only the two explicit held sends are submitted.');
  }finally{releaseOld();releaseNew();await context.unrouteAll({behavior:'wait'})}
 });
}

test('visitor conversation replacement cancels safely and clears confirmed drafts',{timeout:30000},async t=>{
 const {visitor,fixture}=await environment(t,390);await create(visitor);
 await visitor.getByLabel('Message',{exact:true}).fill('A draft for the current conversation');
 const topic=await visitor.getByLabel('Topic',{exact:true}).inputValue();
 const access=await visitorAccess(visitor);
 let prompt='';
 visitor.once('dialog',dialog=>{prompt=dialog.message();return dialog.dismiss()});
 await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).click();
 assert.match(prompt,/drafts will be cleared/);
 assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'A draft for the current conversation');
 assert.equal(await visitor.getByLabel('Topic',{exact:true}).inputValue(),topic);
 assert.deepEqual(await visitorAccess(visitor),access);
 visitor.once('dialog',dialog=>dialog.accept());
 await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).click();
 await visitor.locator('#status').filter({hasText:'Ready for a new conversation.'}).waitFor();
 assert.equal(await visitor.getByLabel('Message',{exact:true}).inputValue(),'');
 assert.equal(await visitor.getByLabel('Topic',{exact:true}).inputValue(),'');
 assert.deepEqual(await visitorAccess(visitor),{state:'unavailable'});
 assert.equal(await visitor.locator('#conversation-topic').isVisible(),false);
 assert.equal(JSON.parse(fixture('counts')).messages,1);
});

for(const [width,timezoneId] of [[320,'America/New_York'],[1280,'Europe/Berlin']]){
 test('visitor message saved times preserve UTC and public-only history at '+width+'px in '+timezoneId,{timeout:45000},async t=>{
  const {context,visitor,agent,origin,fixture}=await environment(t,width,false,true,null,timezoneId);
  await visitor.emulateMedia({colorScheme:width===320?'dark':'light'});
  await create(visitor);await open(agent,origin);
  await agent.getByLabel('Reply',{exact:true}).fill('Public visitor timestamp reply');
  await agent.getByRole('button',{name:'Send',exact:true}).click();await agent.getByText('Public visitor timestamp reply',{exact:true}).waitFor();
  await agent.getByLabel('Internal note (agents only)').check();
  await agent.getByLabel('Reply',{exact:true}).fill('PRIVATE timestamp note');
  await agent.getByRole('button',{name:'Send',exact:true}).click();await agent.getByText('PRIVATE timestamp note',{exact:true}).waitFor();
  await visitor.getByLabel('Message',{exact:true}).fill('Timestamp after the public reply');
  await visitor.getByRole('button',{name:'Send message',exact:true}).click();
  await visitor.getByText('You: Timestamp after the public reply',{exact:true}).waitFor();
  const stamps=[1730611800,1730615400,'<script>invalid timestamp</script>'];
  await context.route('**/support-api.php',async route=>{
   if(route.request().postDataJSON()?.action!=='visitor-history')return route.continue();
   const response=await forwardVisitorRoute(route);
   assert.ok(response.ok(), 'The timestamp fixture must forward authenticated visitor history.');
   const value=await response.json();
   assert.ok(Array.isArray(value.messages));
   value.messages.forEach((message,index)=>{message.created_at=stamps[index]});
   return route.fulfill({response,json:value});
  });
  await visitor.reload();await visitor.getByText('You: Timestamp after the public reply',{exact:true}).waitFor();
  const rows=visitor.locator('#messages .message');assert.equal(await rows.count(),3);
  assert.equal(await visitor.locator('#messages time').count(),2);
  for(let index=0;index<2;index++){
   const expected=new Date(stamps[index]*1000).toISOString(),time=rows.nth(index).locator('time');
   assert.equal(await time.getAttribute('datetime'),expected);assert.equal(await time.getAttribute('title'),'Saved '+expected);
   const label=await visitor.evaluate(seconds=>'Saved '+new Intl.DateTimeFormat(undefined,{year:'numeric',month:'short',day:'numeric',hour:'2-digit',minute:'2-digit',timeZoneName:'short'}).format(new Date(seconds*1000)),stamps[index]);
   assert.equal(await time.innerText(),label);
  }
  const labels=await visitor.locator('#messages time').allTextContents();
  assert.notEqual(labels[0],labels[1],'Saved instants remain distinct across a repeated local clock hour.');
  assert.equal(await visitor.evaluate(()=>Intl.DateTimeFormat().resolvedOptions().timeZone),timezoneId);
  assert.doesNotMatch(await visitor.locator('#messages').innerText(),/PRIVATE|Invalid Date|invalid timestamp/);
  assert.equal(await rows.nth(2).locator('time').count(),0,'Invalid server timestamps are omitted without hiding the public message.');
  await visitor.getByText('Support: Public visitor timestamp reply',{exact:true}).waitFor();
  const poll=visitor.waitForResponse(r=>r.request().method()==='POST'&&r.request().postDataJSON()?.action==='visitor-history');
  await poll;assert.equal(await visitor.locator('#messages time').count(),2,'Polling does not duplicate message times.');
  assert.equal(await visitor.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  const before=JSON.parse(fixture('counts'));assert.equal(before.messages,4);
  visitor.once('dialog',dialog=>dialog.accept());
  const cleared=visitor.waitForResponse(response=>response.ok()&&response.request().postDataJSON()?.action==='visitor-cookie-clear');
  await visitor.getByRole('button',{name:'Start a different conversation',exact:true}).click();
  await cleared;
  await visitor.getByLabel('Topic',{exact:true}).waitFor({state:'visible'});
  assert.equal(await visitor.locator('#messages time').count(),0);assert.equal(await visitor.locator('#messages').innerText(),'');
  assert.equal(JSON.parse(fixture('counts')).messages,before.messages,'Rendering and replacing history do not send messages.');
 });
}

test('a delayed unavailable history poll cannot overwrite a reopened ticket status',
 {timeout:45000},t=>reopenedHistory(t,'poll'));

if (shard) {
    // Approximate hosted seconds from the SupportDesk TAP timings. The first
    // compatibility shard also runs the existing non-SupportDesk browser files.
    const weights = [
        [/^support visitor\/agent keyboard|: (validation|recovery|pending)$/, 21],
        [/^a browser notification failure|^saved visitor recovery|^scheduled quiet hours|^assigned-only browser alerts|^saved Support queue filters/, 16],
        [/^late reply |^uncertain support reply|: polling$/, 11],
        [/^fixture retries|^visitor message saved times|^recovering a conversation/, 9],
        [/^older support tickets|^rejected message drafts|^offline visitor reply|^polling preserves|^an unsent reply|^manager setup|^default assigned inbox|^ticket links|^stable ticket references|^choosing yourself|^saved visitor conversation topic|^replaced visitor conversation/, 6],
    ];
    const load = [55, 0, 0];
    const groups = [[], [], []];
    const scheduled = cases.map((args, index) => ({
        index, weight: /^an agent can pause foreground alerts/.test(args[0]) ? 17 : weights.find(([pattern]) => pattern.test(args[0]))?.[1] ?? 3,
    })).sort((a, b) => b.weight - a.weight || a.index - b.index);
    for (const { index, weight } of scheduled) {
        const next = load.indexOf(Math.min(...load));
        groups[next].push(index);
        load[next] += weight;
    }
    const selected = groups[Number(shard) - 1].sort((a, b) => a - b);
    assert.ok(selected.length > 0, 'SupportDesk shard selected no cases');
    console.log('SupportDesk shard %s/3: %d of %d cases', shard, selected.length, cases.length);
    for (const index of selected) nodeTest(...cases[index]);
}
