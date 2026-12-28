import assert from 'node:assert/strict';

export function registerReviewQueueCases({test, environment, startFixture, checkWidth, checkMessageReturn, inbox, platformOrigin}) {
    const list = {method:'GET', path:'/services/10/forms', customer:1};
    const form = {_csrf:'fixture-forms-token', revision:'0', action:'review_next'};
    const next = {name:'Mark reviewed & open next', exact:true};
    const start = {name:'Start review', exact:true};

    test('a new inbox explains how to collect messages and only offers available tools', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:320, javascript:false});
        await page.goto(inbox);
        const welcome = page.getByRole('region', {name:'No messages yet'});
        assert.ok((await welcome.boundingBox()).y < 560);
        assert.match(await welcome.innerText(), /Contact form/);
        assert.doesNotMatch(await welcome.innerText(), /publish a page/);
        assert.equal(await welcome.getByRole('link', {name:'View form pages'}).getAttribute('href'), list.path+'?form_pages=1#form-pages');
        assert.equal(await welcome.getByRole('link', {name:'Open Builder'}).getAttribute('href'), '/services/10/builder');
        assert.equal(await welcome.getByRole('link', {name:'Manage email alerts'}).getAttribute('href'), list.path+'/email-settings');
        assert.equal(await page.getByRole('link', start).count(), 0);
        await welcome.locator('img').evaluate(img => img.decode());
        await checkWidth(page);
        await page.getByText('Search and filters', {exact:true}).press('Enter');
        await page.getByRole('searchbox', {name:'Search sender or message'}).fill('example');
        await page.getByRole('button', {name:'Search messages'}).press('Enter');
        await page.getByRole('heading', {name:'No matching messages', exact:true}).waitFor();
        assert.equal(await welcome.count(), 0);
        const support = await fixture({...list, supportSession:true});
        assert.doesNotMatch(support.body, /Open Builder|Manage email alerts/);
        await fixture({...list, builderEnrolled:false});
        await page.goto(inbox);
        assert.equal(await welcome.getByRole('link', {name:'Open Builder'}).count(), 0);
        assert.doesNotMatch(await welcome.innerText(), /publish a page/);
        await welcome.getByRole('link', {name:'Manage email alerts'}).press('Enter');
        await page.waitForURL(inbox+'/email-settings');
        assert.deepEqual(unexpected, []);
    });

    test('The first message guide distinguishes a saved, published and subsequently paused form', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:390, javascript:true});
        const initial = await fixture({...list, oneFormDraft:true});
        const welcome = page.getByRole('region', {name:'No messages yet'});
        const review = welcome.getByRole('link', {name:'Review saved website'});
        const edit = welcome.getByRole('link', {name:'Edit form'});
        await page.goto(inbox);
        assert.match(await welcome.innerText(), /form is saved in Builder/);
        assert.equal(await review.getAttribute('href'), '/services/10/builder/releases');
        const target = await edit.getAttribute('href');
        assert.match(target, /#design-5-review-\d+$/);
        await fixture({...list, publishFixture:true});
        await page.reload();
        assert.match(await welcome.innerText(), /on the published page/);
        assert.equal(await review.count(), 0);
        assert.equal(await edit.getAttribute('href'), target);
        await fixture({...list, pausedDraft:true});
        await page.reload();
        assert.match(await welcome.innerText(), /published page still includes this form/);
        assert.match(await edit.getAttribute('href'), /#design-2-review-\d+$/);
        await fixture({...list, publishFixture:true});
        await page.reload();
        assert.match(await welcome.innerText(), /form is paused/);
        assert.equal(await review.count(), 0);
        await checkWidth(page);
        assert.deepEqual((await fixture(list)).state, initial.state);
        assert.deepEqual(unexpected, []);
    });

    for (const [width, javascript] of [[320, false], [768, true], [1440, true]]) {
        test('Form pages preserve the queue and open the exact saved block at '+width+'px', {timeout:30000}, async t => {
            const {page, fixture, controls, unexpected} = await environment(t, {width, javascript});
            await page.emulateMedia({colorScheme:width === 320 ? 'dark' : 'light'});
            const seeded = await fixture({...list, seedInbox:true, seedInboxDates:true, seedAlertAttention:true, pausedDraft:true});
            const writes = [];
            page.on('request', req => { if (req.method() !== 'GET') writes.push(req.url()); });
            const query = 'before=27&alerts=attention&q=Sample&received_from=2026-12-04&received_through=2026-12-06&review=needs&organize=1';
            await page.goto(inbox+'?'+query);
            await page.getByRole('link', {name:'Form pages', exact:true}).press('Enter');
            const pages = page.getByRole('region', {name:'Form pages'});
            await pages.waitFor();
            const back = pages.getByRole('link', {name:'Back to messages'});
            assert.equal(await back.getAttribute('href'), list.path+'?'+query);
            assert.doesNotMatch(await page.content(), /Unpublished sample text|LongMessageWord|sample-visitor@example.test/);
            const contact = pages.getByRole('listitem').filter({has:page.getByRole('heading', {name:'Contact'})});
            assert.deepEqual(await contact.locator('dd').allInnerTexts(), ['Paused', 'Enabled']);
            assert.deepEqual(await contact.locator('.form-page-counts strong').allTextContents(), ['27', '1']);
            assert.deepEqual(await pages.locator('.form-page-counts strong').allTextContents(), ['0', '0', '27', '1']);
            const edit = contact.getByRole('link', {name:'Edit form on Contact'});
            const href = await edit.getAttribute('href');
            const [, id, revision] = href.match(/^\/services\/10\/builder\/pages\/(\d+)#design-2-review-(\d+)$/);
            assert.ok((await edit.boundingBox()).height >= 44);
            await checkWidth(page);
            await back.press('Enter');
            await page.waitForURL(inbox+'?'+query);
            await page.getByRole('link', {name:'Form pages', exact:true}).press('Enter');
            // The committed document can be observable before Chromium transfers native
            // fragment focus to Back to messages. Wait for that focus before activating
            // a different destination by keyboard.
            await page.waitForURL(u => u.hash === '#form-pages');
            await back.and(page.locator(':focus')).waitFor({state:'attached'});
            const messages = contact.getByRole('link', {name:'Messages from Contact'});
            await messages.focus();
            await messages.and(page.locator(':focus')).waitFor({state:'visible'});
            await Promise.all([page.waitForURL(u => u.searchParams.get('source_page') === id), page.keyboard.press('Enter')]);
            const expected = new URLSearchParams(query);
            expected.delete('before');
            expected.set('source_page', id);
            assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), Object.fromEntries(expected));
            await page.locator('.site-inbox-page-filter').getByText('Contact', {exact:true}).waitFor();
            await page.locator('#website-message-27').press('Enter');
            const current = page.getByRole('link', {name:'Edit current form in Builder'});
            assert.equal(await current.getAttribute('href'), href);
            if (!javascript) {
                await current.press('Enter');
                await page.waitForURL(platformOrigin+href);
                assert.equal(await page.locator('input[name=access_revision]').inputValue(), revision);
            }
            controls.enlargeText = true;
            await page.goto(inbox+'?form_pages=1');
            await checkWidth(page);
            for (const text of [pages.getByRole('heading', {name:'Form pages'}), page.getByRole('link', {name:'Back to website tools'})]) {
                assert.ok(await text.evaluate(el => el.clientHeight <= parseFloat(getComputedStyle(el).lineHeight) * 2.1),
                    'With enlarged text, the heading and return link wrap by word.');
            }
            assert.deepEqual(writes, []);
            assert.deepEqual((await fixture(list)).state, seeded.state);
            assert.deepEqual(unexpected, []);
        });
    }

    test('Form pages stay private and never point removed receipts at a replacement', async t => {
        const fixture = startFixture(t);
        const directory = {...list, queryString:'form_pages=1'};
        const initial = await fixture({...directory, seedInbox:true});
        assert.match(initial.headers['Cache-Control'], /private, no-store/);
        assert.equal(initial.headers['Referrer-Policy'], 'no-referrer');
        assert.match(initial.body, /#design-5-review-/);
        assert.equal((await fixture({...directory, customer:2})).status, 404);
        const detail = {...list, path:list.path+'/27'};
        const past = await fixture({...detail, removedSource:true});
        assert.match(past.body, /Previous page/);
        assert.match(past.body, /Messages from this page in this folder/);
        assert.doesNotMatch(past.body, /Edit current form|#design-/);
        for (const authority of [{supportSession:true}, {builderEnrolled:false}]) {
            assert.doesNotMatch((await fixture({...directory, ...authority})).body, /#design-|View form pages|id="form-pages"/);
            assert.doesNotMatch((await fixture({...detail, path:list.path+'/26', ...authority})).body, /Edit current form|#design-/);
        }
        assert.deepEqual((await fixture(list)).state, initial.state);
    });

    for (const [width, javascript] of [[320, false], [1200, true]]) {
        test(`an owner can review a filtered queue by keyboard at ${width}px`, {timeout:30000}, async t => {
            const {page, fixture, context, redirects, unexpected} = await environment(t, {width, javascript});
            await page.emulateMedia({colorScheme: javascript ? 'light' : 'dark'});
            const initial = await fixture({...list, seedInbox:true, seedOneReviewed:true, seedInboxDates:true,
                seedAlertAttention:true, builderEnrolled:false,
                seedInboxNames:{27:'Group A', 26:'Group B', 24:'Group C', 23:'Group D'}});
            await page.goto(inbox);
            const first = page.locator('.message-card').first();
            const preview = await first.locator('.site-inbox-preview').boundingBox();
            assert.ok(preview.y + 44 < page.viewportSize().height, 'A message excerpt is visible before scrolling.');
            for (const target of await page.locator('.site-inbox-filters a, .site-inbox-search button:visible').all()) {
                assert.ok((await target.boundingBox()).height >= 44);
            }
            await checkWidth(page);
            await page.locator('#website-message-26').press('Enter');
            const samePage = page.getByRole('link', {name:'Messages from this page in this folder'});
            const source = new URL(await samePage.getAttribute('href'), platformOrigin).searchParams.get('source_page');
            const filters = {before:'28', q:'Group', source_page:source, received_from:'2026-12-04', received_through:'2026-12-06'};
            await page.goto(inbox+'?'+new URLSearchParams(filters));
            const review = page.getByRole('link', start);
            assert.equal(await review.getAttribute('aria-describedby'), 'start-review-help');
            await review.press('Enter');
            const message = async (id, name) => {
                await page.getByRole('heading', {name:'Message from Group '+name, exact:true}).waitFor();
                const url = new URL(page.url());
                assert.equal(url.pathname, list.path+'/'+id);
                assert.deepEqual(Object.fromEntries(url.searchParams), {...filters, review:'needs'});
                await page.locator('#website-message-heading:focus').waitFor();
                await checkWidth(page);
            };
            await message(26, 'B');
            assert.deepEqual(redirects, [], 'Starting review only reads a matching message.');
            const stale = await context.newPage();
            await stale.goto(page.url());
            const skip = page.getByRole('link', {name:'Skip to review actions'});
            await page.keyboard.press('Tab');
            assert.ok(await skip.evaluate(a => a === document.activeElement));
            await page.keyboard.press('Enter');
            await page.locator('#message-review-action:focus').waitFor();
            await page.keyboard.press('Tab');
            assert.ok(await page.getByRole('button', next).evaluate(b => b === document.activeElement));
            await page.keyboard.press('Enter');
            await message(24, 'C');
            await page.getByText(/Previous message marked as reviewed/).waitFor();
            await stale.getByRole('button', next).press('Enter');
            await stale.getByText(/This message changed in another tab/).waitFor();
            assert.equal(new URL(stale.url()).pathname, list.path+'/26');
            assert.equal(await stale.getByRole('button', next).count(), 0);
            await stale.close();
            await page.getByRole('link', {name:'Back to messages', exact:true}).press('Enter');
            await checkMessageReturn(page, 24);
            assert.deepEqual(await page.locator('.message-card').evaluateAll(items => items.map(e => e.id)),
                ['website-message-24', 'website-message-23']);
            await review.press('Enter');
            await message(24, 'C');
            await page.getByRole('button', next).press('Enter');
            await message(23, 'D');
            await page.getByRole('button', {name:'Mark reviewed & return to results', exact:true}).press('Enter');
            await page.getByRole('heading', {name:'No older matching messages', exact:true}).waitFor();
            assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), {...filters, review:'needs'});
            assert.equal(await review.count(), 0);
            assert.equal(await page.getByRole('heading', {name:'All messages reviewed'}).count(), 0);
            const final = await fixture(list);
            assert.deepEqual(final.state, initial.state, 'Review leaves receipts and alert delivery intact.');
            assert.equal(redirects.length, 4);
            assert.deepEqual(unexpected, []);
        });
    }

    test('review follows the archive alert filter and never changes alert states', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:390, javascript:false});
        const initial = await fixture({...list, seedInbox:true, seedAlertAttention:true});
        const moved = await fixture({...list, method:'POST', path:list.path+'/27/inbox-status', form:{...form, action:'archive'}});
        assert.equal(moved.status, 302);
        await page.goto(inbox+'?view=archived&alerts=attention');
        await page.getByRole('link', start).press('Enter');
        await page.getByRole('heading', {name:'Message from Archived sample visitor'}).waitFor();
        await page.getByRole('button', next).press('Enter');
        await page.getByRole('heading', {name:'Message from Sample visitor 27'}).waitFor();
        const filters = {review:'needs', view:'archived', alerts:'attention'};
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), filters);
        // Native fragment focus may arrive after the review page is visible.
        // Let it settle on the actual heading before focusing the return action.
        const resultUrl = inbox + '?' + new URLSearchParams(filters);
        await page.waitForURL(inbox + '/27?' + new URLSearchParams(filters) + '#website-message-heading');
        await page.waitForLoadState('load');
        const heading = page.getByRole('heading', {name:'Message from Sample visitor 27',exact:true});
        await heading.and(page.locator(':focus')).waitFor({state:'attached'});
        const returnToResults = page.getByRole('button', {name:'Mark reviewed & return to results',exact:true});
        await returnToResults.focus();
        await returnToResults.and(page.locator(':focus')).waitFor({state:'visible'});
        await Promise.all([page.waitForURL(resultUrl),page.keyboard.press('Enter')]);
        await page.getByRole('heading', {name:'No matching messages', exact:true}).waitFor();
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), filters);
        assert.equal(await page.getByRole('link', {name:'Archive (2)', exact:true}).count(), 1);
        assert.deepEqual((await fixture(list)).state, initial.state);
        assert.deepEqual(unexpected, []);
    });

    test('review crosses a cursor boundary and resumes in organize mode', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:768, javascript:true});
        await fixture({...list, seedInbox:true});
        await page.goto(inbox+'?review=needs&before=28&organize=1');
        assert.equal(await page.locator('.message-card').count(), 25);
        await page.locator('.message-card').last().press('Enter');
        await page.getByRole('heading', {name:'Message from Sample visitor 3', exact:true}).waitFor();
        await page.getByRole('button', next).press('Enter');
        await page.getByRole('heading', {name:'Message from Sample visitor 2', exact:true}).waitFor();
        await page.getByRole('link', {name:'Back to messages', exact:true}).press('Enter');
        await checkMessageReturn(page, 2);
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), {before:'28', review:'needs', organize:'1'});
        assert.equal(await page.getByRole('form', {name:'Organize selected messages'}).count(), 1);
        assert.equal(await page.locator('#website-message-3').count(), 0);
        assert.deepEqual(unexpected, []);
    });

    test('review navigation stays on the original receipt after invalid changes or failed audit', async t => {
        const fixture = startFixture(t);
        const request = {...list, path:list.path+'/27', query:{review:'needs'}};
        const first = await fixture({...request, seedInbox:true, seedAlertAttention:true});
        assert.match(first.body, /value="review_next"/);
        const post = {...request, method:'POST', path:request.path+'/review-status', form};
        const support = await fixture({...request, supportSession:true});
        assert.doesNotMatch(support.body, /value="review_next"/);
        for (const change of [
            {supportSession:true}, {failAudit:true}, {form:{...form, _csrf:'invalid'}},
            {form:{...form, revision:'2'}}, {query:{}}, {query:{review:'reviewed'}},
            ...[{alerts:'unknown'}, {q:['bad']}, {q:'nothing-matches'}, {before:'27'}, {view:'archived'},
                {view:['archived']}, {received_from:'2026-02-31'}].map(extra=>({query:{review:'needs', ...extra}})),
        ]) {
            const response = await fixture({...post, ...change});
            assert.equal(response.status, 302);
            assert.equal(new URL(response.location, platformOrigin).pathname, request.path);
            const current = await fixture(request);
            assert.match(current.body, /value="review_next"/);
            assert.match(current.body, /name="revision" value="0"/);
            assert.deepEqual(current.state, first.state);
        }
        const denied = await fixture({...post, customer:2});
        assert.equal(denied.status, 404);
        assert.doesNotMatch(denied.body, /Sample visitor/);
        const saved = await fixture({...post, form:{...form, next:'https://example.invalid', next_id:'3'}});
        assert.equal(saved.location, list.path+'/26?review=needs#website-message-heading');
        assert.deepEqual(saved.state, first.state);
    });

    test('the review shortcut handles another tab taking the next message', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:390, javascript:true});
        await fixture({...list, seedInbox:true});
        const batch = await fixture({...list, method:'POST', path:list.path+'/inbox-status',
            form:{_csrf:form._csrf, action:'review', selection:Array.from({length:25}, (_, i) => (27-i)+':0')}});
        assert.equal(batch.status,302);
        await page.goto(inbox+'?review=needs');
        assert.equal(await page.locator('.message-card').count(), 2);
        await page.getByRole('link', start).press('Enter');
        const advance = page.getByRole('button', next);
        await advance.waitFor();
        const other = await fixture({method:'POST', path:list.path+'/1/review-status', customer:1,
            form:{...form, action:'reviewed'}});
        assert.equal(other.status,302);
        await advance.press('Enter');
        await page.getByRole('heading', {name:'All messages reviewed', exact:true}).waitFor();
        assert.equal(page.url(), inbox+'?review=needs');
        await page.getByRole('link', {name:'Clear review filter'}).press('Enter');
        await page.waitForURL(inbox);
        assert.equal(await page.locator('.message-card').count(), 25);
        assert.equal(await page.locator('.site-inbox-needs-review').count(), 0);
        assert.equal(await page.getByRole('link', start).count(), 0);
        assert.deepEqual(unexpected, []);
    });
}
