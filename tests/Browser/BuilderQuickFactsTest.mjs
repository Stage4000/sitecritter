import assert from 'node:assert/strict';
import fs from 'node:fs';
import {execFileSync} from 'node:child_process';
import {test} from 'node:test';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const php = [
    'require "tests/bootstrap.php";',
    '$mode="create"; $selectedTemplatePageId=0; $orderedTypes=[]; $editor=[]; $website=[]; $service=["id"=>10];',
    'echo \'<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><form id="builder-editor-form" action="/services/10/builder/pages">\';',
    'require "views/customer/partials/block-studio.php"; echo "</form>";',
].join(' ');
const html = execFileSync('php', ['-r', php], {encoding:'utf8'});
for (const width of [390, 1280]) {
    test('quick facts can be entered, duplicated and reordered at ' + width + 'px', async () => {
        const browser = await chromium.launch({executablePath:process.env.CHROMIUM_BIN || undefined, args:['--no-sandbox']});
        try {
            const page = await browser.newPage({viewport:{width,height:900}});
            const issues = [];
            page.on('pageerror', issue => issues.push(issue.message));
            await page.route('https://builder.example.test/**', route => {
                const path = new URL(route.request().url()).pathname;
                if (path === '/') return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
                if (['/assets/block-studio.css','/assets/block-studio.js'].includes(path)) {
                    return route.fulfill({contentType:path.endsWith('.js') ? 'text/javascript' : 'text/css',body:fs.readFileSync('public'+path)});
                }
                return route.abort();
            });
            await page.goto('https://builder.example.test/');
            const payload = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
            await page.getByRole('button',{name:'Add block',exact:true}).press('Enter');
            await page.getByRole('button',{name:/Quick facts Give/}).press('Enter');
            assert.deepEqual((await payload())[0].facts,[{value:'',label:''}]);
            await page.getByLabel('Value 1',{exact:true}).fill('0');
            await page.getByLabel('Label 1',{exact:true}).fill('Hidden fees');
            await page.getByRole('button',{name:'Add fact',exact:true}).press('Enter');
            assert.equal(await page.getByLabel('Value 2',{exact:true}).evaluate(el=>el===document.activeElement),true);
            await page.getByLabel('Value 2',{exact:true}).fill('Tuesday');
            await page.getByLabel('Label 2',{exact:true}).fill('Open house');
            await page.getByRole('button',{name:'Remove fact 1',exact:true}).press('Enter');
            assert.deepEqual((await payload())[0].facts,[{value:'Tuesday',label:'Open house'}]);
            await page.getByRole('button',{name:'Duplicate',exact:true}).press('Enter');
            await page.getByLabel('Value 1',{exact:true}).last().fill('Wednesday');
            await page.getByRole('button',{name:'Move block 2 up',exact:true}).press('Enter');
            assert.deepEqual((await payload()).map(b=>b.facts[0].value),['Wednesday','Tuesday']);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);
            assert.deepEqual(issues,[]);
        } finally {
            await browser.close();
        }
    });
}
