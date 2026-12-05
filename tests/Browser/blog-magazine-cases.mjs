import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerBlogMagazineCases({test,assert,environment,keyboard,fits,origin,base}) {
    for(const mode of [{width:320,theme:'dark',js:false},{width:1440,theme:'light',js:true}]) {
        test(`choose Magazine, preview owned photos and inspect checked article/archive artifacts at ${mode.width}px`,{timeout:90000},async t=>{
            const {page,context,fixture}=await environment(t,mode.width,mode.js,mode.theme);
            const layout='/services/10/builder/blog-layout';
            await fixture({magazineSeed:true,path:layout});
            await page.goto(origin+layout);
            if(mode.js)await page.locator('form[data-inline-active=true]').waitFor();
            await page.locator('[name=layout][value=magazine]').check();
            await keyboard(page,page.getByRole('button',{name:'Save layout',exact:true}));
            if(mode.js)await page.getByRole('status').filter({hasText:'Blog layout is saved.'}).waitFor();
            await page.locator('[name=revision][value="1"]').waitFor({state:'attached'});
            assert.equal(await page.locator('[name=layout][value=magazine]').isChecked(),true);
            await keyboard(page,page.getByRole('link',{name:'Preview article list',exact:true}));
            await page.locator('.blog-index-magazine').waitFor();
            assert.equal(await page.locator('.blog-index-magazine>article').count(),3);
            for(const image of await page.locator('.blog-card-photo').all()) {await image.evaluate(el=>el.decode());assert.equal(await image.evaluate(el=>el.naturalWidth),160);}
            const geometry=await page.locator('.blog-index-magazine>article').evaluateAll(items=>items.map(el=>({x:el.getBoundingClientRect().x,y:el.getBoundingClientRect().y,width:el.getBoundingClientRect().width})));
            if(mode.width===1440){assert.ok(geometry[0].width>geometry[1].width*1.8);assert.equal(geometry[1].y,geometry[2].y);}
            else assert.ok(geometry[0].y<geometry[1].y&&geometry[1].y<geometry[2].y);
            await fits(page);
            if(process.env.BLOG_MAGAZINE_SCREENSHOT_DIR){mkdirSync(process.env.BLOG_MAGAZINE_SCREENSHOT_DIR,{recursive:true});await page.screenshot({path:resolve(process.env.BLOG_MAGAZINE_SCREENSHOT_DIR,'private-'+mode.width+'.png'),fullPage:true});}
            await keyboard(page,page.getByRole('link',{name:'Magazine story 1',exact:true}));
            await page.locator('.blog-article-magazine .blog-magazine-intro').waitFor();
            await page.locator('.blog-magazine-intro img').evaluate(el=>el.decode());
            await fits(page);
            // Select two real fixture releases through the existing checked-review form.
            for(const article of [1,2]) {
                await page.goto(origin+base+'/'+article+'/release');
                await page.getByRole('region',{name:'Prepared release',exact:true}).getByText(/Magazine · Layout version 1/).waitFor();
                await page.getByRole('checkbox',{name:'I reviewed the layout, article versions and addresses in this release.',exact:true}).check();
                await keyboard(page,page.getByRole('button',{name:'Select checked release',exact:true}));
                await page.getByText('This release is already selected.',{exact:true}).waitFor();
                await page.getByRole('region',{name:'Selected release',exact:true}).getByText(/Magazine · Layout version 1/).waitFor();
            }
            const earlier=page.getByRole('region',{name:'Recent checked releases',exact:true}).getByRole('link',{name:/^Review release [a-f0-9]{12}$/});
            await keyboard(page,earlier);
            await page.getByRole('region',{name:'Release to restore',exact:true}).getByText(/Magazine · Layout version 1/).waitFor();
            const selected=(await fixture({path:base+'/2'})).selected;
            assert.equal(JSON.parse(selected.manifestJson).appearance.layout.layout,'magazine');
            const visitor=await context.newPage(),publicOrigin='https://published.example.test';
            await visitor.route('**/*',async route=>{
                const url=new URL(route.request().url());assert.equal(url.origin,publicOrigin,'Published artifacts stay isolated');
                if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
                const file=url.pathname.slice(1)+(url.pathname.endsWith('/')?'index.html':'');
                assert.ok(Object.hasOwn(selected.files,file),'Only exact selected artifact bytes are served: '+file);
                return route.fulfill({contentType:file.endsWith('.html')?'text/html':'image/png',body:Buffer.from(selected.files[file],'base64')});
            });
            await visitor.goto(publicOrigin+'/blog/');
            assert.equal(await visitor.locator('.blog-index-magazine>article').count(),2);
            assert.equal(await visitor.locator('.blog-card-photo').count(),2);
            await visitor.locator('.blog-card-photo').first().evaluate(el=>el.decode());
            await fits(visitor);
            if(process.env.BLOG_MAGAZINE_SCREENSHOT_DIR)await visitor.screenshot({path:resolve(process.env.BLOG_MAGAZINE_SCREENSHOT_DIR,'published-'+mode.width+'.png'),fullPage:true});
            await keyboard(visitor,visitor.getByRole('navigation',{name:'Topics',exact:true}).getByRole('link',{name:'Planning',exact:true}));
            await visitor.waitForURL(url=>url.pathname.startsWith('/blog/topics/'));
            await visitor.locator('.blog-index-magazine>article').first().waitFor();
            assert.equal(await visitor.locator('.blog-index-magazine>article').count(),2);
            await keyboard(visitor,visitor.getByRole('link',{name:'Magazine story 1',exact:true}));
            await visitor.locator('.blog-article-magazine').waitFor();
            assert.equal(await visitor.locator('.article-body-structured img').count(),1);
            await visitor.locator('.article-body-structured img').evaluate(el=>el.decode());
            await visitor.evaluate(()=>document.documentElement.style.fontSize='200%');await fits(visitor);
            // A later private layout choice cannot rewrite the selected snapshot.
            await page.goto(origin+layout);await page.locator('[name=layout][value=reading]').check();
            await keyboard(page,page.getByRole('button',{name:'Save layout',exact:true}));
            if(mode.js)await page.getByRole('status').filter({hasText:'Blog layout is saved.'}).waitFor();
            await page.locator('[name=revision][value="2"]').waitFor({state:'attached'});
            assert.deepEqual((await fixture({path:base+'/2'})).selected,selected);
        });
    }
}
