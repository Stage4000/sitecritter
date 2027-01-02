import assert from 'node:assert/strict';
import {registerInquiryCases} from './builder-inquiry-cases.mjs';
import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerCanvasContactCases({test, fixture, mount, origin, publicOrigin, base}) {
    registerInquiryCases({test, fixture, mount, origin, publicOrigin, base});

    async function setup(t, width = 1440, blank = false, viaPicker = false) {
        const call = fixture(t);
        const {context, requests, unexpected} = await mount(t, call, {width, js: true, dark: width < 600});
        const page = await context.newPage();
        page.setDefaultTimeout(10000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        t.after(() => {
            assert.deepEqual(errors, []);
            assert.deepEqual(unexpected, []);
        });
        await page.goto(origin + base + '/pages/create' + (blank ? '' : '?design=gather') + '#design');
        const dialog = page.locator('.visual-editor[open]');
        const panel = dialog.locator('.visual-inspector');
        const frame = dialog.frameLocator('[data-canvas-preview] iframe:visible');
        const section = frame.locator('section#contact');
        const ready = () => dialog.locator('[data-canvas-preview][aria-busy=false] iframe:visible').waitFor();
        const field = key => panel.locator('[data-contact-slot=' + key + '] :is(input, textarea)');
        const stack = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
        const writes = () => requests.filter(r => r.method === 'POST' && r.path !== base + '/canvas');
        if (!blank) {
            await ready();
            if (viaPicker) {
                const value = await section.getAttribute('data-canvas-block');
                await dialog.getByRole('combobox', {name:'Selected block'}).selectOption(value);
            } else {
                await section.locator('.contact-emblem').click();
            }
        }
        return {page, call, dialog, panel, section, ready, field, stack, writes};
    }

    for (const [width, name, layout] of [
        [320, 'Project enquiry studio', 'studio'],
        [768, 'Private event request', 'ticket'],
        [1200, 'Editorial correspondence', 'letter'],
    ]) {
        test('Contact studio inserts ' + name + ' from the shared block library by keyboard', async t => {
            const {page, dialog, section, ready, stack, writes} = await setup(t, width, true);
            await dialog.getByRole('button', {name: 'Add a block', exact: true}).press('Enter');
            const tray = dialog.locator('.visual-library');
            const search = tray.getByRole('searchbox', {name: 'Search blocks'});
            await search.fill(name);
            await search.press('ArrowDown');
            const choice = tray.locator('[data-insert=form]:focus');
            assert.equal(await choice.locator('strong').textContent(), name);
            assert.match(await choice.locator('.studio-layout-sheet').getAttribute('src'), /^\/assets\/builder-demos\/block-layouts-\d+\.webp/);
            await page.keyboard.press('Enter');
            await ready();
            const id = 'section-form-contact-' + layout;
            assert.equal(await section.getAttribute('data-layout'), id);
            const inserted = await stack();
            assert.equal(inserted.length, 1);
            assert.equal(inserted[0].style.layout, id);
            assert.equal(await section.locator('small').textContent(), inserted[0].message_hint);
            assert.equal(await section.locator('form').count(), 0);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
            assert.deepEqual(writes(), []);
        });
    }


    for (const width of [320, 1440]) {
        test('Contact tools open the correct alert preferences without losing a draft at ' + width, async t => {
            const {page, panel, field, stack, writes} = await setup(t, width, false, true);
            const label = field('submit');
            await label.fill('Ask about availability');
            const before = await stack();
            const link = panel.getByRole('link', {name:'Review email alerts in a new tab', exact:true});
            await link.focus();
            assert.ok(await link.evaluate(el => document.activeElement === el && el.getBoundingClientRect().height >= 44));
            assert.ok(await panel.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            const dir = process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS;
            if (dir) {
                mkdirSync(dir, {recursive:true});
                await page.screenshot({path:resolve(dir, 'contact-tools-' + width + '.png')});
            }
            const [settings] = await Promise.all([page.context().waitForEvent('page'), link.press('Enter')]);
            await settings.waitForURL(origin + '/services/10/forms/email-settings');
            await settings.getByRole('heading', {name:'Email alerts', exact:true}).waitFor();
            assert.ok(await settings.locator('[data-sending-inactive]').isVisible());
            assert.ok(await settings.evaluate(() => !window.opener && !document.referrer));
            await settings.close();
            assert.equal(await label.inputValue(), 'Ask about availability');
            assert.deepEqual(await stack(), before);
            assert.deepEqual(writes(), []);
        });
    }

    test('Contact rehearsal holds incomplete addresses before previewing a single inbox message', async t => {
        const {page, dialog, panel, stack, writes} = await setup(t, 390, false, true);
        const before = await stack();
        await panel.locator('[data-contact-try]').press('Enter');
        const trial = dialog.locator('.contact-test[open]');
        await trial.getByRole('button', {name:'Use sample', exact:true}).press('Enter');
        const frame = trial.frameLocator('iframe[title="Try the visitor form"]');
        const email = frame.getByRole('textbox', {name:'Email', exact:true});
        const outside = trial.getByRole('button', {name:'Preview result', exact:true});
        const action = await outside.isVisible() ? outside : frame.locator('button:enabled');
        const send = () => action.press('Enter');
        const requests = [];
        page.on('request', request => requests.push(request.method()));
        for (const address of ['visitor@singlelabel', 'visitor..team@example.test', 'x'.repeat(65) + '@example.test']) {
            await email.fill(address);
            await send();
            assert.ok(await email.evaluate(el => el.matches(':focus') && el.validity.patternMismatch));
            assert.equal(await trial.locator('[data-test-results]').isVisible(), false);
            assert.match(await trial.getByRole('status').innerText(), /valid sample email address/);
        }
        const allowed = "o'connor+team@mail.example.test";
        await email.fill(allowed);
        await send();
        await trial.getByRole('button', {name:'Inbox preview'}).press('Enter');
        assert.ok((await trial.locator('[data-contact-details]').innerText()).includes(allowed));
        await page.keyboard.press('Escape');
        await trial.waitFor({state:'detached'});
        assert.deepEqual(requests, []);
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
    });

    for (const width of [320, 1440]) {
        test('Contact rehearsal works from Block settings without preview clicks at ' + width, async t => {
            const {page, dialog, panel, stack, writes} = await setup(t, width, false, true);
            // Keep the real sandbox. Exercise the outside action even in engines
            // that normally deliver events to the parent listener.
            await page.evaluate(() => {
                document.addEventListener('load', ({target}) => {
                    if (target.matches?.('iframe[title="Try the visitor form"]')) {
                        target.contentDocument.addEventListener('canvas-probe', e => e.stopImmediatePropagation(), true);
                    }
                }, true);
            });
            const before = await stack();
            const open = panel.locator('[data-contact-try]');
            await open.press('Enter');
            const trial = dialog.locator('.contact-test[open]');
            const button = name => trial.getByRole('button', {name, exact:true});
            const run = button('Preview result');
            await run.waitFor();
            const frame = trial.frameLocator('iframe[title="Try the visitor form"]');
            assert.equal(await trial.locator('iframe').first().getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await frame.locator('script,form,[type=hidden],a[href],button:enabled').count(), 0);
            const requests = [];
            page.on('request', req => requests.push(req.method()));
            await button('Start blank').press('Enter');
            await run.press('Enter');
            assert.match(await trial.getByRole('status').innerText(), /sample name/);
            assert.ok(await frame.locator('[name=name]').evaluate(el => el.matches(':focus')));
            await button('Use sample').press('Enter');
            const text = 'A private question about <b>the room</b>.';
            await frame.locator('textarea').fill(text);
            for (const size of ['200%', '100%']) {
                await page.evaluate(value => { document.documentElement.style.fontSize = value; }, size);
                assert.ok(await trial.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
                assert.ok(await run.evaluate(el => el.getBoundingClientRect().height >= 44 && el.scrollWidth <= el.clientWidth + 1));
            }
            const dir = process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS;
            if (dir) {
                mkdirSync(dir, {recursive:true});
                await run.scrollIntoViewIfNeeded();
                await page.screenshot({path:resolve(dir, 'rehearsal-' + width + '.png')});
            }
            await run.press('Enter');
            await button('Inbox preview').press('Enter');
            assert.ok(await run.isHidden());
            assert.equal(await trial.locator('[data-message-copy]').innerText(), text);
            assert.equal(await trial.locator('[data-message-copy] b').count(), 0);
            await button('Back to form').press('Enter');
            assert.ok(await run.evaluate(el => el.matches(':focus')));
            assert.equal(await frame.locator('textarea').inputValue(), text);
            assert.equal(await trial.locator('[data-message-copy]').textContent(), '');
            await run.click();
            await button('Confirmation').press('Enter');
            const receipt = trial.frameLocator('iframe[title="Sample visitor confirmation"]');
            await receipt.locator('.site-note').waitFor();
            assert.equal(await receipt.locator('script,form,#return-button:enabled').count(), 0);
            await page.keyboard.press('Escape');
            await trial.waitFor({state:'detached'});
            assert.ok(await open.evaluate(el => el.matches(':focus')));
            assert.deepEqual(await stack(), before);
            assert.deepEqual(writes(), []);
            assert.deepEqual(requests, []);
        });
    }

    test('Contact studio keeps the question and inline introduction through layout changes and undo', async t => {
        const {page, dialog, panel, section, ready, field, stack, writes} = await setup(t);
        const intro = 'Where would you like to sit?';
        await section.locator('.content-copy').click();
        const edit = section.locator('[data-canvas-text]');
        await edit.fill(intro);
        await edit.blur();
        await ready();
        assert.equal((await stack()).at(-1).intro, intro);
        // Inert controls cannot receive a Playwright click. Use the actual
        // painted bounds to exercise pointer routing through the preview.
        const target = async (selector, key) => {
            const element = section.locator(selector);
            await element.scrollIntoViewIfNeeded();
            const box = await element.boundingBox();
            assert.ok(box);
            await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
            assert.ok(await field(key).evaluate(el => el === document.activeElement), key);
        };
        await target('textarea', 'message_label');
        await field('message_label').fill('Tell us about the occasion');
        await ready();
        await target('small', 'message_hint');
        await field('message_hint').fill('Include a date and the size of the group.');
        await ready();
        await field('phone').check();
        await ready();
        // Clicking the preview counterpart of the active setting should
        // not blur it or toggle the actual checkbox.
        await field('phone').evaluate(el => {
            el.addEventListener('blur', () => el.dataset.lostFocus = 'yes', {once: true});
        });
        await target('[name=phone]', 'phone');
        assert.equal(await field('phone').getAttribute('data-lost-focus'), null);
        assert.ok(await field('phone').isChecked());
        assert.equal(await panel.locator('[data-contact-count]').innerText(), '4 fields');
        await target('button', 'submit');
        const original = await stack();
        await panel.locator('[data-panel=design]').press('Enter');
        for (const name of ['studio', 'letter']) {
            const id = 'section-form-contact-' + name;
            await panel.locator('[data-contact-choice=' + id + ']').press('Enter');
            await ready();
            assert.equal(await section.getAttribute('data-layout'), id);
            assert.equal(await section.locator('#contact-message-label').textContent(), 'Tell us about the occasion');
            assert.equal(await section.locator('small').textContent(), 'Include a date and the size of the group.');
        }
        for (let i = 0; i < 2; i++) {
            await dialog.locator('[data-canvas-undo]').press('Enter');
            await ready();
        }
        assert.deepEqual(await stack(), original);
        assert.deepEqual(writes(), []);
    });

    for (const width of [320, 768, 1440]) {
        test('Contact question edits, moves and restores the selected answer at ' + width + 'px', async t => {
            const {page, dialog, panel, section, ready, stack, writes} = await setup(t, width);
            const group = panel.locator('[data-contact-setting=choice]');
            const input = index => group.locator('[data-choice-option="' + index + '"]');
            const action = name => group.getByRole('button', {name, exact: true});
            await group.locator('summary').press('Enter');
            await group.getByRole('button', {name: /When would you like/}).press('Enter');
            const label = group.getByLabel('Question', {exact: true});
            assert.ok(await label.evaluate(el => el.matches(':focus')));
            await label.fill('When would you like to visit?');
            await input(0).fill('This Friday');
            await input(1).fill('Next Saturday');
            await action('Remove answer 3').press('Enter');
            assert.equal(await action('Remove answer 2').isDisabled(), true);
            await action('+ Add answer').press('Enter');
            assert.ok(await input(2).evaluate(el => el.matches(':focus')));
            await input(2).fill('  THIS  friday');
            assert.equal(await input(2).getAttribute('aria-invalid'), 'true');
            await dialog.locator('#visual-section').selectOption('0');
            await dialog.locator('[data-canvas-save]').press('Enter');
            assert.ok(await input(2).evaluate(el => el.matches(':focus')));
            assert.match(await group.getByRole('status').innerText(), /answer 3/);
            assert.deepEqual(writes(), []);
            await input(2).fill('A different day');
            await action('Move answer 3 up').press('Enter');
            await ready();
            assert.equal(await input(1).inputValue(), 'A different day');
            assert.deepEqual((await stack()).at(-1).choice.options, ['This Friday', 'A different day', 'Next Saturday']);
            assert.equal(await panel.locator('[data-contact-count]').innerText(), '4 fields');
            assert.equal(await section.locator('.contact-choice input:disabled').count(), 4);
            assert.equal(await section.locator('form, input[name=choice_version]').count(), 0);
            await group.locator('summary').press('Enter');
            const option = section.locator('.contact-choice label').nth(1);
            await option.scrollIntoViewIfNeeded();
            const box = await option.boundingBox();
            await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
            assert.ok(await input(1).evaluate(el => el.matches(':focus')));
            assert.ok(await group.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await section.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await action('Remove question').press('Enter');
            await action('Keep question').press('Enter');
            const baseline = await stack();
            await action('Remove question').press('Enter');
            await action('Yes, remove').press('Enter');
            await ready();
            assert.equal((await stack()).at(-1).choice, undefined);
            await dialog.locator('[data-canvas-undo]').press('Enter');
            await ready();
            assert.deepEqual(await stack(), baseline);
            await dialog.locator('[data-canvas-layers]').press('Enter');
            const layers = dialog.locator('.visual-layers');
            await layers.locator('[data-layer-search]').fill('Saturday');
            await layers.locator('[data-find-open]').press('Enter');
            await dialog.locator('.visual-find[open] [data-find-edit]').press('Enter');
            assert.equal(await input(2).evaluate(el => el.value.slice(el.selectionStart, el.selectionEnd)), 'Saturday');
            assert.deepEqual(writes(), []);
        });
    }

    test('Contact question follows the checked release to one searchable receipt and rejects stale or changed retries', async t => {
        const {page, dialog, panel, section, ready, call} = await setup(t);
        const group = panel.locator('[data-contact-setting=choice]');
        await group.locator('summary').click();
        await group.getByRole('button', {name: /Which visit/}).click();
        const label = 'Which <tour> would you like?';
        const answer = 'Garden & patio <b>walk</b>';
        await group.getByLabel('Question', {exact: true}).fill(label);
        await group.getByLabel('Answer 1', {exact: true}).fill(answer);
        await group.getByLabel('Require an answer').check();
        await ready();
        assert.equal(await section.locator('.contact-choice input:disabled').count(), 3);
        await dialog.locator('[data-canvas-save]').click();
        await page.waitForURL(/pages\/\d+#design/);
        await ready();
        assert.equal(await section.locator('.contact-choice label span').first().textContent(), answer);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        assert.match(await page.getByRole('status').innerText(), /Checked release selected/);
        await page.goto(publicOrigin + '/gather/');
        const live = page.locator('#contact');
        assert.equal(await live.locator('.contact-choice :is(tour,b)').count(), 0);
        await live.locator('[name=name]').fill('Lou Barker');
        await live.locator('[name=email]').fill('lou@example.test');
        await live.locator('[name=message]').fill('Any space left?');
        await live.locator('button').press('Enter');
        const radio = live.getByRole('radio', {name: answer, exact: true});
        assert.ok(await radio.evaluate(el => el.matches(':focus:invalid')));
        await page.keyboard.press('Space');
        const posted = page.waitForRequest(req => req.method() === 'POST' && req.url().startsWith(origin + '/forms/submit/'));
        await live.locator('button').press('Enter');
        const request = await posted;
        await page.waitForURL(/forms\/submit/);
        const form = Object.fromEntries(new URLSearchParams(request.postData()));
        const repeat = updates => call({path: new URL(request.url()).pathname, method: 'POST', form: {...form, ...updates}});
        assert.equal(form.choice_answer, '0');
        assert.match(form.choice_version, /^[0-9a-f]{64}$/);
        assert.equal((await repeat({})).status, 200);
        assert.equal((await repeat({choice_answer: '2'})).status, 409);
        assert.equal((await repeat({choice_version: 'old'})).status, 409);
        assert.equal((await repeat({choice_answer: '9'})).status, 422);
        await page.goto(origin + '/services/10/forms?q=patio');
        const result = page.getByRole('link', {name: /Lou Barker.*Read message/});
        assert.equal(await result.count(), 1);
        assert.ok(!(await page.locator('body').innerText()).includes(answer));
        await result.press('Enter');
        const choice = page.locator('.message-choice');
        assert.equal(await choice.locator('dt').textContent(), label);
        assert.equal(await choice.locator('dd').textContent(), answer);
        assert.equal(await choice.locator('b,tour').count(), 0);
        assert.equal(await page.locator('.message-body').textContent(), 'Any space left?');
    });

    test('Contact rehearsal starts blank, compares a filled attempt, and keeps the next attempt local', async t => {
        const {page, panel, dialog, ready, stack, writes} = await setup(t);
        const preset = panel.locator('.studio-question');
        await preset.locator('summary').press('Enter');
        await preset.getByRole('button', {name: /What can we help/}).press('Enter');
        await preset.getByLabel('Require an answer').check();
        await ready();
        const before = await stack();
        const trial = dialog.locator('.contact-test[open]');
        const form = trial.frameLocator('iframe[title="Try the visitor form"]');
        const button = name => trial.getByRole('button', {name, exact: true});
        const send = () => form.locator('button:enabled').press('Enter');
        await panel.locator('[data-contact-try]').press('Enter');
        await button('Start blank').press('Enter');
        const requests = [];
        page.on('request', request => requests.push(request.url()));
        assert.ok(await form.locator('[name=name]').evaluate(el => el.matches(':focus')));
        await send();
        assert.match(await trial.getByRole('status').innerText(), /sample name/);
        await form.locator('[name=name]').fill('An example');
        await form.locator('[name=email]').fill('invalid');
        await send();
        assert.match(await trial.getByRole('status').innerText(), /email address/);
        await button('Use sample').press('Enter');
        assert.equal(await form.locator('[type=radio]:checked').count(), 1);
        await form.locator('[name=message]').fill('   ');
        await send();
        assert.match(await trial.getByRole('status').innerText(), /sample message/);
        await form.locator('[name=message]').fill('Local input <a> only');
        await send();
        const receipt = trial.locator('iframe[title="Sample visitor confirmation"]');
        const inbox = trial.locator('[data-test-inbox]');
        assert.equal(await button('Compare').getAttribute('aria-pressed'), 'true');
        assert.ok(await receipt.isVisible() && await inbox.isVisible());
        const left = await receipt.boundingBox(), right = await inbox.boundingBox();
        assert.ok(left.x + left.width < right.x && Math.abs(left.y - right.y) < 2);
        assert.equal(await inbox.locator('dd').innerText(), 'A new project');
        assert.equal(await inbox.locator('[data-message-copy]').innerText(), 'Local input <a> only');
        assert.equal(await inbox.locator('a').count(), 0);
        await button('Inbox preview').press('Enter');
        assert.ok(await receipt.isHidden());
        await button('Compare').press('Enter');
        await page.setViewportSize({width: 320, height: 568});
        await inbox.waitFor({state: 'hidden'});
        assert.ok(await receipt.isVisible());
        assert.ok(await button('Confirmation').evaluate(el => el.matches(':focus')));
        await button('Inbox preview').press('Enter');
        for (const scale of [2, 1]) {
            await page.evaluate(z => { document.documentElement.style.fontSize = 100 * z + '%'; }, scale);
            assert.ok(await trial.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            assert.ok(await inbox.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
        }
        await button('Back to form').press('Enter');
        assert.equal(await form.locator('[name=message]').inputValue(), 'Local input <a> only');
        assert.equal(await inbox.locator('[data-message-copy]').textContent(), '');
        await button('Start blank').press('Enter');
        assert.equal(await form.locator('[type=radio]:checked').count(), 0);
        assert.equal(await form.locator('[name=message]').inputValue(), '');
        await page.keyboard.press('Escape');
        await trial.waitFor({state: 'detached'});
        assert.deepEqual(await stack(), before);
        assert.deepEqual(writes(), []);
        assert.deepEqual(requests, []);
    });

    test('Contact rehearsal rejects mismatched answers and a changed draft before showing any sample result', async t => {
        const {page, panel, dialog, ready, writes, call} = await setup(t);
        const group = panel.locator('.studio-question');
        await group.locator('summary').click();
        await group.getByRole('button', {name: /What can we help/}).click();
        await ready();
        const trial = dialog.locator('.contact-test[open]');
        const form = trial.frameLocator('iframe[title="Try the visitor form"]');
        await page.route('**' + base + '/canvas', async route => {
            const data = Object.fromEntries(new URLSearchParams(route.request().postData()));
            const response = await call({path: base + '/canvas', method: 'POST', form: data});
            const json = JSON.parse(response.body);
            json.html = json.html.replace('A new project', 'A previous question');
            await route.fulfill({json});
        }, {times: 1});
        await panel.locator('[data-contact-try]').press('Enter');
        await trial.getByRole('button', {name: 'Try again'}).waitFor();
        assert.equal(await trial.locator('iframe').count(), 0);
        await trial.getByRole('button', {name: 'Try again'}).press('Enter');
        await trial.getByRole('button', {name: 'Use sample'}).press('Enter');
        await page.locator('[data-stack-input]').evaluate(input => { input.value += ' '; });
        await form.locator('button').press('Enter');
        assert.match(await trial.getByRole('status').innerText(), /draft changed/);
        assert.ok(await trial.locator('[data-test-results]').isHidden());
        assert.deepEqual(writes(), []);
    });

    test('Contact rehearsal retries an unavailable preview without losing edits or requiring a question', async t => {
        const {page, dialog, panel, ready, field, stack, writes} = await setup(t);
        await field('submit').fill('Request a visit');
        await ready();
        const draft = await stack();
        await page.route('**' + base + '/canvas', route => route.fulfill({status: 503}), {times: 1});
        const open = panel.locator('[data-contact-try]');
        const trial = dialog.locator('.contact-test[open]');
        await open.press('Enter');
        await trial.getByRole('button', {name: 'Try again'}).press('Enter');
        const visitor = trial.frameLocator('iframe[title="Try the visitor form"]');
        await visitor.getByRole('button', {name: 'Request a visit'}).press('Enter');
        await trial.getByRole('button', {name: 'Inbox preview'}).press('Enter');
        assert.equal(await trial.locator('[data-message-copy]').innerText(), 'Could you tell me more?');
        assert.ok(await trial.locator('.sample-answer').isHidden());
        await page.keyboard.press('Escape');
        await trial.waitFor({state: 'detached'});
        assert.ok(await open.evaluate(el => el.matches(':focus')));
        assert.deepEqual(await stack(), draft);
        assert.deepEqual(writes(), []);
    });

    for (const width of [320,1440]) for (const moved of [false,true]) {
        test('Contact rehearsal retry preserves keyboard ownership at ' + width + 'px (' + (moved?'moved':'still focused') + ')', async t => {
            const {page,call,dialog,panel,ready,field,stack,writes}=await setup(t,width);
            await field('submit').fill('Request a visit');
            await ready();
            const draft=await stack();
            const pattern='**'+base+'/canvas';
            const open=panel.locator('[data-contact-try]');
            const trial=dialog.locator('.contact-test[open]');
            const retry=trial.locator('[data-test-retry]');
            const close=trial.getByRole('button',{name:'Close form test'});
            const status=trial.locator('[data-test-status]');
            const exercise=trial.frameLocator('iframe[title="Try the visitor form"]');
            const frame=trial.locator('iframe[title="Try the visitor form"]');
            const requests=[];
            page.on('request', request=>requests.push([new URL(request.url()).pathname,request.postData()]));
            const focused=el=>el.evaluate(node=>node===node.ownerDocument.activeElement);
            let calls=0,release;
            t.after(()=>release?.());
            await page.route(pattern,route=>{calls++;return route.fulfill({status:503});},{times:1});
            await open.press('Enter');
            await retry.waitFor();
            for (const valid of [false,true]) {
                let arrived;
                const gate=new Promise(resolve=>release=resolve);
                const started=new Promise(resolve=>arrived=resolve);
                await page.route(pattern,async route=>{
                    calls++;
                    arrived();
                    await gate;
                    if (valid) {
                        const request=route.request(),url=new URL(request.url());
                        const result=await call({path:url.pathname,query:Object.fromEntries(url.searchParams),
                            method:request.method(),form:Object.fromEntries(new URLSearchParams(request.postData()||'')),
                            headers:{HTTP_ACCEPT:request.headers().accept||''}});
                        assert.equal(result.status,200);
                        return route.fulfill({status:result.status,headers:result.headers,body:result.bytes});
                    }
                    return route.fulfill({status:503});
                },{times:1});
                const before=calls;
                try {
                    await retry.press('Enter');
                    await started;
                    assert.ok(await focused(retry));
                    assert.equal(await retry.getAttribute('aria-disabled'),'true');
                    assert.equal(await retry.evaluate(el=>el.disabled),false);
                    assert.match(await status.innerText(),/Loading your draft/);
                    await page.keyboard.press('Enter');
                    assert.equal(calls,before+1);
                    assert.ok(await focused(retry));
                    if (moved) await close.focus();
                } finally {release();}
                if (!valid) {
                    await trial.locator('[data-test-retry]:not([aria-disabled])').waitFor();
                    assert.match(await status.innerText(),/Couldn’t open this form/);
                    assert.ok(await focused(moved?close:retry));
                    assert.equal(await frame.count(),0);
                } else {
                    await exercise.getByRole('button',{name:'Request a visit'}).waitFor();
                    assert.ok(await retry.isHidden());
                    const name=exercise.locator('[name=name]');
                    assert.ok(await focused(moved?close:name));
                    if (!moved) assert.ok(await focused(frame));
                    assert.equal(await name.inputValue(),'Sample visitor');
                    assert.equal(await frame.getAttribute('sandbox'),'allow-same-origin');
                    assert.equal(await exercise.locator('form,script,[type=hidden],a[href]').count(),0);
                }
                assert.deepEqual(await stack(),draft);
                assert.deepEqual(writes(),[]);
                assert.equal(calls,before+1);
            }
            assert.equal(calls,3);
            assert.equal(requests.filter(([path])=>path===base+'/canvas').length,3);
            assert.ok(!requests.some(([path,body])=>path.includes('/forms/submit')||body?.includes('Sample visitor')));
            await page.keyboard.press('Escape');
            await trial.waitFor({state:'detached'});
            assert.ok(await focused(open));
        });
    }

    for (const width of [320, 1440]) {
        test('Contact rehearsal keeps sample details out of the draft and every request at ' + width + 'px', async t => {
            const {page, dialog, panel, ready, field, stack, writes} = await setup(t, width);
            const preset = panel.locator('.studio-question');
            await preset.locator('summary').press('Enter');
            await preset.getByRole('button', {name: /What can we help/}).press('Enter');
            await preset.getByLabel('Require an answer').check();
            await panel.locator('[data-contact-response] summary').press('Enter');
            await field('receipt').fill('Thank you <b>friend</b>.');
            await ready();
            const initial = await stack();
            const open = panel.locator('[data-contact-try]');
            const trial = dialog.locator('.contact-test[open]');
            const exercise = trial.frameLocator('iframe[title="Try the visitor form"]');
            const receipt = trial.frameLocator('iframe[title="Sample visitor confirmation"]');
            const requests = [];
            page.on('request', request => requests.push(request.url() + ' ' + request.postData()));
            await open.press('Enter');
            await exercise.locator('button:enabled').waitFor();
            assert.equal(await trial.locator('iframe').first().getAttribute('sandbox'), 'allow-same-origin');
            assert.equal(await exercise.locator('form,script,[type=hidden],a[href]').count(), 0);
            if (width > 768) {
                await trial.getByRole('button', {name: 'Phone'}).press('Enter');
                assert.ok(await trial.locator('iframe').first().evaluate(frame => frame.clientWidth < 400));
            }
            const text = 'Private trial text <img src=x> & more';
            const message = exercise.locator('[name=message]');
            await message.click();
            assert.ok(await message.evaluate(el => el === el.ownerDocument.activeElement));
            await message.fill(text);
            assert.equal(await message.inputValue(), text);
            await exercise.locator('button').press('Enter');
            await exercise.locator('input[type=radio]:focus:invalid').waitFor();
            await page.keyboard.press('Space');
            await exercise.locator('button').press('Enter');
            await receipt.locator('.site-note').waitFor();
            assert.equal(await receipt.locator('.site-note').textContent(), 'Thank you <b>friend</b>.');
            assert.equal(await receipt.locator('script, .site-note b, #return-button:enabled').count(), 0);
            await trial.getByRole('button', {name: 'Inbox preview'}).press('Enter');
            assert.equal(await trial.locator('[data-message-copy]').innerText(), text);
            assert.equal(await trial.locator('[data-test-inbox] dd').innerText(), 'A new project');
            assert.equal(await trial.locator('[data-test-inbox] img').count(), 0);
            assert.ok(await trial.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            await trial.getByRole('button', {name: 'Back to form'}).press('Enter');
            assert.equal(await exercise.locator('[name=message]').inputValue(), text);
            await exercise.locator('[name=message]').press('Escape');
            await trial.waitFor({state: 'detached'});
            assert.ok(await open.evaluate(el => el.matches(':focus')));
            assert.deepEqual(await stack(), initial);
            assert.deepEqual(writes(), []);
            assert.ok(!requests.some(request => request.includes('Private') || request.includes('/forms/submit')));
            assert.equal(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage]).includes('Private trial text')), false);
            await open.press('Enter');
            await exercise.locator('button:enabled').waitFor();
            assert.equal(await exercise.locator('[name=message]').inputValue(), 'Could you tell me more?');
            await trial.locator('[data-test-close]').click();
            await field('enabled').uncheck();
            assert.ok(await open.isHidden());
        });
    }

    test('Contact studio previews the real confirmation as plain text and delivers one message after release', async t => {
        const {page, call, dialog, panel, section, ready, field, writes} = await setup(t);
        const message = 'Thanks <b>so much</b>.\nWe’ll check the date and email you.';
        const label = 'Tell us about your evening';
        await panel.locator('[data-contact-fields] summary').press('Enter');
        await field('message_label').fill(label);
        await field('phone').check();
        await field('submit').fill('Plan my event');
        await panel.locator('[data-contact-response] summary').press('Enter');
        await field('receipt').fill(message);
        await ready();
        const open = panel.locator('[data-contact-preview]');
        await open.press('Enter');
        const preview = dialog.locator('.contact-receipt[open]');
        const receipt = preview.frameLocator('iframe');
        assert.equal(await preview.locator('iframe').getAttribute('sandbox'), 'allow-same-origin');
        await receipt.locator('.site-note').filter({hasText: 'We’ll check'}).waitFor();
        assert.equal(await receipt.locator('.site-note').textContent(), message);
        assert.equal(await receipt.locator('script, .site-note b').count(), 0);
        await page.keyboard.press('Escape');
        await preview.waitFor({state: 'detached'});
        assert.ok(await open.evaluate(el => el === document.activeElement));
        assert.deepEqual(writes(), []);
        assert.equal(await panel.getByRole('link', {name:'Open inbox in a new tab', exact:true}).getAttribute('href'), '/services/10/forms');
        await dialog.locator('[data-canvas-save]').click();
        await page.waitForURL(/pages\/\d+#design/);
        await ready();
        assert.equal(await section.locator('#contact-message-label').textContent(), label);
        assert.equal(await section.locator('form').count(), 0);
        await page.goto(origin + base + '/releases');
        await page.getByRole('checkbox', {name: 'I approve selecting this reviewed release.'}).check();
        await page.getByRole('button', {name: 'Publish checked release'}).press('Enter');
        assert.match(await page.getByRole('status').innerText(), /Checked release selected/);
        await page.goto(publicOrigin + '/gather/');
        const live = page.locator('#contact');
        const question = live.getByRole('textbox', {name: label, exact: true});
        assert.equal(await question.getAttribute('aria-describedby'), 'contact-message-hint');
        await live.locator('[name=name]').fill('Robin Grove');
        await live.locator('[name=email]').fill('sample@example.test');
        await live.locator('[name=phone]').fill('5550101234');
        await question.fill('A table for six on Friday.');
        const posted = page.waitForRequest(req => req.method() === 'POST' && req.url().startsWith(origin + '/forms/submit/'));
        await live.getByRole('button', {name: 'Plan my event'}).press('Enter');
        const request = await posted;
        await page.waitForURL(/forms\/submit/);
        assert.equal(await page.locator('.site-note').textContent(), message);
        assert.equal(await page.locator('.site-note b').count(), 0);
        const form = Object.fromEntries(new URLSearchParams(request.postData()));
        assert.match(form.form_attempt, /^[a-f0-9]{32}$/);
        const retry = await call({path: new URL(request.url()).pathname, method: 'POST', form});
        assert.equal(retry.status, 200);
        assert.match(retry.body, /Message received/);
        await page.goto(origin + '/services/10/forms');
        const entry = page.getByRole('link', {name: /Robin Grove.*Read message/});
        assert.equal(await entry.count(), 1);
        assert.match(await entry.innerText(), /Email notifications were off/);
        await entry.press('Enter');
        await page.getByText('A table for six on Friday.', {exact: true}).waitFor();
    });
}
