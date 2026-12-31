import {test} from 'node:test';
import assert from 'node:assert/strict';

export function registerSavedSectionTests({environment, origin, base, builder, keyboard, capture, shot}) {
    const byName = (scope, role, name) => scope.getByRole(role, {name, exact: true});
    const button = (scope, name) => byName(scope, 'button', name);
    const link = (scope, name) => byName(scope, 'link', name);
    const frames = page => page.frameLocator('dialog iframe');
    const enlarged = page => page.addStyleTag({content: 'html { font-size: 200% !important; }'});

    test('saved section previews stay on a filtered list, switch sizes without fetching and restore keyboard focus', async t => {
        const e = await environment(t, 1440, 'dark', true);
        const {page, fixture, responses} = e;
        await capture(e, 'Planning cards');
        await capture(e, 'Advice & <next> steps', 1);
        const before = (await fixture({path: base})).state;
        const start = responses.length;
        const requests = () => responses.slice(start).filter(row => row.path?.includes('/preview?revision='));

        await page.goto(origin + base);
        await page.getByLabel('Find a saved section', {exact: true}).fill('Home');
        await keyboard(page, button(page, 'Search sections'));
        await page.waitForURL(origin + base + '?q=Home');
        assert.equal(await page.locator('.section-choice').count(), 2);
        assert.equal(requests().length, 0);
        assert.equal(await page.locator('iframe').count(), 0);
        await shot(e, 'saved-sections-results');

        const dialog = page.getByRole('dialog', {name: 'Quick preview'});
        await keyboard(page, button(page, 'Quick preview of Advice & <next> steps'));
        await frames(page).getByText('Listen first', {exact: true}).waitFor();
        assert.equal(await dialog.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await dialog.locator('iframe').getAttribute('referrerpolicy'), 'no-referrer');
        assert.equal(await frames(page).locator('a[href]').count(), 0);
        assert.equal(await button(dialog, 'Close').evaluate(node => document.activeElement === node), true);

        await keyboard(page, button(dialog, 'Phone width'));
        assert.equal((await dialog.locator('iframe').boundingBox()).width, 390);
        assert.equal(requests().length, 1);
        await shot(e, 'saved-section-phone');
        await keyboard(page, button(dialog, 'Next'));
        await frames(page).getByText('Planning', {exact: true}).waitFor();
        assert.equal(await dialog.locator('iframe').count(), 1);
        assert.equal((await dialog.locator('iframe').boundingBox()).width, 390);
        assert.equal(requests().length, 2);
        assert.match(requests()[1].path, /\/sections\/\d+\/preview\?revision=1$/);
        await keyboard(page, button(dialog, 'Phone width'));
        assert.ok((await dialog.locator('iframe').boundingBox()).width > 700);
        assert.equal(requests().length, 2);
        await dialog.locator('iframe').focus();
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        // Native close is queued after the dialog itself stops being visible.
        await page.locator('dialog iframe').waitFor({state: 'detached'});
        const launch = button(page, 'Quick preview of Planning cards');
        assert.equal(await launch.evaluate(node => document.activeElement === node), true);
        assert.equal(await page.locator('iframe').count(), 0);
        assert.equal(page.url(), origin + base + '?q=Home');

        // Close and select a different section in the same task. The old
        // close event must neither clear the new frame nor steal its focus.
        await keyboard(page, launch);
        await frames(page).getByText('Planning', {exact: true}).waitFor();
        await dialog.evaluate(async node => {
            const closed = new Promise(resolve => node.addEventListener('close', resolve, {once: true}));
            node.close();
            document.querySelector('[data-section-peek]').click();
            await closed;
        });
        await frames(page).getByText('Listen first', {exact: true}).waitFor();
        assert.equal(await dialog.locator('iframe').count(), 1);
        assert.equal(await button(dialog, 'Close').evaluate(node => document.activeElement === node), true);
        await keyboard(page, button(dialog, 'Close'));
        await page.locator('dialog iframe').waitFor({state: 'detached'});

        await fixture({control: 'delete_photo'});
        await keyboard(page, launch);
        await dialog.getByText(/Preview unavailable/).waitFor();
        assert.equal(await dialog.locator('iframe').count(), 0);
        assert.equal(await dialog.getByRole('link').count(), 0);
        await keyboard(page, button(dialog, 'Close'));
        await fixture({control: 'restore_photo'});
        assert.deepEqual((await fixture({path: base})).state, before);
        await page.goBack();
        assert.equal(page.url(), origin + base, 'inspecting multiple sections did not pollute Back history');
    });


    for (const width of [320, 1440]) test('Compare saved sections keeps the first preview and its exact destination at ' + width, async t => {
        const e = await environment(t, width, width === 320 ? 'dark' : 'light', true);
        const {page, fixture, responses} = e;
        await capture(e, 'Planning cards');
        await capture(e, 'Advice & next steps', 1);
        await capture(e, 'Our services');
        await page.goto(origin + base + '?q=Home');
        const before = (await fixture({path: base})).state;
        const choices = page.locator('.section-choice');
        const links = await choices.locator('[data-section-detail]').evaluateAll(items => items.map(a => a.href));
        assert.equal(links.length, 3);
        const requests = () => responses.filter(row => row.path?.includes('/preview?revision='));
        const starting = requests().length;
        const dialog = page.getByRole('dialog', {name: 'Quick preview'});
        const panes = dialog.locator('.section-browser-sample');
        const first = panes.first();
        const second = panes.nth(1);
        const original = button(page, 'Quick preview of Our services');
        await original.press('Enter');
        await first.getByRole('link').waitFor();
        const reference = await first.locator('iframe').elementHandle();
        const scroll = await reference.evaluate(frame => {
            frame.contentWindow.scrollTo(0, 100);
            return frame.contentWindow.scrollY;
        });
        await button(dialog, 'Compare').press('Enter');
        await second.getByRole('link').waitFor();
        assert.equal(requests().length, starting + 2);
        assert.equal(await second.locator('[data-section-open]').evaluate(el => el.href), links[1]);
        assert.equal(await first.locator('[data-section-open]').evaluate(el => el.href), links[0]);
        assert.equal(await second.frameLocator('iframe').locator('a[href],script').count(), 0);
        assert.equal(await second.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        assert.equal(await second.locator('iframe').getAttribute('referrerpolicy'), 'no-referrer');
        await shot(e, 'saved-side-by-side');
        if (width === 320) {
            await button(dialog, 'Our services').press('Enter');
            assert.ok(await first.isVisible());
            assert.ok(await second.isHidden());
            await button(dialog, 'Advice & next steps').press('Enter');
            assert.ok(await first.isHidden());
        } else {
            assert.ok((await first.boundingBox()).x < (await second.boundingBox()).x);
            await button(dialog, 'Phone width').press('Enter');
            for (const pane of [first, second]) assert.equal((await pane.locator('iframe').boundingBox()).width, 390);
            await button(dialog, 'Phone width').press('Enter');
            assert.equal(await reference.evaluate(frame => frame.contentWindow.scrollY), scroll);
        }
        assert.equal(requests().length, starting + 2);
        await button(dialog, 'Next').press('Enter');
        await second.getByRole('link').waitFor();
        assert.equal(await second.locator('[data-section-open]').evaluate(el => el.href), links[2]);
        await button(dialog, 'Next').press('Enter');
        await second.getByRole('link').waitFor();
        assert.equal(await second.locator('[data-section-open]').evaluate(el => el.href), links[1]);
        assert.equal(await reference.evaluate(frame => frame.isConnected), true);
        assert.equal(requests().length, starting + 4);
        if (width === 320) {
            await enlarged(page);
            assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await button(dialog, 'Our services').press('Enter');
        }
        await button(dialog, 'End comparison').press('Enter');
        assert.equal(await panes.count(), 1);
        const kept = width === 320 ? 0 : 1;
        assert.equal(await link(dialog, 'Manage section').evaluate(el => el.href), links[kept]);
        assert.equal(requests().length, starting + 4);
        await button(dialog, 'Close').press('Enter');
        // The accessible dialog disappears before the native close event restores focus.
        await page.locator('.section-browser iframe').waitFor({state: 'detached'});
        assert.ok(await choices.nth(kept).locator('[data-section-peek]').evaluate(el => el === document.activeElement));
        assert.equal(page.url(), origin + base + '?q=Home');
        assert.equal(e.posts.length, 3);
        assert.deepEqual((await fixture({path: base})).state, before);
    });

    test('Compare responsive transition keeps focus visible and mounted frames', async t => {
        const e = await environment(t, 1440, 'light', true);
        const {page, fixture, responses, controls} = e;
        await capture(e, 'Planning cards');
        await capture(e, 'Advice & next steps', 1);
        await page.goto(origin + base + '?q=Home');
        const prior=(await fixture({path:base})).state;
        const links=await page.locator('.section-choice [data-section-detail]').evaluateAll(items=>items.map(a=>a.href));
        const req=()=>responses.filter(row=>row.path?.includes('/preview?revision=')).length;
        const initial=req();
        // The first preview must be verified before Compare becomes actionable.
        // Hold that response deliberately so a fast local fixture cannot hide the race.
        let releaseFirst;
        const gate = new Promise(resolve => { releaseFirst = resolve; });
        controls.previewGate = gate;
        t.after(() => releaseFirst());
        const dialog=page.getByRole('dialog',{name:'Quick preview'});
        const compareButton=button(dialog,'Compare');
        const panes=dialog.locator('.section-browser-sample');
        const first=panes.first(), second=panes.nth(1);
        try {
            await keyboard(page, button(page, 'Quick preview of Advice & next steps'));
            await compareButton.waitFor({state:'visible'});
            assert.equal(await compareButton.isDisabled(), true, 'first preview has not verified');
            assert.equal(await first.getByRole('link').count(), 0, 'unverified preview has no destination action');
        } finally {
            releaseFirst();
        }
        await first.getByRole('link').waitFor();
        await compareButton.and(dialog.locator(':enabled')).waitFor({state:'visible'});
        await keyboard(page, compareButton);
        await second.getByRole('link').waitFor();
        const frameA=await first.locator('iframe').elementHandle(), frameB=await second.locator('iframe').elementHandle();
        assert.equal(req(),initial+2);
        const manage=link(first,'Manage section');
        await manage.focus();
        const active=()=>dialog.evaluate(el=>{const a=document.activeElement;return{inside:el.contains(a), visible:!!(a&&a.getClientRects().length&&getComputedStyle(a).visibility!=='hidden'),text:a?.textContent?.trim().slice(0,100),tag:a?.tagName}});
        assert.equal(await manage.evaluate(el => el === document.activeElement), true);
        await page.setViewportSize({width:320,height:950});
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        const narrow=await active();
        assert.ok(await first.isVisible());
        assert.ok(await second.isHidden());
        assert.equal(await manage.evaluate(el => el === document.activeElement), true);
        const side=button(dialog,'Advice & next steps');
        await side.focus();
        assert.equal(await side.evaluate(el => el === document.activeElement), true);
        await page.setViewportSize({width:1440,height:950});
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        const wide=await active();
        assert.ok(await second.isVisible());
        assert.equal(await manage.evaluate(el => el === document.activeElement), true);
        assert.ok(await frameA.evaluate(f=>f.isConnected));
        assert.ok(await frameB.evaluate(f=>f.isConnected));
        assert.equal(req(),initial+2);
        assert.equal(await first.locator('[data-section-open]').evaluate(a=>a.href),links[0]);
        assert.equal(await second.locator('[data-section-open]').evaluate(a=>a.href),links[1]);
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => !document.querySelector('.section-browser iframe'));
        const restored=await button(page,'Quick preview of Advice & next steps').evaluate(el=>el===document.activeElement);
        assert.ok(restored);
        assert.deepEqual((await fixture({path:base})).state,prior);
        assert.ok(narrow.inside&&narrow.visible&&wide.inside&&wide.visible, 'focus must stay visible inside compare dialog at both breakpoint transitions');
    });

    test('Compare saved sections withholds the alternative when the preview is stale', async t => {
        const e = await environment(t, 1200, 'dark', true);
        const {page, fixture} = e;
        await capture(e, 'Reference');
        await capture(e, 'Another section', 1);
        await page.goto(origin + base);
        const before = (await fixture({path: base})).state;
        await button(page, 'Quick preview of Reference').press('Enter');
        const dialog = page.getByRole('dialog', {name: 'Quick preview'});
        const reference = await link(dialog, 'Manage section').getAttribute('href');
        await page.route('**/preview?revision=*', route => route.fulfill({status: 409, contentType: 'text/html', body: '<p>Changed</p>'}));
        await button(dialog, 'Compare').press('Enter');
        await dialog.getByText(/Preview unavailable/).waitFor();
        assert.equal(await dialog.locator('iframe').count(), 1);
        assert.equal(await link(dialog, 'Manage section').getAttribute('href'), reference);
        await button(dialog, 'End comparison').press('Enter');
        assert.equal(await link(dialog, 'Manage section').getAttribute('href'), reference);
        assert.deepEqual((await fixture({path: base})).state, before);
    });

    test('saved section capture preview is pinned and cannot silently follow a changed source', async t => {
        const e = await environment(t, 390, 'light', true);
        const {page, ready, fixture} = e;
        await page.goto(origin + base + '/capture?page=' + ready.home);
        const trigger = button(page, 'Quick preview of Our services');
        const reference = await trigger.getAttribute('data-section-peek');
        assert.match(reference, /position=0&source_revision=\d+&source_hash=[a-f0-9]{64}&format=preview$/);
        await keyboard(page, trigger);
        const dialog = page.getByRole('dialog', {name: 'Quick preview'});
        await frames(page).getByText('Planning', {exact: true}).waitFor();
        assert.equal(await button(dialog, 'Phone width').count(), 0);
        await shot(e, 'source-section-preview');
        await keyboard(page, link(dialog, 'Review this section'));
        await page.getByRole('heading', {name: 'Review your saved section'}).waitFor();
        assert.equal(await page.getByRole('checkbox').isChecked(), false);
        await keyboard(page, link(page, 'Choose a different section'));
        await trigger.waitFor();
        const changed = await fixture({control: 'card_tone', tone: 'light'});
        await keyboard(page, trigger);
        await dialog.getByText(/Preview unavailable/).waitFor();
        assert.equal(e.responses.findLast(row => row.path === reference).response.status, 409);
        assert.deepEqual((await fixture({path: base})).state, changed.state);
        assert.equal(e.posts.length, 0);
    });

    for (const width of [320, 768, 1440]) test('saved section placement keeps page filtering and navigation usable without scripts at ' + width, async t => {
        const e = await environment(t, width, width === 320 ? 'dark' : 'light', false);
        const {page, fixture, ready} = e;
        await capture(e, 'First visit timeline', 1);
        const before = (await fixture({path: base})).state;
        await keyboard(page, link(page, 'Open saved section'));
        await keyboard(page, link(page, 'Choose a page'));
        const search = page.getByRole('searchbox', {name: 'Find a page by title'});
        const preview = page.getByRole('link', {name: /Open page Contact/});
        await search.waitFor();
        assert.match(await preview.getAttribute('href'), new RegExp('^' + builder + '/pages/' + ready.contact + '#design-use-1-1-[1-9][0-9]*$'));
        await page.getByText(/Previewing and adding a copy requires JavaScript/).waitFor();
        assert.equal(await link(page, 'Start a new page').getAttribute('href'), builder + '/pages/create#design-use-1-1-0');
        const legacy = page.getByRole('link', {name: /Open page Legacy/});
        assert.ok(!(await legacy.getAttribute('href')).includes('#design-use'));
        assert.equal(await page.locator('.destination-preview:visible').count(), 0);
        assert.match(await page.locator('.destination-source').innerText(), /Process[\s\S]+Home/);
        await shot(e, 'choose-page');
        if (width === 320) {
            const zoom = () => page.evaluate(() => {
                document.documentElement.style.setProperty('font-size', '200%', 'important');
                return getComputedStyle(document.documentElement).fontSize;
            });
            assert.equal(await zoom(), '32px');
            await shot(e, 'choose-page-text200');
            await search.fill('No "matches" & <saved>');
            await keyboard(page, button(page, 'Search pages'));
            await page.getByText(/No matching pages/).waitFor();
            assert.equal(await search.inputValue(), 'No "matches" & <saved>');
            assert.equal(await preview.count(), 0);
            assert.equal(await zoom(), '32px');
            await shot(e, 'choose-empty-text200');
            await keyboard(page, link(page, 'Clear search'));
            await preview.waitFor();
            await search.fill('tact');
            await search.press('Enter');
            await link(page, 'Clear search').waitFor();
            assert.equal(await page.locator('.destination-list li').count(), 1);
            await keyboard(page, preview);
            await page.waitForURL(url => url.pathname === builder + '/pages/' + ready.contact);
        }
        assert.deepEqual((await fixture({path: base})).state, before);
        assert.equal(e.posts.length, 1);
    });

    test('saved section destination opens a recent page and inserts only after an explicit editor choice', async t => {
        const e = await environment(t, 768, 'light', true);
        const {page, fixture, ready} = e;
        await capture(e, 'First visit timeline', 1);
        const before = (await fixture({path: base})).state;
        await keyboard(page, link(page, 'Open saved section'));
        const destination = link(page, 'Open Contact');
        assert.equal(await destination.getAttribute('href'), builder + '/pages/' + ready.contact);
        await shot(e, 'section-reuse');
        await keyboard(page, destination);
        await page.locator('#block-studio').waitFor({state: 'visible'});
        const stack = page.locator('[data-stack-input]');
        const original = JSON.parse(await stack.inputValue());
        assert.equal(original.length, 1);
        await keyboard(page, button(page, 'Add block'));
        await keyboard(page, button(page, 'My sections'));
        await keyboard(page, page.getByRole('button', {name: /First visit timeline/}));
        assert.deepEqual(JSON.parse(await stack.inputValue()), original);
        await keyboard(page, button(page, 'Insert section into draft'));
        const draft = JSON.parse(await stack.inputValue());
        assert.deepEqual(draft.slice(0, -1), original);
        assert.equal(draft.at(-1).steps[0].heading, 'Listen first');
        assert.deepEqual((await fixture({path: base})).state, before);
        assert.equal(e.posts.length, 1, 'only the explicit section capture was submitted');
    });

    test('saved section external images require a separate choice in the native library', async t => {
        const e = await environment(t, 390, 'dark', false);
        const {page, fixture, ready} = e;
        await fixture({control: 'external_image'});
        await page.goto(origin + base + '/capture?page=' + ready.home);
        assert.equal(await page.locator('[data-section-peek]').count(), 2, 'external card excluded from quick previews');
        await capture(e, 'Linked images');
        await keyboard(page, link(page, 'Open saved section'));
        await link(page, 'Preview in a new tab').waitFor();
        assert.equal(await page.locator('iframe').count(), 0);
        await page.goto(origin + base);
        assert.equal(await page.locator('[data-section-peek]').count(), 0);
        assert.equal(e.responses.filter(row => row.path?.includes('/preview?') || row.path?.includes('format=preview')).length, 0);
        await keyboard(page, link(page, 'Preview and manage Linked images'));
        await link(page, 'Preview in a new tab').waitFor();
        await shot(e, 'section-external-images');
    });

    test('saved section review and search reflow at phone width and 200 percent text', async t => {
        const e = await environment(t, 320, 'dark', true);
        const {page, ready} = e;
        await capture(e, 'W'.repeat(100));
        const saved = await link(page, 'Open saved section').getAttribute('href');
        for (const [name, path] of [
            ['list', base], ['review', base + '/capture?page=' + ready.home + '&position=0'],
            ['choose', base + '/capture?page=' + ready.home], ['manage', saved],
        ]) {
            await page.goto(origin + path);
            await enlarged(page);
            await page.locator('.section-library').waitFor();
            await shot(e, 'section-' + name + '-large');
            if (name === 'list') {
                await page.locator('[data-section-peek]').click();
                await frames(page).getByText('Planning', {exact: true}).waitFor();
                const dialog = page.getByRole('dialog', {name: 'Quick preview'});
                assert.ok(await dialog.evaluate(node => node.scrollWidth <= node.clientWidth + 1));
                await shot(e, 'section-quick-large');
                await page.keyboard.press('Escape');
            }
        }
    });
}
