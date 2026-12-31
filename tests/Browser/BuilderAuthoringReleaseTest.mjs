import {registerReleaseRecoveryCases} from './builder-release-recovery-cases.mjs';
import assert from 'node:assert/strict';
import {registerCanvasCases} from './builder-canvas-cases.mjs';
import {registerCanvasDockCases} from './builder-canvas-dock-cases.mjs';
import {registerCanvasLinksCases} from './builder-canvas-links-cases.mjs';
import {registerSectionLinkCases} from './builder-canvas-section-link-cases.mjs';
import {registerPhotoColorCases} from './builder-canvas-photo-color-cases.mjs';
import {registerCanvasAppearanceCases} from './builder-canvas-appearance-cases.mjs';
import {registerOrganizeCases} from './builder-canvas-organize-cases.mjs';
import {registerCanvasWorkspaceCases} from './builder-canvas-workspace-cases.mjs';
import {registerCanvasFormatCases} from './builder-canvas-format-cases.mjs';
import {registerCanvasTextCases} from './builder-canvas-text-cases.mjs';
import {registerCanvasSaveCases} from './builder-canvas-save-cases.mjs';
import {registerCanvasReleaseCases} from './builder-canvas-release-cases.mjs';
import {registerShareCardCases} from './builder-share-card-cases.mjs';
import {registerStarterTextCases} from './builder-canvas-sample-cases.mjs';
import {registerImageReviewCases} from './builder-canvas-image-review-cases.mjs';
import {registerButtonReviewCases} from './builder-canvas-button-links-cases.mjs';
import {registerWebsitePreviewCases} from './builder-website-preview-cases.mjs';
import {registerCanvasPreviewCases} from './builder-canvas-preview-cases.mjs';
import {registerCanvasStarterCases} from './builder-canvas-starter-cases.mjs';
import {registerCanvasHeaderCases} from './builder-canvas-header-cases.mjs';
import {registerCanvasFooterCases} from './builder-canvas-footer-cases.mjs';
import {registerCanvasHistoryCases} from './builder-canvas-history-cases.mjs';
import {registerCanvasIconCases} from './builder-canvas-icon-cases.mjs';
import {registerCanvasStyleCases} from './builder-canvas-styles-cases.mjs';
import {registerCanvasContactCases} from './builder-canvas-contact-cases.mjs';
import {registerCanvasMoveCases} from './builder-canvas-move-cases.mjs';
import {registerCanvasPageCases} from './builder-canvas-page-cases.mjs';
import {registerBlockTryCases} from './builder-canvas-try-cases.mjs';
import {registerCanvasLibraryCases} from './builder-canvas-library-cases.mjs';
import {registerPlacementCases} from './builder-canvas-place-cases.mjs';
import {registerBlockSelectionCases} from './builder-canvas-selection-list-cases.mjs';
import {registerCanvasLayoutCases} from './builder-canvas-layout-cases.mjs';
import {registerCanvasPhotoCases} from './builder-canvas-photo-cases.mjs';
import {registerCanvasGalleryCases} from './builder-canvas-gallery-cases.mjs';
import {registerCanvasItemsCases} from './builder-canvas-items-cases.mjs';
import {registerCanvasSelectionCases} from './builder-canvas-selection-cases.mjs';
import {registerCanvasActionCases} from './builder-canvas-actions-cases.mjs';
import {registerCanvasDesignCases} from './builder-canvas-design-cases.mjs';
import {registerCanvasGeometryCases} from './builder-canvas-geometry-cases.mjs';
import {registerSavedTextCases} from './builder-saved-text-cases.mjs';
import {registerDesignCases} from './builder-design-cases.mjs';
import {registerPageCopyCases} from './builder-page-copy-cases.mjs';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {readFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {createInterface} from 'node:readline';
import {before,after,test as nodeTest} from 'node:test';

// Direct runs keep every registration in its original order. Both CI
// profiles spread authoring across the same existing two jobs: the first
// has the lighter surrounding work, while the second runs other suites.
const standardAuthoringShard = process.env.BUILDER_STANDARD_AUTHORING_SHARD ?? '';
const compatibilityAuthoringShard = process.env.BUILDER_COMPAT_AUTHORING_SHARD ?? '';
const standardAuthoringBatch = process.env.BUILDER_STANDARD_AUTHORING_BATCH ?? '';
const compatibilityAuthoringBatch = process.env.BUILDER_COMPAT_AUTHORING_BATCH ?? '';
assert.ok(['', '1', '2'].includes(standardAuthoringShard), 'Invalid standard Builder authoring shard');
assert.ok(['', '1', '2'].includes(compatibilityAuthoringShard), 'Invalid compatibility Builder authoring shard');
assert.ok(!standardAuthoringShard || !compatibilityAuthoringShard, 'Choose one Builder authoring profile');
assert.ok(['', '1', '2'].includes(standardAuthoringBatch) && (!standardAuthoringBatch || standardAuthoringShard === '1'),
    'Standard Builder authoring batches belong only to shard one');
assert.ok(['', '1', '2'].includes(compatibilityAuthoringBatch) && (!compatibilityAuthoringBatch || compatibilityAuthoringShard === '1'),
    'Compatibility Builder authoring batches belong only to shard one');
const authoringShard = standardAuthoringShard || compatibilityAuthoringShard;
const authoringBatch = standardAuthoringBatch || compatibilityAuthoringBatch;
let authoringCase = 0;
const test = (...args) => {
    const registration = ++authoringCase;
    // Standard's first job also runs the product suite. Move one extra
    // case in eight to its companion, alternating between the two batches.
    // Every 24 registrations split 7 + 7 + 10. Compatibility stays 8 + 8 + 8.
    const companion = registration % 3 === 0 || (standardAuthoringShard !== '' && registration % 8 === 0);
    const shard = companion ? '2' : '1';
    // Start a fresh process halfway through the heavier lane. Each batch
    // preserves registration order; neither retains the other's fixtures.
    const batch = Math.floor((registration - 1) / 3) % 2 === 0 ? '1' : '2';
    if (authoringShard === '' || (authoringShard === shard && (!authoringBatch || authoringBatch === batch))) {
        return nodeTest(...args);
    }
};
import {fileURLToPath,pathToFileURL} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const root=new URL('../../',import.meta.url),origin='https://platform.example.test',publicOrigin='https://site.customer-1.invalid',base='/services/10/builder';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium',headless:true});});
after(async()=>{await browser?.close();});
// A test can wrap its PHP handler and may open several tabs. Keep their
// lifetimes tied to the test, even when the wrapper delays a response.
const contextsByTest = new WeakMap();

async function closeContext(context) {
    try {
        // Stop new requests before removing the interceptors. In-flight image
        // and preview handlers still need the PHP process to read their replies.
        await Promise.all(context.pages().map(page => page.close()));
        await context.unrouteAll({behavior: 'wait'});
    } finally {
        await context.close();
    }
}

function fixture(t) {
    const contexts = [];
    contextsByTest.set(t, contexts);
    const file = fileURLToPath(new URL('./builder-authoring-release-fixture.php', import.meta.url));
    const php = spawn(process.env.PHP_BINARY || 'php', [file], {stdio: ['pipe', 'pipe', 'pipe']});
    const lines = createInterface({input: php.stdout, crlfDelay: Infinity})[Symbol.asyncIterator]();
    let stderr = '';
    php.stderr.setEncoding('utf8').on('data', data => { stderr += data; });
    const done = once(php, 'exit');
    let pending = Promise.resolve();
    t.after(async () => {
        try {
            for (const context of contexts) await closeContext(context);
        } finally {
            await pending;
            php.stdin.end();
            const [code] = await done;
            assert.equal(code, 0, stderr);
            assert.equal(stderr, '');
        }
    });

    return input => {
        const result = pending.then(async () => {
            php.stdin.write(JSON.stringify(input) + '\n');
            const line = await lines.next();
            assert.equal(line.done, false, stderr || 'Builder fixture closed before returning a response');
            const value = JSON.parse(line.value);
            const bytes = Buffer.from(value.bodyBase64, 'base64');
            return {...value, bytes, body: bytes.toString('utf8')};
        });
        pending = result.catch(() => {});
        return result;
    };
}
const blocks=(heading='Design with care')=>[
 {type:'cards',heading:'Our services',items:[{heading,body:'A practical synthetic project.',image_url:'/uploads/service-10/sample.png',image_alt:'Synthetic project photo',button:{label:'Discuss a project',url:'/contact'}}]},
 {type:'process',heading:'Our process',steps:[{heading:'Listen',body:'Understand the brief.'},{heading:'Create',body:'Review the work together.'}]},
 {type:'testimonials',heading:'Client notes',quotes:[{quote:'A synthetic authored quotation.',name:'Fixture participant',role:'Demonstration only',image_url:'/uploads/service-10/sample.png',image_alt:'Synthetic portrait'}]},
];
async function save(call,title='Design studio',heading='Design with care'){
 const state=await call({path:base+'/pages/1'}),page=state.pages.find(p=>Number(p.id)===1);
 const response=await call({method:'POST',path:base+'/pages/1',form:{_csrf:'authoring-release-token',title,slug:'/',is_homepage:'1',access_revision:String(page.current_revision_id),content_mode:'blocks',block_stack_json:JSON.stringify(blocks(heading))}});
 assert.equal(response.status,302,response.body);assert.equal(response.headers.Location,base+'/pages/1');return response;
}
async function mount(t,call,options){
 const context=await browser.newContext({viewport:{width:options.width,height:950},hasTouch:options.touch === true,javaScriptEnabled:options.js,colorScheme:options.dark?'dark':'light',reducedMotion:'reduce'});
 contextsByTest.get(t).push(context);
 // Exercise the scriptless fallback even on a browser that normally delivers
 // listeners installed by the parent. Keep the real preview sandbox intact.
 if(options.restrictPreview)await context.addInitScript(()=>{
  document.addEventListener('load',({target})=>{
   if(target.matches?.('[data-canvas-preview] iframe')){
    target.contentDocument.addEventListener('canvas-probe',e=>e.stopImmediatePropagation(),true);
    target.contentWindow.addEventListener('scroll',e=>e.stopImmediatePropagation(),true);
   }
  },true);
 });
 const requests=[],unexpected=[];
 await context.route('**/*',async route=>{
  const request=route.request(),url=new URL(request.url());
  if(url.hostname==='cdn.jsdelivr.net')return route.fulfill({contentType:'text/css',body:bootstrap});
  if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
  if(url.origin===origin&&url.pathname.startsWith('/assets/')){
   const path=new URL('public'+url.pathname,root);try{return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':url.pathname.endsWith('.js')?'text/javascript':url.pathname.endsWith('.webp')?'image/webp':'image/png',body:readFileSync(path)});}catch{unexpected.push(url.href);return route.abort();}
  }
  let result;
  if(url.origin===publicOrigin)result=await call({public:true,path:url.pathname+url.search,method:request.method()});
  else if(url.origin===origin && request.method()==='POST' && [base+'/find',base+'/settings'].includes(url.pathname)){
   const body = new Response(request.postDataBuffer(), {headers: {'content-type': request.headers()['content-type']}});
   const form = Object.fromEntries(await body.formData());
   result = await call({path:url.pathname, method:'POST', form, headers:{HTTP_ACCEPT:request.headers().accept || ''}});
  }
  else if(url.origin===origin && request.method()==='GET' && url.pathname===base+'/releases/preview'){
   result=await call({path:url.pathname,query:Object.fromEntries(url.searchParams)});
  }
  else if(url.origin===origin && request.method()==='POST' && /^\/forms\/submit\/20\/\d+$/.test(url.pathname)){
   result=await call({path:url.pathname,method:'POST',form:Object.fromEntries(new URLSearchParams(request.postData()))});
  }
  else if(url.origin===origin && request.method()==='GET' && /^\/services\/10\/forms(?:\/(?:\d+|email-settings))?$/.test(url.pathname)){
   result=await call({path:url.pathname,query:Object.fromEntries(url.searchParams)});
  }
  else if(url.origin === origin && url.pathname === base + '/sections/capture' && request.method() === 'POST'){
   result = await call({path:url.pathname, method:'POST', form:Object.fromEntries(new URLSearchParams(request.postData()))});
  }
  else if(url.origin===origin && request.method()==='GET' && /^\/services\/10\/builder\/sections\/(?:capture|receipts\/[a-f0-9]{64}|[1-9]\d*(?:\/preview)?)$/.test(url.pathname)){
   result=await call({path:url.pathname,query:Object.fromEntries(url.searchParams)});
  }
  else if(url.origin===origin&&url.pathname==='/uploads/service-10/sample.png')result=await call({photo:true});
  else if(url.origin===origin&&url.pathname==='/services/10/media/picker'&&request.method()==='GET'){
   result=await call({path:url.pathname,query:Object.fromEntries(url.searchParams),headers:{HTTP_ACCEPT:request.headers().accept||''}});
  }
  else if(url.origin===origin&&/^\/services\/10\/builder(?:\/canvas|\/header|\/footer|\/styles|\/sections(?:\/examples\/[a-z0-9_-]+)?|\/homepage|\/releases|\/pages(?:\/create|\/\d+(?:\/(?:preview|history))?)?)?$/.test(url.pathname)){
   const params=new URLSearchParams(request.postData()||''),form=Object.fromEntries(params);for(const name of ['omitted'])if(params.has(name+'[]'))form[name]=params.getAll(name+'[]');
   result=await call({path:url.pathname,query:Object.fromEntries(url.searchParams),method:request.method(),form,headers:{HTTP_ACCEPT:request.headers().accept||''}});
  }else{unexpected.push(url.href);return route.abort();}
  requests.push({path:url.pathname,method:request.method(),result});
  // The intercepted native 302 is not surfaced consistently across engines.
  // Keep the real response in requests and follow only the exact local receipt.
  if (request.method() === 'POST' && url.pathname === base + '/homepage'
      && result.status === 302 && result.headers.Location === base + '#link-review') {
   return route.fulfill({status:200,headers:{refresh:'0; url='+result.headers.Location},body:''});
  }
  // Keep the redirect in the isolated fixture. The test asserts the real 302 and Location.
  if (options.nativeSave && request.method() === 'POST' && url.pathname === base + '/pages/1'
    && result.status === 302 && result.headers.Location === url.pathname) {
   return route.fulfill({status:200,headers:{refresh:'0; url='+url.pathname},body:''});
  }
  if (url.pathname === base + '/pages' && result.status === 302 && /^\/services\/10\/builder\/pages\/\d+(?:#design-\d+)?$/.test(result.headers.Location)) {
   return route.fulfill({status:200,headers:{refresh:'0; url='+result.headers.Location},body:''});
  }
  if (request.method() === 'POST' && url.pathname === base + '/sections/capture' && result.status === 303 &&
      /^\/services\/10\/builder\/sections\/receipts\/[a-f0-9]{64}$/.test(result.headers.Location)) {
   return route.fulfill({status:200,headers:{refresh:'0; url='+result.headers.Location},body:''});
  }
  return route.fulfill({status:result.status,headers:result.headers,body:result.bytes});
 });
 return {context,requests,unexpected};
}
test('Builder drains a pending image request before closing the PHP fixture', {timeout: 15000}, async t => {
    const call = fixture(t);
    let started;
    const waiting = new Promise(resolve => { started = resolve; });
    const serve = async input => {
        // Hold a real fixture read until the page closes, as with a lazy preview.
        const closed = once(page, 'close');
        started();
        await closed;
        return call(input);
    };
    const {context, requests, unexpected} = await mount(t, serve, {width: 768, js: true});
    const page = await context.newPage();
    await page.setContent('<img alt="" src="' + origin + '/uploads/service-10/sample.png">', {waitUntil: 'domcontentloaded'});
    await waiting;
    assert.equal(requests.length, 0);
    t.after(() => {
        assert.deepEqual(unexpected, []);
        assert.equal(requests.length, 1);
        assert.equal(requests[0].result.status, 200);
    });
});

registerDesignCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasDockCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasLinksCases({test, fixture, mount, origin, publicOrigin, base});
registerSectionLinkCases({test, fixture, mount, origin, publicOrigin, base});
registerPhotoColorCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasAppearanceCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasWorkspaceCases({test, fixture, mount, origin, publicOrigin, base});
registerOrganizeCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasTextCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasSaveCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasReleaseCases({test, fixture, mount, origin, publicOrigin, base});
registerButtonReviewCases({test, fixture, mount, origin, publicOrigin, base});
registerImageReviewCases({test, fixture, mount, origin, publicOrigin, base});
registerStarterTextCases({test, fixture, mount, origin, publicOrigin, base});
registerShareCardCases({test, fixture, mount, origin, publicOrigin, base});
registerWebsitePreviewCases({test, fixture, mount, origin, base, save});
registerCanvasPreviewCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasStarterCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasHeaderCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasFooterCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasStyleCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasIconCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasHistoryCases({test, fixture, mount, origin, publicOrigin, base, save});
registerCanvasContactCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasMoveCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasPageCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasPhotoCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasGalleryCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasItemsCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasSelectionCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasActionCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasDesignCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasGeometryCases({test, fixture, mount, origin, base});
registerCanvasLibraryCases({test, fixture, mount, origin, publicOrigin, base});
registerPlacementCases({test, fixture, mount, origin, publicOrigin, base});
registerBlockTryCases({test, fixture, mount, origin, publicOrigin, base});
registerBlockSelectionCases({test, fixture, mount, origin, publicOrigin, base});
registerCanvasLayoutCases({test, fixture, mount, origin, publicOrigin, base});

for(const options of [{width:390,js:false,dark:false},{width:1440,js:true,dark:true}])test(`saved structured content through preview review exact delivery and rollback ${options.width} ${options.js?'JS dark':'native noJS'}`,async t=>{
 const call=fixture(t);const saved=await save(call);assert.equal(saved.managedUploads,true);assert.equal(saved.selectedId,null);
 const {context,requests,unexpected}=await mount(t,call,options);const page=await context.newPage();page.setDefaultTimeout(10000);
 await page.goto(origin+base+'/pages/1/preview');await page.getByRole('heading',{name:'Our services',exact:true}).waitFor();
 assert.equal(await page.getByRole('list').count()>0,true);assert.equal(await page.locator('blockquote').count(),1);
 assert.equal(await page.getByRole('img',{name:'Synthetic project photo',exact:true}).evaluate(image=>image.complete&&image.naturalWidth>0),true);
 assert.equal(await page.getByRole('link',{name:'Discuss a project',exact:true}).getAttribute('href'),'/contact');
 await page.goto(origin+base+'/releases');
 assert.equal(await page.getByRole('heading',{level:1}).textContent(),'Review saved website');
 assert.ok((await page.getByRole('heading',{level:1}).boundingBox()).y<500,'Review heading must be in the first viewport, including desktop site navigation');
 const illustration=page.locator('.release-review-heading img');assert.equal(await illustration.getAttribute('alt'),'');assert.equal(await illustration.evaluate(image=>image.complete&&image.naturalWidth===640),true);
 assert.equal(await page.getByText('No release selected',{exact:true}).isVisible(),true);
 assert.equal(await page.getByText('https://site.customer-1.invalid',{exact:true}).isVisible(),true);
 const list=page.getByRole('heading',{name:'Saved pages in this review'}),redirect=page.locator('#redirect-draft-options'),history=page.locator('#release-history');
 assert.equal(await redirect.getAttribute('open'),null);assert.equal(await history.getAttribute('open'),null);
 assert.equal(await list.evaluate(el=>el.getBoundingClientRect().top < document.querySelector('#redirect-draft-options').getBoundingClientRect().top),true);
 const before=await call({path:base+'/releases'});
 const button=page.getByRole('button',{name:'Publish checked release',exact:true});
 await button.click();assert.equal(requests.filter(x=>x.method==='POST').length,0);assert.equal(await page.getByRole('checkbox',{name:'I approve selecting this reviewed release.'}).evaluate(el=>el===document.activeElement&&el.validity.valueMissing),true);
 await page.getByRole('checkbox',{name:'I approve selecting this reviewed release.'}).check();
 await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===base+'/releases'),button.click()]);
 await page.getByRole('status').waitFor();const first=await call({path:base+'/releases'});assert.equal(first.releaseCount,1);assert.notEqual(first.selectedId,null);assert.equal(first.audits,before.audits+1);
 await page.goto(publicOrigin+'/');await page.getByRole('heading',{name:'Design with care',exact:true}).waitFor();
 const publicHtml=(await call({public:true,path:'/'})).body;assert.equal(publicHtml.includes('Private library metadata'),false);assert.equal(publicHtml.includes('sitecritter-release-scene'),false);
 assert.equal(await page.getByRole('img',{name:'Synthetic project photo',exact:true}).evaluate(image=>image.complete&&image.naturalWidth>0),true);
 const frozenPhoto=await page.getByRole('img',{name:'Synthetic project photo',exact:true}).getAttribute('src');assert.match(frozenPhoto,/^\/media\/[a-f0-9]{64}\.png$/);
 const original=await call({public:true,path:frozenPhoto});assert.equal(original.status,200);assert.equal(original.headers['Content-Type'],'image/png');
 for(const path of ['/',frozenPhoto]){const head=await call({public:true,path,method:'HEAD'});assert.equal(head.status,200);assert.equal(head.bytes.length,0);assert.equal(Number(head.headers['Content-Length']),(await call({public:true,path})).bytes.length);}
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 await call({control:'delete_photo'});await page.reload();
 const reloadedPhoto=page.getByRole('img',{name:'Synthetic project photo',exact:true});
 assert.equal(await reloadedPhoto.getAttribute('src'),frozenPhoto);
 // Firefox can leave decode() pending with scripting disabled. The
 // synchronous draw also checks that the native image has usable pixels.
 if(options.js)await reloadedPhoto.evaluate(image=>image.decode());
 assert.ok(await reloadedPhoto.evaluate(image=>{
  const canvas=document.createElement('canvas');
  canvas.width=canvas.height=1;
  const context=canvas.getContext('2d');
  context.drawImage(image,0,0,1,1);
  return image.naturalHeight>0&&context.getImageData(0,0,1,1).data[3]>0;
 }));
 assert.equal(await reloadedPhoto.evaluate(image=>image.complete&&image.naturalWidth>0),true);
 assert.deepEqual((await call({public:true,path:frozenPhoto})).bytes,original.bytes);
 await call({control:'restore_photo'});await save(call,'Updated studio','Second approved design');await page.goto(origin+base+'/releases');
 await page.getByRole('checkbox',{name:'I approve selecting this reviewed release.'}).check();await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'),page.getByRole('button',{name:'Publish checked release',exact:true}).click()]);
 const second=await call({path:base+'/releases'});assert.notEqual(second.selectedId,first.selectedId);assert.equal(second.releaseCount,2);
 await page.getByText('Previous releases and withdrawal',{exact:true}).click();await page.getByLabel('Release',{exact:true}).selectOption(first.selectedId);await page.getByRole('checkbox',{name:'I approve selecting this previous release.'}).check();
 await Promise.all([page.waitForResponse(r=>r.request().method()==='POST'),page.getByRole('button',{name:'Select previous release',exact:true}).click()]);
 const rolled=await call({path:base+'/releases'});assert.equal(rolled.selectedId,first.selectedId);assert.equal(rolled.pages.find(p=>Number(p.id)===1).title,'Updated studio');
 await page.goto(publicOrigin+'/');assert.equal(await page.getByRole('heading',{name:'Design with care',exact:true}).isVisible(),true);assert.equal(await page.getByRole('heading',{name:'Second approved design',exact:true}).count(),0);
 await page.goto(origin+base+'/releases');assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 if(options.js)assert.equal(await page.locator('html').getAttribute('data-bs-theme'),'dark');
 if(process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS){mkdirSync(process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS,`review-${options.width}.png`),fullPage:true});await page.goto(publicOrigin+'/');await page.screenshot({path:resolve(process.env.BUILDER_AUTHORING_RELEASE_SCREENSHOTS,`visitor-${options.width}.png`),fullPage:true});}
 assert.deepEqual(unexpected,[]);
});

test('release review refuses stale images source versions holds current roles and foreign tenants without changing selection',async t=>{
 const call=fixture(t);await save(call);const initial=await call({path:base+'/releases'});const match=initial.body.match(/name="candidate" value="([a-f0-9]{64})"/);assert.ok(match);const candidate=match[1];
 const action=revision=>({_csrf:'authoring-release-token',revision:String(revision),candidate,action:'publish',confirm:'1'});
 const wrong=await call({method:'POST',form:{...action(initial.revision),_csrf:'wrong'}});assert.equal(wrong.status,409);assert.equal(wrong.audits,initial.audits);assert.equal(wrong.selectedId,null);
 const selected=await call({method:'POST',form:action(initial.revision)});assert.equal(selected.status,200);assert.ok(selected.selectedId);
 await call({control:'replace_photo'});const drift=await call({method:'POST',form:action(selected.revision)});assert.equal(drift.status,409);assert.equal(drift.selectedId,selected.selectedId);assert.equal(drift.releaseCount,1);assert.equal(drift.audits,selected.audits);
 await call({control:'delete_photo'});const absent=await call({});assert.match(absent.body,/owned|image|asset|file/i);assert.equal(absent.body.includes('name="candidate"'),false);assert.equal(absent.selectedId,selected.selectedId);assert.equal(absent.audits,selected.audits);
 await call({control:'restore_photo'});const savedAgain=await save(call,'Changed draft','New source');const stale=await call({method:'POST',form:action(selected.revision)});assert.equal(stale.status,409);assert.equal(stale.releaseCount,1);assert.equal(stale.audits,savedAgain.audits);
 await call({control:'hold'});const held=await call({method:'POST',form:action(selected.revision)});assert.equal(held.status,409);assert.equal(held.releaseCount,1);await call({control:'unhold'});
 await call({control:'revoke_role'});const revoked=await call({method:'POST',form:action(selected.revision)});assert.equal(revoked.status,403);assert.equal(revoked.releaseCount,1);await call({control:'restore_role'});
 for(const actor of [2,3]){const denied=await call({actor,method:'POST',form:action(selected.revision)});assert.equal(denied.status,actor===2?404:403);assert.equal(denied.releaseCount,1);assert.equal(denied.audits,savedAgain.audits);assert.equal(denied.body.includes('Design studio'),false);}
});

for(const width of [390,1440])test(`release decisions and native disclosures remain usable with failed decorative art and 200 percent text ${width}`,async t=>{
 const call=fixture(t);await save(call);const {context,unexpected}=await mount(t,call,{width,js:false,dark:false});
 await context.route('**/assets/scenes/**',route=>route.abort());const page=await context.newPage();await page.goto(origin+base+'/releases');
 assert.equal(await page.locator('.release-review-heading img').evaluate(image=>image.complete&&image.naturalWidth===0),true);
 await page.evaluate(()=>{document.documentElement.style.fontSize='200%';});
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
 assert.equal(await page.getByText('No release selected',{exact:true}).isVisible(),true);
 const button=page.getByRole('button',{name:'Publish checked release',exact:true});await button.scrollIntoViewIfNeeded();assert.ok((await button.boundingBox()).height>=44);
 const disclosure=page.getByText('Redirect draft and page exclusions',{exact:true});await disclosure.press('Enter');
 assert.equal(await page.getByLabel('Same-site redirects',{exact:true}).isVisible(),true);assert.equal(await page.getByRole('button',{name:'Save redirect draft',exact:true}).isVisible(),true);
 assert.deepEqual(unexpected,[]);
});

test('animation picked in the block editor survives save and reload and appears in saved preview',async t=>{
 const call=fixture(t);await save(call);
 const {context}=await mount(t,call,{width:1440,js:true,dark:false});
 const page=await context.newPage();page.setDefaultTimeout(7000);await page.goto(origin+base+'/pages/1');
 const drawer=page.locator('details').filter({has:page.locator(':scope > summary.studio-block-summary')}).filter({hasText:'Our services'}).last();
 if(await drawer.getAttribute('open')===null) await drawer.locator(':scope > summary').click();
 await drawer.getByText('Block settings',{exact:true}).click();
 const select=drawer.locator('label').filter({hasText:'Page-load animation'}).locator('select');
 assert.equal(await select.inputValue(),'none');
 await select.selectOption('rise');
 const [saveResponse]=await Promise.all([
  page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===base+'/pages/1'),
  page.locator('#builder-save-button').click(),
 ]);
 assert.ok([200,302].includes(saveResponse.status()));
 await page.goto(origin+base+'/pages/1');
 assert.equal(await page.locator('label').filter({hasText:'Page-load animation'}).locator('select').first().inputValue(),'rise');
 await page.goto(origin+base+'/pages/1/preview');
 const block=page.locator('[data-builder-block]').filter({has:page.getByRole('heading',{name:'Our services',exact:true})});
 assert.equal(await block.getAttribute('data-animation'),'rise');
 assert.equal(await block.evaluate(el=>getComputedStyle(el).animationName),'none');
});

test('owner switches the saved homepage with a native keyboard form while the checked release stays byte exact',async t=>{
 const call=fixture(t);const initial=await call({path:base+'/releases'});
 const candidate=initial.body.match(/name="candidate" value="([a-f0-9]+)"/)?.[1];
 assert.ok(candidate);const save=await call({method:'POST',path:base+'/releases',form:{_csrf:'authoring-release-token',revision:String(initial.revision),candidate,confirm:'1',action:'publish'}});
 assert.equal(save.selectedId,candidate);
 const beforeHome=await call({public:true,path:'/'}),beforeContact=await call({public:true,path:'/contact/'});
 assert.equal(beforeHome.status,200);assert.equal(beforeContact.status,200);
 const {context,requests,unexpected}=await mount(t,call,{width:320,js:false,dark:false});
 const page=await context.newPage();page.setDefaultTimeout(10000);
 await page.goto(origin+base);
 await page.getByText('Change the saved homepage',{exact:true}).press('Enter');
 const target=page.getByLabel('New homepage',{exact:true});await target.press('ArrowDown');
 assert.match(await target.inputValue(),/^\d+:\d+$/);
 const old=page.getByLabel('New address for the current homepage',{exact:true});await old.fill('/our-old-home');
 const button=page.getByRole('button',{name:'Save homepage switch',exact:true});await button.press('Enter');
 assert.equal(requests.filter(x=>x.method==='POST'&&x.path===base+'/homepage').length,0,'confirm checkbox required');
 const confirm=page.getByRole('checkbox',{name:'Change both saved page addresses',exact:true});await confirm.press('Space');
 assert.equal(await confirm.isChecked(),true);
 assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true,'open form fits the narrow layout');
 await Promise.all([page.waitForURL(origin+base+'#link-review'),button.press('Enter')]);
 const switches=requests.filter(x=>x.method==='POST'&&x.path===base+'/homepage');
 assert.equal(switches.length,1);
 assert.equal(switches[0].result.status,302);
 assert.equal(switches[0].result.headers.Location,base+'#link-review');
 await page.getByRole('table',{name:'Pages'}).getByText('/our-old-home',{exact:true}).waitFor();
 const next=await call({path:base+'/releases'});
 assert.equal(next.selectedId,candidate);
 assert.equal(next.audits,save.audits+1);
 assert.equal(next.pages.find(p=>p.title==='Home').slug,'/our-old-home');
 assert.equal(next.pages.find(p=>p.title==='Contact').slug,'/');
 assert.deepEqual((await call({public:true,path:'/'})).bytes,beforeHome.bytes);
 assert.deepEqual((await call({public:true,path:'/contact/'})).bytes,beforeContact.bytes);
 assert.deepEqual(unexpected,[]);
});

registerCanvasFormatCases({test, fixture, mount, origin, base, publicOrigin});
registerSavedTextCases({test, fixture, mount, origin, base, publicOrigin});
registerReleaseRecoveryCases({test, fixture, mount, save, origin, base, publicOrigin, root});

registerPageCopyCases({test, fixture, mount, origin, base, publicOrigin});
