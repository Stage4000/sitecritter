import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const origin = 'https://audit.example.test';
const root = fileURLToPath(new URL('../..', import.meta.url));
const render = String.raw`
    require 'tests/bootstrap.php';
    require 'tests/Support/AdminAuditHistoryFixture.php';
    $fixture = Tests\Support\adminAuditHistoryFixture();
    try {
        $fixture->pdo->exec('PRAGMA query_only=ON');
        parse_str($argv[1], $query);
        echo json_encode($fixture->dispatch('GET', '/admin/audit', [], $query), JSON_THROW_ON_ERROR);
    } finally {
        $fixture->close();
    }
`;

export function registerAuditHistoryCases(getBrowser) {
    async function open(t, { width = 390, theme = 'light', scale = 1, forcedColors = 'none' } = {}) {
        const page = await getBrowser().newPage({ viewport: { width, height: 920 }, javaScriptEnabled: false, colorScheme: theme, forcedColors });
        t.after(() => page.close());
        page.setDefaultTimeout(5000);
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({ path: process.env.FORMS_BOOTSTRAP_CSS });
            }
            if (url.origin !== origin || route.request().method() !== 'GET') return route.abort();
            if (url.pathname === '/admin/audit') {
                const [status, headers, body] = JSON.parse(execFileSync('php', ['-r', render, url.search.slice(1)], { cwd: root }));
                return route.fulfill({ status, headers, body });
            }
            if (['/assets/app.css', '/assets/panel-product.css', '/assets/admin-audit.css'].includes(url.pathname)) {
                const css = readFileSync(resolve(root, 'public' + url.pathname), 'utf8');
                return route.fulfill({ contentType: 'text/css', body: css + '\nhtml{font-size:' + scale * 100 + '%}' });
            }
            if (url.pathname === '/assets/scenes/sitecritter-guide-red-v2-512.webp') {
                return route.fulfill({ path: resolve(root, 'public' + url.pathname) });
            }
            return route.abort();
        });
        await page.goto(origin + '/admin/audit');
        return page;
    }

    async function checkLayout(page) {
        const issues = await page.locator('.site-audit').evaluate(root => {
            const issues = [];
            if (document.documentElement.scrollWidth > innerWidth || root.scrollWidth > root.clientWidth) issues.push('Horizontal overflow');
            for (const el of root.querySelectorAll('input,select,button,a,summary')) {
                const bounds = el.getBoundingClientRect();
                if (!bounds.height) continue;
                if (bounds.height < 44 || bounds.left < 0 || bounds.right > innerWidth) issues.push(el.outerHTML.slice(0, 100));
            }
            return issues;
        });
        assert.deepEqual(issues, []);
        assert.doesNotMatch(await page.content(), /PRIVATE_/);
    }

    async function follow(page, control, params, hash = '#audit-results') {
        const query = new URLSearchParams(params).toString();
        const target = origin + '/admin/audit' + (query ? '?' + query : '') + hash;
        await control.focus();
        await Promise.all([page.waitForURL(target), control.press('Enter')]);
        // WebKit can apply native fragment focus after the no-script navigation completes.
        await page.locator(hash + ':focus').waitFor({state: 'visible'});
        assert.equal(await page.evaluate(() => document.activeElement.id), hash.slice(1));
    }

    for (const options of [
        { width: 320, theme: 'dark' }, { width: 320, theme: 'light', scale: 2 },
        { width: 768, theme: 'dark', forcedColors: 'active' }, { width: 1200, theme: 'light' },
    ]) {
        test(`No-script audit filtering, paging and history shortcuts at ${options.width}px ${options.theme}`, async t => {
            const page = await open(t, options);
            const form = page.getByRole('search', { name: 'Audit log' });
            const events = page.locator('.site-audit-event');
            const results = page.locator('#audit-results');
            const filters = { q: 'DNS authoritative synced', entity: 'domain', entity_id: '30', actor: '4' };
            await checkLayout(page);
            assert.equal(await events.count(), 50);
            await form.getByLabel('Action or event number').fill(filters.q);
            await page.keyboard.press('Tab');
            assert.equal(await form.getByLabel('Entity type').evaluate(el => el === document.activeElement), true);
            await form.getByLabel('Entity type').selectOption(filters.entity);
            await form.getByLabel('Entity ID').fill(filters.entity_id);
            await form.getByLabel('Actor ID').fill(filters.actor);
            await follow(page, form.getByRole('button', { name: 'Find events' }), {...filters,recorded_from:'',recorded_through:''}, '#audit-filters');
            assert.equal(await results.getByRole('heading', { name: 'Matching events' }).isVisible(), true);
            assert.equal(await events.first().locator('.site-audit-event-id').textContent(), 'Event #204');
            await follow(page, results.getByRole('link', { name: 'Older events' }), { ...filters, before: '106' });
            assert.equal(await events.first().locator('.site-audit-event-id').textContent(), 'Event #104');
            assert.equal(await form.getByLabel('Actor ID').inputValue(), '4');
            assert.equal(await form.getByLabel('Entity type').inputValue(), 'domain');
            await checkLayout(page);
            await follow(page, page.locator('.site-audit-footer').getByRole('link', { name: 'Older events' }), { ...filters, before: '6' });
            assert.deepEqual(await events.locator('.site-audit-event-id').allTextContents(), ['Event #4', 'Event #2']);
            assert.equal(await results.getByRole('link', { name: 'Older events' }).count(), 0);
            await follow(page, results.getByRole('link', { name: 'Newer events' }), { ...filters, after: '4' });
            const details = events.first().locator('details');
            await details.locator('summary').press('Enter');
            assert.deepEqual(await details.locator('dd').allTextContents(), ['dns.authoritative_synced', '#10', 'example.org']);
            assert.equal(await page.locator('.site-audit pre').count(), 0);
            await checkLayout(page);
            await follow(page, details.getByRole('link', { name: 'All events for Domain #30' }), { entity: 'domain', entity_id: '30' });
            assert.equal(await events.first().locator('.site-audit-event-id').textContent(), 'Event #206');
            await events.nth(1).locator('summary').press('Space');
            await follow(page, events.nth(1).getByRole('link', { name: 'All events by actor #4' }), { actor: '4' });
            assert.equal(await events.first().locator('.site-audit-event-id').textContent(), 'Event #207');
            await follow(page, results.getByRole('link', { name: 'Clear filters' }), {}, '#audit-filters');
            assert.equal(await form.getByLabel('Actor ID').inputValue(), '');
            await checkLayout(page);
        });
    }

    test('Exact events, empty results and rejected queries have distinct recovery paths', async t => {
        const page = await open(t);
        const search = page.getByLabel('Action or event number');
        const lookup = q => follow(page, search, { q, entity: '', entity_id: '', actor: '', recorded_from:'',recorded_through:'' }, '#audit-filters');
        await search.fill('#205');
        await lookup('#205');
        assert.equal(await page.locator('.site-audit-event').count(), 1);
        assert.equal(await page.locator('.site-audit-event script').count(), 0);
        await search.fill('contextneedle');
        await lookup('contextneedle');
        assert.equal(await page.getByRole('heading', { name: 'No matching events' }).isVisible(), true);
        await search.fill('#0');
        await lookup('#0');
        assert.equal(await search.getAttribute('aria-invalid'), 'true');
        assert.match(await page.getByRole('alert').innerText(), /event number like #42/);
        assert.equal(await page.locator('.site-audit-event').count(), 0);
        assert.equal(await page.getByRole('heading', { name: 'No events recorded yet' }).count(), 0);
        await checkLayout(page);
    });

    test('Recorded calendar dates combine with audit filters and preserve exact paging without scripts', async t=>{
        const page=await open(t,{width:320,theme:'dark',scale:2});
        const form=page.getByRole('search',{name:'Audit log'});
        const from=form.getByLabel('From date',{exact:true}),through=form.getByLabel('Through date',{exact:true});
        const submit=form.getByRole('button',{name:'Find events'});
        const dates={recorded_from:'2026-12-13',recorded_through:'2026-12-13'};
        await from.fill(dates.recorded_from);await through.fill(dates.recorded_through);
        await form.getByLabel('Actor ID').fill('4');
        await follow(page,submit,{q:'',entity:'',entity_id:'',actor:'4',...dates},'#audit-filters');
        const events=page.locator('.site-audit-event');
        assert.equal(await events.count(),50);
        const older=page.locator('#audit-results').getByRole('link',{name:'Older events'});
        const target=new URL(await older.getAttribute('href'),origin);
        assert.equal(target.searchParams.get('recorded_from'),dates.recorded_from);
        assert.equal(target.searchParams.get('recorded_through'),dates.recorded_through);
        assert.equal(target.searchParams.get('actor'),'4');
        await follow(page,older,Object.fromEntries(target.searchParams));
        assert.equal(await from.inputValue(),dates.recorded_from);
        assert.equal(await through.inputValue(),dates.recorded_through);
        await checkLayout(page);
        await from.fill('2026-12-14');
        await follow(page,submit,{q:'',entity:'',entity_id:'',actor:'4',recorded_from:'2026-12-14',recorded_through:'2026-12-13'},'#audit-filters');
        assert.equal(await through.getAttribute('aria-invalid'),'true');
        assert.match(await page.getByRole('alert').innerText(),/end date on or after the start date/);
        assert.equal(await events.count(),0);
        await through.fill('2026-12-14');
        await follow(page,submit,{q:'',entity:'',entity_id:'',actor:'4',recorded_from:'2026-12-14',recorded_through:'2026-12-14'},'#audit-filters');
        assert.ok(await page.getByRole('heading',{name:'No matching events'}).isVisible());
        await follow(page,page.getByRole('link',{name:'Clear filters'}),{},'#audit-filters');
        assert.equal(await from.inputValue(),'');
        assert.equal(await through.inputValue(),'');
        assert.equal(await events.count(),50);
        await checkLayout(page);
    });
}
