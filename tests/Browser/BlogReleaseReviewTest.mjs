import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { createInterface } from 'node:readline';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const fixture = fileURLToPath(new URL('../Integration/fixtures/blog-checked-publication.php', import.meta.url));
const appStyles = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const origin = 'https://blog-review.example.test';

async function tabTo(page, control) {
    for (let tabs = 0; tabs < 40 && !await control.evaluate(el => el === document.activeElement); tabs++) {
        await page.keyboard.press('Tab');
    }
    assert.ok(await control.evaluate(el => {
        const style = getComputedStyle(el);
        return el === document.activeElement && (style.outlineStyle !== 'none' || style.boxShadow !== 'none');
    }), 'The control must be keyboard reachable with visible focus');
}

for (const width of [390, 1440]) {
    test(`owners can review, select and restore a Blog release by keyboard at ${width}px`, { timeout: 45000 }, async t => {
        assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide the local Bootstrap stylesheet.');
        const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
        const child = spawn(process.env.PHP_BINARY || 'php', ['-d', 'display_errors=stderr', fixture]);
        const completion = once(child, 'exit');
        const lines = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
        let errors = '';
        child.stderr.setEncoding('utf8').on('data', chunk => { errors += chunk; });
        let browser;
        let context;
        let pending = Promise.resolve();
        t.after(async () => {
            if (context) {
                for (const page of context.pages()) await page.close();
                await context.unrouteAll({ behavior: 'wait' });
                await context.close();
            }
            await pending;
            child.stdin.end();
            const [code] = await completion;
            await browser?.close();
            assert.equal(code, 0, errors);
            assert.doesNotMatch(errors, /(?:Warning|Fatal error|Notice):/);
        });

        function request(input) {
            const response = pending.then(async () => {
                child.stdin.write(JSON.stringify(input) + '\n');
                const reply = await lines.next();
                assert.equal(reply.done, false, errors);
                return JSON.parse(reply.value).value;
            });
            pending = response.catch(() => {});
            return response;
        }

        await request({ op: 'website-settings', name: 'Published Harbor', accent: '#863', footer: 'The public footer' });
        await request({ op: 'publish-builder' });
        await request({ op: 'website-settings', name: 'Unselected Harbor', accent: '#4e6aa0', footer: 'Private draft footer' });
        const first = await request({ op: 'draft', title: 'Spring notes', body: 'The original saved article text. <mark>Literal text</mark>',
            asset: 1, author: 'Alex Rivera', topic: 'Field notes', revision: 0 });
        const second = await request({ op: 'draft', title: 'Summer notes', body: 'The second article.', topic: 'Field notes', revision: 0 });
        browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        context = await browser.newContext({ viewport: { width, height: 950 }, javaScriptEnabled: false });
        const posts = [];
        await context.route('**/*', async route => {
            const nativeRequest = route.request();
            const url = new URL(nativeRequest.url());
            if (url.href === 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css') {
                return route.fulfill({ contentType: 'text/css', body: bootstrap });
            }
            assert.equal(url.origin, origin);
            if (url.pathname === '/assets/media-picker.js') return route.fulfill({contentType:'text/javascript',body:readFileSync(new URL('../../public/assets/media-picker.js',import.meta.url),'utf8')});
            if (url.pathname === '/assets/app.css') return route.fulfill({ contentType: 'text/css', body: appStyles });
            if (url.pathname === '/assets/panel-product.css') return route.fulfill({ contentType: 'text/css', body: readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url)) });
            if (/^\/assets\/builder-(?:release-pages|website-preview|visitor-paths)\.css$/.test(url.pathname)) {
                return route.fulfill({contentType: 'text/css', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if (/^\/assets\/(?:scenes\/[\w-]+|sitecritter-guide-mascot)\.webp$/.test(url.pathname)) {
                return route.fulfill({contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
            }
            if (url.pathname === '/favicon.ico') return route.fulfill({ status: 204 });
            if (url.pathname === '/uploads/service-10/photo.png') return route.fulfill({ status: 204 });
            if (url.pathname.startsWith('/blog/')) {
                const delivery = await request({ op: 'delivery' });
                const suffix = url.pathname.endsWith('/') ? 'index.html' : '';
                const encoded = delivery.files[url.pathname.slice(1) + suffix];
                if (!encoded) return route.fulfill({ status: 404, contentType: 'text/html', body: '<!doctype html><title>Not found</title><p>Not found.</p>' });
                return route.fulfill({ contentType: suffix ? 'text/html' : 'image/png', body: Buffer.from(encoded, 'base64') });
            }
            const method = nativeRequest.method();
            assert.match(url.pathname, /^\/services\/10\/(articles(?:\/website-change|\/[1-9][0-9]*\/(preview|release))?|builder\/(?:blog-layout|releases))$/);
            const response = await request({ op: 'route', method, path: url.pathname,
                query: Object.fromEntries(url.searchParams), form: Object.fromEntries(new URLSearchParams(nativeRequest.postData() || '')) });
            if (method === 'POST') posts.push(response.status);
            if (response.headers.Location) {
                assert.equal(response.status, 303);
                assert.equal(response.headers.Location, url.pathname.endsWith('/website-change')
                    ? '/services/10/articles?check_release=1#article-selected-release' : url.pathname);
                // Keep the real 303 evidence and intercept the browser's next navigation too.
                return route.fulfill({ status: 200, contentType: 'text/html', headers: { refresh: `0; url=${origin}${response.headers.Location}` }, body: '' });
            }
            return route.fulfill({ status: response.status, contentType: 'text/html', body: response.body });
        });

        const page = await context.newPage();
        page.setDefaultTimeout(8000);
        const main = page.getByRole('main');
        async function openReview(id) {
            await page.goto(`${origin}/services/10/articles/${id}/preview`);
            const link = main.getByRole('link', { name: 'Review Blog release', exact: true });
            await tabTo(page, link);
            assert.ok((await link.boundingBox()).height >= 44);
            await page.keyboard.press('Enter');
            await main.getByRole('heading', { name: 'Review Blog release', exact: true }).waitFor();
        }
        async function confirm(label, nextMessage) {
            const checkbox = main.getByRole('checkbox');
            await tabTo(page, checkbox);
            await page.keyboard.press('Space');
            assert.equal(await checkbox.isChecked(), true);
            const button = main.getByRole('button', { name: label });
            await tabTo(page, button);
            assert.ok((await button.boundingBox()).height >= 44);
            await page.keyboard.press('Enter');
            await main.getByRole('status').filter({ hasText: nextMessage }).waitFor();
        }

        await page.goto(origin + '/services/10/builder/releases');
        assert.equal(await main.getByRole('link', {name: /Check Blog release/}).count(), 0);
        await openReview(first);
        const prepared = main.getByRole('region', { name: 'Prepared release' });
        assert.match(await prepared.innerText(), /Spring notes.*Article version 1/);
        assert.match(await prepared.innerText(), /\/blog\/spring-notes\//);
        assert.match(await prepared.innerText(), /Reading.*Author and topic shown/);
        assert.match(await prepared.innerText(), /Topic archives[\s\S]*Field notes.*1 article/);
        const appearance = prepared.getByText('Published website appearance', { exact: true });
        await tabTo(page, appearance);
        await page.keyboard.press('Space');
        await prepared.getByText('The public footer', { exact: true }).waitFor();
        assert.equal(await prepared.getByText('Unselected Harbor', { exact: true }).count(), 0);
        const read = prepared.getByText('Read this article version', { exact: true });
        await tabTo(page, read);
        await page.keyboard.press('Space');
        await prepared.getByText('The original saved article text. <mark>Literal text</mark>', { exact: true }).waitFor();
        assert.equal(await prepared.locator('mark').count(), 0);
        assert.equal(posts.length, 0);
        await confirm('Select checked release', 'Checked Blog release selected.');
        const initialDelivery = await request({ op: 'delivery' });
        await page.goto(origin + '/services/10/articles?q=notes');
        const check = main.getByRole('link', {name:'Check selected release',exact:true});
        await tabTo(page, check);
        await page.keyboard.press('Enter');
        await main.getByText('This saved version (1) is in the selected release.',{exact:true}).waitFor();
        assert.equal(await main.getByText('Not in the selected release.',{exact:true}).count(),1);
        assert.equal(new URL(page.url()).searchParams.get('q'),'notes');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await tabTo(page, main.getByRole('link', {name:'Hide release details',exact:true}));
        await page.keyboard.press('Enter');
        await check.waitFor();
        assert.equal(posts.length,1);

        await page.goto(`${origin}/blog/`);
        assert.equal(await page.locator('header').evaluate(el => getComputedStyle(el).borderBottomColor), 'rgb(136, 102, 51)');
        assert.equal(await page.getByRole('contentinfo').innerText(), 'The public footer');
        const topic = main.getByRole('navigation', { name: 'Topics' }).getByRole('link', { name: 'Field notes' });
        const archivePath = await topic.getAttribute('href');
        assert.match(archivePath, /^\/blog\/topics\/field-notes-[a-f0-9]{64}\/$/);
        await tabTo(page, topic);
        assert.ok((await topic.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        await main.getByRole('heading', { name: 'Field notes', exact: true }).waitFor();
        assert.equal(await main.getByRole('link', { name: 'Spring notes' }).count(), 1);
        assert.equal(await main.getByRole('link', { name: 'Summer notes' }).count(), 0);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        const allArticles = main.getByRole('link', { name: 'All articles' });
        await tabTo(page, allArticles);
        await page.keyboard.press('Enter');
        await main.getByRole('heading', { name: 'Articles', exact: true }).waitFor();
        await page.goto(`${origin}/services/10/articles/${first}/release`);

        const editLayout = main.getByRole('link', { name: 'Edit saved Blog layout' });
        await tabTo(page, editLayout);
        await page.keyboard.press('Enter');
        await tabTo(page, main.getByRole('radio', { name: /Reading/ }));
        await page.keyboard.press('ArrowDown');
        assert.equal(await main.getByRole('radio', { name: /Photo feature/ }).isChecked(), true);
        const details = main.getByRole('checkbox', { name: 'Show author and topic' });
        await tabTo(page, details);
        await page.keyboard.press('Space');
        await tabTo(page, main.getByRole('button', { name: 'Save layout' }));
        await page.keyboard.press('Enter');
        await main.getByRole('status').filter({ hasText: 'Blog layout saved. Open an article preview to see it.' }).waitFor();
        assert.deepEqual(await request({ op: 'delivery' }), initialDelivery);
        await openReview(second);
        assert.match(await prepared.innerText(), /Spring notes/);
        assert.match(await prepared.innerText(), /Photo feature.*Layout version 1.*Author and topic hidden/);
        assert.match(await main.getByRole('region', { name: 'Selected release' }).innerText(), /Reading.*Author and topic shown/);
        await confirm('Select checked release', 'Checked Blog release selected.');
        await page.goto(`${origin}/blog/`);
        const grid = main.locator('.blog-index-feature');
        const tracks = width >= 768 ? 2 : 1;
        assert.equal(await grid.evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length), tracks);
        assert.equal(await main.getByText('By Alex Rivera').count(), 0);
        const publicArticle = main.getByRole('link', { name: 'Spring notes', exact: true });
        await tabTo(page, publicArticle);
        assert.ok((await publicArticle.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        const intro = main.locator('.blog-article-intro-feature');
        assert.equal(await intro.evaluate(el => getComputedStyle(el).display), tracks === 2 ? 'grid' : 'block');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.equal(await main.getByRole('link', { name: 'Field notes' }).count(), 0);
        assert.equal(await main.getByRole('region', { name: 'More in Field notes' }).count(), 0);
        assert.equal((await page.goto(origin + archivePath)).status(), 404);
        await page.goto(`${origin}/services/10/articles/${second}/release`);

        const earlier = main.getByRole('link', { name: /^Review release [a-f0-9]{12}$/ });
        await tabTo(page, earlier);
        await page.keyboard.press('Enter');
        const rollback = main.getByRole('region', { name: 'Release to restore' });
        await rollback.waitFor();
        assert.match(await rollback.innerText(), /Spring notes/);
        assert.match(await rollback.innerText(), /Reading.*Author and topic shown/);
        assert.match(await rollback.innerText(), /Topic archives[\s\S]*Field notes.*1 article/);
        assert.doesNotMatch(await rollback.innerText(), /Summer notes/);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await confirm('Restore previous release', 'Previous Blog release selected. Your editor drafts are unchanged.');
        assert.deepEqual(posts, [303, 303, 303, 303]);
        const delivery = await request({ op: 'delivery' });
        assert.deepEqual(delivery, initialDelivery);
        const back = main.getByRole('link', { name: 'Back to saved draft preview' });
        await tabTo(page, back);
        await page.keyboard.press('Enter');
        await main.getByRole('heading', { name: 'Preview saved draft' }).waitFor();
        assert.match(await main.locator('article').innerText(), /The second article\./);

        await page.goto(`${origin}/services/10/builder/blog-layout`);
        const showTopicAgain = main.getByRole('checkbox', { name: 'Show author and topic' });
        assert.equal(await showTopicAgain.isChecked(), false);
        await tabTo(page, showTopicAgain);
        await page.keyboard.press('Space');
        await tabTo(page, main.getByRole('button', { name: 'Save layout' }));
        await page.keyboard.press('Enter');
        await main.getByRole('status').filter({ hasText: 'Blog layout saved. Open an article preview to see it.' }).waitFor();
        assert.deepEqual(await request({ op: 'delivery' }), initialDelivery);
        const scheduled = await request({ op: 'draft', title: 'Scheduled story', body: 'Held until the reviewed time.', topic: 'Field notes', revision: 0 });
        const plan = await request({ op: 'route', path: `/services/10/articles/${scheduled}/publication-plan`, method: 'POST',
            form: { _csrf: 'synthetic-blog-release-review', action: 'save', article_revision: '1', plan_version: '0',
                local_time: '2099-05-05T10:05', timezone: 'UTC', checked_utc: '2099-05-05T10:05:00Z' } });
        assert.equal(plan.status, 303);
        await openReview(scheduled);
        const showSchedule = prepared.getByText('Schedule for the planned time', { exact: true });
        await tabTo(page, showSchedule);
        await page.keyboard.press('Space');
        await prepared.getByText('2099-05-05T10:05:00Z', { exact: true }).waitFor();
        const scheduleConfirmation = prepared.getByRole('checkbox', { name: 'I approve this release for the planned time.' });
        await tabTo(page, scheduleConfirmation);
        await page.keyboard.press('Space');
        const scheduleButton = prepared.getByRole('button', { name: 'Schedule release', exact: true });
        await tabTo(page, scheduleButton);
        assert.ok((await scheduleButton.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        await main.getByRole('status').filter({ hasText: 'Blog release scheduled.' }).waitFor();
        const savedSchedule = main.getByRole('region', { name: 'Scheduled release' });
        await savedSchedule.getByText(/This release is scheduled for/).waitFor();
        assert.deepEqual(await request({ op: 'delivery' }), initialDelivery);
        const approval = await request({op:'synthetic-schedule-evidence',article:scheduled});
        const postCount = posts.length;
        const knownReason = /differs from the plan that was approved|The saved Blog release selection changed|differs from the approved release/;
        for (const [mode,reason] of [
            ['plan',/differs from the plan that was approved/],
            ['selection',/The saved Blog release selection changed/],
            ['candidate',/differs from the approved release/],
            ['historical',null],
        ]) {
            const stored = await request({op:'synthetic-schedule-evidence',article:scheduled,mode,original:approval});
            await openReview(scheduled);
            await savedSchedule.getByText(/This schedule needs a fresh release review/).waitFor();
            if (reason) await savedSchedule.getByText(reason).waitFor();
            else assert.equal(await savedSchedule.getByText(knownReason).count(),0,'No inferred reason for historical needs-review status');
            await tabTo(page,savedSchedule.getByRole('link',{name:'Review the planned time'}));
            assert.deepEqual(await request({op:'synthetic-schedule-evidence',article:scheduled}),stored);
            assert.deepEqual(await request({op:'delivery'}),initialDelivery);
            assert.equal(posts.length,postCount);
        }
        await request({op:'synthetic-schedule-evidence',article:scheduled,mode:'restore',original:approval});
        await request({ op: 'set-synthetic-schedule-time', article: scheduled, past: true });
        await openReview(scheduled);
        await savedSchedule.getByText(/The planned time has passed/).waitFor();
        assert.equal(await savedSchedule.locator('time').getAttribute('datetime'), '2020-05-05T10:05:00Z');
        assert.match(await savedSchedule.innerText(), /has not been recorded as selected/);
        assert.match(await savedSchedule.innerText(), /does not check what visitors can see/);
        await tabTo(page,savedSchedule.getByRole('link',{name:'Change or cancel the planned time'}));
        assert.deepEqual(await request({ op: 'delivery' }), initialDelivery);
        await request({ op: 'set-synthetic-schedule-time', article: scheduled, past: false });
        assert.deepEqual(await request({ op: 'publish-due', clock: '2099-05-05T10:05:00Z' }), { selected: 1, review: 0 });
        await page.goto(`${origin}/blog/scheduled-story/`);
        await main.getByRole('heading', { name: 'Scheduled story' }).waitFor();
        const more = main.getByRole('region', { name: 'More in Field notes', exact: true });
        const spring = more.getByRole('link', { name: 'Spring notes', exact: true });
        assert.equal(await more.getByRole('link').count(), 1, 'The rolled-back summer article is not a related link.');
        assert.equal(await spring.getAttribute('href'), '/blog/spring-notes/');
        await tabTo(page, spring);
        assert.ok((await spring.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        await main.getByRole('heading', { name: 'Spring notes', exact: true }).waitFor();
        await main.getByRole('region', { name: 'More in Field notes', exact: true }).getByRole('link', { name: 'Scheduled story', exact: true }).waitFor();
        await checkWebsiteChange({page, main, context, request, posts});
        await keepArticles({page, main, first, request, posts});
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    });
}

// Continue with the same selected multi-article Blog. No script, provider or automatic reapproval.
async function checkWebsiteChange({page, main, context, request, posts}) {
    const start = posts.length;
    const release = origin + '/services/10/builder/releases';
    const path = '/services/10/articles?check_release=1#article-selected-release';
    await page.goto(release);
    const handoff = main.getByRole('link', {name: 'Check Blog release (new tab)'});
    assert.equal(await handoff.getAttribute('href'), path);
    assert.match(await main.innerText(), /Your Blog has a separate release/);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await tabTo(page, main.getByRole('link', {name: 'Review checked release', exact: true}));
    await page.keyboard.press('Enter');
    await page.waitForURL(release + '#checked-release-confirmation');
    const approve = main.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'});
    await tabTo(page, approve);
    await page.keyboard.press('Space');
    assert.equal(await approve.isChecked(), true);
    await tabTo(page, main.getByRole('button', {name: 'Publish checked release'}));
    await page.keyboard.press('Enter');
    await main.getByRole('heading', {name: 'Next, check your Blog'}).waitFor();
    assert.deepEqual(posts.slice(start), [200]);
    const held = await request({op: 'delivery'});
    assert.ok(held.files['index.html']);
    assert.equal(held.files['blog/spring-notes/index.html'], undefined);

    await tabTo(page, handoff);
    const [library] = await Promise.all([context.waitForEvent('page'), page.keyboard.press('Enter')]);
    library.setDefaultTimeout(8000);
    const comparison = library.getByRole('region', {name: 'Selected Blog release'});
    await comparison.getByText('Blog delivery is paused.', {exact: true}).waitFor();
    assert.equal(library.url(), origin + path);
    assert.equal(await library.evaluate(() => window.opener === null && document.documentElement.scrollWidth <= innerWidth), true);
    assert.equal(page.url(), release);
    const review = library.getByRole('link', {name: 'Review Blog release: Spring notes'});
    await tabTo(library, review);
    await library.keyboard.press('Enter');
    await library.getByRole('heading', {name: 'Review Blog release', exact: true}).waitFor();
    assert.match(await library.getByRole('main').innerText(), /Held because the selected website release changed/);
    assert.deepEqual(await request({op: 'delivery'}), held);
    assert.deepEqual(posts.slice(start), [200]);

    await tabTo(library, library.getByRole('main').getByRole('checkbox'));
    await library.keyboard.press('Space');
    await tabTo(library, library.getByRole('button', {name: 'Select checked release'}));
    await library.keyboard.press('Enter');
    await library.getByRole('status').filter({hasText: 'Checked Blog release selected.'}).waitFor();
    assert.deepEqual(posts.slice(start), [200, 303]);
    await library.goto(origin + path);
    await comparison.getByText(/Counts cover/).waitFor();
    assert.equal(await library.getByText('Blog delivery is paused.').count(), 0);
    await library.goto(origin + '/blog/spring-notes/');
    await library.getByRole('heading', {name: 'Spring notes', exact: true}).waitFor();
    await library.getByRole('link', {name: 'Scheduled story', exact: true}).waitFor();
}

async function keepArticles({page, main, first, request, posts}) {
    const before = await request({op: 'delivery'});
    const start = posts.length;
    const path = '/services/10/articles?check_release=1#article-selected-release';
    await request({op: 'draft', article: first, title: 'Unapproved text', body: 'Private diary', revision: 1});
    await request({op: 'remove-image'});
    await request({op: 'website-settings', name: 'Autumn Harbor', accent: '#035', footer: 'Harbor in October'});
    await request({op: 'publish-builder'});
    await page.bringToFront();
    await page.goto(origin + path);
    const comparison = main.getByRole('region', {name: 'Selected Blog release'});
    const link = comparison.getByRole('link', {name: 'Review with approved articles'});
    await tabTo(page, link);
    await page.keyboard.press('Enter');
    await main.getByRole('heading', {name: 'Review with approved articles'}).waitFor();
    const list = main.getByRole('region', {name: 'What stays'});
    assert.match(await list.innerText(), /Spring notes.*Version 1/);
    assert.match(await list.innerText(), /Scheduled story.*Version 1/);
    assert.doesNotMatch(await main.innerText(), /Unapproved text|Private diary|Summer notes/);
    assert.match(await main.getByRole('region', {name: 'From the selected website'}).innerText(), /Harbor in October/);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    assert.equal((await request({op: 'delivery'})).files['blog/index.html'], undefined);
    assert.equal(posts.length, start);

    const confirm = main.getByRole('checkbox', {name: /I approve this Blog release/});
    await tabTo(page, confirm);
    await page.keyboard.press('Space');
    const keep = main.getByRole('button', {name: 'Keep approved articles'});
    await tabTo(page, keep);
    assert.ok((await keep.boundingBox()).height >= 44);
    await page.keyboard.press('Enter');
    await comparison.getByText(/Counts cover/).waitFor();
    assert.equal(page.url(), origin + path);
    assert.deepEqual(posts.slice(start), [303]);
    assert.match(await main.innerText(), /The saved draft is version 2/);
    const after = await request({op: 'delivery'});
    const photos = Object.keys(before.files).filter(file => file.startsWith('blog/') && file.endsWith('.png'));
    assert.ok(photos.length > 0);
    for (const path of photos) assert.equal(after.files[path], before.files[path]);
    await page.goto(origin + '/blog/spring-notes/');
    await main.getByRole('heading', {name: 'Spring notes', exact: true}).waitFor();
    assert.doesNotMatch(await main.innerText(), /Unapproved text|Private diary/);
    assert.equal(await page.getByRole('contentinfo').innerText(), 'Harbor in October');
}
