import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { localUiResponse, snapshotUiAssets } from './screenshot-local-assets.mjs';

const origin = 'https://activity.example.test';
const root = fileURLToPath(new URL('../..', import.meta.url));
const assets = snapshotUiAssets(root);
const render = String.raw`
    require 'tests/bootstrap.php';
    require 'tests/Support/AdminDashboardActivityFixture.php';
    $fixture = Tests\Support\adminDashboardActivityFixture();
    try {
        if ($argv[2] === 'unavailable') $fixture->pdo->exec('DROP TABLE operator_alert_triage_heads');
        if ($argv[2] === 'older') {
            for ($id = 100; $id < 108; ++$id) {
                $fixture->pdo->exec("INSERT INTO jobs VALUES ($id, 'service.provision', 'completed', '{}', 1, '2026-12-20 11:00:00')");
            }
        }
        if ($argv[2] === 'older-alerts') {
            foreach ([101,103,105] as $id) {
                $row = $fixture->service()->detail(1, $id)['alert'];
                $fixture->service()->act(1, $id, 'acknowledge', $row['revision'], $row['fingerprint'], null, true);
            }
            for ($id = 106; $id < 136; ++$id) {
                $fixture->insertAlert($id, 'acknowledged', 'info', 'job_queue', 11, '2026-10-31 11:08:14');
            }
        }
        $fixture->pdo->exec('PRAGMA query_only=ON');
        parse_str($argv[3], $query);
        echo json_encode($fixture->dispatch('GET', $argv[1], [], $query), JSON_THROW_ON_ERROR);
    } finally {
        $fixture->close();
    }
`;

export function registerAdminActivityCases(getBrowser) {
    async function open(t, {width = 1200, theme = 'light', scale = 1, forcedColors = 'none', fixture = '', scripts = true} = {}) {
        const page = await getBrowser().newPage({viewport: {width, height: 960}, colorScheme: theme,
            javaScriptEnabled: scripts, forcedColors});
        page.setDefaultTimeout(4500);
        const visits = [];
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(async () => {
            await page.close();
            assert.deepEqual(errors, []);
        });
        if (scripts) await page.addInitScript(theme => localStorage.setItem('sitecritter:appearance', theme), theme);
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            assert.equal(route.request().method(), 'GET');
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({body: readFileSync(process.env.FORMS_BOOTSTRAP_CSS), contentType: 'text/css'});
            }
            assert.equal(url.origin, origin);
            const local = localUiResponse(assets, origin, url, route.request().resourceType());
            if (local) return route.fulfill(local);
            assert.ok(['/admin', '/admin/alerts/100', '/admin/alerts'].includes(url.pathname), url.pathname);
            visits.push(url.pathname);
            const [status, headers, body] = JSON.parse(execFileSync('php', ['-r', render, url.pathname, fixture, url.search.slice(1)], {cwd: root}));
            assert.equal(status, 200);
            assert.match(headers['Cache-Control'], /no-store/);
            assert.doesNotMatch(body, /PRIVATE|SQLSTATE|Job #10 failed permanently/);
            return route.fulfill({body, contentType: 'text/html'});
        });
        await page.goto(origin + '/admin');
        if (scale !== 1) await page.addStyleTag({content: 'html {font-size:' + 100 * scale + '% !important}'});
        const panel = page.getByRole('region', {name: 'Recent activity'});
        const button = name => panel.getByRole('button', {name, exact: true});
        const ids = type => panel.locator('[data-record="' + type + '"]:visible').evaluateAll(els => els.map(el => el.dataset.id));
        return {page, panel, button, ids, visits, input: panel.getByRole('searchbox')};
    }

    test('Recent activity follows the exact failed job, includes resolved siblings, then restores search and keyboard focus', async t => {
        const {page, panel, button, ids, visits, input} = await open(t);
        assert.deepEqual(await ids('alert'), ['105', '104', '103', '102', '101', '100']);
        assert.deepEqual(await ids('job'), ['13', '12', '11', '10']);
        await button('Needs review').press('Space');
        assert.deepEqual(await ids('alert'), ['105', '104', '103', '102', '101']);
        assert.deepEqual(await ids('job'), ['13', '10']);
        await input.fill('SeRViCe setup');
        const related = button('See 2 related alerts for job #10');
        assert.deepEqual(await ids('alert'), ['103']);
        assert.deepEqual(await ids('job'), ['10']);
        assert.equal(await panel.locator('.admin-job-notice').isVisible(), false);
        await related.press('Enter');
        const back = button('Back to results');
        assert.equal(await back.evaluate(el => el === document.activeElement), true);
        assert.deepEqual(await ids('alert'), ['103', '100']);
        assert.deepEqual(await ids('job'), ['10']);
        assert.match(await panel.getByRole('status').innerText(), /2 alerts and 1 job/);
        await panel.getByText('Recorded details', {exact: false}).last().press('Enter');
        assert.match(await panel.locator('details[open]').innerText(), /First acknowledged/);
        await page.keyboard.press('Escape');
        assert.equal(await related.evaluate(el => el === document.activeElement), true);
        assert.equal(await button('Needs review').getAttribute('aria-pressed'), 'true');
        assert.equal(await input.inputValue(), 'SeRViCe setup');
        assert.deepEqual(await ids('alert'), ['103']);
        await button('Clear filters').press('Enter');
        assert.equal(await input.evaluate(el => el === document.activeElement), true);
        assert.equal(await panel.locator('.admin-job-notice').isVisible(), true);
        assert.deepEqual(visits, ['/admin']);
        await panel.getByRole('link', {name: 'Review alert #100'}).press('Enter');
        await page.getByRole('heading', {name: 'Alert #100', exact: true}).waitFor();
        assert.equal(await page.locator('.operator-alert-state-resolved').first().innerText(), 'Resolved');
        assert.deepEqual(visits, ['/admin', '/admin/alerts/100']);
    });

    test('Recent activity keeps exact numbers distinct and clears a zero-match search without leaving the page', async t => {
        const {panel, button, ids, input, visits} = await open(t, {width: 390, theme: 'dark'});
        await input.fill('#1');
        assert.equal(await panel.locator('.admin-activity-no-match:visible').count(), 2);
        assert.equal(await panel.getByRole('link', {name: 'View all jobs'}).isVisible(), true);
        await input.fill('#010');
        assert.deepEqual(await ids('alert'), ['103', '100']);
        assert.deepEqual(await ids('job'), ['10']);
        await input.press('Escape');
        await button('Linked').click();
        assert.deepEqual(await ids('alert'), ['105', '104', '103', '100']);
        assert.deepEqual(await ids('job'), ['13', '11', '10']);
        await button('Show together with job #11 for alert #104').click();
        assert.deepEqual(await ids('job'), ['11']);
        assert.deepEqual(await ids('alert'), ['104']);
        await panel.getByRole('link', {name: 'Jump to job'}).press('Enter');
        assert.equal(await panel.locator('#admin-recent-jobs').evaluate(el => el === document.activeElement), true);
        await button('Back to results').click();
        assert.equal(await button('Linked').getAttribute('aria-pressed'), 'true');
        await button('Clear filters').click();
        await input.fill('critical');
        assert.deepEqual(await ids('alert'), ['101']);
        assert.deepEqual(await ids('job'), []);
        assert.deepEqual(visits, ['/admin']);
    });

    test('Recent activity never pairs unrelated IDs or tasks and preserves links to older available jobs', async t => {
        const {panel, ids, button, input} = await open(t, {fixture: 'older'});
        assert.equal(await button('Linked').count(), 0);
        assert.equal(await panel.locator('[data-related]').count(), 0);
        await input.fill('#103');
        assert.deepEqual(await ids('alert'), ['103']);
        assert.deepEqual(await ids('job'), ['103']);
        assert.equal(await panel.getByRole('link', {name: 'Job #10', exact: true}).getAttribute('href'), '/admin/jobs/10');
        await input.press('Escape');
        assert.equal(await panel.locator('[href="/admin/jobs/999"]').count(), 0);
    });

    test('Recent activity keeps an unavailable queue separate from empty search results, including without scripts', async t => {
        for (const scripts of [true, false]) {
            const {panel, input} = await open(t, {fixture: 'unavailable', scripts, width: 320});
            if (scripts) {
                await input.fill('missing');
                assert.equal(await panel.locator('.admin-activity-no-match:visible').count(), 1);
                assert.doesNotMatch(await panel.getByRole('status').innerText(), /0 alerts/);
            } else {
                assert.equal(await input.count(), 0);
                assert.equal(await panel.locator('a[href="/admin/jobs/13"]').isVisible(), true);
            }
            assert.match(await panel.innerText(), /Alert status unavailable/);
            assert.equal(await panel.getByRole('link', {name: 'Open the alert queue'}).isVisible(), true);
        }
    });

    test('Recent activity controls and record links reflow in both themes, enlarged text and forced colors', async t => {
        for (const options of [{width: 320}, {width: 390, theme: 'dark'}, {width: 320, scale: 2}, {width: 768, scale: 2},
            {width: 1200, forcedColors: 'active'}, {width: 1440}]) {
            const {panel, button, input} = await open(t, options);
            const check = async () => {
                const overflow = await panel.evaluate(root => [root, ...root.querySelectorAll('button, li, a, label, .card, .card-body, [role="group"]')]
                    .filter(el => el.scrollWidth > el.clientWidth + 1)
                    .map(el => [el.tagName, el.className, el.scrollWidth, el.clientWidth]));
                assert.deepEqual(overflow, [], JSON.stringify({options, overflow}));
                assert.deepEqual(await panel.locator('button:visible, a:visible, input:visible, summary:visible')
                    .evaluateAll(els => els.filter(el => el.getBoundingClientRect().height < 44).map(el => el.innerText)), []);
            };
            await check();
            await input.fill('service');
            await check();
            await button('Show together with job #10 for alert #103').press('Enter');
            await check();
        }
    });

    for (const [width, theme, scripts, severity, id] of [
        [320, 'dark', false, 'critical', 101],
        [390, 'light', true, 'error', 105],
        [768, 'light', false, 'warning', 104],
        [1440, 'dark', true, 'critical', 101],
    ]) {
        test('Unresolved alert shortcuts reach older ' + severity + ' records at ' + width, async t => {
            const {page, panel, input, ids} = await open(t, {width, theme, scripts, fixture: 'older-alerts'});
            if (width === 320 || width === 768) {
                await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            }
            assert.match(await page.locator('a[href="/admin/alerts?state=open"]').innerText(), /\b0\b/);
            assert.deepEqual(await ids('alert'), ['135', '134', '133', '132', '131', '130', '129', '128']);
            if (scripts) {
                await input.fill('critical');
                assert.deepEqual(await ids('alert'), []);
            }
            const nav = panel.getByRole('navigation', {name: 'Unresolved alerts by severity'});
            for (const [label, count] of [['Critical', 1], ['Errors', 1], ['Warnings', 2]]) {
                const shortcut = nav.getByRole('link', {name: label + ' ' + count, exact: true});
                assert.ok(await shortcut.isVisible());
                // Keep the count on the same high-contrast ink in the no-script dark theme.
                assert.ok(await shortcut.evaluate(a => getComputedStyle(a).color === getComputedStyle(a.querySelector('strong')).color));
                assert.ok(await shortcut.evaluate(link => {
                    const box = link.getBoundingClientRect();
                    return box.height >= 44 && box.left >= 0 && box.right <= innerWidth && link.scrollWidth <= link.clientWidth + 1;
                }));
            }
            const link = nav.locator('a[href="/admin/alerts?severity=' + severity + '"]');
            await link.focus();
            assert.equal(await link.evaluate(a => a === document.activeElement), true);
            await page.keyboard.press('Enter');
            await page.waitForURL(origin + '/admin/alerts?severity=' + severity);
            assert.equal(await page.locator('#alert-state').inputValue(), 'unresolved');
            assert.equal(await page.locator('#alert-severity').inputValue(), severity);
            const list = page.getByRole('list', {name: 'Recorded alerts'});
            assert.equal(await list.getByRole('listitem').count(), severity === 'warning' ? 2 : 1);
            assert.equal(await list.locator('#alert-' + id).getAttribute('href'),
                '/admin/alerts/' + id + '?severity=' + severity);
            assert.match(await list.innerText(), /Acknowledged/);
        });
    }
}
