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

function render(mode, query = '') {
    const fixture = fileURLToPath(new URL('./RegistrarRequestFixture.php', import.meta.url));
    const response = spawnSync(process.env.PHP_BINARY || 'php', [fixture, mode, query], {cwd: root, encoding:'utf8'});
    assert.equal(response.status, 0, response.stderr);
    assert.equal(response.stderr, '');
    return JSON.parse(response.stdout);
}

export function registerDomainRequestCases(browser, fits) {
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
                if (url.origin === origin && url.pathname === '/services/11') {
                    const {status,body} = render('owner',url.search.slice(1));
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
