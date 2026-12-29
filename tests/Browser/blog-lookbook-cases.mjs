import {mkdirSync} from 'node:fs';
import {resolve} from 'node:path';

async function verifyCover(img, assert) {
    await img.scrollIntoViewIfNeeded();
    const deadline = Date.now() + 5000;
    while (!await img.evaluate(image => image.complete)) {
        assert.ok(Date.now() < deadline, 'The cover should finish loading');
        await new Promise(resolve => setTimeout(resolve, 30));
    }
    assert.deepEqual(await img.evaluate(image => [image.naturalWidth, image.naturalHeight]), [160, 100]);
    // Verify the decoded pixels even in a script-disabled document, where a page's
    // decode() promise may never settle. All three swatches must survive publication.
    assert.deepEqual(await img.evaluate(image => {
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;
        const pixels = canvas.getContext('2d');
        pixels.drawImage(image, 0, 0);
        return [[30,15],[30,75],[140,75]].map(([x,y]) => [...pixels.getImageData(x,y,1,1).data]);
    }), [[30,90,112,255],[106,192,178,255],[238,205,130,255]]);
    assert.equal(await img.evaluate(image => getComputedStyle(image).objectFit), 'contain');
}

export function registerBlogLookbookCases({test, assert, environment, keyboard, fits, origin, base}) {
    for (const [width, scripts] of [[320, false], [768, true], [1440, true]]) {
        test('Lookbook carries covers and text-only articles from the layout picker to checked pages at ' + width, {timeout:30000}, async t => {
            const {page, context, fixture} = await environment(t, width, scripts, width === 768 ? 'dark' : 'light');
            const layout = '/services/10/builder/blog-layout';
            const photoTitle = 'What clients ask before we start';
            const textTitle = 'A field guide to choosing materials';
            const order = [photoTitle, textTitle, 'The workshop behind every repair'];
            const capture = async (target, stage) => {
                const folder = process.env.BLOG_LOOKBOOK_SCREENSHOT_DIR;
                if (!folder) return;
                mkdirSync(folder, {recursive:true});
                await target.screenshot({path:resolve(folder, stage + '-' + width + '.jpg'), quality:86, fullPage:true});
            };
            // Three independent drafts, two with the same owned photo and one without.
            await fixture({path:layout, chronicleSeed:true});
            await page.goto(origin + layout);
            if (scripts) await page.locator('form[data-inline-active=true]').waitFor();
            const lookbook = page.locator('input[value=lookbook]');
            await lookbook.press('Space');
            await page.locator('[data-style=lookbook]').waitFor();
            await fits(page);
            await keyboard(page, page.getByRole('button',{name:'Save layout',exact:true}));
            if (scripts) await page.getByRole('status').filter({hasText:'Blog layout is saved.'}).waitFor();
            await page.locator('[name=revision][value="1"]').waitFor({state:'attached'});
            await keyboard(page, page.getByRole('link', {name:'Preview article list', exact:true}));

            async function verifyList(target) {
                const cards = target.locator('.blog-index-lookbook .blog-lookbook-card');
                await cards.first().waitFor();
                assert.deepEqual(await cards.locator('h2 a').allTextContents(), order);
                assert.equal(await cards.nth(1).locator('img').count(), 0);
                assert.equal(await cards.locator('.blog-card-photo').count(), 2);
                const img = cards.first().getByRole('img', {name:'A close view of the workshop'});
                await verifyCover(img, assert);
                assert.ok((await img.boundingBox()).y < (await cards.first().locator('h2').boundingBox()).y);
                const tops = await cards.evaluateAll(articles => articles.map(item => item.getBoundingClientRect().top));
                if (width === 320) assert.ok(tops[0] < tops[1] && tops[1] < tops[2]);
                if (width === 1440) {
                    assert.equal(new Set(tops).size, 1);
                    assert.ok((await cards.first().boundingBox()).width >= 250);
                }
                if (width === 768 && target !== page) {
                    const last = await cards.last().boundingBox();
                    const first = await cards.first().boundingBox();
                    assert.ok(last.width > first.width * 1.9 && last.y > first.y);
                }
                await fits(target);
            }
            await verifyList(page);
            await capture(page, 'private-list');
            await keyboard(page, page.getByRole('link',{name:photoTitle, exact:true}));
            const privateCover = page.locator('.blog-lookbook-intro img');
            await privateCover.waitFor();
            await verifyCover(privateCover, assert);
            await fits(page);
            const privateTitle = page.locator('.blog-lookbook-intro h2');
            assert.ok((await privateCover.boundingBox()).y < (await privateTitle.boundingBox()).y);
            await capture(page, 'private-story');

            for (const id of [1,2,3]) {
                await page.goto(origin + base + '/' + id + '/release');
                await page.getByRole('region', {name:'Prepared release', exact:true})
                    .getByText(/Lookbook · Layout version 1/).waitFor();
                await page.getByRole('checkbox',{name:'I reviewed the layout, article versions and addresses in this release.',exact:true}).check();
                await keyboard(page, page.getByRole('button',{name:'Select checked release',exact:true}));
                await page.getByText('This release is already selected.', {exact:true}).waitFor();
            }
            const selected = (await fixture({path:base + '/3'})).selected;
            assert.equal(JSON.parse(selected.manifestJson).appearance.layout.layout, 'lookbook');
            const visitor = await context.newPage();
            const published = 'https://published.example.test';
            await visitor.route('**/*', async route => {
                const url = new URL(route.request().url());
                assert.equal(url.origin, published);
                assert.equal(route.request().method(), 'GET');
                if (url.pathname === '/favicon.ico') return route.fulfill({status:204});
                const file = url.pathname.slice(1) + (url.pathname.endsWith('/') ? 'index.html' : '');
                assert.ok(Object.hasOwn(selected.files, file), file);
                return route.fulfill({contentType:file.endsWith('.html') ? 'text/html' : 'image/png',
                    body:Buffer.from(selected.files[file], 'base64')});
            });
            await visitor.goto(published + '/blog/');
            await verifyList(visitor);
            await capture(visitor, 'index');
            await keyboard(visitor, visitor.getByRole('navigation', {name:'Topics'}).getByRole('link', {name:'Planning'}));
            await visitor.waitForURL(published + '/blog/topics/**');
            await verifyList(visitor);
            await capture(visitor, 'topic');
            await keyboard(visitor, visitor.getByRole('link', {name:photoTitle, exact:true}));
            const cover = visitor.locator('.blog-lookbook-intro img');
            await verifyCover(cover, assert);
            const title = visitor.getByRole('heading', {name:photoTitle, exact:true});
            const copy = visitor.locator('.article-body-structured');
            await copy.waitFor();
            const titleBox = await title.boundingBox(), copyBox = await copy.boundingBox();
            assert.ok((await cover.boundingBox()).y < titleBox.y);
            if (width === 1440) assert.ok(titleBox.x + titleBox.width <= copyBox.x + 1);
            if (width === 320) assert.ok(titleBox.y + titleBox.height <= copyBox.y + 1);
            await fits(visitor);
            for (const link of await visitor.locator('.blog-lookbook-intro a, .blog-related a, .blog-article-lookbook ~ p a').all()) {
                assert.ok((await link.boundingBox()).height >= 44);
            }
            await capture(visitor, 'story');
            await visitor.evaluate(() => document.documentElement.style.fontSize = '200%');
            await fits(visitor);
            await visitor.goto(published + '/blog/materials-field-guide/');
            assert.equal(await visitor.locator('.blog-lookbook-intro img').count(), 0);
            await visitor.getByRole('heading', {name:textTitle, exact:true}).waitFor();
            await fits(visitor);
            assert.deepEqual((await fixture({path:base + '/3'})).selected, selected);
        });
    }
}
