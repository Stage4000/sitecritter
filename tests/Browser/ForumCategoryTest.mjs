import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, mkdirSync } from 'node:fs';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORUM_TEST_HTML_DIR, 'Render render-forum-fixtures.php first.');
const bootstrap = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const productCss = readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8');
const html = readFileSync(resolve(process.env.FORUM_TEST_HTML_DIR, 'forum.html'), 'utf8')
    .replace('<main>', '<style>' + bootstrap + '\n' + productCss + '</style><body class="site-product-panel"><main>');
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium', headless: true }); });
after(async () => { await browser?.close(); });

async function fixture(t, width) {
    const context = await browser.newContext({ viewport: { width, height: 800 } });
    t.after(() => context.close());
    const requests = [];
    await context.route('**/*', route => {
        const request = route.request();
        const url = new URL(request.url());
        assert.equal(url.origin, 'http://forum.test');
        assert.equal(request.method(), 'GET');
        if (url.pathname === '/assets/forum-home.css') return route.fulfill({
            contentType: 'text/css', body: readFileSync(new URL('../../public/assets/forum-home.css', import.meta.url))
        });
        if (url.pathname === '/assets/scenes/sitecritter-forum-conversations-v1-1536.webp') return route.fulfill({
            contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url))
        });
        requests.push(url.pathname + url.search);
        return route.fulfill({ contentType: 'text/html', body: html });
    });
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    page.setDefaultNavigationTimeout(8000);
    await page.goto('http://forum.test/services/10/forum');
    return { page, requests };
}

for (const width of [320, 768, 1280]) {
    test(`category cards wrap and retain readable theme colors at ${width}px`, async t => {
        const { page, requests } = await fixture(t, width);
        const tools = page.getByRole('link', {name: 'Back to website tools', exact: true});
        assert.equal(await tools.getAttribute('href'), '/services/10#site-content-hub-heading');
        assert.ok((await tools.boundingBox()).height >= 44);
        assert.equal(await page.locator('.forum-category').count(), 2);
        assert.equal(await page.locator('.forum-category script, .forum-category img').count(), 0);
        assert.equal(await page.evaluate(() => window.forumInjected), undefined);
        assert.ok((await page.locator('.forum-category__description').innerText()).includes('<script>'));
        assert.match(await page.locator('.forum-category').nth(1).innerText(), /Archived.*Threads remain readable/s);
        for (const accent of ['#ffffff', '#000000', '#ff00ff']) {
            await page.locator('main').evaluate((el, value) => el.style.setProperty('--accent', value), accent);
            const styles = await page.locator('.forum-category').first().evaluate(el => {
                const css = getComputedStyle(el);
                return { accent: css.borderInlineStartColor, ink: css.color, surface: css.backgroundColor };
            });
            assert.equal(styles.ink, 'rgb(15, 23, 42)');
            assert.equal(styles.surface, 'rgb(255, 255, 255)');
            assert.equal(styles.accent, { '#ffffff': 'rgb(255, 255, 255)', '#000000': 'rgb(0, 0, 0)', '#ff00ff': 'rgb(255, 0, 255)' }[accent]);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'No horizontal page overflow');
        }
        for (const link of await page.locator('.forum-category a').all()) {
            const box = await link.boundingBox();
            assert.ok(box.width >= 44 && box.height >= 44);
        }
        if (width === 320) {
            await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
            const overflow = await page.evaluate(() => ({scroll: document.documentElement.scrollWidth, viewport: innerWidth,
                elements: [...document.querySelectorAll('*')].filter(el => el.getBoundingClientRect().right > innerWidth + 1)
                    .slice(0, 5).map(el => ({tag: el.tagName, className: el.className, right: Math.round(el.getBoundingClientRect().right)}))}));
            assert.ok(overflow.scroll <= overflow.viewport, 'Forum cards and hero fit at 200% text: ' + JSON.stringify(overflow));
        }
        assert.deepEqual(requests, ['/services/10/forum']);
    });
}

test('keyboard users can focus every card action and repeatedly return to the scoped index', async t => {
    const { page, requests } = await fixture(t, 320);
    const expected = [
        '/services/10/forum/threads?category=7', '/services/10/forum/reports?category=7', '/services/10/forum/categories/7',
        '/services/10/forum/threads?category=8', '/services/10/forum/reports?category=8', '/services/10/forum/categories/8',
    ];
    for (let cycle = 0; cycle < 2; cycle++) {
        const seen = [];
        const focusable=await page.locator('a[href],button,input,select,textarea,summary,[tabindex]').evaluateAll(nodes=>nodes.filter(el=>el.tabIndex>=0&&!el.disabled&&el.checkVisibility()).length+1);
        for (let i = 0; i < focusable && seen.length < expected.length; i++) {
            await page.keyboard.press('Tab');
            const action = await page.evaluate(() => {
                const el = document.activeElement;
                if (!el.matches('.forum-category a')) return null;
                const css = getComputedStyle(el);
                const rect = el.getBoundingClientRect();
                return { href: el.getAttribute('href'), outline: css.outlineStyle, width: parseFloat(css.outlineWidth), offset: parseFloat(css.outlineOffset), left: rect.left, right: rect.right };
            });
            if (action) {
                assert.equal(action.outline, 'solid');
                assert.ok(action.width >= 3 && action.offset >= 3);
                assert.ok(action.left >= 3 && action.right <= 317, 'Focus ring fits viewport');
                seen.push(action.href);
            }
        }
        assert.deepEqual(seen, expected);
        await Promise.all([page.waitForURL('**/services/10/forum/categories/8'), page.keyboard.press('Enter')]);
        await page.goBack();
        assert.equal(new URL(page.url()).pathname, '/services/10/forum');
        // Reset to the start of keyboard traversal after browser history restores focus.
        await page.reload();
    }
    assert.ok(requests.every(path => path.startsWith('/services/10/forum')));
});

async function directory(t,{width=390,javascript=false,theme='light'}={}){
    const child=spawn(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./forum-category-directory-fixture.php',import.meta.url))]);
    const lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    const completion=once(child,'exit');let stderr='',pending=Promise.resolve();
    child.stderr.on('data',bytes=>stderr+=bytes);
    assert.equal(JSON.parse((await lines.next()).value).ready,true,stderr);
    const send=input=>{
        const next=pending.then(async()=>{child.stdin.write(JSON.stringify({path:'/services/10/forum',method:'GET',...input})+'\n');const line=await lines.next();assert.equal(line.done,false,stderr);return JSON.parse(line.value);});
        pending=next.catch(()=>{});return next;
    };
    const origin='https://forum-directory.example.test';
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:javascript,colorScheme:theme});
    await context.addInitScript(theme=>localStorage.setItem('sitecritter:appearance',theme),theme);
    const results=[],dialogs=[];
    context.on('page',page=>page.on('dialog',async dialog=>{dialogs.push(dialog.type());await dialog.dismiss();}));
    t.after(async()=>{
        try{await context.close();await pending;}finally{child.stdin.end();const [code]=await completion;assert.equal(code,0,stderr);assert.equal(stderr,'');}
    });
    await context.route('**/*',async route=>{
        const req=route.request(),url=new URL(req.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:bootstrap});
        assert.equal(url.origin,origin,'Only isolated Forum fixture requests');
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname==='/assets/scenes/sitecritter-forum-conversations-v1-1536.webp')return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        if(url.pathname==='/assets/forum-home.css')return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        if(/^\/assets\/(?:app\.css|panel-product\.css|forum-editor\.js|forum-category-save\.js)$/.test(url.pathname))return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        assert.match(url.pathname,/^\/services\/10\/forum(?:\/categories\/(?:new|[1-9][0-9]*))?$/);
        const result=await send({method:req.method(),path:url.pathname+url.search,form:Object.fromEntries(new URLSearchParams(req.postData()||'')),headers:{HTTP_ACCEPT:req.headers().accept||''}});
        results.push({method:req.method(),url:url.pathname+url.search,...result});
        // Chromium's intercepted POST redirects use the same native refresh transport as the other Forum fixtures.
        // Keep the actual controller status and Location above for the return-context assertions.
        if(result.headers.Location)return route.fulfill({status:200,contentType:'text/html',headers:{refresh:'0; url='+new URL(result.headers.Location,origin).href},body:''});
        return route.fulfill({status:result.status,headers:{'content-type':'text/html',...result.headers},body:result.body});
    });
    const page=await context.newPage();page.setDefaultTimeout(6000);
    const screenshot=async name=>{if(process.env.FORUM_DIRECTORY_SCREENSHOT_DIR){mkdirSync(process.env.FORUM_DIRECTORY_SCREENSHOT_DIR,{recursive:true});await page.screenshot({path:resolve(process.env.FORUM_DIRECTORY_SCREENSHOT_DIR,name+'.png'),fullPage:true});}};
    return {page,context,send,origin,results,dialogs,screenshot};
}

for(const options of [{width:390,javascript:false,theme:'light'},{width:1280,javascript:true,theme:'dark'}])test(`Category directory filters names and status before paging at ${options.width}px ${options.theme}`,{timeout:25000},async t=>{
    const e=await directory(t,options);const {page}=e;
    await page.goto(e.origin+'/services/10/forum?q=Guide&status=active');
    assert.equal(await page.locator('.forum-category').count(),25);
    assert.equal(await page.getByRole('heading',{name:'Guide 54',exact:true}).count(),1);
    assert.equal(await page.getByRole('heading',{name:'Guide 55',exact:true}).count(),0);
    const initial=e.results[0].changes;
    await page.getByRole('link',{name:'Older categories',exact:true}).press('Enter');
    await page.waitForURL('**/forum?q=Guide&status=active&before=6');
    assert.deepEqual(await page.locator('.forum-category h3').allTextContents(),['Guide 4','Guide 2']);
    assert.equal(await page.getByRole('link',{name:'Clear name search',exact:true}).getAttribute('href'),'/services/10/forum?status=active');
    assert.equal(await page.getByRole('link',{name:'Clear status filter',exact:true}).getAttribute('href'),'/services/10/forum?q=Guide');
    await e.screenshot('filtered-older-'+options.width+'-'+options.theme);
    await page.getByLabel('Category name',{exact:true}).fill('東京');
    await page.getByLabel('Category status',{exact:true}).selectOption('all');
    await page.getByRole('button',{name:'Filter categories',exact:true}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('q')==='東京'&&!url.searchParams.has('before'));
    assert.deepEqual(await page.locator('.forum-category h3').allTextContents(),['Été 東京']);
    for(const [query,expected] of [['%','Savings 100% done'],['_','Topic_under'],['!','Bang! one'],['\\','Path\\part']]){
        await page.getByLabel('Category name',{exact:true}).fill(query);await page.getByRole('button',{name:'Filter categories',exact:true}).press('Enter');
        await page.waitForURL(url=>url.searchParams.get('q')===query);
        assert.deepEqual(await page.locator('.forum-category h3').allTextContents(),[expected]);
    }
    const response=await page.goto(e.origin+'/services/10/forum?q=Guide&status=unknown');
    assert.equal(response.status(),422);assert.equal(await page.getByLabel('Category name',{exact:true}).inputValue(),'Guide');
    assert.equal(await page.locator('.forum-category').count(),0);
    assert.equal(await page.getByRole('heading',{name:'Category results are hidden',exact:true}).isVisible(),true);
    await page.getByLabel('Category status',{exact:true}).selectOption('archived');
    await page.getByRole('button',{name:'Filter categories',exact:true}).press('Enter');
    await page.waitForURL(url=>url.searchParams.get('status')==='archived');
    assert.equal(await page.locator('.forum-category').count(),25);assert.equal(await page.getByRole('heading',{name:'Guide 55',exact:true}).isVisible(),true);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    await e.screenshot('archived-'+options.width+'-'+options.theme);
    await page.getByRole('link',{name:'Clear name search',exact:true}).press('Enter');
    await page.waitForURL(e.origin+'/services/10/forum?status=archived');
    assert.equal(await page.getByLabel('Category status',{exact:true}).inputValue(),'archived');
    await page.goto(e.origin+'/services/10/forum?q=Guide&status=archived&before=7');
    await page.getByRole('link',{name:'Clear status filter',exact:true}).press('Enter');
    await page.waitForURL(e.origin+'/services/10/forum?q=Guide');
    assert.equal(await page.getByLabel('Category name',{exact:true}).inputValue(),'Guide');
    assert.equal(await page.getByLabel('Category status',{exact:true}).inputValue(),'all');
    assert.ok(e.results.every(result=>result.method==='GET'&&result.changes===initial),'Filtering, recovery and paging never write data');
});

test('Native create edit archive and restore return to the filtered older category page',{timeout:25000},async t=>{
    const e=await directory(t);const {page}=e;const list='/services/10/forum?q=Guide&status=active&before=6';
    await page.goto(e.origin+list);
    await page.getByRole('link',{name:'Edit category: Guide 2',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'Edit category',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Back to categories',exact:true}).getAttribute('href'),list);
    const action='/services/10/forum/categories/2?q=Guide&status=active&before=6';
    assert.equal(await page.locator('[data-forum-editor-fields]').getAttribute('action'),action);
    await page.getByLabel('Description (optional)',{exact:true}).fill('Saved with the directory context');
    await page.getByRole('button',{name:'Save category',exact:true}).press('Enter');await page.waitForURL(e.origin+list);
    await page.getByRole('link',{name:'Edit category: Guide 2',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Archive category',exact:true}).press('Enter');await page.waitForURL(e.origin+list);
    assert.equal(await page.getByRole('heading',{name:'Guide 2',exact:true}).count(),0);
    const archived='/services/10/forum?q=Guide&status=archived&before=6';
    await page.goto(e.origin+archived);await page.getByRole('link',{name:'Edit category: Guide 2',exact:true}).press('Enter');
    await page.getByRole('button',{name:'Restore category',exact:true}).press('Enter');await page.waitForURL(e.origin+archived);
    assert.equal(await page.getByRole('heading',{name:'Guide 2',exact:true}).count(),0);
    await page.goto(e.origin+list);await page.getByRole('link',{name:'Add category',exact:true}).press('Enter');
    await page.getByLabel('Category name',{exact:true}).fill('Guide newly added');await page.getByRole('button',{name:'Save category',exact:true}).press('Enter');
    await page.waitForURL(e.origin+list);
    assert.deepEqual(await page.locator('.forum-category h3').allTextContents(),['Guide 4','Guide 2']);
    const posts=e.results.filter(result=>result.method==='POST');assert.equal(posts.length,4);
    assert.ok(posts.every(result=>result.status===303));
    assert.ok(posts.every(result=>result.headers.Location===list||result.headers.Location===archived));
    assert.deepEqual(e.dialogs,[]);
});

test('Inline saved and stale category editors keep the original list context and protect drafts',{timeout:25000},async t=>{
    const e=await directory(t,{width:390,javascript:true});const {page}=e;
    const list='/services/10/forum?q=Guide&status=active&before=6',editor='/services/10/forum/categories/2?q=Guide&status=active&before=6';
    await page.goto(e.origin+editor);await page.waitForSelector('form[data-inline-active=true]');
    const token=await page.evaluate(()=>window.documentToken=crypto.randomUUID());
    await page.getByLabel('Description (optional)',{exact:true}).fill('Confirmed inline');
    await page.getByRole('button',{name:'Save category',exact:true}).press('Enter');
    await page.waitForFunction(()=>document.querySelector('[data-forum-editor-fields] [name=revision]').value==='2');
    assert.equal(await page.evaluate(()=>window.documentToken),token);assert.equal(page.url(),e.origin+editor);
    assert.equal(await page.getByRole('link',{name:'Back to categories',exact:true}).getAttribute('href'),list);
    await e.send({method:'POST',path:editor,form:{_csrf:'forum-directory-browser',action:'save',revision:'2',name:'Guide 2',description:'Saved in another tab'}});
    await page.getByLabel('Description (optional)',{exact:true}).fill('Keep this stale draft');
    await page.getByRole('button',{name:'Save category',exact:true}).press('Enter');
    await page.waitForSelector('[data-forum-editor][data-paused=true]');
    assert.equal(await page.getByLabel('Description (optional)',{exact:true}).inputValue(),'Keep this stale draft');
    assert.equal(await page.locator('[data-category-recovery]').getAttribute('href'),editor);
    assert.equal(await page.getByRole('button',{name:'Archive category',exact:true}).isDisabled(),true);
    const popupPromise=page.waitForEvent('popup');await page.locator('[data-category-recovery]').press('Enter');const fresh=await popupPromise;
    await fresh.getByRole('heading',{name:'Edit category',exact:true}).waitFor();
    assert.equal(await fresh.getByLabel('Description (optional)',{exact:true}).inputValue(),'Saved in another tab');
    assert.equal(await fresh.getByRole('link',{name:'Back to categories',exact:true}).getAttribute('href'),list);
    assert.equal(await fresh.evaluate(()=>window.opener),null);
    await page.getByRole('link',{name:'Back to categories',exact:true}).press('Enter');
    assert.equal(page.url(),e.origin+editor,'Declining navigation retains the stale draft');assert.ok(e.dialogs.includes('beforeunload'));
    await e.screenshot('stale-editor-mobile');
});

for(const [width,scale,theme,javascript] of [[320,'200%','dark',false],[390,'200%','light',true],[768,'200%','dark',true],[1280,'200%','light',false],[320,'100%','light',true],[390,'100%','dark',false],[1280,'100%','light',true]])test('Forum home keeps the heading and guidance readable at '+width+'px '+scale,{timeout:25000},async t=>{
 const e=await directory(t,{width,javascript,theme});const {page}=e;
 const list='/services/10/forum?q=Guide&status=active';
 await page.goto(e.origin+list);
 const header=page.locator('.forum-home .forum-workspace-header');
 assert.equal(await header.getByRole('heading',{name:'Forum',exact:true}).count(),1);
 assert.equal(await header.locator('.site-module-description').innerText(),'Organize private discussion categories, read threads and review owner reports.');
 await page.evaluate(scale=>document.documentElement.style.fontSize=scale,scale);
 await page.evaluate(()=>document.fonts.ready);
 const result=await header.evaluate(root=>{
  const style=getComputedStyle(root),copy=root.firstElementChild,copyStyle=getComputedStyle(copy),bounds=root.getBoundingClientRect();
  const capacity=root.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight);
  const fragments=[],clipped=[];
  for(const el of copy.querySelectorAll('h1,p,a')){
   const walk=document.createTreeWalker(el,NodeFilter.SHOW_TEXT);
   while(walk.nextNode()){
    const node=walk.currentNode;
    for(const word of node.textContent.matchAll(/[A-Za-z]+/g)){
     const range=document.createRange();range.setStart(node,word.index);range.setEnd(node,word.index+word[0].length);
     const rects=[...range.getClientRects()],wordWidth=rects.reduce((sum,r)=>sum+r.width,0);
     if(rects.length>1&&wordWidth<=capacity)fragments.push({word:word[0],lines:rects.length});
     if(rects.some(r=>r.left<bounds.left-1||r.right>bounds.right+1))clipped.push(word[0]);
    }
   }
  }
  return {fragments,clipped,capacity,copyWidth:copy.clientWidth-parseFloat(copyStyle.paddingRight)-parseFloat(copyStyle.paddingLeft),headingSize:getComputedStyle(copy.querySelector('h1')).fontSize,grid:style.gridTemplateColumns,artWidth:getComputedStyle(root,'::after').width,artRow:getComputedStyle(root,'::after').gridRowStart,padding:style.padding,viewport:innerWidth};
 });
 assert.deepEqual(result.fragments,[],'Ordinary Forum guidance should not fragment: '+JSON.stringify(result));
 assert.deepEqual(result.clipped,[],'Forum guidance should not clip: '+JSON.stringify(result));
 if(width<=390){
  assert.equal(result.artRow,scale==='200%'?'3':'1','Only constrained text-scaled layouts separate the illustration');
  assert.ok(Math.abs(parseFloat(result.headingSize)-(scale==='200%'?52.8:26.4))<.1);
 }
 assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
 const add=header.getByRole('link',{name:'Add category',exact:true});
 assert.equal(await add.getAttribute('href'),'/services/10/forum/categories/new?q=Guide&status=active');
 const tools=header.locator('summary');
 await tools.focus();await page.keyboard.press('Enter');
 assert.equal(await tools.evaluate(el=>el.parentElement.open),true);
 assert.equal(await header.getByRole('link',{name:'Public reading area',exact:true}).getAttribute('href'),'/services/10/forum/publication');
 assert.equal(await header.getByRole('link',{name:'Preview appearance',exact:true}).getAttribute('href'),'/services/10/forum/appearance-preview');
 for(const control of [add,tools])assert.ok(await control.evaluate(el=>{
  const rect=el.getBoundingClientRect(),frame=el.closest('header').getBoundingClientRect();
  return rect.width>0&&rect.height>=44&&rect.left>=frame.left&&rect.right<=frame.right;
 }),'Header action remains fully contained and usable');
 const before=e.results[0].changes;
 await add.focus();await page.keyboard.press('Enter');
 await page.getByRole('heading',{name:'Add category',exact:true}).waitFor();
 assert.equal(await page.getByRole('link',{name:'Back to categories',exact:true}).getAttribute('href'),list);
 assert.ok(e.results.every(r=>r.method==='GET'&&r.changes===before));
});
