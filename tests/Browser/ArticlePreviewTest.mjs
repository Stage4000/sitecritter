import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide the local Bootstrap 5.3.3 stylesheet used by the panel.');
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const html = execFileSync(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./article-preview-fixture.php', import.meta.url))], { encoding: 'utf8' })
    .replace('</head>', `<style>${css}</style></head>`);
let browser;
before(async () => { browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' }); });
after(async () => { await browser?.close(); });

for (const width of [390, 720, 1440]) {
    test(`saved draft disclosures have large keyboard targets without JavaScript at ${width}px`, { timeout: 20000 }, async t => {
        const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled: false });
        t.after(() => context.close());
        const page = await context.newPage();
        await page.setContent(html);
        const index = page.getByRole('link', { name: 'Preview article list', exact: true });
        assert.equal(await index.getAttribute('href'), '/services/10/builder/blog-layout/preview');
        assert.ok((await index.boundingBox()).height >= 44);
        assert.equal(await index.getAttribute('target'), null);
        await index.focus();
        assert.ok(await index.evaluate(el => el === document.activeElement));
        const summary = page.getByText('Checks for this saved draft', { exact: true });
        assert.ok((await summary.boundingBox()).height >= 44);
        const search = page.getByText('Search appearance preview', { exact: true });
        assert.ok((await search.boundingBox()).height >= 44);
        for (let i = 0; i < 30 && !(await summary.evaluate(el => el === document.activeElement)); i++) {
            await page.keyboard.press('Tab');
        }
        assert.ok(await summary.evaluate(el => el === document.activeElement));
        assert.ok(await summary.evaluate(el => {
            const css = getComputedStyle(el);
            return css.outlineStyle === 'solid' && parseFloat(css.outlineWidth) >= 3;
        }));
        assert.ok(await summary.evaluate(el => el.parentElement.open));
        await page.keyboard.press('Enter');
        assert.equal(await summary.evaluate(el => el.parentElement.open), false);
        await page.keyboard.press('Enter');
        assert.ok(await summary.evaluate(el => el.parentElement.open));
        assert.ok(await page.getByRole('link', { name: 'Edit the article body' }).isVisible());
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    });
}

test('return from a saved preview to the original filtered older draft and focus its heading without JS', { timeout: 20000 }, async t => {
    const context = await browser.newContext({ viewport: { width: 390, height: 900 }, javaScriptEnabled: false });
    t.after(() => context.close());
    const page = await context.newPage();
    const origin = 'https://private-blog-fixture.test';
    const served = fileURLToPath(new URL('./article-list-return-fixture.php', import.meta.url));
    await context.route('**/*', async route => {
        const url = new URL(route.request().url());
        assert.equal(url.origin, origin);
        const rendered = JSON.parse(execFileSync(process.env.PHP_BINARY || 'php', [served, url.pathname + url.search], { encoding: 'utf8' }));
        await route.fulfill({ status: rendered.status, contentType: 'text/html', body: `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}</style></head><body>${rendered.html}</body></html>` });
    });
    const list = origin + '/services/10/articles?topic=Tips%20%26%20Tools';
    await page.goto(list);
    assert.equal(await page.getByText('Quick & useful <draft> overview', { exact: true }).count(), 0);
    await page.getByRole('link', { name: 'Older articles' }).press('Enter');
    await page.waitForURL(list + '&before=3');
    assert.equal(await page.getByText('Quick & useful <draft> overview', { exact: true }).count(), 1);
    assert.equal(await page.locator('article.message-card draft').count(), 0);
    const preview = page.getByRole('link', { name: 'Preview saved draft: Tip 2' });
    await preview.press('Enter');
    await page.getByRole('heading', { name: 'Preview saved draft' }).waitFor();
    const back = page.getByRole('link', { name: 'Back to saved drafts' });
    assert.equal(await back.getAttribute('href'), '/services/10/articles?topic=Tips%20%26%20Tools&before=3#article-draft-2');
    assert.ok((await back.boundingBox()).height >= 44);
    await back.press('Enter');
    await page.waitForURL(list + '&before=3#article-draft-2');
    const heading = page.getByRole('heading', { name: 'Tip 2', exact: true });
    await heading.waitFor();
    assert.equal(await heading.evaluate(el => el === document.activeElement), true);
    assert.equal(await page.getByRole('heading', { name: 'Another topic' }).count(), 0);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

    for (const query of ['', '?from_drafts=1&topic%5B%5D=oops', '?from_drafts=1&before=0',
        '?from_drafts=1&before=2', '?from_drafts=1&topic=' + 'x'.repeat(81)]) {
        const response = await page.goto(origin + '/services/10/articles/2/preview' + query);
        assert.equal(response.status(), 200);
        assert.equal(await page.getByRole('link', { name: 'Back to saved drafts' }).getAttribute('href'), '/services/10/articles');
    }
});

for(const width of [390,1280])test('choose an exact saved topic from outside the current filtered page at '+width+'px',{timeout:25000},async t=>{
    const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false});
    t.after(()=>context.close());const page=await context.newPage();const origin='https://topic-catalog.example.test';
    const served=fileURLToPath(new URL('./article-list-return-fixture.php',import.meta.url));
    let posts=0;
    await context.route('**/*',async route=>{
        const req=route.request(),url=new URL(req.url());assert.equal(url.origin,origin);
        if(req.method()!=='GET')posts++;
        assert.equal(req.method(),'GET','Choosing a topic must not write a draft or publish.');
        const rendered=JSON.parse(execFileSync(process.env.PHP_BINARY||'php',[served,url.pathname+url.search],{encoding:'utf8'}));
        await route.fulfill({status:rendered.status,contentType:'text/html',body:'<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>'+css+'</style></head><body>'+rendered.html+'</body></html>'});
    });
    await page.goto(origin+'/services/10/articles?topic=Tips%20%26%20Tools&before=3');
    assert.equal(await page.getByRole('heading',{name:'Another topic',exact:true}).count(),0);
    const topics=page.getByLabel('Saved topic',{exact:true});
    assert.deepEqual(await topics.locator('option').allTextContents(),['All topics','News','Tips & Tools']);
    assert.equal(await topics.inputValue(),'Tips & Tools');
    await topics.selectOption('News');
    const apply=page.getByRole('button',{name:'Show saved topic',exact:true});
    await page.keyboard.press('Tab');await apply.focus();
    assert.ok((await apply.boundingBox()).height>=44);
    await apply.press('Enter');await page.waitForURL(url=>url.searchParams.get('topic')==='News'&&!url.searchParams.has('before'));
    await page.getByRole('heading',{name:'Another topic',exact:true}).waitFor();
    assert.equal(await page.getByRole('heading',{name:'Tip 2',exact:true}).count(),0);
    assert.equal(await page.getByRole('textbox',{name:'Topic',exact:true}).inputValue(),'News');
    await page.getByRole('textbox',{name:'Topic',exact:true}).fill('A manual topic not in the catalog');
    await page.getByRole('button',{name:'Filter drafts',exact:true}).press('Enter');
    await page.getByRole('heading',{name:'No saved drafts use A manual topic not in the catalog',exact:true}).waitFor();
    assert.deepEqual(await topics.locator('option').allTextContents(),['All topics','News','Tips & Tools']);
    await topics.selectOption('');
    await apply.press('Enter');await page.waitForURL(url=>url.searchParams.get('topic')==='');
    await page.getByRole('heading',{name:'Saved drafts',exact:true}).waitFor();
    assert.equal(posts,0);assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    const notice=page.getByText('Saving here keeps a private draft. Publishing and automatic scheduling require a separate checked release review.',{exact:true});
    assert.equal(await notice.isVisible(),true);
    for(const role of ['button','link'])assert.equal(await page.getByRole(role,{name:/^(?:Publish|Schedule)(?: (?:now|article|publication))?$/i}).count(),0);
    assert.equal((await page.goto(origin+'/services/11/articles')).status(),404);
});
