import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {fixtureDocumentReader} from './builder-fixture-documents.mjs';

// Exercise actual editable copy, not screenshot-only text or synthetic layouts.
export function registerHeroReflowTests(chromium) {
 test('art-directed heroes preserve complete words and keyboard actions with enlarged editable copy',async t=>{
  const root=fileURLToPath(new URL('../../',import.meta.url));
  const php=String.raw`
  require 'tests/bootstrap.php';
  require 'tests/Support/BuilderSectionLibraryFixture.php';
  require 'tests/Support/BuilderFixtureDocuments.php';
  $fixture=new Tests\Support\BuilderSectionLibraryFixture();
  $documents=new Tests\Support\BuilderFixtureDocuments();
  try {
   $ids=['hero-campaign-poster','hero-project-brief','hero-invitation-running-start','hero-captioned-afterbrief','hero-product-stage','hero-cover-note','hero-practical-scene-note','hero-persistent-enquiry-margin','hero-table-medallion-masthead','hero-retreat-picture-poster','hero-studio-closing-signature',
    'hero-reference-companion','hero-inset-illustration','hero-picture-action-stage','hero-enquiry-triptych','hero-frontispiece-brief',
    'hero-launch-three-zone','hero-captioned-reference','hero-setting-title-plaque','hero-title-bridge'];
   $requested=array_filter(explode(',',getenv('BUILDER_HERO_IDS')?:''));
   if($requested!==[])$ids=array_values(array_intersect($ids,$requested));
   $rows=[];
   foreach(App\Services\BuilderHeroCatalog::snapshot() as $design){
    if(!in_array($design['id'],$ids,true))continue;
    foreach([false,true] as $long)foreach([false,true] as $image){
     $block=$design['content'];
     if(!$image){$block['image_url']='';$block['image_alt']='';}
     // The service catalog's Project introduction is text-only until the owner adds a photograph.
     if($image&&$design['id']==='hero-project-brief'){
      $block['image_url']='/assets/builder-demos/office-hero.webp';
      $block['image_alt']=App\Services\BuilderLibraryMedia::alternative($block['image_url']);
     }
     if($image&&$design['id']==='hero-campaign-poster'){
      $block['image_url']='/assets/builder-demos/residency-hero.webp';
      $block['image_alt']=App\Services\BuilderLibraryMedia::alternative($block['image_url']);
     }
     if($long){
      $block['heading']='Make a considered plan for the room, the people and the life around it';
      $block['subheading']='Bring a clear question and the practical details for a useful conversation';
      $block['body']=substr(str_repeat($block['body'].' ',20),0,4800);
      $block['button']['label']='Discuss your next project';
     }
     $block=App\Services\BuilderBlockStack::parse(json_encode([$block],JSON_THROW_ON_ERROR),[],'https://platform.example.test')[0];
     $rows[]=['id'=>$design['id'],'long'=>$long,'image'=>$image,'content'=>$block,'document'=>$documents->capture($fixture->app->builder()->sectionPreviewHtml(1,10,$block))];
    }
   }
   if(count($rows)!==count($ids)*4)throw new RuntimeException('Missing art-direction reflow case');
   echo json_encode(['rows'=>$rows,'styles'=>$documents->styles()],JSON_THROW_ON_ERROR);
  }finally{$fixture->close();}
  `;
  const data=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8',maxBuffer:16*1024*1024}));
  if(data.rows.length===0){t.skip('No art-directed heroes in the focused selection');return;}
  const readDocument=fixtureDocumentReader(data.styles);
  const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS||resolve(root,'node_modules/bootstrap/dist/css/bootstrap.min.css'),'utf8');
  const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
  t.after(()=>browser.close());
  const page=await browser.newPage();let cases=0;
  await page.route('**/*',route=>{
   const path=new URL(route.request().url()).pathname;
   if(/^\/assets\/builder-demos\/[a-z-]+\.webp$/.test(path))return route.fulfill({contentType:'image/webp',body:readFileSync(resolve(root,'public','.'+path))});
   return route.abort();
  });
  for(const row of data.rows)for(const width of [320,768,1200])for(const textScale of [1,2]){
   const label=[row.id,width,textScale,row.long,row.image].join('/');
   await page.setViewportSize({width,height:900});
   await page.setContent(readDocument(row.document));
   await page.addStyleTag({content:bootstrap+`html{font-size:${16*textScale}px}`});
   if(row.image)await page.locator('.hero img').evaluate(image=>image.decode());
   const result=await page.locator('.hero').evaluate(hero=>{
    const failures=[];
    const image=hero.querySelector('.hero-image img')?.getBoundingClientRect();
    for(const element of hero.querySelectorAll('h1,h2,.lead,.content-copy,.button')){
     const walker=document.createTreeWalker(element,NodeFilter.SHOW_TEXT);let text;
     while(text=walker.nextNode())for(const word of text.textContent.matchAll(/[\p{L}\p{N}]+/gu)){
      const range=document.createRange();range.setStart(text,word.index);range.setEnd(text,word.index+word[0].length);
      const boxes=[...range.getClientRects()].filter(box=>box.width>0&&box.height>0);
      if(boxes.length>1)failures.push('fractured word: '+word[0]);
      // The textile inset shares a grid cell with the text. A normal overflow
      // check still passes if the photo expands across the entire paragraph.
      if(image&&hero.dataset.layout==='hero-inset-illustration'&&boxes.some(box=>
       box.top<image.bottom&&box.bottom>image.top&&box.left<image.right&&box.right>image.left
      ))failures.push('word behind the inset: '+word[0]);
      if(boxes.some(box=>box.left<-.5||box.right>innerWidth+.5))failures.push('word outside viewport: '+word[0]);
     }
    }
    return{failures,overflow:document.documentElement.scrollWidth>innerWidth+1,heading:hero.querySelector('h1,h2').textContent,body:hero.querySelector('.content-copy').textContent};
   });
   assert.deepEqual(result.failures,[],label);assert.equal(result.overflow,false,label);
   const normalize=value=>value.replace(/\s+/gu,' ').trim();
   assert.equal(normalize(result.heading),normalize(row.content.heading),label);
   assert.equal(normalize(result.body),normalize(row.content.body),label);
   let reached=false;
   for(let tab=0;tab<12;tab++){
    await page.keyboard.press('Tab');
    if(await page.locator('.hero .button').evaluate(button=>button===document.activeElement)){reached=true;break;}
   }
   assert.ok(reached,'native action reachable after page navigation: '+label);
   if(['hero-setting-title-plaque','hero-title-bridge'].includes(row.id)&&width===1200&&textScale===1){
    const action=await page.locator('.hero .button').boundingBox();
    assert.ok(action&&action.height>=44&&action.height<=144,'a compact keyboard action follows the copy: '+label);
    if(row.image){
     const image=await page.locator('.hero img').boundingBox();
     assert.ok(image&&image.width>=420&&image.height>=360&&image.height<=720,
       'the photo keeps its crop when more paragraphs are added: '+label+' '+JSON.stringify(image));
    }
   }
   if(row.id==='hero-persistent-enquiry-margin'&&width===1200&&textScale===1&&row.long){
    await page.locator('.hero').evaluate(hero=>{const box=hero.getBoundingClientRect();scrollTo({top:scrollY+box.top+box.height/2,behavior:'instant'});});
    const action=await page.locator('.hero .button').boundingBox();
    assert.ok(action&&action.y>=0&&action.y<=64&&action.y+action.height<=900,'the native enquiry stays visible while its long reading scrolls: '+label);
   }
   if(row.id==='hero-enquiry-triptych'&&width===1200&&textScale===1&&row.long){
    const action=await page.locator('.hero .button').boundingBox();
    assert.ok(action&&action.height>=44&&action.height<=720,'long workshop keeps an actionable, bounded link: '+label);
    if(row.image){
     const image=await page.locator('.hero img').boundingBox();
     assert.ok(image&&image.height>100&&image.height<=720,'the workshop image retains a usable crop: '+label);
    }
   }
   cases++;
  }
  t.diagnostic(JSON.stringify({cases,widths:[320,768,1200],textScale:[1,2],copy:['seed','edited long'],media:['blank','approved local']}));
 });
}
