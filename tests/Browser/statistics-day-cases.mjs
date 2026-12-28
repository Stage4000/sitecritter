import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {test} from 'node:test';
import {fileURLToPath} from 'node:url';

const origin = 'https://statistics.example.test';
const report = origin + '/services/10/statistics';
const saved = report + '?period=custom&start=2026-10-01&end=2026-10-02&timezone=UTC';
const fixture = fileURLToPath(new URL('./statistics-fixture.php', import.meta.url));

async function session(t, chromium, options) {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'});
    t.after(() => browser.close());
    const page = await browser.newPage({serviceWorkers: 'block', reducedMotion: 'reduce', ...options});
    const requests = [];
    const errors = [];
    let mode = 'saved-compare';
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        requests.push(url.href);
        assert.equal(request.method(), 'GET');
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType: 'text/css', body: readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
        }
        assert.equal(url.origin, origin);
        if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
        if (url.pathname.startsWith('/assets/')) {
            const types = {css:'text/css', js:'text/javascript', webp:'image/webp', svg:'image/svg+xml'};
            assert.match(url.pathname, /^\/assets\/[a-zA-Z0-9_./-]+\.(css|js|webp|svg)$/);
            return route.fulfill({contentType: types[url.pathname.split('.').pop()],
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        }
        assert.equal(url.pathname, '/services/10/statistics');
        const result = spawnSync(process.env.PHP_BINARY || 'php', [fixture, url.pathname + url.search, mode], {encoding:'utf8'});
        assert.equal(result.status, 0, result.stderr);
        assert.equal(result.stderr, '');
        const response = JSON.parse(result.stdout);
        if (response.writes !== undefined) {
            assert.equal(response.writes, 0);
            assert.equal(response.observations, 0);
            assert.equal(response.headers['Referrer-Policy'], 'no-referrer');
        }
        return route.fulfill({status:response.status, headers:response.headers, contentType:'text/html', body:response.html});
    });
    t.after(() => assert.deepEqual(errors, []));
    const open = async (source, url = report) => {
        mode = source;
        const response = await page.goto(url);
        assert.equal(response.status(), 200);
    };
    return {open, page, requests};
}

async function fits(page) {
    const issues = await page.locator('#statistics').evaluate(root => {
        const problems = [];
        if (document.documentElement.scrollWidth > innerWidth) problems.push('Page overflow');
        for (const item of root.querySelectorAll('input, select, a, button, summary, td, th[scope=row]')) {
            const box = item.getBoundingClientRect();
            if (!box.width || !box.height) continue;
            if (box.left < -1 || box.right > innerWidth + 1) problems.push(item.outerHTML.slice(0, 90));
        }
        return problems;
    });
    assert.deepEqual(issues, []);
}

export function registerStatisticsDayCases(chromium) {
    const weekdays = report + '?period=custom&start=2026-10-01&end=2026-10-15&timezone=UTC';
    for (const [width, colorScheme, javaScriptEnabled] of [[320,'dark',false],[390,'light',true],[768,'dark',true],[1200,'light',false]]) {
        test(`Weekday averages open exact dates and restore the expanded weekday at ${width}px`, async t => {
            const {page, open} = await session(t, chromium, {viewport:{width,height:900}, colorScheme, javaScriptEnabled});
            await open('saved-weekdays', weekdays);
            const card = page.getByRole('region', {name:'Views by day of the week'});
            await page.getByRole('link', {name:'Compare days of the week'}).press('Enter');
            await page.waitForURL(weekdays + '#statistics-weekdays');
            assert.deepEqual(await card.locator('.stats-weekday-name').allTextContents(),
                ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday']);
            const thursday = card.locator('#statistics-weekday-4');
            const summary = (await thursday.textContent()).replace(/\s+/g, ' ').trim();
            assert.equal(summary, 'Thursday Selected period average page views 12.0 Previous period average page views 6.0');
            const tracks = await card.locator('.stats-weekday-track').evaluateAll(nodes => nodes.map(node => [
                node.getBoundingClientRect().width, node.firstElementChild.getBoundingClientRect().width,
            ]));
            assert.equal(tracks.length, 14);
            assert.ok(tracks.every(([width]) => width === tracks[0][0] && width > 0));
            assert.ok(Math.abs(tracks[6][1] - 2 * tracks[7][1]) < 1, 'Both periods use the same scale');
            assert.equal(tracks[8][1], tracks[8][0], 'Friday has the largest average despite a smaller total');
            assert.equal(tracks[10][1], 0, 'A verified zero stays at zero');
            await thursday.press('Enter');
            const opened = card.locator('details[open]');
            assert.deepEqual(await opened.locator('p').allTextContents(),
                ['Selected period · 36 views over 3 Thursdays','Previous period · 12 views over 2 Thursdays']);
            assert.equal(await opened.getByRole('link').count(), 5);
            await fits(page);
            const date = javaScriptEnabled ? '2026-10-08' : '2026-09-24';
            const label = javaScriptEnabled ? '8 Oct 2026' : '24 Sep 2026';
            await opened.getByRole('link',{name:'Open day report for ' + label, exact:true}).press('Enter');
            await page.waitForURL(report + '?period=custom&start=' + date + '&end=' + date +
                '&timezone=UTC&range_start=2026-10-01&range_end=2026-10-15&range_table=weekday-4');
            assert.equal(await card.count(), 0);
            assert.equal(await page.locator('.stats-value').last().innerText(), javaScriptEnabled ? '0' : '3');
            await page.getByRole('link', {name:'Back to the original date range'}).press('Enter');
            await page.waitForURL(weekdays + '&table=weekday-4#statistics-weekday-4');
            await page.locator('#statistics-weekday-4:focus').waitFor({state:'visible'});
            assert.equal(await opened.count(), 1);
            assert.equal(await opened.getByRole('link',{name:'Open day report for ' + label}).isVisible(), true);
            await fits(page);
        });
    }

    test('Weekday comparisons withhold incomplete periods and handle large counts at double text size', async t => {
        const {page, open} = await session(t, chromium, {viewport:{width:320,height:900}, javaScriptEnabled:false});
        const card = page.locator('#statistics-weekdays');
        await open('saved-weekdays', weekdays.replace('end=2026-10-15', 'end=2026-10-16') + '&table=weekday-4');
        assert.equal(await card.count(), 0);
        assert.equal(await page.locator('#statistics').getByText(/99,773/).count(), 0);
        assert.match(await page.locator('#statistics-weekday-4').innerText(), /two verified dates/);
        await open('saved-weekdays', weekdays.replace('start=2026-10-01', 'start=2026-09-30'));
        assert.equal(await card.locator('summary').count(), 7);
        assert.equal(await card.locator('.stats-weekday-value').count(), 7, 'No partial previous averages');
        await open('saved-weekdays-large', weekdays);
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        await card.locator('#statistics-weekday-4').press('Enter');
        assert.match(await card.locator('details[open]').innerText(), /300,000,000 views/);
        const issues = await card.evaluate(element => [...element.querySelectorAll('summary, .stats-weekday-series, li, a')].filter(node =>
            node.clientWidth && node.scrollWidth > node.clientWidth + 1).map(node => node.className || node.tagName));
        assert.deepEqual(issues, []);
        await fits(page);
    });

    for (const [width, colorScheme] of [[320,'dark'], [390,'light'], [768,'dark'], [1200,'light'], [1440,'dark']]) {
        test(`Inspect saved traffic by day at ${width}px in ${colorScheme}`, async t => {
            const {page, open, requests} = await session(t, chromium, {viewport:{width, height:900}, colorScheme, hasTouch:true});
            await open('saved-compare', saved);
            const reader = page.locator('[data-day-caption]');
            const day = page.getByLabel('Inspect traffic by day');
            const earlier = page.getByRole('button', {name:'Earlier day'});
            const later = page.getByRole('button', {name:'Later day'});
            const selected = page.locator('.stats-chart:not(.stats-chart-prior) .stats-day');
            const fields = reader.locator('dd');
            assert.ok((await page.locator('.stats-value').first().boundingBox()).y < 850, 'Show the totals on the first screen');
            assert.equal(await day.inputValue(), '1');
            assert.deepEqual(await fields.allTextContents(), ['18','12','18 more']);
            assert.match(await reader.innerText(), /Compared with 0 views on 30 Sep 2026/);
            assert.equal(await later.getAttribute('aria-disabled'), 'true');
            const arrows = await Promise.all([earlier.boundingBox(), later.boundingBox()]);
            assert.equal(arrows[0].y, arrows[1].y, 'Keep both arrows together');
            assert.equal(arrows[0].y, (await day.boundingBox()).y, 'Keep the arrows beside the selected day');
            assert.ok(arrows.every(box => box.width >= 44 && box.height >= 44));
            const bars = await page.locator('.stats-day > div').evaluateAll(nodes => nodes.map(node => {
                const box = node.getBoundingClientRect();
                return {left:box.left, right:box.right, top:box.top, bottom:box.bottom};
            }));
            assert.equal(bars.length, 4);
            assert.equal(bars[1].bottom, bars[2].bottom, 'Both series share the baseline');
            assert.ok(bars[0].right <= bars[2].left && bars[2].right <= bars[1].left && bars[1].right <= bars[3].left,
                'Each selected day sits beside its own previous day');
            const before = requests.length;
            await earlier.press('Enter');
            assert.equal(await earlier.evaluate(button => button === document.activeElement), true);
            assert.deepEqual(await fields.allTextContents(), ['0','0','6 fewer']);
            assert.match(await reader.innerText(), /Compared with 6 views on 29 Sep 2026/);
            await earlier.press('Space');
            assert.equal(await day.inputValue(), '0');
            await later.press('Enter');
            assert.equal(await day.inputValue(), '1');
            await day.press('Home');
            assert.equal(await day.inputValue(), '0');
            await selected.nth(1).tap();
            assert.equal(await day.inputValue(), '1');
            await selected.first().tap();
            assert.equal(await selected.first().evaluate(el => el.classList.contains('is-inspected')), true);
            assert.equal(await day.inputValue(), '0');
            await fits(page);
            const filters = page.locator('[data-statistics-filters]');
            const toggle = page.locator('[data-statistics-toggle]');
            assert.equal(await filters.isHidden(), true);
            await toggle.press('Enter');
            const period = page.getByLabel('Period', {exact:true});
            assert.equal(await period.evaluate(el => el === document.activeElement), true);
            await period.press('Escape');
            assert.equal(await toggle.evaluate(el => el === document.activeElement), true);
            assert.equal(await filters.isHidden(), true);
            assert.equal(requests.length, before, 'Inspecting dates never transmits a request');
            await reader.getByRole('link', {name:'View this day only'}).press('Enter');
            await page.waitForURL(url => url.searchParams.get('end') === '2026-10-01');
            assert.equal(page.url(), saved.replace('end=2026-10-02','end=2026-10-01') + '&range_start=2026-10-01&range_end=2026-10-02');
            assert.deepEqual(await page.locator('.stats-value').allTextContents(), ['0','0']);
            assert.equal(await day.count(), 0, 'Single days do not offer previous and next samples within the chart');
            assert.equal(await page.locator('.stats-peak').count(), 0);
            await open('ready');
            assert.equal(await day.inputValue(), '5');
            const ticks = page.locator('.stats-ticks span');
            assert.deepEqual(await ticks.allTextContents(), ['Sun 1','Mon 2','Tue 3','Wed 4','Thu 5','Fri 6','Sat 7']);
            assert.equal(await ticks.nth(5).isVisible(), true);
            const baselines = await ticks.locator('small').evaluateAll(labels => labels.map(el => el.getBoundingClientRect().top));
            assert.equal(new Set(baselines).size, 1, 'Keep all date labels aligned');
            assert.equal(await page.locator('.stats-spark').count(), 2);
            assert.match(await page.locator('.stats-peak').innerText(), /Fri, 6 Nov/);
            assert.equal(await page.locator('#statistics-traffic-table').evaluate(el => el.open), false);
            await page.getByRole('link', {name:'Go to the Traffic data table'}).press('Enter');
            assert.equal(await page.locator('#statistics-traffic-table').evaluate(el => el.open && el === document.activeElement), true);
            await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
            await page.locator('#statistics-paired-days summary').press('Enter');
            await page.locator('#statistics-visitor-comparison summary').press('Enter');
            await toggle.press('Enter');
            await fits(page);
            await page.emulateMedia({forcedColors:'active'});
            await fits(page);
        });
    }

    test('Inspecting a gap shows unavailable values without inventing a comparison or a ranking', async t => {
        const {page, open, requests} = await session(t, chromium, {viewport:{width:320,height:900}});
        await open('partial');
        const day = page.getByLabel('Inspect traffic by day');
        await day.selectOption('2');
        assert.deepEqual(await page.locator('[data-day-caption] dd').allTextContents(), ['Unavailable','Unavailable']);
        assert.equal(await page.locator('.stats-peak,.stats-spark,[data-day-reference],.stats-chart-wrap.is-paired').count(), 0);
        assert.equal(await page.locator('[data-day-report]').getAttribute('href'), null);
        await open('saved-compare', report + '?period=custom&start=2026-10-01&end=2026-10-31&timezone=UTC');
        assert.equal(await page.locator('.stats-chart:not(.stats-chart-prior) .stats-day').count(), 31);
        const before = requests.length;
        await day.press('Home');
        assert.deepEqual(await page.locator('[data-day-caption] dd').allTextContents(), ['0','0']);
        assert.equal(await page.locator('[data-day-report]').isVisible(), true);
        await day.press('End');
        assert.deepEqual(await page.locator('[data-day-caption] dd').allTextContents(), ['Unavailable','Unavailable']);
        assert.equal(await page.locator('[data-day-report]').getAttribute('href'), null);
        assert.equal(requests.length, before);
        await fits(page);
        await open('empty');
        assert.equal(await page.locator('.stats-legend span').innerText(), '0 views on every verified day');
        assert.equal(await page.locator('.stats-peak,.stats-spark,.stats-bar').count(), 0);
        assert.deepEqual(await page.locator('[data-day-caption] dd').allTextContents(), ['0','0','No change']);
        await open('custom-hosting');
        assert.equal(await day.count(), 0);
        assert.equal(await page.locator('.stats-peak,.stats-spark').count(), 0);
        await page.getByRole('link', {name:'Statistics for custom websites'}).press('Enter');
        assert.equal(await page.locator('#statistics-custom-hosting').evaluate(el => el === document.activeElement), true);
    });

    for (const [width,colorScheme] of [[320,'dark'],[1440,'light']]) {
        test('A delayed chart enhancement preserves the focused native day link at '+width+'px', async t => {
            const {page, requests} = await session(t, chromium, {viewport:{width,height:900},colorScheme});
            const held = Promise.withResolvers();
            const gate = Promise.withResolvers();
            await page.route('**/assets/statistics-filters.js*', async route => {
                held.resolve();
                await gate.promise;
                await route.fulfill({contentType:'text/javascript',
                    body:readFileSync(new URL('../../public/assets/statistics-filters.js',import.meta.url))});
            },{times:1});
            await page.goto(saved,{waitUntil:'commit'});
            await held.promise;
            const table = page.locator('#statistics-traffic-table');
            const zero = table.getByRole('link',{name:/^2026-10-01.*open day report/});
            const expected = saved.replace('end=2026-10-02','end=2026-10-01') + '&range_start=2026-10-01&range_end=2026-10-02';
            try {
                await zero.waitFor();
                assert.equal(await table.evaluate(el => el.open),true);
                assert.equal(await zero.getAttribute('href'),new URL(expected).pathname+new URL(expected).search);
                await zero.focus();
                assert.equal(await zero.evaluate(el => el === document.activeElement),true);
            } finally {
                gate.resolve();
                await page.waitForLoadState('load');
            }
            await page.getByLabel('Inspect traffic by day').waitFor();
            assert.equal(await table.evaluate(el => el.open),true);
            assert.equal(await zero.evaluate(el => el === document.activeElement),true);
            assert.deepEqual(await table.locator('tbody tr').first().locator('td').allTextContents(),['0','0']);
            assert.deepEqual(requests.filter(url=>url.startsWith(report)),[saved]);
            await page.evaluate(()=>document.documentElement.style.fontSize='200%');
            await fits(page);
            await page.keyboard.press('Enter');
            await page.waitForURL(expected);
            assert.deepEqual(await page.locator('.stats-value').allTextContents(),['0','0']);
        });
    }

    test('Open any verified saved day from the native traffic table without scripts', async t => {
        const {page, open} = await session(t, chromium, {viewport:{width:320,height:900}, javaScriptEnabled:false});
        const table = page.locator('#statistics-traffic-table');
        const partial = saved.replace('end=2026-10-02','end=2026-10-03');
        await open('saved-compare', partial);
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        const zero = table.getByRole('link', {name:/^2026-10-01.*open day report/});
        assert.equal(await table.getByRole('link').count(), 2, 'Link verified zero and nonzero dates only');
        assert.equal(await table.getByRole('row', {name:/2026-10-03/}).getByRole('link').count(), 0);
        const previous = page.locator('#statistics-previous-daily');
        await previous.getByText('Previous period daily totals', {exact:true}).press('Enter');
        await previous.locator('table').waitFor();
        assert.equal(await previous.getByRole('link').count(), 2, 'Only verified comparison days, including zero');
        assert.equal(await previous.getByRole('row', {name:/2026-09-28/}).getByRole('link').count(), 0);
        const previousZero = previous.getByRole('link', {name:/^2026-09-30.*open day report/});
        const priorReport = report + '?period=custom&start=2026-09-30&end=2026-09-30&timezone=UTC&range_start=2026-10-01&range_end=2026-10-03&range_table=previous';
        assert.equal(await previousZero.getAttribute('href'), new URL(priorReport).pathname + new URL(priorReport).search);
        await fits(page);
        await previousZero.press('Enter');
        await page.waitForURL(priorReport);
        const back = page.getByRole('link', {name:'Back to the original date range',exact:true});
        const returnTo = new URL(partial);
        assert.equal(await back.getAttribute('href'), returnTo.pathname + returnTo.search + '&table=previous#statistics-previous-daily');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(), ['0','0']);
        assert.equal(await page.locator('#statistics-previous-daily a').count(), 0, 'Do not chain single-day reports');
        await open('saved-compare', partial);
        await fits(page);
        await zero.press('Enter');
        await page.waitForURL(saved.replace('end=2026-10-02','end=2026-10-01') + '&range_start=2026-10-01&range_end=2026-10-03');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(), ['0','0']);
        assert.equal(await table.getByRole('link').count(), 0, 'No self-link in a one-day report');
        await open('ready');
        assert.equal(await table.getByRole('link').count(), 0, 'Synthetic chart rows are not saved reports');
    });

    test('Open exact days from the saved page-view comparison without scripts', async t => {
        const {page, open} = await session(t, chromium, {viewport:{width:320,height:900}, javaScriptEnabled:false});
        await open('saved-compare', saved);
        const comparison = page.locator('#statistics-paired-days');
        await comparison.getByText('Compare page views day by day', {exact:true}).press('Enter');
        const links = comparison.getByRole('link');
        assert.equal(await links.count(), 4, 'Both verified dates from each period are actionable');
        await fits(page);
        const previousZero = links.filter({hasText:'2026-09-30'});
        await previousZero.press('Enter');
        await page.waitForURL(report + '?period=custom&start=2026-09-30&end=2026-09-30&timezone=UTC&range_start=2026-10-01&range_end=2026-10-02&range_table=paired');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(), ['0','0']);
        assert.equal(await comparison.getByRole('link').count(), 0, 'A one-day view does not chain links');
        await open('ready');
        assert.equal(await comparison.getByRole('link').count(), 0, 'Synthetic dates do not link to saved reports');
    });

    test('Statistics day reports return to the exact previous or comparison table without scripts', async t => {
        const {page, open} = await session(t, chromium, {viewport:{width:320,height:900}, javaScriptEnabled:false});
        for (const [id, selector] of [['previous','statistics-previous-daily'],['paired','statistics-paired-days']]) {
            await open('saved-compare', saved);
            const table = page.locator('#'+selector);
            await table.locator('summary').press('Enter');
            await table.getByRole('link',{name:/^2026-09-30.*open day report/}).press('Enter');
            const back = page.getByRole('link',{name:'Back to the original date range',exact:true});
            const expected = new URL(saved);
            expected.searchParams.set('table', id);
            expected.hash = selector;
            assert.equal(await back.getAttribute('href'),expected.pathname+expected.search+expected.hash);
            await back.press('Enter');
            await page.waitForURL(expected.href);
            // Document load can precede native fragment focus on the restored table.
            // Wait for the actual browser condition without triggering focus in the test.
            await page.locator('#'+selector+'[open]:focus').waitFor({state:'visible'});
            assert.equal(await table.evaluate(el => el.open && el === document.activeElement),true);
            await table.locator('table').waitFor();
            await fits(page);
        }
        const day = saved.replace('start=2026-10-01','start=2026-10-02')+'&range_start=2026-10-01&range_end=2026-10-02';
        await open('saved-compare',day+'&range_table='+encodeURIComponent('https://example.test/'));
        const back = page.getByRole('link',{name:'Back to the original date range',exact:true});
        const range = new URL(saved);
        assert.equal(await back.getAttribute('href'),range.pathname+range.search+'#statistics-traffic-table');
    });

    test('A saved peak and the exact table work without scripts, including doubled text', async t => {
        const {page, open} = await session(t, chromium, {viewport:{width:320,height:900}, javaScriptEnabled:false});
        await open('saved-compare', saved);
        await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%', 'important'));
        assert.equal(await page.locator('[data-day-controls]').isHidden(), true);
        assert.equal(await page.locator('#statistics-filters').isVisible(), true);
        assert.equal(await page.locator('#statistics-traffic-table table').isVisible(), true);
        await fits(page);
        await page.getByRole('link',{name:'Open day report', exact:true}).press('Enter');
        await page.waitForURL(url => url.searchParams.get('start') === '2026-10-02');
        assert.equal(page.url(), saved.replace('start=2026-10-01','start=2026-10-02') + '&range_start=2026-10-01&range_end=2026-10-02');
        assert.deepEqual(await page.locator('.stats-value').allTextContents(), ['12','18']);
    });
}
