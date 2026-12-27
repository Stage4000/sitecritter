import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { resolve } from 'node:path';
import './site-health-connection-evidence-cases.mjs';
import './site-health-selection-cases.mjs';
import './site-health-review-cases.mjs';
import './service-activity-cases.mjs';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');
assert.ok(process.env.FORMS_BOOTSTRAP_CSS, 'Provide the existing Bootstrap 5.3.3 stylesheet.');
const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
const appCss = readFileSync(new URL('../../public/assets/app.css', import.meta.url), 'utf8');
const panelCss = readFileSync(new URL('../../public/assets/panel-product.css', import.meta.url), 'utf8');

await import("./site-health-held-delivery-cases.mjs");

for (const width of [320, 390, 1280]) {
    test(`Health overview preserves context and keyboard links at ${width}px`, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 900 }, javaScriptEnabled: false });
        let requests = 0;
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, 'https://health.example.test');
            assert.equal(route.request().method(), 'GET');
            if (/^\/assets\/scenes\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) {
                return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
            }
            assert.ok(['/services/10', '/services/21', '/services/22', '/services/23', '/services/24', '/services/25', '/services/26', '/services/27', '/services/28', '/services/29', '/services/30', '/services/31', '/services/32', '/services/33', '/services/34', '/services/35', '/services/36', '/services/37', '/services/38', '/services/39', '/services/40', '/services/41'].includes(url.pathname));
            requests++;
            const result = spawnSync(process.env.PHP_BINARY || 'php', [fileURLToPath(new URL('./site-health-fixture.php', import.meta.url)), url.pathname.split('/').at(-1), url.searchParams.get('backup_reference') || '', '', url.searchParams.get('evidence_fixture') || ''], { encoding: 'utf8' });
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            assert.ok(!/Warning:|Fatal error:/.test(result.stdout));
            await route.fulfill({ contentType: 'text/html', body: result.stdout.replace('</body>', `<style>${css}\n${appCss}\n${panelCss}</style></body>`) });
        });
        await page.goto('https://health.example.test/services/10');
        const panel = page.locator('#site-health');
        const checklist = page.locator('.site-service-guidance summary').filter({ hasText: 'Review the launch checklist' });
        const openLaunchChecklist = async () => {
            assert.equal(await panel.isVisible(), false, 'The launch checklist is collapsed on an unanchored page.');
            const before = requests;
            await checklist.press('Enter');
            assert.equal(await panel.isVisible(), true);
            assert.equal(requests, before, 'Expanding the checklist must not request another document.');
        };
        const preview = checklist.locator('.health-preview');
        assert.equal(await preview.isVisible(), true);
        assert.equal(await preview.innerText(), 'Publish state · Failed');
        assert.equal(await preview.getAttribute('data-health-tone'), 'danger');
        await openLaunchChecklist();
        assert.equal(await preview.isVisible(), false);
        const summaries = panel.locator('.health-check-index a');
        assert.deepEqual(await summaries.evaluateAll(links => links.map(link =>
            document.getElementById(link.getAttribute('aria-describedby'))?.textContent)),
            ['Checked 2 days ago', 'Request in progress', 'Review the last attempt', 'Completed 1 hour ago']);
        const captureChecklist = async theme => {
            if (!process.env.HEALTH_SCREENSHOT_DIR) return;
            await panel.locator('h2').first().evaluate(el => el.scrollIntoView({block: 'start', behavior: 'instant'}));
            await page.screenshot({path: resolve(process.env.HEALTH_SCREENSHOT_DIR, `checks-${theme}-${width}.png`)});
        };
        await captureChecklist('light');
        const statusGuide = panel.locator('.site-health-status-guide');
        const statusControl = statusGuide.locator('summary');
        const statusTerms = statusGuide.locator('dt');
        assert.equal(await statusGuide.evaluate(el => el.open), false);
        assert.equal(await statusTerms.first().isVisible(), false);
        await statusControl.focus();
        assert.ok((await statusControl.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        assert.deepEqual(await statusTerms.allTextContents(), ['Healthy', 'Pending', 'On hold', 'Failed', 'Unknown', 'Stale', 'Not covered', 'Withdrawn', 'Recorded', 'Expiring soon']);
        assert.match(await statusGuide.innerText(), /None confirms that your site is ready to launch/);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        if (process.env.HEALTH_SCREENSHOT_DIR) {
            await statusGuide.evaluate(el => el.scrollIntoView({ behavior: 'instant', block: 'start' }));
            await page.screenshot({ path: resolve(process.env.HEALTH_SCREENSHOT_DIR, `status-guide-light-${width}.png`) });
        }
        await page.keyboard.press('Enter');
        assert.equal(await statusTerms.first().isVisible(), false);
        assert.equal(requests, 1, 'Opening status guidance must not request or change the site');
        assert.deepEqual(await panel.locator('li .badge').allTextContents(), ['Stale', 'Pending', 'Failed', 'Healthy']);
        const share = panel.locator('.site-health-share-summary');
        const shareToggle = share.getByText('Copy a launch summary', {exact: true});
        const shareText = share.getByRole('textbox', {name: 'Launch summary'});
        assert.equal(await shareText.isVisible(), false);
        await shareToggle.press('Enter');
        assert.equal(await shareText.getAttribute('readonly'), '');
        const summary = await shareText.inputValue();
        assert.match(summary, /Saved records only.*not a live website check or proof of a restore/);
        for (const row of ['Review first: Publish state (Failed)', 'Domain and DNS: Stale', 'HTTPS: Pending',
            'Publish state: Failed', 'Backup record and coverage: Healthy', 'Next step in SiteCritter:']) {
            assert.ok(summary.includes(row), row);
        }
        assert.match(summary, /Last delegation check: .* UTC/);
        assert.match(summary, /Backup coverage: Builder content and settings only.*application databases.*mail are not included.*excludes checked releases/);
        assert.doesNotMatch(summary, /https?:\/\/|\.(?:example|test)\b|\/services\/|\btoken\b|\bsecret\b/i);
        await shareText.focus();
        await page.keyboard.press('Control+a');
        assert.equal(await shareText.evaluate(el => el.selectionEnd - el.selectionStart), summary.length);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await shareToggle.press('Enter');
        assert.equal(await shareText.isVisible(), false);
        assert.equal(requests, 1, 'Reading and selecting the summary must not request or change the site');

        assert.match(await panel.innerText(), /Custom website files, application databases, uploaded assets and mail are not included/);
        assert.match(await panel.innerText(), /Coverage also excludes checked releases and their redirect rules/);
        assert.match(await panel.innerText(), /Last verification: Not verified here/);
        const domain = panel.locator('li').filter({ has: page.getByRole('heading', { name: /Domain and DNS/ }) });
        assert.match(await domain.innerText(), /Last verification: Not verified here/);
        assert.match(await domain.innerText(), /Last delegation check: [^\n]+ UTC/);
        assert.match(await domain.innerText(), /Last delegation check: 2 days ago \([^\n]+ UTC\)/);
        const essential = domain.getByRole('link', { name: 'Review domain setup', exact: true });
        const guide = domain.locator('.health-dns-guide');
        const guideControl = guide.getByText('Help: read your DNS check', { exact: true });
        const guideAction = guide.getByRole('link', { name: 'Find this site’s nameservers' });
        assert.equal(await guideAction.isVisible(), false);
        assert.equal(await essential.isVisible(), true);
        await guideControl.focus();
        assert.ok((await guideControl.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        assert.match(await guide.innerText(), /doesn’t tell you whether they’re correct today/);
        const art = guide.locator('img');
        assert.equal(await art.getAttribute('alt'), '');
        await art.evaluate(el => el.scrollIntoView({behavior: 'instant', block: 'center'}));
        await page.waitForFunction(() => { const img = document.querySelector('.health-dns-guide img'); return img.complete && img.naturalWidth > 0; });
        assert.match(await art.evaluate(el => el.currentSrc), /\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/);
        assert.equal(await art.getAttribute('width'), '1536');
        assert.equal(await art.getAttribute('height'), '1024');
        const artBox = await art.boundingBox();
        assert.ok(artBox.width >= 140 && artBox.width <= 180);
        assert.ok(Math.abs(artBox.height / artBox.width - 2 / 3) < .01);
        if (process.env.HEALTH_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.HEALTH_SCREENSHOT_DIR, `dns-guide-light-${width}.jpg`), quality: 60 });
        assert.equal(await guideAction.getAttribute('href'), '/services/10#site-dns-nameservers');
        await page.keyboard.press('Tab');
        assert.equal(await guideAction.evaluate(el => el === document.activeElement), true);
        assert.equal(await guideAction.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        await Promise.all([page.waitForURL('https://health.example.test/services/10#site-dns-nameservers'), page.keyboard.press('Enter')]);
        const instructions = page.getByRole('heading', { name: 'Delegation instructions' });
        assert.equal(await instructions.evaluate(el => el === document.activeElement), true);
        assert.match(await instructions.locator('..').innerText(), /replace the existing nameservers with this complete list/);
        assert.match(await instructions.locator('..').innerText(), /ns1\.example\.test/);
        assert.equal(await essential.isVisible(), true);
        await guideControl.focus();
        await page.keyboard.press('Enter');
        assert.equal(await guideAction.isVisible(), false);
        assert.equal(await essential.isVisible(), true);
        assert.match(await domain.innerText(), /Last delegation check: [^\n]+ UTC/);
        assert.equal(requests, 1);
        assert.match(await panel.innerText(), /Backup completion:/);
        assert.match(await panel.innerText(), /Backup completion: 1 hour ago \([^\n]+ UTC\)/);
        assert.equal(await panel.locator('form,button,input').count(), 0);
        const manual = panel.getByText('Check your site before sharing it', { exact: true });
        await manual.focus();
        assert.ok((await manual.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        assert.equal(await manual.evaluate(el => el.parentElement.open), true);
        const priority = panel.getByRole('region',{name:'Review first: Publish state'});
        assert.match(await priority.innerText(), /Recorded status: Failed.*This is not a live test/);
        assert.match(await priority.innerText(), /saved publication reports a failure/);
        assert.equal(await priority.evaluate(el => Boolean(el.compareDocumentPosition(document.querySelector('.site-health-status-guide')) & Node.DOCUMENT_POSITION_FOLLOWING)),true,'the next action precedes optional help');
        assert.equal(await priority.getByRole('link').getAttribute('href'), '/services/10#website');
        const jump = panel.getByRole('navigation', { name: 'Jump to a recorded check' });
        assert.deepEqual(await jump.getByRole('link').evaluateAll(links => links.map(link => link.getAttribute('aria-label'))), ['Domain and DNS: Stale','HTTPS: Pending','Publish state: Failed','Backup record and coverage: Healthy']);
        const jumpTo = jump.getByRole('link', { name: 'HTTPS: Pending' });
        await jumpTo.focus();
        assert.ok((await jumpTo.boundingBox()).height >= 44);
        await Promise.all([page.waitForURL('https://health.example.test/services/10#site-health-check-1'), page.keyboard.press('Enter')]);
        assert.equal(await page.locator('#site-health-check-1').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Tab');
        assert.equal(await page.locator('#site-health-check-1 + p ~ a').evaluate(el => el === document.activeElement), true);
        const backToChecks = panel.getByRole('link', {name: 'Back to recorded checks'});
        assert.equal(await backToChecks.count(), 4);
        await backToChecks.nth(1).press('Enter');
        await page.waitForURL(url => url.hash === '#site-health-check-index');
        assert.equal(await jump.evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Tab');
        assert.equal(await jump.getByRole('link').first().evaluate(el => el === document.activeElement), true);
        assert.equal(requests, 1, 'Jump links must not make a network request');
        const connection = panel.getByRole('link', { name: 'Review connection history', exact: true });
        assert.equal(await connection.getAttribute('href'), '/services/10/connection?history=1');
        for (let tabs = 0; tabs < 80 && !await connection.evaluate(el => el === document.activeElement); tabs++) await page.keyboard.press('Tab');
        assert.equal(await connection.evaluate(el => el === document.activeElement), true);
        assert.equal(await connection.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        assert.ok((await connection.boundingBox()).height >= 44);
        assert.equal(requests, 1, 'Inspecting the connection entry must not run a check or navigate');
        const links = panel.locator('a:not([href^="#site-health-check-"]):not(.health-dns-guide a):not([href^="/services/10/connection"])');
        assert.deepEqual(await links.evaluateAll(items => items.map(link => link.getAttribute('href'))),
            ['/services/10#website','/services/10#domains','/services/10#ssl','/services/10#website','/services/10#backups',
             '/services/10#connected-domain-2','/services/10#saved-certificate-1','/services/10#website',
             '/services/10?backup_reference=1#backup-record-1','/services/10#website']);
        for (let i = 0; i < 10; i++) {
            const link = links.nth(i);
            for (let tabs = 0; tabs < 80 && !await link.evaluate(el => el === document.activeElement); tabs++) await page.keyboard.press('Tab');
            assert.equal(await link.evaluate(el => el === document.activeElement), true);
            assert.equal(await link.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
            assert.ok((await link.boundingBox()).height >= 44);
            const href = await link.getAttribute('href');
            assert.equal(new URL(href, page.url()).pathname, '/services/10');
            assert.equal(await page.locator(href.slice(href.indexOf('#'))).count(), 1);
        }
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await links.nth(5).focus();
        await Promise.all([
            page.waitForURL('https://health.example.test/services/10#connected-domain-2'),
            page.keyboard.press('Enter'),
        ]);
        assert.ok(await page.locator('#connected-domain-2').isVisible());
        assert.equal(await page.locator('#connected-domain-2').evaluate(el => el === document.activeElement), true);
        await links.nth(6).focus();
        await Promise.all([
            page.waitForURL('https://health.example.test/services/10#saved-certificate-1'),
            page.keyboard.press('Enter'),
        ]);
        assert.ok(await page.locator('#saved-certificate-1').isVisible());
        assert.equal(await page.locator('#saved-certificate-1').evaluate(el => el === document.activeElement), true);
        assert.equal(requests, 1, 'Anchor links must not dispatch checks or writes');
        await page.goto('https://health.example.test/services/34');
        await openLaunchChecklist();
        const failedBackup = panel.locator('li').filter({ has: page.getByRole('heading', { name: 'Backup record and coverage' }) });
        assert.match(await failedBackup.innerText(), /Latest completion: 1 hour ago/);
        assert.doesNotMatch(await failedBackup.innerText(), /PRIVATE_BACKUP_FAILURE/);
        const exactBackup = failedBackup.getByRole('link', { name: 'Review backup #2', exact: true });
        const backupShare = panel.locator('.site-health-share-summary');
        await backupShare.getByText('Copy a launch summary', {exact:true}).press('Enter');
        const sharedBackupSummary = await backupShare.getByRole('textbox',{name:'Launch summary'}).inputValue();
        assert.match(sharedBackupSummary, /Review first: Backup record and coverage \(Failed\)/);
        assert.match(sharedBackupSummary, /Next step in SiteCritter: Review backups and coverage\./);
        assert.doesNotMatch(sharedBackupSummary, /#\d|backup_reference|PRIVATE_BACKUP_FAILURE|https?:|\/services\//);
        await exactBackup.focus();
        const beforeBackup = requests;
        await Promise.all([page.waitForURL('**/34?backup_reference=2#backup-record-2'), page.keyboard.press('Enter')]);
        const failureRecord = page.locator('#backup-record-2');
        await page.locator('#backup-record-2:focus').waitFor();
        assert.match(await failureRecord.innerText(), /Failed/);
        assert.equal(await page.locator('[id^="backup-record-"]').count(), 1, 'Exact lookup excludes the earlier copy and newly arrived records.');
        assert.equal(requests, beforeBackup + 1, 'The link makes only one GET to saved history.');

        await page.goto('https://health.example.test/services/34');
        await openLaunchChecklist();
        const olderCopy = failedBackup.getByRole('link', { name: 'Review earlier completed backup #1', exact: true });
        assert.match(await failedBackup.innerText(), /not proof that the backup can be restored/);
        await olderCopy.focus();
        assert.equal(await olderCopy.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        assert.ok((await olderCopy.boundingBox()).height >= 44);
        const beforeOlder = requests;
        await Promise.all([page.waitForURL('**/34?backup_reference=1#backup-record-1'), page.keyboard.press('Enter')]);
        await page.locator('#backup-record-1:focus').waitFor();
        assert.match(await page.locator('#backup-record-1').innerText(), /Completed/);
        assert.equal(await page.locator('[id^="backup-record-"]').count(), 1);
        assert.equal(requests, beforeOlder + 1, 'The earlier backup link makes only one GET to saved history.');

        await page.goto('https://health.example.test/services/39');
        await openLaunchChecklist();
        assert.match(await failedBackup.innerText(), /incomplete storage, website coverage or checksum details/);
        assert.match(await failedBackup.innerText(), /Backup completion: 2 hours ago/);
        assert.equal(await failedBackup.getByRole('link',{name:'Review backup #2',exact:true}).count(),1);
        const earlierVerifiedRecord=failedBackup.getByRole('link',{name:'Review earlier completed backup #1',exact:true});
        await earlierVerifiedRecord.focus();
        // The destination for an earlier copy must still allow an exact lookup with enlarged text.
        if (width === 320) {
            await page.locator('html').evaluate(el => el.style.fontSize = '200%');
            const inputs = page.locator('#lookup-backup-reference, #lookup-restore-reference');
            assert.equal(await inputs.count(), 2);
            assert.ok(await inputs.evaluateAll(items => items.every(input => {
                const box = input.getBoundingClientRect();
                return box.width > 0 && box.right <= innerWidth && box.height >= 44;
            })));
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await page.locator('html').evaluate(el => el.style.removeProperty('font-size'));
        }
        const beforeIncomplete = requests;
        await Promise.all([page.waitForURL('**/39?backup_reference=1#backup-record-1'),page.keyboard.press('Enter')]);
        await page.locator('#backup-record-1:focus').waitFor();
        assert.match(await page.locator('#backup-record-1').innerText(),/Completed/);
        assert.equal(await page.locator('[id^="backup-record-"]').count(),1);
        assert.equal(requests,beforeIncomplete+1,'Only one GET opens the earlier backup; no check or restore starts.');

        for (const [id, stale] of [[28, false], [29, true]]) {
            await page.goto('https://health.example.test/services/'+id);
            await openLaunchChecklist();
            const observation = panel.getByRole('region', {name:'Last saved connection check'});
            assert.equal(await observation.locator('time').getAttribute('datetime'), '2026-12-06T21:30:00Z');
            assert.equal(await observation.getByRole('link', {name:'Review saved check #'+(900+id)}).getAttribute('href'), '/services/'+id+'/connection?review_check='+(900+id));
            assert.deepEqual(await observation.locator('dt').allTextContents(), ['Public DNS','HTTPS connection','Verification file']);
            assert.deepEqual(await observation.locator('dd').allTextContents(), ['Passed','Unavailable','Not checked']);
            assert.match(await observation.innerText(), /saved observation, not a new test/);
            assert.equal(await observation.getByText(/over 15 minutes old/).count(), stale ? 1 : 0);
            assert.equal(await panel.getByRole('link', {name:'Check website connection'}).getAttribute('href'), '/services/'+id+'/connection');
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        }
        for (const id of [35,36]) {
            await page.goto('https://health.example.test/services/'+id);
            await openLaunchChecklist();
            const observation=panel.getByRole('region',{name:'Last saved connection check'});
            assert.equal(await observation.locator('time').last().getAttribute('datetime'),'2026-12-07T12:00:00Z');
            assert.match(await observation.innerText(),/does not confirm which certificate visitors get now/);
            assert.equal(await observation.getByText('Review HTTPS now.',{exact:true}).count(), id===35 ? 1 : 0);
            const nearExpiryShare = panel.locator('.site-health-share-summary');
            await nearExpiryShare.getByText('Copy a launch summary', {exact:true}).press('Enter');
            const nearExpirySummary = await nearExpiryShare.getByRole('textbox', {name:'Launch summary'}).inputValue();
            if(id===35) {
                assert.match(nearExpirySummary, /^Saved HTTPS check: The observed certificate was within a day of expiry when this checklist loaded[.] Run a fresh check before relying on it[.]$/m);
                assert.doesNotMatch(nearExpirySummary, /https?:\/\/|[.]example|review_check|#935|2026-12-07T/i);
                const check=observation.getByRole('link',{name:'Check website connection again'});
                await check.focus();
                assert.ok((await check.boundingBox()).height>=44);
                assert.equal(await check.getAttribute('href'),'/services/35/connection');
            } else {
                assert.match(await observation.innerText(),/over 15 minutes old/);
                assert.doesNotMatch(nearExpirySummary, /within a day of expiry/);
            }
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true);
        }

        await page.goto('https://health.example.test/services/40?evidence_fixture=expiry');
        await openLaunchChecklist();
        const pastVerification = panel.getByRole('region', {name:'Last saved connection check'});
        assert.match(await pastVerification.innerText(), /verification file for this check has expired/);
        assert.equal(await pastVerification.getByRole('link', {name:'Review saved check #940'}).getAttribute('href'), '/services/40/connection?review_check=940');
        assert.equal(await panel.getByRole('heading', {name:'Review first: Website connection'}).count(), 0);
        await page.goto('https://health.example.test/services/41?evidence_fixture=expiry');
        await openLaunchChecklist();
        const pastCertificate = panel.getByRole('region', {name:'Last saved connection check'});
        assert.deepEqual(await pastCertificate.locator('dd').allTextContents(), ['Passed','Passed then; observed certificate expired','Passed']);
        const sharedCertificate = panel.locator('.site-health-share-summary');
        await sharedCertificate.getByText('Copy a launch summary', {exact:true}).press('Enter');
        const certificateSummary = await sharedCertificate.getByRole('textbox', {name:'Launch summary'}).inputValue();
        assert.match(certificateSummary, /A previously observed certificate has expired[.] This saved check does not confirm the current certificate[.]/);
        assert.doesNotMatch(certificateSummary, /https?:\/\/|\.example|review_check|#941|2026-12-06T|verification file/i);
        const httpsPriority = panel.getByRole('region', {name:'Review first: HTTPS connection'});
        assert.match(await httpsPriority.innerText(), /Recheck to see what visitors get now/);
        assert.equal(await httpsPriority.getByRole('link', {name:'Check website connection again'}).getAttribute('href'), '/services/41/connection');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

        await page.goto('https://health.example.test/services/28#site-health');
        await panel.waitFor({state:'visible'});
        for (const [id, expectedPriority] of [[30, 'Website connection'], [31, null], [32, 'Publish state']]) {
            await page.goto('https://health.example.test/services/'+id);
            await openLaunchChecklist();
            const priorityHeading = panel.getByRole('heading', {name:/^Review first:/});
            if (expectedPriority === null) {
                assert.equal(await priorityHeading.count(),0,'An older failed observation is not a current priority');
            } else {
                assert.equal(await priorityHeading.innerText(), 'Review first: '+expectedPriority);
            }
            const connectionShare = panel.locator('.site-health-share-summary');
            await connectionShare.getByText('Copy a launch summary', {exact:true}).press('Enter');
            const savedSummary = await connectionShare.getByRole('textbox', {name:'Launch summary'}).inputValue();
            if (id === 30) {
                assert.match(savedSummary, /^Saved connection check needs review: Public DNS, Verification file[.]$/m);
                assert.doesNotMatch(savedSummary, /https?:\/\/|[.]example|review_check|#930/i);
                const region = panel.getByRole('region', {name:'Review first: Website connection'});
                assert.match(await region.innerText(), /Public DNS, Verification file/);
                assert.doesNotMatch(await region.innerText(), /HTTPS connection/);
                assert.equal(await region.getByRole('link', {name:'Review website connection'}).getAttribute('href'), '/services/30/connection?review_check=930');
                assert.match(await region.innerText(), /This is not a live test/);
            } else {
                assert.doesNotMatch(savedSummary, /^Saved connection check needs review:/m);
            }
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        }
        for (const [id, text] of [[40, /Only the website owner can open connection checks/], [41, /New connection checks are paused/]]) {
            await page.goto('https://health.example.test/services/'+id);
            await openLaunchChecklist();
            assert.match(await panel.innerText(), text);
            assert.equal(await panel.getByRole('link', {name:'Check website connection', exact:true}).count(),0);
            assert.equal(await panel.getByRole('region',{name:'Last saved connection check'}).count(),0);
            assert.equal(await panel.getByRole('heading',{name:'Review first: Website connection'}).count(),0);
            const privateSummary = panel.locator('.site-health-share-summary');
            await privateSummary.getByText('Copy a launch summary', {exact:true}).press('Enter');
            assert.doesNotMatch(await privateSummary.getByRole('textbox', {name:'Launch summary'}).inputValue(),
                /A previously observed certificate has expired/);
            const history = panel.getByRole('link',{name:'Review connection history',exact:true});
            if (id === 40) {
                assert.equal(await history.count(),0);
                assert.equal(await panel.locator('a[href^="/services/40/connection"]').count(),0);
            } else {
                assert.equal(await history.getAttribute('href'),'/services/41/connection?history=1');
                await history.focus();
                assert.ok(await history.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44));
            }
        }
        await page.goto('https://health.example.test/services/41?evidence_fixture=recorded-hold');
        await openLaunchChecklist();
        assert.match(await panel.innerText(), /New connection checks are paused/);
        assert.equal(await panel.getByRole('link', {name:'Check website connection', exact:true}).count(), 0);
        assert.equal(await panel.getByRole('region', {name:'Last saved connection check'}).count(), 0);
        const heldHistory = panel.getByRole('link', {name:'Review connection history', exact:true});
        assert.equal(await heldHistory.getAttribute('href'), '/services/41/connection?history=1');
        await heldHistory.focus();
        assert.ok(await heldHistory.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44));

        await page.goto('https://health.example.test/services/21');
        assert.equal(await preview.innerText(), 'Start with your website address');
        assert.equal(await preview.getAttribute('data-health-tone'), 'neutral');
        await openLaunchChecklist();
        const setupStep = panel.getByRole('region', {name:'Start with your website address'});
        const setupAction = setupStep.getByRole('link', {name:'Open domain setup'});
        assert.equal(await setupAction.getAttribute('href'), '/services/21#primary-domain');
        await page.keyboard.press('Tab');
        assert.ok(await setupAction.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44));
        assert.equal(await panel.locator('#health-summary-0').innerText(), 'No connected domain');
        assert.equal(await panel.locator('#health-summary-3').innerText(), 'No backup on record');
        assert.deepEqual(await panel.locator('li .badge').allTextContents(), ['Unknown', 'Unknown', 'Unknown', 'Unknown']);
        assert.equal(await panel.getByRole('heading',{name:/Review first/}).count(),0);
        assert.deepEqual(await panel.getByRole('navigation', { name: 'Jump to a recorded check' }).getByRole('link').evaluateAll(links => links.map(link => link.getAttribute('aria-label'))), ['Domain and DNS: Unknown','HTTPS: Unknown','Publish state: Unknown','Backup record and coverage: Unknown']);
        const unknownConnection = panel.getByRole('link', { name: 'Review connection history', exact: true });
        assert.equal(await unknownConnection.getAttribute('href'), '/services/21/connection?history=1');
        assert.ok((await unknownConnection.boundingBox()).height >= 44);
        for (const href of await panel.locator('a:not([href^="#site-health-check-"]):not(.health-dns-guide a):not([href^="/services/21/connection"])').evaluateAll(els => els.map(el => el.getAttribute('href')))) assert.ok(href.startsWith('/services/21#'));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        if (process.env.HEALTH_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.HEALTH_SCREENSHOT_DIR, `health-unknown-${width}.png`) });
        const connect = panel.getByRole('link', { name: 'Connect a domain', exact: true });
        assert.equal(await connect.getAttribute('href'), '/services/21#primary-domain');
        for (let tabs = 0; tabs < 80 && !await connect.evaluate(el => el === document.activeElement); tabs++) await page.keyboard.press('Tab');
        assert.ok(await connect.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44
            && getComputedStyle(el).outlineStyle === 'solid'));
        const beforeConnect = requests;
        await Promise.all([page.waitForURL('https://health.example.test/services/21#primary-domain'), page.keyboard.press('Enter')]);
        assert.equal(await page.locator('#primary-domain').evaluate(el => el === document.activeElement), true);
        await page.keyboard.press('Tab');
        assert.equal(await page.getByLabel('Domain name', { exact: true }).evaluate(el => el === document.activeElement), true);
        assert.equal(requests, beforeConnect, 'Setup link only moves focus; it does not submit or dispatch a provider action');
        await page.goto('https://health.example.test/services/23#site-health');
        assert.equal(await panel.isVisible(), true, 'A direct fragment opens the containing disclosure without JavaScript.');
        assert.equal(await panel.getByRole('heading', {name:/Review first/}).count(),0);
        assert.match(await panel.innerText(), /Set one primary domain before checking/);
        assert.equal(await panel.getByRole('link', {name:'Check website connection', exact:true}).count(), 0);
        assert.equal(await panel.getByRole('link', {name:'Review connection history'}).getAttribute('href'), '/services/23/connection?history=1');
        const customCoverage = panel.getByRole('region', {name:'Also check before launch: custom-site backups'});
        assert.equal(await customCoverage.count(), 1);
        const customShare = panel.getByText('Copy a launch summary', {exact: true});
        await customShare.press('Enter');
        const customSummary = await panel.getByRole('textbox', {name: 'Launch summary'}).inputValue();
        assert.match(customSummary, /Backup coverage: SiteCritter backups do not protect this custom website.*separate copy.*restore it before launch/);
        assert.doesNotMatch(customSummary, /https?:|\/services\/|#\d|PRIVATE_/);
        await customShare.press('Enter');
        assert.match(await customCoverage.innerText(), /do not protect this custom website.*separate copy.*restore it before launch/s);
        assert.equal(await customCoverage.evaluate(el => Boolean(el.compareDocumentPosition(document.querySelector('.site-health-status-guide')) & Node.DOCUMENT_POSITION_FOLLOWING)),true,'backup safety is visible before optional help');
        assert.equal(await customCoverage.getByRole('link', {name:'Review backups'}).getAttribute('href'), '/services/23#backups');
        if (process.env.HEALTH_SCREENSHOT_DIR) {
            await page.screenshot({path:resolve(process.env.HEALTH_SCREENSHOT_DIR, `health-first-custom-${width}.png`),fullPage:true});
        }
        assert.equal(await panel.getByRole('heading', { name: 'Publish state' }).count(), 0);
        const delivery = panel.locator('li').filter({ has: page.getByRole('heading', { name: /^Website delivery/ }) });
        assert.equal(await delivery.locator('.badge').innerText(), 'Unknown');
        const customBackup = panel.locator('li').filter({ has: page.getByRole('heading', { name: /^Backup record and coverage/ }) });
        assert.equal(await customBackup.locator('.badge').innerText(), 'Not covered');
        assert.match(await customBackup.innerText(), /do not protect this custom website.*separate copy and a way to restore it/);
        assert.equal(await customBackup.getByRole('link', { name: 'Review backups' }).getAttribute('href'), '/services/23#backups');
        assert.match(await delivery.innerText(), /managed outside Builder.*has not verified public delivery.*do not need to publish in Builder/);
        const hostingSetup = delivery.getByRole('link', { name: 'Review hosting setup', exact: true });
        for (let tabs = 0; tabs < 80 && !await hostingSetup.evaluate(el => el === document.activeElement); tabs++) await page.keyboard.press('Tab');
        assert.ok(await hostingSetup.evaluate(el => el === document.activeElement && el.getBoundingClientRect().height >= 44
            && getComputedStyle(el).outlineStyle === 'solid'));
        const beforeSetup = requests;
        await Promise.all([page.waitForURL('https://health.example.test/services/23#website'), page.keyboard.press('Enter')]);
        assert.equal(await page.locator('#website').evaluate(el => el === document.activeElement), true);
        assert.equal(await page.getByRole('link', {name:'Open builder', exact:true}).count(), 0);
        assert.equal(requests, beforeSetup);
        await page.goto('https://health.example.test/services/24#site-health');
        const matchedDns = panel.locator('li').filter({ has: page.getByRole('heading', { name: /Domain and DNS/ }) });
        assert.match(await matchedDns.innerText(), /returned the expected nameservers.*did not verify your registrar settings or check every nameserver directly/);
        assert.match(await matchedDns.innerText(), /Last verification: Not verified here/);
        const renewal = panel.getByRole('region', { name: 'Review first: HTTPS' });
        const next = renewal.getByRole('link', { name: 'Review certificate renewal' });
        assert.match(await renewal.innerText(), /does not verify the certificate currently served to visitors/);
        assert.equal(await next.getAttribute('href'), '/services/24#saved-certificate-1');
        await next.focus();
        const beforeRenewal = requests;
        await Promise.all([page.waitForURL('**/24#saved-certificate-1'), page.keyboard.press('Enter')]);
        assert.equal(await page.locator('#saved-certificate-1').evaluate(el => el === document.activeElement), true);
        assert.equal(requests, beforeRenewal);
        await page.goto('https://health.example.test/services/33#site-health');
        assert.equal(await panel.getByRole('region', {name:'Review first: HTTPS'}).count(),0);
        assert.equal(await panel.getByRole('region', {name:'Review first: Domain and DNS'}).count(),1);
        const managed=panel.locator('li').filter({has:page.getByRole('heading',{name:/^HTTPS/})});
        assert.equal(await managed.locator('.badge').innerText(),'Recorded');
        assert.match(await managed.innerText(),/automatic renewal window has not opened yet/);
        const certificate=managed.getByRole('link',{name:'View saved certificate'});
        assert.equal(await certificate.getAttribute('href'),'/services/33#saved-certificate-1');
        await certificate.focus();
        await Promise.all([page.waitForURL('**/33#saved-certificate-1'),page.keyboard.press('Enter')]);
        await page.locator('#saved-certificate-1:focus').waitFor();
        await page.goto('https://health.example.test/services/33?evidence_fixture=renewal_domain_pending#site-health');
        const pendingDomainHttps = panel.locator('li').filter({ has: page.getByRole('heading', { name: /^HTTPS/ }) });
        assert.equal(await pendingDomainHttps.locator('.badge').innerText(), 'Expiring soon');
        assert.match(await pendingDomainHttps.innerText(), /Review the primary domain setup before relying on automatic renewal/);
        assert.doesNotMatch(await pendingDomainHttps.innerText(), /automatic renewal window/);
        assert.equal(await pendingDomainHttps.getByRole('link', { name: 'Review certificate renewal' }).getAttribute('href'),
            '/services/33#saved-certificate-1');
        await page.goto('https://health.example.test/services/33?evidence_fixture=renewal_hold#site-health');
        const heldHttps = panel.locator('li').filter({ has: page.getByRole('heading', { name: /^HTTPS/ }) });
        assert.equal(await heldHttps.locator('.badge').innerText(), 'Expiring soon');
        assert.match(await heldHttps.innerText(), /Website delivery is on hold/);
        assert.doesNotMatch(await heldHttps.innerText(), /automatic renewal window|PRIVATE_RENEWAL_HOLD/);
        const heldRenewal = heldHttps.getByRole('link', { name: 'Review certificate renewal' });
        assert.equal(await heldRenewal.getAttribute('href'), '/services/33#saved-certificate-1');
        await heldRenewal.focus();
        await Promise.all([page.waitForURL('**/33#saved-certificate-1'), page.keyboard.press('Enter')]);
        await page.locator('#saved-certificate-1:focus').waitFor();
        {
            const addressCases = width === 390 ? [[24, true], [25, false], [26, false], [27, false], [37, false], [38, false]] : [[37, false], [38, false]];
            for (const [id, hasMatchingCertificate] of addressCases) {
                await page.goto('https://health.example.test/services/' + id + '#site-health');
                assert.equal(await panel.getByRole('heading', { name: /Publish state/ }).count(), 0);
                assert.match(await delivery.innerText(), /No Builder publication is on record.*has not verified public delivery/);
                assert.equal(await delivery.locator('.badge').innerText(), 'Unknown');
                await panel.getByText('Check your site before sharing it', { exact: true }).press('Enter');
                const address = panel.getByRole('link', { name: 'open in a new tab', exact: true });
                if (hasMatchingCertificate) {
                    assert.equal(await address.getAttribute('href'), 'https://custom.example.test/');
                    assert.equal(await address.getAttribute('rel'), 'noopener noreferrer');
                    assert.ok(await panel.getByText('Opening this address does not run a SiteCritter check.', { exact: false }).isVisible());
                } else {
                    assert.equal(await address.count(), 0);
                    assert.ok(await panel.getByText(/No saved HTTPS address is available/).isVisible());
                }
                if (id === 37 || id === 38) {
                    const https = panel.locator('li').filter({has: page.getByRole('heading', {name:/^HTTPS/})});
                    assert.match(await https.innerText(), /The saved certificate does not match the current primary domain/);
                    assert.equal(await https.locator('.badge').innerText(), 'Unknown');
                    assert.doesNotMatch(await https.innerText(), /Certificate issued:|former.example.test|PRIVATE_STALE_CERTIFICATE_DETAIL/);
                    assert.equal(await panel.getByRole('region', {name:'Review first: HTTPS'}).count(), 0);
                    assert.equal(await https.getByRole('link', {name:'Review SSL details'}).getAttribute('href'), '/services/' + id + '#ssl');
                    const review = panel.getByRole('link', { name: 'Review this site’s HTTPS details' });
                    assert.equal(await review.getAttribute('href'), '/services/' + id + '#ssl');
                    const navigation = page.waitForURL('**/' + id + '#ssl');
                    await review.press('Enter');
                    await navigation;
                    const saved = page.locator('#saved-certificate-1');
                    const label = id === 37 ? 'Different hostname' : 'Hostname unavailable';
                    assert.ok(await saved.getByText(label, {exact:true}).isVisible());
                    assert.match(await saved.innerText(), /not evidence for the current domain/);
                    assert.doesNotMatch(await saved.innerText(), /Recorded active|Expired on record|PRIVATE_STALE_CERTIFICATE_DETAIL/);
                    const domain = saved.getByRole('link', {name:'Review current domain',exact:true});
                    assert.equal(await domain.getAttribute('href'), '/services/' + id + '#connected-domain-2');
                    assert.equal(await saved.getByRole('link', {name:/Review DNS for/}).count(), 0);
                }
                if (id === 26 || id === 27) {
                    const summary = page.locator('.site-service-guidance summary').filter({ hasText: 'HTTPS and certificates' });
                    const expected = id === 26 ? 'Simulation only' : 'Issuer unverified';
                    assert.match(await summary.innerText(), new RegExp(expected));
                    await summary.press('Enter');
                    const details = page.locator('#ssl');
                    assert.ok(await details.getByText(expected, { exact: true }).isVisible());
                    assert.match(await details.innerText(), /Contact SiteCritter support with this domain/);
                    assert.match(await details.innerText(), /does not establish real issuance or verify live HTTPS/);
                    assert.equal(await details.getByRole('button', { name: 'Request for primary domain' }).count(), 0);
                }
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            }
        }
        // The same saved states remain readable in dark mode, including keyboard focus.
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.goto('https://health.example.test/services/10');
        await openLaunchChecklist();
        await captureChecklist('dark');
        const dark = await panel.evaluate(root => {
            const parse = color => color.match(/[\d.]+/g).map(Number);
            const luminance = color => parse(color).slice(0, 3).map(c => {
                const s = c / 255;
                return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
            }).reduce((sum, c, i) => sum + c * [0.2126, 0.7152, 0.0722][i], 0);
            const contrast = (a, b) => {
                const x = luminance(a), y = luminance(b);
                return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
            };
            const surface = getComputedStyle(root).backgroundColor;
            const heading = getComputedStyle(root.querySelector('h2'));
            const action = root.querySelector('.health-next');
            action.focus();
            const link = getComputedStyle(action);
            const badge = getComputedStyle(root.querySelector('.badge'));
            const priority = getComputedStyle(root.querySelector('.site-health-priority'));
            const shortcut = root.querySelector('.health-check-index a');
            const tile = getComputedStyle(shortcut);
            const statuses = [...root.querySelectorAll('[data-health-tone]')].map(el => {
                const style = getComputedStyle(el);
                return contrast(style.color, style.backgroundColor);
            });
            return { surface, heading: contrast(heading.color, surface), link: contrast(link.color, surface),
                priority: contrast(priority.color, priority.backgroundColor), statuses,
                priorityAction: contrast(link.color, priority.backgroundColor),
                shortcut: contrast(getComputedStyle(shortcut.querySelector('span')).color, tile.backgroundColor),
                icon: contrast(tile.color, tile.backgroundColor),
                badge: contrast(badge.color, badge.backgroundColor), focus: contrast(link.outlineColor, surface),
                outline: link.outlineStyle };
        });
        assert.equal(dark.surface, 'rgb(36, 34, 39)');
        assert.ok(dark.priority >= 4.5 && dark.statuses.length === 8 && dark.statuses.every(ratio => ratio >= 4.5), JSON.stringify(dark));
        assert.ok(dark.priorityAction >= 4.5 && dark.shortcut >= 4.5 && dark.icon >= 3, JSON.stringify(dark));
        assert.ok(dark.heading >= 4.5 && dark.link >= 4.5 && dark.badge >= 4.5, JSON.stringify(dark));
        assert.ok(dark.focus >= 3 && dark.outline === 'solid', JSON.stringify(dark));
        await guideControl.press('Enter');
        assert.equal(await guideAction.isVisible(), true);
        assert.equal(await guideAction.evaluate(el => getComputedStyle(el).color), 'rgb(255, 155, 168)');
        if (process.env.HEALTH_SCREENSHOT_DIR) await page.screenshot({ path: resolve(process.env.HEALTH_SCREENSHOT_DIR, `dns-guide-dark-${width}.jpg`), quality: 60 });
        await guideControl.press('Enter');
        assert.equal(await essential.isVisible(), true);
        await page.goto('https://health.example.test/services/22');
        await openLaunchChecklist();
        const publication = panel.locator('li').filter({ has: page.getByRole('heading', { name: /Publish state/ }) });
        assert.equal(await publication.locator('.badge').innerText(), 'Withdrawn');
        assert.match(await publication.innerText(), /Last verification: Not verified here/);
        assert.match(await publication.innerText(), /Withdrawal recorded: [^\n]+ UTC/);
        assert.match(await publication.innerText(), /Withdrawal recorded: 30 minutes ago \([^\n]+ UTC\)/);
        const reviewWebsite = publication.getByRole('link', {name: 'Review website details', exact: true});
        assert.equal(await reviewWebsite.getAttribute('href'), '/services/22#website');
        const hosting = page.locator('#website');
        await Promise.all([page.waitForURL('https://health.example.test/services/22#website'), reviewWebsite.press('Enter')]);
        assert.match(await hosting.innerText(), /enrolled in Builder, but Builder editing isn’t available on this plan/);
        assert.doesNotMatch(await hosting.innerText(), /not enrolled|hosts your custom website/i);
        assert.equal(await hosting.getByRole('link', { name: 'Review the saved publication status' }).getAttribute('href'), '#site-health');
        assert.equal(await page.getByRole('button', { name: 'Enable website builder', exact: true }).count(), 0);
        assert.equal(await page.getByRole('link', { name: 'Open builder', exact: true }).count(), 0);
    });
}

test('Saved service activity filters, pages and clears with native browser controls', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    const page = await browser.newPage({ viewport: { width: 390, height: 900 }, javaScriptEnabled: false });
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        assert.equal(url.origin, 'https://health.example.test');
        assert.equal(url.pathname, '/services/10');
        assert.equal(route.request().method(), 'GET');
        const result = spawnSync(process.env.PHP_BINARY || 'php',
            [fileURLToPath(new URL('./service-activity-backup-history-fixture.php', import.meta.url)), url.search.slice(1)], { encoding: 'utf8' });
        assert.equal(result.status, 0, result.stderr);
        await route.fulfill({ contentType: 'text/html', body: result.stdout.replace('</head>', `<style>${css}</style></head>`) });
    });
    await page.goto('https://health.example.test/services/10#service-activity');
    assert.equal(await page.getByRole('article').count(), 15);
    await page.getByLabel('Type of update').selectOption('backup');
    await Promise.all([page.waitForURL(/activity_category=backup#service-activity$/), page.getByRole('button', { name: 'Filter activity' }).press('Enter')]);
    assert.equal(await page.getByLabel('Type of update').inputValue(), 'backup');
    assert.equal(await page.getByText('Nameserver check').count(), 0);
    await Promise.all([page.waitForURL(/activity_category=backup&activity_page=2#service-activity$/), page.getByRole('link', { name: 'Older updates' }).press('Enter')]);
    assert.equal(await page.getByRole('article').count(), 3);
    assert.ok(await page.getByText('Backup #1 completed.', { exact: true }).isVisible());
    assert.ok(await page.getByText('A service backup completed. Review the saved backup records.', { exact: true }).isVisible());
    assert.equal((await page.content()).includes('SYNTHETIC_BACKUP_PATH'),false);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    await Promise.all([page.waitForURL('https://health.example.test/services/10#service-activity'), page.getByRole('link', { name: 'Show all activity' }).press('Enter')]);
    assert.ok(await page.getByText('Nameserver check').isVisible());
    const receipt = page.getByText('Initial payment received. Service period awaits verified availability.', {exact:true});
    await page.getByLabel('Type of update').selectOption('billing');
    await Promise.all([page.waitForURL(/activity_category=billing#service-activity$/), page.getByRole('button', {name:'Filter activity'}).press('Enter')]);
    assert.equal(await page.getByRole('article').count(),1);
    assert.equal(await receipt.isVisible(),true);
    assert.equal(await page.getByText('Other saved hosting update',{exact:true}).count(),0);
    await page.getByLabel('Type of update').selectOption('other');
    await Promise.all([page.waitForURL(/activity_category=other#service-activity$/), page.getByRole('button', {name:'Filter activity'}).press('Enter')]);
    assert.equal(await page.getByRole('article').count(),1);
    assert.equal(await receipt.count(),0);
    assert.equal(await page.getByText('Other saved hosting update',{exact:true}).isVisible(),true);
});

for (const [width,theme] of [[320,'dark'],[1440,'light']]) {
    test('Saved service activity groups recorded UTC days without reordering at '+width+'px', async t=>{
        const browser=await chromium.launch({executablePath:process.env.CHROMIUM_BIN||'/usr/bin/chromium'});
        t.after(()=>browser.close());
        const page=await browser.newPage({viewport:{width,height:950},colorScheme:theme,javaScriptEnabled:false});
        await page.route('**/*',route=>{
            const url=new URL(route.request().url());
            assert.equal(url.origin,'https://health.example.test');
            assert.equal(url.pathname,'/services/10');
            assert.equal(route.request().method(),'GET');
            const result=spawnSync(process.env.PHP_BINARY||'php',[fileURLToPath(new URL('./service-activity-backup-history-fixture.php',import.meta.url)),url.search.slice(1)],{encoding:'utf8'});
            assert.equal(result.status,0,result.stderr);
            const html=result.stdout.replace('<html lang="en">','<html lang="en" data-bs-theme="'+theme+'">')
                .replace('</head>','<style>'+css+'</style></head>');
            return route.fulfill({contentType:'text/html',body:html});
        });
        await page.goto('https://health.example.test/services/10?timeline_fixture=1#service-activity');
        const timeline=page.getByRole('list',{name:'Recorded activity timeline',exact:true});
        const headings=timeline.getByRole('heading',{level:3});
        assert.deepEqual(await headings.allInnerTexts(),['Dec 7, 2026 · UTC','Dec 6, 2026 · UTC','Recorded date unavailable','Dec 6, 2026 · UTC']);
        const cards=timeline.getByRole('article');
        assert.equal(await cards.count(),5);
        assert.match(await cards.nth(0).innerText(),/Recorded after midnight/);
        assert.match(await cards.nth(1).innerText(),/Recorded with local offset/);
        assert.match(await cards.nth(2).innerText(),/Backup #17 completed/);
        assert.match(await cards.nth(3).innerText(),/Saved without a usable date[\s\S]*Recorded time unavailable/);
        assert.equal(await cards.nth(3).locator('time').count(),0);
        assert.equal(await cards.nth(1).locator('time').getAttribute('datetime'),'2026-12-07T00:25:00Z');
        assert.doesNotMatch(await timeline.innerText(),/2099-12-06|Synthetic private provider detail/);
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    });
}

for (const width of [320, 1280]) {
    test(`Publication warning opens and focuses this site's Builder pages at ${width}px`, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 900 }, javaScriptEnabled: false });
        const documents = [];
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, 'https://health.example.test');
            assert.equal(route.request().method(), 'GET');
            if (url.pathname.startsWith('/assets/')) return route.abort();
            assert.ok(['/services/10', '/services/10/builder'].includes(url.pathname));
            documents.push(url.pathname);
            const fixture = url.pathname.endsWith('/builder') ? 'builder' : 'launch';
            const result = spawnSync(process.env.PHP_BINARY || 'php',
                [fileURLToPath(new URL('./site-health-fixture.php', import.meta.url)), '10', '', fixture], { encoding: 'utf8' });
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            return route.fulfill({ contentType: 'text/html', body: result.stdout.replace('</body>', `<style>${css}\n${appCss}\n${panelCss}</style></body>`) });
        });
        await page.goto('https://health.example.test/services/10');
        await page.locator('.site-service-guidance summary').filter({ hasText: 'Review the launch checklist' }).press('Enter');
        const reviewPages = page.getByRole('region', { name: 'Review first: Publish state' })
            .getByRole('link', { name: 'Review pages in Builder', exact: true });
        assert.equal(await reviewPages.getAttribute('href'), '/services/10/builder#builder-pages');
        assert.ok((await reviewPages.boundingBox()).height >= 44);
        await Promise.all([page.waitForURL('https://health.example.test/services/10/builder#builder-pages'), reviewPages.press('Enter')]);
        const pages = page.getByRole('region', { name: 'Pages', exact: true });
        assert.equal(await pages.evaluate(el => el === document.activeElement), true);
        assert.equal(await pages.getByRole('link', { name: 'Create your first page', exact: true }).getAttribute('href'), '/services/10/builder/pages/create#design');
        assert.deepEqual(documents, ['/services/10', '/services/10/builder']);
    });
}

for (const width of [320, 1280]) {
    test(`custom-site operations opens the authorized connection screen by keyboard at ${width}px`, async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 840 }, javaScriptEnabled: false });
        const origin = 'https://health.example.test';
        const trail = [];
        let activeFixture = 'owner';
        await page.route('**/*', async route => {
            const request = route.request();
            const url = new URL(request.url());
            assert.equal(url.origin, origin);
            assert.equal(request.method(), 'GET');
            if (/^\/assets\/scenes\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) {
                return route.fulfill({ contentType: 'image/webp', body: readFileSync(new URL('../../public' + url.pathname, import.meta.url)) });
            }
            trail.push(url.pathname);
            if (url.pathname === '/services/51/connection') {
                return route.fulfill({ contentType: 'text/html', body: '<main><h1>Website connection</h1></main>' });
            }
            assert.equal(url.pathname, '/services/51');
            const mode = url.searchParams.get('fixture') ?? activeFixture;
            const fixture = fileURLToPath(new URL('./custom-website-operations-fixture.php', import.meta.url));
            const php = spawnSync(process.env.PHP_BINARY || 'php', [fixture, mode], { encoding: 'utf8' });
            assert.equal(php.status, 0, php.stderr);
            assert.equal(php.stderr, '');
            return route.fulfill({ contentType:'text/html', body:`<!doctype html><html><meta name="viewport" content="width=device-width,initial-scale=1"><style>${css}${appCss}${panelCss}</style><main>${php.stdout}</main></html>` });
        });
        await page.goto(origin+'/services/51');
        const website = page.locator('#website');
        const link = website.getByRole('link', {name:'Check public website access',exact:true});
        const enrollment = website.getByText('Optional: use Builder for an empty website', {exact:true});
        const activateBuilder = website.getByRole('button', {name:'Enable website builder'});
        assert.equal(await enrollment.isVisible(), true);
        assert.equal(await activateBuilder.count(), 0, 'Builder enrollment is collapsed by default.');
        await enrollment.press('Enter');
        assert.equal(await activateBuilder.isVisible(), true);
        assert.equal(await website.locator('form[action="/services/51/enroll-builder"] input[type="checkbox"][required]').count(), 1);
        await enrollment.press('Enter');
        assert.equal(await activateBuilder.count(), 0);
        assert.equal(await link.getAttribute('href'),'/services/51/connection');
        assert.ok((await link.boundingBox()).height >= 44);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        assert.deepEqual(trail, ['/services/51']);
        await link.focus();
        await Promise.all([page.waitForURL(origin+'/services/51/connection'),page.keyboard.press('Enter')]);
        assert.equal(await page.getByRole('heading',{name:'Website connection'}).count(),1);
        assert.deepEqual(trail, ['/services/51','/services/51/connection']);
        for (const mode of ['restricted','held','missing']) {
            await page.goto(origin + '/services/51?fixture=' + mode);
            assert.equal(await link.count(),0);
            assert.equal(await website.getByRole('link',{name:'Review backup coverage'}).count(),1);
            if (mode === 'held') assert.equal(await enrollment.count(),0);
        }
        for (const mode of ['no-primary','ambiguous-primary']) {
            activeFixture = mode;
            await page.goto(origin + '/services/51?fixture=' + mode);
            const review = website.getByRole('link',{name:'Review connected domains',exact:true});
            assert.equal(await review.getAttribute('href'), '/services/51#domains');
            assert.ok((await review.boundingBox()).height >= 44);
            assert.equal(await website.getByRole('link',{name:'Connect your domain',exact:true}).count(), 0);
            assert.equal(await link.count(),0);
            await Promise.all([page.waitForURL(origin + '/services/51#domains'),review.press('Enter')]);
            const domains=page.locator('#domains');
            assert.equal(await domains.evaluate(el=>document.activeElement===el),true);
            const warning=domains.getByRole('region',{name:'Review the primary domain'});
            assert.equal(await warning.isVisible(),true);
            assert.match(await warning.textContent(),mode === 'no-primary' ? /none is marked primary/ : /More than one connected domain/);
            assert.match(await warning.textContent(), /service #51/);
            assert.equal(await page.locator('#ssl form[action$="/ssl/request"]').count(),0);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true);
        }
        for (const [mode, label, anchor] of [
            ['missing','Set up a domain for HTTPS','primary-domain'],
            ['no-primary','Review the primary domain for HTTPS','domains'],
            ['ambiguous-primary','Review the primary domain for HTTPS','domains'],
        ]) {
            activeFixture = mode;
            await page.goto(origin + '/services/51?fixture=' + mode);
            await page.locator('.site-service-guidance summary').filter({hasText:'Review the launch checklist'}).press('Enter');
            const panel = page.locator('#site-health');
            const https = panel.locator('li').filter({has:page.getByRole('heading',{name:/^HTTPS/})});
            assert.match(await https.innerText(), /does not mean HTTPS is down/);
            assert.equal(await https.getByRole('link',{name:'Review SSL details',exact:true}).count(),0);
            const next = https.getByRole('link',{name:label,exact:true});
            assert.equal(await next.getAttribute('href'), '/services/51#' + anchor);
            assert.ok((await next.boundingBox()).height >= 44);
            await Promise.all([page.waitForURL(origin + '/services/51#' + anchor),next.press('Enter')]);
            assert.equal(await page.locator('#' + anchor).evaluate(el=>document.activeElement===el),true);
            assert.equal(await page.locator('#ssl form[action$="/ssl/request"]').count(),0);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true);
        }
        await page.goto(origin + '/services/51?fixture=hosting-only');
        assert.equal(await link.isVisible(), true);
        assert.equal(await enrollment.count(), 0);
        await page.goto(origin + '/services/51?fixture=preparing');
        assert.equal(await link.count(), 0);
        assert.equal(await enrollment.count(), 0);
        assert.equal(await website.getByRole('heading',{name:'Your website is not public yet'}).isVisible(), true);
        await page.goto(origin + '/services/51?fixture=builder');
        assert.equal(await link.count(), 0);
        assert.equal(await enrollment.count(), 0);
        assert.equal(await website.getByRole('link',{name:'Manage pages and publish settings'}).isVisible(), true);
    });
}

test('prepared custom hosting stays private without a Builder step at 390px', async t => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
    t.after(() => browser.close());
    const page = await browser.newPage({ viewport:{width:390,height:900}, javaScriptEnabled:false });
    let requests = 0;
    await page.route('**/*', async route => {
        const url = new URL(route.request().url());
        assert.equal(url.origin,'https://health.example.test');
        assert.equal(route.request().method(),'GET');
        if (/^\/assets\/scenes\/sitecritter-workshop-red-v2-(?:512|1024|1536)\.webp$/.test(url.pathname)) {
            return route.fulfill({contentType:'image/webp',body:readFileSync(new URL('../../public'+url.pathname,import.meta.url))});
        }
        assert.equal(url.pathname,'/services/902');
        requests++;
        const result = spawnSync(process.env.PHP_BINARY || 'php', [
            fileURLToPath(new URL('./site-health-fixture.php',import.meta.url)), '902',
        ], {encoding:'utf8'});
        assert.equal(result.status,0,result.stderr);
        assert.equal(result.stderr,'');
        const html = result.stdout.replace('</body>', `<style>${css}\n${appCss}\n${panelCss}</style></body>`);
        await route.fulfill({contentType:'text/html',body:html});
    });
    await page.goto('https://health.example.test/services/902#site-health');
    const panel = page.getByRole('region',{name:'Launch checklist',exact:true});
    const prepared = panel.locator('li').filter({has:page.getByRole('heading',{name:/^Website delivery/})});
    assert.equal(await prepared.locator('.badge').innerText(),'Pending');
    assert.match(await prepared.innerText(),/not public yet.*do not need to publish in Builder/);
    assert.equal(await panel.getByRole('heading',{name:/Publish state/}).count(),0);
    assert.equal(await panel.getByRole('link',{name:'Open website',exact:true}).count(),0);
    const noCoverage = panel.locator('li').filter({has:page.getByRole('heading',{name:/^Backup record and coverage/})});
    assert.equal(await noCoverage.locator('.badge').innerText(),'Not covered');
    const coverageNotice = panel.getByRole('region',{name:'Also check before launch: custom-site backups'});
    assert.match(await coverageNotice.innerText(),/do not protect this custom website.*separate copy.*restore it before launch/s);
    assert.equal(await coverageNotice.getByRole('link',{name:'Review backups'}).getAttribute('href'),'/services/902#backups');
    const next = prepared.getByRole('link',{name:'Review hosting setup',exact:true});
    await next.focus();
    const before = requests;
    await Promise.all([page.waitForURL('**/902#website'),page.keyboard.press('Enter')]);
    assert.equal(await page.locator('#website').evaluate(el=>el===document.activeElement),true);
    assert.equal(requests,before);
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),true);
});

for (const width of [390, 1280]) {
    test('Launch links directly to the exact prior backup restore at ' + width + 'px', async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 900 }, javaScriptEnabled: false });
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, 'https://health.example.test');
            assert.equal(route.request().method(), 'GET');
            if (url.pathname.startsWith('/assets/')) return route.abort();
            assert.equal(url.pathname, '/services/39');
            const result = spawnSync(process.env.PHP_BINARY || 'php', [
                fileURLToPath(new URL('./site-health-fixture.php', import.meta.url)), '39', '', '',
                url.searchParams.get('restore_reference') || '',
            ], { encoding: 'utf8' });
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            await route.fulfill({ contentType: 'text/html', body: result.stdout.replace('</body>', '<style>' + css + '\n' + appCss + '\n' + panelCss + '</style></body>') });
        });
        await page.goto('https://health.example.test/services/39');
        const panel = page.locator('#site-health');
        await page.locator('.site-service-guidance summary').filter({ hasText: 'Review the launch checklist' }).press('Enter');
        const backup = panel.locator('li').filter({has: page.getByRole('heading', {name: /Backup record and coverage/})});
        assert.match(await backup.innerText(), /The latest restore request for backup #1 failed.*does not verify recovery/);
        assert.doesNotMatch(await backup.innerText(), /PRIVATE_RESTORE_FIXTURE|restore request #74/);
        const link = backup.getByRole('link', {name:'Review restore request #73'});
        assert.ok((await link.boundingBox()).height >= 44);
        await link.focus();
        await Promise.all([
            page.waitForURL('https://health.example.test/services/39?restore_reference=73#restore-request-73'),
            page.keyboard.press('Enter'),
        ]);
        const match = page.locator('#restore-request-73');
        assert.equal(await match.isVisible(), true);
        assert.match(await match.innerText(), /Failed/);
        assert.match(await page.getByRole('status').filter({hasText:'Showing restore request #73 on backup #1'}).innerText(), /#73 on backup #1/);
    });
}

for (const width of [390, 1280]) {
    test('Incomplete certificate dates do not count as HTTPS evidence at ' + width + 'px', async t => {
        const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/chromium' });
        t.after(() => browser.close());
        const page = await browser.newPage({ viewport: { width, height: 900 }, javaScriptEnabled: false });
        const scenarios = ['cert-missing-issued', 'cert-future-issued', 'cert-inverted-dates'];
        let scenario;
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            assert.equal(url.origin, 'https://health.example.test');
            assert.equal(route.request().method(), 'GET');
            if (url.pathname.startsWith('/assets/')) { return route.abort(); }
            assert.equal(url.pathname, '/services/24');
            assert.ok(scenarios.includes(scenario));
            const result = spawnSync(process.env.PHP_BINARY || 'php',
                [fileURLToPath(new URL('./site-health-fixture.php', import.meta.url)), '24', '', scenario],
                {encoding: 'utf8'});
            assert.equal(result.status, 0, result.stderr);
            assert.equal(result.stderr, '');
            await route.fulfill({ contentType:'text/html',
                body:result.stdout.replace('</body>', '<style>' + css + '\n' + appCss + '\n' + panelCss + '</style></body>') });
        });
        for (scenario of scenarios) {
            await page.goto('https://health.example.test/services/24?fixture=' + scenario + '#site-health');
            const panel = page.locator('#site-health');
            const https = panel.locator('li').filter({has: page.getByRole('heading', {name:/^HTTPS/})});
            assert.equal(await https.locator('.badge').innerText(), 'Unknown');
            assert.match(await https.innerText(), /saved certificate dates need review/);
            assert.doesNotMatch(await https.innerText(), /Certificate issued:|has expired/);
            await panel.getByText('Check your site before sharing it', {exact:true}).press('Enter');
            assert.equal(await panel.getByRole('link', {name:'open in a new tab',exact:true}).count(),0);
            const review = https.getByRole('link', {name:'Review SSL details'});
            assert.equal(await review.getAttribute('href'), '/services/24#saved-certificate-1');
            const navigation = page.waitForURL('**/24#saved-certificate-1');
            await review.press('Enter');
            await navigation;
            const exactCertificate = page.locator('#saved-certificate-1');
            assert.ok(await exactCertificate.getByText('Dates need review',{exact:true}).isVisible());
            assert.doesNotMatch(await exactCertificate.innerText(), /Recorded active|Expired on record|Issued:/);
        }
    });
}
