import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { readFileSync, mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS), origin = 'https://panel.example.invalid', path = '/services/10/forum/publication';
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' }); });
after(async () => { await browser?.close(); });

async function environment(t, width, javascript, theme) {
    const child = spawn('php', [fileURLToPath(new URL('./forum-publication-workflow-fixture.php', import.meta.url))]);
    const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    let stderr = '', pending = Promise.resolve(); child.stderr.on('data', data => { stderr += data; });
    const completion = once(child, 'exit');
    assert.equal(JSON.parse((await lines.next()).value).ready, true, stderr);
    const fixture = input => {
        const result = pending.then(async () => {
            child.stdin.write(JSON.stringify(input) + '\n');
            const line = await lines.next(); assert.equal(line.done, false, stderr);
            return JSON.parse(line.value);
        });
        pending = result.catch(() => {}); return result;
    };
    const context = await browser.newContext({ viewport: { width, height: 1000 }, javaScriptEnabled: javascript, colorScheme: theme });
    if (javascript) await context.addInitScript(theme => { try { localStorage.setItem('sitecritter:appearance', theme); } catch { /* Opaque popup document. */ } }, theme);
    const errors = [], responses = [], posts = [];
    context.on('page', page => page.on('pageerror', error => errors.push(error.message)));
    t.after(async () => {
        for (const page of context.pages()) await page.close();
        await context.unrouteAll({ behavior: 'wait' }); await context.close(); await pending;
        child.stdin.end(); assert.equal((await completion)[0], 0, stderr); assert.equal(stderr, ''); assert.deepEqual(errors, []);
    });
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') return route.fulfill({ contentType: 'text/css', body: bootstrap });
        assert.equal(url.origin, origin, 'No external request or provider call.');
        if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
        if (url.pathname.startsWith('/assets/')) return route.fulfill({ body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)),
            contentType: url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.js') ? 'text/javascript' : 'image/webp' });
        assert.match(url.pathname, /^\/(?:services\/10\/forum\/(?:publication(?:\/preview)?|appearance-preview)|community\/[a-f0-9]{32}(?:\/(?:categories|threads)\/[1-9][0-9]*)?)$/);
        if (request.method() === 'POST') posts.push(new URLSearchParams(request.postData()).get('action'));
        const result = await fixture({ method: request.method(), path: url.pathname + url.search,
            formEncoded: request.postData() || '', actor: url.pathname.startsWith('/community/') ? null : 1 });
        responses.push(result);
        if (result.headers.Location) return route.fulfill({ status: 200, contentType: 'text/html',
            headers: { refresh: '0; url=' + new URL(result.headers.Location, origin).href }, body: '' });
        return route.fulfill({ status: result.status, headers: { 'content-type': 'text/html', ...result.headers }, body: result.body });
    });
    const page = await context.newPage(); page.setDefaultTimeout(7000);
    return { page, context, fixture, responses, posts };
}
async function activate(page, target) {
    await page.keyboard.press('Tab');
    await target.focus();
    assert.equal(await target.evaluate(element => element === document.activeElement), true);
    assert.ok(await target.evaluate(element => {
        const style = getComputedStyle(element);
        return element.getBoundingClientRect().height >= 44 && (style.outlineStyle !== 'none' || style.boxShadow !== 'none');
    }), 'Named action is large and has visible keyboard focus.');
    const samePage = await target.evaluate(element => element.tagName !== 'A' || element.target !== '_blank');
    if (samePage) await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.keyboard.press('Enter')]);
    else await page.keyboard.press('Enter');
}
async function fits(page) { assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'No horizontal overflow.'); }
async function capture(page, name, width, theme) {
    await fits(page);
    if (process.env.FORUM_PUBLICATION_SCREENSHOTS) {
        mkdirSync(process.env.FORUM_PUBLICATION_SCREENSHOTS, { recursive: true });
        const filename = name + '-' + width + '-' + theme;
        await page.screenshot({ path: resolve(process.env.FORUM_PUBLICATION_SCREENSHOTS, filename + '.png'), fullPage: true });
        writeFileSync(resolve(process.env.FORUM_PUBLICATION_SCREENSHOTS, filename + '.html'), await page.content());
    }
}
async function confirmPublish(page) {
    await page.getByRole('checkbox', { name: /I have reviewed this content and visitor address/ }).check();
    await activate(page, page.getByRole('button', { name: 'Publish public discussions', exact: true }));
    await page.getByRole('heading', { name: 'Current public copy', exact: true }).waitFor();
}
async function publicPrivacy(page) {
    assert.equal(await page.locator('script,form[method="post"],[data-panel-menu]').count(), 0);
    assert.equal(await page.locator('a[href^="/services/"],a[href^="/admin"]').count(), 0);
    const html = await page.content();
    for (const secret of ['PRIVATE HIDDEN REPLY', 'PRIVATE VISIBLE REPLY', 'PRIVATE REPORT EVIDENCE', 'PRIVATE MODERATION REASON',
        'PRIVATE UNSELECTED', 'PRIVATE OTHER SITE', 'PRIVATE OTHER ACCOUNT', 'Fixture owner', 'owner@example.invalid']) assert.ok(!html.includes(secret), secret);
    assert.equal(await page.evaluate(() => window.injected), undefined);
}

test('owner understands an empty Forum chooser without losing selections or making changes', { timeout: 60000 }, async t => {
    const { page, fixture, responses, posts } = await environment(t, 390, false, 'light');
    await page.goto(origin + path);
    const original = responses.at(-1);
    const review = page.getByRole('button', { name: 'Review public copy', exact: true });
    await page.goto(origin + path + '?before=1');
    assert.equal(await page.getByRole('heading', { name: 'No threads in this view' }).isVisible(), true);
    assert.equal(await review.isDisabled(), true);
    await activate(page, page.getByRole('button', { name: 'Newest threads', exact: true }));
    assert.equal(await review.isEnabled(), true);

    await page.locator('input[name="checked[]"][value="100"]').check();
    await page.getByLabel('Find thread titles').fill('No matching title');
    await activate(page, page.getByRole('button', { name: 'Search threads', exact: true }));
    assert.equal(await page.getByRole('heading', { name: 'No threads in this view' }).isVisible(), true);
    assert.equal(await page.getByRole('link', { name: 'Open private Forum' }).count(), 0);
    assert.equal(await page.getByText('1 of 50 selected', { exact: true }).isVisible(), true);
    assert.equal(await review.isEnabled(), true);
    assert.deepEqual(responses.at(-1).publications, original.publications);
    assert.deepEqual(responses.at(-1).audit, original.audit);
    assert.deepEqual(responses.at(-1).threads, original.threads);

    await fixture({ archiveOwnerCategories: true });
    assert.equal((await page.goto(origin + path)).status(), 200);
    assert.equal(await page.getByRole('heading', { name: 'No threads in active categories' }).isVisible(), true);
    assert.equal(await page.getByRole('link', { name: 'Open private Forum' }).getAttribute('href'), '/services/10/forum');
    assert.equal(await review.isDisabled(), true);
    assert.deepEqual(responses.at(-1).publications, original.publications);
    assert.deepEqual(responses.at(-1).audit, original.audit);
    assert.deepEqual(responses.at(-1).threads, original.threads);
    assert.deepEqual(posts, ['newest', 'browse']);
    const nonOwner = await fixture({ actor: 2 });
    assert.equal(nonOwner.status, 404);
    assert.doesNotMatch(nonOwner.body, /Open private Forum/);
});

for (const [width, javascript, theme] of [[390, false, 'light'], [1440, true, 'dark']]) {
    test('owner selects reviews previews publishes reads republishes and withdraws at ' + width + 'px ' + theme + ' JS ' + javascript, { timeout: 90000 }, async t => {
        const { page, context, fixture, responses } = await environment(t, width, javascript, theme);
        await fixture({ seedMany: true, fontPair: 'editorial' }); await page.goto(origin + path);
        assert.deepEqual(responses.at(-1).publications, []);
        await page.locator('input[name="checked[]"][value="226"]').check();
        await activate(page, page.getByRole('button', { name: 'Older threads', exact: true }));
        await page.getByText('1 of 50 selected', { exact: true }).waitFor();
        await page.locator('input[name="checked[]"][value="100"]').check();
        await page.getByLabel('Find thread titles', { exact: true }).fill('Welcome');
        await activate(page, page.getByRole('button', { name: 'Search threads', exact: true }));
        await page.getByText('2 of 50 selected', { exact: true }).waitFor();
        assert.equal(await page.locator('input[name="selected[]"][value="226"]').count(), 1);
        assert.equal(await page.locator('input[name="checked[]"][value="100"]').isChecked(), true);
        assert.deepEqual(responses.at(-1).publications, []);
        await capture(page, 'selection', width, theme);
        await activate(page, page.getByRole('button', { name: 'Review public copy', exact: true }));
        await page.getByRole('heading', { name: 'Visitor address', exact: true }).waitFor();
        const state = responses.at(-1);
        assert.equal(state.publications.length, 1); assert.equal(state.publications[0].state, 'private');
        const key = state.publications[0].public_key, publicUrl = origin + '/community/' + key;
        assert.match(key, /^[a-f0-9]{32}$/);
        assert.equal(await page.getByRole('link', { name: publicUrl, exact: true }).getAttribute('href'), publicUrl);
        assert.equal((await fixture({ path: '/community/' + key, actor: null })).status, 404);
        await capture(page, 'review', width, theme);
        const popup = context.waitForEvent('page');
        await activate(page, page.getByRole('link', { name: 'Open private reading preview (new tab)', exact: true }));
        const preview = await popup; await preview.getByRole('heading', { name: 'Community', exact: true }).waitFor();
        assert.equal(await preview.evaluate(() => window.opener), null);
        assert.match(await preview.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Georgia/);
        const previewRows = responses.at(-1).publications;
        await activate(preview, preview.getByRole('link', { name: 'Welcome <group>', exact: true }));
        await preview.getByRole('heading', { name: 'Welcome <group>', exact: true }).waitFor();
        await activate(preview, preview.getByRole('link', { name: 'Welcome <thread>', exact: true }));
        await preview.getByRole('heading', { name: 'Welcome <thread>', exact: true }).waitFor();
        assert.ok((await preview.getByRole('article').innerText()).includes('Opening <script>'));
        assert.equal(await preview.locator('script,form').count(), 0);
        await capture(preview, 'private-preview-thread', width, theme);
        assert.deepEqual(responses.at(-1).publications, previewRows, 'Preview navigation never changes a publication.');
        await preview.close(); await confirmPublish(page);
        assert.equal(responses.at(-1).publications[0].state, 'published');
        const visitor = await context.newPage(); await visitor.goto(publicUrl);
        await publicPrivacy(visitor); await capture(visitor, 'public-index', width, theme);
        assert.match(await visitor.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Georgia/);
        assert.equal(await visitor.getByText('Read-only community', { exact: true }).isVisible(), true);
        const expectedDiscussions = await visitor.locator('.threads .thread-link').count();
        assert.ok(expectedDiscussions > 0);
        const publicSearch = visitor.getByLabel('Search published discussions', { exact: true });
        await publicSearch.fill('NO SUCH PUBLIC DISCUSSION');
        await activate(visitor, visitor.getByRole('button', { name: 'Search', exact: true }));
        await visitor.getByText('0 matching discussions', { exact: true }).waitFor();
        const clearSearch = visitor.getByRole('link', { name: 'Clear search', exact: true });
        await activate(visitor, clearSearch);
        assert.equal(await publicSearch.inputValue(), '');
        assert.equal(await visitor.locator('.threads .thread-link').count(), expectedDiscussions);
        await publicSearch.fill('INJECTED=TRUE');
        await activate(visitor, visitor.getByRole('button', { name: 'Search', exact: true }));
        await visitor.getByText('1 matching discussion', { exact: true }).waitFor();
        await activate(visitor, visitor.getByRole('link', { name: 'Welcome <group>', exact: true }));
        assert.equal(await publicSearch.inputValue(), 'INJECTED=TRUE');
        await visitor.getByText('1 matching discussion', { exact: true }).waitFor();
        await capture(visitor, 'public-category', width, theme);
        assert.match(await visitor.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Georgia/);
        await activate(visitor, visitor.getByRole('link', { name: 'Welcome <thread>', exact: true }));
        assert.equal(await visitor.locator('main form').count(), 0);
        assert.equal(new URL(await visitor.getByRole('link', { name: 'Welcome <group>', exact: true }).getAttribute('href'), origin).searchParams.get('q'), 'INJECTED=TRUE');
        await publicPrivacy(visitor); await capture(visitor, 'public-thread', width, theme);
        assert.match(await visitor.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Georgia/);
        await fixture({ fontPair: 'humanist', privateEdit: { title: 'Changed private title', body: 'Changed private opening message' } });
        await visitor.reload(); await visitor.getByRole('heading', { name: 'Welcome <thread>', exact: true }).waitFor();
        assert.ok(!(await visitor.content()).includes('Changed private opening message'));
        assert.match(await visitor.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Georgia/);
        await page.goto(origin + path);
        await page.getByLabel('Find thread titles', { exact: true }).fill('Changed private');
        await activate(page, page.getByRole('button', { name: 'Search threads', exact: true }));
        await page.locator('.forum-opening-message > summary').filter({ hasText: 'Review or remove selected titles' }).press('Enter');
        await activate(page, page.getByRole('button', { name: 'Clear selection', exact: true }));
        await page.getByText('0 of 50 selected', { exact: true }).waitFor();
        await page.locator('input[name="checked[]"][value="100"]').check();
        await activate(page, page.getByRole('button', { name: 'Review public copy', exact: true }));
        await page.getByRole('heading', { name: 'Changed private title', exact: true }).waitFor();
        await confirmPublish(page); assert.equal(Number(responses.at(-1).publications[0].revision), 2);
        await visitor.reload(); await visitor.getByRole('heading', { name: 'Changed private title', exact: true }).waitFor();
        await visitor.getByText('Changed private opening message', { exact: true }).waitFor(); await publicPrivacy(visitor);
        assert.match(await visitor.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Trebuchet MS/);
        await page.locator('.forum-opening-message > summary').filter({ hasText: 'Withdraw public discussions' }).press('Enter');
        await page.getByRole('checkbox', { name: /Remove this public copy from visitor access/ }).check();
        await activate(page, page.getByRole('button', { name: 'Withdraw public discussions', exact: true }));
        await page.getByText(/Withdrawn\. The public address no longer/).waitFor();
        assert.equal(responses.at(-1).publications[0].state, 'withdrawn');
        await visitor.reload(); await visitor.getByRole('heading', { name: 'Reading area unavailable', exact: true }).waitFor();
        assert.equal(responses.at(-1).status, 404); await capture(page, 'withdrawn', width, theme);
    });
}

test('Anonymous Forum paging retains category search without JavaScript at 320px', { timeout: 60000 }, async t => {
    const { page, fixture, responses } = await environment(t, 320, false, 'dark');
    const setup = await fixture({ seedMany: true, publishPaginationFixture: true });
    const key = setup.publications[0].public_key;
    const category = origin + '/community/' + key + '/categories/30';
    await page.goto(category);
    await fits(page);
    assert.equal(await page.getByRole('navigation', { name: 'Discussion pages' }).count(), 1);
    assert.equal(await page.locator('.thread-link').count(), 12);
    assert.equal(await page.getByText('Page 1 of 3', { exact: true }).count(), 1);
    await page.getByLabel('Search published discussions', { exact: true }).fill('Paged discussion');
    await activate(page, page.getByRole('button', { name: 'Search', exact: true }));
    const first = await page.locator('.thread-link').allTextContents();
    const next = page.getByRole('link', { name: 'Next page', exact: true });
    assert.ok((await next.getAttribute('href')).endsWith('/categories/30?q=Paged%20discussion&page=2#discussion-results'));
    await activate(page, next);
    await page.getByText('Page 2 of 3', { exact: true }).waitFor();
    const second = await page.locator('.thread-link').allTextContents();
    assert.equal(second.length, 12);
    assert.equal(first.filter(name => second.includes(name)).length, 0);
    const discussion = page.locator('.thread-link').first();
    const discussionHref = new URL(await discussion.getAttribute('href'), origin);
    assert.equal(discussionHref.searchParams.get('page'), '2');
    assert.equal(discussionHref.searchParams.get('from'), 'category');
    await activate(page, discussion);
    await page.getByRole('heading', { name: second[0], exact: true }).waitFor();
    const back = page.getByRole('link', { name: 'Back to discussions, page 2', exact: true });
    assert.equal(await back.getAttribute('href'), '/community/' + key + '/categories/30?q=Paged%20discussion&page=2#discussion-results');
    await activate(page, back);
    await page.getByText('Page 2 of 3', { exact: true }).waitFor();
    assert.equal(await page.getByLabel('Search published discussions', { exact: true }).inputValue(), 'Paged discussion');
    assert.deepEqual(await page.locator('.thread-link').allTextContents(), second);
    assert.equal(await page.locator('#discussion-results').evaluate(el => el === document.activeElement), true);
    await activate(page, page.getByRole('link', { name: 'Next page', exact: true }));
    await page.getByText('Page 3 of 3', { exact: true }).waitFor();
    assert.equal(await page.locator('.thread-link').count(), 2);
    assert.equal(await page.getByRole('link', { name: 'Next page', exact: true }).count(), 0);
    await activate(page, page.getByRole('link', { name: 'Previous page', exact: true }));
    await page.getByText('Page 2 of 3', { exact: true }).waitFor();
    assert.deepEqual(await page.locator('.thread-link').allTextContents(), second);
    await fits(page); await publicPrivacy(page);
    await page.goto(origin + '/community/' + key);
    for (const width of [320, 768, 1200]) {
        await page.setViewportSize({ width, height: 1000 });
        await fits(page);
        assert.equal(await page.getByRole('heading', { name: 'Explore topics', exact: true }).count(), 1);
        assert.equal(await page.locator('.category-row').count() > 0, true);
        const columns = await page.locator('.grid').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length);
        assert.equal(columns, width >= 832 ? 2 : 1, 'The directory and discussions reflow at ' + width + 'px.');
    }
    assert.deepEqual(responses.at(-1).publications, setup.publications);
    assert.deepEqual(responses.at(-1).audit, setup.audit);
});

test('private Forum appearance samples use saved typography and keyboard links between synthetic screens', { timeout: 30000 }, async t => {
    const { page, fixture, responses } = await environment(t, 320, false, 'light');
    await fixture({ fontPair: 'editorial' });
    await page.goto(origin + '/services/10/forum/appearance-preview');
    const samples = page.locator('iframe[sandbox="allow-top-navigation-by-user-activation"]');
    assert.equal(await samples.count(), 3);
    for (const width of [320, 768, 1200]) {
        await page.setViewportSize({ width, height: 1000 });
        for (let i = 0; i < 3; i++) {
            const sample = samples.nth(i).contentFrame();
            assert.equal(await sample.locator('html').evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            assert.equal(await sample.locator('script,form').count(), 0);
        }
    }
    const index = samples.nth(0).contentFrame();
    assert.equal(await index.getByRole('heading', { name: 'Community', exact: true }).count(), 1);
    assert.match(await index.locator('h1').evaluate(el => getComputedStyle(el).fontFamily), /Georgia/);
    const categoryLink = index.getByRole('link', { name: 'Introductions', exact: true });
    await categoryLink.focus(); await page.keyboard.press('Enter');
    await page.waitForURL(/#sample-category$/);
    const category = samples.nth(1).contentFrame();
    assert.equal(await category.getByRole('heading', { name: 'Introductions', exact: true }).count(), 1);
    const threadLink = category.getByRole('link', { name: 'Welcome to the community', exact: true });
    await threadLink.focus(); await page.keyboard.press('Enter');
    await page.waitForURL(/#sample-thread$/);
    assert.equal(await samples.nth(2).contentFrame().getByRole('heading', { name: 'Welcome to the community', exact: true }).count(), 1);
    assert.deepEqual(responses.at(-1).publications, []);
    for (const privateText of ['PRIVATE HIDDEN REPLY', 'PRIVATE REPORT EVIDENCE', 'PRIVATE UNSELECTED TITLE']) {
        assert.ok(!(await page.content()).includes(privateText));
    }
});

test('stale and unknown outcomes retain selection and require a fresh explicit review', { timeout: 60000 }, async t => {
    const { page, context, fixture, responses, posts } = await environment(t, 390, true, 'dark');
    await page.goto(origin + path); await page.locator('input[name="checked[]"][value="100"]').check();
    await activate(page, page.getByRole('button', { name: 'Review public copy', exact: true }));
    await fixture({ privateEdit: { title: 'Changed before approval', body: 'New private source' } });
    await page.getByRole('checkbox', { name: /I have reviewed this content/ }).check();
    await activate(page, page.getByRole('button', { name: 'Publish public discussions', exact: true }));
    await page.getByRole('alert').filter({ hasText: 'changed' }).waitFor();
    assert.equal(responses.at(-1).status, 409);
    assert.equal(await page.locator('input[name="selected[]"][value="100"]').count(), 1);
    assert.equal(await page.getByRole('button', { name: 'Review public copy', exact: true }).isDisabled(), true);
    const popup = context.waitForEvent('page');
    await activate(page, page.getByRole('link', { name: 'Open a fresh selection copy (new tab)', exact: true }));
    const fresh = await popup; await fresh.getByRole('heading', { name: 'Public discussions', exact: true }).waitFor();
    await activate(fresh, fresh.getByRole('button', { name: 'Review public copy', exact: true }));
    await fresh.getByRole('heading', { name: 'Changed before approval', exact: true }).waitFor();
    await fixture({ commitFault: 'after' });
    await fresh.getByRole('checkbox', { name: /I have reviewed this content/ }).check();
    await activate(fresh, fresh.getByRole('button', { name: 'Publish public discussions', exact: true }));
    await fresh.getByRole('alert').filter({ hasText: 'outcome could not be confirmed' }).waitFor();
    assert.equal(responses.at(-1).status, 503); assert.equal(responses.at(-1).publications[0].state, 'published');
    assert.equal(await fresh.getByRole('button', { name: 'Review public copy', exact: true }).isDisabled(), true);
    assert.equal(await fresh.locator('input[name="selected[]"][value="100"]').count(), 1);
    assert.equal(posts.filter(action => action === 'publish').length, 2, 'No automatic publish retry.');
    await capture(fresh, 'unknown-outcome', 390, 'dark');
});

test('a fifty-first native choice is rejected while the prior fifty and private state are kept', { timeout: 60000 }, async t => {
    const { page, fixture, responses } = await environment(t, 390, false, 'light');
    await fixture({ seedMany: true, seedCount: 53 }); await page.goto(origin + path);
    for (let batch = 0; batch < 2; batch++) {
        for (const choice of await page.locator('input[name="checked[]"]').all()) await choice.check();
        await activate(page, page.getByRole('button', { name: 'Older threads', exact: true }));
    }
    await page.getByText('50 of 50 selected', { exact: true }).waitFor();
    await page.locator('input[name="checked[]"]').first().check();
    await activate(page, page.getByRole('button', { name: 'Search threads', exact: true }));
    await page.getByRole('alert').filter({ hasText: 'latest page choices were not applied' }).waitFor();
    assert.equal(responses.at(-1).status, 422);
    assert.equal(await page.locator('input[name="selected[]"]').count(), 50);
    assert.deepEqual(responses.at(-1).publications, []); await fits(page);
});

for(const fontPair of ['original','editorial'])for(const [width,scale,theme,js] of [[320,'200%','dark',false],[390,'200%','light',true],[768,'200%','dark',false],[1280,'200%','light',true],[320,'100%','light',true],[390,'100%','dark',false],[1440,'100%','light',false]])test('Anonymous Forum reader keeps directory, search and discussion words readable at '+width+'px '+scale+' '+fontPair,{timeout:45000},async t=>{
 const {page,fixture,responses,posts}=await environment(t,width,js,theme);
 await fixture({fontPair});
 const setup=await fixture({seedMany:true,publishPaginationFixture:true});
 const key=setup.publications[0].public_key,publicUrl=origin+'/community/'+key,measured=[];
 const measure=async state=>{
  await page.evaluate(scale=>document.documentElement.style.setProperty('font-size',scale,'important'),scale);
  await page.evaluate(()=>document.fonts.ready);
  const result=await page.locator('body').evaluate(root=>{
   const fragments=[],clipped=[],controls=[];
   for(const card of root.querySelectorAll('.masthead .shell,.reading-intro,.reading-search,.panel')){
    if(!card.checkVisibility())continue;
    const box=card.getBoundingClientRect(),style=getComputedStyle(card),capacity=card.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd);
    const walk=document.createTreeWalker(card,NodeFilter.SHOW_TEXT);
    while(walk.nextNode()){
     const node=walk.currentNode,el=node.parentElement;
     if(!el?.closest('h1,h2,h3,p,a,label,button,.row-number,.reading-kicker,.thread-meta')||!el.checkVisibility()||el.closest('[hidden],script,style,svg,[aria-hidden=true]'))continue;
     for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
      const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0),wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
      if(rects.length>1&&wordWidth<=innerWidth-24)fragments.push({word:word[0],lines:rects.length,wordWidth,capacity,owner:el.id||el.className||el.tagName});
      if(rects.some(r=>r.left<box.left-1||r.right>box.right+1||r.left<0||r.right>innerWidth))clipped.push({word:word[0],owner:el.id||el.className||el.tagName});
     }
    }
    for(const el of card.querySelectorAll('button,input')){
     if(!el.checkVisibility()||el.type==='hidden')continue;
     const rect=el.getBoundingClientRect();
     if(rect.width<24||rect.height<44||rect.left<box.left-1||rect.right>box.right+1)controls.push({control:el.id||el.textContent,w:rect.width,h:rect.height});
    }
   }
   const heading=root.querySelector('h1'),mast=root.querySelector('.masthead .shell'),mark=root.querySelector('.site-name');
   const marks=[...root.querySelectorAll('.row-number')].map(el=>{
    const box=el.getBoundingClientRect(),range=document.createRange();range.selectNodeContents(el);
    return el.checkVisibility()&&[...range.getClientRects()].every(r=>r.left>=box.left-1&&r.right<=box.right+1&&r.top>=box.top-1&&r.bottom<=box.bottom+1);
   });
   return {fragments,clipped,controls,marks,viewport:innerWidth,font:getComputedStyle(heading).fontFamily,
    rootFont:parseFloat(getComputedStyle(document.documentElement).fontSize),headingFont:parseFloat(getComputedStyle(heading).fontSize),
    shellPadding:parseFloat(getComputedStyle(mast).paddingInlineStart),mastWrap:getComputedStyle(mast).flexWrap,
    brandMark:getComputedStyle(mark,'::before').display};
  });
  measured.push({state,...result});
  await fits(page);await publicPrivacy(page);
 };
 await page.goto(publicUrl);await measure('index');
 assert.equal(await page.getByRole('heading',{name:'Community',exact:true}).count(),1);
 await page.goto(publicUrl+'/categories/30');
 await page.getByLabel('Search published discussions',{exact:true}).fill('Paged discussion');
 await activate(page,page.getByRole('button',{name:'Search',exact:true}));
 await activate(page,page.getByRole('link',{name:'Next page',exact:true}));
 await page.getByText('Page 2 of 3',{exact:true}).waitFor();
 const second=await page.locator('.thread-link').allTextContents();
 await measure('category results');
 await activate(page,page.locator('.thread-link').first());
 await page.getByRole('heading',{name:second[0],exact:true}).waitFor();
 await measure('thread');
 const back=page.getByRole('link',{name:'Back to discussions, page 2',exact:true});
 assert.equal(await back.getAttribute('href'),'/community/'+key+'/categories/30?q=Paged%20discussion&page=2#discussion-results');
 await activate(page,back);
 assert.deepEqual(await page.locator('.thread-link').allTextContents(),second);
 assert.equal(await page.locator('#discussion-results').evaluate(el=>el===document.activeElement),true);
 assert.deepEqual(posts,[]);
 assert.deepEqual(responses.at(-1).publications,setup.publications);
 for(const result of measured){
  assert.deepEqual(result.fragments,[],'Ordinary reading words should not fragment: '+JSON.stringify(measured));
  assert.deepEqual(result.clipped,[],'Public reading words stay within their cards: '+JSON.stringify(measured));
  assert.deepEqual(result.controls,[],'Search controls stay contained and usable: '+JSON.stringify(measured));
  assert.match(result.font,fontPair==='editorial'?/Georgia/:/system-ui/);
  assert.ok(Math.abs(result.headingFont-Math.min(3.7*result.rootFont,Math.max(2*result.rootFont,width*.055)))<.1);
  assert.notEqual(result.brandMark,'none');
  assert.ok(result.marks.every(Boolean),'Numbered reading entries retain their visible marks');
  if(result.state!=='thread')assert.ok(result.marks.length>0);
  if(width<=390&&scale==='200%'){
   assert.equal(result.mastWrap,'wrap');
   assert.ok(result.shellPadding<.85*result.rootFont);
  }else{
   assert.equal(result.mastWrap,'nowrap');
   assert.ok(Math.abs(result.shellPadding-(width<=384?.85:1.25)*result.rootFont)<.1);
  }
 }
});

for (const theme of ['light', 'dark']) {
    test('Published discussion search field has a discernible boundary in ' + theme, async t => {
        const {page, fixture, responses, posts} = await environment(t, 390, false, theme);
        const setup = await fixture({seedMany: true, publishPaginationFixture: true});
        const key = setup.publications[0].public_key, url = origin + '/community/' + key;
        const search = page.getByLabel('Search published discussions', {exact: true});
        async function boundary() {
            const result = await search.evaluate(el => {
                const luminance = css => {
                    const rgb = css.match(/^rgb\((\d+), (\d+), (\d+)\)$/);
                    if (!rgb) throw new Error('Expected an opaque RGB color: ' + css);
                    return rgb.slice(1).map(Number).map(x => x / 255)
                        .map(x => x <= .04045 ? x / 12.92 : Math.pow((x + .055) / 1.055, 2.4))
                        .reduce((sum, x, i) => sum + x * [.2126, .7152, .0722][i], 0);
                };
                const ratio = (a, b) => {
                    const [x, y] = [a, b].map(luminance);
                    return (Math.max(x, y) + .05) / (Math.min(x, y) + .05);
                };
                const s = getComputedStyle(el), surface = getComputedStyle(el.closest('form')).backgroundColor;
                return {inside: ratio(s.borderTopColor, s.backgroundColor), outside: ratio(s.borderTopColor, surface)};
            });
            assert.ok(result.inside >= 3 && result.outside >= 3, JSON.stringify(result));
        }
        await page.goto(url);
        await publicPrivacy(page);
        await boundary();
        await page.goto(url + '/categories/30');
        await boundary();
        await search.focus();
        assert.ok(await search.evaluate(el => el === document.activeElement && getComputedStyle(el).outlineWidth === '3px'));
        await search.fill('Paged discussion');
        await activate(page, page.getByRole('button', {name: 'Search', exact: true}));
        await activate(page, page.getByRole('link', {name: 'Next page', exact: true}));
        await page.getByText('Page 2 of 3', {exact: true}).waitFor();
        await boundary();
        const second = await page.locator('.thread-link').allTextContents();
        await activate(page, page.locator('.thread-link').first());
        const back = page.getByRole('link', {name: 'Back to discussions, page 2', exact: true});
        await activate(page, back);
        assert.deepEqual(await page.locator('.thread-link').allTextContents(), second);
        assert.ok(await page.locator('#discussion-results').evaluate(el => el === document.activeElement));
        await publicPrivacy(page);
        assert.deepEqual(posts, []);
        assert.deepEqual(responses.at(-1).publications, setup.publications);
    });
}

for(const [theme,javascript] of [['light',false],['dark',true]])test('Owner Forum publication selection and private review keep ordinary words readable at enlarged text '+theme,{timeout:30000},async t=>{
 const {page,fixture,responses,posts}=await environment(t,320,javascript,theme);
 await page.goto(origin+path);
 const original=responses.at(-1),failures=[];
 const audit=async state=>{
  for(const [width,scale] of [[320,200],[390,200],[768,200],[320,100],[390,100],[1440,100]]){
   await page.setViewportSize({width,height:1000});await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await page.locator('.forum-publication').evaluate(root=>{
    const outer=root.getBoundingClientRect(),words=[],controls=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent||!parent.getClientRects().length||parent.closest('[hidden],script,style,.visually-hidden,option,.site-navigation,.forum-publication-url')||parent.closest('details:not([open])')&&!parent.closest('summary'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      // Long literal markup/code in an authored opening message
      // remains safely escaped and may wrap within its token.
      const token=node.textContent.slice(0,m.index).match(/\S*$/)[0]+m[0]+node.textContent.slice(m.index+m[0].length).match(/^\S*/)[0];
      if(parent.closest('.forum-description')&&/[<>]/.test(token))continue;
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push({word:m[0],tag:parent.tagName});
     }
    }
    for(const el of root.querySelectorAll('a,button,input:not([type=hidden]),select,summary')){
     if(!el.getClientRects().length||el.closest('.site-navigation')||el.closest('details:not([open])')&&!el.closest('summary'))continue;
     const r=el.getBoundingClientRect();if(r.left<outer.left-1||r.right>outer.right+1||r.right>innerWidth+1)controls.push({text:el.innerText||el.name,left:r.left,right:r.right});
    }
    return{contentWidth:outer.width,words,controls,pageOverflow:document.documentElement.scrollWidth-innerWidth,
      headingFont:parseFloat(getComputedStyle(root.querySelector('h1')).fontSize),
      cardPadding:parseFloat(getComputedStyle(root.querySelector('.card-body')).paddingInlineStart),
      checkbox:root.querySelector('.forum-publication-choice input[type=checkbox]').getBoundingClientRect().width};
   });
   if(report.words.length||report.controls.length||report.pageOverflow>1)failures.push({state,width,scale,...report});
   assert.ok(Math.abs(report.headingFont-(scale===200?52.8:width===1440?36:26.4))<.1,'Heading type remains full size');
   assert.ok(Math.abs(report.checkbox-(scale===200?41.6:20.8))<.1,'Native checkbox remains full size');
   if(scale===100||width===768){
    const normalWidth=scale===200?688:({320:280,390:350,1440:1136})[width];
    assert.ok(Math.abs(report.contentWidth-normalWidth)<1,'Normal workspace width unchanged');
    assert.ok(Math.abs(report.cardPadding-(scale===200?44.8:width===1440?22.4:17.6))<.1,'Normal card gutters unchanged');
   }
  }
 };
 await audit('selection');
 await page.setViewportSize({width:320,height:1000});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 await page.locator('input[name="checked[]"][value="100"]').check();
 await activate(page,page.getByRole('button',{name:'Review public copy',exact:true}));
 await page.getByRole('heading',{name:'Visitor address',exact:true}).waitFor();
 const state=responses.at(-1);
 assert.equal(state.publications.length,1);assert.equal(state.publications[0].state,'private');
 const key=state.publications[0].public_key,publicUrl=origin+'/community/'+key;
 assert.equal(await page.getByRole('link',{name:publicUrl,exact:true}).getAttribute('href'),publicUrl);
 assert.equal((await fixture({path:'/community/'+key,actor:null})).status,404);
 assert.equal(await page.locator('input[name="selected[]"][value="100"]').count(),1);
 assert.equal(await page.locator('input[name=confirm_publish]').isChecked(),false);
 await audit('review');
 assert.match(await page.locator('article .forum-description').innerText(),/Opening <script>/);
 assert.equal(await page.locator('article script').count(),0);
 assert.equal(await page.evaluate(()=>window.injected),undefined);
 assert.deepEqual(state.threads,original.threads);
 assert.deepEqual(state.audit.slice(0,original.audit.length),original.audit);
 assert.equal(state.audit.length,original.audit.length+1);
 assert.equal(state.audit.at(-1).action,'forum.publication_prepared');
 assert.equal(state.audit.at(-1).actor_user_id,1);
 assert.deepEqual(JSON.parse(state.audit.at(-1).context_json),{revision:0});
 assert.ok(!posts.includes('publish'));
 assert.equal((await fixture({actor:2})).status,404);
 assert.deepEqual(failures,[]);
});
