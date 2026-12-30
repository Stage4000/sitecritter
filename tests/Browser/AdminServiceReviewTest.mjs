import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {after, before, test} from 'node:test';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright-core');
const origin = 'https://review.example.invalid';
const root = fileURLToPath(new URL('../../', import.meta.url));
const assets = snapshotUiAssets(root);
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const documents = new Map();
let browser;
before(async () => { browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'}); });
after(async () => { await browser?.close(); });

// Exercise real GET handlers, authorization and layouts against query-only SQLite.
// Neither application documents nor assets can fall through to the network.
function documentFor(url, paged, resolved, offsiteMode = null, history = false, recordLists = false) {
    const key = [history, recordLists, paged, resolved, offsiteMode, url.pathname, url.search].join('|');
    if (!documents.has(key)) {
        const source = url.pathname === '/admin/mail/failed-mailboxes' ? `
            require 'tests/bootstrap.php';
            require 'tests/Support/AdminFailedMailboxesFixture.php';
            $_SESSION = [];
            [$app] = admin_failed_mailboxes_fixture('admin');
            admin_failed_mailbox_search_seed($app);
            $app->db()->pdo()->exec('PRAGMA query_only=ON');
            parse_str($argv[2], $query);
            $response = admin_failed_mailboxes_request($app, $query);
            $status = admin_failed_mailboxes_value($response, 'status');
            $headers = admin_failed_mailboxes_value($response, 'headers');
            $body = '<!doctype html><html lang="en" data-bs-theme="dark"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"><link rel="stylesheet" href="/assets/app.css"></head><body>'
                . admin_failed_mailboxes_value($response, 'body') . '</body></html>';
            echo json_encode(compact('status', 'headers', 'body'), JSON_THROW_ON_ERROR);
        ` : `
            require 'tests/bootstrap.php';
            require 'tests/Support/AdminServiceReviewFixture.php';
            $fixture = admin_service_review_fixture($argv[3] === 'true', $argv[4] === 'true', $argv[5] === 'true', $argv[6] === 'true');
            parse_str($argv[2], $query);
            [$status, $headers, $body] = $fixture->dispatch('GET', $argv[1], query: $query);
            echo json_encode(compact('status', 'headers', 'body'), JSON_THROW_ON_ERROR);
        `;
        const args = offsiteMode && url.pathname === '/admin/services/11'
            ? ['tests/Browser/OffsiteReviewGeometryFixture.php', offsiteMode]
            : ['-r', source, url.pathname, url.search.slice(1), String(paged), String(resolved), String(history), String(recordLists)];
        const result = spawnSync(process.env.PHP_BINARY || 'php', args,
            {cwd: root, encoding: 'utf8'});
        assert.equal(result.status, 0, result.stderr);
        assert.equal(result.stderr, '');
        const doc = JSON.parse(result.stdout);
        assert.match(doc.headers['Cache-Control'], /private, no-store/);
        assert.doesNotMatch(doc.body, /PRIVATE_WORKER_DETAIL/);
        documents.set(key, doc);
    }
    return documents.get(key);
}

async function session(t, {width = 390, scripts = true, scale = 1, theme = 'dark', paged = false, forced = false, offsiteMode = null, history = false, recordLists = false} = {}) {
    const context = await browser.newContext({
        viewport: {width, height: 900}, javaScriptEnabled: scripts, colorScheme: theme,
        reducedMotion: 'reduce', forcedColors: forced ? 'active' : 'none', serviceWorkers: 'block',
    });
    const unexpected = [];
    let resolved = false;
    t.after(async () => { await context.close(); assert.deepEqual(unexpected, []); });
    await context.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (request.method() === 'GET') {
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType: 'text/css', body: bootstrap});
            }
            if (url.origin === origin && url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            if (url.origin === origin && (url.pathname === '/admin/mail/failed-mailboxes' || /^\/admin\/(services|customers)(?:\/[1-9]\d*)?$/.test(url.pathname))) {
                const {status, headers, body} = documentFor(url, paged, resolved, offsiteMode, history, recordLists);
                return route.fulfill({status, headers: {'content-type': 'text/html', ...headers}, body});
            }
            const asset = localUiResponse(assets, origin, url, request.resourceType());
            if (asset && url.pathname === '/assets/app.css') {
                return route.fulfill({...asset, body: Buffer.concat([asset.body, Buffer.from(
                    '\nhtml{font-size:' + scale * 100 + '%!important}')])});
            }
            if (asset) return route.fulfill(asset);
        }
        unexpected.push([request.method(), url.href]);
        return route.abort();
    });
    const page = await context.newPage();
    page.setDefaultTimeout(6000);
    page.on('pageerror', e => unexpected.push(e.message));
    return {page, resolveService() { resolved = true; }};
}

async function follow(page, target, path) {
    await target.focus();
    assert.ok(await target.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44));
    await Promise.all([page.waitForURL(origin + path), target.press('Enter')]);
}

test('Review setup and return to the same filtered service on a later page', async t => {
    const {page} = await session(t, {paged: true});
    await page.goto(origin + '/admin/services');
    await page.getByRole('searchbox').fill('Fox & Finch');
    await page.getByLabel('Website launch stage').selectOption('failed');
    await page.getByLabel('Billing status').selectOption('paid');
    await page.getByRole('button', {name: 'Search', exact: true}).press('Enter');
    const target = '/admin/services?q=Fox%20%26%20Finch&launch_stage=failed&billing_status=paid&before=16';
    await follow(page, page.getByRole('link', {name: 'Older results', exact: true}), target);
    // Only submitted filters should be restored.
    await page.getByRole('searchbox').fill('unsaved');
    await follow(page, page.getByRole('link', {name: 'Review setup'}), '/admin/services/11#provisioning-steps');
    await page.locator('#provisioning-steps:focus').waitFor();
    assert.match(await page.locator('.service-setup-context').innerText(), /Alder Workshop/);
    const back = page.locator('.service-setup-context [data-service-back]');
    assert.equal(await back.innerText(), 'Back to results');
    await follow(page, back, target + '#service-setup-11');
    await page.locator('#service-setup-11:focus').waitFor();
    assert.equal(await page.getByRole('searchbox').inputValue(), 'Fox & Finch');
    assert.equal(await page.getByLabel('Billing status').inputValue(), 'paid');
    assert.equal(await page.getByLabel('Website launch stage').inputValue(), 'failed');
});

test('Changed results announce a missing service instead of focusing another record', async t => {
    const {page, resolveService} = await session(t);
    const url = '/admin/services?launch_stage=failed';
    await page.goto(origin + url);
    await follow(page, page.locator('#service-details-11'), '/admin/services/11');
    resolveService();
    await follow(page, page.locator('header [data-service-back]'), url + '#service-details-11');
    await page.locator('.service-missing a:focus').waitFor();
    assert.equal(await page.locator('.service-records').count(), 0);
});

for (const scripts of [false, true]) {
    test('Review only the selected service invoices from a billing result, scripts ' + scripts, async t => {
        const {page} = await session(t, {scripts});
        const url = '/admin/services?billing_status=due';
        await page.goto(origin + url);
        await follow(page, page.getByRole('link', {name: 'Review invoices', exact: true}),
            '/admin/customers/1?invoice_service=10#customer-invoices');
        const invoices = page.locator('#customer-invoices:focus');
        assert.match(await invoices.innerText(), /Portfolio \(service #10\)/);
        assert.match(await invoices.innerText(), /#301/);
        assert.doesNotMatch(await invoices.innerText(), /#302/);
        await page.goBack();
        assert.equal(new URL(page.url()).searchParams.get('billing_status'), 'due');
        if (scripts) await page.locator('#service-invoices-10:focus').waitFor();
    });
}

test('A resolved setup no longer offers the old shortcut. Return focus moves to its details', async t => {
    const {page, resolveService} = await session(t);
    await page.goto(origin + '/admin/services');
    await follow(page, page.locator('#service-setup-11'), '/admin/services/11#provisioning-steps');
    resolveService();
    await follow(page, page.locator('.service-setup-context [data-service-back]'), '/admin/services#service-setup-11');
    await page.locator('#service-details-11:focus').waitFor();
    assert.equal(await page.locator('#service-setup-11,.service-missing:visible').count(), 0);
});

test('Direct links, new tabs and unrelated records have no inherited return destination', async t => {
    const {page} = await session(t);
    await page.goto(origin + '/admin/services?q=Fox#service-details-11');
    const direct = await page.context().newPage();
    await direct.goto(origin + '/admin/services/11?return=https%3A%2F%2Felsewhere.invalid');
    assert.equal(await direct.locator('header [data-service-back]').getAttribute('href'), '/admin/services');
    await follow(page, page.locator('#service-details-11'), '/admin/services/11');
    assert.equal(await page.locator('header [data-service-back]').innerText(), 'Back to results');
    assert.deepEqual(await page.evaluate(() => navigation.entries().slice(-2)[0].getState()),
        {serviceReview: 'service-details-11'});
    await page.goto(origin + '/admin/services/10');
    assert.equal(await page.locator('header [data-service-back]').getAttribute('href'), '/admin/services');
});

test('Browsers without Navigation API retain normal links and keyboard focus on browser Back', async t => {
    const {page} = await session(t);
    await page.addInitScript(() => Object.defineProperty(window, 'navigation', {value: undefined}));
    await page.goto(origin + '/admin/services?launch_stage=failed');
    await follow(page, page.locator('#service-details-11'), '/admin/services/11');
    assert.equal(await page.locator('header [data-service-back]').getAttribute('href'), '/admin/services');
    await page.goBack();
    await page.locator('#service-details-11:focus').waitFor();
    assert.equal(await page.getByLabel('Website launch stage').inputValue(), 'failed');
});

test('Section jumps do not make Back to results bounce between sections', async t => {
    const {page} = await session(t);
    await page.goto(origin + '/admin/services?launch_stage=failed');
    await follow(page, page.locator('#service-details-11'), '/admin/services/11');
    await follow(page, page.getByRole('link', {name: '1 failed step'}), '/admin/services/11#service-step-0');
    await follow(page, page.getByRole('link', {name: 'Back to service sections'}), '/admin/services/11#service-sections');
    await follow(page, page.locator('header [data-service-back]'), '/admin/services?launch_stage=failed#service-details-11');
    await page.locator('#service-details-11:focus').waitFor();
});

test('Native keyboard recovery for a pasted service number keeps launch and billing selections', async t => {
    const {page} = await session(t, {scripts: false, width: 320, scale: 2, forced: true});
    await page.goto(origin + '/admin/services?launch_stage=failed&billing_status=paid');
    const input = page.getByRole('searchbox');
    await input.fill('#11');
    await input.press('Enter');
    await follow(page, page.getByRole('link', {name: 'Search for 11 without the #'}),
        '/admin/services?q=11&launch_stage=failed&billing_status=paid');
    await follow(page, page.locator('#service-setup-11'), '/admin/services/11#provisioning-steps');
    await page.locator('#provisioning-steps:focus').waitFor();
    assert.equal(await page.getByRole('link', {name: 'Review provisioning job #39'}).getAttribute('href'),
        '/admin/jobs/39#provisioning-step-timeline');
    await page.goBack();
    assert.equal(await input.inputValue(), '11');
    await follow(page, page.getByRole('link', {name: 'Clear search'}), '/admin/services');
    await follow(page, page.locator('#service-readiness-14'), '/admin/services/14#service-readiness');
    assert.match(await page.locator('#service-readiness:focus').innerText(), /Public delivery is held/);
});

async function assertFits(page) {
    const issues = await page.evaluate(() => {
        const issues = document.documentElement.scrollWidth > innerWidth ? ['document overflow'] : [];
        for (const el of document.querySelectorAll('.site-admin :is(a, button, input:not([type=hidden]), select, td, dd)')) {
            const rect = el.getBoundingClientRect();
            if (!rect.height || !rect.width) continue;
            if (rect.left < -1 || rect.right > innerWidth + 1 ||
                (!el.matches('select,input') && el.scrollWidth > el.clientWidth + 1) ||
                (!el.matches('td,dd') && rect.height < 44)) {
                issues.push([el.tagName, el.textContent.trim().slice(0, 32), rect.height, rect.width]);
            }
        }
        return issues.slice(0, 5);
    });
    assert.deepEqual(issues, []);
}

for (const width of [320, 390, 768, 1200, 1440]) {
    for (const scale of [1, 2]) {
        test('Review controls fit ' + width + 'px at ' + scale * 100 + '% text', async t => {
            const {page} = await session(t, {width, scale, scripts: scale === 1, theme: scale === 1 ? 'light' : 'dark'});
            await page.goto(origin + '/admin/services');
            await assertFits(page);
            await follow(page, page.locator('#service-setup-11'), '/admin/services/11#provisioning-steps');
            await page.locator('#provisioning-steps:focus').waitFor();
            await assertFits(page);
        });
    }
}

for(const [width,scale,theme] of [[320,2,'dark'],[1440,1,'light']]) test(`Failed mailbox search reaches older literal matches and keeps filtered pages at ${width}px`,async t=>{
    const {page}=await session(t,{width,scale,scripts:false,theme});
    const url=origin+'/admin/mail/failed-mailboxes';
    await page.goto(url);
    await page.evaluate(theme=>document.documentElement.dataset.bsTheme=theme,theme);
    const search=page.getByRole('searchbox',{name:'Mailbox address, customer or service'});
    const submit=page.getByRole('button',{name:'Search',exact:true});
    const table=page.getByRole('table');
    assert.equal(await table.getByRole('row').count(),31);
    assert.equal(await page.getByRole('link',{name:'literal%_!@fixture.invalid',exact:true}).count(),0);
    await search.fill('literal%_!');
    await Promise.all([page.waitForURL(u=>u.searchParams.get('q')==='literal%_!'),submit.press('Enter')]);
    assert.equal(await table.getByRole('row').count(),2);
    const match=page.getByRole('link',{name:'literal%_!@fixture.invalid',exact:true});
    assert.equal(await match.getAttribute('href'),'/admin/services/21#staff-mailbox-1');
    assert.ok(await page.getByText('Matching saved failures on this page',{exact:true}).isVisible());
    assert.ok((await search.boundingBox()).height>=44);
    await search.fill('Team workshop');
    await Promise.all([page.waitForURL(u=>u.searchParams.get('q')==='Team workshop'),submit.press('Enter')]);
    const older=page.getByRole('link',{name:'Older mailbox records'});
    assert.equal(await older.getAttribute('href'),'/admin/mail/failed-mailboxes?q=Team%20workshop&before=7');
    await follow(page,older,'/admin/mail/failed-mailboxes?q=Team%20workshop&before=7');
    assert.equal(await table.getByRole('row').count(),6);
    assert.equal(await search.inputValue(),'Team workshop');
    await follow(page,page.getByRole('link',{name:'Newest mailbox records'}),'/admin/mail/failed-mailboxes?q=Team%20workshop');
    await search.fill('No matching name');
    await Promise.all([page.waitForURL(u=>u.searchParams.get('q')==='No matching name'),submit.press('Enter')]);
    assert.ok(await page.getByText('No saved failures match this search.',{exact:true}).isVisible());
    assert.equal(await table.count(),0);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    const invalid=await page.goto(url+'?q%5B%5D=invalid');
    assert.equal(invalid.status(),422);
    assert.equal(await search.getAttribute('aria-invalid'),'true');
    assert.match(await page.getByRole('alert').innerText(),/That mailbox search could not be run/);
    assert.equal(await table.count(),0);
    await follow(page,page.getByRole('link',{name:'Clear search'}),'/admin/mail/failed-mailboxes');
    assert.equal(await search.inputValue(),'');
    assert.equal(await table.getByRole('row').count(),31);
    assert.doesNotMatch(await page.locator('body').innerText(),/hidden-secret|hidden-error|literal%_!active|literal%_!wrong/);
});

for (const theme of ['light', 'dark']) for (const [width, scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1024,1],[1440,1]]) {
    test('Offsite copy labels and restore warning stay readable at ' + width + '/' + scale + ' ' + theme, async t => {
        const {page} = await session(t, {width, scale, theme, scripts: false, offsiteMode: 'owner'});
        await page.goto(origin + '/admin/services/11');
        await page.evaluate(theme => document.documentElement.dataset.bsTheme = theme, theme);
        const offsite = page.getByRole('region', {name: 'Offsite backup copy records'});
        const table = offsite.locator('table');
        assert.deepEqual(await table.locator('tbody tr').first().locator('.record-label').allTextContents(), ['Copy','Backup','Saved status','Recorded']);
        assert.equal(await offsite.getByRole('table', {name: 'Offsite backup copies'}).count(), 1);
        assert.deepEqual(await table.getByRole('columnheader').allTextContents(), ['Copy','Backup','Saved status','Recorded']);
        const rows = table.locator('tbody tr');
        assert.equal(await rows.count(), 3);
        const rowValues = [['#1','Needs review','2026-12-07 02:00 UTC'],['#2','In progress','Time not recorded'],['#5','Copy recorded','2026-12-07 02:15 UTC']];
        const stacked = await table.locator('thead').evaluate(el => getComputedStyle(el).clipPath === 'inset(50%)');
        for (let i = 0; i < rowValues.length; i++) {
            const [id,status,recorded] = rowValues[i];
            const row = rows.nth(i);
            assert.equal(await row.getByRole('rowheader',{name:id,exact:true}).count(),1);
            assert.equal(await row.getByRole('cell').count(),3);
            assert.equal(await row.getByRole('link',{name:'Review backup #12'}).getAttribute('href'),'#saved-backup-12');
            assert.equal(await row.locator('td strong').textContent(),status);
            assert.equal((await row.locator('td').last().evaluate(el => [...el.childNodes].filter(n=>n.nodeType===Node.TEXT_NODE).map(n=>n.textContent).join(''))).trim(),recorded);
            const labels = row.locator('.record-label');
            assert.deepEqual(await labels.allTextContents(),['Copy','Backup','Saved status','Recorded']);
            assert.equal(await row.locator('.record-label[aria-hidden=true]').count(),4);
            for (let j=0;j<4;j++) assert.equal(await labels.nth(j).isVisible(),stacked);
        }
        assert.equal(await rows.nth(0).getByText('Check the destination for this copy before attempting another transfer.').count(),1);
        assert.doesNotMatch(await page.content(), /PRIVATE_|\/private\/remote/);
        const restore = page.locator('#service-restores').locator('xpath=../..');
        assert.match(await restore.textContent(),/Automatic takeover is disabled/);
        assert.match(await restore.textContent(),/Recorded execution time: 3 minutes, 21 seconds. This does not measure website downtime./);
        for (const section of [offsite,restore]) assert.deepEqual(await section.evaluate(root=>{
            const broken=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
            while(node=walker.nextNode()){
                const p=node.parentElement, head=p?.closest('thead');
                if(!p?.getClientRects().length||p.closest('[hidden],script,style,.visually-hidden')||(head&&getComputedStyle(head).clipPath==='inset(50%)'))continue;
                for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                    const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
                    const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
                    const cell=p.closest('th,td'),edge=(cell||p.closest('.alert,.border.rounded')||root).getBoundingClientRect();
                    if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||(!cell&&(r.left<0||r.right>innerWidth))))broken.push(m[0]);
                }
            }return broken;
        }),[]);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        await offsite.focus();
        assert.equal(await offsite.evaluate(el=>el===document.activeElement),true);
        if (await offsite.evaluate(el=>el.scrollWidth>el.clientWidth)) {
            await page.keyboard.press('ArrowRight');
            await page.waitForFunction(()=>document.activeElement?.scrollLeft>0);
        }
        const link=rows.first().getByRole('link',{name:'Review backup #12'});
        await link.focus();
        await Promise.all([page.waitForURL(origin+'/admin/services/11#saved-backup-12'),page.keyboard.press('Enter')]);
        await page.locator('#saved-backup-12:focus').waitFor();
    });
}
for (const mode of ['empty','missing','staff']) test('Offsite backup review preserves ' + mode + ' state without actions', async t => {
    const {page}=await session(t,{width:320,scale:2,scripts:false,offsiteMode:mode});
    await page.goto(origin+'/admin/services/11');
    const section=page.locator('section[aria-labelledby=offsite-copy-review-title]');
    assert.equal(await section.count(),mode==='staff'?0:1);
    if(mode==='empty')assert.match(await section.textContent(),/No offsite copy is recorded for this service/);
    if(mode==='missing')assert.match(await section.textContent(),/Offsite copy records are unavailable/);
    assert.equal(await page.getByRole('region',{name:'Offsite backup copy records'}).count(),0);
    assert.match(await page.locator('#service-restores').locator('xpath=../..').textContent(),/Automatic takeover is disabled/);
    assert.doesNotMatch(await page.content(),/PRIVATE_|\/private\/remote/);
});

for(const [width,scale,theme,scripts] of [[320,2,'dark',false],[390,2,'light',true],[768,2,'dark',false],[1200,2,'light',true],[1440,2,'dark',false],[320,1,'light',true],[390,1,'dark',false],[1440,1,'light',true]])test('Service review directory and saved setup words remain readable at '+width+'px '+scale*100+'%',{timeout:30000},async t=>{
 const {page}=await session(t,{width,scale,theme,scripts}),measured=[];
 const measure=async(state,selector)=>{
  await page.evaluate(()=>document.fonts.ready);
  const result=await page.locator(selector).evaluate(root=>{
   const fragments=[],clipped=[],controls=[],rootWidth=root.clientWidth;
   for(const card of root.querySelectorAll('.service-finder,.service-records tbody tr,.service-record-heading,.service-record-state,.service-record-jumps,.service-record-sections .card-body')){
    if(!card.checkVisibility())continue;
    const box=card.getBoundingClientRect(),style=getComputedStyle(card),capacity=card.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd),walk=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
    while(walk.nextNode()){
     const node=walk.currentNode,el=node.parentElement;
     if(!el?.checkVisibility()||el.closest('script,style,svg,code,[hidden],[aria-hidden=true],.visually-hidden,thead'))continue;
     if(!el.closest('h1,h2,h3,p,a,button,label,dt,dd,td,th,.service-caption,.service-note,.status-pill,.fw-semibold'))continue;
     for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
      const token=node.textContent.slice(0,word.index).match(/\S*$/)[0]+node.textContent.slice(word.index).match(/^\S*/)[0];
      if(token.includes('@')||(/\.[A-Za-z]{2,}/.test(token)&&!/\.$/.test(token)))continue;
      const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0),wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
      if(rects.length>1&&wordWidth<=rootWidth-16)fragments.push({word:word[0],lines:rects.length,wordWidth,capacity,owner:el.id||el.className||el.tagName});
      if(rects.some(r=>r.left<box.left-1||r.right>box.right+1||r.left<0||r.right>innerWidth))clipped.push({word:word[0],owner:el.id||el.className||el.tagName});
     }
    }
    for(const el of card.querySelectorAll('button,select,input[type=search]')){
     if(!el.checkVisibility())continue;
     const rect=el.getBoundingClientRect();
     if(rect.width<24||rect.height<44||rect.left<box.left-1||rect.right>box.right+1)controls.push({control:el.id||el.textContent,w:rect.width,h:rect.height});
    }
   }
   const header=root.querySelector('.service-record-heading'),step=root.querySelector('#provisioning-steps ~ .vstack > .border');
   return {fragments:[...new Map(fragments.map(f=>[f.word+'|'+f.owner,f])).values()],clipped,controls,rootWidth,viewport:innerWidth,
    rootFont:parseFloat(getComputedStyle(document.documentElement).fontSize),
    headerPadding:header?parseFloat(getComputedStyle(header).paddingInlineStart):null,
    headingFont:header?parseFloat(getComputedStyle(header.querySelector('h1')).fontSize):null,
    stepPadding:step?parseFloat(getComputedStyle(step).paddingInlineStart):null};
  });
  measured.push({state,...result});
  await assertFits(page);
 };
 await page.goto(origin+'/admin/services');
 await measure('directory','.service-directory');
 const input=page.getByRole('searchbox');
 await input.fill('Fox & Finch');
 await page.getByLabel('Website launch stage').selectOption('failed');
 await page.getByLabel('Billing status').selectOption('paid');
 await page.getByRole('button',{name:'Search',exact:true}).press('Enter');
 await page.waitForURL(url=>url.searchParams.get('q')==='Fox & Finch'&&url.searchParams.get('launch_stage')==='failed');
 assert.equal(await page.getByLabel('Billing status').inputValue(),'paid');
 await measure('filtered directory','.service-directory');
 await follow(page,page.locator('#service-setup-11'),'/admin/services/11#provisioning-steps');
 await page.locator('#provisioning-steps:focus').waitFor();
 const context=page.locator('.service-setup-context');
 assert.match(await context.innerText(),/Service #11.*Alder Workshop.*Fox & Finch.*Provisioning failed/s);
 assert.doesNotMatch(await page.locator('.staff-service-record').innerText(),/PRIVATE_WORKER_DETAIL/);
 await measure('saved setup review','.staff-service-record');
 await follow(page,page.getByRole('link',{name:'1 failed step',exact:true}),'/admin/services/11#service-step-0');
 assert.equal(await page.locator('#service-step-0:focus').count(),1);
 await follow(page,page.getByRole('link',{name:'Back to service sections',exact:true}),'/admin/services/11#service-sections');
 assert.equal(await page.locator('#service-sections:focus').count(),1);
 for(const result of measured){
  assert.deepEqual(result.fragments,[],'Ordinary review words should not fragment: '+JSON.stringify(measured));
  assert.deepEqual(result.clipped,[],'Review wording stays within its cards: '+JSON.stringify(measured));
  assert.deepEqual(result.controls,[],'Native review/search controls remain contained: '+JSON.stringify(measured));
  if(result.state==='saved setup review'){
   const expectedFont=Math.min(2.25*result.rootFont,Math.max(1.65*result.rootFont,.03*width));
   assert.ok(Math.abs(result.headingFont-expectedFont)<.1);
   if(width===320&&scale===2)assert.ok(result.headerPadding<result.rootFont&&result.stepPadding<result.rootFont);
   else{
    assert.ok(result.headerPadding>=result.rootFont-.1);
    assert.ok(Math.abs(result.stepPadding-result.rootFont)<.1);
   }
  }
 }
});

for (const [width, scale, scripts] of [[320, 2, false], [390, 1, true], [768, 2, true], [1440, 1, false]]) {
    test('Service history keeps failures in view at ' + width + 'px, scripts ' + scripts, async t => {
        const {page} = await session(t, {width, scale, scripts, history: true});
        await page.goto(origin + '/admin/services?q=11');
        await follow(page, page.locator('#service-details-11'), '/admin/services/11');
        const failure = page.getByRole('link', {name: '1 failed step'});
        assert.equal(await failure.getAttribute('href'), '#service-step-7');
        assert.ok(await page.locator('#service-step-7').isVisible());
        assert.ok(await page.getByText('Website setup paused.', {exact: true}).isVisible());
        assert.equal(await page.getByText('PRIVATE_WORKER_DETAIL').count(), 0);
        for (const [kind, count, total, item] of [
            ['events', 5, 8, page.getByText('Saved revision 3', {exact:true})],
            ['steps', 6, 9, page.getByRole('link', {name: 'Review provisioning job #38', includeHidden: true})],
        ]) {
            const more = page.locator('.service-more').filter({hasText:'View more ' + kind});
            const toggle = more.locator('summary');
            assert.match(await toggle.innerText(), new RegExp('3 of\\s+' + total + ' shown'));
            assert.equal(await more.locator('.border').count(), count);
            assert.equal(await item.count(), 1);
            assert.ok(await item.isHidden());
            assert.ok(await toggle.evaluate(el => el.getBoundingClientRect().height >= 44));
            await toggle.focus();
            await page.keyboard.press('Enter');
            assert.ok(await item.isVisible());
            assert.match(await toggle.innerText(), /Show fewer/);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.keyboard.press('Space');
            assert.ok(await item.isHidden());
            assert.ok(await toggle.evaluate(el => el === document.activeElement));
        }
        await follow(page, failure, '/admin/services/11#service-step-7');
        assert.ok(await page.locator(':target').isVisible());
    });
}


for (const [width, scale, scripts, theme, forced] of [[320, 2, false, 'dark', false], [390, 2, true, 'light', true], [1440, 1, true, 'light', false]]) {
    test('Long saved page, DNS and restore records stay compact and keep attention visible at ' + width + 'px', async t => {
        const {page} = await session(t, {width, scale, scripts, theme, forced, recordLists: true});
        await page.goto(origin + '/admin/services/11');
        const savedPages = page.locator('#service-website').locator('..');
        const pageMore = savedPages.locator('details.service-more');
        const pageToggle = pageMore.locator('summary');
        assert.equal(await pageMore.count(), 1, 'Long saved page lists must use a compact disclosure');
        assert.match(await pageToggle.innerText(), /4 of\s+8 shown/);
        assert.equal(await savedPages.getByRole('table', {name:'Saved website records', exact:true}).getByRole('row').count(), 5);
        assert.ok(await savedPages.getByRole('cell', {name:'Workshop home', exact:true}).isVisible(), 'Homepage always stays visible');
        assert.equal(await savedPages.locator('tbody tr').count(), 8);
        const laterPage = savedPages.locator('td').filter({hasText:/Saved page 7/});
        assert.equal(await laterPage.count(), 1);
        assert.ok(await laterPage.isHidden());
        const dns = page.locator('#service-dns').locator('..');
        const restores = page.locator('#service-restores').locator('..');
        const dnsMore = dns.locator('details.service-more');
        const restoreMore = restores.locator('details.service-more');
        const dnsToggle = dnsMore.locator('summary');
        const restoreToggle = restoreMore.locator('summary');
        assert.equal(await dnsMore.count(), 1, 'Long read-only DNS records must use a compact disclosure');
        assert.equal(await restoreMore.count(), 1, 'Older routine restores must not dominate the view');
        assert.match(await dnsToggle.innerText(), /4 of\s+8 shown/);
        assert.match(await restoreToggle.innerText(), /6 of\s+9 shown/);
        assert.equal(await dns.getByRole('table', {name:'DNS records', exact:true}).getByRole('row').count(), 5);
        assert.equal(await dns.getByText('dns-review-8', {exact:true}).count(), 1);
        assert.ok(await dns.getByText('dns-review-8', {exact:true}).isHidden());
        assert.equal(await page.getByText('foreign-only', {exact:true}).count(), 0);
        const routine = restores.getByText('Restore from backup #701', {exact:true});
        assert.equal(await routine.count(), 1);
        assert.ok(await routine.isHidden());
        for (const id of [700, 703, 705, 706, 707, 708])
            assert.ok(await restores.getByText('Restore from backup #' + id, {exact:true}).isVisible(), 'Needs attention or newest restore remains visible: #' + id);
        assert.ok(await restores.getByText('Saved discrepancy requiring review', {exact:true}).isVisible());
        assert.ok(await restores.getByText('Saved restore failure', {exact:true}).isVisible());
        assert.ok(await restores.getByText(/This restore is running or its outcome is unconfirmed/).isVisible());
        for (const [toggle, target] of [[pageToggle, laterPage], [dnsToggle, dns.getByText('dns-review-8', {exact:true})], [restoreToggle, routine]]) {
            assert.ok(await toggle.evaluate(el => el.getBoundingClientRect().height >= 44));
            await toggle.focus();
            await page.keyboard.press('Enter');
            assert.ok(await target.isVisible());
            assert.match(await toggle.innerText(), /Show fewer/);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            await page.keyboard.press('Space');
            assert.ok(await target.isHidden());
            assert.ok(await toggle.evaluate(el => el === document.activeElement));
        }
    });
}

test('Empty saved DNS and restore records need no disclosure', async t => {
    const {page} = await session(t, {scripts:false, width:320, scale:2});
    await page.goto(origin + '/admin/services/11');
    const dns = page.locator('#service-dns').locator('..');
    const restores = page.locator('#service-restores').locator('..');
    assert.equal(await dns.locator('details.service-more').count(), 0);
    assert.equal(await restores.locator('details.service-more').count(), 0);
    assert.ok(await dns.getByText('No DNS records generated yet.', {exact:true}).isVisible());
    assert.ok(await restores.getByText('No restore activity recorded.', {exact:true}).isVisible());
});
