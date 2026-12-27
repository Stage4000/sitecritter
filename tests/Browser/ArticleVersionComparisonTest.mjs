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
for(const width of [320,390,1280])test('review changed saved fields before restore without JavaScript at '+width+'px',async t=>{
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false});t.after(()=>context.close());const page=await context.newPage();
    const result=render();assert.equal(result.status,200);assert.equal(result.stored_revision,2);
    await page.setContent('<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>'+css+'</style></head><body>'+result.html+'</body></html>');
    const summary=page.getByText('Compare with current saved draft',{exact:true});
    assert.ok((await summary.boundingBox()).height>=44);
    await page.keyboard.press('Tab');await summary.focus();await summary.press('Enter');
    const disclosure=summary.locator('..');assert.equal(await disclosure.evaluate(el=>el.open),true);
    const index=disclosure.getByRole('navigation',{name:'Changed saved fields'});
    assert.equal(await index.count(),1);
    assert.match(await index.innerText(),/5 saved fields differ/);
    const links=index.getByRole('link');
    assert.deepEqual(await links.allTextContents(),['Title','Article text','Summary','Topic','Web address']);
    assert.equal(await page.getByText('Article #1', {exact:true}).count(),1);
    const topicJump=index.getByRole('link',{name:'Topic',exact:true});
    assert.ok((await topicJump.boundingBox()).height>=44);
    await topicJump.press('Enter');
    const topic=disclosure.getByRole('region',{name:'Topic',exact:true});
    await topic.and(page.locator(':focus')).waitFor({state:'visible',timeout:1500});
    const back=topic.getByRole('link',{name:'Back to changed fields'});
    assert.ok((await back.boundingBox()).height>=44);
    await back.press('Enter');
    await index.locator(':focus').waitFor({state:'visible',timeout:1500});
    const title=disclosure.getByRole('region',{name:'Title',exact:true});
    assert.match(await title.innerText(),/Old <script>title<\/script>.*Current saved title/s);
    assert.equal(await title.locator('script').count(),0);
    const summaryField=disclosure.getByRole('region',{name:'Summary',exact:true});
    assert.match(await summaryField.innerText(),/No text saved.*Current summary/s);
    assert.match(await disclosure.getByRole('region',{name:'Topic',exact:true}).innerText(),/Old topic.*0/s);
    assert.match(await disclosure.innerText(),/Unsaved editor changes are not included/);
    assert.equal(await disclosure.locator('form,input,button').count(),0);
    assert.equal(await page.locator('input[name=confirm_restore]').isChecked(),false);
    const columns=await title.locator('.article-version-values').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length);
    assert.equal(columns,width>=1280?2:1);
    await page.evaluate(()=>document.documentElement.style.fontSize='200%');
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    assert.equal(await page.getByRole('checkbox',{name:'Yes, use this saved version as my new draft.',exact:true}).isChecked(),false);
    assert.equal(await page.locator('input[name=current_revision]').inputValue(),'2');
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
});
test('current saved version comparison has no differences and offers no restore action',async t=>{
    const context=await browser.newContext({javaScriptEnabled:false});t.after(()=>context.close());const page=await context.newPage();const result=render('2');assert.equal(result.status,200);await page.setContent(result.html);
    const summary=page.getByText('Compare with current saved draft',{exact:true});await summary.press('Enter');
    await page.getByText('No saved field differences were found.',{exact:true}).waitFor();
    assert.equal(await page.getByRole('navigation',{name:'Changed saved fields'}).count(),0);
    assert.equal(await page.getByRole('button',{name:'Restore as a new draft',exact:true}).count(),0);
});
test('saved comparison rejects absent and foreign revisions without exposing content',()=>{
    for(const [version,identity] of [['99','owner'],['1','foreign']]){const result=render(version,identity);assert.equal(result.status,404);assert.equal(result.stored_revision,2);assert.doesNotMatch(result.html,/Old line|Current saved body/);}
});

for(const theme of ['light','dark'])test('private saved version comparison reflows by actual width '+theme,async t=>{
    const context=await browser.newContext({viewport:{width:320,height:950},javaScriptEnabled:false,colorScheme:theme});
    t.after(()=>context.close());
    const origin='https://comparison-geometry.example.test';
    const path='/services/10/articles/1/versions/1';
    const result=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',[fixture,'1','owner','full-layout'],{encoding:'utf8'}));
    assert.equal(result.status,200);assert.equal(result.stored_revision,2);
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(request.method(),'GET');
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({body:css,contentType:'text/css'});
        assert.equal(url.origin,origin);
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname.startsWith('/assets/'))return route.fulfill({body:readFileSync(new URL('../../public'+url.pathname,import.meta.url)),contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'application/javascript':'image/webp'});
        assert.equal(url.pathname,path);return route.fulfill({status:result.status,contentType:'text/html',body:result.html});
    });
    const page=await context.newPage();await page.goto(origin+path);
    const summary=page.getByText('Compare with current saved draft',{exact:true});await summary.press('Enter');
    const comparison=summary.locator('..');
    assert.equal(await comparison.evaluate(el=>el.open),true);
    const index=comparison.getByRole('navigation',{name:'Changed saved fields'});
    assert.deepEqual(await index.getByRole('link').allTextContents(),['Title','Article text','Summary','Topic','Web address']);
    const sizes=[[320,100,1,246],[390,100,1,316],[768,100,2,694],[1440,100,2,902],[320,200,1,null],[390,200,1,244],[768,200,2,622],[1024,200,1,null],[1440,200,2,766]];
    for(const [width,scale,columns,originalWidth] of sizes){
        await page.setViewportSize({width,height:950});
        await page.evaluate(scale=>{document.documentElement.style.fontSize=scale+'%'},scale);
        const geometry=await comparison.evaluate(root=>{
            const fragments=[];const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
            while(walker.nextNode()){
                const node=walker.currentNode,el=node.parentElement;
                if(!el.checkVisibility()||el.closest('script,style,.visually-hidden'))continue;
                for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                    // Escaped markup, long unbroken authored identifiers and URLs may wrap.
                    const token=node.textContent.slice(0,match.index).match(/\S*$/)[0]+match[0]+node.textContent.slice(match.index+match[0].length).match(/^\S*/)[0];
                    if(match[0].length>35||/[<>]/.test(token))continue;
                    const range=document.createRange();range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                    const boxes=[...range.getClientRects()].filter(box=>box.width>0&&box.height>0);
                    if(new Set(boxes.map(box=>Math.round(box.y))).size>1)fragments.push(match[0]);
                }
            }
            const values=root.querySelector('.article-version-values');
            const field=root.querySelector('.article-version-field');
            return {fragments,columns:getComputedStyle(values).gridTemplateColumns.split(' ').length,
                width:values.getBoundingClientRect().width,font:getComputedStyle(values.querySelector('dt')).fontSize,
                padding:getComputedStyle(field).paddingInlineStart,over:document.documentElement.scrollWidth>innerWidth};
        });
        assert.deepEqual(geometry.fragments,[],'Ordinary words must remain intact: '+JSON.stringify({width,scale,geometry}));
        assert.equal(geometry.columns,columns);
        assert.equal(geometry.font,scale===200?'32px':'16px');
        assert.equal(geometry.over,false);
        if(originalWidth!==null)assert.ok(Math.abs(geometry.width-originalWidth)<1.5,'Unconstrained geometry unchanged');
        if(scale===100||width>=390)assert.equal(geometry.padding,scale===200?'32px':'16px');
    }
    const title=comparison.getByRole('region',{name:'Title',exact:true});
    assert.match(await title.innerText(),/Old <script>title<\/script>.*Current saved title/s);
    assert.equal(await title.locator('script').count(),0);
    assert.match(await comparison.getByRole('region',{name:'Summary',exact:true}).innerText(),/No text saved.*Current summary/s);
    assert.match(await comparison.getByRole('region',{name:'Topic',exact:true}).innerText(),/Old topic.*0/s);
    assert.match(await comparison.innerText(),/Unsaved editor changes are not included/);
    await page.setViewportSize({width:1024,height:950});await page.evaluate(()=>{document.documentElement.style.fontSize='200%'});
    await index.getByRole('link',{name:'Topic',exact:true}).press('Enter');
    const topic=comparison.getByRole('region',{name:'Topic',exact:true});
    await topic.and(page.locator(':focus')).waitFor({state:'visible'});
    await topic.getByRole('link',{name:'Back to changed fields',exact:true}).press('Enter');
    await index.locator(':focus').waitFor({state:'visible'});
    assert.equal(await page.getByRole('checkbox',{name:'Yes, use this saved version as my new draft.',exact:true}).isChecked(),false);
    assert.equal(await page.locator('input[name=current_revision]').inputValue(),'2');
    assert.equal(await comparison.locator('form,input,button').count(),0);
});
