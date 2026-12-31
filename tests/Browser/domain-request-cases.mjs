import {test} from 'node:test';
import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {mkdirSync,readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {localUiResponse,snapshotUiAssets} from './screenshot-local-assets.mjs';

const origin = 'https://registrar.example.test';
const root = fileURLToPath(new URL('../..', import.meta.url));
const assets = snapshotUiAssets(root);
const style = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);

function render(mode, query = '', path = '/services/11') {
    const fixture = fileURLToPath(new URL('./RegistrarRequestFixture.php', import.meta.url));
    const response = spawnSync(process.env.PHP_BINARY || 'php', [fixture, mode, query, path], {cwd: root, encoding:'utf8'});
    assert.equal(response.status, 0, response.stderr);
    assert.equal(response.stderr, '');
    return JSON.parse(response.stdout);
}

async function domainPage(t, browser, width, scale, theme, js, mode = 'owner') {
    const page = await browser().newPage({viewport:{width,height:940},colorScheme:theme,javaScriptEnabled:js});
    t.after(() => page.close());
    const unexpected = [];
    page.on('pageerror', error => unexpected.push(String(error)));
    await page.route('**/*', async route => {
        const req = route.request(), url = new URL(req.url());
        if (req.method() !== 'GET') {
            unexpected.push(req.method());
            return route.abort();
        }
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType:'text/css',body:style});
        }
        if (url.origin === origin && ['/services/11','/websites'].includes(url.pathname)) {
            const {status,body} = render(url.pathname === '/websites' ? mode : 'owner',url.search.slice(1),url.pathname);
            assert.equal(status,200);
            return route.fulfill({status,contentType:'text/html',body});
        }
        if (url.origin === origin && url.pathname === '/favicon.ico') return route.fulfill({status:204});
        const asset = localUiResponse(assets,origin,url,req.resourceType());
        if (asset && url.pathname === '/assets/app.css') {
            const css = Buffer.from('\nhtml{font-size:'+scale*100+'%!important}');
            return route.fulfill({...asset,body:Buffer.concat([asset.body,css])});
        }
        if (asset) return route.fulfill(asset);
        unexpected.push(url.href);
        return route.abort();
    });
    page.setDefaultTimeout(5000);
    return {page, unexpected};
}

export function registerDomainRequestCases(browser, fits) {
    registerDateCases(browser, fits);
    test('Domain requests keep saved outcomes separate from failures, support access and unrelated owners', () => {
        for (const [mode, expected] of [['foreign',302], ['mixed',200], ['preview',200], ['switch',403], ['empty',200]]) {
            const {status,body} = render(mode, 'requests_before=99');
            assert.equal(status, expected, mode);
            assert.doesNotMatch(body, /Outcome unknown|no order was sent|private-foreign|studio-1\.example|studio-5\.example/);
        }
        for (const mode of ['orphan', 'missing']) {
            const {status,body} = render(mode);
            assert.equal(status, 200);
            assert.match(body, /Saved requests are unavailable/);
            assert.doesNotMatch(body, /PRIVATE_STALE_BINDING|SQLSTATE|private-foreign|no order was sent/);
        }
        const paused = render('missing').body;
        assert.doesNotMatch(paused, /action="[^"]+\/(?:register|renew)"/);
        assert.match(paused, /Registration requests are paused/);
        assert.match(paused, /Renewal requests are paused/);
        assert.match(paused, /Sync registrar/);
        const review = render('namesilo').body;
        assert.match(review, /Request registration review/);
        assert.match(review, /A request won’t buy the domain/);
        assert.doesNotMatch(review, /Simulate registration|action="[^"]+\/renew"/);
        assert.doesNotMatch(render('empty').body, /domain-requests-title|Saved requests are unavailable/);
        for (const value of ['0', '1.0', '-5', '10e2', '99999999999999999999']) {
            assert.match(render('owner', 'requests_before=' + value).body, /Domain requests to check/);
        }
    });

    for (const [width,scale,theme,js] of [[320,2,'dark',false],[390,1,'light',true],[768,2,'dark',true],[1440,1,'light',false]]) {
        test('Domain requests keep the service, applied filter and review guidance at ' + width, async t => {
            const {page, unexpected} = await domainPage(t, browser, width, scale, theme, js);
            const base = origin + '/services/11?domain_search=studio';
            await page.goto(base + '#domains');
            const panel = page.locator('#domain-requests');
            const rows = panel.getByRole('listitem');
            const check = async count => {
                await panel.waitFor();
                await page.evaluate(theme => document.documentElement.dataset.bsTheme = theme, theme);
                assert.equal(await rows.count(),count);
                assert.match(await panel.innerText(), /service #11/);
                assert.doesNotMatch(await page.content(),/private-foreign|dispatch_fenced_at|payload_sha256|context_sha256|synthetic-registrar-worker/);
                assert.equal(await panel.locator('form,button').count(),0);
                assert.equal(await panel.evaluate(el => el.scrollWidth <= el.clientWidth),true);
                // Nested rem-based padding used to split even “Domain” into two lines.
                const broken = await panel.getByRole('heading').evaluate(heading => {
                    const line = document.createRange(), text = heading.firstChild;
                    return [...text.textContent.matchAll(/\S+/g)].some(word => {
                        line.setStart(text, word.index);
                        line.setEnd(text, word.index + word[0].length);
                        return line.getClientRects().length > 1;
                    });
                });
                assert.equal(broken, false, 'Each word in the request heading stays together');
                await fits(page);
            };
            await check(5);
            assert.match(await rows.first().innerText(), /studio\.example\.invalid.*Outcome unknown.*Renewal.*2 years/s);
            assert.match(await rows.nth(1).innerText(), /On hold.*Registration.*1 year/s);
            assert.match(await panel.innerText(),/verify the registrar’s records.*no order was sent/s);
            const dir = process.env.SC_REGISTRAR_EVIDENCE;
            if (dir) {
                mkdirSync(dir,{recursive:true});
                await panel.evaluate(el => el.scrollIntoView());
                await page.screenshot({path:dir+'/requests-'+width+'.png'});
            }
            const domain = page.locator('#connected-domain-31');
            assert.equal(await domain.getByRole('button',{name:'Renew',exact:true}).count(),0);
            assert.equal(await domain.getByRole('button',{name:'Sync registrar'}).count(),1);
            await domain.getByRole('link',{name:'Review the open request'}).press('Enter');
            await page.waitForURL(base+'#domain-requests');
            const earlier = panel.getByRole('link',{name:'Earlier requests'});
            await Promise.all([page.waitForURL(base+'&requests_before=4#domain-requests'),earlier.press('Enter')]);
            await check(2);
            assert.match(await rows.first().innerText(),/studio-2\.example\.invalid/);
            assert.match(await rows.last().innerText(),/studio-1\.example\.invalid/);
            assert.equal(await panel.getByRole('link',{name:'Earlier requests'}).count(),0);
            await Promise.all([page.waitForURL(base+'#domains'),panel.getByRole('link',{name:'Latest requests'}).press('Enter')]);
            await check(5);
            const form = page.locator('#domain-registration');
            await form.locator('summary').press('Enter');
            assert.match(await form.innerText(), /No real domain will be purchased/);
            assert.equal(await form.getByRole('button',{name:'Simulate registration'}).getAttribute('aria-describedby'),'registration-scope');
            await form.getByRole('link',{name:'Review open requests first'}).press('Enter');
            await page.waitForURL(base+'#domain-requests');
            assert.deepEqual(unexpected,[]);
        });
    }
}

function registerDateCases(browser, fits) {
    const dates = '/websites?view=domains';
    test('Customer domain dates require the direct owner, fail visibly and keep separate tenants isolated', () => {
        const load = mode => render(mode, 'view=domains', '/websites');
        for (const [mode, status] of [['mixed',403], ['preview',403], ['switch',403], ['guest',302], ['admin',302]]) {
            const result = load(mode);
            assert.equal(result.status, status, mode);
            assert.doesNotMatch(result.body, /studio\.example|papers\.example|orchard\.example|dates-row/);
            if (status === 302) assert.equal(result.headers.Location, mode === 'guest' ? '/login' : '/admin');
        }
        const other = load('foreign');
        assert.equal(other.status, 200);
        assert.match(other.body, /#connected-domain-32/);
        assert.doesNotMatch(other.body, /Mismatched|#connected-domain-3[01345678]/i);
        const none = load('none');
        assert.equal(none.status, 200);
        assert.match(none.body, /No domains connected yet/);
        const failure = load('unavailable');
        assert.equal(failure.status, 503);
        assert.match(failure.body, /We couldn’t load your domains/);
        assert.match(failure.body, /Try again/);
        assert.doesNotMatch(failure.body, /No domains connected|SQLSTATE|registrar_last_error|studio\.example/);
        for (const result of [other, none, failure]) assert.equal(result.headers['Cache-Control'],'private, no-store');
    });

    for (const [width, scale, theme, js] of [[320,2,'dark',false], [390,1,'dark',true], [768,2,'light',true], [1440,1,'light',false]]) {
        test('Customer domain dates open from a website and return to the exact record at ' + width, async t => {
            const {page, unexpected} = await domainPage(t, browser, width, scale, theme, js);
            const enter = async (name, path) => {
                const link = page.getByRole('link',{name,exact:true});
                await link.focus();
                await Promise.all([page.waitForURL(origin + path),link.press('Enter')]);
            };
            const prepare = async () => {
                await page.locator('#date-results').waitFor();
                await page.evaluate(theme => document.documentElement.dataset.bsTheme = theme, theme);
                await fits(page);
                assert.equal(await page.locator('.domain-dates').evaluate(el => el.scrollWidth <= el.clientWidth), true);
                assert.doesNotMatch(await page.content(),/other-owner|PRIVATE_REFRESH|mismatched\.example|PRIVATE_OTHER|private-foreign/);
            };
            const capture = async name => {
                const dir = process.env.DOMAIN_DATES_SHOTS;
                if (!dir) return;
                mkdirSync(dir, {recursive:true});
                await page.screenshot({path: dir + '/' + name + '-' + width + '.png'});
            };
            await page.goto(origin + '/services/11#domains');
            await enter('Domain dates across websites', dates);
            await prepare();
            const rows = page.locator('.dates-row');
            assert.equal(await rows.count(), 7);
            assert.match(await rows.first().innerText(),/Date passed/);
            assert.match(await rows.nth(1).innerText(),/Due today/);
            assert.match(await rows.nth(2).innerText(),/Due in 7 days/);
            assert.match(await rows.last().innerText(),/Check with your registrar/);
            assert.equal(await rows.last().locator('time').count(),0);
            assert.match(await rows.nth(5).innerText(),/Simulated record/);
            await capture('all');
            await enter('Past dates 1', dates + '&show=past#date-results');
            await prepare();
            assert.equal(await rows.count(), 1);
            assert.match(await rows.first().innerText(), /Date passed/);
            await enter('Check record 2', dates + '&show=review#date-results');
            await prepare();
            assert.equal(await rows.count(),2);
            assert.equal(await page.locator('.dates-choices [aria-current]').innerText().then(t => t.includes('Check record')),true);
            assert.match(await rows.first().innerText(),/No reliable date/);
            assert.match(await rows.last().innerText(),/Update failed/);
            assert.match(await rows.last().innerText(),/Previous date/);
            await capture('review');
            const search = page.getByRole('searchbox',{name:'Domain or service name'});
            await search.fill('studio');
            await Promise.all([page.waitForURL(origin + dates + '&show=review&q=studio#date-results'),search.press('Enter')]);
            await prepare();
            await page.getByText('No domains match this view.').waitFor();
            await enter('Show all domains', dates);
            await prepare();
            await enter('View record for studio.example.invalid', '/services/11#connected-domain-31');
            await page.locator('#connected-domain-31').waitFor();
            assert.equal(await page.locator('#connected-domain-31').getByRole('link', {name:'Review the open request'}).count(), 1);
            assert.deepEqual(unexpected, []);
        });
    }

    test('Customer domain dates keep the search and count across compact pages without scripts', async t => {
        const {page, unexpected} = await domainPage(t, browser, 320, 2, 'light', false, 'many');
        const filtered = dates + '&show=soon&q=SPRING';
        await page.goto(origin + filtered);
        const rows = page.locator('.dates-row');
        assert.equal(await rows.count(), 12);
        await fits(page);
        const next = page.getByRole('link', {name:'Next page'});
        await Promise.all([page.waitForURL(origin + filtered + '&page=2#date-results'), next.press('Enter')]);
        await page.getByText('Page 2 of 2').waitFor();
        assert.equal(await rows.count(),4);
        assert.equal(await page.getByRole('searchbox').inputValue(),'SPRING');
        await fits(page);
        const prev = page.getByRole('link', {name:'Previous page'});
        assert.equal(await prev.getAttribute('href'), filtered + '#date-results');
        assert.deepEqual(unexpected,[]);
    });
}
