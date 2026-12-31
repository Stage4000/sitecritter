import {test,before,after} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync,writeFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL} from 'node:url';
import {loadFixtureImages} from './screenshot-owned-images.mjs';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const directory=process.env.WORKSPACE_APPEARANCE_HTML_DIR;
assert.ok(directory,'Generate the screenshot HTML fixtures first.');
const manifest=JSON.parse(readFileSync(resolve(directory,'manifest.json'),'utf8'));
const fixtureImages=loadFixtureImages(manifest,directory);
const entries=manifest.entries.filter(e=>e.role==='customer'&&/<(?:div|section|main)\b[^>]*\bclass="[^"]*\b(?:site-workspace|site-builder-overview)\b/.test(readFileSync(resolve(directory,e.file),'utf8')));
assert.ok(entries.length>=48,'Retain coverage of every existing workspace fixture.');
assert.ok(entries.some(entry=>entry.view==='customer/builder-index'),'Retain the Builder overview in the workspace appearance inventory.');
const css=readFileSync(new URL('../../public/assets/app.css',import.meta.url));
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const productCss=readFileSync(new URL('../../public/assets/panel-product.css',import.meta.url));
const reports=[];let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{
    await browser?.close();
    if(process.env.WORKSPACE_APPEARANCE_REPORT){const target=resolve(process.env.WORKSPACE_APPEARANCE_REPORT);writeFileSync(target,JSON.stringify({scope:'synthetic private workspace rendering; not authentication or human acceptance',source_inputs:manifest.entries.length,selected_workspace_inputs:entries.length,renders:reports},null,2)+'\n');}
});
async function open(t,entry,{width,theme,javascript=true,textScale=1,forcedColors=false}){
    const context=await browser.newContext({viewport:{width,height:1000},javaScriptEnabled:javascript,colorScheme:javascript?(theme==='dark'?'light':'dark'):theme,forcedColors:forcedColors?'active':'none'});
    t.after(()=>context.close());
    await context.addInitScript(theme=>localStorage.setItem('sitecritter:appearance',theme),theme);
    const html=readFileSync(resolve(directory,entry.file),'utf8');
    await context.route('**/*',async route=>{
        const url=new URL(route.request().url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        if(fixtureImages.has(url.href))return route.fulfill(fixtureImages.get(url.href));
        assert.equal(url.origin,'https://appearance.example.test','No live or external module requests');
        if(fixtureImages.has(url.pathname + url.search))return route.fulfill(fixtureImages.get(url.pathname + url.search));
        if (/^\/assets\/scenes\/sitecritter-(?:builder|guide|workshop)-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public' + url.pathname, import.meta.url))});
        if(url.pathname==='/assets/app.css')return route.fulfill({contentType:'text/css',body:Buffer.concat([css,Buffer.from('\nhtml{font-size:'+textScale*100+'%;}')])});
        if(url.pathname==='/assets/panel-product.css')return route.fulfill({contentType:'text/css',body:productCss});
        // Serve the real scoped estimate layout, including recovery link targets.
        if(url.pathname==='/assets/store-estimates.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/store-estimates.css',import.meta.url))});
        if(url.pathname==='/assets/store-variant-batch.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/store-variant-batch.css',import.meta.url))});
        if(url.pathname==='/assets/forum-publication.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/forum-publication.css',import.meta.url))});
        if(url.pathname==='/assets/store-quote-options.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/store-quote-options.css',import.meta.url))});
        if(url.pathname==='/assets/store-catalog-publication.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/store-catalog-publication.css',import.meta.url))});
        if(url.pathname==='/assets/store-destinations.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/store-destinations.css',import.meta.url))});
        if(url.pathname==='/assets/media-descriptions.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/media-descriptions.css',import.meta.url))});
        if(url.pathname==='/assets/site-connection.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/site-connection.css',import.meta.url))});
        if(url.pathname==='/assets/article-body.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/article-body.css',import.meta.url))});
        if(url.pathname==='/assets/member-downloads.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/member-downloads.css',import.meta.url))});
        if(url.pathname==='/assets/paid-member-workspace.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/paid-member-workspace.css',import.meta.url))});
        if(url.pathname==='/assets/builder-sections.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public/assets/builder-sections.css',import.meta.url))});
        if(['/assets/website-directory.css', '/assets/saved-page-preview.css', '/assets/block-studio.css','/assets/media-library.css'].includes(url.pathname))return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        if(['/assets/scenes/sitecritter-builder-scene-v1-640.webp','/assets/scenes/sitecritter-media-scene-v1-640.webp','/assets/scenes/sitecritter-release-scene-v1-640.webp'].includes(url.pathname))return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        if(url.pathname==='/'+entry.file)return route.fulfill({contentType:'text/html',body:html});
        // Module scripts are deliberately unavailable in this appearance-only
        // suite. Routed interaction suites exercise the enhancements separately.
        if(url.pathname.endsWith('.js'))return route.abort();
        if(url.pathname==='/assets/sitecritter-guide-mascot.webp')return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        return route.fulfill({status:204});
    });
    const page=await context.newPage();
    await page.goto('https://appearance.example.test/'+entry.file,{waitUntil:'load'});
    return page;
}
async function audit(page,theme,{forcedColors=false}={}){
    return page.evaluate(({theme,forcedColors})=>{
        const root=document.querySelector('#sitecritter-app-main > :is(.site-workspace, .site-builder-overview)');
        const issues=[];if(!root)return ['Workspace is not a direct child of the app main'];
        const rgb=s=>{const n=s.match(/[\d.]+/g).map(Number);return [n[0],n[1],n[2],n[3]??1];};
        const blend=(a,b)=>a.slice(0,3).map((n,i)=>n*a[3]+b[i]*(1-a[3]));
        const bg=el=>{if(!el)return [255,255,255];const c=rgb(getComputedStyle(el).backgroundColor);return c[3]===1?c.slice(0,3):blend(c,bg(el.parentElement));};
        const lum=c=>{const n=c.map(x=>x/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return n[0]*.2126+n[1]*.7152+n[2]*.0722;};
        const ratio=(a,b)=>(Math.max(lum(a),lum(b))+.05)/(Math.min(lum(a),lum(b))+.05);
        const visible=el=>{const r=el.getBoundingClientRect(),c=getComputedStyle(el);return r.width>0&&r.height>0&&c.visibility!=='hidden'&&c.display!=='none';};
        const name=el=>el.tagName.toLowerCase()+(el.id?'#'+el.id:'')+' '+(el.textContent||el.getAttribute('aria-label')||'').trim().replace(/\s+/g,' ').slice(0,65);
        const same=(a,b)=>a.slice(0,3).join(',')===b.join(',');
        const canvas=theme==='dark'?[24,23,26]:[247,247,248],ink=theme==='dark'?[246,243,245]:[36,33,38],surface=theme==='dark'?[36,34,39]:[255,255,255],action=theme==='dark'?[255,155,168]:[180,35,50];
        if(!forcedColors){
            if(!same(bg(document.body),canvas))issues.push('Canvas differs from Dashboard palette: '+bg(document.body));
            if(!same(rgb(getComputedStyle(root).color),ink))issues.push('Workspace text differs from Dashboard palette');
            for(const el of root.querySelectorAll('.site-navigation .site-link,.site-navigation-compact summary')){
                if(!visible(el))continue;
                // Keep the rail neutral and accent the current tool and its menu toggle.
                const expected=el.matches('summary,[aria-current]')?action:ink;
                if(!same(rgb(getComputedStyle(el).color),expected))issues.push('Navigation state differs: '+name(el));
            }
            for(const el of root.querySelectorAll('.card,.message-card,.forum-category,.forum-thread,.store-quote-preview__panel')){
                if(!visible(el))continue;
                // Explicit semantic/next-step panels have their own paired colors.
                if(el.matches('.bg-body-tertiary,.bg-warning-subtle,.bg-info-subtle,.bg-success-subtle,.bg-danger-subtle'))continue;
                if(!same(bg(el),surface))issues.push('Panel surface differs: '+name(el));
            }
            for(const el of root.querySelectorAll('*')){
                if(!visible(el)||el.closest('button:disabled,input:disabled,[aria-disabled=true]'))continue;
                const own=[...el.childNodes].filter(n=>n.nodeType===Node.TEXT_NODE).map(n=>n.textContent).join('').trim();
                const input=el.matches('input:not([type=hidden]):not([type=checkbox]):not([type=radio]),textarea,select');
                if(!own&&!input)continue;
                const c=getComputedStyle(el),paper=bg(el),color=blend(rgb(c.color),paper);
                const large=parseFloat(c.fontSize)>=24||(parseFloat(c.fontSize)>=18.66&&parseInt(c.fontWeight)>=700);
                const contrast=ratio(color,paper);
                if(contrast<(large?3:4.5))issues.push('Text contrast '+contrast.toFixed(2)+': '+name(el));
            }
        }
        for(const el of root.querySelectorAll('.forum-category,.forum-thread,.blog-index-drafts article,.store-product-preview__card,.store-quote-preview__panel')){
            const property=el.matches('.blog-index-drafts article')?'--blog-accent':el.matches('.forum-category,.forum-thread')?'--forum-accent':el.matches('.store-quote-preview__panel')?'--store-quote-accent':'--accent';
            const accent=getComputedStyle(el).getPropertyValue(property).trim();
            if(!accent)continue;
            const probe=document.createElement('span');probe.style.color=accent;el.append(probe);
            const expected=getComputedStyle(probe).color;probe.remove();
            const actual=el.matches('.blog-index-drafts article')?getComputedStyle(el).borderTopColor:getComputedStyle(el).borderLeftColor;
            if(!forcedColors&&actual!==expected)issues.push('Saved decorative accent changed: '+name(el));
        }
        const focused=document.activeElement;
        if(root.contains(focused)&&focused.matches('a,button,input,select,textarea,summary')){
            const outline=getComputedStyle(focused);
            if(outline.outlineStyle==='none'||parseFloat(outline.outlineWidth)<2)issues.push('Visible keyboard outline missing: '+name(focused));
            else if(!forcedColors&&ratio(rgb(outline.outlineColor),bg(focused.parentElement))<3)issues.push('Keyboard outline contrast below 3: '+name(focused));
        }
        for(const el of root.querySelectorAll('.article-form textarea')){
            const minimum=el.classList.contains('article-body')?320:140;
            if(visible(el)&&el.getBoundingClientRect().height<minimum)issues.push('Article writing area collapsed below '+minimum+'px: '+name(el));
        }
        for(const el of root.querySelectorAll('button,.site-link,.form-control:not(textarea),.form-select,.site-navigation-compact summary,.article-form input,.article-form select')){
            if(el.matches('.article-implicit-save')){
                const bounds=el.getBoundingClientRect();
                if(el.getAttribute('aria-hidden')!=='true'||el.tabIndex!==-1||bounds.width>1||bounds.height>1||getComputedStyle(el).clipPath==='none')
                    issues.push('Implicit Save draft must remain visually hidden and out of the tab order');
                continue;
            }
            if(el.matches('input[type=checkbox],input[type=radio]')&&[...el.labels].some(label=>visible(label)&&label.getBoundingClientRect().height>=43.5))continue;
            if(visible(el)&&el.getBoundingClientRect().height<43.5)issues.push('Target shorter than 44px: '+name(el));
        }
        if(document.documentElement.scrollWidth>innerWidth)issues.push('Horizontal document overflow '+document.documentElement.scrollWidth+' > '+innerWidth);
        return [...new Set(issues)];
    },{theme,forcedColors});
}
const variants=[{width:360,theme:'light'},{width:1440,theme:'dark'}];
for(const entry of entries)for(const options of variants)test(`${entry.id} ${entry.view} ${options.width}px ${options.theme}`,{timeout:30000},async t=>{
    const page=await open(t,entry,options);const issues=await audit(page,options.theme);
    const navigation=page.locator('.site-navigation .site-link:visible').first();
    if(await navigation.count()){
        await navigation.focus();issues.push(...await audit(page,options.theme));
    }
    if(process.env.WORKSPACE_APPEARANCE_SCREENSHOTS){mkdirSync(process.env.WORKSPACE_APPEARANCE_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.WORKSPACE_APPEARANCE_SCREENSHOTS,entry.id+'-'+options.width+'-'+options.theme+'.png'),fullPage:true});}
    reports.push({id:entry.id,view:entry.view,...options,issues});assert.deepEqual([...new Set(issues)],[]);
});
const nativeViews=new Set(['customer/builder-index','customer/builder-project-preview','customer/builder-project-source-review','customer/article-editor','customer/forum-category','customer/forum-thread','customer/store-product-editor','customer/store-variant-editor','customer/paid-access-editor','customer/messages-index','customer/media-index']);
for(const entry of entries.filter(e=>nativeViews.has(e.view)))test(`${entry.id} native 320px dark with 200% text`,{timeout:30000},async t=>{
    const options={width:320,theme:'dark',javascript:false,textScale:2};const page=await open(t,entry,options);
    const issues=await audit(page,options.theme);
    if(entry.view==='customer/builder-project-preview') {
        const check=page.getByRole('button',{name:'Check project',exact:true});
        const control=await check.count()?check:page.getByRole('link',{name:'Back to Builder',exact:true});
        await control.focus();
        issues.push(...await audit(page,options.theme));
    }
    if(entry.view==='customer/builder-project-source-review') {
        await page.getByRole('button',{name:'Download SiteCritter project',exact:true}).focus();
        issues.push(...await audit(page,options.theme));
    }
    reports.push({id:entry.id,view:entry.view,...options,issues});assert.deepEqual([...new Set(issues)],[]);
});
test('Forced colors retain named navigation and a visible keyboard outline',async t=>{
    const entry=entries.find(e=>e.view==='customer/forum-category');const page=await open(t,entry,{width:390,theme:'dark',forcedColors:true});
    const menu=page.getByRole('navigation',{name:'Website navigation',exact:true});
    const summary=menu.locator('summary');await summary.focus();assert.notEqual(await summary.evaluate(el=>getComputedStyle(el).outlineStyle),'none');assert.equal(await summary.evaluate(el=>el.getBoundingClientRect().height>=44),true);
});

for(const view of ['home','admin/support-inbox'])for(const theme of ['light','dark'])test(`${view} keeps its separate appearance in ${theme}`,async t=>{
    const entry=manifest.entries.find(e=>e.view===view);assert.ok(entry);
    const page=await open(t,entry,{width:1440,theme});
    assert.equal(await page.locator('#sitecritter-app-main').count(),1);
    assert.equal(await page.locator('#sitecritter-app-main > .site-workspace').count(),0);
    assert.equal(await page.locator('body').evaluate(el=>getComputedStyle(el).getPropertyValue('--dash-canvas').trim()),'');
});

test('Builder overview distinguishes creating a draft from reviewing publication', async t=>{
    const entry=manifest.entries.find(e=>e.view==='customer/builder-index');
    assert.ok(entry,'Builder overview fixture exists');
    const page=await open(t,entry,{width:320,theme:'dark',javascript:false});
    const header=page.locator('.site-builder-overview-header');
    await header.getByRole('heading',{name:'Website Builder',exact:true}).waitFor();
    assert.equal(await header.getByRole('link').count(),1);
    const create=header.getByRole('link',{name:'Create page',exact:true});
    assert.equal(await create.getAttribute('href'),'/services/10/builder/pages/create#design');
    const tools=page.getByRole('navigation',{name:'Builder tools',exact:true});
    assert.match(await tools.getByRole('link',{name:'Redirects and publish review',exact:true}).getAttribute('href'),/\/builder\/releases$/);
    for (const link of [create,...await tools.getByRole('link').all()]){
        assert.ok((await link.boundingBox()).height>=44);
        await link.focus();
        assert.equal(await link.evaluate(el=>el===document.activeElement),true);
    }
    const status=page.locator('.site-builder-overview-status');
    assert.match(await status.innerText(),/Publish status[\s\S]*Pages[\s\S]*Last published/);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for (const id of ['error-404', 'state-site-connection-unavailable', 'state-support-unavailable',
    'state-store-stock-worksheet-unavailable', 'state-store-stock-history-unavailable']) {
    test(`${id} keeps recovery actions reachable at 320px with 200% text`, async t => {
        const entry = manifest.entries.find(item => item.id === id);
        assert.ok(entry, 'Recovery fixture required');
        const page = await open(t, entry, {width: 320, theme: 'dark', javascript: false, textScale: 2});
        const main = page.locator('#sitecritter-app-main');
        assert.equal(await main.locator('h1').count(), 1);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), 320);
        const actions = main.locator('a.btn, button[type=submit]');
        assert.ok(await actions.count() > 0);
        for (const action of await actions.all()) {
            await action.focus();
            const box = await action.boundingBox();
            assert.ok(box && box.x >= 0 && box.x + box.width <= 321 && box.height >= 44,
                `${id} must fit the focused action: ${await action.innerText()}`);
        }
        if (id === 'state-support-unavailable') {
            const end = main.getByRole('button', {name: 'End support session'});
            assert.equal(await end.evaluate(button => button.form.method), 'post');
            assert.equal(await end.evaluate(button => button.form.getAttribute('action')), '/admin/customer-support/end');
        }
    });
}
