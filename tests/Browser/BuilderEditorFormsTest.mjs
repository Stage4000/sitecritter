import { test as browserTest, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

// Browser navigation, native form ownership, validation and beforeunload are real.
// All HTTP responses are intercepted synthetic fixtures; no server or provider is used.
// Legacy form cases exercise the fallback with optional block assets unavailable.
// Enhanced cases below load the real block editor script and stylesheet separately.
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixtureDirectory = process.env.BUILDER_TEST_HTML_DIR;
assert.ok(fixtureDirectory, 'Render fixtures with php tests/Browser/render-editor-fixtures.php DIR first.');
const fixtures = Object.fromEntries(['edit', 'create', 'settings', 'settings-failed', 'settings-storage-failed', 'media-preview', 'media-published', 'edit-failed', 'create-failed', 'edit-storage-failed', 'create-storage-failed', 'builder-page-filters']
    .map(mode => [mode, readFileSync(resolve(fixtureDirectory, mode + '.html'), 'utf8')]));
let browser;
const test = (name, callback) => browserTest(name, { timeout: 20000 }, callback);
const websiteNavigation = page => page.getByRole('navigation', { name: 'Website navigation', exact: true });
const websiteOverview = page => websiteNavigation(page).getByRole('link', { name: 'Overview', exact: true });
before(async () => {
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true });
});
after(async () => { await browser?.close(); });

async function editor(t, mode = 'edit', { pending = false, fixture = mode, blocks = false, javascript = true } = {}) {
    const context = await browser.newContext({ javaScriptEnabled: javascript });
    t.after(() => context.close());
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    page.setDefaultNavigationTimeout(8000);
    const requests = [];
    const external = [];
    let release;
    const gate = new Promise(resolve => { release = resolve; });
    t.after(release);
    await context.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        // These cases retain coverage of native submission when enhancement is unavailable.
        if (['/assets/settings-save.js', '/assets/builder-draft-save.js'].includes(url.pathname)) return route.abort();
        if (url.origin !== 'http://editor.test') {
            external.push(url.href);
            return route.abort();
        }
        if (url.pathname === '/assets/media-picker.js') return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/media-picker.js',import.meta.url),'utf8')});
        if (url.pathname.endsWith('/preview')) {
            return route.fulfill({ contentType: 'text/html', body: '<p>Synthetic saved preview</p>' });
        }
        if (url.pathname === '/assets/builder-gallery-comparison.css' && request.method() === 'GET') {
            return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public/assets/builder-gallery-comparison.css', import.meta.url))});
        }
        if (url.pathname === '/assets/app.css') {
            return route.fulfill({ contentType: 'text/css', body: '' });
        }
        if (['/assets/block-studio.js', '/assets/block-studio.css', '/assets/builder-starter-reset.js',
            '/assets/builder-page-copy.js', '/assets/builder-page-address.js', '/assets/builder-page-copy.css'].includes(url.pathname)) {
            if (!blocks) return route.abort();
            return route.fulfill({ contentType: url.pathname.endsWith('.js') ? 'text/javascript' : 'text/css',
                body: readFileSync(new URL('../../public' + url.pathname, import.meta.url), 'utf8') });
        }
        requests.push({ method: request.method(), url, data: new URLSearchParams(request.postData() || '') });
        if (pending && url.searchParams.has('pixabay_q')) await gate;
        try {
            const styles = javascript ? '' : '<style>' + readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8') + '</style>';
            await route.fulfill({ contentType: 'text/html', body: request.method() === 'POST' ? '<p>Saved synthetic draft</p>' : fixtures[fixture] + styles });
        } catch (error) {
            if (!page.isClosed() && !pending) throw error;
        }
    });
    const path = '/services/10/builder/pages/' + (mode === 'create' ? 'create' : '1');
    await page.goto('http://editor.test' + path);
    // Synthetic image URLs may be attempted by the browser but are always aborted.
    assert.ok(external.every(url => url.startsWith('https://images.example.test/')
        || url === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css'));
    const tools=page.locator('.builder-tools-panel'); if(await tools.count()&&!await tools.evaluate(el=>el.open))await tools.locator(':scope>summary').click();
    const pageAppearance=page.getByText('Search listing and page appearance',{exact:true});if(await pageAppearance.count())await pageAppearance.click();
    return { page, requests, external, path, release };
}

// The edit fixture is the established homepage. Native editing must submit
// its address unchanged. The edit-failed fixture below is an editable subpage.
async function pageAddress(page, mode, address) {
    const slug = page.locator('#builder-editor-form [name="slug"]');
    if (mode === 'create') {
        assert.equal(await slug.isEditable(), true);
        await slug.fill(address);
        return address;
    }
    assert.equal(await slug.evaluate(el => el.readOnly), true);
    assert.equal(await slug.inputValue(), '/');
    assert.equal(await page.locator('#is_homepage').isChecked(), true);
    assert.equal(await page.locator('#is_homepage').isDisabled(), true);
    return '/';
}

for (const mode of ['create', 'edit']) {
    test('the save status announces real ' + mode + ' states at phone width', async t => {
        const {page, requests} = await editor(t, mode);
        await page.setViewportSize({width:390,height:844});
        const status = page.getByRole('status').and(page.locator('#builder-save-status'));
        assert.equal(await status.getAttribute('aria-atomic'), 'true');
        assert.equal(await status.textContent(), mode === 'create' ? 'Page not created yet' : 'All changes saved');
        const title = page.locator('#builder-editor-form [name="title"]');
        await title.press('End');
        await title.press('A');
        assert.equal(await status.textContent(), 'Unsaved changes');
        assert.equal(requests.filter(request => request.method === 'POST').length, 0);
        const address = await pageAddress(page, mode, '/synthetic-status');
        await page.locator('#builder-editor-form').evaluate(form => form.addEventListener('submit', () => {
            const status = document.querySelector('#builder-save-status');
            const save = document.querySelector('#builder-save-button');
            console.log('save-status-fixture:' + JSON.stringify([status.textContent, status.getAttribute('role'), save.disabled]));
        }, {once:true}));
        const [snapshot] = await Promise.all([
            page.waitForEvent('console', message => message.text().startsWith('save-status-fixture:')),
            page.waitForResponse(response => response.request().method() === 'POST'),
            page.locator('#builder-save-button').press('Enter'),
        ]);
        assert.deepEqual(JSON.parse(snapshot.text().slice('save-status-fixture:'.length)),
            [mode === 'create' ? 'Creating page…' : 'Saving draft…', 'status', true]);
        await page.getByText('Saved synthetic draft', {exact:true}).waitFor();
        assert.equal(requests.filter(request => request.method === 'POST').length, 1);
        assert.equal(requests.find(request => request.method === 'POST').data.get('slug'), address);
    });
}

test('Builder page search combines title or slug with saved draft-quality filters', async t => {
    const {page, requests} = await editor(t, 'edit', {fixture:'builder-page-filters'});
    await page.setViewportSize({width:390,height:844});
    const search=page.getByLabel('Find by title or slug',{exact:true}), quality=page.getByLabel('Draft quality',{exact:true});
    const rows=page.locator('.builder-page-row:visible');
    const state=page.locator('#builder-page-filter-state');
    assert.equal(await state.textContent(),'3 of 3 pages');
    await search.fill('gallery');
    assert.equal(await rows.count(),2);
    await page.getByRole('button',{name:'Filters',exact:true}).press('Enter');
    await quality.press('ArrowDown');
    assert.equal(await state.textContent(),'1 of 3 pages');
    assert.match(await rows.first().textContent(),/Home gallery/);
    await search.fill('photos');
    assert.equal(await state.textContent(),'No pages match these filters.');
    await quality.press('ArrowDown');
    assert.match(await rows.first().textContent(),/Photo gallery/);
    await search.fill('');
    await quality.selectOption('');
    assert.equal(await rows.count(),3);
    assert.equal(requests.some(row=>row.method==='POST'),false);
});

test('Review pages before import includes drafts hidden by search and quality without a reload', async t => {
    const {page, requests} = await editor(t, 'edit', {fixture: 'builder-page-filters'});
    await page.setViewportSize({width: 390, height: 844});
    const search = page.getByLabel('Find by title or slug', {exact: true});
    const quality = page.getByLabel('Draft quality', {exact: true});
    const approval = page.locator('[name=replace_drafts]');
    const version = await approval.inputValue();
    await search.fill('gallery');
    await page.getByRole('button', {name: 'Filters', exact: true}).press('Enter');
    await quality.selectOption('warnings');
    const rows = page.locator('.builder-page-row:visible');
    assert.equal(await rows.count(), 1);
    assert.equal(await page.locator('#builder-import-count').textContent(), '3 drafts will be replaced');
    const initialRequests = requests.length;
    await page.getByRole('link', {name: 'Review pages', exact: true}).press('Enter');
    assert.equal(await rows.count(), 3);
    assert.equal(await quality.inputValue(), '');
    assert.equal(await search.inputValue(), '');
    assert.equal(await approval.inputValue(), version);
    assert.equal(await approval.isChecked(), false);
    assert.equal(requests.length, initialRequests);
});

test('reviewing blocked pages opens the actual checks without leaving unsaved website settings', async t => {
    const {page, requests} = await editor(t, 'edit', {fixture:'builder-page-filters'});
    await page.setViewportSize({width:390, height:844});
    const settings = page.getByLabel('Website name', {exact:true});
    await settings.fill('Unsaved studio');
    await page.getByLabel('Find by title or slug').fill('contact');
    const initialRequests = requests.length;
    const review = page.getByRole('link', {name:'Show blocked pages'});
    assert.equal(await review.getAttribute('href'), '/services/10/builder?page_quality=blocked#builder-pages-heading');
    await review.press('Enter');
    const row = page.locator('.builder-page-row:visible');
    assert.equal(await row.count(), 1);
    assert.equal(await row.locator('[data-page-title]').textContent(), 'Home gallery');
    assert.ok(await row.locator('details[open] summary').evaluate(el => el === document.activeElement));
    assert.deepEqual(await row.locator('li').allTextContents(), ['Missing heading', 'Shorten <strong>title</strong>']);
    assert.equal(await row.locator('li strong').count(), 0);
    assert.equal(await settings.inputValue(), 'Unsaved studio');
    assert.equal(requests.length, initialRequests);
    await page.locator('#builder-page-filters-clear').press('Enter');
    assert.equal(await row.count(), 3);
});

test('responsive preview matches both dimensions of each saved draft viewport with keyboard controls', async t => {
    const {page, requests} = await editor(t, 'edit');
    await page.getByText('This preview shows your last saved draft.', {exact:false}).waitFor();
    const options=page.getByRole('group',{name:'Preview viewport',exact:true}).getByRole('button');
    assert.equal(await options.count(),3);
    assert.equal(await page.locator('.preview-viewport-btn[aria-pressed="true"]').count(),1);
    const preview=page.getByTitle('Page preview');
    await preview.scrollIntoViewIfNeeded();
    await page.frameLocator('iframe[title="Page preview"]').getByText('Synthetic saved preview').waitFor();
    for (const option of await options.all()) {
        const width=Number(await option.getAttribute('data-preview-width'));
        const height=Number(await option.getAttribute('data-preview-height'));
        await option.press('Enter');
        assert.equal(await option.getAttribute('aria-pressed'),'true');
        assert.equal(await page.locator('.preview-viewport-btn[aria-pressed="true"]').count(),1);
        assert.equal(await page.locator('#builder-preview-meta').textContent(),'Viewport: '+width+'px x '+height+'px');
        assert.deepEqual(await preview.evaluate(frame=>[frame.contentWindow.innerWidth,frame.contentWindow.innerHeight]),[width,height]);
    }
    assert.equal(requests.some(row=>row.method==='POST'),false);
});

test('preview and published images expose authored accessible names and keep decorative images presentational', async t => {
    const context = await browser.newContext();
    t.after(() => context.close());
    await context.route('**/*', route => route.abort());
    const page = await context.newPage();
    const alternatives = [];
    for (const fixture of ['media-preview', 'media-published']) {
        await page.setContent(fixtures[fixture]);
        assert.equal(await page.getByRole('img', { name: 'A "quoted" & <authored> image', exact: true }).count(), 2);
        assert.equal(await page.getByRole('img', { name: 'Existing authored description.', exact: true }).count(), 1);
        assert.equal(await page.getByRole('img').count(), 3, 'Empty alt images must not gain invented accessible names.');
        assert.equal(await page.locator('img[alt=""]').count(), 2);
        assert.equal(await page.locator('img').count(), 5);
        const attrs = await page.locator('img').evaluateAll(images => images.map(image => ({
            alt: image.getAttribute('alt'), names: image.getAttributeNames().sort(), loading: image.getAttribute('loading'),
        })));
        assert.ok(attrs.every(image => ['["alt","src"]','["alt","loading","src"]'].includes(JSON.stringify(image.names))
            && [null,'lazy'].includes(image.loading)), 'Only authored alt/src and the explicit lazy-loading attribute are allowed.');
        alternatives.push(attrs.map(image => image.alt));
    }
    assert.deepEqual(alternatives[0], alternatives[1]);
});

test('website navigation stays compact and keyboard operable without JavaScript on phones', async t => {
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 844 } });
    t.after(() => context.close());
    await context.route('**/*', route => route.abort());
    const page = await context.newPage();
    await page.setContent(fixtures.settings);
    const nav = websiteNavigation(page);
    const menu = nav.locator('summary');
    const builder = nav.getByRole('link', { name: 'Edit website', exact: true });
    const messages = nav.getByRole('link', { name: 'Messages', exact: true });
    const groups = [
        ['Overview', ['', '#site-health', '/statistics']],
        ['Website content', ['/forms', '/articles', '/forum', '/store/products', '/paid-access']],
        ['Hosting', ['#primary-domain', '#domains', '#dns-records', '#ssl', '#backups', '#business-email']],
        ['Design and settings', ['/builder', '/media', '/builder/releases', '/forms/email-settings']],
    ];
    const destinations = groups.flatMap(([, paths]) => paths.map(path => '/services/10' + path));
    const visibleDestinations = () => nav.getByRole('link').evaluateAll(links =>
        links.map(link => link.getAttribute('href')));

    assert.match(await menu.innerText(), /Website menu\s+Edit website/);
    assert.ok((await menu.boundingBox()).height >= 44);
    const closed = await nav.boundingBox();
    assert.equal(await nav.getByRole('link').count(), 0);
    await menu.press('Enter');
    const opened = await nav.boundingBox();
    assert.ok(opened.height > closed.height);
    assert.deepEqual(await visibleDestinations(), destinations);
    for (const [name, paths] of groups) {
        const group = nav.getByRole('group', { name, exact: true });
        assert.deepEqual(await group.getByRole('link').evaluateAll(links => links.map(link => link.getAttribute('href'))),
            paths.map(path => '/services/10' + path));
    }
    assert.equal(await builder.getAttribute('aria-current'), 'page');
    assert.equal(await messages.getAttribute('href'), '/services/10/forms');
    for (const [name, href] of [['Launch checklist', '/services/10#site-health'], ['Statistics', '/services/10/statistics'], ['Publish & redirects', '/services/10/builder/releases']]) {
        const link = nav.getByRole('link', { name, exact: true });
        assert.equal(await link.getAttribute('href'), href);
        assert.ok(await link.isVisible());
        assert.ok((await link.boundingBox()).height >= 44);
    }
    for (const href of destinations) {
        await page.keyboard.press('Tab');
        assert.equal(await page.evaluate(() => document.activeElement?.getAttribute('href')), href);
    }
    await menu.press('Space');
    assert.equal(await nav.getByRole('link').count(), 0);

    await page.setViewportSize({ width: 1440, height: 1000 });
    assert.equal(await menu.isVisible(), false);
    assert.deepEqual(await visibleDestinations(), destinations);
    assert.equal(await builder.getAttribute('aria-current'), 'page');
});

test('reset starter filters restores the full bounded catalog without changing the draft or favorites', async t => {
    const {page, requests} = await editor(t, 'edit', {blocks:true});
    await page.setViewportSize({width:320,height:950});
    const studio=page.locator('#block-studio');
    const draft=await studio.locator('[data-stack-input]').inputValue();
    await studio.getByRole('button',{name:'Add block',exact:true}).press('Enter');
    const search=studio.locator('[data-palette-search]');
    const category=studio.locator('[data-palette-category]');
    const favorite=studio.getByRole('button',{name:'Favorite block',exact:true}).first();
    await favorite.press('Enter');
    const saved=await page.evaluate(()=>({favorites:{...localStorage},recent:{...sessionStorage}}));
    const favorites=studio.getByRole('button',{name:'Favorites',exact:true});
    await favorites.press('Enter');
    const fit=studio.getByRole('button',{name:'Only blocks that fit',exact:true});
    if(await fit.count()) await fit.press('Enter');
    const option=await category.locator('option').nth(1).getAttribute('value');
    await category.selectOption(option);
    await search.fill('no-match-placeholder-12345');
    assert.equal(await studio.locator('[data-palette-options] [data-insert]').count(),0);
    const reset=studio.getByRole('button',{name:'Reset starter filters',exact:true});
    assert.ok((await reset.boundingBox()).height>=44);
    await reset.press('Enter');
    assert.equal(await search.inputValue(),'');
    assert.equal(await category.inputValue(),'');
    assert.equal(await favorites.getAttribute('aria-pressed'),'false');
    if(await fit.count()) assert.equal(await fit.getAttribute('aria-pressed'),'false');
    assert.equal(await studio.locator('[data-palette-options] [data-insert]').count(),24);
    assert.equal(await favorite.getAttribute('aria-pressed'),'true');
    assert.equal(await search.evaluate(el=>el===document.activeElement),true);
    assert.deepEqual(await page.evaluate(()=>({favorites:{...localStorage},recent:{...sessionStorage}})),saved);
    assert.equal(await studio.locator('[data-stack-input]').inputValue(),draft);
    assert.equal(requests.filter(x=>x.method==='POST').length,0);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for (const mode of ['edit','create']) {
    test(mode + ': enhanced block editor retains a new block after canceled navigation and posts the actual stack', async t => {
        const {page, requests} = await editor(t, mode, {blocks:true});
        const studio = page.locator('#block-studio');
        await studio.waitFor({state:'visible'});
        assert.equal(await page.locator('#section-hero').isVisible(), false);
        const initial = JSON.parse(await studio.locator('[name="block_stack_json"]').inputValue());
        await studio.getByRole('button',{name:'Add block',exact:true}).click();
        await studio.locator('[data-palette-search]').fill('gallery');
        assert.equal(await page.locator('#builder-save-status').textContent(),mode === 'create' ? 'Page not created yet' : 'All changes saved');
        await studio.locator('[data-palette-search]').fill('');
        assert.equal(await page.locator('#builder-save-status').textContent(),mode === 'create' ? 'Page not created yet' : 'All changes saved');
        await studio.getByRole('button', {name: /^Text section /}).click();
        const card = studio.locator('[data-stack-list] > :last-child');
        await card.getByLabel('Heading',{exact:true}).fill('Synthetic added block');
        const canceled = new Promise(resolve => page.once('dialog',async dialog => {assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();resolve();}));
        await websiteOverview(page).click();await canceled;
        assert.equal(await card.getByLabel('Heading',{exact:true}).inputValue(),'Synthetic added block');
        await page.locator('[name="title"]').fill('Synthetic block page');
        const address = await pageAddress(page, mode, '/synthetic-block-page');
        const posted = page.waitForResponse(response => response.request().method()==='POST');
        await page.locator('#builder-save-button').click();await posted;
        const body = requests.find(request=>request.method==='POST').data;
        assert.equal(body.get('slug'), address);
        assert.equal(body.get('content_mode'),'blocks');
        const stack = JSON.parse(body.get('block_stack_json'));
        assert.equal(stack.length,initial.length+1);
        assert.equal(stack.at(-1).type,'content');assert.equal(stack.at(-1).heading,'Synthetic added block');
    });
}

for (const failure of ['settings-failed', 'settings-storage-failed']) {
    test(failure + ': retained settings stay escaped and unsaved across canceled navigation and corrected save', async t => {
        const { page, requests } = await editor(t, 'edit', { fixture: failure });
        assert.equal(await page.locator('[name="footer_text"]').inputValue(), '</textarea><script>window.settingsLeaked=true</script>');
        assert.equal(await page.locator('[name="business_name"]').inputValue(), '');
        assert.equal(await page.evaluate(() => window.settingsLeaked), undefined);
        assert.ok(!(await page.content()).includes('SECRET-SMTP'));
        assert.match(await page.locator('#builder-settings-status').textContent(), /Unsaved settings/);
        const canceled = new Promise(resolve => page.once('dialog', async dialog => { await dialog.dismiss(); resolve(); }));
        await websiteOverview(page).click();
        await canceled;
        assert.equal(await page.locator('[name="business_address"]').inputValue(), 'Retained settings address.');
        await page.locator('[name="website_name"]').fill('Corrected settings');
        const saved = page.waitForResponse(response => response.request().method() === 'POST');
        await page.getByRole('button', { name: 'Save settings', exact: true }).click();
        await saved;
        const request = requests.find(request => request.method === 'POST');
        assert.equal(request.url.pathname, '/services/10/builder/settings');
        assert.equal(request.data.get('website_name'), 'Corrected settings');
        assert.equal(request.data.get('default_seo_description'), 'Retained settings SEO.');
        assert.equal(request.data.has('smtp_password'), false);
    });
}

test('site settings warn on canceled navigation and keep authored business/SEO edits available to save', async t => {
    const { page, requests } = await editor(t, 'edit', { fixture: 'settings' });
    assert.equal(await websiteOverview(page).getAttribute('href'), '/services/10');
    assert.equal(await websiteNavigation(page).getByRole('link', { name: 'Edit website', exact: true }).getAttribute('aria-current'), 'page');
    await page.locator('#builder-page-filter').fill('home');
    assert.equal(await page.locator('#builder-settings-status').textContent(), 'No unsaved settings changes.');
    await page.locator('[name="business_address"]').fill('Retained synthetic address');
    await page.locator('[name="default_seo_description"]').fill('Retained site SEO.');
    await page.locator('[name="social_links"]').fill('Synthetic | https://social.example.test/profile');
    for (let attempt = 0; attempt < 2; attempt++) {
        const canceled = new Promise(resolve => page.once('dialog', async dialog => { await dialog.dismiss(); resolve(); }));
        await websiteOverview(page).click();
        await canceled;
        assert.equal(await page.locator('[name="business_address"]').inputValue(), 'Retained synthetic address');
    }
    const saved = page.waitForResponse(response => response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    await saved;
    const request = requests.find(request => request.method === 'POST');
    assert.equal(request.url.pathname, '/services/10/builder/settings');
    assert.equal(request.data.get('business_address'), 'Retained synthetic address');
    assert.equal(request.data.get('default_seo_description'), 'Retained site SEO.');
    assert.equal(request.data.get('social_links'), 'Synthetic | https://social.example.test/profile');
});

test('restored settings documents re-enable leave protection after a prior submission', async t => {
    const { page } = await editor(t, 'edit', { fixture: 'settings' });
    await page.locator('[name="footer_text"]').fill('Unsaved footer');
    await page.evaluate(() => {
        document.getElementById('builder-site-settings').dispatchEvent(new Event('submit', { cancelable: true }));
        window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
    });
    const canceled = new Promise(resolve => page.once('dialog', async dialog => { await dialog.dismiss(); resolve(); }));
    await websiteOverview(page).click();
    await canceled;
    assert.equal(await page.locator('[name="footer_text"]').inputValue(), 'Unsaved footer');
});

for (const mode of ['edit', 'create']) {
    for (const failure of ['failed', 'storage-failed']) {
        test(mode + ': ' + failure + ' response retains escaped edits, protects navigation and permits corrected save', async t => {
            const { page, requests } = await editor(t, mode, { fixture: mode + '-' + failure });
            assert.equal(await page.locator('[name="title"]').inputValue(), 'Retained ' + mode);
            assert.equal(await page.locator('[name="seo_title"]').inputValue(), 'Retained SEO');
            assert.equal(await page.locator('[name="hero_body"]').inputValue(), '</textarea><script>window.leaked=true</script>');
            assert.equal(await page.evaluate(() => window.leaked), undefined);
            assert.equal(await page.locator('#builder-save-status').textContent(), 'Unsaved changes');
            if (failure === 'failed') assert.equal(await page.locator('[name="slug"]').getAttribute('aria-invalid'), 'true');
            const canceled = new Promise(resolve => page.once('dialog', async dialog => {
                assert.equal(dialog.type(), 'beforeunload');
                await dialog.dismiss();
                resolve();
            }));
            await page.getByRole('link', { name: 'Back to builder', exact: true }).click();
            await canceled;
            assert.equal(await page.locator('[name="form_heading"]').inputValue(), 'Retained contact heading');
            await page.locator('[name="slug"]').fill('/corrected');
            const posted = page.waitForResponse(response => response.request().method() === 'POST');
            await page.locator('#builder-save-button').click();
            await posted;
            const body = requests.find(request => request.method === 'POST').data;
            assert.equal(body.get('slug'), '/corrected');
            assert.equal(body.get('hero_body'), '</textarea><script>window.leaked=true</script>');
            assert.equal(body.get('form_heading'), 'Retained contact heading');
        });
    }
}

for (const mode of ['edit', 'create']) {
    test(mode + ': native form ownership keeps search separate and all draft fields savable', async t => {
        const { page } = await editor(t, mode);
        const ownership = await page.evaluate(() => ({
            query: document.getElementById('pixabay_q').form.id,
            nested: document.querySelectorAll('form form').length,
            fields: ['title', 'hero_heading', 'form_heading', 'form_intro', 'form_submit_label', 'form_success_message']
                .map(name => document.querySelector('[name="' + name + '"]').form?.id),
        }));
        assert.equal(ownership.query, 'builder-image-search');
        assert.equal(ownership.nested, 0);
        assert.deepEqual(ownership.fields, Array(6).fill('builder-editor-form'));
        assert.equal(await page.locator('[name="access_revision"]').count(), mode === 'edit' ? 1 : 0);
        if (mode === 'edit') {
            assert.equal(await page.locator('[name="access_revision"]').evaluate(field => field.form.id), 'builder-editor-form');
        }
    });

    for (const activation of ['button', 'Enter']) {
        test(mode + ': search by ' + activation + ' sends only query/template and stays out of dirty tracking', async t => {
            const { page, requests, path } = await editor(t, mode);
            await page.locator('#pixabay_q').fill('synthetic trees');
            assert.equal(await page.locator('#builder-save-status').textContent(), mode === 'create' ? 'Page not created yet' : 'All changes saved');
            const navigation = page.waitForURL(url => url.searchParams.get('pixabay_q') === 'synthetic trees');
            if (activation === 'Enter') await page.locator('#pixabay_q').press('Enter');
            else await page.getByRole('button', { name: 'Search', exact: true }).click();
            await navigation;
            const search = requests.at(-1);
            assert.equal(search.method, 'GET');
            assert.equal(search.url.pathname, path);
            assert.deepEqual([...search.url.searchParams.keys()].sort(), mode === 'create' ? ['pixabay_q', 'template_page_id'] : ['pixabay_q']);
            if (mode === 'create') assert.equal(search.url.searchParams.get('template_page_id'), '17');
            assert.ok(!requests.some(request => request.method === 'POST'));
        });
    }

    test(mode + ': incomplete required draft fields do not block independent image search', async t => {
        const { page, requests } = await editor(t, mode);
        await page.locator('[name="title"]').fill('');
        await page.locator('#pixabay_q').fill('synthetic');
        page.once('dialog', dialog => dialog.accept());
        const navigated = page.waitForURL(url => url.searchParams.get('pixabay_q') === 'synthetic');
        await page.getByRole('button', { name: 'Search', exact: true }).click();
        await navigated;
        assert.equal(requests.at(-1).method, 'GET');
    });

    for (const activation of ['top button', 'bottom button', 'Enter', 'shortcut']) {
        test(mode + ': save by ' + activation + ' posts fields after search and excludes search query', async t => {
            const { page, requests } = await editor(t, mode);
            await page.locator('[name="title"]').fill('Synthetic draft');
            const address = await pageAddress(page, mode, '/synthetic');
            await page.locator('[name="form_heading"]').fill('Contact synthetic team');
            await page.locator('[name="form_success_message"]').fill('Synthetic thanks');
            await page.locator('#pixabay_q').fill('not part of draft');
            const posted = page.waitForResponse(response => response.request().method() === 'POST');
            if (activation === 'top button') await page.locator('#builder-save-button').click();
            else if (activation === 'bottom button') await page.locator('#section-form button[type="submit"]').click();
            else if (activation === 'Enter') await page.locator('[name="title"]').press('Enter');
            else await page.locator('#pixabay_q').press('Control+s');
            await posted;
            const save = requests.find(request => request.method === 'POST');
            assert.equal(save.url.pathname, '/services/10/builder/pages' + (mode === 'edit' ? '/1' : ''));
            assert.equal(save.data.get('title'), 'Synthetic draft');
            assert.equal(save.data.get('slug'), address);
            assert.equal(save.data.get('form_heading'), 'Contact synthetic team');
            assert.equal(save.data.get('form_success_message'), 'Synthetic thanks');
            assert.equal(save.data.get('_csrf'), 'synthetic-browser-token');
            assert.equal(save.data.has('pixabay_q'), false);
        });
    }
}

test('canceled searches keep edits, leave protection and both forms usable across repeated actions', async t => {
    const { page, requests } = await editor(t);
    await page.locator('[name="form_heading"]').fill('Keep my unsaved edit');
    for (const activation of ['button', 'Enter', 'button']) {
        await page.locator('#pixabay_q').fill('synthetic ' + activation);
        const dialogSeen = new Promise(resolve => page.once('dialog', async dialog => {
            assert.equal(dialog.type(), 'beforeunload');
            await dialog.dismiss();
            resolve();
        }));
        if (activation === 'Enter') await page.locator('#pixabay_q').press('Enter');
        else await page.getByRole('button', { name: 'Search', exact: true }).click();
        await dialogSeen;
        assert.equal(await page.locator('[name="form_heading"]').inputValue(), 'Keep my unsaved edit');
        assert.equal(await page.locator('#builder-save-status').textContent(), 'Unsaved changes');
        assert.equal(await page.locator('#builder-save-button').isEnabled(), true);
    }
    assert.equal(requests.filter(request => request.url.searchParams.has('pixabay_q')).length, 0);
    const posted = page.waitForResponse(response => response.request().method() === 'POST');
    await page.locator('#builder-save-button').click();
    await posted;
    assert.equal(requests.at(-1).data.get('form_heading'), 'Keep my unsaved edit');
});

test('accepted search navigation remains GET and can be repeated', async t => {
    const { page, requests } = await editor(t);
    for (const query of ['first', 'second']) {
        await page.locator('[name="title"]').fill('Unsaved ' + query);
        await page.locator('#pixabay_q').fill(query);
        page.once('dialog', dialog => dialog.accept());
        const navigated = page.waitForURL(url => url.searchParams.get('pixabay_q') === query);
        await page.locator('#pixabay_q').press('Enter');
        await navigated;
    }
    assert.equal(requests.filter(request => request.url.searchParams.has('pixabay_q')).length, 2);
    assert.ok(requests.every(request => request.method === 'GET'));
});

test('stopping a pending search leaves the editor clean, editable and savable', async t => {
    const { page, requests, release } = await editor(t, 'edit', { pending: true });
    await page.locator('#pixabay_q').fill('pending synthetic');
    const requested = page.waitForRequest(request => new URL(request.url()).searchParams.has('pixabay_q'));
    await page.getByRole('button', { name: 'Search', exact: true }).click({ noWaitAfter: true });
    await requested;
    // Stop the pending native navigation before using locator actions, which
    // otherwise wait for that navigation to finish before resolving elements.
    const session = await page.context().newCDPSession(page);
    await session.send('Page.stopLoading');
    await session.detach();
    release();
    assert.equal(await page.locator('#builder-save-button').isEnabled(), true);
    assert.equal(await page.locator('#builder-save-status').textContent(), 'All changes saved');
    await page.locator('[name="form_heading"]').fill('Edit after stopping search');
    assert.equal(await page.locator('#builder-save-status').textContent(), 'Unsaved changes');
    const posted = page.waitForResponse(response => response.request().method() === 'POST');
    await page.locator('#builder-save-button').click();
    await posted;
    assert.equal(requests.find(request => request.method === 'POST').data.get('form_heading'), 'Edit after stopping search');
});

test('Builder Pages puts named edit links beside page titles at 390px without JavaScript', async t => {
    const {page, requests} = await editor(t, 'edit', {fixture:'builder-page-filters', javascript:false});
    await page.setViewportSize({width:390,height:844});
    const rows = page.locator('.builder-page-row');
    const edit = page.getByRole('link',{name:'Edit page Home gallery',exact:true});
    assert.equal(await rows.count(),3);
    assert.equal(await rows.first().getByRole('rowheader').getByRole('link',{name:'Edit page Home gallery',exact:true}).count(),1);
    assert.equal(await page.getByRole('link',{name:'Edit page Photo gallery',exact:true}).count(),1);
    const destination = await edit.getAttribute('href');
    assert.match(destination,/^\/services\/10\/builder\/pages\/[0-9]+$/);
    const table = page.locator('.table-responsive').filter({has:rows.first()});
    await edit.scrollIntoViewIfNeeded();
    const [target, container] = await Promise.all([edit.boundingBox(),table.boundingBox()]);
    assert.ok(target && container && target.x >= container.x && target.x + target.width <= Math.min(container.x+container.width,390));
    assert.ok(target.height >= 44);
    assert.equal(await table.evaluate(el=>el.scrollLeft),0,'No horizontal scroll is needed for Edit');
    await edit.focus();
    await Promise.all([
        page.waitForURL('http://editor.test' + destination),
        page.keyboard.press('Enter'),
    ]);
    assert.ok(requests.some(row=>row.method==='GET' && row.url.pathname===destination));
    assert.equal(requests.some(row=>row.method==='POST'),false);
});
