import assert from 'node:assert/strict';

export function registerWorkQueueCases({ test, environment, origin, fit, capture }) {
    const dashboard = origin + '/dashboard?work_fixture=all';
    const region = page => page.getByRole('region', { name: 'Needs review', exact: true });
    const visibleSites = root => root.locator('[data-work-site]:visible');
    const text = async element => (await element.innerText()).trim().replace(/\s+/g, ' ');

    test('Dashboard queues have native scoped links and complete site coverage without JavaScript', async t => {
        const { page } = await environment(t, { width: 320, javascript: false });
        await page.goto(dashboard);
        await page.getByRole('link', { name: 'Needs review', exact: true }).press('Enter');
        await page.waitForURL(dashboard + '#needs-review');
        const root = region(page);
        assert.equal(await visibleSites(root).count(), 6);
        assert.equal(await root.getByRole('button').count(), 0);
        assert.equal(await root.getByRole('link').count(), 8);
        assert.equal(await root.locator('em').count(), 0);
        assert.ok((await root.innerText()).includes('Café <em>Étoile</em>'));
        assert.doesNotMatch(await root.innerText(), /Private landing page|Neighbor|Another customer/);
        const links = visibleSites(root).first().getByRole('link');
        assert.deepEqual(await links.evaluateAll(rows => rows.map(a => a.getAttribute('href'))), [
            '/services/10/forms?review=needs',
            '/services/10/forum/reports?state=open',
            '/services/10/articles?view=approvals&state=needs_review',
        ]);
        assert.equal(await root.getByRole('link', { name: '1 message for Studio North, service 11' }).count(), 1);
        await fit(page);
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await fit(page);
    });

    for (const [width, theme] of [[320, 'dark'], [768, 'light'], [1200, 'dark'], [1440, 'light']]) {
        test('Dashboard queues filter in place with keyboard focus and visible task counts at ' + width, async t => {
            const { page, requests } = await environment(t, { width, theme });
            await page.goto(dashboard);
            const root = region(page);
            const search = root.getByRole('searchbox', { name: 'Find a website needing review' });
            const reports = root.getByRole('button', { name: 'Forum reports' });
            const summary = root.getByRole('status');
            const extra = root.getByRole('link', { name: '1 message for Field Notes, service 14' });
            await search.waitFor();
            await capture(page, 'dashboard-needs-review', width, theme);
            const initial = requests.length;
            assert.equal(await text(summary), '10 items on 6 websites');
            assert.equal(await visibleSites(root).count(), 4);
            await fit(page);
            await root.getByRole('button', { name: 'Show 2 more websites' }).press('Enter');
            assert.ok(await extra.evaluate(a => a === document.activeElement));
            assert.equal(await visibleSites(root).count(), 6);
            await root.getByRole('button', { name: 'Show fewer websites' }).press('Space');
            assert.equal(await extra.count(), 0);
            await reports.press('Enter');
            assert.equal(await reports.getAttribute('aria-pressed'), 'true');
            assert.equal(await text(summary), '3 items on 2 websites');
            await capture(page, 'dashboard-open-reports', width, theme);
            assert.equal(await root.getByRole('link').count(), 2);
            assert.equal(await root.getByRole('link', { name: /1 forum report for Harbour/ }).getAttribute('href'),
                '/services/12/forum/reports?state=open');
            await search.fill('SITE12.');
            assert.equal(await text(summary), '1 item on 1 website');
            await search.fill('Studio');
            assert.equal(await text(summary), 'No websites match these filters.');
            assert.equal(await visibleSites(root).count(), 0);
            await root.getByRole('button', { name: 'Clear filters', exact: true }).press('Enter');
            assert.ok(await search.evaluate(el => el === document.activeElement));
            assert.equal(await search.inputValue(), '');
            assert.equal(await text(summary), '10 items on 6 websites');
            await search.fill('CAFE\u0301');
            assert.equal(await text(summary), '1 item on 1 website');
            await search.fill('');
            await root.getByRole('button', { name: 'Blog approvals' }).press('Space');
            assert.equal(await text(summary), '2 items on 2 websites');
            assert.equal(requests.length, initial, 'No requests while narrowing the list');
            await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            await fit(page);
            assert.ok(await root.locator('a:visible,button:visible,input:visible').evaluateAll(nodes => nodes.every(el => {
                const box = el.getBoundingClientRect();
                return box.height >= 44 && box.left >= 0 && box.right <= innerWidth && el.scrollWidth <= el.clientWidth + 1;
            })), 'Controls fit with 200% type and retain usable pointer targets');
            const splits = await root.locator('[data-work-kind], [data-work-link]:visible > span').evaluateAll(elements => {
                const broken = [];
                for (const element of elements) {
                    const node = element.firstChild;
                    for (const word of node.textContent.matchAll(/[a-z]+/gi)) {
                        const range = document.createRange();
                        range.setStart(node, word.index);
                        range.setEnd(node, word.index + word[0].length);
                        if (range.getClientRects().length > 1) broken.push(word[0]);
                    }
                }
                return broken;
            });
            assert.deepEqual(splits, [], 'Keep words intact at enlarged text sizes');
        });
    }

    for (const [width, theme, javascript] of [[320, 'dark', false], [768, 'light', true], [1440, 'dark', true]]) {
        test('Dashboard queues keep recovery when the only matching inbox cannot load at ' + width, async t => {
            const {page} = await environment(t, {width, theme, javascript});
            const filter = '&service_search=site12&website_status=active&invoice_search=Studio';
            await page.goto(dashboard + filter);
            const root = region(page);
            assert.equal(await text(root.getByRole('status')), '1 item on 1 website');
            assert.equal(await root.locator('[data-work-link=reports]').count(), 1);
            await page.goto(origin + '/dashboard?work_fixture=partial' + filter);
            assert.equal(await root.count(), 1, 'A missing count is not an empty queue');
            assert.equal(await root.getByRole('status').count(), 0);
            assert.doesNotMatch(await root.innerText(), /0 items|0 websites|Private landing page|Another customer|@/);
            assert.equal(await root.locator('[data-work-link], [data-work-search], [data-work-more]').count(), 0);
            const open = root.getByRole('link', {name: 'Check forum reports'});
            assert.equal(await open.getAttribute('href'), '/websites?tool=forum');
            assert.equal(await root.getByRole('link', {name: /Check (messages|blog approvals)/}).count(), 0);
            await page.getByRole('link', {name: 'Needs review', exact: true}).press('Enter');
            await page.waitForURL(/#needs-review$/);
            await fit(page);
            await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            await fit(page);
            const retry = root.getByRole('button', {name: 'Check again'});
            assert.equal(await root.locator('input[type=hidden]:visible').count(), 0);
            await open.focus();
            await page.keyboard.press('Tab');
            assert.ok(await retry.evaluate(node => node === document.activeElement));
            await retry.press('Enter');
            await page.waitForURL(url => url.pathname === '/dashboard' && !url.searchParams.has('work_fixture'));
            assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), {
                service_search: 'site12', website_status: 'active', invoice_search: 'Studio',
            });
            await page.goto(origin + '/dashboard?work_fixture=missing');
            assert.equal(await root.getByRole('link', {name: /^Check /}).count(), 3);
            assert.equal(await root.getByRole('status').count(), 0);
            await page.goto(origin + '/dashboard?work_fixture=missing&service_search=Studio%20North');
            assert.equal(await root.getByRole('link', {name: /^Check /}).count(), 1);
            assert.equal(await root.getByRole('link', {name: 'Check messages'}).getAttribute('href'), '/websites?tool=messages');
            for (const mode of ['support-missing', 'clear']) {
                await page.goto(origin + '/dashboard?work_fixture=' + mode);
                assert.equal(await root.count(), 0);
                assert.equal(await page.locator('[href="#needs-review"]').count(), 0);
            }
        });
    }

    test('Dashboard queues respect account filters, identify partial data and stay out of support sessions', async t => {
        const { page } = await environment(t, { width: 390 });
        await page.goto(dashboard + '&service_search=site10&website_status=active&invoice_search=Studio');
        const root = region(page);
        assert.equal(await visibleSites(root).count(), 1);
        assert.equal(await root.getByRole('searchbox').count(), 0);
        assert.equal(await root.getByRole('link', { name: 'Show all websites' }).getAttribute('href'),
            '/dashboard?invoice_search=Studio#needs-review');
        await page.goto(origin + '/dashboard?work_fixture=partial');
        assert.match(await root.innerText(), /Some counts are unavailable/);
        assert.equal(await root.locator('[data-work-link="reports"]').count(), 0);
        assert.ok(await root.locator('[data-work-link="messages"]').count());
        for (const url of [dashboard + '&website_status=attention', dashboard + '&service_search=absent',
            origin + '/dashboard?work_fixture=support']) {
            await page.goto(url);
            assert.equal(await root.count(), 0);
            assert.equal(await page.locator('a[href="#needs-review"],[src*="dashboard-work-queues"],[href*="dashboard-work-queues"]').count(), 0);
        }
    });
}
