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
