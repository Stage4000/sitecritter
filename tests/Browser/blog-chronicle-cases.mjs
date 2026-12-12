import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

export function registerBlogChronicleCases({test,assert,environment,keyboard,fits,origin,base}) {
    for(const mode of [{width:320,theme:'dark',js:false},{width:768,theme:'light',js:false},{width:1200,theme:'light',js:true}]) {
        test(`Chronicle keeps a mixed-photo editorial list through private preview and checked release at ${mode.width}px`,{timeout:90000},async t=>{
            const {page,context,fixture}=await environment(t,mode.width,mode.js,mode.theme);
            const layout='/services/10/builder/blog-layout';
            await fixture({chronicleSeed:true,path:layout});
            await page.goto(origin+layout);
            if(mode.js)await page.locator('form[data-inline-active=true]').waitFor();
            await page.locator('[name=layout][value=chronicle]').check();
            await keyboard(page,page.getByRole('button',{name:'Save layout',exact:true}));
            if(mode.js)await page.getByRole('status').filter({hasText:'Blog layout is saved.'}).waitFor();
            await page.locator('[name=revision][value="1"]').waitFor({state:'attached'});
            await keyboard(page,page.getByRole('link',{name:'Preview article list',exact:true}));
            const cards=page.locator('.blog-index-chronicle>.blog-chronicle-card');
            await cards.first().waitFor();
            assert.equal(await cards.count(),3);
            assert.equal(await page.locator('.blog-index-chronicle .blog-card-photo').count(),2);
            assert.equal(await cards.filter({hasText:'A field guide to choosing materials'}).locator('img').count(),0);
            await page.locator('.blog-card-photo').first().evaluate(el=>el.decode());
            const boxes=await cards.first().evaluate(el=>({copy:el.querySelector('.blog-card-copy').getBoundingClientRect().toJSON(),photo:el.querySelector('img').getBoundingClientRect().toJSON()}));
            if(mode.width>=768)assert.ok(boxes.photo.x>boxes.copy.x+boxes.copy.width-1,'Cover belongs beside the headline');
            else assert.ok(boxes.photo.y>=boxes.copy.y+boxes.copy.height-1,'Cover follows copy on a narrow screen');
            await fits(page);
            if(process.env.BLOG_CHRONICLE_SCREENSHOT_DIR){mkdirSync(process.env.BLOG_CHRONICLE_SCREENSHOT_DIR,{recursive:true});await page.screenshot({path:resolve(process.env.BLOG_CHRONICLE_SCREENSHOT_DIR,'private-'+mode.width+'.png'),fullPage:true});}
            await keyboard(page,page.getByRole('link',{name:'The workshop behind every repair',exact:true}));
            await page.locator('.blog-article-chronicle .blog-chronicle-intro').waitFor();
            await fits(page);
            await page.goto(origin+base+'/1/release');
            await page.getByRole('region',{name:'Prepared release',exact:true}).getByText(/Chronicle · Layout version 1/).waitFor();
            await page.getByRole('checkbox',{name:'I reviewed the layout, article versions and addresses in this release.',exact:true}).check();
            await keyboard(page,page.getByRole('button',{name:'Select checked release',exact:true}));
            await page.getByText('This release is already selected.',{exact:true}).waitFor();
            const selected=(await fixture({path:base+'/1'})).selected;
            assert.equal(JSON.parse(selected.manifestJson).appearance.layout.layout,'chronicle');
            const visitor=await context.newPage(),publicOrigin='https://published.example.test';
            await visitor.route('**/*',async route=>{
                const url=new URL(route.request().url());assert.equal(url.origin,publicOrigin,'Published artifacts stay isolated');
                if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
                const file=url.pathname.slice(1)+(url.pathname.endsWith('/')?'index.html':'');
                assert.ok(Object.hasOwn(selected.files,file),'Only exact selected artifact bytes are served: '+file);
                return route.fulfill({contentType:file.endsWith('.html')?'text/html':'image/png',body:Buffer.from(selected.files[file],'base64')});
            });
            await visitor.goto(publicOrigin+'/blog/');
            assert.equal(await visitor.locator('.blog-index-chronicle>.blog-chronicle-card').count(),1);
            await fits(visitor);
            if(process.env.BLOG_CHRONICLE_SCREENSHOT_DIR)await visitor.screenshot({path:resolve(process.env.BLOG_CHRONICLE_SCREENSHOT_DIR,'published-'+mode.width+'.png'),fullPage:true});
            await keyboard(visitor,visitor.getByRole('link',{name:'The workshop behind every repair',exact:true}));
            await visitor.locator('.blog-article-chronicle .blog-chronicle-intro').waitFor();
            await visitor.evaluate(()=>document.documentElement.style.fontSize='200%');
            await fits(visitor);
            await page.goto(origin+layout);
            await page.locator('[name=layout][value=reading]').check();
            await keyboard(page,page.getByRole('button',{name:'Save layout',exact:true}));
            await page.locator('[name=revision][value="2"]').waitFor({state:'attached'});
            assert.deepEqual((await fixture({path:base+'/1'})).selected,selected,'Checked bytes remain frozen after editing the private layout');
        });
    }
}
