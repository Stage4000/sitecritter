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
function documentFor(url, paged, resolved) {
    const key = [paged, resolved, url.pathname, url.search].join('|');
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
            $fixture = admin_service_review_fixture($argv[3] === 'true', $argv[4] === 'true');
            parse_str($argv[2], $query);
            [$status, $headers, $body] = $fixture->dispatch('GET', $argv[1], query: $query);
            echo json_encode(compact('status', 'headers', 'body'), JSON_THROW_ON_ERROR);
        `;
        const result = spawnSync(process.env.PHP_BINARY || 'php',
            ['-r', source, url.pathname, url.search.slice(1), String(paged), String(resolved)],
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

async function session(t, {width = 390, scripts = true, scale = 1, theme = 'dark', paged = false, forced = false} = {}) {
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
                const {status, headers, body} = documentFor(url, paged, resolved);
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
