import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {fixtureDocumentReader} from './builder-fixture-documents.mjs';

export function registerPrincipleReflowTests(chromium) {
 test('principle blocks retain complete editable statements for one to six entries and enlarged text',async t=>{
  const root=fileURLToPath(new URL('../../',import.meta.url));
  const php=String.raw`
  require 'tests/bootstrap.php';require 'tests/Support/BuilderSectionLibraryFixture.php';require 'tests/Support/BuilderFixtureDocuments.php';
  $fixture=new Tests\Support\BuilderSectionLibraryFixture();$documents=new Tests\Support\BuilderFixtureDocuments();
  try{
   $ids=['section-testimonials-open-principle-posters','section-testimonials-principle-reference-plates','section-testimonials-principle-headwords','section-testimonials-principle-image-folios','section-testimonials-principle-cut-in-spreads'];
   $requested=array_filter(explode(',',getenv('BUILDER_AUTHORED_IDS')?:''));if($requested!==[])$ids=array_values(array_intersect($ids,$requested));$rows=[];
   foreach(App\Services\BuilderAuthoredCatalog::snapshot() as $design){
    if(!in_array($design['id'],$ids,true))continue;
    foreach([1,3,6] as $count)foreach([false,true] as $long)foreach([false,true] as $media){
     $block=$design['content'];$seed=$block['quotes'];$block['quotes']=[];
     if($long)$block['heading']='Principles for a considered and collaborative creative project';
     for($i=0;$i<$count;$i++){
      $quote=$seed[$i%count($seed)];
      if($long){$quote['quote']=str_repeat('We keep a considered question beside the work so every decision has a clear purpose. ',4);$quote['name']='Clarity for the next conversation';$quote['role']='Original studio working principle';}
      $quote['image_url']=$media?'/assets/builder-demos/studio-detail.webp':'';$quote['image_alt']=$media?'Illustrated desk with fabric swatches, a notebook, color samples and a brass lamp.':'';
      $block['quotes'][]=$quote;
     }
     $block=App\Services\BuilderBlockStack::parse(json_encode([$block],JSON_THROW_ON_ERROR),[],'https://platform.example.test')[0];
     $rows[]=['id'=>$design['id'],'count'=>$count,'long'=>$long,'media'=>$media,'content'=>$block,'document'=>$documents->capture($fixture->app->builder()->sectionPreviewHtml(1,10,$block))];
    }
   }
   if(count($rows)!==count($ids)*12)throw new RuntimeException('Missing real principle variation');
   echo json_encode(['rows'=>$rows,'styles'=>$documents->styles()],JSON_THROW_ON_ERROR);
  }finally{$fixture->close();}
  `;
  const data=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8',maxBuffer:16*1024*1024}));
  if(data.rows.length===0){t.skip('No principle designs in the focused selection');return;}
  const readDocument=fixtureDocumentReader(data.styles);
  const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});t.after(()=>browser.close());
  const page=await browser.newPage();let cases=0;
  await page.route('**/*',route=>{
   const path=new URL(route.request().url()).pathname;
   if(path==='/assets/builder-demos/studio-detail.webp')return route.fulfill({contentType:'image/webp',body:readFileSync(resolve(root,'public','.'+path))});
   return route.abort();
  });
  const normalize=value=>value.replace(/\s+/gu,' ').trim();
  for(const row of data.rows)for(const width of [320,768,1200])for(const scale of [1,2]){
   const label=[row.id,row.count,row.long,row.media,width,scale].join('/');
   await page.setViewportSize({width,height:900});await page.setContent(readDocument(row.document));await page.addStyleTag({content:`html{font-size:${scale*16}px}`});
   if(row.media)await page.locator('.builder-entry-image').evaluateAll(async images=>{for(const image of images){image.loading='eager';await image.decode();}});
   const block=page.locator('[data-layout="'+row.id+'"]');const entries=block.locator('figure.builder-entry');assert.equal(await entries.count(),row.count,label);
   assert.equal(normalize(await block.locator('h2').textContent()),normalize(row.content.heading),label);
   for(const [i,quote] of row.content.quotes.entries()){
    assert.equal(normalize(await entries.nth(i).locator('blockquote').textContent()),normalize(quote.quote),label);
    assert.equal(normalize(await entries.nth(i).locator('figcaption strong').textContent()),normalize(quote.name),label);
    assert.equal(normalize(await entries.nth(i).locator('figcaption span').textContent()),normalize(quote.role),label);
   }
   assert.equal(await block.locator('img').count(),row.media?row.count:0,label);
   const geometry=await block.evaluate(element=>{
    const fractures=[];
    for(const node of element.querySelectorAll('h2,blockquote p,figcaption strong,figcaption span')){
     const walker=document.createTreeWalker(node,NodeFilter.SHOW_TEXT);let text;
     while(text=walker.nextNode())for(const word of text.textContent.matchAll(/[\p{L}\p{N}]+/gu)){
      const range=document.createRange();range.setStart(text,word.index);range.setEnd(text,word.index+word[0].length);const boxes=[...range.getClientRects()].filter(box=>box.width&&box.height);
      if(boxes.length>1||boxes.some(box=>box.left<-.5||box.right>innerWidth+.5))fractures.push(word[0]);
     }
    }
    const box=node=>{const r=node.getBoundingClientRect();return{left:r.left,right:r.right,top:r.top,bottom:r.bottom};};
    return{fractures,overflow:document.documentElement.scrollWidth>innerWidth+1,heading:box(element.querySelector('h2')),entries:[...element.querySelectorAll('figure')].map(entry=>({outer:box(entry),words:box(entry.querySelector('blockquote')),source:box(entry.querySelector('figcaption')),image:entry.querySelector('img')?box(entry.querySelector('img')):null}))};
   });
   assert.deepEqual(geometry.fractures,[],label);assert.equal(geometry.overflow,false,label);
   if(width===1200&&scale===1){
    if(row.id==='section-testimonials-open-principle-posters'){
     assert.ok(geometry.heading.right<geometry.entries[0].outer.left,'poster introduction has its own margin: '+label);
     for(const entry of geometry.entries)assert.ok(entry.words.bottom<=entry.source.top,'poster signature follows the complete statement: '+label);
    }else if(row.id==='section-testimonials-principle-reference-plates'&&row.media){
     for(const entry of geometry.entries){assert.ok(entry.words.bottom<entry.image.top,'statement precedes the reference plate: '+label);assert.ok(entry.source.left>entry.image.right,'source caption belongs beside the plate: '+label);}
    }
   }
   cases++;
  }
  t.diagnostic(JSON.stringify({designs:new Set(data.rows.map(row=>row.id)).size,cases,entries:[1,3,6],widths:[320,768,1200],textScale:[1,2],media:['none','local reference'],copy:['seed','edited long']}));
 });
}
