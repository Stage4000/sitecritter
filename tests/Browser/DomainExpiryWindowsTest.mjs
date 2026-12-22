import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const cwd = fileURLToPath(new URL('../..', import.meta.url));
const origin = 'https://staff.example.test';
const path = '/admin/domains/expiring';
const styles = [process.env.FORMS_BOOTSTRAP_CSS, resolve(cwd, 'public/assets/app.css'),
    resolve(cwd, 'public/assets/panel-product.css')].map(file => readFileSync(file, 'utf8')).join('\n');

function render(query) {
    return execFileSync(process.env.PHP_BINARY || 'php', ['-r', String.raw`
        require 'tests/bootstrap.php';
        require 'tests/Unit/DomainExpiryQueueTest.php';
        parse_str($argv[1], $query);
        $filter = App\Services\DomainExpiryQueue::filter($query['view'] ?? null);
        $queue = App\Services\DomainExpiryQueue::listing(domain_expiry_windows_fixture(),
            new DateTimeImmutable('2026-12-08T01:00:00Z'), (int) ($query['page'] ?? 1), $filter);
        $template = 'admin/domain-expiry';
        $scope = new App\View\ViewScope($template, $queue + ['expiryFilter' => $filter]);
        require 'views/admin/domain-expiry.php';
    `, query], {cwd, encoding: 'utf8'});
}

test('Domain calendar filters use real saved dates across pages without scripts or registrar requests', async t => {
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN, args: ['--no-sandbox']});
    t.after(() => browser.close());
    const page = await browser.newPage({javaScriptEnabled: false, viewport: {width: 1200, height: 900}});
    const requests = [];
    await page.route('**/*', route => {
        const request = route.request(), url = new URL(request.url());
        if (url.origin !== origin || url.pathname !== path || request.method() !== 'GET') {
            requests.push(request.url());
            return route.abort();
        }
        const body = render(url.search.slice(1));
        assert.doesNotMatch(body, /PRIVATE|foreign-binding|<form/);
        return route.fulfill({contentType: 'text/html', body: '<!doctype html><meta charset="utf-8"><style>' +
            styles + '</style><body class="site-product-panel"><main id="sitecritter-app-main">' + body + '</main>'});
    });
    await page.goto(origin + path);
    const dates = page.getByRole('navigation', {name: 'Saved dates by time remaining'});
    const link = name => page.getByRole('link', {name, exact: true});
    const enter = async name => {
        const href = await link(name).getAttribute('href');
        await link(name).focus();
        await page.keyboard.press('Enter');
        await page.waitForURL(origin + href);
    };
    assert.equal(await dates.getByRole('link').count(), 4);
    assert.equal(await link('Before today 31').getAttribute('href'), path + '?view=passed');
    await enter('Before today 31');
    await enter('Next page');
    assert.equal(page.url(), origin + path + '?view=passed&page=2');
    assert.equal(await link('Before today 31').getAttribute('aria-current'), 'page');
    assert.equal(await link('Review domain record #39').getAttribute('href'), '/admin/services/20#domain-39');
    await enter('Today 2');
    assert.equal(page.url(), origin + path + '?view=today');
    assert.equal(await page.getByText('Due today', {exact: true}).count(), 2);
    await enter('Next 7 days 2');
    assert.equal(await page.getByText('Due tomorrow', {exact: true}).count(), 1);
    assert.equal(await page.getByText('Due in 7 days', {exact: true}).count(), 1);
    assert.equal(await page.locator('article').count(), 2);
    for (const [width, scale] of [[1200, 1], [768, 1], [390, 1], [320, 1], [320, 2]]) {
        await page.setViewportSize({width, height: 950});
        await page.emulateMedia({colorScheme: width < 500 ? 'dark' : 'light', forcedColors: scale > 1 ? 'active' : 'none'});
        await page.evaluate(scale => { document.documentElement.style.fontSize = scale * 100 + '%'; }, scale);
        assert.deepEqual(await dates.getByRole('link').evaluateAll(links => links.filter(link =>
            link.getBoundingClientRect().height < 44 || link.scrollWidth > link.clientWidth + 1).map(link => link.textContent)), []);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    }
    await enter('Days 8 to 30 3');
    assert.equal(await page.locator('article').count(), 3);
    assert.equal(await page.getByText('Due in 30 days', {exact: true}).count(), 2);
    await enter('Due or passed on record');
    assert.equal(page.url(), origin + path);
    assert.deepEqual(requests, []);
});
