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
        $fixture->pdo->exec('PRAGMA query_only=ON');
        echo json_encode($fixture->dispatch('GET', $argv[1]), JSON_THROW_ON_ERROR);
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
            assert.ok(['/admin', '/admin/alerts/100'].includes(url.pathname), url.pathname);
            visits.push(url.pathname);
            const [status, headers, body] = JSON.parse(execFileSync('php', ['-r', render, url.pathname, fixture], {cwd: root}));
            assert.equal(status, 200);
            assert.match(headers['Cache-Control'], /no-store/);
            assert.doesNotMatch(body, /PRIVATE|SQLSTATE|Job #10 failed permanently/);
            // A disabled script context cannot reliably insert a style through the browser API.
            // Apply the same user text enlargement in the fixture document before navigation.
            const textSize = scale !== 1 && !scripts
                ? body.replace('</head>', '<style>html {font-size:' + 100 * scale + '% !important}</style></head>')
                : body;
            if (scale !== 1 && !scripts) assert.notEqual(textSize, body);
            return route.fulfill({body: textSize, contentType: 'text/html'});
        });
        await page.goto(origin + '/admin');
        if (scale !== 1 && scripts) await page.addStyleTag({content: 'html {font-size:' + 100 * scale + '% !important}'});
        const panel = page.getByRole('region', {name: 'Recent activity'});
        const button = name => panel.getByRole('button', {name, exact: true});
        const ids = type => panel.locator('[data-record="' + type + '"]:visible').evaluateAll(els => els.map(el => el.dataset.id));
        return {page, panel, button, ids, visits, input: panel.getByRole('searchbox')};
    }

    for (const [width, theme, scale, scripts] of [[320, 'light', 2, false], [1440, 'dark', 1, true]]) {
        test(`Release readiness shows local declarations without implying release acceptance at ${width}px ${theme}`, {timeout: 20000}, async t => {
            const {page, visits} = await open(t, {width, theme, scale, scripts});
            const readiness = page.getByRole('region', {name: 'Release readiness'});
            const rows = readiness.getByRole('list', {name: 'Local release declarations'}).getByRole('listitem');
            assert.equal(await rows.count(), 4);
            assert.match(await rows.nth(0).innerText(), /Hosting activation\s+Held/);
            assert.match(await rows.nth(1).innerText(), /Service lifecycle\s+Incomplete/);
            assert.match(await rows.nth(2).innerText(), /Full-site recovery\s+Incomplete/);
            assert.match(await rows.nth(3).innerText(), /Card settlement\s+Not configured/);
            assert.match(await readiness.innerText(), /does not authorize release/);
            assert.equal(await readiness.locator('form, button').count(), 0);
            await page.getByRole('link', {name: 'Release readiness', exact: true}).press('Enter');
            assert.equal(await readiness.evaluate(el => el.id), 'admin-release-readiness');
            assert.deepEqual(await readiness.getByRole('link').evaluateAll(els => els.map(el => el.getAttribute('href'))),
                ['/admin/services', '/admin/jobs', '/admin/certificates/expiring', '/admin/mail/failed-mailboxes', '/admin/support']);
            assert.equal(await readiness.evaluate(el => el.scrollWidth <= el.clientWidth + 2), true);
            if (scale === 2) assert.equal(await page.locator('html').evaluate(el => getComputedStyle(el).fontSize), '32px');
            assert.equal(await readiness.getByRole('link').evaluateAll(els => els.every(el => el.getBoundingClientRect().height >= 44)), true);
            assert.deepEqual(visits, ['/admin']);
        });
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
}
