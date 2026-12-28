import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {readFileSync} from 'node:fs';
import {createInterface} from 'node:readline';
import {resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';
import {after, before} from 'node:test';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
export const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN1cAAAAASUVORK5CYII=', 'base64');
export const webp = readFileSync(new URL('../../public/assets/builder-demos/studio-hero-thumb.webp', import.meta.url));
export let browser;
before(async () => { browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium'}); });
after(async () => { await browser?.close(); });

export async function environment(t, options = {}) {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./media-workspace-fixture.php', import.meta.url))]);
    const completion = once(child, 'exit');
    const lines = createInterface({input: child.stdout, crlfDelay: Infinity})[Symbol.asyncIterator]();
    let errors = '';
    child.stderr.on('data', bytes => { errors = (errors + bytes).slice(-65536); });
    t.after(async () => { child.stdin.end(); const [code] = await completion; assert.equal(code, 0, errors); });
    const first = await lines.next();
    assert.equal(first.done, false, errors);
    const ready = JSON.parse(first.value);
    assert.equal(ready.ready, true);
    let pending = Promise.resolve();
    const control = value => {
        const result = pending.then(async () => {
            child.stdin.write(JSON.stringify(value) + '\n');
            const line = await lines.next();
            assert.equal(line.done, false, errors);
            return JSON.parse(line.value).result;
        });
        pending = result.catch(() => {});
        return result;
    };
    const context = await browser.newContext({viewport: {width: 390, height: 950}, ...options});
    context.setDefaultTimeout(7000);
    t.after(() => context.close());
    const unexpected = [];
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        if (url.origin === ready.origin && ['/assets/store-product-card.css', '/assets/store-product-card.js'].includes(url.pathname)) {
            return route.fulfill({
                contentType: url.pathname.endsWith('.js') ? 'text/javascript' : 'text/css',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
            });
        }
        if (url.origin === ready.origin) return route.continue();
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
            return route.fulfill({contentType: 'text/css', body: bootstrap});
        }
        unexpected.push(url.href); return route.abort();
    });
    t.after(() => assert.deepEqual(unexpected, []));
    const login = async (email = 'media-owner@example.test') => {
        // A revoked actor can still have cookies after a denied request. Do not let
        // a restored fixture actor silently resume that session instead of signing in.
        await context.clearCookies();
        const response = await context.request.get(ready.origin + '/login', {maxRedirects: 0});
        assert.equal(response.status(), 200);
        const csrf = (await response.text()).match(/name="_csrf" value="([a-f0-9]+)"/)?.[1];
        assert.ok(csrf);
        const result = await context.request.post(ready.origin + '/login', {form: {_csrf: csrf, email, password: 'media-fixture-password'}, maxRedirects: 0});
        assert.equal(result.status(), 302);
        assert.match(result.headers().location, /^\/(?:dashboard|admin)$/);
        return csrf;
    };
    await login();
    const page = await context.newPage();
    const csrf = async () => {
        const result = await context.request.get(ready.origin + '/services/10/media');
        assert.equal(result.status(), 200);
        return (await result.text()).match(/name="_csrf" value="([a-f0-9]+)"/)[1];
    };
    const upload = async ({name = 'Garden.png', mimeType = 'image/png', bytes = png, token, description = 'A garden in spring.', extra = {}} = {}) => context.request.post(
        ready.origin + '/services/10/media', {multipart: {_csrf: token ?? await csrf(), alt_text: description, ...extra,
            asset: {name, mimeType, buffer: bytes}}, maxRedirects: 0});
    return {page, context, control, origin: ready.origin, ready, login, upload, csrf};
}

export async function fits(page) {
    // The next document is observable before its render-blocking styles finish loading.
    await page.waitForLoadState('load');
    const width = await page.evaluate(() => {
        const documentWidth = document.documentElement.scrollWidth;
        const viewport = innerWidth;
        if (documentWidth <= viewport) return {documentWidth, viewport, outside: []};
        const outside = [...document.body.querySelectorAll('*')].map(element => {
            const bounds = element.getBoundingClientRect();
            return {tag: element.localName, class: element.getAttribute('class') ?? '', right: Math.round(bounds.right)};
        }).filter(element => element.right > viewport)
            .sort((a, b) => b.right - a.right)
            .slice(0, 12);
        return {documentWidth, viewport, outside};
    });
    assert.ok(width.documentWidth <= width.viewport, `Horizontal overflow: ${JSON.stringify(width)}`);
}
