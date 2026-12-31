import {fixtureDocumentReader} from './builder-fixture-documents.mjs';
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';

const root=fileURLToPath(new URL('../../',import.meta.url));
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
 ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const origin='https://forms-attempt.fixture.invalid/';
const rendered=JSON.parse(execFileSync('php',['tests/Fixtures/BuilderFormAttemptBrowser.php'],{cwd:root,encoding:'utf-8'}));

test('Public Builder form posts the same attempt on retry, rotates after edits, and works without JavaScript', async () => {
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||undefined,args:['--no-sandbox']});
 try {
  assert.ok(!rendered.preview.includes('form_attempt'));
  for (const javaScriptEnabled of [true,false]) {
   const page=await browser.newPage({javaScriptEnabled,viewport:{width:320,height:800}});
   try {
    await page.route('**/*',async route=>{
     const req=route.request();
     if (req.url()===origin&&req.method()==='GET') {
      await route.fulfill({contentType:'text/html; charset=utf-8',body:rendered.live});
      return;
     }
     if (req.url()===new URL('/assets/builder-form-attempt.js',rendered.action).href&&req.method()==='GET') {
      await route.fulfill({contentType:'application/javascript',body:readFileSync(new URL('../../public/assets/builder-form-attempt.js',import.meta.url))});
      return;
     }
     if (req.url()===rendered.action&&req.method()==='POST') {
      await route.fulfill({status:503,contentType:'text/plain',body:'Synthetic uncertain receipt'});
      return;
     }
     await route.abort();
    });
    await page.goto(origin);
    await page.getByLabel('Name').fill('Synthetic Visitor');
    await page.getByLabel('Email').fill('visitor@example.invalid');
    await page.locator('textarea[name="message"]').fill('Same original text');
    const post=async()=>{
     const button=page.getByRole('button',{name:'Send message',exact:true});
     // Receiving headers is not the end of the iframe navigation. A retry can
     // otherwise race Chromium still committing the prior reply to the same frame.
     const sink=page.frame({name:'sink'});
     assert.ok(sink);
     const [response]=await Promise.all([
      page.waitForResponse(r=>r.url()===rendered.action&&r.request().method()==='POST'),
      sink.waitForNavigation({url:rendered.action,waitUntil:'load'}),
      button.press('Enter'),
     ]);
     assert.equal(response.status(),503);
     return new URLSearchParams(response.request().postData());
    };
    const first=await post();
    const second=await post();
    assert.equal(first.get('message'),'Same original text');
    assert.equal(second.get('form_attempt'),first.get('form_attempt'));
    if (javaScriptEnabled) assert.match(first.get('form_attempt'),/^[a-f0-9]{32}$/);
    else assert.equal(first.get('form_attempt'),'');
    await page.locator('textarea[name="message"]').fill('Changed text');
    const edited=await post();
    assert.equal(edited.get('message'),'Changed text');
    if (javaScriptEnabled) {
     assert.match(edited.get('form_attempt'),/^[a-f0-9]{32}$/);
     assert.notEqual(edited.get('form_attempt'),first.get('form_attempt'));
    } else assert.equal(edited.get('form_attempt'),'');
   } finally {await page.close();}
  }
 } finally {await browser.close();}
});

test('Choice questions fit the saved preview and checked contact layouts without JavaScript', async t => {
    const {cases, styles} = JSON.parse(execFileSync('php', ['tests/Fixtures/BuilderContactQuestionBrowser.php'],
        {cwd: root, encoding: 'utf-8', maxBuffer: 64 * 1024 * 1024}));
    const read = fixtureDocumentReader(styles);
    const designs = new Set(cases.map(item => item.id));
    const writingLayouts = new Set(['section-form-property-enquiry-workbench', 'section-form-delivery-brief-desk',
        'section-form-handling-preface', 'section-form-service-case-folio']);
    for (const id of writingLayouts) assert.ok(designs.has(id), id);
    assert.ok(designs.size >= 11);
    assert.equal(cases.length, designs.size * 2);
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || undefined, args: ['--no-sandbox']});
    try {
        const page = await browser.newPage({javaScriptEnabled: false});
        await page.route('**/*', route => route.abort());
        const issues = [];
        let checked = 0;
        for (const item of cases) {
            for (const mode of ['preview', 'release']) {
                await page.setContent(read(item[mode]));
                const form = page.locator('#contact .contact-form');
                assert.equal(await form.locator('input[type=radio]').count(), item.phone ? 6 : 7);
                assert.equal(await form.locator('[name=phone]').count(), Number(item.phone));
                assert.equal(await form.locator('[name=choice_version]').count(), Number(mode === 'release'));
                const first = form.getByRole('radio', {name: 'Design', exact: true});
                assert.equal(await first.isDisabled(), mode === 'preview');
                if (mode === 'release') {
                    assert.equal(await first.evaluate(el => el.required), item.phone);
                    await first.check();
                    assert.equal(await form.evaluate(el => new FormData(el).get('choice_answer')), '0');
                    if (!item.phone) {
                        await form.getByRole('radio', {name: 'Skip this question'}).check();
                        assert.equal(await form.evaluate(el => new FormData(el).get('choice_answer')), '');
                    }
                }
                for (const [width, scale] of [[1200, 100], [768, 100], [320, 100], [320, 200]]) {
                    await page.setViewportSize({width, height: 800});
                    const errors = await form.evaluate((el, {zoom, checkWritingArea}) => {
                        document.documentElement.style.fontSize = zoom + '%';
                        const result = [];
                        if (document.documentElement.scrollWidth > innerWidth + 1) result.push('document overflow');
                        const rows = [...el.querySelectorAll(':scope > :is(label,fieldset,.small-note,button)')];
                        const answers = [...el.querySelectorAll('.contact-choice label')];
                        // A question puts the form back into normal flow. It must
                        // occupy the writing area, not a single name-input track.
                        if (checkWritingArea) {
                            const shell = el.closest('.contact-shell').getBoundingClientRect();
                            const form = el.getBoundingClientRect();
                            if (form.width < shell.width * .6 || Math.abs(form.right - shell.right) > 1) {
                                result.push('unused contact area ' + Math.round(form.width) + '/' + Math.round(shell.width));
                            }
                            for (let i = 1; i < rows.length; i++) {
                                if (rows[i].getBoundingClientRect().top + 1 < rows[i - 1].getBoundingClientRect().top) {
                                    result.push('out of reading order ' + i);
                                }
                            }
                        }
                        // Dark themes can override just the legend while the fieldset stays light.
                        function luminance(color) {
                            return color.match(/[\d.]+/g).slice(0, 3).reduce((sum, channel, index) => {
                                const c = channel / 255;
                                return sum + [.2126, .7152, .0722][index] * (c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4);
                            }, 0);
                        }
                        const surface = luminance(getComputedStyle(el.querySelector('.contact-choice')).backgroundColor);
                        for (const element of el.querySelectorAll('.contact-choice legend, .contact-choice legend span')) {
                            const ink = luminance(getComputedStyle(element).color);
                            const ratio = (Math.max(ink, surface) + .05) / (Math.min(ink, surface) + .05);
                            if (ratio < 4.5) result.push('low contrast ' + element.tagName);
                        }
                        for (const group of [rows, answers]) {
                            const boxes = group.map(control => control.getBoundingClientRect());
                            boxes.forEach((a, i) => {
                                if (a.left < -1 || a.right > innerWidth + 1 || !a.width || group[i].scrollWidth > a.width + 1) result.push('bounds ' + i);
                                if (group === answers && a.height < 44) result.push('small target ' + i);
                                for (const b of boxes.slice(i + 1)) {
                                    if (Math.min(a.right, b.right) - Math.max(a.left, b.left) > 1 &&
                                        Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top) > 1) result.push('overlap ' + i);
                                }
                            });
                        }
                        return result;
                    }, {zoom: scale, checkWritingArea: writingLayouts.has(item.id)});
                    if (errors.length) issues.push([item.id, item.phone, mode, width, scale, errors]);
                    checked++;
                }
            }
        }
        t.diagnostic(designs.size + ' contact layouts, ' + checked + ' renders, ' + issues.length + ' errors');
        assert.deepEqual(issues.slice(0, 10), []);
    } finally {
        await browser.close();
    }
});

async function openVisitorPage(t) {
    const {cases, styles} = JSON.parse(execFileSync('php', ['tests/Fixtures/BuilderContactQuestionBrowser.php'],
        {cwd: root, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024}));
    const read = fixtureDocumentReader(styles);
    const browser = await chromium.launch({executablePath: process.env.CHROMIUM_BIN || undefined});
    t.after(() => browser.close());
    const page = await browser.newPage({viewport: {width: 320, height: 820}, colorScheme: 'dark'});
    const script = readFileSync(new URL('../../public/assets/builder-form-attempt.js', import.meta.url));
    const requests = [];
    await page.route('**/*', async route => {
        const req = route.request();
        const url = new URL(req.url());
        if (req.method() === 'GET' && url.origin === new URL(origin).origin) {
            const doc = cases.find(item => '/' + item.id === url.pathname && !item.phone);
            if (doc) return route.fulfill({contentType: 'text/html; charset=utf-8', body: read(doc.release)});
        }
        if (req.method() === 'GET' && url.pathname === '/assets/builder-form-attempt.js') {
            return route.fulfill({contentType: 'application/javascript', body: script});
        }
        if (req.method() !== 'GET') requests.push(req.method());
        return route.abort();
    });
    const message = page.locator('textarea[name="message"]');
    return {page, message, requests};
}

test('Visitor message length respects replacements, warns before a partial paste and leaves retry identity intact', async t => {
    const {page, message, requests} = await openVisitorPage(t);
    await page.goto(origin + 'stacked');
    const limit = page.locator('.message-limit');
    const notice = page.locator('.contact-form [role=status]');
    const token = page.locator('[name=form_attempt]');
    const original = '界'.repeat(4997) + 'XYZ';
    const initial = await limit.innerText();
    assert.equal(await message.getAttribute('maxlength'), '5000');
    await message.fill(original);
    assert.equal(await limit.innerText(), '0 characters left');
    assert.match(await notice.innerText(), /Check the end/);
    await token.evaluate(el => { el.value = 'a'.repeat(32); });
    await message.evaluate(el => el.setSelectionRange(4997, 5000));

    // Only synthetic event data. The test needs no system clipboard access.
    const paste = value => message.evaluate((field, text) => {
        const event = new Event('paste', {bubbles: true, cancelable: true});
        Object.defineProperty(event, 'clipboardData', {value: {getData: type => type === 'text/plain' ? text : ''}});
        return field.dispatchEvent(event);
    }, value);
    assert.equal(await paste('🏡\r\nB'), false, 'emoji takes two units and line break takes one');
    assert.equal(await message.inputValue(), original);
    assert.equal(await token.inputValue(), 'a'.repeat(32));
    assert.deepEqual(await message.evaluate(el => [el.selectionStart, el.selectionEnd]), [4997, 5000]);
    assert.match(await notice.innerText(), /Paste too long.+unchanged/);
    assert.equal(await paste('A\r\nB'), true, 'three units fit the selection');
    await page.keyboard.insertText('A\nB');
    assert.ok((await message.inputValue()).endsWith('A\nB'));
    assert.equal(await token.inputValue(), '');
    assert.doesNotMatch(await notice.innerText(), /Paste too long/);
    await message.press('Backspace');
    assert.equal(await limit.innerText(), '1 character left');
    await page.keyboard.insertText('closing line');
    assert.equal((await message.inputValue()).length, 5000);
    assert.match(await notice.innerText(), /Check the end/);
    await message.evaluate(el => el.form.reset());
    await page.waitForFunction(text => document.querySelector('.message-limit').textContent === text, initial);
    assert.equal(await notice.textContent(), '');
    assert.equal(await message.inputValue(), '');
    assert.deepEqual(requests, []);
});

test('Visitor message length guidance fits the checked layout and leaves the author’s question readable', async t => {
    const {page, message, requests} = await openVisitorPage(t);
    for (const key of ['stacked', 'section-form-contact-letter', 'section-form-handling-preface', 'section-form-service-case-folio']) {
        await page.goto(origin + key);
        await message.focus();
        const accessible = await message.ariaSnapshot();
        const label = await message.getAttribute('aria-labelledby');
        const hint = await message.getAttribute('aria-describedby');
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        await message.fill('m'.repeat(5000));
        const notice = page.locator('.contact-form [role=status]');
        assert.match(await notice.innerText(), /Message limit reached/);
        assert.equal(await message.getAttribute('aria-labelledby'), label);
        assert.equal(await message.getAttribute('aria-describedby'), hint);
        assert.equal(await message.evaluate(field => field === document.activeElement), true);
        assert.ok(await notice.evaluate(el => el.getBoundingClientRect().left >= -1 &&
            el.getBoundingClientRect().right <= innerWidth + 1 && document.documentElement.scrollWidth <= innerWidth + 1), key);
        await message.fill('');
        assert.equal(await message.ariaSnapshot(), accessible);
    }
    assert.deepEqual(requests, []);
});
