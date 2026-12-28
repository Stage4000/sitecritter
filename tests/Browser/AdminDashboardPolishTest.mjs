import { localUiResponse, snapshotUiAssets } from './screenshot-local-assets.mjs';
import { registerAdminActivityCases } from './admin-activity-cases.mjs';
import { registerAuditHistoryCases } from './admin-audit-history-cases.mjs';
import {test, before, after} from 'node:test';
import {spawnSync} from 'node:child_process';
import assert from 'node:assert/strict';
import {readFileSync, mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL, fileURLToPath} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const directory = process.env.ADMIN_DASHBOARD_HTML_DIR || process.env.STAFF_APPEARANCE_HTML_DIR;
assert.ok(directory, 'Generate the real-view screenshot fixtures first.');
const manifest = JSON.parse(readFileSync(resolve(directory, 'manifest.json'), 'utf8'));
const entry = manifest.entries.find(row => row.view === 'admin/dashboard' && row.role === 'admin');
assert.ok(entry, 'Include the real admin dashboard view.');
const html = readFileSync(resolve(directory, entry.file));
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
function overviewRoute(route, origin, path) {
    const url = new URL(route.request().url());
    if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
        return route.fulfill({body: bootstrap, contentType: 'text/css'});
    }
    assert.equal(url.origin, origin);
    if (url.pathname === path) return route.fulfill({body: html, contentType: 'text/html'});
    if (url.pathname.startsWith('/assets/')) {
        return route.fulfill({body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
            contentType: url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.webp') ? 'image/webp' : 'text/javascript'});
    }
    return route.abort();
}
let browser;
before(async () => { browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'}); });
after(async () => { await browser?.close(); });

registerAuditHistoryCases(() => browser);
registerAdminActivityCases(() => browser);


test('staff can page retained registrar holds with a keyboard at 320px',{timeout:20000},async t=>{
    const origin='https://registrar-hold-list.example.test';
    const context=await browser.newContext({viewport:{width:320,height:950},javaScriptEnabled:false});
    t.after(()=>context.close());
    const phpSource=`
        require "tests/bootstrap.php";
        require "tests/Unit/RegistrarIntentVisibilityTest.php";
        [$app,$pdo]=registrar_hold_queue_fixture();
        $before=$pdo->query("SELECT total_changes()")->fetchColumn();
        $response=registrar_hold_queue_request($app,json_decode($argv[1],true,32,JSON_THROW_ON_ERROR));
        test_assert_same($before,$pdo->query("SELECT total_changes()")->fetchColumn());
        echo json_encode($response,JSON_THROW_ON_ERROR);
    `;
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(request.method(),'GET');
        assert.equal(url.origin,origin);
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/'))return route.fulfill({
            body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),
            contentType:url.pathname.endsWith('.css')?'text/css':'image/webp'
        });
        assert.ok(['/admin/jobs','/admin/registrar-holds'].includes(url.pathname));
        const query=Object.fromEntries(url.searchParams);
        if(url.pathname==='/admin/registrar-holds')query.view='registrar-holds';
        const result=spawnSync(process.env.PHP_BINARY||'php',['-r',phpSource,JSON.stringify(query)],{encoding:'utf8'});
        assert.equal(result.status,0,result.stderr);
        assert.equal(result.stderr,'');
        const response=JSON.parse(result.stdout);
        const headers=Array.isArray(response.headers)?{}:response.headers;
        return route.fulfill({status:response.status,headers,contentType:'text/html',
            body:'<!doctype html><html lang="en"><meta name="viewport" content="width=device-width, initial-scale=1"><style>'+bootstrap+'</style><main>'+response.body+'</main></html>'});
    });
    const page=await context.newPage();page.setDefaultTimeout(5000);
    await page.goto(origin+'/admin/jobs');
    await page.getByRole('link',{name:'Registrar holds',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Registrar holds',exact:true}).waitFor();
    const rows=page.getByRole('list',{name:'Unresolved registrar holds'}).getByRole('listitem');
    assert.equal(await rows.count(),12);
    assert.match(await rows.first().innerText(),/Hold #15.*Could not verify/s);
    assert.equal(await rows.first().getByRole('link').count(),0);
    assert.doesNotMatch(await page.content(),/hold-15\.example\.test|raw-fixture-provider-body/);
    assert.equal(await page.getByRole('link',{name:'Inspect job #13',exact:true}).getAttribute('href'),'/admin/jobs/13');
    const older=page.getByRole('link',{name:'Older holds',exact:true});
    assert.ok((await older.boundingBox()).height>=44);
    await older.press('Enter');
    await page.waitForURL(u=>u.searchParams.get('before')==='3');
    assert.equal(await rows.count(),2);
    assert.match(await rows.last().innerText(),/Hold #1\b/);
    await page.getByRole('link',{name:'Newest holds',exact:true}).press('Enter');
    await page.waitForURL(u=>!u.searchParams.has('before'));
    assert.equal(await rows.count(),12);
    const holdNumber=page.getByRole('searchbox',{name:'Hold number',exact:true});
    await holdNumber.waitFor({timeout:5000});
    await holdNumber.fill('#1');
    await holdNumber.press('Enter');
    await page.waitForURL(u=>u.searchParams.get('hold')==='#1');
    assert.equal(await rows.count(),1);
    assert.match(await rows.first().innerText(),/Hold #1\b/);
    assert.equal(await page.getByRole('link',{name:'Inspect job #1',exact:true}).getAttribute('href'),'/admin/jobs/1');
    assert.equal(await page.getByRole('link',{name:'Older holds',exact:true}).count(),0);
    await holdNumber.fill('15');
    await holdNumber.press('Enter');
    await page.waitForURL(u=>u.searchParams.get('hold')==='15');
    assert.equal(await rows.count(),1);
    assert.match(await rows.first().innerText(),/Hold #15.*Could not verify/s);
    assert.equal(await rows.first().getByRole('link').count(),0);
    assert.doesNotMatch(await page.content(),/hold-15\.example\.test|raw-fixture-provider-body/);
    await holdNumber.fill('12');
    await holdNumber.press('Enter');
    await page.waitForURL(u=>u.searchParams.get('hold')==='12');
    assert.equal(await rows.count(),0);
    assert.match(await page.locator('main').innerText(),/No unresolved hold matches #12/);
    await page.goto(origin+'/admin/registrar-holds?hold=broken');
    await page.getByRole('alert').waitFor();
    assert.equal(await rows.count(),0);
    await page.getByRole('link',{name:'Clear hold lookup',exact:true}).press('Enter');
    await page.waitForURL(origin+'/admin/registrar-holds');
    assert.equal(await rows.count(),12);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for (const width of [390, 1440]) for (const theme of ['light', 'dark']) {
    test(`admin overview keeps readable metrics and native maintenance disclosure at ${width}px ${theme}`, {timeout: 20000}, async t => {
        const javascript = width === 1440;
        const context = await browser.newContext({viewport: {width, height: 1000}, javaScriptEnabled: javascript, colorScheme: theme});
        t.after(() => context.close());
        if (javascript) await context.addInitScript(value => localStorage.setItem('sitecritter:appearance', value), theme);
        await context.route('**/*', route => {
            assert.equal(route.request().method(), 'GET', 'The overview test must never submit operational work.');
            return overviewRoute(route, 'https://admin-polish.example.test', '/');
        });
        const page = await context.newPage();
        page.setDefaultTimeout(5000);
        await page.goto('https://admin-polish.example.test/');
        const queues = page.locator('.admin-launch-queues a');
        assert.deepEqual(await queues.evaluateAll(links => links.map(link => [
            link.getAttribute('href'), link.querySelector('strong').textContent, link.getBoundingClientRect().height >= 44,
        ])), [
            ['/admin/services?launch_stage=failed', '1', true],
            ['/admin/services?launch_stage=verification', '2', true],
            ['/admin/services?launch_stage=preparing', '1', true],
            ['/admin/services?launch_stage=payment', '1', true],
        ]);
        if (width === 1440) assert.ok(await page.locator('.admin-launch img').evaluate(image => image.naturalWidth > 0));
        const jumps = page.getByRole('navigation', {name:'Jump to dashboard section'});
        await jumps.getByRole('link', {name:'Jobs', exact:true}).press('Enter');
        await page.waitForURL('**/#admin-recent-jobs');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'admin-recent-jobs');
        const metrics = page.locator('.site-admin-metrics > a');
        assert.equal(await metrics.count(), 4);
        const minimum = width === 1440 ? 220 : 150;
        const cardWidths = await metrics.evaluateAll(elements => elements.map(element => element.getBoundingClientRect().width));
        assert.ok(cardWidths.every(value => value >= minimum), 'Summary cards must not collapse into narrow label strips: ' + JSON.stringify(cardWidths));
        assert.deepEqual(await metrics.evaluateAll(elements => elements.map(element => element.getAttribute('href'))),
            ['/admin/customers', '/admin/services', '/admin/jobs', '/admin/alerts?state=open']);
        assert.match(await metrics.last().innerText(),/Open operator alerts[\s\S]*Review open alerts/);
        await metrics.first().focus();
        for (let index = 0; index < 4; index++) {
            assert.equal(await metrics.nth(index).evaluate(element => element === document.activeElement), true);
            if (index < 3) await page.keyboard.press('Tab');
        }
        const positions = await page.evaluate(() => ({
            alerts: document.querySelector('#admin-operator-alerts').getBoundingClientRect().top,
            jobs: document.querySelector('#admin-jobs-title').getBoundingClientRect().top,
            details: document.querySelector('.site-admin-secondary-metrics').getBoundingClientRect().top,
            automation: document.querySelector('.site-admin-automation').getBoundingClientRect().top,
        }));
        assert.ok(positions.alerts < positions.details && positions.jobs < positions.details && positions.details < positions.automation,
            'Recorded alerts and recent work must precede secondary counts and maintenance controls.');
        const advanced = page.locator('details.site-admin-automation');
        assert.equal(await advanced.evaluate(element => element.open), false);
        assert.equal(await advanced.locator('form').count(), 7);
        assert.equal(await advanced.locator('form:visible').count(), 0);
        const summary = advanced.locator(':scope > summary');
        await summary.focus();
        await summary.press('Enter');
        assert.equal(await advanced.evaluate(element => element.open), true);
        assert.equal(await advanced.locator('form:visible').count(), 7);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await summary.press('Enter');
        assert.equal(await advanced.evaluate(element => element.open), false);
        if (process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR) {
            mkdirSync(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR, {recursive: true});
            await page.evaluate(async enabled => {
                scrollTo(0, 0);
                if (enabled) await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            }, javascript);
            await page.screenshot({path: resolve(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR, `admin-overview-${width}-${theme}.png`)});
        }
    });
}


for (const width of [320, 390, 768, 1280]) {
    test(`staff finds held website setups by stage and exact service at ${width}px`, {timeout: 15000}, async t => {
        const origin = 'https://launch-admin.example.test';
        const context = await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false});
        t.after(() => context.close());
        const phpSource = `
            require "tests/bootstrap.php";
            require "tests/Unit/AdminServiceSearchTest.php";
            [$app] = admin_services_search_fixture();
            admin_services_launch_seed($app);
            $_SESSION = [];
            $response = admin_services_search_request($app, json_decode($argv[1], true, 32, JSON_THROW_ON_ERROR));
            echo json_encode([
                'status'=>admin_services_search_result($response, 'status'),
                'html'=>admin_services_search_result($response, 'body'),
            ], JSON_THROW_ON_ERROR);
        `;
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            assert.equal(request.method(), 'GET');
            if (url.pathname !== '/admin/services') return overviewRoute(route, origin, '/admin');
            assert.equal(url.origin, origin);
            const result = spawnSync(process.env.PHP_BINARY || 'php', ['-r',phpSource,JSON.stringify(Object.fromEntries(url.searchParams))], {encoding:'utf8'});
            assert.equal(result.status,0,result.stderr);
            assert.equal(result.stderr,'');
            const response = JSON.parse(result.stdout);
            return route.fulfill({status:response.status, contentType:'text/html',
                body:'<!doctype html><html lang="en"><meta name="viewport" content="width=device-width, initial-scale=1"><style>' + bootstrap + '</style><main>' + response.html + '</main></html>'});
        });
        const page = await context.newPage();
        await page.goto(origin + '/admin');
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        const rows = await page.locator('.admin-launch-queues a').evaluateAll(links =>
            new Set(links.map(link => link.getBoundingClientRect().y)).size);
        assert.equal(rows, width < 768 ? 4 : width === 768 ? 2 : 1);
        const verify = page.getByRole('link', {name:'Awaiting verification 2', exact:true});
        await Promise.all([page.waitForURL(origin + '/admin/services?launch_stage=verification'), verify.press('Enter')]);
        const stage = page.getByLabel('Website launch stage');
        const search = page.getByRole('searchbox');
        const submit = page.getByRole('button',{name:'Search',exact:true});
        const details = page.getByRole('link',{name:'View details',exact:true});
        assert.equal(await stage.inputValue(), 'verification');
        assert.deepEqual(await details.evaluateAll(links=>links.map(link=>link.getAttribute('href'))),['/admin/services/42','/admin/services/40']);
        await page.goto(origin + '/admin/services');
        assert.equal(await details.count(),9);
        await stage.selectOption('verification');
        await search.fill('Alpha');
        await Promise.all([page.waitForURL(url=>url.searchParams.get('launch_stage')==='verification'&&url.searchParams.get('q')==='Alpha'),submit.press('Enter')]);
        assert.equal(await stage.inputValue(),'verification');
        assert.equal(await search.inputValue(),'Alpha');
        assert.deepEqual(await details.evaluateAll(links=>links.map(link=>link.getAttribute('href'))),['/admin/services/40']);
        assert.match(await page.getByRole('status').innerText(),/1 matching service/);
        assert.match(await page.locator('#website-launch-stage-help').innerText(),/does not check whether a site is live/);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        const reset = page.getByRole('link',{name:'Clear search'});
        await Promise.all([page.waitForURL(origin+'/admin/services'),reset.press('Enter')]);
        assert.equal(await stage.inputValue(),'');
        assert.equal(await details.count(),9);
        const billing = page.getByLabel('Billing status', {exact:true});
        await billing.selectOption('overdue');
        await Promise.all([page.waitForURL(url => url.searchParams.get('billing_status') === 'overdue'), submit.press('Enter')]);
        assert.equal(await billing.inputValue(), 'overdue');
        assert.deepEqual(await details.evaluateAll(links => links.map(link => link.pathname)), ['/admin/services/112']);
        const table = page.getByRole('table', {name:'Services table'});
        const row = table.getByRole('row').last();
        assert.equal(await row.getByRole('link', {name:'Beta Shop'}).getAttribute('href'), '/admin/customers/2');
        assert.equal(await row.getByText('Overdue', {exact:true}).isVisible(), true);
        for (const scale of [100, 200]) {
            await page.evaluate(value => document.documentElement.style.setProperty('font-size', value + '%', 'important'), scale);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            assert.equal(await row.evaluate(element => [...element.querySelectorAll('th,td,a')].every(cell => {
                const rect = cell.getBoundingClientRect();
                return rect.left >= 0 && rect.right <= innerWidth + 1 && cell.scrollWidth <= cell.clientWidth + 1;
            })), true, 'every service field is readable without a horizontal scroll');
        }
        await stage.selectOption('verification');
        await Promise.all([page.waitForURL(url => url.searchParams.get('launch_stage') === 'verification'), submit.press('Enter')]);
        assert.equal(await billing.inputValue(), 'overdue');
        assert.equal(await details.count(), 0);
        await page.getByText(/No matching services/).waitFor();
        await Promise.all([page.waitForURL(origin+'/admin/services'), reset.press('Enter')]);
        assert.equal(await billing.inputValue(), '');
        assert.equal(await details.count(), 9);
    });
}


for (const width of [390, 1280]) {
    test(`admin finds an older failed job by its reference at ${width}px without JavaScript`, {timeout: 15000}, async t => {
        const origin = 'https://jobs-admin.example.test';
        const context = await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false});
        t.after(() => context.close());
        const phpSource = `
            require "tests/bootstrap.php";
            require "tests/Unit/AdminJobDetailViewTest.php";
            $fixture = adminJobsReviewFixture();
            adminMaintenanceSweepFixture($fixture);
            $fixture->pdo->exec('PRAGMA query_only=ON');
            [$status, , $html] = $fixture->dispatch('GET','/admin/jobs',query:json_decode($argv[1], true, 32, JSON_THROW_ON_ERROR));
            echo json_encode(['status'=>$status,'html'=>$html], JSON_THROW_ON_ERROR);
        `;
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            assert.equal(request.method(), 'GET');
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({body:bootstrap,contentType:'text/css'});
            }
            assert.equal(url.origin,origin);
            if (url.pathname === '/favicon.ico') return route.fulfill({status:204});
            if (url.pathname.startsWith('/assets/')) {
                return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),
                    contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript'});
            }
            assert.equal(url.pathname,'/admin/jobs');
            const result=spawnSync(process.env.PHP_BINARY||'php',['-r',phpSource,JSON.stringify(Object.fromEntries(url.searchParams))],{encoding:'utf8'});
            assert.equal(result.status,0,result.stderr);
            assert.equal(result.stderr,'');
            const content=JSON.parse(result.stdout);
            return route.fulfill({status:content.status,contentType:'text/html',body:content.html});
        });
        const page=await context.newPage();
        await page.goto(origin+'/admin/jobs');
        const exact=page.getByRole('link',{name:'Job #1',exact:true});
        assert.equal(await exact.count(),0);
        const maintenance=page.getByText('Scheduled maintenance',{exact:true});
        const scheduled=page.getByRole('link',{name:'Inspect sweep #2',exact:true});
        assert.equal(await scheduled.isVisible(),false);
        await maintenance.press('Enter');
        assert.equal(await scheduled.getAttribute('href'),'/admin/jobs/2');
        await scheduled.focus();
        assert.equal(await scheduled.evaluate(el=>el===document.activeElement),true);
        assert.equal(await page.getByRole('link',{name:'Inspect sweep #59',exact:true}).count(),0);
        assert.match(await page.getByText('These are the last saved scheduled jobs.',{exact:false}).innerText(),/do not confirm the scheduler is running/);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        const field=page.getByLabel('Job number',{exact:true});
        const status=page.getByLabel('Status',{exact:true});
        await status.selectOption('failed');
        await field.fill('#1');
        await page.keyboard.press('Tab');
        assert.equal(await status.evaluate(el=>el===document.activeElement),true);
        await page.keyboard.press('Tab');
        const submit=page.getByRole('button',{name:'Find jobs',exact:true});
        assert.equal(await submit.evaluate(el=>el===document.activeElement),true);
        await Promise.all([
            page.waitForURL(url=>url.searchParams.get('job')==='#1'&&url.searchParams.get('job_status')==='failed'),
            page.keyboard.press('Enter'),
        ]);
        assert.equal(await exact.getAttribute('href'),'/admin/jobs/1');
        assert.equal(await page.getByRole('row').count(),2);
        assert.equal(await status.inputValue(),'failed');
        assert.equal(await page.getByText('PRIVATE_LEGACY_JOB_ERROR').count(),0);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        const clear=page.getByRole('link',{name:'Clear filters',exact:true});
        assert.equal(await clear.getAttribute('href'),'/admin/jobs');
        await clear.click();
        await page.waitForURL(origin+'/admin/jobs');
        await page.getByRole('row').nth(50).waitFor({state:'attached'});
        assert.equal(await exact.count(),0);
        assert.equal(await page.getByRole('row').count(),51);
    });
}

function staffDirectoryMarkup(data) {
    const source = 'require "tests/bootstrap.php"; $data=json_decode((string) getenv("STAFF_DIRECTORY_FIXTURE"),true,32,JSON_THROW_ON_ERROR); extract($data,EXTR_SKIP); require "views/admin/staff.php";';
    const rendered = spawnSync(process.env.PHP_BINARY || 'php', ['-r',source], {
        cwd:fileURLToPath(new URL('../..',import.meta.url)), encoding:'utf8',
        env:{...process.env,STAFF_DIRECTORY_FIXTURE:JSON.stringify(data)},
    });
    assert.equal(rendered.status,0,rendered.stderr);
    assert.equal(rendered.stderr,'');
    return rendered.stdout;
}

async function staffDirectoryPage(t,data,{width,theme,textScale=1}={}) {
    const markup = staffDirectoryMarkup(data);
    const html = `<!doctype html><html data-bs-theme="${theme}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"><link rel="stylesheet" href="/assets/panel-product.css"><style>html{font-size:${textScale * 100}%}</style></head><body class="site-product-panel"><main id="sitecritter-app-main">${markup}</main></body></html>`;
    const context = await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false,colorScheme:theme});
    t.after(()=>context.close());
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(request.method(),'GET');
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,'https://staff-directory.example.test');
        if(url.pathname==='/assets/app.css'||url.pathname==='/assets/panel-product.css'||url.pathname==='/assets/staff-directory.css')
            return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        if(url.pathname==='/assets/scenes/sitecritter-workshop-red-v2-512.webp')
            return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        assert.equal(url.pathname,'/admin/staff');
        return route.fulfill({contentType:'text/html',body:html});
    });
    const page=await context.newPage();
    await page.goto('https://staff-directory.example.test/admin/staff');
    return page;
}

test('staff directory keeps roles, status and paging readable from phone to desktop', {timeout:20000}, async t=>{
    const data={after:7,next:9,unavailable:false,staff:[
        {id:8,name:'Owner <script>',email:'owner.with.a.long.address@example.invalid',staff_role:'Original owner',is_active:1},
        {id:9,name:'Backup operator',email:'backup@example.invalid',staff_role:'Administrator',is_active:0},
    ]};
    for(const options of [{width:320,theme:'dark'},{width:320,theme:'dark',textScale:2},{width:768,theme:'light'},{width:1200,theme:'dark'}]){
        const page=await staffDirectoryPage(t,data,options);
        const people=page.getByRole('list',{name:'Administrator accounts on this page'}).getByRole('listitem');
        assert.equal(await people.count(),2);
        assert.match(await people.first().innerText(),/Original owner/);
        assert.match(await people.last().innerText(),/Inactive/);
        assert.equal(await page.locator('script').count(),0);
        assert.equal(await page.getByRole('link',{name:'First page'}).getAttribute('href'),'/admin/staff');
        const next=page.getByRole('link',{name:'Next page'});
        assert.equal(await next.getAttribute('href'),'/admin/staff?after=9');
        await next.focus();
        assert.equal(await next.evaluate(el=>el===document.activeElement),true);
        assert.ok((await next.boundingBox()).height>=44);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        if(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR && !options.textScale){
            mkdirSync(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR,{recursive:true});
            await page.screenshot({path:resolve(process.env.ADMIN_DASHBOARD_SCREENSHOT_DIR,`staff-directory-${options.width}-${options.theme}.png`),fullPage:true});
        }
        await page.context().close();
    }
});

test('staff directory gives a safe next step when empty or unavailable', {timeout:10000}, async t=>{
    const empty=await staffDirectoryPage(t,{after:9,next:null,unavailable:false,staff:[]},{width:320,theme:'light'});
    assert.equal(await empty.getByRole('heading',{name:'No administrator accounts on this page'}).isVisible(),true);
    assert.equal(await empty.getByRole('link',{name:'Return to first page'}).getAttribute('href'),'/admin/staff');
    assert.equal(await empty.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    await empty.context().close();
    const unavailable=await staffDirectoryPage(t,{after:0,next:null,unavailable:true,staff:[]},{width:320,theme:'dark'});
    assert.equal(await unavailable.getByRole('alert').getByRole('heading',{name:'Staff directory unavailable'}).isVisible(),true);
    assert.match(await unavailable.getByRole('alert').innerText(),/No account was changed/);
    assert.equal(await unavailable.getByRole('link',{name:'Try again'}).getAttribute('href'),'/admin/staff');
    assert.equal(await unavailable.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for(const theme of ['light','dark'])test('registrar hold lookup preserves the invalid reference at enlarged text '+theme,async t=>{
    const origin='https://registrar-hold-geometry.example.test';
    const context=await browser.newContext({viewport:{width:320,height:950},javaScriptEnabled:false,colorScheme:theme});
    t.after(()=>context.close());
    const entry=manifest.entries.find(row=>row.view==='admin/registrar-holds'&&row.role==='admin');
    const shell=readFileSync(resolve(directory,entry.file),'utf8');
    const start=shell.indexOf('<div class="container py-4 site-admin site-exception-queue">');
    const end=shell.indexOf('</main>',start);
    assert.ok(start>0&&end>start);
    const phpSource='require "tests/bootstrap.php"; require "tests/Unit/RegistrarIntentVisibilityTest.php"; [$app,$pdo]=registrar_hold_queue_fixture(); $before=$pdo->query("SELECT total_changes()")->fetchColumn(); $response=registrar_hold_queue_request($app,json_decode($argv[1],true,32,JSON_THROW_ON_ERROR)); test_assert_same($before,$pdo->query("SELECT total_changes()")->fetchColumn()); echo json_encode($response,JSON_THROW_ON_ERROR);';
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(request.method(),'GET');
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({body:bootstrap,contentType:'text/css'});
        assert.equal(url.origin,origin);
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/'))return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'application/javascript':'image/webp'});
        assert.equal(url.pathname,'/admin/registrar-holds');
        const result=spawnSync(process.env.PHP_BINARY||'php',['-r',phpSource,JSON.stringify({...Object.fromEntries(url.searchParams),view:'registrar-holds'})],{encoding:'utf8'});
        assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');const response=JSON.parse(result.stdout);
        return route.fulfill({status:response.status,contentType:'text/html',body:shell.slice(0,start)+response.body+shell.slice(end)});
    });
    const page=await context.newPage();
    const field=page.getByRole('searchbox',{name:'Hold number',exact:true});
    const clear=page.getByRole('link',{name:'Clear hold lookup',exact:true});
    const find=page.getByRole('button',{name:'Find hold',exact:true});
    const rows=page.getByRole('list',{name:'Unresolved registrar holds'}).getByRole('listitem');
    await page.goto(origin+'/admin/registrar-holds?hold=broken');
    assert.equal(await field.inputValue(),'broken');
    assert.equal(await field.getAttribute('aria-invalid'),'true');
    assert.ok(await page.getByRole('alert').filter({hasText:/Enter one valid hold number/i}).isVisible());
    assert.equal(await rows.count(),0);
    for(const [width,scale] of [[320,100],[390,100],[768,100],[1440,100],[320,200],[390,200],[768,200],[1440,200]]){
        await page.setViewportSize({width,height:950});
        await page.evaluate(scale=>{document.documentElement.style.fontSize=scale+'%'},scale);
        const geometry=await field.evaluate(input=>{
            const canvas=document.createElement('canvas').getContext('2d');
            canvas.font=getComputedStyle(input).font;
            const label=input.labels[0];
            const clear=input.form.querySelector('a');
            const button=input.form.querySelector('button');
            return {width:input.clientWidth,text:canvas.measureText(input.value).width,scroll:input.scrollWidth,
                labelY:label.getBoundingClientRect().y,clearY:clear.getBoundingClientRect().y,
                buttonY:button.getBoundingClientRect().y,clearBottom:clear.getBoundingClientRect().bottom,buttonBottom:button.getBoundingClientRect().bottom,over:document.documentElement.scrollWidth>innerWidth};
        });
        assert.ok(geometry.width>=geometry.text,'The retained invalid reference must remain readable: '+JSON.stringify(geometry));
        assert.ok(geometry.scroll<=geometry.width+1,'The input must not hide part of the saved reference');
        assert.equal(geometry.over,false);
        assert.ok((await find.boundingBox()).height>=44);
        assert.ok((await clear.boundingBox()).height>=44);
        if(width>=768&&scale===100||width===1440&&scale===200)assert.ok(Math.abs(geometry.clearBottom-geometry.buttonBottom)<3,'Wide actions should remain on one row: '+JSON.stringify(geometry));
        if(width===768&&scale===200)assert.ok(geometry.clearY>geometry.buttonY,'Clear wraps rather than compressing the reference');
    }
    await page.setViewportSize({width:768,height:950});
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    await field.fill('#15');
    await field.press('Enter');
    await page.waitForURL(url=>url.searchParams.get('hold')==='#15');
    assert.equal(await rows.count(),1);
    assert.match(await rows.first().innerText(),/Hold #15.*Could not verify/s);
    assert.equal(await rows.first().getByRole('link').count(),0);
    assert.doesNotMatch(await page.locator('.site-exception-queue').innerText(),/hold-15\.example\.test|raw-fixture-provider-body/);
    await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    await clear.press('Enter');
    await page.waitForURL(origin+'/admin/registrar-holds');
    assert.equal(await rows.count(),12);
    assert.equal(await field.inputValue(),'');
    assert.equal(await page.getByRole('link',{name:'Inspect job #13',exact:true}).getAttribute('href'),'/admin/jobs/13');
});

// Use the real private route and a fresh query-only database for each request.
function renderStaffDirectory(query, actor = 4) {
    const source = String.raw`
        require 'tests/bootstrap.php';
        require 'tests/Support/SiteConnectionFixture.php';
        $fixture = new Tests\Support\SiteConnectionFixture();
        $fixture->actor = (int) $argv[2];
        $fixture->pdo->exec("CREATE TABLE platform_owner(singleton INTEGER,user_id INTEGER);
            INSERT INTO platform_owner VALUES(1,4);
            CREATE TABLE platform_super_admin_grants(user_id INTEGER);
            INSERT INTO platform_super_admin_grants VALUES(6);
            UPDATE users SET name='Original operator',email='operator@example.invalid' WHERE id=4;
            INSERT INTO users VALUES(6,NULL,'Backup operator','backup@example.invalid',0),(7,NULL,'Office administrator','office@example.invalid',1);
            INSERT INTO user_roles VALUES(6,2),(7,2);
            PRAGMA query_only=ON");
        parse_str($argv[1], $query);
        $before = $fixture->pdo->query('SELECT total_changes()')->fetchColumn();
        [$status,$headers,$body] = $fixture->dispatch('GET','/admin/staff',query:$query);
        test_assert_same($before,$fixture->pdo->query('SELECT total_changes()')->fetchColumn());
        echo json_encode(compact('status','headers','body'), JSON_THROW_ON_ERROR);
    `;
    const response = spawnSync(process.env.PHP_BINARY || 'php', ['-r', source, query, String(actor)],
        {cwd: fileURLToPath(new URL('../..', import.meta.url)), encoding: 'utf8'});
    assert.equal(response.status, 0, response.stderr);
    assert.equal(response.stderr, '');
    return JSON.parse(response.stdout);
}

for (const theme of ['light', 'dark']) {
    test('Private staff directory keeps complete ordinary words at constrained content widths, ' + theme, async t => {
        const origin = 'https://staff-directory.example.invalid';
        const assets = snapshotUiAssets(fileURLToPath(new URL('../..', import.meta.url)));
        const responses = new Map();
        for (const [width, scale] of [[320, 2], [390, 2], [768, 2], [1024, 2], [320, 1], [390, 1], [1440, 1]]) {
            const context = await browser.newContext({viewport: {width, height: 950}, javaScriptEnabled: false,
                colorScheme: theme, serviceWorkers: 'block'});
            const unexpected = [];
            t.after(async () => { await context.close(); assert.deepEqual(unexpected, []); });
            await context.route('**/*', route => {
                const request = route.request(), url = new URL(request.url());
                if (request.method() === 'GET') {
                    if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')
                        return route.fulfill({contentType: 'text/css', body: bootstrap});
                    if (url.origin === origin && url.pathname === '/favicon.ico') return route.fulfill({status: 204});
                    if (url.origin === origin && url.pathname === '/admin/staff') {
                        if (!responses.has(url.search)) responses.set(url.search, renderStaffDirectory(url.search.slice(1)));
                        const {status,headers,body} = responses.get(url.search);
                        assert.equal(status, 200);
                        assert.equal(headers['Cache-Control'], 'private, no-store, max-age=0');
                        return route.fulfill({status,headers,body});
                    }
                    const asset = localUiResponse(assets, origin, url, request.resourceType());
                    if (asset && url.pathname === '/assets/app.css') {
                        return route.fulfill({...asset, body: Buffer.concat([asset.body,
                            Buffer.from('\nhtml{font-size:' + scale * 100 + '%!important}')])});
                    }
                    if (asset) return route.fulfill(asset);
                }
                unexpected.push([request.method(), url.href]);
                return route.abort();
            });
            const page = await context.newPage();
            for (const query of ['', '?after=7']) {
                await page.goto(origin + '/admin/staff' + query);
                const directory = page.locator('.site-staff-directory');
                const issues = await directory.evaluate(root => {
                    const issues = [];
                    for (const element of root.querySelectorAll('h1,h2,h3,.site-staff-status,.site-staff-facts dt,.site-staff-facts dd,.btn')) {
                        if (!element.getClientRects().length) continue;
                        const edge = (element.closest('.site-staff-hero,.site-staff-heading,.site-staff-person,.site-staff-state,.site-staff-pages') || root).getBoundingClientRect();
                        const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
                        let node;
                        while ((node = walker.nextNode())) {
                            for (const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)) {
                                const range = document.createRange();
                                range.setStart(node, match.index);
                                range.setEnd(node, match.index + match[0].length);
                                const rects = [...range.getClientRects()].filter(rect => rect.width && rect.height);
                                if (new Set(rects.map(rect => Math.round(rect.y))).size > 1
                                    || rects.some(rect => rect.left < edge.left - 1 || rect.right > edge.right + 1))
                                    issues.push(match[0]);
                            }
                        }
                    }
                    if (document.documentElement.scrollWidth > innerWidth) issues.push('document overflow');
                    return issues;
                });
                assert.deepEqual(issues, [], width + 'px / ' + scale + ' / ' + query);
                if (scale === 2) assert.ok(await page.getByRole('heading', {name: 'Staff directory'}).evaluate(el => parseFloat(getComputedStyle(el).fontSize) >= 52));
                const people = page.locator('.site-staff-person');
                assert.equal(await people.count(), query ? 0 : 3);
                if (!query) {
                    for (const [index, expected] of [[0, ['Original operator','operator@example.invalid','Active','Original owner','#4']], [1, ['Backup operator','backup@example.invalid','Inactive','Super admin','#6']], [2, ['Office administrator','office@example.invalid','Active','Administrator','#7']]]) {
                        const person = people.nth(index);
                        assert.deepEqual(await person.locator('h3,.site-staff-email,.site-staff-status,.site-staff-facts dd').allTextContents(), expected);
                    }
                    assert.equal(await directory.getByText('foreign@example.invalid', {exact: true}).count(), 0);
                    assert.equal(await directory.getByRole('link', {name: 'Customer organizations'}).getAttribute('href'), '/admin/customers');
                } else {
                    assert.ok(await page.getByRole('heading', {name: 'No administrator accounts on this page'}).isVisible());
                    const first = page.getByRole('link', {name: 'Return to first page'});
                    await first.focus();
                    assert.ok(await first.evaluate(el => document.activeElement === el && el.getBoundingClientRect().height >= 44));
                    await Promise.all([page.waitForURL(origin + '/admin/staff'), first.press('Enter')]);
                    assert.equal(await people.count(), 3);
                }
            }
            await context.close();
        }
        const denied = renderStaffDirectory('', 2);
        assert.equal(denied.status, 403);
        assert.equal(denied.headers['Cache-Control'], 'private, no-store, max-age=0');
        assert.equal(denied.body, 'This admin page is not available to your account.');
        assert.ok(!denied.body.includes('operator@example.invalid'));
    });
}
