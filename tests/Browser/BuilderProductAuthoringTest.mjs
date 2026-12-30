import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';import {once} from 'node:events';import {createInterface} from 'node:readline';
import {readFileSync,existsSync,mkdirSync,writeFileSync} from 'node:fs';import {resolve} from 'node:path';import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
// Actual PHP router/service responses are read through the CLI fixture; browser redirect transport uses refresh because redirected route.fulfill requests bypass interception. Original status/Location remain asserted in posts.
const origin='https://platform.example.test',base='/services/10/builder',root=fileURLToPath(new URL('../..',import.meta.url));let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});after(async()=>{await browser?.close();});
async function environment(t,width=390,theme='light',javaScriptEnabled=true,photoGate=null){
 const child=spawn(process.env.PHP_BINARY||'php',[resolve(root,'tests/Browser/builder-authoring-release-fixture.php')]);const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let errors='',pending=Promise.resolve();child.stderr.on('data',v=>errors+=v);const complete=once(child,'exit');
 const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,errors);return JSON.parse(line.value)});pending=next.catch(()=>{});return next;};
 const context=await browser.newContext({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled});const posts=[],exports=[],pageErrors=[];
 t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await complete)[0],0,errors);assert.deepEqual(pageErrors,[]);});
 await context.route('**/*',async route=>{const req=route.request(),url=new URL(req.url());if(photoGate&&url.pathname==='/uploads/service-10/sample.png')await photoGate;if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});assert.equal(url.origin,origin,'Only local fixture and intercepted stylesheet');if(url.pathname.startsWith('/assets/')){const file=resolve(root,'public','.'+url.pathname);assert.ok(file.startsWith(resolve(root,'public/assets')+'/')&&existsSync(file),file);return route.fulfill({contentType:file.endsWith('.js')?'text/javascript':file.endsWith('.css')?'text/css':file.endsWith('.png')?'image/png':'image/webp',body:readFileSync(file)})}if(url.pathname==='/favicon.ico')return route.fulfill({status:204});const form=Object.fromEntries(new URLSearchParams(req.postData()||''));const response=await fixture(url.pathname.startsWith('/uploads/')?{photo:true}:{method:req.method(),path:url.pathname,query:Object.fromEntries(url.searchParams),form,headers:{HTTP_ACCEPT:(await req.allHeaders()).accept||'',HTTP_X_REQUESTED_WITH:(await req.allHeaders())['x-requested-with']||''}});if(req.method()==='POST')posts.push({form,...response});if(url.pathname===base+'/content-export')exports.push(response);if(response.headers.Location){const next=new URL(response.headers.Location,url);assert.equal(next.origin,origin);return route.fulfill({status:200,headers:{refresh:'0; url='+next.href},body:''});}return route.fulfill({status:response.status,headers:response.headers,body:Buffer.from(response.bodyBase64,'base64')});});
 const page=await context.newPage();page.setDefaultTimeout(7000);page.on('pageerror',e=>pageErrors.push(e.message));return{page,context,fixture,posts,exports,width,theme};
}
import {registerBlockGalleryCases} from './builder-block-gallery-cases.mjs';
registerBlockGalleryCases({environment, origin, base});
import {registerStarterPagesCases} from './builder-starter-pages-cases.mjs';
registerStarterPagesCases({environment, origin, base});
import {registerAddressReviewCases} from './builder-address-review-cases.mjs';
registerAddressReviewCases({environment, origin, base});
async function keyboard(page, target) {
    await target.scrollIntoViewIfNeeded();
    const reached = () => target.evaluate(element => element === document.activeElement);
    for (let i = 0; i < 150 && !await reached(); i++) {
        // Use the page's return link. Tabbing past the last control enters browser
        // chrome on Firefox and cannot be relied upon to wrap to the editor.
        if (await page.locator('a[href="#builder-save-button"]:focus').count()) {
            await page.keyboard.press('Enter');
            await page.locator('#builder-save-button:focus').waitFor();
        } else {
            await page.keyboard.press('Tab');
        }
    }
    assert.ok(await reached(), 'keyboard reaches task action');
    assert.ok((await target.boundingBox()).height >= 44);
    await page.keyboard.press('Enter');
}
async function waitForDecodedImage(image){
 await image.waitFor();
 await image.evaluate(async element=>{
  let timer;
  try{await Promise.race([element.decode(),new Promise((_,reject)=>{timer=setTimeout(()=>reject(new Error('Image did not decode within 7 seconds.')),7000);})]);}
  finally{clearTimeout(timer);}
 });
}
async function geometry(e, name) {
    // A retained validation response can show the alert before the deferred studio script runs.
    // Wait for its actual layout box before comparing the positions of the required fields.
    await e.page.locator('#block-studio').waitFor({state: 'visible'});
    const data = await e.page.evaluate(() => {
        const rect = selector => {
            const {top, height, width} = document.querySelector(selector).getBoundingClientRect();
            return {top: top + scrollY, height, width};
        };
        return {
            width: innerWidth, scrollHeight: document.documentElement.scrollHeight,
            overflow: document.documentElement.scrollWidth > innerWidth,
            title: rect('#builder-page-title'), address: rect('#builder-page-slug'), content: rect('#block-studio'),
            openBlocks: document.querySelectorAll('.studio-card[open]').length,
        };
    });
    assert.equal(data.overflow, false);
    assert.ok(data.title.top < data.content.top && data.address.top < data.content.top, 'required identity precedes content');
    if (process.env.BUILDER_PRODUCT_SCREENSHOTS) {
        const dir = process.env.BUILDER_PRODUCT_SCREENSHOTS;
        mkdirSync(dir, {recursive: true});
        const prefix = `${name}-${e.width}-${e.theme}`;
        await e.page.screenshot({path: resolve(dir, prefix + '.png'), fullPage: true});
        writeFileSync(resolve(dir, prefix + '.json'), JSON.stringify(data, null, 2) + '\n');
    }
    return data;
}
async function addBlock(e,type){
 const starterName={cards:'Service or project cards',process:'How it works',testimonials:'Testimonials',pricing:'Pricing cards'}[type];
 assert.ok(starterName,'authoring uses a named blank starter');
 await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
 const starter=e.page.locator(`[data-insert="${type}"]`).filter({has:e.page.getByText(starterName,{exact:true})});
 assert.equal(await starter.count(),1,'the intended blank starter is unambiguous');
 await starter.click();const card=e.page.locator('.studio-card').last();assert.equal(await card.evaluate(c=>c.open),true);return card;
}
async function newPage(e,address='/workshop'){await e.page.goto(origin+base+'/pages/create');assert.ok((await geometry(e,'blank')).title.top<1000);assert.doesNotMatch(await e.page.locator('main').innerText(),/100\/100|Draft quality score|No responsive risks/);await e.page.getByLabel('Title',{exact:true}).fill('Workshop <page>');await e.page.getByLabel('Page address',{exact:true}).fill(address);}
async function populate(e){let card=await addBlock(e,'cards');await card.getByLabel('Heading',{exact:true}).fill('Our services');await card.getByLabel('Card 1 heading',{exact:true}).fill('Private coaching');await card.getByLabel('Card 1 description',{exact:true}).fill('Plan a practical lesson with our team.');await card.getByText('Optional card link',{exact:true}).click();await card.getByLabel('Card 1 button text',{exact:true}).fill('Contact us');await card.getByLabel('Card 1 button link',{exact:true}).fill('/contact');await card.getByText('Edit image',{exact:true}).click();await card.getByLabel('Choose from your media library').selectOption('/uploads/service-10/sample.png');await card.getByLabel('Image description (alt text)',{exact:true}).fill('A prepared workshop');await waitForDecodedImage(card.locator('img'));assert.equal(await card.locator('img').evaluate(i=>i.complete&&i.naturalWidth===160),true);
 card=await addBlock(e,'process');await card.getByLabel('Heading',{exact:true}).fill('How it works');await card.getByLabel('Step 1 heading',{exact:true}).fill('Tell us your goals');await card.getByLabel('Step 1 description',{exact:true}).fill('Discuss what you want to learn.');await card.getByRole('button',{name:'Add step',exact:true}).click();await card.getByLabel('Step 2 heading',{exact:true}).fill('Plan your session');await card.getByLabel('Step 2 description',{exact:true}).fill('Agree on the next practical step.');
 card=await addBlock(e,'testimonials');await card.getByLabel('Heading',{exact:true}).fill('Participant feedback');await card.getByLabel('Quote 1 text',{exact:true}).fill('Synthetic example quotation for the fixture.');await card.getByLabel('Quote 1 attribution',{exact:true}).fill('Fixture participant');await card.getByLabel('Quote 1 role or organization (optional)',{exact:true}).fill('Sample project');return card;}
test('authored photo readiness waits for a held actual image response after its box is visible',{timeout:45000},async t=>{
 let releasePhoto;const gate=new Promise(resolve=>releasePhoto=resolve);t.after(()=>releasePhoto());
 const e=await environment(t,1440,'dark',true,gate);await newPage(e);
 const card=await addBlock(e,'cards');await card.getByText('Edit image',{exact:true}).click();
 const requested=e.page.waitForRequest(request=>new URL(request.url()).pathname==='/uploads/service-10/sample.png');
 await card.getByLabel('Choose from your media library').selectOption('/uploads/service-10/sample.png');
 const image=card.locator('img');await image.scrollIntoViewIfNeeded();await image.waitFor();await requested;
 assert.deepEqual(await image.evaluate(element=>({complete:element.complete,width:element.naturalWidth,visible:element.getBoundingClientRect().height>0})),{complete:false,width:0,visible:true});
 let ready=false;const decoded=waitForDecodedImage(image).then(()=>{ready=true;});
 try{assert.equal(await image.evaluate(element=>element.complete),false);assert.equal(ready,false,'visible image geometry must not count as decoded photo bytes');}
 finally{releasePhoto();}
 await decoded;assert.equal(await image.evaluate(element=>element.complete&&element.naturalWidth===160),true);
 assert.equal(e.posts.length,0,'waiting for an authored photo never saves a draft');
 assert.equal(JSON.parse(await e.page.locator('[data-stack-input]').inputValue())[0].items[0].image_url,'/uploads/service-10/sample.png');
});
for(const[width,theme]of[[390,'light'],[1440,'dark']])test(`complete block authoring saves and previews exact structured content at ${width}px ${theme}`,{timeout:90000},async t=>{
 const e=await environment(t,width,theme),{page,posts}=e;await newPage(e);await populate(e);assert.equal(posts.length,0,'editing never auto-saves');const original=JSON.parse(await page.locator('[data-stack-input]').inputValue());assert.deepEqual(original.map(b=>b.type),['cards','process','testimonials']);assert.equal(await page.locator('.studio-card[open]').count(),1);
 const first=page.locator('.studio-card').first();await first.locator(':scope>summary').click();await first.getByRole('button',{name:'Duplicate',exact:true}).click();const duplicate=page.locator('.studio-card').nth(1);await duplicate.getByRole('button',{name:'Move block 2 down',exact:true}).click();await page.locator('.studio-card[open]').getByRole('button',{name:'Remove',exact:true}).click();await page.getByRole('button',{name:'Undo remove',exact:true}).click();assert.equal(JSON.parse(await page.locator('[data-stack-input]').inputValue()).length,4);await page.locator('.studio-card[open]').getByRole('button',{name:'Remove',exact:true}).click();assert.deepEqual(JSON.parse(await page.locator('[data-stack-input]').inputValue()),original);await geometry(e,'authored');
 await keyboard(page,page.locator('#builder-save-button'));await page.waitForURL(new RegExp(base+'/pages/[0-9]+$'));assert.ok([302,303].includes(posts.at(-1).status));assert.equal(posts.at(-1).selectedId,null,'draft save does not select a public release');const savedPath=new URL(page.url()).pathname;await page.getByRole('navigation',{name:'Page editing steps'}).getByRole('link',{name:'3. Saved preview',exact:true}).click();assert.ok((await page.locator('#section-preview').boundingBox()).y<950);const preview=page.frameLocator('iframe[title="Page preview"]');await preview.getByRole('heading',{name:'Private coaching',exact:true}).waitFor();await preview.getByRole('heading',{name:'Tell us your goals',exact:true}).waitFor();await preview.getByText('Fixture participant',{exact:false}).waitFor();await waitForDecodedImage(preview.getByAltText('A prepared workshop',{exact:true}));assert.equal(await preview.getByAltText('A prepared workshop',{exact:true}).evaluate(i=>i.complete&&i.naturalWidth===160),true);assert.equal(await page.getByRole('link',{name:'4. Publish review',exact:true}).getAttribute('href'),base+'/releases');await geometry(e,'saved');assert.equal(await page.locator('[data-builder-stack-fallback]').count(),1);assert.equal(await page.locator('[data-builder-stack-fallback]').isHidden(),true,'successful initialization hides fallback guidance');assert.equal(await page.locator('script[src^="/assets/block-studio.js"]').getAttribute('src'),'/assets/block-studio.js?v=inquiry-photo-graph-inside-pages-20261230','enhanced editor loads the updated script token');assert.equal(await page.locator('[data-builder-legacy-content]:not([disabled])').count(),0,'saved stack legacy content remains disabled behind the enhanced editor');
 await page.getByRole('navigation',{name:'Page editing steps'}).getByRole('link',{name:'1. Page setup',exact:true}).click();await page.getByLabel('Title',{exact:true}).fill('Unsaved retained title');const leave=page.waitForEvent('dialog');const click=page.getByRole('link',{name:'Back to builder',exact:true}).click();const dialog=await leave;assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();await click;assert.equal(await page.getByLabel('Title',{exact:true}).inputValue(),'Unsaved retained title');assert.equal(new URL(page.url()).pathname,savedPath);assert.equal(posts.length,1);
 await page.evaluate(()=>document.documentElement.style.fontSize='200%');await geometry(e,'text200');
 const actionLayout=await page.locator('#builder-save-button').evaluate(el=>{const s=getComputedStyle(el);return{height:el.getBoundingClientRect().height,line:parseFloat(s.lineHeight),padding:parseFloat(s.paddingTop)+parseFloat(s.paddingBottom)}});assert.ok(actionLayout.height<=actionLayout.line*2+actionLayout.padding+3,'save label wraps at words, not individual letters');
 const canvas=page.locator('.studio-cards').first();const contentWidth=await canvas.evaluate(el=>el.querySelector('.studio-copy').getBoundingClientRect().width);const expectedWidth=await canvas.evaluate(el=>{const s=getComputedStyle(el);return el.getBoundingClientRect().width-parseFloat(s.paddingLeft)-parseFloat(s.paddingRight)});assert.ok(contentWidth>=expectedWidth-2,'structured editor uses the available column');await keyboard(page,page.getByRole('navigation',{name:'Page editing steps'}).getByRole('link',{name:'3. Saved preview',exact:true}));assert.ok((await page.locator('#section-preview').boundingBox()).y<950);for(const control of await page.locator('.preview-viewport-btn').all()){const layout=await control.evaluate(el=>{const s=getComputedStyle(el);return{height:el.getBoundingClientRect().height,line:parseFloat(s.lineHeight),padding:parseFloat(s.paddingTop)+parseFloat(s.paddingBottom)}});assert.ok(layout.height<=layout.line+layout.padding+3,'device name remains on one readable line');}await geometry(e,'preview-text200');
});
test('duplicate address keeps new block text, authored photo and canonical types in the actual retained response',{timeout:60000},async t=>{const e=await environment(t),{page,posts}=e;await newPage(e,'/contact');await populate(e);const before=await page.locator('[data-stack-input]').inputValue();await page.locator('#builder-save-button').click();await page.getByRole('alert').filter({hasText:'Your changes have not been confirmed saved'}).waitFor();assert.equal(posts.at(-1).status,422);assert.equal(await page.getByLabel('Title',{exact:true}).inputValue(),'Workshop <page>');assert.deepEqual(JSON.parse(await page.locator('[data-stack-input]').inputValue()),JSON.parse(before));assert.equal(posts.at(-1).selectedId,null);assert.equal(await page.locator('main script').count()>0,true,'real editor assets remain present');await geometry(e,'retained-error');});
test('nested service-card photo returns through the actual authenticated media chooser without losing text or saving',{timeout:45000},async t=>{const e=await environment(t),{page,context,posts}=e;await newPage(e);const card=await addBlock(e,'cards');await card.getByLabel('Card 1 heading',{exact:true}).fill('Retained service heading');await card.getByLabel('Card 1 description',{exact:true}).fill('Retained description before the image chooser.');await card.getByText('Edit image',{exact:true}).click();const[chooser]=await Promise.all([context.waitForEvent('page'),card.getByRole('link',{name:'Choose or upload an image (new tab)',exact:true}).click()]);await chooser.getByRole('heading',{name:'Media',exact:true}).waitFor();await chooser.getByRole('button',{name:/Choose this image/}).click();await chooser.getByText('Image selected. Return to your editor and save the draft to keep this change.',{exact:true}).waitFor();assert.equal(await card.getByLabel('Image URL',{exact:true}).inputValue(),'/uploads/service-10/sample.png');assert.equal(await card.getByLabel('Card 1 heading',{exact:true}).inputValue(),'Retained service heading');assert.equal(posts.length,0);await card.getByLabel('Image description (alt text)',{exact:true}).fill('Owner-authored workshop photo');await chooser.close();await geometry(e,'media-return');});
for(const[width,theme]of[[390,'light'],[1440,'dark']])test(`Builder welcome scene is decorative and tasks survive image failure at ${width}px ${theme}`,{timeout:45000},async t=>{const e=await environment(t,width,theme),{page,context,fixture}=e;await fixture({control:'empty_pages',path:base});await page.goto(origin+base);const scene=page.locator('.builder-welcome-scene');await scene.scrollIntoViewIfNeeded();await waitForDecodedImage(scene);assert.equal(await scene.getAttribute('alt'),'');assert.equal(await scene.evaluate(i=>i.complete&&i.naturalWidth>0),true);assert.ok((await scene.boundingBox()).width<=180);assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false);if(process.env.BUILDER_PRODUCT_SCREENSHOTS)await page.screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,`welcome-${width}-${theme}.png`),fullPage:true});await context.route('**/assets/scenes/**',r=>r.abort());await page.reload();await page.getByText('Start with a homepage',{exact:true}).waitFor();assert.equal(await scene.evaluate(i=>i.naturalWidth),0);const start=page.getByRole('link',{name:'Create your first page',exact:true});assert.ok((await start.boundingBox()).height>=44);await keyboard(page,start);await page.getByLabel('Title',{exact:true}).waitFor();});

for(const width of [320,390])test(`native Builder fallback and task screens fit ${width}px with 200% text without JavaScript`,{timeout:45000},async t=>{const e=await environment(t,width,'light',false),{page}=e;for(const path of [base,base+'/pages/1',base+'/releases']){await page.goto(origin+path);await page.evaluate(()=>document.documentElement.style.fontSize='200%');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,`No document overflow on ${path}`);if(path.endsWith('/pages/1')){for(const row of await page.locator('.section-layout-item').all()){assert.ok((await row.boundingBox()).x+(await row.boundingBox()).width<=width+1);for(const button of await row.getByRole('button').all())assert.ok((await button.boundingBox()).x+(await button.boundingBox()).width<=width+1);}for(const code of await page.locator('.legacy-builder-controls code').all()){if(await code.isVisible())assert.ok((await code.boundingBox()).x+(await code.boundingBox()).width<=width+1,'saved asset path wraps inside the native editor');}}const menu=page.locator('.site-sidebar-menu');await menu.locator(':scope>summary').press('Enter');await page.getByRole('button',{name:'Sign out',exact:true}).waitFor();await menu.locator(':scope>summary').press('Enter');assert.equal(await menu.getAttribute('open'),null);if(process.env.BUILDER_PRODUCT_SCREENSHOTS)await page.screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,`native200-${width}-${path.split('/').at(-1)}.png`),fullPage:true});}});

// The peer landing header uses its own container class. Check actual colors rather
// than only geometry, including native Website-menu links hidden by default on phones.
async function indexContrast(page){return page.evaluate(()=>{
 const rgb=value=>{const parts=value.match(/[\d.]+/g)?.map(Number)||[];return[parts[0]||0,parts[1]||0,parts[2]||0,parts.length>3?parts[3]:1]};
 const over=(front,back)=>front.slice(0,3).map((v,i)=>v*front[3]+back[i]*(1-front[3]));
 const background=el=>{const chain=[];for(let node=el;node;node=node.parentElement)chain.unshift(node);return chain.reduce((color,node)=>over(rgb(getComputedStyle(node).backgroundColor),color),[255,255,255])};
 const luminance=color=>color.slice(0,3).map(v=>v/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((sum,v,i)=>sum+v*[.2126,.7152,.0722][i],0);
 const ratio=(a,b)=>{const values=[luminance(a),luminance(b)].sort((a,b)=>b-a);return(values[0]+.05)/(values[1]+.05)};
 const selectors=['.site-builder-overview h1','.site-module-description','.site-builder-overview-tools>a','.site-builder-overview-status dt','.site-builder-overview-status dd','.site-builder-overview-status dd>span','#builder-pages-heading','.site-builder-overview-header>.btn','.site-navigation .site-link','.site-navigation-group-title','.site-navigation-compact>summary','.site-builder-overview code','.builder-page-field-label','[data-builder-empty-pages]>details>summary','.starter-gallery :is(h3,h4,summary,p,label,a,button)','.builder-authoring .bg-body-tertiary :is(h3,label,.btn,code)'];
 const samples=selectors.flatMap(selector=>[...document.querySelectorAll(selector)].filter(el=>el.checkVisibility()).map(el=>{const style=getComputedStyle(el),back=background(el);return{selector,text:el.textContent.trim(),color:style.color,background:back,contrast:ratio(over(rgb(style.color),back),back)}}));
 const active=document.activeElement,style=getComputedStyle(active);return{samples,canvas:getComputedStyle(document.body).backgroundColor,overflow:document.documentElement.scrollWidth>innerWidth,overflowElements:[...document.querySelectorAll('.site-builder-overview *')].filter(el=>el.checkVisibility()&&el.getBoundingClientRect().right>innerWidth+1).map(el=>({tag:el.tagName,classes:el.className,text:el.textContent.trim().slice(0,50),right:el.getBoundingClientRect().right})).sort((a,b)=>b.right-a.right).slice(0,8),focus:{text:active.textContent.trim(),outline:style.outlineStyle,width:parseFloat(style.outlineWidth),contrast:ratio(rgb(style.outlineColor),background(active.parentElement))}};
 });}
for(const width of [390,1440])for(const theme of ['light','dark'])test(`Builder landing palette and keyboard tasks stay readable at ${width}px ${theme} without JavaScript`,{timeout:60000},async t=>{
 const e=await environment(t,width,theme,false),{page,fixture}=e;await fixture({control:'template_catalog',path:base});
 for(const empty of [false,true]){if(empty)await fixture({control:'empty_pages',path:base});
  for(const scale of [100,200]){
   await page.goto(origin+base);
   await page.evaluate(size=>document.documentElement.style.fontSize=size+'%',scale);
   const tools=page.getByRole('navigation',{name:'Builder tools'}),review=tools.getByRole('link',{name:'Redirects and publish review',exact:true});
   // Start where a keyboard visitor lands. The overview provides a direct route
   // to review without cycling through every control in the optional gallery.
   for(let i=0;i<45&&!await review.evaluate(el=>el===document.activeElement);i++)await page.keyboard.press('Tab');
   assert.equal(await review.evaluate(el=>el===document.activeElement),true,'the native overview reaches publish review directly');
   const siteTools=page.locator('.builder-tools-panel');if(!await siteTools.evaluate(el=>el.open))await siteTools.locator(':scope>summary').press('Enter');
   const starter=page.locator('[data-starter-gallery]');
   if(!await starter.evaluate(el=>el.open))await starter.locator(':scope>summary').press('Enter');
   assert.equal(await starter.getByRole('link',{name:/^Preview .+ with sample content/}).count(),10,'real catalog previews remain present');
   assert.equal(await starter.locator('form[action$="/templates/apply"]').count(),10);
   const replacement=starter.locator('.starter-replace').first();
   if(!await replacement.evaluate(el=>el.open))await replacement.locator('summary').press('Enter');
   assert.equal(await page.getByRole('button',{name:'Apply Site Template',exact:true}).count(),1,'only the reviewed design exposes a replacement action');
   const menu=page.locator('.site-navigation-compact');if(await menu.isVisible()&&!await menu.evaluate(el=>el.open))await menu.locator(':scope>summary').press('Enter');
   // Sample the focused review link with the native disclosures still expanded.
   await tools.getByRole('link',{name:'Review links',exact:true}).press('Tab');
   assert.equal(await review.evaluate(el=>el===document.activeElement),true,'review stays next in the overview keyboard order');
   const data=await indexContrast(page);assert.equal(data.overflow,false,`landing fits ${scale}% text: ${JSON.stringify(data.overflowElements)}`);assert.equal(data.canvas,theme==='dark'?'rgb(24, 23, 26)':'rgb(247, 247, 248)','landing adopts the real shared workspace canvas');assert.ok(data.samples.length>=15,'checks header, status, tools, Website menu and primary action');for(const sample of data.samples)assert.ok(sample.contrast>=4.5,`${sample.selector}: ${sample.text} has contrast ${sample.contrast.toFixed(2)}`);assert.ok(data.focus.width>=3&&data.focus.outline!=='none'&&data.focus.contrast>=3,'keyboard focus has a visible contrasting outline: '+JSON.stringify(data.focus));assert.equal(await review.getAttribute('href'),base+'/releases');assert.equal(await page.getByRole('link',{name:'Create page',exact:true}).getAttribute('href'),base+'/pages/create#design');assert.equal(e.posts.length,0,'reading and opening native menus never mutates');for(const action of await page.locator('.starter-gallery .starter-sample,.starter-replace[open] button').all()){const layout=await action.evaluate(el=>{const s=getComputedStyle(el),r=el.getBoundingClientRect();return{height:r.height,line:parseFloat(s.lineHeight),padding:parseFloat(s.paddingTop)+parseFloat(s.paddingBottom)}});assert.ok(layout.height<=layout.line*4+layout.padding+3,'starter Preview/Apply labels retain readable word layout');}
   if(!empty){const table=page.getByRole('table',{name:'Pages',exact:true});assert.equal(await table.getByRole('columnheader').count(),6);assert.equal(await table.getByRole('rowheader').count(),2);for(const row of await page.locator('.builder-page-row').all()){assert.equal(await row.getByRole('cell').count(),5);for(const cell of await row.getByRole('cell').all()){const ids=(await cell.getAttribute('headers')).split(' ');for(const id of ids)assert.equal(await page.locator('[id="'+id+'"]').count(),1,'cells retain real column and page header associations');}if(width===390){assert.equal(await row.locator('.builder-page-field-label:visible').count(),5);for(const action of await row.getByRole('link').all()){const layout=await action.evaluate(el=>{const s=getComputedStyle(el),r=el.getBoundingClientRect();return{width:r.width,height:r.height,line:parseFloat(s.lineHeight),padding:parseFloat(s.paddingTop)+parseFloat(s.paddingBottom)}});assert.ok(layout.width>=Math.min(150,await row.evaluate(el=>el.getBoundingClientRect().width))-1,'page action has useful word width');assert.ok(layout.height<=layout.line*3+layout.padding+3,'Preview/Copy actions wrap at words rather than letters');}}}}

   if(process.env.BUILDER_PRODUCT_SCREENSHOTS){mkdirSync(process.env.BUILDER_PRODUCT_SCREENSHOTS,{recursive:true});const name=`landing-palette-${width}-${theme}-${empty?'empty':'pages'}-${scale}`;await page.screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,name+'.png'),fullPage:true});writeFileSync(resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,name+'.json'),JSON.stringify(data,null,2)+'\n');await page.locator('form[action$="/templates/apply"]').first().locator('..').screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,name+'-starter.png')});}
  }
 }
 await page.goto(origin+base+'/pages/create');await page.evaluate(()=>document.documentElement.style.fontSize='200%');assert.ok(await page.locator('.builder-authoring .bg-body-tertiary').count()>=2,'native saved asset and image-search panels remain present');const editor=await indexContrast(page);assert.equal(editor.overflow,false,'native editor fits enlarged text');const imageSamples=editor.samples.filter(sample=>sample.selector.startsWith('.builder-authoring'));assert.ok(imageSamples.length>=5,'read real image-search and asset controls');for(const sample of imageSamples)assert.ok(sample.contrast>=4.5,`${sample.text}: native image-panel contrast ${sample.contrast.toFixed(2)}`);assert.equal(e.posts.length,0,'native image-panel inspection never submits');if(process.env.BUILDER_PRODUCT_SCREENSHOTS)await page.locator('.builder-image-search-panel').screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,`native-image-panel-${width}-${theme}-200.png`)});
});


test('First-page gallery offers a different read-only demo for every built-in design', async context => {
    const {page,fixture,posts} = await environment(context,390,'light');
    await fixture({control:'template_catalog',path:base});
    const before = await fixture({control:'empty_pages',path:base});
    await page.goto(origin+base);
    await page.getByRole('link',{name:'Choose a starter design'}).press('Enter');
    await page.getByText('Adding one page leaves other pages from that design out.',{exact:false}).waitFor();
    await page.getByText('Before publishing, add any pages the sample links lead to, or edit those links.',{exact:false}).waitFor();
    const previews = page.locator('.starter-sample');
    assert.equal(await previews.count(),10);
    const titles = new Set();
    for (const link of await previews.all()) {
        const [sample] = await Promise.all([page.waitForEvent('popup'),link.press('Enter')]);
        await sample.waitForLoadState();
        const title = await sample.getByRole('heading',{level:1}).first().innerText();
        assert.ok(title.trim());
        titles.add(title);
        assert.equal(await sample.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        await sample.close();
    }
    assert.equal(titles.size,10);
    assert.equal(posts.length,0);
    const after = await fixture({path:base});
    assert.deepEqual(after.pages,[]);
    assert.equal(after.audits,before.audits);
    assert.equal(after.releaseCount,before.releaseCount);
});

test('Whole-site starter refuses an outdated confirmation and accepts a fresh review without JavaScript', async context => {
    const {page,fixture,posts} = await environment(context,390,'dark',false);
    await fixture({control:'template_catalog',path:base});
    await fixture({control:'empty_pages',path:base});
    await page.goto(origin+base);
    const design = page.getByRole('article',{name:'Restaurant and Cafe Launch'});
    const review = async () => {
        const gallery = page.locator('[data-starter-gallery]');
        if (!await gallery.evaluate(element=>element.open)) await gallery.locator(':scope > summary').press('Enter');
        await design.locator('.starter-replace summary').press('Enter');
        await design.getByRole('checkbox').press('Space');
    };
    const apply = async () => {
        const response = page.waitForResponse(result=>result.url()===origin+base+'/templates/apply');
        await design.getByRole('button',{name:'Apply Site Template'}).press('Enter');
        await response;
    };
    await review();
    const newer = await fixture({method:'POST',path:base+'/pages',form:{
        _csrf:'authoring-release-token',title:'New work in a second tab',slug:'/today',
        content_mode:'blocks',block_stack_json:JSON.stringify([{type:'content',heading:'New work',body:'Saved in another tab.'}]),
    }});
    assert.equal(newer.pages.length,1);
    await apply();
    await page.getByText(/Your pages or site settings changed/).waitFor();
    assert.deepEqual(posts[0].pages,newer.pages);
    assert.equal(posts[0].audits,newer.audits);
    const missing = await fixture({method:'POST',path:base+'/templates/apply',
        form:{_csrf:'authoring-release-token',confirm_replace:'1',template_id:posts[0].form.template_id}});
    assert.equal(missing.headers.Location,base+'#builder-pages');
    assert.deepEqual(missing.pages,newer.pages);
    assert.equal(missing.audits,newer.audits);
    await review();
    await apply();
    await page.getByText(/Template applied. Review the pages/).waitFor();
    assert.deepEqual(posts[1].pages.map(item=>item.slug).sort(),['/','/menu','/reservations']);
    assert.ok(posts[1].pages.every(item=>Number(item.is_published)===0));
    assert.equal(posts[1].releaseCount,newer.releaseCount);
});

for (const [width, theme, scripted] of [[320,'dark',true], [768,'light',false], [1440,'light',true]]) {
 test(`Starter gallery previews and adds one editable page safely at ${width}px`, {timeout:45000}, async context => {
    const {page,fixture,posts} = await environment(context,width,theme,scripted);
    const before = await fixture({control:'template_catalog',path:base});
    await page.goto(origin+base);
    const gallery = page.locator('[data-starter-gallery]');
    const shortcut = page.getByRole('navigation',{name:'Builder tools'}).getByRole('link',{name:'Browse page starters'});
    await shortcut.press('Enter');
    if (!scripted) await gallery.locator(':scope > summary').press('Enter');
    await gallery.locator('article').first().waitFor();
    assert.equal(await gallery.getByRole('article').count(),10);
    assert.equal(await gallery.getByRole('button',{name:'Apply Site Template'}).count(),0);
    const menu = gallery.getByRole('article',{name:'Restaurant and Cafe Launch'});
    const search = gallery.getByRole('searchbox');
    if (process.env.BUILDER_PRODUCT_SCREENSHOTS) {
        mkdirSync(process.env.BUILDER_PRODUCT_SCREENSHOTS,{recursive:true});
        await gallery.scrollIntoViewIfNeeded();
        await gallery.evaluate(element=>element.scrollIntoView({block:'start'}));
        await page.screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,`starter-gallery-${width}.png`)});
    }
    if (scripted) {
        await search.fill('no such starter');
        assert.equal(await gallery.getByRole('article').count(),0);
        assert.match(await gallery.getByRole('status').innerText(),/No matching designs/);
        await gallery.getByRole('button',{name:'Clear search'}).press('Enter');
        assert.equal(await search.evaluate(element=>document.activeElement===element),true);
        assert.equal(await gallery.getByRole('article').count(),10);
        await search.fill('  MENU  cafe ');
        assert.equal(await gallery.getByRole('article').count(),1);
    } else {
        assert.equal(await search.count(),0);
    }
    const disclosure = menu.locator('.starter-replace summary');
    await disclosure.press('Enter');
    const confirmation = menu.getByRole('checkbox');
    assert.equal(await confirmation.evaluate(element=>element.validity.valueMissing),true);
    assert.ok((await menu.locator('form').innerText()).includes('currently '+before.pages.length));
    await confirmation.press('Space');
    assert.equal(await confirmation.isChecked(),true);
    await disclosure.press('Enter');
    if (scripted) {
        await search.fill('fitness');
        await search.fill('menu cafe');
        await disclosure.press('Enter');
        assert.equal(await confirmation.isChecked(),false);
        await disclosure.press('Enter');
    }
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    const [sample] = await Promise.all([page.waitForEvent('popup'),menu.locator('.starter-sample').press('Enter')]);
    await sample.waitForLoadState();
    assert.match(await sample.locator('body').innerText(),/Stay for lunch\./);
    await sample.close();
    await menu.getByRole('link',{name:/^Menu —/}).press('Enter');
    await page.waitForURL(url=>url.pathname===base+'/pages/create' && url.searchParams.has('template_page_id'));
    assert.equal(await page.getByLabel('Title',{exact:true}).inputValue(),'Menu');
    assert.equal(posts.length,0);
    await page.getByLabel('Title',{exact:true}).fill('Our weekend menu');
    await page.locator('#builder-save-button').press('Enter');
    await page.waitForURL(new RegExp(base+'/pages/[0-9]+$'));
    assert.equal(posts.length,1);
    const [saved] = posts;
    assert.equal(saved.pages.length,before.pages.length+1);
    for (const original of before.pages) assert.deepEqual(saved.pages.find(item=>item.id===original.id),original);
    const draft = saved.pages.find(item=>item.title==='Our weekend menu');
    assert.equal(Number(draft.is_published),0);
    assert.match(draft.current_content_json,/menu/i);
    assert.equal(saved.selectedId,before.selectedId);
    assert.equal(saved.releaseCount,before.releaseCount);
 });
}

const fallbackStack = [
 {type:'cards',heading:'Saved services',items:[{heading:'A real service',body:'Saved card description.',image_url:'/uploads/service-10/sample.png',image_alt:'Owner-authored card image',button:{label:'Contact',url:'/contact'}}]},
 {type:'process',heading:'Saved process',steps:[{heading:'Original step',body:'Original saved step body.'}]},
 {type:'testimonials',heading:'Saved quotation',quotes:[{quote:'Synthetic saved quotation.',name:'Fixture participant',role:'Example',image_url:'',image_alt:''}]},
];
async function saveFallback(e,editor){
 const response=e.page.waitForResponse(r=>r.url()===origin+editor&&r.request().method()==='POST');
 await e.page.locator('#builder-save-button').press('Enter');await response;
 await e.page.getByText(/Draft saved/).first().waitFor();await e.page.reload();
}
for(const failure of [
 {name:'without JavaScript',javascript:false,stylesheet:false},
 {name:'with a blocked block script',javascript:true,stylesheet:false},
 {name:'with blocked block script and stylesheet',javascript:true,stylesheet:true},
])test(`saved-stack fallback protects content and saves metadata ${failure.name}`,{timeout:45000},async t=>{
 const e=await environment(t,390,'light',failure.javascript),{page,context,fixture,posts}=e;
 if(failure.javascript)await context.route('**/assets/block-studio.js*',route=>route.abort());
 if(failure.stylesheet)await context.route('**/assets/block-studio.css*',route=>route.abort());
 const created=await fixture({method:'POST',path:base+'/pages',form:{_csrf:'authoring-release-token',title:'Saved fallback page',slug:'/fallback-page',content_mode:'blocks',block_stack_json:JSON.stringify(fallbackStack)}});
 assert.ok([302,303].includes(created.status));const editor=created.headers.Location;await page.goto(origin+editor);
 const canonical=await page.locator('[data-stack-input]').inputValue();assert.deepEqual(JSON.parse(canonical).map(block=>block.type),['cards','process','testimonials']);
 assert.equal(await page.locator('#builder-stack-fallback').isVisible(),true,'guidance is server rendered for script failure too');
 assert.equal(await page.locator('#block-studio').isHidden(),true);assert.equal(await page.locator('[data-builder-content-link]').getAttribute('href'),'#builder-stack-fallback');
 assert.equal(await page.locator('[data-builder-legacy-content]').count(),6);
 for(const group of await page.locator('[data-builder-legacy-content]').all()){assert.notEqual(await group.getAttribute('disabled'),null);assert.notEqual(await group.getAttribute('hidden'),null);assert.equal(await group.isVisible(),false);}
 assert.equal(await page.locator('#builder-content-body').isEnabled(),false,'unsupported text cannot be authored and discarded');
 assert.equal(await page.locator('[data-stack-input]').isEnabled(),true,'canonical JSON remains a successful form control');
 const keys=await page.locator('#builder-editor-form').evaluate(form=>[...new FormData(form).keys()]);assert.ok(keys.includes('title')&&keys.includes('accent_color')&&keys.includes('block_stack_json'));assert.equal(keys.includes('content_body'),false);
 for(const field of [page.getByLabel('Title',{exact:true}),page.getByLabel('Accent color',{exact:true})]){assert.equal(await field.isEnabled(),true);assert.equal(await field.evaluate(el=>el.closest('[data-builder-legacy-content]')===null),true);}
 await page.getByLabel('Title',{exact:true}).fill('Metadata still saves '+failure.name);
 await saveFallback(e,editor);assert.equal(posts.length,1);assert.ok([200,302,303].includes(posts[0].status));assert.equal(posts[0].form.block_stack_json,canonical);assert.equal(Object.hasOwn(posts[0].form,'content_body'),false);assert.equal(await page.getByLabel('Title',{exact:true}).inputValue(),'Metadata still saves '+failure.name);assert.equal(await page.locator('[data-stack-input]').inputValue(),canonical,'metadata-only save preserves exact blocks');
 await page.locator('.builder-secondary>summary').press('Enter');await page.getByLabel('SEO title',{exact:true}).fill('Preserved search title');await page.getByLabel('Accent color',{exact:true}).fill('#3a6b42');
 await saveFallback(e,editor);assert.equal(posts.length,2);assert.ok([200,302,303].includes(posts[1].status));assert.equal(posts[1].form.block_stack_json,canonical);assert.equal(Object.hasOwn(posts[1].form,'content_body'),false);
 assert.equal(await page.locator('[data-stack-input]').inputValue(),canonical,'separate appearance save preserves all nested copy, links, photos and authored alt');
 assert.equal(await page.getByLabel('Title',{exact:true}).inputValue(),'Metadata still saves '+failure.name);assert.equal(await page.getByLabel('SEO title',{exact:true}).inputValue(),'Preserved search title');assert.equal(await page.getByLabel('Accent color',{exact:true}).inputValue(),'#3a6b42');assert.equal(await page.locator('#builder-stack-fallback').isVisible(),true);assert.equal(posts[0].selectedId,null);assert.equal(posts[0].releaseCount,0);
 if(process.env.BUILDER_PRODUCT_SCREENSHOTS){mkdirSync(process.env.BUILDER_PRODUCT_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,'saved-fallback-'+failure.name.replaceAll(' ','-')+'.png'),fullPage:true});}
 // This original fixture page has the legacy schema, so native content remains editable.
 await page.goto(origin+base+'/pages/1');assert.equal(await page.locator('#builder-stack-fallback').count(),0);const native=page.locator('#builder-content-body');assert.equal(await native.isVisible(),true);assert.equal(await native.isEnabled(),true);assert.equal(await page.locator('[data-stack-mode]').inputValue(),'');
 await native.fill('Legacy content remains editable '+failure.name);await saveFallback(e,base+'/pages/1');assert.equal(await native.inputValue(),'Legacy content remains editable '+failure.name);assert.equal(posts.length,3);assert.equal(posts[2].selectedId,null);assert.equal(posts[2].releaseCount,0);
});


test('native mobile Site tools downloads current authored content after a metadata save without changing the website',{timeout:45000},async t=>{
 const e=await environment(t,390,'light',false),{page,fixture,posts,exports}=e;
 const unicodeTitle='頁'.repeat(255),unicodeSeo='🌱'.repeat(255),unicodeDescription='説明'.repeat(3000);
 const unicodeStack=JSON.stringify(Array.from({length:15},()=>({type:'content',heading:'保存された本文',body:'界'.repeat(5000),image_url:''})));
 assert.ok(Buffer.byteLength(unicodeStack,'utf8')<262144,'submitted authored stack fits the existing POST budget');
 const unicodeSave=await fixture({method:'POST',path:base+'/pages',form:{_csrf:'authoring-release-token',title:unicodeTitle,slug:'/unicode-reference',seo_title:unicodeSeo,seo_description:unicodeDescription,content_mode:'blocks',block_stack_json:unicodeStack}});
 assert.ok([302,303].includes(unicodeSave.status),'real authoring accepts the CJK/emoji metadata and block content');
 const unicodeSource=unicodeSave.pages.find(item=>item.slug==='/unicode-reference');assert.ok(unicodeSource);
 assert.ok(Buffer.byteLength(unicodeSource.current_content_json,'utf8')>262144,'canonical saved Unicode JSON legitimately exceeds the POST byte budget');
 const unicodeContent=JSON.parse(unicodeSource.current_content_json);
 const created=await fixture({method:'POST',path:base+'/pages',form:{_csrf:'authoring-release-token',title:'Saved content reference',slug:'/content-reference',content_mode:'blocks',block_stack_json:JSON.stringify(fallbackStack)}});
 assert.ok([302,303].includes(created.status));const editor=created.headers.Location;
 await page.goto(origin+editor);const canonical=JSON.parse(await page.locator('[data-stack-input]').inputValue());
 assert.deepEqual(canonical.map(block=>block.type),['cards','process','testimonials']);
 await page.getByLabel('Title',{exact:true}).fill('Latest saved content reference');
 await page.locator('.builder-secondary>summary').press('Enter');
 await page.getByLabel('SEO title',{exact:true}).fill('Latest saved search title');
 await page.getByLabel('Accent color',{exact:true}).fill('#3a6b42');
 await saveFallback(e,editor);
 assert.equal(posts.length,1);assert.ok([200,302,303].includes(posts[0].status));
 assert.deepEqual(JSON.parse(await page.locator('[data-stack-input]').inputValue()),canonical,'metadata and appearance save retains every nested block');
 await page.goto(origin+base);
 const before=await fixture({path:base});
 const tools=page.locator('.builder-tools-panel');assert.equal(await tools.evaluate(element=>element.open),false);
 const summary=tools.locator(':scope>summary');await summary.scrollIntoViewIfNeeded();for(let i=0;i<150&&!await summary.evaluate(element=>element===document.activeElement);i++)await page.keyboard.press('Tab');assert.equal(await summary.evaluate(element=>element===document.activeElement),true,'native Tab reaches existing Site tools disclosure');await page.keyboard.press('Enter');assert.equal(await tools.evaluate(element=>element.open),true);
 const guidance=page.locator('#builder-content-download');
 assert.match(await guidance.innerText(),/access rules are not included/i);
 assert.match(await guidance.innerText(),/not.{0,40}backup/i);
 assert.match(await guidance.innerText(),/images|media|files/i);
 const action=guidance.getByRole('link',{name:'Download saved content (JSON)',exact:true});
 assert.equal(await action.getAttribute('href'),base+'/content-export');
 assert.ok((await action.boundingBox()).height>=44);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 if(process.env.BUILDER_PRODUCT_SCREENSHOTS){mkdirSync(process.env.BUILDER_PRODUCT_SCREENSHOTS,{recursive:true});await guidance.screenshot({path:resolve(process.env.BUILDER_PRODUCT_SCREENSHOTS,'native-content-download-390.png')});}
 const [download]=await Promise.all([page.waitForEvent('download'),keyboard(page,action)]);
 assert.equal(await download.failure(),null);assert.equal(download.suggestedFilename(),'sitecritter-builder-content.json');
 const bytes=readFileSync(await download.path()),payload=JSON.parse(bytes.toString('utf8'));
 assert.equal(exports.length,1);const response=exports[0];assert.equal(response.status,200);
 assert.match(response.headers['Content-Type'],/^application\/json;\s*charset=utf-8$/i);
 assert.equal(response.headers['Cache-Control'],'private, no-store');assert.equal(response.headers['X-Content-Type-Options'],'nosniff');
 assert.match(response.headers['Content-Disposition'],/^attachment;\s*filename="sitecritter-builder-content\.json"$/);
 assert.deepEqual(bytes,Buffer.from(response.bodyBase64,'base64'),'native downloaded bytes are the complete actual controller response');
 assert.equal(payload.format,'sitecritter-builder-content');assert.equal(payload.version,1);
 assert.equal(payload.access_rules_included,false);
 for(const forbidden of ['service','customer','account','assets','inbox','support','revisions'])assert.equal(Object.hasOwn(payload,forbidden),false);
 const saved=payload.pages.find(item=>item.slug==='/content-reference');assert.ok(saved);
 assert.equal(saved.title,'Latest saved content reference');assert.equal(saved.seo_title,'Latest saved search title');
 assert.deepEqual(saved.content.sections,canonical,'export preserves authored nested images, alt, actions, quotations, process and styles');
 assert.equal(saved.content.theme.accent,'#3a6b42');
 const unicodeExport=payload.pages.find(item=>item.slug==='/unicode-reference');assert.ok(unicodeExport);
 assert.equal(unicodeExport.title,unicodeTitle);assert.equal(unicodeExport.seo_title,unicodeSeo);assert.equal(unicodeExport.seo_description,unicodeDescription);
 assert.equal(unicodeContent.hide_from_navigation,false,'saved draft stores its default navigation preference');
 assert.deepEqual(unicodeExport.content,{version:unicodeContent.version,theme:unicodeContent.theme,sections:unicodeContent.sections},
  'actual attachment preserves all authored Unicode content while excluding operational page settings');
 assert.deepEqual(Object.keys(saved.content).sort(),['sections','theme','version']);
 assert.deepEqual(Object.keys(saved).sort(),['content','is_homepage','seo_description','seo_title','slug','title']);
 assert.doesNotMatch(bytes.toString(),/authoring-release-token|Private library metadata/);
 const after=await fixture({path:base});
 assert.equal(after.audits,before.audits);assert.equal(after.releaseCount,before.releaseCount);assert.equal(after.selectedId,before.selectedId);
 assert.deepEqual(after.pages,before.pages,'reading an attachment never creates or updates a draft revision');
 assert.equal(posts.length,1,'only the deliberate metadata save mutates');assert.equal(new URL(page.url()).pathname,base,'native attachment leaves the Site tools screen usable');
 await fixture({control:'revoke_role',path:base});await page.reload();
 assert.equal(await page.locator('#builder-content-download').getByRole('link',{name:'Download saved content (JSON)',exact:true}).count(),0,'current role revocation removes the unavailable download action');
 const denied=await fixture({path:base+'/content-export'});assert.equal(denied.status,403);assert.equal(Object.hasOwn(denied.headers,'Content-Disposition'),false,'revoked access never returns a partial attachment');
 assert.equal(denied.headers['Cache-Control'],'private, no-store');assert.equal(denied.headers['X-Content-Type-Options'],'nosniff');
});

import {registerPricingCases} from './builder-pricing-cases.mjs';
registerPricingCases({test,environment,newPage,addBlock,keyboard,geometry,origin,base});
