import assert from 'node:assert/strict';
import {test} from 'node:test';
import {spawnSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {snapshotUiAssets,localUiResponse} from './screenshot-local-assets.mjs';
const origin='https://saved-dns.example.test',root=fileURLToPath(new URL('../..',import.meta.url));
const assets=snapshotUiAssets(root),bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS),docs=new Map();
const zone='harbor-workshop-and-design.example.invalid';
function documentFor(mode,query) {
 const key=mode+'?'+query;
 if(!docs.has(key)){
    const result=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./SavedDnsReviewGeometryFixture.php',import.meta.url)),mode,query],{cwd:root,encoding:'utf8'});
    assert.equal(result.status,0,result.stderr);assert.equal(result.stderr,'');
    docs.set(key,JSON.parse(result.stdout));
 }
 return docs.get(key);
}
export function registerSavedDnsReviewCases(browserProvider) {
 for(const theme of ['light','dark'])for(const js of [true,false])
 test('saved DNS review fits enlarged text and retains the applied zone '+theme+' JavaScript '+js,{timeout:180000},async t=>{
 const browser=browserProvider();
 // Inspect the actual synthetic response bytes in memory; never download a
 // file through the browser or contact the DNS provider.
 const query='download_dns=1&dns_type=TXT&dns_zone='+zone+'&dns_host=selector';
 const csv=documentFor('owner',query),json=documentFor('owner',query+'&dns_format=json');
 assert.equal(csv.status,200);assert.equal(json.status,200);
 assert.equal(csv.headers['Cache-Control'],'private, no-store');assert.equal(json.headers['Cache-Control'],'private, no-store');
 assert.equal(csv.headers['Content-Disposition'],'attachment; filename="sitecritter-saved-dns-records.csv"');
 assert.equal(json.headers['Content-Disposition'],'attachment; filename="sitecritter-saved-dns-records.json"');
 assert.equal(csv.body,'Zone,Type,Host,Value,"TTL seconds",Priority\r\n'+zone+',TXT,selector._domainkey,"v=DKIM1; p=SYNTHETIC_PUBLIC_RECORD",3600,\r\n');
 assert.deepEqual(JSON.parse(json.body),{source:'SiteCritter saved DNS records',verified_live:false,service_id:11,filter:{type:'TXT',host:'selector',zone},records:[{zone_name:zone,type:'TXT',host:'selector._domainkey',value:'v=DKIM1; p=SYNTHETIC_PUBLIC_RECORD',ttl:3600,priority:null}]});
 const foreign=documentFor('foreign','download_dns=1'),invalid=documentFor('owner','download_dns=1&dns_zone=foreign.example.invalid');
 assert.equal(foreign.status,404);assert.equal(invalid.status,422);
 for(const failure of [foreign,invalid]){assert.equal(failure.headers['Content-Disposition'],undefined);assert.doesNotMatch(failure.body,/SYNTHETIC_PUBLIC_RECORD|PRIVATE_FOREIGN_RECORD/);}
 assert.equal(documentFor('foreign','').status,302);
 for(const [width,scale] of [[320,2],[390,2],[768,2],[1024,2],[320,1],[390,1],[1440,1]]){
  const page=await browser.newPage({viewport:{width,height:920},javaScriptEnabled:js,colorScheme:theme});t.after(()=>page.close());const unexpected=[];let mode;
  page.on('pageerror',e=>unexpected.push(e.message));
  await page.route('**/*',async route=>{
   const req=route.request(),url=new URL(req.url());
   if(req.method()!=='GET'){unexpected.push([req.method(),url.href]);return route.abort();}
   if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
   if(url.origin!==origin){unexpected.push(url.href);return route.abort();}
   if(url.pathname==='/services/11'&&!url.searchParams.has('download_dns')){
    const {status,headers,body}=documentFor(mode,url.search.slice(1));assert.equal(status,200);return route.fulfill({status,headers:{'content-type':'text/html',...headers},body});
   }
   if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
   const asset=localUiResponse(assets,origin,url,req.resourceType());
   if(asset&&url.pathname==='/assets/app.css')return route.fulfill({...asset,body:Buffer.concat([asset.body,Buffer.from('\nhtml{font-size:'+scale*100+'%!important}')])});
   if(asset)return route.fulfill(asset);
   unexpected.push(url.href);return route.abort();
  });
  for(const [m,q,count] of [['owner','',5],['owner','?dns_type=TXT&dns_zone='+zone+'&dns_host=selector',1],['owner','?dns_type=TXT&dns_zone='+zone+'&dns_host=missing',0],['owner','?dns_zone=foreign.example.invalid',0],['empty','',0]]){
   mode=m;await page.goto(origin+'/services/11'+q);await page.evaluate(theme=>document.documentElement.dataset.bsTheme=theme,theme);
   assert.doesNotMatch(await page.content(),/PRIVATE_FOREIGN_RECORD|foreign\.example\.invalid(?=[^<]*<\/(?:option|dd)>)/);
   const section=page.locator('#dns-records'),details=section.locator('xpath=..');
   const summary=details.locator(':scope > summary');
   if(!await details.evaluate(e=>e.open))await summary.press('Enter');
   assert.equal(await details.evaluate(e=>e.open),true);
   const help=section.getByText('What DNS settings do',{exact:true});
   await help.press('Enter');assert.equal(await help.evaluate(e=>e.parentElement.open&&e===document.activeElement),true);
   const rows=section.locator('[data-dns-copy-list] li');assert.equal(await rows.count(),count);
   const csv=section.getByRole('link',{name:'Download shown DNS records (.csv)',exact:true}),json=section.getByRole('link',{name:'Download shown DNS records (.json)',exact:true});
   assert.equal(await csv.count(),count?1:0);assert.equal(await json.count(),count?1:0);
   if(count){
    const expected=count===5?'/services/11?download_dns=1':'/services/11?download_dns=1&dns_type=TXT&dns_host=selector&dns_zone='+zone;
    assert.equal(await csv.getAttribute('href'),expected);assert.equal(await json.getAttribute('href'),expected+'&dns_format=json');
    assert.match(await section.innerText(),/not a live-zone backup or an import file/);
    assert.equal(await section.locator('[data-dns-copy]:visible').count(),js?count*2:0);
   }
   if(count===1)assert.match(await rows.first().innerText(),/SYNTHETIC_PUBLIC_RECORD/);
   if(q.includes('missing'))assert.equal(await section.getByRole('link',{name:'Clear host search'}).getAttribute('href'),'/services/11?dns_type=TXT&dns_zone='+zone+'#dns-records');
   const data=await section.evaluate(root=>{
    const words=[],outside=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    while(node=walker.nextNode()){
     const p=node.parentElement,closed=p?.closest('details:not([open])');
     if(!p?.getClientRects().length||p.closest('[hidden],script,style,option,code,.visually-hidden')||(closed&&!p.closest('summary')))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const token=node.textContent.slice(0,m.index).match(/\S*$/)[0]+node.textContent.slice(m.index).match(/^\S*/)[0];
      if(/[.@\/_]/.test(token))continue;
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);
      const edge=(p.closest('a,button,label,summary,.alert,li,form,.card-body')||root).getBoundingClientRect();
      if(new Set(rects.map(r=>Math.round(r.y))).size>1||rects.some(r=>r.left<edge.left-1||r.right>edge.right+1||r.left<0||r.right>innerWidth))words.push([m[0],p.tagName,Math.round(p.getBoundingClientRect().width),parseFloat(getComputedStyle(p).fontSize),Math.round(edge.width)]);
     }
    }
    for(const el of root.querySelectorAll('button,a,summary,input:not([type=hidden]),select')){
     const r=el.getBoundingClientRect(),edge=root.getBoundingClientRect();
     if(r.width&&(r.left<edge.left-1||r.right>edge.right+1||r.right>innerWidth+1))outside.push([el.textContent.trim()||el.id,Math.round(r.width),Math.round(edge.width)]);
    }
    const selects=[...root.querySelectorAll('select')].map(el=>{
      const style=getComputedStyle(el),ctx=document.createElement('canvas').getContext('2d');ctx.font=style.font;
      const label=el.selectedOptions[0]?.text.trim()??'';
      return {id:el.id,value:el.value,label,available:el.clientWidth-parseFloat(style.paddingInlineStart)-parseFloat(style.paddingInlineEnd),measure:ctx.measureText(label).width};
    });
    return {words,outside,selects,overflow:document.documentElement.scrollWidth-innerWidth,root:root.getBoundingClientRect().width};
   });
   assert.deepEqual(data.words,[],JSON.stringify({mode,q,count,theme,js,width,scale,root:data.root}));
   assert.deepEqual(data.outside,[]);assert.equal(data.overflow,0);
   if(q.includes('dns_type=TXT')) {
    const type=data.selects.find(item=>item.id==='saved-dns-type');
    assert.ok(type.available>=type.measure);
   }
   if(scale===1||width===768)assert.equal(await details.evaluate(el=>parseFloat(getComputedStyle(el).paddingInlineStart)),20*scale);
   const applied=section.getByText('Applied zone: '+zone,{exact:true});
   assert.equal(await applied.count(),q.includes('dns_zone='+zone)?1:0);
   if(q.includes('selector')&&width===320&&scale===2){
    const selection=section.getByLabel('DNS zone',{exact:true});
    await selection.press('End');assert.equal(await selection.inputValue(),'maple.example.invalid');
    assert.equal(await applied.isVisible(),true);
    const submit=section.getByRole('button',{name:'Filter records',exact:true});await submit.focus();
    await Promise.all([page.waitForURL(origin+'/services/11?dns_type=TXT&dns_host=selector&dns_zone=maple.example.invalid#dns-records'),page.keyboard.press('Enter')]);
    await page.waitForLoadState('load');await page.locator('#dns-records:focus').waitFor();
    assert.equal(await section.getByText('Applied zone: maple.example.invalid',{exact:true}).isVisible(),true);
    assert.match(await section.locator('[data-dns-copy-list] li').innerText(),/SECOND_SYNTHETIC_RECORD/);
   }
   if(q.includes('missing')&&width===320&&scale===2){
    const clear=section.getByRole('link',{name:'Clear host search'});
    await clear.focus();await Promise.all([page.waitForURL(origin+'/services/11?dns_type=TXT&dns_zone='+zone+'#dns-records'),page.keyboard.press('Enter')]);
    await page.locator('#dns-records:focus').waitFor();assert.equal(await section.locator('[data-dns-copy-list] li').count(),1);
   }
  }assert.deepEqual(unexpected,[]);await page.close();
 }
});
}
