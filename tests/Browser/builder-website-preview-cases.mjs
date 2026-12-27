import assert from 'node:assert/strict';
import {registerWebsiteBlockCases} from './builder-website-block-cases.mjs';
import {registerDeviceReviewCases} from './builder-website-device-cases.mjs';
import {registerReleaseImpactCases} from './builder-release-impact-cases.mjs';
import {registerReleaseOverviewCases} from './builder-release-overview-cases.mjs';
import {registerReleaseGalleryCases} from './builder-release-gallery-cases.mjs';

export function registerWebsitePreviewCases({test, fixture, mount, origin, base, save}) {
    const review = base + '/releases';
    const endpoint = review + '/preview';
    const token = 'authoring-release-token';
    const pin = {page_id: '1', revision: '3'};

    async function session(t, width = 1440) {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width === 320});
        const page = await context.newPage();
        const errors = [];
        page.setDefaultTimeout(8500);
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(unexpected, []);
            assert.deepEqual(errors, []);
            assert.deepEqual(requests.filter(r => r.method !== 'GET' && r.path !== base + '/canvas').map(r => r.path), []);
        });
        const dialog = page.locator('dialog.website-preview[open]');
        const control = name => dialog.locator('[data-website-' + name + ']');
        const frame = dialog.frameLocator('.wpv-viewport iframe');
        const start = page.locator('[data-preview-candidate]');
        const ready = async path => {
            await dialog.locator('.wpv-viewport[aria-busy=false] iframe').waitFor();
            assert.equal(await control('path').textContent(), path);
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        };
        return {call, page, requests, dialog, control, frame, start, ready};
    }

    registerWebsiteBlockCases({test, session, origin, base, review, endpoint, token, save});
    registerDeviceReviewCases({test, session, origin, base, review, endpoint, token});
    registerReleaseGalleryCases({test, session, origin, base, save, review, endpoint, token});
    registerReleaseOverviewCases({test, session, fixture, mount, origin, base, save, review, endpoint, token});
    registerReleaseImpactCases({test, session, fixture, mount, origin, base, save, review, endpoint, token});

    test('Website preview requires a direct owner and exactly one current site or page reference', async t => {
        const call = fixture(t);
        const get = (query, context = {}) => call({path: endpoint, query, ...context});
        const initial = await get(pin);
        assert.equal(initial.status, 200);
        const data = JSON.parse(initial.body);
        assert.match(data.id, /^[a-f0-9]{64}$/);
        assert.match(initial.headers['Content-Type'], /^application\/json/);
        assert.match(initial.headers['Cache-Control'], /private, no-store/);
        assert.equal(initial.headers['Cross-Origin-Resource-Policy'], 'same-origin');
        assert.equal(initial.headers['X-Content-Type-Options'], 'nosniff');
        assert.deepEqual(JSON.parse((await get({candidate: data.id})).body), data);
        const denied = async (status, query, context) => {
            const result = await get(query, context);
            assert.equal(result.status, status);
            assert.equal(result.body, '{}');
            assert.equal(result.audits, initial.audits);
            assert.equal(result.releaseCount, 0);
        };
        for (const invalid of [{}, {page_id: '1'}, {revision: '3'}, {...pin, candidate: data.id},
            {candidate: [data.id]}, {candidate: data.id.toUpperCase()}, {...pin, revision: '03'}, {...pin, page_id: ['1']}]) {
            await denied(400, invalid);
        }
        await denied(409, {...pin, revision: '1'});
        await denied(409, {candidate: '0'.repeat(64)});
        await denied(403, pin, {actor: null});
        await denied(403, pin, {actor: 3});
        await denied(404, pin, {actor: 2});
        await denied(404, pin, {actor: 1, control: 'hold'});
        await denied(403, pin, {control: 'revoke_role'});
    });

    test('Website preview starts at the saved page, follows links by keyboard, returns focus and never approves a release', async t => {
        const {call, page, requests, dialog, control, frame, start, ready} = await session(t);
        await save(call);
        await page.goto(origin + base + '/pages/2#design');
        const editor = page.locator('.visual-editor[open]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
        await editor.locator('[data-canvas-publish]').press('Enter');
        const launch = editor.locator('[data-release-website]');
        await launch.press('Enter');
        await ready('/contact');
        assert.equal(await control('edit').isVisible(), false);
        assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        await control('next').press('Enter');
        await ready('/');
        assert.equal(await control('count').textContent(), '2 of 2 viewed');
        assert.equal(await control('next').isVisible(), false);
        // This is a different page from the editor underneath the preview.
        await control('pick').press('Enter');
        await control('block').selectOption('2');
        assert.ok(await control('resume').isHidden());
        assert.match(await control('open-block').getAttribute('href'), /\/pages\/1#design-2-review-\d+$/);
        await control('cancel-pick').press('Enter');
        const photo = frame.getByAltText('Synthetic project photo');
        await photo.evaluate(el => el.decode());
        assert.match(await photo.getAttribute('src'), /^blob:/);
        const thumbnail = dialog.locator('[aria-current=page] .wpv-cover img');
        assert.equal(await thumbnail.getAttribute('src'), await photo.getAttribute('src'));
        await frame.getByRole('link', {name: 'Discuss a project'}).press('Enter');
        await ready('/contact');
        await control('back').press('Enter');
        await ready('/');
        await control('forward').press('Enter');
        await ready('/contact');
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'detached'});
        assert.ok(await launch.evaluate(el => el === document.activeElement));
        assert.equal(requests.filter(r => r.path === endpoint).length, 1);
        await launch.press('Enter');
        await ready('/contact');
        await control('continue').press('Enter');
        await page.waitForURL(/\/releases\?from_preview=[a-f0-9]{64}$/);
        assert.equal(new URL(page.url()).searchParams.get('from_preview'), await start.getAttribute('data-preview-candidate'));
        await page.getByRole('heading', {name: 'This version matches your preview'}).waitFor();
        assert.equal(await page.getByRole('link', {name: 'Continue to link checks'}).getAttribute('href'), '#saved-link-checks');
        await start.press('Enter');
        await ready('/');
        assert.equal(await control('edit').getAttribute('href'), base + '/pages/1#design');
        await control('continue').press('Enter');
        assert.equal(await page.evaluate(() => document.activeElement.id), 'saved-link-checks');
        assert.equal(await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).isChecked(), false);
        assert.equal((await call({path: review})).releaseCount, 0);
    });

    for (const moveFocus of [false, true]) test('Website preview module failure retains review focus ' + (moveFocus ? 'after moving to review' : 'on launcher'), {timeout:30000}, async t => {
        const {call,page,requests,dialog}=await session(t,320);
        await save(call);
        await page.goto(origin + base + '/pages/2#design');
        const editor=page.locator('.visual-editor[open]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
        await editor.locator('[data-canvas-publish]').press('Enter');
        const launch=editor.locator('[data-release-website]');
        const reviewLink=editor.locator('[data-release-review]');
        let began,release,modules=0;
        const started=new Promise(resolve=>began=resolve);
        const hold=new Promise(resolve=>release=resolve);
        await page.route(url=>url.pathname==='/assets/builder-website-preview.js',async route=>{
            modules++;began();await hold;await route.abort();
        });
        try {
            await launch.press('Enter');
            await started;
            assert.equal(await launch.evaluate(el=>el===document.activeElement),true,'Pending module load preserves launcher focus.');
            assert.equal(await launch.getAttribute('aria-disabled'),'true');
            assert.equal(await launch.isDisabled(),true);
            assert.match(await editor.locator('[data-release-note]').innerText(),/Opening saved website preview/);
            await page.keyboard.press('Enter');
            await launch.evaluate(button=>button.click());
            assert.equal(modules,1);
            if(moveFocus) await reviewLink.focus();
        } finally {release();}
        await editor.locator('[data-release-note]').filter({hasText:'Website preview is unavailable'}).waitFor();
        assert.equal(await (moveFocus?reviewLink:launch).evaluate(el=>el===document.activeElement),true);
        assert.equal(await launch.isEnabled(),true);
        assert.equal(await launch.getAttribute('aria-disabled'),null);
        assert.equal(await dialog.count(),0);
        assert.equal(await reviewLink.getAttribute('href'),review);
        assert.equal(requests.filter(r=>r.path===endpoint).length,0);
        assert.equal((await call({path:review})).releaseCount,0);
    });

    for (const reopenBeforeReady of [false,true]) test('Closing a pending Website preview module retires that launch ' + (reopenBeforeReady?'when reopening before load':'before reopening'), {timeout:30000}, async t => {
        const {call,page,requests,dialog,ready}=await session(t,320);
        await save(call);
        await page.goto(origin+base+'/pages/2#design');
        const editor=page.locator('.visual-editor[open]');
        const panel=editor.locator('[data-release-panel]');
        const launch=editor.locator('[data-release-website]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
        await editor.locator('[data-canvas-publish]').press('Enter');
        let began,release;
        const started=new Promise(resolve=>began=resolve);
        const hold=new Promise(resolve=>release=resolve);
        await page.route(url=>url.pathname==='/assets/builder-website-preview.js',async route=>{
            began();await hold;await route.fallback();
        });
        try {
            await launch.press('Enter');
            await started;
            await panel.locator('[data-release-close]').press('Enter');
            await panel.waitFor({state:'hidden'});
            if(reopenBeforeReady){
                await editor.locator('[data-canvas-publish]').press('Enter');
                assert.equal(await launch.isEnabled(),true,'A reopened review is not disabled by an old launch.');
            }
        } finally {release();}
        // Await the actual same module, rather than a timeout, before checking that the old launch is retired.
        await page.evaluate(async()=>{await import('/assets/builder-website-preview.js?v=device-focus-4');});
        assert.equal(await dialog.count(),0);
        assert.equal(requests.filter(r=>r.path===endpoint).length,0);
        if(!reopenBeforeReady) await editor.locator('[data-canvas-publish]').press('Enter');
        assert.equal(await launch.isEnabled(),true);
        await launch.press('Enter');
        await ready('/contact');
        assert.equal(requests.filter(r=>r.path===endpoint).length,1);
        assert.equal((await call({path:review})).releaseCount,0);
    });

    for (const width of [320, 768, 1200]) {
        test('Website preview at ' + width + 'px searches a larger site and changes device without losing the current page', async t => {
            const {call, page, dialog, control, frame, start, ready} = await session(t, width);
            for (let i = 1; i <= 5; i++) {
                const saved = await call({path: base + '/pages', method: 'POST', form: {
                    _csrf: token, title: 'Kitchen workshop ' + i, slug: '/classes-' + i,
                    content_mode: 'blocks', block_stack_json: JSON.stringify([{
                        type: 'content', heading: 'Class ' + i, body: 'Learn to make your own fresh pasta.',
                    }]),
                }});
                assert.equal(saved.status, 302);
            }
            await page.goto(origin + review);
            await start.press('Enter');
            await ready('/');
            const toggle = control('toggle');
            if (await toggle.isVisible()) await toggle.press('Enter');
            const search = dialog.locator('input[type=search]');
            await search.fill('nothing');
            await control('empty').waitFor();
            await search.press('Escape');
            assert.equal(await search.inputValue(), '');
            await search.fill('Kitchen workshop');
            await search.press('ArrowDown');
            const results = control('pages').locator('button:visible');
            assert.ok(await results.first().evaluate(el => el === document.activeElement));
            await page.keyboard.press('End');
            assert.ok(await results.last().evaluate(el => el === document.activeElement));
            await page.keyboard.press('Home');
            await page.keyboard.press('ArrowUp');
            assert.ok(await search.evaluate(el => el === document.activeElement));
            await search.fill('CLASSES-4');
            assert.equal(await results.count(), 1);
            if (await toggle.isVisible()) {
                await toggle.press('Enter');
                await toggle.press('Enter');
                assert.ok(await search.evaluate(el => document.activeElement === el));
            }
            await search.press('Enter');
            await ready('/classes-4');
            const focus = await frame.locator('main').evaluate(el => el.ownerDocument.activeElement === el);
            assert.ok(focus);
            assert.equal(await control('count').textContent(), '2 of 7 viewed');
            for (const size of [390, 768, 1200]) {
                await dialog.locator('[data-website-size="' + size + '"]').press('Enter');
                assert.equal(await frame.locator('html').evaluate(el => el.clientWidth), size);
                assert.equal(await control('path').textContent(), '/classes-4');
            }
            await control('back').press('Enter');
            await ready('/');
            if (await toggle.isVisible()) await toggle.press('Enter');
            assert.equal(await search.inputValue(), '');
            await control('next').press('Enter');
            await ready('/classes-1');
            assert.ok(await control('forward').isDisabled());
        });
    }

    test('Website preview keeps same-site redirects and anchors inside the site and suppresses external effects', async t => {
        const {call, page, requests, control, frame, start, ready} = await session(t);
        const saved = await call({path: base + '/pages/1', method: 'POST', form: {
            _csrf: token, title: 'Garden studio', slug: '/', is_homepage: '1', access_revision: pin.revision,
            content_mode: 'blocks', block_stack_json: JSON.stringify([{
                type: 'cards', heading: 'Visit the studio', items: [
                    {heading: 'Studio', body: 'Contact the office.', button: {label: 'Former address', url: '/office'}},
                    {heading: 'Partners', body: 'Meet our partners.', button: {label: 'Partner site', url: 'https://away.example.test/'}},
                ],
            }]),
        }});
        assert.equal(saved.status, 302);
        const redirect = await call({path: review, method: 'POST', form: {
            _csrf: token, action: 'save', revision: String(saved.revision), redirects: '/office -> /contact',
        }});
        assert.equal(redirect.status, 200);
        // Exercise the reader with a submit control, external image, widget and
        // fragment while still using the checked manifest and HTML from PHP.
        await page.route('**/releases/preview?*', async route => {
            const query = Object.fromEntries(new URL(route.request().url()).searchParams);
            const data = JSON.parse((await call({path: endpoint, query})).body);
            data.pages[1].html = data.pages[1].html.replace('</main>', [
                '<a href="#call">Find the form</a>',
                '<iframe src="https://away.example.test/widget"></iframe>',
                '<script>parent.postMessage("bad","*")</script>',
                '<img src="https://away.example.test/image" alt="Remote">',
                '<div style="height:1100px"></div>',
                '<section id="call"><form action="https://away.example.test/send">',
                '<input name="email"><input type="hidden" value="private"><button>Send</button></form></section>',
                '</main>',
            ].join(''));
            await route.fulfill({json: data});
        });
        await page.goto(origin + review);
        await start.press('Enter');
        await ready('/');
        const before = requests.length;
        const external = frame.getByRole('link', {name: 'Partner site'});
        assert.equal(await external.getAttribute('aria-disabled'), 'true');
        await external.click({force: true});
        assert.match(await control('note').textContent(), /outside/);
        await frame.getByRole('link', {name: 'Former address'}).press('Enter');
        await ready('/contact');
        assert.match(await control('note').textContent(), /Redirected to Contact/);
        assert.equal(await frame.locator('iframe,form,script,a[href],input[type=hidden],img').count(), 0);
        assert.equal(await frame.locator('#call [inert]').count(), 2);
        await frame.getByRole('link', {name: 'Find the form'}).press('Enter');
        await ready('/contact');
        assert.ok(await frame.locator('#call').evaluate(el => el === el.ownerDocument.activeElement && el.ownerDocument.defaultView.scrollY > 0));
        await control('back').press('Enter');
        await ready('/contact');
        assert.equal(page.url(), origin + review);
        assert.equal(requests.length, before);
    });

    test('Website preview detects a later save on entry and again when continuing from an open preview', async t => {
        const {call, page, control, start, ready} = await session(t);
        await page.goto(origin + review);
        await save(call);
        await start.press('Enter');
        await control('state').getByText('Check the saved version').waitFor();
        assert.ok(await control('retry').isHidden());
        assert.ok(await control('continue').isHidden());
        await control('return').press('Enter');
        assert.ok(await start.evaluate(el => el === document.activeElement));

        await page.goto(origin + base + '/pages/1#design');
        const editor = page.locator('.visual-editor[open]');
        await editor.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
        await editor.locator('[data-canvas-publish]').press('Enter');
        await editor.locator('[data-release-website]').press('Enter');
        await ready('/');
        await save(call, 'A newer page title', 'Latest draft');
        await control('continue').press('Enter');
        await page.getByRole('alert').filter({hasText: 'changed after your preview'}).waitFor();
        assert.notEqual(new URL(page.url()).searchParams.get('from_preview'), await start.getAttribute('data-preview-candidate'));
        assert.equal((await call({path: review})).releaseCount, 0);
    });

    test('Website preview drops a delayed result after Escape, retries temporary failures and clears stale page contents', async t => {
        const {page, dialog, start, control, ready} = await session(t);
        await page.goto(origin + review);
        let release;
        const waiting = new Promise(resolve => { release = resolve; });
        let seen;
        const requested = new Promise(resolve => { seen = resolve; });
        await page.route('**/releases/preview?*', async route => {
            seen();
            await waiting;
            await route.fulfill({status: 403, body: '{}'});
        }, {times: 1});
        try {
            await start.press('Enter');
            await requested;
            await page.keyboard.press('Escape');
            await dialog.waitFor({state: 'detached'});
        } finally {
            release();
        }
        await page.route('**/releases/preview?*', r => r.fulfill({status: 503, body: '{}'}), {times: 1});
        await start.press('Enter');
        await control('retry').waitFor();
        assert.equal(await dialog.locator('iframe').count(), 0);
        await control('retry').press('Enter');
        await ready('/');
        await control('close').press('Enter');
        assert.equal(await page.locator('body > dialog.website-preview').count(), 0);
    });

    const brokenPage = async call => {
        const blocks = [
            {type: 'hero', heading: 'From the bakery', body: 'Join our pastry workshops.'},
            {type: 'content', heading: 'Plans for the summer', body: 'Draft agenda', draft_only: true},
            {type: 'cta', heading: 'Book a place', button: {label: 'Find a workshop', url: '/retired'}},
        ];
        const result = await call({path: base + '/pages/1', method: 'POST', form: {
            _csrf: 'authoring-release-token', title: 'Sunday bakery', slug: '/', is_homepage: '1', access_revision: '3',
            content_mode: 'blocks', block_stack_json: JSON.stringify(blocks),
        }});
        assert.equal(result.status, 302);
        return String(result.pages.find(p => Number(p.id) === 1).current_revision_id);
    };

    for (const width of [320, 1440]) {
        test('Website preview link checks at ' + width + 'px open the exact block after draft-only sections and continue after a fix', async t => {
            const call = fixture(t);
            const revision = await brokenPage(call);
            const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width === 320});
            let page = await context.newPage();
            page.setDefaultTimeout(8000);
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            if (width === 320) {
                await page.goto(origin + base + '/pages/1#design');
                const canvas = page.locator('dialog.visual-editor[open]');
                await canvas.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
                await canvas.locator('[data-canvas-publish]').press('Enter');
                await canvas.locator('[data-release-website]').press('Enter');
                const error = page.locator('.website-preview[open] [data-website-state]');
                await error.getByRole('button', {name: 'Review website'}).press('Enter');
                await page.waitForURL(origin + review);
                await page.getByRole('link', {name: 'See what needs fixing'}).press('Enter');
            } else {
                await page.goto(origin + review + '#saved-link-checks');
            }
            const row = page.locator('.release-link-group').filter({hasText: '/retired'});
            assert.match(await row.textContent(), /Find a workshop/);
            assert.match(await row.textContent(), /\/retired/);
            assert.ok(await row.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            const fix = row.getByRole('link', {name: /Edit block 3/});
            assert.equal(await fix.getAttribute('href'), base + '/pages/1#design-3-link-' + revision);
            assert.equal(await page.locator('[data-preview-candidate]').count(), 0);
            const [editPage] = await Promise.all([page.waitForEvent('popup'), fix.press('Enter')]);
            assert.match(page.url(), /\/releases/);
            page = editPage;
            page.setDefaultTimeout(8000);
            page.on('pageerror', error => errors.push(error.message));
            const editor = page.locator('dialog.visual-editor[open]');
            await editor.locator('[data-canvas-preview][aria-busy=false] iframe').waitFor();
            assert.equal(await editor.locator('#visual-section').inputValue(), '2');
            const link = editor.locator('[data-edit-link]');
            assert.ok(await link.evaluate(el => el === document.activeElement));
            await page.keyboard.press('Enter');
            const panel = page.getByRole('dialog', {name: 'Button destination'});
            await panel.locator('[data-link-kind=page]').press('Enter');
            await panel.getByRole('searchbox').fill('/contact');
            await panel.getByRole('radio').check();
            await panel.getByRole('button', {name: 'Apply link'}).press('Enter');
            const stack = JSON.parse(await page.locator('[data-stack-input]').inputValue());
            assert.equal(stack[1].draft_only, true);
            assert.equal(stack[2].button.url, '/contact');
            await editor.locator('[data-canvas-publish]').press('Enter');
            await editor.locator('[data-release-action]').press('Enter');
            // Wait for the real save receipt to expose the next keyboard action.
            await editor.locator('[data-release-state][data-confirmed]').waitFor();
            const openWebsite = editor.locator('[data-release-website]');
            await openWebsite.waitFor();
            await openWebsite.press('Enter');
            const viewer = page.locator('dialog.website-preview[open]');
            const site = viewer.frameLocator('.wpv-viewport iframe');
            const button = site.getByRole('link', {name: 'Find a workshop'});
            await button.waitFor();
            assert.equal(await site.locator('[data-link-block]').count(), 0);
            assert.equal(await site.getByText('Draft agenda').count(), 0);
            await button.press('Enter');
            await site.getByRole('heading', {name: 'Contact', exact: true}).first().waitFor();
            assert.equal(await site.locator('[data-link-block]').count(), 0);
            await viewer.locator('[data-website-continue]').press('Enter');
            await page.waitForURL(/\/releases\?from_preview=/);
            await page.getByText(/No link issues found/).waitFor();
            assert.equal(await page.locator('.release-link-group').count(), 0);
            assert.deepEqual(requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas').map(r => r.path),
                [base + '/pages/1']);
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
    }

    test('Website preview rechecks the revision before following an old block repair shortcut', async t => {
        const {call, page, requests} = await session(t);
        await brokenPage(call);
        await page.goto(origin + review);
        await save(call, 'A rearranged home page', 'Schedule a visit');
        const [editPage] = await Promise.all([page.waitForEvent('popup'), page.getByRole('link', {name: /Edit block 3/}).press('Enter')]);
        const message = editPage.locator('[data-canvas-error]');
        await message.filter({hasText: 'changed after the link check'}).waitFor();
        assert.ok(await message.evaluate(el => el === document.activeElement));
        assert.equal(await editPage.locator('dialog.visual-editor[open]').count(), 0);
        assert.equal(requests.filter(r => r.path === base + '/canvas').length, 0);
        await message.getByRole('link', {name: 'Review the latest saved links'}).press('Enter');
        await editPage.waitForURL(origin + review + '#saved-link-checks');
        await editPage.getByText(/No link issues found/).waitFor();
    });

    test('Website preview keeps a usable canvas and touch controls at 200% text size, including short landscape windows', async t => {
        const {page, dialog, start, ready} = await session(t);
        await page.goto(origin + review);
        await start.press('Enter');
        await ready('/');
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        for (const [width, height] of [[320, 568], [568, 320], [913, 499], [1280, 850]]) {
            await page.setViewportSize({width, height});
            const {fits, clipped, canvas} = await dialog.evaluate(el => ({
                fits: el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1,
                clipped: [...el.querySelectorAll('button, a')].filter(item => {
                    const box = item.getBoundingClientRect();
                    return item.getClientRects().length && (box.width < 44 || box.height < 44 || box.right > innerWidth + 1);
                }).map(item => item.getAttribute('aria-label') || item.textContent.trim()),
                canvas: el.querySelector('.wpv-viewport').clientHeight,
            }));
            assert.ok(fits, 'The viewer must fit at ' + width + 'px');
            assert.deepEqual(clipped, []);
            assert.ok(canvas >= 90, 'Keep a readable page viewport at ' + width + 'px');
        }
    });
}
