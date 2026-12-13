import assert from 'node:assert/strict';
import fs from 'node:fs';
import {execFileSync} from 'node:child_process';
import {test} from 'node:test';

const {chromium} = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const php = [
    'require "tests/bootstrap.php";',
    '$mode="create"; $selectedTemplatePageId=0; $orderedTypes=[]; $editor=[]; $website=["assets"=>[["public_path"=>"/uploads/fixture-first.png","original_name"=>"Fixture first"],["public_path"=>"/uploads/fixture-second.png","original_name"=>"Fixture second"]]]; $service=["id"=>10];',
    'echo \'<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><form id="builder-editor-form" action="/services/10/builder/pages" onsubmit="this.dataset.submitAttempted=1;return false;">\';',
    'require "views/customer/partials/block-studio.php"; echo "<button type=submit>Save draft</button></form>";',
].join(' ');
// The full block catalog is inlined in the studio markup and exceeds Node’s default 1 MiB buffer.
const html = execFileSync(process.env.PHP_BINARY || 'php', ['-r', php], {encoding:'utf8', maxBuffer:8*1024*1024});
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
                if (['/assets/block-studio.css','/assets/block-studio.js','/assets/builder-starter-reset.js'].includes(path)) {
                    return route.fulfill({contentType:path.endsWith('.js') ? 'text/javascript' : 'text/css',body:fs.readFileSync('public'+path)});
                }
                return route.abort();
            });
            await page.goto('https://builder.example.test/');
            const payload = async () => JSON.parse(await page.locator('[data-stack-input]').inputValue());
            const topPicker = page.getByRole('button',{name:'Add block',exact:true});
            const bottomPicker = page.getByRole('button',{name:'Add another block',exact:true});
            const palette = page.locator('#block-studio-palette');
            assert.equal(await topPicker.getAttribute('aria-controls'),'block-studio-palette');
            assert.equal(await bottomPicker.getAttribute('aria-controls'),'block-studio-palette');
            assert.equal(await topPicker.getAttribute('aria-expanded'),'false');
            assert.equal(await bottomPicker.getAttribute('aria-expanded'),'false');
            assert.equal(await palette.isVisible(),false);
            await bottomPicker.press('Enter');
            assert.equal(await topPicker.getAttribute('aria-expanded'),'true');
            assert.equal(await bottomPicker.getAttribute('aria-expanded'),'true');
            await page.getByRole('button',{name:'Close',exact:true}).press('Enter');
            assert.equal(await bottomPicker.evaluate(el=>el===document.activeElement),true);
            assert.equal(await palette.isVisible(),false);
            await topPicker.press('Enter');
            await topPicker.press('Enter');
            assert.equal(await topPicker.getAttribute('aria-expanded'),'false');
            assert.equal(await bottomPicker.getAttribute('aria-expanded'),'false');
            assert.equal(await topPicker.evaluate(el=>el===document.activeElement),true);
            await topPicker.press('Enter');
            assert.equal(await palette.isVisible(),true);
            const search=page.getByRole('searchbox',{name:'Search blocks'});
            await search.fill('gallery');
            await search.press('Enter');
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'),null);
            // Favorite toggles are independent controls, not block search results.
            const galleryOptions = page.locator('[data-palette-options] [data-insert]:visible');
            const galleryCount = await galleryOptions.count();
            assert.ok(galleryCount > 0);
            assert.equal(await galleryOptions.evaluateAll(options => options.every(option => option.dataset.insert === 'gallery' || option.textContent.toLowerCase().includes('gallery'))),true);
            assert.equal(await page.getByRole('button',{name:/Photo grid Even/}).isVisible(),true);
            assert.equal(await page.getByRole('button',{name:/Project showcase Lead/}).isVisible(),true);
            const galleryStatus = (await page.locator('[data-palette-result-status]').innerText()).match(/^1–(\d+) of (\d+) blocks\.$/);
            assert.ok(galleryStatus);
            assert.equal(Number(galleryStatus[1]),galleryCount);
            assert.ok(Number(galleryStatus[2]) >= galleryCount);
            await search.fill('not-a-block');
            assert.equal(await page.locator('[data-palette-options] [data-insert]:visible').count(),0);
            assert.equal(await page.getByText('No blocks match. Try a different search.').isVisible(),true);
            assert.deepEqual(await payload(),[]);
            await search.press('Escape');
            assert.equal(await page.getByRole('button',{name:'Add block',exact:true}).evaluate(el=>el===document.activeElement),true);
            await page.getByRole('button',{name:'Add block',exact:true}).press('Enter');
            assert.equal(await search.inputValue(),'');
            await search.fill('quick facts give key');
            const quickFactsPreset = palette.getByRole('button',{name:/^Quick facts Give key/});
            assert.equal(await quickFactsPreset.count(),1);
            await quickFactsPreset.press('Enter');
            assert.equal(await topPicker.getAttribute('aria-expanded'),'false');
            assert.equal(await bottomPicker.getAttribute('aria-expanded'),'false');
            assert.equal(await page.locator('[data-card-focus]').evaluate(el=>el===document.activeElement),true);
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
            await page.getByRole('button',{name:'Add block',exact:true}).press('Enter');
            await page.getByRole('searchbox',{name:'Search blocks'}).fill('photo and text');
            await page.getByRole('button',{name:/Photo and text Pair/}).press('Enter');
            assert.deepEqual((await payload()).at(-1),{type:'content',heading:'',body:'',image_url:'',image_alt:'',
                style:{tone:'tint',spacing:'normal',layout:'split'}});
            const card=page.locator('.studio-card').last();
            await card.getByLabel('Heading',{exact:true}).fill('Project notes');
            await card.getByLabel('Body text',{exact:true}).fill('A before and after story.');
            assert.equal((await payload()).at(-1).body,'A before and after story.');
            const outline=page.locator('[data-stack-outline]');
            await outline.getByText('Page outline (3 blocks)',{exact:true}).press('Enter');
            assert.deepEqual(await outline.getByRole('button').allTextContents(),
                ['1. Quick facts','2. Quick facts','3. Text: Project notes']);
            const previousPayload=await payload();
            await outline.getByRole('button',{name:'3. Text: Project notes',exact:true}).press('Enter');
            assert.equal(await card.locator('[data-card-focus]').evaluate(el=>el===document.activeElement),true);
            assert.deepEqual(await payload(),previousPayload);
            const top = page.getByRole('button',{name:'Move block 3 to top',exact:true});
            await top.press('Enter');
            const reordered = [previousPayload[2], previousPayload[0], previousPayload[1]];
            assert.deepEqual(await payload(),reordered);
            const heading=page.locator('.studio-card').first().getByLabel('Heading',{exact:true});
            await heading.fill('Café project notes');
            const previousSearchPayload=await payload();
            await heading.press('Alt+Shift+J');
            const find=outline.getByRole('searchbox',{name:'Find a block on this page'});
            assert.equal(await find.evaluate(el=>el===document.activeElement),true);
            await find.fill('cafe text');
            assert.deepEqual(await outline.getByRole('button').allTextContents(),['1. Text: Café project notes']);
            await find.press('Enter');
            assert.equal(await page.locator('.studio-card').first().locator('[data-card-focus]').evaluate(el=>el===document.activeElement),true);
            assert.deepEqual(await payload(),previousSearchPayload);
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'),null);
            await heading.fill('Project notes');
            await page.waitForFunction(()=>document.querySelector('[data-outline-results]').textContent==='No blocks match.');
            await find.press('Enter');
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'),null);
            await find.press('Escape');
            assert.equal(await find.inputValue(),'');
            assert.equal(await outline.getByRole('button').count(),3);
            await find.press('Escape');
            assert.equal(await outline.evaluate(el=>el.open),false);
            assert.equal(await outline.locator('summary').evaluate(el=>el===document.activeElement),true);
            await outline.locator("summary").press("Enter");
            await outline.getByRole("button",{name:"1. Text: Project notes",exact:true}).press("Enter");

            assert.equal(await outline.getByRole('button',{name:'1. Text: Project notes',exact:true}).count(),1);
            assert.equal(await page.locator('[data-card-focus]').first().evaluate(el=>el===document.activeElement),true);
            const bottom = page.getByRole('button',{name:'Move block 1 to bottom',exact:true});
            await bottom.press('Enter');
            assert.deepEqual(await payload(),previousPayload);
            assert.equal(await page.locator('[data-card-focus]').last().evaluate(el=>el===document.activeElement),true);
            assert.equal(await page.getByRole('button',{name:'Move block 2 to top',exact:true}).count(),0);
            assert.equal(await page.getByRole('button',{name:'Move block 2 to bottom',exact:true}).count(),0);
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'),null);
            await page.getByRole('button',{name:'Move block 3 up',exact:true}).press('Enter');
            assert.equal(await outline.getByRole('button',{name:'2. Text: Project notes',exact:true}).count(),1);


            const beforeNewPresets=await payload();
            for (const [title, expected] of [
                ['Photo hero', {type:'hero',heading:'',subheading:'',image_url:'',button:{label:'',url:''},style:{tone:'tint',spacing:'roomy',layout:'split'}}],
                ['Centered hero', {type:'hero',heading:'',body:'',style:{tone:'dark',spacing:'roomy',layout:'stacked'}}],
                ['Text section', {type:'content',heading:'',body:''}],
                ['Highlights', {type:'features',heading:'',items:[],style:{tone:'tint',spacing:'normal',layout:'split'}}],
            ]) {
                await topPicker.press('Enter');
                await search.fill(title);
                await page.getByRole('button',{name:new RegExp('^'+title+' ')}).press('Enter');
                assert.deepEqual((await payload()).at(-1),expected);
                assert.equal(await page.locator('.studio-card').last().getByLabel('Heading',{exact:true}).inputValue(),'');
            }
            assert.deepEqual((await payload()).slice(0,beforeNewPresets.length),beforeNewPresets);
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'),null);
            const beforeInsert=await payload();
            if (!await page.locator('.studio-card').first().evaluate(card=>card.open)) await page.locator('.studio-card').first().locator(':scope > summary').press('Enter');
            const afterFirst=page.getByRole('button',{name:'Add after block 1',exact:true});
            await afterFirst.press('Enter');
            assert.equal(await afterFirst.getAttribute('aria-expanded'),'true');
            assert.equal(await page.getByRole('heading',{name:'Choose a block to add after block 1'}).isVisible(),true);
            await search.press('Escape');
            assert.equal(await afterFirst.getAttribute('aria-expanded'),'false');
            assert.equal(await afterFirst.evaluate(el=>el===document.activeElement),true);
            await afterFirst.press('Enter');
            await search.fill('photo grid');
            await page.getByRole('button',{name:/Photo grid Even/}).press('Enter');
            const inserted=await payload();
            assert.equal(inserted[1].type,'gallery');
            assert.deepEqual(inserted[1],{type:'gallery',heading:'',items:[]});
            assert.deepEqual([inserted[0],...inserted.slice(2)],beforeInsert);
            assert.equal(await page.locator('[data-card-focus]').nth(1).evaluate(el=>el===document.activeElement),true);
            assert.equal(await outline.getByRole('button',{name:/^2\. Gallery/}).count(),1);
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'),null);
            const gallery=page.locator('.studio-card').nth(1);
            await gallery.locator('summary').filter({hasText:'Add images or edit their URLs'}).press('Enter');
            const media=gallery.getByLabel('Choose from your media library');
            const draftForm=page.locator('#builder-editor-form');
            await draftForm.evaluate(form => {
                form.dataset.galleryChanges = '0';
                form.addEventListener('builder:block-change', () => { form.dataset.galleryChanges = String(Number(form.dataset.galleryChanges) + 1); });
            });
            // Use the ordinary dropdown, then remove with the keyboard and select the same photo again.
            await media.selectOption({label:'Fixture first'});
            assert.equal(await media.inputValue(),'');
            assert.deepEqual((await payload())[1].items,['/uploads/fixture-first.png']);
            assert.equal(await draftForm.getAttribute('data-gallery-changes'),'1');
            await media.selectOption({label:'Fixture first'});
            assert.deepEqual((await payload())[1].items,['/uploads/fixture-first.png']);
            assert.equal(await draftForm.getAttribute('data-gallery-changes'),'1');
            assert.match(await page.locator('[data-stack-status]').innerText(),/already in the gallery/);
            await gallery.getByRole('button',{name:'Remove image 1',exact:true}).press('Enter');
            assert.equal(await gallery.locator('summary').filter({hasText:'Add images or edit their URLs'}).evaluate(el=>el===document.activeElement),true);
            await media.selectOption({label:'Fixture first'});
            assert.deepEqual((await payload())[1].items,['/uploads/fixture-first.png']);
            await media.selectOption({label:'Fixture second'});
            assert.deepEqual((await payload())[1].items,['/uploads/fixture-first.png','/uploads/fixture-second.png']);
            const urls=gallery.getByLabel('Image URLs, one per line (up to 12)',{exact:true});
            const full=Array.from({length:12},(_,index)=>'/uploads/full-'+index+'.png');
            await urls.fill(full.join('\n'));
            const atCapacityChanges=await draftForm.getAttribute('data-gallery-changes');
            await media.selectOption({label:'Fixture second'});
            assert.equal(await media.inputValue(),'');
            assert.match(await page.locator('[data-stack-status]').innerText(),/up to 12 images/);
            assert.deepEqual((await payload())[1].items,full);
            assert.equal(await draftForm.getAttribute('data-gallery-changes'),atCapacityChanges);
            assert.equal(await draftForm.getAttribute('data-submit-attempted'),null);
            await urls.fill('');
            const beforeMore=await payload();
            for (const [title, expected] of [
                ['Project showcase', {type:'gallery',heading:'',items:[],style:{tone:'light',spacing:'roomy',layout:'split'}}],
                ['Call to action', {type:'cta',heading:'',body:'',button:{label:'',url:''},style:{tone:'dark',spacing:'roomy',layout:'stacked'}}],
                ['Frequently asked questions', {type:'faq',heading:'',entries:[{question:'',answer:''}],style:{tone:'tint',spacing:'normal',layout:'stacked'}}],
            ]) {
                await topPicker.press('Enter');
                await search.fill(title);
                await page.getByRole('button',{name:new RegExp('^'+title+' ')}).press('Enter');
                assert.deepEqual((await payload()).at(-1),expected);
            }
            const faq=page.locator('.studio-card').last();
            await faq.getByLabel('Question 1',{exact:true}).fill('When do you open?');
            await faq.getByLabel('Answer 1',{exact:true}).fill('At 9 AM.');
            assert.deepEqual((await payload()).at(-1).entries,[{question:'When do you open?',answer:'At 9 AM.'}]);
            assert.deepEqual((await payload()).slice(0,beforeMore.length),beforeMore);
            const beforeRemovals=await payload();
            const undo=page.getByRole('button',{name:'Undo remove',exact:true});
            if (!await page.locator('.studio-card').first().evaluate(card=>card.open)) await page.locator('.studio-card').first().locator(':scope > summary').press('Enter');
            await page.locator('.studio-card').first().getByRole('button',{name:'Remove',exact:true}).press('Enter');
            if (!await page.locator('.studio-card').last().evaluate(card=>card.open)) await page.locator('.studio-card').last().locator(':scope > summary').press('Enter');
            await page.locator('.studio-card').last().getByRole('button',{name:'Remove',exact:true}).press('Enter');
            await undo.press('Enter');
            assert.equal(await undo.isVisible(),true);
            assert.equal(await page.locator('[data-card-focus]').last().evaluate(el=>el===document.activeElement),true);
            await undo.press('Enter');
            assert.deepEqual(await payload(),beforeRemovals,'Undo restores both full blocks in reverse removal order');
            assert.equal(await undo.isVisible(),false);
            assert.equal(await page.locator('[data-card-focus]').first().evaluate(el=>el===document.activeElement),true);
            await topPicker.press('Enter');
            await search.fill('contact form');
            await page.getByRole('button',{name:/^Contact form /}).press('Enter');
            await page.locator('.studio-card').last().getByLabel('Heading',{exact:true}).fill('Ask the team');
            if (!await page.locator('.studio-card').last().evaluate(card=>card.open)) await page.locator('.studio-card').last().locator(':scope > summary').press('Enter');
            await page.locator('.studio-card').last().getByRole('button',{name:'Remove',exact:true}).press('Enter');
            await topPicker.press('Enter');
            await search.fill('contact form');
            await page.getByRole('button',{name:/^Contact form /}).press('Enter');
            const replacement=await payload();
            await undo.press('Enter');
            assert.deepEqual(await payload(),replacement,'A replacement contact form blocks restoration until removed');
            assert.match(await page.locator('[data-stack-status]').innerText(),/Remove the current contact form/);
            assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'),null);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),true);
            assert.deepEqual(issues,[]);
        } finally {
            await browser.close();
        }
    });
}

for (const [width, theme] of [[320, 'dark'], [768, 'light'], [1200, 'dark']]) {
    test('move a block to an exact position in a full draft at ' + width + 'px', async t => {
        const source = Array.from({length:30}, (_, i) => ({
            type:'content', heading:'Chapter ' + (i + 1), body:'Copy ' + i,
            style:{tone:'light', spacing:'normal', layout:'stacked'},
        }));
        source[2].draft_only = true;
        source[17].heading = 'Café <Studio> & ' + 'Workshop'.repeat(24);
        const markup = execFileSync(process.env.PHP_BINARY || 'php', ['-r',
            '$block_stack = json_decode(stream_get_contents(STDIN), true); ' + php],
            {input:JSON.stringify(source), encoding:'utf8', maxBuffer:8*1024*1024});
        const browser = await chromium.launch({executablePath:process.env.CHROMIUM_BIN, args:['--no-sandbox']});
        t.after(() => browser.close());
        const page = await browser.newPage({viewport:{width, height:780}});
        page.setDefaultTimeout(5500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, 'https://builder.example.test');
            assert.equal(route.request().method(), 'GET');
            if (url.pathname === '/') return route.fulfill({contentType:'text/html; charset=utf-8', body:'<!doctype html>' + markup});
            if (/^\/assets\/(?:block-studio\.(?:js|css)|builder-starter-reset\.js)$/.test(url.pathname)) {
                return route.fulfill({path:'public' + url.pathname});
            }
            return route.abort();
        });
        await page.goto('https://builder.example.test/');
        await page.evaluate(theme => {
            document.documentElement.dataset.bsTheme = theme;
            document.querySelector('form').addEventListener('builder:block-change', () => { window.edits++; });
            window.edits = 0;
        }, theme);
        const stack = () => page.locator('[data-stack-input]').evaluate(el => JSON.parse(el.value));
        const card = page.locator('.studio-card').nth(2);
        await card.locator('[data-card-focus]').press('Enter');
        const trigger = card.getByRole('button', {name:'Move to position for block 3'});
        const picker = page.getByRole('dialog', {name:'Move a block'});
        await card.locator('input[type="text"],textarea').first().press('Alt+Shift+M');
        assert.equal(await picker.count(), 0, 'Native text editing retains keyboard shortcuts');
        await trigger.click();
        const search = picker.getByRole('searchbox');
        assert.ok(await search.evaluate(el => el === document.activeElement));
        assert.equal(await picker.getByRole('radio').count(), 29);
        await search.fill('Text Chapter 4');
        assert.equal(await picker.getByRole('radio').count(), 1);
        await search.fill('cafe');
        assert.equal(await picker.getByRole('radio').count(), 1);
        await search.press('ArrowDown');
        assert.equal(await picker.getByRole('radio').isChecked(), true);
        assert.equal(await page.evaluate(() => new FormData(document.querySelector('form')).has('position')), false);
        await search.fill('no such heading');
        assert.equal(await picker.getByRole('radio').count(), 0);
        assert.equal(await picker.getByRole('button', {name:'Move block'}).isDisabled(), true);
        await picker.getByRole('button', {name:'Cancel'}).click();
        assert.ok(await trigger.evaluate(el => el === document.activeElement));
        assert.deepEqual(await stack(), source);
        assert.equal(await page.evaluate(() => window.edits), 0);

        await trigger.press('Alt+Shift+M');
        await search.fill('18');
        await search.press('Enter');
        const apply = picker.getByRole('button', {name:'Move to position 18'});
        assert.ok(await apply.isEnabled());
        assert.ok(await picker.evaluate(el => el.scrollWidth <= el.clientWidth && el.querySelector('.studio-position-list').scrollWidth <= el.querySelector('.studio-position-list').clientWidth));
        await apply.press('Enter');
        const moved = source.slice();
        moved.splice(17, 0, moved.splice(2, 1)[0]);
        assert.deepEqual(await stack(), moved);
        assert.equal(await page.evaluate(() => window.edits), 1);
        assert.ok(await page.locator('[data-card-focus]').nth(17).evaluate(el => el === document.activeElement));
        await page.getByRole('button', {name:'Undo block change'}).click();
        assert.deepEqual(await stack(), source);
        await page.getByRole('button', {name:'Redo block change'}).click();
        assert.deepEqual(await stack(), moved);

        await page.keyboard.press('Alt+Shift+M');
        await search.fill('3');
        await picker.getByRole('radio', {name:/Before · Text Chapter 4/}).check();
        await picker.getByRole('button', {name:'Move to position 3'}).click();
        assert.deepEqual(await stack(), source);
        await trigger.press('Enter');
        await search.press('Escape');
        assert.equal(await picker.count(), 0);
        assert.equal(await page.locator('#builder-editor-form').getAttribute('data-submit-attempted'), null);
        assert.deepEqual(errors, []);
    });
}
