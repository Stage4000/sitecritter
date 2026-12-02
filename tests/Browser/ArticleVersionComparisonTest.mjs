import assert from 'node:assert/strict';
import {test,before,after} from 'node:test';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const css=readFileSync(process.env.FORMS_BOOTSTRAP_CSS,'utf8');
const fixture=fileURLToPath(new URL('./article-version-comparison-fixture.php',import.meta.url));
let browser;
before(async()=>browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'}));
after(async()=>browser?.close());
const render=(version='1',identity='owner')=>JSON.parse(execFileSync(process.env.PHP_BINARY||'php',[fixture,version,identity],{encoding:'utf8'}));
for(const width of [390,1280])test('review changed saved fields before restore without JavaScript at '+width+'px',async t=>{
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false});t.after(()=>context.close());const page=await context.newPage();
    const result=render();assert.equal(result.status,200);assert.equal(result.stored_revision,2);
    await page.setContent('<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>'+css+'</style></head><body>'+result.html+'</body></html>');
    const summary=page.getByText('Compare with current saved draft',{exact:true});
    assert.ok((await summary.boundingBox()).height>=44);
    await page.keyboard.press('Tab');await summary.focus();await summary.press('Enter');
    const disclosure=summary.locator('..');assert.equal(await disclosure.evaluate(el=>el.open),true);
    const title=disclosure.getByRole('region',{name:'Title',exact:true});
    assert.match(await title.innerText(),/Old <script>title<\/script>.*Current saved title/s);
    assert.equal(await title.locator('script').count(),0);
    const summaryField=disclosure.getByRole('region',{name:'Summary',exact:true});
    assert.match(await summaryField.innerText(),/No text saved.*Current summary/s);
    assert.match(await disclosure.getByRole('region',{name:'Topic',exact:true}).innerText(),/Old topic.*0/s);
    assert.match(await disclosure.innerText(),/Unsaved editor changes are not included/);
    assert.equal(await disclosure.locator('form,input,button').count(),0);
    assert.equal(await page.getByRole('checkbox',{name:'Yes, use this saved version as my new draft.',exact:true}).isChecked(),false);
    assert.equal(await page.locator('input[name=current_revision]').inputValue(),'2');
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
});
test('current saved version comparison has no differences and offers no restore action',async t=>{
    const context=await browser.newContext({javaScriptEnabled:false});t.after(()=>context.close());const page=await context.newPage();const result=render('2');assert.equal(result.status,200);await page.setContent(result.html);
    const summary=page.getByText('Compare with current saved draft',{exact:true});await summary.press('Enter');
    await page.getByText('No saved field differences were found.',{exact:true}).waitFor();
    assert.equal(await page.getByRole('button',{name:'Restore as a new draft',exact:true}).count(),0);
});
test('saved comparison rejects absent and foreign revisions without exposing content',()=>{
    for(const [version,identity] of [['99','owner'],['1','foreign']]){const result=render(version,identity);assert.equal(result.status,404);assert.equal(result.stored_revision,2);assert.doesNotMatch(result.html,/Old line|Current saved body/);}
});
