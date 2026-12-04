import {test} from 'node:test';
import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';
import {createServer} from 'node:http';
import {createInterface} from 'node:readline';
import {readFileSync,writeFileSync,mkdirSync} from 'node:fs';
import {resolve} from 'node:path';
import {fileURLToPath,pathToFileURL} from 'node:url';
import {createHash} from 'node:crypto';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE?pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href:'playwright-core');
const reports=[];
const fixture=fileURLToPath(new URL('../Integration/fixtures/blog-checked-publication.php',import.meta.url));
const hash=bytes=>createHash('sha256').update(bytes).digest('hex');
async function reach(page,control){
    for(let count=0;count<150&&!await control.evaluate(el=>el===document.activeElement);count++)await page.keyboard.press('Tab');
    assert.ok(await control.evaluate(el=>{const s=getComputedStyle(el);return el===document.activeElement&&(s.outlineStyle!=='none'||s.boxShadow!=='none');}),'Actual Tab navigation reaches the control with visible focus');
}
for(const [width,theme]of [[390,'light'],[1440,'dark']])test(`managed upload photos survive checked Blog selection, stale review and restore at ${width}px ${theme} without JavaScript`,{timeout:60000},async t=>{
    assert.ok(process.env.FORMS_BOOTSTRAP_CSS,'Provide local Bootstrap CSS');
    const child=spawn(process.env.PHP_BINARY||'php',['-d','display_errors=stderr',fixture,'--managed-uploads']);
    const completion=once(child,'exit'),lines=createInterface({input:child.stdout,crlfDelay:Infinity})[Symbol.asyncIterator]();
    let stderr='',pending=Promise.resolve(),browser,context,server,origin;const serverErrors=[];
    child.stderr.setEncoding('utf8').on('data',chunk=>stderr+=chunk);
    function call(input){const result=pending.then(async()=>{child.stdin.write(JSON.stringify(input)+'\n');const next=await lines.next();assert.equal(next.done,false,stderr);return JSON.parse(next.value).value;});pending=result.catch(()=>{});return result;}
    t.after(async()=>{await context?.close();await browser?.close();if(server)await new Promise(done=>server.close(done));await pending;child.stdin.end();const [code]=await completion;assert.equal(code,0,stderr);});
    const source=await call({op:'source-photo'});assert.equal(source.managedUploads,true,'Use a real configured upload-root symlink');assert.equal(source.status,200);
    const original=Buffer.from(source.bodyBase64,'base64');assert.equal(hash(original),source.sha256);
    const first=await call({op:'draft',title:'Harbor photo journal',body:'Reviewed journal text. <b>Literal markup</b>',asset:1,author:'Morgan',topic:'Harbor',revision:0});
    browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
    context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false,colorScheme:theme});
    const transactions=[],photoResponses=[];
    const serve=async route=>{
        const req=route.request(),url=new URL(req.url());
        if(url.href==='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css')return route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)});
        assert.equal(url.origin,origin,'No live or external requests');
        if(['/assets/app.css','/assets/panel-product.css'].includes(url.pathname))return route.fulfill({contentType:'text/css',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        if(url.pathname==='/uploads/service-10/photo.png'){
            const photo=await call({op:'source-photo'});photoResponses.push({path:url.pathname,status:photo.status,sha256:photo.sha256,source:true});
            return route.fulfill({status:photo.status,contentType:photo.mime,body:Buffer.from(photo.bodyBase64,'base64')});
        }
        if(url.pathname.startsWith('/blog/')){
            const delivery=await call({op:'delivery'}),relative=url.pathname.slice(1)+(url.pathname.endsWith('/')?'index.html':''),encoded=delivery.files[relative];
            if(!encoded)return route.fulfill({status:404,contentType:'text/html',body:'<!doctype html><title>Not found</title><p>Not found.</p>'});
            const bytes=Buffer.from(encoded,'base64'),photo=url.pathname.startsWith('/blog/media/');
            if(photo){assert.match(url.pathname,/^\/blog\/media\/[a-f0-9]{64}\.png$/);assert.equal(hash(bytes),url.pathname.match(/([a-f0-9]{64})\.png$/)[1]);photoResponses.push({path:url.pathname,status:200,sha256:hash(bytes),source:false});}
            return route.fulfill({status:200,contentType:photo?'image/png':'text/html',body:bytes});
        }
        assert.match(url.pathname,/^\/services\/10\/articles\/[1-9][0-9]*\/(preview|release)$/);
        const response=await call({op:'route',method:req.method(),path:url.pathname,query:Object.fromEntries(url.searchParams),form:Object.fromEntries(new URLSearchParams(req.postData()||''))});
        transactions.push({method:req.method(),path:url.pathname,status:response.status,location:response.headers.Location??null});
        return route.fulfill({status:response.status,headers:response.headers,contentType:'text/html',body:response.body});
    };
    server=createServer(async(req,res)=>{
        try{let body='';for await(const chunk of req)body+=chunk;
            await serve({request:()=>({url:()=>origin+req.url,method:()=>req.method,postData:()=>body}),fulfill:async({status=200,headers={},contentType,body=''})=>{res.writeHead(status,{...(contentType?{'Content-Type':contentType}:{}),...headers});res.end(body);}});
        }catch(error){serverErrors.push(error.stack);res.writeHead(500,{'Content-Type':'text/plain'});res.end('Fixture request failed.');}
    });
    server.listen(0,'127.0.0.1');await once(server,'listening');origin='http://127.0.0.1:'+server.address().port;
    await context.route('https://cdn.jsdelivr.net/**',route=>route.fulfill({contentType:'text/css',body:readFileSync(process.env.FORMS_BOOTSTRAP_CSS)}));
    const page=await context.newPage();page.setDefaultTimeout(8000);const main=page.getByRole('main');
    async function capture(name){assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth),false,name+' has no mobile/desktop overflow');if(process.env.BLOG_MANAGED_SCREENSHOTS){mkdirSync(process.env.BLOG_MANAGED_SCREENSHOTS,{recursive:true});await page.screenshot({path:resolve(process.env.BLOG_MANAGED_SCREENSHOTS,`${name}-${width}-${theme}.png`),fullPage:true});}}
    async function decodedPhoto(expected){const image=main.locator('img').first();await image.waitFor();await image.evaluate(el=>el.decode());assert.ok(await image.evaluate(el=>el.complete&&el.naturalWidth>0));const src=await image.getAttribute('src'),receipt=photoResponses.findLast(p=>p.path===src);assert.equal(receipt?.status,200);assert.equal(receipt.sha256,hash(expected));const response=await page.request.get(origin+src);assert.equal(response.status(),200);assert.equal(hash(await response.body()),hash(expected));return src;}
    async function confirm(label,message){const box=main.getByRole('checkbox');await reach(page,box);await page.keyboard.press('Space');const button=main.getByRole('button',{name:label,exact:true});await reach(page,button);assert.ok((await button.boundingBox()).height>=44);await page.keyboard.press('Enter');await main.getByRole('status').filter({hasText:message}).waitFor();}
    await page.goto(`${origin}/services/10/articles/${first}/preview`);await decodedPhoto(original);await capture('draft-photo');
    const reviewLink=main.getByRole('link',{name:'Review Blog release',exact:true});await reach(page,reviewLink);await page.keyboard.press('Enter');await main.getByRole('region',{name:'Prepared release'}).waitFor();
    assert.match(await main.getByRole('region',{name:'Prepared release'}).innerText(),new RegExp('/blog/media/'+source.sha256+'\\.png'));await capture('prepared-photo-review');
    await confirm('Select checked release','Checked Blog release selected.');
    const initial=await call({op:'delivery'});assert.equal(initial.files[`blog/media/${source.sha256}.png`],source.bodyBase64);
    await page.goto(`${origin}/blog/harbor-photo-journal/`);await decodedPhoto(original);await main.getByText('Reviewed journal text. <b>Literal markup</b>',{exact:true}).waitFor();assert.equal(await main.locator('b').count(),0);await capture('selected-public-photo');
    await call({op:'draft',article:first,title:'Harbor photo journal',body:'Private second article version.',asset:1,author:'Morgan',topic:'Harbor',revision:1});
    await page.goto(`${origin}/services/10/articles/${first}/release`);await main.getByRole('region',{name:'Prepared release'}).waitFor();await call({op:'image'});
    const box=main.getByRole('checkbox');await reach(page,box);await page.keyboard.press('Space');await reach(page,main.getByRole('button',{name:'Select checked release',exact:true}));await page.keyboard.press('Enter');
    await main.getByRole('alert').waitFor();assert.equal(transactions.at(-1).status,409);assert.equal(await main.getByRole('button',{name:'Select checked release',exact:true}).count(),0);assert.deepEqual(await call({op:'delivery'}),initial);await capture('stale-photo-recovery');
    const fresh=main.getByRole('link',{name:'Open a fresh release review',exact:true});await reach(page,fresh);await page.keyboard.press('Enter');await main.getByRole('region',{name:'Prepared release'}).waitFor();
    const changed=await call({op:'source-photo'});assert.notEqual(changed.sha256,source.sha256);await confirm('Select checked release','Checked Blog release selected.');
    await page.goto(`${origin}/blog/harbor-photo-journal/`);await decodedPhoto(Buffer.from(changed.bodyBase64,'base64'));await main.getByText('Private second article version.',{exact:true}).waitFor();
    await call({op:'remove-image'});assert.equal((await call({op:'source-photo'})).status,404);assert.equal((await page.request.get(origin+'/uploads/service-10/photo.png')).status(),404);
    await page.reload();await decodedPhoto(Buffer.from(changed.bodyBase64,'base64'));await capture('frozen-photo-source-removed');
    await page.goto(`${origin}/services/10/articles/${first}/release`);const earlier=main.getByRole('link',{name:/^Review release [a-f0-9]{12}$/});await reach(page,earlier);await page.keyboard.press('Enter');await main.getByRole('region',{name:'Release to restore'}).waitFor();await confirm('Restore previous release','Previous Blog release selected. Your editor drafts are unchanged.');
    assert.deepEqual(await call({op:'delivery'}),initial);await page.goto(`${origin}/blog/harbor-photo-journal/`);await decodedPhoto(original);await main.getByText('Reviewed journal text. <b>Literal markup</b>',{exact:true}).waitFor();await capture('restored-public-photo');
    const savedDraft=await call({op:'route',path:`/services/10/articles/${first}/preview`});assert.equal(savedDraft.status,200);assert.match(savedDraft.body,/Private second article version\./,'Restoring public delivery preserves the newer saved editor draft');
    assert.deepEqual(serverErrors,[]);
    const posts=transactions.filter(r=>r.method==='POST');assert.deepEqual(posts.map(r=>r.status),[303,409,303,303]);
    for(const [i,row]of transactions.entries())if(row.status===303){assert.equal(row.location,row.path);assert.equal(transactions[i+1]?.method,'GET','Browser follows actual303 as GET');assert.equal(transactions[i+1]?.path,row.location);}
    reports.push({width,theme,javascript:false,managedUploads:source.managedUploads,transactions,photoResponses});
    if(process.env.BLOG_MANAGED_REPORT)writeFileSync(resolve(process.env.BLOG_MANAGED_REPORT),JSON.stringify({scope:'Actual HTTP303 owner-controller redirects and authoritative selected-delivery bytes on disposable SQL/managed symlink uploads; no live hosting or login acceptance',reports},null,2)+'\n');
});
