import assert from 'node:assert/strict';
import {test} from 'node:test';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {snapshotUiAssets,localUiResponse} from './screenshot-local-assets.mjs';
const origin='https://mailbox-action.example.test',root=fileURLToPath(new URL('../..',import.meta.url));
const assets=snapshotUiAssets(root),bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS),docs=new Map();
function documentFor(mode, query) {
 const key=mode+'?'+query;
 if(!docs.has(key)){
    const result=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./MailboxActionGeometryFixture.php',import.meta.url)),mode,query],{cwd:root,encoding:'utf8'});
    assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');
    docs.set(key,JSON.parse(result.stdout));
 }
 return docs.get(key);
}
export function registerMailboxActionCases(browserProvider) {
 for(const theme of ['light','dark']) test('expanded saved mailbox actions keep complete words at enlarged widths '+theme,{timeout:180000},async t=>{
 const browser=browserProvider();
 const foreign=documentFor('foreign','');
 assert.equal(foreign.status,302);
 assert.equal(foreign.headers.Location,'/dashboard');
 assert.doesNotMatch(foreign.body,/mailbox-address-31|private@foreign/);
 for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
  const page=await browser.newPage({viewport:{width,height:920},javaScriptEnabled:false,colorScheme:theme});t.after(()=>page.close());const unexpected=[];let mode;
  await page.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url());
   if(req.method()!=='GET'){unexpected.push([req.method(),url.href]);return route.abort();}
   if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
   if(url.origin!==origin){unexpected.push(url.href);return route.abort();}
   if(url.pathname==='/services/11'){
    const {status,headers,body}=documentFor(mode,url.search.slice(1));assert.equal(status,200);
    return route.fulfill({status,headers:{'content-type':'text/html',...headers},body});
   }
   if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
   const asset=localUiResponse(assets,origin,url,req.resourceType());
   if(asset&&url.pathname==='/assets/app.css')return route.fulfill({...asset,body:Buffer.concat([asset.body,Buffer.from('\nhtml{font-size:'+scale*100+'%!important}')])});
   if(asset)return route.fulfill(asset);
   unexpected.push(url.href);return route.abort();
  });
  for(const [m,query] of [['owner',''],['held',''],['fixed',''],['available',''],['owner','?mailbox_reference=31&mailbox_search=office']]){
   mode=m;await page.goto(origin+'/services/11'+query);await page.evaluate(theme=>document.documentElement.dataset.bsTheme=theme,theme);
   assert.doesNotMatch(await page.content(),/PRIVATE_|private@foreign/);
   const terms=page.locator('.site-service-summary');
   const storage=await terms.locator('dd').nth(2).innerText();
   assert.equal(storage,mode==='fixed'?'1,024 MB per inbox':'10 GB');
   const breaks=await terms.evaluate(root=>{
    const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT),split=[];
    let node;
    while(node=walker.nextNode())for(const match of node.textContent.matchAll(/[\w,]+/g)){
     const range=document.createRange();
     range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
     if(new Set([...range.getClientRects()].filter(r=>r.width).map(r=>Math.round(r.top))).size>1)split.push(match[0]);
    }
    return split;
   });
   assert.deepEqual(breaks,[]);
   const cards=page.locator('.site-mailbox');
   assert.equal(await cards.count(),query?1:4);
   for(const card of await cards.all()){
    const id=Number((await card.locator('h3').getAttribute('id')).split('-').at(-1));
    const address=await card.locator('h3').textContent();
    for(const summary of await card.locator('.site-mailbox-action > summary').all()){
     await summary.press('Enter');assert.equal(await summary.evaluate(e=>e.parentElement.open&&e===document.activeElement),true);
    }
    const password=card.getByLabel('New password',{exact:true});
    assert.equal(await password.inputValue(),'');assert.equal(await password.getAttribute('autocomplete'),'new-password');
    assert.equal(await password.getAttribute('required'),'');
    assert.equal(await password.getAttribute('aria-describedby'), 'mailbox-address-'+id+' mailbox-password-hint-'+id);
    const data=await card.locator('.site-mailbox-tools').evaluate(root=>{
     const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
     while(node=walker.nextNode()){
      const p=node.parentElement;if(!p?.getClientRects().length||p.closest('[hidden],script,style,option,.visually-hidden'))continue;
      for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
       const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
       const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
       const edge=(p.closest('a,button,label,summary,form,details,.border.rounded')||root).getBoundingClientRect();
       if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||r.left<0||r.right>innerWidth))words.push([m[0],p.tagName,Math.round(p.getBoundingClientRect().width),parseFloat(getComputedStyle(p).fontSize),Math.round(edge.width)]);
      }
     }
     for(const el of root.querySelectorAll('button,a,summary,input:not([type=hidden]),textarea')){
      const r=el.getBoundingClientRect(),edge=root.getBoundingClientRect();
      if(r.width&&(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1))outside.push([el.textContent.trim()||el.id,Math.round(r.width),Math.round(edge.width)]);
     }
     return {words,outside,overflow:document.documentElement.scrollWidth-innerWidth,root:root.getBoundingClientRect().width};
    });
    assert.deepEqual(data.words,[],JSON.stringify({mode,query,id,theme,width,scale,root:data.root}));
    assert.deepEqual(data.outside,[]);assert.equal(data.overflow,0);
    const change=card.getByRole('button',{name:'Update password for '+address,exact:true});
    assert.equal(await change.evaluate(e=>e.form.getAttribute('action')),'/services/11/mailboxes/'+id+'/password');
    const save=card.getByRole('button',{name:'Save automatic reply for '+address,exact:true});
    assert.equal(await save.evaluate(e=>e.form.getAttribute('action')),'/services/11/mailboxes/'+id+'/responder');
    assert.equal(await card.locator('summary').filter({hasText:'Automatic reply'}).getAttribute('aria-label'),'Automatic reply for '+address);
    const enable=card.getByRole('checkbox',{name:'Enable automatic reply',exact:true});
    assert.equal(await enable.isChecked(),id===31);assert.equal(await enable.getAttribute('name'),'responder_enabled');
    assert.equal(await card.getByRole('textbox',{name:'Reply subject'}).inputValue(),id===31?'On leave':'');
    assert.equal(await card.getByRole('textbox',{name:'Reply message'}).inputValue(),id===31?'Returning Monday.':'');
    const status=card.locator('form[action$="/status"]');
    assert.equal(await status.count(),id===33||(mode==='held'&&id===32)?0:1);
    if(await status.count()){
      assert.equal(await status.getAttribute('action'),'/services/11/mailboxes/'+id+'/status');
      assert.equal(await status.locator('[name=status]').inputValue(),id===32?'active':'suspended');
    }
    for(const action of await card.locator('.site-mailbox-tools button').all()){
      assert.equal(await action.evaluate(e=>e.form.method),'post');
      assert.ok((await action.boundingBox()).height>=44);
    }
    if(scale===1||width===768){
      // WebKit serializes 0.85rem at 200% as 27.200001px. Compare the
      // exact browser values against an independent 0.85rem reference.
      const padding=await card.locator('.site-mailbox-action > summary').first().evaluate(el=>{
       const reference=document.createElement('span');
       reference.style.paddingInlineStart='0.85rem';
       document.body.append(reference);
       try {
        return {actual:getComputedStyle(el).paddingInlineStart,expected:getComputedStyle(reference).paddingInlineStart,
         font:parseFloat(getComputedStyle(document.documentElement).fontSize)};
       } finally { reference.remove(); }
      });
      assert.equal(padding.font,16*scale);
      assert.equal(padding.actual,padding.expected);
      assert.equal(await card.locator('.site-mailbox-action > form').first().evaluate(e=>parseFloat(getComputedStyle(e).paddingInlineStart)),16*scale);
    }
    if(query)assert.equal(await page.getByRole('link',{name:'Back to filtered mailboxes',exact:true}).getAttribute('href'),'/services/11?mailbox_search=office#saved-mailboxes');
   }
  }assert.deepEqual(unexpected,[]);await page.close();
 }
});
}
