import {fixtureDocumentReader} from './builder-fixture-documents.mjs';
import {registerHeroReflowTests} from './builder-hero-reflow-cases.mjs';
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {createHash} from 'node:crypto';
import {readFileSync,mkdirSync,writeFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
const root=fileURLToPath(new URL('../../',import.meta.url));
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
registerHeroReflowTests(chromium);

test('authored hero designs retain typed copy owned media and accessible responsive checked output',async t=>{
 const php=String.raw`
 require 'tests/bootstrap.php';
 require 'tests/Support/BuilderSectionLibraryFixture.php';
 require 'tests/Support/BuilderFixtureDocuments.php';
 $documents=new Tests\Support\BuilderFixtureDocuments();
 $fixture=new Tests\Support\BuilderSectionLibraryFixture();
 try {
  $catalog=App\Services\BuilderHeroCatalog::snapshot();
  if(count($catalog)!==38)throw new RuntimeException('Review changed hero inventory');
  $requested=array_values(array_unique(array_filter(explode(',',getenv('BUILDER_HERO_IDS')?:''))));
  if($requested!==[]){
   $missing=array_diff($requested,array_column($catalog,'id'));
   if($missing!==[])throw new RuntimeException('Unknown focused hero IDs: '.implode(',',$missing));
   $catalog=array_values(array_filter($catalog,static fn($design)=>in_array($design['id'],$requested,true)));
  }
  $path='/uploads/service-10/hero-fixture.webp';
  $target=$fixture->source->source->root.$path;
  $media=file_get_contents('public/assets/builder-demos/studio-hero.webp');
  if($media===false||file_put_contents($target,$media)===false)throw new RuntimeException('Missing local illustration fixture');
  $q=$fixture->pdo->prepare('INSERT INTO website_assets(id,website_id,public_path,stored_name,alt_text,original_name,size_bytes,mime_type,created_at) VALUES(2,20,?,?,?,?,?,?,?)');
  $q->execute([$path,basename($target),'Private fixture metadata must never replace authored alternative text','Owned hero illustration.webp',strlen($media),'image/webp','2026-12-05 00:00:00']);
  $builder=$fixture->app->builder();$page=$fixture->source->source->homePageId;
  $plain=['type'=>'content','heading'=>'Useful workshop information','body'=>'Keep ordinary content alongside any industry.'];
  $plainBefore=$builder->sectionPreviewHtml(1,10,$plain);
  $rows=[];$renderMedia=[];
  $knownMedia=[$path=>$media];
  foreach(App\Services\BuilderLibraryMedia::paths() as $publicPath){
   $knownMedia[$publicPath]=App\Services\BuilderLibraryMedia::read($publicPath);
  }

  $sourceValidator=new ReflectionMethod(App\Services\BuilderHeroCatalog::class,'validate');
  foreach($catalog as $design){
   $seed=$design['content'];
   foreach(['/uploads/service-11/private.webp','https://foreign.example.invalid/assets/builder-demos/studio-hero.webp','/assets/builder-demos/studio-hero.webp?alias=1'] as $unsafe){$probe=$design;$probe['content']['image_url']=$unsafe;$probe['content']['image_alt']='Untrusted source';try{$sourceValidator->invoke(null,$probe);throw new RuntimeException('Untrusted hero source accepted');}catch(LogicException $expected){}}
   if(!App\Services\BuilderHeroCatalog::supports($design['id'],'hero')||App\Services\BuilderHeroCatalog::supports($design['id'],'cards'))throw new RuntimeException('Type registration escaped its boundary');
   $modes=$seed['image_url']===''?['none','owned']:['none','library','owned'];
   foreach($modes as $imageMode)foreach(['light','tint','dark'] as $tone){
    $block=$seed;$block['style']['tone']=$tone;
    if($imageMode==='none'){$block['image_url']='';$block['image_alt']='';}
    if($imageMode==='owned'){$block['image_url']=$path;$block['image_alt']='Illustrated studio with a desk, shelving and plants';}
    $photo=$block['image_url']!=='';$imageData=null;
    if($photo){$selected=$knownMedia[$block['image_url']];$size=getimagesizefromstring($selected);if(!is_array($size))throw new RuntimeException('Unreadable hero media');$imageData=['path'=>$block['image_url'],'checkedPath'=>'/media/'.hash('sha256',$selected).'.webp','width'=>$size[0],'height'=>$size[1]];}

    $parsed=App\Services\BuilderBlockStack::parse(json_encode([$block],JSON_THROW_ON_ERROR),[['public_path'=>$path]],'https://platform.example.test');
    if($parsed[0]['style']['layout']!==$design['id'])throw new RuntimeException('Hero layout was discarded');
    foreach(['heading','subheading','body','image_url','image_alt','button'] as $field)if($parsed[0][$field]!==$block[$field])throw new RuntimeException('Hero source changed: '.$field);
    $builder->saveDraft(1,10,$page,['title'=>'Hero design audit','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','accent_color'=>'#c62828','block_stack_json'=>json_encode([$block,$plain],JSON_THROW_ON_ERROR)],1);
    $preview=$fixture->dispatch('GET','/services/10/builder/pages/'.$page.'/preview');
    if($preview['status']!==200)throw new RuntimeException('Hero saved preview unavailable');
    $artifact=$builder->buildWebsiteRelease(1,10,'https://site.customer-1.invalid','');
    $artifact=(new App\Services\BuilderReleaseAssets($fixture->app))->snapshot($artifact,$builder->websiteForCustomerService(1,10));
    App\Services\BuilderReleaseAssets::verify($artifact);
    $checkedPath=$photo?ltrim($imageData['checkedPath'],'/'):'';
    if($photo){
     if(($artifact['files'][$checkedPath]??null)!==$selected)throw new RuntimeException('Checked hero media was not captured byte-for-byte');
     // Send only rendered originals, once per distinct image across all tones and designs.
     $renderMedia[$imageData['checkedPath']]??=base64_encode($selected);
    }
    $rows[]=['id'=>$design['id'],'content'=>$block,'photo'=>$photo,'imageMode'=>$imageMode,'image'=>$imageData,'tone'=>$tone,'defaultTone'=>$seed['style']['tone'],'preview'=>$documents->capture($preview['body']),'checked'=>$documents->capture($artifact['files']['index.html'])];
   }
   $wrong=['type'=>'content','heading'=>'Retained plain note','body'=>'No cross-type style.','style'=>['layout'=>$design['id']]];
   $parsed=App\Services\BuilderBlockStack::parse(json_encode([$wrong],JSON_THROW_ON_ERROR),[],'https://platform.example.test');
   if($parsed[0]['style']['layout']!=='stacked')throw new RuntimeException('Hero geometry applied to another type');
   $unowned=$seed;$unowned['image_url']='/uploads/service-11/unowned.webp';
   try{App\Services\BuilderBlockStack::parse(json_encode([$unowned],JSON_THROW_ON_ERROR),[['public_path'=>$path]],'https://platform.example.test');throw new RuntimeException('Unowned image accepted');}
   catch(App\Services\BuilderPageValidationException $expected){}
  }
  if(App\Services\BuilderHeroCatalog::supports('hero-not-registered','hero'))throw new RuntimeException('Unknown hero accepted');
  if($builder->sectionPreviewHtml(1,10,$plain)!==$plainBefore)throw new RuntimeException('Ordinary block output changed');
  echo json_encode(['rows'=>$rows,'media'=>$renderMedia,'styles'=>$documents->styles()],JSON_THROW_ON_ERROR);
 }finally{$fixture->close();}
 `;
 const data=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8',maxBuffer:32*1024*1024}));
 const readDocument=fixtureDocumentReader(data.styles);
 // Preview and checked URLs share the exact bytes. Chromium still fetches
 // and decodes each image in the real rendered documents.
 const images=data.rows.filter(row=>row.photo).map(row=>row.image);
 assert.deepEqual(new Set(Object.keys(data.media)),new Set(images.map(image=>image.checkedPath)),
  'transport includes exactly the distinct images used by these heroes');
 const fixtureMedia=new Map();
 for(const [path,encoded] of Object.entries(data.media)){
  const bytes=Buffer.from(encoded,'base64');
  assert.equal(path,'/media/'+createHash('sha256').update(bytes).digest('hex')+'.webp','checked image matches its content address');
  fixtureMedia.set(path,bytes);
 }
 for(const {path,checkedPath} of images){
  const bytes=fixtureMedia.get(checkedPath);
  if(fixtureMedia.has(path))assert.equal(fixtureMedia.get(path),bytes,'a preview URL always resolves to the same original');
  fixtureMedia.set(path,bytes);
 }
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});t.after(()=>browser.close());
 const ids=new Set(data.rows.map(r=>r.id));
 const requested=[...new Set((process.env.BUILDER_HERO_IDS||'').split(',').filter(Boolean))];
 if(requested.length)assert.deepEqual([...ids].sort(),requested.sort(),'only the requested real hero designs were verified');
 else assert.equal(ids.size,38);
 const report={designs:ids.size,widths:[320,768,1200],tones:['light','tint','dark'],imageModes:['none','owned-upload','approved-library-seed'],renders:0,screenshots:[],editorIntegration:'separate editor workflow suite; not claimed by this render test'};
 for(const width of report.widths){
  const page=await browser.newPage({viewport:{width,height:900}});let current='';const unexpected=[];
  await page.route('**/*',route=>{
   const u=new URL(route.request().url());
   const image=fixtureMedia.get(u.pathname);
   if(['https://hero-audit.example.test','https://platform.example.test'].includes(u.origin)&&image)return route.fulfill({contentType:'image/webp',body:image});
   if(u.origin==='https://hero-audit.example.test'&&u.pathname==='/case')return route.fulfill({contentType:'text/html',body:current});
   if(u.pathname==='/favicon.ico')return route.fulfill({status:204});
   unexpected.push(u.href);return route.abort();
  });
  for(let i=0;i<data.rows.length;i++)for(const kind of ['preview','checked']){
   const row=data.rows[i];current=readDocument(row[kind]);
   await page.goto('https://hero-audit.example.test/case?i='+i+'&kind='+kind);
   const hero=page.locator('[data-builder-block][data-layout="'+row.id+'"]');
   assert.equal(await hero.count(),1);
   // Read the same DOM/layout metrics together instead of crossing the
   // Playwright/browser boundary once per field for every rendered variant.
   const metrics=await hero.evaluate(el=>({
    decoration:el.querySelectorAll('[data-builder-hero-design]').length,
    text:el.textContent,
    fitsPage:document.documentElement.scrollWidth<=innerWidth,
    fitsContent:[el,...el.querySelectorAll('.builder-block-copy,.lead,.content-copy')].every(n=>n.scrollWidth<=n.clientWidth+1),
   }));
   assert.equal(metrics.decoration,1,'local Bootstrap decoration is opt-in');
   for(const value of [row.content.heading,row.content.subheading,row.content.body])assert.ok(metrics.text.includes(value));
   assert.equal(await page.getByRole('heading',{level:1,name:row.content.heading,exact:true}).count(),1,'first hero provides the meaningful page heading');
   assert.equal(metrics.fitsPage,true,row.id+' document fits '+width+' '+row.tone);
   assert.equal(metrics.fitsContent,true,row.id+' content fits '+width);
   const action=hero.getByRole('link',{name:row.content.button.label,exact:true});
   const target=await action.evaluate(el=>{const box=el.getBoundingClientRect();return{height:box.height,width:box.width,href:el.getAttribute('href')};});
   assert.ok(target.height>=44&&target.width>=44,'readable action target '+row.id);
   assert.equal(target.href,'/contact/');
   if(row.id==='hero-proposal-statement'){
    const layout=await hero.evaluate(el=>{
     const measure=selector=>{const n=el.querySelector(selector);if(!n)return null;const r=n.getBoundingClientRect();return{left:r.left,top:r.top,bottom:r.bottom,centerY:r.top+r.height/2,font:parseFloat(getComputedStyle(n).fontSize)};};
     return{heading:measure('h1,h2'),lead:measure('.lead'),body:measure('.content-copy'),action:measure('.button'),image:measure('img')};
    });
    assert.ok(layout.body.font>layout.heading.font*1.2,'the editable proposal carries the visual hierarchy');
    if(width===1200){
     assert.ok(layout.lead.left<layout.body.left&&Math.abs(layout.lead.top-layout.body.top)<2,'invitation and proposal share the opening reading stage');
     assert.ok(layout.action.top>=layout.body.bottom,'action follows the complete proposal');
     if(layout.image){
      assert.ok(layout.image.top>=layout.body.bottom&&layout.image.left<layout.action.left,'reference and action form a separate lower stage');
      assert.ok(Math.abs(layout.image.centerY-layout.action.centerY)<2,'the action belongs to the reference stage');
     }else assert.ok(Math.abs(layout.action.left-layout.body.left)<2,'no-image action closes the proposal without an empty reference compartment');
    }else{
     assert.ok(layout.heading.bottom<=layout.lead.top&&layout.lead.bottom<=layout.body.top,'narrow reading follows source order');
     if(layout.image)assert.ok(layout.body.bottom<=layout.image.top&&layout.image.bottom<=layout.action.top,'the complete narrow reference precedes its action');
    }
   }
   if(['hero-invitation-broadside','hero-picture-caption-opening'].includes(row.id)&&width===1200){
    const layout=await hero.evaluate(el=>{const box=selector=>{const n=el.querySelector(selector);if(!n)return null;const r=n.getBoundingClientRect();return{left:r.left,right:r.right,top:r.top,bottom:r.bottom,centerY:r.top+r.height/2,font:parseFloat(getComputedStyle(n).fontSize)};};return{heading:box('h1,h2'),lead:box('.lead'),body:box('.content-copy'),action:box('.button'),image:box('img')};});
    if(row.id==='hero-invitation-broadside'){
     assert.ok(layout.lead.font>layout.heading.font*1.4,'the invitation carries the strongest visual emphasis');
     assert.ok(Math.abs(layout.heading.centerY-layout.action.centerY)<2&&layout.lead.top>=layout.action.bottom,'identity and direct action precede the invitation band');
     assert.ok(layout.body.top>=layout.lead.bottom,'preparation follows the whole invitation');
     if(layout.image)assert.ok(layout.image.top>=layout.lead.bottom&&layout.image.right<layout.body.left,'reference and preparation share the lower stage');
    }else if(layout.image){
     assert.ok(layout.heading.left>layout.image.left&&layout.heading.top>layout.image.top&&layout.heading.bottom<=layout.image.bottom+1,'the opening caption crosses the lower picture edge');
     assert.ok(Math.abs(layout.heading.bottom-layout.lead.top)<1&&Math.abs(layout.heading.left-layout.lead.left)<1,'title and invitation are one contiguous caption');
     assert.ok(layout.body.top>=layout.lead.bottom&&layout.action.top>=layout.lead.bottom,'practical reading and action stay outside the picture caption');
    }
   }
   if(width===1200&&row.photo&&['hero-invitation-running-start','hero-captioned-afterbrief'].includes(row.id)){
    const composition=await hero.evaluate(el=>{const h=el.querySelector('h1,h2'),image=el.querySelector('.hero-image'),a=h.getBoundingClientRect(),b=image.getBoundingClientRect();return{headingRight:a.right,imageLeft:b.left,font:parseFloat(getComputedStyle(h).fontSize),titleBackground:getComputedStyle(h).backgroundColor,imageClip:getComputedStyle(image).clipPath};});
    if(row.id==='hero-invitation-running-start')assert.ok(composition.headingRight<composition.imageLeft&&composition.font>=60,'the approved studio composition keeps oversized type beside its image');
    else{assert.ok(composition.headingRight>composition.imageLeft&&composition.font>=80,'the approved workshop headline crosses its image field');assert.notEqual(composition.titleBackground,'rgba(0, 0, 0, 0)','the crossing headline has an opaque reading surface');assert.notEqual(composition.imageClip,'none','the workshop retains its angled image frame');}
   }
   if(width===1200&&row.photo&&['hero-product-stage','hero-cover-note'].includes(row.id)){
    const composition=await hero.evaluate(el=>{
     const box=selector=>{const element=el.querySelector(selector),r=element.getBoundingClientRect();return{left:r.left,right:r.right,top:r.top,bottom:r.bottom,width:r.width,height:r.height};};
     const image=el.querySelector('.hero-image>img');
     return{heading:box('h1,h2'),body:box('.content-copy'),copy:box('.builder-block-copy'),image:box('.hero-image>img'),font:parseFloat(getComputedStyle(el.querySelector('h1,h2')).fontSize),fit:getComputedStyle(image).objectFit,paper:getComputedStyle(el.querySelector('.builder-block-copy')).backgroundColor};
    });
    assert.equal(composition.fit,'cover','the hospitality scene fills its authored image field');
    if(row.id==='hero-product-stage'){
     assert.ok(composition.font>=80&&composition.image.width>1000&&composition.image.width/composition.image.height>2.5,'the dining invitation retains oversized type and a panoramic lower stage');
     assert.ok(composition.copy.bottom<composition.image.top,'the complete dining invitation precedes the image');
    }else{
     assert.ok(composition.copy.top>composition.image.top&&composition.copy.top<composition.image.bottom,'the opaque lodge invitation overlaps the scene edge');
     assert.ok(composition.heading.right<composition.body.left&&composition.font>=60,'the lodge headline and practical copy retain separate reading lanes');
     assert.notEqual(composition.paper,'rgba(0, 0, 0, 0)','the lodge reading surface stays opaque');
    }
   }
   await action.focus();
   assert.ok(await action.evaluate(el=>parseFloat(getComputedStyle(el).outlineWidth)>=3&&getComputedStyle(el).outlineStyle!=='none'),'visible keyboard focus '+row.id);
   const contrast=await hero.evaluate(el=>{
    const rgb=s=>(s.match(/[\d.]+/g)||[]).slice(0,3).map(Number);
    const lum=s=>rgb(s).map(c=>{const x=c/255;return x<=.04045?x/12.92:((x+.055)/1.055)**2.4;}).reduce((a,x,i)=>a+x*[.2126,.7152,.0722][i],0);
    const background=node=>{for(let n=node;n;n=n.parentElement){const v=getComputedStyle(n).backgroundColor;if(v!=='transparent'&&v!=='rgba(0, 0, 0, 0)')return v;}return'rgb(255, 255, 255)';};
    return Array.from(el.querySelectorAll('h1,h2,.lead,.content-copy,.button')).map(n=>{const s=getComputedStyle(n),a=lum(s.color),b=lum(background(n));return{copy:n.textContent,ratio:(Math.max(a,b)+.05)/(Math.min(a,b)+.05),minimum:parseFloat(s.fontSize)>=24||(parseFloat(s.fontSize)>=18.66&&parseFloat(s.fontWeight)>=700)?3:4.5};});
   });
   for(const metric of contrast)assert.ok(metric.ratio+.01>=metric.minimum,row.id+' '+row.tone+' text contrast '+JSON.stringify(metric));
   if(row.photo){
    const image=hero.getByAltText(row.content.image_alt,{exact:true});
    const media=await image.evaluate(img=>({complete:img.complete,naturalWidth:img.naturalWidth,src:img.getAttribute('src')}));
    assert.ok(media.complete&&media.naturalWidth===row.image.width,'owned local media actually loads');
    if(kind==='checked')assert.equal(media.src,row.image.checkedPath,'checked media resolves from the immutable release');
    assert.equal(await hero.getByAltText('Private fixture metadata must never replace authored alternative text',{exact:true}).count(),0);
   }else assert.equal(await hero.locator('img').count(),0,'no empty image frame or image request');
   if(process.env.BUILDER_HERO_EVIDENCE&&kind==='checked'&&row.tone===row.defaultTone&&width!==768){
    mkdirSync(process.env.BUILDER_HERO_EVIDENCE,{recursive:true});
    await action.evaluate(el=>el.blur());
    const name=`${row.id}-${row.imageMode}-${width}.png`;
    await page.evaluate(()=>scrollTo({top:0,behavior:'instant'}));
    const clip=await hero.boundingBox();assert.ok(clip,'actual hero bounds are available');
    await page.screenshot({path:resolve(process.env.BUILDER_HERO_EVIDENCE,name),fullPage:true,clip});report.screenshots.push(name);
   }
   report.renders++;
  }
  assert.deepEqual(unexpected,[],'previews and checked output make no off-network requests');
  await page.close();
 }
 if(process.env.BUILDER_HERO_EVIDENCE)writeFileSync(resolve(process.env.BUILDER_HERO_EVIDENCE,'hero-render-audit.json'),JSON.stringify(report,null,2)+'\n');
 t.diagnostic(JSON.stringify({designs:report.designs,renders:report.renders,widths:report.widths,editorIntegration:report.editorIntegration}));
});
