import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath, pathToFileURL } from 'node:url';

const { chromium } = await import(process.env.PLAYWRIGHT_MODULE
    ? pathToFileURL(resolve(process.env.PLAYWRIGHT_MODULE)).href : 'playwright-core');

test('phone keyboard can jump to a saved forwarder without JavaScript', async () => {
    const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
    const fixture = fileURLToPath(new URL('./forwarder-directory-fixture.php', import.meta.url));
    const html = execFileSync(process.env.PHP_BINARY || 'php', [fixture], { encoding: 'utf8' });
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' });
    try {
        const page = await browser.newPage({ viewport: { width: 320, height: 640 }, javaScriptEnabled: false });
        const url = 'https://platform.example.test/forwarders';
        await page.route(url, route => route.fulfill({ contentType: 'text/html', body: html.replace('<main', '<style>' + css + '</style><main') }));
        await page.goto(url);
        await page.keyboard.press('Tab');
        assert.equal(await page.locator(':focus').innerText(), 'Jump to a forwarder');
        await page.keyboard.press('Enter');
        await page.keyboard.press('Tab');
        await page.keyboard.press('Tab');
        await page.keyboard.press('Enter');
        await page.waitForURL(url + '#forwarder-address-8');
        assert.equal(await page.locator(':focus').getAttribute('id'), 'forwarder-address-8');
        assert.match(await page.locator(':focus').innerText(), /Saved destination: staff@example.test/);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    } finally {
        await browser.close();
    }
});

test('phone keyboard submits an explicit pause or resume from its saved forwarder', async () => {
    const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
    const fixture = fileURLToPath(new URL('./forwarder-directory-fixture.php', import.meta.url));
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' });
    let state = 'active';
    const seen = [];
    try {
        const page = await browser.newPage({ viewport: { width: 320, height: 640 }, javaScriptEnabled: false });
        const origin = 'https://platform.example.test';
        await page.route(origin + '/**', route => {
            const request = route.request();
            if (request.method() === 'POST') {
                assert.equal(new URL(request.url()).pathname,'/services/10/forwarders/7/status');
                const body = new URLSearchParams(request.postData());
                assert.equal(body.get('_csrf'),'synthetic-forwarder-token');
                assert.equal(body.get('destination_address'),null);
                const action=body.get('forwarder_action');
                assert.equal(action,state==='active'?'pause':'resume');
                seen.push(action);
                state = action === 'pause' ? 'paused' : 'active';
            }
            const html = execFileSync(process.env.PHP_BINARY || 'php', [fixture,'manage',state], { encoding: 'utf8' });
            return route.fulfill({contentType:'text/html',body:html.replace('<main','<style>' + css + '</style><main')});
        });
        await page.goto(origin + '/services/10');
        for(const [label,next] of [['Pause','Paused'],['Resume','Enabled']]){
            const button=page.getByRole('button',{name:label+' forwarding for sales@example.test',exact:true});
            assert.ok((await button.boundingBox()).height>=44);
            await button.press('Enter');
            await page.getByText(next,{exact:true}).waitFor();
            assert.equal(await page.locator('#forwarder-address-7').getByText('Saved destination: owner@example.test',{exact:true}).count(),1);
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
        }
        assert.deepEqual(seen,['pause','resume']);
    } finally {
        await browser.close();
    }
});

test('changing a paused forwarder destination submits only the explicit owned action at phone width', async () => {
    const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
    const fixture = fileURLToPath(new URL('./forwarder-directory-fixture.php', import.meta.url));
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' });
    const origin = 'https://platform.example.test';
    let destination = 'owner@example.test';
    let posts = 0;
    try {
        const page = await browser.newPage({ viewport: { width: 320, height: 640 }, javaScriptEnabled: false });
        await page.route(origin + '/**', route => {
            const request = route.request();
            if (request.method() === 'POST') {
                assert.equal(new URL(request.url()).pathname, '/services/10/forwarders/7/destination');
                const body = new URLSearchParams(request.postData());
                assert.equal(body.get('_csrf'), 'synthetic-forwarder-token');
                assert.equal(body.get('saved_destination'), destination);
                assert.equal(body.get('destination_address'), 'new-inbox@example.test');
                assert.equal(body.get('forwarder_action'), null);
                destination = body.get('destination_address');
                posts++;
            }
            const mode = new URL(request.url()).pathname === '/readonly' ? '' : 'manage';
            const html = execFileSync(process.env.PHP_BINARY || 'php', [fixture, mode, 'paused', destination], { encoding: 'utf8' });
            return route.fulfill({ contentType: 'text/html', body: html.replace('<main', '<style>' + css + '</style><main') });
        });
        await page.goto(origin + '/readonly');
        assert.equal(await page.getByText('Change destination', { exact: true }).count(), 0);
        await page.goto(origin + '/services/10');
        const row = page.locator('#forwarder-address-7');
        await row.getByText('Change destination', { exact: true }).press('Enter');
        await page.keyboard.press('Tab');
        const input = row.getByRole('combobox', {name:'New destination inbox'});
        assert.equal(await input.evaluate(el => el === document.activeElement), true);
        assert.deepEqual(await input.locator('option').evaluateAll(options=>options.map(option=>option.value)),
            ['', 'another@example.test', 'new-inbox@example.test']);
        assert.equal(await input.inputValue(),'');
        assert.equal(await input.evaluate(el=>el.validity.valueMissing),true);
        assert.ok((await input.boundingBox()).height>=44);
        await page.keyboard.press('End');
        await page.keyboard.press('Tab');
        const save = row.getByRole('button', { name: 'Save destination', exact: true });
        assert.equal(await save.evaluate(el => el === document.activeElement), true);
        assert.ok((await save.boundingBox()).height >= 44);
        await page.keyboard.press('Enter');
        await row.getByText('Saved destination: new-inbox@example.test', { exact: true }).waitFor();
        assert.ok(await row.getByText('Paused', { exact: true }).isVisible());
        assert.equal(posts, 1);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    } finally {
        await browser.close();
    }
});

test('no alternate saved inbox keeps the existing forwarder and offers keyboard recovery', async () => {
    const css = readFileSync(process.env.FORMS_BOOTSTRAP_CSS, 'utf8');
    const fixture = fileURLToPath(new URL('./forwarder-directory-fixture.php', import.meta.url));
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN || '/usr/bin/google-chrome' });
    try {
        const page = await browser.newPage({ viewport: { width: 320, height: 640 }, javaScriptEnabled: false, colorScheme:'dark' });
        const url = 'https://platform.example.test/services/10';
        await page.route(url, route => {
            assert.equal(route.request().method(),'GET');
            const html = execFileSync(process.env.PHP_BINARY || 'php', [fixture,'manage','paused','owner@example.test','none'], { encoding: 'utf8' });
            return route.fulfill({ contentType: 'text/html', body: html.replace('<main', '<style>'+css+'</style><main') });
        });
        await page.goto(url);
        const row=page.locator('#forwarder-address-7');
        await row.getByText('Change destination',{exact:true}).press('Enter');
        assert.ok(await row.getByText('No other eligible saved inbox is available on this email service. Your saved destination has not changed.').isVisible());
        assert.equal(await row.getByRole('combobox').count(),0);
        assert.equal(await row.getByRole('button',{name:'Save destination'}).count(),0);
        assert.ok(await row.getByText('Saved destination: owner@example.test',{exact:true}).isVisible());
        await row.getByRole('link',{name:'Review saved mailboxes'}).press('Enter');
        await page.waitForURL(url+'#saved-mailboxes');
        assert.equal(await page.locator(':focus').getAttribute('id'),'saved-mailboxes');
        await page.evaluate(()=>document.documentElement.style.fontSize='200%');
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    } finally {
        await browser.close();
    }
});
