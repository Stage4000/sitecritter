import {libraryPaths,registerBuilderAuthoredEditorTests} from './builder-authored-editor-cases.mjs';
import {registerBuilderHeroEditorTests} from './builder-hero-editor-cases.mjs';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';import {once} from 'node:events';import {createInterface} from 'node:readline';
import {readFileSync,mkdirSync} from 'node:fs';import {resolve} from 'node:path';import {fileURLToPath,pathToFileURL} from 'node:url';import {test,before,after} from 'node:test';
import {registerBuilderContributionTests} from './builder-contribution-cases.mjs';
import {registerBuilderHistoryTests} from './builder-undo-history-cases.mjs';
import {registerSavedSectionTests} from './builder-saved-section-cases.mjs';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const root=fileURLToPath(new URL('../..',import.meta.url)),origin='https://platform.example.test',builder='/services/10/builder',base=builder+'/sections';let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});after(async()=>{await browser?.close();});
async function environment(t,width=390,theme='light',javascript=false,syntheticCatalog=false){
 const child=spawn(process.env.PHP_BINARY||'php',[resolve(root,'tests/Browser/builder-section-library-fixture.php')]);const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();let stderr='',pending=Promise.resolve();child.stderr.on('data',v=>stderr+=v);const complete=once(child,'exit');const ready=JSON.parse((await lines.next()).value);assert.equal(ready.ready,true);
 const fixture=input=>{const next=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);const result=JSON.parse(line.value);return{...result,body:Buffer.from(result.bodyBase64,'base64').toString('utf8')};});pending=next.catch(()=>{});return next;};
 const context=await browser.newContext({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled:javascript}),responses=[],posts=[],errors=[],unexpected=[],controls={previewGate:null};
 t.after(async()=>{await context.close();await pending;child.stdin.end();assert.equal((await complete)[0],0,stderr);assert.equal(stderr,'');assert.deepEqual(errors,[]);assert.deepEqual(unexpected,[]);});
 await context.route('**/*',async route=>{const request=route.request(),url=new URL(request.url());if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
 if(url.origin!==origin){unexpected.push(url.href);return route.abort();}
 if(request.method()==='GET' && url.pathname==='/assets/builder-canvas-local-photos.js'){
  return route.fulfill({contentType:'text/javascript',body:readFileSync(resolve(root,'public/assets/builder-canvas-local-photos.js'))});
 }
 if(request.method()==='GET'&&url.pathname==='/assets/builder-gallery-comparison.css')return route.fulfill({contentType:'text/css',body:readFileSync(resolve(root,'public','.'+url.pathname))});
 if(['/assets/builder-release-pages.css','/assets/builder-release-pages.js','/assets/builder-release-choices.js',
  '/assets/builder-website-preview.css','/assets/builder-website-preview.js','/assets/builder-website-document.js','/assets/builder-site-icon.js','/assets/builder-website-devices.js','/assets/builder-website-blocks.js','/assets/builder-website-links.js','/assets/builder-canvas-preview-controls.js','/assets/builder-canvas-preview.js'].includes(url.pathname)){
  return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body:readFileSync(resolve(root,'public','.'+url.pathname))});
 }
 if (['/assets/builder-page-copy.css', '/assets/builder-page-copy.js', '/assets/builder-page-address.js'].includes(url.pathname)) {
  return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
   body: readFileSync(resolve(root, 'public', '.' + url.pathname))});
 }
 if(syntheticCatalog&&url.pathname==='/assets/block-studio.js'){
  const js=readFileSync(resolve(root,'public/assets/block-studio.js'),'utf8');
  const entries=Array.from({length:1000},(_,i)=>['content','Synthetic '+String(i+1).padStart(4,'0'),'Stress example only','text',{heading:'Synthetic '+String(i+1).padStart(4,'0'),body:'Fixture only.'}]);
  return route.fulfill({contentType:'text/javascript',body:js.replace('    const catalog = presets.map','    presets.push(...'+JSON.stringify(entries)+');\n    const catalog = presets.map')});
 }
 if(/^\/assets\/(?:app\.css|panel-product\.css|block-studio\.(?:css|js)|builder-sections\.(?:css|js)|builder-draft-save\.js|builder-starter-reset\.js|media-picker\.js|sitecritter-guide-mascot\.webp|scenes\/sitecritter-(?:builder|release)-scene-v1-640\.webp|builder-demos\/(?:studio-hero|auto-detail|stay-hero|table-detail)-thumb\.webp)$/.test(url.pathname))return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':'image/webp',body:readFileSync(resolve(root,'public','.'+url.pathname))});
 if (request.method() === 'GET' && ['/assets/builder-listing-editor.css', '/assets/builder-listing-editor.js'].includes(url.pathname)) {
  return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'text/javascript',
   body: readFileSync(resolve(root, 'public', '.' + url.pathname))});
 }
 if(libraryPaths.includes(url.pathname)||/^\/assets\/builder-demos\/block-layouts-[1-9]\d*\.webp$/.test(url.pathname))return route.fulfill({contentType:'image/webp',body:readFileSync(resolve(root,'public','.'+url.pathname))});
 // Firefox preloads native page styles even with scripts disabled. Serve
 // only the local editor assets requested on this path.
 if(!javascript && request.method() === 'GET' && [
  '/assets/builder-layout-comparison.css', '/assets/builder-canvas-store.css', '/assets/media-photo-queue.css',
  '/assets/builder-canvas-inspect.css', '/assets/builder-canvas-footer.css', '/assets/builder-canvas-history-text.css',
  '/assets/builder-canvas-framing.css', '/assets/builder-canvas-web-photo.css', '/assets/scenes/sitecritter-guide-red-v2-512.webp',
 ].includes(url.pathname)) {
  return route.fulfill({contentType: url.pathname.endsWith('.css') ? 'text/css' : 'image/webp',
   body: readFileSync(resolve(root, 'public', '.' + url.pathname))});
 }
 if (request.method() === 'GET' && url.pathname === '/assets/builder-visitor-paths.css') {
     return route.fulfill({contentType: 'text/css', body: readFileSync(resolve(root, 'public/assets/builder-visitor-paths.css'))});
 }
 if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
 if(url.pathname!==ready.photo&&!/^\/services\/(?:10|11)\/builder(?:\/sections(?:\/download|\/capture|\/receipts\/[a-f0-9]{64}|\/[1-9][0-9]*(?:\/preview)?)?|\/pages\/(?:create|[1-9][0-9]*(?:\/preview)?)|\/releases)?$/.test(url.pathname)){unexpected.push(url.href);return route.abort();}
 if(controls.previewGate && url.pathname.endsWith('/preview') && url.searchParams.has('revision')){
  const gate=controls.previewGate;controls.previewGate=null;await gate;
 }
 const input=url.pathname===ready.photo?{photo:true}:{method:request.method(),path:url.pathname+url.search,formEncoded:request.postData()||'',headers:{HTTP_ACCEPT:request.headers().accept||'',HTTP_X_REQUESTED_WITH:request.headers()['x-requested-with']||''}};
 const response=await fixture(input),record={...input,response};responses.push(record);if(request.method()==='POST')posts.push(record);
 if(response.headers.Location){const next=new URL(response.headers.Location,url);assert.equal(next.origin,origin);return route.fulfill({status:200,headers:{refresh:'0; url='+next.href},body:''});}
 return route.fulfill({status:response.status,headers:response.headers,body:Buffer.from(response.bodyBase64,'base64')});});
 const page=await context.newPage();page.on('pageerror',error=>errors.push(error.message));page.setDefaultTimeout(7000);return{page,context,fixture,responses,posts,ready,width,theme,controls};
}
async function tabTo(page,target,large=true){await target.scrollIntoViewIfNeeded();for(let n=0;n<180&&!await target.evaluate(e=>e===document.activeElement);n++)await page.keyboard.press('Tab');assert.equal(await target.evaluate(e=>e===document.activeElement),true,'native keyboard reaches task control');if(large)assert.ok((await target.boundingBox()).height>=44,'task target at least44px');}
async function keyboard(page,target,large=true){await tabTo(page,target,large);await page.keyboard.press('Enter');}
async function shot(e,name){assert.equal(await e.page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'workflow fits the page width');if(process.env.BUILDER_SECTION_SCREENSHOTS){mkdirSync(process.env.BUILDER_SECTION_SCREENSHOTS,{recursive:true});await e.page.screenshot({path:resolve(process.env.BUILDER_SECTION_SCREENSHOTS,`${name}-${e.width}-${e.theme}.png`),fullPage:true});}}
async function selectCapture(e,position=0){await e.page.goto(origin+base);await keyboard(e.page,e.page.getByRole('link',{name:'Save a section',exact:true}));const legacy=e.page.locator('.section-card').filter({has:e.page.getByRole('heading',{name:'Legacy information',exact:true})});assert.equal(await legacy.getByRole('link').count(),0,'legacy source is explained without a doomed capture action');await keyboard(e.page,e.page.getByRole('link',{name:'Choose sections from Home',exact:true}));await keyboard(e.page,e.page.getByRole('link',{name:'Review this section '+(position+1),exact:true}));await e.page.getByRole('heading',{name:'Review your saved section',exact:true}).waitFor();}
async function capture(e,name='Our reusable services',position=0){await selectCapture(e,position);await e.page.getByLabel('Section name',{exact:true}).fill(name);const checkbox=e.page.getByRole('checkbox',{name:'I want to save this section from the displayed saved revision.',exact:true});await tabTo(e.page,checkbox,false);await e.page.keyboard.press('Space');await keyboard(e.page,e.page.getByRole('button',{name:'Save section to library',exact:true}));await e.page.getByRole('heading',{name:'Section saved to My sections',exact:true}).waitFor();const post=e.posts.at(-1);assert.equal(post.response.status,303);return post;}
test('native keyboard downloads a private read-only section reference',async t=>{
 const e=await environment(t,390,'light');await e.page.goto(origin+base);
 const before=await e.fixture({path:base});const link=e.page.getByRole('link',{name:'Download My sections reference (JSON)',exact:true});
 await tabTo(e.page,link);const download=e.page.waitForEvent('download');await e.page.keyboard.press('Enter');const file=await download;
 assert.equal(file.suggestedFilename(),'sitecritter-sections-reference.json');
 const record=e.responses.findLast(r=>r.path===base+'/download');assert.equal(record.response.status,200);
 assert.deepEqual(JSON.parse(record.response.body),{schema:1,kind:'sitecritter-section-reference',sections:[]});
 assert.deepEqual((await e.fixture({path:base})).state,before.state);
});
async function openLibraryPicker(e){await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'My sections',exact:true}));await e.page.getByRole('button',{name:/Our reusable services/}).waitFor();await keyboard(e.page,e.page.getByRole('button',{name:/Our reusable services/}));await e.page.getByRole('button',{name:'Insert section into draft',exact:true}).waitFor();}
for(const[width,theme]of[[390,'light'],[1440,'dark']])test(`native library capture preview rename delete and historical receipt ${width} ${theme}`,async t=>{
 const e=await environment(t,width,theme);const before=await e.fixture({path:base});await selectCapture(e);const preview=e.page.frameLocator('iframe[title="Saved section preview"]');await preview.getByRole('heading',{name:'Planning',exact:true}).waitFor();assert.equal(await preview.getByAltText('Authored planning photo',{exact:true}).evaluate(i=>i.complete&&i.naturalWidth===160),true);
 const selected=await e.fixture({path:base});assert.deepEqual(selected.state,before.state,'choosing and previewing save no source, library or public release');await shot(e,'capture');
 await e.page.getByLabel('Section name',{exact:true}).fill('Reusable services 界');const confirmation=e.page.getByRole('checkbox');await tabTo(e.page,confirmation,false);await e.page.keyboard.press('Space');await keyboard(e.page,e.page.getByRole('button',{name:'Save section to library',exact:true}));await e.page.getByRole('heading',{name:'Section saved to My sections',exact:true}).waitFor();const captured=e.posts.at(-1);assert.equal(captured.response.status,303);assert.equal(captured.response.state.sections,1);assert.equal(captured.response.state.revisions,before.state.revisions);assert.equal(captured.response.state.releases,0);
 if(width===390){await keyboard(e.page,e.page.getByRole('link',{name:'Return to My sections',exact:true}));await e.page.getByLabel('Find a saved section',{exact:true}).fill('No matching section');await keyboard(e.page,e.page.getByRole('button',{name:'Search sections',exact:true}));await e.page.getByRole('heading',{name:'No sections match',exact:true}).waitFor();await e.page.getByLabel('Find a saved section',{exact:true}).fill('Reusable services 界');await keyboard(e.page,e.page.getByRole('button',{name:'Search sections',exact:true}));await keyboard(e.page,e.page.getByRole('link',{name:'Preview and manage Reusable services 界',exact:true}));}else await keyboard(e.page,e.page.getByRole('link',{name:'Open saved section',exact:true}));await e.page.getByRole('heading',{name:'Reusable services 界',exact:true}).waitFor();if(theme==='dark')await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');await shot(e,'detail');
 const rename=e.page.locator('details').filter({has:e.page.getByText('Rename this library entry',{exact:true})});await keyboard(e.page,rename.locator(':scope>summary'));await rename.getByLabel('Section name',{exact:true}).fill('Renamed 界');await keyboard(e.page,rename.getByRole('button',{name:'Save section name',exact:true}));await e.page.getByRole('heading',{name:'Section name saved',exact:true}).waitFor();await keyboard(e.page,e.page.getByRole('link',{name:'Open saved section',exact:true}));await e.page.getByRole('heading',{name:'Renamed 界',exact:true}).waitFor();
 const deletion=e.page.locator('details').filter({has:e.page.getByText('Delete this library entry',{exact:true})});await keyboard(e.page,deletion.locator(':scope>summary'));const count=e.posts.length;await keyboard(e.page,deletion.getByRole('button',{name:'Delete library entry',exact:true}));assert.equal(e.posts.length,count,'native confirmation prevents accidental delete');await tabTo(e.page,deletion.getByRole('checkbox'),false);await e.page.keyboard.press('Space');await keyboard(e.page,deletion.getByRole('button',{name:'Delete library entry',exact:true}));await e.page.getByRole('heading',{name:'Library entry deleted',exact:true}).waitFor();assert.equal(e.posts.at(-1).response.state.sections,0);assert.equal(e.posts.at(-1).response.state.revisions,before.state.revisions);
 const original=await e.fixture({path:captured.response.headers.Location});assert.equal(original.status,200);assert.match(original.body,/Section saved to My sections/);assert.equal(original.state.sections,0,'historical receipt never recreates deleted content');const replay=await e.fixture({method:'POST',path:base+'/capture',formEncoded:captured.formEncoded});assert.equal(replay.status,303);assert.deepEqual(replay.state,original.state,'explicit exact retry returns original receipt without recreating the deleted section');await shot(e,'deleted');
});
test('author save capture then insert into dirty draft without saving or changing the source',async t=>{
 const e=await environment(t,390,'light',true);await e.page.goto(origin+builder+'/pages/'+e.ready.home);await e.page.locator('#block-studio').waitFor({state:'visible'});await e.page.getByLabel('Card 1 description',{exact:true}).fill('Updated saved authoring content 界');const saving=e.page.waitForResponse(r=>r.url()===origin+builder+'/pages/'+e.ready.home&&r.request().method()==='POST');await keyboard(e.page,e.page.locator('#builder-save-button'));await saving;await e.page.getByText(/Draft saved/).first().waitFor();
 await capture(e);await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});await e.page.getByLabel('Title',{exact:true}).fill('Contact with retained newer edits');const before=await e.fixture({path:base});const original=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());await openLibraryPicker(e);await keyboard(e.page,e.page.getByRole('button',{name:'Insert section into draft',exact:true}));const inserted=JSON.parse(await e.page.locator('[data-stack-input]').inputValue());assert.deepEqual(inserted.slice(0,-1),original);assert.equal(inserted.at(-1).items[0].body,'Updated saved authoring content 界');assert.equal(inserted.at(-1).items[0].image_alt,'Authored planning photo');assert.deepEqual(inserted.at(-1).style,{layout:'split',tone:'tint',spacing:'roomy'});assert.equal(await e.page.getByLabel('Title',{exact:true}).inputValue(),'Contact with retained newer edits');assert.deepEqual((await e.fixture({path:base})).state,before.state,'insertion changes only current unsaved AST');await shot(e,'inserted');
 const response=e.page.waitForResponse(r=>r.url()===origin+builder+'/pages/'+e.ready.contact&&r.request().method()==='POST');await keyboard(e.page,e.page.locator('#builder-save-button'));await response;await e.page.getByText(/Draft saved/).first().waitFor();await e.page.goto(origin+builder+'/pages/'+e.ready.contact+'/preview');await e.page.getByText('Updated saved authoring content 界',{exact:true}).waitFor();
 const insertedPhoto=e.page.getByAltText('Authored planning photo',{exact:true});
 await insertedPhoto.waitFor({state:'visible'});
 await insertedPhoto.evaluate(image=>image.decode());
 assert.equal(await insertedPhoto.evaluate(image=>image.complete&&image.naturalWidth===160),true);
 const source=await e.fixture({path:builder+'/pages/'+e.ready.home+'/preview'});assert.match(source.body,/Updated saved authoring content/);assert.equal(source.state.sections,1);assert.equal(source.state.pages.find(p=>Number(p.id)===e.ready.home).current_revision_id,before.state.pages.find(p=>Number(p.id)===e.ready.home).current_revision_id,'saving an inserted copy leaves source revision unchanged');assert.equal(source.state.releases,0,'page save and preview do not publish');
 await e.page.goto(origin+builder+'/releases');await e.page.getByRole('button',{name:'Publish checked release',exact:true}).waitFor();const approval=e.page.getByRole('checkbox',{name:'I approve selecting this reviewed release.',exact:true});await tabTo(e.page,approval,false);await e.page.keyboard.press('Space');await keyboard(e.page,e.page.getByRole('button',{name:'Publish checked release',exact:true}));await e.page.getByRole('status').first().waitFor();const canonical=await e.fixture({public:true,path:'/contact',method:'GET'});assert.equal(canonical.status,308);assert.equal(canonical.headers.Location,'https://site.customer-1.invalid/contact/','existing public routing keeps its admitted origin and canonical trailing slash');const delivered=await e.fixture({public:true,path:new URL(canonical.headers.Location).pathname,method:'GET'});assert.equal(delivered.status,200);assert.match(delivered.body,/Updated saved authoring content/);assert.match(delivered.body,/Authored planning photo/);const head=await e.fixture({public:true,path:'/contact/',method:'HEAD'});assert.equal(head.status,200);assert.equal(head.body,'');
 const libraryData=JSON.parse((await e.fixture({path:base+'?format=json'})).body);const savedSection=libraryData.sections[0];const publishedState=await e.fixture({path:base});await e.page.goto(origin+base+'/'+savedSection.id);const remove=e.page.locator('details').filter({has:e.page.getByText('Delete this library entry',{exact:true})});await keyboard(e.page,remove.locator(':scope>summary'));await tabTo(e.page,remove.getByRole('checkbox'),false);await e.page.keyboard.press('Space');await keyboard(e.page,remove.getByRole('button',{name:'Delete library entry',exact:true}));await e.page.getByRole('heading',{name:'Library entry deleted',exact:true}).waitFor();const afterDelete=await e.fixture({public:true,path:'/contact/',method:'GET'});assert.equal(afterDelete.status,200);assert.match(afterDelete.body,/Updated saved authoring content/);assert.deepEqual(afterDelete.state.pages,publishedState.state.pages,'deleting library entry leaves saved page copies unchanged');assert.equal(afterDelete.state.releases,publishedState.state.releases,'deleting library entry leaves public selection unchanged');assert.equal(afterDelete.state.sections,0);
});
test('stale capture and disappeared owned photo refuse without replacing retained inputs or creating library content',async t=>{
 const e=await environment(t);await selectCapture(e);await e.page.getByLabel('Section name',{exact:true}).fill('Keep this section name 界');
 const form=e.page.locator('form[action="'+base+'/capture"]');const fields=await form.evaluate(f=>Object.fromEntries(new FormData(f)));fields._csrf='section-library-token';fields.source_revision=String(Number(fields.source_revision)+100);fields.confirm='1';const denied=await e.fixture({method:'POST',path:base+'/capture',form:fields});assert.equal(denied.status,409);assert.equal(denied.state.sections,0);assert.ok(denied.body.includes('Keep this section name 界'));
 await e.fixture({control:'delete_photo'});await tabTo(e.page,e.page.getByRole('checkbox'),false);await e.page.keyboard.press('Space');await keyboard(e.page,e.page.getByRole('button',{name:'Save section to library',exact:true}));await e.page.getByRole('alert').first().waitFor();assert.ok([409,422].includes(e.posts.at(-1).response.status));assert.equal(e.posts.at(-1).response.state.sections,0);assert.match(await e.page.locator('main').innerText(),/Keep this section name/);await shot(e,'retained');
});
test('direct owner privacy fences and stale library revision never load another section',async t=>{
 const e=await environment(t,390,'light',true);await capture(e);const listing=await e.fixture({path:base+'?format=json'}),data=JSON.parse(listing.body),section=data.sections[0];assert.equal(data.ok,true);
 const stale=await e.fixture({path:base+'/'+section.id+'?format=json&revision=999'});assert.equal(stale.status,409);assert.equal(JSON.parse(stale.body).ok,false);
 for(const args of [{actor:2,path:base+'?format=json'},{actor:3,path:base+'?format=json'},{actor:1,path:base.replace('/10/','/11/')+'?format=json'},{actor:1,control:'support_null',path:base+'?format=json'}]){const denied=await e.fixture(args);assert.ok([403,404].includes(denied.status),JSON.stringify({args,status:denied.status}));assert.equal(denied.body.includes('Authored planning details'),false);}
 await e.fixture({actor:1,control:'clear_support'});await e.fixture({control:'delete_photo'});await e.page.goto(origin+base+'/'+section.id);await e.page.getByRole('heading',{name:'Preview and insertion are unavailable',exact:true}).waitFor();assert.equal(await e.page.locator('iframe[title="Saved section preview"]').count(),0);assert.equal(await e.page.getByText('Rename this library entry',{exact:true}).count(),1);assert.equal(await e.page.getByText('Delete this library entry',{exact:true}).count(),1);const missing=await e.fixture({path:base+'/'+section.id+'?format=json&revision='+section.revision});assert.ok([409,422].includes(missing.status),'missing media blocks actual content loading');await e.fixture({control:'restore_photo'});await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});assert.equal(await e.page.getByRole('link',{name:'Open My sections in another tab',exact:true}).count(),1);await e.fixture({control:'support_null'});await e.page.reload();assert.equal(await e.page.getByRole('link',{name:'Open My sections in another tab',exact:true}).count(),0);assert.equal(await e.page.getByRole('button',{name:'My sections',exact:true}).count(),0);
});
test('full draft refuses insertion and keeps pending section and unsaved metadata',async t=>{
 const e=await environment(t,390,'light',true);await capture(e);await e.fixture({control:'fill_stack'});await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});await e.page.getByLabel('Title',{exact:true}).fill('Keep my unsaved title');const before=await e.page.locator('[data-stack-input]').inputValue();await openLibraryPicker(e);await keyboard(e.page,e.page.getByRole('button',{name:'Insert section into draft',exact:true}));await e.page.getByText('This page already has 30 blocks. Remove one before inserting. Your selected section and draft are kept.',{exact:true}).waitFor();assert.equal(await e.page.locator('[data-stack-input]').inputValue(),before);assert.equal(await e.page.getByLabel('Title',{exact:true}).inputValue(),'Keep my unsaved title');assert.equal(await e.page.getByRole('button',{name:'Insert section into draft',exact:true}).isVisible(),true);await shot(e,'limit');
});

test('existing contact form refuses a second form and a protected target refuses public-only section content',async t=>{
 const e=await environment(t,390,'light',true);await capture(e,'Our reusable services',2);await e.page.goto(origin+builder+'/pages/'+e.ready.home);await e.page.locator('#block-studio').waitFor({state:'visible'});const before=await e.page.locator('[data-stack-input]').inputValue();await openLibraryPicker(e);await keyboard(e.page,e.page.getByRole('button',{name:'Insert section into draft',exact:true}));await e.page.getByText('This page already has a contact form. Remove it before inserting another. Your selected section and draft are kept.',{exact:true}).waitFor();assert.equal(await e.page.locator('[data-stack-input]').inputValue(),before);
 await capture(e,'Our reusable services',0);await e.page.goto(origin+builder+'/pages/'+e.ready.contact);await e.page.locator('#block-studio').waitFor({state:'visible'});await e.page.getByLabel('Who can see this?',{exact:true}).selectOption('members');const protectedBefore=await e.page.locator('[data-stack-input]').inputValue();await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));await keyboard(e.page,e.page.getByRole('button',{name:'My sections',exact:true}));const cards=e.page.getByRole('button',{name:/Our reusable services.*Service cards/});await cards.waitFor();await keyboard(e.page,cards);await keyboard(e.page,e.page.getByRole('button',{name:'Insert section into draft',exact:true}));await e.page.getByText('This section has public-only images, links or a contact form. It cannot be inserted into a members-only page. Your draft is kept.',{exact:true}).waitFor();assert.equal(await e.page.locator('[data-stack-input]').inputValue(),protectedBefore);assert.equal(await e.page.getByLabel('Who can see this?',{exact:true}).inputValue(),'members');
});


test('actual saved section preview keeps blue card actions readable and process copy full width on phone at enlarged text',async t=>{
 const e=await environment(t);
 for(const tone of ['light','tint']){
  await e.fixture({control:'card_tone',tone});await capture(e,'Blue '+tone+' cards');const listing=JSON.parse((await e.fixture({path:base+'?format=json'})).body);const section=listing.sections.find(item=>item.name==='Blue '+tone+' cards');await e.page.goto(origin+base+'/'+section.id+'/preview?revision='+section.revision);const action=e.page.locator('.builder-entry-action');await action.waitFor();await tabTo(e.page,action);const metrics=await e.page.evaluate(()=>{const rgb=s=>(s.match(/[\d.]+/g)||[]).slice(0,3).map(Number);const lum=s=>rgb(s).map(c=>{const n=c/255;return n<=.04045?n/12.92:((n+.055)/1.055)**2.4}).reduce((a,c,i)=>a+c*[.2126,.7152,.0722][i],0);const ratio=(a,b)=>{const x=lum(a),y=lum(b);return(Math.max(x,y)+.05)/(Math.min(x,y)+.05)};const bg=el=>{for(let p=el;p;p=p.parentElement){const c=getComputedStyle(p).backgroundColor;if(c!=='rgba(0, 0, 0, 0)'&&c!=='transparent')return c;}return'rgb(255, 255, 255)';};const el=document.querySelector('.builder-entry-action'),style=getComputedStyle(el);return{accent:getComputedStyle(document.documentElement).getPropertyValue('--accent').trim(),text:ratio(style.color,bg(el)),focus:ratio(style.outlineColor,bg(el.parentElement)),outline:parseFloat(style.outlineWidth),outlineStyle:style.outlineStyle,active:el===document.activeElement};});t.diagnostic(JSON.stringify({tone,metrics}));assert.equal(metrics.accent,'#0d6efd');assert.ok(metrics.text>=4.5,JSON.stringify(metrics));assert.ok(metrics.active&&metrics.outline>=3&&metrics.outlineStyle!=='none'&&metrics.focus>=3,JSON.stringify(metrics));await shot(e,'blue-'+tone+'-preview');
 }
 await capture(e,'Reusable process',1);const listing=JSON.parse((await e.fixture({path:base+'?format=json'})).body);const section=listing.sections.find(item=>item.name==='Reusable process');await e.page.goto(origin+base+'/'+section.id+'/preview?revision='+section.revision);await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');const geometry=await e.page.locator('.builder-process .builder-entry').evaluate(entry=>{const copy=entry.querySelector('.builder-entry-copy'),style=getComputedStyle(entry);return{copy:copy.getBoundingClientRect().width,available:entry.getBoundingClientRect().width-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight)-2,font:parseFloat(getComputedStyle(copy).fontSize)};});await shot(e,'process-preview-text200');t.diagnostic(JSON.stringify({process:geometry}));assert.equal(geometry.font,32);assert.ok(geometry.copy>=geometry.available-2,'phone process uses available readable text width rather than a narrow column beside its number: '+JSON.stringify(geometry));
});

for(const [width,theme] of [[390,'light'],[1440,'dark']])test(`invalid capture and rename names stay editable on their original native requests ${width}px ${theme}`,async t=>{
 const e=await environment(t,width,theme,false);await e.fixture({control:'long_heading'});await selectCapture(e);
 const expected=[...('😀'.repeat(20)+'界'.repeat(50)+'x'.repeat(50))].slice(0,100).join('');
 const name=e.page.getByLabel('Section name',{exact:true});assert.equal(await name.inputValue(),expected,'generated name respects the actual Unicode name bound');
 const captureForm=e.page.locator('form[action="'+base+'/capture"]');const original=await captureForm.evaluate(f=>Object.fromEntries(new FormData(f)));const before=await e.fixture({path:base});
 await name.fill('界'.repeat(101));await tabTo(e.page,e.page.getByRole('checkbox'),false);await e.page.keyboard.press('Space');await keyboard(e.page,e.page.getByRole('button',{name:'Save section to library',exact:true}));
 await e.page.getByRole('alert').first().waitFor();await name.waitFor({state:'visible'});assert.equal(e.posts.at(-1).response.status,422);assert.equal(await name.inputValue(),'界'.repeat(101));assert.equal(await name.getAttribute('aria-invalid'),'true');assert.deepEqual(e.posts.at(-1).response.state,before.state,'invalid name creates no operation or content');
 const retained=await captureForm.evaluate(f=>Object.fromEntries(new FormData(f)));for(const field of ['source_page','source_revision','position','source_hash','operation_key'])assert.equal(retained[field],original[field]);
 assert.equal(await e.page.getByRole('checkbox').isChecked(),true,'original reviewed confirmation is retained');await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');await shot(e,'capture-name-correction');
 await name.fill(expected);await keyboard(e.page,e.page.getByRole('button',{name:'Save section to library',exact:true}));await e.page.getByRole('heading',{name:'Section saved to My sections',exact:true}).waitFor();assert.equal(e.posts.at(-1).response.status,303);assert.equal(e.posts.at(-1).response.state.operations,1);assert.deepEqual(e.posts.at(-1).response.state.pages,before.state.pages);assert.equal(e.posts.at(-1).response.state.releases,before.state.releases);
 await keyboard(e.page,e.page.getByRole('link',{name:'Open saved section',exact:true}));const rename=e.page.locator('details').filter({has:e.page.getByText('Rename this library entry',{exact:true})});await keyboard(e.page,rename.locator(':scope>summary'));
 const renameOriginal=await rename.locator('form').evaluate(f=>Object.fromEntries(new FormData(f)));const saved=await e.fixture({path:base});await rename.getByLabel('Section name',{exact:true}).fill('😀'.repeat(101));await keyboard(e.page,rename.getByRole('button',{name:'Save section name',exact:true}));
 await e.page.getByRole('alert').first().waitFor();await rename.getByLabel('Section name',{exact:true}).waitFor({state:'visible'});assert.equal(e.posts.at(-1).response.status,422);assert.equal(await rename.getByLabel('Section name',{exact:true}).inputValue(),'😀'.repeat(101));assert.deepEqual(e.posts.at(-1).response.state,saved.state);
 const renameRetained=await rename.locator('form').evaluate(f=>Object.fromEntries(new FormData(f)));for(const field of ['revision','operation_key','action'])assert.equal(renameRetained[field],renameOriginal[field]);assert.equal(await rename.evaluate(d=>d.open),true);
 await e.page.evaluate(()=>document.documentElement.style.fontSize='200%');await shot(e,'rename-name-correction');await rename.getByLabel('Section name',{exact:true}).fill('Corrected section 😀');await keyboard(e.page,rename.getByRole('button',{name:'Save section name',exact:true}));await e.page.getByRole('heading',{name:'Section name saved',exact:true}).waitFor();assert.equal(e.posts.at(-1).response.status,303);assert.equal(e.posts.at(-1).response.state.operations,2);assert.equal(e.posts.at(-1).response.state.sections,1);assert.deepEqual(e.posts.at(-1).response.state.pages,before.state.pages);assert.equal(e.posts.at(-1).response.state.releases,before.state.releases);
});

for (const width of [390, 1280]) test(`insert before the first block and between blocks without reordering at ${width}px`, async t => {
 const e=await environment(t,width,'light',true);
 if(width===390) await capture(e);
 const path=builder+'/pages/'+e.ready.home;
 await e.page.goto(origin+path);
 const stack=e.page.locator('[data-stack-input]');
 const read=async()=>JSON.parse(await stack.inputValue());
 const original=await read(), posts=e.posts.length;
 const before=e.page.getByRole('button',{name:'Add before block 1',exact:true});
 const after=e.page.getByRole('button',{name:'Add after block 1',exact:true});
 await before.press('Enter');
 assert.equal(await before.getAttribute('aria-expanded'),'true');
 assert.equal(await after.getAttribute('aria-expanded'),'false');
 let heading=e.page.getByRole('heading',{name:'Choose a block to add before block 1',exact:true});
 assert.equal(await heading.evaluate(el=>el===document.activeElement),true);
 await after.press('Enter');
 assert.equal(await before.getAttribute('aria-expanded'),'false');
 heading=e.page.getByRole('heading',{name:'Choose a block to add after block 1',exact:true});
 await heading.press('Escape');
 assert.equal(await after.evaluate(el=>el===document.activeElement),true);
 assert.deepEqual(await read(),original);
 await before.press('Enter');
 await e.page.locator('[data-insert="facts"]').filter({has:e.page.getByText('Quick facts',{exact:true})}).press('Enter');
 const inserted=await read();
 assert.equal(inserted[0].type,'facts');
 assert.deepEqual(inserted.slice(1),original);
 if (width===390){
  const target=e.page.locator('.studio-card').nth(1);
  await target.locator(':scope > summary').press('Enter');
  await target.getByRole('button',{name:'Add before block 2',exact:true}).press('Enter');
  await e.page.getByRole('button',{name:'My sections',exact:true}).press('Enter');
  await e.page.getByRole('button',{name:/Our reusable services/}).press('Enter');
  await e.page.getByRole('button',{name:'Insert section into draft',exact:true}).press('Enter');
  const mixed=await read();
  assert.equal(mixed.length,inserted.length+1);
  assert.deepEqual(mixed[0],inserted[0]);
  assert.equal(mixed[1].type,original[0].type);
  assert.equal(mixed[1].items[0].body,original[0].items[0].body);
  assert.deepEqual(mixed.slice(2),original);
  await e.page.locator('[data-history-undo]').press('Enter');
  assert.deepEqual(await read(),inserted);
 }
 const first=e.page.locator('.studio-card').first();
 const addAfter=first.getByRole('button',{name:'Add after block 1',exact:true});
 if (!await addAfter.isVisible()) await first.locator(':scope > summary').press('Enter');
 await addAfter.press('Enter');
 await e.page.locator('[data-insert="pricing"]').filter({has:e.page.getByText('Pricing cards',{exact:true})}).press('Enter');
 const final=await read();
 assert.equal(final[1].type,'pricing');
 assert.deepEqual([final[0],...final.slice(2)],inserted);
 assert.equal(e.posts.length,posts,'positioning never saves or publishes');
 await shot(e,'positional-insert');
});

registerBuilderHistoryTests({environment, origin, builder, base, keyboard, capture, openLibraryPicker, shot});

test('fourteen catalog layouts render distinctly and mix on one page at phone and desktop widths', async () => {
 const php=String.raw`
  require 'tests/bootstrap.php';
  require 'tests/Support/BuilderSectionLibraryFixture.php';
  $fixture=new Tests\Support\BuilderSectionLibraryFixture();
  try {
   $variants=[
    ['type'=>'facts','heading'=>'Payment','style'=>['layout'=>'ledger'],'facts'=>[['value'=>'Insurance','label'=>'Ask us about coverage.'],['value'=>'Self-pay','label'=>'Request an estimate.']]],
    ['type'=>'process','heading'=>'Enroll','style'=>['layout'=>'timeline'],'steps'=>[['heading'=>'Apply','body'=>'Provide the forms.'],['heading'=>'Confirm','body'=>'Read your decision.']]],
    ['type'=>'cards','heading'=>'Project scope','style'=>['layout'=>'featured-deck'],'items'=>[['heading'=>'Included work','body'=>'Review the estimate.'],['heading'=>'Options','body'=>'Discuss upgrades.'],['heading'=>'Preparation','body'=>'Get the site ready.']]],
    ['type'=>'faq','heading'=>'Wedding policies','style'=>['layout'=>'policy-sidebar'],'entries'=>[['question'=>'How do I book?','answer'=>'Arrange a visit first.']]],
    ['type'=>'content','heading'=>'Access information','style'=>['layout'=>'editorial-columns'],'body'=>str_repeat('Details about accessible entrances and stair-free routes. ',12)],
    ['type'=>'cta','heading'=>'Get a library card','style'=>['layout'=>'action-ticket'],'body'=>'Apply at your nearest branch.','button'=>['label'=>'How to apply','url'=>'/library']],
    ['type'=>'features','heading'=>'Menu','style'=>['layout'=>'menu-index'],'items'=>['First course','Mains']],
    ['type'=>'cards','heading'=>'Services','style'=>['layout'=>'service-matrix'],'items'=>[['heading'=>'Assessment','body'=>'Review your records.'],['heading'=>'Project','body'=>'Plan the work.']]],
    ['type'=>'facts','heading'=>'Property','style'=>['layout'=>'property-stripe'],'facts'=>[['value'=>'2','label'=>'Bedrooms'],['value'=>'1','label'=>'Bathrooms'],['value'=>'1200','label'=>'Square feet']]],
    ['type'=>'process','heading'=>'Fitness','style'=>['layout'=>'training-circuit'],'steps'=>[['heading'=>'Warm up','body'=>'Walk at an easy pace.'],['heading'=>'Train','body'=>'Complete the planned movement.'],['heading'=>'Recover','body'=>'Take a break.']]],
    ['type'=>'cta','heading'=>'Home repair','style'=>['layout'=>'repair-callout'],'body'=>'Describe the problem.','button'=>['label'=>'Request help','url'=>'/contact']],
    ['type'=>'cards','heading'=>'Studio mosaic','style'=>['layout'=>'portfolio-mosaic'],'items'=>[['heading'=>'Project 1','body'=>'First'],['heading'=>'Project 2','body'=>'Second'],['heading'=>'Project 3','body'=>'Third'],['heading'=>'Project 4','body'=>'Fourth']]],
    ['type'=>'facts','heading'=>'Outcomes','style'=>['layout'=>'outcome-ledger'],'facts'=>[['value'=>'People','label'=>'2026 count'],['value'=>'Services','label'=>'Verified count'],['value'=>'Method','label'=>'Reporting notes']]],
    ['type'=>'process','heading'=>'Your order','style'=>['layout'=>'fulfillment-runbook'],'steps'=>[['heading'=>'Confirm','body'=>'First'],['heading'=>'Pack','body'=>'Second'],['heading'=>'Deliver','body'=>'Third'],['heading'=>'Exceptions','body'=>'Get help']]],
    ['type'=>'features','heading'=>'Highlights','items'=>['One useful feature','Another feature']],
   ];
   $samples=array_map(fn($b)=>$fixture->app->builder()->sectionPreviewHtml(1,10,$b),$variants);
   $page=$fixture->source->source->homePageId;
   $mixed=[$variants[11],$variants[0],$variants[13],$variants[12],$variants[14]];
   $fixture->app->builder()->saveDraft(1,10,$page,['title'=>'Mixed industries','slug'=>'/','is_homepage'=>1,'content_mode'=>'blocks','block_stack_json'=>json_encode($mixed,JSON_THROW_ON_ERROR)],1);
   $response=$fixture->dispatch('GET','/services/10/builder/pages/'.$page.'/preview');
   if($response['status']!==200)throw new RuntimeException('Mixed page preview unavailable');
   echo json_encode(['samples'=>$samples,'mixed'=>$response['body']],JSON_THROW_ON_ERROR);
  } finally {$fixture->close();}
 `;
 const {execFileSync}=await import('node:child_process');
 const {samples:html,mixed}=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',['-r',php],{cwd:root,encoding:'utf8'}));
 for(const width of [320,1200]){
  const context=await browser.newContext({viewport:{width,height:900},javaScriptEnabled:false});
  try {
   await context.route('**/*',route=>route.abort());
   const page=await context.newPage();
   for(let i=0;i<html.length;i++){
    await page.setContent(html[i]);
    const metrics=await page.evaluate(()=>{
     const block=document.querySelector('[data-builder-block]');
     const box=e=>{const r=e.getBoundingClientRect();return {width:r.width,left:r.left,top:r.top};};
     const list=block.querySelector('ul,ol,.builder-structured-list');
     const children=Array.from(list?.children||[]);
     const detail=children[0]?.querySelector('strong + span');
     return {overflow:document.documentElement.scrollWidth>innerWidth,layout:block.dataset.layout,bootstrap:!!list?.hasAttribute('data-builder-bootstrap-grid'),
      list:list?box(list):null,rows:children.map(box), detail:detail?box(detail):null,
      shellColumns:getComputedStyle(block.querySelector('.shell')).gridTemplateColumns.split(' ').length,
      itemColumns:children[0]?getComputedStyle(children[0]).gridTemplateColumns.split(' ').length:null,
      copyGridColumns:block.querySelector('.builder-entry-copy')?getComputedStyle(block.querySelector('.builder-entry-copy')).gridTemplateColumns.split(' ').length:null,
      shellBorder:getComputedStyle(block.querySelector('.shell')).borderInlineStartWidth,
      marker:children[0]?getComputedStyle(children[0],'::before').content:null,
      copyColumns:block.querySelector('.content-copy')?getComputedStyle(block.querySelector('.content-copy')).columnCount:null,
      actionRule:block.querySelector('.builder-cta-button')?getComputedStyle(block.querySelector('.builder-cta-button')).borderInlineStartStyle:null,
      position:children[0]?getComputedStyle(children[0],'::before').position:null,
      rail:list?getComputedStyle(list).borderInlineStartWidth:null};
    });
    assert.equal(metrics.overflow,false,'Fits viewport '+width);
    if(i===0){assert.equal(metrics.layout,'ledger');assert.equal(metrics.detail.left>metrics.rows[0].left+30,width===1200);}
    if(i===1){assert.equal(metrics.layout,'timeline');assert.equal(metrics.position,'absolute');assert.equal(metrics.rail,'2px');assert.ok(metrics.rows[1].top>metrics.rows[0].top);}
    if(i===2){assert.equal(metrics.layout,'featured-deck');assert.equal(metrics.rows[0].width>metrics.rows[1].width,width===1200);assert.equal(metrics.rows[1].top===metrics.rows[2].top,width===1200);}
    if(i===3){assert.equal(metrics.layout,'policy-sidebar');assert.equal(metrics.shellColumns,width===1200?2:1);}
    if(i===4){assert.equal(metrics.layout,'editorial-columns');assert.equal(metrics.copyColumns,width===1200?'2':'auto');}
    if(i===5){assert.equal(metrics.layout,'action-ticket');assert.equal(metrics.shellColumns,width===1200?2:1);assert.equal(metrics.actionRule,width===1200?'dashed':'none');}
    if(i===6){assert.equal(metrics.layout,'menu-index');assert.equal(metrics.itemColumns,2);assert.match(metrics.marker,/menu-part/);}
    if(i===7){assert.equal(metrics.layout,'service-matrix');assert.equal(metrics.copyGridColumns,width===1200?2:1);assert.ok(metrics.rows[1].top>metrics.rows[0].top);}
    if(i===8){assert.equal(metrics.layout,'property-stripe');assert.equal(metrics.rows[0].top===metrics.rows[1].top,width===1200);}
    if(i===9){assert.equal(metrics.layout,'training-circuit');assert.equal(metrics.rows[0].top===metrics.rows[1].top,width===1200);assert.equal(metrics.itemColumns,width===1200?1:2);}
    if(i===10){assert.equal(metrics.layout,'repair-callout');assert.equal(metrics.shellBorder,'8px');assert.equal(metrics.shellColumns,1);}
    if(i===11){assert.equal(metrics.layout,'portfolio-mosaic');assert.equal(metrics.bootstrap,true);assert.equal(metrics.rows[0].width>metrics.rows[1].width,width===1200);assert.equal(metrics.rows[3].width>metrics.rows[2].width,width===1200);}
    if(i===12){assert.equal(metrics.layout,'outcome-ledger');assert.equal(metrics.bootstrap,true);assert.equal(metrics.rows[2].width>metrics.rows[0].width,width===1200);}
    if(i===13){assert.equal(metrics.layout,'fulfillment-runbook');assert.equal(metrics.bootstrap,true);assert.equal(metrics.rows[0].top===metrics.rows[2].top,width===1200);assert.equal(metrics.rows[3].width>metrics.rows[0].width,width===1200);}
    if(i===14){assert.equal(metrics.layout,'stacked');assert.equal(metrics.bootstrap,false);assert.notEqual(metrics.position,'absolute');assert.equal(metrics.rail,'0px');}
   }
   await page.setContent(mixed);
   assert.deepEqual(await page.locator('[data-builder-block]').evaluateAll(blocks=>blocks.map(b=>b.dataset.layout)),['portfolio-mosaic','ledger','fulfillment-runbook','outcome-ledger','stacked']);
   assert.equal(await page.locator('[data-builder-bootstrap-grid]').count(),3);
   assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
  }finally{await context.close();}
 }
});

test('one Builder library mixes industry starters without replacing prior editable content',async t=>{
 const e=await environment(t,390,'light',true);
 await e.page.goto(origin+builder+'/pages/'+e.ready.contact);
 const studio=e.page.locator('#block-studio');
 await studio.waitFor({state:'visible'});
 const input=studio.locator('[data-stack-input]');
 const starting=JSON.parse(await input.inputValue());
 const library=[
  ['Studio portfolio mosaic','portfolio-mosaic','Creative studio'],
  ['Retail fulfillment runbook','fulfillment-runbook','Retail'],
  ['Insurance and payment at a clinic','ledger','Healthcare'],
  ['Local partner spotlight','partner-spotlight','Economic development'],
  ['Archive storyboard','archive-storyboard','Museums and archives'],
  ['Emergency-preparedness briefing ribbon','briefing-ribbon','Community organizations'],
 ];
 for(const [name,layout,industry] of library){
  await e.page.getByRole('button',{name:'Add block',exact:true}).click();
  const search=studio.locator('[data-palette-search]');
  await search.fill(industry);
  await e.page.getByRole('button',{name:new RegExp(name)}).click();
  const current=JSON.parse(await input.inputValue());
  assert.equal(current.at(-1).style.layout,layout);
 }
 const mixed=JSON.parse(await input.inputValue());
 assert.deepEqual(mixed.slice(0,starting.length),starting);
 assert.deepEqual(mixed.slice(-library.length).map(block=>block.style.layout),library.map(entry=>entry[1]));
 assert.equal(e.posts.length,0,'Inserting from the shared catalog stays in the current unsaved draft.');
});

test('starter blocks fit filter is keyboard reversible and never edits or saves the draft',async t=>{
 const e=await environment(t,320,'light',true);
 await e.page.goto(origin+builder+'/pages/'+e.ready.contact);
 const studio=e.page.locator('#block-studio'),payload=studio.locator('[data-stack-input]');
 const start=JSON.parse(await payload.inputValue());
 if(!start.some(block=>block.type==='form')){
  await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
  await studio.locator('[data-palette-search]').fill('contact form');
  const formChoice=studio.locator('[data-palette-options] [data-insert="form"]:enabled').first();
  await keyboard(e.page,formChoice);
 }
 const draft=await payload.inputValue();
 assert.equal(JSON.parse(draft).filter(block=>block.type==='form').length,1);
 await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
 const search=studio.getByRole('searchbox',{name:'Search blocks'});
 await search.fill('contact form');
 const forms=studio.locator('[data-palette-options] [data-insert="form"]');
 assert.ok(await forms.count()>0);assert.equal(await forms.first().isDisabled(),true);
 const filter=studio.getByRole('button',{name:'Only blocks that fit',exact:true});
 await keyboard(e.page,filter);
 assert.equal(await filter.getAttribute('aria-pressed'),'true');
 assert.equal(await forms.count(),0);
 await search.fill('nonexistent option for fitting fixture');
 await studio.getByText(/No matching starter blocks fit this draft/).waitFor();
 await search.fill('');
 assert.ok(await studio.locator('[data-palette-options] [data-insert]:enabled').count()>0);
 await search.fill('contact form');
 await keyboard(e.page,filter);
 assert.equal(await filter.getAttribute('aria-pressed'),'false');
 assert.ok(await forms.count()>0);
 assert.equal(await payload.inputValue(),draft);
 assert.equal(e.posts.length,0);
 await shot(e,'starter-block-fit');
});

test('the shared picker renders only 24 of 1000 matching blocks and stays keyboard usable',async t=>{
 const e=await environment(t,320,'light',true,true);
 await e.page.goto(origin+builder+'/pages/'+e.ready.contact);
 await keyboard(e.page,e.page.getByRole('button',{name:'Add block',exact:true}));
 const studio=e.page.locator('#block-studio');
 const search=studio.locator('[data-palette-search]');
 const cards=studio.locator('[data-palette-options] [data-insert]');
 const status=studio.locator('[data-palette-result-status]');
 await search.fill('synthetic');
 assert.equal(await cards.count(),24);
 assert.equal(await status.textContent(),'1–24 of 1000 blocks.');
 const next=studio.getByRole('button',{name:'Next blocks',exact:true});
 await next.focus();
 await e.page.keyboard.press('Enter');
 assert.equal(await status.textContent(),'25–48 of 1000 blocks.');
 assert.equal(await status.evaluate(el=>el===document.activeElement),true);
 assert.equal(await cards.count(),24);
 assert.match(await cards.first().textContent(),/Synthetic 0025/);
 await search.fill('synthetic 1000');
 assert.equal(await cards.count(),1);
 assert.equal(await status.textContent(),'1 matching block.');
 await e.page.keyboard.press('Enter');
 assert.equal(e.posts.length,0);
 await e.page.keyboard.press('ArrowDown');
 assert.equal(await cards.first().evaluate(el=>el===document.activeElement),true);
 await e.page.keyboard.press('Enter');
 assert.equal(JSON.parse(await studio.locator('[data-stack-input]').inputValue()).at(-1).heading,'Synthetic 1000');
 assert.equal(e.posts.length,0);
});

test('a block composition diagram previews the structure before it is inserted',async t=>{
 const e=await environment(t,390,'light',true);
 await e.page.goto(origin+builder+'/pages/'+e.ready.contact);
 const studio=e.page.locator('#block-studio');
 const starting=JSON.parse(await studio.locator('[data-stack-input]').inputValue());
 await e.page.getByRole('button',{name:'Add block',exact:true}).click();
 const search=studio.locator('[data-palette-search]');
 await search.fill('Admissions guide full-width equal thirds');
 const choice=studio.getByRole('button',{name:/Admissions guide · full-width, equal thirds/}).first();
 const rows=choice.locator('.studio-composition-row');
 assert.deepEqual(await rows.evaluateAll(nodes=>nodes.map(el=>el.children.length)),[1,3]);
 await choice.click();
 const stack=JSON.parse(await studio.locator('[data-stack-input]').inputValue());
 assert.deepEqual(stack.slice(0,starting.length),starting);
 assert.equal(stack.at(-1).style.layout,'composition-12_4-4-4');
 assert.equal(stack.at(-1).steps.length,4);
 const added=studio.locator('.studio-card').last();
 await added.locator('.studio-settings > summary').click();
 assert.equal(await added.locator('select:has(option[value="composition-12_4-4-4"])').inputValue(),'composition-12_4-4-4');
 assert.equal(e.posts.length,0,'Inspecting and inserting a layout does not publish or save the page.');
});

registerSavedSectionTests({environment, origin, base, builder, keyboard, capture, shot});
registerBuilderContributionTests({environment,origin,builder,keyboard,tabTo,shot});

registerBuilderHeroEditorTests({environment,origin,builder,keyboard,tabTo,shot});

registerBuilderAuthoredEditorTests({environment,origin,builder,keyboard,tabTo,shot});

test('favorite a Builder block without editing the draft and find it again after reload',async t=>{
 const e=await environment(t,390,'dark',true);
 const editor=origin+builder+'/pages/'+e.ready.home;
 await e.page.goto(editor);
 const studio=e.page.locator('#block-studio');
 const payload=studio.locator('[data-stack-input]');
 const original=await payload.inputValue();
 const open=()=>keyboard(e.page,studio.getByRole('button',{name:'Add block',exact:true}));
 const chooseFavorites=()=>keyboard(e.page,studio.getByRole('button',{name:'Favorites',exact:true}));
 const items=studio.locator('[data-palette-options] [data-insert]');
 await open();
 assert.equal(await items.count(),24);
 const title=await studio.evaluate(el=>JSON.parse(el.querySelector('[data-builder-authored-catalog]').textContent)[0]?.name);
 assert.ok(title,'The actual authored library is present');
 const search=studio.getByRole('searchbox',{name:'Search blocks',exact:true});
 await search.fill(title);
 const first=items.filter({has:e.page.getByText(title,{exact:true})});
 const saved=first.locator('..').getByRole('button',{name:'Favorite block',exact:true});
 assert.equal(await saved.getAttribute('aria-pressed'),'false');
 await keyboard(e.page,saved);
 assert.equal(await saved.getAttribute('aria-pressed'),'true');
 assert.equal(await payload.inputValue(),original);
 await search.fill('');
 await chooseFavorites();
 assert.equal(await items.count(),1);
 assert.equal(await items.locator('strong').innerText(),title);
 await shot(e,'picker-favorites');
 await e.page.reload();
 await open();
 await chooseFavorites();
 assert.equal(await items.count(),1);
 assert.equal(await items.locator('strong').innerText(),title);
 assert.equal(await payload.inputValue(),original);
 const readonlyChoice=items.locator('..').getByRole('button',{name:'Favorite block',exact:true});
 assert.equal(await readonlyChoice.getAttribute('aria-pressed'),'true');
 await keyboard(e.page,readonlyChoice);
 await studio.getByText('No favorites yet.',{exact:false}).waitFor();
 assert.equal(await studio.getByRole('button',{name:'Favorites',exact:true}).evaluate(el=>document.activeElement===el),true);
 await chooseFavorites();
 await e.page.evaluate(()=>{
    const originalSet=Storage.prototype.setItem;
    Storage.prototype.setItem=function(key,value){
        if(key.startsWith('sitecritter:block-favorites:v1:')) throw new DOMException('blocked','QuotaExceededError');
        return originalSet.call(this,key,value);
    };
 });
 await keyboard(e.page,items.first().locator('..').getByRole('button',{name:'Favorite block',exact:true}));
 await studio.getByText('Favorites are only available until you reload this tab.',{exact:false}).waitFor();
 await chooseFavorites();
 assert.equal(await items.count(),1);
 assert.equal(await payload.inputValue(),original);
 assert.deepEqual(e.posts,[]);
});

test('recent Builder layouts follow insertion order and remain private to this tab and site',async t=>{
 const e=await environment(t,390,'dark',true);
 const editor=origin+builder+'/pages/'+e.ready.home;
 await e.page.goto(editor);
 const studio=e.page.locator('#block-studio');
 const payload=studio.locator('[data-stack-input]');
 const original=await payload.inputValue();
 const open=()=>keyboard(e.page,studio.getByRole('button',{name:'Add block',exact:true}));
 const toggle=studio.getByRole('button',{name:'Recent blocks',exact:true});
 const items=studio.locator('[data-palette-options] [data-insert]');
 await open();await keyboard(e.page,toggle);
 await studio.getByText('No recently used blocks yet.',{exact:false}).waitFor();
 await keyboard(e.page,toggle);
 const [first,second]=await items.locator('strong').evaluateAll(nodes=>nodes.slice(0,2).map(n=>n.textContent));
 await keyboard(e.page,items.nth(0));await open();await keyboard(e.page,items.nth(1));
 await open();await keyboard(e.page,toggle);
 assert.deepEqual(await items.locator('strong').allTextContents(),[second,first]);
 await keyboard(e.page,items.nth(1));
 await e.page.reload();await open();await keyboard(e.page,toggle);
 assert.deepEqual(await items.locator('strong').allTextContents(),[first,second]);
 assert.equal(await payload.inputValue(),original,'Recent activity does not save an insertion');
 const lookup=studio.getByRole('searchbox',{name:'Search blocks',exact:true});
 await lookup.fill('does not match any recent preset');assert.equal(await items.count(),0);
 await lookup.fill('');
 await keyboard(e.page,studio.getByRole('button',{name:'Clear recent blocks',exact:true}));
 assert.equal(await toggle.evaluate(el=>el===document.activeElement),true);
 await studio.getByText('No recently used blocks yet.',{exact:false}).waitFor();
 await e.page.reload();await open();await keyboard(e.page,toggle);
 assert.equal(await items.count(),0);
 assert.equal(await e.page.evaluate(()=>Object.keys(localStorage).some(key=>key.startsWith('sitecritter:block-recent:'))),false);
 assert.deepEqual(e.posts,[]);
 await shot(e,'picker-recent');
});

for(const theme of ['light','dark'])test('native section library controls retain ordinary words at enlarged text '+theme,async t=>{
    const e=await environment(t,320,theme,false);
    const {page}=e;
    const before=await e.fixture({path:base});
    const sizes=[[320,100],[390,100],[768,100],[1440,100],[320,200],[390,200],[768,200],[1024,200],[1440,200]];
    const measure=async stage=>{
        await page.waitForLoadState('load');
        for(const [width,scale] of sizes){
            await page.setViewportSize({width,height:950});
            await page.evaluate(scale=>{document.documentElement.style.fontSize=scale+'%'},scale);
            const report=await page.locator('.section-library').evaluate(root=>{
                const fragments=[],clipped=[];
                const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
                const visible=el=>el.checkVisibility()&&!el.closest('.visually-hidden,.site-navigation,option,script,style')&&(!el.closest('details:not([open])')||el.closest('summary'));
                while(walker.nextNode()){
                    const node=walker.currentNode,el=node.parentElement;
                    if(!visible(el))continue;
                    for(const match of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
                        const range=document.createRange();range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
                        const boxes=[...range.getClientRects()].filter(box=>box.width>0&&box.height>0);
                        if(new Set(boxes.map(box=>Math.round(box.y))).size>1)fragments.push(match[0]);
                    }
                }
                for(const control of root.querySelectorAll('a,button,input,summary,select')){
                    if(!visible(control))continue;
                    const rect=control.getBoundingClientRect();
                    // Text inputs can scroll a long edited name, but the control must remain fully reachable.
                    if(rect.left<0||rect.right>innerWidth+1||(control.tagName!=='INPUT'&&control.scrollWidth>control.clientWidth+2))clipped.push(control.innerText||control.name);
                }
                const card=root.querySelector('.section-card'),field=root.querySelector('#section-name');
                return {fragments,clipped,over:document.documentElement.scrollWidth>innerWidth,
                    cardPadding:card?parseFloat(getComputedStyle(card).paddingInlineStart):null,
                    input:field&&visible(field)?{client:field.clientWidth,scroll:field.scrollWidth,font:getComputedStyle(field).fontSize}:null};
            });
            assert.deepEqual(report.fragments,[],'Ordinary words must remain intact: '+JSON.stringify({stage,width,scale,report}));
            assert.deepEqual(report.clipped,[]);assert.equal(report.over,false);
            if(report.cardPadding!==null&&(scale===100||width>=390)){
                const original=(width<=767?.95:1.15)*(scale===100?16:32);
                assert.ok(Math.abs(report.cardPadding-original)<.05,'Ordinary card padding remains unchanged');
            }
            if(stage==='review'&&report.input){
                assert.ok(report.input.scroll<=report.input.client+2,'The suggested section name remains fully readable');
                assert.equal(report.input.font,scale===100?'16px':'32px');
            }
        }
        await page.setViewportSize({width:320,height:950});
        await page.evaluate(()=>{document.documentElement.style.fontSize='100%'});
    };
    await page.goto(origin+base);await measure('empty');
    await keyboard(page,page.getByRole('link',{name:'Save a section',exact:true}));
    await page.getByRole('heading',{name:'Which page has the section?',exact:true}).waitFor();await measure('pages');
    await keyboard(page,page.getByRole('link',{name:'Choose sections from Home',exact:true}));
    await page.getByRole('heading',{name:'Which section would you like to keep?',exact:true}).waitFor();await measure('sections');
    await keyboard(page,page.getByRole('link',{name:'Review this section 1',exact:true}));
    await page.getByRole('heading',{name:'Review your saved section',exact:true}).waitFor();
    await page.frameLocator('iframe[title="Saved section preview"]').getByRole('heading',{name:'Planning',exact:true}).waitFor();
    const reviewState=await e.fixture({path:base});
    assert.deepEqual(reviewState.state,before.state);
    await measure('review');
    const confirm=page.getByRole('checkbox',{name:'I want to save this section from the displayed saved revision.',exact:true});
    assert.equal(await confirm.isChecked(),false);
    await page.getByLabel('Section name',{exact:true}).fill('Reusable services');
    const save=page.getByRole('button',{name:'Save section to library',exact:true});
    await keyboard(page,save);
    assert.equal(e.posts.length,0,'Native confirmation prevents an unintended save');
    await tabTo(page,confirm,false);await page.keyboard.press('Space');await keyboard(page,save);
    await page.getByRole('heading',{name:'Section saved to My sections',exact:true}).waitFor();
    assert.equal(e.posts.length,1);assert.equal(e.posts[0].response.status,303);
    const saved=e.posts[0].response.state;
    assert.equal(saved.sections,1);assert.equal(saved.revisions,before.state.revisions);assert.equal(saved.releases,0);
    await measure('receipt');
    await keyboard(page,page.getByRole('link',{name:'Open saved section',exact:true}));
    await page.getByRole('heading',{name:'Reusable services',exact:true}).waitFor();
    const rename=page.locator('details').filter({has:page.getByText('Rename this library entry',{exact:true})});
    const deletion=page.locator('details').filter({has:page.getByText('Delete this library entry',{exact:true})});
    await rename.locator(':scope>summary').press('Enter');await deletion.locator(':scope>summary').press('Enter');
    assert.equal(await rename.getByLabel('Section name',{exact:true}).inputValue(),'Reusable services');
    assert.equal(await deletion.getByRole('checkbox').isChecked(),false);
    await measure('detail');
    await keyboard(page,page.getByRole('navigation',{name:'My sections workspace'}).getByRole('link',{name:'My sections',exact:true}));
    await page.getByRole('heading',{name:'My sections',exact:true}).waitFor();
    assert.ok(await page.getByRole('link',{name:'Preview and manage Reusable services',exact:true}).isVisible());
    await measure('populated');
    assert.equal(e.posts.length,1);
    assert.deepEqual((await e.fixture({path:base})).state,saved);
});
