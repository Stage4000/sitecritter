import { test } from 'node:test';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import {registerSampleLayoutCases} from './design-layout-cases.mjs';
import { registerShortlistCases } from './signup-design-shortlist-cases.mjs';
import { registerComparisonCases } from './signup-design-comparison-cases.mjs';
import assert from 'node:assert/strict';

const storageKey = 'sitecritter.start-design';
const card = (page, key) => page.locator('[data-start-design="' + key + '"]');
const keep = page => page.locator('[data-gallery-keep]:enabled');

// The signup fixture ends at a synthetic dashboard. Serve the actual empty
// account view there and leave signup, previews and catalog on their own routes.
async function firstVisit(page, origin, mode = 'customer', websiteGuide = 'both') {
    const fixture = fileURLToPath(new URL('./panel-sidebar-fixture.php', import.meta.url));
    const {html} = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [fixture], {
        input: JSON.stringify({surface: 'dashboard', mode, websiteGuide}) + '\n', encoding: 'utf8',
    }));
    await page.route(origin + '/dashboard', route => {
        assert.equal(route.request().method(), 'GET');
        return route.fulfill({contentType: 'text/html', body: html});
    });
}

export function registerPublicDesignCases({ environment, origin, register, noOverflow }) {
    registerShortlistCases({ environment, origin, register, noOverflow, storageKey });
    registerComparisonCases({ environment, origin, register, noOverflow, storageKey });
    registerSampleLayoutCases({test, environment, origin, register, storageKey});

    for (const width of [320, 768, 1200]) {
        test('Public design gallery previews the real catalog by keyboard at ' + width, async t => {
            const { page, requests, responses } = await environment(t, { width, theme: width === 768 ? 'dark' : 'light' });
            await page.goto(origin);
            assert.equal(requests.length, 1, 'no page render until a visitor asks for a preview');
            const cards = page.locator('[data-start-design]');
            const toggle = page.locator('[data-gallery-toggle]');
            await toggle.press('Space');
            const keys = await cards.evaluateAll(nodes => nodes.map(n => n.dataset.startDesign));
            assert.ok(keys.length >= 16);
            assert.equal(new Set(keys).size, keys.length);
            const filter = page.getByRole('combobox', {name: 'Artwork', exact: true});
            await filter.selectOption('photo');
            assert.equal(await page.locator('[data-start-design][data-art=illustration]:visible').count(), 0);
            const search = page.getByRole('searchbox', {name: 'Search designs'});
            for (const [query, key] of [
                ['bakery', 'bakery'], ['Pilates', 'pilates'], ['landscaping', 'gardens'],
                ['book édITOR', 'office-hours'], ['writer chapter', 'office-hours'], ['printmaking studio', 'residency'],
            ]) {
                await search.fill(query);
                const visible = page.locator('[data-start-design]:visible');
                assert.deepEqual(await visible.evaluateAll(items => items.map(item => item.dataset.startDesign)), [key]);
                await noOverflow(page);
            }
            assert.equal(requests.length, 1, 'search stays local');
            await search.fill('');
            await filter.selectOption('all');
            await noOverflow(page);

            const dialog = page.locator('.gallery-viewer');
            const next = dialog.getByRole('button', {name: 'Next design'});
            await cards.first().press('Enter');
            for (const [index, key] of keys.entries()) {
                if (index) await next.press('Enter');
                await keep(page).waitFor();
                const title = await card(page, key).locator('strong').textContent();
                assert.equal(await dialog.locator('h3').textContent(), title);
                const frame = dialog.locator('iframe:visible');
                assert.equal(await frame.getAttribute('src'), origin + '/designs/' + key + '/preview');
                assert.equal(await frame.getAttribute('sandbox'), 'allow-same-origin');
                const doc = dialog.frameLocator('iframe:visible');
                assert.equal(await doc.locator('main h1').count(), 1);
                assert.ok(await doc.locator('main [data-builder-block]').count() >= 4);
                assert.equal(await doc.locator('form,script,a:not([href^="#"])[href],input:enabled,textarea:enabled,button:enabled').count(), 0);
                const sizes = await frame.evaluate(node => {
                    const root = node.contentDocument.documentElement;
                    return {
                        fits: root.scrollWidth <= root.clientWidth && node.closest('dialog').scrollWidth <= innerWidth,
                        loaded: [...node.contentDocument.images].every(img => img.naturalWidth > 0)
                    };
                });
                assert.deepEqual(sizes, {fits: true, loaded: true}, key + ' at ' + width);
            }
            if (width >= 768) {
                await dialog.getByRole('button', {name: 'Phone preview'}).press('Space');
                assert.equal((await dialog.locator('iframe').boundingBox()).width, 390);
            }
            await dialog.frameLocator('iframe').locator('body').press('Escape');
            await dialog.waitFor({state: 'hidden'});
            await dialog.locator('iframe').waitFor({state: 'detached'});
            assert.ok(await cards.first().evaluate(node => node === document.activeElement));
            assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), null);
            assert.equal(requests.length, keys.length + 1);
            for (const response of responses) assert.deepEqual(response.state, responses[0].state);
        });
    }

    for (const action of ['preview','compare','shortlist']) test('Responsive featured gallery retains the exact focused '+action+' design',async t=>{
        const {page,requests,responses}=await environment(t,{width:1440,theme:'dark'});
        await page.goto(origin);
        const shelf=page.locator('#page-designs'),cards=shelf.locator('[data-start-design]');
        const toggle=shelf.locator('[data-gallery-toggle]');
        await toggle.waitFor({state:'visible'});
        await cards.first().locator('[data-gallery-action]').getByText('Preview',{exact:true}).waitFor();
        const key=await cards.nth(2).getAttribute('data-start-design');
        const original=cards.nth(2),article=original.locator('..');
        const target=action==='preview'?original:article.locator(action==='compare'?'[data-gallery-compare]':'[data-gallery-pick]');
        const storageBefore=await page.evaluate(()=>JSON.stringify(sessionStorage));
        assert.equal(await cards.filter({visible:true}).count(),3);
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        await target.focus();
        assert.equal(await target.evaluate(el=>el===document.activeElement),true);
        await page.setViewportSize({width:320,height:950});
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        assert.equal(await original.isVisible(),true,'the exact focused design must not disappear during resize');
        assert.equal(await target.evaluate(el=>el===document.activeElement),true,'the exact action must retain keyboard focus');
        assert.equal(await toggle.getAttribute('aria-expanded'),'true');
        assert.equal(await cards.filter({visible:true}).count(),await cards.count());
        assert.equal(await original.getAttribute('data-start-design'),key);
        assert.equal(await page.evaluate(()=>JSON.stringify(sessionStorage)),storageBefore);
        assert.deepEqual(requests.map(r=>[r.method,r.path]),[['GET','/']]);
        assert.equal(await shelf.locator('dialog[open]').count(),0);
        await noOverflow(page);
        // Only the following explicit keyboard action may open or mark the
        // original design, never the responsive transition by itself.
        await page.keyboard.press(action==='shortlist'?'Space':'Enter');
        if(action==='shortlist'){
            assert.equal(await target.getAttribute('aria-pressed'),'true');
            assert.equal(await page.evaluate(()=>sessionStorage.getItem('sitecritter.design-shortlist')),key);
            await page.keyboard.press('Space');
            assert.equal(await target.getAttribute('aria-pressed'),'false');
            assert.equal(await page.evaluate(()=>sessionStorage.getItem('sitecritter.design-shortlist')),null);
        } else {
            const dialog=shelf.locator(action==='preview'?'.gallery-viewer':'.gallery-comparison');
            await dialog.locator(action==='preview'?'[data-gallery-keep]:enabled':'[data-compare-jump]:enabled').waitFor({state:'attached'});
            if(action==='preview')assert.equal(await dialog.locator('iframe').getAttribute('src'),origin+'/designs/'+key+'/preview');
            else assert.equal(await dialog.locator('.compare-picker select').first().inputValue(),key);
            await page.keyboard.press('Escape');
            await dialog.waitFor({state:'hidden'});
            assert.equal(await target.evaluate(el=>el===document.activeElement),true);
        }
        assert.equal(await page.evaluate(id=>sessionStorage.getItem(id),storageKey),null);
        const expectedRequests=action==='preview'?2:action==='compare'?3:1;
        assert.equal(requests.length,expectedRequests);
        // Explicit collapse stays authoritative and a resize with unrelated
        // focus must keep the featured list collapsed.
        await toggle.focus();await page.keyboard.press('Enter');
        assert.equal(await toggle.getAttribute('aria-expanded'),'false');
        assert.equal(await cards.filter({visible:true}).count(),1);
        assert.equal(await toggle.evaluate(el=>el===document.activeElement),true);
        await page.setViewportSize({width:1440,height:950});
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        assert.equal(await cards.filter({visible:true}).count(),3);
        await page.setViewportSize({width:320,height:950});
        await page.evaluate(()=>new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve))));
        assert.equal(await cards.filter({visible:true}).count(),1);
        assert.equal(await toggle.evaluate(el=>el===document.activeElement),true);
        for(const response of responses)assert.deepEqual(response.state,responses[0].state);
        assert.equal(requests.length,expectedRequests);
        assert.ok(requests.every(r=>r.method==='GET'&&(r.path==='/'||/^\/designs\/[a-z-]+\/preview$/.test(r.path))));
    });

    test('Kept design follows a Builder offer through signup without changing forms, URLs, pricing or customer data', async t => {
        const { page, requests } = await environment(t, { width: 320, theme: 'dark' });
        await page.goto(origin);
        await page.getByLabel('Site name', {exact: true}).fill('Never carry this business across');
        await card(page, 'flowers').press('Enter');
        await page.locator('[data-gallery-step="1"]').press('Enter');
        await keep(page).press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        const suggestion = page.locator('.kept-design');
        assert.ok(await page.getByRole('radio', {name: 'All plans'}).isChecked());
        assert.equal(await suggestion.locator('strong').innerText(), 'The listening room');
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), 'vinyl');
        await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
        await page.waitForURL(origin + '/register?plan=22');
        assert.ok(await suggestion.isVisible());
        for (const plan of ['23', '22']) {
            await page.locator('.site-auth-plan summary').press('Enter');
            await page.locator('.site-auth-plan .plan-option').first().press('Enter');
            assert.equal(await page.locator('[name=plan]').inputValue(), plan);
            assert.ok(await suggestion.isVisible());
            assert.equal(await suggestion.locator('strong').innerText(), 'The listening room');
        }
        await noOverflow(page);
        await register(page);
        await page.waitForURL(origin + '/catalog?plan=22#plan-22');
        assert.equal(await page.locator('[data-signup-choice] .kept-design strong').innerText(), 'The listening room');
        assert.doesNotMatch(JSON.stringify(requests.filter(r => !r.path.startsWith('/designs/'))), /vinyl|Never carry/);
        assert.doesNotMatch(await page.evaluate(() => JSON.stringify([localStorage, sessionStorage])), /Never carry/);
        await page.getByRole('button', {name: 'Forget design'}).press('Space');
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), null);
        assert.equal(await suggestion.isVisible(), false);
        await noOverflow(page);
    });

    test('First dashboard lets the new owner review a kept layout and return to the same plan', async t => {
        const {page, requests} = await environment(t, {width: 320, theme: 'dark'});
        await firstVisit(page, origin);
        await page.goto(origin);
        await card(page, 'flowers').press('Enter');
        await keep(page).press('Enter');
        await page.getByRole('link', {name: 'Choose Starter'}).press('Enter');
        await page.waitForURL(origin + '/register?plan=22');
        await register(page);
        const catalog = origin + '/catalog?plan=22#plan-22';
        await page.waitForURL(catalog);
        const back = page.getByRole('link', {name: 'Back to dashboard'});
        await back.press('Enter');
        const welcome = page.locator('.site-dashboard-welcome');
        const review = welcome.getByRole('button', {name: 'Review layout'});
        const plans = welcome.getByRole('link', {name: 'Return to plan'});
        assert.equal(await plans.getAttribute('href'), '/catalog?plan=22#plan-22');
        assert.equal(await welcome.locator('form, [data-use-kept]').count(), 0);
        assert.match(await welcome.innerText(), /Choose a plan with Builder/);
        assert.doesNotMatch(await welcome.innerText(), /one you already own/);
        await noOverflow(page);

        await review.press('Enter');
        const dialog = page.locator('.design-layout[open]');
        const frame = dialog.locator('[data-screen][aria-busy=false] iframe:visible');
        await frame.waitFor();
        assert.equal(await frame.getAttribute('src'), origin + '/designs/flowers/preview');
        assert.equal(await frame.contentFrame().locator('a[href], form, script').count(), 0);
        await dialog.locator('[data-show-styles]').press('Enter');
        await dialog.getByRole('button', {name: 'Midnight'}).press('Enter');
        await dialog.locator('[data-keep]:enabled').press('Enter');
        assert.ok(await review.evaluate(el => el === document.activeElement));
        assert.equal(await welcome.locator('.kept-style').innerText(), 'Midnight style');
        await page.locator('html').evaluate(el => el.style.fontSize = '200%');
        await noOverflow(page);
        await plans.press('Enter');
        await page.waitForURL(catalog);
        assert.equal(await page.locator('#plan-22[data-signup-choice] .kept-style').innerText(), 'Midnight style');
        await back.press('Enter');
        await welcome.getByRole('button', {name: 'Forget design'}).press('Space');
        assert.ok(await plans.evaluate(el => el === document.activeElement));
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), null);
        assert.equal(await review.isVisible(), false);
        assert.doesNotMatch(await welcome.innerText(), /use this layout/);
        assert.match(await welcome.innerText(), /one you already own/);
        assert.deepEqual(requests.filter(r => r.method !== 'GET').map(r => r.path), ['/register']);
        assert.doesNotMatch(JSON.stringify(requests.filter(r => !r.path.startsWith('/designs/'))), /flowers|ocean/);
    });

    test('First dashboard ignores unrelated plan hints and malformed tab data', async t => {
        const {page} = await environment(t, {width: 1200});
        await firstVisit(page, origin);
        const dashboard = origin + '/dashboard';
        await page.goto(dashboard);
        await page.evaluate(k => sessionStorage.setItem(k, 'https://other.example.test/'), storageKey);
        for (const referer of ['https://other.example.test/catalog?plan=22', origin + '/register?plan=22',
            origin + '/catalog?plan=022', origin + '/catalog?plan=22&plan=23', origin + '/catalog?plan=12345678901234567890']) {
            await page.goto(dashboard, {referer});
            const welcome = page.locator('.site-dashboard-welcome');
            assert.equal(await welcome.getByRole('link', {name: 'Browse plans'}).getAttribute('href'), '/catalog');
            assert.equal(await welcome.locator('.kept-design').isVisible(), false);
        }
        await page.evaluate(k => sessionStorage.setItem(k, 'vinyl'), storageKey);
        await page.goto(dashboard);
        assert.ok(await page.locator('.site-dashboard-welcome .kept-design').isVisible());
        assert.equal(await page.getByRole('link', {name: 'Browse plans'}).getAttribute('href'), '/catalog');
        await noOverflow(page);
    });

    for (const visibility of ['existing', 'none', 'error']) test('First dashboard does not offer a kept Builder layout without a visible Builder plan: ' + visibility, async t => {
        const {page} = await environment(t, {width: 320});
        const unexpected = [];
        page.on('pageerror', error => unexpected.push(error.message));
        await firstVisit(page, origin, 'customer', visibility);
        await page.addInitScript(k => sessionStorage.setItem(k, 'vinyl'), storageKey);
        await page.goto(origin + '/dashboard');
        const welcome = page.locator('.site-dashboard-welcome');
        assert.equal(await welcome.locator('[data-design-memory], .welcome-layout').count(), 0);
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), 'vinyl');
        if (visibility === 'existing') {
            assert.match(await welcome.innerText(), /Review hosting options for a website you already own/);
            assert.equal(await welcome.getByRole('link', {name: 'Browse plans'}).getAttribute('href'), '/catalog');
        } else {
            assert.equal(await welcome.getByRole('heading', {name: 'Your account is ready'}).count(), 1);
            assert.equal(await welcome.getByRole('link', {name: 'Review account'}).getAttribute('href'), '/account');
            assert.match(await welcome.innerText(), visibility === 'error' ? /couldn’t check website plans/ : /Website plans aren’t available/);
        }
        await noOverflow(page);
        assert.deepEqual(unexpected, []);
    });

    for (const mode of ['preview', 'support']) test('First visit leaves tab picks out of ' + mode, async t => {
        const {page} = await environment(t, {width: 320});
        await firstVisit(page, origin, mode);
        await page.addInitScript(k => sessionStorage.setItem(k, 'vinyl'), storageKey);
        await page.goto(origin + '/dashboard', {referer: origin + '/catalog?plan=22'});
        assert.equal(await page.locator('[data-design-memory], a[href*="plan=22"]').count(), 0);
        assert.equal(await page.evaluate(k => sessionStorage.getItem(k), storageKey), 'vinyl');
    });

    test('Public design picker keeps the selected artwork and remains usable with large type and a short viewport', async t => {
        const {page} = await environment(t, {width: 320, theme: 'dark'});
        await page.goto(origin);
        await page.addStyleTag({content: 'html { font-size: 200%; }'});
        await page.getByRole('link', {name: /Browse [0-9]+ designs/}).press('Enter');
        await page.waitForURL(origin + '/#page-designs');
        const gallery = page.locator('#page-designs');
        assert.ok(await gallery.evaluate(el => el.scrollWidth <= el.clientWidth));
        await page.getByRole('combobox', {name: 'Artwork'}).selectOption('illustration');
        const shown = page.locator('[data-start-design]:visible');
        const last = await shown.last().locator('strong').innerText();
        await shown.first().press('Enter');
        const dialog = page.locator('.gallery-viewer');
        await dialog.getByRole('button', {name: 'Previous design'}).press('Enter');
        await keep(page).waitFor();
        assert.equal(await dialog.locator('h3').innerText(), last);
        assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth));
        await page.addStyleTag({content: 'html { font-size: 100%; }'});
        await page.setViewportSize({width: 568, height: 320});
        assert.ok(await dialog.evaluate(el => el.scrollHeight <= el.clientHeight));
        await page.keyboard.press('Escape');
        await dialog.waitFor({state: 'hidden'});
        assert.ok(await shown.first().evaluate(node => document.activeElement === node));
    });

    test('Public design gallery rejects unrelated documents and recovers when tab storage is unavailable', async t => {
        const {page} = await environment(t, {width: 390});
        await page.addInitScript(() => Object.defineProperty(window, 'sessionStorage', {
            get() { throw new DOMException('Storage disabled', 'SecurityError'); }
        }));
        await page.route('**/designs/flowers/preview', route => route.fulfill({
            contentType: 'text/html', body: '<main><h1>Sign in</h1></main>'
        }), {times: 1});
        await page.goto(origin);
        await card(page, 'flowers').press('Enter');
        await page.locator('[data-gallery-retry]').waitFor();
        assert.equal(await keep(page).count(), 0);
        assert.equal(await page.locator('.gallery-viewer iframe').count(), 0);
        await page.locator('[data-gallery-retry]').press('Enter');
        await keep(page).press('Enter');
        assert.match(await page.locator('[data-gallery-note]').innerText(), /Storage is off.*Flowers in season/);
        await page.getByRole('button', {name: 'See plans', exact: true}).press('Enter');
        await page.waitForURL(origin + '/#website-plans');
        assert.equal(await page.locator('.kept-design').isVisible(), false);
        assert.ok(await page.getByRole('link', {name: 'Choose Starter'}).isVisible());
    });

    test('Wedding florist preview keeps the story and steps together as readers open questions by keyboard', async t => {
        const {page, requests} = await environment(t, {javascript: false, width: 320});
        await page.goto(origin);
        const [sample] = await Promise.all([
            page.waitForEvent('popup'),
            card(page, 'flowers').press('Enter')
        ]);
        await sample.waitForLoadState();
        const photo = sample.locator('#section-flowers-content img');
        await photo.scrollIntoViewIfNeeded();
        assert.ok(await photo.getAttribute('alt'));
        const steps = sample.locator('#section-flowers-process li');
        const questions = sample.locator('#section-flowers-faq details');
        const first = questions.first().locator('summary');
        await first.press('Enter');
        await questions.first().locator('.content-copy').waitFor({state: 'visible'});
        await sample.keyboard.press('Tab');
        assert.ok(await questions.nth(1).locator('summary').evaluate(node => document.activeElement === node));

        for (const [width, columns] of [[320, 1], [768, 2], [1200, 4]]) {
            await sample.setViewportSize({width, height: 820});
            const positions = await steps.evaluateAll(items => items.map(item => item.getBoundingClientRect().left));
            assert.equal(positions.length, 4);
            assert.equal(new Set(positions).size, columns, 'Steps at ' + width);
            const bounds = await questions.evaluateAll(items => items.map(item => item.getBoundingClientRect()));
            assert.ok(bounds.every((box, i) => !i || box.top >= bounds[i - 1].bottom));
            assert.ok(await questions.first().locator('.content-copy').isVisible());
            await noOverflow(sample);
        }
        await first.press('Space');
        assert.equal(await questions.first().locator('.content-copy').isVisible(), false);
        await sample.close();
        assert.ok(requests.every(request => request.method === 'GET'));
    });

    test('Public design links work without scripts and the gallery is absent without a Builder plan', async t => {
        const {page, fixture} = await environment(t, {javascript: false, width: 320});
        await page.goto(origin);
        assert.ok(await page.locator('[data-start-design]:visible').count() >= 16);
        assert.equal(await page.locator('.gallery-shortlist:visible, [data-gallery-pick]:visible').count(), 0);
        const link = card(page, 'flowers');
        assert.equal(await link.getAttribute('target'), '_blank');
        await page.goto(origin + await link.getAttribute('href'));
        assert.equal(await page.locator('main h1').innerText(), 'Let it grow wild.');
        assert.equal(await page.locator('form, script').count(), 0);
        await fixture({control: 'no-builder'});
        await page.goto(origin);
        assert.equal(await page.locator('[data-start-design], .kept-design').count(), 0);
    });
}
