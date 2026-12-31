import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { createServer } from 'node:http';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import { registerArticleSectionCases } from './article-section-cases.mjs';
import { registerBlogMagazineCases } from './blog-magazine-cases.mjs';
import { registerBlogLookbookCases } from './blog-lookbook-cases.mjs';
import { registerBlogChronicleCases } from './blog-chronicle-cases.mjs';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const origin = 'https://blog.example.test', base = '/services/10/articles';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, width, js = true, theme = 'light', attachment = '') {
    const child = spawn(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./blog-structured-body-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let errors = '', pending = Promise.resolve(); child.stderr.on('data', bytes => { errors += bytes; });
    const completion = once(child, 'exit'); assert.equal(JSON.parse((await lines.next()).value).ready, true);
    const fixture = input => {
        const next = pending.then(async () => { child.stdin.write(JSON.stringify(input) + '\n'); const line = await lines.next(); assert.equal(line.done, false, errors); return JSON.parse(line.value); });
        pending = next.catch(() => {}); return next;
    };
    const context = await browser.newContext({ javaScriptEnabled: js, viewport: { width, height: 950 }, colorScheme: theme });
    if (js) await context.addInitScript(theme => { try { localStorage.setItem('sitecritter:appearance', theme); } catch {} }, theme);
    const pageErrors = []; context.on('page', page => page.on('pageerror', error => pageErrors.push(error.message)));
    const requests = [];
    // A mocked response on a new tab can render JSON instead of reaching the
    // browser's download manager. Serve only this attachment over loopback,
    // with the actual PHP response headers and bytes from the same session.
    let documentOrigin = origin;
    if (attachment) {
        const server = createServer(async (request, response) => {
            if (request.method !== 'GET' || request.url !== attachment || 'http://' + request.headers.host !== documentOrigin) {
                response.writeHead(404).end();
                return;
            }
            try {
                const result = await fixture({method:'GET', path:attachment, headers:{HTTP_ACCEPT:request.headers.accept || ''}});
                requests.push({method:'GET', path:attachment, response:result});
                response.writeHead(result.status, result.headers).end(result.body);
            } catch (error) {
                pageErrors.push(error.message);
                response.writeHead(500).end();
            }
        });
        t.after(() => new Promise(resolve => {
            server.close(resolve);
            server.closeAllConnections();
        }));
        server.listen(0, '127.0.0.1');
        await once(server, 'listening');
        documentOrigin = 'http://127.0.0.1:' + server.address().port;
    }
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
        assert.equal(url.origin, documentOrigin, 'Every request is fulfilled offnetwork');
        if (attachment && request.method() === 'GET' && url.pathname + url.search === attachment) {
            return route.continue();
        }
        const assets = ['app.css', 'panel-product.css', 'article-body.css', 'article-body.js', 'article-draft.js', 'article-text-limits.js', 'media-picker.js', 'blog-layout-save.js'];
        if (url.pathname.startsWith('/assets/')) {
            const name = url.pathname.slice(8); assert.ok(assets.includes(name), `Unregistered asset ${name}`);
            return route.fulfill({ contentType: name.endsWith('.css') ? 'text/css' : 'text/javascript', body: readFileSync(new URL('../../public/assets/' + name, import.meta.url)) });
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        const response = await fixture({ method: request.method(), path: url.pathname + url.search, postData: request.postData() || '', headers: {HTTP_ACCEPT: request.headers().accept || ''} });
        requests.push({ method: request.method(), path: url.pathname + url.search, response });
        if (response.headers.Location) {
            assert.ok([302, 303].includes(response.status));
            return route.fulfill({ status: 200, contentType: 'text/html', headers: { refresh: `0;url=${new URL(response.headers.Location, url)}` }, body: '' });
        }
        return route.fulfill({ status: response.status, headers: { 'Content-Type': 'text/html; charset=utf-8', ...response.headers }, body: response.binary ? Buffer.from(response.binary, 'base64') : response.body });
    });
    t.after(async () => {
        for (const page of context.pages()) await page.close();
        await context.unrouteAll({ behavior: 'wait' }); await context.close(); await pending;
        child.stdin.end(); const [code] = await completion; assert.equal(code, 0, errors); assert.equal(errors, ''); assert.deepEqual(pageErrors, []);
    });
    const page = await context.newPage(); page.setDefaultTimeout(5000);
    return { page, context, fixture, requests, origin: documentOrigin };
}
async function focusWithKeyboard(page, target, activate = 'Enter', direction = 'Tab') {
    const budget = await page.locator('a[href],button,input,select,textarea,summary,[tabindex]').count() + 3;
    for (let i = 0; i < budget && !(await target.evaluate(el => document.activeElement === el)); ++i) await page.keyboard.press(direction);
    assert.ok(await target.evaluate(el => document.activeElement === el), 'Control reachable with the keyboard');
    if (activate !== 'Space') assert.ok(await target.evaluate(el => el.getBoundingClientRect().height >= 44), 'Actions have a 44px target');
}
async function keyboard(page, target, activate = 'Enter') {
    await focusWithKeyboard(page, target, activate);
    await page.keyboard.press(activate);
}
async function checkInlinePhoto(preview, javascript) {
    const photo = preview.locator('.article-body-structured img');
    await photo.waitFor();
    await photo.scrollIntoViewIfNeeded();
    await preview.waitForLoadState('load');
    if (javascript) await photo.evaluate(el => el.decode());
    // Firefox with scripting disabled loads the image but never settles
    // decode(). Verify actual painted pixels of the 160 × 100 StudioPhoto.
    assert.deepEqual(await photo.evaluate(el => {
        const canvas = document.createElement('canvas');
        canvas.width = el.naturalWidth;
        canvas.height = el.naturalHeight;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(el, 0, 0);
        return [el.complete, canvas.width, canvas.height, ctx.getImageData(80, 50, 1, 1).data[3]];
    }), [true, 160, 100, 255]);
}
async function fits(page) { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)); }
registerArticleSectionCases({environment, fits, origin, base});
registerBlogMagazineCases({test,assert,environment,keyboard,fits,origin,base});
registerBlogChronicleCases({test,assert,environment,keyboard,fits,origin,base});
registerBlogLookbookCases({test,assert,environment,keyboard,fits,origin,base});
async function add(page, label) {
    await keyboard(page, page.getByText('Add an article section', { exact: true }));
    await keyboard(page, page.getByRole('button', { name: 'Add ' + label, exact: true }));
    await page.getByRole('heading', { name: 'Your article sections', exact: true }).waitFor();
}
async function snapshot(page, name) {
    if (process.env.BLOG_BODY_SCREENSHOT_DIR) { mkdirSync(process.env.BLOG_BODY_SCREENSHOT_DIR, { recursive: true }); await page.screenshot({ path: resolve(process.env.BLOG_BODY_SCREENSHOT_DIR, name + '.png'), fullPage: true }); }
}

for (const mode of [{ width: 390, js: false, theme: 'light' }, { width: 1280, js: true, theme: 'dark' }]) {
    test(`author a complete structured article through native composition preview and checked release at ${mode.width}px ${mode.theme}`, { timeout: 90000 }, async t => {
        const downloadLocation = base + '/1/download?format=json';
        const { page, context, fixture, requests, origin } = await environment(t, mode.width, mode.js, mode.theme, downloadLocation);
        await page.goto(origin + base + '/new');
        await page.getByLabel('Article title', { exact: true }).fill('A native planning guide');
        await page.getByLabel('Your article', { exact: true }).fill('Original café words & <script>private()</script>');
        await keyboard(page, page.getByText('Headings, lists and inline photos', { exact: true }));
        await keyboard(page, page.getByRole('button', { name: 'Write with sections', exact: true }));
        await page.getByRole('heading', { name: 'Your article sections', exact: true }).waitFor();
        assert.equal(await page.getByLabel('Paragraph text for section 1', { exact: true }).inputValue(), 'Original café words & <script>private()</script>');
        assert.equal((await fixture({ path: base + '/new' })).state.website_articles.length, 0, 'Composing does not save');
        await add(page, 'section heading'); await page.getByLabel('Section heading text for section 2', { exact: true }).fill('A meaningful heading');
        await add(page, 'bullet list'); await page.getByLabel('Bullet list text for section 3', { exact: true }).fill('First authored item\nSecond authored item');
        await add(page, 'inline photo'); await page.getByLabel('Photo for section 4', { exact: true }).selectOption('1');
        await page.getByLabel('Photo description for section 4', { exact: true }).fill('Our reviewed planning photo');
        await page.getByLabel('Caption for section 4 (optional)', { exact: true }).fill('Keep this exact caption.');
        await keyboard(page, page.getByRole('button', { name: 'Save draft', exact: true }));
        await page.waitForURL(origin + base + '/1'); await page.getByRole('heading', { name: 'Edit article draft', exact: true }).waitFor();
        assert.equal(await page.locator('[name=revision]').inputValue(), '1');
        await fits(page);await snapshot(page, `editor-${mode.width}-${mode.theme}`);
        await page.getByLabel('Paragraph text for section 1', { exact: true }).fill('A newer private paragraph.');
        await keyboard(page, page.getByRole('button', { name: 'Save draft', exact: true }));
        await page.waitForURL(origin + base + '/1'); await page.locator('[name=revision][value="2"]').waitFor({state:'attached'});
        const source = await fixture({ path: downloadLocation }); const data = JSON.parse(source.body);
        assert.equal(source.headers['Content-Type'], 'application/json; charset=utf-8'); assert.equal(data.content.body.format, 1);
        assert.equal(data.content.body.blocks[3].caption, 'Keep this exact caption.');
        // Exercise the attachment from the editor before opening a second tab.
        // Keep a bounded transfer timeout separate from the keyboard focus checks.
        const downloadLink = page.getByRole('link', { name: 'Download saved article source (JSON)', exact: true });
        assert.equal(await downloadLink.getAttribute('download'), '');
        assert.equal(await downloadLink.getAttribute('target'), '_blank');
        assert.equal(await downloadLink.getAttribute('rel'), 'noopener');
        await focusWithKeyboard(page, downloadLink);
        const [download] = await Promise.all([
            page.waitForEvent('download', { timeout: 25_000 }),
            downloadLink.press('Enter'),
        ]);
        const served = requests.filter(record => record.method === 'GET' && record.path === downloadLocation);
        assert.equal(served.length, 1, 'Keyboard activation fetches the exact saved attachment once');
        assert.equal(served[0].response.status, 200);
        assert.equal(download.url(), origin + downloadLocation);
        assert.equal(download.suggestedFilename(), 'article-1-version-2.json');
        assert.deepEqual(JSON.parse(readFileSync(await download.path(),'utf8')).content.body,data.content.body);
        assert.equal(await page.getByLabel('Paragraph text for section 1',{exact:true}).inputValue(),'A newer private paragraph.');
        // Preview precedes the two download links. Move back to it without
        // making the author traverse the entire editor a second time.
        await focusWithKeyboard(page, page.getByRole('link', {name:'Preview saved draft (new tab)', exact:true}), 'Enter', 'Shift+Tab');
        const popup = context.waitForEvent('page');
        await page.keyboard.press('Enter');
        const preview = await popup; preview.setDefaultTimeout(5000); await preview.locator('.article-body-structured h2').waitFor();
        assert.equal(await preview.locator('.article-body-structured li').count(), 2); assert.equal(await preview.locator('.article-body-structured script').count(), 0);
        await checkInlinePhoto(preview, mode.js); assert.ok(await preview.locator('.article-body-structured img').evaluate(el => el.complete && el.naturalWidth > 0));
        await preview.evaluate(() => { document.documentElement.style.fontSize = '200%'; }); await fits(preview); await snapshot(preview, `preview-${mode.width}-${mode.theme}-200`);
        await page.goto(origin + base + '/1/versions/1'); await page.getByRole('heading', { name: 'Review saved version 1', exact: true }).waitFor();
        assert.equal(await page.locator('.article-body-structured h2').last().innerText(), 'A meaningful heading');
        await page.getByRole('checkbox', { name: 'Yes, use this saved version as my new draft.', exact: true }).check();
        await keyboard(page, page.getByRole('button', { name: 'Restore as a new draft', exact: true })); await page.waitForURL(origin + base + '/1');
        await page.locator('[name=revision][value="3"]').waitFor({state:'attached'});
        assert.equal(await page.getByLabel('Paragraph text for section 1', { exact: true }).inputValue(), 'Original café words & <script>private()</script>');
        const copy = await fixture({ path: base + '/new?from_article=1&from_version=3' }); assert.equal(copy.status, 200); assert.ok(copy.body.includes('Keep this exact caption.'));
        await preview.goto(origin + base + '/1/preview'); await keyboard(preview, preview.getByRole('link', { name: 'Review Blog release', exact: true }));
        await preview.getByRole('heading', { name: 'Review Blog release', exact: true }).waitFor();
        await keyboard(preview, preview.getByText('Read this article version', { exact: true }));
        await checkInlinePhoto(preview, mode.js);
        const imageUrl = await preview.locator('.article-body-structured img').getAttribute('src'); assert.match(imageUrl, /preview_release=[a-f0-9]{64}&photo=[a-f0-9]{64}\.png&revision=3/);
        await preview.evaluate(() => { document.documentElement.style.fontSize = '200%'; }); await fits(preview); await snapshot(preview, `release-${mode.width}-${mode.theme}-200`);
        await preview.getByRole('checkbox', { name: 'I reviewed the layout, article versions and addresses in this release.', exact: true }).check();
        await keyboard(preview, preview.getByRole('button', { name: 'Select checked release', exact: true }));
        await preview.getByText('This release is already selected.', { exact: true }).waitFor();
        const selected = await fixture({ path: base + '/1' }); assert.equal(selected.state.website_articles.length, 1); assert.ok(selected.selected);
        const publicHtml = Buffer.from(selected.selected.files['blog/a-native-planning-guide/index.html'], 'base64').toString('utf8');
        assert.match(publicHtml, /<h2>A meaningful heading<\/h2>/); assert.match(publicHtml, /<ul><li>First authored item/); assert.match(publicHtml, /Keep this exact caption/);
        assert.equal(JSON.parse(selected.selected.manifestJson).format, 4);
        await preview.goto(origin + base + '/1/versions/3');
        await preview.getByText(/Opening this page does not change your current draft or verify what is published/).waitFor();
        const reviewed = await fixture({path:base + '/1/versions/3'});
        assert.deepEqual(reviewed.state,selected.state);
        assert.deepEqual(reviewed.selected,selected.selected);
    });
}

for (const [width,over] of [[390,true],[1280,false]]) {
    test('Structured article body budget follows the native history-restored text at '+width+'px', async t=>{
        const {page,fixture,requests}=await environment(t,width,true,'dark');
        await page.goto(origin+base+'/new');
        await page.getByLabel('Article title',{exact:true}).fill('History budget');
        await page.getByLabel('Your article',{exact:true}).fill('Original draft');
        await page.getByText('Headings, lists and inline photos',{exact:true}).press('Enter');
        await page.getByRole('button',{name:'Write with sections',exact:true}).press('Enter');
        await page.getByRole('heading',{name:'Your article sections',exact:true}).waitFor();
        await page.getByRole('button',{name:'Save draft',exact:true}).press('Enter');
        await page.waitForURL(origin+base+'/1');
        await page.locator('[name=revision][value="1"]').waitFor({state:'attached'});
        const baseline=(await fixture({path:base+'/1'})).state;
        const postCount=requests.filter(request=>request.method==='POST').length;
        const input=page.getByLabel('Paragraph text for section 1',{exact:true});
        const budget=page.locator('[data-body-budget]');
        await budget.filter({hasText:'68 of 50,000 document bytes'}).waitFor();
        const body='Café 👋\n'+(over?'x'.repeat(50000):'Second line');
        const encoded=new TextEncoder().encode(JSON.stringify({format:1,blocks:[{type:'paragraph',text:body.replace(/\n/g,'\r\n')}]})).length;
        const expected=encoded.toLocaleString('en-US')+' of 50,000 document bytes across all sections'+(over?' — shorten the body before saving.':'.');
        await input.fill(body);
        assert.equal(await budget.innerText(),expected);
        assert.equal(await budget.getAttribute('data-over'),String(over));
        const back=page.getByRole('link',{name:'Back to saved drafts',exact:true});
        page.on('dialog',async dialog=>await dialog.accept());
        await Promise.all([page.waitForURL(origin+base),back.press('Enter')]);
        await page.goBack();
        await page.waitForURL(origin+base+'/1');
        await page.waitForLoadState('load');
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        assert.equal(await page.evaluate(()=>performance.getEntriesByType('navigation')[0]?.type),'back_forward');
        assert.equal(await input.inputValue(),body,'Native history restores the authored bytes');
        assert.equal(await budget.innerText(),expected);
        assert.equal(await budget.getAttribute('data-over'),String(over));
        assert.equal(await page.locator('[name=revision]').inputValue(),'1');
        assert.equal(requests.filter(request=>request.method==='POST').length,postCount);
        assert.deepEqual((await fixture({path:base+'/1'})).state,baseline);
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        await fits(page);
    });
}

test('private saved Blog versions explain exactly which image positions block restore without JavaScript', { timeout: 30000 }, async t => {
    const { page, fixture, requests } = await environment(t, 320, false);
    const initial = await fixture({path: base + '/1/versions/1', seedVersionPhotoCases: true});
    const guidance = page.locator('[data-version-photo-guidance]');
    const restore = page.getByRole('button',{name:'Restore as a new draft',exact:true});
    const neutral = page.getByText(/Opening this page does not change your current draft or verify what is published/);
    const expectations = [
        /^The cover photo is unavailable/,
        /^One or more photos in the article body are unavailable/,
        /^The cover photo and one or more photos in the article body are unavailable/,
        null,
    ];
    for (const [index, expected] of expectations.entries()) {
        const path = base + '/' + (index + 1) + '/versions/1';
        assert.equal((await page.goto(origin + path)).status(),200);
        await neutral.waitFor();
        const textLink = page.getByRole('link',{name:'Download text from version 1',exact:true});
        assert.equal(await textLink.getAttribute('href'),path+'/download');
        if (expected) {
            assert.match(await guidance.innerText(),expected);
            assert.match(await guidance.innerText(),/still download its text below/);
            assert.equal(await restore.count(),0);
        } else {
            assert.equal(await guidance.count(),0);
            assert.equal(await restore.isEnabled(),true);
        }
        await fits(page);
        assert.deepEqual(requests.findLast(record=>record.path===path).response.state,initial.state);
    }
    assert.equal(requests.some(record=>record.method!=='GET'),false);
});

test('stale native composition and failed saves retain every body field and never overwrite peer content', { timeout: 60000 }, async t => {
    const { page, fixture } = await environment(t, 320, false);
    await fixture({ path: base + '/1', seed: true }); await page.goto(origin + base + '/1');
    await page.getByLabel('Paragraph text for section 2', { exact: true }).fill('My retained body text');
    await fixture({ path: base + '/1', peer: true });
    await add(page, 'paragraph'); assert.equal(await page.locator('[name=revision]').inputValue(), '1');
    await keyboard(page, page.getByRole('button', { name: 'Save draft', exact: true }));
    await page.getByRole('alert').waitFor(); assert.equal(await page.getByLabel('Paragraph text for section 2', { exact: true }).inputValue(), 'My retained body text');
    let current = await fixture({ path: base + '/1' }); assert.equal(current.state.website_articles[0].revision, 2);
    assert.match(current.state.website_article_revisions[1].content_json, /Peer saved words must stay/);
    await page.goto(origin + base + '/1'); await page.getByLabel('Caption for section 6 (optional)', { exact: true }).fill('Keep my failed caption');
    const before = await fixture({ path: base + '/1', failAudit: true }); await keyboard(page, page.getByRole('button', { name: 'Save draft', exact: true }));
    await page.getByRole('alert').waitFor(); assert.equal(await page.getByLabel('Caption for section 6 (optional)', { exact: true }).inputValue(), 'Keep my failed caption');
    current = await fixture({ path: base + '/1' }); assert.deepEqual(current.state, before.state); await fits(page);
});

test('release reading surface reflows at 1280px dark with 200% text and a native keyboard Website menu', { timeout: 30000 }, async t => {
    const { page, fixture, requests } = await environment(t, 1280, true, 'dark');
    await fixture({ path: base + '/1', seed: true });
    await page.goto(origin + base + '/1/release');
    await page.getByRole('heading', { name: 'Review Blog release', exact: true }).waitFor();
    await keyboard(page, page.getByText('Read this article version', { exact: true }));
    const image = page.locator('.article-body-structured img');
    await image.waitFor({ state: 'visible' });
    await image.scrollIntoViewIfNeeded();
    await image.evaluate(el => el.decode());
    assert.ok(await image.evaluate(el => el.complete && el.naturalWidth > 0));
    const imageUrl = new URL(await image.getAttribute('src'), origin);
    const imageRequest = requests.find(request => request.path === imageUrl.pathname + imageUrl.search);
    assert.ok(imageRequest, 'The revealed image was served through the actual private photo handler');
    assert.equal(imageRequest.response.status, 200);
    assert.equal(imageRequest.response.headers['Content-Type'], 'image/png');
    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
    const reading = page.locator('.article-body-structured');
    const measured = await reading.evaluate(el => {
        const font = parseFloat(getComputedStyle(document.documentElement).fontSize);
        return { width: el.getBoundingClientRect().width, font, requiredWidth: 16 * font };
    });
    console.log('200% release reading geometry', JSON.stringify(measured));
    await snapshot(page, 'release-1280-dark-200-reflow');
    assert.ok(measured.width >= measured.requiredWidth, `Reading surface needs 16em: ${JSON.stringify(measured)}`);
    const menu = page.locator('.site-navigation-compact');
    const summary = menu.locator('summary');
    assert.ok(await summary.isVisible(), 'Website navigation uses its native compact disclosure');
    assert.equal(await menu.evaluate(el => el.open), false);
    await keyboard(page, summary);
    assert.equal(await menu.evaluate(el => el.open), true);
    assert.ok(await menu.getByRole('link', { name: 'Articles', exact: true }).isVisible());
    await keyboard(page, summary);
    assert.equal(await menu.evaluate(el => el.open), false);
    const heading = reading.locator('h2').first();
    assert.equal(await heading.innerText(), 'Planning together');
    assert.ok(await heading.evaluate(el => {
        const text = el.firstChild;
        return [...text.textContent.matchAll(/\S+/g)].every(word => {
            const range = document.createRange(); range.setStart(text, word.index); range.setEnd(text, word.index + word[0].length);
            return range.getClientRects().length === 1;
        });
    }), 'Authored heading words stay intact');
    await fits(page);
});

test('native Enter saves structured sections and preserves leading newlines in text and captions', { timeout: 60000 }, async t => {
    const { page, fixture, requests } = await environment(t, 390, false, 'light');
    await page.goto(origin + base + '/new');
    await page.getByLabel('Article title', { exact: true }).fill('Native keyboard draft');
    await page.getByLabel('Your article', { exact: true }).fill('Starting text');
    await keyboard(page, page.getByText('Headings, lists and inline photos', { exact: true }));
    await keyboard(page, page.getByRole('button', { name: 'Write with sections', exact: true }));
    await page.getByRole('heading', { name: 'Your article sections', exact: true }).waitFor();
    await page.getByLabel('Paragraph text for section 1', { exact: true }).fill('\n<private> & words');
    await add(page, 'inline photo');
    await page.getByLabel('Photo for section 2', { exact: true }).selectOption('1');
    await page.getByLabel('Photo description for section 2', { exact: true }).fill('A photo');
    await page.getByLabel('Caption for section 2 (optional)', { exact: true }).fill('\n<caption> & words');
    await page.getByLabel('Article title', { exact: true }).focus();
    await page.keyboard.press('Enter');
    await page.waitForURL(origin + base + '/1');
    assert.equal((await page.getByLabel('Paragraph text for section 1', { exact: true }).inputValue()).replace(/\r\n/g, '\n'), '\n<private> & words');
    assert.equal((await page.getByLabel('Caption for section 2 (optional)', { exact: true }).inputValue()).replace(/\r\n/g, '\n'), '\n<caption> & words');
    const save = requests.findLast(item => item.method === 'POST' && item.path === base + '/new');
    assert.ok(save, 'Enter submitted the editor');
    const stored = await fixture({ path: base + '/1/download?format=json' });
    const blocks = JSON.parse(stored.body).content.body.blocks;
    assert.equal(blocks.length, 2, 'Enter did not remove or reorder sections');
    assert.equal(blocks[0].text.replace(/\r\n/g, '\n'), '\n<private> & words');
    assert.equal(blocks[1].caption.replace(/\r\n/g, '\n'), '\n<caption> & words');
});
