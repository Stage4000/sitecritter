import assert from 'node:assert/strict';
import {test} from 'node:test';
import {mkdirSync, readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {localUiResponse} from './screenshot-local-assets.mjs';

export function registerDashboardMailboxCases({browser, fixture, origin, address, route, assets, unlock}) {
    const dashboard = {method:'GET', path:'/dashboard'};
    const service = '/services/11';

    test('Dashboard mailboxes keep settings available without disclosing a reader to other roles or on lookup failure', async t => {
        const normal = fixture(t);
        const home = await normal(dashboard);
        assert.equal(home.status, 200);
        assert.match(home.headers['Cache-Control'], /private, no-store/);
        assert.ok(home.body.includes('href="' + route + '"'));
        assert.doesNotMatch(home.body, /PRIVATE_FOREIGN_MAILBOX|PRIVATE_SYNTHETIC_ERROR|fictional-inbox|\/fixture\/mail/);
        const filtered = await normal({...dashboard, query:{service_search:'#10'}});
        assert.equal(filtered.status, 200);
        assert.ok(!filtered.body.includes(address));
        for (const actor of [2, 3, 4, 5]) {
            const result = await normal({...dashboard, actor});
            assert.ok(result.status < 500);
            assert.ok(!result.body.includes(address));
            assert.ok(!result.body.includes('href="' + route + '"'));
        }
        for (const control of ['parent', 'domain', 'detached', 'generation', 'owner', 'mismatch', 'inactive', 'hold',
            'mixed', 'switch', 'preview', 'lookup-outage', 'unbound']) {
            const call = fixture(t, control === 'unbound' ? 'unbound' : 'bound');
            const screen = await call({...dashboard, control});
            assert.ok(screen.status < 500, control);
            assert.ok(!screen.body.includes(address), control);
            assert.doesNotMatch(screen.body, /href="[^"]+\/webmail"/, control);
            if (control === 'unbound' || control === 'lookup-outage') {
                assert.equal(screen.status, 200);
                assert.ok(screen.body.includes('href="/services/11#saved-mailboxes"'));
                assert.ok(screen.body.includes('href="/services/11#mail-connection"'));
            }
        }
        const many = await normal({...dashboard, control:'more-inboxes'});
        assert.equal(many.status, 200);
        assert.deepEqual([...many.body.matchAll(/href="\/services\/11\/mailboxes\/(\d+)\/webmail"/g)].map(m => m[1]), ['44','43','42']);
        assert.ok(!many.body.includes(address));
    });

    for (const [width, scheme, js] of [[320, 'dark', false], [390, 'light', true], [768, 'dark', true], [1440, 'light', true]]) {
        test('Dashboard mailboxes reach the right settings and inbox with the keyboard at ' + width, {timeout:30000}, async t => {
            const call = fixture(t);
            const errors = [], posts = [];
            const page = await browser().newPage({viewport:{width, height:900}, colorScheme:scheme, javaScriptEnabled:js});
            t.after(async () => { await page.close(); assert.deepEqual(errors, []); });
            page.setDefaultTimeout(6000);
            page.on('pageerror', error => errors.push(error.message));
            await page.route('**/*', async intercept => {
                const request = intercept.request();
                const url = new URL(request.url());
                if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                    return intercept.fulfill({contentType:'text/css', body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
                }
                const asset = localUiResponse(assets, origin, url, request.resourceType());
                if (asset) return intercept.fulfill(asset);
                if (url.origin === origin && url.pathname === '/favicon.ico') return intercept.fulfill({status:204});
                const selected = request.method() === 'GET' && url.pathname === service && url.search === '?mailbox_reference=31';
                if (url.origin !== origin || ![dashboard.path, service, route].includes(url.pathname) || (url.search && !selected)) {
                    errors.push('Unexpected request to ' + url.pathname);
                    return intercept.abort();
                }
                const headers = await request.allHeaders();
                const form = Object.fromEntries(new URLSearchParams(request.postData() || ''));
                if (request.method() !== 'GET') posts.push(url.pathname);
                const response = await call({method:request.method(), path:url.pathname, form,
                    query:Object.fromEntries(url.searchParams), headers:{
                    HTTP_ORIGIN:headers.origin, HTTP_X_SITECRITTER_WEBMAIL:headers['x-sitecritter-webmail'],
                }});
                return intercept.fulfill(response);
            });
            const home = origin + dashboard.path + '#email';
            const inbox = page.getByRole('link', {name:'Open webmail for ' + address});
            const group = page.getByRole('navigation', {name:'Email shortcuts for Business email'});
            await page.goto(home);
            for (const [name, target] of [['Saved mailboxes','saved-mailboxes'], ['Connect a mail app','mail-connection']]) {
                await group.getByRole('link', {name, exact:true}).press('Enter');
                await page.waitForURL(origin + service + '#' + target);
                assert.ok(await page.locator('#' + target).isVisible());
                await page.goto(home);
            }
            const tools = page.locator('.site-dashboard-service').filter({has:group}).locator('.site-dashboard-more');
            await tools.locator('summary').press('Enter');
            await tools.getByRole('link', {name:'Email forwarders'}).press('Enter');
            await page.waitForURL(origin + service + '#forwarders');
            assert.ok(await page.locator('#forwarders').isVisible());
            await page.goto(home);
            assert.equal(await inbox.getAttribute('href'), route);
            assert.deepEqual(posts, []);
            await inbox.press('Enter');
            await page.waitForURL(origin + route);
            if (js) {
                await unlock(page);
                await page.locator('#letters button').first().press('Enter');
                await page.locator('#copy').getByText(/courtyard at sunset/).waitFor();
                await page.locator('#lock-mail').press('Enter');
                assert.doesNotMatch(await page.locator('body').textContent(), /courtyard at sunset/);
                assert.deepEqual(posts, [route, route]);
            } else {
                assert.ok(await page.getByText(/JavaScript is required/).isVisible());
                assert.equal(await page.locator('#mail-password').isVisible(), false);
                assert.deepEqual(posts, []);
            }
            // Follow the reader's real settings link, including a directory filter
            // when it returns to just this mailbox. Never substitute another row.
            const settings = page.getByRole('link', {name:'Mailbox settings'});
            const back = await settings.getAttribute('href');
            const selected = service + '?mailbox_reference=31#mailbox-address-31';
            assert.ok(back === service + '#mailbox-address-31' || back === selected);
            await settings.press('Enter');
            await page.waitForURL(origin + back);
            if (back === selected) assert.equal(await page.locator('section.site-mailbox').count(), 1);
            assert.equal(await page.locator('#mailbox-address-31').textContent(), address);
            assert.equal(await page.getByRole('link', {name:'Open webmail for ' + address}).getAttribute('href'), route);
            assert.doesNotMatch(await page.locator('body').textContent(), /PRIVATE_FOREIGN_MAILBOX/);
            await page.goto(home);
            const held = await call({method:'GET', path:route, control:'parent'});
            assert.equal(held.status, 404);
            const [denied] = await Promise.all([page.waitForResponse(origin + route), inbox.press('Enter')]);
            assert.equal(denied.status(), 404);
            await page.getByRole('link', {name:'Return to dashboard'}).press('Enter');
            await page.waitForURL(origin + dashboard.path);
            assert.equal(await inbox.count(), 0);

            await call({...dashboard, control:'restored'});
            await call({...dashboard, control:'more-inboxes'});
            // The inbox hold returned us to this same dashboard. Request fresh server data.
            await page.reload();
            const card = page.locator('.site-dashboard-service').filter({has: group});
            for (const size of ['100%', '200%']) {
                await page.evaluate(value => document.documentElement.style.setProperty('font-size', value, 'important'), size);
                assert.equal(await card.locator('.dash-inboxes a').count(), 3);
                assert.ok(await card.evaluate(node => {
                    const root = document.documentElement;
                    return root.scrollWidth <= root.clientWidth + 1 && node.scrollWidth <= node.clientWidth + 1
                        && [...node.querySelectorAll('.dash-inboxes a, .site-dashboard-content-shortcuts a')]
                            .every(el => el.scrollWidth <= el.clientWidth + 1 && el.getBoundingClientRect().height >= 44);
                }), width + ' ' + size);
                const dir = process.env.DASHBOARD_MAILBOX_SCREENSHOTS;
                if (dir) {
                    mkdirSync(dir, {recursive:true});
                    await card.screenshot({path:resolve(dir, 'email-' + width + '-' + parseInt(size) + '.png')});
                }
            }
        });
    }
}
