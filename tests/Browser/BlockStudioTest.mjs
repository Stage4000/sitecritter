import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright-core');
const root = new URL('../../', import.meta.url);
const studio = new URL('views/customer/partials/block-studio.php', root).pathname;
const fixture = (initial) => {
    const data = Buffer.from(JSON.stringify(initial)).toString('base64');
    const partial = execFileSync('php', ['-r', String.raw`
        function e(string $x): string { return htmlspecialchars($x, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
        $editor = []; $mode = 'create'; $selectedTemplatePageId = 0; $draft_unsaved = false; $orderedTypes = [];
        $website = ['assets' => [['public_path'=>'/uploads/example.jpg']]];
        $block_stack = json_decode(base64_decode($argv[2]), true);
        require $argv[1];`, studio, data], { encoding: 'utf8' });
    return '<!doctype html><meta name="viewport" content="width=device-width"><form id="builder-editor-form" action="/services/1/builder/pages">'
        + partial + '<p class="legacy-builder-controls">Legacy controls test</p></form>';
};

test('block studio can stack, edit, style and reorder repeatable blocks on phone and desktop', { timeout: 40000 }, async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || undefined });
    t.after(() => browser.close());
    for (const width of [390, 1280]) await t.test(width + 'px', async () => {
        const page = await browser.newPage({viewport:{width,height:840}});
        await page.route('**/*', route => {
            const path = new URL(route.request().url()).pathname;
            const asset = { '/assets/block-studio.css': 'text/css', '/assets/block-studio.js': 'text/javascript' }[path];
            return asset ? route.fulfill({contentType:asset,body:readFileSync(new URL('public' + path, root))})
                : path === '/' ? route.fulfill({contentType:'text/html',body:fixture(null)})
                    : route.fulfill({status:404});
        });
        await page.goto('https://sitecritter.test/');
        assert.ok(await page.getByRole('heading', {name:'Build with blocks'}).isVisible());
        assert.ok(!await page.getByText('Legacy controls test').isVisible());
        await page.getByRole('button', {name:'Add block',exact:true}).click();
        await page.getByRole('button', {name:/Photo hero/}).click();
        await page.getByLabel('Heading',{exact:true}).fill('Test Hero');
        await page.getByText('Edit image',{exact:true}).click();
        await page.getByLabel('Choose from your media library').selectOption('/uploads/example.jpg');
        await page.getByLabel('Image description (alt text)').fill('Picture of a sample');
        await page.getByText('Block settings',{exact:true}).click();
        await page.getByLabel('Background').selectOption('dark');
        assert.equal(await page.locator('.studio-canvas').getAttribute('data-tone'),'dark');
        await page.getByRole('button',{name:'Duplicate'}).click();
        await page.getByLabel('Heading',{exact:true}).last().fill('Second Hero');
        await page.getByRole('button',{name:'Move block 2 up'}).click();
        const posted = () => page.locator('[data-stack-input]').inputValue().then(JSON.parse);
        assert.deepEqual((await posted()).map(x => x.heading),['Second Hero','Test Hero']);
        assert.ok((await posted()).every(x => x.image_url === '/uploads/example.jpg' && x.image_alt === 'Picture of a sample' && x.style.tone === 'dark'));
        await page.getByRole('button',{name:'Remove',exact:true}).first().click();
        assert.equal((await posted()).length,1);
        await page.getByRole('button',{name:'Undo remove'}).click();
        assert.equal((await posted()).length,2);
        await page.getByRole('button',{name:'Add another block'}).click();
        await page.getByRole('button',{name:/Contact form A message/}).click();
        await page.getByRole('button',{name:'Add another block'}).click();
        assert.ok(await page.getByRole('button',{name:/Contact form A message/}).isDisabled());
        await page.getByRole('button',{name:/Frequently asked questions A list/}).click();
        await page.getByRole('button',{name:'Add question'}).click();
        await page.getByLabel('Question 2',{exact:true}).fill('Is this a sample?');
        await page.getByLabel('Answer 2',{exact:true}).fill('Yes, it is fictional.');
        assert.deepEqual((await posted()).find(x=>x.type==='faq').entries[1],{question:'Is this a sample?',answer:'Yes, it is fictional.'});
        await page.getByRole('button',{name:'Remove question 2'}).click();
        assert.equal((await posted()).find(x=>x.type==='faq').entries.length,1);
        await page.getByRole('button',{name:'Add another block'}).click();
        await page.getByRole('button',{name:/Call to action An invitation/}).click();
        await page.getByLabel('Button link',{exact:true}).last().fill('/contact');
        assert.equal((await posted()).find(x=>x.type==='cta').button.url,'/contact');
        await page.getByRole('button',{name:'Add another block'}).click();
        await page.getByRole('button',{name:/Project showcase Lead with/}).click();
        await page.getByText('Add images or edit their URLs',{exact:true}).click();
        await page.getByLabel('Image URLs, one per line (up to 12)',{exact:true}).fill('/uploads/example.jpg\nhttps://images.example.test/other.jpg\nhttps://images.example.test/third.jpg');
        assert.equal(await page.locator('.studio-gallery').getAttribute('data-layout'),'split');
        await page.getByRole('button',{name:'Move image 3 earlier'}).click();
        await page.getByRole('button',{name:'Remove image 1'}).click();
        const gallery = (await posted()).find(x=>x.type==='gallery');
        assert.deepEqual(gallery.items,['https://images.example.test/third.jpg','https://images.example.test/other.jpg']);
        assert.equal(gallery.style.layout,'split');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
        assert.equal(await page.locator('[data-stack-mode]').inputValue(),'blocks');
        await page.close();
    });
});
