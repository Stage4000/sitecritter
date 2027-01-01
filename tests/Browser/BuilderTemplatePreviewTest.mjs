import assert from 'node:assert/strict';
import {guesthouseJourney, portfolioJourney, registerBuilderOwner, starterJourney} from './builder-starter-journey.mjs';
import {homepageGuideCases} from './builder-homepage-guide-cases.mjs';
import {spawnSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import {mkdirSync, readFileSync, writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {after, before, test} from 'node:test';
import {fileURLToPath, pathToFileURL} from 'node:url';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const root = fileURLToPath(new URL('../../', import.meta.url));
const origin = 'https://platform.example.test';
const fixturePath = fileURLToPath(new URL('./template-preview-fixture.php', import.meta.url));
const output = process.env.BUILDER_TEMPLATE_PREVIEW_SCREENSHOTS;
const reports = [];
let browser;
before(async () => {
    browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true});
    if (output) mkdirSync(output, {recursive: true});
});
after(async () => {
    await browser?.close();
    if (output) writeFileSync(resolve(output, 'renderer-report.json'), JSON.stringify(reports, null, 2) + '\n');
});

function render(category, tone, mode, accent = '#123456') {
    const result = spawnSync(process.env.PHP_BINARY || 'php', [fixturePath], {
        input: JSON.stringify({category, tone, mode, accent}), encoding: 'utf8', maxBuffer: 4 * 1024 * 1024,
    });
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.stderr, '');
    const fixture = JSON.parse(result.stdout);
    assert.equal(fixture.inputUnchanged, true, 'preview must not modify stored/applied template data');
    for (const page of Object.values(fixture.pages)) {
        page.body = Buffer.from(page.bodyBase64, 'base64');
        assert.equal(createHash('sha256').update(page.body).digest('hex'), page.sha256);
        assert.doesNotMatch(page.body.toString(), /PRIVATE_TEMPLATE_CANARY|private\.example\.invalid/);
    }
    return fixture;
}

async function mount(t, fixture, width, scheme) {
    const context = await browser.newContext({viewport: {width, height: 960}, colorScheme: scheme, javaScriptEnabled: false});
    t.after(() => context.close());
    const requests = [], unexpected = [];
    await context.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        requests.push({url: url.href, method: request.method()});
        if (url.origin !== origin || request.method() !== 'GET') {
            unexpected.push({url: url.href, method: request.method()});
            return route.abort();
        }
        if (url.pathname === '/templates/12/preview' && [...url.searchParams.keys()].every(key => key === 'page')) {
            const page = fixture.pages[url.searchParams.get('page') || '33'];
            if (page) return route.fulfill({contentType: 'text/html', body: page.body, headers: {
                'Content-Security-Policy': "default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'none'",
                'Cache-Control': 'private, no-store', 'Referrer-Policy': 'no-referrer',
            }});
        }
        if (/^\/assets\/builder-demos\/(?:(?:auto|stay|advisory|table|studio|courtyard|gardens|bakery|supper)-(?:hero|detail)|cloth-(?:stripe|check|mist)|walk-(?:river|ridge))\.webp$/.test(url.pathname) && !url.search) {
            return route.fulfill({contentType: 'image/webp', body: readFileSync(resolve(root, 'public', '.' + url.pathname))});
        }
        if (fixture.media?.has(url.pathname) && !url.search) {
            return route.fulfill({contentType: 'image/webp', body: fixture.media.get(url.pathname)});
        }
        if (url.pathname === '/favicon.ico') return route.fulfill({status: 204});
        unexpected.push({url: url.href, method: request.method()});
        return route.abort();
    });
    t.after(() => {
        assert.deepEqual(unexpected, [], 'the fixture must never hide unexpected/external requests');
        assert.ok(requests.every(request => request.method === 'GET'), 'sample interactions must never submit');
    });
    return {page: await context.newPage(), requests};
}

// Measure computed ink against the actual composited ancestor surface, including alpha colors.
async function palette(locator, focus = false) {
    return locator.evaluate((element, focused) => {
        const rgb = value => {const channels = value.match(/[\d.]+/g).map(Number); return [channels[0], channels[1], channels[2], channels[3] ?? 1];};
        const background = node => {
            if (!node) return [255, 255, 255];
            const color = rgb(getComputedStyle(node).backgroundColor), parent = background(node.parentElement);
            return color.slice(0, 3).map((channel, index) => channel * color[3] + parent[index] * (1 - color[3]));
        };
        const luminance = color => color.slice(0, 3).map(channel => channel / 255).map(channel => channel <= .04045 ? channel / 12.92 : ((channel + .055) / 1.055) ** 2.4).reduce((sum, channel, index) => sum + channel * [.2126, .7152, .0722][index], 0);
        const style = getComputedStyle(element), surface = background(focused ? element.parentElement : element);
        const ink = rgb(focused ? style.outlineColor : style.color), a = luminance(ink), b = luminance(surface);
        return {text: element.textContent.trim().slice(0, 90), contrast: (Math.max(a, b) + .05) / (Math.min(a, b) + .05),
            outlineStyle: style.outlineStyle, outlineWidth: parseFloat(style.outlineWidth), outlineOffset: parseFloat(style.outlineOffset),
            height: element.getBoundingClientRect().height, focused: document.activeElement === element};
    }, focus);
}

async function keyboardFocus(page, target) {
    for (let i = 0; i < 80 && !await target.evaluate(element => document.activeElement === element); i++) await page.keyboard.press('Tab');
    const result = await palette(target, true);
    assert.equal(result.focused, true, 'native Tab must reach the real control');
    assert.ok(result.height >= 44, `44px control: ${JSON.stringify(result)}`);
    assert.notEqual(result.outlineStyle, 'none');
    assert.ok(result.outlineWidth >= 2 && result.outlineOffset >= 2, `visible outside focus indicator: ${JSON.stringify(result)}`);
    assert.ok(result.contrast >= 3, `focus indicator contrast: ${JSON.stringify(result)}`);
    return result;
}

async function inspect(page, fixture, profile, tone) {
    const types = await page.locator('main > [data-builder-block]').evaluateAll(elements => elements.map(element => {
        if (element.id === 'contact') return 'form';
        if (element.classList.contains('hero')) return 'hero';
        for (const type of ['cards', 'faq', 'process', 'cta', 'facts', 'testimonials']) if (element.classList.contains('builder-' + type)) return type;
        if (element.querySelector('.gallery-grid')) return 'gallery';
        if (element.querySelector('.feature-list')) return 'features';
        return 'content';
    }));
    assert.deepEqual(types, fixture.inputTypes, 'every supported type retains its authored order');
    assert.deepEqual(await page.locator('main > [data-builder-block]').evaluateAll(elements => elements.map(element => ({
        tone: element.dataset.tone, layout: element.dataset.layout, spacing: element.dataset.spacing,
    }))), fixture.styles);
    const expectedSurface = {light: 'rgb(255, 255, 255)', tint: 'rgb(237, 245, 250)', dark: 'rgb(21, 42, 54)'}[tone];
    assert.deepEqual(await page.locator('main > [data-builder-block]').evaluateAll(elements => elements.map(element => getComputedStyle(element).backgroundColor)),
        fixture.inputTypes.map(() => expectedSurface), 'authored section tone must win over each demo skin');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'content/footer must reflow without page overflow');
    if (page.viewportSize().width === 320) {
        const entries = await page.locator('.builder-process .builder-entry').evaluateAll(elements => elements.map(element => {
            const style = getComputedStyle(element), copy = element.querySelector('.builder-entry-copy');
            return {direction: style.flexDirection, copyWidth: copy.getBoundingClientRect().width,
                available: element.getBoundingClientRect().width - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight) - parseFloat(style.borderLeftWidth) - parseFloat(style.borderRightWidth),
                fontSize: parseFloat(getComputedStyle(copy).fontSize)};
        }));
        assert.ok(entries.length > 0);
        for (const entry of entries) {
            assert.equal(entry.direction, 'column', 'narrow ordered steps must stack their marker above copy');
            assert.ok(entry.copyWidth >= entry.available - 1, `process copy uses the full inner width: ${JSON.stringify(entry)}`);
            assert.ok(entry.copyWidth >= entry.fontSize * 4, `process copy cannot collapse to one to three characters per line: ${JSON.stringify(entry)}`);
        }
    }
    if (page.viewportSize().width === 1440) {
        assert.deepEqual(await page.locator('.builder-process .builder-entry').evaluateAll(elements => elements.map(element => getComputedStyle(element).flexDirection)),
            ['row', 'row'], 'desktop ordered steps retain their horizontal marker/copy layout');
    }
    for (const image of await page.locator('img').all()) {
        await image.scrollIntoViewIfNeeded();
        await image.evaluate(element => element.decode());
        const details = await image.evaluate(element => ({src: element.src, loaded: element.complete && element.naturalWidth > 0}));
        assert.equal(details.loaded, true);
        assert.match(details.src, new RegExp('^' + origin.replaceAll('.', '\\.') + '/assets/builder-demos/' + profile + '-(?:hero|detail)\\.webp$'));
    }
    assert.ok(await page.locator('img').count() > 0, 'real demo art must be decoded');
    const ratios = [];
    for (const selector of ['.hero h1', '.hero .lead', '.builder-entry-action', '.builder-cta-button', '.hero .button']) {
        const targets = page.locator(selector);
        assert.ok(await targets.count() > 0, `meaningful contrast target ${selector}`);
        for (const target of await targets.all()) {
            const value = await palette(target);
            assert.ok(value.contrast >= 4.5, `${tone} ${selector} text contrast: ${JSON.stringify(value)}`);
            ratios.push(value);
        }
    }
    for (const target of await page.locator('footer p, footer .business-list li, footer .business-card-title, footer a').all()) {
        const value = await palette(target);
        assert.ok(value.contrast >= 4.5, `visible footer text contrast: ${JSON.stringify(value)}`);
        ratios.push(value);
    }
    assert.equal(await page.locator('form, button[type=submit]').count(), 0);
    const submit = page.locator('.contact-form button');
    assert.equal(await submit.count(), 1);
    assert.equal(await submit.isDisabled(), true);
    assert.equal(await submit.getAttribute('type'), 'button');
    const location = page.url();
    const field = page.locator('.contact-form input:not([type=hidden])').first();
    if (await field.isEnabled()) {await field.fill('Synthetic visitor'); await field.press('Enter');}
    assert.equal(page.url(), location, 'Enter in sample fields cannot navigate/submit');
    assert.doesNotMatch(await page.content(), /PRIVATE_TEMPLATE_CANARY|private\.example\.invalid/);
    for (const anchor of await page.locator('a[href]').all()) {
        const href = await anchor.getAttribute('href');
        if (href.startsWith('#') || href === 'mailto:hello@example.invalid') continue;
        const target = new URL(href, origin);
        assert.equal(target.origin, origin);
        if (fixture.mode === 'normal' && href === '/') continue; // Normal renderer's genuine site-brand home link.
        assert.equal(target.pathname, '/templates/12/preview');
        assert.ok(!target.search || ['33', '34'].includes(target.searchParams.get('page')));
        assert.ok([...target.searchParams.keys()].every(key => key === 'page'));
    }
    return ratios;
}

const variants = [
    ['automotive', 'auto'], ['lodging', 'stay'], ['consulting', 'advisory'], ['restaurant', 'table'], ['portfolio', 'studio'],
];
homepageGuideCases({getBrowser: () => browser, root, origin});

for (const [entry, width, scripts] of [['dashboard', 390, true], ['website', 1200, true], ['dashboard', 320, false]]) {
    test('Full design from ' + entry + ' at ' + width + ' requires a separate review and confirmation', {timeout: 45000}, async t => {
        const {page, base} = await registerBuilderOwner(t, browser, root, origin, 'Flour & Stone',
            {entry, withoutDomain: true, javaScriptEnabled: scripts});
        const writes = [];
        page.on('request', request => { if (request.method() !== 'GET') writes.push(request.url()); });
        const home = page.getByRole('region', {name: 'Design your homepage'});
        const picker = home.getByRole('combobox', {name: 'Starting design'});
        const browse = home.getByRole('link', {name: 'Browse full designs'});
        const url = base + '#builder-starters';
        await page.setViewportSize({width, height: 820});
        await page.emulateMedia({colorScheme: width === 390 ? 'dark' : 'light'});
        assert.equal(await browse.getAttribute('href'), url);
        const school = 'Bread and Pastry School';
        const allPages = {name: 'Review all 3 pages'};
        await picker.selectOption({label: school});
        if (output) await home.screenshot({path: resolve(output, 'full-site-' + width + '.jpg')});
        if (scripts) {
            const review = home.getByRole('link', allPages);
            const href = await review.getAttribute('href');
            assert.equal(await home.locator('[data-set-outline]').textContent(), 'Bread school · Classes · Visit');
            assert.match(href, /^\/services\/10\/builder#starter-set-\d+$/);
            await picker.selectOption('');
            assert.doesNotMatch(await home.locator('[data-set-outline]').textContent(), /Bread school/);
            assert.equal(await browse.getAttribute('href'), url);
            await picker.selectOption({label: school});
            await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            assert.ok(await home.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
            if (entry === 'dashboard') {
                await home.getByRole('button', {name: 'Preview template'}).press('Enter');
                const dialog = page.getByRole('dialog', {name: 'Design preview'});
                const set = dialog.getByRole('link', allPages);
                const choices = dialog.getByRole('combobox', {name: 'Design to preview'});
                assert.equal(await set.getAttribute('href'), href);
                await choices.selectOption({label: 'Architecture Photography'});
                assert.notEqual(await set.getAttribute('href'), href);
                await choices.selectOption({label: school});
                assert.equal(await set.getAttribute('href'), href);
                assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1));
                await set.press('Enter');
            } else {
                await review.press('Enter');
            }
            await page.waitForURL(origin + href);
            await page.locator('.starter-design:target').getByRole('heading', {name: school}).waitFor();
        } else {
            assert.equal(await home.getByRole('button', {name: 'Preview template'}).count(), 0);
            await browse.press('Enter');
            await page.waitForURL(origin + url);
        }
        const card = page.getByRole('article', {name: school, exact: true});
        assert.equal(await card.locator('.starter-edit').count(), 3);
        const confirm = card.getByRole('checkbox', {name: /Create the draft pages/});
        await card.locator('.starter-replace summary').press('Enter');
        assert.equal(await confirm.isChecked(), false);
        const apply = card.getByRole('button', {name: 'Apply Site Template'});
        await apply.press('Enter');
        assert.ok(await confirm.evaluate(el => !el.validity.valid));
        assert.deepEqual(writes, []);
        await confirm.press('Space');
        await apply.press('Enter');
        await page.getByText(/Template applied/).first().waitFor();
        assert.deepEqual(writes, [origin + base + '/templates/apply']);
        await page.locator('#builder-starters').press('Enter');
        assert.match(await card.locator('.starter-replace summary').textContent(), /Replace all pages/);
        assert.equal(await card.locator('[name=confirm_replace]').isChecked(), false);
    });
}

for (const width of [320, 1200]) {
    test('Guided florist homepage offers an optional starter text review before the first save at ' + width, {timeout: 45000}, async t => {
        const {page} = await registerBuilderOwner(t, browser, root, origin, 'Juniper House');
        await page.setViewportSize({width, height: 880});
        await page.emulateMedia({colorScheme: width === 320 ? 'dark' : 'light'});
        await page.getByRole('button', {name: 'Guided setup'}).press('Enter');
        const guide = page.getByRole('dialog', {name: 'Homepage setup'});
        const next = () => guide.locator('[data-next]:enabled').press('Enter');
        await guide.locator('[data-design=flowers]').press('Enter');
        await next();
        const heading = 'A bouquet tailored to your day';
        await guide.getByLabel('Headline').fill(heading);
        await next();
        await guide.getByLabel('Form heading').fill('Plan a delivery');
        await next();
        const editor = page.locator('dialog.visual-editor[open]');
        const preview = editor.frameLocator('[data-canvas-preview][aria-busy=false] iframe:visible');
        await preview.getByRole('heading', {name: heading}).waitFor();
        const review = editor.getByRole('button', {name: /Personalize starter text/});
        await review.waitFor();
        assert.ok(!await editor.locator('[data-sample-open=stage]').isVisible());
        const label = await review.innerText();
        assert.match(label, /\d+ fields in \d+ blocks/);
        assert.ok(await review.evaluate(node => node.scrollWidth <= node.clientWidth + 1));
        const stack = page.locator('[data-stack-input]');
        const initial = await stack.inputValue();
        await review.press('Enter');
        const panel = editor.locator('.sample-review[open]');
        await panel.locator('[data-sample-frame][aria-busy=false] iframe:visible').waitFor();
        await panel.locator('[data-sample-close]').press('Enter');
        await panel.waitFor({state: 'detached'});
        assert.ok(await review.evaluate(node => document.activeElement === node));
        await editor.getByRole('button', {name: 'Dismiss starter text reminder'}).press('Enter');
        assert.equal(await review.count(), 0);
        assert.ok(await editor.locator('[data-panel=content]').evaluate(node => document.activeElement === node));
        assert.equal(await stack.inputValue(), initial);
        await editor.getByRole('button', {name: 'Review before publishing'}).press('Enter');
        await editor.locator('[data-sample-open=release]').waitFor();
        assert.match(await editor.locator('[data-sample-open=release]').innerText(), /starter fields/);
    });
}

test('a registered owner edits, previews and publishes a starter after fixture activation', async t => {
    await starterJourney(t, browser, root, origin, output);
});

test('a customer’s long headings and links reflow at 200% text on a small phone', async t => {
    const fixture = render('restaurant', 'light', 'normal');
    const {page} = await mount(t, fixture, 320, 'light');
    await page.goto(origin + '/templates/12/preview');
    // Use an ordinary site without a demo skin. The editor permits unbroken names.
    await page.evaluate(() => {
        document.documentElement.style.fontSize = '200%';
        document.querySelector('.hero h1').textContent = 'Neighborhood dining';
        document.querySelector('section h2').textContent = 'Highlights';
        document.querySelector('nav .brand').textContent = 'NeighborhoodKitchen';
    });
    const widths = await page.evaluate(() => ({
        viewport: innerWidth,
        page: document.documentElement.scrollWidth,
        clipped: [...document.querySelectorAll('.hero h1, section h2, nav .brand')]
            .filter(el => el.scrollWidth > el.clientWidth + 1).map(el => el.textContent),
    }));
    assert.equal(widths.page, widths.viewport);
    assert.deepEqual(widths.clipped, []);
});

test('editable industry starters fit phones, tablets and desktops in demo and checked output', async t => {
    const run = spawnSync(process.env.PHP_BINARY || 'php', [resolve(root, 'tests/Browser/industry-starter-fixture.php')], {
        encoding: 'utf8', maxBuffer: 32 * 1024 * 1024,
    });
    assert.equal(run.status, 0, run.stderr);
    const {sites, media: attachments} = JSON.parse(run.stdout);
    assert.equal(sites.length, 42);
    assert.equal(new Set(sites.map(site => site.name)).size, 14);
    const newStarterPaths = new Map([
        ['Local Services Starter', {'': 2, about: 1, contact: 0}],
        ['Restaurant and Cafe Launch', {'': 2, menu: 1, reservations: 0}],
        ['Pre-purchase Car Inspection', {'': 1, inspection: 1, appointment: 0}],
    ]);
    for (const [name, photos] of newStarterPaths) {
        assert.deepEqual(sites.filter(site => site.name === name).map(site => site.path), Object.keys(photos));
    }
    const media = new Map();
    for (const [path, encoded] of Object.entries(attachments)) {
        const bytes = Buffer.from(encoded, 'base64');
        assert.equal(path, '/media/' + createHash('sha256').update(bytes).digest('hex') + '.webp');
        media.set(path, bytes);
    }
    assert.equal(media.size, 21);
    const {page} = await mount(t, {pages: {}, media}, 320, 'light');
    for (const site of sites) {
        const textiles = site.name === 'Textile Design Studio';
        const walking = site.name === 'Walking Holiday Guide';
        const studies = textiles && site.path === 'collection' ? ['cloth-stripe', 'cloth-check', 'cloth-mist']
            : walking && site.path === 'walks' ? ['walk-river', 'walk-ridge'] : [];
        const inquiry = (textiles && site.path === 'commissions') || (walking && site.path === 'stay');
        let example;
        for (const mode of ['demo', 'release']) {
            await page.setContent(site[mode].replace('<head>', '<head><base href="' + origin + '/">'));
            const photoSet = ['Architecture Photography', 'Bread and Pastry School'].includes(site.name);
            const supper = site.name === 'Supper Club and Private Dining';
            const illustratedSite = supper || ['Advisory Studio', 'Guesthouse and Local Stay', 'Neighborhood Auto Repair'].includes(site.name);
            const newStarter = newStarterPaths.has(site.name);
            const images = page.locator('main img');
            const expected = newStarter ? newStarterPaths.get(site.name)[site.path]
                : photoSet ? (['', 'classes', 'courtyard'].includes(site.path) ? 2 : 0)
                : supper ? (['', 'menu'].includes(site.path) ? 1 : 0)
                : (illustratedSite && ['', 'services', 'stay'].includes(site.path) ? 1 : 0);
            const label = site.name + ' /' + site.path;
            assert.equal(await images.count(), expected + studies.length, label);
            if ((illustratedSite || photoSet || newStarter) && !expected) {
                assert.equal(await page.locator('.hero a[href="#contact"]').count(), 1);
                assert.equal(await page.locator('#contact form[method="post"]').count(), mode === 'release' ? 1 : 0);
            }
            if (inquiry) {
                assert.equal(await page.locator('.hero a[href="#contact"]').count(), 1, label);
                assert.equal(await page.locator('#contact form[method="post"]').count(), mode === 'release' ? 1 : 0, label);
                if (mode === 'release') {
                    const choice = page.locator('#contact input[type=radio][name=choice_answer]');
                    const answers = page.locator('#contact input[name=choice_answer]:not([value=""]) + span');
                    assert.deepEqual(await answers.allTextContents(), textiles
                        ? ['Curtains or blinds', 'Upholstery', 'A wall hanging', 'Something else']
                        : ['The river bend', 'The high woods', 'A shorter alternative', 'Just the stay'], label);
                    assert.equal(await choice.count(), 5, label);
                    assert.ok(await choice.evaluateAll(nodes => nodes.every(node => !node.required)), label);
                    await page.getByRole('radio', {name: 'Skip this question'}).press('Space');
                    assert.equal(await choice.last().isChecked(), true, label);
                    const question = textiles ? 'Tell us about the room' : 'Dates and questions';
                    assert.equal(await page.getByRole('textbox', {name: question}).count(), 1, label);
                }
            }
            const sources = [];
            for (const image of await images.all()) {
                assert.ok(await image.evaluate(el => el.naturalWidth > 0 && el.alt.trim() !== ''), label);
                const src = await image.getAttribute('src');
                if (mode === 'release') {
                    assert.ok(media.has(src));
                    sources.push(src);
                } else {
                    const url = new URL(src, origin);
                    assert.equal(url.origin, origin);
                    const bytes = readFileSync(resolve(root, 'public', '.' + url.pathname));
                    sources.push('/media/' + createHash('sha256').update(bytes).digest('hex') + '.webp');
                }
            }
            if (studies.length) {
                const digests = studies.map(name => {
                    const bytes = readFileSync(resolve(root, 'public/assets/builder-demos', name + '.webp'));
                    return '/media/' + createHash('sha256').update(bytes).digest('hex') + '.webp';
                });
                assert.deepEqual(sources, digests, label);
            }
            const content = {
                headings: await page.locator('main :is(h1,h2,h3)').allTextContents(),
                layouts: await page.locator('main [data-builder-block]').evaluateAll(els => els.map(el => el.dataset.layout)),
                descriptions: await images.evaluateAll(els => els.map(el => el.alt)),
                sources,
            };
            if (mode === 'demo') {
                assert.equal(await page.locator('form,script').count(), 0);
                assert.ok(await page.locator('a[href]').evaluateAll(links => links.every(link =>
                    /^\/templates\/\d+\/preview(?:\?page=\d+)?$/.test(link.getAttribute('href')) || link.getAttribute('href') === '#contact')));
                example = content;
            } else assert.deepEqual(content, example, label);
            if (!site.path) {
                const hero = page.locator('.hero');
                const art = await hero.locator(':scope > .shell').evaluate(el => getComputedStyle(el, '::after').backgroundImage);
                const illustrated = ['Listening Room', 'Pottery Workshop', 'Seasonal Florist'].includes(site.name);
                assert.equal(await hero.evaluate(el => el.hasAttribute('data-illustrated')), illustrated);
                if (photoSet || illustratedSite || newStarter) {
                    assert.equal(art, 'none');
                    assert.equal(await hero.locator('img').evaluate(img => img.naturalWidth > 0), true);
                } else {
                    assert.match(art, /gradient/);
                    assert.equal(await hero.locator('img').count(), 0);
                }
            }
            for (const width of [320, 768, 1200]) {
                await page.setViewportSize({width, height: 900});
                const label = [site.name, site.path || 'home', mode, width].join('-');
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, label);
                assert.equal(await page.locator('h1').count(), 1, label);
                if (width === 1200) {
                    const menu = await page.locator('header nav .links a').evaluateAll(links => ({
                        rows: new Set(links.map(a => a.getBoundingClientRect().top)).size,
                        targets: links.every(a => a.offsetWidth >= 44 && a.offsetHeight >= 44),
                    }));
                    assert.deepEqual(menu, {rows: 1, targets: true}, label);
                }
                if (width === 320 && (photoSet || newStarter || textiles || walking)) {
                    await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
                    const overflow = await page.locator('main, main [data-builder-block], main a, main h1, main h2, main h3, main button')
                        .evaluateAll(elements => elements.filter(node => node.scrollWidth > node.clientWidth + 1)
                            .map(node => node.dataset.layout || node.tagName));
                    assert.deepEqual(overflow, [], label + ' at double text size');
                    await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
                }
                if (site.name === 'Walking Holiday Guide' && !site.path && mode === 'release') {
                    const markerBox = await page.locator('.builder-process .builder-entry').first().evaluate(entry => {
                        const marker = getComputedStyle(entry, '::before');
                        const right = entry.getBoundingClientRect().right - parseFloat(marker.right);
                        return {gap: entry.parentElement.getBoundingClientRect().left - right,
                            left: right - parseFloat(marker.width), singleLine: parseFloat(marker.height) <= Math.ceil(parseFloat(marker.lineHeight))};
                    });
                    assert.ok(markerBox.gap > 0 && markerBox.left >= 0 && markerBox.singleLine, 'Step number fits beside the timeline');
                }
                if (output && width !== 768 && (!site.path || (mode === 'release' && illustratedSite))) {
                    await page.screenshot({path: resolve(output, label + '.png')});
                }
            }
        }
    }
});
for (const [category, profile] of variants) test(`fictional ${profile} preview keeps all eleven blocks readable in light/tint/dark tones`, async t => {
    // Each skin gets every tone; width/text-size/device-theme assignments avoid a redundant Cartesian matrix.
    for (const [tone, width, scheme, scale] of [['light', 320, 'light', 100], ['tint', 1440, 'dark', 100], ['dark', 320, 'dark', 200]]) {
        const fixture = render(category, tone, 'demo');
        const {page, requests} = await mount(t, fixture, width, scheme);
        await page.goto(origin + '/templates/12/preview?page=33');
        await page.evaluate(value => document.documentElement.style.fontSize = value + '%', scale);
        const ratios = await inspect(page, fixture, profile, tone);
        assert.match(await page.locator('.preview-banner').textContent(), /Fictional sample content/);
        assert.match(await page.locator('footer').textContent(), /Fictional business, shown for template preview only/);
        const focus = [];
        for (const selector of ['.builder-entry-action', '.hero .button', '.builder-cta-button', '.builder-faq summary']) {
            focus.push(await keyboardFocus(page, page.locator(selector).first()));
        }
        const question = page.locator('.builder-faq summary').first();
        await question.press('Enter');
        assert.equal(await question.evaluate(element => element.parentElement.open), true, 'native FAQ keyboard disclosure works');
        await question.press('Enter');
        assert.equal(await question.evaluate(element => element.parentElement.open), false);
        if (output) await page.screenshot({path: resolve(output, `${profile}-${tone}-${width}-${scale}.png`), fullPage: true});
        // Native navigation, not script dispatch, must load the other preview page.
        const other = page.locator('header nav a[href="/templates/12/preview?page=34"]');
        for (let i = 0; i < 80 && !await other.evaluate(element => document.activeElement === element); i++) await page.keyboard.press('Tab');
        assert.equal(await other.evaluate(element => document.activeElement === element), true);
        await Promise.all([page.waitForURL(origin + '/templates/12/preview?page=34'), page.keyboard.press('Enter')]);
        assert.equal(await page.locator('.builder-cards, .builder-process, .builder-testimonials').count(), 3);
        assert.equal(await page.locator('.gallery-grid').count(), 1, 'a spare-slot preview gallery supplements the structured-only sample, without changing stored content');
        reports.push({category, tone, width, scheme, scale, fixtureHashes: Object.fromEntries(Object.entries(fixture.pages).map(([id, value]) => [id, value.sha256])), ratios, focus, requests: requests.length});
    }
});

for (const [width, scale, tone, accent] of [[1440, 200, 'dark', '#ffff00'], [320, 200, 'light', '#ffffff']]) test(`shared non-demo Builder renderer preserves action contrast and native reflow ${width}/${scale} ${accent}`, async t => {
    const fixture = render('consulting', tone, 'normal', accent);
    const {page, requests} = await mount(t, fixture, width, 'dark');
    await page.goto(origin + '/templates/12/preview?page=33');
    await page.evaluate(value => document.documentElement.style.fontSize = value + '%', scale);
    assert.equal(await page.locator('body.template-demo').count(), 0, 'must exercise shared renderer without catalog skin');
    const ratios = await inspect(page, fixture, 'advisory', tone);
    const focus = [];
    for (const selector of ['.builder-entry-action', '.hero .button', '.builder-cta-button']) focus.push(await keyboardFocus(page, page.locator(selector).first()));
    if (output) await page.screenshot({path: resolve(output, `normal-${tone}-${width}-${scale}.png`), fullPage: true});
    reports.push({mode: 'normal', width, scale, tone, accent, ratios, focus, fixtureHashes: Object.fromEntries(Object.entries(fixture.pages).map(([id, value]) => [id, value.sha256])), requests: requests.length});
});

for (const edition of [
    {name: 'Textile Design Studio', title: 'Cloth for everyday life', routes: ['/collection', '/commissions'], next: 'Studies in repetition',
        contact: 'Begin with the room', action: 'Send outline', edited: 'Weaving with sea and sky'},
    {name: 'Walking Holiday Guide', title: 'A weekend on foot', routes: ['/walks', '/stay'], next: 'River path or ridge?',
        contact: 'A little planning before you arrive', action: 'Send inquiry', edited: 'A few days in the hills'},
    {name: 'Supper Club and Private Dining', title: 'Supper at the long table', routes: ['/menu', '/gather'],
        next: 'An evening in early summer', contact: 'Shared tables and private dining', action: 'Send dinner inquiry',
        edited: 'Friday supper at the mill', inquiry: 'Private dinner'},
    {name: 'Architecture Photography', title: 'Where the light falls', routes: ['/courtyard', '/brief'], next: 'Inside the courtyard',
        contact: 'Tell us about the space', action: 'Send project brief', edited: 'Where the evening light falls'},
    {name: 'Bread and Pastry School', title: 'Flour on your hands.', routes: ['/classes', '/visit'], next: 'At the pastry bench',
        contact: 'Pull up a stool', action: 'Send class inquiry', edited: 'Bread school at the old mill'},
    {name: 'Pre-purchase Car Inspection', title: 'See past the paint.', routes: ['/inspection', '/appointment'], next: 'Inside the inspection',
        contact: 'Tell us about the car', action: 'Send inspection request', edited: 'Look closer before buying a car'},
]) {
    test('A new owner previews, edits and publishes ' + edition.name, async t => {
        await portfolioJourney(t, browser, root, origin, edition);
    });
}

test('a new owner publishes a guesthouse with the edited headline and both packaged images', async t => {
    await guesthouseJourney(t, browser, root, origin, output);
});

test('Basic Builder rendered headings and actions retain ordinary words at enlarged phone widths',async t=>{
 const findings=[];
 for(const category of ['automotive','lodging','consulting','restaurant','portfolio']){
  const fixture=render(category,'light','normal');
  const {page}=await mount(t,fixture,320,'light');
  await page.goto(origin+'/templates/12/preview?page=33');
  const exactContent=await page.locator('main').evaluate(main=>({text:main.textContent,links:Array.from(main.querySelectorAll('a[href]')).map(anchor=>anchor.getAttribute('href'))}));
  for(const [width,scale] of [[320,200],[390,200],[768,200],[320,100],[1200,100]]){
   await page.setViewportSize({width,height:950});
   await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   // Firefox can leave the page's fonts.ready promise pending with scripts disabled.
   // Force layout after resizing, then read the actual font status from the test world.
   await page.waitForFunction(() => {
    document.documentElement.getBoundingClientRect();
    return document.fonts.status === 'loaded';
   });
   const results=await page.evaluate(()=>{
    const hits=[];
    for(const el of document.querySelectorAll('main h1, main h2, main h3, .builder-entry-action, .builder-cta-button, .hero .button, nav .brand, .contact-form label')){
     if(!el.getClientRects().length)continue;
     const block=el.closest('[data-builder-block]')||el.closest('nav')||el.parentElement;
     const blockStyle=getComputedStyle(block),blockWidth=block.clientWidth-parseFloat(blockStyle.paddingLeft)-parseFloat(blockStyle.paddingRight);
     const walker=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);
     for(let node=walker.nextNode();node;node=walker.nextNode()){
      for(const word of node.textContent.matchAll(/\b[a-zA-Z]{3,10}\b/g)){
       const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
       const rects=[...range.getClientRects()];
       const actualWidth=rects.reduce((sum,r)=>sum+r.width,0),box=el.getBoundingClientRect();
       const clipped=rects.some(rect=>rect.left<box.left-1||rect.right>box.right+1||rect.left<0||rect.right>innerWidth+1);
       if(clipped||(rects.length>1&&actualWidth<=blockWidth))hits.push({block:block.dataset.layout||block.dataset.builderBlock||block.className,tag:el.tagName,classes:el.className,word:word[0],font:getComputedStyle(el).fontSize,elWidth:box.width,blockWidth,actualWidth,lines:rects.length,clipped});
      }
     }
    }
    return hits;
   });
   if(results.length)findings.push({category,width,scale,results:results.slice(0,8),count:results.length});
   const geometry=await page.evaluate(()=>({
    root:parseFloat(getComputedStyle(document.documentElement).fontSize),
    basic:[...document.querySelectorAll('main section[data-builder-block]:is([data-layout=split],[data-layout=stacked]) > .shell')].map(el=>parseFloat(getComputedStyle(el).paddingLeft)),
    header:parseFloat(getComputedStyle(document.querySelector('header .shell')).paddingLeft),
    footer:parseFloat(getComputedStyle(document.querySelector('footer .shell')).paddingLeft),
    h1:parseFloat(getComputedStyle(document.querySelector('.hero h1')).fontSize),
    h2:parseFloat(getComputedStyle(document.querySelector('main h2')).fontSize),
    action:parseFloat(getComputedStyle(document.querySelector('.builder-entry-action')).fontSize),
    actions:[...document.querySelectorAll('.builder-entry-action,.builder-cta-button,.hero .button')].map(el=>{const r=el.getBoundingClientRect();return {width:r.width,height:r.height,left:r.left,right:r.right};}),
    overflow:document.documentElement.scrollWidth>innerWidth
   }));
   assert.equal(geometry.basic.length,11);
   assert.ok(geometry.basic.every(value=>value===(width===320?16:geometry.root*1.25)),'only the basic narrow block gutters change '+JSON.stringify(geometry));
   assert.equal(geometry.header,geometry.root*1.25);assert.equal(geometry.footer,geometry.root*1.25);
   assert.ok(Math.abs(geometry.h1-Math.min(geometry.root*4,Math.max(geometry.root*2,width*.05)))<.1,'heading size retained');
   assert.ok(Math.abs(geometry.h2-geometry.root*1.8)<.1);assert.equal(geometry.action,geometry.root);
   assert.equal(geometry.overflow,false);
   assert.ok(geometry.actions.every(box=>box.width>=44&&box.height>=44&&box.left>=0&&box.right<=width+1),'all native action rectangles remain usable');
   assert.deepEqual(await page.locator('main').evaluate(main=>({text:main.textContent,links:Array.from(main.querySelectorAll('a[href]')).map(anchor=>anchor.getAttribute('href'))})),exactContent);
  }
 }
 assert.deepEqual(findings,[]);
});
