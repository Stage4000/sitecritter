import {test, before, after} from 'node:test';
import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {createServer} from 'node:http';
import {once} from 'node:events';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {pathToFileURL, fileURLToPath} from 'node:url';
const {chromium}=await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
const bootstrap=readFileSync(process.env.FORMS_BOOTSTRAP_CSS);
const assets=new Map([
    ...[512,1024,1536].map(size=>['/assets/scenes/sitecritter-workshop-red-v2-'+size+'.webp', ['image/webp',readFileSync(new URL('../../public/assets/scenes/sitecritter-workshop-red-v2-'+size+'.webp',import.meta.url))]]),
    ['/assets/panel-product.css', ['text/css', readFileSync(new URL('../../public/assets/panel-product.css',import.meta.url))]],
    ['/assets/app.css', ['text/css', readFileSync(new URL('../../public/assets/app.css',import.meta.url))]],
    ['/assets/sitecritter-guide-mascot.webp', ['image/webp', readFileSync(new URL('../../public/assets/sitecritter-guide-mascot.webp',import.meta.url))]],
    ['/test-bootstrap.css', ['text/css', bootstrap]],
]);
const origin='https://backup-summary.example.test';
let browser;
before(async()=>{browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});});
after(async()=>{await browser?.close();});

for (const [scenario,width,theme] of [['failure',320,'dark'],['failure-no-completion',320,'dark'],['unstarted',390,'light'],['pending',1280,'light'],['completed',390,'light'],['custom',320,'dark'],['email',390,'light'],['withdrawn',320,'dark'],['completion-order',320,'dark'],['completion-order',1280,'light'],['completion-unrecorded',320,'dark'],['restore-chronology',320,'dark'],['completed-filtered',320,'dark'],['restore-chronology-filtered',320,'dark']]) {
    test(`backup summary: ${scenario}, ${width}px, JavaScript off`,async t=>{
        const filtered = scenario.endsWith('-filtered');
        const fixtureScenario = filtered ? scenario.slice(0, -'-filtered'.length) : scenario;
        const php=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./backup-summary-fixture.php',import.meta.url)),fixtureScenario,...(filtered?['42']:[])],{encoding:'utf8'});
        assert.equal(php.status,0,php.stderr);assert.equal(php.stderr,'');
        const context=await browser.newContext({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled:false});
        t.after(()=>context.close());
        const unexpected=[];
        await context.route('**/*',route=>{
            const request=route.request(),url=new URL(request.url());
            if(url.origin!==origin||request.method()!=='GET'){unexpected.push(request.method()+' '+url.href);return route.abort();}
            if(url.pathname==='/')return route.fulfill({contentType:'text/html',body:php.stdout});
            if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
            const asset=assets.get(url.pathname);
            if(asset)return route.fulfill({contentType:asset[0],body:asset[1]});
            unexpected.push(url.pathname);return route.abort();
        });
        const page=await context.newPage();await page.goto(origin);page.setDefaultTimeout(5000);
        const summary=page.getByRole('region',{name:'Backup activity',exact:true});
        const button=page.getByRole('button',{name:'Back up builder content and settings',exact:true});
        if (['custom','email'].includes(scenario)) {
            const recordButton=page.getByRole('button',{name:'Back up service information',exact:true});
            assert.equal(await recordButton.isEnabled(),true);
            assert.equal(await recordButton.getAttribute('aria-describedby'),'backup-request-coverage');
            assert.equal(await recordButton.evaluate(el=>el.form.getAttribute('action')),'/services/10/backups');
            assert.match(await page.locator('#backup-request-coverage').innerText(),/Service information only/);
            assert.match(await page.locator('#backup-request-coverage').innerText(),/custom website files, application databases, uploaded assets and mail are not included/);
            assert.equal(await button.count(),0);
            assert.equal(await page.getByText('No backups yet.',{exact:true}).isVisible(),true);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            assert.deepEqual(unexpected,[]);
            return;
        }
        assert.match(await page.locator('#backup-request-coverage').innerText(),/Builder content and settings only/);
        assert.equal(await summary.isVisible(),true);
        assert.match(await summary.innerText(),/A completed entry does not verify that a restore will work/);
        const failureGuidance = summary.locator('[data-backup-failure-guidance]');
        if (scenario === 'failure-no-completion') {
            assert.match(await failureGuidance.innerText(),
                /This attempt failed and is not a completed backup.\s+This history has no completed backup to review. Contact support for help/);
            assert.equal(await summary.getByRole('link',{name:/View last completed backup/}).count(),0);
            assert.equal(await summary.getByRole('link',{name:'View latest backup (#42)',exact:true}).getAttribute('href'),'#backup-record-42');
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            assert.deepEqual(unexpected,[]);
            return;
        }
        if (scenario === 'pending') assert.equal(await failureGuidance.count(),0);
        if(scenario.startsWith('completion-')){
            const ordered = scenario==='completion-order';
            const reference = ordered ? 41 : 44;
            assert.match(await summary.innerText(), ordered
                ? /Last recorded backup completion\s+Completed 2026-12-02 06:15:00/
                : /Last recorded backup completion\s+Recorded 2026-12-03 05:00:00 UTC; completion time not recorded/);
            assert.match(await summary.innerText(), /Latest entry\s+Failed/);
            assert.doesNotMatch(await summary.innerText(), /9999-01-01|9999-12-31|2026-02-30|2026-12-02 06:20:00/);
            const coverage = summary.locator('[data-backup-completion-coverage]');
            assert.match(await coverage.innerText(), ordered
                ? /Recorded coverage:\s+Service information only.*custom website files, application databases, uploaded assets and mail are not included/
                : /Recorded coverage:\s+Coverage for this backup is not recorded or cannot be confirmed/);
            assert.doesNotMatch(await coverage.innerText(), /unverified|Builder content and settings only|\/private\//);
            await summary.getByRole('link',{name:`View last completed backup (#${reference})`,exact:true}).press('Enter');
            await page.locator(`#backup-record-${reference}:focus`).waitFor();
            const exact = page.locator('#backup-record-41');
            assert.match(await exact.innerText(), /Recorded: 2026-12-01 04:30:00 UTC/);
            assert.match(await exact.innerText(), ordered
                ? /Completed: 2026-12-02 06:15:00 UTC/
                : /Completion time unavailable/);
            const other = page.locator('#backup-record-42');
            assert.match(await other.innerText(), ordered
                ? /Completed: 2026-12-02 05:16:00 UTC/
                : /Completion time unavailable/);
            for (const [id,invalid] of [[43,/2026-12-02 06:20:00/],[44,/2026-02-30/],[40,/9999-12-31/]]) {
                const record = page.locator('#backup-record-'+id);
                assert.match(await record.innerText(), /Completion time unavailable/);
                assert.doesNotMatch(await record.innerText(),invalid);
            }
            const invalidRecord = page.locator('#backup-record-39');
            assert.match(await invalidRecord.innerText(), /Record time unavailable/);
            assert.match(await invalidRecord.innerText(), /Completion time unavailable/);
            assert.doesNotMatch(await invalidRecord.innerText(), /private diagnostic|not-a-date|2026-12-01 07:00:00/);
            const failed = page.locator('#backup-record-45');
            assert.doesNotMatch(await failed.innerText(), /9999-01-01|Completed:|Completion time unavailable/);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            assert.deepEqual(unexpected,[]);
            return;
        }
        if (filtered) {
            const link=summary.getByRole('link',{name:'View restore request #7',exact:true});
            await link.press('Enter');
            const record=page.getByRole('region',{name:'Restore request #7',exact:true});
            await record.waitFor({timeout:1500});
            assert.equal(await record.evaluate(el=>el===document.activeElement),true);
            assert.match(await record.innerText(),/on backup #41, outside the current filter/);
            assert.equal(await page.locator('#backup-record-41').count(),0);
            if (fixtureScenario==='completed') {
                assert.match(await record.innerText(),/Outcome recorded: 2026-12-01 06:18:21 UTC/);
                assert.match(await record.innerText(),/Recorded execution time: 3 minutes, 21 seconds/);
            } else {
                assert.match(await record.innerText(),/Outcome time unavailable/);
                assert.doesNotMatch(await record.innerText(),/05:15:59|Recorded execution time/);
            }
            assert.equal(await record.getByRole('link',{name:'Download restore request #7 summary'}).getAttribute('href'),'/services/10?download_restore_note=7');
            assert.equal(await page.getByRole('button',{name:/restore/i}).count(),0);
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            assert.deepEqual(unexpected,[]);
            return;
        }
        if(scenario==='restore-chronology'){
            const unavailable = page.locator('#backup-record-41 #restore-request-7');
            assert.match(await unavailable.innerText(), /Completed \(request #7\).*Requested: 2026-12-11 05:16:00 UTC.*Outcome time unavailable/s);
            assert.doesNotMatch(await unavailable.innerText(), /05:15:59|Recorded execution time/);
            assert.equal(await unavailable.getByRole('link',{name:'Download restore request #7 summary'}).getAttribute('href'), '/services/10?download_restore_note=7');
            const valid = page.locator('#restore-request-6');
            assert.match(await valid.innerText(), /Outcome recorded: 2026-12-11 05:21:02 UTC/);
            assert.match(await valid.innerText(), /Recorded execution time: 4 minutes, 2 seconds/);
            const queued = page.locator('#restore-request-5');
            assert.match(await queued.innerText(), /Queued \(request #5\).*Requested: 2026-12-11 05:16:00 UTC/s);
            assert.doesNotMatch(await queued.innerText(), /05:27:00|Outcome recorded|Outcome time unavailable/);
            for (const [id,label,invalid] of [[4,'Failed',/2026-02-31/],[3,'Withdrawn',/2099-12-11/]]) {
                const row = page.locator('#restore-request-'+id);
                assert.match(await row.innerText(),new RegExp(label+' .*Outcome time unavailable','s'));
                assert.doesNotMatch(await row.innerText(),invalid);
            }
            assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
            assert.deepEqual(unexpected,[]);
            return;
        }
        if(scenario==='unstarted'){
            for (const region of [summary, page.locator('#restore-request-7')]) {
                assert.match(await region.innerText(), /This restore did not start/);
                assert.match(await region.innerText(), /before requesting another restore/);
            }
            assert.doesNotMatch(await page.locator('#backups').innerText(), /private operator notes|job failed/);
            assert.deepEqual(unexpected,[]);
            return;
        }
        if(scenario==='failure'){
            assert.match(await failureGuidance.innerText(),
                /This attempt failed and is not a completed backup.\s+Check the last completed entry and its recorded coverage/);
            assert.doesNotMatch(await failureGuidance.innerText(), /no completed backup to review|latest edits|can restore/);
            assert.match(await summary.innerText(),/Latest entry\s+Failed/);
            assert.match(await summary.innerText(),/Completed 2026-12-01 05:16:00/);
            assert.match(await summary.locator('[data-backup-completion-coverage]').innerText(),
                /Builder content and settings only.*Custom website files, application databases, uploaded assets and mail are not included/);
            assert.equal(await page.getByText('Backup reference #42',{exact:true}).isVisible(),true);
            assert.equal(await page.getByText('This backup failed. Contact support with its backup reference.',{exact:true}).isVisible(),true);
            assert.equal((await page.locator('#backups').innerText()).includes('/private/fixture'),false);
            assert.equal((await page.locator('#backups').innerText()).includes('SQL error'),false);
            assert.equal((await page.locator('#backups').innerText()).includes('private operator notes'),false);
            assert.match(await page.locator('#backup-record-41').innerText(),/Recorded coverage: Builder content and settings only/);
            assert.match(await page.locator('#backup-record-41').innerText(),/Recovery activity for this backup[\s\S]*Failed \(request #7\)/);
            assert.equal((await page.locator('#backups').innerText()).includes('request #8'),false);
            assert.equal((await page.locator('#backup-record-42').innerText()).includes('Recovery activity for this backup'),false);
            assert.match(await page.locator('#backup-record-41').innerText(),/Custom website files, application databases, uploaded assets and mail are not included/);
            assert.match(await page.locator('#backup-record-42').innerText(),/This backup failed/);
            assert.match(await page.locator('#backup-record-40').innerText(),/Service information only\. Builder content and settings, custom website files, application databases, uploaded assets and mail are not included/);
            assert.match(await page.locator('#backup-record-39').innerText(),/Coverage for this backup is not recorded/);
            assert.match(await page.locator('#backup-record-38').innerText(),/Selected Builder release, redirect rules, and its public page revisions/);
            assert.match(await summary.innerText(),/Latest restore request\s+Failed/);
            assert.match(await summary.innerText(),/Contact support with this request reference/);
            assert.equal(await summary.getByRole('link',{name:'View restore request #8',exact:true}).count(),0);
            assert.equal(await summary.getByRole('link',{name:'View restore request #6',exact:true}).count(),0);
            const restoreLink=summary.getByRole('link',{name:'View restore request #7',exact:true});
            assert.ok((await restoreLink.boundingBox()).height>=44);
            await restoreLink.press('Enter');
            await page.waitForURL(url=>url.hash==='#restore-request-7');
            const restoreEntry=page.locator('#backup-record-41 #restore-request-7');
            assert.equal(await restoreEntry.evaluate(el=>document.activeElement===el),true);
            assert.match(await restoreEntry.innerText(),/Failed \(request #7\)/);
            assert.doesNotMatch(await restoreEntry.innerText(),/Recorded execution time/);
            assert.match(await restoreEntry.innerText(),/does not confirm what changed on your website/);
            assert.equal(await button.isEnabled(),true);
            for(const [label,reference] of [['View latest backup (#42)',42],['View last completed backup (#41)',41]]){
                const link=summary.getByRole('link',{name:label,exact:true});
                assert.ok((await link.boundingBox()).height>=44);
                await link.press('Enter');
                await page.waitForURL(url=>url.hash==='#backup-record-'+reference);
                const entry=page.locator('#backup-record-'+reference);
                assert.equal(await entry.evaluate(el=>document.activeElement===el),true);
                assert.match(await entry.innerText(),new RegExp('Backup reference #'+reference));
            }
        }else if(scenario==='withdrawn'){
            assert.match(await summary.innerText(),/Latest restore request\s+Withdrawn/);
            assert.match(await summary.innerText(),/withdrawn before the restore started/);
            await summary.getByRole('link',{name:'View restore request #7',exact:true}).press('Enter');
            await page.locator('#backup-record-41 #restore-request-7:focus').waitFor();
            assert.match(await page.locator('#restore-request-7').innerText(),/Withdrawn \(request #7\).*withdrawn before the restore started/s);
            assert.equal(await page.getByRole('button',{name:/restore/i}).count(),0);
        }else if(scenario==='completed'){
            const record = page.locator('#restore-request-7');
            assert.match(await record.innerText(),/Recorded execution time: 3 minutes, 21 seconds\. This does not measure website downtime\./);
            assert.doesNotMatch(await page.locator('#restore-request-6').innerText(),/Recorded execution time/);
            assert.match(await summary.innerText(),/Latest restore request\s+Completed/);
            assert.match(await summary.innerText(),/This is the saved restore result\. It does not verify your live website/);
            assert.equal(await summary.getByRole('link',{name:'View restore request #7',exact:true}).isVisible(),true);
            assert.equal(await page.getByRole('button',{name:/restore/i}).count(),0);
        }else{
            assert.match(await summary.innerText(),/Latest entry\s+Queued/);
            assert.match(await summary.innerText(),/No completed backup is recorded/);
            assert.equal(await button.isEnabled(),false);
            assert.equal(await summary.getByRole('link').count(),0);
            assert.equal(await summary.getByText('Latest restore request',{exact:true}).count(),0);
            assert.equal(await page.locator('[id^=backup-record-]').count(),0);
        }
        const disclosure=page.locator('#backups details summary');await disclosure.press('Enter');
        assert.equal(await page.locator('#backups details').evaluate(el=>el.open),true);
        const art=page.locator('#backups details img.site-guide-scene');
        assert.equal(await art.getAttribute('alt'),'');
        await art.evaluate(el => el.scrollIntoView({behavior: 'instant', block: 'center'}));
        await page.waitForFunction(()=>{const img=document.querySelector('#backups details img.site-guide-scene');return img.complete&&img.naturalWidth>0;});
        assert.match(await art.evaluate(el=>el.currentSrc),/\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/);
        const artBox=await art.boundingBox();assert.ok(artBox.width>=140&&artBox.width<=180);assert.ok(Math.abs(artBox.height/artBox.width-2/3)<.01);
        assert.equal(await summary.isVisible(),true);
        assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
        assert.deepEqual(unexpected,[]);
    });
}


// Cross-document links can leave subresources in flight on a throttled runner.
// Check the actual rendered anchor, activate its native navigation, then assert the new DOM.
// Dedicated keyboard submissions and exact in-document jumps still use actual keypresses.
async function followHistoryLink(page, link, target) {
    assert.equal(await link.getAttribute('href'),target);
    await Promise.all([
        page.waitForURL(origin+target,{waitUntil:'load'}),
        link.evaluate(anchor=>anchor.click()),
    ]);
    // Native fragment focus can land after commit. Wait for the intended target
    // before a following keyboard lookup can race it for focus.
    const fragment = new URL(target, origin).hash;
    await page.locator(fragment + ':focus').waitFor({state:'attached'});
}

// Chromium can apply a native fragment after committing the new document.
// Wait for that focus before sending the next key, including after a form GET.
async function enterHistoryTarget(page, control, target) {
    await control.and(page.locator(':focus')).waitFor({state:'visible'});
    await Promise.all([
        page.waitForURL(target.href,{waitUntil:'load'}),
        page.keyboard.press('Enter'),
    ]);
    await page.locator(target.hash+':focus').waitFor({state:'visible'});
}

async function submitReference(page, field, reference, query) {
    await field.fill(reference);
    await enterHistoryTarget(page, field, new URL('/services/10?'+query+'#backup-history',origin));
}

async function jumpInHistory(page, link, fragment) {
    assert.equal(await link.getAttribute('href'),fragment);
    await link.focus();
    await enterHistoryTarget(page,link,new URL(fragment,page.url()));
}

async function returnToLookup(page, record, name, field, fragment, expectedValue) {
    const back=record.getByRole('link',{name,exact:true});
    assert.equal(await back.getAttribute('href'),fragment);
    assert.ok((await back.boundingBox()).height>=44);
    await page.keyboard.press('Tab');
    await enterHistoryTarget(page,back,new URL(fragment,page.url()));
    assert.equal(await field.inputValue(),expectedValue);
    assert.equal(await field.evaluate(input=>document.activeElement===input),true);
}

test('backup reference lookup by keyboard keeps exact recovery shortcuts and cannot find another service’s records',async t=>{
    const context=await browser.newContext({viewport:{width:320,height:950},colorScheme:'dark',javaScriptEnabled:false});
    t.after(()=>context.close());
    const unexpected=[];
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        if(url.origin!==origin||request.method()!=='GET'){unexpected.push(request.method()+' '+url.href);return route.abort();}
        if(url.pathname==='/services/10'){
            const php=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./backup-summary-fixture.php',import.meta.url)),
                'failure',url.searchParams.get('backup_reference')??'',url.searchParams.get('restore_reference')??''],{encoding:'utf8'});
            assert.equal(php.status,0,php.stderr);assert.equal(php.stderr,'');
            return route.fulfill({contentType:'text/html',body:php.stdout});
        }
        if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
        const asset=assets.get(url.pathname);
        if(asset)return route.fulfill({contentType:asset[0],body:asset[1]});
        unexpected.push(url.pathname);return route.abort();
    });
    const page=await context.newPage();
    await page.goto(origin+'/services/10#backup-history');
    const finder=page.getByRole('search',{name:'Find a saved backup'}),status=page.locator('#backup-history').getByRole('status');
    const recovery=page.getByRole('search',{name:'Find a restore request'});
    const recoveryInput=recovery.getByRole('searchbox',{name:'Find by restore request number'});
    // Finish native fragment navigation before moving focus to another control.
    await page.waitForLoadState('load');
    await page.locator('#backup-history:focus').waitFor({state:'visible'});
    await submitReference(page,recoveryInput,'#006','restore_reference=%23006');
    assert.equal(await status.textContent(),'Showing restore request #6 on backup #38.');
    assert.equal(await page.locator('#backup-record-38').count(),1);
    assert.equal(await page.locator('#backup-record-41').count(),0);
    await page.waitForLoadState('load');
    await page.locator('#backup-history:focus').waitFor({state:'visible'});
    const jumpToMatch=page.getByRole('link',{name:'Jump to matching request',exact:true});
    const matchedRequest=page.locator('#restore-request-6');
    assert.equal(await recoveryInput.getAttribute('aria-describedby'),await status.getAttribute('id'));
    assert.equal(await finder.getByRole('searchbox').getAttribute('aria-describedby'),null);
    await page.locator('html').evaluate(el=>el.style.fontSize='200%');
    assert.ok(await page.locator('#backup-history').evaluate(history=>
        document.documentElement.scrollWidth<=innerWidth && [...history.querySelectorAll('input[type=search],button,a')].every(el=>{
            const box=el.getBoundingClientRect();
            return box.width>0 && box.left>=0 && box.right<=innerWidth && box.height>=44;
        })));
    await page.locator('html').evaluate(el=>el.style.removeProperty('font-size'));
    assert.deepEqual(await page.locator('#backup-history [id^="restore-request-"]').evaluateAll(rows=>rows.map(row=>row.id)),
        ['restore-request-6','restore-request-7']);
    assert.equal(await page.locator('#restore-request-7 a[href="#lookup-restore-reference"]').count(),0);
    await jumpInHistory(page,jumpToMatch,'#restore-request-6');
    await returnToLookup(page,matchedRequest,'Back to request search',recoveryInput,'#lookup-restore-reference','6');
    assert.equal(page.url(),origin+'/services/10?restore_reference=%23006#lookup-restore-reference');
    await submitReference(page,recoveryInput,'8','restore_reference=8');
    assert.match(await status.textContent(),/No saved restore request/);
    assert.equal(await jumpToMatch.count(),0);
    assert.equal(await page.locator('#restore-request-8, a[href="#lookup-restore-reference"]').count(),0);
    assert.equal(await page.locator('[id^="backup-record-"]').count(),0);
    await page.waitForLoadState('load');
    await page.locator('#backup-history:focus').waitFor({state:'visible'});
    const resetRestore=recovery.getByRole('link',{name:'Show all backups'});
    await followHistoryLink(page,resetRestore,'/services/10#backup-history');
    await page.locator('#backup-record-41').waitFor({state:'attached'});
    const field=finder.getByRole('searchbox',{name:'Find by backup reference'});
    assert.equal(await finder.getByRole('button',{name:'Find backup',exact:true}).isVisible(),true);
    await submitReference(page,field,'#0038','backup_reference=%230038');
    assert.equal(await status.textContent(),'Showing backup #38 for this service.');
    assert.equal(await field.getAttribute('aria-describedby'),'backup-lookup-status');
    assert.equal(await recoveryInput.getAttribute('aria-describedby'),null);
    const exactBackupJump=page.getByRole('link',{name:'Jump to matching backup',exact:true});
    assert.equal(await exactBackupJump.count(),1);
    await jumpInHistory(page,exactBackupJump,'#backup-record-38');
    assert.equal(new URL(page.url()).searchParams.get('backup_reference'),'#0038');
    await returnToLookup(page,page.locator('#backup-record-38'),'Back to backup search',field,'#lookup-backup-reference','38');
    assert.equal(page.url(),origin+'/services/10?backup_reference=%230038#lookup-backup-reference');
    assert.equal(await page.locator('#backup-record-42').count(),0);
    await page.goto(origin+'/services/10#backup-history');
    await page.locator('#backup-history:focus').waitFor({state:'visible'});
    await submitReference(page,field,'#0042','backup_reference=%230042');
    assert.equal(await status.textContent(),'Showing backup #42 for this service.');
    assert.equal(await page.locator('[id^="backup-record-"]').count(),1);
    assert.equal(await page.locator('#backup-record-42').count(),1);
    const backupNote=page.locator('#backup-record-42').getByRole('link',{name:'Download backup #42 summary',exact:true});
    assert.equal(await backupNote.getAttribute('href'),'/services/10?download_backup_note=42');
    assert.notEqual(await backupNote.getAttribute('download'),null);
    assert.equal(await page.locator('#backup-record-41').count(),0);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
    const exactRequestLink=page.getByRole('link',{name:'View restore request #7',exact:true});
    await jumpInHistory(page,exactRequestLink,'#restore-request-7');
    const exactRestore=page.getByRole('region',{name:'Restore request #7',exact:true});
    assert.match(await exactRestore.innerText(),/on backup #41, outside the current filter/);
    assert.equal(await exactRestore.getByRole('link',{name:'Show backup #41',exact:true}).getAttribute('href'),
        '/services/10?backup_reference=41#backup-record-41');
    assert.equal(await status.textContent(),'Showing backup #42 for this service.');
    assert.equal(await page.locator('#backup-record-42').count(),1);
    assert.equal(await page.locator('#backup-record-41').count(),0);
    const restoreNote=exactRestore.getByRole('link',{name:'Download restore request #7 summary',exact:true});
    assert.equal(await restoreNote.getAttribute('href'),'/services/10?download_restore_note=7');
    assert.notEqual(await restoreNote.getAttribute('download'),null);
    await submitReference(page,field,'999','backup_reference=999');
    assert.equal(await page.locator('a[href="#lookup-backup-reference"]').count(),0);
    assert.match(await status.textContent(),/No saved backup with that reference/);
    assert.equal(await exactBackupJump.count(),0);
    assert.equal(await page.locator('[id^="backup-record-"]').count(),0);
    await submitReference(page,field,'<script>','backup_reference=%3Cscript%3E');
    assert.match(await status.textContent(),/Enter a backup reference as a number/);
    assert.equal(await field.inputValue(),'');
    const showAll=finder.getByRole('link',{name:'Show all backups'});
    await followHistoryLink(page,showAll,'/services/10#backup-history');
    // Assert the native navigation actually loaded the unfiltered record list.
    await page.locator('#backup-record-41').waitFor({state:'attached'});
    assert.equal(await page.locator('[id^="backup-record-"]').count(),5);
    await page.goto(origin+'/services/10?backup_reference=42#backup-history');
    await page.locator('#backup-history:focus').waitFor({state:'visible'});
    const summaryShortcut=page.getByRole('link',{name:'View latest backup (#42)',exact:true});
    await jumpInHistory(page,summaryShortcut,'#backup-record-42');
    assert.equal(new URL(page.url()).searchParams.get('backup_reference'),'42');
    const savedBackup=page.getByRole('link',{name:'Show backup #41',exact:true});
    await followHistoryLink(page,savedBackup,'/services/10?backup_reference=41#backup-record-41');
    await page.locator('#backup-record-41:focus').waitFor({state:'visible'});
    assert.equal(await page.locator('#backup-record-41 #restore-request-7').count(),1);
    assert.equal(await page.locator('#backup-record-42').count(),0);
    assert.deepEqual(unexpected,[]);
});


for (const width of [320, 1280]) {
    test(`backup history shows bounded pages without hiding exact recovery records at ${width}px`, async t => {
        const context = await browser.newContext({viewport: {width, height: 950}, javaScriptEnabled: false});
        t.after(() => context.close());
        await context.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            assert.equal(url.origin, origin);
            assert.equal(request.method(), 'GET');
            if (url.pathname === '/services/10') {
                const php = spawnSync(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./backup-summary-fixture.php', import.meta.url)),
                    'paged', url.searchParams.get('backup_reference') ?? '', url.searchParams.get('restore_reference') ?? '', url.searchParams.get('backup_page') ?? '',
                    url.searchParams.get('backup_status') ?? ''], {encoding: 'utf8'});
                assert.equal(php.status, 0, php.stderr);
                assert.equal(php.stderr, '');
                return route.fulfill({contentType: 'text/html', body: php.stdout});
            }
            const asset = assets.get(url.pathname);
            if (asset) return route.fulfill({contentType: asset[0], body: asset[1]});
            return route.fulfill({status: 204});
        });
        const page = await context.newPage();
        await page.goto(origin + '/services/10');
        const nav = page.getByRole('navigation', {name: 'Backup history pages'});
        const status = nav.getByRole('status');
        const records = page.locator('[id^="backup-record-"]');
        const recent = page.getByRole('link', {name: 'View latest backup (#65)'});
        assert.equal(await status.textContent(), 'Showing backups 1–10 of 23. Page 1 of 3.');
        assert.equal(await records.count(), 10);
        assert.equal(await recent.getAttribute('href'), '#backup-record-65');
        assert.equal(await page.getByRole('link', {name: 'View last completed backup (#41)'}).getAttribute('href'), '/services/10?backup_page=2#backup-record-41');
        assert.match(await page.getByRole('region', {name: 'Restore request #7', exact: true}).innerText(), /outside the current page/);
        await followHistoryLink(page,nav.getByRole('link',{name:'Older backups'}),'/services/10?backup_page=2#backup-history');
        assert.equal(await status.textContent(), 'Showing backups 11–20 of 23. Page 2 of 3.');
        assert.equal(await records.count(), 10);
        assert.equal(await recent.getAttribute('href'), '/services/10#backup-record-65');
        assert.equal(await page.locator('#restore-request-7').count(), 1);
        const restore = page.getByRole('searchbox', {name: 'Find by restore request number'});
        await submitReference(page,restore,'6','backup_page=2&restore_reference=6');
        assert.equal(page.url(),origin+'/services/10?backup_page=2&restore_reference=6#backup-history');
        assert.equal(await nav.count(), 0);
        assert.equal(await records.count(), 1);
        assert.equal(await page.locator('#backup-record-38 #restore-request-6').count(), 1);
        const sourceBackup10=page.getByRole('region',{name:'Restore request #7',exact:true})
            .getByRole('link',{name:'Show backup #41',exact:true});
        await followHistoryLink(page,sourceBackup10,'/services/10?backup_page=2&backup_reference=41#backup-record-41');
        await page.locator('#backup-record-41:focus').waitFor({state:'visible'});
        assert.equal(await page.locator('#backup-record-41 #restore-request-7').count(),1);
        await followHistoryLink(page,page.getByRole('link',{name:'Back to backup history',exact:true}),'/services/10?backup_page=2#backup-history');
        assert.equal(await records.count(),10);
        const lookup=page.getByRole('searchbox',{name:'Find by backup reference'});
        await submitReference(page,lookup,'999','backup_page=2&backup_reference=999');
        assert.equal(page.url(),origin+'/services/10?backup_page=2&backup_reference=999#backup-history');
        await page.getByText('No saved backup with that reference on this service.',{exact:true}).waitFor({state:'visible'});
        await followHistoryLink(page,page.getByRole('link',{name:'Back to backup history',exact:true}),'/services/10?backup_page=2#backup-history');
        assert.equal(await status.textContent(),'Showing backups 11–20 of 23. Page 2 of 3.');
        assert.equal(await records.count(),10);
        await page.goto(origin + '/services/10?backup_page=999999999');
        assert.equal(await status.textContent(), 'Showing backups 21–23 of 23. Page 3 of 3.');
        assert.equal(await records.count(), 3);
        assert.equal(await nav.getByRole('link', {name: 'Older backups'}).count(), 0);
        await page.goto(origin + '/services/10?backup_page%5B%5D=2');
        assert.equal(await status.textContent(), 'Showing backups 1–10 of 23. Page 1 of 3.');
        const filters=page.getByRole('form',{name:'Filter backup history'});
        await filters.getByLabel('Backup status').selectOption('failed');
        await Promise.all([page.waitForURL('**/services/10?backup_status=failed#backup-history'),filters.getByRole('button',{name:'Filter backups'}).press('Enter')]);
        assert.equal(await filters.getByLabel('Backup status').inputValue(),'failed');
        assert.equal(await status.textContent(),'Showing backups 1–10 of 19. Page 1 of 2.');
        await followHistoryLink(page,nav.getByRole('link',{name:'Older backups'}),'/services/10?backup_status=failed&backup_page=2#backup-history');
        await status.filter({hasText:'Showing backups 11–19 of 19. Page 2 of 2.'}).waitFor({state:'visible'});
        await page.locator('#backup-history:focus').waitFor({state:'attached'});
        assert.equal(await records.count(),9);
        // Chromium can finish applying the current fragment after navigation commits.
        // Let that navigation finish before moving focus to the next link.
        await page.waitForLoadState('load');
        const summary=page.getByRole('region',{name:'Backup activity',exact:true});
        assert.match(await summary.locator('[data-backup-failure-guidance]').innerText(),
            /Check the last completed entry and its recorded coverage/);
        const completed=summary.getByRole('link',{name:'View last completed backup (#41)'});
        assert.equal(await completed.getAttribute('href'),'/services/10?backup_status=failed&backup_page=2&backup_reference=41#backup-record-41');
        await completed.waitFor({state:'visible'});
        await completed.focus();
        await completed.and(page.locator(':focus')).waitFor({state:'visible'});
        await Promise.all([
            page.waitForURL('**/services/10?backup_status=failed&backup_page=2&backup_reference=41#backup-record-41',{waitUntil:'commit'}),
            page.keyboard.press('Enter'),
        ]);
        await page.locator('#backup-record-41:focus').waitFor({state:'visible'});
        assert.equal(await records.count(),1);
        await followHistoryLink(page,page.getByRole('link',{name:'Back to filtered backup history'}),'/services/10?backup_status=failed&backup_page=2#backup-history');
        assert.equal(await status.textContent(),'Showing backups 11–19 of 19. Page 2 of 2.');
        assert.equal(await records.count(),9);

        await submitReference(page,restore,'6','backup_status=failed&backup_page=2&restore_reference=6');
        const filteredMatch=page.locator('#backup-record-38 #restore-request-6');
        await jumpInHistory(page,page.getByRole('link',{name:'Jump to matching request'}),'#restore-request-6');
        await returnToLookup(page,filteredMatch,'Back to request search',restore,'#lookup-restore-reference','6');
        assert.equal(page.url(),origin+'/services/10?backup_status=failed&backup_page=2&restore_reference=6#lookup-restore-reference');
        const sameBackup=page.locator('#backup-record-38 [id^="restore-request-"]');
        assert.deepEqual(await sameBackup.evaluateAll(items=>items.map(el=>el.id)),['restore-request-6','restore-request-5']);
        await submitReference(page,restore,'5','backup_status=failed&backup_page=2&restore_reference=5');
        assert.deepEqual(await sameBackup.evaluateAll(items=>items.map(el=>el.id)),['restore-request-5','restore-request-6']);
        assert.equal(await filteredMatch.getByRole('link',{name:'Back to request search'}).count(),0);
        assert.equal(await sameBackup.first().getByText('Matching request',{exact:true}).count(),1);
        await jumpInHistory(page,page.getByRole('link',{name:'Jump to matching request'}),'#restore-request-5');
        await returnToLookup(page,sameBackup.first(),'Back to request search',restore,'#lookup-restore-reference','5');
        const sourceBackup9=page.getByRole('region',{name:'Restore request #7',exact:true})
            .getByRole('link',{name:'Show backup #41',exact:true});
        await followHistoryLink(page,sourceBackup9,'/services/10?backup_status=failed&backup_page=2&backup_reference=41#backup-record-41');
        await page.locator('#backup-record-41:focus').waitFor({state:'visible'});
        assert.equal(await page.locator('#backup-record-41 #restore-request-7').count(),1);
        await followHistoryLink(page,page.getByRole('link',{name:'Back to filtered backup history',exact:true}),'/services/10?backup_status=failed&backup_page=2#backup-history');
        assert.equal(await records.count(),9);
        const findBackup=page.getByRole('searchbox',{name:'Find by backup reference'});
        await submitReference(page,findBackup,'999','backup_status=failed&backup_page=2&backup_reference=999');
        assert.equal(page.url(),origin+'/services/10?backup_status=failed&backup_page=2&backup_reference=999#backup-history');
        await page.getByText('No saved backup with that reference on this service.',{exact:true}).waitFor({state:'visible'});
        await followHistoryLink(page,page.getByRole('link',{name:'Back to filtered backup history'}),'/services/10?backup_status=failed&backup_page=2#backup-history');
        assert.equal(await status.textContent(),'Showing backups 11–19 of 19. Page 2 of 2.');
        assert.equal(await records.count(),9);
        await page.goto(origin+'/services/10#backup-history');
        // The browser can apply the hash focus after the document begins
        // rendering. Wait for that focus before the next keyboard submission.
        await page.locator('#backup-history:focus').waitFor({state:'visible'});
        const restoreStatus = filters.getByLabel('Backup status');
        await restoreStatus.selectOption('restore-request');
        assert.equal(await restoreStatus.inputValue(),'restore-request');
        const submitRestoreFilter = filters.getByRole('button',{name:'Filter backups'});
        await submitRestoreFilter.focus();
        await submitRestoreFilter.and(page.locator(':focus')).waitFor({state:'visible'});
        await Promise.all([
            page.waitForURL('**/services/10?backup_status=restore-request#backup-history',{waitUntil:'commit'}),
            page.keyboard.press('Enter'),
        ]);
        await page.getByText('2 of 23 saved backups have a saved restore request.').waitFor({state:'visible'});
        assert.deepEqual(await records.evaluateAll(rows => rows.map(row => row.id)), ['backup-record-41','backup-record-38']);
        assert.equal(await page.locator('#restore-request-8').count(), 0);
        assert.equal(await page.getByRole('link',{name:'View latest backup (#65)'}).getAttribute('href'),'/services/10?backup_status=restore-request&backup_reference=65#backup-record-65');
        await page.goto(origin+'/services/10?backup_status=restore-request&backup_reference=42');
        await page.locator('#backup-record-42').waitFor({state:'visible'});
        assert.equal(await records.count(),1);
        await page.goto(origin+'/services/10?backup_status=pending#backup-history');
        assert.equal(await records.count(),0);
        assert.equal(await page.getByText('No saved backups match this status.').count(),1);
        await page.goto(origin+'/services/10?backup_status=PRIVATE_BAD_STATUS#backup-history');
        assert.equal(await records.count(),10);
        assert.equal(await page.getByText(/That backup status isn’t available/).count(),1);
        assert.ok(!(await page.locator('main').textContent()).includes('PRIVATE_BAD_STATUS'));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    });
}


test('completed backup records show comparable page counts without claiming file verification at 320px', async t=>{
    const context=await browser.newContext({viewport:{width:320,height:950},javaScriptEnabled:false});
    t.after(()=>context.close());
    await context.route('**/*',route=>{
        const request=route.request(),url=new URL(request.url());
        assert.equal(url.origin,origin);
        assert.equal(request.method(),'GET');
        if(url.pathname==='/services/10'){
            const scenario=url.searchParams.get('fixture')==='counts-order'?'counts-order':'counts';
            const php=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./backup-summary-fixture.php',import.meta.url)),scenario],{encoding:'utf8'});
            assert.equal(php.status,0,php.stderr);assert.equal(php.stderr,'');
            return route.fulfill({contentType:'text/html',body:php.stdout});
        }
        const asset=assets.get(url.pathname);
        return asset?route.fulfill({contentType:asset[0],body:asset[1]}):route.fulfill({status:204});
    });
    const page=await context.newPage();
    await page.goto(origin+'/services/10');
    const older=page.locator('#backup-record-39');
    assert.match(await older.innerText(),/Recorded Builder pages: 0/);
    assert.match(await older.innerText(),/Latest dated comparable count: 4/);
    assert.match(await older.innerText(),/counts don.t identify individual pages or verify the backup files/);
    assert.match(await page.locator('#backup-record-38').innerText(),/Recorded published page revisions: 6/);
    assert.equal(await page.locator('#backup-record-38').getByRole('link',{name:'backup #41',exact:true}).count(),0);
    assert.doesNotMatch(await page.locator('#backup-record-40').innerText(),/Recorded Builder pages:/);
    const link=older.getByRole('link',{name:'backup #41',exact:true});
    assert.equal(await link.getAttribute('href'),'#backup-record-41');
    await link.focus();await page.keyboard.press('Enter');
    await page.locator('#backup-record-41:focus').waitFor({state:'visible'});
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);

    await page.goto(origin+'/services/10?fixture=counts-order');
    const earlierCompletion=page.locator('#backup-record-41');
    assert.match(await earlierCompletion.innerText(),/Recorded Builder pages: 4/);
    assert.match(await earlierCompletion.innerText(),/Latest dated comparable count: 0/);
    const newest=earlierCompletion.getByRole('link',{name:'backup #39',exact:true});
    assert.equal(await newest.getAttribute('href'),'#backup-record-39');
    assert.equal(await earlierCompletion.getByRole('link',{name:/backup #(44|45)/}).count(),0);
    assert.match(await page.locator('#backup-record-45').innerText(),/Recorded Builder pages: 99/);
    assert.doesNotMatch(await page.locator('#backup-record-38').innerText(),/Latest dated comparable count/);
    await newest.press('Enter');
    await page.locator('#backup-record-39:focus').waitFor({state:'visible'});
});

for (const width of [320,1280]) {
    test(`manual backup POST returns to the exact queued record at ${width}px`,async t=>{
        const context=await browser.newContext({viewport:{width,height:950},javaScriptEnabled:false});
        t.after(()=>context.close());
        const runFixture=(...args)=>{
            const php=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./backup-summary-fixture.php',import.meta.url)),...args],{encoding:'utf8'});
            assert.equal(php.status,0,php.stderr);assert.equal(php.stderr,'');
            return php.stdout;
        };
        const posts=[];
        const requests=[];
        const server=createServer(async (request,response)=>{
            try {
                const url=new URL(request.url,'http://127.0.0.1');
                if (request.method==='POST' && url.pathname==='/services/10/backups') {
                    const chunks=[];
                    for await (const chunk of request) chunks.push(chunk);
                    const receipt=JSON.parse(runFixture('manual-post',posts.length?'repeat':'first',Buffer.concat(chunks).toString('utf8')));
                    assert.equal(receipt.manualCount,1);
                    posts.push(receipt);
                    response.writeHead(302,{Location:receipt.location,'Cache-Control':'no-store'}).end();
                    return;
                }
                if (request.method==='GET' && url.pathname==='/services/10') {
                    requests.push(url.search);
                    const reference=url.searchParams.get('backup_reference')||'';
                    const html=runFixture(reference?'manual-receipt':'paged',reference,'',url.searchParams.get('backup_page')||'',url.searchParams.get('backup_status')||'');
                    response.writeHead(200,{'Content-Type':'text/html','Cache-Control':'no-store'}).end(html);
                    return;
                }
                if (request.method==='GET' && url.pathname==='/favicon.ico') { response.writeHead(204).end();return; }
                const asset=assets.get(url.pathname);
                if (request.method==='GET' && asset) { response.writeHead(200,{'Content-Type':asset[0]}).end(asset[1]);return; }
                response.writeHead(404).end();
            } catch (error) {
                response.writeHead(500,{'Content-Type':'text/plain'}).end(String(error));
            }
        });
        server.listen(0,'127.0.0.1');
        await once(server,'listening');
        t.after(async()=>{server.closeAllConnections();await new Promise(resolve=>server.close(resolve));});
        const localOrigin='http://127.0.0.1:'+server.address().port;
        const first=await context.newPage(),stale=await context.newPage();
        const startingUrl=localOrigin+'/services/10?backup_status=failed&backup_page=2#backups';
        await Promise.all([first.goto(startingUrl),stale.goto(startingUrl)]);
        for (const page of [first,stale]) {
            const submit=page.getByRole('button',{name:'Back up builder content and settings',exact:true});
            await submit.focus();
            await Promise.all([
                page.waitForURL(localOrigin+'/services/10?backup_reference=42#backup-record-42'),
                page.keyboard.press('Enter'),
            ]);
            await page.locator('#backup-record-42:focus').waitFor({state:'visible'});
            assert.match(await page.locator('#backup-record-42').innerText(),/Queued/);
            assert.equal(await page.locator('#backup-record-43').count(),0);
            assert.equal(await submit.isDisabled(),true);
            assert.ok(await page.getByText('Showing backup #42 for this service.',{exact:true}).isVisible());
        }
        assert.deepEqual(posts.map(x=>x.flashes[0].type),['success','info']);
        assert.deepEqual(requests.slice(-2),['?backup_reference=42','?backup_reference=42']);
        assert.match(posts[0].flashes[0].message,/queued, not finished/);
        assert.match(posts[1].flashes[0].message,/already queued or running/);
    });
}

for(const theme of ['light','dark'])test('Saved backup and restore records keep ordinary words and controls readable at enlarged text '+theme,async t=>{
 const context=await browser.newContext({viewport:{width:320,height:950},colorScheme:theme,javaScriptEnabled:false});
 t.after(()=>context.close());
 const requests=[];
 await context.route('**/*',route=>{
  const req=route.request(),url=new URL(req.url());assert.equal(url.origin,origin);assert.equal(req.method(),'GET');
  requests.push(url.pathname+url.search);
  if(url.pathname==='/services/10'){
   const php=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./backup-summary-fixture.php',import.meta.url)),url.searchParams.get('scenario')??'paged',url.searchParams.get('backup_reference')??'',url.searchParams.get('restore_reference')??'',
      url.searchParams.get('backup_page')??'',url.searchParams.get('backup_status')??''],{encoding:'utf8'});
   assert.equal(php.status,0,php.stderr);assert.equal(php.stderr,'');
   return route.fulfill({contentType:'text/html',body:php.stdout});
  }
  if(url.pathname==='/favicon.ico')return route.fulfill({status:204});
  const asset=assets.get(url.pathname);assert.ok(asset,url.pathname);return route.fulfill({contentType:asset[0],body:asset[1]});
 });
 const page=await context.newPage();
 const failures=[];
 for(const scenario of ['failure','pending','counts','restore-chronology','paged']){
  await page.goto(origin+'/services/10?scenario='+scenario);
  const panel=page.locator('#backups');
  await panel.waitFor();
  const history=panel.locator('details').first();
  if(await history.count()&&!await history.evaluate(el=>el.open))await history.locator(':scope>summary').press('Enter');
  for(const [width,scale] of [[320,200],[390,200],[768,200],[320,100],[390,100],[1440,100]]){
   await page.setViewportSize({width,height:950});await page.evaluate(scale=>document.documentElement.style.fontSize=scale+'%',scale);
   const report=await panel.evaluate(root=>{
    const words=[],controls=[],walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);let node;
    const outer=root.getBoundingClientRect();
    while(node=walker.nextNode()){
     const parent=node.parentElement;if(!parent||!parent.getClientRects().length||parent.closest('[hidden],script,style,.visually-hidden,option')||parent.closest('details:not([open])')&&!parent.closest('summary'))continue;
     for(const m of node.textContent.matchAll(/[A-Za-z]{5,}/g)){
      const range=document.createRange();range.setStart(node,m.index);range.setEnd(node,m.index+m[0].length);
      const rects=[...range.getClientRects()].filter(r=>r.width>0&&r.height>0);if(new Set(rects.map(r=>Math.round(r.y))).size>1)words.push({word:m[0],tag:parent.tagName});
     }
    }
    for(const el of root.querySelectorAll('a,button,input:not([type=hidden]),select,summary,.badge,.status-pill')){
     if(!el.getClientRects().length||el.closest('details:not([open])')&&!el.closest('summary'))continue;
     const r=el.getBoundingClientRect();if(r.left<outer.left-1||r.right>outer.right+1||r.right>innerWidth+1)controls.push({text:el.innerText||el.id,left:r.left,right:r.right});
    }
    const select=root.querySelector('#backup-status'),record=root.querySelector('.site-backup-record');
    return {cardWidth:outer.width,words,controls,pageOverflow:document.documentElement.scrollWidth-innerWidth,
      selectFont:parseFloat(getComputedStyle(select).fontSize),
      recordPadding:parseFloat(getComputedStyle(record).paddingInlineStart),
      bodyPadding:parseFloat(getComputedStyle(root.querySelector('.card-body')).paddingInlineStart)};
   });
   if(report.words.length||report.controls.length||report.pageOverflow>1)failures.push({scenario,width,scale,...report});
   assert.equal(report.selectFont,scale===200?32:16);
   if(scale===100||width!==320){
    assert.equal(report.recordPadding,scale===200?32:16,'Ordinary record gutter unchanged');
    assert.equal(report.bodyPadding,scale===200?32:16,'Ordinary body gutter unchanged');
   }
  }
  assert.match(await panel.innerText(),/Builder content and settings only/);
  assert.match(await panel.innerText(),/A completed entry does not verify that a restore will work/);
  assert.doesNotMatch(await panel.innerHTML(),/SQL error|\/private\/fixture/);
  const manual=panel.getByRole('button',{name:'Back up builder content and settings'});
  assert.equal(await manual.isDisabled(),scenario==='pending');
  if(scenario==='paged')assert.match(await panel.getByRole('navigation',{name:'Backup history pages'}).getByRole('status').innerText(),/Showing backups 1–10 of 23/);
 }
 await page.setViewportSize({width:320,height:950});await page.evaluate(()=>document.documentElement.style.fontSize='200%');
 const filter=page.getByRole('form',{name:'Filter backup history'});
 const select=filter.getByLabel('Backup status');
 assert.deepEqual(await select.locator('option').allTextContents(),['All statuses','Completed','Failed','Queued or running','Has a saved restore request']);
 await select.press('End');assert.equal(await select.inputValue(),'restore-request');
 const apply=filter.getByRole('button',{name:'Filter backups'});
 await apply.focus();await apply.and(page.locator(':focus')).waitFor({state:'visible'});
 await Promise.all([page.waitForURL(origin+'/services/10?backup_status=restore-request#backup-history',{waitUntil:'commit'}),page.keyboard.press('Enter')]);
 await page.getByText('2 of 23 saved backups have a saved restore request.').waitFor({state:'visible'});
 assert.equal(await filter.getByLabel('Backup status').inputValue(),'restore-request');
 assert.deepEqual(await page.locator('[id^="backup-record-"]').evaluateAll(rows=>rows.map(row=>row.id)),['backup-record-41','backup-record-38']);
 assert.equal(await page.locator('#restore-request-8').count(),0);
 assert.equal(requests.filter(path=>path.startsWith('/services/10')).length,6);
 assert.deepEqual(failures,[]);
});
