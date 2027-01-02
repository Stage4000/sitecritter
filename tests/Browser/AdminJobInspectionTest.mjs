import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {after, before, test} from 'node:test';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {localUiResponse, snapshotUiAssets} from './screenshot-local-assets.mjs';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright-core');
const origin = 'https://jobs.example.invalid';
const root = fileURLToPath(new URL('../../', import.meta.url));
const assets = snapshotUiAssets(root);
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const responses = new Map();
let browser;
before(async () => { browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'}); });
after(async () => { await browser?.close(); });

// Every URL is served by the real protected GET dispatcher against an isolated
// read-only database. The changed case models a job leaving a filtered queue.
function response(url, changed, maintenance) {
    const key = maintenance + '/' + changed + url.pathname + url.search;
    if (!responses.has(key)) {
        const source = `
            require 'tests/bootstrap.php';
            require 'tests/Unit/AdminJobDetailViewTest.php';
            $fixture = $argv[4] === 'review' ? adminMaintenanceReviewFixture() : adminJobInspectionFixture();
            if ($argv[3] === 'changed') {
                $fixture->pdo->exec("UPDATE jobs SET status='running' WHERE id=60");
            }
            $fixture->pdo->exec('PRAGMA query_only=ON');
            parse_str($argv[2], $query);
            [$status, $headers, $body] = $fixture->dispatch('GET', $argv[1], query: $query);
            echo json_encode(compact('status', 'headers', 'body'), JSON_THROW_ON_ERROR);
        `;
        const result = spawnSync(process.env.PHP_BINARY || 'php', ['-r', source, url.pathname,
            url.search.slice(1), changed ? 'changed' : 'original', maintenance ? 'review' : 'ordinary'], {cwd: root, encoding: 'utf8'});
        assert.equal(result.status, 0, result.stderr);
        assert.equal(result.stderr, '');
        const saved = JSON.parse(result.stdout);
        assert.equal(saved.status, 200);
        assert.match(saved.headers['Cache-Control'], /private, no-store/);
        assert.doesNotMatch(saved.body, /PRIVATE_|payload_json|error_message/);
        responses.set(key, saved);
    }
    return responses.get(key);
}

async function session(t, {width = 390, scripts = true, scale = 1, theme = 'dark', forced = false, maintenance = false} = {}) {
    const context = await browser.newContext({
        viewport: {width, height: 920}, javaScriptEnabled: scripts, colorScheme: theme,
        reducedMotion: 'reduce', forcedColors: forced ? 'active' : 'none', serviceWorkers: 'block',
    });
    const unexpected = [];
    let changed = false;
    t.after(async () => { await context.close(); assert.deepEqual(unexpected, []); });
    await context.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        if (request.method() === 'GET') {
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({contentType: 'text/css', body: bootstrap});
            }
            if (url.origin === origin && url.pathname === '/favicon.ico') return route.fulfill({status: 204});
            if (url.origin === origin && /^\/admin\/jobs(?:\/[1-9]\d*)?$/.test(url.pathname)) {
                const {headers, body} = response(url, changed, maintenance);
                return route.fulfill({headers: {'content-type': 'text/html', ...headers}, body});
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
    page.setDefaultTimeout(5000);
    page.on('pageerror', e => unexpected.push(e.message));
    return {page, changeStatus() { changed = true; }};
}

async function activate(page, name) {
    const target = page.getByRole('link', {name, exact: true});
    await target.focus();
    assert.ok(await target.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44));
    await Promise.all([page.waitForNavigation({waitUntil: 'load'}), page.keyboard.press('Enter')]);
}

async function fits(page) {
    // A clipped table can leave the document width unchanged. Check each
    // displayed record and control, including its containing scroll region.
    const clipped = await page.evaluate(() => {
        const issues = [];
        if (document.documentElement.scrollWidth > innerWidth) issues.push('page');
        const heading = document.querySelector('.site-job-hero h1');
        if (heading && heading.offsetHeight > parseFloat(getComputedStyle(heading).lineHeight) + 1) issues.push('split title');
        const table = document.querySelector('.site-job-table-region');
        if (table && table.scrollWidth > table.clientWidth + 1) issues.push('table');
        for (const el of document.querySelectorAll('.site-admin :is(td, a, select, button, input, summary, li, dd, .site-job-sweep-heading)')) {
            const rect = el.getBoundingClientRect();
            if (!rect.width || !rect.height) continue;
            if (rect.left < -1 || rect.right > innerWidth + 1
                || (!el.matches('input, select') && el.scrollWidth > el.clientWidth + 1)) {
                issues.push(el.tagName + ' ' + el.textContent.trim().slice(0, 38));
            }
        }
        return issues.slice(0, 5);
    });
    assert.deepEqual(clipped, []);
}

test('The queue remembers the submitted filters and task, returning keyboard focus to the inspected job', async t => {
    const {page} = await session(t);
    await page.goto(origin + '/admin/jobs');
    await activate(page, 'Failed jobs');
    const tasks = page.getByLabel('Filter these jobs by task');
    await tasks.selectOption('service.provision');
    assert.equal(await page.locator('[data-job-row]:visible').count(), 2);
    assert.equal(await page.locator('[data-job-count]').textContent(), 'Service setup · 2 of 4 shown');
    // Unsaved edits to Find jobs must not become the return destination.
    await page.getByLabel('Job number', {exact: true}).fill('56');
    await page.locator('#job-status').selectOption('running');
    await activate(page, 'Job #60');
    assert.equal(await page.locator('.job-next-check h2').textContent(), 'Prepare website runtime');
    await activate(page, 'See failed step');
    assert.equal(await page.evaluate(() => document.activeElement.id), 'job-step-1');
    await activate(page, 'Back to jobs');
    assert.equal(await page.locator('#job-status').inputValue(), 'failed');
    assert.equal(await page.locator('#job-reference').inputValue(), '');
    assert.equal(await tasks.inputValue(), 'service.provision');
    assert.equal(await page.evaluate(() => document.activeElement.id), 'job-60');
    await activate(page, 'Job #58');
    await page.goBack();
    assert.equal(await tasks.inputValue(), 'service.provision');
    await tasks.focus();
    await page.keyboard.press('Home');
    assert.equal(await page.locator('[data-job-row]:visible').count(), 4);
});

test('If the job has left the list, offer an exact lookup without selecting another row', async t => {
    const {page, changeStatus} = await session(t);
    await page.goto(origin + '/admin/jobs?job_status=failed');
    await page.locator('#job-type').selectOption('service.provision');
    await activate(page, 'Job #60');
    changeStatus();
    await activate(page, 'Back to jobs');
    assert.ok(await page.locator('[data-job-lookup]').evaluate(el => el === document.activeElement));
    await activate(page, 'Find #60 in any status');
    assert.equal(await page.locator('[data-job-row]').count(), 1);
    assert.equal(await page.locator('.site-job-table-region .status-pill').textContent(), 'Running');
    await activate(page, 'Job #60');
    assert.equal(await page.locator('.job-next-check').count(), 0);
    await activate(page, 'Back to jobs');
    assert.equal(await page.locator('#job-reference').inputValue(), '60');
    assert.equal(await page.evaluate(() => document.activeElement.id), 'job-60');
});

test('A long legacy task stays plain text and preserves a large record number on return', async t => {
    const {page} = await session(t, {width: 320, scale: 2});
    const id = '9223372036854775807';
    const task = 'legacy.'.repeat(14) + '<b>sample</b>';
    await page.goto(origin + '/admin/jobs');
    await page.locator('#job-type').selectOption(task);
    assert.equal(await page.locator('[data-job-row]:visible').count(), 1);
    assert.equal(await page.locator('[data-job-count] b').count(), 0);
    assert.equal(await page.locator('[data-job-count]').textContent(), task + ' · 1 of 50 shown');
    assert.ok(!page.url().includes('legacy'));
    await fits(page);
    await activate(page, 'Job #' + id);
    assert.ok(!page.url().includes('legacy'));
    assert.equal(await page.locator('.job-record-heading h1').innerText(), 'Job #' + id);
    await fits(page);
    await activate(page, 'Back to jobs');
    assert.equal(await page.locator('#job-type').inputValue(), task);
    assert.equal(await page.evaluate(() => document.activeElement.id), 'job-' + id);
});

test('A direct job link never trusts a supplied return destination', async t => {
    const {page} = await session(t);
    for (const query of ['?from=//outside.invalid', '?from=failed&from=all', '?from=failed%23other']) {
        await page.goto(origin + '/admin/jobs/59' + query);
        assert.equal(await page.locator('[data-job-back]').getAttribute('href'), '/admin/jobs#job-59');
        assert.match(await page.locator('.job-next-check').innerText(), /Private details are withheld/);
    }
});

for (const scripts of [false, true]) {
    test('Recover a mismatched filter and inspect saved failures by keyboard, scripts ' + scripts, async t => {
        const {page} = await session(t, {scripts, width: 320, scale: 2, forced: true});
        await page.goto(origin + '/admin/jobs?job=60&job_status=queued');
        await fits(page);
        await activate(page, 'Find #60 in any status');
        await activate(page, 'Job #60');
        await fits(page);
        for (const [id, count] of [['job-attempts', 2], ['job-steps', 1]]) {
            const checkbox = page.locator('input[aria-controls="' + id + '"]');
            await checkbox.focus();
            await page.keyboard.press('Space');
            const rows = page.locator('#' + id + ' li:visible');
            assert.equal(await rows.count(), count);
            assert.ok(await rows.evaluateAll(elements => elements.every(el => el.hasAttribute('data-issue'))));
            await page.keyboard.press('Space');
            assert.equal(await rows.count(), count + 1);
        }
        await activate(page, 'Saved references');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'job-references');
        await activate(page, 'Back to job summary');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'job-heading');
        await activate(page, 'Back to jobs');
        await fits(page);
    });
}

for (const width of [320, 390, 768, 1200, 1440]) {
    for (const scale of [1, 2]) {
        test('Job records remain readable at ' + width + 'px and ' + scale * 100 + '% text', async t => {
            const {page} = await session(t, {width, scale, theme: scale === 1 ? 'light' : 'dark'});
            await page.goto(origin + '/admin/jobs');
            assert.equal(await page.locator('[data-job-row]:visible').count(), 50);
            await fits(page);
            await page.locator('.site-job-sweeps summary').press('Enter');
            await fits(page);
            await activate(page, 'Job #60');
            await fits(page);
        });
    }
}

for (const [width, scale, scripts, theme] of [
    [320, 2, false, 'light'], [390, 1, true, 'dark'],
    [768, 2, true, 'light'], [1440, 1, false, 'dark'],
]) {
    test('Scheduled work keeps the blocked job and its attempt history reachable at ' + width + 'px', async t => {
        const {page} = await session(t, {width, scale, scripts, theme, maintenance: true});
        await page.goto(origin + '/admin/jobs');
        const summary = page.locator('#job-maintenance-summary');
        assert.match(await summary.innerText(), /3 to review\s+4 of 8 tasks with a queue record/);
        const toggle = page.locator('.site-job-sweeps summary');
        assert.equal(await toggle.getAttribute('aria-describedby'), 'job-maintenance-summary');
        assert.equal(await page.locator('[data-job-row="56"] .site-job-limit').innerText(), 'Attempt limit reached');
        assert.equal(await page.locator('[data-job-row="54"] .site-job-limit').count(), 0);
        await fits(page);
        await toggle.press('Enter');
        const first = page.locator('.site-job-sweeps li').first();
        assert.match(await first.innerText(), /Daily backups/);
        assert.match(await first.innerText(), /worker cannot claim/);
        assert.doesNotMatch(await first.innerText(), /Eligible/);
        assert.equal(await page.locator('.site-job-sweeps li.needs-review').count(), 3);
        assert.equal(await page.locator('.site-job-sweeps li').count(), 4);
        assert.match(await page.locator('.site-job-missing-sweeps').innerText(), /Registrar status/);
        await fits(page);
        await page.keyboard.press('Tab');
        const inspect = page.getByRole('link', {name: 'Inspect sweep #56', exact: true});
        assert.ok(await inspect.evaluate(el => el === document.activeElement));
        await activate(page, 'Inspect sweep #56');
        assert.equal(new URL(page.url()).pathname, '/admin/jobs/56');
        assert.match(await page.locator('#job-limit-title').innerText(), /cannot pick up/);
        await fits(page);
        await page.getByRole('link', {name: 'Review attempts', exact: true}).press('Enter');
        await page.waitForURL('**/jobs/56#job-attempt-log');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'job-attempt-log');
        assert.equal(await page.getByRole('heading', {name: 'Attempt 3', exact: true}).count(), 1);
        await page.goto(origin + '/admin/jobs?job_status=queued');
        assert.equal(await page.locator('#job-maintenance-summary').count(), 0);
        assert.equal(await page.locator('.site-job-limit').count(), 1);
        await fits(page);
    });
}
