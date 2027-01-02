import assert from 'node:assert/strict';
import {test} from 'node:test';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {snapshotUiAssets,localUiResponse} from './screenshot-local-assets.mjs';
const origin='https://email-catalog.example.test',root=fileURLToPath(new URL('../..',import.meta.url));
const assets=snapshotUiAssets(root),bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS),docs=new Map();
function documentFor(mode,query) {
 const key=mode+'?'+query;
 if(!docs.has(key)){
    const result=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./EmailCatalogGeometryFixture.php',import.meta.url)),mode,query],{cwd:root,encoding:'utf8'});
    assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');
    docs.set(key,JSON.parse(result.stdout));
 }
 return docs.get(key);
}
export function registerEmailCatalogParentCases(browserProvider) {
 test('email catalog keeps identical hosting names distinct without guessing a primary address',()=>{
    const {status,body}=documentFor('duplicate','website=41');
    assert.equal(status,200);
    assert.doesNotMatch(body,/first\.invalid|second\.invalid|private-domain\.invalid|alias\.invalid/);
    assert.match(body,/<option value="41" selected>\s*#41 · Harbor Workshop and Design \/ Studio\s*<\/option>/);
    assert.match(body,/<option value="11">\s*#11 · shop\.example\.invalid · Harbor Workshop and Design \/ Studio\s*<\/option>/);
    assert.match(body,/Initially selected: Harbor Workshop and Design \/ Studio\. Website #41\./);
 });
 for(const theme of ['light','dark'])for(const js of [true,false])
 test('email catalog keeps the current website readable at enlarged widths '+theme+' JavaScript '+js,{timeout:180000},async t=>{
 const browser=browserProvider();
 for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
  const page=await browser.newPage({viewport:{width,height:920},javaScriptEnabled:js,colorScheme:theme});t.after(()=>page.close());const unexpected=[];let mode;
  page.on('pageerror',e=>unexpected.push(e.message));
  await page.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url());
   if(req.method()!=='GET'){unexpected.push([req.method(),url.href]);return route.abort();}
   if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
   if(url.origin!==origin){unexpected.push(url.href);return route.abort();}
   if(url.pathname==='/catalog'){
    const {status,headers,body}=documentFor(mode,url.search.slice(1));assert.equal(status,200);return route.fulfill({status,headers:{'content-type':'text/html',...headers},body});
   }
   if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
   const asset=localUiResponse(assets,origin,url,req.resourceType());
   if(asset&&url.pathname==='/assets/app.css')return route.fulfill({...asset,body:Buffer.concat([asset.body,Buffer.from('\nhtml{font-size:'+scale*100+'%!important}')])});
   if(asset)return route.fulfill(asset);
   if(url.pathname==='/assets/catalog-inbox-estimate.js'&&req.resourceType()==='script')return route.fulfill({contentType:'text/javascript',body:readFileSync(root+'/public'+url.pathname)});
   unexpected.push(url.href);return route.abort();
  });
  for(const [m,query,selected] of [['multiple','', ''],['multiple','?website=11','11'],['multiple','?website=43',''],['multiple','?website=42',''],['single','','11'],['none','',''],['invalid-rate','?website=11','11']]){
   mode=m;await page.goto(origin+'/catalog'+query);await page.evaluate(theme=>document.documentElement.dataset.bsTheme=theme,theme);
   const card=page.locator('#plan-2'),select=card.getByLabel('Website hosting service',{exact:true}),quantity=card.getByLabel('Number of inboxes',{exact:true}),estimate=card.locator('[data-inbox-monthly-estimate]');
   assert.doesNotMatch(await page.content(),/PRIVATE_FOREIGN_HOSTING|Unavailable workshop|private-domain\.invalid|alias\.invalid/);
   const terms=await card.locator('ul').innerText();
   assert.match(terms,/1,024 MB per inbox/);
   assert.doesNotMatch(terms,/GB storage/);
   assert.equal(await select.inputValue(),selected);
   const expectedOptions=mode==='none'?['']:mode==='single'?['11']:selected?['41','11']:['','41','11'];
   assert.deepEqual(await select.locator('option').evaluateAll(options=>options.map(o=>o.value)),expectedOptions);
   if(mode==='multiple'){
     assert.deepEqual(await select.locator('option').evaluateAll(options=>options.filter(o=>o.value).map(o=>o.label)),
         ['#41 · Maple Studio North / Studio','#11 · shop.example.invalid · Harbor Workshop and Design / Studio']);
     const numbers=page.getByText('Check website numbers',{exact:true});
     await numbers.press('Enter');
     const directory=numbers.locator('..').getByRole('listitem');
     assert.equal(await directory.count(),2);
     assert.match(await directory.last().innerText(),/#11 · shop\.example\.invalid · Harbor Workshop/);
     assert.ok(await directory.last().evaluate(el=>el.scrollWidth<=el.clientWidth));
     await numbers.press('Enter');
   }
   const unavailable=['none','invalid-rate'].includes(mode);
   assert.equal(await select.isDisabled(),unavailable);
   if(unavailable){
    await card.getByText('Preview email setup',{exact:true}).press('Enter');
    assert.equal(await card.locator('details').evaluate(e=>e.open),true);
    assert.equal(await card.getByRole('button',{name:'Create order',exact:true}).isDisabled(),true);
    assert.equal(await estimate.count(),0);
   }else{
    assert.equal(await quantity.getAttribute('max'),'10');assert.equal(await quantity.inputValue(),'1');
    if(js)await card.getByText('Estimated monthly total: $4.17',{exact:true}).waitFor();
    else assert.equal(await estimate.isVisible(),false);
    await quantity.fill('7');
    if(js)assert.equal(await estimate.textContent(),'Estimated monthly total: $29.19');
    await quantity.fill('11');
    if(js)assert.equal(await estimate.textContent(),'');
    await quantity.fill('10');
    if(js)assert.equal(await estimate.textContent(),'Estimated monthly total: $41.70');
   }
   const inspect=async label=>{
    const data=await card.evaluate(root=>{
     const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
     while(node=walker.nextNode()){
      const p=node.parentElement,closed=p?.closest('details:not([open])');
      if(!p?.getClientRects().length||p.closest('[hidden],script,style,option,.visually-hidden')||(closed&&!p.closest('summary')))continue;
      for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
       const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
       const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
       const edge=(p.closest('h1,h2,h3,a,button,label,summary,form,.site-catalog-plan')||root).getBoundingClientRect();
       if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||r.left<0||r.right>innerWidth))words.push([m[0],p.tagName,Math.round(p.getBoundingClientRect().width),parseFloat(getComputedStyle(p).fontSize),Math.round(edge.width)]);
      }
     }
     const select=root.querySelector('select[name=parent_service_id]'),style=getComputedStyle(select),ctx=document.createElement('canvas').getContext('2d');
     ctx.font=style.font;const text=select.selectedOptions[0]?.textContent.trim().replace(/\s+/g,' ')||'';
     const available=select.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd);
     for(const el of root.querySelectorAll('button,a,summary,input:not([type=hidden]),select')){
      const r=el.getBoundingClientRect(),edge=root.getBoundingClientRect();if(r.width&&(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1))outside.push([el.textContent.trim()||el.id,Math.round(r.width),Math.round(edge.width)]);
     }
     const help=root.querySelector('.site-catalog-help')?.innerText.trim()??'';
     return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,select:select.value,text,available,measure:ctx.measureText(text).width,help,root:root.getBoundingClientRect().width};
    });
    assert.deepEqual(data.words,[]);assert.deepEqual(data.outside,[]);assert.equal(data.overflow,0);
    const readout=card.locator('[data-inbox-selected-parent]');
    if(!unavailable){
      const expected=js&&Boolean(data.select)&&data.measure>data.available;
      // Baseline must demonstrate the actual truncated native option, not
      // fail merely because the enhancement's markup is absent.
      assert.equal(await readout.isVisible(),expected,JSON.stringify({mode,query,label,width,scale,js,...data}));
      if(await readout.count()){
        assert.equal(await readout.getAttribute('aria-hidden'),'true');
        assert.equal(await select.getAttribute('aria-describedby'),'plan-2-help');
        if(js)assert.equal(await readout.locator('[data-inbox-selected-parent-text]').textContent(),data.select?data.text:'');
      }
      if(js&&label==='changed'&&query==='?website=11')assert.equal(data.help,'Choose the website that should use this email add-on.');
      if(label==='initial'&&selected==='11'&&!expected)assert.match(data.help,/Initially selected: Harbor Workshop and Design \/ Studio\./);
      if(label==='initial'&&selected==='11'&&expected)assert.doesNotMatch(data.help,/Initially selected/);
    }else assert.equal(await readout.count(),0);

   };
   await inspect('initial');
   if(!unavailable&&mode==='multiple'){
    await select.press(selected==='11'?'Home':'End');assert.equal(await select.inputValue(),selected==='11'?'41':'11');
    await inspect('changed');
    if(js&&width===320&&scale===2&&query==='?website=11'){
      await quantity.fill('1e1');
      await inspect('correction');
      assert.equal(await card.locator('[data-inbox-rule]').isVisible(),true);
      assert.equal(await quantity.evaluate(input=>input.validity.valid),false);
      assert.equal(await select.inputValue(),'41');
      await quantity.fill('10');
      assert.equal(await quantity.evaluate(input=>input.validity.valid),true);
      assert.equal(await select.inputValue(),'41');
      const readout=card.locator('[data-inbox-selected-parent]');
      await page.setViewportSize({width:1440,height:920});
      await page.evaluate(()=>document.documentElement.style.setProperty('font-size','100%','important'));
      await readout.waitFor({state:'hidden'});assert.equal(await select.inputValue(),'41');
      await page.setViewportSize({width:320,height:920});
      await page.evaluate(()=>document.documentElement.style.setProperty('font-size','200%','important'));
      await readout.waitFor({state:'visible'});assert.equal(await readout.locator('span').textContent(),'#41 · Maple Studio North / Studio');
      await page.goto(origin+'/catalog?category=websites');
      await page.goBack({waitUntil:'load'});await page.waitForURL(origin+'/catalog?website=11');
      assert.equal(await select.inputValue(),'41');
      assert.equal(await quantity.inputValue(),'10');
      await readout.waitFor({state:'visible'});assert.equal(await readout.locator('span').textContent(),'#41 · Maple Studio North / Studio');
      assert.equal(await estimate.textContent(),'Estimated monthly total: $41.70');
    }
   }
  }assert.deepEqual(unexpected,[]);await page.close();
 }
});
}
