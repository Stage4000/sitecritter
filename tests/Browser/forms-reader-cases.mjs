import assert from 'node:assert/strict';

const list = {method:'GET', path:'/services/10/forms', customer:1};
const type = 'application/vnd.sitecritter.inbox-reader+json';
const headers = revision => ({HTTP_ACCEPT:type, HTTP_X_SITECRITTER_REVISION:revision});
const open = (page, id, revision = 0) => page.locator('[data-read-message="' + id + ':' + revision + '"]');
const reader = page => page.getByRole('dialog', {name:'Message reader'});
const press = (scope, name) => scope.getByRole('button', {name, exact:true}).press('Enter');

async function loaded(dialog, name) {
    await dialog.getByRole('heading', {name, exact:true}).waitFor();
    assert.equal(await dialog.locator('[data-select]').isEnabled(), true);
}

async function checkFit(dialog) {
    const overflow = await dialog.evaluate(node => [node, ...node.querySelectorAll('.reader-workspace, .reader-pane, #reader-list, form, .reader-actions, .reader-toolbar')]
        .filter(el => el.clientWidth && el.scrollWidth > el.clientWidth + 1)
        .map(el => el.className || el.id || el.tagName));
    assert.deepEqual(overflow, []);
}

export function registerReaderCases({test, environment, startFixture, checkWidth, inbox}) {
    test('Inbox reader returns only one current receipt to its direct owner', async t => {
        const fixture = startFixture(t);
        const seeded = await fixture({...list, seedInbox:true, seedAlertAttention:true, seedOneReviewed:true});
        assert.doesNotMatch(seeded.body, /sample-visitor@example.test|555-0100|(?:LongMessageWord){10}/);
        const read = { ...list, path:list.path+'/27', server:headers('0') };
        const result = await fixture({...read, queryString:'review=reviewed&alerts=attention&q=Sample'});
        assert.equal(result.status, 200);
        assert.equal(result.headers['Content-Type'], type+'; charset=utf-8');
        assert.match(result.headers['Cache-Control'], /private, no-store/);
        assert.equal(result.headers['Referrer-Policy'], 'no-referrer');
        assert.equal(result.headers['X-Content-Type-Options'], 'nosniff');
        assert.equal(result.headers.Vary, 'Accept, X-SiteCritter-Revision');
        const data = JSON.parse(result.body);
        assert.deepEqual(Object.keys(data).sort(), ['alert','body','canReply','email','id','name','page','phone','received','reviewed','revision','service']);
        assert.equal(data.reviewed, true);
        assert.equal(data.email,'sample-visitor@example.test');
        assert.equal(data.body, 'First message line\n' + 'LongMessageWord'.repeat(32));
        assert.doesNotMatch(result.body, /fixture@example|recipient|config_revision|_csrf|Sample visitor 26/);
        assert.match(data.alert, /outcome unknown/);
        for (const [overrides, status] of [
            [{customer:null},403], [{customer:2},404], [{administrator:true},403], [{supportSession:true},403],
            [{path:'/services/11/forms/27'},404], [{path:list.path+'/99999'},404],
            [{server:headers('00')},400], [{server:headers('')},400], [{server:headers('2')},409],
            [{queryString:'review=needs'},409], [{queryString:'before=27'},409], [{queryString:'view=archived'},409],
            [{queryString:'source_page=444'},409], [{queryString:'received_from=2099-01-01'},409],
            [{queryString:'q=missing'},409], [{queryString:'review=invalid'},400], [{queryString:'alerts=other'},400],
            [{queryString:'view=inbox'},400], [{queryString:'received_from=x'},400], [{queryString:'q[]=invalid'},400],
            [{path:list.path+'/2'},409],
        ]) {
            const response = await fixture({...read, ...overrides});
            assert.equal(response.status, status, JSON.stringify(overrides));
            assert.deepEqual(JSON.parse(response.body), {unavailable:true});
            assert.match(response.headers['Cache-Control'], /private, no-store/);
            assert.deepEqual(response.state, seeded.state);
        }
        assert.equal((await fixture({...read, path:list.path+'/2', queryString:'before=3'})).status, 200);
        for (const options of [{supportSession:true}, {queryString:'review=invalid'}]) {
            assert.doesNotMatch((await fixture({...list, ...options})).body, /data-read-message|forms-inbox-reader/);
        }
    });

    for (const [width, colorScheme] of [[320,'dark'], [390,'light'], [768,'dark'], [1200,'light'], [1440,'light']]) {
        test('Inbox reader keeps the list, selection and keyboard focus at ' + width + 'px', async t => {
            const {page, fixture, unexpected} = await environment(t, {width, javascript:true});
            await page.emulateMedia({colorScheme});
            const names = {27:'Maya Torres',26:'Ravi Patel',25:'Sofia Kim',24:'Avery Chen',23:'Noah Bell',22:'Lena Brooks'};
            const notes = {
                27:'Are you available for a small reception in October?\n\nWe’re expecting about 45 guests, and we’d love to see the garden before booking. Would Saturday morning work?',
                26:'Can I change the date on my reservation? I’m looking at the following weekend.',
                25:'Do you have a private room for a group dinner in September?',
                24:'Thanks for the tour. Could you send over the sample menus?',
                23:'Is there a step-free entrance near the courtyard?',
                22:'We’d like to visit next Friday. Is there a time that works for you?',
            };
            await fixture({...list, seedInbox:true, seedInboxNames:names, seedInboxMessages:notes, seedInboxEmails:{27:'sample-visitor+reply@example.test'}, seedInboxPhones:{27:'+1 (212) 555-0114'}, seedAlertAttention:true});
            const requests = [];
            page.on('request', req => {
                if (req.headers().accept === type) requests.push(req.url());
                assert.notEqual(req.method(), 'POST');
            });
            await page.goto(inbox+'?organize=1');
            const dialog = reader(page);
            const first = open(page, 27);
            const selected = page.locator('input[type="checkbox"][value="26:0"]');
            await selected.check();
            await first.focus();
            const y = await page.evaluate(() => scrollY);
            assert.deepEqual(requests, []);
            await first.press('Enter');
            await loaded(dialog, names[27]);
            assert.equal(await dialog.locator('[data-body]').textContent(), notes[27]);
            assert.equal(await dialog.locator('[data-reply]').getAttribute('href'), 'mailto:sample-visitor%2Breply@example.test');
            assert.equal(await dialog.locator('[data-detail]').getAttribute('href'), inbox+'/27?organize=1');
            assert.equal(await dialog.getByRole('button', {name:'Previous message'}).isDisabled(), true);
            assert.equal(await dialog.locator('[data-position]').textContent(), '1 of 25');
            await checkFit(dialog);
            await dialog.locator('[data-select]').press('Space');
            await press(dialog,'Next message');
            await loaded(dialog,names[26]);
            assert.equal(await dialog.locator('[data-select]').isChecked(), true);
            assert.doesNotMatch(await dialog.innerText(), /212\) 555/);
            if (width < 752) await press(dialog, 'List');
            const current = dialog.locator('[aria-current]');
            await current.press('ArrowDown');
            await page.keyboard.press('Enter');
            await loaded(dialog,names[25]);
            assert.equal(await dialog.locator('[data-select]').isChecked(), false);
            assert.deepEqual(requests, [27,26,25].map(id => inbox+'/'+id+'?organize=1'));
            await press(dialog, 'View selection (2)');
            await dialog.getByRole('heading',{name:'2 messages selected'}).waitFor();
            await checkFit(dialog);
            await page.keyboard.press('Escape');
            await loaded(dialog,names[25]);
            await page.keyboard.press('Escape');
            await dialog.waitFor({state:'detached'});
            assert.ok(await first.evaluate(btn => btn === document.activeElement));
            assert.equal(await page.evaluate(() => scrollY), y);
            assert.equal(await selected.isChecked(), true);
            assert.match(await page.locator('[data-message-selection-count]').textContent(), /^2 of 25/);
            assert.ok(await page.locator('[data-select-page]').evaluate(el => el.indeterminate));
            await checkWidth(page);
            assert.deepEqual(unexpected, []);
        });
    }

    async function resizeReader(page, width) {
        await page.evaluate(() => {
            window.readerBreakpoint = new Promise(resolve => {
                matchMedia('(max-width: 47rem)').addEventListener('change', () => requestAnimationFrame(resolve), {once:true});
            });
        });
        await page.setViewportSize({width, height:900});
        await page.evaluate(() => window.readerBreakpoint);
    }

    test('Inbox reader preserves a focused message choice when the desktop becomes compact', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:1200, javascript:true});
        const initial = await fixture({...list, seedInbox:true});
        const requests = [];
        page.on('request', req => {
            if (req.headers().accept === type) requests.push(req.url());
            assert.notEqual(req.method(), 'POST');
        });
        await page.goto(inbox+'?organize=1');
        const dialog = reader(page);
        await open(page,27).press('Enter');
        await loaded(dialog,'Sample visitor 27');
        await dialog.locator('[data-select]').check();
        const choices = dialog.locator('#reader-list button');
        const next = choices.nth(1);
        await choices.first().press('ArrowDown');
        assert.equal(await next.evaluate(el => el === document.activeElement), true);
        await resizeReader(page, 390);
        assert.equal(await dialog.locator('[data-list]').getAttribute('aria-expanded'), 'true');
        assert.equal(await next.evaluate(el => el === document.activeElement), true);
        assert.equal(await dialog.locator('.reader-pane').isHidden(), true);
        assert.equal(await dialog.locator('[data-position]').textContent(), '1 of 25');
        assert.deepEqual(requests, [inbox+'/27?organize=1']);
        await page.keyboard.press('Enter');
        await loaded(dialog,'Sample visitor 26');
        assert.equal(await dialog.locator('[data-select]').isChecked(), false);
        assert.deepEqual(requests, [27,26].map(id => inbox+'/'+id+'?organize=1'));
        await press(dialog, 'View selection (1)');
        await dialog.getByRole('heading',{name:'1 message selected'}).waitFor();
        assert.deepEqual(await dialog.locator('form input[name="selection[]"]').evaluateAll(nodes => nodes.map(node => node.value)), ['27:0']);
        assert.deepEqual((await fixture(list)).state,initial.state);
        await checkFit(dialog);
        assert.deepEqual(unexpected, []);
    });

    test('Inbox reader replaces a hidden compact list toggle without moving an active confirmation', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:390, javascript:true});
        const initial = await fixture({...list, seedInbox:true});
        const requests = [];
        page.on('request', req => {
            if (req.headers().accept === type) requests.push(req.url());
            assert.notEqual(req.method(), 'POST');
        });
        await page.goto(inbox+'?organize=1');
        const dialog = reader(page);
        await open(page,27).press('Enter');
        await loaded(dialog,'Sample visitor 27');
        const toggle = dialog.locator('[data-list]');
        await toggle.focus();
        await resizeReader(page,1200);
        assert.equal(await toggle.isHidden(), true);
        assert.equal(await dialog.locator('#reader-list [aria-current]').evaluate(el => el === document.activeElement), true);
        await loaded(dialog,'Sample visitor 27');
        await dialog.locator('[data-select]').check();
        await press(dialog, 'View selection (1)');
        const heading = dialog.getByRole('heading',{name:'1 message selected'});
        await heading.waitFor();
        assert.equal(await heading.evaluate(el => el === document.activeElement), true);
        await resizeReader(page,390);
        assert.equal(await heading.evaluate(el => el === document.activeElement), true);
        assert.deepEqual(await dialog.locator('form input[name="selection[]"]').evaluateAll(nodes => nodes.map(node => node.value)), ['27:0']);
        assert.deepEqual(requests, [inbox+'/27?organize=1']);
        assert.deepEqual((await fixture(list)).state,initial.state);
        await checkFit(dialog);
        assert.deepEqual(unexpected, []);
    });

    test('Inbox reader encodes one address and never turns visitor text into mail headers', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:390, javascript:true});
        const addresses = {
            27:'"front@desk"@example.test',
            26:'rsvp+summer?subject=Hello&cc=copy#list%@example.test',
            25:'order+update%40portal@example.test',
            24:'billing@example.test\r\ncc:another@example.test',
            23:'guest@example.test,another@example.test',
        };
        const expected = {
            27:'%22front%40desk%22@example.test',
            26:'rsvp%2Bsummer%3Fsubject%3DHello%26cc%3Dcopy%23list%25@example.test',
            25:'order%2Bupdate%2540portal@example.test',
        };
        await fixture({...list, seedInbox:true, seedInboxEmails:addresses});
        await page.goto(inbox);
        const dialog = reader(page);
        await open(page,27).click();
        for (const id of [27,26,25,24,23]) {
            if (id !== 27) await press(dialog,'Next message');
            await loaded(dialog,'Sample visitor '+id);
            const link = dialog.locator('[data-reply]');
            if (expected[id]) {
                const href = await link.getAttribute('href');
                assert.equal(href, 'mailto:'+expected[id]);
                const url = new URL(href);
                assert.equal(url.search, '');
                assert.equal(url.hash, '');
                assert.equal(decodeURIComponent(url.pathname), addresses[id]);
                assert.equal(await link.isVisible(), true);
            } else {
                assert.equal(await link.isVisible(), false);
                assert.equal(await link.getAttribute('href'), null);
            }
        }
        assert.deepEqual(unexpected, []);
    });

    test('Inbox reader applies only confirmed choices and retains the current page and filter', async t => {
        const {page, fixture, redirects, unexpected} = await environment(t, {width:390, javascript:true});
        const initial = await fixture({...list, seedInbox:true, seedAlertAttention:true});
        const filter = {q:'Sample visitor', before:'26'};
        await page.goto(inbox+'?'+new URLSearchParams(filter));
        const dialog = reader(page);
        const posts = [];
        page.on('request', request => {
            if (request.method() === 'POST') posts.push(new URLSearchParams(request.postData()));
        });

        await open(page,25).press('Enter');
        for (const id of [25,24,23]) {
            if (id < 25) await press(dialog,'Next message');
            await loaded(dialog, 'Sample visitor '+id);
            await dialog.locator('[data-select]').press('Space');
        }
        await press(dialog,'Close reader');
        await dialog.waitFor({state:'detached'});
        assert.equal(await page.locator('.inbox-quick-read small:visible').count(),3);
        await open(page,25).press('Enter');
        await loaded(dialog,'Sample visitor 25');
        await press(dialog, 'View selection (3)');
        await press(dialog, 'Remove message 24 from selection');
        await dialog.getByRole('heading',{name:'2 messages selected'}).waitFor();
        assert.equal(posts.length, 0);
        await press(dialog,'Mark reviewed');
        await page.getByText('Success: Marked 2 selected messages as reviewed.', {exact:true}).waitFor();
        assert.deepEqual(posts[0].getAll('selection[]'), ['25:0','23:0']);
        assert.equal(posts[0].get('action'),'review');
        assert.equal(posts[0].get('_csrf'),'fixture-forms-token');
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams), filter);
        assert.equal(await page.locator('#website-message-24 .site-inbox-review').innerText(),'Needs review');
        assert.equal(await page.locator('#website-message-25 .site-inbox-review').innerText(),'Reviewed');

        async function apply(revision, label, notice) {
            await open(page,25,revision).click();
            await loaded(dialog,'Sample visitor 25');
            await dialog.locator('[data-select]').check();
            await press(dialog,'View selection (1)');
            await press(dialog,label);
            await page.getByText('Success: '+notice, {exact:true}).waitFor();
        }
        await apply(1,'Mark as needing review','Marked 1 selected messages as needing review.');
        await apply(2,'Move to archive','Moved 1 to the archive.');
        assert.equal(await page.locator('#website-message-25').count(), 0);
        await page.goto(inbox+'?view=archived&q=Sample+visitor');
        await apply(3,'Restore to inbox','Restored 1 to the inbox.');
        assert.equal(await page.locator('#website-message-25').count(), 0);
        await page.goto(inbox);
        assert.equal(await page.locator('#website-message-25 .site-inbox-review').innerText(), 'Needs review');
        assert.equal(redirects.length,4);
        assert.deepEqual((await fixture(list)).state,initial.state);
        assert.deepEqual(unexpected,[]);
    });

    test('Inbox reader clears old contacts, rejects a delayed response and recovers offline', async t => {
        const {page, fixture, controls, unexpected} = await environment(t, {width:1200, javascript:true});
        await fixture({...list, seedInbox:true, seedInboxPhones:{27:'Private phone',26:'Other phone'}});
        const dialog = reader(page);
        await page.goto(inbox+'?organize=1');
        const delayed = await fixture({...list,path:list.path+'/26',server:headers('0')});
        const gate = Promise.withResolvers();
        t.after(() => gate.resolve());
        await page.route(inbox+'/26?organize=1', async route => {
            await gate.promise;
            await route.fulfill({body:delayed.body,headers:delayed.headers});
        }, {times:1});
        await open(page,27).click();
        await loaded(dialog,'Sample visitor 27');
        const pending = page.waitForRequest(inbox+'/26?organize=1');
        await press(dialog,'Next message');
        await pending;
        assert.equal(await dialog.locator('[data-phone]').textContent(), '');
        assert.equal(await dialog.locator('[data-select]').isDisabled(), true);
        await press(dialog,'Next message');
        await loaded(dialog,'Sample visitor 25');
        gate.resolve();
        await page.route(inbox+'/24?organize=1', route => route.abort('failed'), {times:1});
        await press(dialog,'Next message');
        await dialog.getByText(/Couldn’t open/).waitFor();
        assert.equal(await dialog.locator('article').isVisible(), false);
        assert.equal(await dialog.locator('[data-reply]').getAttribute('href'), null);
        await page.route(inbox+'/24?organize=1', route => route.fulfill({body:delayed.body,headers:delayed.headers}), {times:1});
        await press(dialog, 'Try again');
        await dialog.getByRole('button',{name:'Try again'}).waitFor();
        assert.equal(await dialog.locator('[data-phone]').textContent(), '');
        await press(dialog, 'Try again');
        await loaded(dialog, 'Sample visitor 24');
        await dialog.locator('[data-select]').check();
        const changed = await fixture({...list, method:'POST', path:list.path+'/24/inbox-status',
            form:{_csrf:'fixture-forms-token',revision:'0',action:'archive'}});
        assert.equal(changed.status,302);
        await press(dialog,'Previous message');
        await loaded(dialog,'Sample visitor 25');
        await press(dialog,'Next message');
        await dialog.getByText(/message changed/).waitFor();
        assert.equal(await dialog.locator('[data-select]').isChecked(),false);
        assert.equal(await dialog.locator('[data-confirm]').isDisabled(),true);
        controls.customer = 2;
        await Promise.all([page.waitForResponse(inbox+'/25?organize=1'), press(dialog,'Previous message')]);
        await dialog.getByText(/message changed/).waitFor();
        assert.equal(await dialog.locator('article').isVisible(),false);
        assert.doesNotMatch(await dialog.innerText(), /Private phone|Other phone|sample-visitor@example/);
        assert.deepEqual(unexpected,[]);
    });

    test('Inbox reader refreshes a changed message in the same filtered list without submitting', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:320, javascript:true});
        await fixture({...list, seedInbox:true});
        const filter = {q:'Sample visitor', before:'26', organize:'1'};
        const url = inbox+'?'+new URLSearchParams(filter);
        const posts = [];
        page.on('request', req => { if (req.method() === 'POST') posts.push(req.url()); });
        await page.goto(url);
        await page.locator('input[value="24:0"]').check();
        const dialog = reader(page);
        await open(page,25).press('Enter');
        await loaded(dialog,'Sample visitor 25');
        assert.equal(await dialog.getByRole('button',{name:/Refresh inbox/}).isVisible(),false);
        await press(dialog,'Next message');
        await loaded(dialog,'Sample visitor 24');
        const changed = await fixture({...list, method:'POST', path:list.path+'/25/inbox-status',
            form:{_csrf:'fixture-forms-token',revision:'0',action:'archive'}});
        assert.equal(changed.status,302);
        await press(dialog,'Previous message');
        await dialog.getByText(/message changed/).waitFor();
        await checkFit(dialog);
        await Promise.all([page.waitForEvent('domcontentloaded'),press(dialog,'Refresh inbox and clear selection')]);
        assert.deepEqual(Object.fromEntries(new URL(page.url()).searchParams),filter);
        assert.equal(await dialog.count(),0);
        assert.equal(await page.locator('#website-message-25').count(),0);
        assert.equal(await page.locator('input[value="24:0"]').isChecked(),false);
        assert.deepEqual(posts,[]);
        assert.deepEqual(unexpected,[]);
    });

    test('Inbox reader keeps arbitrary visitor text inert and usable with enlarged text', async t => {
        const {page, fixture, controls, unexpected} = await environment(t, {width:320, javascript:true});
        controls.enlargeText = true;
        const name = '<i>Visitor</i>'+'M'.repeat(60);
        const note = '<img src=x onerror=alert(1)>\n'+'Q'.repeat(2048);
        await fixture({...list, seedInbox:true, seedInboxNames:{27:name}, seedInboxMessages:{27:note}});
        await page.goto(inbox);
        await checkWidth(page);
        await open(page,27).click();
        const dialog = reader(page);
        await loaded(dialog,name);
        assert.equal(await dialog.locator('[data-body]').textContent(),note);
        assert.equal(await dialog.locator('i,img').count(),0);
        await checkFit(dialog);
        await press(dialog, 'List');
        await checkFit(dialog);
        await page.keyboard.press('Escape');
        await dialog.locator('[data-select]').check();
        await press(dialog, 'View selection (1)');
        await checkFit(dialog);
        await press(dialog, 'Remove message 27 from selection');
        await loaded(dialog,name);
        assert.equal(await dialog.locator('[data-confirm]').isDisabled(), true);
        await press(dialog,'Close reader');
        await dialog.waitFor({state:'detached'});
        assert.deepEqual(unexpected,[]);
    });

    test('Inbox reader refuses to partially update a selection changed in another tab', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:768, javascript:true});
        const initial = await fixture({...list, seedInbox:true, seedAlertAttention:true});
        await page.goto(inbox+'?organize=1');
        await page.locator('input[value="26:0"]').check();
        await open(page,27).click();
        const dialog = reader(page);
        await loaded(dialog,'Sample visitor 27');
        await dialog.locator('[data-select]').check();
        await press(dialog, 'View selection (2)');
        const changed = await fixture({...list, method:'POST', path:list.path+'/26/inbox-status',
            form:{_csrf:'fixture-forms-token',revision:'0',action:'archive'}});
        assert.equal(changed.status,302);
        await press(dialog,'Mark reviewed');
        await page.getByText(/One of the selected messages changed. No review status changed/).waitFor();
        assert.equal(await page.locator('#website-message-27 .site-inbox-review').innerText(),'Needs review');
        assert.equal(await page.locator('#website-message-26').count(),0);
        assert.deepEqual((await fixture(list)).state,initial.state);
        assert.deepEqual(unexpected,[]);
    });

    test('Inbox reader keeps the full receipt available without JavaScript', async t => {
        const {page, fixture, unexpected} = await environment(t, {width:320, javascript:false});
        await fixture({...list, seedInbox:true});
        await page.goto(inbox);
        assert.equal(await open(page,27).isVisible(), false);
        await page.locator('#website-message-27').press('Enter');
        await page.getByRole('heading', {name:'Message from Sample visitor 27'}).waitFor();
        assert.match(await page.locator('.message-body').innerText(), /LongMessageWord/);
        assert.deepEqual(unexpected,[]);
    });
}
